
---
name: simarsel-markaz-sync
description: Implement, debug, or modify SiMarsel V2 Markaz transaction sync, downloader sync, reconciliation, historical backfill, or dashboard snapshots. Use only when a task directly affects these workflows. Does not authorize production imports or live Markaz data changes.
---

# SiMarsel V2 — Markaz Sync Development

This skill covers implementation, debugging, and modification of the Markaz synchronization system.

It does not authorize production imports, live Markaz API operations for testing, or modifications to live Markaz data.

Preserve data integrity, idempotency, and the approved Markaz integration contract throughout implementation.

## 1. Establish Task Scope and Contract

Before modifying code:

1. Follow applicable project instructions from `AGENTS.md`.
2. Read the current ticket, relevant acceptance criteria, and parent ticket when necessary.
3. Check the current branch, working tree, and relevant diffs.
4. Identify the affected sync workflow and its existing implementation.
5. Determine which approved design and data contracts apply to the change.

Treat approved tickets and designs as requirements and the repository as the current implementation.

If the approved contract conflicts with existing implementation, explicitly identify the discrepancy and its impact. Do not silently choose an interpretation or change business rules.

### Read documentation selectively

Read only the documentation and implementation necessary for the affected behavior:

- **Transaction identity, schema, status, or payment dates:** Read the relevant sections of the latest approved Markaz design, `docs/transaction-dates-coverage.md`, and affected migrations and models.
- **Promo classification or promo usage:** Inspect the relevant promo usage, normalization, and historical classification flow.
- **Downloader sync:** Inspect the `/api/user-daily` implementation, persistence flow, and existing platform/date uniqueness rule.
- **Retries, HTTP handling, or rate limiting:** Inspect the HTTP client, jobs, workers, shared rate limiter, and relevant configuration.
- **Historical backfill:** Inspect the existing backfill implementation, job scheduling, unit boundaries, and retry behavior.
- **Reconciliation:** Inspect the affected transaction fields, update rules, and reconciliation flow.
- **Dashboard snapshots:** Inspect the snapshot contract, required inputs, completion logic, and persistence flow.

Do not read unrelated documentation or inspect all sync components by default.

If documentation is already available in the active context, do not reread it unnecessarily.

### Contract discrepancies

The existing database schema may lag behind the approved Markaz contract.

In particular, verify the following whenever transaction persistence or identity is affected:

- Transaction identity and uniqueness.
- Platform separation.
- Nullable payment dates.
- Source and effective status.
- Latest Markaz payment timestamp.
- Last valid report payment date.
- Historical promo classification and snapshot storage.

Do not assume the existing global `trx_id` unique key is the final transaction identity.

If the approved contract or required business rule is unclear, report the ambiguity before implementing an irreversible data decision.

## 2. Sync Unit Design and Idempotency

Use small, independently retryable units.

A sync unit should be bounded by the relevant platform, dataset, and date window.

For every unit:

- Ensure repeated execution does not duplicate or corrupt data.
- Make partial progress recoverable.
- Record its execution outcome.
- Keep its processing independent from unrelated units where practical.
- Avoid loading an entire historical dataset into memory.

Normal synchronization must remain responsive while historical backfill runs at lower priority.

Use the existing Laravel services, jobs, and persistence patterns. Do not introduce a new orchestration or queue architecture without an actual requirement.

## 3. Transaction Synchronization

### API request contract

For normal transaction synchronization:

- Request `/api/transaction`.
- Use `date_by=created`.
- Do not apply a status filter.
- Retrieve all pages in order.
- Keep `per_page` within the approved limit.
- Validate pagination metadata and returned records before treating a page as successful.

Do not assume the first successful response means the entire date window was synchronized.

### Pagination and partial results

A unit is incomplete when a required page is missing, malformed, or fails to load.

- A failed or missing page must not be silently skipped.
- A later-page failure makes the unit partial.
- Saving individually validated pages is acceptable only when the operation is safe to retry.
- Never mark a unit or snapshot complete when required pages or inputs are missing.

Distinguish between a successful empty result and an unsuccessful request.

### Transaction identity

Use the approved composite identity:

`platform + Markaz transaction ID`

Do not use a global Markaz transaction ID as a unique identity across all platforms.

Preserve platform separation during inserts, updates, upserts, and reconciliation.

### Status and payment semantics

Keep these concepts separate:

1. Source status received from Markaz.
2. Effective status used by SiMarsel business logic.
3. Latest Markaz payment timestamp.
4. Last valid report payment date.

Do not collapse them into one field or derive one from another without an approved rule.

Additional requirements:

- Numeric status `0` is a valid value.
- Do not treat `0` as missing or false.
- Handle nullable payment dates explicitly.
- Preserve valid historical payment information according to the approved contract.
- Allow later status and payment changes to reconcile correctly.
- Do not discard historical promo classification during reconciliation.

Use explicit null checks rather than truthiness checks when handling numeric statuses or values where zero is valid.

### Promo normalization

Preserve the established promo classification and usage behavior.

When bulk upserts bypass Eloquent `saved` events, invoke the required promo normalization explicitly.

Do not assume model events execute during bulk operations.

Ensure that subsequent status and payment updates do not accidentally erase the historical promo classification required by the approved design.

## 4. Downloader Synchronization

Downloader data is an independent synchronization unit.

- Request `/api/user-daily`.
- Keep downloader synchronization separate from transaction synchronization.
- Preserve the existing platform/date uniqueness rule.
- Make repeated synchronization safe.
- Distinguish a valid zero-result response from a failed request.
- Do not interpret missing, malformed, or unsuccessful responses as valid zero data.

