# Distribution Desk Design

## Goal

Recreate the Distribution module as a clear workflow for property officers to find accepted trackable property, assign it to an office/employee, post accountability, and review/print existing PAR and ICS records.

## Approaches

1. **New parallel distribution implementation:** create another controller and duplicate queries/transactions. Rejected because it risks divergent property numbering, COA classification, audit, and cancellation behavior.
2. **Rebuild presentation on the existing route family (chosen):** retain the existing controller, handler, security checks, and official print routes while replacing the list/encoding workspace UI. This provides a full visible redesign without duplicating transaction logic.
3. **Incremental styling only:** rejected because it would not solve the existing screen hierarchy and work-queue navigation.

## User flow

1. Distribution Desk opens on a work queue of completed/partial receiving records with undistributed trackable units.
2. User chooses PAR for equipment, or ICS and high-/low-value semi-expendable subtype.
3. User opens one receiving record, selects available item units, assigns the office and accountable employee, reviews, and posts.
4. User returns to the desk to search/filter posted accountability records and open details, edit eligible headers/details, print official PAR/ICS, print QR tags, or review print history.

## Boundaries

- One source receiving record per distribution transaction; multiple eligible lines/units from that receiving may be selected.
- Preserve active `property_thresholds` and the existing PAR/ICS classification routing.
- Preserve low-value semi-expendable per-unit identity tracking.
- Consumables remain in the RIS issuance flow, not Distribution.
- Preserve roles, prepared SQL, strict request schemas, CSRF, transactions, audit logging, document numbering, cancellation/correction, and official print templates.
- Existing URLs remain valid. This is a UI redesign, not a schema or accounting migration.

## Screen sketch

```text
Distribution Desk                         [Create PAR] [Create ICS]
Ready to distribute                       Posted history
Search receiving / PO / supplier           Search records / PAR / ICS filters
┌ Receiving queue ──────────────┐          ┌ Posted record table ───────────┐
│ IAR / PO · Supplier · Date    │          │ Document · Office · Employee   │
│ available units · Open queue  │          │ status · view / print actions  │
└───────────────────────────────┘          └────────────────────────────────┘

Create: document type → source receiving → item/unit selection → accountability → review/post
```
