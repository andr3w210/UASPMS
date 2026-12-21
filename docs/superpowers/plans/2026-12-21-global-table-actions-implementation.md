# Global Table Actions Implementation Plan

> **For agentic workers:** Implement this plan task-by-task in the current session. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Standardize row action columns across SPAMS with up to three primary icon controls, a three-dot overflow menu, and tooltips/accessibility labels.

**Architecture:** Add one shared initializer to `spams/assets/js/app.js` that detects exact Actions/Options header columns and restructures only their row cells. Add shared styles to `spams/assets/css/ua-theme.css`; preserve the existing interactive anchors/forms, their attributes, and server enforcement.

**Tech Stack:** Existing Bootstrap/Tabler, Bootstrap Icons, vanilla JavaScript, CSS.

**Spec:** `docs/superpowers/specs/2026-12-21-global-table-actions-design.md`

## Global Constraints

- Apply to standard list tables in SPAMS modules only.
- Preserve existing destinations, request methods, CSRF, permissions, confirmations, and action availability.
- Keep destructive and secondary actions in overflow; show up to three safe primary actions.
- Do not transform controls outside confirmed row action cells.

## Review Focus

- Cells with existing dropdown menus: preserve action controls and forms when relocating them.
- Cells with fewer than three safe actions: do not promote destructive actions to fill slots.
- Icon-only and unfamiliar actions: provide a useful accessible label/tooltip; unknown actions remain in overflow.
- Permission-gated actions: only render controls already present in the response.
- Tables with non-action columns named `Action`: avoid matching unless the header is an exact supported action-column label.

### Task 1: Shared row-action normalization

**Files:** Modify `spams/assets/js/app.js`.

- [x] Detect exact `Actions` and `Options` table headers and process each data row once.
- [x] Collect existing direct links/buttons/forms and existing dropdown-menu actions without changing their attributes or form contents.
- [x] Prioritize View, Edit, then the main workflow action; keep destructive and other actions in the overflow menu.
- [x] Add accessible labels and Bootstrap tooltips to visible icon-only controls; add a labelled three-dot overflow toggle.

### Task 2: Shared visual treatment

**Files:** Modify `spams/assets/css/ua-theme.css`.

- [x] Add compact, consistent icon-button spacing and focus-visible styles.
- [x] Keep overflow menus above clipped table/card containers using existing fixed Popper conventions.
- [x] Preserve responsive table scrolling and usable hit areas.

### Task 3: Validation

**Files:** Changed shared JS/CSS and representative rendered pages.

- [x] Inspect representative PO and master-data tables in browser without submitting or mutating records.
- [x] Check rows with multiple actions, rows with one/two actions, and rows with existing dropdowns/forms.
- [x] Run `git diff --check` and JavaScript syntax check; no automated tests were added or run.
