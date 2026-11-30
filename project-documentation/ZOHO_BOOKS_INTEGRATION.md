# Zoho Books customer synchronization

## Existing architecture audited

- `PortalAccount` already represents an integration connection. Its `IntegrationCredential` relationship encrypts credential values and hides them from serialization. Zoho reuses these tables; there is no duplicate token store.
- `Client` extends `User` and uses the `users` table. Its creation hooks provide the existing main-account role, password hashing and UserCode generator. Codes retain the CRM's existing `LP` plus numeric sequence format; this integration does not invent a second numbering scheme.
- The registration wizard creates an Organization, a Client-backed main user and a zero-credit wallet. Those primitives are now shared through `OrganizationAccountService`; the wizard's account/team provisioning and validations remain in place.
- Account activation uses the existing `NotificationLog`, `SendAccountLoginDetails`, password broker, branded mail and template system. No password is emailed and no reset token is persisted in sync logs.
- Discovery uses the existing scheduler/queue architecture and per-customer jobs. No lead or follow-up task is created.

## Setup

1. Open **Settings → Integrations → Zoho Books** as an active Super Admin.
2. Create a server-based OAuth client in the Zoho API Console. Register the exact **OAuth Redirect URI** displayed in CRM.
3. Enter the client ID, client secret, Books organization ID and matching data center, then **Save Settings**.
4. Choose **Connect / Reconnect Zoho**, complete Zoho consent and return to CRM. Read-only scopes are `ZohoBooks.contacts.READ` and `ZohoBooks.settings.READ`.
5. A successful callback verifies the configured Books organization and queues customer discovery. **Sync Customers** queues another sweep.
6. Keep the existing scheduler and asynchronous queue worker running. `zoho-books:sync-customers` is registered in the Scheduled Tasks service every 15 minutes. A synchronous queue driver runs requests inline and is not recommended for large customer lists.

The callback validates a one-time, ten-minute state bound to the initiating administrator, browser session and saved configuration. Provider URLs are selected from a data-center allowlist. Tokens are stored encrypted, refreshed under a lock and never loaded into frontend properties. A settings change requires reconnecting; disconnect retains mappings and stops further synchronization.

## Optional webhook

Polling works without a webhook. Where the Zoho Books plan provides customer workflow automation, configure a Customers **Created or Edited** workflow with a POST webhook to the URL shown in CRM.

- Generate a webhook secret in CRM and copy it to the custom header `X-Zoho-Webhook-Token` in Zoho. It is displayed only when generated; regenerating it requires updating Zoho.
- Send JSON with `organization_id` set to the configured Books organization ID and `customer_id` set to the workflow customer's Contact ID. Use Zoho's workflow field picker for that dynamic Contact ID.
- CRM verifies the header and organization, queues only IDs, and retrieves complete authoritative contact details using OAuth. It does not trust webhook-supplied profile fields.
- Use the publicly reachable HTTPS callback/webhook URLs for a deployed CRM. A localhost URL is only suitable when an appropriate development tunnel is configured.

## Mapping and identity

| Zoho Books | CRM |
| --- | --- |
| Nonblank company name, otherwise customer/contact name | `organizations.name` |
| Primary contact email, otherwise customer email | `organizations.email`; main user's email when valid and nonconflicting |
| Primary/customer mobile or phone, first nonblank value | `organizations.phone`; main user's phone |
| Billing address components | `organizations.address` |
| `gst_no` / `gstin` | `organizations.gst_number` |
| Contact ID | `organizations.external_reference_id` |
| Data center + Books organization | `organizations.external_source = zoho_books:<region>:<organization-id>` |

The organization reference has a database unique constraint. `zoho_customer_syncs` has a separate unique scope/customer pair so reconnects and repeated webhooks target the same mapping. Pagination follows page numbers rather than provider-supplied URLs. Discovery scans customers and compares modification timestamps; unchanged completed mappings are skipped. Missing mappings and failed records are eligible for processing again.

The customer's primary contact supplies the main user's name/email. A missing/invalid email still creates or updates the organization but never creates a placeholder user. An email belonging to another organization or a non-owner account is not reassigned, duplicated or elevated. Such records show **needs_attention**. Existing unlinked CRM organizations are not guessed from company names: mapping is by the scoped Zoho customer reference.

Only mapped profile fields are updated. Existing account passwords, roles, CRM status decisions, credit balances, delivery settings and assignments are preserved. Inactive Zoho customers initially create inactive organizations/accounts. The password setup sender respects existing inactive-account restrictions.

## Sync log and retry

The existing Advanced Table shows Zoho customer ID, organization, main account, status, sync time, error details and account-email status. Search and sorting use that component. **Retry / Sync** fetches that customer's complete details again. **Retry Email** reuses a failed existing account-email log; it does not create a duplicate user.

Statuses: `pending`, `running`, `synced`, `needs_attention`, `failed`, `skipped`. Vendors are skipped. Each mapping tracks attempts, last successful sync, source modification time and the invitation log. This is a durable per-customer synchronization log, not an unbounded copy of every external customer payload.

Transient API/network/rate-limit failures release jobs with bounded retry delays. HTTP 401 gets one token refresh and retry. Revoked refresh credentials require reconnecting. Validation/API failures retain an actionable, sanitized message. Queue payloads contain record IDs and nonsecret scope identifiers; OAuth credentials are not queued or logged as error text.

## Schema and entry points

- Migration: `2026_11_30_000002_add_zoho_books_customer_sync.php` adds six nullable Organization mapping/profile fields and one `zoho_customer_syncs` table. Existing data is retained.
- Settings: `app/Livewire/Settings/ZohoBooks.php`, nested in the existing Integrations page.
- API: `ZohoBooksClient`, `ZohoBooksException`.
- Provisioning: `OrganizationAccountService`, `ZohoCustomerSyncService`.
- Jobs: `SyncZohoCustomers`, `SyncZohoCustomer`; existing `SendAccountLoginDetails` sends activation mail.
- OAuth: `/settings/integrations/zoho-books/{account}/connect`, `/settings/integrations/zoho-books/callback`.
- Webhook: `/api/webhooks/zoho-books/{account}`.
- Command: `php artisan zoho-books:sync-customers`.

## Verification and limits

Automated tests mock Zoho HTTP responses and use SQLite `:memory:`. They cover OAuth state/replay, token encryption/refresh, matching data centers, customer/vendor handling, primary email validation/conflicts, customer mapping/update idempotency, retained credentials/status, invitation reuse, pagination, webhooks, disconnect and the existing registration workflow. Live Zoho consent and live customer synchronization require the customer's actual OAuth configuration; test credentials are never seeded into the configured CRM database.

Recorded verification (2026-11-30): focused suite 38 tests / 418 assertions passed; the final numeric-webhook-ID check passed separately. Frontend build passed. The broader integration/registration/email/Meta regression run passed 96 of 97 tests. Its unrelated direct-lead assignment test still asserts `leads.project_id`, which an existing migration removes; that test and lead workflow were not changed here. The configured database was checked: all six new Organization fields, the sync table and migration record exist; no Zoho connection or customer sync records were seeded.

Official references: [OAuth](https://www.zoho.com/books/api/v3/oauth/), [Contacts API](https://www.zoho.com/books/api/v3/contacts/), [Customer workflow scenarios](https://www.zoho.com/in/books/help/settings/automation-scenarios.html).
