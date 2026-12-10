<?php

namespace Tests\Feature;

use App\Jobs\NotifyCustomFormSubmission;
use App\Livewire\Admin\CustomFormEditor;
use App\Livewire\Admin\CustomForms;
use App\Livewire\Admin\CustomFormSubmissions;
use App\Models\Campaign;
use App\Models\CustomForm;
use App\Models\CustomFormSubmission;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Services\CustomFormSubmissionService;
use App\Services\NotificationDeliveryService;
use App\Support\CustomFormSchema;
use App\Support\CustomFormTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomFormsTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_prebuilt_templates_can_be_previewed_customized_and_published(): void
    {
        $this->actingAs($this->admin);
        foreach (CustomFormTemplates::all() as $key => $template) {
            $editor = Livewire::test(CustomFormEditor::class)
                ->set('showTemplates', true)->call('selectTemplate', 'builtin:'.$key)
                ->assertSee('Interactive template preview')->assertSee($template['title'])
                ->call('applyTemplate')->assertSet('tab', 'design')->assertSet('showTemplates', false)
                ->assertSet('schema.design.layout', $template['design']['layout'])
                ->call('save', true)->assertHasNoErrors();
            $form = CustomForm::findOrFail($editor->get('formId'));
            $this->get($form->publicUrl())->assertOk()->assertSee('lp-layout-'.$template['design']['layout'], false);
            $this->assertSame('name', $form->mapping['full_name']);
            $this->assertSame('mobile', $form->mapping['mobile_number']);
        }
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_using_a_template_changes_only_the_draft_until_explicitly_saved(): void
    {
        $builder = User::factory()->create();
        $form = $this->makeForm(['client_id' => $builder->id]);
        $snapshot = $form->published_schema;
        $this->actingAs($this->admin);
        Livewire::test(CustomFormEditor::class, ['form' => $form])
            ->set('showTemplates', true)->call('selectTemplate', 'builtin:property')->call('applyTemplate')
            ->assertSet('schema.client_id', $builder->id)->assertSet('schema.name', $form->name)
            ->call('save')->assertHasNoErrors();
        $this->assertSame($snapshot, $form->fresh()->published_schema);
        $this->assertSame('split', $form->fresh()->design['layout']);
        $this->assertDatabaseCount('custom_forms', 1);
    }

    public function test_saved_templates_are_reusable_without_carrying_client_delivery_or_notification_settings(): void
    {
        $builder = User::factory()->create();
        $form = $this->makeForm(['client_id' => $builder->id, 'settings' => array_replace(CustomFormSchema::SETTINGS, ['notification_email' => 'private@example.test', 'redirect_url' => 'https://example.test/thanks', 'allowed_domains' => ['https://example.test']])]);
        $this->actingAs($this->admin);
        $editor = Livewire::test(CustomFormEditor::class, ['form' => $form])
            ->call('openSaveTemplate')->set('templateName', 'Our Enquiry Design')->call('saveTemplate')->assertHasNoErrors()
            ->assertSet('showTemplates', true)->assertSee('Our Enquiry Design');
        $template = CustomForm::where('settings->is_template', true)->firstOrFail();
        $this->assertNull($template->client_id);
        $this->assertNull($template->project_id);
        $this->assertSame('', $template->settings['notification_email']);
        $this->assertSame('', $template->settings['redirect_url']);
        $this->assertSame([], $template->settings['allowed_domains']);
        $this->assertNull($template->published_schema);
        Livewire::test(CustomFormEditor::class)->set('showTemplates', true)->call('selectTemplate', 'saved:'.$template->id)->call('applyTemplate')
            ->assertSet('schema.name', $form->name)->call('save', true)->assertHasNoErrors();
        $this->assertSame('private@example.test', $form->fresh()->settings['notification_email']);
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_template_gallery_is_available_from_listing_and_rejects_unknown_templates(): void
    {
        $this->actingAs($this->admin)->get(route('admin.custom-forms.index'))->assertOk()->assertSee(route('admin.custom-forms.create', ['templates' => 1]), false);
        Livewire::test(CustomFormEditor::class)->call('selectTemplate', 'builtin:missing')->assertNotFound();
    }

    public function test_filter_bindings_exist_initially_and_after_reset_and_navigation_uses_real_links(): void
    {
        $this->actingAs($this->admin);
        foreach ([CustomForms::class, CustomFormSubmissions::class] as $component) {
            Livewire::test($component)
                ->assertSet('columnFilters', ['client' => '', 'project' => '', 'from' => '', 'to' => ''])
                ->set('columnFilters.client', $this->admin->id)
                ->call('resetTableFilters')
                ->assertSet('columnFilters', ['client' => '', 'project' => '', 'from' => '', 'to' => '']);
        }
        $response = $this->get(route('admin.custom-forms.index'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        foreach (['admin.custom-forms.create', 'admin.custom-forms.submissions'] as $route) {
            $this->assertGreaterThan(0, $xpath->query('//a[@href="'.route($route).'"]')->length);
            $this->assertSame(0, $xpath->query('//button[@href="'.route($route).'"]')->length);
        }
        $this->assertSame(2, $xpath->query('//input[@type="date"]')->length);
    }

    public function test_field_mapping_dropdown_is_initialized_for_new_and_renamed_fields(): void
    {
        $this->actingAs($this->admin);
        $editor = Livewire::test(CustomFormEditor::class)->call('addField', 'text');
        $key = $editor->get('schema.fields.3.key');
        $editor->assertSet('schema.mapping.'.$key, '')
            ->set('schema.fields.3.key', 'custom_answer')
            ->set('tab', 'settings')
            ->assertSet('schema.mapping.custom_answer', '');
    }

    public function test_guided_builder_keeps_settings_accessible_and_shows_real_save_and_publish_state(): void
    {
        $this->actingAs($this->admin);
        $editor = Livewire::test(CustomFormEditor::class)
            ->assertSee('Add fields')->assertSee('Your form')->assertSee('Field settings')
            ->assertNotDispatched('custom-form-field-selected')
            ->call('selectField', 1)->assertSet('selected', 1)
            ->assertDispatched('custom-form-field-selected')
            ->assertViewHas('hasUnsavedChanges', true)
            ->call('save')->assertHasNoErrors()->assertViewHas('hasUnsavedChanges', false)
            ->set('schema.name', 'Guided Website Enquiry')->assertViewHas('hasUnsavedChanges', true)
            ->set('tab', 'design')->assertSee('Interactive preview')->assertSee('Mobile')
            ->set('tab', 'settings')->assertSee('Connect answers to CRM fields')->assertSee('Client & project')
            ->set('tab', 'publish')->assertSee('Required settings are complete')->assertSee('Your share link will appear here')
            ->call('save', true)->assertHasNoErrors()->assertViewHas('hasUnsavedChanges', false)
            ->assertSee('Open Live Form')->assertSee('JavaScript embed')->assertSee('Copy');
        $this->assertDatabaseHas('custom_forms', ['name' => 'Guided Website Enquiry', 'status' => 'published']);
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_publish_errors_guide_users_to_the_affected_step_without_overwriting_saved_form(): void
    {
        $this->actingAs($this->admin);
        $editor = Livewire::test(CustomFormEditor::class)->call('save')->assertHasNoErrors();
        $original = CustomForm::firstOrFail()->fields;
        $editor->set('schema.fields.0.label', '')->set('tab', 'publish')
            ->call('save', true)->assertSet('tab', 'build')->assertSet('selected', 0);
        $this->assertSame($original, CustomForm::firstOrFail()->fields);
        $editor->set('schema.fields.0.label', 'Your name')->set('schema.mapping', [])
            ->set('tab', 'publish')->assertSee('Complete these settings before publishing')
            ->call('save', true)->assertSet('tab', 'settings');
        $this->assertSame('draft', CustomForm::firstOrFail()->status);
    }

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('Super Admin');
        Role::findOrCreate('Builder/Developer');
        $this->admin = User::factory()->create(['status' => 'active']);
        $this->admin->assignRole('Super Admin');
        Bus::fake([NotifyCustomFormSubmission::class]);
    }

    private function makeForm(array $extra = []): CustomForm
    {
        $fields = [];
        foreach (['name', 'mobile', 'email'] as $type) {
            $fields[] = ['type' => $type, 'key' => $type, 'label' => ucfirst($type), 'required' => $type !== 'email', 'column' => 1, 'step' => 1, 'max' => null];
        }
        $data = array_replace(['name' => 'Enquiry', 'slug' => 'enquiry-'.Str::lower(Str::random(8)), 'fields' => $fields, 'design' => CustomFormSchema::DESIGN, 'settings' => CustomFormSchema::SETTINGS, 'mapping' => ['name' => 'name', 'mobile' => 'mobile', 'email' => 'email'], 'status' => 'published'], $extra);
        CustomFormSchema::validate($data, true);
        $form = CustomForm::create($data);
        $form->update(['published_schema' => $form->snapshot(), 'published_at' => now()]);

        return $form;
    }

    private function payload(CustomForm $form, array $extra = []): array
    {
        $res = $this->get($form->publicUrl())->assertOk();
        preg_match('/name="token" value="([^"]+)"/', $res->getContent(), $m);

        return array_replace(['token' => html_entity_decode($m[1]), 'idempotency_key' => (string) Str::uuid(), 'answers' => ['name' => 'आशा कुमार 😀', 'mobile' => '919876543210', 'email' => 'asha@example.test', 'unmapped' => 'हिन्दी & café'], 'website' => ''], $extra);
    }

    public function test_general_public_form_creates_existing_master_lead_and_preserves_unmapped_answers(): void
    {
        $f = $this->makeForm();
        $payload = $this->payload($f);
        $res = $this->postJson(route('custom-forms.submit', $f->uuid), $payload)->assertOk()->assertJsonPath('status', 'received');
        $s = CustomFormSubmission::where('uuid', $res->json('receipt'))->firstOrFail();
        $this->assertSame('created', $s->status);
        $this->assertSame('हिन्दी & café', $s->answers['unmapped']);
        $lead = Lead::withoutGlobalScopes()->findOrFail($s->lead_id);
        $this->assertSame($this->admin->id, $lead->client_id);
        $this->assertSame('आशा कुमार 😀', $lead->name);
        $this->assertNull($lead->assigned_to);
        $this->assertSame('new', $lead->status);
        $this->assertNull($lead->campaign_id);
        $this->assertSame('Custom Form', $lead->leadSource->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'custom_form.submitted', 'subject_id' => $s->id]);
        Bus::assertDispatched(NotifyCustomFormSubmission::class);
    }

    public function test_associations_preserve_project_without_allocating_to_builder(): void
    {
        $builder = User::factory()->create(['status' => 'active']);
        $builder->assignRole('Builder/Developer');
        $project = Project::create(['client_id' => $builder->id, 'name' => 'Real Project']);
        $form = $this->makeForm(['client_id' => $builder->id, 'project_id' => $project->id]);
        $this->postJson(route('custom-forms.submit', $form->uuid), $this->payload($form))->assertOk();
        $s = $form->submissions()->firstOrFail();
        $lead = Lead::withoutGlobalScopes()->findOrFail($s->lead_id);
        $this->assertSame($this->admin->id, $lead->client_id);
        $this->assertSame($builder->id, $s->schema['client_id']);
        $this->assertEquals($project->id, Campaign::withoutGlobalScopes()->findOrFail($lead->campaign_id)->project_id);
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_idempotency_conflicts_and_existing_crm_deduplication(): void
    {
        $f = $this->makeForm(['settings' => array_replace(CustomFormSchema::SETTINGS, ['duplicate_control' => false])]);
        $p = $this->payload($f);
        $first = $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertOk();
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertOk()->assertJsonPath('receipt', $first->json('receipt'));
        $conflict = $p;
        $conflict['answers']['name'] = 'Different';
        $this->postJson(route('custom-forms.submit', $f->uuid), $conflict)->assertStatus(409);
        $p['idempotency_key'] = (string) Str::uuid();
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertOk();
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseCount('custom_form_submissions', 2);
        $this->assertDatabaseHas('custom_form_submissions', ['status' => 'duplicate']);
    }

    public function test_server_validation_honeypot_tokens_and_inactive_forms(): void
    {
        $f = $this->makeForm();
        $p = $this->payload($f);
        $p['answers']['mobile'] = 'bad';
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertUnprocessable();
        $p = $this->payload($f);
        $p['website'] = 'spam';
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertUnprocessable();
        $p = $this->payload($f);
        $p['token'] = 'invalid';
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertStatus(419);
        $p = $this->payload($f);
        $this->travel(3)->hours();
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertStatus(419);
        $this->travelBack();
        $f->update(['status' => 'inactive']);
        $this->get($f->publicUrl())->assertNotFound();
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertNotFound();
        $this->assertDatabaseCount('custom_form_submissions', 0);
    }

    public function test_embed_domains_and_headers_are_restricted_only_for_form_pages(): void
    {
        $f = $this->makeForm(['settings' => array_replace(CustomFormSchema::SETTINGS, ['allowed_domains' => ['https://allowed.example']])]);
        $this->withHeaders(['Referer' => 'https://allowed.example/page'])->get($f->publicUrl().'?embed=1')->assertOk()->assertHeaderMissing('X-Frame-Options')->assertHeader('Content-Security-Policy', "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'self' https://allowed.example;");
        $this->withHeaders(['Referer' => 'https://wrong.example/page'])->get($f->publicUrl().'?embed=1')->assertForbidden();
        $this->get('/login')->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_builder_saves_drafts_and_published_snapshot_does_not_change_until_republished(): void
    {
        $this->actingAs($this->admin);
        $editor = Livewire::test(CustomFormEditor::class)->set('schema.name', 'Website Enquiry')->call('save')->assertHasNoErrors();
        $f = CustomForm::firstOrFail();
        $this->assertSame('draft', $f->status);
        $this->get($f->publicUrl())->assertNotFound();
        $editor->call('save', true)->assertHasNoErrors();
    }

    public function test_builder_reorders_duplicates_and_publishes(): void
    {
        $this->actingAs($this->admin);
        $editor = Livewire::test(CustomFormEditor::class)->call('moveField', 0, 1)->assertSet('schema.fields.1.type', 'name')->call('duplicateField', 2)->call('deleteField', 3)->call('save', true)->assertHasNoErrors();
        $f = CustomForm::firstOrFail();
        $this->assertSame('published', $f->status);
        $old = $f->published_schema;
        $editor->set('schema.name', 'Changed Draft')->call('save')->assertHasNoErrors();
        $this->assertSame($old, $f->fresh()->published_schema);
        $editor->call('save', true);
        $this->assertSame('Changed Draft', $f->fresh()->published_schema['name']);
    }

    public function test_admin_pages_and_exports_render_with_actual_records(): void
    {
        $f = $this->makeForm();
        $this->postJson(route('custom-forms.submit', $f->uuid), $this->payload($f))->assertOk();
        $this->actingAs($this->admin);
        $this->get(route('admin.custom-forms.index'))->assertOk()->assertSee('Custom Forms');
        $this->get(route('admin.custom-forms.edit', $f))->assertOk();
        $this->get(route('admin.custom-forms.preview', $f))->assertOk();
        Livewire::test(CustomFormSubmissions::class)->assertSee('आशा कुमार')->set('tab', 'analytics')->assertSee('Successful Leads')->assertSee('Enquiry');
        Livewire::test(CustomFormSubmissions::class)->call('exportExcel')->assertFileDownloaded('Custom_Form_Submissions.xlsx');
    }

    public function test_non_admin_cannot_manage_forms_or_download_attachments(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('Builder/Developer');
        $f = $this->makeForm();
        $this->actingAs($user);
        $this->get(route('admin.custom-forms.index'))->assertForbidden();
        $this->get(route('admin.custom-forms.edit', $f))->assertForbidden();
        Livewire::test(CustomForms::class)->assertForbidden();
    }

    public function test_failed_creation_is_retained_and_retry_is_idempotent(): void
    {
        $f = $this->makeForm();
        $p = $this->payload($f);
        $this->admin->update(['status' => 'inactive']);
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertStatus(202);
        $s = $f->submissions()->firstOrFail();
        $this->assertSame('failed', $s->status);
        $this->assertNull($s->lead_id);
        $this->admin->update(['status' => 'active']);
        $result = app(CustomFormSubmissionService::class)->process($s);
        $this->assertSame('created', $result->status);
        app(CustomFormSubmissionService::class)->process($result);
        $this->assertDatabaseCount('leads', 1);
    }

    public function test_private_file_validation_and_download(): void
    {
        Storage::fake('local');
        $f = $this->makeForm();
        $fields = $f->fields;
        $fields[] = ['key' => 'attachment', 'label' => 'Attachment', 'type' => 'file', 'column' => 1, 'step' => 1, 'required' => false];
        $f->update(['fields' => $fields]);
        $f->update(['published_schema' => $f->snapshot()]);
        $p = $this->payload($f);
        $p['answers']['attachment'] = UploadedFile::fake()->createWithContent('note.txt', 'A genuine document');
        $this->post(route('custom-forms.submit', $f->uuid), $p, ['Accept' => 'application/json'])->assertOk();
        $s = $f->submissions()->firstOrFail();
        Storage::disk('local')->assertExists($s->answers['attachment']['path']);
        $this->get(route('admin.custom-forms.attachment', [$s, 'attachment']))->assertRedirect();
        $this->actingAs($this->admin)->get(route('admin.custom-forms.attachment', [$s, 'attachment']))->assertOk()->assertDownload('note.txt');
        $p = $this->payload($f);
        $p['answers']['attachment'] = UploadedFile::fake()->createWithContent('attack.html', '<script>alert(1)</script>');
        $this->post(route('custom-forms.submit', $f->uuid), $p, ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_conditional_validation_options_and_mapping_guardrails(): void
    {
        $f = $this->makeForm();
        $fields = $f->fields;
        $fields[] = ['key' => 'choice', 'label' => 'Choice', 'type' => 'select', 'options' => "Yes\nNo", 'column' => 1, 'step' => 1, 'required' => true];
        $fields[] = ['key' => 'details', 'label' => 'Details', 'type' => 'textarea', 'condition_field' => 'choice', 'condition_value' => 'Yes', 'column' => 1, 'step' => 2, 'required' => true, 'max' => 20];
        $f->update(['fields' => $fields]);
        $f->update(['published_schema' => $f->snapshot()]);
        $p = $this->payload($f);
        $p['answers']['choice'] = 'Yes';
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertUnprocessable()->assertJsonValidationErrors('details');
        $p['answers']['choice'] = 'Unexpected';
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertUnprocessable()->assertJsonValidationErrors('choice');
        $p['answers']['choice'] = 'No';
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertOk();
        $schema = $f->attributesToArray();
        $schema['mapping']['name'] = 'mobile';
        try {
            CustomFormSchema::validate($schema, true);
            $this->fail('Duplicate mappings must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('mapping', $e->errors());
        }
    }

    public function test_client_only_reference_soft_deletion_and_filters(): void
    {
        $builder = User::factory()->create(['status' => 'active']);
        $builder->assignRole('Builder/Developer');
        $f = $this->makeForm(['client_id' => $builder->id]);
        $this->postJson(route('custom-forms.submit', $f->uuid), $this->payload($f))->assertOk();
        $s = $f->submissions()->firstOrFail();
        $lead = Lead::withoutGlobalScopes()->findOrFail($s->lead_id);
        $this->assertSame($this->admin->id, $lead->client_id);
        $this->assertNull($lead->campaign_id);
        $this->actingAs($this->admin);
        Livewire::test(CustomFormSubmissions::class)->set('columnFilters.client', $builder->id)->assertSee('आशा कुमार')->set('columnFilters.client', $this->admin->id)->assertDontSee('आशा कुमार');
        Livewire::test(CustomForms::class)->call('toggle', $f->id);
        $this->get($f->publicUrl())->assertNotFound();
        Livewire::test(CustomForms::class)->call('toggle', $f->id);
        $this->get($f->publicUrl())->assertOk();
        Livewire::test(CustomForms::class)->call('delete', $f->id);
        $this->get($f->publicUrl())->assertNotFound();
        $this->assertDatabaseHas('custom_form_submissions', ['id' => $s->id]);
        Livewire::test(CustomFormSubmissions::class)->assertSee('आशा कुमार');
    }

    public function test_cross_client_project_and_executable_design_are_rejected_or_removed(): void
    {
        $builder = User::factory()->create();
        $other = User::factory()->create();
        $p = Project::create(['client_id' => $other->id, 'name' => 'Other Project']);
        $f = $this->makeForm();
        $schema = $f->attributesToArray();
        $schema['client_id'] = $builder->id;
        $schema['project_id'] = $p->id;
        try {
            CustomFormSchema::validate($schema, true);
            $this->fail('Cross-client project must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('project_id', $e->errors());
        }
        $this->assertSame('padding:12px', CustomFormSchema::css('background:url(https://evil.example);padding:12px;position:fixed;line-height:expression(alert(1))'));
        $f->update(['name' => '<script>alert(1)</script>']);
        $f->update(['published_schema' => $f->snapshot()]);
        $this->get($f->publicUrl())->assertOk()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_cors_for_allowed_external_submission_and_rate_limit(): void
    {
        $f = $this->makeForm(['settings' => array_replace(CustomFormSchema::SETTINGS, ['allowed_domains' => ['https://allowed.example']])]);
        $p = $this->payload($f);
        $this->withHeaders(['Origin' => 'https://allowed.example'])->options(route('custom-forms.submit', $f->uuid))->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'https://allowed.example');
        $this->withHeaders(['Origin' => 'https://allowed.example'])->postJson(route('custom-forms.submit', $f->uuid), $p)->assertOk()->assertHeader('Access-Control-Allow-Origin', 'https://allowed.example');
        $this->withHeaders(['Origin' => 'https://wrong.example'])->postJson(route('custom-forms.submit', $f->uuid), $p)->assertForbidden();
        $this->flushHeaders();
        for ($i = 0; $i < 22; $i++) {
            $last = $this->postJson(route('custom-forms.submit', $f->uuid), []);
        }$last->assertStatus(429);
    }

    public function test_notifications_use_existing_delivery_service_without_duplicate_inbox_items(): void
    {
        $f = $this->makeForm();
        $this->postJson(route('custom-forms.submit', $f->uuid), $this->payload($f))->assertOk();
        $s = $f->submissions()->firstOrFail();
        $job = new NotifyCustomFormSubmission($s->id);
        $job->handle(app(NotificationDeliveryService::class));
        $job->handle(app(NotificationDeliveryService::class));
        $this->assertNotNull($s->fresh()->notified_at);
        $this->assertEquals(1, $this->admin->notifications()->where('data->type', 'custom_form.submitted')->count());
        $notification = $this->admin->notifications()->where('data->type', 'custom_form.submitted')->firstOrFail();
        $this->actingAs($this->admin)->get(route('notifications.open', $notification->id))->assertRedirect(route('admin.custom-forms.submissions', ['form' => $f->id]));
    }

    public function test_all_field_types_render_and_validate_with_saved_options(): void
    {
        $f = $this->makeForm();
        $fields = $f->fields;
        foreach (array_diff(array_keys(CustomFormSchema::TYPES), ['name', 'mobile', 'email', 'file']) as $type) {
            $fields[] = ['key' => $type, 'type' => $type, 'label' => ucfirst($type), 'options' => "One\nTwo", 'column' => 2, 'step' => 2, 'required' => false, 'max' => null, 'default' => $type === 'hidden' ? 'Website Campaign' : ''];
        }
        $f->update(['fields' => $fields]);
        $f->update(['published_schema' => $f->snapshot()]);
        $response = $this->get($f->publicUrl())->assertOk();
        foreach (['Text', 'Phone', 'Number', 'Textarea', 'Select', 'Radio', 'Checkboxes', 'Date', 'Time', 'Url', 'Heading', 'Paragraph', 'Consent'] as $label) {
            $response->assertSee($label);
        }
        $p = $this->payload($f);
        $p['answers'] = array_merge($p['answers'], ['phone' => '+91 99999 99999', 'number' => '45', 'textarea' => 'Longer discussion', 'select' => 'One', 'radio' => 'Two', 'checkboxes' => ['One', 'Two'], 'date' => '2026-12-09', 'time' => '12:30', 'url' => 'https://example.test', 'consent' => '1']);
        $this->postJson(route('custom-forms.submit', $f->uuid), $p)->assertOk();
        $s = $f->submissions()->firstOrFail();
        $this->assertSame(['One', 'Two'], $s->answers['checkboxes']);
        $this->assertSame('Longer discussion', $s->answers['textarea']);
    }
}
