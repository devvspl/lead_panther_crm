<?php

namespace Tests\Feature\Dashboard;

use App\Livewire\Dashboard\DashboardShell;
use App\Models\CreditTransaction;
use App\Models\CreditWallet;
use App\Models\Invoice;
use App\Models\LeadDeliveryItem;
use App\Models\LeadDeliveryPlan;
use App\Models\MetaAdAccount;
use App\Models\MetaAdRecord;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SuperAdminCeoCommandCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_ceo_command_center_calculates_sales_collections_renewals_and_profitability(): void
    {
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Builder/Developer', 'guard_name' => 'web']);

        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('Super Admin');

        $org = Organization::create([
            'name' => 'Apex Realty Group',
            'status' => 'active',
            'lead_cost' => 500,
        ]);

        $clientUser = User::factory()->create([
            'organization_id' => $org->id,
            'status' => 'active',
        ]);
        $clientUser->assignRole('Builder/Developer');

        $project = Project::create([
            'client_id' => $clientUser->id,
            'name' => 'Apex Noida Plots',
            'location' => 'Noida',
            'property_type' => 'Residential Plots',
            'status' => 'active',
            'lead_cost' => 500,
        ]);

        // 100 purchased leads, 10 remaining => 90% completion (Urgent Renewal)
        CreditWallet::create([
            'client_id' => $clientUser->id,
            'balance' => 10,
            'opening_balance' => 0,
        ]);

        CreditTransaction::create([
            'client_id' => $clientUser->id,
            'transaction_type' => 'recharge',
            'credit_before' => 0,
            'credit_used' => 100,
            'credit_after' => 100,
            'created_at' => now()->subDays(2),
        ]);

        \App\Models\RechargeRequest::create([
            'client_id' => $clientUser->id,
            'amount' => 100,
            'approved_quantity' => 100,
            'status' => 'approved',
            'requested_at' => now()->subDays(2),
            'approved_at' => now()->subDays(2)->toDateTimeString(),
        ]);

        $plan = LeadDeliveryPlan::create([
            'organization_id' => $org->id,
            'created_by' => $admin->id,
            'client_id' => $clientUser->id,
            'project_id' => $project->id,
            'settings' => ['daily_limit' => 20],
            'state' => 'active',
        ]);

        // Invoice 1: 118,000 total (100,000 excl. GST), 50,000 collected, 68,000 overdue
        $inv1 = new Invoice();
        $inv1->client_id = $clientUser->id;
        $inv1->invoice_number = 'INV-1001';
        $inv1->amount = 118000;
        $inv1->due_date = Carbon::yesterday()->toDateString();
        $inv1->status = 'partial';
        $inv1->save();

        DB::table('payments_received')->insert([
            'invoice_id' => $inv1->id,
            'amount' => 50000,
            'method' => 'bank_transfer',
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Meta Ads Spend: 25,000
        $portalAccount = \App\Models\PortalAccount::create([
            'name' => 'Meta Ads',
            'type' => 'meta',
            'credentials_ref' => 'meta_test',
            'status' => 'active',
            'health_status' => 'healthy',
        ]);

        $metaAccount = MetaAdAccount::create([
            'portal_account_id' => $portalAccount->id,
            'ad_account_id' => 'act_123',
            'name' => 'Lead Panther Meta',
            'status' => 'active',
        ]);

        MetaAdRecord::create([
            'meta_ad_account_id' => $metaAccount->id,
            'ad_account_id' => 'act_123',
            'kind' => 'insight',
            'remote_id' => 'ins_1',
            'report_date' => now()->toDateString(),
            'project_id' => $project->id,
            'data' => ['spend' => '25000'],
            'synced_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(DashboardShell::class, ['role' => 'admin'])
            ->assertStatus(200)
            ->assertSee('CEO Command Center')
            ->assertSee('ceoSalesRenewalTrendChart')->assertSee('ceoRevenueBreakdownChart')
            ->assertSee('ceoLeadFunnelChart')->assertSee('ceoLeadQualityDonutChart')
            ->assertSee('ceoLocationChart')->assertSee('ceoRenewalHealthChart')
            ->assertSee('Total Revenue')
            ->assertSee('New Sales')
            ->assertSee('Renewals')
            ->assertSee('Upcoming Payments')
            ->assertSee('Lead Issues')
            ->assertSee('Overall Lead Quality')
            ->assertSee('Sales &amp; Renewal Trend', false)
            ->assertSee('Revenue Breakdown')
            ->assertSee('Lead Funnel &amp; Conversion', false)
            ->assertSee('Lead Quality Analysis')
            ->assertSee('Top Buyers / Clients')
            ->assertSee('Top Properties / Projects')
            ->assertSee('Top Locations')
            ->assertSee('Client Renewal Health')
            ->assertSee('Payments Overview')
            ->assertSee('Action Center')
            ->assertSee('Apex Realty Group')
            ->assertSee('1.18 L')
            ->assertSee('50,000')
            ->assertSee('68,000')
            ->assertDontSee('Lead Orders &amp; Delivery Control', false)
            ->assertDontSee('Smart Renewal Management')
            ->assertDontSee('CEO Profitability Overview')
            ->assertDontSee('Core Integration Status')
            ->assertDontSee('User-wise Call Activity Report')
            ->assertDontSee('Key Metrics');

        $start = now()->startOfMonth(); $end = now()->endOfMonth();
        $payload = app(\App\Services\SuperAdminCeoService::class)->build($start, $end, $start->copy()->subMonth(), $start->copy()->subSecond(), 'prior month');
        $this->assertEquals(118000, array_sum($payload['chart_data']['sales_renewal_trend']['total_revenue']));
        $this->assertEquals(118000, array_sum(array_column($payload['chart_data']['revenue_breakdown'], 'amount')));
        $this->assertSame(1, $payload['chart_data']['renewal_health']['eligible']);
    }

    public function test_chart_component_uses_livewire_isolated_canvas_and_real_empty_state(): void
    {
        $config = ['type' => 'doughnut', 'data' => ['labels' => ['Positive', 'Pending'], 'datasets' => [['label' => 'Leads', 'data' => [0, 0]]]]];
        $html = \Illuminate\Support\Facades\Blade::render('<x-ui.dashboard-chart id="empty-quality" :config="$config" label="Lead quality" :has-data="false" />', ['config' => $config]);
        $this->assertStringContainsString('No data for the selected filters', $html);
        $this->assertStringContainsString('wire:ignore', $html);
        $this->assertStringContainsString('lp:chartjs-ready', $html);
        $this->assertStringContainsString('destroy()', $html);
        $this->assertStringContainsString('aria-label="Lead quality"', $html);
    }
}
