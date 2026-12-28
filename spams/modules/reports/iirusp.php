<?php
require_once __DIR__ . '/../../app/config/init.php';
require_role('Administrator', 'Supply Officer', 'Property Officer', 'Viewer');

$db = db();
$page_title = 'IIRUSP';
$errors = [];
$rows = [];
$requestId = (int) ($_GET['request_id'] ?? 0);
$request = null;
$signatories = inventory_report_signatory_defaults();
$hasLegacyAssetFundId = $db ? schema_has_column($db, 'legacy_assets', 'fund_id') : false;
$schemaReady = $db
    && schema_has_table($db, 'disposal_requests')
    && schema_has_table($db, 'disposal_request_items')
    && schema_has_column($db, 'disposal_request_items', 'accumulated_impairment_losses')
    && schema_has_column($db, 'returns', 'source_type')
    && schema_has_column($db, 'returns', 'legacy_asset_id');

if (!$db) {
    $errors[] = 'Unable to connect to the database.';
} elseif (!$schemaReady) {
    $errors[] = 'Database schema is outdated. Apply migrations 138 through 140 before printing an IIRUSP request.';
} elseif ($requestId <= 0) {
    $errors[] = 'Open an IIRUSP from a saved disposal request.';
} else {
    $stmt = $db->prepare('SELECT id, request_number, form_type, status, signatories_snapshot FROM disposal_requests WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        $request = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
    }
    if (!$request || ($request['form_type'] ?? '') !== 'iirusp') {
        $errors[] = 'The selected request is not an IIRUSP request.';
        $request = null;
    } elseif (($request['status'] ?? '') === 'draft') {
        $errors[] = 'Submit this draft for paper approval before printing its IIRUSP.';
        $request = null;
    } else {
        $snapshot = json_decode((string) ($request['signatories_snapshot'] ?? ''), true);
        $signatories = inventory_report_signatory_values(is_array($snapshot) ? $snapshot : []);

        $legacyFundSelect = $hasLegacyAssetFundId ? 'f.fund_code, f.fund_source' : 'NULL AS fund_code, NULL AS fund_source';
        $legacyFundJoin = $hasLegacyAssetFundId ? 'LEFT JOIN funds f ON f.id = la.fund_id' : '';
        $sql = "
            SELECT 'system' AS source_type, rt.id AS return_id, rt.return_date, rt.remarks,
                   did.property_number, did.serial_no, poi.item_description,
                   c.classification_name AS item_name,
                   COALESCE(NULLIF(did.brand, ''), NULLIF(rid.brand, ''), bd.brand_name) AS brand,
                   COALESCE(NULLIF(did.model, ''), NULLIF(rid.model, ''), md.model_name) AS model,
                   0.00 AS accumulated_depreciation, dri.accumulated_impairment_losses,
                   1 AS quantity, ri.unit_cost, ri.unit_cost AS acquisition_cost,
                   r.received_date AS date_acquired, c.classification_name, c.classification_family,
                   f.fund_code, f.fund_source
            FROM disposal_request_items dri
            INNER JOIN disposal_requests dr ON dr.id = dri.disposal_request_id AND dr.form_type = 'iirusp'
            INNER JOIN returns rt ON rt.id = dri.return_id AND rt.source_type = 'system' AND rt.status = 'posted'
            INNER JOIN distribution_item_details did ON did.id = rt.distribution_item_detail_id
            INNER JOIN distribution_items di ON di.id = did.distribution_item_id
            LEFT JOIN issuance_items ii ON ii.id = di.issuance_item_id
            LEFT JOIN stock_items si ON si.id = ii.stock_item_id
            LEFT JOIN receiving_items ri ON ri.id = COALESCE(di.receiving_item_id, si.receiving_item_id)
            LEFT JOIN receiving_item_details rid ON rid.id = did.receiving_item_detail_id
            LEFT JOIN brands bd ON bd.id = rid.brand_id
            LEFT JOIN models md ON md.id = rid.model_id
            LEFT JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
            LEFT JOIN receivings r ON r.id = ri.receiving_id
            LEFT JOIN purchase_orders po ON po.id = r.purchase_order_id
            LEFT JOIN funds f ON f.id = po.fund_id
            LEFT JOIN classifications c ON c.id = COALESCE(poi.classification_id, si.classification_id)
            WHERE dri.disposal_request_id = ? AND COALESCE(poi.item_type, si.item_type) = 'semi_expendable'

            UNION ALL

            SELECT 'legacy' AS source_type, rt.id AS return_id, rt.return_date, COALESCE(rt.remarks, la.remarks),
                   la.property_number, la.serial_no, la.item_description,
                   COALESCE(NULLIF(la.item_name, ''), c.classification_name) AS item_name,
                   COALESCE(NULLIF(la.brand, ''), bl.brand_name) AS brand,
                   COALESCE(NULLIF(la.model, ''), ml.model_name) AS model,
                   0.00 AS accumulated_depreciation, dri.accumulated_impairment_losses,
                   GREATEST(la.quantity, 1) AS quantity,
                   COALESCE(NULLIF(la.unit_cost, 0), la.acquisition_cost / GREATEST(la.quantity, 1)) AS unit_cost,
                   COALESCE(NULLIF(la.acquisition_cost, 0), la.unit_cost * GREATEST(la.quantity, 1)) AS acquisition_cost,
                   la.acquisition_date AS date_acquired, c.classification_name, c.classification_family,
                   {$legacyFundSelect}
            FROM disposal_request_items dri
            INNER JOIN disposal_requests dr ON dr.id = dri.disposal_request_id AND dr.form_type = 'iirusp'
            INNER JOIN returns rt ON rt.id = dri.return_id AND rt.source_type = 'legacy' AND rt.status = 'posted'
            INNER JOIN legacy_assets la ON la.id = rt.legacy_asset_id
            LEFT JOIN classifications c ON c.id = la.classification_id
            LEFT JOIN brands bl ON bl.id = la.brand_id
            LEFT JOIN models ml ON ml.id = la.model_id
            {$legacyFundJoin}
            WHERE dri.disposal_request_id = ? AND la.item_type = 'semi_expendable'
            ORDER BY return_date, item_description, property_number
        ";
        $stmt = $db->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('ii', $requestId, $requestId);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        } else {
            $errors[] = 'Unable to prepare the IIRUSP request query.';
        }
    }
}

