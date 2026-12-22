# Issuance Workbench Design

## Intent

Redesign the existing Issuances screen so Supply Officers can select the
recipient, locate available supply stock, enter issue quantities, and review
saved RIS issuances in a clearer workflow. The screen should feel consistent
with the newer PO and Receiving workbenches without repeating page headers.

## Approaches

1. **Rebuild the existing screen (selected).** Keep `modules/issuances/index.php`
   as the route and transaction endpoint, and move/reshape its presentation as
   a focused workbench. This avoids a second route and preserves existing form
   fields, validation, stock updates, audit events, and RIS print links.
2. **Create a parallel Issuances route.** This would give a separate review
   URL, but adds another route and risks duplicating issuance behavior before
   the new screen is proven.
3. **Restyle the existing table only.** This is the least work, but leaves the
   current long form and stock-selection flow substantially unchanged.

## Proposed screen

- A single workbench heading with a short explanation; no duplicate page-title
  and breadcrumb header.
- A recipient-and-issuance-details section for date, office, employee, purpose,
  and remarks.
- A searchable stock workspace with PO filter, classification/item grouping,
  visible on-hand balances, and quantity/line-remarks inputs.
- A persistent review bar showing selected lots and estimated value, with the
  existing post action.
- A separate saved-issuance/RIS history section with current print behavior.
- Responsive layout that stacks details and stock on narrow screens, retains
  visible labels/focus states, and does not hide controls under the review bar.

## Constraints and non-goals

- Preserve role checks, strict request schema, CSRF protection, transaction
  boundaries, locked stock-balance validation, audit logging, and prepared SQL.
- Preserve whole-unit issuance rules for supplies and the existing RIS print
  endpoint; do not change COA classification or inventory accounting logic.
- No schema changes, new route, or changes to issuance business rules.
- Do not remove the existing PO filter, stock search/pagination, employee
  filtering, quantity validation, or responsive table fallback.

## Builder decisions

- Keep the established SPAMS typography, color tokens, Bootstrap components,
  and Bootstrap Icons.
- Reorganize the screen around recipient → select stock → review/post, keeping
  the current server-side payload shape intact.
- Keep the history visible below the encoding workspace, separated visually
  from the active transaction.

## Approval

Approved by the user on 2026-12-21; implementation keeps the existing route and transaction endpoint.
