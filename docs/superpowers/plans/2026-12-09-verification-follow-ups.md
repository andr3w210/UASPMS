# Verification Follow-ups Implementation Plan

**Goal:** Close all verification-report items that can be safely completed from this checkout and precisely document external dependencies.

**Architecture:** Reuse current PHP/report/security/UI patterns. Make report changes only where supplied COA references specify the requirement and existing data supports it. Do not change accounting policy, live data, or claim work-PC behavior without evidence.

**Tech Stack:** Plain PHP, mysqli, MariaDB, project audit scripts, supplied COA GAM reference files.

**Spec:** `docs/verification-report.md` (2026-12-08 continuation audit), `docs/coa-gap-report.md`, and `docs/coa-gam-reference/`.

## Global Constraints

- Use prepared statements for SQL values, strict request schemas, CSRF checks, role checks, and existing audit logging.
- Never hardcode classification thresholds or duplicate depreciation logic.
- No accounting/impairment values may be invented where the system does not capture them.
- Do not run destructive tests against operational data or perform deferred work-PC database changes.
- Do not commit.

## Review Focus

- Missing source values/sign-offs: represent as blank or explicitly unsupported; never fabricate them.
- Requesting Officer scope: avoid executing all-office queries before applying the office filter.
- Dynamic SQL findings: distinguish runtime application findings from one-off tools and honor only reviewable exact call sites.
- Historical report claims: update status only from fresh commands or source evidence.
- UI accessibility/deployment: do not claim rendered or host verification without direct checks.

## Tasks

### Task 1: Reconcile current security and layout audit findings

**Files:** `scripts/check_dynamic_sql.php`, `scripts/check_csrf_coverage.php`, `tools/audits/audit_module_layout.php`, `docs/verification-report.md`.

- [x] Run the current scanners and layout audit.
- [x] Review current runtime application findings; fingerprint-allowlist the two fixed-clause tag queries with exact rationale.
- [x] Review GET edit routes and sampled multipart forms; no concrete unsafe mutation found. Full route-by-route runtime exercise remains open.
- [x] Record current findings and verification evidence in the continuation audit.

### Task 2: Complete report/dashboard items supported by local references

**Files:** relevant report modules under `spams/modules/reports/`, `spams/dashboard/index.php`, focused existing logic tests, `docs/verification-report.md`.

- [x] Re-read repository form-gap evidence and inspect the existing IIRUP output/schema before changing report output.
- [x] Add only stored inspection/appraisal/OR/proceeds/remarks fields to IIRUP print/export; retain blank unsupported impairment.
- [x] Confirm the Requesting Officer query scope and actionable-list contract in current dashboard source; no code change was needed.
- [x] Run the full logic suite, PHP lint, security scans, and update the report with exact results.

### Task 3: Finish UI/static cleanup and accessible verification

**Files:** applicable PHP modules and stylesheets, `docs/verification-report.md`.

- [x] Inventory inline styles, shared status/table/form helper adoption, and page-layout classifications; preserve print templates and record exact scope/counts.
- [ ] Convert remaining inline styles selectively after contextual review; preserve standalone print templates and avoid a mechanical rewrite.
- [x] Check keyboard/focus, a representative contrast case, and responsive behavior across 17 authenticated routes in the shared browser.
- [ ] Complete page-by-page accessibility and rendered responsive review for the remaining authenticated routes.

### Task 4: Close externally dependent verification items

**Files:** `docs/verification-report.md`.

- [x] Check local Apache/MySQL service state, Tesseract availability, trip-ticket DB reachability, and localhost transport.
- [ ] Verify receiving-correction/RPCPPE concurrency in a disposable database and deployed HTTPS/live workflows when dependencies are available.
- [x] Install Tesseract 5.5.3.20260724 and exercise the authenticated PO scan endpoint with a synthetic image; no PO was saved.
- [ ] Obtain Accounting's authoritative decisions/templates for the remaining accounting policy and form-conformance questions.
- [x] Add a current dated status section that explicitly supersedes stale snapshot statements while preserving the audit history.

## 2026-12-09 continuation checkpoint

- Logic suite: 28/28 passed; changed PHP lint: 20/20 passed; dynamic SQL and CSRF scanners passed; layout audit reports no unclassified UI files; `git diff --check` passed.
- Responsive sweep: 17 routes at 360/390/768/1280; four additional overflow causes fixed and rechecked. Focus traversal and warning-badge contrast checked on Supply Count. Inventory: `docs/ui-verification-inventory.md`.
- Environment evidence: local Apache/MySQL services are running; Tesseract 5.5.3.20260724 installed and synthetic PO scan passed; trip-ticket DB unavailable; localhost HTTP does not verify deployed HTTPS. No business records were changed.
- Remaining external inputs: Accounting templates/policy and an isolated test database.

## Execution boundary

The later explicit instruction to “proceed to all” authorizes local implementation and verification. It does not provide work-PC access or Accounting decisions; those are not to be simulated or inferred.
