<?php
require_once __DIR__ . '/../../app/config/init.php';
require_role('Administrator', 'Supply Officer', 'Property Officer', 'Viewer');

$db = db();
$page_title = 'IIRUP';
$errors = [];
$rows = [];
$schemaReady = false;
$requestId = (int) ($_GET['request_id'] ?? 0);
if ($requestId <= 0) {
    redirect('modules/disposals/requests.php');
}
$request = null;
$asOf = trim((string) ($_GET['as_of'] ?? date('Y-m-d')));
if (!is_valid_date_string($asOf)) {
    $asOf = date('Y-m-d');
}
$isPrint = isset($_GET['print']) && $_GET['print'] === '1';
$isExport = isset($_GET['export']) && $_GET['export'] === 'excel';
$hasAccountDefaultUsefulLifeYears = $db ? schema_has_column($db, 'account_codes', 'default_useful_life_years') : false;
$hasLegacyAssetFundId = $db ? schema_has_column($db, 'legacy_assets', 'fund_id') : false;
$requiredRequestColumns = [
    'source_type',
    'distribution_item_detail_id',
    'legacy_asset_id',
    'return_date',
    'disposition_status',
    'status',
];
$missingRequestColumns = $db
    ? array_filter($requiredRequestColumns, static fn (string $column): bool => !schema_has_column($db, 'returns', $column))
    : [];

