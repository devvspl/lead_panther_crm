<?php

namespace Tests\Feature;

use App\Livewire\Leads\{LeadQualityForm, LeadKanban};
use App\Livewire\Admin\LeadQualityReview;
use App\Models\{User, Organization, Lead, LeadSource, LeadQualityFeedback, GeneralSetting};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeadQualityFeedbackTest extends TestCase
{
    use RefreshDatabase;
    public function test_quick_feedback_shortcuts_history_and_save_next_respect_authorization(): void
    {
        $owner = $this->user('Builder/Developer');
        $older = $this->lead($owner);
        $stranger = $this->user('Builder/Developer'); $inaccessible = $this->lead($stranger);
        $current = $this->lead($owner);
        $form = Livewire::actingAs($owner)->test(LeadQualityForm::class)->call('open', $current->id)
            ->assertSee('Quick Lead Feedback')->assertSee($current->name)
            ->call('selectOutcome', 'site_deal')->assertSet('category', 'positive')->assertSet('type', 'site_visit_scheduled')
            ->call('setFollowup', 1)->assertSet('nextFollowupDate', now()->addDay()->format('Y-m-d'))
            ->set('remarks', 'Arrange visit')->call('submitAndNext')->assertSet('leadId', $older->id)->assertSet('showModal', true);
        $this->assertDatabaseHas('lead_quality_feedbacks', ['lead_id' => $current->id, 'type' => 'site_visit_scheduled', 'remarks' => 'Arrange visit']);
        $this->assertDatabaseMissing('lead_quality_feedbacks', ['lead_id' => $inaccessible->id]);
        $form->call('selectOutcome', 'no_response')->assertSet('category', 'call_response')->assertSet('type', 'ringing_not_responding')
            ->call('submitAndNext')->assertSet('showModal', false);
        $form->call('open', $current->id)->call('viewHistory')->assertSet('showModal', false)
            ->assertDispatched('open-lead-detail', id: $current->id, tab: 'quality');
        $this->assertDatabaseCount('followups', 0);
    }
    private function user(string $role, ?Organization $org = null): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create(['organization_id' => ($org ?? Organization::create(['name' => $role, 'status' => 'active']))->id, 'status' => 'active']);
        $user->assignRole($role);
        return $user;
    }
    private function lead(User $owner, ?User $assignee = null): Lead
    {
        $source = LeadSource::firstOrCreate(['name' => 'Direct']);
        return Lead::factory()->create(['client_id' => $owner->id, 'assigned_to' => $assignee?->id, 'lead_source_id' => $source->id,
            'current_stage' => 'assigned', 'status' => 'assigned', 'internal_processing_pending' => false, 'delivery_pending' => false]);
    }
    public function test_builder_updates_keep_history_and_do_not_change_workflow(): void
    {
        $builder = $this->user('Builder/Developer'); $lead = $this->lead($builder);
        $form = Livewire::actingAs($builder)->test(LeadQualityForm::class)->call('open', $lead->id)
            ->set('category', 'positive')->set('type', 'interested')->set('remarks', 'Customer requested information')->call('submit')->assertDispatched('lead-updated');
        $this->assertDatabaseCount('lead_quality_feedbacks', 1);
        $form->call('open', $lead->id)->assertSet('type', 'interested')->set('category', 'negative')->set('type', 'budget_mismatch')->call('submit');
        $this->assertDatabaseCount('lead_quality_feedbacks', 2);
        $form->call('open', $lead->id)->call('submit');
        $this->assertDatabaseCount('lead_quality_feedbacks', 3);
        $this->assertSame('assigned', $lead->fresh()->current_stage);
        $this->assertDatabaseCount('followups', 0);
        $this->assertSame('Budget Mismatch', $lead->fresh()->quality_feedback_label);
        GeneralSetting::setValue($builder->id, 'leads_view_mode', 'table');
        Livewire::actingAs($builder)->test(LeadKanban::class)->assertSee('Budget Mismatch')
            ->set('qualityFilter', 'interested')->assertDontSee($lead->name)
            ->set('qualityFilter', 'budget_mismatch')->assertSee($lead->name)
            ->set('qualityCategoryFilter', 'positive')->assertSet('qualityFilter', '')->assertDontSee($lead->name)
            ->set('qualityCategoryFilter', 'negative')->assertSee($lead->name);
    }
    public function test_super_admin_and_other_organization_cannot_submit(): void
    {
        $builder = $this->user('Builder/Developer'); $lead = $this->lead($builder);
        Livewire::actingAs($this->user('Super Admin'))->test(LeadQualityForm::class)->call('open', $lead->id)->assertForbidden();
        Livewire::actingAs($this->user('Builder/Developer'))->test(LeadQualityForm::class)->call('open', $lead->id)->assertNotFound();
        $this->assertDatabaseCount('lead_quality_feedbacks', 0);
    }
    public function test_executive_scope_validation_and_reauthorization(): void
    {
        $owner = $this->user('Builder/Developer'); $exec = $this->user('Sales Executive', $owner->organization);
        $lead = $this->lead($owner, $exec); $other = $this->lead($owner);
        $form = Livewire::actingAs($exec)->test(LeadQualityForm::class)->call('open', $lead->id)
            ->set('type', 'invalid')->call('submit')->assertHasErrors('type')
            ->set('category', 'positive')->set('type', 'converted')->set('remarks', str_repeat('x', 2001))->call('submit')->assertHasErrors('remarks');
        $lead->update(['assigned_to' => null]);
        $form->set('remarks', 'Done')->call('submit')->assertNotFound();
        Livewire::actingAs($exec)->test(LeadQualityForm::class)->call('open', $other->id)->assertNotFound();
    }
    public function test_review_is_super_admin_only_with_history_filters_and_export(): void
    {
        $builder = $this->user('Builder/Developer'); $lead = $this->lead($builder);
        Livewire::actingAs($builder)->test(LeadQualityForm::class)->call('open', $lead->id)->set('category', 'invalid')->set('type', 'wrong_number')->set('remarks', 'Historic review')->call('submit');
        Livewire::actingAs($builder)->test(LeadQualityReview::class)->assertForbidden();
        $admin = $this->user('Super Admin');
        Livewire::actingAs($admin)->test(LeadQualityReview::class)->assertSee('Historic review')
            ->set('columnFilters.type', 'interested')->assertDontSee('Historic review')
            ->set('columnFilters.type', 'wrong_number')->assertSee('Historic review')
            ->call('exportExcel')->assertFileDownloaded('Lead_Quality_Feedback.xlsx');
        $this->actingAs($admin)->get(route('admin.lead-quality-feedback'))->assertOk();
    }

    public function test_team_leader_can_only_assess_their_teams_leads(): void
    {
        $owner = $this->user('Builder/Developer');
        $leader = $this->user('Team Leader', $owner->organization);
        $exec = $this->user('Sales Executive', $owner->organization);
        \Spatie\Permission\Models\Permission::findOrCreate('view-team-leads', 'web');
        $leader->givePermissionTo('view-team-leads');
        $team = \App\Models\SalesTeam::create(['name' => 'Quality team', 'ownable_type' => Organization::class, 'ownable_id' => $owner->organization_id, 'leader_id' => $leader->id]);
        \App\Models\SalesTeamMember::create(['sales_team_id' => $team->id, 'user_id' => $exec->id, 'is_active' => true]);
        $lead = $this->lead($owner, $exec); $other = $this->lead($owner);
        Livewire::actingAs($leader)->test(LeadQualityForm::class)->call('open', $lead->id)->set('category', 'positive')->set('type', 'site_visit_done')->call('submit');
        $this->assertDatabaseHas('lead_quality_feedbacks', ['lead_id' => $lead->id, 'team_id' => $team->id, 'user_id' => $leader->id]);
        Livewire::actingAs($leader)->test(LeadQualityForm::class)->call('open', $other->id)->assertNotFound();
    }

    public function test_latest_feedback_is_scoped_to_organization_and_is_exportable(): void
    {
        $builder = $this->user('Builder/Developer'); $other = $this->user('Builder/Developer'); $lead = $this->lead($builder);
        Livewire::actingAs($builder)->test(LeadQualityForm::class)->call('open', $lead->id)->set('category', 'positive')->set('type', 'interested')->call('submit');
        LeadQualityFeedback::create(['lead_id' => $lead->id, 'organization_id' => $other->organization_id, 'user_id' => $other->id, 'type' => 'wrong_number', 'remarks' => 'Other organization private remarks']);
        $this->assertSame('Interested', $lead->fresh()->quality_feedback_label);
        Livewire::actingAs($builder)->test(LeadQualityForm::class)->call('open', $lead->id)->assertSet('type', 'interested')->assertSet('remarks', '');
        $fields = LeadKanban::exportCategories()['lead_status_followup']['fields'];
        $this->assertSame('Interested', $fields['quality_feedback']['getter']($lead->fresh()));
        $admin = $this->user('Super Admin'); $this->actingAs($admin);
        $this->assertSame('Wrong Number', $lead->fresh()->quality_feedback_label);
        Livewire::actingAs($admin)->test(LeadQualityReview::class)
            ->set('columnFilters.organization', $builder->organization_id)->assertDontSee('Other organization private remarks')
            ->set('columnFilters.organization', $other->organization_id)->assertSee('Other organization private remarks')
            ->set('columnFilters.from', now()->addDay()->format('Y-m-d'))->assertDontSee('Other organization private remarks');
    }

    public function test_categories_followup_history_and_unknown_probability_preserve_workflow(): void
    {
        $owner = $this->user('Builder/Developer'); $lead = $this->lead($owner);
        $form = Livewire::actingAs($owner)->test(LeadQualityForm::class)->call('open', $lead->id)
            ->set('category', 'call_response')->set('type', 'wrong_number')->call('submit')->assertHasErrors('type')
            ->set('type', 'not_reachable')->set('remarks', 'Try again next week')->set('nextFollowupDate', now()->addWeek()->format('Y-m-d'))->call('submit');
        $row = LeadQualityFeedback::first();
        $this->assertSame('call_response', $row->category); $this->assertNull($row->probability);
        $this->assertSame(now()->addWeek()->format('Y-m-d'), $row->next_followup_date->format('Y-m-d'));
        $this->assertSame('assigned', $lead->fresh()->current_stage);
        $this->assertDatabaseCount('followups', 0); $this->assertDatabaseCount('lead_replacements', 0);
        $form->call('open', $lead->id)->set('category', 'positive')->assertSet('type', '')
            ->set('type', 'booking_amount_awaited')->call('submit');
        $this->assertSame(90, LeadQualityFeedback::latest('id')->first()->probability);
        $this->assertDatabaseCount('lead_quality_feedbacks', 2);
        Livewire::actingAs($owner)->test(\App\Livewire\Leads\LeadDetail::class)->call('openLead', $lead->id, 'quality')
            ->assertSee('Try again next week')->assertSee('Not Reachable (NR)')->assertSee('Booking Amount Awaited');
    }

    public function test_super_admin_can_calibrate_estimates_without_rewriting_history(): void
    {
        $owner = $this->user('Builder/Developer'); $lead = $this->lead($owner);
        Livewire::actingAs($owner)->test(LeadQualityForm::class)->call('open', $lead->id)->set('category', 'positive')->set('type', 'interested')->call('submit');
        $this->assertSame(35, LeadQualityFeedback::first()->probability);
        $admin = $this->user('Super Admin');
        Livewire::actingAs($admin)->test(LeadQualityReview::class)->set('probabilities.interested', 101)->call('saveProbabilities')->assertHasErrors('probabilities.interested')
            ->set('probabilities.interested', 42)->set('probabilities.not_reachable', 0)->call('saveProbabilities')->assertHasNoErrors();
        request()->attributes->remove('lead_quality_probabilities');
        $this->assertNull(\App\Support\LeadQualityCatalog::probability('not_reachable'));
        Livewire::actingAs($owner)->test(LeadQualityForm::class)->call('open', $lead->id)->call('submit');
        $this->assertSame(35, LeadQualityFeedback::oldest('id')->first()->probability);
        $this->assertSame(42, LeadQualityFeedback::latest('id')->first()->probability);
    }

    public function test_quality_report_counts_latest_feedback_and_distinguishes_missing_contact_and_invalid(): void
    {
        $owner = $this->user('Builder/Developer');
        foreach (['interested', 'budget_mismatch', 'not_reachable', 'wrong_number', null] as $type) {
            $lead = $this->lead($owner);
            if ($type) {
                if ($type === 'budget_mismatch') LeadQualityFeedback::create(['lead_id' => $lead->id, 'organization_id' => $owner->organization_id, 'user_id' => $owner->id, 'category' => 'positive', 'type' => 'interested']);
                LeadQualityFeedback::create(['lead_id' => $lead->id, 'organization_id' => $owner->organization_id, 'user_id' => $owner->id, 'category' => \App\Support\LeadQualityCatalog::category($type), 'type' => $type]);
            }
        }
        $other = $this->user('Builder/Developer'); $this->lead($other);
        $this->actingAs($owner);
        $rows = app(\App\Services\LeadQualityReportService::class)->rows($owner);
        $this->assertCount(1, $rows); $row = $rows->first();
        $this->assertSame(5, $row['total']);
        foreach (['positive', 'negative', 'contact_pending', 'reported_invalid', 'not_received'] as $key) $this->assertSame(1, $row[$key]);
        $this->assertEquals(80, $row['received_percentage']); $this->assertEquals(25, $row['positive_percentage']);
        Livewire::actingAs($owner)->test(\App\Livewire\Reports\LeadQuality::class)->assertSee('Lead Quality Report')
            ->call('exportExcel')->assertFileDownloaded('Lead_Quality_Report.xlsx');
        Livewire::actingAs($owner)->test(\App\Livewire\Reports\ReportsContainer::class)->call('setTab', 'quality')->assertSet('activeTab', 'quality');
    }

    public function test_report_project_campaign_filters_and_legacy_backfill_preserve_data(): void
    {
        $owner = $this->user('Builder/Developer'); $lead = $this->lead($owner);
        $project = \App\Models\Project::create(['name' => 'Quality Project', 'client_id' => $owner->id]);
        $campaign = \App\Models\Campaign::create(['name' => 'Quality Campaign', 'project_id' => $project->id, 'lead_source_id' => $lead->lead_source_id]);
        $lead->update(['campaign_id' => $campaign->id]);
        $migration = require database_path('migrations/2026_12_02_000001_extend_lead_quality_feedback.php');
        $migration->down();
        $at = now()->subDays(4)->format('Y-m-d H:i:s');
        $id = \Illuminate\Support\Facades\DB::table('lead_quality_feedbacks')->insertGetId(['lead_id' => $lead->id, 'organization_id' => $owner->organization_id, 'user_id' => $owner->id, 'type' => 'wrong_number', 'remarks' => 'Legacy content retained', 'created_at' => $at, 'updated_at' => $at]);
        $migration->up();
        $row = LeadQualityFeedback::findOrFail($id);
        $this->assertSame('invalid', $row->category); $this->assertSame('Legacy content retained', $row->remarks);
        $this->assertSame($at, $row->created_at->format('Y-m-d H:i:s')); $this->assertNull($row->probability);
        $blocked = false;
        try { \Illuminate\Support\Facades\DB::table('leads')->where('id', $lead->id)->delete(); }
        catch (\Illuminate\Database\QueryException $e) { $blocked = true; }
        $this->assertTrue($blocked, 'Feedback history must prevent cascading lead deletion.');
        $this->assertDatabaseHas('lead_quality_feedbacks', ['id' => $id]);
        $this->actingAs($owner);
        $service = app(\App\Services\LeadQualityReportService::class);
        $this->assertSame('Quality Project', $service->rows($owner, 'project')->first()['name']);
        $this->assertSame('Quality Campaign', $service->rows($owner, 'campaign')->first()['name']);
        $this->assertCount(0, $service->rows($owner, 'organization', ['campaign' => $campaign->id + 99]));
        Livewire::actingAs($owner)->test(\App\Livewire\Reports\LeadQuality::class)->set('groupBy', 'campaign')->assertSee('Quality Campaign');
    }
}
