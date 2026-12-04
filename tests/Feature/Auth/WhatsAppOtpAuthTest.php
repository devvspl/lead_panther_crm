<?php

namespace Tests\Feature\Auth;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WhatsAppOtpAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.messagecentral.base_url', 'https://cpaas.messagecentral.com');
        Config::set('services.messagecentral.auth_token', 'test-token-123');
        Config::set('services.otp.expiry', 300);
        Config::set('services.otp.resend_cooldown', 60);
        Config::set('services.otp.max_attempts', 5);
    }

    public function test_whatsapp_otp_login_and_role_redirection_and_one_time_use(): void
    {
        Role::firstOrCreate(['name' => 'Builder/Developer', 'guard_name' => 'web']);
        $org = Organization::create(['name' => 'OTP Org', 'status' => 'active']);
        $user = User::factory()->create([
            'organization_id' => $org->id,
            'phone' => '+919876543210',
            'status' => 'active',
        ]);
        $user->assignRole('Builder/Developer');

        Http::fake([
            'https://cpaas.messagecentral.com/verification/v3/send*' => Http::response([
                'responseCode' => 200,
                'message' => 'SUCCESS',
                'data' => ['verificationId' => 'ver_101'],
            ], 200),
            'https://cpaas.messagecentral.com/verification/v3/validateOtp*' => Http::response([
                'responseCode' => 200,
                'message' => 'SUCCESS',
                'data' => ['verificationStatus' => 'VERIFICATION_COMPLETED'],
            ], 200),
        ]);

        // 1. Send OTP
        $this->postJson(route('auth.whatsapp-otp.send'), [
            'mobile' => '+919876543210',
            'purpose' => 'login',
        ])->assertOk()->assertJson(['ok' => true, 'cooldown' => 60]);

        // 2. Verify OTP & login
        $this->postJson(route('auth.whatsapp-otp.verify-login'), [
            'mobile' => '+919876543210',
            'otp' => '123456',
        ])->assertOk()->assertJson([
            'ok' => true,
            'redirect' => route('builder.dashboard', absolute: false),
        ]);

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->mobile_verified_at);
        $this->assertDatabaseHas('otp_verifications', [
            'user_id' => $user->id,
            'mobile' => '+919876543210',
            'purpose' => 'login',
            'verification_id' => 'ver_101',
            'status' => 'verified',
        ]);

        // 3. One-time usage: reusing the same OTP after logout must fail
        auth()->logout();
        $this->postJson(route('auth.whatsapp-otp.verify-login'), [
            'mobile' => '+919876543210',
            'otp' => '123456',
        ])->assertStatus(422);
    }

    public function test_unregistered_mobile_does_not_expose_account_existence_on_send(): void
    {
        Http::fake();

        $this->postJson(route('auth.whatsapp-otp.send'), [
            'mobile' => '+919999988888',
            'purpose' => 'login',
        ])->assertOk()->assertJson([
            'ok' => true,
            'message' => 'If an active account is registered with this mobile number, a WhatsApp OTP has been sent.',
        ]);

        Http::assertNothingSent();
    }

    public function test_inactive_or_suspended_account_cannot_login_with_otp(): void
    {
        $org = Organization::create(['name' => 'Inactive Org', 'status' => 'inactive']);
        $user = User::factory()->create([
            'organization_id' => $org->id,
            'phone' => '+919811112222',
            'status' => 'inactive',
        ]);

        // Send returns generic response without sending OTP
        $this->postJson(route('auth.whatsapp-otp.send'), [
            'mobile' => '+919811112222',
            'purpose' => 'login',
        ])->assertOk();

        // Even if a challenge existed, verifyLogin blocks inactive users
        $key = 'otp_challenge:login:' . sha1('+919811112222');
        Cache::put($key, [
            'otp_hash' => bcrypt('654321'),
            'verification_id' => null,
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ], 300);

        $this->postJson(route('auth.whatsapp-otp.verify-login'), [
            'mobile' => '+919811112222',
            'otp' => '654321',
        ])->assertStatus(403);

        $this->assertGuest();
    }

    public function test_invalid_expired_max_attempts_and_resend_cooldown(): void
    {
        $user = User::factory()->create([
            'phone' => '+919822223333',
            'status' => 'active',
        ]);

        Http::fake([
            'https://cpaas.messagecentral.com/verification/v3/send*' => Http::response([
                'responseCode' => 200,
                'data' => ['verificationId' => 'ver_202'],
            ], 200),
            'https://cpaas.messagecentral.com/verification/v3/validateOtp*' => Http::response([
                'responseCode' => 400,
                'data' => ['verificationStatus' => 'FAILED'],
            ], 200),
        ]);

        $this->postJson(route('auth.whatsapp-otp.send'), [
            'mobile' => '+919822223333',
            'purpose' => 'login',
        ])->assertOk();

        // Resend cooldown enforced (60s)
        $this->postJson(route('auth.whatsapp-otp.send'), [
            'mobile' => '+919822223333',
            'purpose' => 'login',
        ])->assertStatus(429);

        // 5 failed attempts lock out the challenge
        for ($i = 1; $i <= 4; $i++) {
            $this->postJson(route('auth.whatsapp-otp.verify-login'), [
                'mobile' => '+919822223333',
                'otp' => '000000',
            ])->assertStatus(422);
        }
        $this->postJson(route('auth.whatsapp-otp.verify-login'), [
            'mobile' => '+919822223333',
            'otp' => '000000',
        ])->assertStatus(429);

        // Expired OTP check
        $key = 'otp_challenge:login:' . sha1('+919822223333');
        Cache::put($key, [
            'otp_hash' => bcrypt('111111'),
            'verification_id' => null,
            'attempts' => 0,
            'expires_at' => now()->subSecond()->timestamp,
        ], 60);

        $this->postJson(route('auth.whatsapp-otp.verify-login'), [
            'mobile' => '+919822223333',
            'otp' => '111111',
        ])->assertStatus(422)->assertJson(['ok' => false]);
    }

    public function test_registration_requires_whatsapp_otp_and_prevents_duplicate_mobile(): void
    {
        User::factory()->create(['phone' => '+919833334444']);

        // Duplicate mobile rejected on send
        $this->postJson(route('auth.whatsapp-otp.send'), [
            'mobile' => '+919833334444',
            'purpose' => 'register',
        ])->assertStatus(422);

        Http::fake([
            'https://cpaas.messagecentral.com/verification/v3/send*' => Http::response([
                'responseCode' => 200,
                'data' => ['verificationId' => 'ver_reg'],
            ], 200),
            'https://cpaas.messagecentral.com/verification/v3/validateOtp*' => Http::response([
                'responseCode' => 200,
                'data' => ['verificationStatus' => 'VERIFICATION_COMPLETED'],
            ], 200),
        ]);

        // Unverified registration blocked
        Volt::test('pages.auth.register')
            ->set('name', 'New Builder')
            ->set('email', 'newbuilder@example.com')
            ->set('phone', '+919844445555')
            ->set('password', 'Password123!')
            ->set('password_confirmation', 'Password123!')
            ->call('register')
            ->assertHasErrors('phone');

        // Send + verify OTP for registration
        $this->postJson(route('auth.whatsapp-otp.send'), [
            'mobile' => '+919844445555',
            'purpose' => 'register',
        ])->assertOk();

        $this->postJson(route('auth.whatsapp-otp.verify-register'), [
            'mobile' => '+919844445555',
            'otp' => '123456',
        ])->assertOk()->assertJson(['ok' => true, 'verified' => true]);

        Volt::test('pages.auth.register')
            ->set('name', 'New Builder')
            ->set('email', 'newbuilder@example.com')
            ->set('phone', '+919844445555')
            ->set('password', 'Password123!')
            ->set('password_confirmation', 'Password123!')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $created = User::where('email', 'newbuilder@example.com')->first();
        $this->assertNotNull($created);
        $this->assertSame('+919844445555', $created->phone);
        $this->assertNotNull($created->mobile_verified_at);
    }

    public function test_api_insufficient_balance(): void
    {
        User::factory()->create(['phone' => '+919855556666', 'status' => 'active']);

        Http::fake([
            'https://cpaas.messagecentral.com/verification/v3/send*' => Http::response([
                'responseCode' => 402,
                'message' => 'Insufficient balance',
            ], 402),
        ]);
        $this->postJson(route('auth.whatsapp-otp.send'), [
            'mobile' => '+919855556666',
            'purpose' => 'login',
        ])->assertStatus(503);
    }

    public function test_sms_fallback_when_whatsapp_fails(): void
    {
        User::factory()->create(['phone' => '+919855556666', 'status' => 'active']);
        Config::set('services.otp.sms_fallback', true);

        Http::fake([
            '*flowType=WHATSAPP*' => Http::response(['responseCode' => 500, 'message' => 'Template error'], 500),
            '*flowType=SMS*' => Http::response(['responseCode' => 200, 'data' => ['verificationId' => 'ver_sms']], 200),
        ]);
        $this->postJson(route('auth.whatsapp-otp.send'), [
            'mobile' => '+919855556666',
            'purpose' => 'login',
        ])->assertOk()->assertJson(['ok' => true, 'channel' => 'sms']);
    }

    public function test_api_timeout_handling(): void
    {
        User::factory()->create(['phone' => '+919855556666', 'status' => 'active']);

        Http::fake(fn () => throw new ConnectionException('Timed out'));
        $this->postJson(route('auth.whatsapp-otp.send'), [
            'mobile' => '+919855556666',
            'purpose' => 'login',
        ])->assertStatus(504);
    }
}
