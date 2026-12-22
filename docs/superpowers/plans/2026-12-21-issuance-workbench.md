# Issuance Workbench Implementation Plan

> **For agentic workers:** Implement task-by-task in this session; keep the existing transaction endpoint and behavior.

**Goal:** Rebuild the Issuances screen as a focused workbench for issuing consumable supplies and reviewing RIS history.

**Architecture:** Keep `modules/issuances/index.php` responsible for role checks, request validation, stock transactions, and data loading. Move the presentation into a workbench partial and apply scoped UI styles; preserve all existing form names/IDs used by validation and JavaScript.

**Tech Stack:** PHP, mysqli, Bootstrap, Bootstrap Icons, vanilla JavaScript, existing SPAMS CSS tokens.

**Spec:** `docs/superpowers/specs/2026-12-21-issuance-workbench-design.md`

## Global Constraints

- Preserve role checks, strict request schema, CSRF protection, transaction boundaries, locked stock-balance validation, audit logging, and prepared SQL.
- Preserve whole-unit issuance rules for supplies and the existing RIS print endpoint; do not change COA classification or inventory accounting logic.
- No schema changes or new route.
- Preserve the PO filter, stock search/pagination, employee filtering, quantity validation, and responsive table fallback.

## Review Focus

- Empty stock: keep the empty state and disable posting.
- Invalid or over-balance quantity: retain current input feedback and server-side rejection.
- Office changes: preserve employee filtering and unit-head default selection.
- Narrow screens: keep all form fields, quantity controls, and post action reachable without horizontal page overflow.
- Large stock lists: preserve client-side search, PO filtering, and pagination behavior.

---

### Task 1: Build the Issuance Workbench Presentation

**Files:**
- Modify: `spams/modules/issuances/index.php` (controller rendering entrypoint only)
- Create: `spams/modules/issuances/workbench.php` (view partial)
- Modify: `spams/assets/css/ua-theme.css` (scoped workbench styles)

**Interfaces:**
- Consumes: existing view variables (`$form`, `$errors`, `$flash`, `$stockItems`, `$groupedStockItems`, `$issuances`, `$offices`, `$employees`, `$purchaseOrders`, `$selectedPoId`, and stock summary values).
- Produces: same POST field names, DOM IDs, quantity input classes/data attributes, and RIS history links currently consumed by the controller and page JavaScript.

- [x] Move the presentation markup into the workbench partial without changing controller validation or POST handling.
- [x] Reorganize recipient fields, stock filters/table, selected-lot summary/post action, and RIS history into the approved layout.
- [x] Add responsive, accessible styles scoped to `.issuance-workbench` and preserve the existing SPAMS design tokens/icons.
- [x] Run PHP syntax checks on both changed PHP files and `git diff --check`; inspect the rendered screen without posting a transaction.
