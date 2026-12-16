<?php
require_once __DIR__ . '/../../app/config/init.php';
require_login();
require_role('Administrator', 'Supply Officer', 'Property Officer', 'Viewer');

$db = db();
$distributionId = (int) ($_GET['id'] ?? 0);
$detailId = (int) ($_GET['detail_id'] ?? 0);
$isShort = ($_GET['print_format'] ?? 'long') === 'short';
$viewMode = ($_GET['view_mode'] ?? 'grouped') === 'detailed' ? 'detailed' : 'grouped';
$copyCount = max(1, min(20, (int) ($_GET['copies'] ?? 2)));
$extraRows = max(0, min(25, (int) ($_GET['extra_rows'] ?? 0)));

if (!$db || $distributionId <= 0) {
    http_response_code(404);
    exit('Record not found.');
}

$headerStmt = $db->prepare(
    "SELECT d.id, d.office_id, d.document_no, d.system_reference, d.document_type,
            o.office_name
     FROM distributions d
     INNER JOIN offices o ON o.id = d.office_id
     WHERE d.id = ?
     LIMIT 1"
);
$headerStmt->bind_param('i', $distributionId);
$headerStmt->execute();
$header = $headerStmt->get_result()->fetch_assoc() ?: null;
$headerStmt->close();
if (!$header) {
    http_response_code(404);
    exit('Record not found.');
}

write_audit_log($db, [
    'action' => 'access',
    'table_name' => 'distributions',
    'record_id' => $distributionId,
    'module_name' => 'distributions',
    'record_type' => 'distribution_print',
    'action_name' => 'print_acknowledgment_receipt',
    'description' => 'Opened acknowledgment receipt print page for ' . (string) ($header['document_no'] ?: $header['system_reference']) . '.',
    'new_values' => ['print_format' => $isShort ? 'short' : 'long', 'view_mode' => $viewMode, 'detail_id' => $detailId ?: null],
    'route_path' => 'modules/distributions/acknowledgment_receipt.php',
]);

$rows = [];
$detailFilter = $detailId > 0 ? ' AND did.id = ?' : '';
$itemsStmt = $db->prepare(
    "SELECT di.id AS item_id, di.quantity_distributed, poi.item_description,
            c.classification_name,
            u.abbreviation, u.uom_name, did.property_number, did.brand, did.model,
            did.serial_no, did.id AS detail_id
     FROM distribution_items di
     INNER JOIN receiving_items ri ON ri.id = di.receiving_item_id
     INNER JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
     LEFT JOIN unit_of_measures u ON u.id = poi.unit_of_measure_id
     LEFT JOIN classifications c ON c.id = poi.classification_id
     LEFT JOIN distribution_item_details did
       ON did.distribution_item_id = di.id AND did.is_distributed = 1
     WHERE di.distribution_id = ?{$detailFilter}
     ORDER BY di.id, did.id"
);
if ($detailId > 0) {
    $itemsStmt->bind_param('ii', $distributionId, $detailId);
} else {
    $itemsStmt->bind_param('i', $distributionId);
}
$itemsStmt->execute();
$result = $itemsStmt->get_result();
while ($row = $result->fetch_assoc()) {
    $rows[] = $row;
}
$itemsStmt->close();
if ($detailId > 0 && !$rows) {
    http_response_code(404);
    exit('Distributed item not found.');
}

$poSources = [];
$poTotalSelect = schema_has_column($db, 'purchase_orders', 'document_total_amount')
    ? 'COALESCE(NULLIF(po.document_total_amount, 0), po.total_amount)'
    : 'po.total_amount';
$poDetailFilter = $detailId > 0 ? ' AND did.id = ?' : '';
$poSql = "SELECT DISTINCT po.id, po.po_number, po.system_reference, s.supplier_name, {$poTotalSelect} AS po_total
          FROM distribution_items di
          INNER JOIN receiving_items ri ON ri.id = di.receiving_item_id
          INNER JOIN receivings r ON r.id = ri.receiving_id
          INNER JOIN purchase_orders po ON po.id = r.purchase_order_id
          LEFT JOIN suppliers s ON s.id = po.supplier_id
          LEFT JOIN distribution_item_details did ON did.distribution_item_id = di.id AND did.is_distributed = 1
          WHERE di.distribution_id = ?{$poDetailFilter}
          ORDER BY po.po_number, po.system_reference";
$poStmt = $db->prepare($poSql);
if ($poStmt) {
    if ($detailId > 0) {
        $poStmt->bind_param('ii', $distributionId, $detailId);
    } else {
        $poStmt->bind_param('i', $distributionId);
    }
    if ($poStmt->execute()) {
        $poResult = $poStmt->get_result();
        $poSources = $poResult ? $poResult->fetch_all(MYSQLI_ASSOC) : [];
    }
    $poStmt->close();
}

