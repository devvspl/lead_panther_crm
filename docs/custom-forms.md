# Custom Forms

## Architecture and scope

Custom Forms is an administrator-only Laravel/Livewire module under **Lead Management → Custom Forms**. It uses the existing app layout, themed selects, inputs, modal, Advanced Table, Excel export service, notification delivery service and Chart.js component. No new UI framework, lead table, client model or allocation engine was introduced.

The builder supports all 19 requested field types, drag-and-drop ordering, click-to-add, duplication/removal, field properties, earlier-field equality conditions, sections, full/half-width rows and numbered steps. The Appearance step uses a sandboxed live preview of the actual public renderer, with desktop and mobile width controls. The guided editor follows Form fields, Appearance, Lead settings, and Publish & share. Field settings are grouped into content, layout, validation, conditions and advanced options; field keys are kept out of the visitor-facing canvas. Custom CSS is restricted to safe wrapper declarations; arbitrary selectors and URLs are discarded.

`custom_forms` stores the editable schema, design, mappings and settings as JSON. Publishing saves a separate immutable `published_schema`. Saving subsequent drafts does not alter the published fields/settings. UUID links remain stable; slug links use the current saved slug. Deactivation and soft deletion stop public access. Submission snapshots and uploads are retained after form deletion.

## Database

Migration: `database/migrations/2026_12_09_000001_create_custom_forms.php`.

| Table | Purpose |
| --- | --- |
| `custom_forms` | Unique UUID/slug, optional client/project/campaign references, fields/design/settings/mapping JSON, published snapshot, status, creator, timestamps and soft deletion |
| `custom_form_submissions` | Unique receipt UUID, form FK, unique `(form, idempotency_key)`, request hash, original answers and schema snapshot, mapped data, existing lead/webhook references, processing status, attempts, safe error, source URL and notification timestamp |

References use the existing `users`, `projects`, `campaigns`, `leads` and `webhook_logs` tables. Physical deletion of forms with submissions is restricted. Removing referenced leads/users/projects does not delete submission history. No dummy forms or seeders are required. The `Custom Forms` portal account and `Custom Form` lead source are created idempotently only when needed for intake.

## Intake and allocation

1. A published form issues an encrypted, two-hour token bound to its UUID, published schema and embedding origin.
2. The API validates the token, honeypot, rate limit, configured field types/options, conditional requirements, MIME types and file sizes. Name/mobile mappings are required to publish.
3. Original answers, including unmapped answers, are stored with a schema snapshot. Private uploads are referenced in the answers; exports omit storage paths.
4. `CustomFormSubmissionService` creates a recorded webhook log and calls the existing `ProcessInboundLeadJob` through `CustomFormLeadMapper`.
5. The job verifies that the custom submission owns that webhook log. It uses the active platform Super Admin account for the existing master pool. No hardcoded user/project IDs are used.
6. Existing CRM 90-day mobile/email deduplication, lead creation, observers and allocation workflows run. Duplicates link to the existing lead without creating another lead or consuming credits.
7. The submission links to the existing lead and becomes `created` or `duplicate`. Failure leaves a `failed` record with its original data, attempts and a retry action. Failed public submissions return HTTP 202 with a receipt; they are not reported as successfully created CRM leads.
8. Notifications use the existing queue and delivery/template services. Clicking an inbox notification opens that form’s submissions.

Client association is **reporting context**, not delivery authorization. Project context uses the actual campaign → project relationship; `leads.project_id` does not exist. A form with a project but no campaign uses the existing campaign creation behavior. A general/client-only form has no invented project. The existing allocation/delivery process decides later recipients and credit deductions. Optional lead type is stored as metadata because the master lead table has no corresponding column. The existing workflow supplies New status; arbitrary assignment/status overrides are not exposed.

Identical submission suppression is optional and covers successful identical answers within ten minutes. CRM deduplication always remains enabled. A repeated idempotency key returns its existing receipt; reusing the key with different answers is rejected. Shared-cache locks serialize processing of a submission and the same mobile number across custom forms. Existing Meta/Google handlers keep their original behavior.

## Routes

| Method | Route | Access |
| --- | --- | --- |
| GET | `/admin/custom-forms` | Active Super Admin |
| GET | `/admin/custom-forms/create` | Active Super Admin |
| GET | `/admin/custom-forms/{form}/edit` | Active Super Admin |
| GET | `/admin/custom-forms/{form}/preview` | Active Super Admin, non-submitting draft preview |
| GET | `/admin/custom-forms/submissions` | Active Super Admin; submissions and analytics tabs |
| GET | `/admin/custom-forms/submissions/{submission}/attachment/{key}` | Active Super Admin, private download |
| GET | `/forms/{uuid-or-slug}` | Published, non-deleted forms only |
| POST / OPTIONS | `/api/custom-forms/{uuid}/submissions` | Public, token/validation/rate/domain checks |

