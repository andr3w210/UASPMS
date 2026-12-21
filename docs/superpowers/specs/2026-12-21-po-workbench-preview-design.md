# Purchase Order Workbench

## Goal

Replace the user-facing PO list and encoding experience with a workbench that includes queue, encoding, editing, and review. The former preview URLs remain as compatibility redirects to the canonical PO routes.

## Rollout and safety

- Make `modules/purchase_orders/` the canonical workbench workflow.
- Remove the separate preview navigation entry and keep its old URLs as redirects so existing bookmarks remain usable.
- Do not alter existing PO records, database structure, PO numbering, validation, authorization, audit behavior, or the GAM-aligned print view.
- Reuse existing PO save/edit rules where practical; do not create a divergent data format or silently change workflow status semantics.
- No database migration is planned.

## Proposed flow

1. **PO queue:** Search by PO number or supplier; filter by status, fund, date range, and partial-entry state. Show supplier, PO date/number, amount, receiving progress, and next available actions. Keep the queue usable with many records through pagination and compact row/card presentation.
2. **Encode PO:** A guided form groups supplier/fund/procurement details, item lines, and final review. Item entry keeps classification, item description, UOM, quantity, and unit cost visible together; preserves current support for partial property-item entry and classifications. A summary shows totals and incomplete fields before save.
3. **Review PO:** A dedicated detail screen presents header facts and line items, with clear edit, print, extension, demand-letter, and receiving actions according to current permissions/status. The official GAM print output remains unchanged.
4. **Review in parallel:** The preview uses a distinct route and menu entry; staff can compare it without losing access to the current PO module.

## Visual structure

```text
Purchase Orders Preview                         [Encode Purchase Order]
Queue summary: Awaiting delivery | Partial | Completed | Cancelled
[Search PO or supplier] [Status] [Fund] [Date range] [Apply]
PO number | Supplier | Date | Fund | Amount | Receiving progress | Actions

Encode:  1 PO details  →  2 Item lines  →  3 Review & save
Review:  PO header / status / receiving progress
         Item line table and current authorized actions
```

## Non-goals

- Replacing the current Purchase Orders navigation or routes before review.
- Changing PO business rules, item classification/stock behavior, numbering, receiving logic, or official print layout.
- Database migration or rewriting existing records.

## Acceptance criteria

- The canonical Purchase Orders route shows the workbench and guided encode/edit flow.
- Legacy preview URLs redirect to canonical PO routes without losing query parameters.
- Existing request validation, CSRF, role permissions, audit events, data shape, and status transitions remain authoritative.
- The GAM-aligned PO print layout remains unchanged.
- The user can review the preview while the original PO module stays available.
