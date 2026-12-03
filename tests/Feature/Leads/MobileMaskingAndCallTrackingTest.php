<?php

namespace Tests\Feature\Leads;

use App\Livewire\Dashboard\DashboardShell;
use App\Livewire\Leads\CallTrackerModal;
use App\Livewire\Leads\LeadDetail;
use App\Livewire\Leads\LeadKanban;
use App\Models\Lead;
use App\Models\LeadCall;
use App\Models\LeadSource;
use App\Models\Organization;
use App\Models\User;
use App\Support\PhoneMasker;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MobileMaskingAndCallTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_number_is_masked_for_non_super_admin_and_unmasked_for_super_admin(): void
    {
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Builder/Developer', 'guard_name' => 'web']);

        $org = Organization::create(['name' => 'Test Builder', 'status' => 'active']);

        $superAdmin = User::factory()->create(['status' => 'active']);
        $superAdmin->assignRole('Super Admin');

        $builder = User::factory()->create(['organization_id' => $org->id, 'status' => 'active']);
        $builder->assignRole('Builder/Developer');

        $source = LeadSource::firstOrCreate(['name' => 'Meta']);
        $lead = Lead::create([
            'lead_code' => 'LP-2026-9001',
            'client_id' => $builder->id,
            'lead_source_id' => $source->id,
            'name' => 'Rahul Sharma',
            'mobile' => '+919876543245',
            'status' => 'new',
            'current_stage' => 'new',
            'delivered_at' => now(),
            'delivery_pending' => false,
        ]);

        // Unauthenticated context still masks mobile in toArray()
        $this->assertSame('+91 98XXXXXX45', $lead->toArray()['mobile']);

        // Builder / Client sees full unmasked number in HTML and toArray()
        $this->actingAs($builder);
        $this->assertSame('+919876543245', $lead->toArray()['mobile']);

        Livewire::test(LeadKanban::class)
            ->set('viewMode', 'table')
            ->assertSee('+919876543245');

        // Super Admin sees full unmasked number
        $this->actingAs($superAdmin);
        $this->assertSame('+919876543245', $lead->toArray()['mobile']);

        Livewire::test(LeadKanban::class)
            ->set('viewMode', 'table')
            ->assertSee('+919876543245');
    }

    public function test_click_start_end_and_cancel_call_lifecycle_and_multiple_attempts(): void
    {
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Builder/Developer', 'guard_name' => 'web']);

        $org = Organization::create(['name' => 'Test Builder', 'status' => 'active']);
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('Super Admin');

        $exec = User::factory()->create(['organization_id' => $org->id, 'status' => 'active']);
        $exec->assignRole('Builder/Developer');

        $source = LeadSource::firstOrCreate(['name' => 'Meta']);
        $lead = Lead::create([
            'lead_code' => 'LP-2026-9002',
            'client_id' => $exec->id,
            'lead_source_id' => $source->id,
            'assigned_to' => $exec->id,
            'name' => 'Priya Verma',
            'mobile' => '9876543210',
            'status' => 'new',
            'current_stage' => 'new',
            'delivered_at' => now(),
            'delivery_pending' => false,
        ]);

        $this->actingAs($exec);

        // 1. Click mobile number -> records 'clicked', does NOT mark started
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:29:50'));
        $component = Livewire::test(CallTrackerModal::class)
            ->call('open', $lead->id)
            ->assertSet('phase', 'confirm')
            ->assertSet('maskedPhone', '9876543210')
            ->assertSee('9876543210');

        $call1 = LeadCall::first();
        $this->assertNotNull($call1);
        $this->assertSame('clicked', $call1->status);
        $this->assertSame($org->id, $call1->organization_id);
        $this->assertNull($call1->started_at);

        // 2. Start Call -> records started_at & dispatches tel: dialer
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:30:00'));
        $component->call('startCall')
            ->assertSet('phase', 'active')
            ->assertDispatched('call-dialer-open', uri: 'tel:9876543210');

        $this->assertSame('started', $call1->fresh()->status);

        // 3. End Call -> records ended_at & calculates 5 minutes 42 seconds (342s)
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:35:42'));
        $component->call('endCall')
            ->assertSet('phase', 'completed')
            ->assertSet('completedDurationText', '5 minutes 42 seconds');

        $call1->refresh();
        $this->assertSame('completed', $call1->status);
        $this->assertSame(342, $call1->duration_seconds);

        // 4. Second attempt -> click and cancel
        Carbon::setTestNow(Carbon::parse('2026-12-03 11:00:00'));
        Livewire::test(CallTrackerModal::class)
            ->call('open', $lead->id)
            ->call('cancelCall');

        $this->assertSame(2, LeadCall::where('lead_id', $lead->id)->count());
        $this->assertSame('cancelled', LeadCall::latest('id')->first()->status);

        // 5. LeadDetail displays call history & total duration
        Livewire::test(LeadDetail::class)
            ->call('openLead', $lead->id, 'timeline')
            ->assertSee('Call Attempts: 2')
            ->assertSee('5 minutes 42 seconds');

        // 6. Super Admin User-wise Call Activity Report shows executive's call stats
        $this->actingAs($admin);
        Livewire::test(DashboardShell::class, ['role' => 'admin'])
            ->assertSee('User-wise Call Activity Report')
            ->assertSee($exec->name)
            ->assertSee('5 minutes 42 seconds');

        Carbon::setTestNow();
    }

    public function test_whatsapp_route_redirects_authorized_user_and_blocks_unauthorized(): void
    {
        Role::firstOrCreate(['name' => 'Builder/Developer', 'guard_name' => 'web']);
        $org1 = Organization::create(['name' => 'Org 1', 'status' => 'active']);
        $org2 = Organization::create(['name' => 'Org 2', 'status' => 'active']);

        $user1 = User::factory()->create(['organization_id' => $org1->id, 'status' => 'active']);
        $user1->assignRole('Builder/Developer');

        $user2 = User::factory()->create(['organization_id' => $org2->id, 'status' => 'active']);
        $user2->assignRole('Builder/Developer');

        $source = LeadSource::firstOrCreate(['name' => 'Meta']);
        $lead = Lead::create([
            'lead_code' => 'LP-2026-9003',
            'client_id' => $user1->id,
            'lead_source_id' => $source->id,
            'name' => 'Test Lead',
            'mobile' => '9876543210',
            'status' => 'new',
            'current_stage' => 'new',
            'delivered_at' => now(),
            'delivery_pending' => false,
        ]);

        $this->actingAs($user1)
            ->get(route('leads.whatsapp', $lead->id))
            ->assertRedirect('https://wa.me/919876543210');

        $this->actingAs($user2)
            ->get(route('leads.whatsapp', $lead->id))
            ->assertNotFound();
    }
}
