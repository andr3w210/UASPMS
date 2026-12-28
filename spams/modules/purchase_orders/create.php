<?php
require_once __DIR__ . '/../../app/config/init.php';
$poWorkbenchPreview = true;
$poIndexRoute = 'modules/purchase_orders/index.php';

require_role('Administrator', 'Supply Officer');

$db = db();
$page_title = 'Encode Purchase Order';
$body_class = $poWorkbenchPreview ? 'po-workbench-preview' : '';
$flash = get_flash();
$errors = [];
$fieldErrors = [];
$summaryErrors = [];
$suppliers = [];
$funds = [];
$procurementModes = [];
$accountCodes = [];
$catalogItems = [];
$classifications = [];
$unitOfMeasures = [];
$activeThreshold = property_threshold_defaults();
$poItemSupportsSemiType = false;
$catalogById = [];
$defaultRows = [
    ['item_type' => 'supply', 'semi_expendable_type' => '', 'stock_catalog_id' => '', 'account_code_id' => '', 'classification_id' => '', 'item_description' => '', 'quantity' => '1', 'unit_of_measure_id' => '', 'unit_cost' => '0.00'],
];
$form = [
    'system_reference' => '',
    'po_number' => '',
    'po_date' => date('Y-m-d'),
    'supplier_id' => '',
    'fund_id' => '',
    'supplier_address' => '',
    'mode_of_procurement_id' => '',
    'place_of_delivery' => 'University of Antique',
    'delivery_term_days' => '',
    'expected_delivery_date' => '',
    'document_total_amount' => '',
    'is_partial_entry' => 0,
    'po_entry_status' => 'full',
];
$itemRows = $defaultRows;

function add_form_error(array &$errors, array &$fieldErrors, array &$summaryErrors, ?string $field, string $message): void
{
    $errors[] = $message;

    if ($field !== null && $field !== '') {
        $fieldErrors[$field][] = $message;
        return;
    }

    $summaryErrors[] = $message;
}

if ($db) {
    // load picklists
    $supplierResult = $db->query("SELECT id, supplier_name, supplier_code, address FROM suppliers WHERE is_active = 1 ORDER BY supplier_name ASC");
    if ($supplierResult) $suppliers = $supplierResult->fetch_all(MYSQLI_ASSOC);

    $fundResult = $db->query("SELECT id, fund_code, fund_name, fund_source FROM funds WHERE is_active = 1 ORDER BY fund_code ASC, fund_name ASC");
    if ($fundResult) $funds = $fundResult->fetch_all(MYSQLI_ASSOC);

    $procurementModes = [];
    $colRes = $db->query("SHOW COLUMNS FROM mode_of_procurements LIKE 'mode_code'");
    if ($colRes && $colRes->num_rows > 0) {
        $procurementModeResult = $db->query("SELECT id, mode_code, mode_name FROM mode_of_procurements WHERE is_active = 1 ORDER BY mode_name ASC");
    } else {
        $procurementModeResult = $db->query("SELECT id, mode_name FROM mode_of_procurements WHERE is_active = 1 ORDER BY mode_name ASC");
    }
    if ($procurementModeResult) $procurementModes = $procurementModeResult->fetch_all(MYSQLI_ASSOC);

    $classificationResult = $db->query("SELECT id, classification_code, classification_name, classification_family, classification_group, account_code_id FROM classifications WHERE is_active = 1 ORDER BY COALESCE(classification_family, ''), classification_name ASC");
    if ($classificationResult) $classifications = $classificationResult->fetch_all(MYSQLI_ASSOC);

    $accountCodeResult = $db->query("SELECT id, account_code, account_name, account_group FROM account_codes WHERE is_active = 1 ORDER BY account_code ASC");
    if ($accountCodeResult) $accountCodes = $accountCodeResult->fetch_all(MYSQLI_ASSOC);

    $catalogResult = $db->query("
        SELECT sc.id, sc.stock_no, sc.item_name, sc.item_description,
               sc.item_type, sc.account_code_id, sc.classification_id,
               sc.unit_of_measure_id,
               ac.account_code, ac.account_name,
               c.classification_name,
               u.abbreviation AS uom_abbr
        FROM stock_catalog sc
        LEFT JOIN account_codes ac ON ac.id = sc.account_code_id
        LEFT JOIN classifications c ON c.id = sc.classification_id
        LEFT JOIN unit_of_measures u ON u.id = sc.unit_of_measure_id
        WHERE sc.is_active = 1
        ORDER BY sc.item_type ASC, sc.stock_no ASC
    ");
    if ($catalogResult) $catalogItems = $catalogResult->fetch_all(MYSQLI_ASSOC);
    foreach ($catalogItems as $catalogItem) {
        $catalogById[(int) $catalogItem['id']] = $catalogItem;
    }

    $uomResult = $db->query("SELECT id, uom_name, abbreviation FROM unit_of_measures WHERE is_active = 1 ORDER BY uom_name ASC");
    if ($uomResult) $unitOfMeasures = $uomResult->fetch_all(MYSQLI_ASSOC);
    $activeThreshold = get_active_threshold($db);
    $poItemSupportsSemiType = function_exists('schema_has_column')
        ? schema_has_column($db, 'purchase_order_items', 'semi_expendable_type')
        : false;
    $poSupportsDocumentTotal = function_exists('schema_has_column')
        ? schema_has_column($db, 'purchase_orders', 'document_total_amount')
        : false;
    $poSupportsEntryStatus = function_exists('schema_has_column')
        ? schema_has_column($db, 'purchase_orders', 'po_entry_status')
        : false;

    // preview system reference for new PO
    $form['system_reference'] = preview_module_code($db, 'purchase_orders');

    // load any posted rows (server-side processing remains unchanged)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        request_schema_enforce([
            'save' => [
                'po_number' => ['type' => 'string', 'max' => 100],
                'po_date' => ['type' => 'date'],
                'supplier_id' => ['type' => 'int', 'min' => 1],
                'fund_id' => ['type' => 'int', 'min' => 1],
                'supplier_address' => ['type' => 'string', 'max' => 255],
                'mode_of_procurement_id' => ['type' => 'int', 'min' => 1],
                'place_of_delivery' => ['type' => 'string', 'max' => 255],
                'delivery_term_days' => ['type' => 'int', 'min' => 0, 'max' => 2147483647],
                'expected_delivery_date' => ['type' => 'date'],
                'document_total_amount' => ['type' => 'float', 'min' => 0, 'max' => 999999999999.99],
                'po_entry_status' => ['type' => 'enum', 'enum' => ['full', 'partial', 'property_items_complete']],
                'is_partial_entry' => ['type' => 'bool'],
                'items' => [
                    'type' => 'rows',
                    'max_items' => 500,
                    'required' => true,
                    'items' => [
                        'item_type' => ['type' => 'enum', 'enum' => ['supply', 'semi_expendable', 'equipment'], 'required' => true],
                        'semi_expendable_type' => ['type' => 'enum', 'enum' => ['', 'high_value', 'low_value']],
                        'stock_catalog_id' => ['type' => 'int', 'min' => 0],
                        'account_code_id' => ['type' => 'int', 'min' => 1],
                        'classification_id' => ['type' => 'int', 'min' => 1, 'required' => true],
                        'item_description' => ['type' => 'string', 'max' => 65535],
                        'quantity' => ['type' => 'float', 'max' => 999999999999.99],
                        'unit_of_measure_id' => ['type' => 'int', 'min' => 1],
                        'unit_cost' => ['type' => 'float', 'max' => 999999999999.99],
                    ],
                ],
            ],
        ], 'action', false, 'save');
        $action = $_POST['action'] ?? 'save';
        if ($action === 'save') {
            if (!csrf_verify()) {
                $errors[] = 'Invalid CSRF token.';
            }
            $form['po_number'] = old($_POST, 'po_number');
            $form['po_date'] = old($_POST, 'po_date', date('Y-m-d'));
            $form['supplier_id'] = old($_POST, 'supplier_id');
            $form['fund_id'] = old($_POST, 'fund_id');
            $form['supplier_address'] = old($_POST, 'supplier_address');
            $form['mode_of_procurement_id'] = old($_POST, 'mode_of_procurement_id');
            $form['place_of_delivery'] = old($_POST, 'place_of_delivery', 'University of Antique');
            $form['delivery_term_days'] = old($_POST, 'delivery_term_days');
            $form['expected_delivery_date'] = old($_POST, 'expected_delivery_date');
            $form['document_total_amount'] = old($_POST, 'document_total_amount');
            $entryStatus = (string) old($_POST, 'po_entry_status', !empty($_POST['is_partial_entry']) ? 'partial' : 'full');
            if (!in_array($entryStatus, ['full', 'partial', 'property_items_complete'], true)) {
                $entryStatus = 'full';
            }
            $form['po_entry_status'] = $entryStatus;
            $form['is_partial_entry'] = $entryStatus === 'full' ? 0 : 1;

            $postedRows = $_POST['items'] ?? [];
            if ($postedRows && is_array($postedRows)) {
                $itemRows = $postedRows;
            }

                        $form['system_reference'] = preview_module_code($db, 'purchase_orders');

                        if ($form['po_date'] === '') {
                            add_form_error($errors, $fieldErrors, $summaryErrors, 'po_date', 'PO date is required.');
                        }
                        if ($form['po_date'] !== '' && !is_valid_date_string($form['po_date'])) {
                            add_form_error($errors, $fieldErrors, $summaryErrors, 'po_date', 'PO date format is invalid.');
                        }
                        if ($form['supplier_id'] === '') {
                            add_form_error($errors, $fieldErrors, $summaryErrors, 'supplier_id', 'Supplier is required.');
                        }
                        if ($form['fund_id'] === '') {
                            add_form_error($errors, $fieldErrors, $summaryErrors, 'fund_id', 'Fund is required.');
                        }
                        if ($form['supplier_address'] === '') {
                            add_form_error($errors, $fieldErrors, $summaryErrors, 'supplier_address', 'Supplier address is required.');
                        }
                        if ($form['mode_of_procurement_id'] === '') {
                            add_form_error($errors, $fieldErrors, $summaryErrors, 'mode_of_procurement_id', 'Mode of procurement is required.');
                        }
                        if ($form['place_of_delivery'] === '') {
                            add_form_error($errors, $fieldErrors, $summaryErrors, 'place_of_delivery', 'Place of delivery is required.');
                        }
                        if ($form['delivery_term_days'] !== '' &&
                                (!ctype_digit($form['delivery_term_days']) ||
                                 (int)$form['delivery_term_days'] < 0)) {
                            add_form_error($errors, $fieldErrors, $summaryErrors, 'delivery_term_days', 'Delivery term must be a non-negative whole number.');
                        }
                        if ($form['document_total_amount'] !== '' && !preg_match('/^\d+(?:\.\d{1,2})?$/', $form['document_total_amount'])) {
                            add_form_error($errors, $fieldErrors, $summaryErrors, 'document_total_amount', 'PO total amount must be a valid number with up to 2 decimal places.');
                        }

                        if ($form['supplier_id'] !== '') {
                            $supplierValid = false;
                            $supplierIdCheck = (int) $form['supplier_id'];
                            foreach ($suppliers as $supplierRow) {
                                if ((int) ($supplierRow['id'] ?? 0) === $supplierIdCheck) {
                                    $supplierValid = true;
                                    break;
                                }
                            }
                            if (!$supplierValid) {
                                add_form_error($errors, $fieldErrors, $summaryErrors, 'supplier_id', 'Selected supplier is invalid.');
                            }
                        }

                        if ($form['fund_id'] !== '') {
                            $fundValid = false;
                            $fundIdCheck = (int) $form['fund_id'];
                            foreach ($funds as $fundRow) {
                                if ((int) ($fundRow['id'] ?? 0) === $fundIdCheck) {
                                    $fundValid = true;
                                    break;
                                }
                            }
                            if (!$fundValid) {
                                add_form_error($errors, $fieldErrors, $summaryErrors, 'fund_id', 'Selected fund is invalid.');
                            }
                        }

                        if ($form['mode_of_procurement_id'] !== '') {
                            $modeValid = false;
                            $modeIdCheck = (int) $form['mode_of_procurement_id'];
                            foreach ($procurementModes as $modeRow) {
                                if ((int) ($modeRow['id'] ?? 0) === $modeIdCheck) {
                                    $modeValid = true;
                                    break;
                                }
                            }
                            if (!$modeValid) {
                                add_form_error($errors, $fieldErrors, $summaryErrors, 'mode_of_procurement_id', 'Selected mode of procurement is invalid.');
                            }
                        }

                        // Check duplicate PO number only when the hard copy provides one.
                        if ($form['po_number'] !== '') {
                            $dupStmt = $db->prepare("SELECT id FROM purchase_orders WHERE po_number = ? LIMIT 1");
                            if ($dupStmt) {
                                $dupStmt->bind_param('s', $form['po_number']);
                                $dupStmt->execute();
                                if ($dupStmt->get_result()->fetch_assoc()) {
                                    add_form_error($errors, $fieldErrors, $summaryErrors, 'po_number', 'PO number already exists.');
                                }
                                $dupStmt->close();
                            }
                        }

                        // Calculate expected delivery date
                        if ($form['po_date'] !== '') {
                            try {
                                $baseDate  = new DateTimeImmutable($form['po_date']);
                                $daysToAdd = $form['delivery_term_days'] !== ''
                                    ? (int)$form['delivery_term_days'] : 0;
                                $form['expected_delivery_date'] = $baseDate
                                    ->modify('+' . $daysToAdd . ' days')
                                    ->format('Y-m-d');
                            } catch (Exception $e) {
                                add_form_error($errors, $fieldErrors, $summaryErrors, 'po_date', 'PO date is invalid.');
                            }
                        }

                        // Validate and build item rows
                        $validatedItems = [];
                        $totalAmount    = 0.00;
                        $lineNo         = 0;

                        foreach ($postedRows as $rowIndex => $row) {
                            $description      = trim((string)($row['item_description'] ?? ''));
                            $itemType         = trim((string)($row['item_type'] ?? 'supply'));
                            $semiExpendableType = '';
                            $stockCatalogId   = trim((string)($row['stock_catalog_id'] ?? ''));
                            $accountCodeId    = trim((string)($row['account_code_id'] ?? ''));
                            $classificationId = trim((string)($row['classification_id'] ?? ''));
                            $quantity         = (float)($row['quantity'] ?? 0);
                            $unitOfMeasureId  = trim((string)($row['unit_of_measure_id'] ?? ''));
                            $unitCost         = (float)($row['unit_cost'] ?? 0);
                            $lineFieldPrefix  = 'items[' . $rowIndex . ']';

                            if ($description === '' && $quantity <= 0 && $unitCost <= 0) continue;

                            $lineNo++;

                            if ($description === '') {
                                add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[item_description]', 'Description is required on line ' . $lineNo . '.');
                            }
                            if (!in_array($itemType, ['supply','semi_expendable','equipment'], true)) {
                                add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[item_type]', 'Invalid item type on line ' . $lineNo . '.');
                            }
                            if ($itemType === 'supply') {
                                if ($stockCatalogId === '') {
                                    add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[stock_catalog_id]', 'Supply line ' . $lineNo . ' must be selected from the stock catalog.');
                                } else {
                                    $catalogRow = $catalogById[(int) $stockCatalogId] ?? null;
                                    if (!$catalogRow) {
                                        add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[stock_catalog_id]', 'Selected catalog item is invalid on line ' . $lineNo . '.');
                                    } elseif (($catalogRow['item_type'] ?? '') !== 'supply') {
                                        add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[stock_catalog_id]', 'Only supply items can be selected from the stock catalog on line ' . $lineNo . '.');
                                    } else {
                                        $description = trim((string) ($catalogRow['item_description'] ?? ''));
                                        if ($description === '') {
                                            $description = trim((string) ($catalogRow['item_name'] ?? ''));
                                        }
                                        $accountCodeId = (string) ($catalogRow['account_code_id'] ?? '');
                                        $unitOfMeasureId = (string) ($catalogRow['unit_of_measure_id'] ?? '');
                                        if ($classificationId === '') {
                                            $classificationId = (string) ($catalogRow['classification_id'] ?? '');
                                        }
                                    }
                                }
                            } else {
                                $stockCatalogId = '';
                            }
                            if ($quantity <= 0) {
                                add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[quantity]', 'Quantity must be greater than zero on line ' . $lineNo . '.');
                            }
                            if ($unitCost < 0) {
                                add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[unit_cost]', 'Unit cost cannot be negative on line ' . $lineNo . '.');
                            }
                            if ($accountCodeId === '') {
                                add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[account_code_id]', 'Account code is required on line ' . $lineNo . '.');
                            } else {
                                $selectedAccountCode = null;
                                foreach ($accountCodes as $accountCode) {
                                    if ((int) ($accountCode['id'] ?? 0) === (int) $accountCodeId) {
                                        $selectedAccountCode = $accountCode;
                                        break;
                                    }
                                }
                                if (!$selectedAccountCode) {
                                    add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[account_code_id]', 'Selected account code is invalid on line ' . $lineNo . '.');
                                } else {
                                    $expectedGroup = $itemType === 'equipment' ? 'asset' : $itemType;
                                    if (($selectedAccountCode['account_group'] ?? '') !== $expectedGroup) {
                                        add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[account_code_id]', 'Account code does not match item type on line ' . $lineNo . '.');
                                    }
                                }
                            }
                            if ($unitOfMeasureId === '') {
                                add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[unit_of_measure_id]', 'Unit is required on line ' . $lineNo . '.');
                            } else {
                                $unitValid = false;
                                foreach ($unitOfMeasures as $unitOfMeasure) {
                                    if ((int) ($unitOfMeasure['id'] ?? 0) === (int) $unitOfMeasureId) {
                                        $unitValid = true;
                                        break;
                                    }
                                }
                                if (!$unitValid) {
                                    add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[unit_of_measure_id]', 'Selected unit is invalid on line ' . $lineNo . '.');
                                }
                            }

                            if ($classificationId === '') {
                                add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[classification_id]', 'Item classification is required on line ' . $lineNo . '.');
                            } else {
                                $matchedClassification = null;
                                foreach ($classifications as $classification) {
                                    if ((int) ($classification['id'] ?? 0) === (int) $classificationId) {
                                        $matchedClassification = $classification;
                                        break;
                                    }
                                }
                                $expectedGroup = $itemType === 'equipment' ? 'asset' : $itemType;
                                if (!$matchedClassification) {
                                    add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[classification_id]', 'Selected classification is invalid on line ' . $lineNo . '.');
                                } elseif (($matchedClassification['classification_group'] ?? '') !== $expectedGroup) {
                                    add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[classification_id]', 'Classification does not match item type on line ' . $lineNo . '.');
                                } elseif ((int) ($matchedClassification['account_code_id'] ?? 0) > 0 && (int) $matchedClassification['account_code_id'] !== (int) $accountCodeId) {
                                    add_form_error($errors, $fieldErrors, $summaryErrors, $lineFieldPrefix . '[classification_id]', 'Classification does not match account code on line ' . $lineNo . '.');
                                }
                            }

                            if ($itemType === 'semi_expendable') {
                                $semiExpendableType = classify_unit_cost($unitCost, $db) === 'semi_high_value'
                                    ? 'high_value'
                                    : 'low_value';
                            }

                            $lineTotal     = round($quantity * $unitCost, 2);
                            $totalAmount  += $lineTotal;
                            $validatedItems[] = [
                                'item_type'          => $itemType,
                                'semi_expendable_type' => $semiExpendableType,
                                'stock_catalog_id'   => $stockCatalogId !== '' ? (int)$stockCatalogId : null,
                                'account_code_id'    => $accountCodeId !== '' ? (int)$accountCodeId : null,
                                'classification_id'  => $classificationId !== '' ? (int)$classificationId : null,
                                'item_description'   => $description,
                                'quantity'           => $quantity,
                                'unit_of_measure_id' => $unitOfMeasureId !== '' ? (int)$unitOfMeasureId : null,
                                'unit_cost'          => $unitCost,
                                'line_total'         => $lineTotal,
                            ];
                        }

                        if (empty($validatedItems)) {
                            add_form_error($errors, $fieldErrors, $summaryErrors, null, 'At least one PO item is required.');
                        }

                        $documentTotalAmount = null;
                        if ($form['document_total_amount'] !== '') {
                            $documentTotalAmount = round((float) $form['document_total_amount'], 2);
                            if (empty($form['is_partial_entry']) && abs($documentTotalAmount - $totalAmount) > 0.009) {
                                add_form_error($errors, $fieldErrors, $summaryErrors, 'document_total_amount', 'Encoded line total (' . number_format($totalAmount, 2) . ') does not match the hard copy PO total (' . number_format($documentTotalAmount, 2) . ').');
                            }
                        }

                        // DB INSERT â€” only runs if no errors
                        if (empty($errors)) {
                            $supplierId          = (int)$form['supplier_id'];
                            $fundId              = (int)$form['fund_id'];
                            $modeId              = (int)$form['mode_of_procurement_id'];
                            $deliveryTermDays    = $form['delivery_term_days'] !== ''
                                ? (int)$form['delivery_term_days'] : null;
                            $expectedDelivery    = $form['expected_delivery_date'] !== ''
                                ? $form['expected_delivery_date'] : null;
                            $userId              = current_user_id();
                            $systemReference     = next_module_code($db, 'purchase_orders');
                            $poNumberForSave     = $form['po_number'] !== '' ? $form['po_number'] : 'NO-PO-' . $systemReference;
                            $status              = 'encoded';
                            $poEntryStatus       = $form['po_entry_status'];
                            $isPartialEntry      = $poEntryStatus === 'full' ? 0 : 1;

                            $db->begin_transaction();
                            try {
                                if ($poSupportsDocumentTotal && $poSupportsEntryStatus) {
                                    $headerStmt = $db->prepare("\n        INSERT INTO purchase_orders\n          (system_reference, po_number, po_date, supplier_id, fund_id,\n           supplier_address, mode_of_procurement_id, place_of_delivery,\n           delivery_term_days, expected_delivery_date, status, is_partial_entry, po_entry_status,\n           purpose, remarks, total_amount, document_total_amount, created_by)\n        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL, ?, NULLIF(?, ''), ?)\n      ");
                                } elseif ($poSupportsDocumentTotal) {
                                    $headerStmt = $db->prepare("\n        INSERT INTO purchase_orders\n          (system_reference, po_number, po_date, supplier_id, fund_id,\n           supplier_address, mode_of_procurement_id, place_of_delivery,\n           delivery_term_days, expected_delivery_date, status, is_partial_entry,\n           purpose, remarks, total_amount, document_total_amount, created_by)\n        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL, ?, NULLIF(?, ''), ?)\n      ");
                                } elseif ($poSupportsEntryStatus) {
                                    $headerStmt = $db->prepare("\n        INSERT INTO purchase_orders\n          (system_reference, po_number, po_date, supplier_id, fund_id,\n           supplier_address, mode_of_procurement_id, place_of_delivery,\n           delivery_term_days, expected_delivery_date, status, is_partial_entry, po_entry_status,\n           purpose, remarks, total_amount, created_by)\n        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL, ?, ?)\n      ");
                                } else {
                                    $headerStmt = $db->prepare("\n        INSERT INTO purchase_orders\n          (system_reference, po_number, po_date, supplier_id, fund_id,\n           supplier_address, mode_of_procurement_id, place_of_delivery,\n           delivery_term_days, expected_delivery_date, status, is_partial_entry,\n           purpose, remarks, total_amount, created_by)\n        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL, ?, ?)\n      ");
                                }
                                if (!$headerStmt) throw new RuntimeException('Prepare failed: header');

                                if ($poSupportsDocumentTotal && $poSupportsEntryStatus) {
                                    $headerStmt->bind_param(
                                        'sssiisisissisdsi',
                                        $systemReference,
                                        $poNumberForSave,
                                        $form['po_date'],
                                        $supplierId,
                                        $fundId,
                                        $form['supplier_address'],
                                        $modeId,
                                        $form['place_of_delivery'],
                                        $deliveryTermDays,
                                        $expectedDelivery,
                                        $status,
                                        $isPartialEntry,
                                        $poEntryStatus,
                                        $totalAmount,
                                        $form['document_total_amount'],
                                        $userId
                                    );
                                } elseif ($poSupportsDocumentTotal) {
                                    $headerStmt->bind_param(
                                        'sssiisisissidsi',
                                        $systemReference,
                                        $poNumberForSave,
                                        $form['po_date'],
                                        $supplierId,
                                        $fundId,
                                        $form['supplier_address'],
                                        $modeId,
                                        $form['place_of_delivery'],
                                        $deliveryTermDays,
                                        $expectedDelivery,
                                        $status,
                                        $isPartialEntry,
                                        $totalAmount,
                                        $form['document_total_amount'],
                                        $userId
                                    );
                                } elseif ($poSupportsEntryStatus) {
                                    $headerStmt->bind_param(
                                        'sssiisisissisdi',
                                        $systemReference,
                                        $poNumberForSave,
                                        $form['po_date'],
                                        $supplierId,
                                        $fundId,
                                        $form['supplier_address'],
                                        $modeId,
                                        $form['place_of_delivery'],
                                        $deliveryTermDays,
                                        $expectedDelivery,
                                        $status,
                                        $isPartialEntry,
                                        $poEntryStatus,
                                        $totalAmount,
                                        $userId
                                    );
                                } else {
                                    $headerStmt->bind_param(
                                        'sssiisisissidi',
                                        $systemReference,
                                        $poNumberForSave,
                                        $form['po_date'],
                                        $supplierId,
                                        $fundId,
                                        $form['supplier_address'],
                                        $modeId,
                                        $form['place_of_delivery'],
                                        $deliveryTermDays,
                                        $expectedDelivery,
                                        $status,
                                        $isPartialEntry,
                                        $totalAmount,
                                        $userId
                                    );
                                }
                                if (!$headerStmt->execute()) {
                                    throw new RuntimeException('Unable to save the purchase order header: ' . $headerStmt->error);
                                }
                                $purchaseOrderId = (int)$headerStmt->insert_id;
                                $headerStmt->close();

                                if ($poItemSupportsSemiType) {
                                    $itemStmt = $db->prepare("\n        INSERT INTO purchase_order_items\n          (purchase_order_id, stock_catalog_id, line_no, item_type, semi_expendable_type, account_code_id,\n           classification_id, item_description, quantity,\n           unit_of_measure_id, unit_cost, line_total)\n        VALUES (?, NULLIF(?,0), ?, ?, NULLIF(?, ''), ?, ?, ?, ?, ?, ?, ?)\n      ");
                                } else {
                                    $itemStmt = $db->prepare("\n        INSERT INTO purchase_order_items\n          (purchase_order_id, stock_catalog_id, line_no, item_type, account_code_id,\n           classification_id, item_description, quantity,\n           unit_of_measure_id, unit_cost, line_total)\n        VALUES (?, NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?, ?)\n      ");
                                }
                                if (!$itemStmt) throw new RuntimeException('Prepare failed: items');

                                foreach ($validatedItems as $index => $item) {
                                    $ln = $index + 1;
                                    if ($poItemSupportsSemiType) {
                                        $itemStmt->bind_param(
                                            'iiissiisdidd',
                                            $purchaseOrderId,
                                            $item['stock_catalog_id'],
                                            $ln,
                                            $item['item_type'],
                                            $item['semi_expendable_type'],
                                            $item['account_code_id'],
                                            $item['classification_id'],
                                            $item['item_description'],
                                            $item['quantity'],
                                            $item['unit_of_measure_id'],
                                            $item['unit_cost'],
                                            $item['line_total']
                                        );
                                    } else {
                                        $itemStmt->bind_param(
                                            'iiisiisdidd',
                                            $purchaseOrderId,
                                            $item['stock_catalog_id'],
                                            $ln,
                                            $item['item_type'],
                                            $item['account_code_id'],
                                            $item['classification_id'],
                                            $item['item_description'],
                                            $item['quantity'],
                                            $item['unit_of_measure_id'],
                                            $item['unit_cost'],
                                            $item['line_total']
                                        );
                                    }
                                    if (!$itemStmt->execute()) {
                                        throw new RuntimeException('Unable to save purchase order line items: ' . $itemStmt->error);
                                    }
                                }
                                $itemStmt->close();

                                if (!write_audit_log($db, [
                                    'action' => 'insert',
                                    'table_name' => 'purchase_orders',
                                    'record_id' => $purchaseOrderId,
                                    'module_name' => 'purchase_orders',
                                    'record_type' => 'purchase_order',
                                    'action_name' => 'create_purchase_order',
                                    'new_values' => [
                                        'system_reference' => $systemReference,
                                        'po_number' => $poNumberForSave,
                                        'po_date' => $form['po_date'],
                                        'supplier_id' => $supplierId,
                                        'fund_id' => $fundId,
                                        'mode_of_procurement_id' => $modeId,
                                        'expected_delivery_date' => $expectedDelivery,
                                        'total_amount' => $totalAmount,
                                        'document_total_amount' => $documentTotalAmount,
                                        'item_count' => count($validatedItems),
                                    ],
                                    'description' => 'Created purchase order with line items.',
                                ])) {
                                    throw new RuntimeException('Unable to write the purchase order audit log.');
                                }

                                $db->commit();
                                $_SESSION['po_draft_saved_user_id'] = (int) ($_SESSION['user_id'] ?? 0);
                                set_flash('success', 'Purchase order encoded successfully.');
                                redirect($poIndexRoute);

                            } catch (Throwable $e) {
                                $db->rollback();
                                error_log('Purchase order save failed: ' . $e->getMessage());
                                $errors[] = 'Unable to save the purchase order: ' . $e->getMessage();
                            }
                        }
        }
    }
}

