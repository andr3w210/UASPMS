# SPAMS System-Wide UI Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Apply the approved University of Antique visual system consistently across SPAMS' user-facing modules, retaining each module's current content, workflow, permissions, and official print output.

**Progress:** Implementation Tasks 1–8 have been completed and checkpointed. Task 9's route inventory, representative viewport audit, concrete CSS correction, and verification record are complete. Additional runtime checks requiring Supply Officer/Requesting Officer sessions, a controlled Messages account, or the separate trip-ticket database remain documented as environment-dependent follow-up.

**Visual direction follow-up:** The user approved a stronger Vessa-inspired visual direction after noting that the first rollout was too subtle. Implement the dashboard exemplar checkpoint in [2026-12-16-spams-vessa-inspired-ui-revision.md](./2026-12-16-spams-vessa-inspired-ui-revision.md) and stop for user review before expanding the redesigned visual language to every module family.

**Architecture:** Extend the existing shared CSS tokens and stylesheets as the single visual source of truth, then apply them in module-family batches. Use the dashboard as the first reviewed exemplar; keep PHP changes limited to presentation structure and preserve all existing queries, handlers, validations, URLs, and role checks.

**Tech Stack:** Plain PHP, existing Tabler/Bootstrap styles, shared CSS (`tokens.css`, `app.css`, `ua-theme.css`, `ui-patterns.css`), browser-based visual review.

**Spec:** [2026-12-16-spams-systemwide-ui-design.md](../specs/2026-12-16-spams-systemwide-ui-design.md)

## Global Constraints

- Do not change business logic, role checks, permissions, data queries, URLs, validation, or audit behavior as part of the visual redesign.
- Do not redesign or alter official PAR, ICS, IIRUP, WMR, and other print/PDF layouts; screen-only styling must not leak into print.
- Do not use decorative animation that delays work, causes layout shifts, obscures data, loops continuously, or makes values appear to change.
- Do not replace functional, content-heavy screens with simplified mock dashboard cards.
- Respect `prefers-reduced-motion` globally; reduced-motion users receive immediate final states.
- Retain University of Antique identity and the existing navy/blue foundation.
- Preserve role-scoped data visibility, especially Requesting Officer dashboard content.
- Use the current shared stylesheets and components; add no UI framework or dependency.
- Commit and push each reviewed implementation checkpoint, staging only files belonging to that checkpoint.

## Review Focus

1. **Role-specific content and navigation:** Verify dashboard and module navigation retain current authorization visibility and office scope (Task 2 and final review).
2. **Print leakage:** Verify dashboard/module-screen rules do not alter official print/PDF form dimensions or output (Task 1, Task 7, final review).
3. **Narrow viewport overflow:** Check dense tables, filters, forms, and action menus at phone/tablet widths (Tasks 3–8 and final review).
4. **Reduced motion and focus:** Check immediate reduced-motion states and visible keyboard focus on shared controls and dashboard cards (Tasks 1–2 and final review).
5. **Existing interaction overlays:** Check Select2, dropdowns, modals, and sticky table actions remain visible and operable after shared surface changes (Tasks 1, 3–8).

## File Map

- `spams/assets/css/tokens.css`: shared semantic design tokens, preserving current UA colors and framework mappings.
- `spams/assets/css/ua-theme.css`: shared application shell and core component styling.
- `spams/assets/css/app.css`: existing app-specific component and responsive styles.
- `spams/assets/css/ui-patterns.css`: reusable interaction patterns and accessible motion rules.
- `spams/dashboard/index.php`: dashboard information hierarchy and semantic presentation only.
- `spams/app/helpers/master_data.php`: shared list/profile/form presentation used by master-data routes; do not alter its save/query behavior.
- `spams/modules/**`: module-specific screen markup/styles only where common patterns do not cover the route; mixed print/screen files must keep print output unchanged.
- `docs/ui-verification-inventory.md` (create): route-family checklist and visual review record for this rollout.

## Execution Approach

Implement inline in this worktree, one independently reviewable module-family task at a time. Do not delegate. Each task ends with a focused visual/functional regression review, PHP syntax lint for changed PHP files, and a dedicated commit/push checkpoint. The final route pass records exclusions for print-only output and any justified module-specific presentation.

---

### Task 1: Shared Design Tokens, Shell, and Motion Rules

**Files:**
- Modify: `spams/assets/css/tokens.css`
- Modify: `spams/assets/css/ua-theme.css`
- Modify: `spams/assets/css/app.css`
- Modify: `spams/assets/css/ui-patterns.css`
- Review: `spams/includes/header.php`, `spams/includes/sidebar.php`, `spams/includes/topbar.php`

**Interfaces:**
- Consumes: the existing UA color tokens, Tabler variables, shared shell markup, and existing responsive/overlay rules.
- Produces: consistent semantic surface, text, border, shadow, spacing, focus, state, and motion tokens usable by all module batches.

