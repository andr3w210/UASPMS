# Asset Registry Workbench Design

## Intent

Make the existing Asset Registry easier to scan and use for locating assets
across system transactions and beginning balances, without weakening office
scope or changing accounting/reporting behavior.

## Approach

Redesign the existing `modules/property/index.php` screen in place. A parallel
route would duplicate a large, established registry flow and risk divergence in
RBAC, filtering, export, and QR printing; restyling only the table would leave
the current information hierarchy and duplicate header in place.

## Proposed screen

- One workbench heading, with the standard duplicate page heading suppressed.
- A clear hero with concise scope, active asset counts, and legacy-encode/export
  actions.
- Search as the primary action, quick filters as secondary shortcuts, and all
  detailed fields retained in a collapsible advanced-filter panel with active
  filter chips and clear actions.
- A readable result summary and pagination above/below the list.
- A table-focused asset list retaining every data field, asset details links,
  bulk QR selection/printing, CSV export, and narrow-screen horizontal scrolling
  inside the table frame rather than across the whole page.

## Constraints and non-goals

- Preserve `rbac_has_full_registry_access()` behavior and designated-office
  scoping, including the no-office-selected notice.
- Preserve source/type/RPCPPE and all advanced filters, active filter removal,
  pagination, CSV export, beginning-balance encoding, asset detail links, and
  bulk QR printing.
- Do not alter registry SQL, COA classification, depreciation, accounting,
  reconciliation, report eligibility, or asset identity data.
- No schema changes or new route.

## Builder decisions

- Use existing SPAMS Bootstrap components, Bootstrap Icons, and shared semantic
  styles; keep the current result table because it presents eight necessary
  data groups and supports dense registry lookup.
- Keep all query and access-control behavior in the current controller; move
  only the rendered page into a view partial.
- Ensure narrow layouts use a scrollable table frame and preserve visible
  labels, focus indicators, and row selection controls.

## Approval

Approved by the user on 2026-12-22 to redesign the existing screen in place for
review.
