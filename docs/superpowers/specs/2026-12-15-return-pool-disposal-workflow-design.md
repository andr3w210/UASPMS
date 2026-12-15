# Return Pool and Disposal Request Workflow

## Intent

Give Supply staff a safe, traceable path to assess returned assets, prepare the appropriate COA unserviceable-property request, and only post a disposal after approval. Returned property must remain visible in the asset registry and Return Pool until it is reissued or actually disposed.

## User decisions

- Returned items remain in the asset registry and are added to the Return Pool.
- A return does not mean the asset is for disposal. Do not apply a disposal mark on return.
- Supply may keep an item safely on hold, prepare it for redistribution, or select it for a disposal request.
- Preparing/printing a request is not posting disposal. Disposal may only be posted after approval.
- The Supply Officer is the example “Requested by” authority; the University President is the example “Approved by” authority.
- All signatory roles and names should be editable in Settings. The user will provide other signatories as needed.
- Approval will be a paper sign-off followed by an authorized staff member recording the approval and its reference in SPAMS; online approver login/signature is not required.
- WMR remains supporting paperwork when applicable, and Supply can also prepare a separate WMR request from selected Return Pool items. An approved WMR request can authorize the same final disposal gate; posting-time WMR sale details remain separately recorded when applicable.

## Proposed workflow

1. **Return:** record the return and retain the asset in the registry and Return Pool. Default it to a neutral hold/assessment state; do not mark it for disposal.
2. **Assess:** Supply chooses hold/safe keeping, ready for reissue, or start a disposal request. “Ready for reissue” can only make it available through the existing controlled inventory/distribution flow.
3. **Prepare request:** select one or more eligible held assets and create a durable request record. Equipment/PPE uses IIRUP; semi-expendable property uses IIRUSP. Preparing or printing the form does not change the asset to disposed or remove it from the registry.
4. **Approval:** after the paper form is signed, an authorized staff member records the approval outcome and its document/reference in SPAMS. Pending and rejected requests remain non-disposable; rejection/cancellation returns assets to the held pool for a new Supply decision.
5. **Post disposal:** only approved request items can be posted through the existing disposal transaction, with current validation, audit log, duplicate protection, and COA-required appraisal/inspection fields preserved. On successful posting, mark those assets disposed and remove them from active pool availability while retaining history.

An item must not be included in two active disposal requests or made available for redistribution while a request is pending or approved. A request may contain a subset of a Return Pool; unselected items remain in the pool.

## Signatories

Extend the existing Administrator-only Inventory Report Signatories settings so every displayed authority has an editable role/title and name, including “Requested by” and “Approved by”. Seed the default role/title suggestions as Supply Officer and University President, respectively; do not hardwire those names into the report. Preserve existing editable accountable-officer, committee, COA representative, inspection officer, and disposal witness settings. Forms should print the saved role/title and name. Missing names should remain visibly blank rather than inventing an authority.

## Approaches considered

1. **Separate disposal request and request-item records (recommended):** retain the existing Return Pool as the source of assets and record request lifecycle/approval separately. This supports durable form snapshots, multi-item requests, approval evidence, rejection/cancellation, and prevents request preparation from being mistaken for disposal.
2. **Expand return disposition flags:** add request/approval states to each return row. Smaller initial schema, but mixes asset custody with document lifecycle, makes partial/multi-asset forms and request history difficult, and risks overwriting return decisions.
3. **Keep the current “For Disposal” flag and print-only IIRUP:** least code, but contradicts the user's decision that a return is not a disposal determination and provides no approval gate or durable request history.

The separate request model is recommended. It is a focused extension to the current Return Pool and disposal flow, and best preserves the required audit separation between custody, request approval, and disposal posting.

## Goals

- Make Return Pool disposition neutral by default; keep returned items in the registry.
- Allow Supply to hold, reissue, or request disposal without premature disposal status.
- Persist selected request items and approval/rejection/cancellation history.
- Keep equipment and semi-expendable request forms distinct (IIRUP vs IIRUSP).
- Gate final disposal posting on recorded approval.
- Make signatory role/title and name editable in Settings and print them on request forms.
- Preserve prepared SQL, strict request schemas, CSRF, roles, transactions, and audit logging.

## Non-goals

- Automatically transmit requests to COA or obtain online approval.
- Post a disposal when a request is created, printed, or submitted for signature.
- Change COA classification, depreciation, or return accounting policy.
- Replace existing disposal posting fields or bypass its current safeguards.
- Guess the user's other signatory titles/names; leave each editable and blank until provided.

## Constraints and builder decisions

- Inspect and reuse existing return, asset, disposal, report, settings, and audit helpers.
- Add reversible numbered database migrations; do not edit applied migrations.
- Preserve legacy returns and already-posted disposal history. Migration must not silently reinterpret existing `for_disposal` records as approved requests; provide a safe compatibility path and surface legacy candidates for review.
- Do not include semi-expendable amounts in PPE depreciation. IIRUSP output must use the appropriate COA form/layout for semi-expendable property.
- Keep actual disposal posting transactionally gated and prevent double posting.
- Existing worktree has an uncommitted draft in `spams/modules/reports/iirup.php`; review it as input, do not overwrite or claim it as verified.
- Builder may choose exact table names/status enums/UI placement and whether signed-approval evidence is a document attachment or reference fields, provided approval is auditable and no pending item can be disposed. Only users with the appropriate existing administrative/disposal authority may record the paper approval in SPAMS.

## Acceptance conditions

- Returning an asset places it in Return Pool without marking it for disposal.
- A returned asset remains visible in the asset registry through hold, request, rejection, approval, and eventual disposal history.
- Supply can hold, mark ready for reissue, or select a subset into the correct disposal-request type.
- Preparing/printing a request does not post disposal or permit redistribution of selected items.
- Pending/rejected/cancelled requests cannot be disposed; only approved request items can be posted once.
- A posted disposal is removed from active pool availability and remains in audit/history.
- Settings allows authorized administrators to edit role/title and name for every request signatory, including requester and approver; printed forms show those values.
- Existing security checks, audit logging, legacy records, and COA PPE/semi-expendable separation remain intact.
