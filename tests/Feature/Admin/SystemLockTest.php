<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\SystemLockManager;
use App\Models\Organization;
use App\Models\User;
use App\Services\ScheduledTaskService;
use App\Support\SystemLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SystemLockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SystemLock::reset();
        Role::findOrCreate('Super Admin');
        Role::findOrCreate('Client');
    }

    public function test_non_super_admin_cannot_access_system_lock_manager(): void
    {
        $client = User::factory()->create(['status' => 'active']);
        $client->assignRole('Client');

        $this->actingAs($client)
            ->get('/admin/system-lock')
            ->assertForbidden();
    }

    public function test_super_admin_can_lock_and_unlock_all_operations_without_losing_data(): void
    {
        $org = Organization::create(['name' => 'Preserved Org', 'status' => 'active']);
        $admin = User::factory()->create(['status' => 'active', 'organization_id' => $org->id]);
        $admin->assignRole('Super Admin');

        $client = User::factory()->create(['status' => 'active', 'organization_id' => $org->id]);
        $client->assignRole('Client');

        // Confirm normal access before lock
        $this->get('/login')->assertOk();

        // Wrong confirmation phrase does not lock
        Livewire::actingAs($admin)
            ->test(SystemLockManager::class)
            ->set('confirmPhrase', 'wrong')
            ->call('lockSystem');

        $this->assertFalse(SystemLock::isLocked());

        // Correct confirmation phrase locks all operations
        $component = Livewire::actingAs($admin)
            ->test(SystemLockManager::class)
            ->set('reason', 'Emergency operational freeze')
            ->set('confirmPhrase', 'LOCK SYSTEM')
            ->call('lockSystem');

        $bypassToken = $component->get('generatedBypassToken');
        $this->assertNotEmpty($bypassToken);
        $this->assertTrue(SystemLock::isLocked());

        // Public pages, client dashboards, and API endpoints are blocked with 503
        $this->get('/')->assertStatus(503)->assertSee('Emergency operational freeze');
        $this->get('/login')->assertStatus(503);
        $this->actingAs($client)->get('/dashboard')->assertStatus(503);
        $this->postJson('/api/leads/manual', [])->assertStatus(503)->assertJson(['locked' => true]);

        // Super Admin can still access the lockdown control page
        $this->actingAs($admin)->get('/admin/system-lock')->assertOk();

        // Scheduled tasks cannot be manually queued while locked
        $this->expectException(ValidationException::class);
        try {
            app(ScheduledTaskService::class)->request('low-credit-alerts', $admin);
        } finally {
            // Super Admin unlocks via UI
            Livewire::actingAs($admin)
                ->test(SystemLockManager::class)
                ->call('unlockSystem');

            $this->assertFalse(SystemLock::isLocked());
            $this->actingAs($admin)->get('/admin/dashboard')->assertOk();
            auth()->logout();
            $this->get('/login')->assertOk();

            // Verify existing data is completely intact
            $this->assertDatabaseHas('organizations', ['id' => $org->id, 'name' => 'Preserved Org']);
            $this->assertDatabaseHas('users', ['id' => $client->id, 'email' => $client->email]);
        }
    }

    public function test_emergency_bypass_token_can_unlock_without_active_session(): void
    {
        $result = SystemLock::lock(null, 'Locked for audit');
        $this->assertTrue(SystemLock::isLocked());

        // Invalid token is rejected and system stays locked
        $this->post('/system-unlock', ['token' => 'invalid-token-value'])
            ->assertSessionHasErrors('token');
        $this->assertTrue(SystemLock::isLocked());

        // Valid token restores operations
        $this->post('/system-unlock', ['token' => $result['bypass_token']])
            ->assertRedirect(route('landing'));

        $this->assertFalse(SystemLock::isLocked());
        $this->get('/login')->assertOk();
    }
}