function iirusp_label(array $row): string
{
    $lines = [];
    $itemParts = array_values(array_filter(array_map(static fn(string $field): string => trim((string) ($row[$field] ?? '')), ['item_name', 'item_description'])));
    if ($itemParts) {
        $lines[] = implode(' - ', array_map('h', $itemParts));
    }
    $specParts = array_values(array_filter(array_map(static fn(string $field): string => trim((string) ($row[$field] ?? '')), ['brand', 'model'])));
    if ($specParts) {
        $lines[] = implode(' - ', array_map('h', $specParts));
    }
    $serialNo = trim((string) ($row['serial_no'] ?? ''));
    if ($serialNo !== '') {
        $lines[] = 'Serial Number: ' . h($serialNo);
    }
    return implode('<br>', $lines);
}

$rowsByFundCluster = inventory_report_rows_by_fund_cluster($rows);
if (!$rowsByFundCluster) {
    $rowsByFundCluster = ['' => []];
}
$totalQuantity = 0;
$totalCost = 0.0;
$totalAccumulatedDepreciation = 0.0;
$totalAccumulatedImpairmentLosses = 0.0;
$totalCarryingAmount = 0.0;
foreach ($rows as $row) {
    $quantity = max(1, (int) ($row['quantity'] ?? 1));
    $total = (float) ($row['unit_cost'] ?? 0) * $quantity;
    $totalQuantity += $quantity;
    $totalCost += $total;
    $totalAccumulatedDepreciation += (float) ($row['accumulated_depreciation'] ?? 0);
    $totalAccumulatedImpairmentLosses += (float) ($row['accumulated_impairment_losses'] ?? 0);
    $totalCarryingAmount += max(0, $total - (float) ($row['accumulated_depreciation'] ?? 0) - (float) ($row['accumulated_impairment_losses'] ?? 0));
}
$isPrint = isset($_GET['print']) && $_GET['print'] === '1';
if ($isPrint && $request) {
    $accountableOfficer = trim((string) $signatories['inventory_accountable_officer_name']);
    $accountableDesignation = trim((string) $signatories['inventory_accountable_officer_designation']);
    $accountableStation = trim((string) $signatories['inventory_accountable_officer_station']);
    $requesterTitle = trim((string) $signatories['iirusp_requester_title']);
    $requesterName = trim((string) $signatories['iirusp_requester_name']);
    $approverTitle = trim((string) $signatories['iirusp_approver_title']);
    $approverName = trim((string) $signatories['iirusp_approver_name']);
    $inspectionTitle = trim((string) $signatories['iirusp_inspection_officer_title']);
    $inspectionName = trim((string) $signatories['iirusp_inspection_officer_name']);
    $witnessTitle = trim((string) $signatories['iirusp_disposal_witness_title']);
    $witnessName = trim((string) $signatories['iirusp_disposal_witness_name']);
    ?>
    <!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>IIRUSP <?php echo h((string) $request['request_number']); ?></title>
    <style>@page{size:landscape;margin:0.35in}body{font:9px Arial,sans-serif;color:#111}.page{page-break-after:always}.page:last-child{page-break-after:auto}p,h2{text-align:center;margin:3px}table{width:100%;border-collapse:collapse;margin-top:8px;font-size:8px}th,td{border:1px solid #222;padding:3px;vertical-align:top}th{text-align:center}.num{text-align:right;white-space:nowrap}.signatures{margin-top:24px;display:grid;grid-template-columns:repeat(2,1fr);gap:14px}.sign-line{border-top:1px solid #111;padding-top:4px;margin-top:25px;text-align:center}.cert{margin:8px 0}.no-print{margin:8px 0}@media print{.no-print{display:none!important}}</style>
    <?php echo print_page_number_css(); ?></head><body><div class="no-print"><?php render_print_action_bar(); ?></div>
    <?php foreach ($rowsByFundCluster as $fundNumber => $fundRows): ?><section class="page">
        <p>INVENTORY AND INSPECTION REPORT OF UNSERVICEABLE SEMI-EXPENDABLE PROPERTY (IIRUSP)</p>
        <p>Request: <?php echo h((string) $request['request_number']); ?> · <?php echo h(ucwords(str_replace('_', ' ', (string) $request['status']))); ?></p>
        <p>As at <?php echo h(date('F d, Y')); ?></p>
        <p>Entity Name: <?php echo h(APP_NAME); ?> &nbsp;&nbsp; Fund Cluster: <?php echo h($fundNumber); ?></p>
        <p><?php echo h($accountableOfficer); ?> &nbsp;&nbsp; <?php echo h($accountableDesignation); ?> &nbsp;&nbsp; <?php echo h($accountableStation); ?></p>
        <p>(Name of Accountable Officer) &nbsp;&nbsp; (Designation) &nbsp;&nbsp; (Station)</p>
        <table><thead>
            <tr><th colspan="10">INVENTORY</th><th colspan="8">INSPECTION AND DISPOSAL</th></tr>
            <tr><th>Date Acquired</th><th>Particulars / Articles</th><th>Semi-expendable Property No.</th><th>Qty</th><th>Unit Cost</th><th>Total Cost</th><th>Accumulated Depreciation</th><th>Accumulated Impairment Losses</th><th>Carrying Amount</th><th>Remarks</th><th colspan="5">Disposal</th><th>Appraised Value</th><th colspan="2">Record of Sales</th></tr>
            <tr><th></th><th></th><th></th><th></th><th></th><th></th><th></th><th></th><th></th><th></th><th>Sale</th><th>Transfer</th><th>Destruction</th><th>Others (Specify)</th><th>Total</th><th></th><th>OR No.</th><th>Amount</th></tr>
            <tr><?php foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18] as $column): ?><th>(<?php echo $column; ?>)</th><?php endforeach; ?></tr>
        </thead><tbody>
            <?php if ($fundRows): foreach ($fundRows as $row): ?><?php $quantity = max(1, (int) ($row['quantity'] ?? 1)); $unitCost = (float) ($row['unit_cost'] ?? 0); $total = $unitCost * $quantity; $accumulatedDepreciation = (float) ($row['accumulated_depreciation'] ?? 0); $accumulatedImpairmentLosses = (float) ($row['accumulated_impairment_losses'] ?? 0); $carryingAmount = max(0, $total - $accumulatedDepreciation - $accumulatedImpairmentLosses); ?>
            <tr><td><?php echo h(format_date($row['date_acquired'] ?? null)); ?></td><td><?php echo iirusp_label($row); ?></td><td><?php echo h((string) ($row['property_number'] ?? '')); ?></td><td class="num"><?php echo $quantity; ?></td><td class="num"><?php echo h(number_format($unitCost, 2)); ?></td><td class="num"><?php echo h(number_format($total, 2)); ?></td><td class="num"><?php echo h(number_format($accumulatedDepreciation, 2)); ?></td><td class="num"><?php echo h(number_format($accumulatedImpairmentLosses, 2)); ?></td><td class="num"><?php echo h(number_format($carryingAmount, 2)); ?></td><td><?php echo h((string) ($row['remarks'] ?? '')); ?></td><td colspan="5"></td><td></td><td></td><td></td></tr>
            <?php endforeach; else: ?><tr><td colspan="18">No semi-expendable property in this request.</td></tr><?php endif; ?>
        </tbody></table>
        <p class="cert">I HEREBY request inspection and disposition, pursuant to Section 79 of P.D. 1445, of the property enumerated above.</p>
        <div class="signatures"><div><strong>Requested by:</strong><div class="sign-line"><?php echo h($requesterName); ?><br>Signature over Printed Name of <?php echo h($requesterTitle); ?></div><div class="sign-line"><?php echo h($requesterTitle); ?> (Designation)</div></div>
        <div><strong>Approved by:</strong><div class="sign-line"><?php echo h($approverName); ?><br>Signature over Printed Name of <?php echo h($approverTitle); ?></div></div>
        <div><strong>Certification of Inspection</strong><p>I certify that I have inspected each article and that the disposition made was, in my judgment, the best for the public interest.</p><div class="sign-line"><?php echo h($inspectionName); ?><br>Signature over Printed Name of <?php echo h($inspectionTitle); ?></div></div>
        <div><strong>Certification of Witness</strong><p>I certify that I witnessed disposition of the articles enumerated in this report.</p><div class="sign-line"><?php echo h($witnessName); ?><br>Signature over Printed Name of <?php echo h($witnessTitle); ?></div></div></div>
    </section><?php endforeach; ?><?php render_print_page_number(); ?></body></html><?php exit; ?>
