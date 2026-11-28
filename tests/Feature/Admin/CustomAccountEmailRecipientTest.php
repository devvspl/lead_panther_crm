<?php

namespace Tests\Feature\Admin;

use App\Jobs\SendAccountLoginDetails;
use App\Livewire\Admin\OrganizationDetail;
use App\Mail\BrandedNotificationMail;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\NotificationDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomAccountEmailRecipientTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Builder', 'guard_name' => 'web']);

        $this->admin = User::factory()->create(['status' => 'active']);
        $this->admin->assignRole('Super Admin');

        $this->org = Organization::create(['name' => 'Skyline Developers', 'status' => 'active']);
        config(['mail.default' => 'smtp']);
        Bus::fake([SendAccountLoginDetails::class]);
        Mail::fake();
    }

    private function member(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'status' => 'active',
        ], $attributes));
    }

    private function teamComponent()
    {
        return Livewire::actingAs($this->admin)
            ->test(OrganizationDetail::class, ['organization' => $this->org])
            ->set('activeTab', 'team');
    }

    private function deliver(): void
    {
        foreach (NotificationLog::where('channel', 'email')->get() as $log) {
            (new SendAccountLoginDetails($log->id))->handle(app(NotificationDeliveryService::class));
        }
    }

    public function test_can_add_single_and_multiple_custom_email_recipients(): void
    {
        $member = $this->member(['email' => 'builder@skyline.com']);

        $component = $this->teamComponent()
            ->set('selectedTeamUserIds', [$member->id])
            ->call('openAccountEmailComposer')
            ->assertSet('customEmailRecipients', [])
            // Add single valid email
            ->set('accountEmailCustomInput', 'partner@external.com')
            ->call('addCustomAccountEmailRecipient')
            ->assertHasNoErrors()
            ->assertSet('customEmailRecipients', ['partner@external.com'])
            ->assertSet('accountEmailCustomInput', '')
            // Add multiple comma and space separated emails
            ->set('accountEmailCustomInput', 'cfo@investor.com, advisor@consultancy.org')
            ->call('addCustomAccountEmailRecipient')
            ->assertHasNoErrors()
            ->assertSet('customEmailRecipients', ['partner@external.com', 'cfo@investor.com', 'advisor@consultancy.org']);
    }

    public function test_validates_email_format_and_prevents_duplicates(): void
    {
        $member = $this->member(['email' => 'builder@skyline.com']);

        $component = $this->teamComponent()
            ->set('selectedTeamUserIds', [$member->id])
            ->call('openAccountEmailComposer')
            // Invalid format
            ->set('accountEmailCustomInput', 'not-an-email')
            ->call('addCustomAccountEmailRecipient')
            ->assertHasErrors(['accountEmailCustomInput'])
            ->assertSet('customEmailRecipients', [])
            // Duplicate of existing member
            ->set('accountEmailCustomInput', 'builder@skyline.com')
            ->call('addCustomAccountEmailRecipient')
            ->assertHasErrors(['accountEmailCustomInput'])
            ->assertSet('customEmailRecipients', [])
            // Add valid email
            ->set('accountEmailCustomInput', 'valid@partner.com')
            ->call('addCustomAccountEmailRecipient')
            ->assertHasNoErrors()
            ->assertSet('customEmailRecipients', ['valid@partner.com'])
            // Duplicate of already added custom email
            ->set('accountEmailCustomInput', 'valid@partner.com')
            ->call('addCustomAccountEmailRecipient')
            ->assertHasErrors(['accountEmailCustomInput'])
            ->assertSet('customEmailRecipients', ['valid@partner.com']);
    }

    public function test_can_remove_custom_email_recipient(): void
    {
        $member = $this->member();

        $component = $this->teamComponent()
            ->set('selectedTeamUserIds', [$member->id])
            ->call('openAccountEmailComposer')
            ->set('accountEmailCustomInput', 'first@partner.com, second@partner.com')
            ->call('addCustomAccountEmailRecipient')
            ->assertSet('customEmailRecipients', ['first@partner.com', 'second@partner.com'])
            // Remove first custom email
            ->call('removeCustomAccountEmailRecipient', 0)
            ->assertSet('customEmailRecipients', ['second@partner.com']);
    }

    public function test_custom_email_preview_renders_personalized_content(): void
    {
        $member = $this->member();

        $component = $this->teamComponent()
            ->set('selectedTeamUserIds', [$member->id])
            ->call('openAccountEmailComposer')
            ->set('accountEmailCustomInput', 'john.doe@investor.com')
            ->call('addCustomAccountEmailRecipient')
            ->set('accountEmailPreviewUserId', 'custom:john.doe@investor.com');

        $previewHtml = $component->get('accountEmailPreview');
        $this->assertNotEmpty($previewHtml);
        $this->assertStringContainsString('Skyline Developers', $previewHtml);
        $this->assertStringContainsString('john.doe@investor.com', $previewHtml);
    }

    public function test_sends_personalized_emails_to_both_members_and_custom_recipients(): void
    {
        $member = $this->member(['name' => 'Alice Builder', 'email' => 'alice@skyline.com']);
        $customEmail = 'partner@consulting.com';

        $component = $this->teamComponent()
            ->set('selectedTeamUserIds', [$member->id])
            ->call('openAccountEmailComposer')
            ->set('accountEmailCustomInput', $customEmail)
            ->call('addCustomAccountEmailRecipient')
            ->call('sendSelectedLoginDetails')
            ->assertHasNoErrors();

        // 2 notification logs created: 1 for member, 1 for custom recipient
        $this->assertSame(2, NotificationLog::count());
        Bus::assertDispatchedTimes(SendAccountLoginDetails::class, 2);

        $this->deliver();

        Mail::assertSentCount(2);

        // Check email sent to organization member
        Mail::assertSent(BrandedNotificationMail::class, function ($mail) use ($member) {
            return $mail->hasTo($member->email) && str_contains($mail->messageBody, 'Alice Builder');
        });

        // Check email sent to custom recipient
        Mail::assertSent(BrandedNotificationMail::class, function ($mail) use ($customEmail) {
            return $mail->hasTo($customEmail) && str_contains($mail->messageBody, 'Skyline Developers');
        });

        $this->assertSame(2, NotificationLog::where('status', 'sent')->count());
    }

    public function test_prevents_duplicate_collision_between_custom_recipients_and_cc_bcc(): void
    {
        $member = $this->member(['email' => 'alice@skyline.com']);
        $customEmail = 'partner@consulting.com';

        $component = $this->teamComponent()
            ->set('selectedTeamUserIds', [$member->id])
            ->call('openAccountEmailComposer')
            ->set('accountEmailCustomInput', $customEmail)
            ->call('addCustomAccountEmailRecipient')
            ->set('accountEmailCc', $customEmail)
            ->call('sendSelectedLoginDetails')
            ->assertHasErrors(['accountEmailCc']);
    }

    public function test_can_send_when_only_custom_recipients_are_selected(): void
    {
        $member = $this->member();
        $customEmail = 'partner@consulting.com';

        $component = $this->teamComponent()
            ->set('selectedTeamUserIds', [$member->id])
            ->call('openAccountEmailComposer')
            ->set('accountEmailCustomInput', $customEmail)
            ->call('addCustomAccountEmailRecipient')
            // Remove the member, leaving only custom recipient
            ->call('removeAccountEmailRecipient', $member->id)
            ->assertSet('selectedTeamUserIds', [])
            ->assertSet('customEmailRecipients', [$customEmail])
            ->call('sendSelectedLoginDetails')
            ->assertHasNoErrors();

        $this->assertSame(1, NotificationLog::count());
        $this->deliver();
        Mail::assertSentCount(1);
        Mail::assertSent(BrandedNotificationMail::class, fn ($mail) => $mail->hasTo($customEmail));
    }
}