if (!$db) {
    $errors[] = 'Unable to connect to the database.';
} elseif ($missingRequestColumns) {
    $errors[] = 'Database schema is outdated: apply the return Supply Pool disposition migration before preparing IIRUP requests.';
} elseif (!schema_has_table($db, 'disposal_requests') || !schema_has_table($db, 'disposal_request_items')) {
    $errors[] = 'Database schema is outdated: apply migration 138 before printing an IIRUP request.';
} else {
    $schemaReady = true;
    if ($requestId <= 0) {
        $errors[] = 'Open an IIRUP from a saved disposal request.';
    } else {
        $requestStmt = $db->prepare('SELECT id, request_number, form_type, status, signatories_snapshot FROM disposal_requests WHERE id = ? LIMIT 1');
        if ($requestStmt) {
            $requestStmt->bind_param('i', $requestId);
            $requestStmt->execute();
            $request = $requestStmt->get_result()->fetch_assoc() ?: null;
            $requestStmt->close();
        }
        if (!$request || ($request['form_type'] ?? '') !== 'iirup') {
            $errors[] = 'The selected request is not an IIRUP request.';
            $request = null;
        } elseif (($request['status'] ?? '') === 'draft') {
            $errors[] = 'Submit this draft for paper approval before printing its IIRUP.';
            $request = null;
        }
    }
    $accountDefaultSelect = $hasAccountDefaultUsefulLifeYears
        ? 'ac.default_useful_life_years AS account_default_useful_life_years,'
        : 'NULL AS account_default_useful_life_years,';
    $legacyFundSelect = $hasLegacyAssetFundId
        ? 'f.fund_code, f.fund_source'
        : 'NULL AS fund_code, NULL AS fund_source';
    $legacyFundJoin = $hasLegacyAssetFundId ? 'LEFT JOIN funds f ON f.id = la.fund_id' : '';

    $sql = "
        SELECT
            'system' AS source_type,
            rt.id AS return_id,
            rt.return_date,
            rt.remarks,
            did.property_number,
            did.serial_no,
            COALESCE(poi.item_type, si.item_type) AS disposal_type,
            COALESCE(poi.item_type, si.item_type) AS item_type,
            COALESCE(poi.item_description, si.item_description) AS item_description,
            1 AS quantity,
            ri.unit_cost,
            ri.unit_cost AS acquisition_cost,
            r.received_date AS date_acquired,
            c.classification_name,
            c.classification_family,
            c.useful_life_years AS classification_useful_life_years,
            {$accountDefaultSelect}
            f.fund_code,
            f.fund_source
        FROM returns rt
        INNER JOIN (
            SELECT distribution_item_detail_id, MAX(id) AS latest_id
            FROM returns
            WHERE source_type = 'system' AND status = 'posted'
            GROUP BY distribution_item_detail_id
        ) latest ON latest.latest_id = rt.id
        INNER JOIN distribution_item_details did ON did.id = rt.distribution_item_detail_id
        INNER JOIN distribution_items di ON di.id = did.distribution_item_id
        INNER JOIN distributions d ON d.id = di.distribution_id AND d.status = 'posted'
        LEFT JOIN issuance_items ii ON ii.id = di.issuance_item_id
        LEFT JOIN stock_items si ON si.id = ii.stock_item_id
        LEFT JOIN receiving_items ri ON ri.id = COALESCE(di.receiving_item_id, si.receiving_item_id)
        LEFT JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
        LEFT JOIN receivings r ON r.id = ri.receiving_id
        LEFT JOIN purchase_orders po ON po.id = r.purchase_order_id
        LEFT JOIN account_codes ac ON ac.id = poi.account_code_id
        LEFT JOIN funds f ON f.id = po.fund_id
        LEFT JOIN classifications c ON c.id = COALESCE(poi.classification_id, si.classification_id)
        WHERE rt.source_type = 'system'
          AND rt.status = 'posted'
          AND rt.return_date <= ?
          AND EXISTS (SELECT 1 FROM disposal_request_items dri WHERE dri.return_id = rt.id AND dri.disposal_request_id = ?)
          AND did.is_distributed = 0
          AND (did.is_disposed IS NULL OR did.is_disposed = 0)
          AND COALESCE(poi.item_type, si.item_type) = 'equipment'
          AND NOT EXISTS (
              SELECT 1 FROM distribution_item_details issued_again
              WHERE issued_again.receiving_item_detail_id = did.receiving_item_detail_id
                AND issued_again.is_distributed = 1
                AND issued_again.id <> did.id
          )
          AND NOT EXISTS (
              SELECT 1 FROM disposals dp
              WHERE dp.source_type = 'system'
                AND dp.distribution_item_detail_id = did.id
                AND dp.status = 'posted'
          )

        UNION ALL

        SELECT
            'legacy' AS source_type,
            rt.id AS return_id,
            rt.return_date,
            COALESCE(rt.remarks, la.remarks) AS remarks,
            la.property_number,
            la.serial_no,
            la.item_type AS disposal_type,
            la.item_type,
            la.item_description,
            la.quantity,
            COALESCE(NULLIF(la.unit_cost, 0), la.acquisition_cost / GREATEST(la.quantity, 1)) AS unit_cost,
            COALESCE(NULLIF(la.acquisition_cost, 0), la.unit_cost * GREATEST(la.quantity, 1)) AS acquisition_cost,
            la.acquisition_date AS date_acquired,
            c.classification_name,
            c.classification_family,
            c.useful_life_years AS classification_useful_life_years,
            {$accountDefaultSelect}
            {$legacyFundSelect}
        FROM returns rt
        INNER JOIN (
            SELECT legacy_asset_id, MAX(id) AS latest_id
            FROM returns
            WHERE source_type = 'legacy' AND status = 'posted'
            GROUP BY legacy_asset_id
        ) latest ON latest.latest_id = rt.id
        INNER JOIN legacy_assets la ON la.id = rt.legacy_asset_id
        LEFT JOIN classifications c ON c.id = la.classification_id
        LEFT JOIN account_codes ac ON ac.id = la.account_code_id
        {$legacyFundJoin}
        WHERE rt.source_type = 'legacy'
          AND rt.status = 'posted'
          AND rt.return_date <= ?
          AND EXISTS (SELECT 1 FROM disposal_request_items dri WHERE dri.return_id = rt.id AND dri.disposal_request_id = ?)
          AND la.is_active = 1
          AND la.item_type = 'equipment'
          AND NOT EXISTS (
              SELECT 1 FROM disposals dp
              WHERE dp.source_type = 'legacy'
                AND dp.legacy_asset_id = la.id
                AND dp.status = 'posted'
          )
          AND NOT EXISTS (
              SELECT 1 FROM asset_transfers at
              WHERE at.source_type = 'legacy'
                AND at.legacy_asset_id = la.id
                AND at.status = 'posted'
                AND at.created_at > rt.created_at
          )

        ORDER BY return_date DESC, item_type ASC, item_description ASC, property_number ASC
    ";
    $stmt = $requestId > 0 && $request ? $db->prepare($sql) : null;
    if ($stmt) {
        $stmt->bind_param('sisi', $asOf, $requestId, $asOf, $requestId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } elseif ($requestId > 0 && $request) {
        $errors[] = 'Unable to prepare the IIRUP query.';
    }
}

function iirup_label(array $row): string
{
    $prefix = trim(implode(' / ', array_filter([
        trim((string) ($row['classification_family'] ?? '')),
        trim((string) ($row['classification_name'] ?? '')),
    ])));
    return trim(($prefix !== '' ? $prefix . ' - ' : '') . (string) ($row['item_description'] ?? ''));
}

function iirup_disposal_classification_label(?string $itemType): string
{
    return $itemType === 'semi_expendable' ? 'Semi-Expendable' : 'Equipment';
}

function iirup_fund_number(?string $fundCode, ?string $fundSource = null): string
{
    return fund_number_from_source($fundCode, $fundSource);
}

$rowCount = count($rows);
$totalValue = 0.0;
$totalQuantity = 0;
$totalCarryingAmount = 0.0;
foreach ($rows as $index => $row) {
    $quantity = max(1, (int) ($row['quantity'] ?? 1));
    $totalQuantity += $quantity;
    $totalValue += (float) ($row['unit_cost'] ?? 0) * $quantity;

    $usefulLifeYears = null;
    $accumulatedDepreciation = null;
    $carryingAmount = null;
    if (($row['disposal_type'] ?? '') === 'equipment') {
        $usefulLifeYears = resolve_effective_useful_life_years(
            $row['classification_useful_life_years'] ?? null,
            $row['account_default_useful_life_years'] ?? null
        );

        if ((int) ($usefulLifeYears ?? 0) > 0) {
            $depreciation = calculate_accumulated_depreciation(
                (float) ($row['acquisition_cost'] ?? 0),
                (string) ($row['date_acquired'] ?? ''),
                $usefulLifeYears,
                $asOf
            );
            $accumulatedDepreciation = (float) $depreciation['accumulated_depreciation'];
            $carryingAmount = (float) $depreciation['carrying_amount'];
        }
    }

    $rows[$index]['fund_number'] = iirup_fund_number($row['fund_code'] ?? '', $row['fund_source'] ?? '');
    $rows[$index]['effective_useful_life_years'] = $usefulLifeYears;
    $rows[$index]['accumulated_depreciation'] = $accumulatedDepreciation;
    $rows[$index]['carrying_amount'] = $carryingAmount;
    if (is_numeric($carryingAmount)) {
        $totalCarryingAmount += (float) $carryingAmount;
    }
}

if ($isExport && $schemaReady) {
    $exportRows = [];
    foreach ($rows as $row) {
        $exportRows[] = [
            normalize_date_string($row['date_acquired'] ?? null),
            iirup_label($row),
            $row['property_number'] ?? '',
            (string) max(1, (int) ($row['quantity'] ?? 1)),
            format_currency((float) ($row['unit_cost'] ?? 0), false),
            format_currency((float) ($row['unit_cost'] ?? 0) * max(1, (int) ($row['quantity'] ?? 1)), false),
            is_numeric($row['accumulated_depreciation'] ?? null) ? format_currency((float) $row['accumulated_depreciation'], false) : '',
            '',
            is_numeric($row['carrying_amount'] ?? null) ? format_currency((float) $row['carrying_amount'], false) : '',
            (string) ($row['remarks'] ?? ''),
            '',
            '',
            '',
            '',
            '',
            '',
            '',
        ];
    }
    $exportHeaders = ['Date Acquired', 'Particulars / Articles', 'Property No.', 'Qty', 'Unit Cost', 'Total Cost', 'Accumulated Depreciation', 'Accumulated Impairment Losses', 'Carrying Amount', 'Remarks', 'Disposal - Sale', 'Disposal - Transfer', 'Disposal - Destruction', 'Disposal - Others (Specify)', 'Disposal - Total', 'Appraised Value', 'Record of Sales - OR No.', 'Record of Sales - Amount'];
    export_excel_rows('iirup_' . date('Ymd') . '.xls', $exportHeaders, $exportRows);
}

if ($isPrint && $schemaReady && $request) {
    $rowsByFundCluster = inventory_report_rows_by_fund_cluster($rows);
    if (!$rowsByFundCluster) {
        $rowsByFundCluster = ['' => []];
    }
    $storedSignatories = json_decode((string) ($request['signatories_snapshot'] ?? ''), true);
    $signatories = inventory_report_signatory_values(is_array($storedSignatories) ? $storedSignatories : []);
    $accountableOfficer = trim((string) $signatories['inventory_accountable_officer_name']);
    $accountableDesignation = trim((string) $signatories['inventory_accountable_officer_designation']);
    $accountableStation = trim((string) $signatories['inventory_accountable_officer_station']);
    $requesterTitle = trim((string) $signatories['iirup_requester_title']);
    $requesterName = trim((string) $signatories['iirup_requester_name']);
    $approverTitle = trim((string) $signatories['iirup_approver_title']);
    $approverName = trim((string) $signatories['iirup_approver_name']);
    $inspectionTitle = trim((string) $signatories['iirup_inspection_officer_title']);
    $inspectionOfficer = trim((string) $signatories['iirup_inspection_officer_name']);
    $witnessTitle = trim((string) $signatories['iirup_disposal_witness_title']);
    $disposalWitness = trim((string) $signatories['iirup_disposal_witness_name']);
    ?>
    <!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>IIRUP</title><style>@page{size:13in 8.5in;margin:0.25in}body{font:10px Arial,sans-serif;color:#111;margin:0}.container-fluid{padding:0!important}.report-section{width:100%;min-height:8in;display:flex;flex-direction:column;page-break-after:always;page-break-inside:avoid;break-inside:avoid}.report-section:last-child{page-break-after:auto}h2,p{text-align:center;margin:3px}table{width:100%;flex:1;height:100%;border-collapse:collapse;margin-top:10px;font-size:9px}th,td{border:1px solid #222;padding:3px;vertical-align:top}th{text-align:center}.num{text-align:right;white-space:nowrap}.signatures{flex-shrink:0;margin-top:16px;display:grid;grid-template-columns:repeat(4,1fr);gap:14px}.signatures p{text-align:left;margin:6px 0}.sign-line{border-top:1px solid #111;padding-top:4px;margin-top:28px;text-align:center}.supporting{font-size:9px}.supporting-label{font-weight:bold}@media print{.no-print{display:none!important}}
            <?php echo print_page_number_css(); ?></style></head><body>
    <div class="container-fluid py-3">
        <?php render_print_action_bar(); ?>
        <?php foreach ($rowsByFundCluster as $fundNumber => $fundRows): ?>
        <section class="report-section">
            <p>INVENTORY AND INSPECTION REPORT OF UNSERVICEABLE PROPERTY</p>
            <p>Request: <?php echo h((string) $request['request_number']); ?> · <?php echo h(ucwords(str_replace('_', ' ', (string) $request['status']))); ?></p>
            <p>As at <?php echo h(date('F d, Y', strtotime($asOf))); ?></p>
            <p>Entity Name: <?php echo h(APP_NAME); ?> <span style="margin-left:36px">Fund Cluster: <?php echo h($fundNumber); ?></span></p>
            <p><?php echo h($accountableOfficer); ?> &nbsp;&nbsp;&nbsp; <?php echo h($accountableDesignation); ?> &nbsp;&nbsp;&nbsp; <?php echo h($accountableStation); ?></p>
            <p>(Name of Accountable Officer) &nbsp;&nbsp;&nbsp; (Designation) &nbsp;&nbsp;&nbsp; (Station)</p>
            <p>I HEREBY request inspection and disposition, pursuant to Section 79 of PD 1445, of the property enumerated above.</p>
            <table><thead>
                <tr><th colspan="10">INVENTORY</th><th colspan="8">INSPECTION and DISPOSAL</th></tr>
                <tr><th>Date Acquired</th><th>Particulars / Articles</th><th>Property No.</th><th>Qty</th><th>Unit Cost</th><th>Total Cost</th><th>Accumulated Depreciation</th><th>Accumulated Impairment Losses</th><th>Carrying Amount</th><th>Remarks</th><th colspan="5">Disposal</th><th>Appraised Value</th><th colspan="2">Record of Sales</th></tr>
                <tr><?php for ($column = 1; $column <= 10; $column++): ?><th></th><?php endfor; ?><th>Sale</th><th>Transfer</th><th>Destruction</th><th>Others (Specify)</th><th>Total</th><th></th><th>OR No.</th><th>Amount</th></tr>
                <tr><?php for ($column = 1; $column <= 18; $column++): ?><th>(<?php echo $column; ?>)</th><?php endfor; ?></tr>
            </thead><tbody>
                <?php if ($fundRows): foreach ($fundRows as $row): ?>
                <tr>
                    <td><?php echo h(format_date($row['date_acquired'] ?? null)); ?></td><td><?php echo h(iirup_label($row)); ?></td><td><?php echo h($row['property_number'] ?? ''); ?></td><td class="num"><?php echo h(number_format((float) ($row['quantity'] ?? 1), 0)); ?></td><td class="num"><?php echo h(number_format((float) ($row['unit_cost'] ?? 0), 2)); ?></td><td class="num"><?php echo h(number_format((float) ($row['unit_cost'] ?? 0) * max(1, (int) ($row['quantity'] ?? 1)), 2)); ?></td><td class="num"><?php echo is_numeric($row['accumulated_depreciation'] ?? null) ? h(number_format((float) $row['accumulated_depreciation'], 2)) : ''; ?></td><td></td><td class="num"><?php echo is_numeric($row['carrying_amount'] ?? null) ? h(number_format((float) $row['carrying_amount'], 2)) : ''; ?></td><td><?php echo h((string) ($row['remarks'] ?? '')); ?></td><td colspan="5"></td><td class="num"></td><td></td><td class="num"></td>
                </tr>
                <?php endforeach; else: ?><tr><td colspan="18" class="text-center">No unserviceable property found.</td></tr><?php endif; ?>
            </tbody></table>
            <div class="signatures">
                <div><strong>Requested by:</strong><div class="sign-line"><?php echo h($requesterName); ?><br><?php echo h($requesterTitle); ?> · Signature over Printed Name</div></div>
                <div><strong>Approved by:</strong><div class="sign-line"><?php echo h($approverName); ?><br><?php echo h($approverTitle); ?> · Signature over Printed Name</div></div>
                <div><strong>Certified:</strong><p>I certify that I have inspected each article and that the disposition was, in my judgment, best for the public interest.</p><div class="sign-line"><?php echo h($inspectionOfficer); ?><br><?php echo h($inspectionTitle); ?> · Signature over Printed Name</div></div>
                <div><strong>Witnessed:</strong><p>I certify that I witnessed the disposition of the articles enumerated in this report.</p><div class="sign-line"><?php echo h($disposalWitness); ?><br><?php echo h($witnessTitle); ?> · Signature over Printed Name</div></div>
            </div>
        </section>
        <?php endforeach; ?>
    </div>
<?php render_print_page_number(); ?></body></html>
    <?php exit; }

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<section class="row g-4 mx-0"><div class="col-12"><div class="card"><div class="card-body p-4">
<div class="report-page-shell">
<div class="report-toolbar"><div><h5 class="report-toolbar-title mb-0">IIRUP Request</h5><p class="report-toolbar-copy">Review a saved equipment disposal request and print its COA IIRUP. Posting final disposal remains a separate approved step.</p></div><div class="report-toolbar-actions"><a href="<?php echo h(base_url('modules/disposals/requests.php' . ($requestId > 0 ? '?id=' . $requestId : ''))); ?>" class="btn btn-outline-secondary">Back to Disposal Requests</a><?php if ($schemaReady && $request): ?><a href="<?php echo h(base_url('modules/reports/iirup.php?request_id=' . $requestId . '&as_of=' . urlencode($asOf) . '&export=excel')); ?>" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i>Export Excel</a><a href="<?php echo h(base_url('modules/reports/iirup.php?request_id=' . $requestId . '&as_of=' . urlencode($asOf) . '&print=1')); ?>" class="btn btn-primary" target="_blank"><i class="bi bi-printer me-1"></i>Print IIRUP Request</a><?php endif; ?></div></div>
<div class="report-summary-grid"><div class="report-summary-card"><div class="report-summary-label">Request Items</div><div class="report-summary-value"><?php echo $schemaReady ? number_format($rowCount) : '—'; ?></div><div class="report-summary-note">Equipment items included in the selected request.</div></div><div class="report-summary-card"><div class="report-summary-label">Equipment Carrying Amount</div><div class="report-summary-value"><?php echo $schemaReady ? number_format($totalCarryingAmount, 2) : '—'; ?></div><div class="report-summary-note">Equipment only, calculated as of the selected request date. Semi-expendable property is not depreciated.</div></div><div class="report-summary-card"><div class="report-summary-label">Request Cutoff</div><div class="report-summary-value"><?php echo h(!empty($asOf) ? date('M d, Y', strtotime($asOf)) : '-'); ?></div><div class="report-summary-note">Includes eligible returns through this date.</div></div></div>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?php echo h($error); ?></div><?php endforeach; ?></div><?php endif; ?>
<div class="report-filter-card"><h6 class="report-filter-title">Request Cutoff</h6><form method="get" class="row g-3 align-items-end"><input type="hidden" name="request_id" value="<?php echo $requestId; ?>"><div class="col-md-4"><label class="form-label">Return date through</label><input type="date" class="form-control" name="as_of" value="<?php echo h($asOf); ?>"></div><div class="col-md-8 d-flex gap-2"><button type="submit" class="btn btn-primary">Load Request</button><a href="<?php echo h(base_url('modules/disposals/requests.php' . ($requestId > 0 ? '?id=' . $requestId : ''))); ?>" class="btn btn-outline-secondary">Back</a></div></form></div>
<div class="report-table-card table-responsive"><table class="table align-middle"><thead><tr><th>Date Acquired</th><th>Articles</th><th>Property No.</th><th>Serial No.</th><th>Returned</th><th>Asset Type</th><th class="text-end">Qty</th><th class="text-end">Unit Cost</th><th class="text-end">Total Cost</th><th class="text-end">Accumulated Depreciation</th><th class="text-end">Carrying Amount</th></tr></thead><tbody><?php if ($rows): foreach ($rows as $row): ?><tr><td><?php echo h(format_date($row['date_acquired'] ?? null)); ?></td><td><?php echo h(iirup_label($row)); ?></td><td><?php echo h($row['property_number'] ?? ''); ?></td><td><?php echo h($row['serial_no'] ?? ''); ?></td><td><?php echo h(format_date($row['return_date'] ?? null)); ?></td><td><?php echo h(iirup_disposal_classification_label($row['disposal_type'] ?? null)); ?></td><td class="text-end"><?php echo h(number_format((float) ($row['quantity'] ?? 1), 0)); ?></td><td class="text-end"><?php echo h(number_format((float) ($row['unit_cost'] ?? 0), 2)); ?></td><td class="text-end"><?php echo h(number_format((float) ($row['unit_cost'] ?? 0) * max(1, (int) ($row['quantity'] ?? 1)), 2)); ?></td><td class="text-end"><?php echo is_numeric($row['accumulated_depreciation'] ?? null) ? h(number_format((float) $row['accumulated_depreciation'], 2)) : '—'; ?></td><td class="text-end"><?php echo is_numeric($row['carrying_amount'] ?? null) ? h(number_format((float) $row['carrying_amount'], 2)) : '—'; ?></td></tr><?php endforeach; else: ?><tr><td colspan="11" class="text-center text-muted py-4">No eligible equipment items in this request through the selected cutoff date.</td></tr><?php endif; ?></tbody><tfoot><tr><th colspan="6" class="text-end">Total</th><th class="text-end"><?php echo h(number_format($totalQuantity)); ?></th><th></th><th class="text-end"><?php echo h(number_format($totalValue, 2)); ?></th><th colspan="2"></th></tr></tfoot></table></div>
</div>
</div></div></div></section>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