Livewire handles protected create/edit/publish/duplicate/activate/deactivate/delete/retry/export actions. Public forms use credential-free submission requests rather than CRM sessions. The API is CSRF-exempt by API convention and requires its own encrypted form token. Admin mutations retain Livewire CSRF/auth protection.

Submission fields: `token`, `idempotency_key` (UUID), blank `website` honeypot, `answers[field_key]`, and optional `source_url`. File fields use multipart `answers[field_key]`. Responses expose a receipt and public outcome/message, never internal lead data, credentials or exception details.

## Use and embed

1. Open Custom Forms and choose **Create Form**. Name, Mobile and Email are initially provided as editable field configuration, not database sample records.
2. Add/reorder fields. In properties, configure labels, unique keys, defaults, validation, options, widths, step numbers and conditions.
3. In **Lead settings**, optionally select a client/project/campaign. Map required name/mobile fields and any additional supported CRM fields. Unmapped answers remain available in submission details.
4. Configure design, thank-you message/redirect, optional notification email and upload restrictions. Specify allowed origins as complete origins such as `https://example.com`, without paths. Blank means unrestricted embedding. Domain restrictions do not make the direct public URL private.
5. Save Draft, inspect the preview, and Publish Form. Use **Publish & share** or the listing’s Embed action to copy the generated URL/snippet.
6. Paste the generated JavaScript snippet into the website. It creates an isolated responsive iframe and adjusts its height using origin/source-checked messages. Multiple embeds are supported. An optional `data-target` can name an existing element ID.
7. The alternative plain iframe snippet has a fixed 650px height; adjust that height on the host page if desired. Preserve its referrer policy so configured origin checks can work.
8. Open Submissions to inspect all original answers, view the CRM lead, download authorized attachments, retry failed creation or export Excel. Analytics shows actual submission counts, new-lead creation rate, form/client/project performance, and daily/monthly trends. This rate is not a sales conversion rate.

All generated URLs use application/request configuration rather than a hardcoded production domain. A form embedded on an HTTPS website must use the CRM’s HTTPS URL. Pages with a host CSP must permit the CRM script/frame origin.

## Security and operational behavior

- Only published form pages receive the narrowly scoped frame-ancestor CSP exception; other CRM pages retain `X-Frame-Options: DENY`.
- Custom-form API CORS is evaluated before the framework’s generic CORS handling. Other endpoints delegate to the original middleware unchanged. No credentials header is enabled.
- Uploads use `storage/app/private/custom-forms/{uuid}` and attachment downloads require active Super Admin authorization. Uploaded content is never rendered as HTML. MIME/extension and size checks run server-side.
- HTML is escaped in the renderer, previews and submission details. Runtime messages use `textContent`. New exports guard against spreadsheet formula injection.
- Audit records use existing audit infrastructure. Uploaded files are represented by safe filename/type/size metadata, never temporary paths, streams or contents.
- API throttling is 20 submissions per minute per IP; public rendering is limited to 120 requests per minute per IP. Honeypot/token controls are always enabled. A server-held token is not a substitute for bot challenges under sustained abuse; existing infrastructure limits still apply.
- Use a shared atomic-lock-capable cache (for example the deployment’s Redis/database cache) for multiple application servers. Configure existing queue workers for notifications. Creation retries are available in the protected submissions screen.
- Keep normal database and private-file backups. Do not run migration rollback on a populated production module: its `down()` drops the new tables.

## Deployment

On the configured CRM database, run only the additive migration after the normal release backup:

```sh
php artisan migrate --path=database/migrations/2026_12_09_000001_create_custom_forms.php --force
npm ci
npm run build
php artisan optimize:clear
php artisan queue:restart
```

Deploy `public/embed.js`, `public/custom-forms.js`, `public/custom-forms.css` and the rebuilt assets with the PHP/Blade files. Set the correct HTTPS `APP_URL`, retain the existing application key, make private storage writable and align PHP/web-server upload limits with the configured form limits. Configure the existing mail transport if notification email is used. No new OAuth credentials or public API key is needed.

The migration succeeded against a fresh, isolated SQLite database. It was **not applied to the configured CRM MySQL database**: the configured connection at `127.0.0.1:2025` timed out. No production/customer data was modified by smoke fixtures.

