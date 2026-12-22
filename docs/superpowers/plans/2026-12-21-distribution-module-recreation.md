# Distribution Module Recreation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Recreate the Distribution desk and encoder UI while retaining transaction and official-document behavior.

**Architecture:** Keep the existing `spams/modules/distributions/` controller and route family. Restructure list and create views around the approved queue-first flow; retain the current POST handlers, view/edit routes, document-number helper, audit trail, and PAR/ICS output templates.

**Tech Stack:** PHP, mysqli, Bootstrap, existing SPAMS CSS/JS.

**Spec:** `docs/superpowers/specs/2026-12-21-distribution-desk-design.md`

## Global Constraints

- Use prepared statements for SQL values; preserve strict request schemas, CSRF, role checks, and audit logging.
- Use the active `property_thresholds` row; do not hardcode classification thresholds.
- Keep one receiving record per distribution transaction; preserve per-unit tagging for low-value semi-expendable property.
- Consumable supplies remain on RIS; official PAR/ICS print layouts are not redesigned.
- Do not change schema or remove existing routes.
- Do not commit or push unless separately asked.

## Review Focus

- Queue only includes accepted eligible units not already distributed.
- High/low-value ICS and equipment PAR routing stays correct.
- Selected unit validation, property numbering, and receiving locks remain server-side.
- Existing print, QR, edit, cancellation, and correction actions remain available under their current permissions.
- Empty, filtered, long-description, and mobile states remain understandable.

### Task 1: Queue-first Distribution Desk

**Files:**
- Modify: `spams/modules/distributions/index.php`
- Modify: `spams/assets/css/ua-theme.css`

- [x] Replace the single posted-record-first layout with a queue-first desk and a distinct posted-history area; keep existing filters, exports, bulk print, and action links.
- [x] Add clear PAR / ICS entry points and receiving queue metadata without changing SQL criteria or handlers.
- [x] Verify list routes and browser rendering; run PHP lint and `git diff --check`.

### Task 2: Distribution encoder experience

**Files:**
- Modify: `spams/modules/distributions/index.php`
- Modify: `spams/assets/css/ua-theme.css`

- [x] Reorganize the create-mode view into document type, source receiving, unit selection, accountability, and review/post steps.
- [x] Preserve all form names/IDs used by existing validation, AJAX preview, employee filtering, unit selection, and posting JavaScript.
- [x] Verify PAR, ICS-HV, ICS-LV entry URLs and that no form submission occurs during browser review; run PHP lint and `git diff --check`.

### Task 3: Distribution detail and edit experience

**Files:**
- Modify: `spams/modules/distributions/view.php`
- Modify: `spams/modules/distributions/index.php`
- Modify: `spams/assets/css/ua-theme.css`

- [x] Align the detail screen and edit header to the shared SPAMS shell while preserving cancellation and per-unit correction controls.
- [x] Keep official PAR/ICS output routes and the detail page’s print behavior.
- [x] Inspect an existing detail record without submitting changes and run PHP lint plus `git diff --check`.
