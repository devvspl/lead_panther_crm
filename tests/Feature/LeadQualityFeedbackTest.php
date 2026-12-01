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
            ->set('type', 'interested')->set('remarks', 'Customer requested information')->call('submit')->assertDispatched('lead-updated');
        $this->assertDatabaseCount('lead_quality_feedbacks', 1);
        $form->call('open', $lead->id)->assertSet('type', 'interested')->set('type', 'budget_mismatch')->call('submit');
        $this->assertDatabaseCount('lead_quality_feedbacks', 2);
        $form->call('open', $lead->id)->call('submit');
        $this->assertDatabaseCount('lead_quality_feedbacks', 2);
        $this->assertSame('assigned', $lead->fresh()->current_stage);
        $this->assertDatabaseCount('followups', 0);
        $this->assertSame('Budget Mismatch', $lead->fresh()->quality_feedback_label);
        GeneralSetting::setValue($builder->id, 'leads_view_mode', 'table');
        Livewire::actingAs($builder)->test(LeadKanban::class)->assertSee('Budget Mismatch')
            ->set('qualityFilter', 'interested')->assertDontSee($lead->name)
            ->set('qualityFilter', 'budget_mismatch')->assertSee($lead->name);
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
            ->set('type', 'converted')->set('remarks', str_repeat('x', 2001))->call('submit')->assertHasErrors('remarks');
        $lead->update(['assigned_to' => null]);
        $form->set('remarks', 'Done')->call('submit')->assertNotFound();
        Livewire::actingAs($exec)->test(LeadQualityForm::class)->call('open', $other->id)->assertNotFound();
    }
    public function test_review_is_super_admin_only_with_history_filters_and_export(): void
    {
        $builder = $this->user('Builder/Developer'); $lead = $this->lead($builder);
        Livewire::actingAs($builder)->test(LeadQualityForm::class)->call('open', $lead->id)->set('type', 'wrong_number')->set('remarks', 'Historic review')->call('submit');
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
        Livewire::actingAs($leader)->test(LeadQualityForm::class)->call('open', $lead->id)->set('type', 'site_visit_done')->call('submit');
        $this->assertDatabaseHas('lead_quality_feedbacks', ['lead_id' => $lead->id, 'team_id' => $team->id, 'user_id' => $leader->id]);
        Livewire::actingAs($leader)->test(LeadQualityForm::class)->call('open', $other->id)->assertNotFound();
    }

    public function test_latest_feedback_is_scoped_to_organization_and_is_exportable(): void
    {
        $builder = $this->user('Builder/Developer'); $other = $this->user('Builder/Developer'); $lead = $this->lead($builder);
        Livewire::actingAs($builder)->test(LeadQualityForm::class)->call('open', $lead->id)->set('type', 'interested')->call('submit');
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
}
