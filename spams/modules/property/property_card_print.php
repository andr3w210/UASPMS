<?php
require_once __DIR__ . '/../../app/config/init.php';
require_login();
require_role('Administrator', 'Supply Officer', 'Property Officer', 'Property Custodian', 'Viewer');

$db = db();
$page_title = 'Property Card Print';

$purchaseOrderId = (int) ($_GET['purchase_order_id'] ?? 0);
$officeId = (int) ($_GET['office_id'] ?? 0);
$itemSearch = trim((string) ($_GET['item_search'] ?? ''));
$itemSearch = function_exists('mb_substr') ? mb_substr($itemSearch, 0, 120) : substr($itemSearch, 0, 120);
$source = trim($_GET['source'] ?? 'all');
$itemType = trim($_GET['item_type'] ?? 'all');
$year = (int) ($_GET['year'] ?? 0);
$fundNumber = trim($_GET['fund_number'] ?? '');
if (!in_array($source, ['all', 'system', 'legacy'], true)) {
    $source = 'all';
}
if (!in_array($itemType, ['all', 'equipment', 'semi_expendable'], true)) {
    $itemType = 'all';
}
if (!in_array($fundNumber, ['', '01', '05', '06', '07'], true)) {
    $fundNumber = '';
}
$autoPrint = isset($_GET['print']) && $_GET['print'] === '1';

$purchaseOrders = [];
$offices = [];
$years = [];
$cards = [];
$fundNumberLabels = [];
$hasScopingFilter = $purchaseOrderId > 0
    || $officeId > 0
    || $itemSearch !== ''
    || $year > 0
    || $fundNumber !== ''
    || $source !== 'all'
    || $itemType !== 'all';

if ($db) {
    ensure_legacy_assets_fund_column($db);
    ensure_legacy_assets_accountability_no_column($db);
}

function property_card_meta(array $card): array
{
    $itemType = (string) ($card['item_type'] ?? '');
    if ($itemType === 'semi_expendable') {
        return [
            'appendix' => 'Annex A.1',
            'title' => 'Semi Expendable Property Card',
            'asset_label' => 'Semi-expendable Property',
            'number_label' => 'Semi-expendable Property Number',
            'reference_label' => 'IAR Number',
            'issue_label' => 'Issue / Transfer / Disposal',
            'issue_ref_label' => 'Item No.',
            'issue_party_label' => 'Office / Officer',
        ];
    }
    return [
        'appendix' => 'Appendix 69',
        'title' => 'Property Card',
        'asset_label' => 'Property, Plant and Equipment',
        'number_label' => 'Property Number',
        'reference_label' => 'IAR Number / PAR No.',
        'issue_label' => 'Issue / Transfer / Disposal',
        'issue_party_label' => 'Office / Officer',
    ];
}

function property_card_fund_number(?string $fundCode, ?string $fundSource = null): string
{
    return fund_number_from_source($fundCode, $fundSource);
}

function property_card_normalize_value($value): string
{
    return strtolower(trim((string) $value));
}

function property_card_append_unique(array &$target, string $field, $value): void
{
    $text = trim((string) $value);
    if ($text === '') {
        return;
    }
    if (!isset($target[$field]) || !is_array($target[$field])) {
        $target[$field] = [];
    }
    if (!in_array($text, $target[$field], true)) {
        $target[$field][] = $text;
    }
}

function property_card_compose_group_key(array $card): string
{
    $parts = [
        $card['source_type'] ?? '',
        $card['po_number'] ?? '',
        $card['item_type'] ?? '',
        $card['classification_name'] ?? '',
        $card['account_name'] ?? '',
        $card['item_description'] ?? '',
        $card['brand'] ?? '',
        $card['model'] ?? '',
        $card['unit_cost'] ?? 0,
        $card['fund_number'] ?? '',
        $card['office_name'] ?? '',
        $card['accountable_person'] ?? '',
        $card['position_title'] ?? '',
        $card['rc_code'] ?? '',
        $card['accountability_no'] ?? '',
        $card['document_type'] ?? '',
    ];

    return implode('|', array_map('property_card_normalize_value', $parts));
}

function property_card_merge_cards(array $cards): array
{
    $grouped = [];

    foreach ($cards as $card) {
        $groupKey = property_card_compose_group_key($card);
        if (!isset($grouped[$groupKey])) {
            $card['property_numbers'] = array_values(array_filter([trim((string) ($card['property_number'] ?? ''))]));
            $card['serial_numbers'] = array_values(array_filter([trim((string) ($card['serial_no'] ?? ''))]));
            $grouped[$groupKey] = $card;
            continue;
        }

        property_card_append_unique($grouped[$groupKey], 'property_numbers', $card['property_number'] ?? '');
        property_card_append_unique($grouped[$groupKey], 'serial_numbers', $card['serial_no'] ?? '');
        $grouped[$groupKey]['card_key'] = (string) ($grouped[$groupKey]['card_key'] ?? $groupKey);

        foreach ((array) ($card['ledger'] ?? []) as $entry) {
            $ledgerKey = implode('|', [
                property_card_normalize_value($entry['date'] ?? ''),
                property_card_normalize_value($entry['reference'] ?? ''),
                property_card_normalize_value($entry['issue_reference'] ?? ''),
                property_card_normalize_value($entry['issue_party'] ?? ''),
                property_card_normalize_value($entry['remarks'] ?? ''),
                property_card_normalize_value($entry['receipt_unit_cost'] ?? 0),
            ]);

            $matched = false;
            foreach ($grouped[$groupKey]['ledger'] as &$existingEntry) {
                $existingKey = implode('|', [
                    property_card_normalize_value($existingEntry['date'] ?? ''),
                    property_card_normalize_value($existingEntry['reference'] ?? ''),
                    property_card_normalize_value($existingEntry['issue_reference'] ?? ''),
                    property_card_normalize_value($existingEntry['issue_party'] ?? ''),
                    property_card_normalize_value($existingEntry['remarks'] ?? ''),
                    property_card_normalize_value($existingEntry['receipt_unit_cost'] ?? 0),
                ]);

                if ($existingKey !== $ledgerKey) {
                    continue;
                }

                $existingEntry['receipt_qty'] = (float) ($existingEntry['receipt_qty'] ?? 0) + (float) ($entry['receipt_qty'] ?? 0);
                $existingEntry['receipt_cost'] = (float) ($existingEntry['receipt_cost'] ?? 0) + (float) ($entry['receipt_cost'] ?? 0);
                $existingEntry['issue_qty'] = (float) ($existingEntry['issue_qty'] ?? 0) + (float) ($entry['issue_qty'] ?? 0);
                $matched = true;
                break;
            }
            unset($existingEntry);

            if (!$matched) {
                $grouped[$groupKey]['ledger'][] = $entry;
            }
        }
    }

    foreach ($grouped as &$card) {
        $card['property_numbers'] = array_values(array_filter((array) ($card['property_numbers'] ?? [])));
        $card['serial_numbers'] = array_values(array_filter((array) ($card['serial_numbers'] ?? [])));
        $card['property_number'] = implode(', ', $card['property_numbers']);
        $card['serial_no'] = implode(', ', $card['serial_numbers']);
        usort($card['ledger'], static function (array $left, array $right): int {
            return strcmp((string) ($left['date'] ?? ''), (string) ($right['date'] ?? ''));
        });
    }
    unset($card);

    return array_values($grouped);
}