- [x] Add/reconcile semantic tokens for app surfaces, text, borders, elevation, spacing, and short motion timings without changing existing UA brand colors.
- [x] Apply tokens to shared shell, page headers, cards, buttons, tables, form controls, status badges, dropdowns, and focus-visible states; keep selector scope under existing application classes where practical.
- [x] Add concise, non-blocking state transitions; ensure all motion resolves immediately under `prefers-reduced-motion` and does not introduce layout shift.
- [x] Manually review an authenticated list route, a complex form route, a dropdown/Select2 route, and a print preview at desktop and narrow widths; confirm print output is unchanged.
- [x] Run `C:\xampp\php\php.exe -l` on any changed PHP file (none expected); inspect CSS diff and `git diff --check`.
- [x] Commit and push the shared-foundation checkpoint.

### Task 2: Dashboard as the Design Exemplar

**Files:**
- Modify: `spams/dashboard/index.php`
- Modify: dashboard rules in `spams/assets/css/app.css` and/or `spams/assets/css/ui-patterns.css`

**Interfaces:**
- Consumes: shared design tokens/components from Task 1 and the dashboard's existing role-aware data structures.
- Produces: the approved dashboard order and visual pattern for later module batches; no new data/query behavior.

- [x] Reorder existing sections to put pending work/actionable queue and important exceptions before key metric cards, then inventory/movement, recent activity, and analytics.
- [x] Present the existing welcome/context, quick actions, metric cards, queue, alerts, charts, and report links with consistent spacing, hierarchy, and mobile stacking.
- [x] Retain current values, URLs, role conditions, and empty states; do not add count-up animation or fictitious live indicators.
- [x] Review Administrator/Supply role and Requesting Officer dashboard paths if test accounts are already available; otherwise statically verify role guards are unchanged and record runtime role review as pending.
- [x] Visually review desktop/tablet/phone widths, keyboard focus, and reduced-motion behavior; lint PHP and inspect diff.
- [x] Commit and push the dashboard checkpoint.

### Task 3: Master Data, Catalog, and Identity Screens

**Files:**
- Modify as needed: `spams/app/helpers/master_data.php`
- Modify as needed: screens in `spams/modules/employees/`, `suppliers/`, `offices/`, `departments/`, `funds/`, `account_codes/`, `classifications/`, `brands/`, `models/`, `locations/`, `mode_of_procurements/`, `unit_of_measures/`, `responsibility_codes/`, `categories/`, `stock_catalog/`, `users/`
- Modify: `spams/assets/css/app.css`, `ua-theme.css`, or `ui-patterns.css` only for reusable gaps found in the review.

**Interfaces:**
- Consumes: shared shell and component tokens from Task 1; the dashboard exemplar from Task 2.
- Produces: consistent list/profile/form styling, including exceptions such as COA-sensitive classifications and account codes without changing their behavior.

- [x] Apply the list/profile/form visual patterns to routes using `master_data_page_list`, `master_data_page_view`, and `master_data_page_form` through the shared helper first.
- [x] Review standalone modules and preserve module-specific columns, filters, validation, role-gated actions, Select2 behavior, and existing action dropdowns.
- [x] Review representative master-data list, profile, create/edit form, and COA-specific classification/account-code pages at desktop and narrow widths.
- [x] Lint each changed PHP file; inspect diffs for accidental changes to SQL, request schemas, CSRF, or save handlers.
- [x] Commit and push the master-data checkpoint.

### Task 4: Procurement, Receiving, Issuance, Distribution, and Transfer Screens

**Files:**
- Modify as needed: screens in `spams/modules/purchase_orders/`, `receivings/`, `issuances/`, `distributions/`, and `transfers/`
- Modify: shared CSS files only for reusable component gaps.

**Interfaces:**
- Consumes: shared tokens/components and module-family patterns from Tasks 1–3.
- Produces: consistent operational list, detail, encoding, and review screens while preserving existing transaction behavior.

- [x] Apply the shared page-heading, filter, form-section, summary-card, table, status, and action hierarchy to applicable routes.
- [x] Preserve all multi-step workflows, CSRF/schema validation, action availability, saved input, document numbering, and role checks.
- [x] Keep PAR/ICS, IAR, RIS, PTR/ITR, acknowledgment, and other official print areas unchanged; apply screen changes only around them.
- [x] Review long forms, sticky actions, table overflow, Select2, dropdowns, and confirmation dialogs at desktop and narrow widths.
- [x] Lint changed PHP files and inspect diffs for changes outside presentation.
- [x] Commit and push the operational-workflow checkpoint.

### Task 5: Property Registry and Asset Lifecycle Screens

**Files:**
- Modify as needed: screens in `spams/modules/property/`, `returns/`, and `disposals/`
- Modify: shared CSS files only for reusable component gaps.

**Interfaces:**
- Consumes: shared visual system and workflow patterns from Tasks 1–4.
- Produces: consistent registry, asset detail, return-pool, count, reconciliation, disposal-request, and disposal screens.

