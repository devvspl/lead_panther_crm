<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\OrganizationDeliveryIssues;
use App\Models\{Organization, User, Project, Campaign, LeadSource, Lead, CreditWallet, LeadDeliveryPlan};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrganizationDeliveryIssuesTest extends TestCase
{
    use RefreshDatabase;
    public function test_generic_past_failure_does_not_claim_current_credit_or_configuration_problem(): void
    {
        [$org, $owner, $project, $campaign, $source] = $this->setupClient();
        $lead = Lead::factory()->create(['client_id' => $owner->id, 'campaign_id' => $campaign->id, 'lead_source_id' => $source->id,
            'status' => 'new', 'current_stage' => 'new', 'delivery_failed_at' => now(), 'delivered_at' => null,
            'delivery_error' => 'Delivery held: check organization status, reconciliation and available lead credits.']);
        $page = Livewire::test(OrganizationDeliveryIssues::class, ['organizationId' => $org->id])
            ->assertSee('does not identify the exact cause')->assertDontSee('Low Lead Credits')
            ->assertDontSee('Delivery held: check organization status');
        $lead->update(['delivered_at' => now()]);
        $page->call('$refresh')->assertDontSee('Lead Delivery Issues');
        CreditWallet::where('client_id', $owner->id)->update(['reconciled_at' => null]);
        $page->call('$refresh')->assertSee('Credit Reconciliation Required')->assertDontSee('Low Lead Credits');
    }
    private function setupClient(bool $withLead = true): array
    {
        Role::findOrCreate('Super Admin', 'web'); Role::findOrCreate('Builder/Developer', 'web');
        $admin = User::factory()->create(['status' => 'active']); $admin->assignRole('Super Admin');
        $this->actingAs($admin);
        $org = Organization::create(['name' => 'Delivery organization', 'status' => 'active']);
        $owner = User::factory()->create(['organization_id' => $org->id, 'status' => 'active']); $owner->assignRole('Builder/Developer');
        $project = Project::create(['client_id' => $owner->id, 'name' => 'Delivery project', 'status' => 'active', 'delivery_enabled' => true, 'lead_cost' => 2]);
        $source = LeadSource::create(['name' => 'Direct']);
        $campaign = Campaign::create(['name' => 'Delivery campaign', 'project_id' => $project->id, 'lead_source_id' => $source->id, 'status' => 'active']);
        CreditWallet::create(['client_id' => $owner->id, 'balance' => 100]);
        if ($withLead) Lead::factory()->create(['client_id' => $owner->id, 'campaign_id' => $campaign->id, 'lead_source_id' => $source->id, 'status' => 'new', 'current_stage' => 'new', 'delivered_at' => null, 'do_not_send_to_client' => false]);
        return [$org, $owner, $project, $campaign, $source];
    }
    public function test_only_actual_organization_issues_appear_and_clear_when_resolved(): void
    {
        [$org, $owner, $project, $campaign, $source] = $this->setupClient();
        $page = Livewire::test(OrganizationDeliveryIssues::class, ['organizationId' => $org->id])->assertDontSee('Lead Delivery Issues');
        CreditWallet::where('client_id', $owner->id)->update(['balance' => 1]);
        $lead = Lead::factory()->create(['client_id' => $owner->id, 'campaign_id' => $campaign->id, 'lead_source_id' => $source->id, 'delivery_failed_at' => now(), 'delivery_error' => 'Insufficient lead credits.', 'delivered_at' => null]);
        $page->call('$refresh')->assertSee('Low Lead Credits')->assertSee('Delivery Failed')->assertSee('Insufficient lead credits.')->assertDontSee('Configuration Cloning Pending');
        CreditWallet::where('client_id', $owner->id)->update(['balance' => 100]);
        $lead->update(['delivery_failed_at' => null, 'delivery_error' => null]);
        $page->call('$refresh')->assertDontSee('Lead Delivery Issues');
        $project->update(['delivery_enabled' => false]);
        $page->call('$refresh')->assertSee('Lead Allocation Paused')->assertDontSee('No Active Campaign Mapping');
    }
    public function test_plan_health_and_empty_queue_are_read_only(): void
    {
        [$org, $owner, $project, $campaign] = $this->setupClient(false);
        $plan = LeadDeliveryPlan::create(['organization_id' => $org->id, 'client_id' => $owner->id, 'project_id' => $project->id, 'campaign_id' => $campaign->id, 'state' => 'active', 'created_by' => auth()->id(), 'settings' => ['automatic' => true, 'daily_enabled' => false, 'frequency' => 'immediate', 'timezone' => 'Asia/Kolkata']]);
        $page = Livewire::test(OrganizationDeliveryIssues::class, ['organizationId' => $org->id])->assertSee('No Eligible Leads');
        $plan->update(['state' => 'paused']);
        $page->call('$refresh')->assertSee('Lead Allocation Paused')->assertDontSee('No Eligible Leads');
        $this->assertDatabaseCount('lead_delivery_runs', 0); $this->assertDatabaseCount('lead_delivery_items', 0);
    }
    public function test_other_organization_failures_are_hidden_and_non_admin_access_is_denied(): void
    {
        [$org, $owner, $project, $campaign, $source] = $this->setupClient();
        $other = Organization::create(['name' => 'Other', 'status' => 'active']);
        $otherOwner = User::factory()->create(['organization_id' => $other->id]);
        Lead::factory()->create(['client_id' => $otherOwner->id, 'lead_source_id' => $source->id, 'delivery_failed_at' => now(), 'delivery_error' => 'Other client private error']);
        Livewire::test(OrganizationDeliveryIssues::class, ['organizationId' => $org->id])->assertDontSee('Other client private error')->assertDontSee('Lead Delivery Issues');
        Livewire::actingAs($owner)->test(OrganizationDeliveryIssues::class, ['organizationId' => $org->id])->assertForbidden();
    }
}
