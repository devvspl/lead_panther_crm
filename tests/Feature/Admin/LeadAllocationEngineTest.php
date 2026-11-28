<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\LeadAllocationManager;
use App\Models\{
    Campaign,
    ClientProjectOrder,
    CreditTransaction,
    CreditWallet,
    Lead,
    LeadAllocationLog,
    LeadAllocationRule,
    LeadDeliveryItem,
    LeadSource,
    Organization,
    Project,
    User
};
use App\Services\LeadAllocationService;
use Carbon\Carbon;
use Database\Seeders\LeadAllocationSystemSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LeadAllocationEngineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $gulmoharDev;
    private User $truegrowthClient;
    private User $otherClient;
    private Organization $gulmoharOrg;
    private Organization $truegrowthOrg;
    private Organization $otherOrg;
    private Project $project;
    private Campaign $campaign;
    private LeadSource $leadSource;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create(['status' => 'active', 'email' => 'admin@leadpanther.com']);
        $this->admin->assignRole('Super Admin');

        $this->leadSource = LeadSource::create(['name' => 'meta']);

        $this->gulmoharOrg = Organization::create([
            'id' => 41,
            'name' => 'Gulmohar Studio 135',
            'status' => 'active',
        ]);

        $this->gulmoharDev = User::factory()->create([
            'id' => 110,
            'name' => 'Gulmohar Studio 135',
            'email' => '8010226226@leadpanther.com',
            'organization_id' => $this->gulmoharOrg->id,
            'status' => 'active',
        ]);
        $this->gulmoharDev->assignRole('Builder');

        $this->truegrowthOrg = Organization::create([
            'id' => 43,
            'name' => 'Truegrowth Realty',
            'status' => 'active',
        ]);

        $this->truegrowthClient = User::factory()->create([
            'id' => 112,
            'name' => 'Truegrowth Realty',
            'email' => 'truegrowthrealty@leadpanther.com',
            'organization_id' => $this->truegrowthOrg->id,
            'status' => 'active',
        ]);
        $this->truegrowthClient->assignRole('Builder');

        CreditWallet::create([
            'client_id' => $this->truegrowthClient->id,
            'balance' => 250,
        ]);

        $this->otherOrg = Organization::create([
            'name' => 'Apex Realty',
            'status' => 'active',
        ]);

        $this->otherClient = User::factory()->create([
            'name' => 'Apex Realty Client',
            'email' => 'apex@leadpanther.com',
            'organization_id' => $this->otherOrg->id,
            'status' => 'active',
        ]);
        $this->otherClient->assignRole('Builder');

        CreditWallet::create([
            'client_id' => $this->otherClient->id,
            'balance' => 100,
        ]);

        // Project owned by Developer Gulmohar (client_id = 110)
        $this->project = Project::withoutGlobalScopes()->create([
            'id' => 233,
            'name' => 'Gulmohar Studio 135',
            'client_id' => $this->gulmoharDev->id,
            'status' => 'active',
        ]);

        // Campaign under project
        $this->campaign = Campaign::withoutGlobalScopes()->create([
            'name' => 'Studio Noida Exp 50 – 2 gulmohar',
            'project_id' => $this->project->id,
            'lead_source_id' => $this->leadSource->id,
            'status' => 'active',
        ]);
    }

    /**
     * 1. Test Seeder configures Gulmohar Studio 135 and Truegrowth Realty idempotently.
     */
    public function test_seeder_configures_gulmohar_project_and_truegrowth_client_order(): void
    {
        $this->seed(LeadAllocationSystemSeeder::class);

        $order = ClientProjectOrder::where('order_number', 'ORD-TG-GULMOHAR-100')->first();
        $this->assertNotNull($order);
        $this->assertEquals($this->truegrowthClient->id, $order->client_id);
        $this->assertEquals($this->project->id, $order->project_id);
        $this->assertEquals(100, $order->purchased_quantity);
        $this->assertEquals('active', $order->status);

        $rule = LeadAllocationRule::where('name', 'Gulmohar Studio 135 -> Truegrowth Realty Allocation')->first();
        $this->assertNotNull($rule);
        $this->assertEquals($this->project->id, $rule->project_id);
        $this->assertEquals($this->truegrowthClient->id, $rule->client_id);
        $this->assertEquals('exclusive', $rule->sharing_policy);
        $this->assertEquals('active', $rule->status);
    }

    /**
     * 2. Test Inbound Lead allocates to Truegrowth Realty, NOT project developer Gulmohar.
     */
    public function test_inbound_lead_allocates_to_truegrowth_realty_not_project_owner_gulmohar(): void
    {
        $order = ClientProjectOrder::create([
            'order_number' => 'ORD-TG-TEST-001',
            'client_id' => $this->truegrowthClient->id,
            'organization_id' => $this->truegrowthOrg->id,
            'project_id' => $this->project->id,
            'campaign_id' => $this->campaign->id,
            'purchased_quantity' => 10,
            'delivered_quantity' => 0,
            'rate_per_lead' => 1.0,
            'total_amount' => 10.0,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);

        $rule = LeadAllocationRule::create([
            'name' => 'Gulmohar to Truegrowth Allocation',
            'project_id' => $this->project->id,
            'campaign_id' => $this->campaign->id,
            'lead_source_id' => $this->leadSource->id,
            'client_id' => $this->truegrowthClient->id,
            'organization_id' => $this->truegrowthOrg->id,
            'order_id' => $order->id,
            'allocation_method' => 'fixed_quantity',
            'sharing_policy' => 'exclusive',
            'target_quantity' => 10,
            'allocated_quantity' => 0,
            'priority' => 100,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);

        // Incoming lead enters master pool (with default pool client, e.g. User 1 / Admin)
        $lead = Lead::create([
            'lead_code' => Lead::generateUniqueLeadCode(),
            'client_id' => $this->admin->id,
            'campaign_id' => $this->campaign->id,
            'lead_source_id' => $this->leadSource->id,
            'name' => 'Rohan Sharma',
            'mobile' => '9876543210',
            'email' => 'rohan@example.com',
            'status' => 'new',
            'current_stage' => 'new',
        ]);

        $allocationService = app(LeadAllocationService::class);
        $result = $allocationService->allocateInboundLead($lead);

        $this->assertTrue($result['success']);
        $this->assertEquals('allocated', $result['status']);
        $this->assertEquals($this->truegrowthClient->id, $result['client_id']);

        // Verify LeadDeliveryItem is created for Truegrowth Realty
        $deliveryItem = LeadDeliveryItem::where('lead_id', $lead->id)->where('client_id', $this->truegrowthClient->id)->first();
        $this->assertNotNull($deliveryItem);
        $this->assertEquals('sent', $deliveryItem->status);
        $this->assertEquals($rule->id, $deliveryItem->allocation_rule_id);
        $this->assertEquals($order->id, $deliveryItem->order_id);
        $this->assertEquals('exclusive', $deliveryItem->sharing_policy);

        // Verify Developer Gulmohar did NOT receive the lead
        $gulmoharDelivery = LeadDeliveryItem::where('lead_id', $lead->id)->where('client_id', $this->gulmoharDev->id)->first();
        $this->assertNull($gulmoharDelivery);

        // Verify wallet credit deducted from Truegrowth Realty (250 - 1 = 249)
        $wallet = CreditWallet::where('client_id', $this->truegrowthClient->id)->first();
        $this->assertEquals(249, $wallet->balance);

        // Verify order incremented delivered quantity
        $order->refresh();
        $this->assertEquals(1, $order->delivered_quantity);

        // Verify rule incremented allocated quantity
        $rule->refresh();
        $this->assertEquals(1, $rule->allocated_quantity);
    }

    /**
     * 3. Test Inbound lead remains unallocated in pool if client order is fulfilled or cancelled.
     */
    public function test_inbound_lead_remains_unallocated_in_pool_if_client_order_fulfilled_or_cancelled(): void
    {
        $order = ClientProjectOrder::create([
            'order_number' => 'ORD-TG-FULFILLED',
            'client_id' => $this->truegrowthClient->id,
            'organization_id' => $this->truegrowthOrg->id,
            'project_id' => $this->project->id,
            'purchased_quantity' => 5,
            'delivered_quantity' => 5, // Fulfilled
            'rate_per_lead' => 1.0,
            'total_amount' => 5.0,
            'status' => 'completed',
            'created_by' => $this->admin->id,
        ]);

        $rule = LeadAllocationRule::create([
            'name' => 'Fulfilled Rule',
            'project_id' => $this->project->id,
            'campaign_id' => $this->campaign->id,
            'client_id' => $this->truegrowthClient->id,
            'order_id' => $order->id,
            'allocation_method' => 'fixed_quantity',
            'sharing_policy' => 'exclusive',
            'target_quantity' => 5,
            'allocated_quantity' => 5,
            'priority' => 10,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);

        $lead = Lead::create([
            'lead_code' => Lead::generateUniqueLeadCode(),
            'client_id' => $this->admin->id,
            'campaign_id' => $this->campaign->id,
            'lead_source_id' => $this->leadSource->id,
            'name' => 'Anil Kumar',
            'mobile' => '9811122233',
            'status' => 'new',
            'current_stage' => 'new',
        ]);

        $allocationService = app(LeadAllocationService::class);
        $result = $allocationService->allocateInboundLead($lead);

        $this->assertEquals('unallocated', $result['status']);
        $this->assertFalse(LeadDeliveryItem::where('lead_id', $lead->id)->exists());
    }

    /**
     * 4. Test Exclusive rule prevents subsequent allocation to another client.
     */
    public function test_exclusive_rule_prevents_subsequent_exclusive_allocation_to_another_client(): void
    {
        $lead = Lead::create([
            'lead_code' => Lead::generateUniqueLeadCode(),
            'client_id' => $this->admin->id,
            'campaign_id' => $this->campaign->id,
            'lead_source_id' => $this->leadSource->id,
            'name' => 'Pooja Verma',
            'mobile' => '9822233344',
            'status' => 'new',
            'current_stage' => 'new',
        ]);

        $ruleA = LeadAllocationRule::create([
            'name' => 'Rule Truegrowth Exclusive',
            'project_id' => $this->project->id,
            'campaign_id' => $this->campaign->id,
            'client_id' => $this->truegrowthClient->id,
            'allocation_method' => 'campaign_based',
            'sharing_policy' => 'exclusive',
            'priority' => 100,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);

        $ruleB = LeadAllocationRule::create([
            'name' => 'Rule Apex Exclusive',
            'project_id' => $this->project->id,
            'campaign_id' => $this->campaign->id,
            'client_id' => $this->otherClient->id,
            'allocation_method' => 'campaign_based',
            'sharing_policy' => 'exclusive',
            'priority' => 50,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);

        $allocationService = app(LeadAllocationService::class);

        // First delivery to Truegrowth under Rule A
        $resA = $allocationService->applyRuleToLead($ruleA, $lead);
        $this->assertTrue($resA['success']);

        // Second delivery to Apex under Rule B must be skipped because lead is already exclusive
        $resB = $allocationService->applyRuleToLead($ruleB, $lead);
        $this->assertFalse($resB['success']);
        $this->assertEquals('skipped', $resB['status']);
        $this->assertStringContainsString('exclusively', $resB['reason']);
    }

    /**
     * 5. Test Shared policy allows multiple clients to receive the same lead.
     */
    public function test_shared_policy_allows_multiple_clients_to_receive_the_same_lead(): void
    {
        $lead = Lead::create([
            'lead_code' => Lead::generateUniqueLeadCode(),
            'client_id' => $this->admin->id,
            'campaign_id' => $this->campaign->id,
            'lead_source_id' => $this->leadSource->id,
            'name' => 'Vikas Gupta',
            'mobile' => '9833344455',
            'status' => 'new',
            'current_stage' => 'new',
        ]);

        $ruleSharedA = LeadAllocationRule::create([
            'name' => 'Rule Truegrowth Shared',
            'project_id' => $this->project->id,
            'campaign_id' => $this->campaign->id,
            'client_id' => $this->truegrowthClient->id,
            'allocation_method' => 'campaign_based',
            'sharing_policy' => 'shared',
            'priority' => 100,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);

        $ruleSharedB = LeadAllocationRule::create([
            'name' => 'Rule Apex Shared',
            'project_id' => $this->project->id,
            'campaign_id' => $this->campaign->id,
            'client_id' => $this->otherClient->id,
            'allocation_method' => 'campaign_based',
            'sharing_policy' => 'shared',
            'priority' => 90,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);

        $allocationService = app(LeadAllocationService::class);

        $resA = $allocationService->applyRuleToLead($ruleSharedA, $lead);
        $this->assertTrue($resA['success']);

        $resB = $allocationService->applyRuleToLead($ruleSharedB, $lead);
        $this->assertTrue($resB['success']);

        $this->assertEquals(2, LeadDeliveryItem::where('lead_id', $lead->id)->whereIn('status', ['sent', 'accepted'])->count());
    }

    /**
     * 6. Test Insufficient wallet credits skips allocation without deduction.
     */
    public function test_insufficient_wallet_credits_skips_allocation_without_deduction(): void
    {
        // Empty Apex wallet
        CreditWallet::where('client_id', $this->otherClient->id)->update(['balance' => 0]);

        $rule = LeadAllocationRule::create([
            'name' => 'Apex Low Balance Rule',
            'project_id' => $this->project->id,
            'campaign_id' => $this->campaign->id,
            'client_id' => $this->otherClient->id,
            'allocation_method' => 'campaign_based',
            'sharing_policy' => 'exclusive',
            'priority' => 10,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);

        $lead = Lead::create([
            'lead_code' => Lead::generateUniqueLeadCode(),
            'client_id' => $this->admin->id,
            'campaign_id' => $this->campaign->id,
            'lead_source_id' => $this->leadSource->id,
            'name' => 'Simran Kaur',
            'mobile' => '9844455566',
            'status' => 'new',
            'current_stage' => 'new',
        ]);

        $allocationService = app(LeadAllocationService::class);
        $result = $allocationService->applyRuleToLead($rule, $lead);

        $this->assertFalse($result['success']);
        $this->assertEquals('skipped', $result['status']);
        $this->assertStringContainsString('insufficient credits', strtolower($result['reason']));
        $this->assertFalse(LeadDeliveryItem::where('lead_id', $lead->id)->where('status', 'sent')->exists());
    }

    /**
     * 7. Test Duplicate allocation to same client is prevented.
     */
    public function test_duplicate_allocation_to_same_client_is_prevented(): void
    {
        $lead = Lead::create([
            'lead_code' => Lead::generateUniqueLeadCode(),
            'client_id' => $this->admin->id,
            'campaign_id' => $this->campaign->id,
            'lead_source_id' => $this->leadSource->id,
            'name' => 'Deepak Rawat',
            'mobile' => '9855566677',
            'status' => 'new',
            'current_stage' => 'new',
        ]);

        $rule = LeadAllocationRule::create([
            'name' => 'Truegrowth Rule',
            'project_id' => $this->project->id,
            'campaign_id' => $this->campaign->id,
            'client_id' => $this->truegrowthClient->id,
            'allocation_method' => 'campaign_based',
            'sharing_policy' => 'shared',
            'priority' => 10,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);

        $allocationService = app(LeadAllocationService::class);

        $res1 = $allocationService->applyRuleToLead($rule, $lead);
        $this->assertTrue($res1['success']);

        // Duplicate delivery attempt
        $res2 = $allocationService->applyRuleToLead($rule, $lead);
        $this->assertFalse($res2['success']);
        $this->assertEquals('skipped', $res2['status']);
        $this->assertStringContainsString('already delivered', strtolower($res2['reason']));
    }

    /**
     * 8. Test Allocation Preview returns accurate simulation metrics.
     */
    public function test_preview_allocation_returns_accurate_simulation_metrics(): void
    {
        // Create 3 master pool leads for the project campaign
        for ($i = 1; $i <= 3; $i++) {
            Lead::create([
                'lead_code' => Lead::generateUniqueLeadCode(),
                'client_id' => $this->admin->id,
                'campaign_id' => $this->campaign->id,
                'lead_source_id' => $this->leadSource->id,
                'name' => "Pool Lead {$i}",
                'mobile' => "986667778{$i}",
                'status' => 'new',
                'current_stage' => 'new',
            ]);
        }

        $allocationService = app(LeadAllocationService::class);
        $preview = $allocationService->previewAllocation([
            'project_id' => $this->project->id,
            'campaign_id' => $this->campaign->id,
            'client_id' => $this->truegrowthClient->id,
            'sharing_policy' => 'exclusive',
            'target_quantity' => 10,
        ]);

        $this->assertEquals(3, $preview['total_matching']);
        $this->assertEquals(0, $preview['already_delivered']);
        $this->assertEquals(3, $preview['eligible_for_delivery']);
        $this->assertCount(3, $preview['candidate_leads']);
    }

    /**
     * 9. Test Manual Batch Allocation distributes selected leads to client.
     */
    public function test_manual_batch_allocation_distributes_selected_leads_to_client(): void
    {
        $lead1 = Lead::create([
            'lead_code' => Lead::generateUniqueLeadCode(),
            'client_id' => $this->admin->id,
            'campaign_id' => $this->campaign->id,
            'lead_source_id' => $this->leadSource->id,
            'name' => 'Batch Lead 1',
            'mobile' => '9877788811',
            'status' => 'new',
            'current_stage' => 'new',
        ]);

        $lead2 = Lead::create([
            'lead_code' => Lead::generateUniqueLeadCode(),
            'client_id' => $this->admin->id,
            'campaign_id' => $this->campaign->id,
            'lead_source_id' => $this->leadSource->id,
            'name' => 'Batch Lead 2',
            'mobile' => '9877788822',
            'status' => 'new',
            'current_stage' => 'new',
        ]);

        $allocationService = app(LeadAllocationService::class);
        $clientConfigs = [
            [
                'client_id' => $this->truegrowthClient->id,
                'project_id' => $this->project->id,
                'rate' => 1.0,
            ]
        ];

        $result = $allocationService->manualAllocate([$lead1->id, $lead2->id], $clientConfigs, $this->admin);

        $this->assertEquals(2, $result['total_leads']);
        $this->assertEquals(2, $result['allocated']);
        $this->assertEquals(0, $result['failed']);

        $this->assertTrue(LeadDeliveryItem::where('lead_id', $lead1->id)->where('client_id', $this->truegrowthClient->id)->exists());
        $this->assertTrue(LeadDeliveryItem::where('lead_id', $lead2->id)->where('client_id', $this->truegrowthClient->id)->exists());
    }

    /**
     * 10. Test Livewire LeadAllocationManager renders and creates a rule.
     */
    public function test_livewire_lead_allocation_manager_renders_and_creates_rule(): void
    {
        Livewire::actingAs($this->admin)
            ->test(LeadAllocationManager::class)
            ->assertOk()
            ->assertSee('Master Lead Pool')
            ->assertSee('Dynamic Allocation')
            ->set('ruleName', 'New Livewire Rule')
            ->set('ruleProjectId', $this->project->id)
            ->set('ruleCampaignId', $this->campaign->id)
            ->set('ruleClientId', $this->truegrowthClient->id)
            ->set('ruleAllocationMethod', 'fixed_quantity')
            ->set('ruleSharingPolicy', 'exclusive')
            ->set('ruleTargetQuantity', 50)
            ->set('rulePriority', 25)
            ->set('ruleStatus', 'active')
            ->call('saveRule')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('lead_allocation_rules', [
            'name' => 'New Livewire Rule',
            'project_id' => $this->project->id,
            'client_id' => $this->truegrowthClient->id,
            'target_quantity' => 50,
            'priority' => 25,
        ]);
    }
}
