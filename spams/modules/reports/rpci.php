<?php
require_once __DIR__ . '/../../app/config/init.php';
require_role('Administrator', 'Supply Officer', 'Property Officer', 'Viewer');

$db = db();
$page_title = 'RPCI';
$sessions = [];
$funds = [];
$rows = [];
$errors = [];
$selectedSessionId = max(0, (int) ($_GET['session_id'] ?? 0));
$fundId = max(0, (int) ($_GET['fund_id'] ?? 0));
$isPrint = ($_GET['print'] ?? '') === '1';

if (!$db) {
    http_response_code(500);
    exit('Unable to connect to the database.');
}

$sessionResult = $db->query("SELECT s.id, s.system_reference, s.count_type, s.count_date, s.accountable_officer_name, s.accountable_officer_designation, s.accountability_assumed_date, s.status, s.created_by, u.full_name, e.first_name, e.middle_name, e.last_name, e.suffix_name FROM supply_count_sessions s LEFT JOIN users u ON u.id = s.created_by LEFT JOIN employees e ON e.id = u.employee_id ORDER BY s.count_date DESC, s.id DESC");
if ($sessionResult instanceof mysqli_result) {
    $sessions = $sessionResult->fetch_all(MYSQLI_ASSOC);
}
$fundResult = $db->query("SELECT id, fund_code, fund_source FROM funds ORDER BY fund_code, fund_source");
if ($fundResult instanceof mysqli_result) {
    $funds = $fundResult->fetch_all(MYSQLI_ASSOC);
}

$selectedSession = null;
foreach ($sessions as $session) {
    if ((int) $session['id'] === $selectedSessionId) {
        $selectedSession = $session;
        break;
    }
}
if (!$selectedSession && $sessions) {
    $selectedSession = $sessions[0];
    $selectedSessionId = (int) $selectedSession['id'];
}
$asOf = $selectedSession ? inventory_report_session_cutoff($selectedSession) : date('Y-m-d');

if ($selectedSession && !$errors) {
    $sql = "SELECT sci.id, sci.stock_item_id, sci.stock_reference, sci.stock_no, sci.item_description, sci.classification_name, sci.unit_of_measure, sci.counted_quantity, sci.remarks, si.unit_cost, f.fund_code, f.fund_source, COALESCE((SELECT SUM(sm.quantity_in - sm.quantity_out) FROM stock_movements sm WHERE sm.stock_item_id = sci.stock_item_id AND sm.movement_date <= ?), 0) AS card_balance FROM supply_count_items sci INNER JOIN stock_items si ON si.id = sci.stock_item_id LEFT JOIN purchase_order_items poi ON poi.id = si.purchase_order_item_id LEFT JOIN purchase_orders po ON po.id = poi.purchase_order_id LEFT JOIN funds f ON f.id = po.fund_id WHERE sci.session_id = ?";
    $types = 'si';
    $params = [$asOf, $selectedSessionId];
    if ($fundId > 0) {
        $sql .= ' AND po.fund_id = ?';
        $types .= 'i';
        $params[] = $fundId;
    }
    $sql .= ' ORDER BY sci.stock_no, sci.item_description, sci.stock_item_id';
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        $errors[] = 'Unable to prepare the RPCI query.';
    } else {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}

$shortageTotal = 0.0;
$overageTotal = 0.0;
foreach ($rows as &$row) {
    $variance = inventory_report_variance((float) $row['card_balance'], $row['counted_quantity'] !== null ? (float) $row['counted_quantity'] : null, (float) $row['unit_cost']);
    $row = array_merge($row, $variance);
    $shortageTotal += (float) ($variance['shortage_value'] ?? 0);
    $overageTotal += (float) ($variance['overage_value'] ?? 0);
}
unset($row);

$accountability = $selectedSession ? inventory_report_accountability_details($selectedSession) : ['name' => '', 'designation' => '', 'assumed_date' => ''];
$committeeName = trim(get_system_setting($db, 'inventory_committee_name', ''));
$coaRepresentative = trim(get_system_setting($db, 'coa_representative_name', ''));
$reportApprover = trim(get_system_setting($db, 'inventory_report_approver_name', ''));
$rowsByFundCluster = inventory_report_rows_by_fund_cluster($rows);
if (!$rowsByFundCluster) {
    $rowsByFundCluster = ['' => []];
}

