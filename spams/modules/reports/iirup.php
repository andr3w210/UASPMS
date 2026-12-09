<?php
require_once __DIR__ . '/../../app/config/init.php';
require_role('Administrator', 'Supply Officer', 'Property Officer', 'Viewer');

$db = db();
$page_title = 'IIRUP';
$errors = [];
$rows = [];
$schemaReady = false;
$asOf = trim((string) ($_GET['as_of'] ?? date('Y-m-d')));
$isPrint = isset($_GET['print']) && $_GET['print'] === '1';
$isExport = isset($_GET['export']) && $_GET['export'] === 'excel';
$unserviceableReasonSql = "'" . implode("','", disposal_unserviceable_reason_filters()) . "'";
$hasAccountDefaultUsefulLifeYears = $db ? schema_has_column($db, 'account_codes', 'default_useful_life_years') : false;
$requiredDisposalColumns = [
    'carrying_amount_at_disposal',
    'inspection_committee',
    'inspection_date',
    'inspection_condition',
    'inspection_findings',
    'appraised_value',
    'appraiser_name',
    'appraisal_date',
    'official_receipt_no',
    'proceeds_amount',
    'remarks',
];
$missingDisposalColumns = $db
    ? array_filter($requiredDisposalColumns, static fn (string $column): bool => !schema_has_column($db, 'disposals', $column))
    : [];

