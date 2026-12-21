# PO Workbench Implementation Plan

> **For agentic workers:** Implement task by task in this chat. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Promote the reviewed PO Workbench into the canonical PO routes, including encoding, editing, and details, and retire the old user-facing PO screen.

**Architecture:** The canonical `spams/modules/purchase_orders/` routes render the workbench and continue to own PO request handling. The former preview URLs are thin redirects for compatibility. The GAM print view and PO persistence/security rules remain unchanged.

**Tech Stack:** Plain PHP, mysqli, Bootstrap, existing SPAMS helpers and CSS; no dependencies or schema migration.

**Spec:** `docs/superpowers/specs/2026-12-21-po-workbench-preview-design.md`

## Global Constraints

- Keep old preview URLs as compatibility redirects to the canonical workbench.
- Do not alter PO records, numbering, request validation, authorization, audit behavior, status transitions, classification rules, or GAM print output.
- Reuse existing PO save/edit rules; do not create a second persistence path.
- No database migration is planned.

## Review Focus

- Invalid POST and CSRF paths must continue through the existing checks and retain user input/errors.
- Partial property-item entry must keep its current state transitions and edit behavior.
- Long item descriptions and many lines must remain usable in encoding and details.
- The preview's route mode must not change rendering or redirects on the existing PO URLs.
- Permission-gated actions must remain unavailable to unauthorized roles.

### Task 1: Shared PO controller routing

**Files:** Modify `spams/modules/purchase_orders/index.php`, `create.php`, and `edit.php`; create preview route wrappers under `spams/modules/purchase_order_preview/`.

- [x] Add workbench routing to the canonical PO list/create/edit handlers.
- [x] Keep canonical URLs rendering the workbench; redirect former preview routes to canonical workbench pages.
- [x] Ensure create/edit POST, validation errors, and successful saves return to the canonical PO route.
- [x] Preserve strict schemas, CSRF, role checks, audit logging, and item persistence logic.

### Task 2: PO queue preview

**Files:** Create `spams/modules/purchase_order_preview/index.php` and preview-specific rendering.

- [x] Reuse current list filters/results and add a workbench-style header, status summary, clear filters, and responsive PO queue.
- [x] Link queue actions to canonical detail/edit/encode routes and existing gated receiving endpoints.
- [x] Preserve CSV export and filter query semantics.

### Task 3: Guided PO encoding and editing

**Files:** Create preview-specific encode/edit rendering under `spams/modules/purchase_order_preview/`.

- [x] Group header details, item lines, and final review into clearly labeled stages while retaining existing field names and JS behavior.
- [x] Include classification, description, UOM, quantity, unit cost, totals, and partial property-entry status.
- [x] Keep errors adjacent to fields and preserve entered values on validation failures.
- [x] Route submits through the existing PO handlers.

### Task 4: PO detail preview and navigation

**Files:** Modify `spams/modules/purchase_orders/view.php`; create preview detail rendering; update `spams/includes/navigation.php`.

- [x] Add a workbench detail presentation that reuses existing read queries and keeps the GAM print endpoint unchanged.
- [x] Preserve current edit, print, extension, demand letter, receiving, and related history actions according to existing permissions/status.
- [x] Keep only the canonical `Purchase Orders` navigation entry.

### Task 5: Validation

**Files:** All changed PHP and design/plan docs.

- [x] Run PHP syntax lint on every changed PHP file.
- [x] Inspect canonical and former preview PO routes in browser without submitting real operational records.
- [x] Review diff for duplicate writes, broken legacy paths, and changes to print behavior.