if ($isPrint && $selectedSession && !$errors) {
    write_audit_log($db, ['action' => 'access', 'table_name' => 'supply_count_sessions', 'record_id' => $selectedSessionId, 'module_name' => 'reports', 'record_type' => 'report', 'action_name' => 'print_rpci', 'description' => 'Printed RPCI for ' . $selectedSession['system_reference']]);
    ?>
    <!doctype html><html lang="en"><head><meta charset="utf-8"><title>RPCI</title><style>body{font:12px Arial,sans-serif;color:#111;margin:18mm}h2,p{text-align:center;margin:3px}.report-section{page-break-after:always}.report-section:last-child{page-break-after:auto}table{width:100%;border-collapse:collapse;margin-top:14px}th,td{border:1px solid #222;padding:4px;vertical-align:top}th{text-align:center}.num{text-align:right;white-space:nowrap}.signatures{margin-top:48px;display:grid;grid-template-columns:repeat(3,1fr);gap:24px}.signatures div{text-align:center}.signatures .sig-line{border-top:1px solid #111;padding-top:4px;margin-top:38px}@page{size:landscape;margin:12mm}</style></head><body>
    <?php foreach ($rowsByFundCluster as $fundNumber => $fundRows): ?>
    <section class="report-section">
        <p>REPORT ON THE PHYSICAL COUNT OF INVENTORIES</p>
        <p>(Type of Inventory Item: Supply)</p>
        <h2><?php echo h(APP_NAME); ?></h2>
        <p>As at <?php echo h(date('F d, Y', strtotime($asOf))); ?> | Fund Cluster: <?php echo h($fundNumber); ?></p>
        <p>For which <?php echo h($accountability['name']); ?>, <?php echo h($accountability['designation']); ?>, <?php echo h(APP_NAME); ?> is accountable, having assumed such accountability on <?php echo h($accountability['assumed_date'] !== '' ? date('F d, Y', strtotime($accountability['assumed_date'])) : ''); ?>.</p>
        <table><thead><tr><th rowspan="2">Article</th><th rowspan="2">Description</th><th rowspan="2">Stock Number</th><th rowspan="2">Unit of Measure</th><th rowspan="2">Unit Value</th><th>Balance Per Card</th><th>On Hand Per Count</th><th colspan="2">Shortage/Overage</th><th rowspan="2">Remarks</th></tr><tr><th>Quantity</th><th>Quantity</th><th>Quantity</th><th>Value</th></tr></thead><tbody>
        <?php if ($fundRows): foreach ($fundRows as $row): ?><?php
            $varianceQuantity = '';
            $varianceValue = '';
            if ((float) ($row['shortage_quantity'] ?? 0) > 0) {
                $varianceQuantity = '-' . format_quantity((float) $row['shortage_quantity']);
                $varianceValue = '-' . number_format((float) $row['shortage_value'], 2);
            } elseif ((float) ($row['overage_quantity'] ?? 0) > 0) {
                $varianceQuantity = format_quantity((float) $row['overage_quantity']);
                $varianceValue = number_format((float) $row['overage_value'], 2);
            }
        ?><tr><td><?php echo h($row['classification_name'] ?: 'Supply'); ?></td><td><?php echo h($row['item_description']); ?></td><td><?php echo h($row['stock_no'] ?? $row['stock_reference']); ?></td><td><?php echo h($row['unit_of_measure'] ?? ''); ?></td><td class="num"><?php echo h(number_format((float) $row['unit_cost'], 2)); ?></td><td class="num"><?php echo h(format_quantity($row['card_balance'])); ?></td><td class="num"><?php echo $row['counted_quantity'] === null ? '' : h(format_quantity($row['counted_quantity'])); ?></td><td class="num"><?php echo h($varianceQuantity); ?></td><td class="num"><?php echo h($varianceValue); ?></td><td><?php echo h($row['remarks'] ?? ''); ?></td></tr><?php endforeach; else: ?><tr><td colspan="10">No supply-count items are available for this fund cluster.</td></tr><?php endif; ?></tbody></table>
        <div class="signatures"><div><strong>Certified Correct by:</strong><div class="sig-line"><?php echo h($committeeName); ?><br>Signature over Printed Name of Inventory Committee Chair and Members</div></div><div><strong>Approved by:</strong><div class="sig-line"><?php echo h($reportApprover); ?><br>Signature over Printed Name of Head of Agency/Entity or Authorized Representative</div></div><div><strong>Verified by:</strong><div class="sig-line"><?php echo h($coaRepresentative); ?><br>Signature over Printed Name of COA Representative</div></div></div>
    </section>
    <?php endforeach; ?><script>window.print();</script></body></html>
    <?php
    exit;
}

$suppress_standard_page_header = true;
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<section class="row g-4 page-section mx-0"><div class="col-12"><div class="card"><div class="card-body">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3"><div><h1 class="h3 mb-1">Report on the Physical Count of Inventories (RPCI)</h1><p class="text-muted mb-0">Uses the current COA GAM RPCI fields; verify the final local template and signatories with Accounting.</p></div><?php if ($selectedSession && !$errors): ?><a class="btn btn-primary" target="_blank" href="<?php echo h(base_url('modules/reports/rpci.php?' . http_build_query(['session_id' => $selectedSessionId, 'as_of' => $asOf, 'fund_id' => $fundId ?: null, 'print' => 1]))); ?>">Print</a><?php endif; ?></div>
    <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endforeach; ?>
    <form method="get" class="row g-3 align-items-end mb-4"><div class="col-md-5"><label class="form-label" for="session_id">Supply count session</label><select class="form-select" id="session_id" name="session_id"><?php foreach ($sessions as $session): ?><option value="<?php echo (int) $session['id']; ?>" <?php echo (int) $session['id'] === $selectedSessionId ? 'selected' : ''; ?>><?php echo h($session['system_reference'] . ' — ' . $session['count_date']); ?></option><?php endforeach; ?></select></div><div class="col-md-3"><label class="form-label" for="as_of">As of</label><input class="form-control" type="date" id="as_of" value="<?php echo h($asOf); ?>" readonly aria-readonly="true"></div><div class="col-md-3"><label class="form-label" for="fund_id">Fund</label><select class="form-select" id="fund_id" name="fund_id"><option value="0">All funds</option><?php foreach ($funds as $fund): ?><option value="<?php echo (int) $fund['id']; ?>" <?php echo (int) $fund['id'] === $fundId ? 'selected' : ''; ?>><?php echo h($fund['fund_code'] . ' — ' . $fund['fund_source']); ?></option><?php endforeach; ?></select></div><div class="col-md-1"><button class="btn btn-outline-primary" type="submit">Load</button></div></form>
    <?php if ($selectedSession && !$errors): ?><p><strong>Count:</strong> <?php echo h($selectedSession['system_reference']); ?> | <strong>As of:</strong> <?php echo h(date('F d, Y', strtotime($asOf))); ?> | <strong>Accountable officer:</strong> <?php echo h($accountability['name'] . ($accountability['designation'] !== '' ? ' (' . $accountability['designation'] . ')' : '')); ?> | <strong>Assumed:</strong> <?php echo h($accountability['assumed_date'] !== '' ? format_date($accountability['assumed_date']) : 'Not recorded'); ?></p><div class="table-responsive"><table class="table table-sm table-bordered align-middle"><thead><tr><th scope="col">Article</th><th scope="col">Description</th><th scope="col">Stock No.</th><th scope="col">Unit</th><th scope="col" class="text-end">Unit Value</th><th scope="col" class="text-end">Balance per Card</th><th scope="col" class="text-end">On-hand Count</th><th scope="col" class="text-end">Shortage Qty / Value</th><th scope="col" class="text-end">Overage Qty / Value</th><th scope="col">Remarks</th></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><td><?php echo h($row['classification_name'] ?: 'Supply'); ?></td><td><?php echo h($row['item_description']); ?></td><td><?php echo h($row['stock_no'] ?? $row['stock_reference']); ?></td><td><?php echo h($row['unit_of_measure'] ?? ''); ?></td><td class="text-end"><?php echo h(number_format((float) $row['unit_cost'], 2)); ?></td><td class="text-end"><?php echo h(format_quantity($row['card_balance'])); ?></td><td class="text-end"><?php echo $row['counted_quantity'] === null ? 'Not counted' : h(format_quantity($row['counted_quantity'])); ?></td><td class="text-end"><?php echo $row['shortage_quantity'] === null ? '—' : h(format_quantity($row['shortage_quantity']) . ' / ' . number_format((float) $row['shortage_value'], 2)); ?></td><td class="text-end"><?php echo $row['overage_quantity'] === null ? '—' : h(format_quantity($row['overage_quantity']) . ' / ' . number_format((float) $row['overage_value'], 2)); ?></td><td><?php echo h($row['remarks'] ?? ''); ?></td></tr><?php endforeach; ?></tbody></table></div><div class="mt-3">Shortage value: <?php echo h(format_currency($shortageTotal)); ?> | Overage value: <?php echo h(format_currency($overageTotal)); ?></div><?php else: ?><p class="text-muted">Create a supply count session and record physical quantities before generating an RPCI.</p><?php endif; ?>
</div></div></div></section>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
