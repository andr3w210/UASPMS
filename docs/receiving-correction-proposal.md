# Receiving correction proposal: preserve the stock ledger

## Current behavior

`spams/modules/receivings/correct_receiving.php` handles the `zero_line` action in a transaction. After checking that the line has no posted distribution or issued quantity, it deletes `stock_movements` for the linked stock items, deletes the `stock_items` snapshots, and sets the receiving quantities and line total to zero. The stock movement foreign key uses `ON DELETE CASCADE`, so retaining a stock item while deleting it would also remove its movement history.

`spams/modules/receivings/index.php` has a separate `cancel_receiving` path. It checks that the receiving has no distributions, issuance rows/issued quantities, or non-receipt movements. It then sets linked stock-item quantities to zero, deletes movements where `reference_type='receiving'` and `reference_id` is the receiving ID, marks the receiving cancelled, recalculates its purchase-order status, writes a receiving audit-log entry, and commits. This path also erases stock-ledger receipt history. The correction proposal should cover both line correction and whole-receiving cancellation, with distinct reversal/audit details and dependency checks. Existing behavior is documented here only and has not been changed.

## Proposed behavior

Replace physical ledger deletion with a correcting transaction that leaves the original receipt and an explicit reversal visible:

1. Keep the current authorization, CSRF check, distribution/issuance guard, and receiving/PO status recalculation.
2. Begin a transaction and lock the receiving line, its stock item rows, and their movement rows (`FOR UPDATE`). Recheck that no later issue, distribution, return, or other downstream use exists while holding those locks. Abort if any dependency exists.
3. For each original receipt movement, insert a linked reversal movement. Preserve the original row unchanged. Record the reversal as an `adjustment` with the reversed amount in `quantity_out`, zero `quantity_in`, a correction date, a `receiving_correction` reference, and a clear reason. Link it to the original movement with `reversal_of_movement_id`; enforce one reversal per original movement. Calculate `balance_after` from the preceding ledger balance and the reversal quantity. Do not rewrite historical balances.
4. Keep the `stock_items` snapshot row so movement foreign keys remain valid. Mark it voided, set its current on-hand quantity to zero, retain its original quantity and cost, and record who/when voided it. Update stock pickers, issue flows, and reports to exclude voided rows from available balances while keeping them visible in audit/history views.
5. Update the receiving line quantities and amount to zero and recalculate the receiving and PO statuses as the current code does.
6. Write one `audit_logs` entry in the same transaction. Include receiving ID/reference, receiving item ID, affected stock item and original/reversal movement IDs, before/after quantities, reason, and actor. Roll back the entire correction if the reversal or audit insert fails.

This keeps the financial/quantity trail append-only for this correction, and avoids changing unrelated posted documents. The transaction must be idempotent: a second correction request must not create a second reversal or audit event.

## Migration proposal

Add the next numbered migration (currently expected to be `128_receiving_correction_stock_reversals.sql`; Phase 3 uses migration 127, so confirm the sequence again when implementation begins):

- Add `stock_items.is_voided TINYINT(1) NOT NULL DEFAULT 0`, `voided_at DATETIME NULL`, and `voided_by BIGINT UNSIGNED NULL` with a nullable user foreign key.
- Add `stock_movements.reversal_of_movement_id BIGINT UNSIGNED NULL`, a unique index, and a self-referencing foreign key with `ON DELETE RESTRICT`.
- Change `fk_stock_movements_stock_item_id` from `ON DELETE CASCADE` to `ON DELETE RESTRICT`, so ordinary stock-item deletion cannot erase ledger entries.
- Keep the existing `movement_type='adjustment'` value to represent reversals; `reference_type='receiving_correction'` and the self-link distinguish this subtype without broadening the enum.
- Do not backfill or rewrite existing movement history. Existing rows retain their current values and receive the default `is_voided=0`.

Before writing the migration, verify actual deployed constraint names and existing duplicate/reversal conditions against a schema-only copy. The migration must be safe to re-run following the project's migration conventions.

## Implementation and test plan (approval required)

1. Implement the transaction and audit event in `correct_receiving.php`; retain existing role checks, CSRF, prepared statements, and dependency guards.
2. Update every stock availability query to filter `is_voided=0`, then review historical ledger/property-card views so voided rows and reversal pairs remain visible where audit history is expected.
3. On a disposable database, correct a receiving line with a receipt movement and verify the receipt remains, exactly one reversal is appended, the stock item remains voided with zero on-hand, the receiving line is zeroed, and one audit event records before/after state.
4. Retry the same request and verify no duplicate reversal or audit event is created.
5. Verify the operation rejects a line with a posted distribution, issuance, return, or a concurrent downstream movement and leaves all data unchanged.
6. Force a reversal insert failure and an audit insert failure separately; verify each rolls back the complete correction.
7. Check that available stock/report totals exclude voided rows, while ledger history shows the original and reversal. Run PHP lint and focused tests, then review the migration on a disposable copy before applying it operationally.

No application code or migration has been changed for this proposal.