if (!$db) {
    $errors[] = 'Unable to connect to the database.';
} elseif ($missingDisposalColumns) {
    $errors[] = 'Database schema is outdated: apply migration 127 before using IIRUP disposal figures.';
} else {
    $schemaReady = true;
    $accountDefaultSelect = $hasAccountDefaultUsefulLifeYears
        ? 'ac.default_useful_life_years AS account_default_useful_life_years,'
        : 'NULL AS account_default_useful_life_years,';

    $sql = "
        SELECT
            dp.disposal_date,
            dp.reason,
            dp.inspection_committee,
            dp.inspection_date,
            dp.inspection_condition,
            dp.inspection_findings,
            dp.appraised_value,
            dp.appraiser_name,
            dp.appraisal_date,
            dp.official_receipt_no,
            dp.proceeds_amount,
            dp.carrying_amount_at_disposal,
            dp.gain_loss_on_disposal,
            dp.gain_loss_not_computed_reason,
            dp.remarks,
            did.property_number,
            ri.unit_cost,
            ri.unit_cost AS acquisition_cost,
            r.received_date AS date_acquired,
            poi.item_description,
            c.classification_name,
            c.classification_family,
            c.useful_life_years AS classification_useful_life_years,
            {$accountDefaultSelect}
            f.fund_code,
            f.fund_source
        FROM disposals dp
        INNER JOIN distribution_item_details did ON did.id = dp.distribution_item_detail_id
        INNER JOIN distribution_items di ON di.id = did.distribution_item_id
        INNER JOIN receiving_items ri ON ri.id = di.receiving_item_id
        INNER JOIN receivings r ON r.id = ri.receiving_id
        INNER JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id AND poi.item_type = 'equipment'
        INNER JOIN purchase_orders po ON po.id = r.purchase_order_id
        LEFT JOIN account_codes ac ON ac.id = poi.account_code_id
        LEFT JOIN funds f ON f.id = po.fund_id
        LEFT JOIN classifications c ON c.id = poi.classification_id
        WHERE dp.status = 'posted'
          AND dp.disposal_date <= ?
          AND dp.reason IN ({$unserviceableReasonSql})
        ORDER BY dp.disposal_date DESC, dp.id DESC
    ";
    $stmt = $db->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('s', $asOf);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } else {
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

function iirup_fund_number(?string $fundCode, ?string $fundSource = null): string
{
    return fund_number_from_source($fundCode, $fundSource);
}

$rowCount = count($rows);
$totalValue = 0.0;
$totalCarryingAmount = 0.0;
foreach ($rows as $index => $row) {
    $totalValue += (float) ($row['unit_cost'] ?? 0);

    $usefulLifeYears = resolve_effective_useful_life_years(
        $row['classification_useful_life_years'] ?? null,
        $row['account_default_useful_life_years'] ?? null
    );

    $disposalDate = trim((string) ($row['disposal_date'] ?? ''));
    $depreciation = calculate_accumulated_depreciation(
        (float) ($row['acquisition_cost'] ?? 0),
        (string) ($row['date_acquired'] ?? ''),
        $usefulLifeYears,
        $disposalDate !== '' ? $disposalDate : $asOf
    );
    $carryingAmount = is_numeric($row['carrying_amount_at_disposal'] ?? null)
        ? (float) $row['carrying_amount_at_disposal']
        : (float) $depreciation['carrying_amount'];

    $rows[$index]['fund_number'] = iirup_fund_number($row['fund_code'] ?? '', $row['fund_source'] ?? '');
    $rows[$index]['effective_useful_life_years'] = $usefulLifeYears;
    $rows[$index]['accumulated_depreciation'] = $depreciation['accumulated_depreciation'];
    $rows[$index]['carrying_amount'] = $carryingAmount;
    $totalCarryingAmount += $carryingAmount;
}

if ($isExport && $schemaReady) {
    $exportRows = [];
    foreach ($rows as $row) {
        $exportRows[] = array_merge([
            normalize_date_string($row['date_acquired'] ?? null),
            iirup_label($row),
            $row['property_number'] ?? '',
            '1',
            format_currency((float) ($row['unit_cost'] ?? 0), false),
            format_currency((float) ($row['unit_cost'] ?? 0), false),
            format_currency((float) ($row['accumulated_depreciation'] ?? 0), false),
            '',
            format_currency((float) ($row['carrying_amount'] ?? 0), false),
            (string) ($row['remarks'] ?? ''),
            '',
            '',
            '',
            '',
            '',
            is_numeric($row['appraised_value'] ?? null) ? format_currency((float) $row['appraised_value'], false) : '',
            (string) ($row['official_receipt_no'] ?? ''),
            is_numeric($row['proceeds_amount'] ?? null) ? format_currency((float) $row['proceeds_amount'], false) : '',
        ], array_values(inventory_report_iirup_supplemental_fields($row)));
    }
    $exportHeaders = array_merge(
        ['Date Acquired', 'Particulars / Articles', 'Property No.', 'Qty', 'Unit Cost', 'Total Cost', 'Accumulated Depreciation', 'Accumulated Impairment Losses', 'Carrying Amount', 'Remarks', 'Disposal - Sale', 'Disposal - Transfer', 'Disposal - Destruction', 'Disposal - Others (Specify)', 'Disposal - Total', 'Appraised Value', 'Record of Sales - OR No.', 'Record of Sales - Amount'],
        array_keys(inventory_report_iirup_supplemental_fields([]))
    );
    export_excel_rows('iirup_' . date('Ymd') . '.xls', $exportHeaders, $exportRows);
}

if ($isPrint && $schemaReady) {
    $rowsByFundCluster = inventory_report_rows_by_fund_cluster($rows);
    if (!$rowsByFundCluster) {
        $rowsByFundCluster = ['' => []];
    }
    $accountableOfficer = trim(get_system_setting($db, 'inventory_accountable_officer_name', ''));
    $authorizedOfficial = trim(get_system_setting($db, 'inventory_report_approver_name', ''));
    $inspectionOfficer = trim(get_system_setting($db, 'iirup_inspection_officer_name', ''));
    $disposalWitness = trim(get_system_setting($db, 'iirup_disposal_witness_name', ''));
    ?>
    <!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>IIRUP</title><style>@page{size:landscape;margin:0.35in}body{font:10px Arial,sans-serif;color:#111}.report-section{page-break-after:always}.report-section:last-child{page-break-after:auto}h2,p{text-align:center;margin:3px}table{width:100%;border-collapse:collapse;margin-top:10px;font-size:9px}th,td{border:1px solid #222;padding:3px;vertical-align:top}th{text-align:center}.num{text-align:right;white-space:nowrap}.signatures{margin-top:28px;display:grid;grid-template-columns:repeat(4,1fr);gap:14px}.signatures p{text-align:left;margin:6px 0}.sign-line{border-top:1px solid #111;padding-top:4px;margin-top:28px;text-align:center}.supporting{font-size:9px}.supporting-label{font-weight:bold}@media print{.no-print{display:none!important}}
            <?php echo print_page_number_css(); ?></style></head><body>
    <div class="container-fluid py-3">
        <?php render_print_action_bar(); ?>
        <?php foreach ($rowsByFundCluster as $fundNumber => $fundRows): ?>
        <section class="report-section">
            <p>INVENTORY AND INSPECTION REPORT OF UNSERVICEABLE PROPERTY</p>
            <p>As at <?php echo h(date('F d, Y', strtotime($asOf))); ?></p>
            <p>Entity Name: <?php echo h(APP_NAME); ?> <span style="margin-left:36px">Fund Cluster: <?php echo h($fundNumber); ?></span></p>
            <p><?php echo h($accountableOfficer); ?> &nbsp;&nbsp;&nbsp; ____________________ &nbsp;&nbsp;&nbsp; ____________________</p>
            <p>(Name of Accountable Officer) &nbsp;&nbsp;&nbsp; (Designation) &nbsp;&nbsp;&nbsp; (Station)</p>
            <p>I HEREBY request inspection and disposition, pursuant to Section 79 of PD 1445, of the property enumerated above.</p>
            <table><thead>
                <tr><th colspan="10">INVENTORY</th><th colspan="8">INSPECTION and DISPOSAL</th></tr>
                <tr><th>Date Acquired</th><th>Particulars / Articles</th><th>Property No.</th><th>Qty</th><th>Unit Cost</th><th>Total Cost</th><th>Accumulated Depreciation</th><th>Accumulated Impairment Losses</th><th>Carrying Amount</th><th>Remarks</th><th colspan="5">Disposal</th><th>Appraised Value</th><th colspan="2">Record of Sales</th></tr>
                <tr><?php for ($column = 1; $column <= 10; $column++): ?><th></th><?php endfor; ?><th>Sale</th><th>Transfer</th><th>Destruction</th><th>Others (Specify)</th><th>Total</th><th></th><th>OR No.</th><th>Amount</th></tr>
                <tr><?php for ($column = 1; $column <= 18; $column++): ?><th>(<?php echo $column; ?>)</th><?php endfor; ?></tr>
            </thead><tbody>
                <?php if ($fundRows): foreach ($fundRows as $row): ?>
                <?php $supplementalFields = inventory_report_iirup_supplemental_fields($row); ?>
                <tr>
                    <td><?php echo h(format_date($row['date_acquired'] ?? null)); ?></td><td><?php echo h(iirup_label($row)); ?></td><td><?php echo h($row['property_number'] ?? ''); ?></td><td class="num">1</td><td class="num"><?php echo h(number_format((float) ($row['unit_cost'] ?? 0), 2)); ?></td><td class="num"><?php echo h(number_format((float) ($row['unit_cost'] ?? 0), 2)); ?></td><td class="num"><?php echo h(number_format((float) ($row['accumulated_depreciation'] ?? 0), 2)); ?></td><td></td><td class="num"><?php echo h(number_format((float) ($row['carrying_amount'] ?? 0), 2)); ?></td><td><?php echo h((string) ($row['remarks'] ?? '')); ?></td><td colspan="5"></td><td class="num"><?php echo is_numeric($row['appraised_value'] ?? null) ? h(number_format((float) $row['appraised_value'], 2)) : ''; ?></td><td><?php echo h((string) ($row['official_receipt_no'] ?? '')); ?></td><td class="num"><?php echo is_numeric($row['proceeds_amount'] ?? null) ? h(number_format((float) $row['proceeds_amount'], 2)) : ''; ?></td>
                </tr>
                <?php if (count(array_filter($supplementalFields, static fn (string $value): bool => $value !== '')) > 0): ?><tr class="supporting"><td colspan="18"><?php foreach ($supplementalFields as $label => $value): ?><?php if ($value !== ''): ?><span class="supporting-label"><?php echo h($label); ?>:</span> <?php echo h($value); ?> &nbsp; <?php endif; ?><?php endforeach; ?></td></tr><?php endif; ?>
                <?php endforeach; else: ?><tr><td colspan="18" class="text-center">No unserviceable property found.</td></tr><?php endif; ?>
            </tbody></table>
            <div class="signatures">
                <div><strong>Requested by:</strong><div class="sign-line"><?php echo h($accountableOfficer); ?><br>Signature over Printed Name of Accountable Officer</div></div>
                <div><strong>Approved by:</strong><div class="sign-line"><?php echo h($authorizedOfficial); ?><br>Signature over Printed Name of Authorized Official</div></div>
                <div><strong>Certified:</strong><p>I certify that I have inspected each article and that the disposition was, in my judgment, best for the public interest.</p><div class="sign-line"><?php echo h($inspectionOfficer); ?><br>Signature over Printed Name of Inspection Officer</div></div>
                <div><strong>Witnessed:</strong><p>I certify that I witnessed the disposition of the articles enumerated in this report.</p><div class="sign-line"><?php echo h($disposalWitness); ?><br>Signature over Printed Name of Witness</div></div>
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
<div class="report-toolbar"><div><h5 class="report-toolbar-title mb-0">IIRUP</h5><p class="report-toolbar-copy">Review disposed and unserviceable equipment before printing the official Inventory and Inspection Report of Unserviceable Property.</p></div><div class="report-toolbar-actions"><?php if ($schemaReady): ?><a href="<?php echo h(base_url('modules/reports/iirup.php?as_of=' . urlencode($asOf) . '&export=excel')); ?>" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i>Export Excel</a><a href="<?php echo h(base_url('modules/reports/iirup.php?as_of=' . urlencode($asOf) . '&print=1')); ?>" class="btn btn-primary" target="_blank"><i class="bi bi-printer me-1"></i>Print</a><?php else: ?><span class="btn btn-outline-secondary disabled" aria-disabled="true">Report requires migration 127</span><?php endif; ?></div></div>
<div class="report-summary-grid"><div class="report-summary-card"><div class="report-summary-label">Loaded Assets</div><div class="report-summary-value"><?php echo $schemaReady ? number_format($rowCount) : '—'; ?></div><div class="report-summary-note">Unserviceable equipment in the current IIRUP view.</div></div><div class="report-summary-card"><div class="report-summary-label">Carrying Amount</div><div class="report-summary-value"><?php echo $schemaReady ? number_format($totalCarryingAmount, 2) : '—'; ?></div><div class="report-summary-note">Carrying amount recorded at each disposal date.</div></div><div class="report-summary-card"><div class="report-summary-label">Cutoff Date</div><div class="report-summary-value"><?php echo h(!empty($asOf) ? date('M d, Y', strtotime($asOf)) : '-'); ?></div><div class="report-summary-note">Reference date for the printout header.</div></div></div>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?php echo h($error); ?></div><?php endforeach; ?></div><?php endif; ?>
<div class="report-filter-card"><h6 class="report-filter-title">Filter Report</h6><form method="get" class="row g-3 align-items-end"><div class="col-md-4"><label class="form-label">As Of</label><input type="date" class="form-control" name="as_of" value="<?php echo h($asOf); ?>"></div><div class="col-md-8 d-flex gap-2"><button type="submit" class="btn btn-primary">Load Report</button><a href="<?php echo base_url('modules/reports/iirup.php'); ?>" class="btn btn-outline-secondary">Reset</a></div></form></div>
<div class="report-table-card table-responsive"><table class="table align-middle"><thead><tr><th>Date Acquired</th><th>Articles</th><th>Property No.</th><th class="text-end">Unit Cost</th><th>Reason (COA)</th><th>Disposal Classification</th><th class="text-end">Proceeds</th><th class="text-end">Carrying at Disposal</th><th class="text-end">Gain / (Loss)</th></tr></thead><tbody><?php if ($rows): foreach ($rows as $row): ?><tr><td><?php echo h(format_date($row['date_acquired'] ?? null)); ?></td><td><?php echo h(iirup_label($row)); ?></td><td><?php echo h($row['property_number'] ?? ''); ?></td><td class="text-end"><?php echo h(number_format((float) ($row['unit_cost'] ?? 0), 2)); ?></td><td><?php echo h(disposal_reason_label($row['reason'] ?? '')); ?></td><td><?php echo h(disposal_reason_label($row['reason'] ?? '')); ?></td><td class="text-end"><?php echo $row['proceeds_amount'] !== null ? h(number_format((float) $row['proceeds_amount'], 2)) : '—'; ?></td><td class="text-end"><?php if ($row['carrying_amount_at_disposal'] !== null): ?><?php echo h(number_format((float) $row['carrying_amount_at_disposal'], 2)); ?><?php elseif (!empty($row['gain_loss_not_computed_reason'])): ?>Not computed: <?php echo h($row['gain_loss_not_computed_reason']); ?><?php else: ?>—<?php endif; ?></td><td class="text-end"><?php if ($row['gain_loss_on_disposal'] !== null): ?><?php echo h(number_format((float) $row['gain_loss_on_disposal'], 2)); ?><?php elseif (!empty($row['gain_loss_not_computed_reason'])): ?>Not computed: <?php echo h($row['gain_loss_not_computed_reason']); ?><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; else: ?><tr><td colspan="9" class="text-center text-muted py-4">No unserviceable property found.</td></tr><?php endif; ?></tbody><tfoot><tr><th colspan="3" class="text-end">Total</th><th class="text-end"><?php echo h(number_format($totalValue, 2)); ?></th><th colspan="5"></th></tr></tfoot></table></div>
</div>
</div></div></div></section>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
