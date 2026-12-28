<?php
require_once __DIR__ . '/../../app/config/init.php';
require_role('Administrator', 'Supply Officer');

$db = db();
$page_title = 'Correct Receiving';
$body_class = 'receiving-correction-workbench';
$suppress_standard_page_header = true;
$flash = get_flash();
$errors = [];
$receiving = null;
$items = [];
$receivingId = (int) ($_GET['id'] ?? $_POST['receiving_id'] ?? 0);
$schemaReady = $db
    && schema_has_column($db, 'stock_items', 'is_voided')
    && schema_has_column($db, 'stock_items', 'voided_at')
    && schema_has_column($db, 'stock_items', 'voided_by')
    && schema_has_column($db, 'stock_movements', 'reversal_of_movement_id');

if (!$db) {
    set_flash('error', 'Unable to connect to the database.');
    redirect('modules/receiving/index.php');
}

if ($receivingId <= 0) {
    set_flash('error', 'Invalid receiving reference for correction.');
    redirect('modules/receiving/index.php');
}

$loadReceiving = static function (mysqli $dbConn, int $id): ?array {
    $stmt = $dbConn->prepare(
        "SELECT r.id, r.system_reference, r.ris_no, r.received_date, r.status, r.total_received_amount,
                r.purchase_order_id, po.po_number, s.supplier_name
         FROM receivings r
         INNER JOIN purchase_orders po ON po.id = r.purchase_order_id
         INNER JOIN suppliers s ON s.id = po.supplier_id
         WHERE r.id = ?
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    return $row;
};

$refreshPoStatus = static function (mysqli $dbConn, int $purchaseOrderId): void {
    $remainingStmt = $dbConn->prepare(
        "SELECT
            COUNT(*) AS total_lines,
            SUM(CASE WHEN calc.remaining_qty <= 0.0001 THEN 1 ELSE 0 END) AS completed_lines,
            COALESCE(SUM(calc.accepted_qty), 0) AS accepted_qty
         FROM (
             SELECT poi.id,
                    COALESCE(SUM(ri.quantity_accepted), 0) AS accepted_qty,
                    GREATEST(poi.quantity - COALESCE(SUM(ri.quantity_accepted), 0), 0) AS remaining_qty
             FROM purchase_order_items poi
             LEFT JOIN receiving_items ri
                ON ri.purchase_order_item_id = poi.id
             LEFT JOIN receivings r
                ON r.id = ri.receiving_id
               AND r.status != 'cancelled'
             WHERE poi.purchase_order_id = ?
             GROUP BY poi.id, poi.quantity
         ) AS calc"
    );
    if (!$remainingStmt) {
        return;
    }

    $remainingStmt->bind_param('i', $purchaseOrderId);
    $remainingStmt->execute();
    $remaining = $remainingStmt->get_result()->fetch_assoc() ?: [];
    $remainingStmt->close();

    $totalLines = (int) ($remaining['total_lines'] ?? 0);
    $completedLines = (int) ($remaining['completed_lines'] ?? 0);
    $acceptedQty = (float) ($remaining['accepted_qty'] ?? 0);

    $status = 'encoded';
    if ($acceptedQty > 0.0001) {
        $status = ($totalLines > 0 && $completedLines >= $totalLines) ? 'completed' : 'partial';
    }

    $updatePo = $dbConn->prepare('UPDATE purchase_orders SET status = ? WHERE id = ?');
    if ($updatePo) {
        $updatePo->bind_param('si', $status, $purchaseOrderId);
        $updatePo->execute();
        $updatePo->close();
    }
};

$refreshReceivingStatus = static function (mysqli $dbConn, int $receivingRefId) use ($refreshPoStatus): void {
    $statusStmt = $dbConn->prepare(
        "SELECT
            r.purchase_order_id,
            COALESCE(SUM(ri.line_total), 0) AS total_amount
         FROM receivings r
         LEFT JOIN receiving_items ri ON ri.receiving_id = r.id
         WHERE r.id = ?
         GROUP BY r.id, r.purchase_order_id"
    );

    if (!$statusStmt) {
        return;
    }

    $statusStmt->bind_param('i', $receivingRefId);
    $statusStmt->execute();
    $data = $statusStmt->get_result()->fetch_assoc() ?: null;
    $statusStmt->close();
    if (!$data) {
        return;
    }

    $purchaseOrderId = (int) $data['purchase_order_id'];
    $totalAmount = (float) $data['total_amount'];

    $remainingStmt = $dbConn->prepare(
        "SELECT
            COUNT(*) AS total_lines,
            SUM(CASE WHEN calc.remaining_qty <= 0.0001 THEN 1 ELSE 0 END) AS completed_lines,
            COALESCE(SUM(calc.accepted_qty), 0) AS accepted_qty
         FROM (
             SELECT poi.id,
                    COALESCE(SUM(ri.quantity_accepted), 0) AS accepted_qty,
                    GREATEST(poi.quantity - COALESCE(SUM(ri.quantity_accepted), 0), 0) AS remaining_qty
             FROM purchase_order_items poi
             LEFT JOIN receiving_items ri
                ON ri.purchase_order_item_id = poi.id
             LEFT JOIN receivings r
                ON r.id = ri.receiving_id
               AND r.status != 'cancelled'
             WHERE poi.purchase_order_id = ?
             GROUP BY poi.id, poi.quantity
         ) AS calc"
    );
    if (!$remainingStmt) {
        return;
    }

    $remainingStmt->bind_param('i', $purchaseOrderId);
    $remainingStmt->execute();
    $remaining = $remainingStmt->get_result()->fetch_assoc() ?: [];
    $remainingStmt->close();

    $totalLines = (int) ($remaining['total_lines'] ?? 0);
    $completedLines = (int) ($remaining['completed_lines'] ?? 0);
    $acceptedQty = (float) ($remaining['accepted_qty'] ?? 0);

    $status = 'partial';
    if ($acceptedQty <= 0.0001) {
        $status = 'partial';
    } elseif ($totalLines > 0 && $completedLines >= $totalLines) {
        $status = 'completed';
    }

    $updateReceiving = $dbConn->prepare('UPDATE receivings SET total_received_amount = ?, status = ? WHERE id = ?');
    if ($updateReceiving) {
        $updateReceiving->bind_param('dsi', $totalAmount, $status, $receivingRefId);
        $updateReceiving->execute();
        $updateReceiving->close();
    }

    $refreshPoStatus($dbConn, $purchaseOrderId);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'zero_line') {
    request_schema_enforce([
        'action' => ['type' => 'enum', 'enum' => ['zero_line']],
        'receiving_id' => ['type' => 'int', 'min' => 1],
        'receiving_item_id' => ['type' => 'int', 'min' => 1],
    ]);
    if (!csrf_verify()) {
        $errors[] = 'Invalid CSRF token.';
    }
    if (!$schemaReady) {
        $errors[] = 'Database schema is outdated: apply migration 128 before correcting receiving lines.';
    }

    $itemId = (int) ($_POST['receiving_item_id'] ?? 0);
    if ($itemId <= 0) {
        $errors[] = 'Invalid receiving item selected.';
    }

    if (!$errors) {
        $db->begin_transaction();
        try {
            $itemStmt = $db->prepare(
                'SELECT id, receiving_id, quantity_delivered, quantity_accepted, quantity_rejected, line_total FROM receiving_items WHERE id = ? AND receiving_id = ? LIMIT 1 FOR UPDATE'
            );
            if (!$itemStmt) {
                throw new RuntimeException('Unable to lock receiving item.');
            }
            $itemStmt->bind_param('ii', $itemId, $receivingId);
            $itemStmt->execute();
            $lockedItem = $itemStmt->get_result()->fetch_assoc() ?: null;
            $itemStmt->close();
            if (!$lockedItem) {
                throw new RuntimeException('Receiving item not found.');
            }
            $voidedCheck = $db->prepare('SELECT COUNT(*) AS cnt FROM stock_items WHERE receiving_item_id = ? AND is_voided = 1');
            if (!$voidedCheck) {
                throw new RuntimeException('Unable to check prior receiving corrections.');
            }
            $voidedCheck->bind_param('i', $itemId);
            $voidedCheck->execute();
            $alreadyVoided = (int) ($voidedCheck->get_result()->fetch_assoc()['cnt'] ?? 0) > 0;
            $voidedCheck->close();
            if ($alreadyVoided || ((float) $lockedItem['quantity_delivered'] <= 0 && (float) $lockedItem['quantity_accepted'] <= 0 && (float) $lockedItem['quantity_rejected'] <= 0 && (float) $lockedItem['line_total'] <= 0)) {
                throw new RuntimeException('This receiving line has already been corrected to zero.');
            }

            $distributionStmt = $db->prepare(
                "SELECT COUNT(DISTINCT did.id) AS cnt
                 FROM distribution_items di
                 INNER JOIN distributions d ON d.id = di.distribution_id
                 INNER JOIN distribution_item_details did ON did.distribution_item_id = di.id
                 WHERE di.receiving_item_id = ?
                   AND d.status = 'posted'
                   AND did.is_distributed = 1"
            );
            if (!$distributionStmt) {
                throw new RuntimeException('Unable to check distribution dependencies.');
            }
            $distributionStmt->bind_param('i', $itemId);
            $distributionStmt->execute();
            $distributionCount = (int) (($distributionStmt->get_result()->fetch_assoc()['cnt'] ?? 0));
            $distributionStmt->close();

            $issuedStmt = $db->prepare('SELECT id, quantity_issued FROM stock_items WHERE receiving_item_id = ? ORDER BY id FOR UPDATE');
            if (!$issuedStmt) {
                throw new RuntimeException('Unable to check issuance dependencies.');
            }
            $issuedStmt->bind_param('i', $itemId);
            $issuedStmt->execute();
            $issuedQty = 0.0;
            $issuedRows = $issuedStmt->get_result();
            while ($issuedRow = $issuedRows->fetch_assoc()) {
                $issuedQty += (float) ($issuedRow['quantity_issued'] ?? 0);
            }
            $issuedStmt->close();

            if ($distributionCount > 0 || $issuedQty > 0.0001) {
                throw new RuntimeException('Cannot auto-correct this line because it is already used in distribution or issuance.');
            }

            $stockStmt = $db->prepare('SELECT id, quantity_on_hand FROM stock_items WHERE receiving_item_id = ? AND is_voided = 0 ORDER BY id FOR UPDATE');
            if (!$stockStmt) {
                throw new RuntimeException('Unable to lock linked stock items.');
            }
            $stockStmt->bind_param('i', $itemId);
            $stockStmt->execute();
            $stocks = $stockStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stockStmt->close();
            $stockIdsForMovementCheck = array_map(static fn (array $stock): int => (int) $stock['id'], $stocks);
            if ($stockIdsForMovementCheck) {
                $idMarks = implode(',', array_fill(0, count($stockIdsForMovementCheck), '?'));
                $movementCheck = $db->prepare('SELECT movement_type, reference_type FROM stock_movements WHERE stock_item_id IN (' . $idMarks . ') FOR UPDATE');
                if (!$movementCheck) {
                    throw new RuntimeException('Unable to verify stock movement dependencies.');
                }
                $movementParams = [str_repeat('i', count($stockIdsForMovementCheck))];
                foreach ($stockIdsForMovementCheck as $idx => $stockIdForCheck) {
                    $movementParams[] = &$stockIdsForMovementCheck[$idx];
                }
                call_user_func_array([$movementCheck, 'bind_param'], $movementParams);
                $movementCheck->execute();
                $allMovements = $movementCheck->get_result();
                while ($movement = $allMovements->fetch_assoc()) {
                    if (($movement['movement_type'] ?? '') !== 'receipt' || ($movement['reference_type'] ?? '') !== 'receiving') {
                        throw new RuntimeException('A downstream stock movement exists; reverse it before correcting this line.');
                    }
                }
                $movementCheck->close();
            }
            $movementStmt = $db->prepare("SELECT id, stock_item_id, movement_type, quantity_in, quantity_out, balance_after FROM stock_movements WHERE stock_item_id = ? AND reference_type = 'receiving' AND reference_id = ? FOR UPDATE");
            $insertReversal = $db->prepare("INSERT INTO stock_movements (stock_item_id, movement_type, movement_date, reference_type, reference_id, quantity_in, quantity_out, balance_after, remarks, created_by, reversal_of_movement_id) VALUES (?, 'adjustment', ?, 'receiving_correction', ?, 0, ?, ?, ?, ?, ?)");
            $voidStock = $db->prepare('UPDATE stock_items SET is_voided = 1, voided_at = NOW(), voided_by = ?, quantity_on_hand = 0, updated_by = ?, updated_at = NOW() WHERE id = ? AND is_voided = 0');
            if (!$movementStmt || !$insertReversal || !$voidStock) {
                throw new RuntimeException('Unable to prepare receiving correction reversals.');
            }
            $userId = current_user_id();
            $reversed = [];
            foreach ($stocks as $stock) {
                $stockId = (int) $stock['id'];
                $movementStmt->bind_param('ii', $stockId, $receivingId);
                $movementStmt->execute();
                $originals = $movementStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                foreach ($originals as $original) {
                    if (($original['movement_type'] ?? '') !== 'receipt') {
                        throw new RuntimeException('A non-receipt movement exists for this line; reverse it before correction.');
                    }
                    $reason = 'Receiving line corrected to zero';
                    $reversal = receiving_reversal_movement_values($original, date('Y-m-d'), $receivingId, $userId, $reason);
                    $insertReversal->bind_param('isiddsii', $reversal['stock_item_id'], $reversal['movement_date'], $reversal['reference_id'], $reversal['quantity_out'], $reversal['balance_after'], $reversal['remarks'], $reversal['created_by'], $reversal['reversal_of_movement_id']);
                    if (!$insertReversal->execute()) {
                        throw new RuntimeException('Unable to append receipt reversal.');
                    }
                    $reversed[] = ['stock_item_id' => $stockId, 'original_movement_id' => (int) $original['id'], 'reversal_movement_id' => (int) $insertReversal->insert_id, 'quantity_reversed' => $reversal['quantity_out'], 'balance_before' => $original['balance_after'], 'balance_after' => $reversal['balance_after']];
                }
                $voidStock->bind_param('iii', $userId, $userId, $stockId);
                if (!$voidStock->execute() || $voidStock->affected_rows !== 1) {
                    throw new RuntimeException('Unable to mark linked stock item voided.');
                }
            }
            $movementStmt->close();
            $insertReversal->close();
            $voidStock->close();

            $zeroStmt = $db->prepare(
                'UPDATE receiving_items SET quantity_delivered = 0, quantity_accepted = 0, quantity_rejected = 0, line_total = 0 WHERE id = ?'
            );
            if (!$zeroStmt) {
                throw new RuntimeException('Unable to update receiving item quantities.');
            }
            $zeroStmt->bind_param('i', $itemId);
            $zeroStmt->execute();
            $zeroStmt->close();

            $refreshReceivingStatus($db, $receivingId);

            if (!write_audit_log($db, ['action' => 'update', 'table_name' => 'receiving_items', 'record_id' => $itemId, 'module_name' => 'receivings', 'record_type' => 'receiving_item', 'action_name' => 'correct_receiving_line', 'old_values' => ['quantity_delivered' => $lockedItem['quantity_delivered'], 'quantity_accepted' => $lockedItem['quantity_accepted'], 'quantity_rejected' => $lockedItem['quantity_rejected'], 'line_total' => $lockedItem['line_total']], 'new_values' => ['receiving_id' => $receivingId, 'quantity_delivered' => 0, 'quantity_accepted' => 0, 'quantity_rejected' => 0, 'line_total' => 0, 'reason' => 'Corrected line to zero', 'reversal_movements' => $reversed, 'actor_id' => $userId], 'description' => 'Corrected receiving line to zero with append-only stock movement reversals.'])) {
                throw new RuntimeException('Unable to write correction audit log.');
            }
            $db->commit();
            set_flash('success', 'Receiving line corrected to zero; stock snapshot retained and receipt reversal recorded.');
            redirect('modules/receivings/correct_receiving.php?id=' . $receivingId);
        } catch (Throwable $exception) {
            $db->rollback();
            $errors[] = $exception->getMessage();
        }
    }
}

$receiving = $loadReceiving($db, $receivingId);
if (!$receiving) {
    set_flash('error', 'Receiving record not found.');
    redirect('modules/receiving/index.php');
}

$itemStmt = $db->prepare(
    "SELECT
        ri.id,
        ri.quantity_delivered,
        ri.quantity_accepted,
        ri.quantity_rejected,
        ri.line_total,
        poi.line_no AS item_no,
        poi.item_description,
        COALESCE(u.uom_name, u.abbreviation, '') AS unit,
        poi.unit_cost,
        COALESCE((
            SELECT COUNT(DISTINCT did.id)
            FROM distribution_items di
            INNER JOIN distributions d ON d.id = di.distribution_id
            INNER JOIN distribution_item_details did ON did.distribution_item_id = di.id
            WHERE di.receiving_item_id = ri.id
              AND d.status = 'posted'
              AND did.is_distributed = 1
        ), 0) AS distribution_count,
        COALESCE((SELECT SUM(si.quantity_issued) FROM stock_items si WHERE si.receiving_item_id = ri.id), 0) AS issued_qty,
        COALESCE((SELECT COUNT(*) FROM stock_items s2 WHERE s2.receiving_item_id = ri.id), 0) AS stock_count
     FROM receiving_items ri
     INNER JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
     LEFT JOIN unit_of_measures u ON u.id = poi.unit_of_measure_id
     WHERE ri.receiving_id = ?
     ORDER BY ri.id ASC"
);

if ($itemStmt) {
    $itemStmt->bind_param('i', $receivingId);
    $itemStmt->execute();
    $result = $itemStmt->get_result();
    $items = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    if ($result) {
        $result->free();
    }
    $itemStmt->close();
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>

<section class="workspace-section py-4">
    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="page-kicker">Receiving correction</div>
                <h1 class="h3 mb-1">Correct Receiving Line</h1>
                <div class="small text-muted">
                    Reference: <?php echo h($receiving['system_reference']); ?> |
                    RIS: <?php echo h($receiving['ris_no'] ?? 'N/A'); ?> |
                    PO: <?php echo h($receiving['po_number']); ?>
                </div>
                <div class="small text-muted">Supplier: <?php echo h($receiving['supplier_name']); ?></div>
            </div>
            <div>
                <a class="btn btn-outline-secondary btn-sm" href="<?php echo base_url('modules/receiving/index.php'); ?>">Back to Receivings</a>
            </div>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?php echo ($flash['type'] ?? '') === 'success' ? 'success' : 'info'; ?>"><?php echo h($flash['message'] ?? ''); ?></div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?php echo h($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!$schemaReady): ?>
        <div class="alert alert-warning">Receiving corrections are unavailable until migration 128 is applied. No correction has been made.</div>
    <?php endif; ?>

    <div class="alert alert-warning">
        Use this only for wrong posted lines that should be zero. The action retains the generated stock snapshot as voided, appends a linked receipt reversal, and sets delivered/accepted/rejected to 0.
        Auto-correction is blocked when the line is already used in issuance or distribution.
    </div>

    <div class="card">
        <div class="card-body table-responsive">
            <table class="table table-sm align-middle">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th class="text-end">Delivered</th>
                        <th class="text-end">Accepted</th>
                        <th class="text-end">Rejected</th>
                        <th class="text-end">Line Total</th>
                        <th class="text-end">Stock Rows</th>
                        <th class="text-end">Issued Qty</th>
                        <th class="text-end">Distributions</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items): ?>
                        <?php foreach ($items as $item): ?>
                            <?php $canCorrect = $schemaReady && ((int) $item['distribution_count'] === 0) && ((float) $item['issued_qty'] <= 0.0001); ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?php echo h($item['item_no'] ?: '-'); ?></div>
                                    <div class="small text-muted"><?php echo h($item['item_description']); ?></div>
                                </td>
                                <td class="text-end"><?php echo h(number_format((float) $item['quantity_delivered'], 2)); ?></td>
                                <td class="text-end"><?php echo h(number_format((float) $item['quantity_accepted'], 2)); ?></td>
                                <td class="text-end"><?php echo h(number_format((float) $item['quantity_rejected'], 2)); ?></td>
                                <td class="text-end"><?php echo h(number_format((float) $item['line_total'], 2)); ?></td>
                                <td class="text-end"><?php echo h((string) ((int) $item['stock_count'])); ?></td>
                                <td class="text-end"><?php echo h(number_format((float) $item['issued_qty'], 2)); ?></td>
                                <td class="text-end"><?php echo h((string) ((int) $item['distribution_count'])); ?></td>
                                <td class="text-end">
                                    <?php if ($canCorrect): ?>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Set this line to zero and append a reversal while retaining the stock history?');">
                                            <input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>">
                                            <input type="hidden" name="action" value="zero_line">
                                            <input type="hidden" name="receiving_id" value="<?php echo (int) $receivingId; ?>">
                                            <input type="hidden" name="receiving_item_id" value="<?php echo (int) $item['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Set to 0</button>
                                        </form>
                                    <?php elseif (!$schemaReady): ?>
                                        <span class="badge text-bg-warning">Migration 128 required</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary">Locked</span>
                                        <div class="small text-muted mt-1">
                                            <?php if ((int) $item['distribution_count'] > 0): ?>
                                                Cancel the related distribution first.
                                            <?php elseif ((float) $item['issued_qty'] > 0.0001): ?>
                                                This line already has issued stock.
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted py-3">No receiving lines found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
