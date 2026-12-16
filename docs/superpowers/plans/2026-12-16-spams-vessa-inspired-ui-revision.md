# SPAMS Vessa-Inspired UI Revision Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Implement a visibly refreshed SPAMS dashboard exemplar using the approved Vessa-inspired institutional design while preserving UA identity, data, workflows, access, and official print output.

**Architecture:** Reuse the existing PHP/Bootstrap shell and shared stylesheets. Add no dependency or new UI framework. Keep dashboard data/query/role logic unchanged; limit PHP edits to presentation wrappers/classes only. Apply the shared shell and dashboard styles first, then pause for user review before extending the visual language to all modules.

**Tech Stack:** Plain PHP, existing Bootstrap/Tabler assets, CSS tokens and shared styles, existing browser preview.

**Spec:** [2026-12-16-spams-vessa-inspired-ui-revision.md](../specs/2026-12-16-spams-vessa-inspired-ui-revision.md)

## Global Constraints

- Preserve the UA logo, navy/gold identity, existing labels, role-scoped metrics, URLs, workflows, and permissions.
- Do not modify business logic, SQL, permissions, role guards, request schemas, CSRF, audit behavior, values, or navigation destinations.
- Do not change PAR/ICS/IIRUP/WMR or other official print/PDF output.
- Do not use continuous loops, count-up animation, animated charts, scroll-jacking, parallax, or motion that delays a control.
- Respect `prefers-reduced-motion`; reduced-motion users receive immediate final states.
- Add no UI framework or dependency.
- Commit and push the dashboard checkpoint so the user can inspect it; do not continue to remaining module families until the user reviews it.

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
- [ ] Commit and push this checkpoint. Stop for the user to inspect the dashboard before planning or modifying other module families.
