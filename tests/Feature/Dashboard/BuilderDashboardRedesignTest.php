<?php

namespace Tests\Feature\Dashboard;

use App\Livewire\Dashboard\DashboardShell;
use App\Models\Booking;
use App\Models\Campaign;
use App\Models\ChannelPartner;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadQualityFeedback;
use App\Models\LeadSource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectUnit;
use App\Models\SalesTeam;
use App\Models\SalesTeamMember;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BuilderDashboardRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Super Admin', 'Builder/Developer', 'Team Leader', 'Executive', 'Channel Partner'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_builder_dashboard_renders_all_phase1_sections_with_dynamic_data_and_drilldowns(): void
    {
        $org = Organization::create(['name' => 'Dholera Developers', 'status' => 'active']);
        $builder = User::factory()->create(['organization_id' => $org->id, 'name' => 'Builder Admin', 'status' => 'active']);
        $builder->assignRole('Builder/Developer');

        $tl = User::factory()->create(['organization_id' => $org->id, 'name' => 'Amit Sharma', 'status' => 'active']);
        $tl->assignRole('Team Leader');

        $exec = User::factory()->create(['organization_id' => $org->id, 'name' => 'Neha Verma', 'status' => 'active']);
        $exec->assignRole('Executive');

        $team = SalesTeam::create([
            'ownable_type' => Organization::class,
            'ownable_id' => $org->id,
            'name' => 'Direct Team A',
            'leader_id' => $tl->id,
        ]);
        SalesTeamMember::create(['sales_team_id' => $team->id, 'user_id' => $exec->id, 'role' => 'executive', 'is_active' => true]);

        $projectA = Project::create(['client_id' => $builder->id, 'name' => 'Dholera Residency', 'status' => 'active']);
        $projectB = Project::create(['client_id' => $builder->id, 'name' => 'Noida Greens', 'status' => 'active']);

        ProjectUnit::create(['project_id' => $projectA->id, 'unit_number' => 'A-102', 'type' => '3 BHK', 'price' => 15000000, 'status' => 'available']);
        $unitA = ProjectUnit::create(['project_id' => $projectA->id, 'unit_number' => 'A-101', 'type' => '3 BHK', 'price' => 15000000, 'status' => 'booked']);

        $cp = ChannelPartner::create(['organization_id' => $org->id, 'project_id' => $projectA->id, 'name' => 'Prime Realty', 'status' => 'active']);

        $directSrc = LeadSource::firstOrCreate(['name' => 'Website']);
        $cpSrc = LeadSource::firstOrCreate(['name' => 'Channel Partner']);

        $campA = Campaign::create(['project_id' => $projectA->id, 'lead_source_id' => $directSrc->id, 'name' => 'Camp A', 'status' => 'active']);
        $campB = Campaign::create(['project_id' => $projectB->id, 'lead_source_id' => $cpSrc->id, 'name' => 'Camp B', 'status' => 'active']);

        $lead1 = Lead::withoutGlobalScopes()->create([
            'lead_code' => 'LP-BLD-001',
            'client_id' => $builder->id,
            'campaign_id' => $campA->id,
            'lead_source_id' => $directSrc->id,
            'name' => 'Lead One',
            'mobile' => '9876543210',
            'status' => 'booking',
            'current_stage' => 'booking',
            'assigned_to' => $exec->id,
            'delivery_pending' => false,
        ]);
        SiteVisit::create(['lead_id' => $lead1->id, 'visit_date' => now()->addDay(), 'executive_id' => $exec->id]);
        Booking::create(['lead_id' => $lead1->id, 'project_unit_id' => $unitA->id, 'booking_amount' => 15000000, 'booked_at' => now(), 'status' => 'confirmed']);
        Followup::create(['lead_id' => $lead1->id, 'assigned_to' => $exec->id, 'created_by' => $builder->id, 'due_at' => now(), 'status' => 'pending', 'type' => 'call']);
        LeadQualityFeedback::create([
            'lead_id' => $lead1->id,
            'organization_id' => $org->id,
            'user_id' => $exec->id,
            'project_id' => $projectA->id,
            'type' => 'booking_done',
            'category' => 'positive',
        ]);

        Lead::withoutGlobalScopes()->create([
            'lead_code' => 'LP-BLD-002',
            'client_id' => $builder->id,
            'campaign_id' => $campB->id,
            'lead_source_id' => $cpSrc->id,
            'name' => 'Lead Two',
            'mobile' => '9876543211',
            'status' => 'qualified',
            'current_stage' => 'qualified',
            'assigned_to' => $tl->id,
            'delivery_pending' => false,
        ]);

        // Verify Builder Dashboard renders with existing CRM theme (no dark sidebar override)
        $this->actingAs($builder)
            ->get('/builder/dashboard')
            ->assertOk()
            ->assertDontSee('--theme-active-menu-bg: #2563EB', false)
            ->assertSee('Builder Dashboard');

        // Verify Livewire component dynamic metrics, Phase 1 sections, and filters
        $component = Livewire::actingAs($builder)
            ->test(DashboardShell::class, ['role' => 'builder'])
            ->assertSee('Builder Dashboard')
            ->assertSee('Total Leads')
            ->assertSee('Qualified Leads')
            ->assertSee('Site Visits')
            ->assertSee('Total Bookings')
            ->assertSee('Booking Value')
            ->assertSee('Conversion Rate')
            ->assertSee('Direct vs Channel Partner')
            ->assertSee('Lead Journey Funnel')
            ->assertDontSee('Lead Source Performance')
            ->assertSee('Direct Sales Team')
            ->assertSee('Channel Partner Performance')
            ->assertSee('Project-wise Performance')
            ->assertSee('Lead Panther Lead Distribution')
            ->assertSee('Lead Quality')
            ->assertSee('Dholera Residency')
            ->assertSee('Noida Greens')
            ->assertSee('Prime Realty')
            ->assertSee('Amit Sharma')
            ->assertSee('Actionable Alerts')
            ->assertSee('Upcoming & Due');

        $data = $component->instance()->getBuilderDashboardDataProperty();
        $this->assertSame(2, $data['kpis']['total_leads']['value']);
        $this->assertSame(2, $data['kpis']['qualified_leads']['value']);
        $this->assertSame(1, $data['kpis']['site_visits']['value']);
        $this->assertSame(1, $data['kpis']['bookings']['value']);
        $this->assertSame('₹1.5Cr', $data['kpis']['booking_value']['formatted']);
        $this->assertSame(50.0, $data['kpis']['conversion_rate']['value']);
        $this->assertSame(1, $data['quality_overview']['direct']['positive']);
        $this->assertSame(2, $data['lead_distribution']['total_delivered']);

        // TL Drill-down
        $component->call('openBuilderTlDrilldown', $tl->id)
            ->assertSee('Sales Executives')
            ->assertSee('Neha Verma');
        $component->call('closeBuilderTlDrilldown');

        // Channel Partner Drill-down
        $component->call('openBuilderPartnerDrilldown', $cp->id)
            ->assertSee('Channel Partner Performance Summary')
            ->assertSee('Prime Realty');
        $component->call('closeBuilderPartnerDrilldown');

        // Filter by Project A & Quarterly range
        $component->set('filterProjectId', $projectA->id)->set('dateRange', 'quarterly');
        $filtered = $component->instance()->getBuilderDashboardDataProperty();
        $this->assertSame(1, $filtered['kpis']['total_leads']['value']);
        $this->assertSame(1, $filtered['kpis']['bookings']['value']);
    }

    public function test_super_admin_dashboard_does_not_receive_builder_dark_sidebar_override(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('Super Admin');

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertDontSee('--theme-active-menu-bg: #2563EB', false);
    }
}
