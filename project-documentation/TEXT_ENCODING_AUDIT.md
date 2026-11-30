# Lead Panther text encoding audit

Date: 2026-11-30. Scope: this checkout and its configured CRM database. This is not a claim that every deployed installation was inspected.

## Outcome

- Scanned 79 tables in the configured database, initially reading 230,755 rows. No read errors.
- Initial heuristic findings: 5,155 suspect text cells, not 5,155 independently confirmed corrupt records.
- Repaired **2,427 reviewed cells**, with encrypted before/after backup, exact source hashes, transactional row locks and exact read-back verification.
- Post-repair scan read 230,790 rows and found **2,728 remaining suspect cells**, with no read errors. Concurrent operational records can change total row counts between scans.
- No database/table/column charset migration, permanent schema change, relationship change, balance calculation, assignment change, timestamp rewrite or historical-log rewrite was performed.
- A disposable MySQL temporary table verified multilingual text and emoji storage through the actual configured connection. JSON and HTML round trips were exact; no business records were created by this probe.

## Database configuration

| Layer | Observed value |
| --- | --- |
| Laravel MySQL charset/collation | `utf8mb4` / `utf8mb4_unicode_ci` |
| Client / connection / result charset | All `utf8mb4` |
| Database default | `utf8mb4` / `utf8mb4_uca1400_ai_ci` |
| All 79 persistent table collations | `utf8mb4_unicode_ci` |
| Non-UTF8MB4 text columns | None |

The database default and table collation differ, but both support Unicode and supplementary characters. This difference does not explain the observed byte-decoding artifacts. No destructive conversion was justified. Repair targets were checked for transactional InnoDB storage before writes.

## Root causes and evidence

1. **Historical stored mojibake, not a missing frontend charset.** Meta ad records #31 and #33 had corrupted display names while the names inside their stored Meta JSON snapshots were intact. Eighteen lead names were recoverable by matching intact `raw_json` source names. The corruption exists in persisted derived/display columns before HTML rendering.
2. **Earlier misinterpretation of UTF-8 bytes.** Reviewed samples reverse exactly from Windows-1252/Latin-1 representations to Hindi, punctuation and accented text. For example, campaign #441 recovers to `LP Real Estate - 2026 – NCR2`. This is consistent with an earlier decoding/write/export/restore boundary. The current configuration does not establish which historical operation introduced it; that historical trigger remains uncertain.
3. **Lossy import handling.** Both lead and organization imports previously converted UTF-8 to UTF-8 without validation. Invalid input bytes could be substituted rather than rejected. CSV BOMs and explicitly marked UTF-16/32 inputs were not handled consistently.
4. **CSV consumer interpretation.** Streamed CSV exports had neither an explicit UTF-8 charset nor a BOM; the shared Excel CSV export also lacked explicit UTF-8/BOM settings. Applications opening these files could interpret correct UTF-8 bytes as a legacy code page.
5. **Silent malformed JSON fallback.** The Meta API client and stored webhook processing could treat invalid JSON/UTF-8 as empty data. These paths now fail explicitly rather than silently accepting empty payloads.

## Coverage by module

| Area | Inspection / change |
| --- | --- |
| Leads, clients, organizations | Strict spreadsheet-cell validation; shared CSV parser; actual stored lead text inspected and reviewed repairs applied |
| Campaigns, ads, forms, projects | Audited names and JSON snapshots; repaired only reviewed/source-corresponding names; uncertain names retained |
| Meta synchronization | Strict successful JSON response decoding in account/hierarchy and Page lead-batch paths; HTTP error/retry behavior retained |
| Webhooks and jobs | Reject invalid UTF-8/JSON before webhook logging; throw on invalid stored job JSON instead of falling back to empty input |
| Reports / exports | Shared CSV writer UTF-8/BOM; all three streamed CSV-producing components use BOM and `text/csv; charset=UTF-8`; XLSX Unicode round trip tested |
| Tables, forms, dropdowns, layouts, email layouts | Source/layout audit; existing UTF-8 declarations verified; no unrelated UI changes or global display-time decoding introduced |
| APIs / JSON | Laravel response JSON round trip tested; JSON unicode escapes are preserved rather than treated as corruption |
| Audit, scheduled-task and credit history | Inspected for suspect text; historical/financial history deliberately retained unchanged |
| Credentials / infrastructure | Charset metadata inspected; credential/session/token/cache/job contents excluded from repair scans and exports |

## Applied database repairs

| Table.column | Cells | Basis |
| --- | ---: | --- |
| `campaigns.name` | 5 | Reversible candidate matched an intact stored Meta source name |
| `meta_ad_records.name` | 226 | Reversible candidate matched an intact stored Meta source name |
| `leads.name` | 18 | Reversible candidate matched intact raw lead JSON name |
| `leads.requirement` | 815 | Reversible generated Meta submission/context text |
| `lead_metadata.value` | 1,362 | Reversible display metadata; raw JSON, payloads and credentials excluded |
| `portal_accounts.health_message` | 1 | Reversible generated connection-status punctuation |
| **Total** | **2,427** | |

Metadata repairs covered campaign/ad set/ad names, UTM campaign/content and preferred visit/call-time labels. No source IDs, destinations, foreign keys, lead credits, delivery states or financial fields were changed. Query-builder text-only updates avoid business observers and preserve existing timestamps.

## Remaining findings — not automatically repaired

| Table.column | Suspect cells |
| --- | ---: |
| `leads.requirement` | 1,395 |
| `scheduled_task_runs.output` | 972 |
| `lead_metadata.value` | 204 |
| `leads.property_type` | 84 |
| `leads.name` | 26 |
| `credit_transactions.description` | 12 |
| `projects.name` | 10 |
| `campaigns.name` | 9 |
| `lead_form_mappings.form_name` | 9 |
| `meta_ad_records.name` | 6 |
| `meta_ad_records.data` | 1 |
| **Total** | **2,728** |

