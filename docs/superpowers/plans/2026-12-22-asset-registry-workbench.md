# Asset Registry Workbench Implementation Plan

> **For agentic workers:** Implement inline in the current session. Preserve the existing route and registry behavior.

**Goal:** Redesign the Asset Registry presentation so users can search and inspect active assets more clearly.

**Architecture:** Keep all RBAC, query, filter, CSV, pagination, and QR selection behavior in `modules/property/index.php`. Move the page markup into a workbench view partial and use scoped styles to improve the hierarchy and responsive table.

**Tech Stack:** PHP, mysqli, Bootstrap, Bootstrap Icons, existing SPAMS CSS tokens, vanilla JavaScript.

**Spec:** `docs/superpowers/specs/2026-12-22-asset-registry-workbench-design.md`

## Global Constraints

- Preserve role-scoped office access and all current filters and registry actions.
- Do not change registry SQL, COA classification, depreciation, reconciliation, accounting, or report eligibility.
- No schema changes or new route.

## Review Focus

- Restricted users must not gain visibility of other offices.
- Every filter and removable filter chip must preserve other selected filters.
- Pagination and `per_page` changes must remain consistent with the result count.
- Bulk QR selection must submit only selected visible registry records.
- Wide asset details must stay inside the table scroll frame on narrow screens.

---

### Task 1: Rebuild the Asset Registry Presentation

**Files:**
- Modify: `spams/modules/property/index.php` (controller/render entrypoint)
- Create: `spams/modules/property/workbench.php` (view partial)
- Modify: `spams/assets/css/ua-theme.css` (scoped presentation)

**Interfaces:**
- Consumes existing registry state and data variables without changing their
  names or query semantics.
- Produces unchanged GET parameter names, export URL, row checkbox values,
  details links, pagination links, and bulk QR form contract.

- [x] Move the page markup into the partial; keep controller and JavaScript behavior intact.
- [x] Reorganize the page as hero, primary search, quick/advanced filters, result context, and asset table with QR batch tools.
- [x] Add responsive scoped styles and suppress the duplicate shared page header for this workbench.
- [x] Run PHP syntax checks and review the rendered page without mutating records. `git diff --check` needs CRLF-aware whitespace handling for the Windows PHP partial.