Do not couple downloader completion to transaction completion unless the approved contract explicitly requires that relationship.

## 5. API Protection and Failure Handling

### Shared rate limiting

Honor the approved requests-per-minute limit across all workers using the same API key.

Do not implement a per-process limiter when the contract requires a shared limit.

Inspect existing infrastructure and use its established shared coordination mechanism.

### Timeouts and retries

- Use finite connection and response timeouts.
- Use bounded retry attempts.
- Respect `Retry-After` on HTTP 429 responses.
- Retry only appropriate transient failures.
- Do not retry invalid parameters or authentication failures indefinitely.
- Avoid uncontrolled concurrent retries that amplify API load.
- Ensure exhausted retries produce an explicit failed or partial unit outcome.

Do not invent a new API rate limit or retry policy when an approved configuration already exists.

### Logging

Record each sync unit's lifecycle in `sync_logs`:

- `running`
- `success`
- `partial`
- `failed`

Include safe operational information such as:

- Platform and dataset.
- Relevant date window.
- Execution status.
- Safe processed, inserted, updated, or failed counts where available.
- Relevant error context.
- Execution timestamps when supported by the existing schema.

Do not log API tokens, credentials, or customer personal data.

Do not report a successful unit when required work has failed.

## 6. Historical Backfill and Reconciliation

Historical backfill must remain independently retryable and must not degrade normal sync responsiveness.

Preserve these rules:

- Process bounded platform, dataset, and date-window units.
- Avoid loading the entire historical dataset into memory.
- Keep backfill at lower priority than normal synchronization.
- Make retries safe after partial progress.
- Do not bypass transaction identity or data normalization rules during backfill.
- Ensure backfilled records follow the same approved persistence contract as normal synchronization.

Reconciliation must handle later Markaz changes without corrupting previously established information.

A later reconciliation may update current data and future snapshots according to the approved contract.

It must not silently rewrite an older completed dashboard snapshot.

## 7. Dashboard Snapshot Integrity

A complete dashboard snapshot can only be created after every required input for its unit has succeeded.

Distinguish:

- Complete snapshot.
- Partial or incomplete processing.
- Failed input acquisition.

Never convert a partial result into a completed snapshot.

Preserve the approved historical snapshot behavior when transaction statuses, payment dates, or promo classifications change later.

Do not assume that recalculating current transaction data automatically authorizes rewriting completed historical snapshots.

Inspect the existing snapshot contract before changing persistence or reconciliation behavior.

## 8. Testing and Verification

Select tests according to the behavior affected by the task.

Do not run every test in this section for every small change. However, do not omit critical regression cases when the change affects their corresponding invariants.

Use HTTP fakes for API behavior and the repository's existing test conventions.

### Transaction synchronization

When relevant, verify:

- Multiple pages are fetched and processed in order.
- A later-page failure makes the unit partial.
- Missing or malformed pagination metadata is rejected.
- A 429 response respects `Retry-After`.
- Retry limits and HTTP failures are handled correctly.
- Repeated synchronization does not create duplicates.
- The same Markaz transaction ID can exist on different platforms.
- Status changes update the correct fields.
- Numeric status `0` remains valid.
- Missing payment dates do not corrupt previously valid data.
- Promo classification remains correct after transaction updates.

### Downloader synchronization

When relevant, verify:

- Valid zero-result responses are handled as successful results.
- API failures are not interpreted as zero data.
- The platform/date uniqueness rule is preserved.
- Repeated synchronization remains safe.

### Rate limiting and worker behavior

When relevant, verify:

- Multiple workers sharing the same API key respect the approved request limit.
- Concurrent execution does not create duplicate or conflicting results.
- Retry behavior does not cause uncontrolled API requests.

### Snapshot and reconciliation behavior

When relevant, verify:

- Incomplete inputs cannot produce a completed snapshot.
- Reconciliation updates current transaction data correctly.
- Historical promo classification remains valid.
- Existing completed historical snapshots are not silently rewritten.
- Future snapshots use the appropriate reconciled data.

### Testing limitations

SQLite in-memory tests are useful for application-level behavior but cannot establish:

- MySQL-specific composite uniqueness and constraints.
- Production database locking behavior.
- Worker overlap and distributed rate limiting.
- Production memory capacity.
- Production processing performance.

Validate those separately in a safe integration environment when the change depends on them.

Do not run destructive database operations against non-disposable data.

Never run a live Markaz import or modify live Markaz records merely to test new code.

Do not claim production readiness based solely on unit test results.

## 9. Implementation Discipline

- Follow the existing SiMarsel architecture and conventions.
- Prefer the smallest change that satisfies the approved requirements.
- Do not refactor unrelated sync components.
- Do not introduce duplicate sync mechanisms.
- Preserve compatibility with existing data and approved contracts.
- Do not invent fields, status mappings, uniqueness rules, or business behavior.
- Avoid repeating investigation when the relevant implementation and evidence are already established.

When a task exposes an issue outside its scope, report it separately rather than expanding the implementation without approval.

## 10. Final Report

Keep the completion report concise and evidence-based.

Include:

### Implementation
- What changed.
- Which sync workflow or unit was affected.
- Files modified.

### Contract
- Relevant approved design or business rules applied.
- Any discrepancy between the approved contract and existing implementation.

### Verification
- Tests actually executed.
- Test results.
- Relevant scenarios not tested.
- Any integration or environment limitations.

### Remaining Risks
- Unverified assumptions.
- Outstanding decisions.
- Capacity, concurrency, or data-integrity risks that still require separate verification.

Never claim that a sync implementation is production-ready unless the relevant integration, operational, and data-integrity requirements have been independently verified.