These are review candidates, not proof of identical corruption. Some are reversible but outside the reviewed repair scope; others contain altered bytes, JSON-escaped historical text or no corroborating source. One raw Meta JSON value contains a replacement character, for which the discarded original bytes cannot be inferred from that value alone. Historical task output, financial descriptions and raw snapshots remain evidence and were not rewritten. Recover remaining values only from an authoritative source or separately reviewed exact repair proposal; do not bulk-decode entire tables or silently normalize them on display.

## Files changed

- `app/Support/Utf8Text.php`: strict validation, explicit BOM decoding, shared quoted/multiline CSV parser with comma/semicolon/tab header detection. No charset guessing, HTML-entity decoding or opportunistic mojibake repair during import.
- `app/Support/TextEncodingInspector.php`: heuristic flags and reversible **review proposals**, including strict byte round-trip validation; never mutates records itself.
- `app/Services/TextEncodingRepairService.php`: explicit allowlist, database fingerprint, encrypted backup verification, conflict guards, InnoDB check, transaction and read-back verification.
- `app/Console/Commands/AuditTextEncoding.php`: read-only scoped database metadata/text scan; Unicode-escaped JSON values inspected; sensitive proposals encrypted in private storage.
- `app/Console/Commands/RepairTextEncoding.php`: dry run by default; explicit reviewed plan and `--apply` required for writes.
- `app/Livewire/Leads/BulkLeadUpload.php`, `app/Livewire/Admin/OrganizationManager.php`: shared strict reader and Unicode-safe CSV downloads.
- `app/Livewire/Leads/UploadHistory.php`: Unicode-safe CSV error downloads.
- `app/Exports/BaseStyledExport.php`: explicit UTF-8/BOM for CSV output; existing XLSX workflow retained.
- `app/Services/MetaAdAccountService.php`, `app/Services/MetaLeadSyncService.php`: strict successful response decoding.
- `app/Traits/LogsWebhookPayload.php`, `app/Jobs/ProcessInboundLeadJob.php`: reject malformed text/JSON rather than silently dropping it.
- `scripts/audit-text-encoding.py`: read-only source UTF-8/BOM/replacement-character audit.
- `tests/Feature/EncodingAuditTest.php`: multilingual, file/CSV/Excel, API/webhook, actual campaign fixture and repair-safety tests.

Other concurrent checkout changes are outside this audit and were not reverted or included as encoding fixes.

## Verification

- Final source scan: 770 files, including this report, no invalid UTF-8, unexpected BOMs or literal replacement characters. Six review hits are intentional legacy bullet compatibility expressions/comments in `MetaSubmissionParser.php`, retained with its regression tests. This is automated source/layout coverage, not a manual visual inspection of every authenticated page.
- Test coverage includes English, Hindi, Marathi, Gujarati, Bengali, Tamil, Telugu, Kannada, Malayalam, Punjabi, Urdu, emoji, accents, smart punctuation, rupee sign and HTML-special characters.
- Strict UTF-8 and BOM-marked UTF-16LE/BE and UTF-32LE/BE preserve text; invalid legacy bytes and truncated UTF-16 are rejected without substitution.
- CSV import through Livewire stores the multilingual lead name unchanged in the isolated test database; quoted and multiline CSV, BOM headers and tab-separated UTF-16 tested.
- CSV/XLSX exports, Meta JSON responses, webhook logging, JSON output and HTML escaping round-trip exact text.
- Repair tests verify dry-run behavior, encrypted backup contents, unchanged unrelated row fields and refusal to overwrite concurrent edits.
- Directly affected regression suite: **45 tests / 293 assertions passed** in SQLite `:memory:`; the actual MySQL temporary-table probe independently verified the real connection/storage boundary.
- Broader run: one campaign-event assertion in `MetaCampaignLeadFetchTest` expects two `LeadCreated` events but sees zero, while both leads and their mappings are imported correctly. It also fails in isolation with the original committed Meta API client loaded. Event dispatch behavior was not changed as part of encoding work.
- Actual repair command returned `cells: 2427, verified: true`. A subsequent full read-only audit confirmed the remaining 2,728 candidates.

## Private evidence and operation

All paths below are relative to the configured private `local` storage disk, normally `storage/app/private/`. Do not publish these files or decrypted customer records.

- Before audit: `encoding-audit/20261130-102934-TYgKRC.json`
- Explicit reviewed plan: `encoding-audit/reviewed-plan-20261130.json`
- Verified encrypted backup: `encoding-audit/backup-20261130-103628-vKSIXfmd.enc`
- After audit: `encoding-audit/20261130-103743-YdqLaB.json`

```sh
python scripts/audit-text-encoding.py
php artisan encoding:audit
php artisan encoding:audit --table=leads --limit=100
php artisan encoding:repair encoding-audit/<audit>.json encoding-audit/<reviewed-plan>.json
php artisan encoding:repair encoding-audit/<audit>.json encoding-audit/<reviewed-plan>.json --apply
```

A plan is a JSON array of exact `table.column.id` references from the corresponding audit, not a wildcard. Old plans must not be reapplied: changed values fail their stored hashes. Keep the encrypted backup and the application encryption key securely; recovery needs that key. The backup contains exact original/corrected field values and IDs, permitting a separately reviewed rollback. Verify current values still equal the backed-up corrected values before any rollback to avoid overwriting subsequent user edits.

Future development must write UTF-8 source explicitly, retain UTF8MB4 session settings in backups/restores and integrations, and avoid legacy decoding or `//IGNORE`/substitution conversions. Correct upstream data rather than adding global display-time repair filters.
