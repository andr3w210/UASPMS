# Return Pool and Disposal Request Workflow Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Keep returned assets in the registry and Return Pool until explicit reissue or an approved disposal request is actually posted.

**Architecture:** Keep custody/availability on the existing return and asset records, while storing request lifecycle and selected return IDs in new disposal-request tables. The disposal handler will require an approved request for returned assets, preserve legacy safeguards, and write approval and disposal audit history. Request forms will use editable signatory role/name values from the existing Settings area and preserve the distinction between IIRUP and IIRUSP.

**Tech Stack:** Plain PHP, mysqli, MariaDB, HTML print views, numbered SQL migrations, existing request-schema/CSRF/role/audit helpers.

**Spec:** [2026-12-15-return-pool-disposal-workflow-design.md](../specs/2026-12-15-return-pool-disposal-workflow-design.md)

## Global Constraints

- Use prepared statements for SQL values; preserve strict request schemas, CSRF checks, role checks, and audit logs.
- Add a new numbered migration; never edit applied migrations.
- Preserve existing disposal safeguards, COA classifications, and no-depreciation treatment for semi-expendable property.
- Do not reinterpret existing `for_disposal` returns as approved requests; retain legacy records for review.
- Return Pool is the durable registry/custody view; creating or printing a request never posts disposal.
- Approval is a paper sign-off recorded by an authorized staff member in SPAMS; no online approver login is required.
- Signatory roles/titles and names remain editable in Administrator Settings; initial requester/approver role defaults are Supply Officer and University President.
- Do not commit unless separately requested.

## Review Focus

- Legacy `for_disposal` return rows must not become approved automatically: migration and compatibility tests assert they remain unapproved and disposal is blocked.
- One return cannot be in multiple active requests: transaction/unique active-item guard rejects duplicate selection.
- Rejected/cancelled requests release the items back to held pool, not distribution availability: lifecycle tests assert return status and availability remain safe.
- Approval recording must capture who recorded it, date, and signed-paper reference; unauthorized roles cannot approve.
- Partial request selection and mixed equipment/semi-expendable items must be separated into the correct forms without cross-classification or PPE depreciation applied to semi-expendables.

---

### Task 1: Add disposal-request persistence and migration

**Files:**
- Create: `database/138_return_disposal_requests.sql`
- Modify: `database/spamsdb_upgrade.sql` only if this file is the supported fresh-install bootstrap for numbered migrations; otherwise leave it unchanged and document migration application.
- Test: `scripts/tests/run.php` or focused migration/schema test in existing test harness.

**Interfaces:**
- Produce `disposal_requests` with document type (`iirup`/`iirusp`), request reference, workflow status (`pending_approval`, `approved`, `rejected`, `cancelled`, `posted`), requester snapshot, approval recorder/time/reference/remarks, and created/updated audit fields.
- Produce `disposal_request_items` linking each request to a unique return row and preserving source/type/item snapshot as needed for stable printed history.
- Enforce one active request per return item; allow re-request after rejected/cancelled only.

- [ ] Add idempotent tables/indexes/foreign keys consistent with project migration style; preserve all existing rows and do not backfill approval.
- [ ] Add a schema-level regression check that old `for_disposal` returns are not treated as approved and a return cannot be duplicated in active requests.
- [ ] Run focused migration/schema tests against a disposable test database; verify applying twice is safe where supported and rollback strategy is documented.

### Task 2: Make signatory role/title and names editable

**Files:**
- Modify: `spams/app/helpers/inventory_reports.php`
- Modify: `spams/modules/settings/inventory_report_signatories.php`
- Modify: `spams/modules/reports/iirup.php`
- Create or modify: `spams/modules/reports/iirusp.php`
- Test: settings/helper/form rendering tests in `scripts/tests/run.php`.

**Interfaces:**
- Add per-signatory title and name setting definitions with defaults; retain existing name keys for compatibility.
- Expose a shared read helper that returns saved/default title and name for each signatory.

- [ ] Add editable title fields and names for every displayed signatory, including Requested by (default Supply Officer) and Approved by (default University President); retain other current signatory fields.
- [ ] Use saved title/name values in the proper IIRUP and IIRUSP print layouts; blank names stay blank rather than fabricated.
- [ ] Test default values, saved overrides, HTML escaping, and legacy name-only settings.

