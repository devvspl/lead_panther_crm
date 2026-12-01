# Lead Quality Feedback

## Entry points
- Lead row Actions menu and lead detail drawer: Lead Quality Feedback.
- Global form: `app/Livewire/Leads/LeadQualityForm.php`, mounted once in `layouts/app.blade.php` for eligible users.
- Super Admin: `/admin/lead-quality-feedback` (navigation: Lead Quality Feedback Review).
- Reuses themed-select, x-modal, badge rendering in Advanced Table, HasAdvancedTable and ExportService. Product Feedback remains separate.

## Access and storage
- Active Builders/Developers, associated Team Leaders and Sales Executives with an organization may submit. Super Admin cannot submit, including through direct Livewire calls.
- `LeadQualityAccess` reuses `Lead::panelQuery($user)`, including TeamAccess for leaders. Access is checked at open and again inside the submission transaction.
- New additive table `lead_quality_feedbacks`: lead, organization, submitting user, project/team snapshot, type, optional remarks and timestamps. Existing application tables and records are not rewritten.
- Changes append history; latest ID is authoritative. Identical repeated content does not append duplicate history. Lead row locking serializes updates.
- Latest relation is organization-scoped for non-Super Admin users. Super Admin sees the latest across organizations and all historical review records.
- User/project/team deletion retains feedback with nullable references; explicit permanent lead purge cascades its feedback. Archiving does not delete history.
- Feedback does not modify stages, assignment, distribution, delivery credits, replacements or follow-ups.

## Table, review and exports
- Lead Advanced Table includes the latest quality badge. `lead-updated` refreshes existing list/detail listeners.
- Quality dropdown filters on latest feedback, so a previous assessment does not incorrectly match.
- Existing configurable lead export includes `quality_feedback` in Lead Status & Follow-up.
- Review uses Advanced Table with organization, project, team, type, from/to date, search, date/type sorting, pagination and Excel export. Each change is a separate review row. Project/team snapshots refer to the campaign and submitting/assigned team at submission time.

## Deployment and verification
Run `php artisan migrate --force` when deploying, before serving code that queries the new table. No credential changes or queue setup is needed.

Focused tests: `php vendor/phpunit/phpunit/phpunit tests/Feature/LeadQualityFeedbackTest.php tests/Feature/Leads/LeadListDateRangeTest.php tests/Feature/FeedbackTest.php`.
Tests cover permissions, team scoping, revoked access, input validation, append history, idempotent repeat content, unchanged stage/follow-ups, organization-scoped latest status, table filtering and review exports. Frontend assets build with `npm run build`.