<?php }

$suppress_standard_page_header = true;
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<section class="row g-4 mx-0"><div class="col-12"><div class="card"><div class="card-body p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4"><div><h1 class="h3 mb-1">IIRUSP Request</h1><p class="text-muted mb-0">COA Annex A.10 form for unserviceable semi-expendable property. Accumulated impairment is entered from accounting records; depreciation is not applicable to semi-expendable property.</p></div><div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="<?php echo h(base_url('modules/disposals/requests.php' . ($requestId > 0 ? '?id=' . $requestId : ''))); ?>">Back to Disposal Requests</a><?php if ($request): ?><a class="btn btn-primary" target="_blank" href="<?php echo h(base_url('modules/reports/iirusp.php?request_id=' . $requestId . '&print=1')); ?>">Print IIRUSP</a><?php endif; ?></div></div>
    <?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?php echo h($error); ?></div><?php endforeach; ?></div><?php endif; ?>
    <?php if ($request): ?><div class="report-filter-card mb-3"><strong><?php echo h((string) $request['request_number']); ?></strong> · <?php echo h(ucwords(str_replace('_', ' ', (string) $request['status']))); ?> · Requested by <?php echo h(trim((string) ($signatories['iirusp_requester_title'] ?? '') . ' ' . (string) ($signatories['iirusp_requester_name'] ?? ''))); ?></div><?php endif; ?>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Date Acquired</th><th>Particulars / Articles</th><th>Property No.</th><th>Qty</th><th>Unit Cost</th><th>Total Cost</th><th>Accumulated Depreciation</th><th>Accumulated Impairment Losses</th><th>Carrying Amount</th><th>Remarks</th></tr></thead><tbody><?php foreach ($rows as $row): ?><?php $quantity = max(1, (int) ($row['quantity'] ?? 1)); $unitCost = (float) ($row['unit_cost'] ?? 0); $total = $unitCost * $quantity; $accumulatedDepreciation = (float) ($row['accumulated_depreciation'] ?? 0); $accumulatedImpairmentLosses = (float) ($row['accumulated_impairment_losses'] ?? 0); $carryingAmount = max(0, $total - $accumulatedDepreciation - $accumulatedImpairmentLosses); ?><tr><td><?php echo h(format_date($row['date_acquired'] ?? null)); ?></td><td><?php echo iirusp_label($row); ?></td><td><?php echo h((string) ($row['property_number'] ?? '')); ?></td><td><?php echo $quantity; ?></td><td><?php echo h(number_format($unitCost, 2)); ?></td><td><?php echo h(number_format($total, 2)); ?></td><td><?php echo h(number_format($accumulatedDepreciation, 2)); ?></td><td><?php echo h(number_format($accumulatedImpairmentLosses, 2)); ?></td><td><?php echo h(number_format($carryingAmount, 2)); ?></td><td><?php echo h((string) ($row['remarks'] ?? '')); ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="10" class="text-center text-muted">No semi-expendable assets found in this request.</td></tr><?php endif; ?></tbody><tfoot><tr><th colspan="3" class="text-end">Total</th><th><?php echo number_format($totalQuantity); ?></th><th></th><th><?php echo h(number_format($totalCost, 2)); ?></th><th><?php echo h(number_format($totalAccumulatedDepreciation, 2)); ?></th><th><?php echo h(number_format($totalAccumulatedImpairmentLosses, 2)); ?></th><th><?php echo h(number_format($totalCarryingAmount, 2)); ?></th><th></th></tr></tfoot></table></div>
</div></div></div></section>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
