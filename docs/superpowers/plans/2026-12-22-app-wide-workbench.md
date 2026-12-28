# App-Wide Workbench and Dashboard Implementation Plan

> **For agentic workers:** Execute inline in the current session and track tasks with these checkboxes.

**Goal:** Make SPAMS visually consistent across modules and redesign the dashboard around day-to-day work.

**Architecture:** Use shared theme styles and the existing master-data renderer for broad coverage; make focused presentation-only changes to the dashboard and core module workbenches. Preserve existing PHP query and action contracts.

**Tech Stack:** PHP, Bootstrap/Tabler, existing CSS tokens, vanilla JavaScript.

**Spec:** `docs/superpowers/specs/2026-12-22-app-wide-workbench-design.md`

## Global Constraints

- Do not change business logic, SQL semantics, permissions, validation, schemas, or accounting calculations.
- Keep printable document/report layouts unchanged.
- Reuse existing components and tokens; do not add dependencies.

## Review Focus

- Role-filtered dashboard cards must remain restricted to the same roles as before.
- Form labels, validation errors, and keyboard focus must remain visible after styling changes.
- Wide tables must remain horizontally usable without breaking page width.
- Existing URLs, GET/POST names, and action links must be preserved.
- Print outputs must remain visually unchanged.

---

### Task 1: Establish shared module visual conventions

**Files:**
- Modify: `spams/assets/css/ua-theme.css`
- Modify: `spams/assets/css/ui-patterns.css` when a shared pattern needs a small correction
- Modify: `spams/app/helpers/master_data.php` only if markup needs a presentation hook

- [x] Add consistent responsive page-heading, card, form, filter, table, and focus treatments, scoped to the app shell.
- [x] Ensure existing bespoke workbench class rules keep their module-specific look.
- [x] Check CSS diff and representative responsive selectors.

### Task 2: Rework the dashboard hierarchy

**Files:**
- Modify: `spams/dashboard/index.php`
- Modify: `spams/assets/css/ua-theme.css`

- [x] Reorder presentation to role-aware quick actions, “Needs attention” summary/queue, inventory and movement, then analytics.
- [x] Keep all existing data variables, role filters, destinations, and queue links unchanged.
- [x] Keep a single h1 and provide responsive section navigation.
- [x] Check PHP syntax and live rendering without submitting any actions.

### Task 3: Align core operation and master-data pages

**Files:**
- Modify core workbench entry views in `spams/modules/purchase_orders/`, `receiving/`, `distributions/`, `issuances/`, and `property/` only where needed for consistency.
- Shared renderer: `spams/app/helpers/master_data.php`.
- Modify supporting screen entrypoints in `disposals/`, `reports/`, `settings/`, `suppliers/`, and `trip_tickets/` only to remove duplicate shell headings when a screen already has a purpose-built h1.

- [x] Bring major list and form pages onto shared page spacing and control conventions, retaining all fields, actions, and record information.
- [x] Keep module-specific high-level workbench layouts distinct where that aids the task.
- [x] Review representative list/form pages; avoid touching generated print templates.
- [x] Apply shared polish and single-heading behavior to supporting screens with a custom page heading.
- [x] Give Returns, Disposals, Transfers, Maintenance, Audit Activity, Stock Catalog, Search, Messages, and Trip Tickets dedicated page hierarchy and task-focused controls.
- [x] Strengthen all config-driven master-data lists with a reference-data heading, module icon, result total, and clearer filter/table grouping.

### Task 4: Validate and summarize

- [x] Run PHP syntax checks on changed PHP files and `git diff --check`.
- [x] Review dashboard and a representative master-data list in the browser.
- [x] Keep print/document outputs on their existing print-first layouts.
