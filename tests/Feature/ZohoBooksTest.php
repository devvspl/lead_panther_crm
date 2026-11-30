<?php

namespace Tests\Feature;

use App\Jobs\{SendAccountLoginDetails, SyncZohoCustomer, SyncZohoCustomers};
use App\Livewire\Settings\ZohoBooks;
use App\Models\{Client, CreditWallet, Organization, PortalAccount, User, ZohoCustomerSync};
use App\Services\{ZohoBooksClient, ZohoBooksException, ZohoCustomerSyncService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus, Cache, DB, Http};
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ZohoBooksTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private PortalAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Builder/Developer', 'guard_name' => 'web']);
        $this->admin = User::factory()->create(['status' => 'active']); $this->admin->assignRole('Super Admin');
        $this->account = PortalAccount::create(['name' => 'Zoho test', 'type' => 'zoho_books', 'status' => 'active', 'health_status' => 'connected']);
        foreach (['region' => 'in', 'organization_id' => '778899', 'client_id' => 'client-id', 'client_secret' => 'client-secret', 'access_token' => 'access-secret', 'refresh_token' => 'refresh-secret', 'webhook_secret' => 'webhook-secret', 'token_expires_at' => now()->addHour()->toIso8601String(), 'connected_by' => (string) $this->admin->id] as $key => $value) $this->account->setCredential($key, $value);
        Bus::fake([SyncZohoCustomer::class, SyncZohoCustomers::class, SendAccountLoginDetails::class]);
        Http::preventStrayRequests();
    }

    private function contact(array $override = []): array
    {
        return array_replace_recursive([
            'contact_id' => '1001', 'contact_type' => 'customer', 'company_name' => 'Zoho ग्राहक 😀', 'contact_name' => 'Primary Customer',
            'email' => 'owner@example.com', 'phone' => '+919123456789', 'mobile' => '', 'gst_no' => '27ABCDE1234F1Z5', 'status' => 'active',
            'billing_address' => ['address' => 'Main road', 'city' => 'Pune', 'state' => 'Maharashtra', 'zip' => '411001', 'country' => 'India'],
            'contact_persons' => [['is_primary_contact' => true, 'first_name' => 'Customer', 'last_name' => 'Owner', 'email' => 'owner@example.com']],
            'last_modified_time' => '2026-11-30T10:00:00+0530',
        ], $override);
    }

    private function record(string $id = '1001'): ZohoCustomerSync
    {
        return ZohoCustomerSync::firstOrCreate(['remote_scope' => 'in:778899', 'customer_id' => $id], ['portal_account_id' => $this->account->id]);
    }

    private function fakeContact(array $contact): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['https://www.zohoapis.in/books/v3/contacts/*' => Http::response(['code' => 0, 'contact' => $contact])]);
    }

    public function test_customer_creation_mapping_role_wallet_user_code_and_invitation_are_idempotent(): void
    {
        $contact = $this->contact(); $this->fakeContact($contact); $record = $this->record();
        $service = app(ZohoCustomerSyncService::class); $service->sync($record); $service->sync($record->fresh());
        $this->assertDatabaseCount('organizations', 1);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount((new CreditWallet)->getTable(), 1);
        $record->refresh();
        $this->assertSame('synced', $record->status);
        $org = $record->organization;
        $this->assertSame($contact['company_name'], $org->name);
        $this->assertSame('owner@example.com', $org->email);
        $this->assertSame('+919123456789', $org->phone);
        $this->assertStringContainsString('Pune', $org->address);
        $this->assertSame('27ABCDE1234F1Z5', $org->gst_number);
        $this->assertSame('1001', $org->external_reference_id);
        $this->assertSame('zoho_books:in:778899', $org->external_source);
        $this->assertTrue($record->user->hasRole('Builder/Developer'));
        $this->assertMatchesRegularExpression('/^LP[0-9]+$/', $record->user->user_code);
        $this->assertNotEmpty($record->user->password);
        $this->assertSame(0, (int) CreditWallet::first()->balance);
        $this->assertDatabaseCount('notification_logs', 1);
        Bus::assertDispatchedTimes(SendAccountLoginDetails::class, 1);
        $this->assertStringNotContainsString('password', $record->invitation->payload);
        $this->assertDatabaseCount('followups', 0);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Zoho-oauthtoken access-secret') && $request['organization_id'] === '778899');
    }

    public function test_existing_customer_updates_only_mapped_details_and_preserves_credentials_and_status(): void
    {
        $this->fakeContact($this->contact()); $record = $this->record(); app(ZohoCustomerSyncService::class)->sync($record);
        $record->refresh(); $password = $record->user->password;
        $record->organization->update(['status' => 'inactive']);
        $this->fakeContact($this->contact(['company_name' => 'Updated customer', 'phone' => '9876543210', 'last_modified_time' => 'new-time']));
        app(ZohoCustomerSyncService::class)->sync($record);
        $this->assertSame('Updated customer', $record->fresh()->organization->name);
        $this->assertSame('inactive', $record->fresh()->organization->status);
        $this->assertSame($password, $record->fresh()->user->password);
        $this->assertDatabaseCount('organizations', 1); $this->assertDatabaseCount('users', 2);
        Bus::assertDispatchedTimes(SendAccountLoginDetails::class, 1);
    }

    public function test_missing_invalid_and_conflicting_emails_never_create_or_reassign_users(): void
    {
        $service = app(ZohoCustomerSyncService::class);
        foreach (['', 'invalid-email'] as $index => $email) {
            $id = (string) (1001 + $index);
            $this->fakeContact($this->contact(['contact_id' => $id, 'email' => $email, 'contact_persons' => [['email' => $email]]]));
            $record = $this->record($id); $service->sync($record);
            $this->assertSame('needs_attention', $record->fresh()->status); $this->assertNull($record->fresh()->user_id);
        }
        $this->assertDatabaseCount('users', 1);
        $otherOrg = Organization::create(['name' => 'Existing client']);
        $existing = User::factory()->create(['email' => 'owner@example.com', 'organization_id' => $otherOrg->id]);
        $this->fakeContact($this->contact(['contact_id' => '1003'])); $conflict = $this->record('1003'); $service->sync($conflict);
        $this->assertSame('needs_attention', $conflict->fresh()->status);
        $this->assertSame($otherOrg->id, $existing->fresh()->organization_id);
        $this->assertDatabaseCount('users', 2); $this->assertDatabaseCount('notification_logs', 0);
        Bus::assertNotDispatched(SendAccountLoginDetails::class);
    }

    public function test_vendor_and_mismatched_ids_do_not_create_organizations(): void
    {
        $this->fakeContact($this->contact(['contact_type' => 'vendor']));
        $record = $this->record(); app(ZohoCustomerSyncService::class)->sync($record);
        $this->assertSame('skipped', $record->fresh()->status);
        $this->fakeContact($this->contact(['contact_id' => '9999']));
        try { app(ZohoCustomerSyncService::class)->sync($record); $this->fail('Expected mismatched customer rejection'); } catch (ZohoBooksException $e) {}
        $this->assertSame('failed', $record->fresh()->status); $this->assertDatabaseCount('organizations', 0);
    }

    public function test_discovery_paginates_and_queues_only_changed_customers(): void
    {
        $unchangedOrg = Organization::create(['name' => 'Unchanged customer']);
        $unchangedUser = User::factory()->create(['organization_id' => $unchangedOrg->id]);
        $unchanged = $this->record('1002'); $unchanged->update(['status' => 'synced', 'source_modified_time' => 'unchanged', 'organization_id' => $unchangedOrg->id, 'user_id' => $unchangedUser->id]);
        Http::fake(['https://www.zohoapis.in/books/v3/contacts*' => Http::response(['code' => 0, 'contacts' => [
            ['contact_id' => '1001', 'contact_type' => 'customer', 'last_modified_time' => 'changed'],
            ['contact_id' => '1002', 'contact_type' => 'customer', 'last_modified_time' => 'unchanged'],
            ['contact_id' => '1003', 'contact_type' => 'vendor'],
        ], 'page_context' => ['has_more_page' => true]])]);
        (new SyncZohoCustomers($this->account->id, 'in:778899'))->handle(app(ZohoBooksClient::class));
        Bus::assertDispatchedTimes(SyncZohoCustomer::class, 1);
        Bus::assertDispatched(SyncZohoCustomers::class, fn ($job) => $job->page === 2 && $job->remoteScope === 'in:778899');
        $this->assertDatabaseCount('zoho_customer_syncs', 2);
    }

    public function test_expired_token_refresh_preserves_refresh_token_and_rate_limits_are_retryable(): void
    {
        $this->account->setCredential('token_expires_at', now()->subMinute()->toIso8601String());
        Http::fake([
            'https://accounts.zoho.in/oauth/v2/token' => Http::response(['access_token' => 'new-access', 'api_domain' => 'https://www.zohoapis.in', 'expires_in' => 3600]),
            'https://www.zohoapis.in/books/v3/contacts*' => Http::response(['code' => 0, 'contacts' => []]),
        ]);
        app(ZohoBooksClient::class)->get($this->account, 'contacts');
        $this->assertSame('refresh-secret', $this->account->getCredential('refresh_token'));
        $this->assertSame('new-access', $this->account->getCredential('access_token'));
        Http::assertSent(fn ($request) => $request->url() === 'https://accounts.zoho.in/oauth/v2/token' && $request['grant_type'] === 'refresh_token' && $request['refresh_token'] === 'refresh-secret');
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response(['code' => 45], 429, ['Retry-After' => '120'])]);
        try { app(ZohoBooksClient::class)->get($this->account, 'contacts'); $this->fail('Expected rate limit'); }
        catch (ZohoBooksException $e) { $this->assertTrue($e->retryable); $this->assertSame(120, $e->retryAfter); }
    }

    public function test_webhook_requires_secret_and_organization_match_and_only_queues_ids(): void
    {
        $route = route('webhooks.zoho-books', $this->account);
        $this->postJson($route, ['organization_id' => '778899', 'customer_id' => '1001'])->assertForbidden();
        $this->withHeader('X-Zoho-Webhook-Token', 'webhook-secret')->postJson($route, ['organization_id' => 'other', 'customer_id' => '1001'])->assertStatus(422);
        $this->withHeader('X-Zoho-Webhook-Token', 'webhook-secret')->postJson($route, ['organization_id' => '778899', 'customer_id' => '1001', 'name' => 'Untrusted name'])->assertStatus(202);
        $this->withHeader('X-Zoho-Webhook-Token', 'webhook-secret')->postJson($route, ['organization_id' => 778899, 'customer_id' => 1001])->assertStatus(202);
        $this->assertDatabaseCount('zoho_customer_syncs', 1); $this->assertDatabaseCount('organizations', 0);
        Bus::assertDispatched(SyncZohoCustomer::class);
    }

    public function test_oauth_uses_state_offline_scope_and_callback_never_exposes_tokens(): void
    {
        $response = $this->actingAs($this->admin)->get(route('zoho-books.connect', $this->account))->assertRedirect();
        $this->withCookie(config('session.cookie'), session()->getId());
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('offline', $query['access_type']); $this->assertStringContainsString('ZohoBooks.contacts.READ', $query['scope']);
        Http::fake([
            'https://accounts.zoho.in/oauth/v2/token' => Http::response(['access_token' => 'oauth-access', 'refresh_token' => 'oauth-refresh', 'api_domain' => 'https://www.zohoapis.in', 'expires_in' => 3600]),
            'https://www.zohoapis.in/books/v3/organizations/*' => Http::response(['code' => 0, 'organization' => ['organization_id' => '778899']]),
        ]);
        $this->get(route('zoho-books.callback', ['code' => 'grant-code', 'state' => $query['state']]))->assertRedirect(route('settings.integrations', ['tab' => 'zoho']));
        $this->assertSame('oauth-access', $this->account->getCredential('access_token'));
        $this->assertNotSame('oauth-access', DB::table('integration_credentials')->where('portal_account_id', $this->account->id)->where('key_name', 'access_token')->value('encrypted_value'));
        $this->get(route('zoho-books.callback', ['code' => 'grant-code', 'state' => $query['state']]))
            ->assertRedirect(route('settings.integrations', ['tab' => 'zoho']))->assertSessionHas('zoho_error');
        Http::assertSentCount(2);
        Bus::assertDispatched(SyncZohoCustomers::class);
        Livewire::actingAs($this->admin)->test(ZohoBooks::class)->assertDontSee('oauth-access')->assertDontSee('oauth-refresh')->assertSet('clientSecret', '');
    }

    public function test_permissions_settings_retry_and_disconnect_preserve_existing_mappings(): void
    {
        $other = User::factory()->create(['status' => 'active']); $other->assignRole('Builder/Developer');
        Livewire::actingAs($other)->test(ZohoBooks::class)->assertForbidden();
        $this->actingAs($other)->get(route('zoho-books.connect', $this->account))->assertForbidden();
        $record = $this->record(); $record->update(['status' => 'failed']);
        Livewire::actingAs($this->admin)->test(ZohoBooks::class)->call('retryCustomer', $record->id)->assertHasNoErrors()->call('disconnect');
        Bus::assertDispatched(SyncZohoCustomer::class);
        $this->assertSame('inactive', $this->account->fresh()->status);
        $this->assertNull($this->account->getCredential('access_token')); $this->assertNull($this->account->getCredential('refresh_token'));
        $this->assertDatabaseCount('zoho_customer_syncs', 1);
        $this->artisan('zoho-books:sync-customers')->assertSuccessful();
        Bus::assertNotDispatched(SyncZohoCustomers::class);
    }

    public function test_existing_integrations_tab_and_settings_use_shared_components_without_secrets(): void
    {
        Livewire::actingAs($this->admin)->test(\App\Livewire\Settings\IntegrationsManager::class)
            ->call('switchTab', 'zoho')->assertSee('Zoho Books Customers')->assertSee('Customer Sync Log');
        Livewire::actingAs($this->admin)->test(ZohoBooks::class)->set('displayName', 'Books connection')
            ->set('clientSecret', 'replacement-secret')->call('saveConfiguration')->assertHasNoErrors()->assertSet('clientSecret', '');
        $this->assertSame('replacement-secret', $this->account->getCredential('client_secret'));
        $this->assertNull($this->account->getCredential('access_token'));
        $this->assertSame('disconnected', $this->account->fresh()->health_status);
        $this->assertStringNotContainsString('replacement-secret', json_encode($this->account->fresh()->credentials->toArray()));
    }

    public function test_401_refreshes_once_and_retries_using_the_new_access_token(): void
    {
        Http::fake([
            'https://www.zohoapis.in/books/v3/contacts*' => Http::sequence()->push(['code' => 57], 401)->push(['code' => 0, 'contacts' => []]),
            'https://accounts.zoho.in/oauth/v2/token' => Http::response(['access_token' => 'refreshed-access', 'api_domain' => 'https://www.zohoapis.in', 'expires_in' => 3600]),
        ]);
        $this->assertSame([], app(ZohoBooksClient::class)->get($this->account, 'contacts')['contacts']);
        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/contacts') && $request->hasHeader('Authorization', 'Zoho-oauthtoken refreshed-access'));
    }

    public function test_wrong_data_center_and_revoked_refresh_token_are_rejected_without_leaking_credentials(): void
    {
        $this->account->setCredential('token_expires_at', now()->subMinute()->toIso8601String());
        Http::fake(['*' => Http::response(['access_token' => 'must-not-save', 'api_domain' => 'https://attacker.example', 'expires_in' => 3600])]);
        try { app(ZohoBooksClient::class)->get($this->account, 'contacts'); $this->fail('Expected domain rejection'); }
        catch (ZohoBooksException $e) { $this->assertFalse($e->retryable); $this->assertStringNotContainsString('refresh-secret', $e->getMessage()); }
        $this->assertSame('access-secret', $this->account->getCredential('access_token'));
        $this->assertSame('reconnect_required', $this->account->fresh()->health_status);
        Http::assertSentCount(1);
    }

    public function test_adding_valid_email_after_organization_only_sync_creates_one_owner_and_secure_email(): void
    {
        \App\Models\NotificationTemplate::create(['key' => 'account_login_details', 'channel' => 'email', 'subject' => 'Welcome {{user_name}}', 'body' => 'Custom welcome for {{user_name}}.']);
        $this->fakeContact($this->contact(['email' => '', 'contact_persons' => [['email' => '']]]));
        $record = $this->record(); app(ZohoCustomerSyncService::class)->sync($record);
        $organizationId = $record->fresh()->organization_id;
        $this->fakeContact($this->contact());
        app(ZohoCustomerSyncService::class)->sync($record->fresh());
        $this->assertSame($organizationId, $record->fresh()->organization_id);
        $this->assertDatabaseCount('users', 2);
        $record->refresh();
        \Illuminate\Support\Facades\Mail::fake(); config(['mail.default' => 'smtp']);
        (new SendAccountLoginDetails($record->invitation_log_id))->handle(app(\App\Services\NotificationDeliveryService::class));
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\BrandedNotificationMail::class, function ($mail) use ($record) {
            $this->assertStringContainsString('Custom welcome for Customer Owner.', $mail->messageBody);
            $this->assertStringContainsString('/reset-password/', $mail->messageBody);
            $this->assertStringNotContainsString($record->user->password, $mail->messageBody);
            return $mail->hasTo('owner@example.com');
        });
        $this->assertSame('sent', $record->fresh()->invitation->status);
        $this->assertDatabaseCount('followups', 0);
    }

    public function test_invalid_oauth_state_and_disconnect_during_authorization_do_not_connect(): void
    {
        $this->actingAs($this->admin)->get(route('zoho-books.callback', ['state' => str_repeat('a', 64), 'code' => 'bad-code']))
            ->assertRedirect(route('settings.integrations', ['tab' => 'zoho']))->assertSessionHas('zoho_error');
        $response = $this->get(route('zoho-books.connect', $this->account))->assertRedirect();
        $this->withCookie(config('session.cookie'), session()->getId());
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        Livewire::actingAs($this->admin)->test(ZohoBooks::class)->call('disconnect');
        $this->get(route('zoho-books.callback', ['state' => $query['state'], 'code' => 'unused-code']))->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_direct_callback_and_wrong_browser_session_are_recoverable_without_consuming_state(): void
    {
        $this->actingAs($this->admin)->get(route('zoho-books.callback'))
            ->assertRedirect(route('settings.integrations', ['tab' => 'zoho']))->assertSessionHas('zoho_error');
        $response = $this->get(route('zoho-books.connect', $this->account));
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $key = 'zoho-oauth:'.hash('sha256', $query['state']);
        $state = \Illuminate\Support\Facades\Cache::get($key);
        $state['session'] = hash('sha256', 'another-browser-session');
        \Illuminate\Support\Facades\Cache::put($key, $state, now()->addMinutes(10));
        $this->get(route('zoho-books.callback', ['state' => $query['state'], 'code' => 'unused-code']))
            ->assertRedirect(route('settings.integrations', ['tab' => 'zoho']))->assertSessionHas('zoho_error');
        $this->assertSame($state, \Illuminate\Support\Facades\Cache::get($key));
        Http::assertNothingSent();
    }
}
