<?php
require_once __DIR__ . '/../../app/config/init.php';
require_role('Administrator', 'Supply Officer', 'Property Officer', 'Viewer');

$db = db();
$rows = [];
$errors = [];
$isPrint = isset($_GET['print']) && $_GET['print'] === '1';
$requestId = (int) ($_GET['request_id'] ?? 0);
$request = null;
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
foreach (['Start' => $dateFrom, 'End' => $dateTo] as $label => $dateValue) {
    if ($dateValue !== '' && !is_valid_date_string($dateValue)) {
        $errors[] = $label . ' date is invalid.';
    }
}
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    $errors[] = 'Start date must not be after end date.';
}
if (!$db) {
    $errors[] = 'Unable to connect to the database.';
} elseif (!schema_has_column($db, 'disposals', 'wmr_quantity')) {
    $errors[] = 'Database schema is outdated: apply migration 127 to use the Waste Materials Report.';
} else {
    if (!$errors && $requestId > 0) {
        if (!schema_has_table($db, 'disposal_requests') || !schema_has_table($db, 'disposal_request_items')) {
            $errors[] = 'Database schema is outdated: apply migration 138 to print WMR requests.';
        } else {
            $stmt = $db->prepare("SELECT id, request_number, form_type, status, signatories_snapshot FROM disposal_requests WHERE id = ? AND form_type = 'wmr' LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('i', $requestId);
                $stmt->execute();
                $request = $stmt->get_result()->fetch_assoc() ?: null;
                $stmt->close();
            }
            if (!$request) {
                $errors[] = 'The selected disposal request is not a WMR request.';
            } elseif (($request['status'] ?? '') === 'draft') {
                $errors[] = 'Submit this draft for paper approval before printing its WMR.';
                $request = null;
            } else {
                $snapshot = json_decode((string) ($request['signatories_snapshot'] ?? ''), true);
                $snapshot = inventory_report_signatory_values(is_array($snapshot) ? $snapshot : []);
                $certifiedBy = (string) ($snapshot['wmr_requester_name'] ?? '');
                $approvedBy = (string) ($snapshot['wmr_approver_name'] ?? '');
                $stmt = $db->prepare("SELECT rt.return_date AS disposal_date, '' AS official_receipt_no, 0 AS proceeds_amount,
                        1 AS wmr_quantity, '' AS wmr_unit, ? AS wmr_certified_by, ? AS wmr_approved_by,
                        COALESCE(did.property_number, la.property_number, '') AS property_number,
                        COALESCE(poi.item_description, si.item_description, la.item_description, '') AS item_description
                    FROM disposal_request_items dri
                    INNER JOIN returns rt ON rt.id = dri.return_id AND rt.status = 'posted'
                    LEFT JOIN distribution_item_details did ON did.id = rt.distribution_item_detail_id
                    LEFT JOIN legacy_assets la ON la.id = rt.legacy_asset_id
                    LEFT JOIN distribution_items di ON di.id = did.distribution_item_id
                    LEFT JOIN issuance_items ii ON ii.id = di.issuance_item_id
                    LEFT JOIN stock_items si ON si.id = ii.stock_item_id
                    LEFT JOIN receiving_items ri ON ri.id = COALESCE(di.receiving_item_id, si.receiving_item_id)
                    LEFT JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
                    WHERE dri.disposal_request_id = ? ORDER BY rt.return_date, rt.id");
                if ($stmt) {
                    $stmt->bind_param('ssi', $certifiedBy, $approvedBy, $requestId);
                    $stmt->execute();
                    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $stmt->close();
                } else {
                    $errors[] = 'Unable to load the WMR request items.';
                }
            }
        }
    } elseif (!$errors) {
        $stmt = $db->prepare("SELECT dp.system_reference, dp.disposal_date, dp.official_receipt_no, dp.proceeds_amount,
            dp.wmr_quantity, dp.wmr_unit, dp.wmr_certified_by, dp.wmr_approved_by,
            COALESCE(did.property_number, la.property_number, '') AS property_number,
            COALESCE(poi.item_description, la.item_description, '') AS item_description
        FROM disposals dp
        LEFT JOIN distribution_item_details did ON did.id = dp.distribution_item_detail_id
        LEFT JOIN legacy_assets la ON la.id = dp.legacy_asset_id
        LEFT JOIN distribution_items di ON di.id = did.distribution_item_id
        LEFT JOIN issuance_items ii ON ii.id = di.issuance_item_id
        LEFT JOIN stock_items si ON si.id = ii.stock_item_id
        LEFT JOIN receiving_items ri ON ri.id = COALESCE(di.receiving_item_id, si.receiving_item_id)
        LEFT JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
        WHERE dp.status = 'posted' AND dp.wmr_quantity > 0
          AND (? = '' OR dp.disposal_date >= ?)
          AND (? = '' OR dp.disposal_date <= ?)
        ORDER BY dp.disposal_date, dp.id");
    if ($stmt) {
        $stmt->bind_param('ssss', $dateFrom, $dateFrom, $dateTo, $dateTo);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } elseif (!$errors) {
        $errors[] = 'Unable to load WMR items.';
    }
    }
}

$totalAmount = array_sum(array_map(static fn(array $row): float => (float) ($row['proceeds_amount'] ?? 0), $rows));
$wmrCertifiedTitle = $request && isset($snapshot['wmr_requester_title'])
    ? (string) $snapshot['wmr_requester_title']
    : ($db ? get_system_setting($db, 'wmr_certified_by_title', 'Certified By') : 'Certified By');
$wmrApprovedTitle = $request && isset($snapshot['wmr_approver_title'])
    ? (string) $snapshot['wmr_approver_title']
    : ($db ? get_system_setting($db, 'wmr_approved_by_title', 'University President') : 'University President');
$rangeLabel = trim(($dateFrom !== '' ? 'From ' . date('M d, Y', strtotime($dateFrom)) : '')
    . ($dateFrom !== '' && $dateTo !== '' ? ' ' : '')
    . ($dateTo !== '' ? 'Through ' . date('M d, Y', strtotime($dateTo)) : ''));
if ($rangeLabel === '') {
    $rangeLabel = 'All dates';
}
$printParams = ['print' => '1'];
if ($dateFrom !== '') {
    $printParams['date_from'] = $dateFrom;
}
if ($dateTo !== '') {
    $printParams['date_to'] = $dateTo;
}
$printUrl = base_url('modules/reports/wmr.php?' . http_build_query($requestId > 0 ? ['request_id' => $requestId, 'print' => '1'] : $printParams));
$printLogged = false;
if ($isPrint && !$errors && $db) {
    $printLogged = write_audit_log($db, [
        'action' => 'access',
        'table_name' => 'disposals',
        'module_name' => 'reports',
        'record_type' => 'report',
        'action_name' => 'print_wmr',
        'new_values' => ['request_id' => $requestId ?: null, 'date_from' => $dateFrom ?: null, 'date_to' => $dateTo ?: null, 'row_count' => count($rows)],
        'description' => 'Printed Waste Materials Report.',
    ]);
    if (!$printLogged) {
        $errors[] = 'Unable to audit-log WMR printing; the print view was not opened.';
    }
}
if ($isPrint && !$errors && $printLogged) {
    ?>
    <!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Waste Materials Report</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><style>@page{size:portrait;margin:0.5in}body{font-size:12px}.signatures td{height:100px;vertical-align:bottom;text-align:center}</style></head><body>
    <main class="container-fluid py-3">
        <?php render_print_action_bar(); ?>
        <?php render_simple_report_header('WMR', 'Waste Materials Report', $request ? (string) $request['request_number'] . ' · ' . ucwords(str_replace('_', ' ', (string) $request['status'])) : $rangeLabel, ''); ?>
        <?php if ($request): ?><p class="text-center"><strong>Request for approval.</strong> Quantity, unit, and sales record fields may be completed on the signed paper form as applicable; no disposal is posted by this printout.</p><?php endif; ?>
        <table class="table table-bordered align-middle"><thead><tr><th>Item</th><th>Property No.</th><th class="text-end">Quantity</th><th>Unit</th><th>Official Receipt No.</th><th class="text-end">Amount</th></tr></thead><tbody>
        <?php foreach ($rows as $row): ?><tr><td><?php echo h($row['item_description']); ?></td><td><?php echo h($row['property_number']); ?></td><td class="text-end"><?php echo h(number_format((float) $row['wmr_quantity'], 3)); ?></td><td><?php echo h($row['wmr_unit']); ?></td><td><?php echo h($row['official_receipt_no']); ?></td><td class="text-end"><?php echo h(number_format((float) ($row['proceeds_amount'] ?? 0), 2)); ?></td></tr><?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="text-center">No waste-material entries.</td></tr><?php endif; ?></tbody><tfoot><tr><th colspan="5" class="text-end">Total Amount</th><th class="text-end"><?php echo h(number_format($totalAmount, 2)); ?></th></tr></tfoot></table>
        <?php $signaturePairs = []; foreach ($rows as $row) { $key = (string) ($row['wmr_certified_by'] ?? '') . "\0" . (string) ($row['wmr_approved_by'] ?? ''); $signaturePairs[$key] = [$row['wmr_certified_by'] ?? '', $row['wmr_approved_by'] ?? '']; } ?>
        <?php foreach ($signaturePairs as [$certifiedBy, $approvedBy]): ?><table class="table table-bordered signatures mt-4"><tr><td><strong><?php echo $request ? 'Requested by' : 'Certified by'; ?></strong><br><strong><?php echo h($certifiedBy); ?></strong><br><?php echo h($wmrCertifiedTitle); ?><?php if (!$request): ?><br>Certified Correct<?php endif; ?></td><td><strong><?php echo $request ? 'Approved by' : 'Approved By'; ?></strong><br><strong><?php echo h($approvedBy); ?></strong><br><?php echo h($wmrApprovedTitle); ?></td></tr></table><?php endforeach; ?>
    </main></body></html>
    <?php
    exit;
}

$page_title = 'Waste Materials Report';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<section class="row g-4"><div class="col-12"><div class="card"><div class="card-body p-4"><div class="report-page-shell">
    <div class="report-toolbar"><div><h5 class="report-toolbar-title mb-0"><?php echo $request ? 'WMR Disposal Request' : 'Waste Materials Report'; ?></h5><p class="report-toolbar-copy">Layout pending Accounting verification.</p></div><div class="report-toolbar-actions"><?php if (!$request): ?><a href="<?php echo h(base_url('modules/disposals/requests.php?form_type=wmr')); ?>" class="btn btn-outline-primary">Prepare WMR Request</a><?php endif; ?><a href="<?php echo h($printUrl); ?>" class="btn btn-primary" target="_blank">Print</a><?php if ($request): ?><a href="<?php echo h(base_url('modules/disposals/requests.php?id=' . $requestId)); ?>" class="btn btn-outline-secondary">Back to Request</a><?php endif; ?></div></div>
    <?php if ($request): ?><div class="alert alert-info">Request <?php echo h((string) $request['request_number']); ?> · <?php echo h(ucwords(str_replace('_', ' ', (string) $request['status']))); ?>. Printing this request does not post disposal.</div><?php endif; ?>
    <?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?php echo h($error); ?></div><?php endforeach; ?></div><?php endif; ?>
    <div class="report-filter-card"><form method="get" class="row g-3 align-items-end"><div class="col-md-4"><label class="form-label" for="wmr-date-from">From</label><input type="date" class="form-control" id="wmr-date-from" name="date_from" value="<?php echo h($dateFrom); ?>"></div><div class="col-md-4"><label class="form-label" for="wmr-date-to">To</label><input type="date" class="form-control" id="wmr-date-to" name="date_to" value="<?php echo h($dateTo); ?>"></div><div class="col-md-4 d-flex gap-2"><button type="submit" class="btn btn-primary">Apply</button><a href="<?php echo h(base_url('modules/reports/wmr.php')); ?>" class="btn btn-outline-secondary">Reset</a></div></form></div>
    <div class="report-table-card table-responsive"><table class="table align-middle"><thead><tr><th>Item</th><th>Property No.</th><th class="text-end">Quantity</th><th>Unit</th><th>Official Receipt No.</th><th class="text-end">Amount</th></tr></thead><tbody>
    <?php foreach ($rows as $row): ?><tr><td><?php echo h($row['item_description']); ?></td><td><?php echo h($row['property_number']); ?></td><td class="text-end"><?php echo h(number_format((float) $row['wmr_quantity'], 3)); ?></td><td><?php echo h($row['wmr_unit']); ?></td><td><?php echo h($row['official_receipt_no']); ?></td><td class="text-end"><?php echo h(number_format((float) ($row['proceeds_amount'] ?? 0), 2)); ?></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">No waste-material entries. Record WMR details in Disposals.</td></tr><?php endif; ?></tbody><tfoot><tr><th colspan="5" class="text-end">Total Amount</th><th class="text-end"><?php echo h(number_format($totalAmount, 2)); ?></th></tr></tfoot></table></div>
</div></div></div></div></section>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