$suppress_standard_page_header = true;
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>

<?php if ($poWorkbenchPreview): ?>
<style>
.po-preview-encode-intro{align-items:center;background:linear-gradient(115deg,#102b50,#1b5a80);border-radius:1rem;color:#fff;display:flex;flex-wrap:wrap;gap:1rem;justify-content:space-between;padding:1.25rem 1.5rem}.po-preview-encode-intro p{color:rgba(255,255,255,.78)}.po-preview-encode-intro .po-preview-kicker{color:#a8e2e0}.po-preview-encode-steps{display:flex;flex-wrap:wrap;gap:.55rem}.po-preview-encode-steps a{align-items:center;background:#fff;border:1px solid #dfe7ef;border-radius:.75rem;color:#44566b;display:flex;gap:.5rem;padding:.65rem .9rem;text-decoration:none}.po-preview-encode-steps a:hover,.po-preview-encode-steps a:focus-visible{border-color:#9ebbd5;color:#12345b}.po-preview-encode-steps b{align-items:center;background:#e8f1f8;border-radius:50%;color:#1e5b91;display:inline-flex;height:1.65rem;justify-content:center;width:1.65rem}.po-workbench-preview .card{border-radius:.9rem;border-color:#dfe7ef}.po-workbench-preview .workspace-form-section{box-shadow:0 5px 18px rgba(20,44,72,.045)}.po-workbench-preview #poPreviewHeader,.po-workbench-preview #poPreviewItems{scroll-margin-top:6rem}
</style>
<?php endif; ?>

<section class="row g-4 page-section mx-0">
    <div class="col-12">
        <?php if ($poWorkbenchPreview): ?>
            <section class="po-preview-encode-intro mb-3"><div><span class="po-preview-kicker">Purchase Orders</span><h1 class="h3 mt-2 mb-1">Encode a Purchase Order</h1><p class="mb-0">Enter the PO header, add the ordered items, then review the total before saving.</p></div><a class="btn btn-outline-secondary" href="<?php echo h(base_url($poIndexRoute)); ?>">Back to PO queue</a></section>
            <nav class="po-preview-encode-steps mb-3" aria-label="Encoding steps"><a href="#poPreviewHeader"><b>1</b> PO details</a><a href="#poPreviewItems"><b>2</b> Items & quantities</a><a href="#poPreviewReview"><b>3</b> Review & save</a></nav>
        <?php endif; ?>
        <div class="card">
            <div class="card-body p-4">
                <div class="workspace-header mb-3">
                    <div class="workspace-header-copy">
                        <p class="page-kicker mb-1">Supply Operations</p>
                        <h5 class="page-title mb-1">Encode Purchase Order</h5>
                        <p class="text-muted mb-0">Create and complete purchase orders from a single workspace that adjusts cleanly across desktop, tablet, and phone.</p>
                    </div>
                </div>
                <?php if (!empty($summaryErrors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($summaryErrors as $e): ?><li><?php echo h($e); ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                                <form id="purchaseOrderForm" method="post" data-submit-loading="1">
                                    <input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>">
                                    <div id="purchaseOrderFormSummary" class="alert alert-danger d-none mb-3" role="alert" aria-live="polite"></div>

                                        <div class="card mb-4 workspace-form-section ua-style-border-color-var-bs-primary-border-subtle-2f5ae1d">
                                            <div class="card-body p-3">
                                                <div class="workspace-header">
                                                    <div class="ua-style-flex-1-min-width-200px-fa67ab6">
                                                        <div class="fw-semibold mb-1 ua-style-font-size-13px-9e6595f">Scan Hard Copy PO</div>
                                                        <div class="text-muted ua-style-font-size-12px-line-height-1-5-aeb07de">Optional local OCR uses Tesseract on the application server. The image is not sent to an external AI service. Review all recognized fields and line items before saving.</div>
                                                    </div>
                                                    <div class="workspace-actions ua-style-flex-shrink-0-f38a951">
                                                        <input type="file" id="poScanFile" accept="image/jpeg,image/png,image/gif,image/webp" class="form-control form-control-sm ua-style-max-width-220px-font-size-12px-e53a84f">
                                                        <button type="button" id="poScanBtn" class="btn btn-outline-primary btn-sm">Read PO</button>
                                                    </div>
                                                </div>
                                                <div id="poScanStatus" style="display:none; margin-top:10px; font-size:12px; padding:8px 12px; border-radius:6px;"></div>
                                                <div id="poScanOcrPanel" class="mt-2 d-none">
                                                    <label for="poScanOcrText" class="form-label small mb-1">Recognized text for review</label>
                                                    <textarea id="poScanOcrText" class="form-control form-control-sm font-monospace" rows="6" readonly></textarea>
                                                </div>
                                                <div class="text-muted mt-2 ua-style-font-size-11px-line-height-1-6-a714baa">Tips for best results: take the photo in good lighting, keep the PO flat with no folds, make sure all text is readable, and avoid glare or shadows.</div>
                                            </div>
                                        </div>

                                        <div class="row g-3 workspace-filter-panel po-header-panel mb-4" id="poPreviewHeader">
                        <div class="col-md-4">
                            <label for="po_number" class="form-label">Hard Copy PO Number</label>
                            <input type="text" class="form-control" id="po_number" name="po_number" value="<?php echo h(strpos((string) $form['po_number'], 'NO-PO-') === 0 ? '' : $form['po_number']); ?>" placeholder="Leave blank if none">
                            <div class="form-text">Optional. If the hard copy has no PO number, the system reference will keep the record unique.</div>
                        </div>
                        <div class="col-md-3">
                            <label for="po_date" class="form-label">PO Date</label>
                            <input type="date" class="form-control<?php echo !empty($fieldErrors['po_date']) ? ' is-invalid' : ''; ?>" id="po_date" name="po_date" value="<?php echo h($form['po_date']); ?>" required>
                            <?php echo render_field_errors($fieldErrors, 'po_date'); ?>
                        </div>
                        <div class="col-md-6">
                            <label for="supplier_id" class="form-label">Supplier</label>
                            <select class="form-select<?php echo !empty($fieldErrors['supplier_id']) ? ' is-invalid' : ''; ?>" id="supplier_id" name="supplier_id" required aria-label="Supplier (required)">
                                <option value="">Select supplier</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <option value="<?php echo (int) $supplier['id']; ?>" data-address="<?php echo h($supplier['address'] ?? ''); ?>" <?php echo $form['supplier_id'] === (string) $supplier['id'] ? 'selected' : ''; ?>><?php echo h($supplier['supplier_name'] . ' (' . $supplier['supplier_code'] . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php echo render_field_errors($fieldErrors, 'supplier_id'); ?>
                        </div>

                        <div class="col-md-6">
                            <label for="fund_id" class="form-label">Fund</label>
                            <select class="form-select<?php echo !empty($fieldErrors['fund_id']) ? ' is-invalid' : ''; ?>" id="fund_id" name="fund_id" required aria-label="Fund (required)">
                                <option value="">Select fund</option>
                                <?php foreach ($funds as $fund): ?>
                                    <option value="<?php echo (int) $fund['id']; ?>" <?php echo $form['fund_id'] === (string) $fund['id'] ? 'selected' : ''; ?>><?php echo h($fund['fund_code'] . ' - ' . $fund['fund_name'] . ($fund['fund_source'] !== null && $fund['fund_source'] !== '' ? ' - ' . $fund['fund_source'] : '')); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php echo render_field_errors($fieldErrors, 'fund_id'); ?>
                        </div>

                        <div class="col-md-6">
                            <label for="supplier_address" class="form-label">Supplier Address</label>
                            <input type="text" class="form-control<?php echo !empty($fieldErrors['supplier_address']) ? ' is-invalid' : ''; ?>" id="supplier_address" name="supplier_address" value="<?php echo h($form['supplier_address']); ?>">
                            <?php echo render_field_errors($fieldErrors, 'supplier_address'); ?>
                        </div>

                        <div class="col-md-4">
                            <label for="mode_of_procurement" class="form-label">Mode of Procurement</label>
                            <select class="form-select<?php echo !empty($fieldErrors['mode_of_procurement_id']) ? ' is-invalid' : ''; ?>" id="mode_of_procurement" name="mode_of_procurement_id">
                                <option value="">Select mode</option>
                                <?php foreach ($procurementModes as $procurementMode): ?>
                                    <option value="<?php echo (int) $procurementMode['id']; ?>" <?php echo $form['mode_of_procurement_id'] === (string) $procurementMode['id'] ? 'selected' : ''; ?>><?php echo h($procurementMode['mode_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php echo render_field_errors($fieldErrors, 'mode_of_procurement_id'); ?>
                        </div>

                        <div class="col-md-4">
                            <label for="place_of_delivery" class="form-label">Place of Delivery</label>
                            <input type="text" class="form-control<?php echo !empty($fieldErrors['place_of_delivery']) ? ' is-invalid' : ''; ?>" id="place_of_delivery" name="place_of_delivery" value="<?php echo h($form['place_of_delivery']); ?>">
                            <?php echo render_field_errors($fieldErrors, 'place_of_delivery'); ?>
                        </div>

                        <div class="col-md-2">
                            <label for="delivery_term_days" class="form-label">Delivery Term (Days)</label>
                            <input type="number" class="form-control<?php echo !empty($fieldErrors['delivery_term_days']) ? ' is-invalid' : ''; ?>" id="delivery_term_days" name="delivery_term_days" min="0" step="1" value="<?php echo h($form['delivery_term_days']); ?>">
                            <?php echo render_field_errors($fieldErrors, 'delivery_term_days'); ?>
                        </div>

                        <div class="col-md-2">
                            <label for="expected_delivery_date" class="form-label">End Date</label>
                            <input type="date" class="form-control" id="expected_delivery_date" name="expected_delivery_date" value="<?php echo h($form['expected_delivery_date']); ?>" readonly>
                        </div>

                        <div class="col-md-3">
                            <label for="document_total_amount" class="form-label">PO Hard Copy Total</label>
                            <input type="number" class="form-control<?php echo !empty($fieldErrors['document_total_amount']) ? ' is-invalid' : ''; ?>" id="document_total_amount" name="document_total_amount" min="0" step="0.01" value="<?php echo h($form['document_total_amount']); ?>" placeholder="0.00">
                            <?php echo render_field_errors($fieldErrors, 'document_total_amount'); ?>
                            <div class="form-text">Optional printed PO total for cross-checking.</div>
                        </div>
                    </div>

                    <div class="workspace-header mb-3 mt-4" id="poPreviewItems">
                        <div class="workspace-header-copy">
                            <h6 class="mb-0">PO Items</h6>
                        </div>
                        <div class="workspace-actions">
                            <button class="btn btn-success btn-sm add-line-btn" type="button" data-type="supply">+ Supply</button>
                            <button class="btn btn-primary btn-sm add-line-btn" type="button" data-type="semi_expendable">+ Semi-Expendable</button>
                            <button class="btn btn-warning btn-sm add-line-btn" type="button" data-type="equipment">+ Equipment</button>
                        </div>
                    </div>

                    <div class="row g-3 mb-4" id="poSplitPanel">
                        <div class="col-lg-4">
                            <div class="card h-100">
                                <div class="card-body p-3 d-flex flex-column ua-style-gap-10px-d13487e">
                                    <div class="workspace-actions workspace-toolbar-cluster">
                                        <div class="input-group input-group-sm ua-style-max-width-160px-f836a58">
                                            <input type="text" class="form-control form-control-sm" id="lineSearchInput" placeholder="Search lines...">
                                        </div>
                                        <div class="input-group input-group-sm ua-style-max-width-140px-68c83ff">
                                            <input type="number" class="form-control form-control-sm" id="jumpLineInput" min="1" placeholder="Line #">
                                            <button class="btn btn-outline-secondary" type="button" id="jumpLineBtn">Go</button>
                                        </div>
                                        <button class="btn btn-sm btn-outline-secondary po-filter-btn active" data-filter="all" type="button">All</button>
                                        <button class="btn btn-sm btn-outline-secondary po-filter-btn" data-filter="supply" type="button">Supply</button>
                                        <button class="btn btn-sm btn-outline-secondary po-filter-btn" data-filter="semi_expendable" type="button">Semi</button>
                                        <button class="btn btn-sm btn-outline-secondary po-filter-btn" data-filter="equipment" type="button">Equipment</button>
                                        <button class="btn btn-sm btn-outline-secondary po-filter-btn" data-filter="done" type="button">Complete</button>
                                        <button class="btn btn-sm btn-outline-secondary po-filter-btn" data-filter="empty" type="button">Incomplete</button>
                                    </div>

                                    <div id="poLineListScroll" class="ua-style-flex-1-overflow-y-auto-max-height-380px-di-3b30f20"></div>

                                    <div class="ua-style-border-top-0-5pxsolidvar-bs-border-color-p-cce72bd">
                                        <div class="d-flex justify-content-between mb-1">
                                            <span class="text-muted">Completed</span>
                                            <span id="lineCompletedCount" class="text-success fw-semibold">0 / 0</span>
                                        </div>
                                        <div class="d-flex justify-content-between">
                                            <span class="text-muted">Total so far</span>
                                            <span id="lineTotalSoFar" class="fw-semibold">0.00</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-8">
                            <div class="card h-100">
                                <div class="card-body p-3 workspace-editor-shell" id="poLineEditor">
                                    <div id="poEditorEmpty" class="text-center text-muted py-5">
                                        <div class="mb-2">No lines yet.</div>
                                        <div class="small">Use the add buttons above to create your first PO line.</div>
                                    </div>
                                    <div id="poEditorContent" style="display:none;">
                                        <div class="workspace-header mb-3">
                                            <div class="workspace-header-copy d-flex align-items-center gap-2 flex-wrap">
                                                <span class="fw-semibold" id="editorLineLabel">Line 1</span>
                                                <span class="badge" id="editorTypeBadge">Supply</span>
                                                <span class="badge text-bg-secondary" id="editorSemiTypeBadge" style="display:none;">LV</span>
                                            </div>
                                            <div class="workspace-header-meta">
                                                <span class="small text-muted" id="editorLineCounter">1 of 1</span>
                                            </div>
                                        </div>

                                        <div class="alert alert-light border py-2 px-3 mb-3 workspace-inline-help ua-style-font-size-12px-e71ae94" id="editorWorkflowHelp"></div>

                                        <?php $lineFieldErrors = array_filter($fieldErrors, function ($field) { return strpos($field, 'items[') === 0; }, ARRAY_FILTER_USE_KEY); ?>
                                        <?php if (!empty($lineFieldErrors)): ?>
                                            <div class="alert alert-danger py-2 px-3 mb-3">
                                                <div class="fw-semibold small mb-1">Line details need attention</div>
                                                <?php foreach ($lineFieldErrors as $field => $messages): ?>
                                                    <?php foreach ($messages as $message): ?>
                                                        <div class="small"><?php echo h($message); ?></div>
                                                    <?php endforeach; ?>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <div class="mb-3" id="editorCatalogSection">
                                            <label class="form-label ua-style-font-size-12px-e71ae94">
                                                Select from Stock Catalog
                                                <span class="text-muted fw-normal" id="editorCatalogMeta">required for supplies</span>
                                            </label>
                                            <select class="form-select form-select-sm" id="editorCatalogSearch" data-placeholder="Search stock no., name, or description...">
                                                <option value="">-- Type to search catalog --</option>
                                            </select>
                                            <div id="editorCatalogHint" class="small text-muted mt-1" style="display:none;">
                                                The catalog description and stock number identify this supply. Add a separate catalog item for a different variant.
                                            </div>
                                            <div class="mt-2 workspace-actions workspace-toolbar-cluster">
                                                <button type="button" class="btn btn-outline-secondary btn-sm ua-style-font-size-12px-e71ae94" id="openCatalogQuickAdd">
                                                    Add to Catalog
                                                </button>
                                                <a href="<?php echo base_url('modules/stock_catalog/index.php?mode=create'); ?>" target="_blank" rel="noopener" class="btn btn-outline-light border btn-sm" style="font-size:12px;">
                                                    Open Full Catalog Form
                                                </a>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label ua-style-font-size-11px-e48b058">Account Code <span class="text-danger">*</span></label>
                                            <select class="form-select form-select-sm ua-style-font-size-13px-9e6595f" id="editorAccountCode"></select>
                                            <input type="text" class="form-control form-control-sm bg-light" id="editorAccountCodeText" style="font-size:13px; display:none;" readonly>
                                            <div class="mt-1" id="editorAccountCodeAddBtn">
                                                <button type="button" class="btn btn-sm btn-outline-secondary ua-style-font-size-11px-e48b058" id="openAccountCodeQuickAdd">Add Account Code</button>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label ua-style-font-size-11px-e48b058">Item Classification <span class="text-danger">*</span></label>
                                            <select class="form-select form-select-sm ua-style-font-size-13px-9e6595f" id="editorClassification"></select>
                                            <input type="text" class="form-control form-control-sm bg-light" id="editorClassificationText" style="font-size:13px; display:none;" readonly>
                                            <div class="mt-2">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" id="openClassificationQuickAdd">Add Classification</button>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label ua-style-font-size-11px-e48b058" id="editorDescriptionLabel">Description <span class="text-danger">*</span></label>
                                            <textarea class="form-control form-control-sm ua-style-font-size-13px-border-left-3pxsolidvar-bs--6be8582" id="editorDescription" rows="5" placeholder="Item description from hard copy PO"></textarea>
                                            <div class="small text-muted mt-1" id="editorDescriptionHint">Paste the PO description exactly as written on the hard copy when needed.</div>
                                        </div>

                                        <div class="row g-2 mb-2">
                                            <div class="col-3">
                                                <label class="form-label ua-style-font-size-11px-e48b058">Quantity <span class="text-danger">*</span></label>
                                                <input type="number" class="form-control form-control-sm text-center ua-style-font-size-13px-9e6595f" id="editorQty" min="0.01" step="0.01" value="1">
                                            </div>
                                            <div class="col-5">
                                                <label class="form-label ua-style-font-size-11px-e48b058">Unit</label>
                                                <select class="form-select form-select-sm ua-style-font-size-13px-9e6595f" id="editorUom"></select>
                                                <input type="text" class="form-control form-control-sm bg-light" id="editorUomText" style="font-size:13px; display:none;" readonly>
                                                <div class="mt-1" id="editorUomAddBtn">
                                                    <button type="button" class="btn btn-sm btn-outline-secondary ua-style-font-size-11px-e48b058" id="openUomQuickAdd">Add Unit</button>
                                                </div>
                                            </div>
                                            <div class="col-4">
                                                <label class="form-label ua-style-font-size-11px-e48b058">Unit Cost</label>
                                                <input type="number" class="form-control form-control-sm text-end ua-style-font-size-13px-9e6595f" id="editorUnitCost" min="0" step="0.01" value="0.00">
                                            </div>
                                        </div>

                                        <div class="d-flex justify-content-end align-items-baseline gap-2 mb-3">
                                            <span class="text-muted small">Amount:</span>
                                            <span id="editorAmount" class="fw-semibold ua-style-font-size-16px-6c28d08">0.00</span>
                                        </div>

                                        <div class="ua-style-border-top-0-5pxsolidvar-bs-border-color-p-e8b7107">
                                            <div class="progress mb-2 ua-style-height-4px-2454dd3">
                                                <div class="progress-bar ua-style-width-0-transition-width-3s-936be17" id="editorProgress"></div>
                                            </div>
                                            <div class="workspace-actions workspace-toolbar-cluster align-items-center">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" id="editorPrev">Previous</button>
                                                <div class="flex-fill text-center small text-muted" id="editorProgressLabel">0 / 0 completed</div>
                                                <button type="button" class="btn btn-sm btn-outline-secondary" id="editorNext">Next</button>
                                                <button type="button" class="btn btn-sm btn-outline-danger" id="editorDeleteLine">Remove</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="poHiddenInputs"></div>

                    <div class="workspace-sticky-bar" id="poPreviewReview">
                        <div class="workspace-header">
                            <div class="workspace-header-copy">
                                <span class="text-muted small" id="footerLineCount">0 line(s)</span>
                            </div>
                            <div class="workspace-actions workspace-toolbar-cluster align-items-center">
                                <span class="small text-muted">PO total: <span id="poDocumentTotalDisplay"><?php echo h($form['document_total_amount'] !== '' ? number_format((float) $form['document_total_amount'], 2) : '—'); ?></span></span>
                                <span class="fw-semibold">Total: <span id="poGrandTotal">0.00</span></span>
                                <span class="small text-muted">Delta: <span id="poTotalDelta">—</span></span>
                                <input type="hidden" id="is_partial_entry" name="is_partial_entry" value="<?php echo !empty($form['is_partial_entry']) ? '1' : '0'; ?>">
                                <select class="form-select form-select-sm ua-style-width-auto-2f8e8ab" id="po_entry_status" name="po_entry_status" data-no-select2>
                                    <option value="full" <?php echo ($form['po_entry_status'] ?? 'full') === 'full' ? 'selected' : ''; ?>>Full PO</option>
                                    <option value="partial" <?php echo ($form['po_entry_status'] ?? '') === 'partial' ? 'selected' : ''; ?>>Partial Entry</option>
                                    <option value="property_items_complete" <?php echo ($form['po_entry_status'] ?? '') === 'property_items_complete' ? 'selected' : ''; ?>>Property Items Complete</option>
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm">Save Purchase Order</button>
                            </div>
                        </div>
                    </div>

                </form>
            </div>
        </div>
    </div>
</section>

<div class="modal fade" id="catalogQuickAddModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Supply Catalog Item</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 px-3" id="catalogQuickAddError" style="display:none; font-size:13px;"></div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="quickAddItemName" class="form-label">Item Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="quickAddItemName">
                    </div>
                    <div class="col-md-6">
                        <label for="quickAddItemType" class="form-label">Item Type <span class="text-danger">*</span></label>
                        <select class="form-select" id="quickAddItemType">
                            <option value="supply">Supply</option>
                            <option value="semi_expendable">Semi-Expendable</option>
                            <option value="equipment">Equipment</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label for="quickAddDescription" class="form-label">Description</label>
                        <textarea class="form-control" id="quickAddDescription" rows="3" maxlength="65535"></textarea>
                        <div class="form-text">Use the full canonical description for this supply variant. SPAMS assigns a new stock number when you save.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="quickAddAccountCode" class="form-label">Account Code <span class="text-danger">*</span></label>
                        <select class="form-select" id="quickAddAccountCode"></select>
                        <div class="mt-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="openAccountCodeQuickAddFromCatalog">Add Account Code</button>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label for="quickAddClassification" class="form-label">Classification</label>
                        <select class="form-select" id="quickAddClassification"></select>
                        <div class="mt-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="openClassificationQuickAddFromCatalog">Add Classification</button>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label for="quickAddUom" class="form-label">Unit of Measure</label>
                        <select class="form-select" id="quickAddUom"></select>
                        <div class="mt-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="openUomQuickAddFromCatalog">Add Unit</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveCatalogQuickAdd">Save to Catalog</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="accountCodeQuickAddModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Account Code</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 px-3" id="accountCodeQuickAddError" style="display:none; font-size:13px;"></div>
                <div class="row g-3">
                    <div class="col-12">
                        <label for="quickAccountCodeItemType" class="form-label">Item Type</label>
                        <input type="text" class="form-control" id="quickAccountCodeItemType" readonly>
                        <input type="hidden" id="quickAccountCodeGroup">
                    </div>
                    <div class="col-md-5">
                        <label for="quickAccountCode" class="form-label">Account Code <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="quickAccountCode" placeholder="e.g. 10602010-00">
                    </div>
                    <div class="col-md-7">
                        <label for="quickAccountName" class="form-label">Account Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="quickAccountName" placeholder="e.g. Office Supplies">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveAccountCodeQuickAdd">Save Account Code</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="uomQuickAddModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Unit of Measure</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 px-3" id="uomQuickAddError" style="display:none; font-size:13px;"></div>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label for="quickUomName" class="form-label">Unit Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="quickUomName" placeholder="e.g. Piece">
                    </div>
                    <div class="col-md-4">
                        <label for="quickUomAbbreviation" class="form-label">Abbreviation <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="quickUomAbbreviation" placeholder="e.g. pc">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveUomQuickAdd">Save Unit</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="classificationQuickAddModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Item Classification</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 px-3" id="classificationQuickAddError" style="display:none; font-size:13px;"></div>
                <div class="row g-3">
                    <div class="col-12">
                        <label for="quickClassificationType" class="form-label">Item Type</label>
                        <input type="text" class="form-control" id="quickClassificationType" readonly>
                    </div>
                    <div class="col-12">
                        <label for="quickClassificationName" class="form-label">Classification Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="quickClassificationName">
                    </div>
                    <div class="col-12">
                        <label for="quickClassificationAccountCode" class="form-label">Default Account Code</label>
                        <select class="form-select" id="quickClassificationAccountCode"></select>
                        <div class="form-text">Classification family will copy this account code name.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="quickClassificationUsefulLife" class="form-label">Useful Life (Years)</label>
                        <input type="number" class="form-control" id="quickClassificationUsefulLife" min="0" step="1">
                    </div>
                    <div class="col-12">
                        <label for="quickClassificationDescription" class="form-label">Description</label>
                        <textarea class="form-control" id="quickClassificationDescription" rows="3"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveClassificationQuickAdd">Save Classification</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    function formatNumber(n) { return parseFloat(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

    var accountCodes = <?php echo json_encode($accountCodes, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?> || [];
    var catalogItems = <?php echo json_encode($catalogItems, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?> || [];
    var classifications = <?php echo json_encode($classifications, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?> || [];
    var units = <?php echo json_encode($unitOfMeasures, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?> || [];
    var semiHvMin = <?php echo json_encode((float) $activeThreshold['semi_hv_min']); ?>;

    var poLinesFromPhp = <?php echo json_encode(array_values($itemRows), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?> || [];
    var poLines = [];
    var poDraftKey = 'spams.po.draft.' + <?php echo json_encode((int) ($_SESSION['user_id'] ?? 0)); ?>;
    var poDraftMaxAge = 7 * 24 * 60 * 60 * 1000;
    var poFormWasPosted = <?php echo json_encode($_SERVER['REQUEST_METHOD'] === 'POST'); ?>;
    var poDraftRestored = false;
    var poDraft = null;
    try {
        poDraft = JSON.parse(localStorage.getItem(poDraftKey) || 'null');
        if (poDraft && (!poDraft.savedAt || Date.now() - poDraft.savedAt > poDraftMaxAge)) {
            localStorage.removeItem(poDraftKey);
            poDraft = null;
        }
    } catch (error) {
        poDraft = null;
    }

    if (!poFormWasPosted && poDraft && Array.isArray(poDraft.items) && poDraft.items.length > 0) {
        if (window.confirm('An unsaved PO draft from ' + new Date(poDraft.savedAt).toLocaleString() + ' was found. Restore it?')) {
            poDraftRestored = true;
        } else {
            try { localStorage.removeItem(poDraftKey); } catch (error) {}
            poDraft = null;
        }
    }

    function savePoDraft() {
        var form = document.getElementById('purchaseOrderForm');
        if (!form || !poLines.length) return;
        var fields = ['po_number', 'po_date', 'supplier_id', 'fund_id', 'supplier_address', 'mode_of_procurement_id', 'place_of_delivery', 'delivery_term_days', 'expected_delivery_date', 'document_total_amount', 'po_entry_status'];
        var draft = { savedAt: Date.now(), fields: {}, items: poLines };
        fields.forEach(function (name) {
            var field = form.elements.namedItem(name);
            if (field) draft.fields[name] = field.value;
        });
        var hasHeaderData = ['po_number', 'supplier_id', 'fund_id', 'supplier_address', 'mode_of_procurement_id', 'delivery_term_days', 'document_total_amount'].some(function (name) {
            return String(draft.fields[name] || '').trim() !== '';
        }) || (draft.fields.place_of_delivery || '') !== 'University of Antique' || (draft.fields.po_entry_status || 'full') !== 'full';
        var hasItemData = poLines.some(function (item) {
            return item.item_type !== 'supply' || String(item.stock_catalog_id || '') !== '' || String(item.account_code_id || '') !== '' || String(item.classification_id || '') !== '' || String(item.item_description || '').trim() !== '' || String(item.unit_of_measure_id || '') !== '' || String(item.quantity || '1') !== '1' || !['0', '0.0', '0.00'].includes(String(item.unit_cost || '0.00'));
        });
        try {
            if (hasHeaderData || hasItemData) localStorage.setItem(poDraftKey, JSON.stringify(draft));
            else localStorage.removeItem(poDraftKey);
        } catch (error) {}
    }
    var activeIndex = -1;
    var currentFilter = 'all';
    var searchTerm = '';

    var el = {
        lineListScroll: document.getElementById('poLineListScroll'),
        lineSearchInput: document.getElementById('lineSearchInput'),
        editorEmpty: document.getElementById('poEditorEmpty'),
        editorContent: document.getElementById('poEditorContent'),
        editorLineLabel: document.getElementById('editorLineLabel'),
        editorTypeBadge: document.getElementById('editorTypeBadge'),
        editorSemiTypeBadge: document.getElementById('editorSemiTypeBadge'),
        editorLineCounter: document.getElementById('editorLineCounter'),
        editorWorkflowHelp: document.getElementById('editorWorkflowHelp'),
        editorCatalogSection: document.getElementById('editorCatalogSection'),
        editorCatalogMeta: document.getElementById('editorCatalogMeta'),
        editorCatalogSearch: document.getElementById('editorCatalogSearch'),
        editorCatalogHint: document.getElementById('editorCatalogHint'),
        editorAccountCode: document.getElementById('editorAccountCode'),
        editorAccountCodeText: document.getElementById('editorAccountCodeText'),
        editorClassification: document.getElementById('editorClassification'),
        editorClassificationText: document.getElementById('editorClassificationText'),
        editorDescriptionLabel: document.getElementById('editorDescriptionLabel'),
        editorDescription: document.getElementById('editorDescription'),
        editorDescriptionHint: document.getElementById('editorDescriptionHint'),
        editorQty: document.getElementById('editorQty'),
        editorUom: document.getElementById('editorUom'),
        editorUomText: document.getElementById('editorUomText'),
        editorUnitCost: document.getElementById('editorUnitCost'),
        editorAmount: document.getElementById('editorAmount'),
        editorProgress: document.getElementById('editorProgress'),
        editorProgressLabel: document.getElementById('editorProgressLabel'),
        editorPrev: document.getElementById('editorPrev'),
        editorNext: document.getElementById('editorNext'),
        
        editorDeleteLine: document.getElementById('editorDeleteLine'),
        lineCompletedCount: document.getElementById('lineCompletedCount'),
        lineTotalSoFar: document.getElementById('lineTotalSoFar'),
        footerLineCount: document.getElementById('footerLineCount'),
        poGrandTotal: document.getElementById('poGrandTotal'),
        poHiddenInputs: document.getElementById('poHiddenInputs'),
        openClassificationQuickAdd: document.getElementById('openClassificationQuickAdd'),
        openClassificationQuickAddFromCatalog: document.getElementById('openClassificationQuickAddFromCatalog'),
        classificationQuickAddModal: document.getElementById('classificationQuickAddModal'),
        classificationQuickAddError: document.getElementById('classificationQuickAddError'),
        quickClassificationType: document.getElementById('quickClassificationType'),
        quickClassificationName: document.getElementById('quickClassificationName'),
        quickClassificationAccountCode: document.getElementById('quickClassificationAccountCode'),
        quickClassificationUsefulLife: document.getElementById('quickClassificationUsefulLife'),
        quickClassificationDescription: document.getElementById('quickClassificationDescription'),
        saveClassificationQuickAdd: document.getElementById('saveClassificationQuickAdd'),
        openCatalogQuickAdd: document.getElementById('openCatalogQuickAdd'),
        catalogQuickAddModal: document.getElementById('catalogQuickAddModal'),
        catalogQuickAddError: document.getElementById('catalogQuickAddError'),
        quickAddItemName: document.getElementById('quickAddItemName'),
        quickAddDescription: document.getElementById('quickAddDescription'),
        quickAddItemType: document.getElementById('quickAddItemType'),
        quickAddAccountCode: document.getElementById('quickAddAccountCode'),
        quickAddClassification: document.getElementById('quickAddClassification'),
        quickAddUom: document.getElementById('quickAddUom'),
        saveCatalogQuickAdd: document.getElementById('saveCatalogQuickAdd'),
        openAccountCodeQuickAdd: document.getElementById('openAccountCodeQuickAdd'),
        openAccountCodeQuickAddFromCatalog: document.getElementById('openAccountCodeQuickAddFromCatalog'),
        openUomQuickAdd: document.getElementById('openUomQuickAdd'),
        openUomQuickAddFromCatalog: document.getElementById('openUomQuickAddFromCatalog'),
        accountCodeQuickAddModal: document.getElementById('accountCodeQuickAddModal'),
        accountCodeQuickAddError: document.getElementById('accountCodeQuickAddError'),
        quickAccountCodeItemType: document.getElementById('quickAccountCodeItemType'),
        quickAccountCodeGroup: document.getElementById('quickAccountCodeGroup'),
        quickAccountCode: document.getElementById('quickAccountCode'),
        quickAccountName: document.getElementById('quickAccountName'),
        saveAccountCodeQuickAdd: document.getElementById('saveAccountCodeQuickAdd'),
        uomQuickAddModal: document.getElementById('uomQuickAddModal'),
        uomQuickAddError: document.getElementById('uomQuickAddError'),
        quickUomName: document.getElementById('quickUomName'),
        quickUomAbbreviation: document.getElementById('quickUomAbbreviation'),
        saveUomQuickAdd: document.getElementById('saveUomQuickAdd'),
        editorAccountCodeAddBtn: document.getElementById('editorAccountCodeAddBtn'),
        editorUomAddBtn: document.getElementById('editorUomAddBtn')
    };
    var quickAddModal = (window.bootstrap && el.catalogQuickAddModal) ? new bootstrap.Modal(el.catalogQuickAddModal) : null;
    var classificationQuickAddModal = (window.bootstrap && el.classificationQuickAddModal) ? new bootstrap.Modal(el.classificationQuickAddModal) : null;
    var accountCodeQuickAddModal = (window.bootstrap && el.accountCodeQuickAddModal) ? new bootstrap.Modal(el.accountCodeQuickAddModal) : null;
    var uomQuickAddModal = (window.bootstrap && el.uomQuickAddModal) ? new bootstrap.Modal(el.uomQuickAddModal) : null;

    function lineIsComplete(line) {
        if (!line) return false;
        var hasCatalog = !lineUsesCatalog(line) || (line.stock_catalog_id || '') !== '';
        return hasCatalog && (String(line.classification_id || '').trim() !== '') && (line.account_code_id || '') !== '' && (String(line.item_description || '').trim() !== '') && (parseFloat(line.quantity || 0) > 0);
    }
    function typeBadgeClass(t) { if (t === 'equipment') return 'bg-warning text-dark'; if (t === 'semi_expendable') return 'bg-primary'; if (t === 'supply') return 'bg-success'; return 'bg-secondary'; }
    function typeLabel(t) { if (t === 'equipment') return 'Equipment'; if (t === 'semi_expendable') return 'Semi-Expendable'; return 'Supply'; }
    function typeShortLabel(t) { if (t === 'equipment') return 'Equip'; if (t === 'semi_expendable') return 'Semi'; return 'Supply'; }
    function lineUsesCatalog(line) { return !!line && line.item_type === 'supply'; }
    function expectedAccountGroup(itemType) { return itemType === 'equipment' ? 'asset' : itemType; }
    function getSemiType(unitCost) { return parseFloat(unitCost || 0) >= semiHvMin ? 'high_value' : 'low_value'; }
    function lineNeedsSemiType(line) { return !!line && line.item_type === 'semi_expendable'; }
    function classificationMatchesType(classification, itemType) { return !classification || !classification.classification_group || classification.classification_group === expectedAccountGroup(itemType); }
    function classificationDisplayName(classification) {
        if (!classification) return '';
        var family = String(classification.classification_family || '').trim();
        var name = String(classification.classification_name || '').trim();
        return family ? (family + ' / ' + name) : name;
    }
    function accountCodeMatchesType(accountCode, itemType) {
        if (itemType === 'supply') return true;
        return !accountCode || !accountCode.account_group || accountCode.account_group === expectedAccountGroup(itemType);
    }
    function accountCodeLabelById(id) {
        for (var i = 0; i < accountCodes.length; i++) {
            if (String(accountCodes[i].id) === String(id)) {
                return (accountCodes[i].account_code || '') + ' - ' + (accountCodes[i].account_name || '');
            }
        }
        return '';
    }
    function classificationNameById(id) {
        for (var i = 0; i < classifications.length; i++) {
            if (String(classifications[i].id) === String(id)) return classificationDisplayName(classifications[i]);
        }
        return '';
    }
    function hasClassificationMatchForType(itemType) {
        for (var i = 0; i < classifications.length; i++) {
            if (classificationMatchesType(classifications[i], itemType)) return true;
        }
        return false;
    }
    function uomLabelById(id) {
        for (var i = 0; i < units.length; i++) {
            if (String(units[i].id) === String(id)) return (units[i].uom_name || '') + ((units[i].abbreviation || '') ? ' (' + units[i].abbreviation + ')' : '');
        }
        return '';
    }
    function updateSemiTypeBadge(line) {
        if (!el.editorSemiTypeBadge) return;
        if (!lineNeedsSemiType(line)) {
            el.editorSemiTypeBadge.style.display = 'none';
            el.editorSemiTypeBadge.textContent = '';
            el.editorSemiTypeBadge.className = 'badge text-bg-secondary';
            return;
        }
        line.semi_expendable_type = getSemiType(line.unit_cost || 0);
        el.editorSemiTypeBadge.style.display = '';
        el.editorSemiTypeBadge.textContent = line.semi_expendable_type === 'high_value' ? 'HV' : 'LV';
        el.editorSemiTypeBadge.className = line.semi_expendable_type === 'high_value' ? 'badge text-bg-danger' : 'badge text-bg-info';
    }
    function upsertCatalogItem(item) {
        if (!item || !item.id) return;
        var idx = -1;
        for (var i = 0; i < catalogItems.length; i++) {
            if (String(catalogItems[i].id) === String(item.id)) {
                idx = i;
                break;
            }
        }
        if (idx >= 0) catalogItems[idx] = item;
        else catalogItems.push(item);
    }

    function syncLineMode(line) {
        if (!line) return;
        if (!lineUsesCatalog(line)) {
            line.stock_catalog_id = '';
        }
    }

    function updateEditorMode(line) {
        if (!line) return;
        var usesCatalog = lineUsesCatalog(line);

        if (el.editorWorkflowHelp) {
            if (usesCatalog) {
                el.editorWorkflowHelp.className = 'alert alert-success border py-2 px-3 mb-3';
                el.editorWorkflowHelp.innerHTML = '<strong>Supply identity:</strong> the selected catalog description and stock number stay together. Use <em>Add to Catalog</em> for a different variant; SPAMS assigns its stock number.';
            } else if (line.item_type === 'semi_expendable') {
                el.editorWorkflowHelp.className = 'alert alert-primary border py-2 px-3 mb-3';
                el.editorWorkflowHelp.innerHTML = '<strong>Manual workflow:</strong> encode this semi-expendable item directly from the hard copy PO. HV/LV will be computed from unit cost.';
            } else {
                el.editorWorkflowHelp.className = 'alert alert-warning border py-2 px-3 mb-3';
                el.editorWorkflowHelp.innerHTML = '<strong>Manual workflow:</strong> encode this equipment item directly from the hard copy PO, including the full description/specification when needed.';
            }
        }

        if (el.editorCatalogSection) {
            el.editorCatalogSection.style.display = usesCatalog ? '' : 'none';
        }
        if (el.editorCatalogMeta) {
            el.editorCatalogMeta.textContent = usesCatalog ? 'required for supplies' : 'not used for manual lines';
        }
        if (el.openCatalogQuickAdd) {
            el.openCatalogQuickAdd.style.display = usesCatalog ? '' : 'none';
        }
        if (el.openClassificationQuickAdd) {
            el.openClassificationQuickAdd.style.display = usesCatalog ? 'none' : '';
        }
        if (el.openAccountCodeQuickAdd) { el.openAccountCodeQuickAdd.style.display = usesCatalog ? 'none' : ''; }
        if (el.editorAccountCodeAddBtn) { el.editorAccountCodeAddBtn.style.display = usesCatalog ? 'none' : ''; }
        if (el.openUomQuickAdd) { el.openUomQuickAdd.style.display = usesCatalog ? 'none' : ''; }
        if (el.editorUomAddBtn) { el.editorUomAddBtn.style.display = usesCatalog ? 'none' : ''; }
        if (el.editorCatalogHint) {
            el.editorCatalogHint.style.display = usesCatalog && line.stock_catalog_id ? '' : 'none';
        }
        if (el.editorDescriptionLabel) {
            el.editorDescriptionLabel.innerHTML = usesCatalog
                ? 'Description / PO Detail <span class="text-danger">*</span>'
                : 'Detailed PO Description <span class="text-danger">*</span>';
        }
        if (el.editorDescriptionHint) {
            el.editorDescriptionHint.textContent = usesCatalog
                ? 'This exact catalog description identifies the supply. Select or add a separate catalog item for a different variant.'
                : 'Paste the hard copy PO description/specification here, even if it is long.';
        }
        if (el.editorDescription) {
            el.editorDescription.rows = usesCatalog ? 4 : 8;
            el.editorDescription.placeholder = usesCatalog
                ? 'Description from stock catalog'
                : 'Detailed description from the hard copy PO';
            el.editorDescription.readOnly = usesCatalog;
            el.editorDescription.classList.toggle('bg-light', usesCatalog);
        }
        if (el.editorAccountCode) {
            el.editorAccountCode.style.display = usesCatalog ? 'none' : '';
            if (window.jQuery) window.jQuery(el.editorAccountCode).nextAll('.select2').first().toggle(!usesCatalog);
        }
        if (el.editorAccountCodeText) {
            el.editorAccountCodeText.style.display = usesCatalog ? '' : 'none';
            el.editorAccountCodeText.value = usesCatalog ? accountCodeLabelById(line.account_code_id || '') : '';
        }
        if (el.editorClassification) {
            // A catalog item supplies the initial classification, but the PO may need a different one.
            el.editorClassification.style.display = '';
            if (window.jQuery) window.jQuery(el.editorClassification).nextAll('.select2').first().toggle(true);
        }
        if (el.editorClassificationText) {
            el.editorClassificationText.style.display = 'none';
        }
        if (el.editorUom) {
            el.editorUom.style.display = usesCatalog ? 'none' : '';
            if (window.jQuery) window.jQuery(el.editorUom).nextAll('.select2').first().toggle(!usesCatalog);
        }
        if (el.editorUomText) {
            el.editorUomText.style.display = usesCatalog ? '' : 'none';
            el.editorUomText.value = usesCatalog ? uomLabelById(line.unit_of_measure_id || '') : '';
        }
    }

    function populateCatalogSelect(selectedId) {
        var sel = el.editorCatalogSearch;
        if (!sel) return;
        sel.innerHTML = '<option value="">-- Search catalog --</option>';
        catalogItems.forEach(function(ci) {
            var line = (activeIndex >= 0 && activeIndex < poLines.length) ? poLines[activeIndex] : null;
            if (lineUsesCatalog(line) && ci.item_type !== 'supply') return;
            var opt = document.createElement('option');
            opt.value = ci.id;
            opt.setAttribute('data-item', JSON.stringify(ci));
            var description = String(ci.item_description || '').trim();
            var descriptionPreview = description.length > 120 ? description.slice(0, 117) + '...' : description;
            opt.title = description;
            opt.textContent = (ci.stock_no || 'NO-STOCK-NO') + ' - ' + ci.item_name
                + (descriptionPreview ? ' — ' + descriptionPreview : '') + ' [' + typeLabel(ci.item_type) + ']';
            if (String(ci.id) === String(selectedId)) opt.selected = true;
            sel.appendChild(opt);
        });
        if (window.jQuery && jQuery.fn.select2) {
            var $sel = window.jQuery(sel);
            if ($sel.hasClass('select2-hidden-accessible')) $sel.select2('destroy');
            $sel.select2({ placeholder: 'Search stock no., name, or description...', allowClear: true, width: '100%', dropdownParent: window.jQuery(document.body) });
        }
    }

    function rebuildAccountCodeSelect(itemType, selectedId) {
        var sel = el.editorAccountCode; if (!sel) return; sel.innerHTML = '<option value="">Select account code</option>';
        accountCodes.forEach(function(ac){ if (!accountCodeMatchesType(ac, itemType)) return; var opt = document.createElement('option'); opt.value = ac.id; opt.textContent = ac.account_code + ' - ' + ac.account_name; if (String(ac.id) === String(selectedId)) opt.selected = true; sel.appendChild(opt); });
        if (window.jQuery && jQuery.fn.select2) {
            var $sel = window.jQuery(sel);
            if ($sel.hasClass('select2-hidden-accessible')) $sel.select2('destroy');
            $sel.select2({
                placeholder: 'Select account code',
                allowClear: true,
                width: '100%',
                dropdownParent: window.jQuery(document.body)
            });
        }
    }

    function rebuildClassificationSelect(itemType, selectedId) {
        var sel = el.editorClassification;
        if (!sel) return;
        sel.innerHTML = '<option value="">Select item classification</option>';
        var useFallbackList = !hasClassificationMatchForType(itemType);
        classifications.forEach(function(cl){
            if (!useFallbackList && !classificationMatchesType(cl, itemType)) return;
            var opt = document.createElement('option');
            opt.value = cl.id;
            opt.textContent = classificationDisplayName(cl);
            opt.setAttribute('data-item-type', cl.classification_group === 'asset' ? 'equipment' : (cl.classification_group || ''));
            if (String(cl.id) === String(selectedId)) opt.selected = true;
            sel.appendChild(opt);
        });
        if (window.jQuery && jQuery.fn.select2) {
            var $sel = window.jQuery(sel);
            if ($sel.hasClass('select2-hidden-accessible')) $sel.select2('destroy');
            $sel.select2({ placeholder: 'Select item classification', allowClear: true, width: '100%', dropdownParent: window.jQuery(document.body) });
        }
    }

    function rebuildUomSelect(selectedId) {
        var sel = el.editorUom; if (!sel) return; sel.innerHTML = '<option value="">Select unit</option>';
        units.forEach(function(u){ var opt = document.createElement('option'); opt.value = u.id; opt.textContent = u.uom_name + ' (' + u.abbreviation + ')'; if (String(u.id) === String(selectedId)) opt.selected = true; sel.appendChild(opt); });
        if (window.jQuery && jQuery.fn.select2) {
            var $sel = window.jQuery(sel);
            if ($sel.hasClass('select2-hidden-accessible')) $sel.select2('destroy');
            $sel.select2({
                placeholder: 'Select unit',
                allowClear: true,
                width: '100%',
                dropdownParent: window.jQuery(document.body)
            });
        }
    }

    function escapeHtml(s) { return String(s || '').replace(/[&<>\"]/g, function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','\"':'&quot;'}[c];}); }

    function renderLineList() {
        var container = el.lineListScroll; if (!container) return; container.innerHTML = '';
        var done = 0; var total = poLines.length; var sum = 0;
        for (var i = 0; i < poLines.length; i++) {
            var ln = poLines[i];
            ln.index = i;
            syncLineMode(ln);
            ln.semi_expendable_type = lineNeedsSemiType(ln) ? getSemiType(ln.unit_cost || 0) : '';
            ln.is_complete = lineIsComplete(ln); if (ln.is_complete) done++; sum += parseFloat(ln.line_total || 0);
            if (currentFilter === 'done' && !ln.is_complete) continue; if (currentFilter === 'empty' && ln.is_complete) continue; if (currentFilter === 'supply' && ln.item_type !== 'supply') continue; if (currentFilter === 'semi_expendable' && ln.item_type !== 'semi_expendable') continue; if (currentFilter === 'equipment' && ln.item_type !== 'equipment') continue; var searchBlob = [ln.item_name || '', ln.item_description || '', ln.item_type || '', classificationNameById(ln.classification_id || ''), uomLabelById(ln.unit_of_measure_id || ''), accountCodeLabelById(ln.account_code_id || '')].join(' ').toLowerCase(); if (searchTerm && searchBlob.indexOf(searchTerm) === -1) continue;
            var dotColor = (i === activeIndex) ? '#0d6efd' : (ln.is_complete ? '#198754' : '#adb5bd');
            var badgeClass = (ln.item_type === 'equipment') ? 'text-bg-warning-subtle' : (ln.item_type === 'semi_expendable' ? 'text-bg-primary-subtle' : 'text-bg-success-subtle');
            var shortType = typeShortLabel(ln.item_type); var classificationName = classificationNameById(ln.classification_id || ''); var desc = classificationName ? (classificationName + ' - ' + (ln.item_description || '')) : (ln.item_description || 'New item'); var amt = (parseFloat(ln.line_total || 0) !== 0) ? formatNumber(ln.line_total) : '-';
            var row = document.createElement('div'); row.className = 'po-line-list-item'; row.setAttribute('data-index', i);
            row.style.cssText = 'display:flex; align-items:center; gap:6px; padding:6px 8px; border-radius:6px; cursor:pointer; font-size:12px; border:0.5px solid transparent;';
            row.innerHTML = '<span class="ua-style-width-20px-text-align-center-color-var-bs--2edecac">' + (i+1) + '</span>' +
                '<span class="ua-style-display-flex-flex-direction-column-gap-1px-fdb7eeb">' +
                '<button type="button" class="btn btn-light btn-sm po-line-move-btn ua-style-width-20px-height-16px-line-height-1-paddi-8c56dcd" data-direction="-1" title="Move line up" aria-label="Move line ' + (i + 1) + ' up" ' + (i === 0 ? 'disabled' : '') + '>&#8593;</button>' +
                '<button type="button" class="btn btn-light btn-sm po-line-move-btn ua-style-width-20px-height-16px-line-height-1-paddi-8c56dcd" data-direction="1" title="Move line down" aria-label="Move line ' + (i + 1) + ' down" ' + (i === poLines.length - 1 ? 'disabled' : '') + '>&#8595;</button>' +
                '</span>' +
                '<span class="po-line-status-dot ua-style-width-8px-height-8px-border-radius-50-flex-3dd86bb"></span>' +
                '<span class="badge ' + badgeClass + ' ua-style-font-size-9px-padding-1px5px-flex-shrink-0-112c54b">' + shortType + '</span>' +
                '<span class="ua-style-flex-1-min-width-0-overflow-hidden-margin--114149d">' +
                '<span class="ua-style-display-block-overflow-hidden-white-space--b9aae67">' + escapeHtml(desc) + '</span>' +
                '<span class="ua-style-display-block-overflow-hidden-white-space--1455573">' + (classificationName ? escapeHtml(classificationName) : 'No classification') + '</span>' +
                '</span>' +
                '<span class="ua-style-font-size-11px-color-var-bs-body-color-opa-fccb2fc">' + amt + '</span>';
            (function(index){ row.addEventListener('click', function(){ loadLineEditor(index); }); })(i);
            Array.from(row.querySelectorAll('.po-line-move-btn')).forEach(function(btn) {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var listRow = this.closest('.po-line-list-item');
                    var rowIndex = listRow ? parseInt(listRow.getAttribute('data-index'), 10) : -1;
                    moveLine(rowIndex, parseInt(this.getAttribute('data-direction'), 10) || 0);
                });
            });
            if (i === activeIndex) { row.style.background = 'var(--bs-primary-bg-subtle)'; row.style.borderColor = 'var(--bs-primary-border-subtle)'; }
            container.appendChild(row);
        }
        el.lineCompletedCount && (el.lineCompletedCount.textContent = done + ' / ' + total);
        el.lineTotalSoFar && (el.lineTotalSoFar.textContent = formatNumber(sum));
        el.footerLineCount && (el.footerLineCount.textContent = total + ' line(s)');
        el.poGrandTotal && (el.poGrandTotal.textContent = formatNumber(sum));
        savePoDraft();
    }

    function loadLineEditor(index) {
        if (poLines.length === 0) { el.editorEmpty.style.display = ''; el.editorContent.style.display = 'none'; activeIndex = -1; renderLineList(); return; }
        activeIndex = index; var line = poLines[index]; el.editorEmpty.style.display = 'none'; el.editorContent.style.display = '';
        syncLineMode(line);
        el.editorLineLabel.textContent = 'Line ' + (index + 1); el.editorTypeBadge.className = 'badge ' + typeBadgeClass(line.item_type); el.editorTypeBadge.textContent = typeLabel(line.item_type);
        updateSemiTypeBadge(line);
        el.editorLineCounter.textContent = (index + 1) + ' of ' + poLines.length;
        populateCatalogSelect(line.stock_catalog_id || '');
        updateEditorMode(line);
        rebuildAccountCodeSelect(line.item_type, line.account_code_id);
        rebuildClassificationSelect(line.item_type, line.classification_id);
        rebuildUomSelect(line.unit_of_measure_id);
        updateEditorMode(line);
        if (lineUsesCatalog(line) && !line.item_description && line.stock_catalog_id) {
            for (var ciIdx = 0; ciIdx < catalogItems.length; ciIdx++) {
                if (String(catalogItems[ciIdx].id) === String(line.stock_catalog_id)) {
                    line.item_description = catalogItems[ciIdx].item_description || catalogItems[ciIdx].item_name || '';
                    break;
                }
            }
        }
        el.editorDescription.value = line.item_description || ''; el.editorQty.value = line.quantity || '1'; el.editorUnitCost.value = line.unit_cost || '0.00'; el.editorAmount.textContent = formatNumber(line.line_total || 0);
        el.editorPrev.disabled = (index === 0); el.editorNext.disabled = (index === poLines.length - 1);
        var done = poLines.filter(lineIsComplete).length; var pct = poLines.length ? Math.round((done / poLines.length) * 100) : 0;
        el.editorProgress.style.width = pct + '%'; el.editorProgressLabel.textContent = done + ' / ' + poLines.length + ' completed';
        renderLineList();
        if (window.SPAMS && typeof window.SPAMS.initSelect2 === 'function') window.SPAMS.initSelect2(document.getElementById('poLineEditor'));
    }

    function saveCurrentLine() {
        if (activeIndex < 0 || activeIndex >= poLines.length) return;
        var ln = poLines[activeIndex];
        ln.stock_catalog_id = lineUsesCatalog(ln) && el.editorCatalogSearch ? (el.editorCatalogSearch.value || '') : '';
        ln.account_code_id = el.editorAccountCode.value || '';

        // If account code changed, clear classification if it no longer matches
        var currentClassOpt = el.editorClassification
            ? el.editorClassification.options[el.editorClassification.selectedIndex]
            : null;
        var currentClassType = currentClassOpt
            ? currentClassOpt.getAttribute('data-item-type') : '';
        if (currentClassType && currentClassType !== ln.item_type) {
            el.editorClassification.value = '';
        }
        ln.classification_id = el.editorClassification
            ? (el.editorClassification.value || '') : '';

        if (lineUsesCatalog(ln)) {
            var supplyCatalog = null;
            for (var catIdx = 0; catIdx < catalogItems.length; catIdx++) {
                if (String(catalogItems[catIdx].id) === String(ln.stock_catalog_id)) {
                    supplyCatalog = catalogItems[catIdx];
                    break;
                }
            }
            ln.item_description = supplyCatalog ? ((supplyCatalog.item_description || supplyCatalog.item_name || '').trim()) : '';
            ln.account_code_id = supplyCatalog ? String(supplyCatalog.account_code_id || '') : '';
            // Keep a classification selected in the PO editor; the catalog is only the default.
            ln.classification_id = ln.classification_id || (supplyCatalog ? String(supplyCatalog.classification_id || '') : '');
            ln.unit_of_measure_id = supplyCatalog ? String(supplyCatalog.unit_of_measure_id || '') : '';
            if (el.editorDescription) {
                el.editorDescription.value = ln.item_description;
            }
            if (el.editorAccountCodeText) el.editorAccountCodeText.value = accountCodeLabelById(ln.account_code_id || '');
            if (el.editorUomText) el.editorUomText.value = uomLabelById(ln.unit_of_measure_id || '');
        } else {
            ln.item_description = (el.editorDescription.value || '').trim();
            ln.unit_of_measure_id = el.editorUom.value || '';
        }
        ln.quantity = el.editorQty.value || '0';
        ln.unit_cost = el.editorUnitCost.value || '0';
        ln.semi_expendable_type = lineNeedsSemiType(ln) ? getSemiType(ln.unit_cost) : '';
        syncLineMode(ln);
        ln.line_total = Math.round((parseFloat(ln.quantity || 0) * parseFloat(ln.unit_cost || 0)) * 100) / 100;
        ln.is_complete = lineIsComplete(ln);
        el.editorAmount.textContent = formatNumber(ln.line_total || 0);
        updateSemiTypeBadge(ln);
        renderLineList();
        updateGrandTotal();
    }

    function updateEditorAmount() { var q = parseFloat(el.editorQty.value || 0) || 0; var c = parseFloat(el.editorUnitCost.value || 0) || 0; el.editorAmount.textContent = formatNumber(Math.round(q * c * 100) / 100); }

    function renumberPoLines() {
        poLines.forEach(function(line, index) {
            line.index = index;
        });
    }

    function moveLine(index, direction) {
        if (direction !== -1 && direction !== 1) return;
        if (index < 0 || index >= poLines.length) return;
        var targetIndex = index + direction;
        if (targetIndex < 0 || targetIndex >= poLines.length) return;

        saveCurrentLine();
        var activeLine = activeIndex >= 0 && activeIndex < poLines.length ? poLines[activeIndex] : null;
        var movedLine = poLines.splice(index, 1)[0];
        poLines.splice(targetIndex, 0, movedLine);
        renumberPoLines();
        activeIndex = activeLine ? poLines.indexOf(activeLine) : targetIndex;
        loadLineEditor(activeIndex >= 0 ? activeIndex : targetIndex);
        updateGrandTotal();
    }

    function deleteLine(idx) { if (poLines.length <= 1) { showFormSummary('At least one line is required.'); return; } poLines.splice(idx,1); poLines.forEach(function(l,i){ l.index = i; }); var nextIndex = Math.min(idx, poLines.length-1); renderLineList(); loadLineEditor(nextIndex); }

    function buildHiddenInputs() { var container = el.poHiddenInputs; if (!container) return; container.innerHTML = ''; poLines.forEach(function(ln,i){ var fields = { item_type: ln.item_type, semi_expendable_type: ln.semi_expendable_type, stock_catalog_id: ln.stock_catalog_id, account_code_id: ln.account_code_id, classification_id: ln.classification_id, item_description: ln.item_description, quantity: ln.quantity, unit_of_measure_id: ln.unit_of_measure_id, unit_cost: ln.unit_cost }; Object.keys(fields).forEach(function(k){ var inp = document.createElement('input'); inp.type='hidden'; inp.name='items['+i+']['+k+']'; inp.value = fields[k] || ''; container.appendChild(inp); }); }); }

    function addLine(itemType) {
        var validTypes = ['supply', 'semi_expendable', 'equipment'];
        if (validTypes.indexOf(itemType) === -1) itemType = 'supply';
        poLines.push({
            index:              poLines.length,
            item_type:          itemType,
            semi_expendable_type: itemType === 'semi_expendable' ? 'low_value' : '',
            stock_catalog_id:   '',
            account_code_id:    '',
            classification_id:  '',
            item_description:   '',
            quantity:           '1',
            unit_of_measure_id: '',
            unit_cost:          '0.00',
            line_total:         0,
            is_complete:        false
        });
        renderLineList();
        loadLineEditor(poLines.length - 1);
    }

    function updateGrandTotal() {
        var total = poLines.reduce(function(acc,ln){ return acc + (parseFloat(ln.line_total||0)); },0);
        el.poGrandTotal && (el.poGrandTotal.textContent = formatNumber(total));
        el.lineTotalSoFar && (el.lineTotalSoFar.textContent = formatNumber(total));

        var documentTotalInput = document.getElementById('document_total_amount');
        var documentTotalDisplay = document.getElementById('poDocumentTotalDisplay');
        var totalDelta = document.getElementById('poTotalDelta');
        var isPartialEntry = poEntryIsPartial();
        var documentTotalRaw = documentTotalInput ? String(documentTotalInput.value || '').trim() : '';
        var documentTotal = documentTotalRaw !== '' ? parseFloat(documentTotalRaw) : NaN;
        var hasDocumentTotal = documentTotalRaw !== '' && !isNaN(documentTotal);

        if (documentTotalDisplay) {
            documentTotalDisplay.textContent = hasDocumentTotal ? formatNumber(documentTotal) : '—';
        }

        if (totalDelta) {
            if (hasDocumentTotal) {
                var delta = Math.round((total - documentTotal) * 100) / 100;
                totalDelta.textContent = formatNumber(delta);
                totalDelta.className = Math.abs(delta) > 0.009
                    ? (isPartialEntry ? 'text-warning fw-semibold' : 'text-danger fw-semibold')
                    : 'text-success fw-semibold';
            } else {
                totalDelta.textContent = '—';
                totalDelta.className = 'text-muted';
            }
        }
    }

    function poEntryIsPartial() {
        var entryStatusInput = document.getElementById('po_entry_status');
        var partialEntryInput = document.getElementById('is_partial_entry');
        var entryStatus = entryStatusInput ? entryStatusInput.value : '';
        var isPartial = entryStatus !== '' ? entryStatus !== 'full' : !!(partialEntryInput && partialEntryInput.checked);
        if (partialEntryInput) {
            partialEntryInput.value = isPartial ? '1' : '0';
        }
        return isPartial;
    }

    // events
    Array.from(document.querySelectorAll('.add-line-btn')).forEach(function(b){ b.addEventListener('click', function(){ addLine(b.dataset.type || 'supply'); }); });
    el.lineSearchInput && el.lineSearchInput.addEventListener('input', function(){ searchTerm = (this.value||'').trim().toLowerCase(); renderLineList(); });
    document.getElementById('jumpLineBtn') && document.getElementById('jumpLineBtn').addEventListener('click', function(){ var raw = document.getElementById('jumpLineInput') ? document.getElementById('jumpLineInput').value : ''; var target = parseInt(raw, 10); if (!isNaN(target) && target >= 1 && target <= poLines.length) loadLineEditor(target - 1); });
    document.getElementById('jumpLineInput') && document.getElementById('jumpLineInput').addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); var target = parseInt(this.value, 10); if (!isNaN(target) && target >= 1 && target <= poLines.length) loadLineEditor(target - 1); } });
    Array.from(document.querySelectorAll('.po-filter-btn')).forEach(function(b){ b.addEventListener('click', function(){ document.querySelectorAll('.po-filter-btn').forEach(function(bb){ bb.classList.remove('active'); }); b.classList.add('active'); currentFilter = b.dataset.filter || 'all'; renderLineList(); }); });

    el.editorPrev && el.editorPrev.addEventListener('click', function(){ saveCurrentLine(); if (activeIndex>0) loadLineEditor(activeIndex-1); });
    el.editorNext && el.editorNext.addEventListener('click', function(){ saveCurrentLine(); if (activeIndex < poLines.length-1) loadLineEditor(activeIndex+1); });
    
    el.editorDeleteLine && el.editorDeleteLine.addEventListener('click', function(){ if (activeIndex>=0) deleteLine(activeIndex); });

        ['editorCatalogSearch','editorAccountCode','editorClassification','editorDescription','editorQty','editorUom','editorUnitCost'].forEach(function(id){ var node = document.getElementById(id); if (!node) return; node.addEventListener('change', saveCurrentLine); node.addEventListener('input', function(){ if (id==='editorQty' || id==='editorUnitCost') updateEditorAmount(); saveCurrentLine(); }); });

    if (window.jQuery) {
                window.jQuery(document)
                    .on('select2:select select2:clear',
                            '#editorCatalogSearch, #editorAccountCode, #editorClassification, #editorUom',
                            function() {
                                updateEditorAmount();
                                saveCurrentLine();
                            }
                    );
        }

    if (el.editorCatalogSearch) {
        el.editorCatalogSearch.addEventListener('change', function() {
            if (activeIndex < 0 || activeIndex >= poLines.length) return;
            if (!lineUsesCatalog(poLines[activeIndex])) return;
            var opt = this.options[this.selectedIndex];
            if (!opt || !opt.value) {
                if (el.editorCatalogHint) el.editorCatalogHint.style.display = 'none';
                poLines[activeIndex].stock_catalog_id = '';
                saveCurrentLine();
                return;
            }
            var ci = {};
            try {
                ci = JSON.parse(opt.getAttribute('data-item') || '{}');
            } catch (e) {
                ci = {};
            }
            if (!ci.id) return;

            if (el.editorDescription) {
                el.editorDescription.value = ci.item_description || ci.item_name || '';
            }

            poLines[activeIndex].stock_catalog_id = String(ci.id);
            poLines[activeIndex].item_type = 'supply';
            poLines[activeIndex].account_code_id = ci.account_code_id || '';
            poLines[activeIndex].classification_id = ci.classification_id || '';
            poLines[activeIndex].unit_of_measure_id = ci.unit_of_measure_id || '';

            rebuildAccountCodeSelect(poLines[activeIndex].item_type, ci.account_code_id || '');
            rebuildClassificationSelect(poLines[activeIndex].item_type, ci.classification_id || '');
            rebuildUomSelect(ci.unit_of_measure_id || '');
            updateEditorMode(poLines[activeIndex]);
            if (window.jQuery && jQuery.fn.select2) {
                window.jQuery(el.editorAccountCode).val(String(ci.account_code_id || '')).trigger('change.select2');
                window.jQuery(el.editorClassification).val(String(ci.classification_id || '')).trigger('change.select2');
                window.jQuery(el.editorUom).val(String(ci.unit_of_measure_id || '')).trigger('change.select2');
            } else {
                if (el.editorAccountCode) el.editorAccountCode.value = String(ci.account_code_id || '');
                if (el.editorClassification) el.editorClassification.value = String(ci.classification_id || '');
                if (el.editorUom) el.editorUom.value = String(ci.unit_of_measure_id || '');
            }

            if (el.editorTypeBadge) {
                el.editorTypeBadge.className = 'badge ' + typeBadgeClass(poLines[activeIndex].item_type);
                el.editorTypeBadge.textContent = typeLabel(poLines[activeIndex].item_type);
            }
            updateSemiTypeBadge(poLines[activeIndex]);
            if (el.editorCatalogHint) el.editorCatalogHint.style.display = '';
            saveCurrentLine();
        });
    }

    var form = document.getElementById('purchaseOrderForm');
    var formSummary = document.getElementById('purchaseOrderFormSummary');

    function showFormSummary(message) {
        if (!formSummary) {
            console.warn(message);
            return;
        }
        formSummary.textContent = message;
        formSummary.classList.remove('d-none');
        formSummary.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function clearFormSummary() {
        if (!formSummary) return;
        formSummary.textContent = '';
        formSummary.classList.add('d-none');
    }

    function resetFormValidationState() {
        if (!form) return;
        clearFormSummary();
        form.classList.remove('was-validated');
        form.removeAttribute('data-show-required-summary');
        Array.from(form.querySelectorAll('.is-invalid, .is-valid')).forEach(function (field) {
            field.classList.remove('is-invalid', 'is-valid');
        });
    }

    function setFieldValidationState(input, message) {
        if (!input) return;
        var feedback = input.parentNode ? input.parentNode.querySelector('.invalid-feedback') : null;
        if (feedback) {
            feedback.textContent = message || '';
            feedback.classList.toggle('d-block', !!message);
        }
        if (message) {
            input.classList.add('is-invalid');
            input.classList.remove('is-valid');
        } else {
            input.classList.remove('is-invalid');
            if ((input.value || '').toString().trim() !== '') {
                input.classList.add('is-valid');
            }
        }
    }

    function validateHeaderField(input) {
        if (!input) return true;
        var value = (input.value || '').toString().trim();
        var name = input.name || input.id || '';
        var message = '';

        if (name === 'po_date' || input.id === 'po_date') {
            if (value === '') {
                message = 'PO date is required.';
            } else if (!/\d{4}-\d{2}-\d{2}/.test(value)) {
                message = 'PO date format is invalid.';
            }
        }

        if (name === 'supplier_id' || input.id === 'supplier_id') {
            if (value === '') {
                message = 'Supplier is required.';
            }
        }

        if (name === 'fund_id' || input.id === 'fund_id') {
            if (value === '') {
                message = 'Fund is required.';
            }
        }

        if (name === 'supplier_address' || input.id === 'supplier_address') {
            if (value === '') {
                message = 'Supplier address is required.';
            }
        }

        if (name === 'mode_of_procurement_id' || input.id === 'mode_of_procurement') {
            if (value === '') {
                message = 'Mode of procurement is required.';
            }
        }

        if (name === 'place_of_delivery' || input.id === 'place_of_delivery') {
            if (value === '') {
                message = 'Place of delivery is required.';
            }
        }

        if (name === 'delivery_term_days' || input.id === 'delivery_term_days') {
            if (value !== '' && (!/^\d+$/.test(value) || parseInt(value, 10) < 0)) {
                message = 'Delivery term must be a non-negative whole number.';
            }
        }

        if (name === 'document_total_amount' || input.id === 'document_total_amount') {
            if (value !== '' && !/^\d+(?:\.\d{1,2})?$/.test(value)) {
                message = 'PO total amount must be a valid number with up to 2 decimal places.';
            }
        }

        setFieldValidationState(input, message);
        return !message;
    }

    function validateHeaderFields() {
        var fields = [
            document.getElementById('po_date'),
            document.getElementById('supplier_id'),
            document.getElementById('fund_id'),
            document.getElementById('supplier_address'),
            document.getElementById('mode_of_procurement'),
            document.getElementById('place_of_delivery'),
            document.getElementById('delivery_term_days'),
            document.getElementById('document_total_amount')
        ];
        var isValid = true;
        fields.forEach(function (field) {
            if (!validateHeaderField(field)) {
                isValid = false;
            }
        });
        return isValid;
    }

    resetFormValidationState();
    window.addEventListener('pageshow', function () {
        resetFormValidationState();
    });

    var headerFields = [
        document.getElementById('po_date'),
        document.getElementById('supplier_id'),
        document.getElementById('fund_id'),
        document.getElementById('supplier_address'),
        document.getElementById('mode_of_procurement'),
        document.getElementById('place_of_delivery'),
        document.getElementById('delivery_term_days'),
        document.getElementById('document_total_amount')
    ];
    headerFields.forEach(function (field) {
        if (!field) return;
        field.addEventListener('blur', function () {
            validateHeaderField(this);
        });
        field.addEventListener('input', function () {
            if (this.value && this.value.toString().trim() !== '') {
                validateHeaderField(this);
            } else {
                setFieldValidationState(this, '');
            }
        });
        field.addEventListener('change', function () {
            validateHeaderField(this);
            savePoDraft();
        });
        field.addEventListener('input', savePoDraft);
    });
    var poNumberInput = document.getElementById('po_number');
    if (poNumberInput) {
        poNumberInput.addEventListener('input', savePoDraft);
        poNumberInput.addEventListener('change', savePoDraft);
    }

    if (form) {
        form.addEventListener('submit', function(e) {
            saveCurrentLine();
            buildHiddenInputs();
            clearFormSummary();

            // Check if there are any lines at all
            if (poLines.length === 0) {
                e.preventDefault();
                showFormSummary('Please add at least one PO line before saving.');
                return;
            }

            // Warn if lines have no description â€” but do not block
            // (PHP validation will catch missing required fields)
            var emptyLines = poLines.filter(function(ln) {
                return !ln.item_description || ln.item_description.trim() === '';
            });
            if (emptyLines.length > 0) {
                e.preventDefault();
                showFormSummary('Line ' + (emptyLines[0].index + 1) + ' has no description. Please fill in all lines before saving.');
                loadLineEditor(emptyLines[0].index);
                return;
            }

            var missingCatalogLine = poLines.find(function(ln) {
                return lineUsesCatalog(ln) && (!ln.stock_catalog_id || String(ln.stock_catalog_id).trim() === '');
            });
            if (missingCatalogLine) {
                e.preventDefault();
                showFormSummary('Supply line ' + (missingCatalogLine.index + 1) + ' must be selected from the stock catalog before saving.');
                loadLineEditor(missingCatalogLine.index);
                return;
            }

            var documentTotalInput = document.getElementById('document_total_amount');
            var isPartialEntry = poEntryIsPartial();
            var documentTotalRaw = documentTotalInput ? String(documentTotalInput.value || '').trim() : '';
            if (documentTotalRaw !== '') {
                var documentTotal = parseFloat(documentTotalRaw);
                var lineTotal = poLines.reduce(function(acc, ln) { return acc + (parseFloat(ln.line_total || 0) || 0); }, 0);
                if (isNaN(documentTotal)) {
                    e.preventDefault();
                    showFormSummary('PO hard copy total must be a valid amount.');
                    documentTotalInput && documentTotalInput.focus();
                    return;
                }
                if (!isPartialEntry && Math.abs(lineTotal - documentTotal) > 0.009) {
                    e.preventDefault();
                    showFormSummary('Encoded line total (' + formatNumber(lineTotal) + ') does not match the hard copy PO total (' + formatNumber(documentTotal) + ').');
                    documentTotalInput && documentTotalInput.focus();
                    return;
                }
            }

            // Allow submit â€” PHP handles all other validation
        });
    }

    var documentTotalInput = document.getElementById('document_total_amount');
    if (documentTotalInput) {
        documentTotalInput.addEventListener('input', updateGrandTotal);
    }
    var partialEntryInput = document.getElementById('is_partial_entry');
    var entryStatusInput = document.getElementById('po_entry_status');
    if (partialEntryInput) {
        partialEntryInput.addEventListener('change', updateGrandTotal);
    }
    if (entryStatusInput) {
        entryStatusInput.addEventListener('change', function() {
            poEntryIsPartial();
            updateGrandTotal();
            savePoDraft();
        });
    }

    // init state
    if (poDraftRestored) {
        Object.keys(poDraft.fields || {}).forEach(function (name) {
            var field = form && form.elements.namedItem(name);
            if (field) field.value = String(poDraft.fields[name] == null ? '' : poDraft.fields[name]);
        });
        var allowedTypes = ['supply', 'semi_expendable', 'equipment'];
        poLines = poDraft.items.slice(0, 500).map(function (item, index) {
            var type = allowedTypes.indexOf(item.item_type) !== -1 ? item.item_type : 'supply';
            var quantity = String(item.quantity == null ? '1' : item.quantity);
            var unitCost = String(item.unit_cost == null ? '0.00' : item.unit_cost);
            return {
                index: index,
                item_type: type,
                semi_expendable_type: type === 'semi_expendable' ? (item.semi_expendable_type === 'high_value' ? 'high_value' : 'low_value') : '',
                stock_catalog_id: String(item.stock_catalog_id || ''),
                account_code_id: String(item.account_code_id || ''),
                classification_id: String(item.classification_id || ''),
                item_description: String(item.item_description || '').slice(0, 65535),
                quantity: quantity,
                unit_of_measure_id: String(item.unit_of_measure_id || ''),
                unit_cost: unitCost,
                line_total: Math.round((parseFloat(quantity || 0) * parseFloat(unitCost || 0)) * 100) / 100,
                is_complete: false
            };
        });
        poEntryIsPartial();
    }

    if (poLines.length > 0) {
        renderLineList(); loadLineEditor(0);
    } else if (typeof poLinesFromPhp !== 'undefined' && poLinesFromPhp.length > 0) {
        poLines = poLinesFromPhp.slice();
        renderLineList(); loadLineEditor(0);
    } else if (poLines.length === 0) {
        addLine('supply');
    }

    // Initialize Select2 on static editor selects
    if (window.SPAMS && window.SPAMS.initSelect2) {
        window.SPAMS.initSelect2(document.getElementById('poLineEditor'));
    }
    if (poLines.length > 0 && activeIndex >= 0 && activeIndex < poLines.length) {
        updateEditorMode(poLines[activeIndex]);
        setTimeout(function() {
            if (poLines.length > 0 && activeIndex >= 0 && activeIndex < poLines.length) {
                updateEditorMode(poLines[activeIndex]);
            }
        }, 50);
    }
    updateGrandTotal();

    function rebuildQuickAddAccountCodes(itemType, selectedId) {
        if (!el.quickAddAccountCode) return;
        el.quickAddAccountCode.innerHTML = '<option value="">Select account code</option>';
        accountCodes.forEach(function(ac) {
            if (!accountCodeMatchesType(ac, itemType)) return;
            var opt = document.createElement('option');
            opt.value = ac.id;
            opt.textContent = ac.account_code + ' - ' + ac.account_name;
            if (String(ac.id) === String(selectedId)) opt.selected = true;
            el.quickAddAccountCode.appendChild(opt);
        });
        if (window.jQuery && jQuery.fn.select2) {
            var $sel = window.jQuery(el.quickAddAccountCode);
            if ($sel.hasClass('select2-hidden-accessible')) $sel.select2('destroy');
            $sel.select2({ placeholder: 'Select account code', allowClear: true, width: '100%', dropdownParent: window.jQuery(el.catalogQuickAddModal) });
        }
    }

    function rebuildClassificationQuickAddAccountCodes(itemType, selectedId) {
        if (!el.quickClassificationAccountCode) return;
        el.quickClassificationAccountCode.innerHTML = '<option value="">No default account code</option>';
        accountCodes.forEach(function(ac) {
            if (!accountCodeMatchesType(ac, itemType)) return;
            var opt = document.createElement('option');
            opt.value = ac.id;
            opt.textContent = ac.account_code + ' - ' + ac.account_name;
            if (String(ac.id) === String(selectedId)) opt.selected = true;
            el.quickClassificationAccountCode.appendChild(opt);
        });
        if (window.jQuery && jQuery.fn.select2) {
            var $sel = window.jQuery(el.quickClassificationAccountCode);
            if ($sel.hasClass('select2-hidden-accessible')) $sel.select2('destroy');
            $sel.select2({ placeholder: 'No default account code', allowClear: true, width: '100%', dropdownParent: window.jQuery(el.classificationQuickAddModal) });
        }
    }

    function rebuildQuickAddClassifications(itemType, selectedId) {
        if (!el.quickAddClassification) return;
        el.quickAddClassification.innerHTML = '<option value="">Select classification</option>';
        classifications.forEach(function(cl) {
            if (!classificationMatchesType(cl, itemType)) return;
            var opt = document.createElement('option');
            opt.value = cl.id;
            opt.textContent = classificationDisplayName(cl);
            if (String(cl.id) === String(selectedId)) opt.selected = true;
            el.quickAddClassification.appendChild(opt);
        });
        if (window.jQuery && jQuery.fn.select2) {
            var $sel = window.jQuery(el.quickAddClassification);
            if ($sel.hasClass('select2-hidden-accessible')) $sel.select2('destroy');
            $sel.select2({ placeholder: 'Select classification', allowClear: true, width: '100%', dropdownParent: window.jQuery(el.catalogQuickAddModal) });
        }
    }

    function rebuildQuickAddUom(selectedId) {
        if (!el.quickAddUom) return;
        el.quickAddUom.innerHTML = '<option value="">Select unit</option>';
        units.forEach(function(u) {
            var opt = document.createElement('option');
            opt.value = u.id;
            opt.textContent = u.uom_name + ' (' + u.abbreviation + ')';
            if (String(u.id) === String(selectedId)) opt.selected = true;
            el.quickAddUom.appendChild(opt);
        });
        if (window.jQuery && jQuery.fn.select2) {
            var $sel = window.jQuery(el.quickAddUom);
            if ($sel.hasClass('select2-hidden-accessible')) $sel.select2('destroy');
            $sel.select2({ placeholder: 'Select unit', allowClear: true, width: '100%', dropdownParent: window.jQuery(el.catalogQuickAddModal) });
        }
    }

    function showQuickAddError(message) {
        if (!el.catalogQuickAddError) return;
        el.catalogQuickAddError.textContent = message || '';
        el.catalogQuickAddError.style.display = message ? '' : 'none';
    }

    function showClassificationQuickAddError(message) {
        if (!el.classificationQuickAddError) return;
        el.classificationQuickAddError.textContent = message || '';
        el.classificationQuickAddError.style.display = message ? '' : 'none';
    }

    function upsertClassification(classification) {
        if (!classification || !classification.id) return;
        var idx = -1;
        for (var i = 0; i < classifications.length; i++) {
            if (String(classifications[i].id) === String(classification.id)) {
                idx = i;
                break;
            }
        }
        if (idx >= 0) {
            classifications[idx] = Object.assign({}, classifications[idx], classification);
        } else {
            classifications.push(classification);
        }
        classifications.sort(function(a, b) {
            return classificationDisplayName(a).localeCompare(classificationDisplayName(b));
        });
    }

    function upsertAccountCode(ac) {
        if (!ac || !ac.id) return;
        var idx = -1;
        for (var i = 0; i < accountCodes.length; i++) {
            if (String(accountCodes[i].id) === String(ac.id)) { idx = i; break; }
        }
        if (idx >= 0) { accountCodes[idx] = Object.assign({}, accountCodes[idx], ac); } else { accountCodes.push(ac); }
        accountCodes.sort(function(a, b) { return (a.account_code || '').localeCompare(b.account_code || ''); });
    }

    function upsertUom(u) {
        if (!u || !u.id) return;
        var idx = -1;
        for (var i = 0; i < units.length; i++) {
            if (String(units[i].id) === String(u.id)) { idx = i; break; }
        }
        if (idx >= 0) { units[idx] = Object.assign({}, units[idx], u); } else { units.push(u); }
        units.sort(function(a, b) { return (a.uom_name || '').localeCompare(b.uom_name || ''); });
    }

    function seedClassificationQuickAdd() {
        var line = (activeIndex >= 0 && activeIndex < poLines.length) ? poLines[activeIndex] : null;
        var itemType = line ? (line.item_type || 'supply') : 'supply';
        if (el.quickClassificationType) {
            el.quickClassificationType.value = typeLabel(itemType);
            el.quickClassificationType.setAttribute('data-item-type', itemType);
        }
        if (el.quickClassificationName) el.quickClassificationName.value = '';
        if (el.quickClassificationDescription) el.quickClassificationDescription.value = '';
        if (el.quickClassificationUsefulLife) {
            el.quickClassificationUsefulLife.value = itemType === 'supply' ? '' : '3';
        }
        rebuildClassificationQuickAddAccountCodes(itemType, line ? line.account_code_id : '');
        showClassificationQuickAddError('');
    }

    function seedQuickAddFromLine() {
        var line = (activeIndex >= 0 && activeIndex < poLines.length) ? poLines[activeIndex] : null;
        if (el.quickAddItemName) el.quickAddItemName.value = '';
        if (el.quickAddDescription) el.quickAddDescription.value = line ? (line.item_description || '') : '';
        if (el.quickAddItemType) {
            el.quickAddItemType.value = lineUsesCatalog(line) ? 'supply' : (line ? (line.item_type || 'supply') : 'supply');
            el.quickAddItemType.disabled = !!lineUsesCatalog(line);
        }
        rebuildQuickAddAccountCodes(el.quickAddItemType ? el.quickAddItemType.value : 'supply', line ? line.account_code_id : '');
        rebuildQuickAddClassifications(el.quickAddItemType ? el.quickAddItemType.value : 'supply', line ? line.classification_id : '');
        rebuildQuickAddUom(line ? line.unit_of_measure_id : '');
        showQuickAddError('');
    }

    if (el.quickAddItemType) {
        el.quickAddItemType.addEventListener('change', function() {
            rebuildQuickAddAccountCodes(this.value || 'supply', '');
            rebuildQuickAddClassifications(this.value || 'supply', '');
        });
    }

    if (el.openCatalogQuickAdd) {
        el.openCatalogQuickAdd.addEventListener('click', function() {
            seedQuickAddFromLine();
            if (quickAddModal) quickAddModal.show();
        });
    }

    if (el.openClassificationQuickAdd) {
        el.openClassificationQuickAdd.addEventListener('click', function() {
            seedClassificationQuickAdd();
            if (classificationQuickAddModal) classificationQuickAddModal.show();
        });
    }

    if (el.openClassificationQuickAddFromCatalog) {
        el.openClassificationQuickAddFromCatalog.addEventListener('click', function() {
            seedClassificationQuickAdd();
            if (classificationQuickAddModal) classificationQuickAddModal.show();
        });
    }

    if (el.saveClassificationQuickAdd) {
        el.saveClassificationQuickAdd.addEventListener('click', async function() {
            var itemType = el.quickClassificationType ? (el.quickClassificationType.getAttribute('data-item-type') || 'supply') : 'supply';
            var payload = new FormData();
            payload.append('_csrf', <?php echo json_encode(csrf_token(), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>);
            payload.append('item_type', itemType);
            payload.append('classification_name', el.quickClassificationName ? el.quickClassificationName.value.trim() : '');
            payload.append('account_code_id', el.quickClassificationAccountCode ? (el.quickClassificationAccountCode.value || '') : '');
            payload.append('useful_life_years', el.quickClassificationUsefulLife ? (el.quickClassificationUsefulLife.value || '') : '');
            payload.append('description', el.quickClassificationDescription ? el.quickClassificationDescription.value.trim() : '');

            showClassificationQuickAddError('');
            el.saveClassificationQuickAdd.disabled = true;

            try {
                var response = await fetch('<?php echo base_url('modules/purchase_orders/classification_quick_add.php'); ?>', {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': payload.get('_csrf') || '' },
                    body: payload
                });
                var result = await response.json();
                if (!response.ok || !result.ok) {
                    throw new Error(result.error || 'Unable to save classification.');
                }

                upsertClassification(result.classification);

                if (activeIndex >= 0 && activeIndex < poLines.length) {
                    poLines[activeIndex].classification_id = String(result.classification.id);
                    rebuildClassificationSelect(poLines[activeIndex].item_type, result.classification.id);
                    if (window.jQuery && jQuery.fn.select2) {
                        window.jQuery(el.editorClassification).val(String(result.classification.id)).trigger('change');
                    } else if (el.editorClassification) {
                        el.editorClassification.value = String(result.classification.id);
                    }
                }

                if (el.quickAddItemType) {
                    rebuildQuickAddClassifications(el.quickAddItemType.value || 'supply', result.classification.id);
                }

                if (classificationQuickAddModal) classificationQuickAddModal.hide();
            } catch (err) {
                showClassificationQuickAddError(err.message || 'Unable to save classification.');
            } finally {
                el.saveClassificationQuickAdd.disabled = false;
            }
        });
    }

    if (el.openAccountCodeQuickAdd) {
        el.openAccountCodeQuickAdd.addEventListener('click', function() { seedAccountCodeQuickAdd(false); if (accountCodeQuickAddModal) accountCodeQuickAddModal.show(); });
    }
    if (el.openAccountCodeQuickAddFromCatalog) {
        el.openAccountCodeQuickAddFromCatalog.addEventListener('click', function() { seedAccountCodeQuickAdd(true); if (accountCodeQuickAddModal) accountCodeQuickAddModal.show(); });
    }
    if (el.openUomQuickAdd) {
        el.openUomQuickAdd.addEventListener('click', function() { seedUomQuickAdd(); if (uomQuickAddModal) uomQuickAddModal.show(); });
    }
    if (el.openUomQuickAddFromCatalog) {
        el.openUomQuickAddFromCatalog.addEventListener('click', function() { seedUomQuickAdd(); if (uomQuickAddModal) uomQuickAddModal.show(); });
    }

    function showAccountCodeQuickAddError(message) {
        if (!el.accountCodeQuickAddError) return;
        el.accountCodeQuickAddError.textContent = message || '';
        el.accountCodeQuickAddError.style.display = message ? '' : 'none';
    }
    function showUomQuickAddError(message) {
        if (!el.uomQuickAddError) return;
        el.uomQuickAddError.textContent = message || '';
        el.uomQuickAddError.style.display = message ? '' : 'none';
    }
    function seedAccountCodeQuickAdd(fromCatalog) {
        var line = (activeIndex >= 0 && activeIndex < poLines.length) ? poLines[activeIndex] : null;
        var itemType = fromCatalog ? (el.quickAddItemType ? el.quickAddItemType.value : 'supply') : (line ? (line.item_type || 'supply') : 'supply');
        var accountGroup = itemType === 'equipment' ? 'asset' : itemType;
        if (el.quickAccountCodeItemType) { el.quickAccountCodeItemType.value = typeLabel(itemType); }
        if (el.quickAccountCodeGroup) { el.quickAccountCodeGroup.value = accountGroup; }
        if (el.quickAccountCode) el.quickAccountCode.value = '';
        if (el.quickAccountName) el.quickAccountName.value = '';
        showAccountCodeQuickAddError('');
    }
    function seedUomQuickAdd() {
        if (el.quickUomName) el.quickUomName.value = '';
        if (el.quickUomAbbreviation) el.quickUomAbbreviation.value = '';
        showUomQuickAddError('');
    }

    if (el.saveAccountCodeQuickAdd) {
        el.saveAccountCodeQuickAdd.addEventListener('click', async function() {
            var payload = new FormData();
            payload.append('_csrf', <?php echo json_encode(csrf_token(), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>);
            payload.append('action', 'add_account_code');
            payload.append('account_code', el.quickAccountCode ? el.quickAccountCode.value.trim() : '');
            payload.append('account_name', el.quickAccountName ? el.quickAccountName.value.trim() : '');
            payload.append('account_group', el.quickAccountCodeGroup ? el.quickAccountCodeGroup.value : 'supply');
            showAccountCodeQuickAddError('');
            el.saveAccountCodeQuickAdd.disabled = true;
            try {
                var response = await fetch('<?php echo base_url('modules/purchase_orders/po_masterdata_quickadd.php'); ?>', { method: 'POST', headers: { 'X-CSRF-Token': payload.get('_csrf') || '' }, body: payload });
                var result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.error || 'Unable to save account code.');
                upsertAccountCode(result.account_code);
                if (activeIndex >= 0 && activeIndex < poLines.length) {
                    poLines[activeIndex].account_code_id = String(result.account_code.id);
                    rebuildAccountCodeSelect(poLines[activeIndex].item_type, result.account_code.id);
                    if (window.jQuery && jQuery.fn.select2) { window.jQuery(el.editorAccountCode).val(String(result.account_code.id)).trigger('change'); }
                    else if (el.editorAccountCode) { el.editorAccountCode.value = String(result.account_code.id); }
                }
                if (el.quickAddItemType) { rebuildQuickAddAccountCodes(el.quickAddItemType.value || 'supply', result.account_code.id); }
                if (el.quickClassificationType) { rebuildClassificationQuickAddAccountCodes(el.quickClassificationType.getAttribute('data-item-type') || 'supply', ''); }
                if (accountCodeQuickAddModal) accountCodeQuickAddModal.hide();
            } catch (err) {
                showAccountCodeQuickAddError(err.message || 'Unable to save account code.');
            } finally {
                el.saveAccountCodeQuickAdd.disabled = false;
            }
        });
    }

    if (el.saveUomQuickAdd) {
        el.saveUomQuickAdd.addEventListener('click', async function() {
            var payload = new FormData();
            payload.append('_csrf', <?php echo json_encode(csrf_token(), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>);
            payload.append('action', 'add_uom');
            payload.append('uom_name', el.quickUomName ? el.quickUomName.value.trim() : '');
            payload.append('abbreviation', el.quickUomAbbreviation ? el.quickUomAbbreviation.value.trim() : '');
            showUomQuickAddError('');
            el.saveUomQuickAdd.disabled = true;
            try {
                var response = await fetch('<?php echo base_url('modules/purchase_orders/po_masterdata_quickadd.php'); ?>', { method: 'POST', headers: { 'X-CSRF-Token': payload.get('_csrf') || '' }, body: payload });
                var result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.error || 'Unable to save unit.');
                upsertUom(result.uom);
                if (activeIndex >= 0 && activeIndex < poLines.length) {
                    poLines[activeIndex].unit_of_measure_id = String(result.uom.id);
                    rebuildUomSelect(result.uom.id);
                    if (window.jQuery && jQuery.fn.select2) { window.jQuery(el.editorUom).val(String(result.uom.id)).trigger('change'); }
                    else if (el.editorUom) { el.editorUom.value = String(result.uom.id); }
                }
                rebuildQuickAddUom(result.uom.id);
                if (uomQuickAddModal) uomQuickAddModal.hide();
            } catch (err) {
                showUomQuickAddError(err.message || 'Unable to save unit.');
            } finally {
                el.saveUomQuickAdd.disabled = false;
            }
        });
    }

    if (el.saveCatalogQuickAdd) {
        el.saveCatalogQuickAdd.addEventListener('click', async function() {
            var payload = new FormData();
            payload.append('_csrf', <?php echo json_encode(csrf_token(), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>);
            payload.append('item_name', el.quickAddItemName ? el.quickAddItemName.value.trim() : '');
            payload.append('item_description', el.quickAddDescription ? el.quickAddDescription.value.trim() : '');
            payload.append('item_type', el.quickAddItemType ? el.quickAddItemType.value : 'supply');
            payload.append('account_code_id', el.quickAddAccountCode ? (el.quickAddAccountCode.value || '') : '');
            payload.append('classification_id', el.quickAddClassification ? (el.quickAddClassification.value || '') : '');
            payload.append('unit_of_measure_id', el.quickAddUom ? (el.quickAddUom.value || '') : '');

            showQuickAddError('');
            el.saveCatalogQuickAdd.disabled = true;

            try {
                var response = await fetch('<?php echo base_url('modules/purchase_orders/catalog_quick_add.php'); ?>', {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': payload.get('_csrf') || '' },
                    body: payload
                });
                var result = await response.json();
                if (!response.ok || !result.ok) {
                    throw new Error(result.error || 'Unable to save catalog item.');
                }

                upsertCatalogItem(result.item);
                if (el.editorCatalogSearch) {
                    populateCatalogSelect(String(result.item.id));
                    if (window.jQuery && jQuery.fn.select2) {
                        window.jQuery(el.editorCatalogSearch).val(String(result.item.id)).trigger('change');
                    } else {
                        el.editorCatalogSearch.value = String(result.item.id);
                        el.editorCatalogSearch.dispatchEvent(new Event('change'));
                    }
                }

                if (quickAddModal) quickAddModal.hide();
            } catch (err) {
                showQuickAddError(err.message || 'Unable to save catalog item.');
            } finally {
                el.saveCatalogQuickAdd.disabled = false;
            }
        });
    }

    // Auto-calculate Expected Delivery Date = PO Date + Delivery Term (days)
    var poDateInput = document.getElementById('po_date');
    var deliveryTermInput = document.getElementById('delivery_term_days');
    var expectedDeliveryInput = document.getElementById('expected_delivery_date');

    function computeExpectedDate() {
        if (!expectedDeliveryInput) return;
        var pdVal = poDateInput && poDateInput.value ? poDateInput.value : '';
        var days = parseInt(deliveryTermInput && deliveryTermInput.value, 10);
        days = isNaN(days) ? 0 : days;
        if (!pdVal) { expectedDeliveryInput.value = ''; savePoDraft(); return; }
        var parts = pdVal.split('-');
        if (parts.length !== 3) { expectedDeliveryInput.value = ''; savePoDraft(); return; }
        var d = new Date(parts[0], parseInt(parts[1],10) - 1, parts[2]);
        d.setDate(d.getDate() + days);
        var yyyy = d.getFullYear();
        var mm = String(d.getMonth() + 1).padStart(2, '0');
        var dd = String(d.getDate()).padStart(2, '0');
        expectedDeliveryInput.value = yyyy + '-' + mm + '-' + dd;
        savePoDraft();
    }

    if (poDateInput) poDateInput.addEventListener('change', computeExpectedDate);
    if (deliveryTermInput) deliveryTermInput.addEventListener('input', computeExpectedDate);

    // compute once at init
    computeExpectedDate();

    var supplierSelect       = document.getElementById('supplier_id');
    var supplierAddressInput = document.getElementById('supplier_address');

    function syncSupplierAddress() {
        if (!supplierSelect || !supplierAddressInput) return;
        var selectedValue = supplierSelect.value;
        var addr = '';
        Array.from(supplierSelect.options).forEach(function(opt) {
            if (opt.value === selectedValue) {
                addr = (opt.getAttribute('data-address') || '').trim();
            }
        });
        supplierAddressInput.value = addr;
        savePoDraft();
        supplierAddressInput.placeholder = addr
            ? ''
            : 'No address on file - type manually';
    }

    if (supplierSelect && supplierAddressInput) {
        supplierSelect.addEventListener('change', syncSupplierAddress);
        setTimeout(function() {
            if (window.jQuery && jQuery.fn.select2) {
                window.jQuery(supplierSelect)
                    .off('select2:select select2:clear')
                    .on('select2:select select2:clear', syncSupplierAddress);
            }
            syncSupplierAddress();
        }, 400);
    }

        // ---- SCAN FEATURE ----

        var scanBtn    = document.getElementById('poScanBtn');
        var scanFile   = document.getElementById('poScanFile');
        var scanStatus = document.getElementById('poScanStatus');
        var scanOcrPanel = document.getElementById('poScanOcrPanel');
        var scanOcrText = document.getElementById('poScanOcrText');

        function showScanStatus(type, message) {
            if (!scanStatus) return;
            var bg = {
                loading: 'var(--bs-info-bg-subtle)',
                success: 'var(--bs-success-bg-subtle)',
                error:   'var(--bs-danger-bg-subtle)',
            };
            scanStatus.style.display    = 'block';
            scanStatus.style.background = bg[type] || bg.loading;
            scanStatus.style.color      = 'inherit';
            scanStatus.textContent      = message;
        }

        function matchSelectByText(selectId, searchText) {
            var select = document.getElementById(selectId);
            if (!select || !searchText) return false;
            var search = searchText.toLowerCase().trim();
            var bestOption = null;
            var bestScore  = 0;
            Array.from(select.options).forEach(function(opt) {
                if (!opt.value) return;
                var text  = opt.textContent.toLowerCase().trim();
                var score = 0;
                if (text === search) score = 100;
                else if (text.startsWith(search)) score = 80;
                else if (text.includes(search)) score = 60;
                else {
                    var words = search.split(/\s+/).filter(function(w) { return w.length > 2; });
                    var hits  = words.filter(function(w) { return text.includes(w); }).length;
                    score = hits > 0 ? (hits / words.length) * 50 : 0;
                }
                if (score > bestScore) { bestScore = score; bestOption = opt; }
            });
            if (bestOption && bestScore >= 40) {
                select.value = bestOption.value;
                if (window.jQuery && jQuery(select).hasClass('select2-hidden-accessible')) {
                    jQuery(select).trigger('change.select2');
                }
                select.dispatchEvent(new Event('change'));
                return true;
            }
            return false;
        }

        function matchUomByText(text) {
            if (!text) return '';
            var search = text.toLowerCase().trim();
            var match = units.find(function(u) {
                var label = (u.uom_name || '').toLowerCase();
                var abbr  = (u.abbreviation || '').toLowerCase();
                return label.includes(search) || abbr === search || search.includes(abbr) || abbr.includes(search);
            });
            return match ? String(match.id) : '';
        }

        function populateFormFromScan(data) {
            if (!data) return;
            if (scanOcrText && data.ocr_text) {
                scanOcrText.value = data.ocr_text;
                if (scanOcrPanel) scanOcrPanel.classList.remove('d-none');
            }
            var fields = {
                'po_number':          data.po_number,
                'po_date':            data.po_date,
                'supplier_address':   data.supplier_address,
                'place_of_delivery':  data.place_of_delivery,
                'delivery_term_days': data.delivery_term_days,
                'document_total_amount': data.document_total_amount || data.total_amount,
            };
            Object.keys(fields).forEach(function(id) {
                var eln  = document.getElementById(id);
                var val = fields[id];
                if (eln && val) {
                    eln.value = val;
                    eln.dispatchEvent(new Event('change'));
                    eln.dispatchEvent(new Event('input'));
                }
            });

            if (data.supplier_name)       matchSelectByText('supplier_id', data.supplier_name);
            if (data.mode_of_procurement) matchSelectByText('mode_of_procurement', data.mode_of_procurement);
            if (data.fund)                matchSelectByText('fund_id', data.fund);

            var supplierSel = document.getElementById('supplier_id');
            if (supplierSel) supplierSel.dispatchEvent(new Event('change'));

            var termField = document.getElementById('delivery_term_days');
            if (termField) termField.dispatchEvent(new Event('input'));

            if (!data.items || data.items.length === 0) return;

            poLines = [];

            data.items.forEach(function(item, i) {
                var uomId    = matchUomByText(item.unit || '');
                var qty      = parseFloat(item.quantity  || '1') || 1;
                var cost     = parseFloat(item.unit_cost || '0') || 0;
                var total    = Math.round(qty * cost * 100) / 100;
                var itemType = ['supply','semi_expendable','equipment'].includes(item.item_type_guess) ? item.item_type_guess : 'supply';
                poLines.push({
                    index:              i,
                    item_type:          itemType,
                    stock_catalog_id:   '',
                    account_code_id:    '',
                    classification_id:  '',
                    item_description:   item.item_description || '',
                    quantity:           qty.toFixed(2),
                    unit_of_measure_id: uomId,
                    unit_cost:          cost.toFixed(2),
                    line_total:         total,
                    is_complete:        false,
                });
            });

            renderLineList();
            loadLineEditor(0);
            updateGrandTotal();

            if (window.SPAMS && window.SPAMS.refreshSelect2) {
                ['editorCatalogSearch','editorAccountCode','editorClassification','editorUom'].forEach(function(id) {
                    var elc = document.getElementById(id);
                    if (elc) window.SPAMS.refreshSelect2(elc);
                });
            }
        }

        if (scanBtn) {
            scanBtn.addEventListener('click', async function() {
                var file = scanFile && scanFile.files && scanFile.files[0];
                if (!file) { showScanStatus('error', 'Please select a clear PO image first.'); return; }
                if (file.size > 5 * 1024 * 1024) { showScanStatus('error', 'File is too large. Please use an image under 5MB.'); return; }

                showScanStatus('loading', 'Reading your PO... this may take a few seconds.');
                scanBtn.disabled = true; scanBtn.textContent = 'Reading...';

                try {
                    var formData = new FormData(); formData.append('po_image', file); formData.append('_csrf', '<?php echo h(csrf_token()); ?>');
                    var response = await fetch('<?php echo BASE_URL; ?>/modules/purchase_orders/scan_proxy.php', { method: 'POST', headers: { 'X-CSRF-Token': formData.get('_csrf') || '' }, body: formData });
                    var result = await response.json();
                    if (!response.ok) {
                        if (response.status === 429) {
                            throw new Error(result.error || 'PO scan limit reached. Try again later.');
                        } else {
                            throw new Error(result.error || result.message || 'Server error ' + response.status);
                        }
                    }
                    populateFormFromScan(result);
                    var lineCount = (result.items || []).length;
                    showScanStatus('success', 'PO read successfully - ' + lineCount + ' line(s) found. Please review all fields and select Account Codes before saving.');
                } catch (err) {
                    console.error('Scan error:', err);
                    var friendly = err.message || 'Unknown error';
                    showScanStatus('error', 'Could not read the PO: ' + friendly + '. Check that Tesseract is installed on the application server, or encode manually below.');
                } finally {
                    scanBtn.disabled = false; scanBtn.textContent = 'Read PO';
                }
            });
        }

        // ---- END SCAN FEATURE ----
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>




