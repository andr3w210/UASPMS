# Disposal Request Drafts

## Intent

Let Supply create an IIRUP, IIRUSP, or WMR request as a durable draft and add returned assets one at a time. Refreshing or leaving the page must not lose the draft or its item list.

## Proposed workflow

1. Create a draft with a selected form type; it appears in Recent Requests with **Draft** status.
2. Open the draft, search eligible Return Pool items, and add one item per action. The draft detail shows saved items and allows removing an item while still draft.
3. Refreshing or reopening the draft restores the saved item list from the database.
4. Submit the completed draft for paper approval. Revalidate every item and the form/item-type rules in a transaction before changing status to `pending_approval`.
5. Draft items remain available in Return Pool and are not marked disposed. Once submitted, existing pending/approved holding, paper approval, and disposal-posting gates continue unchanged.

## Approaches considered

- **Database-backed request and item drafts (recommended):** use the existing request tables with a new `draft` lifecycle state and reversible migration. This survives refresh/logout/workstation changes and reuses the audit/request model.
- **Browser local storage:** minimal schema/code, but drafts are browser/device-specific and disappear if browser storage is cleared. Not selected because the workflow should survive workstation changes.

## Scope and safeguards

- Add draft, add-item, remove-item, and submit actions with strict request schemas, CSRF, role/ownership checks, prepared SQL, transactions, and audit events.
- One item is added per action. IIRUP accepts equipment, IIRUSP accepts semi-expendable property, and WMR may contain either.
- Do not reserve/hold assets while a request is draft. On submission, confirm each return is still eligible and not already attached to another pending or approved request.
- Empty drafts cannot be submitted. Drafts may be edited or cancelled by their creator or an Administrator; submitted requests retain current approval/cancellation permissions.
- Do not change approval signatories, printed forms, Return Pool classification, or disposal posting behavior.

## Acceptance conditions

- A new draft can be saved with no items and reopened later.
- Items can be added one at a time, remain visible after page refresh, and can be removed before submission.
- Drafts do not remove or mark items in the Return Pool.
- Submission rejects empty, stale, mixed-type IIRUP/IIRUSP, or already-held item sets; valid requests enter the existing `pending_approval` workflow.
- Existing approval and post-disposal gates continue to apply unchanged.
