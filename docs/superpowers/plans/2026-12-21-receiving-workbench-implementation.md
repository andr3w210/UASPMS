# Receiving Workbench Implementation Plan

> **For agentic workers:** Native implementation in this chat. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Promote the Receiving workbench to the primary Receiving module and safely retire the old list/detail screens.

**Architecture:** Keep one Receiving controller and persistence path under `spams/modules/receiving/`. The plural `receivings/` list/detail routes are compatibility redirects, while IAR/RIS/correction endpoints remain available. The canonical entry submits the same strict field names and CSRF token; saved receipts reuse existing queries and gated downstream routes.

**Tech Stack:** PHP/mysqli, existing helpers and Bootstrap, vanilla JavaScript; no new dependencies or database schema changes.

**Spec:** `docs/superpowers/specs/2026-12-21-receiving-workbench-design.md`

## Global Constraints

- Preserve the current request schema, CSRF, authorization, audit logging, and transactional stock/property writes.
- Keep one canonical receiving save handler; do not duplicate business validation or stock-side effects.
- Support repeat partial receipts and preserve remaining PO balances.
- Supplies retain fractional quantities; equipment and semi-expendables retain whole-unit quantities.
- Do not change IAR eligibility, correction rules, document numbering, or COA behavior.
- Keep old list/detail URLs as compatibility routes, not as a second user-facing screen.

## Review Focus

- Invalid/rejected input must return to the new route with submitted values and messages intact.
- A PO with many lines or long descriptions must allow one-line navigation without losing other submitted values.
- Tracked details must remain tied to accepted units and hidden on ordinary supplies.
- Empty PO and fully received PO states must not expose a broken or misleading save form.
- History links must retain IAR status gates and correction authorization.

---

### Task 1: Canonical controller and compatibility routes

**Files:** Modify `spams/modules/receivings/index.php`; create `spams/modules/receiving/index.php`.

- [x] Move the existing shared controller under the canonical Receiving module and render only the workbench.
- [x] Ensure successful saves and validation failures return to the route that initiated them.
- [x] Keep old list/detail URLs compatible without exposing the legacy screens.

### Task 2: New workbench entry and history

**Files:** Create `spams/modules/receiving/workbench.php`.

- [x] Render a searchable/filterable PO queue with 12-card pagination, selected-PO summary, compact receipt header, responsive single-active-line delivery editor, live review summary, and submit control.
- [x] Keep every submitted field name and required detail input compatible with the shared handler.
- [x] Render saved receipt history and no-data states with links to new detail plus existing authorized IAR/correction and downstream RIS/distribution routes.
- [x] Provide keyboard-operable line navigation and preserve all entry values while switching lines.

### Task 3: New saved-receipt detail route

**Files:** Create `spams/modules/receiving/view.php`; modify `spams/modules/receivings/view.php`.

- [x] Reuse the existing authorized record/item/detail query and expose a new detail route without duplicating database logic.
- [x] Keep print and correction actions on the existing gated endpoints.

### Task 4: Primary navigation and route migration

**Files:** Modify `spams/includes/sidebar.php`; review changed files.

- [x] Replace duplicate Receiving navigation entries with one canonical Receiving link.
- [x] Update dashboard, PO, topbar, search, IAR, and correction links to the canonical screen.
- [x] Preserve administrator cancellation and downstream IAR/RIS/correction/distribution actions.
- [x] Lint each changed PHP file and inspect the browser route without submitting a real receipt.
- [x] Review diffs for unintended changes to receiving persistence and security behavior.

## Verification notes

- PHP lint passed for the changed Receiving controller, detail route, navigation, and new workbench route/view files.
- Browser review covered PO queue, entry form, accepted-quantity detail row expansion, live summary updates, paginated history, downstream actions, and saved receipt detail. No receipt was submitted.
- Browser review also confirmed PO search/filter values and the no-match state; PO pagination is configured at 12 cards per page.
- No database migration or test suite run was needed for this UI/controller-routing slice.