$printRows = $rows;
if ($viewMode === 'grouped') {
    $groupedRows = [];
    foreach ($rows as $row) {
        $unitLabel = trim((string) ($row['abbreviation'] ?? $row['uom_name'] ?? ''));
        $groupKey = serialize([
            trim((string) ($row['classification_name'] ?? '')),
            trim((string) ($row['item_description'] ?? '')),
            $unitLabel,
        ]);
        if (!isset($groupedRows[$groupKey])) {
            $groupedRows[$groupKey] = $row;
            $groupedRows[$groupKey]['receipt_quantity'] = 0.0;
            $groupedRows[$groupKey]['unit_identities'] = [];
        }

        $groupedRows[$groupKey]['receipt_quantity'] += !empty($row['detail_id'])
            ? 1
            : (float) ($row['quantity_distributed'] ?? 0);
        $identityParts = array_filter([
            trim((string) ($row['brand'] ?? '')) !== '' ? 'Brand: ' . trim((string) $row['brand']) : '',
            trim((string) ($row['model'] ?? '')) !== '' ? 'Model: ' . trim((string) $row['model']) : '',
            trim((string) ($row['serial_no'] ?? '')) !== '' ? 'Serial Number: ' . trim((string) $row['serial_no']) : '',
            trim((string) ($row['property_number'] ?? '')) !== '' ? 'Property No.: ' . trim((string) $row['property_number']) : '',
        ]);
        if ($identityParts) {
            $groupedRows[$groupKey]['unit_identities'][] = implode(' - ', $identityParts);
        }
    }
    $printRows = array_values($groupedRows);
}