### Task 3: Make Return Pool state neutral and request-aware

**Files:**
- Modify: `spams/modules/returns/index.php`
- Modify: `spams/includes/navigation.php` only if a dedicated request route is added.
- Test: Return Pool workflow tests in `scripts/tests/run.php`.

**Interfaces:**
- Replace the “For Disposal” choice with neutral hold/assessment plus existing ready-for-reissue action and a link/action to select the asset for a request.
- Selected items in active requests remain held and cannot be redistributed.

- [ ] Stop marking returned assets for disposal by default; retain old values as legacy/unapproved state and display them as needing review.
- [ ] Keep reissue release behavior transactional and prevent reissue while any pending/approved request owns the return.
- [ ] Test hold, reissue, old-value display, active-request lock, and safe behavior for legacy assets.

### Task 4: Implement disposal request creation, printing, and paper approval recording

**Files:**
- Create: `spams/modules/disposals/requests.php` (or the established disposal route if code inspection shows a better fit)
- Modify: `spams/modules/returns/index.php`
- Modify: `spams/modules/reports/iirup.php`
- Create: `spams/modules/reports/iirusp.php`
- Modify: `spams/includes/navigation.php` and `spams/modules/reports/index.php` if new routes need navigation.
- Test: request lifecycle tests in `scripts/tests/run.php`.

**Interfaces:**
- Request creation accepts a bounded list of eligible return IDs and a document type; server revalidates each item and classifies it as equipment/PPE or semi-expendable using existing authoritative data.
- Approval action accepts request ID, decision, signed-document/reference, and remarks; only authorized administrative/disposal roles may record it.

- [ ] Build requests from a subset of eligible Return Pool items; reject mixed form types and items already held by another active request.
- [ ] Render/print IIRUP and IIRUSP distinctly, following COA-supplied reference templates; request creation and printing never update `disposals` or mark assets disposed.
- [ ] Add paper approval recording with CSRF, strict request schema, server-side role authorization, transaction, and audit event; rejection/cancellation leaves assets safely held.
- [ ] Test invalid/missing IDs, duplicate selections, mixed types, paper approval evidence, unauthorized approval, rejection/cancellation, and print data escaping.

### Task 5: Gate disposal posting on approved requests

**Files:**
- Modify: `spams/modules/disposals/index.php`
- Modify: `spams/modules/property/inventory_reconciliation.php` and `spams/modules/property/unserviceable_review.php` to route returned assets into request flow rather than direct posting.
- Test: disposal posting tests in `scripts/tests/run.php`.

**Interfaces:**
- Disposal handler consumes an approved request item for returns; direct/manual non-return disposal behavior remains unchanged only where already allowed by policy.
- Successful disposal posting marks corresponding request/request items posted and removes active pool availability while retaining registry/history.

- [ ] Require an approved request for every returned asset; retain the current inspection/appraisal/proceeds/WMR validation, transaction, duplicate guard, and audit behavior.
- [ ] Lock request/items and asset rows in one transaction; prevent repeated posting and prevent concurrent reissue/approval/posting races.
- [ ] Test pending/rejected/cancelled/approved/posting states, duplicate submission, rollback on failed disposal, and existing legacy/non-return paths.

### Task 6: Reconcile legacy IIRUP draft and verify end-to-end

**Files:**
- Modify: `spams/modules/reports/iirup.php`
- Modify: `spams/modules/reports/iirusp.php`
- Modify: `docs/superpowers/specs/2026-12-15-return-pool-disposal-workflow-design.md` if implementation reveals a necessary product decision.
- Test: focused request/disposal workflow tests and PHP lint for every changed PHP file.

- [ ] Replace the current draft's `disposition_status = 'for_disposal'` source with saved disposal-request records; preserve COA fields and correct total/carrying-amount rules.
- [ ] Verify IIRUP uses PPE depreciation helper only; verify IIRUSP never computes PPE depreciation and matches the COA-provided semi-expendable reference form.
- [ ] Run focused tests, migration checks, `C:\xampp\php\php.exe -l` on changed PHP files, `git diff --check`, and an authorized browser flow using no operational mutations (or disposable records only).
- [ ] Record remaining migration/application instructions and confirm no old return was auto-approved or disposed.
