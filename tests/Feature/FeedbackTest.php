<?php

namespace Tests\Feature;

use App\Livewire\Admin\FeedbackReview;
use App\Livewire\Shared\FeedbackForm;
use App\Models\{Feedback, Organization, User};
use App\Support\{FeedbackAccess, NavigationConfig};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Storage, RateLimiter};
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Storage::fake('local');
        foreach (['Super Admin', 'Executive', 'Builder/Developer', 'Team Leader', 'Client', 'Broker', 'Channel Partner'] as $role) Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $this->admin = User::factory()->create(['status' => 'active']); $this->admin->assignRole('Super Admin');
        $this->member = User::factory()->create(['status' => 'active', 'organization_id' => Organization::create(['name' => 'Feedback client'])->id]); $this->member->assignRole('Executive');
    }

    private function form()
    {
        return Livewire::actingAs($this->member)->test(FeedbackForm::class)->call('open', url('/leads').'?token=private-value#details')->assertSet('showModal', true);
    }

    private function feedback(array $attributes = []): Feedback
    {
        return Feedback::create(array_merge([
            'submission_token' => (string) Str::uuid(), 'user_id' => $this->member->id, 'organization_id' => $this->member->organization_id,
            'submitted_name' => $this->member->name, 'submitted_email' => $this->member->email, 'submitted_role' => 'Executive',
            'type' => 'suggestion', 'subject' => 'Improve lead follow-ups', 'description' => 'Please improve the workflow.', 'status' => 'pending_review',
        ], $attributes));
    }

    public function test_visibility_matches_roles_and_admin_cannot_submit_even_with_forged_calls(): void
    {
        $this->assertFalse(FeedbackAccess::submit($this->admin));
        foreach (['Executive', 'Builder/Developer', 'Team Leader', 'Client', 'Broker', 'Channel Partner'] as $role) {
            $user = User::factory()->create(['status' => 'active']); $user->assignRole($role);
            $this->assertTrue(FeedbackAccess::submit($user));
        }
        $inactive = User::factory()->create(['status' => 'inactive']); $inactive->assignRole('Executive');
        $this->assertFalse(FeedbackAccess::submit($inactive));
        $this->assertFalse(FeedbackAccess::submit(null));
        $this->assertFalse(FeedbackAccess::submit(User::factory()->create(['status' => 'active'])));
        Livewire::actingAs($this->admin)->test(FeedbackForm::class)->assertDontSee('Give Feedback')->call('open', 'http://localhost/leads')->assertForbidden();
        Livewire::actingAs($this->admin)->test(FeedbackForm::class)->call('submit')->assertForbidden();
        $this->assertContains('feedback-review', NavigationConfig::getAllowedItemKeys($this->admin));
        $this->assertNotContains('feedback-review', NavigationConfig::getAllowedItemKeys($this->member));
    }

    public function test_global_layout_shows_fixed_submission_only_to_non_admins(): void
    {
        $this->actingAs($this->member)->get(route('sales.dashboard'))->assertOk()->assertSee('Give Feedback')->assertSee('shared.feedback-form', false);
        $this->actingAs($this->admin)->get(route('admin.feedback'))->assertOk()->assertDontSee('Give Feedback')->assertSee('Feedback Review');
    }

    public function test_submission_saves_identity_url_type_attachment_and_pending_status_once(): void
    {
        $form = $this->form()->set('type', 'issue')->set('subject', 'हिन्दी feedback 😀')->set('description', 'The lead filter needs improvement.')
            ->set('attachment', UploadedFile::fake()->create('evidence.pdf', 10, 'application/pdf'))->call('submit')->assertHasNoErrors()->assertSet('showModal', false);
        $feedback = Feedback::firstOrFail();
        $this->assertMatchesRegularExpression('/^FB-\d{4}-\d{6}$/', $feedback->code);
        $this->assertSame($this->member->id, $feedback->user_id);
        $this->assertSame($this->member->email, $feedback->submitted_email);
        $this->assertSame($this->member->user_code, $feedback->submitted_user_code);
        $this->assertSame('Executive', $feedback->submitted_role);
        $this->assertSame('pending_review', $feedback->status);
        $this->assertSame(url('/leads'), $feedback->page_url);
        $this->assertSame('हिन्दी feedback 😀', $feedback->subject);
        Storage::disk('local')->assertExists($feedback->attachment_path);
        $this->assertStringStartsWith('feedback/', $feedback->attachment_path);
        $form->set('subject', 'Repeated click')->set('description', 'Same request')->call('submit')->assertHasNoErrors();
        $this->assertDatabaseCount('feedback', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('feedback'));
    }

    public function test_validation_rejects_missing_fields_unsafe_files_and_external_urls(): void
    {
        $this->form()->set('subject', ' ')->set('description', ' ')->set('type', 'invalid')->call('submit')->assertHasErrors(['subject', 'description', 'type']);
        $this->form()->set('subject', 'Valid subject')->set('description', 'Details')->set('attachment', UploadedFile::fake()->createWithContent('evil.html', '<script>alert(1)</script>'))->call('submit')->assertHasErrors('attachment');
        $this->form()->set('subject', 'Valid subject')->set('description', 'Details')->set('attachment', UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf'))->call('submit')->assertHasErrors('attachment');
        Livewire::actingAs($this->member)->test(FeedbackForm::class)->call('open', 'https://example.com/page')->assertStatus(422);
        $this->assertDatabaseCount('feedback', 0);
    }

    public function test_only_admin_can_review_update_export_and_download_private_attachments(): void
    {
        $feedback = $this->feedback(['attachment_path' => 'feedback/test/evidence.pdf', 'attachment_name' => 'evidence.pdf']);
        Storage::disk('local')->put($feedback->attachment_path, 'private evidence');
        $this->actingAs($this->member)->get(route('admin.feedback'))->assertForbidden();
        $this->actingAs($this->member)->get(route('admin.feedback.attachment', $feedback))->assertForbidden();
        Livewire::actingAs($this->member)->test(FeedbackReview::class)->assertForbidden();
        $review = Livewire::actingAs($this->admin)->test(FeedbackReview::class)->assertSee($feedback->code)->assertSee('lp-data-view')
            ->call('viewDetails', $feedback->id)->assertSet('showDetails', true)->assertSee('evidence.pdf');
        foreach (['in_progress', 'resolved', 'rejected', 'pending_review'] as $status) {
            $review->set('reviewStatus', $status)->call('saveStatus')->assertHasNoErrors();
            $this->assertSame($status, $feedback->fresh()->status);
        }
        $this->assertSame($this->admin->id, $feedback->fresh()->reviewed_by);
        $review->set('reviewStatus', 'invalid')->call('saveStatus')->assertHasErrors('reviewStatus');
        $review->call('exportExcel')->assertFileDownloaded('Feedback_Review.xlsx');
        $this->actingAs($this->admin)->get(route('admin.feedback.attachment', $feedback))->assertOk()->assertDownload('evidence.pdf')->assertHeader('Content-Type', 'application/octet-stream');
    }

    public function test_search_type_status_dates_sort_and_pagination_use_advanced_table(): void
    {
        $a = $this->feedback(['subject' => 'Alpha issue', 'type' => 'issue', 'created_at' => '2026-11-20 10:00:00']);
        $b = $this->feedback(['subject' => 'Beta feature', 'type' => 'feature_request', 'status' => 'resolved', 'created_at' => '2026-11-21 10:00:00']);
        $review = Livewire::actingAs($this->admin)->test(FeedbackReview::class)->set('search', 'Alpha')->assertSee('Alpha issue')->assertDontSee('Beta feature')
            ->set('search', '')->set('columnFilters.type', 'feature_request')->assertSee('Beta feature')->assertDontSee('Alpha issue')
            ->call('resetTableFilters')->call('setStatusFilter', 'resolved')->assertSee('Beta feature')->assertDontSee('Alpha issue')
            ->call('resetTableFilters')->set('columnFilters.from', '2026-11-21')->set('columnFilters.to', '2026-11-21')->assertSee('Beta feature')->assertDontSee('Alpha issue')
            ->call('resetTableFilters')->call('sortBy', 'subject')->assertSeeInOrder(['Alpha issue', 'Beta feature']);
        for ($i = 0; $i < 16; $i++) $this->feedback(['subject' => 'More feedback '.$i]);
        $review->set('perPage', 15)->assertViewHas('feedbackRows', fn ($rows) => $rows->total() === 18 && $rows->count() === 15);
    }

    public function test_submitter_snapshots_survive_profile_changes_and_admin_submissions_are_excluded(): void
    {
        $feedback = $this->feedback();
        $name = $feedback->submitted_name;
        $this->member->update(['name' => 'Changed name']);
        $this->assertSame($name, $feedback->fresh()->submitted_name);
        $adminFeedback = $this->feedback(['submitted_role' => 'Super Admin', 'subject' => 'Do not review own admin submissions']);
        Livewire::actingAs($this->admin)->test(FeedbackReview::class)->assertDontSee($adminFeedback->subject)->call('viewDetails', $adminFeedback->id)->assertNotFound();
    }

    public function test_admin_reviews_other_organizations_and_content_is_escaped(): void
    {
        $other = Organization::create(['name' => 'Other feedback client']);
        $subject = '<img src=x onerror=alert(1)>';
        $feedback = $this->feedback(['organization_id' => $other->id, 'submitted_name' => 'Other organization user', 'subject' => $subject, 'description' => '<script>alert("feedback")</script>']);
        Livewire::actingAs($this->admin)->test(FeedbackReview::class)->assertSee('Other organization user')
            ->assertSee($subject)->assertDontSee($subject, false)->call('viewDetails', $feedback->id)
            ->assertSee('<script>alert("feedback")</script>')->assertDontSee('<script>alert("feedback")</script>', false);
    }

    public function test_rate_limited_submission_creates_no_record_or_attachment(): void
    {
        for ($i = 0; $i < 5; $i++) RateLimiter::hit('feedback-submit:'.$this->member->id, 3600);
        $this->form()->set('subject', 'Rate limited')->set('description', 'Please review')
            ->set('attachment', UploadedFile::fake()->create('evidence.pdf', 10, 'application/pdf'))
            ->call('submit')->assertHasErrors('subject');
        $this->assertDatabaseCount('feedback', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('feedback'));
    }
}
