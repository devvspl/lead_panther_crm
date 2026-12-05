<?php

namespace Tests\Feature\Auth;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.google.client_id', 'test-client-id');
        Config::set('services.google.client_secret', 'test-client-secret');
        Config::set('services.google.redirect', 'http://localhost/auth/google/callback');
    }

    public function test_google_redirect_sends_user_to_google_oauth(): void
    {
        $response = $this->get(route('auth.google.redirect'));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        $this->assertNotEmpty(session('google_oauth_state'));
    }

    public function test_google_callback_registers_and_logs_in_new_user(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
            ], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-123',
                'email' => 'newgoogleuser@example.com',
                'email_verified' => true,
                'name' => 'Google User',
                'picture' => 'https://example.com/avatar.jpg',
            ], 200),
        ]);

        $response = $this->withSession(['google_oauth_state' => 'state-123'])
            ->get(route('auth.google.callback', ['state' => 'state-123', 'code' => 'auth-code']));

        $response->assertRedirect(route('builder.dashboard', absolute: false));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'newgoogleuser@example.com',
            'google_id' => 'google-sub-123',
            'avatar' => 'https://example.com/avatar.jpg',
            'name' => 'Google User',
            'status' => 'active',
        ]);
        $created = User::where('email', 'newgoogleuser@example.com')->first();
        $this->assertTrue($created->hasRole('Builder/Developer'));
        $this->assertNotNull($created->last_login_at);
        $this->assertNotNull($created->last_login_ip);
    }

    public function test_google_callback_logs_in_existing_user_by_role_and_blocks_inactive(): void
    {
        Role::firstOrCreate(['name' => 'Builder/Developer', 'guard_name' => 'web']);
        $org = Organization::create(['name' => 'Google Org', 'status' => 'active']);
        $user = User::factory()->create([
            'organization_id' => $org->id,
            'email' => 'builder@example.com',
            'status' => 'active',
        ]);
        $user->assignRole('Builder/Developer');

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok'], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'email' => 'builder@example.com',
                'email_verified' => true,
                'name' => 'Builder',
            ], 200),
        ]);

        $this->withSession(['google_oauth_state' => 'state-456'])
            ->get(route('auth.google.callback', ['state' => 'state-456', 'code' => 'auth-code']))
            ->assertRedirect(route('builder.dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);

        // Inactive user blocked
        auth()->logout();
        $user->update(['status' => 'inactive']);

        $this->withSession(['google_oauth_state' => 'state-789'])
            ->get(route('auth.google.callback', ['state' => 'state-789', 'code' => 'auth-code']))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