- [x] Apply the shared visual patterns to registry lists/details, return-pool screens, disposal request lists/drafts, inspection/posting screens, reconciliation, and inventory count screens.
- [x] Preserve asset state, item availability, cancellation, approval, deletion, audit, search/filter, and save-draft behaviors exactly.
- [x] Preserve any COA calculations and existing printable inventory/count/ledger layouts; no data or accounting logic changes.
- [x] Review asset-detail actions, large filters, dense lists, draft-selection summaries, and responsive table treatment.
- [x] Lint changed PHP files and inspect diffs for altered data operations or state transitions.
- [x] Commit and push the property-lifecycle checkpoint.

### Task 6: Reports, Settings, Messages, Search, Audit, and Maintenance Screens

**Files:**
- Modify as needed: `spams/modules/reports/` (screen portions), `settings/`, `messages/`, `search/`, `audit_log/`, and `maintenance/`
- Modify: shared CSS files only for reusable component gaps.

**Interfaces:**
- Consumes: shared visual system and reviewed operational patterns from Tasks 1–5.
- Produces: consistent report landing/filter screens and system utility/settings screens.

- [x] Apply shared headings, filters, forms, summary cards, tables, alerts, and action placement to report screens and system utilities.
- [x] Keep report queries, calculations, export formats, route permissions, setting semantics, and message actions unchanged.
- [x] Do not restyle print-only HTML, print CSS, or official report form layouts; when a PHP file mixes screen and print output, restrict new rules to non-print content.
- [x] Review report filters/exports, settings forms, empty/error states, audit-log tables, and message screens at narrow widths and with keyboard navigation.
- [x] Lint changed PHP files and inspect diffs for any non-visual report or settings behavior changes.
- [x] Commit and push the reports-and-utilities checkpoint.

### Task 7: Trip Ticket and Transport Screens

**Files:**
- Modify as needed: screen portions in `spams/modules/trip_tickets/`
- Modify: shared CSS files only for reusable component gaps.

**Interfaces:**
- Consumes: shared visual system and form/table patterns from Tasks 1–6.
- Produces: visually consistent transport, schedule, vehicle, fuel-RIS, and transport-report screens without changing the separate trip-ticket database behavior.

- [x] Apply shared page, calendar, form, table, status, and action patterns to transport screens.
- [x] Preserve role visibility, trip workflow, SMS gateway interactions, fuel RIS behavior, and database boundaries.
- [x] Keep trip ticket/fuel RIS print layouts unchanged and review responsive calendar/table behavior.
- [x] Lint changed PHP files and inspect diffs for changes to SQL, validations, or transport workflow logic.
- [x] Commit and push the transport checkpoint.

### Task 8: Authentication and Remaining User-Facing Routes

**Files:**
- Modify as needed: `spams/auth/`, `spams/modules/index.php`, and any module routes not covered by Tasks 3–7.
- Modify: shared CSS files only for reusable component gaps.

**Interfaces:**
- Consumes: all shared patterns produced by Tasks 1–7.
- Produces: consistent entry, account, and remaining module screens across the user-facing application.

- [x] Review the route inventory and account for every non-print user-facing PHP route in `spams/` not yet covered; apply the appropriate shared pattern or document a justified exception.
- [x] Align login, password/account, module landing, and remaining routes with the approved brand and shared components while preserving authentication/security behavior.
- [x] Lint all changed PHP files; inspect diffs for altered authentication, CSRF, role, or session behavior.
- [x] Commit and push the remaining-routes checkpoint.

### Task 9: Cross-Module Visual Audit and Rollout Record

**Files:**
- Create/Update: `docs/ui-verification-inventory.md`
- Modify only defects found in Tasks 1–8.

**Interfaces:**
- Consumes: all completed module-family checkpoints.
- Produces: a traceable inventory of reviewed routes, viewport conditions, exceptions, and remaining verification.

- [x] Inventory all non-print user-facing routes by module and record review status; explicitly identify excluded print-only pages.
- [x] Review representative high-risk routes across all module families at 360px, 768px, and 1280px widths; include reduced-motion and keyboard-focus checks.
- [x] Verify shared navigation, overlays, sticky columns, tables, forms, and error/empty states; confirm official print output is unaffected on representative mixed print/screen routes.
- [x] Fix the reproduced shared-gutter overflow and lint any PHP files changed during the final pass (CSS-only correction; no PHP files changed).
- [x] Commit and push the audit record and final visual correction.

Environment-dependent runtime checks remain listed under **Remaining runtime review** in `docs/ui-verification-inventory.md`; these are not claimed as completed by the Administrator-session viewport audit.

## Self-Review Notes

- Spec coverage: shared design language, dashboard hierarchy, motion/accessibility, incremental module rollout, role-data preservation, and print/PDF exclusions are assigned to Tasks 1–9.
- No shared-helper interface changes are planned; common master-data presentation is reused through existing `master_data_page_*` functions.
- The scope is intentionally decomposed into reviewable module families because the repository has a large and varied set of PHP routes; each checkpoint can be reviewed before the next family.
- Automated test suites are not added to this visual-only plan. Per-task verification uses changed-file PHP lint where applicable and direct visual/interaction review; no database records are modified.
