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
- Every new submission appends history, even if its content is unchanged. A fresh UUID is issued when opening the form; replay of the same submission cannot append duplicates. Lead row locking serializes updates.
- Latest relation is organization-scoped for non-Super Admin users. Super Admin sees the latest across organizations and all historical review records.
- User/project/team deletion retains feedback with nullable references. The December 2 migration makes the lead FK restrictive: existing permanent deletion handling retains leads with feedback rather than deleting history. Archiving does not delete history.
- Feedback does not modify stages, assignment, distribution, delivery credits, replacements or follow-ups.

## Table, review and exports
- Lead Advanced Table includes the latest quality badge. `lead-updated` refreshes existing list/detail listeners.
- Quality dropdown filters on latest feedback, so a previous assessment does not incorrectly match.
- Existing configurable lead export includes `quality_feedback` in Lead Status & Follow-up.
- Review uses Advanced Table with organization, project, team, type, from/to date, search, date/type sorting, pagination and Excel export. Each change is a separate review row. Project/team snapshots refer to the campaign and submitting/assigned team at submission time.

## Categories, probability and reports (December 2 revision)
- `LeadQualityCatalog` owns four categories and their dependent types. Future Requirement is included in Positive Feedback because it is explicitly included in the requested estimate table. Legacy type keys are preserved.
- The existing table adds category, optional next_followup_date, nullable probability snapshot and unique nullable submission_token. Known legacy types are backfilled without modifying content or timestamps. Legacy estimates remain Unknown instead of inventing historical measurements.
- Feedback dates are informational. They do not create, change or delete Followup records. Reported invalid is an unverified quality concern; it does not trigger revocation, credit refunds or replacement eligibility.
- Super Admin can configure estimates on the existing review page. Global configuration uses the existing GeneralSetting key `lead_quality_probabilities`, serialized behind a shared lock. New submissions snapshot the estimate; prior estimates remain unchanged. RNR, NR and CNP are always Unknown, never zero.
- Lead detail drawer has paginated Quality Feedback History, scoped to the viewer's organization except Super Admin. Table/export includes latest category/type, remarks, date, estimate, user and submission timestamp where selected.
- Reports → Lead Quality uses the existing reporting hub and Advanced Table, with organization/project/campaign grouping, cohort date filters, scoped searchable filters and export. LeadQualityReportService aggregates actual lead/organization recipient pairs (owner plus successful deliveries), deduplicating identical pairs and joining MAX feedback ID per pair.
- Report percentages: feedback received = reviewed / total; positive among reviewed = latest positive / reviewed. Reviewed includes all categories. Contact Pending means call/disposition feedback awaiting a sales/quality assessment, including connected/WhatsApp dispositions. It is separate from reported invalid and never-received feedback. No-feedback leads stay in the denominator. Dates filter lead creation, not feedback submission. Archived leads follow the existing panel visibility rules.

## Deployment and verification
Run `php artisan migrate --force` when deploying, before serving code that queries the new table. No credential changes or queue setup is needed.

Focused tests: `php vendor/phpunit/phpunit/phpunit tests/Feature/LeadQualityFeedbackTest.php tests/Feature/Leads/LeadListDateRangeTest.php tests/Feature/FeedbackTest.php`.
Tests cover permissions, team scoping, revoked access, dependent validation, append history, unchanged stage/follow-ups, organization-scoped latest status, table filtering, review exports, legacy migration preservation, estimate calibration, and real report calculations/grouping. Frontend assets build with `npm run build`.