## Files

New PHP: `app/Http/Controllers/CustomFormController.php`, `app/Http/Middleware/CustomFormCors.php`, `app/Jobs/NotifyCustomFormSubmission.php`, `app/Livewire/Admin/CustomForms.php`, `CustomFormEditor.php`, `CustomFormSubmissions.php`, `app/Models/CustomForm.php`, `CustomFormSubmission.php`, `app/Services/CustomFormSubmissionService.php`, `app/Support/CustomFormSchema.php`, `app/Support/LeadMappers/CustomFormLeadMapper.php`.

New editor partials: `resources/views/custom-forms/editor/build.blade.php`, `properties.blade.php`, `field-preview.blade.php`, `design.blade.php`, `settings.blade.php` and `publish.blade.php`.

New views: `resources/views/livewire/admin/custom-forms.blade.php`, `custom-form-editor.blade.php`, `custom-form-submissions.blade.php`; `resources/views/custom-forms/public.blade.php`, `renderer.blade.php`, `actions.blade.php`, `submission-actions.blade.php`, `embed.blade.php`.

New assets/tests/migration: the three public assets above, `tests/Feature/CustomFormsTest.php`, `tests/JavaScript/CustomFormsRuntime.test.cjs`, and the migration listed above.

Existing files extended narrowly: `ProcessInboundLeadJob`, `NotificationController`, `NotificationDeliveryService`, `AuditRedactor`, `SecurityHeadersMiddleware`, `NavigationConfig`, `bootstrap/app.php`, `routes/web.php`, `routes/api.php`.

## Verification — 2026-12-09

- Custom Forms plus existing inbound pipeline: **25 tests, 199 assertions passed**, including guided editor navigation, save state, publish guidance and the submission-log integrity guard.
- Runtime unit tests: **6 passed** for steps, conditional visibility, preview safety, single-request submission, stable iframe height, and message origin/source checks.
- PHP tests cover general/client/project associations, master pool routing, no client credit deduction, all field types, mappings, required/conditional validation, dynamic options, Unicode/emoji answers, draft/published isolation, reorder/duplicate/remove, inactive/deleted forms, original answer retention, duplicate requests/contacts, tokens/honeypot/throttling, CORS/CSP, private uploads/download permissions, notifications, retries, exports and actual-record analytics.
- `npm run build`, JavaScript syntax checks, Blade view compilation and `git diff --check` passed.
- A broader Meta regression check has an **existing failure** at `MetaCampaignLeadFetchTest::test_campaign_import_uses_only_associated_forms_filters_shared_form_leads_and_paginates` (expects two `LeadCreated` events, receives zero). The same failure was reproduced with the original `HEAD` ingestion job; this module does not change that behavior.
- Browser visual/mobile verification remains **unverified**: the in-app browser could not reach localhost, and native Chrome automation was interrupted by active user input. Responsive CSS and frontend behavior are implemented and covered by runtime/server tests; these do not replace a real desktop/mobile browser check.
- Actual MySQL migration/round-trip behavior and live external-site embedding/mail transport still need deployment-environment verification. No live customer email was sent during tests.

## Templates and presentation styles

Open **Templates** from the Custom Forms listing or the builder header, or **Appearance → Browse Templates**. The gallery provides General Enquiry, Property Enquiry, Site Visit Request, Request a Callback and Guided Property Enquiry. Select a card to try the same interactive renderer used by the published form, then choose **Use This Template**. This replaces draft fields, mappings and design after confirmation; it does not save or change the live version. Existing client/project references and submission settings remain as configured.

Appearance offers Classic, Card, Minimal and Split layouts. Existing forms without a saved layout retain Classic. New forms use Card. All layouts preserve configured colors, dimensions and field settings, and use the same CSS in preview and live embeds.

Use **Appearance → Save as Template** to name and save a reusable template. Saved templates appear in the gallery and are marked Reusable Template in the existing forms listing. They reuse the existing `custom_forms` table with `settings.is_template` and `settings.template_form_name` JSON metadata; no new migrations or seeders are required. Client/project/campaign references, email destinations, redirect URLs and domain restrictions are reset when saving a reusable template. Project routing mappings are excluded. The original form is not changed by saving a template. These administrator-only templates can be edited or deleted through existing form actions.

Catalog definitions live in `app/Support/CustomFormTemplates.php`; gallery UI is `resources/views/custom-forms/editor/templates.blade.php`. Catalog entries are configuration presets, not sample leads or seeded customer records.
