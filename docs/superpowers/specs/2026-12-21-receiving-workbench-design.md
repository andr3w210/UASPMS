# Receiving Workbench Design

## Goal

Make the Receiving Desk the single primary Receiving module, with a safer migration from the former screen and no changes to stored receiving records.

## Rollout

- Promote `spams/modules/receiving/` as the canonical route and show one `Receiving` navigation item.
- Retire the old receiving list/detail screens. Preserve old URLs as compatibility redirects, and keep IAR, RIS, correction, and other downstream endpoints available.
- Move the existing receiving persistence/controller logic under the canonical module without duplicating the write handler.
- Update internal links to the canonical routes; preserve old bookmarks and POST submissions where practical.
- No database migration is planned.

## Proposed user flow

1. **Choose a PO:** show only POs with remaining quantities, searchable by PO number or supplier, filterable by new/partial status, with status and receipt progress. Paginate the queue in groups of 12 so large open-order lists remain scannable. Selecting a PO previews its supplier and remaining lines.
2. **Record a delivery:** capture received date, DR/invoice references, inspector and remarks. Show PO lines with ordered, previously accepted, and remaining quantities. Encode any subset of lines and quantities; allow multiple receipt dates against the same PO.
3. **Inspect line items:** record delivered, accepted and rejected quantities; condition and notes; actual-vs-ordered description and variance reason when applicable. Show brand/model/serial details only for tracked equipment and semi-expendables. Supplies may use fractional quantities; equipment and semi-expendable quantities remain whole units.
4. **Review and save:** summarize touched lines, delivery/acceptance/rejection line counts, accepted value, missing tracked-unit details, and physical verification. Preserve existing validation, CSRF and role checks, audit events, and transactional stock/property updates.
5. **Continue after saving:** show the saved receipt in Receiving history with detail and authorized correction actions. Keep IAR printing on its existing gated route; guide supply receipts toward RIS/stock review and accepted equipment/semi-expendables toward distribution (PAR/ICS).

## Screens in scope

- New PO queue and selected-PO preview.
- New receipt entry workflow and empty/no-balance states.
- New receiving history/list and receipt detail presentation.
- Clear links to existing IAR, correction and downstream distribution/RIS workflows; existing documents remain the source of truth and are not reimplemented as a second set of print rules.

## Non-goals

- Changing accounting, classification, quantity, inventory, variance, or document-numbering rules.
- Altering or deleting existing receiving records.
- Altering or deleting existing receiving records.

## Acceptance criteria

- A clerk can find an open PO, record one or more partial deliveries, and review/save using the new module without entering the old page for the main workflow.
- Existing request validation, CSRF protection, permissions, audit logging, and write behavior are preserved and implemented only once.
- History and saved-receipt detail remain navigable, and existing IAR/correction gates remain enforced.
- Long item descriptions and many PO lines remain usable on desktop and mobile without making a wide table the primary editing surface.
- The Receiving Desk is the only screen exposed in navigation; old list/detail URLs safely redirect and all receiving records remain unchanged.

## Confirmed workflow decision

One PO may have multiple partial receipts, each recorded on its actual delivery date. This preserves the current operational model and keeps unreceived balances available for later receipts.
