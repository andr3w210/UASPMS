<?php
require_once __DIR__ . '/../../app/config/init.php';
require_role('Administrator', 'Supply Officer', 'Property Officer', 'Viewer');

$db = db();
$page_title = 'Supplies Ledger Card';
$stockItemId = max(0, (int) ($_GET['stock_item_id'] ?? 0));
$asOf = trim((string) ($_GET['as_of'] ?? date('Y-m-d')));
$isPrint = ($_GET['print'] ?? '') === '1';
$stockItems = [];
$selectedItem = null;
$ledger = [];
$errors = [];

if (!$db) {
    http_response_code(500);
    exit('Unable to connect to the database.');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf) || strtotime($asOf) === false) {
    $errors[] = 'Enter a valid as-of date.';
}
if (!schema_has_column($db, 'stock_movements', 'reversal_of_movement_id')) {
    $errors[] = 'Database schema is outdated: apply migration 128 before opening the Supplies Ledger Card.';
}

$stockResult = $db->query("SELECT si.id, si.system_reference, si.item_description, si.unit_cost, si.quantity_on_hand, u.abbreviation, u.uom_name FROM stock_items si LEFT JOIN unit_of_measures u ON u.id = si.unit_of_measure_id WHERE si.item_type = 'supply' ORDER BY si.item_description, si.system_reference");
if ($stockResult instanceof mysqli_result) {
    $stockItems = $stockResult->fetch_all(MYSQLI_ASSOC);
}
foreach ($stockItems as $item) {
    if ((int) $item['id'] === $stockItemId) {
        $selectedItem = $item;
        break;
    }
}
if (!$selectedItem && $stockItems) {
    $selectedItem = $stockItems[0];
    $stockItemId = (int) $selectedItem['id'];
}

if ($selectedItem && !$errors) {
    $stmt = $db->prepare("SELECT sm.id, sm.movement_type, sm.movement_date, sm.reference_type, sm.reference_id, sm.reversal_of_movement_id, sm.quantity_in, sm.quantity_out, sm.remarks, si.unit_cost, COALESCE(ii.unit_cost, si.unit_cost) AS issue_unit_cost, CASE WHEN sm.reference_type = 'receiving_correction' THEN CONCAT('Correction of ', COALESCE(original_receiving.ris_no, original_receiving.system_reference, 'receipt')) ELSE COALESCE(r.ris_no, r.system_reference, iss.system_reference, sa.system_reference, CONCAT(COALESCE(sm.reference_type, 'Other'), ' ', COALESCE(sm.reference_id, ''))) END AS display_reference FROM stock_movements sm INNER JOIN stock_items si ON si.id = sm.stock_item_id LEFT JOIN receivings r ON sm.reference_type = 'receiving' AND r.id = sm.reference_id LEFT JOIN issuances iss ON sm.reference_type = 'issuance' AND iss.id = sm.reference_id LEFT JOIN issuance_items ii ON ii.issuance_id = iss.id AND ii.stock_item_id = si.id LEFT JOIN stock_adjustments sa ON sm.reference_type = 'stock_adjustment' AND sa.id = sm.reference_id LEFT JOIN stock_movements original_movement ON original_movement.id = sm.reversal_of_movement_id LEFT JOIN receivings original_receiving ON original_movement.reference_type = 'receiving' AND original_receiving.id = original_movement.reference_id WHERE sm.stock_item_id = ? AND sm.movement_date <= ? ORDER BY sm.movement_date, sm.id");
    if (!$stmt) {
        $errors[] = 'Unable to prepare the ledger query.';
    } else {
        $stmt->bind_param('is', $stockItemId, $asOf);
        $stmt->execute();
        $movements = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $ledger = inventory_report_running_ledger(inventory_report_movements_through_date($movements, $asOf), (float) $selectedItem['unit_cost']);
    }
}