$issuedBy = employee_resolve_supply_office_head($db);
$middle = trim((string) ($issuedBy['middle_name'] ?? ''));
$issuedByName = trim(implode(' ', array_filter([
    (string) ($issuedBy['name_prefix'] ?? ''),
    (string) ($issuedBy['first_name'] ?? ''),
    $middle !== '' ? strtoupper(substr(rtrim($middle, '.'), 0, 1)) . '.' : '',
    (string) ($issuedBy['last_name'] ?? ''),
])));
if (!empty($issuedBy['suffix_name'])) {
    $issuedByName .= ', ' . trim((string) $issuedBy['suffix_name']);
}
$issuedByTitle = trim((string) ($issuedBy['position_title'] ?? ''));
$rowCount = count($printRows) + $extraRows;
$shortSheetCount = (int) ceil($copyCount / 2);
$controlNo = (string) ($header['document_no'] ?: $header['system_reference']);
$detailParam = $detailId > 0 ? '&detail_id=' . $detailId : '';
$renderReceipt = static function () use ($printRows, $viewMode, $rowCount, $header, $controlNo, $issuedByName, $issuedByTitle, $poSources): void {
?>
<section class="receipt">
    <header class="letterhead">
        <?php if ($poSources): ?><div class="po-source"><?php foreach ($poSources as $poSource): ?><div>PO No. <?php echo h((string) ($poSource['po_number'] ?: $poSource['system_reference'])); ?> - <?php echo h((string) ($poSource['supplier_name'] ?? 'Supplier not recorded')); ?> (&#8369;<?php echo number_format((float) ($poSource['po_total'] ?? 0), 2); ?>)</div><?php endforeach; ?></div><?php endif; ?>
        <img src="<?php echo h(LOGO_PATH); ?>" alt="University of Antique seal">
        <div>Republic of the Philippines</div>
        <strong>UNIVERSITY OF ANTIQUE</strong>
        <div>Sibalom, Antique</div>
    </header>
    <div class="control">Control No.: <span><?php echo h($controlNo); ?></span></div>
    <h1>ACKNOWLEDGEMENT RECEIPT</h1>
    <p class="intro">This is to acknowledge the receipt of the following item/s listed below:</p>
    <table class="items">
        <thead><tr><th>Item<br>No.</th><th>Qnty.</th><th>Unit</th><th>Description</th><th>Remarks</th></tr></thead>
        <tbody>
        <?php foreach ($printRows as $index => $row): ?>
            <?php $unit = trim((string) ($row['abbreviation'] ?? $row['uom_name'] ?? '')); ?>
            <tr>
                <td><?php echo $index + 1; ?></td>
                <td><?php echo h(format_quantity($viewMode === 'grouped' ? $row['receipt_quantity'] : (!empty($row['detail_id']) ? 1 : $row['quantity_distributed']))); ?></td>
                <td><?php echo h($unit); ?></td>
                <td><?php $classification = trim((string) ($row['classification_name'] ?? '')); $description = trim((string) ($row['item_description'] ?? '')); echo h($classification !== '' ? $classification . ' - ' . $description : $description); ?><?php if ($viewMode === 'grouped'): ?><?php foreach ($row['unit_identities'] as $identity): ?><small><?php echo h($identity); ?></small><?php endforeach; ?><?php else: ?><?php $identity = array_filter(['Brand: ' . trim((string) ($row['brand'] ?? '')), 'Model: ' . trim((string) ($row['model'] ?? '')), 'Serial Number: ' . trim((string) ($row['serial_no'] ?? ''))], static function ($value): bool { return !preg_match('/^\w+:\s*$/', $value); }); if ($identity): ?><small><?php echo h(implode(' - ', $identity)); ?></small><?php endif; ?><?php if (!empty($row['property_number'])): ?><small>Property No.: <?php echo h($row['property_number']); ?></small><?php endif; ?><?php endif; ?></td>
                <td></td>
            </tr>
        <?php endforeach; ?>
        <?php for ($i = count($printRows); $i < $rowCount; $i++): ?><tr><td>&nbsp;</td><td></td><td></td><td></td><td></td></tr><?php endfor; ?>
        </tbody>
    </table>
    <table class="signatures">
        <tr><td></td><td>Received by:</td><td>Issued by:</td></tr>
        <tr><td>Signature</td><td class="sign-box"></td><td class="sign-box"></td></tr>
        <tr><td>Printed Name</td><td></td><td class="printed-name"><?php echo h(strtoupper($issuedByName)); ?></td></tr>
        <tr><td>Designation</td><td></td><td><?php echo h($issuedByTitle); ?></td></tr>
        <tr><td>Date</td><td></td><td></td></tr>
        <tr><td>College/Office</td><td><?php echo h($header['office_name']); ?></td><td>Name and Signature of Authorized Representative</td></tr>
    </table>
    <footer><span>SF-M-FN-10</span><span>Rev. 02/01-24</span></footer>
</section>
<?php
};
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Acknowledgement Receipt — <?php echo h($controlNo); ?></title>
<style>
*{box-sizing:border-box}body{margin:0;color:#111;font:12px Arial,sans-serif}.toolbar{display:flex;gap:8px;align-items:center;margin:12px auto;max-width:8in;font:14px Arial,sans-serif}.toolbar a,.toolbar button{padding:7px 12px;border:1px solid #456c9a;border-radius:4px;background:#fff;color:#234b78;text-decoration:none;cursor:pointer}.toolbar .active{background:#234b78;color:#fff}.sheet{width:8in;margin:0 auto}.receipt{width:100%;border:1px solid #111;break-inside:avoid;overflow:hidden}.letterhead{text-align:center;position:relative;height:1.28in;padding:3px 0 5px;line-height:1.2;border-bottom:1px solid #111}.letterhead img{display:block;width:.57in;height:.57in;object-fit:contain;margin:0 auto 2px}.letterhead strong{display:block}.control{text-align:right;height:.3in;padding:5px 8px}.control span{display:inline-block;min-width:1.6in;text-align:center;border-bottom:1px solid #111}h1{font:bold 16px "Times New Roman",serif;text-align:center;margin:0;padding:4px;border-block:2px solid #111}.intro{text-align:center;margin:0;padding:7px 3px;border-bottom:1px solid #111}.po-source{position:absolute;top:5px;left:8px;max-width:2.65in;text-align:left;font-size:9px;line-height:1.2}.po-source div+div{border-top:1px dotted #aaa;padding-top:2px;margin-top:2px}.items,.signatures{width:100%;border-collapse:collapse;table-layout:fixed}.items th,.items td,.signatures td{border:1px solid #111;padding:3px 5px;vertical-align:middle}.items th{font-weight:400;text-align:center;height:.43in}.items th:nth-child(1){width:8%}.items th:nth-child(2){width:10%}.items th:nth-child(3){width:10%}.items th:nth-child(4){width:50%}.items th:nth-child(5){width:22%}.items tbody tr{height:.27in}.items td:nth-child(1),.items td:nth-child(2),.items td:nth-child(3){text-align:center}.items small{display:block;font-size:9px}.signatures{margin-top:0}.signatures tr{height:.23in}.signatures td:first-child{width:18%}.signatures td:nth-child(2),.signatures td:nth-child(3){width:41%}.signatures tr:first-child td:not(:first-child){font-weight:bold}.signatures .sign-box{height:.44in}.signatures .printed-name{text-align:center;font-weight:bold;text-transform:uppercase}.signatures tr:nth-child(4) td:nth-child(3){text-align:center}.signatures tr:last-child{height:.36in;font-size:10px}.signatures tr:last-child td:nth-child(3){text-align:center}footer{display:flex;justify-content:space-between;font:italic 9px "Times New Roman",serif;padding:2px 4px}.short-sheet{width:8in;height:12.5in;margin:0 auto;display:flex;flex-direction:column}.short-slot{height:6.25in;overflow:hidden;padding:0 0 .08in}.short-slot+.short-slot{padding-top:.08in;border-top:1px dashed #aaa}.short-slot .receipt{height:100%}.short-slot .letterhead{height:.72in}.short-slot .letterhead img{width:.36in;height:.36in;margin-bottom:1px}.short-slot .po-source{top:3px;left:5px;max-width:2.2in;font-size:7px}.short-slot .control{height:.22in;padding:2px 6px}.short-slot h1{font-size:13px;padding:2px}.short-slot .intro{padding:3px}.short-slot .items th{height:.3in;padding:2px}.short-slot .items tbody tr{height:.19in}.short-slot .items td,.short-slot .signatures td{padding:2px 3px}.short-slot .signatures tr{height:.18in}.short-slot .signatures .sign-box{height:.31in}.short-slot .signatures tr:last-child{height:.28in}.short-slot footer{padding:0 3px;font-size:8px}
@media print{@page{size:8.5in 13in;margin:.25in}.toolbar{display:none!important}.sheet,.short-sheet{width:8in;margin:0 auto}.short-sheet{height:12.5in}.short-sheet+.short-sheet{break-before:page;page-break-before:always}.receipt{break-inside:avoid}}
</style>
</head><body>
<nav class="toolbar">
<a href="<?php echo h(base_url('modules/distributions/acknowledgment_receipt.php?id=' . $distributionId . $detailParam . '&print_format=long&view_mode=' . $viewMode . '&extra_rows=' . $extraRows)); ?>" class="<?php echo !$isShort ? 'active' : ''; ?>">Long</a>
<a href="<?php echo h(base_url('modules/distributions/acknowledgment_receipt.php?id=' . $distributionId . $detailParam . '&print_format=short&view_mode=' . $viewMode . '&copies=' . $copyCount . '&extra_rows=' . $extraRows)); ?>" class="<?php echo $isShort ? 'active' : ''; ?>">Short</a>
<a href="<?php echo h(base_url('modules/distributions/acknowledgment_receipt.php?id=' . $distributionId . $detailParam . '&print_format=' . ($isShort ? 'short' : 'long') . '&view_mode=grouped&copies=' . $copyCount . '&extra_rows=' . $extraRows)); ?>" class="<?php echo $viewMode === 'grouped' ? 'active' : ''; ?>">Grouped</a>
<a href="<?php echo h(base_url('modules/distributions/acknowledgment_receipt.php?id=' . $distributionId . $detailParam . '&print_format=' . ($isShort ? 'short' : 'long') . '&view_mode=detailed&copies=' . $copyCount . '&extra_rows=' . $extraRows)); ?>" class="<?php echo $viewMode === 'detailed' ? 'active' : ''; ?>">Detailed</a>
<button type="button" onclick="window.print()">Print</button>
<form method="get">
    <input type="hidden" name="id" value="<?php echo $distributionId; ?>">
    <input type="hidden" name="print_format" value="<?php echo $isShort ? 'short' : 'long'; ?>">
    <input type="hidden" name="view_mode" value="<?php echo h($viewMode); ?>">
    <?php if ($detailId > 0): ?><input type="hidden" name="detail_id" value="<?php echo $detailId; ?>"><?php endif; ?>
    <?php if ($isShort): ?><label>Copies <input type="number" name="copies" min="1" max="20" value="<?php echo $copyCount; ?>"></label><?php endif; ?>
    <label>Extra blank rows <input type="number" name="extra_rows" min="0" max="25" value="<?php echo $extraRows; ?>"></label>
    <button>Apply</button>
</form>
</nav>
<?php if ($isShort): ?>
<?php for ($sheetIndex = 0; $sheetIndex < $shortSheetCount; $sheetIndex++): ?><div class="short-sheet"><?php for ($slot = 0; $slot < 2; $slot++): ?><?php if (($sheetIndex * 2 + $slot) < $copyCount): ?><div class="short-slot"><?php $renderReceipt(); ?></div><?php else: ?><div class="short-slot"></div><?php endif; ?><?php endfor; ?></div><?php endfor; ?>
<?php else: ?><main class="sheet"><?php $renderReceipt(); ?></main><?php endif; ?>
</body></html>
