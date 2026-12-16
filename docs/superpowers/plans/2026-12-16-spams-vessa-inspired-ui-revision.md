# SPAMS Vessa-Inspired UI Revision Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Carry the approved Vessa-inspired institutional visual direction through SPAMS’ module families while preserving UA identity, data, workflows, access, and official print output.

**Architecture:** Reuse the existing PHP/Bootstrap shell and shared stylesheets as the single visual source of truth. Add no dependency or new UI framework. Keep business logic and official print output unchanged; use shared CSS for cross-module patterns and make only narrow presentation markup adjustments where a shared rule cannot handle an existing module layout.

**Tech Stack:** Plain PHP, existing Bootstrap/Tabler assets, CSS tokens and shared styles, existing browser preview.

**Spec:** [2026-12-16-spams-vessa-inspired-ui-revision.md](../specs/2026-12-16-spams-vessa-inspired-ui-revision.md)

## Global Constraints

- Preserve the UA logo, navy/gold identity, existing labels, role-scoped metrics, URLs, workflows, and permissions.
- Do not modify business logic, SQL, permissions, role guards, request schemas, CSRF, audit behavior, values, or navigation destinations.
- Do not change PAR/ICS/IIRUP/WMR or other official print/PDF output.
- Do not use continuous loops, count-up animation, animated charts, scroll-jacking, parallax, or motion that delays a control.
- Respect `prefers-reduced-motion`; reduced-motion users receive immediate final states.
- Add no UI framework or dependency.
- Commit and push each module-family checkpoint using the established workflow.

## Review Focus

1. **Role-scoped dashboard values and actions:** keep all current PHP role filters, office scope, links, counts, and empty states unchanged; compare the dashboard diff and visible role guards.
2. **Small-screen layout:** inspect the dashboard at 360px, 768px, and 1280px and check that quick actions, cards, and tables stay usable without document overflow.
3. **Reduced motion:** emulate `prefers-reduced-motion: reduce`; confirm entrance effects and transitions resolve immediately.
4. **Keyboard focus:** tab through navigation and dashboard links/buttons; preserve visible focus and logical order.
5. **Print leakage:** keep new presentation rules screen-scoped; inspect one existing official print preview for unchanged form output.

---

### Task 1: Shared Shell and Dashboard Visual Exemplar

**Files:**
- Modify: `spams/assets/css/tokens.css`
- Modify: `spams/assets/css/ua-theme.css`
- Modify: `spams/assets/css/app.css`
- Modify: `spams/assets/css/ui-patterns.css`
- Modify only for presentation classes/wrappers: `spams/dashboard/index.php`
- Update: `docs/superpowers/plans/2026-12-16-spams-systemwide-ui.md`

**Interfaces:**
- Consumes: existing UA tokens, Tabler shell, role-aware dashboard arrays, and `dashboard-v2` markup.
- Produces: a warm neutral application canvas, rounded floating topbar, elevated shared surfaces, polished navy sidebar with gold active marker, and the refreshed dashboard exemplar. No PHP data or control interfaces change.

- [x] Add/reconcile semantic warm-canvas, surface, border, radius, and elevation tokens in `tokens.css`, keeping `--ua-navy: #1c355e` and `--ua-gold: #c49620`.
- [x] Restyle the shared topbar and sidebar in `ua-theme.css`/`app.css` using the approved concept; retain the current navigation labels, collapse behavior, notifications, user menu, and mobile shell behavior.
- [x] Restyle the existing dashboard welcome/title, quick actions, metric cards, work queue, exceptions, inventory movement, recent activity, and analytics with clear section rhythm and responsive surface hierarchy.
- [x] Remove the dashboard metric hover/transition disable only for interactive cards; add one-time section/card entrance motion and short hover/focus transitions without animating values or blocking interaction.
- [x] Verify reduced-motion CSS resolves new animation immediately; keep focus-visible styling and screen-only rules.
- [x] Review dashboard at 360px, 768px, and 1280px, including reduced-motion preference and keyboard focus. Document scroll width matched client width at all three sizes. The existing PAR acknowledgment preview rendered its official item/signature tables without shared UI stylesheets; no print control was invoked.
- [x] Run `C:\xampp\php\php.exe -l spams/dashboard/index.php`; `git diff --check` passed, and source diff review confirmed the PHP changes only move existing role-aware metric markup and add presentation classes/wrappers; no query or permission changes.
- [x] Commit and push this checkpoint (`7a577b9`, `feat(ui): refresh dashboard visual direction`). The user reviewed the concept and authorized continuing the rollout.

### Task 2: Shared Module Surfaces and Controls

**Files:**
- Modify: `spams/assets/css/tokens.css`
- Modify: `spams/assets/css/ua-theme.css`
- Modify: `spams/assets/css/app.css`
- Modify: `spams/assets/css/ui-patterns.css`

**Interfaces:**
- Consumes: semantic UA tokens and the approved dashboard/shell exemplar from Task 1.
- Produces: consistent warm canvas, page-heading hierarchy, card surfaces, form controls, buttons, tables, alerts, and one-time page-entry motion for all authenticated screen routes. New styles are screen-scoped and reduced-motion-safe.

- [x] Apply one shared card/surface system across module headings, filter panels, profile/form sections, table containers, and summaries without overriding each module's task-specific structure.
- [x] Refine page titles, section headings, table headers/row hover, labelled form controls, and primary/secondary button shapes for scanability.
- [x] Add brief page-entry and interactive feedback transitions for authenticated module pages; preserve immediate input/navigation and disable nonessential motion under reduced motion.
- [x] Keep dense tables compact and exclude inline/table editor fields from large-form sizing.
- [x] Review Employees, Purchase Orders, Asset Registry, Disposal Requests, and Reports at 360px, 768px, and 1280px; no document overflow. New styling is screen-scoped; existing official print rules were left unchanged.
- [x] No PHP files changed; visual-only diff reviewed and `git diff --check` passed. Committed and pushed the shared module-surface checkpoint as `5799c13` (`feat(ui): extend visual system across modules`).

### Task 3: Module-Family Exceptions and Responsive Fit

**Files:**
- Modify only as needed: presentation markup in representative routes under `spams/modules/` and `spams/auth/`.
- Update: `docs/ui-verification-inventory.md`.

**Interfaces:**
- Consumes: shared module surfaces from Task 2 and existing route/component patterns documented in the verification inventory.
- Produces: focused presentation fixes for real exceptions (dense operational tables, long forms, standalone login/account screens, master-data profile/form variants, calendar/transport pages), with no behavior changes.

- [x] Recheck representative routes for master data, purchase orders/receiving/distribution, registry/returns/disposal, reports/settings/messages, and trip tickets; authentication coverage remains as recorded in the prior route review.
- [x] No additional markup exception was confirmed. Retain route-specific content, actions, role guards, workflow, and validation unchanged.
- [x] Check reduced motion, focus visibility, narrow screens, and the existing official print-preview evidence; update the inventory to distinguish routes visually revisited from source-only coverage.
- [x] No PHP exception fix was required. The UI implementation checkpoint is the pushed `5799c13`; route-level evidence and remaining runtime dependencies are recorded in the verification inventory.

### Task 4: System-Wide Rollout Closeout

**Files:**
- Update: `docs/ui-verification-inventory.md`
- Update: this plan.

- [x] Record completed family checkpoints, validation evidence, and role/account/environment-dependent follow-up in the verification inventory.
- [x] Dashboard (`7a577b9`) and shared module surfaces (`5799c13`) are pushed to `origin/main`. The implementation worktree is clean after the closeout documentation checkpoint.