if ($isPrint && $selectedItem && !$errors) {
    write_audit_log($db, ['action' => 'access', 'table_name' => 'stock_items', 'record_id' => $stockItemId, 'module_name' => 'reports', 'record_type' => 'report', 'action_name' => 'print_supplies_ledger_card', 'description' => 'Printed Supplies Ledger Card for ' . $selectedItem['system_reference']]);
    ?>
    <!doctype html><html lang="en"><head><meta charset="utf-8"><title>Supplies Ledger Card</title><style>body{font:12px Arial,sans-serif;color:#111;margin:18mm}h2,p{text-align:center;margin:4px}table{width:100%;border-collapse:collapse;margin-top:16px}th,td{border:1px solid #222;padding:5px}.num{text-align:right;white-space:nowrap}@page{size:landscape;margin:12mm}</style></head><body><p>Supplies Ledger Card</p><h2><?php echo h(APP_NAME); ?></h2><p><?php echo h($selectedItem['item_description']); ?> | Stock No.: <?php echo h($selectedItem['system_reference']); ?> | As of: <?php echo h(date('F d, Y', strtotime($asOf))); ?></p>
    <table><thead><tr><th>Date</th><th>Reference</th><th>Receipt Qty</th><th>Receipt Unit Cost</th><th>Receipt Total</th><th>Issue Qty</th><th>Issue Unit Cost</th><th>Issue Total</th><th>Balance Qty</th><th>Balance Unit Cost</th><th>Balance Total</th></tr></thead><tbody><?php foreach ($ledger as $entry): $row = $entry['movement']; ?><tr><td><?php echo h($row['movement_date']); ?></td><td><?php echo h($row['display_reference'] ?? 'Other'); ?></td><td class="num"><?php echo h(format_quantity($entry['receipt_quantity'])); ?></td><td class="num"><?php echo h(number_format($entry['receipt_unit_cost'], 2)); ?></td><td class="num"><?php echo h(number_format($entry['receipt_total'], 2)); ?></td><td class="num"><?php echo h(format_quantity($entry['issue_quantity'])); ?></td><td class="num"><?php echo h(number_format($entry['issue_unit_cost'], 2)); ?></td><td class="num"><?php echo h(number_format($entry['issue_total'], 2)); ?></td><td class="num"><?php echo h(format_quantity($entry['balance_quantity'])); ?></td><td class="num"><?php echo h(number_format($entry['balance_unit_cost'], 2)); ?></td><td class="num"><?php echo h(number_format($entry['balance_total'], 2)); ?></td></tr><?php endforeach; ?></tbody></table><script>window.print();</script></body></html>
    <?php
    exit;
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<section class="row g-4 page-section"><div class="col-12"><div class="card"><div class="card-body"><div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3"><div><h1 class="h3 mb-1">Supplies Ledger Card</h1><p class="text-muted mb-0">Layout pending Accounting verification. Issuance cost follows the stored cost of each receipt lot; the system does not calculate a moving average.</p></div><?php if ($selectedItem && !$errors): ?><a class="btn btn-primary" target="_blank" href="<?php echo h(base_url('modules/reports/supplies_ledger_card.php?' . http_build_query(['stock_item_id' => $stockItemId, 'as_of' => $asOf, 'print' => 1]))); ?>">Print</a><?php endif; ?></div>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endforeach; ?>
<form method="get" class="row g-3 align-items-end mb-4"><div class="col-md-8"><label class="form-label" for="stock_item_id">Supply item / receipt lot</label><select class="form-select" id="stock_item_id" name="stock_item_id"><?php foreach ($stockItems as $item): ?><option value="<?php echo (int) $item['id']; ?>" <?php echo (int) $item['id'] === $stockItemId ? 'selected' : ''; ?>><?php echo h($item['system_reference'] . ' — ' . $item['item_description']); ?></option><?php endforeach; ?></select></div><div class="col-md-3"><label class="form-label" for="as_of">As of</label><input class="form-control" type="date" id="as_of" name="as_of" value="<?php echo h($asOf); ?>"></div><div class="col-md-1"><button class="btn btn-outline-primary" type="submit">Load</button></div></form>
<?php if ($selectedItem && !$errors): ?><div class="table-responsive"><table class="table table-sm table-bordered align-middle"><thead><tr><th scope="col">Date</th><th scope="col">Reference</th><th scope="col" class="text-end">Receipt Qty</th><th scope="col" class="text-end">Receipt Unit Cost</th><th scope="col" class="text-end">Receipt Total</th><th scope="col" class="text-end">Issue Qty</th><th scope="col" class="text-end">Issue Unit Cost</th><th scope="col" class="text-end">Issue Total</th><th scope="col" class="text-end">Balance Qty</th><th scope="col" class="text-end">Balance Unit Cost</th><th scope="col" class="text-end">Balance Total</th></tr></thead><tbody><?php foreach ($ledger as $entry): $row = $entry['movement']; ?><tr><td><?php echo h($row['movement_date']); ?></td><td><?php echo h($row['display_reference'] ?? 'Other'); ?><?php if (!empty($row['remarks'])): ?><div class="small text-muted"><?php echo h($row['remarks']); ?></div><?php endif; ?></td><td class="text-end"><?php echo h(format_quantity($entry['receipt_quantity'])); ?></td><td class="text-end"><?php echo h(number_format($entry['receipt_unit_cost'], 2)); ?></td><td class="text-end"><?php echo h(number_format($entry['receipt_total'], 2)); ?></td><td class="text-end"><?php echo h(format_quantity($entry['issue_quantity'])); ?></td><td class="text-end"><?php echo h(number_format($entry['issue_unit_cost'], 2)); ?></td><td class="text-end"><?php echo h(number_format($entry['issue_total'], 2)); ?></td><td class="text-end"><?php echo h(format_quantity($entry['balance_quantity'])); ?></td><td class="text-end"><?php echo h(number_format($entry['balance_unit_cost'], 2)); ?></td><td class="text-end"><?php echo h(number_format($entry['balance_total'], 2)); ?></td></tr><?php endforeach; ?><?php if (!$ledger): ?><tr><td colspan="11" class="text-center text-muted">No stock movements through the selected date.</td></tr><?php endif; ?></tbody></table></div><p class="small text-muted">Balance value uses the receipt lot's recorded unit cost. Confirm with Accounting whether moving-average costing is required under the applicable GAM workflow.</p><?php endif; ?></div></div></div></section>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
