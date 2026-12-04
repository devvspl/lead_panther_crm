<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_contains_create_account_link_to_register(): void
    {
        $response = $this->get('/login');

        $response
            ->assertOk()
            ->assertSee('Create an Account')
            ->assertSee(route('register'), false);
    }

    public function test_registration_screen_can_be_rendered_without_role_dropdown(): void
    {
        $response = $this->get('/register');

        $response
            ->assertOk()
            ->assertSeeVolt('pages.auth.register')
            ->assertDontSee('<select', false);
    }

    public function test_new_users_can_register_and_are_assigned_builder_developer_role_only(): void
    {
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Team Leader', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Executive', 'guard_name' => 'web']);

        session([
            'whatsapp_verified_mobile' => '+919876543210',
            'whatsapp_verified_at' => now()->toIso8601String(),
        ]);

        $component = Volt::test('pages.auth.register')
            ->set('name', 'Test Builder')
            ->set('email', 'builder@example.com')
            ->set('phone', '+919876543210')
            ->set('password', 'password')
            ->set('password_confirmation', 'password');

        $component->call('register');

        $component->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();

        $user = User::where('email', 'builder@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('Builder/Developer'));
        $this->assertFalse($user->hasRole('Super Admin'));
        $this->assertFalse($user->hasRole('Team Leader'));
        $this->assertFalse($user->hasRole('Executive'));
        $this->assertSame(['Builder/Developer'], $user->getRoleNames()->all());
    }
}