function property_card_append_movement_rows(mysqli $db, array &$card, string $sourceType, int $assetId): void
{
    $movementRows = [];
    $sourceType = $sourceType === 'legacy' ? 'legacy' : 'system';
    $unitCost = (float) ($card['unit_cost'] ?? 0);

    if (schema_has_table($db, 'returns')
        && schema_has_column($db, 'returns', 'source_type')
        && schema_has_column($db, 'returns', 'legacy_asset_id')
        && schema_has_column($db, 'returns', 'distribution_item_detail_id')) {
        $returnColumn = $sourceType === 'legacy' ? 'rt.legacy_asset_id' : 'rt.distribution_item_detail_id';
        $stmt = $db->prepare("SELECT rt.system_reference, rt.return_date, rt.reason, rt.remarks,
                                     o.office_name, e.first_name, e.middle_name, e.last_name, e.suffix_name
                              FROM returns rt
                              LEFT JOIN offices o ON o.id = rt.office_id
                              LEFT JOIN employees e ON e.id = rt.employee_id
                              WHERE rt.source_type = ? AND {$returnColumn} = ? AND rt.status = 'posted'
                              ORDER BY rt.return_date ASC, rt.id ASC");
        if ($stmt) {
            $stmt->bind_param('si', $sourceType, $assetId);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($result && ($row = $result->fetch_assoc())) {
                $formerParty = trim(implode(' / ', array_filter([
                    $row['office_name'] ?? '',
                    employee_display_name($row),
                ])));
                $movementRows[] = [
                    'date' => $row['return_date'] ?? null,
                    'reference' => $row['system_reference'] ?? '',
                    'receipt_qty' => 1,
                    'receipt_unit_cost' => $unitCost,
                    'receipt_cost' => $unitCost,
                    'issue_qty' => 0,
                    'issue_reference' => '',
                    'issue_party' => '',
                    'remarks' => 'Returned to Supply' . ($formerParty !== '' ? ' from ' . $formerParty : '')
                        . (!empty($row['reason']) ? ': ' . trim((string) $row['reason']) : ''),
                    '_order' => 2,
                ];
            }
            $stmt->close();
        }
    }

    if (schema_has_table($db, 'asset_transfers') && schema_has_column($db, 'asset_transfers', 'source_type')) {
        $transferColumn = $sourceType === 'legacy' ? 'at.legacy_asset_id' : 'at.distribution_item_detail_id';
        $stmt = $db->prepare("SELECT at.system_reference, at.transfer_date, at.reason, at.remarks,
                                     to_o.office_name AS to_office_name, to_e.first_name AS to_first_name,
                                     to_e.middle_name AS to_middle_name, to_e.last_name AS to_last_name,
                                     to_e.suffix_name AS to_suffix_name
                              FROM asset_transfers at
                              LEFT JOIN offices to_o ON to_o.id = at.to_office_id
                              LEFT JOIN employees to_e ON to_e.id = at.to_employee_id
                              WHERE at.source_type = ? AND {$transferColumn} = ? AND at.status = 'posted'
                              ORDER BY at.transfer_date ASC, at.id ASC");
        if ($stmt) {
            $stmt->bind_param('si', $sourceType, $assetId);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($result && ($row = $result->fetch_assoc())) {
                $toParty = trim(implode(' / ', array_filter([
                    $row['to_office_name'] ?? '',
                    employee_display_name([
                        'first_name' => $row['to_first_name'] ?? '',
                        'middle_name' => $row['to_middle_name'] ?? '',
                        'last_name' => $row['to_last_name'] ?? '',
                        'suffix_name' => $row['to_suffix_name'] ?? '',
                    ]),
                ])));
                $isSupply = strtolower(trim((string) ($row['to_office_name'] ?? ''))) === 'supply and property management unit';
                $movementRows[] = [
                    'date' => $row['transfer_date'] ?? null,
                    'reference' => $row['system_reference'] ?? '',
                    'receipt_qty' => 1,
                    'receipt_unit_cost' => $unitCost,
                    'receipt_cost' => $unitCost,
                    'issue_qty' => $isSupply ? 0 : 1,
                    'issue_reference' => '',
                    'issue_party' => $toParty,
                    'remarks' => 'Transferred to ' . ($toParty !== '' ? $toParty : 'new custodian')
                        . (!empty($row['reason']) ? ': ' . trim((string) $row['reason']) : ''),
                    '_order' => 3,
                ];
            }
            $stmt->close();
        }
    }

    if (schema_has_table($db, 'disposal_requests') && schema_has_table($db, 'disposal_request_items')
        && schema_has_table($db, 'returns') && schema_has_column($db, 'returns', 'source_type')
        && schema_has_column($db, 'returns', 'legacy_asset_id')
        && schema_has_column($db, 'returns', 'distribution_item_detail_id')) {
        $returnColumn = $sourceType === 'legacy' ? 'rt.legacy_asset_id' : 'rt.distribution_item_detail_id';
        $stmt = $db->prepare("SELECT dr.request_number, dr.form_type,
                                     COALESCE(dr.approval_recorded_at, dr.decision_recorded_at, dr.created_at) AS approved_at
                              FROM disposal_request_items dri
                              INNER JOIN disposal_requests dr ON dr.id = dri.disposal_request_id AND dr.status = 'approved'
                              INNER JOIN returns rt ON rt.id = dri.return_id AND rt.source_type = ?
                              WHERE {$returnColumn} = ? AND dri.status = 'pending_disposal'
                              ORDER BY approved_at ASC, dri.id ASC");
        if ($stmt) {
            $stmt->bind_param('si', $sourceType, $assetId);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($result && ($row = $result->fetch_assoc())) {
                $movementRows[] = [
                    'date' => $row['approved_at'] ?? null,
                    'reference' => $row['request_number'] ?? '',
                    'receipt_qty' => 0,
                    'receipt_unit_cost' => 0,
                    'receipt_cost' => 0,
                    'issue_qty' => 0,
                    'issue_reference' => '',
                    'issue_party' => '',
                    'remarks' => strtoupper((string) ($row['form_type'] ?? 'disposal')) . ' approved - disposal pending',
                    '_order' => 4,
                ];
            }
            $stmt->close();
        }
    }

    if (schema_has_table($db, 'disposals') && schema_has_column($db, 'disposals', 'source_type')) {
        $disposalColumn = $sourceType === 'legacy' ? 'dp.legacy_asset_id' : 'dp.distribution_item_detail_id';
        $stmt = $db->prepare("SELECT dp.system_reference, dp.disposal_date, dp.reason, dp.remarks
                              FROM disposals dp
                              WHERE dp.source_type = ? AND {$disposalColumn} = ? AND dp.status = 'posted'
                              ORDER BY dp.disposal_date ASC, dp.id ASC");
        if ($stmt) {
            $stmt->bind_param('si', $sourceType, $assetId);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($result && ($row = $result->fetch_assoc())) {
                $movementRows[] = [
                    'date' => $row['disposal_date'] ?? null,
                    'reference' => $row['system_reference'] ?? '',
                    'receipt_qty' => 0,
                    'receipt_unit_cost' => 0,
                    'receipt_cost' => 0,
                    'issue_qty' => 1,
                    'issue_reference' => '',
                    'issue_party' => 'Disposal',
                    'remarks' => 'Disposal posted' . (!empty($row['reason']) ? ': ' . trim((string) $row['reason']) : ''),
                    '_order' => 5,
                ];
            }
            $stmt->close();
        }
    }

    if (!$movementRows) {
        return;
    }

    $card['ledger'] = array_merge((array) ($card['ledger'] ?? []), $movementRows);
    foreach ($card['ledger'] as $index => &$row) {
        if (!isset($row['_order'])) {
            $row['_order'] = $index === 0 ? 0 : 1;
        }
    }
    unset($row);
    usort($card['ledger'], static function (array $left, array $right): int {
        $dateCompare = strcmp((string) ($left['date'] ?? ''), (string) ($right['date'] ?? ''));
        return $dateCompare !== 0 ? $dateCompare : ((int) ($left['_order'] ?? 0) <=> (int) ($right['_order'] ?? 0));
    });
    foreach ($card['ledger'] as &$row) {
        unset($row['_order']);
    }
    unset($row);
}

if ($db) {
    $poRes = $db->query("SELECT id, po_number FROM purchase_orders ORDER BY po_date DESC, id DESC");
    if ($poRes) {
        $purchaseOrders = $poRes->fetch_all(MYSQLI_ASSOC);
    }

    $officeRes = $db->query("SELECT id, office_name FROM offices WHERE is_active = 1 ORDER BY office_name ASC");
    if ($officeRes) {
        $offices = $officeRes->fetch_all(MYSQLI_ASSOC);
    }

    $fundRes = $db->query("SELECT fund_code, fund_source, fund_name FROM funds ORDER BY fund_name ASC");
    if ($fundRes) {
        while ($fundRow = $fundRes->fetch_assoc()) {
            $fundNo = fund_number_from_source((string) ($fundRow['fund_code'] ?? ''), (string) ($fundRow['fund_source'] ?? ''));
            if ($fundNo !== '' && !isset($fundNumberLabels[$fundNo])) {
                $fundNumberLabels[$fundNo] = (string) ($fundRow['fund_name'] ?? '');
            }
        }
    }

    $yearRes = $db->query(
        "SELECT report_year
         FROM (
            SELECT DISTINCT YEAR(r.received_date) AS report_year
            FROM receivings r
            WHERE r.received_date IS NOT NULL
            UNION
            SELECT DISTINCT YEAR(la.acquisition_date) AS report_year
            FROM legacy_assets la
            WHERE la.acquisition_date IS NOT NULL
         ) year_pool
         WHERE report_year IS NOT NULL
         ORDER BY report_year DESC"
    );
    if ($yearRes) {
        while ($yearRow = $yearRes->fetch_assoc()) {
            $years[] = (int) ($yearRow['report_year'] ?? 0);
        }
    }

    if ($hasScopingFilter && $source !== 'legacy') {
        $sql = "SELECT
                    did.id AS card_key,
                    'system' AS source_type,
                    si.system_reference AS stock_ref,
                    rid.brand,
                    rid.model,
                    rid.serial_no,
                    poi.item_description,
                    ri.unit_cost,
                    r.received_date,
                    COALESCE(NULLIF(r.ris_no, ''), r.system_reference) AS iar_ref,
                    c.useful_life_years,
                    d.document_no AS accountability_no,
                    d.document_type,
                    d.distribution_date,
                    o.office_name,
                    CASE WHEN COALESCE(did.current_office_id, 0) > 0 THEN curr_e.first_name ELSE e.first_name END AS first_name,
                    CASE WHEN COALESCE(did.current_office_id, 0) > 0 THEN curr_e.middle_name ELSE e.middle_name END AS middle_name,
                    CASE WHEN COALESCE(did.current_office_id, 0) > 0 THEN curr_e.last_name ELSE e.last_name END AS last_name,
                    CASE WHEN COALESCE(did.current_office_id, 0) > 0 THEN curr_e.suffix_name ELSE e.suffix_name END AS suffix_name,
                    CASE WHEN COALESCE(did.current_office_id, 0) > 0 THEN curr_e.position_title ELSE e.position_title END AS position_title,
                    issue_o.office_name AS distribution_office_name,
                    issue_e.first_name AS distribution_first_name,
                    issue_e.middle_name AS distribution_middle_name,
                    issue_e.last_name AS distribution_last_name,
                    issue_e.suffix_name AS distribution_suffix_name,
                    rc.code AS rc_code,
                    did.property_number,
                    f.fund_code,
                    f.fund_source,
                    po.po_number,
                    poi.item_type,
                    c.classification_name,
                    c.classification_family,
                    ac.account_name
                FROM distribution_item_details did
                INNER JOIN distribution_items di ON di.id = did.distribution_item_id
                INNER JOIN distributions d ON d.id = di.distribution_id AND d.status = 'posted'
                INNER JOIN receiving_item_details rid ON rid.id = did.receiving_item_detail_id
                INNER JOIN stock_items si ON si.id = rid.stock_item_id
                INNER JOIN receiving_items ri ON ri.id = rid.receiving_item_id
                INNER JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
                INNER JOIN receivings r ON r.id = ri.receiving_id
                INNER JOIN purchase_orders po ON po.id = r.purchase_order_id
                LEFT JOIN funds f ON f.id = po.fund_id
                LEFT JOIN classifications c ON c.id = poi.classification_id
                LEFT JOIN account_codes ac ON ac.id = poi.account_code_id
                LEFT JOIN offices o ON o.id = COALESCE(NULLIF(did.current_office_id, 0), d.office_id)
                LEFT JOIN offices issue_o ON issue_o.id = d.office_id
                LEFT JOIN employees e ON e.id = d.employee_id
                LEFT JOIN employees issue_e ON issue_e.id = d.employee_id
                LEFT JOIN employees curr_e ON curr_e.id = did.current_employee_id
                LEFT JOIN responsibility_codes rc ON rc.id = did.current_responsibility_code_id
                WHERE poi.item_type IN ('equipment', 'semi_expendable')
                  AND (
                      did.is_distributed = 1
                      OR EXISTS (
                          SELECT 1
                          FROM returns issued_return
                          WHERE issued_return.distribution_item_detail_id = did.id
                            AND issued_return.status = 'posted'
                      )
                  )";

        $types = '';
        $params = [];
        if ($purchaseOrderId > 0) {
            $sql .= " AND po.id = ?";
            $types .= 'i';
            $params[] = $purchaseOrderId;
        }
        if ($officeId > 0) {
            $sql .= " AND COALESCE(NULLIF(did.current_office_id, 0), d.office_id) = ?";
            $types .= 'i';
            $params[] = $officeId;
        }
        if ($itemSearch !== '') {
            $sql .= " AND (did.property_number LIKE ? OR rid.serial_no LIKE ? OR poi.item_description LIKE ? OR rid.brand LIKE ? OR rid.model LIKE ?)";
            $likeSearch = '%' . $itemSearch . '%';
            $types .= 'sssss';
            array_push($params, $likeSearch, $likeSearch, $likeSearch, $likeSearch, $likeSearch);
        }
        if ($itemType !== 'all') {
            $sql .= " AND poi.item_type = ?";
            $types .= 's';
            $params[] = $itemType;
        }
        if ($year > 0) {
            $sql .= " AND YEAR(r.received_date) = ?";
            $types .= 'i';
            $params[] = $year;
        }
        if ($fundNumber !== '') {
            $sql .= " AND (LPAD(NULLIF(TRIM(f.fund_source), ''), 2, '0') = ? OR LPAD(NULLIF(TRIM(f.fund_code), ''), 2, '0') = ?)";
            $types .= 'ss';
            $params[] = $fundNumber;
            $params[] = $fundNumber;
        }
        $sql .= " ORDER BY poi.item_type ASC, po.po_number ASC, did.property_number ASC, si.id ASC";

        $stmt = $db->prepare($sql);
        if ($stmt) {
            if ($types !== '') {
                $refs = [$types];
                foreach ($params as $k => $v) {
                    $refs[] = &$params[$k];
                }
                call_user_func_array([$stmt, 'bind_param'], $refs);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                $card = [
                    'card_key' => 'system-' . (int) $row['card_key'],
                    'source_type' => 'system',
                    'po_number' => $row['po_number'] ?? '',
                    'item_type' => $row['item_type'] ?? '',
                    'classification_name' => $row['classification_name'] ?? '',
                    'classification_family' => $row['classification_family'] ?? '',
                    'fund_number' => property_card_fund_number($row['fund_code'] ?? '', $row['fund_source'] ?? ''),
                    'account_name' => $row['account_name'] ?? '',
                    'accountability_no' => $row['accountability_no'] ?? '',
                    'document_type' => strtoupper((string) ($row['document_type'] ?? '')),
                    'property_number' => $row['property_number'] ?? '',
                    'item_description' => $row['item_description'] ?? '',
                    'brand' => $row['brand'] ?? '',
                    'model' => $row['model'] ?? '',
                    'serial_no' => $row['serial_no'] ?? '',
                    'useful_life_years' => $row['useful_life_years'] ?? '',
                    'office_name' => $row['office_name'] ?? '',
                    'accountable_person' => employee_display_name($row),
                    'position_title' => $row['position_title'] ?? '',
                    'rc_code' => $row['rc_code'] ?? '',
                    'unit_cost' => (float) ($row['unit_cost'] ?? 0),
                    'ledger' => [
                        [
                            'date' => $row['received_date'] ?? null,
                            'reference' => $row['iar_ref'] ?? '',
                            'receipt_qty' => 1,
                            'receipt_unit_cost' => (float) ($row['unit_cost'] ?? 0),
                            'receipt_cost' => (float) ($row['unit_cost'] ?? 0),
                            'issue_qty' => 0,
                            'issue_reference' => '',
                            'issue_party' => '',
                            'remarks' => 'IAR Number',
                        ],
                        [
                            'date' => $row['distribution_date'] ?? null,
                            'reference' => $row['accountability_no'] ?? '',
                            'receipt_qty' => 0,
                            'receipt_unit_cost' => 0,
                            'receipt_cost' => 0,
                            'issue_qty' => 1,
                            'issue_reference' => $row['property_number'] ?? '',
                            'issue_party' => trim(implode(' / ', array_filter([
                                $row['distribution_office_name'] ?? '',
                                employee_display_name([
                                    'first_name' => $row['distribution_first_name'] ?? '',
                                    'middle_name' => $row['distribution_middle_name'] ?? '',
                                    'last_name' => $row['distribution_last_name'] ?? '',
                                    'suffix_name' => $row['distribution_suffix_name'] ?? '',
                                ]),
                            ]))),
                            'remarks' => 'Issued (' . strtoupper((string) ($row['document_type'] ?? '')) . ')',
                        ],
                    ],
                ];
                property_card_append_movement_rows($db, $card, 'system', (int) $row['card_key']);
                $cards[] = $card;
            }
            $stmt->close();
        }
    }

    if ($hasScopingFilter && $source !== 'system' && $purchaseOrderId === 0) {
        $legacySql = "SELECT
                        la.id AS card_key,
                        'legacy' AS source_type,
                        la.system_reference AS stock_ref,
                        la.brand,
                        la.model,
                        la.serial_no,
                        la.item_description,
                        la.unit_cost,
                        la.acquisition_date AS received_date,
                        la.system_reference AS iar_ref,
                        NULL AS useful_life_years,
                        la.accountability_no,
                        la.item_type AS document_type,
                        la.accountability_status,
                        o.office_name,
                        e.first_name,
                        e.middle_name,
                        e.last_name,
                        e.suffix_name,
                        e.position_title,
                        last_o.office_name AS last_office_name,
                        last_e.first_name AS last_first_name,
                        last_e.middle_name AS last_middle_name,
                        last_e.last_name AS last_last_name,
                        last_e.suffix_name AS last_suffix_name,
                        first_from_o.office_name AS first_transfer_from_office_name,
                        first_from_e.first_name AS first_transfer_from_first_name,
                        first_from_e.middle_name AS first_transfer_from_middle_name,
                        first_from_e.last_name AS first_transfer_from_last_name,
                        first_from_e.suffix_name AS first_transfer_from_suffix_name,
                        rc.code AS rc_code,
                        la.property_number,
                        f.fund_code,
                        f.fund_source,
                        '' AS po_number,
                        la.item_type,
                        c.classification_name,
                        c.classification_family,
                        ac.account_name
                    FROM legacy_assets la
                    LEFT JOIN classifications c ON c.id = la.classification_id
                    LEFT JOIN account_codes ac ON ac.id = la.account_code_id
                    LEFT JOIN funds f ON f.id = la.fund_id
                    LEFT JOIN offices o ON o.id = la.office_id
                    LEFT JOIN employees e ON e.id = la.employee_id
                    LEFT JOIN responsibility_codes rc ON rc.id = la.responsibility_code_id
                    LEFT JOIN offices last_o ON last_o.id = la.last_office_id
                    LEFT JOIN employees last_e ON last_e.id = la.last_employee_id
                    LEFT JOIN asset_transfers first_at ON first_at.id = (
                        SELECT at_first.id
                        FROM asset_transfers at_first
                        WHERE at_first.source_type = 'legacy'
                          AND at_first.legacy_asset_id = la.id
                          AND at_first.status = 'posted'
                        ORDER BY at_first.transfer_date ASC, at_first.id ASC
                        LIMIT 1
                    )
                    LEFT JOIN offices first_from_o ON first_from_o.id = first_at.from_office_id
                    LEFT JOIN employees first_from_e ON first_from_e.id = first_at.from_employee_id
                    WHERE (
                        la.is_active = 1
                        OR EXISTS (
                            SELECT 1
                            FROM disposals posted_disposal
                            WHERE posted_disposal.source_type = 'legacy'
                              AND posted_disposal.legacy_asset_id = la.id
                              AND posted_disposal.status = 'posted'
                        )
                    )";
        $legacyTypes = '';
        $legacyParams = [];
        if ($officeId > 0) {
            $legacySql .= " AND la.office_id = ?";
            $legacyTypes .= 'i';
            $legacyParams[] = $officeId;
        }
        if ($itemSearch !== '') {
            $legacySql .= " AND (la.property_number LIKE ? OR la.serial_no LIKE ? OR la.item_description LIKE ? OR la.brand LIKE ? OR la.model LIKE ?)";
            $likeSearch = '%' . $itemSearch . '%';
            $legacyTypes .= 'sssss';
            array_push($legacyParams, $likeSearch, $likeSearch, $likeSearch, $likeSearch, $likeSearch);
        }
        if ($itemType !== 'all') {
            $legacySql .= " AND la.item_type = ?";
            $legacyTypes .= 's';
            $legacyParams[] = $itemType;
        }
        if ($year > 0) {
            $legacySql .= " AND YEAR(la.acquisition_date) = ?";
            $legacyTypes .= 'i';
            $legacyParams[] = $year;
        }
        if ($fundNumber !== '') {
            $legacySql .= " AND (LPAD(NULLIF(TRIM(f.fund_source), ''), 2, '0') = ? OR LPAD(NULLIF(TRIM(f.fund_code), ''), 2, '0') = ?)";
            $legacyTypes .= 'ss';
            $legacyParams[] = $fundNumber;
            $legacyParams[] = $fundNumber;
        }
        $legacySql .= " ORDER BY la.item_type ASC, la.property_number ASC, la.id ASC";

        $legacyStmt = $db->prepare($legacySql);
        if ($legacyStmt) {
            if ($legacyTypes !== '') {
                $refs = [$legacyTypes];
                foreach ($legacyParams as $k => $v) {
                    $refs[] = &$legacyParams[$k];
                }
                call_user_func_array([$legacyStmt, 'bind_param'], $refs);
            }
            $legacyStmt->execute();
            $res = $legacyStmt->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                // Legacy system_reference is an import/beginning-balance key, not an IAR number.
                $legacyAccountabilityNo = trim((string) ($row['accountability_no'] ?? ''));
                $legacyPropertyNumber = trim((string) ($row['property_number'] ?? ''));
                $legacyCardAccountabilityNo = $legacyAccountabilityNo;
                $acquisitionTimestamp = !empty($row['received_date']) ? strtotime((string) $row['received_date']) : false;
                if ($acquisitionTimestamp !== false && preg_match('/^(PAR|SPHV|SPLV)-\d{4}-\d{2}-(\d{4})$/', $legacyAccountabilityNo, $numberParts)) {
                    $legacyCardAccountabilityNo = $numberParts[1] . '-' . date('Y-m', $acquisitionTimestamp) . '-' . $numberParts[2];
                }
                $lastAccountablePerson = employee_display_name([
                    'first_name' => $row['last_first_name'] ?? '',
                    'middle_name' => $row['last_middle_name'] ?? '',
                    'last_name' => $row['last_last_name'] ?? '',
                    'suffix_name' => $row['last_suffix_name'] ?? '',
                ]);
                $lastIssueParty = trim(implode(' / ', array_filter([
                    $row['last_office_name'] ?? '',
                    $lastAccountablePerson,
                ])));
                $firstTransferFromParty = trim(implode(' / ', array_filter([
                    $row['first_transfer_from_office_name'] ?? '',
                    employee_display_name([
                        'first_name' => $row['first_transfer_from_first_name'] ?? '',
                        'middle_name' => $row['first_transfer_from_middle_name'] ?? '',
                        'last_name' => $row['first_transfer_from_last_name'] ?? '',
                        'suffix_name' => $row['first_transfer_from_suffix_name'] ?? '',
                    ]),
                ])));
                $currentIssueParty = trim(implode(' / ', array_filter([
                    $row['office_name'] ?? '',
                    employee_display_name($row),
                ])));
                $currentOfficeName = strtolower(trim((string) ($row['office_name'] ?? '')));
                $isSupplyCustody = $currentOfficeName === 'supply and property management unit';
                $legacyIssueParty = $firstTransferFromParty !== ''
                    ? $firstTransferFromParty
                    : ($isSupplyCustody && $lastIssueParty !== '' ? $lastIssueParty : $currentIssueParty);
                $legacyLedger = [
                    [
                        'date' => $row['received_date'] ?? null,
                        'reference' => '',
                        'receipt_qty' => 1,
                        'receipt_unit_cost' => (float) ($row['unit_cost'] ?? 0),
                        'receipt_cost' => (float) ($row['unit_cost'] ?? 0),
                        'issue_qty' => 0,
                        'issue_reference' => '',
                        'issue_party' => '',
                        'remarks' => 'Beginning balance',
                    ],
                ];
                if ($legacyAccountabilityNo !== '' || $legacyPropertyNumber !== '') {
                    $legacyLedger[] = [
                        'date' => $row['received_date'] ?? null,
                        'reference' => $legacyCardAccountabilityNo !== '' ? $legacyCardAccountabilityNo : $legacyPropertyNumber,
                        'receipt_qty' => 0,
                        'receipt_unit_cost' => 0,
                        'receipt_cost' => 0,
                        'issue_qty' => $legacyIssueParty !== '' ? 1 : 0,
                        'issue_reference' => '',
                        'issue_party' => $legacyIssueParty,
                        'remarks' => $legacyAccountabilityNo !== ''
                            ? (strtoupper((string) ($row['item_type'] ?? '')) === 'EQUIPMENT' ? 'PAR No.' : 'ICS No.')
                            : 'Property Number',
                    ];
                }
                $card = [
                    'card_key' => 'legacy-' . (int) $row['card_key'],
                    'source_type' => 'legacy',
                    'po_number' => '',
                    'item_type' => $row['item_type'] ?? '',
                    'classification_name' => $row['classification_name'] ?? '',
                    'classification_family' => $row['classification_family'] ?? '',
                    'fund_number' => property_card_fund_number($row['fund_code'] ?? '', $row['fund_source'] ?? ''),
                    'account_name' => $row['account_name'] ?? '',
                    'accountability_no' => 'Beginning Balance',
                    'document_type' => 'LEGACY',
                    'property_number' => $row['property_number'] ?? '',
                    'item_description' => $row['item_description'] ?? '',
                    'brand' => $row['brand'] ?? '',
                    'model' => $row['model'] ?? '',
                    'serial_no' => $row['serial_no'] ?? '',
                    'useful_life_years' => '',
                    'office_name' => $row['office_name'] ?? '',
                    'accountable_person' => employee_display_name($row),
                    'position_title' => $row['position_title'] ?? '',
                    'rc_code' => $row['rc_code'] ?? '',
                    'unit_cost' => (float) ($row['unit_cost'] ?? 0),
                    'ledger' => $legacyLedger,
                ];
                property_card_append_movement_rows($db, $card, 'legacy', (int) $row['card_key']);
                $cards[] = $card;
            }
            $legacyStmt->close();
        }
    }

    if ($cards && $itemSearch === '') {
        $cards = property_card_merge_cards($cards);
    }
}
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Property Card Print</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?php echo h(base_url('assets/css/app.css')); ?>" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <style>
        @page { size: landscape; margin: 0.35in; }
        body { color: #000; }
        .print-wrap { max-width: 1280px; }
        .coa-card {
            position: relative;
            border: 1px solid #000;
            padding: 0;
            background: #fff;
        }
        .coa-card-page {
            page-break-after: always;
            break-after: page;
        }
        .coa-card-page:last-child {
            page-break-after: auto;
            break-after: auto;
        }
        .coa-sheet {
            position: relative;
            padding-top: 24px;
        }
        .coa-appendix {
            position: absolute;
            top: 0;
            right: 0;
            font-size: 14px;
            font-style: italic;
        }
        .coa-title {
            text-align: center;
            font-family: "Times New Roman", serif;
            font-size: 22px;
            font-weight: 700;
            text-transform: uppercase;
            margin: 12px 0 28px;
        }
        .coa-meta-line {
            display: grid;
            grid-template-columns: 1fr 250px;
            gap: 22px;
            margin-bottom: 10px;
            font-size: 14px;
            align-items: end;
        }
        .coa-line-field {
            display: flex;
            align-items: end;
            gap: 6px;
            min-width: 0;
        }
        .coa-line-label {
            font-weight: 700;
            white-space: nowrap;
        }
        .coa-line-fill {
            flex: 1;
            min-height: 20px;
            border-bottom: 1px solid #000;
            padding: 0 4px 2px;
            overflow-wrap: anywhere;
        }
        .coa-details,
        .coa-ledger {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .coa-details td,
        .coa-ledger th,
        .coa-ledger td {
            border: 1px solid #000;
            padding: 4px 6px;
            font-size: 13px;
            vertical-align: middle;
        }
        .coa-details td {
            height: 32px;
        }
        .coa-label-cell {
            font-weight: 700;
        }
        .coa-ledger thead th {
            font-weight: 700;
            text-align: center;
            line-height: 1.15;
        }
        .coa-ledger tbody td {
            height: 29px;
            vertical-align: top;
        }
        .coa-ledger .num {
            text-align: center;
        }
        .coa-ledger .amt {
            text-align: right;
            white-space: nowrap;
        }
        .coa-ledger .date {
            white-space: nowrap;
            text-align: center;
        }
        @media print {
            .no-print { display: none !important; }
            .print-wrap { max-width: none; }
            .coa-card {
                border: 0;
            }
        }
    
            <?php echo print_page_number_css(); ?></style>
</head>
<body>
<div class="container mt-3 print-wrap">
    <div class="no-print mb-3">
        <div class="card">
            <div class="card-body p-4">
                <div class="workspace-header mb-3">
                    <div class="workspace-header-copy">
                        <p class="page-kicker mb-1">Property reports</p>
                        <h4 class="page-title mb-1">Property Card Print</h4>
                        <p class="text-muted small mb-0">Search by property number, serial number, or description to find individual assets, or use the filters to load a batch.</p>
                    </div>
                    <div class="workspace-actions">
                        <a href="<?php echo base_url('modules/property/index.php'); ?>" class="btn btn-outline-secondary">Back to Property Register</a>
                        <?php if ($hasScopingFilter && $cards): ?>
                            <button type="button" class="btn btn-primary" id="printCurrentResult">Print Current Result</button>
                        <?php endif; ?>
                    </div>
                </div>

        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-6">
                <label class="form-label" for="property-card-item-search">Search for one item</label>
                <input type="search" name="item_search" id="property-card-item-search" class="form-control" value="<?php echo h($itemSearch); ?>" maxlength="120" placeholder="Property number, serial number, or description">
                <div class="form-text">Matching assets are shown as separate property cards.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label">Purchase Order</label>
                <select name="purchase_order_id" class="form-select" data-placeholder="All Purchase Orders">
                    <option value="">All Purchase Orders</option>
                    <?php foreach ($purchaseOrders as $po): ?>
                        <option value="<?php echo (int) $po['id']; ?>" <?php echo $purchaseOrderId === (int) $po['id'] ? 'selected' : ''; ?>>
                            <?php echo h($po['po_number']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Legacy assets do not have a linked PO unless they were encoded through the new transaction flow.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Office</label>
                <select name="office_id" class="form-select" data-placeholder="All Offices">
                    <option value="">All Offices</option>
                    <?php foreach ($offices as $office): ?>
                        <option value="<?php echo (int) $office['id']; ?>" <?php echo $officeId === (int) $office['id'] ? 'selected' : ''; ?>>
                            <?php echo h($office['office_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Source</label>
                <select name="source" class="form-select">
                    <option value="all" <?php echo $source === 'all' ? 'selected' : ''; ?>>All Sources</option>
                    <option value="system" <?php echo $source === 'system' ? 'selected' : ''; ?>>System Transactions</option>
                    <option value="legacy" <?php echo $source === 'legacy' ? 'selected' : ''; ?>>Beginning Balance</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Item Type</label>
                <select name="item_type" class="form-select">
                    <option value="all" <?php echo $itemType === 'all' ? 'selected' : ''; ?>>All Types</option>
                    <option value="equipment" <?php echo $itemType === 'equipment' ? 'selected' : ''; ?>>Equipment</option>
                    <option value="semi_expendable" <?php echo $itemType === 'semi_expendable' ? 'selected' : ''; ?>>Semi-Expendable</option>
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label">Fund No.</label>
                <select name="fund_number" class="form-select">
                    <option value="">All</option>
                    <?php foreach (['01', '05', '06', '07'] as $fundOption): ?>
                        <option value="<?php echo h($fundOption); ?>" <?php echo $fundNumber === $fundOption ? 'selected' : ''; ?>><?php echo h($fundOption . ' — ' . ($fundNumberLabels[$fundOption] ?? ('Fund ' . $fundOption))); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label">Year</label>
                <select name="year" class="form-select">
                    <option value="">All</option>
                    <?php foreach ($years as $yearOption): ?>
                        <option value="<?php echo (int) $yearOption; ?>" <?php echo $year === (int) $yearOption ? 'selected' : ''; ?>>
                            <?php echo h((string) $yearOption); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 d-flex gap-2">
                <button class="btn btn-primary" type="submit">Load Cards</button>
                <a href="<?php echo base_url('modules/property/property_card_print.php'); ?>" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
                <?php if ($hasScopingFilter && $cards): ?>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <span class="badge text-bg-light"><?php echo count($cards); ?> card(s) match this filter</span>
                        <button type="button" class="btn btn-sm btn-link p-0" id="selectAllCards">Select all</button>
                        <button type="button" class="btn btn-sm btn-link p-0" id="selectNoCards">Select none</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (!$hasScopingFilter): ?>
        <div class="text-center text-muted border rounded-3 bg-light-subtle py-5 px-3">
            <i class="bi bi-clipboard2-plus d-block fs-1 mb-2"></i>
            <h5 class="mb-1">Choose a report scope</h5>
            <p class="mb-0">Search by property number, serial number, or description, or choose another filter to load property cards.</p>
        </div>
    <?php elseif (!$cards): ?>
        <div class="alert alert-info">No property cards found for the current filter.</div>
    <?php endif; ?>

    <?php foreach ($cards as $card): ?>
        <?php $meta = property_card_meta($card); ?>
        <?php
            $classificationLabel = trim((string) ($card['classification_name'] ?: $card['classification_family']));
            $descriptionParts = array_filter([
                trim((string) ($card['item_description'] ?? '')),
                trim((string) ($card['brand'] ?? '')),
                trim((string) ($card['model'] ?? '')),
                trim((string) ($card['serial_no'] ?? '')),
            ]);
            $description = implode(' | ', $descriptionParts);
            if ($classificationLabel !== '') {
                $description = $classificationLabel . ' - ' . $description;
            }
            $targetRows = 16;
            $blankRows = max(0, $targetRows - count($card['ledger']));
        ?>
        <div class="coa-card coa-card-page mb-4" data-card-key="<?php echo h((string) ($card['card_key'] ?? '')); ?>">
            <div class="no-print position-absolute top-0 start-0 p-2 bg-white border rounded-end">
                <label class="form-check-label small"><input class="form-check-input property-card-select" type="checkbox" name="card_keys[]" value="<?php echo h((string) ($card['card_key'] ?? '')); ?>"> Select card</label>
            </div>
            <div class="p-3 p-lg-4 coa-sheet">
                <div class="coa-appendix"><?php echo h($meta['appendix']); ?></div>
                <div class="coa-title"><?php echo h($meta['title']); ?></div>

                <div class="coa-meta-line">
                    <div class="coa-line-field">
                        <div class="coa-line-label">Entity Name :</div>
                        <div class="coa-line-fill"><?php echo h(APP_NAME); ?></div>
                    </div>
                    <div class="coa-line-field">
                        <div class="coa-line-label">Fund Number:</div>
                        <div class="coa-line-fill"><?php echo h($card['fund_number']); ?></div>
                    </div>
                </div>

                <table class="coa-details">
                    <colgroup>
                        <col style="width:72%">
                        <col style="width:28%">
                    </colgroup>
                    <tr>
                        <td class="coa-label-cell"><?php echo h($meta['asset_label']); ?> : <span class="fw-normal"><?php echo h($card['account_name']); ?></span></td>
                        <td class="coa-label-cell" rowspan="2"><?php echo h($meta['number_label']); ?>: <span class="fw-normal"><?php echo h($card['property_number']); ?></span></td>
                    </tr>
                    <tr>
                        <td class="coa-label-cell">Description : <span class="fw-normal"><?php echo h($description); ?></span></td>
                    </tr>
                </table>

                <table class="coa-ledger">
                    <colgroup>
                        <col style="width:8.5%">
                        <col style="width:11.5%">
                        <col style="width:8.5%">
                        <col style="width:8.5%">
                        <col style="width:27%">
                        <col style="width:8.5%">
                        <col style="width:13.5%">
                        <col style="width:14%">
                    </colgroup>
                    <thead>
                        <tr>
                            <th rowspan="2">Date</th>
                            <th rowspan="2"><?php echo h($meta['reference_label']); ?></th>
                            <th rowspan="2">Receipt<br>Qty.</th>
                            <th colspan="2"><?php echo h($meta['issue_label']); ?></th>
                            <th rowspan="2">Balance<br>Qty.</th>
                            <th rowspan="2">Amount</th>
                            <th rowspan="2">Remarks</th>
                        </tr>
                        <tr>
                            <th>Qty.</th>
                            <th><?php echo h($meta['issue_party_label']); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $balQty = 0;
                        $balCost = 0.0;
                        foreach ($card['ledger'] as $row):
                            $balQty += ($row['receipt_qty'] ?? 0) - ($row['issue_qty'] ?? 0);
                            $balCost += ($row['receipt_cost'] ?? 0) - (($row['issue_qty'] ?? 0) * ($card['unit_cost'] ?? 0));
                            $remarks = (string) ($row['remarks'] ?? '');
                            if (($row['reference'] ?? '') === 'Beginning Balance') {
                                $remarks = 'Beginning Balance';
                            }
                        ?>
                        <tr>
                            <td class="date"><?php echo h(!empty($row['date']) ? date('m/d/Y', strtotime((string) $row['date'])) : ''); ?></td>
                            <td><?php echo h($row['reference'] ?? ''); ?></td>
                            <td class="num"><?php echo h((float) ($row['receipt_qty'] ?? 0) > 0 ? format_quantity($row['receipt_qty']) : ''); ?></td>
                            <td class="num"><?php echo h((float) ($row['issue_qty'] ?? 0) > 0 ? format_quantity($row['issue_qty']) : ''); ?></td>
                            <td><?php echo h($row['issue_party'] ?? ''); ?></td>
                            <td class="num"><?php echo h(format_quantity($balQty)); ?></td>
                            <td class="amt"><?php echo h(number_format($balCost, 2)); ?></td>
                            <td><?php echo h($remarks); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php for ($i = 0; $i < $blankRows; $i++): ?>
                        <tr>
                            <td>&nbsp;</td>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td></td>
                        </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.jQuery && window.jQuery.fn.select2) {
        window.jQuery('select[name="purchase_order_id"], select[name="office_id"]').each(function () {
            window.jQuery(this).select2({ width: '100%', placeholder: this.getAttribute('data-placeholder'), allowClear: true });
        });
    }

    var cards = Array.prototype.slice.call(document.querySelectorAll('.coa-card'));
    var selectAll = document.getElementById('selectAllCards');
    var selectNone = document.getElementById('selectNoCards');
    var printButton = document.getElementById('printCurrentResult');
    if (selectAll) selectAll.addEventListener('click', function () { cards.forEach(function (card) { card.querySelector('.property-card-select').checked = true; }); });
    if (selectNone) selectNone.addEventListener('click', function () { cards.forEach(function (card) { card.querySelector('.property-card-select').checked = false; }); });
    if (printButton) printButton.addEventListener('click', function () {
        var selected = cards.filter(function (card) { return card.querySelector('.property-card-select').checked; });
        cards.forEach(function (card) { card.style.display = selected.length && selected.indexOf(card) === -1 ? 'none' : ''; });
        window.print();
        window.setTimeout(function () { cards.forEach(function (card) { card.style.display = ''; }); }, 500);
    });
});
</script>
<?php if ($autoPrint && $hasScopingFilter && $cards): ?>
<script>window.addEventListener('load', function(){ window.print(); });</script>
<?php endif; ?>

<?php render_print_page_number(); ?></body>
</html>
