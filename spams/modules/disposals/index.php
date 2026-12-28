<?php
require_once __DIR__ . '/../../app/config/init.php';
require_login();
require_role('Administrator', 'Supply Officer', 'Property Officer');

function disposal_asset_label(array $row): string
{
    $prefix = trim(implode(' / ', array_filter([
        trim((string) ($row['classification_family'] ?? '')),
        trim((string) ($row['classification_name'] ?? '')),
    ])));

    return trim(($prefix !== '' ? $prefix . ' - ' : '') . (string) ($row['item_description'] ?? ''));
}

$db = db();
$page_title = 'Disposals';
$body_class = 'disposals-workbench';
$suppress_standard_page_header = true;
$flash = get_flash();
$errors = [];
$schemaReady = false;
$available = [];
$rows = [];
$employees = [];
$typeFilter = trim((string) ($_GET['item_type'] ?? 'all'));
$search = trim((string) ($_GET['q'] ?? ''));
$preselectedDetailId = (int) ($_GET['detail_id'] ?? 0);
$preselectedLegacyAssetId = (int) ($_GET['legacy_asset_id'] ?? 0);
$preselectedRequestId = (int) ($_GET['request_id'] ?? $_POST['request_id'] ?? 0);
$preselectedSourceType = trim((string) ($_GET['source'] ?? ''));
$form = [
    'source_type' => 'system',
    'request_id' => (string) $preselectedRequestId,
    'return_id' => '',
    'return_ids' => [],
    'legacy_asset_id' => '',
    'disposal_date' => date('Y-m-d'),
    'reason' => 'unserviceable',
    'approved_by' => '',
    'remarks' => '',
    'inspection_committee' => '',
    'inspection_date' => '',
    'inspection_condition' => '',
    'inspection_findings' => '',
    'appraised_value' => '',
    'appraiser_name' => '',
    'appraisal_date' => '',
    'official_receipt_no' => '',
    'proceeds_amount' => '',
    'wmr_quantity' => '',
    'wmr_unit' => '',
    'wmr_certified_by' => '',
    'wmr_approved_by' => '',
];
$requestApproval = null;
$requestReturnIds = [];
$reasonOptions = coa_disposal_reason_options();

if (!in_array($typeFilter, ['all', 'semi_expendable', 'equipment'], true)) {
    $typeFilter = 'all';
}

if (!$db) {
    $errors[] = 'Unable to connect to the database.';
} elseif (!schema_has_column($db, 'disposals', 'source_type')) {
    $errors[] = 'Database schema is outdated: disposals.source_type is missing. Apply latest migrations before continuing.';
} elseif (!schema_has_column($db, 'disposals', 'legacy_asset_id')) {
    $errors[] = 'Database schema is outdated: disposals.legacy_asset_id is missing. Apply latest migrations before continuing.';
} elseif (!schema_has_column($db, 'disposals', 'inspection_committee')) {
    $errors[] = 'Database schema is outdated: apply migration 127 before recording disposal inspection, appraisal, proceeds, or WMR details.';
} elseif (!schema_has_table($db, 'disposal_requests') || !schema_has_table($db, 'disposal_request_items')) {
    $errors[] = 'Database schema is outdated: apply migration 138 before posting disposal requests.';
} else {
    $schemaReady = true;
    $employeeResult = $db->query("SELECT id, first_name, middle_name, last_name, suffix_name FROM employees WHERE is_active = 1 ORDER BY last_name ASC, first_name ASC");
    if ($employeeResult) {
        $employees = $employeeResult->fetch_all(MYSQLI_ASSOC);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $form['wmr_certified_by'] = get_system_setting($db, 'wmr_certified_by_name', '');
        $form['wmr_approved_by'] = get_system_setting($db, 'wmr_approved_by_name', '');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        request_schema_enforce([
            'source_type' => ['type' => 'enum', 'enum' => ['system', 'legacy']],
            'return_id' => ['type' => 'int', 'min' => 0],
            'return_ids' => ['type' => 'list', 'items' => ['type' => 'int', 'min' => 1], 'max_items' => 500],
            'request_id' => ['type' => 'int', 'min' => 0],
            'legacy_asset_id' => ['type' => 'int', 'min' => 0],
            'disposal_date' => ['type' => 'date'],
            'reason' => ['type' => 'string', 'max' => 100],
            'approved_by' => ['type' => 'string', 'max' => 150],
            'remarks' => ['type' => 'string', 'max' => 1000],
            'inspection_committee' => ['type' => 'string', 'max' => 200],
            'inspection_date' => ['type' => 'date'],
            'inspection_condition' => ['type' => 'string', 'max' => 200],
            'inspection_findings' => ['type' => 'string', 'max' => 4000],
            'appraised_value' => ['type' => 'float', 'min' => 0],
            'appraiser_name' => ['type' => 'string', 'max' => 200],
            'appraisal_date' => ['type' => 'date'],
            'official_receipt_no' => ['type' => 'string', 'max' => 100],
            'proceeds_amount' => ['type' => 'float', 'min' => 0],
            'wmr_quantity' => ['type' => 'float', 'min' => 0],
            'wmr_unit' => ['type' => 'string', 'max' => 50],
            'wmr_certified_by' => ['type' => 'string', 'max' => 200],
            'wmr_approved_by' => ['type' => 'string', 'max' => 200],
        ]);
        if (!csrf_verify()) {
            $errors[] = 'Invalid CSRF token.';
        }

        $form['source_type'] = trim((string) ($_POST['source_type'] ?? 'system'));
        $form['request_id'] = trim((string) ($_POST['request_id'] ?? '0'));
        $form['return_id'] = trim((string) ($_POST['return_id'] ?? ''));
        $postedReturnIds = $_POST['return_ids'] ?? [];
        if (!is_array($postedReturnIds)) {
            $postedReturnIds = [];
        }
        $form['return_ids'] = array_values(array_unique(array_filter(array_map(static function ($value): int {
            return (int) $value;
        }, $postedReturnIds), static function (int $value): bool {
            return $value > 0;
        })));
        $form['legacy_asset_id'] = trim((string) ($_POST['legacy_asset_id'] ?? ''));
        $form['disposal_date'] = trim((string) ($_POST['disposal_date'] ?? date('Y-m-d')));
        $form['reason'] = normalize_disposal_reason((string) ($_POST['reason'] ?? 'unserviceable'));
        $form['approved_by'] = trim((string) ($_POST['approved_by'] ?? ''));
        $form['remarks'] = trim((string) ($_POST['remarks'] ?? ''));
        foreach (['inspection_committee', 'inspection_date', 'inspection_condition', 'inspection_findings', 'appraised_value', 'appraiser_name', 'appraisal_date', 'official_receipt_no', 'proceeds_amount', 'wmr_quantity', 'wmr_unit', 'wmr_certified_by', 'wmr_approved_by'] as $field) {
            $form[$field] = trim((string) ($_POST[$field] ?? ''));
        }

        if (!in_array($form['source_type'], ['system', 'legacy'], true)) {
            $form['source_type'] = 'system';
        }

        $sourceType = $form['source_type'];
        $returnId = (int) ($form['return_id'] !== '' ? $form['return_id'] : 0);
        if ($returnId > 0 && !$form['return_ids']) {
            $form['return_ids'] = [$returnId];
        }
        $returnIds = $form['return_ids'];
        $requestId = (int) $form['request_id'];
        $legacyAssetId = (int) ($form['legacy_asset_id'] !== '' ? $form['legacy_asset_id'] : 0);
        $approvedBy = (int) ($form['approved_by'] !== '' ? $form['approved_by'] : 0);

        if ($sourceType === 'legacy') {
            if ($legacyAssetId <= 0) {
                $errors[] = 'Select a legacy asset to dispose.';
            }
        } elseif (!$returnIds) {
            $errors[] = 'Select at least one returned asset to dispose.';
        } elseif (count($returnIds) > 100) {
            $errors[] = 'You can post up to 100 returned assets per disposal transaction.';
        }
        if ($requestId <= 0) {
            $errors[] = 'Returned property may only be disposed through an approved IIRUP, IIRUSP, or WMR request.';
        } elseif (!$errors) {
            $requestStmt = $db->prepare('SELECT id, status, form_type FROM disposal_requests WHERE id = ? LIMIT 1');
            if (!$requestStmt) {
                $errors[] = 'Unable to verify the approved disposal request.';
            } else {
                $requestStmt->bind_param('i', $requestId);
                $requestStmt->execute();
                $requestApproval = $requestStmt->get_result()->fetch_assoc() ?: null;
                $requestStmt->close();
                if (!$requestApproval || !disposal_request_status_allows_posting((string) $requestApproval['status'])) {
                    $errors[] = 'Only an approved disposal request may be posted.';
                }
            }
        }
        if ($form['disposal_date'] === '') {
            $errors[] = 'Disposal date is required.';
        } elseif (!is_valid_date_string($form['disposal_date'])) {
            $errors[] = 'Disposal date format is invalid.';
        }
        if ($form['reason'] === '') {
            $errors[] = 'Disposal reason is required.';
        } elseif (!array_key_exists($form['reason'], $reasonOptions)) {
            $errors[] = 'Select a valid disposal reason based on COA disposal rules.';
        }
        if (in_array($form['reason'], disposal_unserviceable_reason_filters(), true)) {
            if (!in_array(current_user_role(), ['Administrator', 'Property Officer'], true)) {
                $errors[] = 'Only an Administrator or Property Officer may approve an unserviceable disposal.';
            }
            if ($approvedBy <= 0) {
                $errors[] = 'Select the approving officer before posting an unserviceable disposal.';
            }
            foreach (['inspection_committee' => 'Inspection committee/inspector', 'inspection_date' => 'Inspection date', 'inspection_condition' => 'Condition', 'inspection_findings' => 'Inspection findings', 'appraised_value' => 'Appraised value', 'appraiser_name' => 'Appraiser', 'appraisal_date' => 'Appraisal date'] as $field => $label) {
                if ($form[$field] === '') {
                    $errors[] = $label . ' is required before posting an unserviceable disposal.';
                }
            }
            if ($form['inspection_date'] !== '' && !is_valid_date_string($form['inspection_date'])) {
                $errors[] = 'Inspection date format is invalid.';
            }
            if ($form['appraisal_date'] !== '' && !is_valid_date_string($form['appraisal_date'])) {
                $errors[] = 'Appraisal date format is invalid.';
            }
        }
        if (($form['proceeds_amount'] !== '' && (float) $form['proceeds_amount'] > 0) !== ($form['official_receipt_no'] !== '')) {
            $errors[] = 'Enter both an official receipt number and proceeds amount for a sale, or leave both blank.';
        }
        if (count($returnIds) > 1 && ($form['official_receipt_no'] !== '' || $form['proceeds_amount'] !== '')) {
            $errors[] = 'Record sale proceeds and an official receipt for one asset per disposal.';
        }
        if ($form['wmr_quantity'] !== '' && (float) $form['wmr_quantity'] > 0
            && ($form['wmr_unit'] === '' || $form['wmr_certified_by'] === '' || $form['wmr_approved_by'] === '' || $form['official_receipt_no'] === '' || $form['proceeds_amount'] === '' || (float) $form['proceeds_amount'] <= 0)) {
            $errors[] = 'WMR quantity requires a unit, official receipt number, positive amount, and certification/approval names.';
        }
        if ($form['wmr_quantity'] !== '' && (float) $form['wmr_quantity'] > 0 && count($returnIds) > 1) {
            $errors[] = 'Record WMR details one asset per disposal so the quantity and receipt remain attributable.';
        }
        if ($approvedBy > 0) {
            $approverExists = false;
            foreach ($employees as $employeeRow) {
                if ((int) ($employeeRow['id'] ?? 0) === $approvedBy) {
                    $approverExists = true;
                    break;
                }
            }
            if (!$approverExists) {
                $errors[] = 'Selected approver is invalid.';
            }
        }

        $asset = null;
        $systemAssets = [];
        if (!$errors) {
            if ($sourceType === 'legacy') {
                $assetStmt = $db->prepare("SELECT la.id, la.item_type, la.acquisition_date,
                                  COALESCE(NULLIF(la.acquisition_cost, 0), la.unit_cost) AS unit_cost,
                                  c.useful_life_years AS classification_useful_life_years,
                                  ac.default_useful_life_years AS account_default_useful_life_years,
                                  (SELECT rt.id
                                   FROM returns rt
                                   WHERE rt.source_type = 'legacy' AND rt.legacy_asset_id = la.id AND rt.status = 'posted'
                                   ORDER BY rt.id DESC LIMIT 1) AS latest_return_id
                               FROM legacy_assets la
                               LEFT JOIN classifications c ON c.id = la.classification_id
                               LEFT JOIN account_codes ac ON ac.id = la.account_code_id
                               WHERE la.id = ? AND la.is_active = 1 LIMIT 1");
                if ($assetStmt) {
                    $assetStmt->bind_param('i', $legacyAssetId);
                    $assetStmt->execute();
                    $asset = $assetStmt->get_result()->fetch_assoc() ?: null;
                    $assetStmt->close();
                }

                if (!$asset) {
                    $errors[] = 'The selected legacy asset could not be found.';
                } else {
                    $legacyReturnId = (int) ($asset['latest_return_id'] ?? 0);
                    if ($legacyReturnId <= 0) {
                        $errors[] = 'A legacy asset must be returned to the Supply Pool and included in an approved request before disposal.';
                    } else {
                        $requestItemStmt = $db->prepare("SELECT 1 FROM disposal_request_items WHERE disposal_request_id = ? AND return_id = ? AND status = 'pending_disposal' LIMIT 1");
                        if (!$requestItemStmt) {
                            $errors[] = 'Unable to verify the legacy asset against its approved request.';
                        } else {
                            $requestItemStmt->bind_param('ii', $requestId, $legacyReturnId);
                            $requestItemStmt->execute();
                            $requestItem = $requestItemStmt->get_result()->fetch_assoc();
                            $requestItemStmt->close();
                            if (!$requestItem || !disposal_request_allows_return((string) ($requestApproval['status'] ?? ''), (string) ($requestApproval['form_type'] ?? ''), (string) ($asset['item_type'] ?? ''))) {
                                $errors[] = 'This legacy asset is not included in the approved request or the request form type does not match.';
                            } else {
                                $requestReturnIds[] = $legacyReturnId;
                            }
                        }
                    }
                    $dupStmt = $db->prepare("SELECT id FROM disposals WHERE source_type = 'legacy' AND legacy_asset_id = ? AND status = 'posted' LIMIT 1");
                    if ($dupStmt) {
                        $dupStmt->bind_param('i', $legacyAssetId);
                        $dupStmt->execute();
                        $existing = $dupStmt->get_result()->fetch_assoc();
                        $dupStmt->close();
                        if ($existing) {
                            $errors[] = 'A posted disposal already exists for the selected legacy asset.';
                        }
                    }
                }
            } else {
                $assetStmt = $db->prepare(" 
                    SELECT
                        rt.id AS return_id,
                        rt.return_date,
                        COALESCE(rt.disposition_status, 'pending_inspection') AS disposition_status,
                        did.id,
                        did.property_number,
                        did.serial_no,
                        did.is_distributed,
                        did.is_disposed,
                        COALESCE(poi.item_type, si.item_type) AS item_type,
                        COALESCE(poi.item_description, si.item_description) AS item_description,
                        ri.unit_cost,
                        r.received_date AS acquisition_date,
                        c.useful_life_years AS classification_useful_life_years,
                        ac.default_useful_life_years AS account_default_useful_life_years
                    FROM returns rt
                    INNER JOIN distribution_item_details did ON did.id = rt.distribution_item_detail_id
                    INNER JOIN distribution_items di ON di.id = did.distribution_item_id
                    LEFT JOIN issuance_items ii ON ii.id = di.issuance_item_id
                    LEFT JOIN stock_items si ON si.id = ii.stock_item_id
                    LEFT JOIN receiving_items ri ON ri.id = COALESCE(di.receiving_item_id, si.receiving_item_id)
                    LEFT JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
                    LEFT JOIN receivings r ON r.id = ri.receiving_id
                    LEFT JOIN classifications c ON c.id = poi.classification_id
                    LEFT JOIN account_codes ac ON ac.id = poi.account_code_id
                    WHERE rt.id = ?
                      AND rt.status = 'posted'
                    LIMIT 1
                ");

                $dupStmt = $db->prepare("SELECT id FROM disposals WHERE source_type = 'system' AND distribution_item_detail_id = ? AND status = 'posted' LIMIT 1");

                if (!$assetStmt || !$dupStmt) {
                    $errors[] = 'Unable to prepare disposal validation.';
                } else {
                    foreach ($returnIds as $selectedReturnId) {
                        $assetStmt->bind_param('i', $selectedReturnId);
                        $assetStmt->execute();
                        $assetRow = $assetStmt->get_result()->fetch_assoc() ?: null;

                        if (!$assetRow) {
                            $errors[] = 'Returned asset #' . $selectedReturnId . ' could not be found.';
                            continue;
                        }

                        if ((int) ($assetRow['is_disposed'] ?? 0) === 1) {
                            $errors[] = 'Asset ' . ((string) ($assetRow['property_number'] ?? ('#' . $selectedReturnId))) . ' is already marked as disposed.';
                            continue;
                        }

                        if ((int) ($assetRow['is_distributed'] ?? 0) !== 0) {
                            $errors[] = 'Asset ' . ((string) ($assetRow['property_number'] ?? ('#' . $selectedReturnId))) . ' is not yet returned to Supply Office.';
                            continue;
                        }

                        if (!disposal_request_allows_return((string) ($requestApproval['status'] ?? ''), (string) ($requestApproval['form_type'] ?? ''), (string) ($assetRow['item_type'] ?? ''))) {
                            $errors[] = 'Asset ' . ((string) ($assetRow['property_number'] ?? ('#' . $selectedReturnId))) . ' does not match the approved disposal request form.';
                            continue;
                        }

                        $requestItemStmt = $db->prepare("SELECT 1 FROM disposal_request_items WHERE disposal_request_id = ? AND return_id = ? AND status = 'pending_disposal' LIMIT 1");
                        if (!$requestItemStmt) {
                            $errors[] = 'Unable to verify the returned asset against its approved request.';
                            continue;
                        }
                        $requestItemStmt->bind_param('ii', $requestId, $selectedReturnId);
                        $requestItemStmt->execute();
                        $requestItem = $requestItemStmt->get_result()->fetch_assoc();
                        $requestItemStmt->close();
                        if (!$requestItem) {
                            $errors[] = 'Asset ' . ((string) ($assetRow['property_number'] ?? ('#' . $selectedReturnId))) . ' is not a pending item in this approved request.';
                            continue;
                        }

                        $detailId = (int) ($assetRow['id'] ?? 0);
                        $dupStmt->bind_param('i', $detailId);
                        $dupStmt->execute();
                        $existing = $dupStmt->get_result()->fetch_assoc();
                        if ($existing) {
                            $errors[] = 'A posted disposal already exists for asset ' . ((string) ($assetRow['property_number'] ?? ('#' . $selectedReturnId))) . '.';
                            continue;
                        }

                        $systemAssets[] = $assetRow;
                        $requestReturnIds[] = $selectedReturnId;
                    }

                    $assetStmt->close();
                    $dupStmt->close();
                }

                if (!$errors && !$systemAssets) {
                    $errors[] = 'No valid returned assets were selected for disposal.';
                }
            }
        }

        if (!$errors && ($asset || $systemAssets)) {
            $db->begin_transaction();
            try {
                $userId = current_user_id();
                $postedCount = 0;

                $requestLock = $db->prepare("SELECT status, form_type FROM disposal_requests WHERE id = ? LIMIT 1 FOR UPDATE");
                if (!$requestLock) {
                    throw new RuntimeException('Unable to lock the approved disposal request.');
                }
                $requestLock->bind_param('i', $requestId);
                $requestLock->execute();
                $lockedRequest = $requestLock->get_result()->fetch_assoc() ?: [];
                $requestLock->close();
                if (!disposal_request_status_allows_posting((string) ($lockedRequest['status'] ?? ''))) {
                    throw new RuntimeException('The disposal request is no longer approved. Refresh and try again.');
                }

                $ins = $db->prepare("
                    INSERT INTO disposals (
                        system_reference,
                        source_type,
                        disposal_date,
                        distribution_item_detail_id,
                        legacy_asset_id,
                        disposal_type,
                        reason,
                        inspection_committee,
                        inspection_date,
                        inspection_condition,
                        inspection_findings,
                        appraised_value,
                        appraiser_name,
                        appraisal_date,
                        official_receipt_no,
                        proceeds_amount,
                        carrying_amount_at_disposal,
                        gain_loss_on_disposal,
                        gain_loss_not_computed_reason,
                        wmr_quantity,
                        wmr_unit,
                        wmr_certified_by,
                        wmr_approved_by,
                        approved_by,
                        remarks,
                        status,
                        created_by
                    ) VALUES (?, ?, ?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, 0), ?, ?, NULLIF(?, 0), NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, 0), NULLIF(?, ''), 'posted', ?)
                ");
                if (!$ins) {
                    throw new RuntimeException('Unable to prepare the disposal insert statement.');
                }

                $legacyUpd = null;
                $systemUpd = null;
                if ($sourceType === 'legacy') {
                    $legacyUpd = $db->prepare("UPDATE legacy_assets SET is_active = 0, condition_status = 'unserviceable' WHERE id = ?");
                    if (!$legacyUpd) {
                        throw new RuntimeException('Unable to update legacy asset disposal state.');
                    }
                } else {
                    $systemUpd = $db->prepare(" 
                        UPDATE distribution_item_details
                        SET
                            is_disposed = 1,
                            is_distributed = 0
                        WHERE id = ?
                    ");
                    if (!$systemUpd) {
                        throw new RuntimeException('Unable to update the asset disposal state.');
                    }
                }

                $targets = $sourceType === 'legacy' ? [$asset] : $systemAssets;
                foreach ($targets as $targetAsset) {
                    $systemRef = next_module_code($db, 'disposals');
                    if ($systemRef === '') {
                        throw new RuntimeException('Unable to generate disposal reference number.');
                    }
                    $disposalType = ($targetAsset['item_type'] ?? '') === 'semi_expendable' ? 'semi_expendable' : 'equipment';
                    $detailIdToSave = $sourceType === 'system' ? (int) ($targetAsset['id'] ?? 0) : 0;
                    $legacyIdToSave = $sourceType === 'legacy' ? (int) $legacyAssetId : 0;
                    $usefulLife = ($targetAsset['item_type'] ?? '') === 'equipment'
                        ? resolve_effective_useful_life_years($targetAsset['classification_useful_life_years'] ?? null, $targetAsset['account_default_useful_life_years'] ?? null)
                        : null;
                    $appraisedValue = nullable_decimal_value($form['appraised_value']);
                    $proceedsAmount = $form['official_receipt_no'] !== '' && (float) $form['proceeds_amount'] > 0
                        ? nullable_decimal_value($form['proceeds_amount'])
                        : null;
                    $wmrQuantity = nullable_decimal_value($form['wmr_quantity']);
                    $gainLossNotComputedReason = disposal_gain_loss_not_computed_reason(
                        (string) ($targetAsset['item_type'] ?? ''),
                        $usefulLife,
                        $targetAsset['acquisition_date'] ?? null,
                        $proceedsAmount !== null
                    );
                    $gainLoss = $gainLossNotComputedReason === null
                        ? calculate_disposal_gain_loss(
                            (float) ($targetAsset['unit_cost'] ?? 0),
                            (string) ($targetAsset['acquisition_date'] ?? ''),
                            $usefulLife,
                            $form['disposal_date'],
                            $proceedsAmount
                        )
                        : null;
                    $carryingAmountAtDisposal = $gainLoss['carrying_amount'] ?? null;
                    $gainLossAmount = $gainLoss['gain_loss'] ?? null;
                    $ins->bind_param(
                        'sssiissssssdsssdddsdsssisi',
                        $systemRef,
                        $sourceType,
                        $form['disposal_date'],
                        $detailIdToSave,
                        $legacyIdToSave,
                        $disposalType,
                        $form['reason'],
                        $form['inspection_committee'],
                        $form['inspection_date'],
                        $form['inspection_condition'],
                        $form['inspection_findings'],
                        $appraisedValue,
                        $form['appraiser_name'],
                        $form['appraisal_date'],
                        $form['official_receipt_no'],
                        $proceedsAmount,
                        $carryingAmountAtDisposal,
                        $gainLossAmount,
                        $gainLossNotComputedReason,
                        $wmrQuantity,
                        $form['wmr_unit'],
                        $form['wmr_certified_by'],
                        $form['wmr_approved_by'],
                        $approvedBy,
                        $form['remarks'],
                        $userId
                    );
                    if (!$ins->execute()) {
                        throw new RuntimeException('Unable to save the disposal record.');
                    }
                    $disposalId = (int) $ins->insert_id;
                    if ($disposalId <= 0) {
                        throw new RuntimeException('The disposal record was not created.');
                    }

                    if ($sourceType === 'legacy' && $legacyUpd) {
                        $legacyUpd->bind_param('i', $legacyAssetId);
                        if (!$legacyUpd->execute() || $legacyUpd->affected_rows !== 1) {
                            throw new RuntimeException('Unable to update the legacy asset disposal state.');
                        }
                    }

                    if ($sourceType === 'system' && $systemUpd) {
                        $systemUpd->bind_param('i', $detailIdToSave);
                        if (!$systemUpd->execute() || $systemUpd->affected_rows !== 1) {
                            throw new RuntimeException('Unable to update the asset disposal state.');
                        }
                    }

                    if (!write_audit_log($db, [
                        'action' => 'insert',
                        'table_name' => 'disposals',
                        'record_id' => $disposalId,
                        'module_name' => 'disposals',
                        'record_type' => 'disposal',
                        'action_name' => 'post_disposal',
                        'new_values' => [
                            'system_reference' => $systemRef,
                            'source_type' => $sourceType,
                            'disposal_date' => $form['disposal_date'],
                            'distribution_item_detail_id' => $detailIdToSave,
                            'legacy_asset_id' => $legacyIdToSave,
                            'disposal_type' => $disposalType,
                            'reason' => $form['reason'],
                            'inspection_committee' => $form['inspection_committee'],
                            'inspection_date' => $form['inspection_date'],
                            'appraised_value' => $appraisedValue,
                            'appraiser_name' => $form['appraiser_name'],
                            'appraisal_date' => $form['appraisal_date'],
                            'inspection_condition' => $form['inspection_condition'],
                            'inspection_findings' => $form['inspection_findings'],
                            'official_receipt_no' => $form['official_receipt_no'],
                            'proceeds_amount' => $proceedsAmount,
                            'carrying_amount_at_disposal' => $carryingAmountAtDisposal,
                            'gain_loss_on_disposal' => $gainLossAmount,
                            'gain_loss_not_computed_reason' => $gainLossNotComputedReason,
                            'wmr_quantity' => $wmrQuantity,
                            'wmr_unit' => $form['wmr_unit'],
                            'wmr_certified_by' => $form['wmr_certified_by'],
                            'wmr_approved_by' => $form['wmr_approved_by'],
                            'approved_by' => $approvedBy,
                        ],
                        'description' => 'Posted asset disposal.',
                    ])) {
                        throw new RuntimeException('Unable to write the disposal audit log.');
                    }

                    $postedCount++;
                }

                $ins->close();
                if ($legacyUpd) {
                    $legacyUpd->close();
                }
                if ($systemUpd) {
                    $systemUpd->close();
                }

                $requestItemUpdate = $db->prepare("UPDATE disposal_request_items SET status = 'posted', posted_at = NOW() WHERE disposal_request_id = ? AND return_id = ? AND status = 'pending_disposal'");
                if (!$requestItemUpdate) {
                    throw new RuntimeException('Unable to update the approved request item history.');
                }
                foreach (array_unique($requestReturnIds) as $postedReturnId) {
                    $requestItemUpdate->bind_param('ii', $requestId, $postedReturnId);
                    if (!$requestItemUpdate->execute() || $requestItemUpdate->affected_rows !== 1) {
                        $requestItemUpdate->close();
                        throw new RuntimeException('A disposal request item was already posted or is no longer pending.');
                    }
                }
                $requestItemUpdate->close();
                $pendingItems = $db->prepare("SELECT COUNT(*) AS pending_count FROM disposal_request_items WHERE disposal_request_id = ? AND status = 'pending_disposal'");
                if (!$pendingItems) {
                    throw new RuntimeException('Unable to check remaining disposal request items.');
                }
                $pendingItems->bind_param('i', $requestId);
                $pendingItems->execute();
                $pendingCount = (int) ($pendingItems->get_result()->fetch_assoc()['pending_count'] ?? 0);
                $pendingItems->close();
                if ($pendingCount === 0) {
                    $markRequest = $db->prepare("UPDATE disposal_requests SET status = 'posted' WHERE id = ? AND status = 'approved'");
                    if (!$markRequest) {
                        throw new RuntimeException('Unable to mark the disposal request as posted.');
                    }
                    $markRequest->bind_param('i', $requestId);
                    if (!$markRequest->execute() || $markRequest->affected_rows !== 1) {
                        $markRequest->close();
                        throw new RuntimeException('Unable to mark the disposal request as posted.');
                    }
                    $markRequest->close();
                }
                if (!write_audit_log($db, [
                    'action' => 'update',
                    'table_name' => 'disposal_requests',
                    'record_id' => $requestId,
                    'module_name' => 'disposals',
                    'record_type' => 'disposal_request',
                    'action_name' => 'post_approved_disposal_request',
                    'new_values' => ['posted_return_ids' => array_values(array_unique($requestReturnIds)), 'status' => $pendingCount === 0 ? 'posted' : 'approved'],
                    'description' => 'Posted disposal for approved request items.',
                ])) {
                    throw new RuntimeException('Unable to write the disposal request audit record.');
                }
                $db->commit();
                set_flash('success', $postedCount > 1
                    ? ('Disposals recorded successfully for ' . number_format($postedCount) . ' assets.')
                    : 'Disposal recorded successfully.');
                redirect('modules/disposals/index.php');
            } catch (Throwable $e) {
                $db->rollback();
                $errors[] = 'Unable to record the disposal.';
                if (in_array((string) ($_SESSION['user_role'] ?? ''), ['Administrator'], true)) {
                    $errors[] = 'Technical detail: ' . $e->getMessage();
                }
            }
        }
    }

    $availableSql = "
        SELECT
            rt.id AS return_id,
            rt.system_reference AS return_reference,
            rt.return_date,
            COALESCE(rt.disposition_status, 'pending_inspection') AS disposition_status,
            did.id,
            did.property_number,
            did.brand,
            did.model,
            did.serial_no,
            COALESCE(poi.item_type, si.item_type) AS item_type,
            COALESCE(poi.item_description, si.item_description) AS item_description,
            COALESCE(c.classification_name, sc.classification_name) AS classification_name,
            COALESCE(c.classification_family, sc.classification_family) AS classification_family,
            d.document_no,
            d.document_type,
            o.office_name,
            e.first_name,
            e.middle_name,
            e.last_name,
            e.suffix_name
        FROM returns rt
        INNER JOIN disposal_request_items dri ON dri.return_id = rt.id AND dri.status = 'pending_disposal'
        INNER JOIN disposal_requests dr ON dr.id = dri.disposal_request_id AND dr.status = 'approved'
        INNER JOIN distribution_item_details did ON did.id = rt.distribution_item_detail_id
        INNER JOIN distribution_items di ON di.id = did.distribution_item_id
        INNER JOIN distributions d ON d.id = di.distribution_id AND d.status = 'posted'
        LEFT JOIN issuance_items ii ON ii.id = di.issuance_item_id
        LEFT JOIN stock_items si ON si.id = ii.stock_item_id
        LEFT JOIN receiving_items ri ON ri.id = COALESCE(di.receiving_item_id, si.receiving_item_id)
        LEFT JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
        LEFT JOIN classifications c ON c.id = poi.classification_id
        LEFT JOIN classifications sc ON sc.id = si.classification_id
        LEFT JOIN offices o ON o.id = COALESCE(rt.office_id, d.office_id)
        LEFT JOIN employees e ON e.id = COALESCE(rt.employee_id, d.employee_id)
        WHERE rt.status = 'posted'
          AND dr.id = ?
          AND dr.form_type IN ('iirup', 'iirusp', 'wmr')
          AND did.is_distributed = 0
          AND (did.is_disposed IS NULL OR did.is_disposed = 0)
          AND COALESCE(poi.item_type, si.item_type) IN ('semi_expendable', 'equipment')
    ";
    $types = 'i';
    $params = [$preselectedRequestId];
    if ($typeFilter !== 'all') {
        $availableSql .= " AND COALESCE(poi.item_type, si.item_type) = ?";
        $types .= 's';
        $params[] = $typeFilter;
    }
    if ($search !== '') {
        $availableSql .= " AND (
            rt.system_reference LIKE CONCAT('%', ?, '%')
            OR did.property_number LIKE CONCAT('%', ?, '%')
            OR did.serial_no LIKE CONCAT('%', ?, '%')
            OR COALESCE(poi.item_description, si.item_description) LIKE CONCAT('%', ?, '%')
            OR did.brand LIKE CONCAT('%', ?, '%')
            OR did.model LIKE CONCAT('%', ?, '%')
            OR o.office_name LIKE CONCAT('%', ?, '%')
        )";
        $types .= 'sssssss';
        array_push($params, $search, $search, $search, $search, $search, $search, $search);
    }
    $availableSql .= " ORDER BY rt.return_date DESC, COALESCE(poi.item_type, si.item_type) ASC, COALESCE(poi.item_description, si.item_description) ASC, did.property_number ASC, did.serial_no ASC";

    $availableStmt = $db->prepare($availableSql);
    if ($availableStmt) {
        if ($params) {
            $availableStmt->bind_param($types, ...$params);
        }
        $availableStmt->execute();
        $available = $availableStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $availableStmt->close();
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $preselectedRequestId > 0 && $preselectedSourceType !== 'legacy') {
        $form['return_ids'] = array_values(array_unique(array_map(static fn (array $assetRow): int => (int) ($assetRow['return_id'] ?? 0), $available)));
        $form['return_ids'] = array_values(array_filter($form['return_ids'], static fn (int $id): bool => $id > 0));
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'POST' && $preselectedDetailId > 0) {
        foreach ($available as $assetRow) {
            if ((int) ($assetRow['id'] ?? 0) === $preselectedDetailId) {
                $form['source_type'] = 'system';
                $form['return_id'] = (string) ($assetRow['return_id'] ?? '');
                $form['return_ids'] = [(int) ($assetRow['return_id'] ?? 0)];
                break;
            }
        }
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $preselectedLegacyAssetId > 0 && $preselectedSourceType === 'legacy') {
        $legacyAssetStmt = $db->prepare("SELECT id FROM legacy_assets WHERE id = ? AND is_active = 1 LIMIT 1");
        if ($legacyAssetStmt) {
            $legacyAssetStmt->bind_param('i', $preselectedLegacyAssetId);
            $legacyAssetStmt->execute();
            $legacyAsset = $legacyAssetStmt->get_result()->fetch_assoc();
            $legacyAssetStmt->close();
            if ($legacyAsset) {
                $form['source_type'] = 'legacy';
                $form['legacy_asset_id'] = (string) $preselectedLegacyAssetId;
            }
        }
    }

    $rowsSql = "
        SELECT
            dp.id,
            dp.system_reference,
            dp.source_type,
            dp.disposal_date,
            dp.disposal_type,
            dp.reason,
            dp.remarks,
            dp.official_receipt_no,
            dp.proceeds_amount,
            dp.carrying_amount_at_disposal,
            dp.gain_loss_on_disposal,
            dp.gain_loss_not_computed_reason,
            COALESCE(did.property_number, la.property_number) AS property_number,
            COALESCE(did.serial_no, la.serial_no) AS serial_no,
            COALESCE(poi.item_type, la.item_type) AS item_type,
            COALESCE(poi.item_description, la.item_description) AS item_description,
            COALESCE(c.classification_name, lc.classification_name) AS classification_name,
            COALESCE(c.classification_family, lc.classification_family) AS classification_family,
            COALESCE(d.document_no, 'Beginning Balance') AS document_no,
            COALESCE(d.document_type, 'legacy') AS document_type,
            o.office_name,
            e.first_name,
            e.middle_name,
            e.last_name,
            e.suffix_name,
            ap.first_name AS approved_first_name,
            ap.middle_name AS approved_middle_name,
            ap.last_name AS approved_last_name,
            ap.suffix_name AS approved_suffix_name
        FROM disposals dp
        LEFT JOIN distribution_item_details did ON did.id = dp.distribution_item_detail_id
        LEFT JOIN legacy_assets la ON la.id = dp.legacy_asset_id
        LEFT JOIN distribution_items di ON di.id = did.distribution_item_id
        LEFT JOIN distributions d ON d.id = di.distribution_id
        LEFT JOIN receiving_items ri ON ri.id = di.receiving_item_id
        LEFT JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
        LEFT JOIN classifications c ON c.id = poi.classification_id
        LEFT JOIN classifications lc ON lc.id = la.classification_id
        LEFT JOIN offices o ON o.id = COALESCE(did.current_office_id, d.office_id)
        LEFT JOIN employees e ON e.id = COALESCE(did.current_employee_id, d.employee_id)
        LEFT JOIN employees ap ON ap.id = dp.approved_by
        ORDER BY dp.disposal_date DESC, dp.id DESC
    ";
    $rowsResult = $db->query($rowsSql);
    if ($rowsResult) {
        $rows = $rowsResult->fetch_all(MYSQLI_ASSOC);
    }
}

$availableCount = count($available);
$recentCount = count($rows);
$equipmentAvailable = 0;
$semiAvailable = 0;
foreach ($available as $assetRow) {
    if (($assetRow['item_type'] ?? '') === 'equipment') {
        $equipmentAvailable++;
    } elseif (($assetRow['item_type'] ?? '') === 'semi_expendable') {
        $semiAvailable++;
    }
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<section class="row g-4 mx-0">
    <div class="col-12">
        <div class="card">
            <div class="card-body p-4">
                <div class="report-page-shell">
                    <div class="report-toolbar">
                        <div>
                            <div class="workbench-eyebrow">Asset lifecycle / disposal</div>
                            <h1 class="report-toolbar-title mb-1">Disposal Desk</h1>
                            <p class="report-toolbar-copy">Post only items from an approved IIRUP, IIRUSP, or WMR request. Returned property cannot be disposed directly from the Return Pool.</p>
                        </div>
                        <div class="report-toolbar-actions">
                            <?php if ($schemaReady): ?>
                                <a href="<?php echo h(base_url('modules/reports/wmr.php')); ?>" class="btn btn-outline-primary">Waste Materials Report</a>
                            <?php else: ?>
                                <span class="btn btn-outline-secondary disabled" aria-disabled="true">WMR requires migration 127</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($flash): ?>
                        <div class="alert alert-<?php echo $flash['type'] === 'success' ? 'success' : 'info'; ?>"><?php echo h($flash['message']); ?></div>
                    <?php endif; ?>
                    <?php if ($errors): ?>
                        <div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?php echo h($error); ?></div><?php endforeach; ?></div>
                    <?php endif; ?>

                    <div class="report-summary-grid">
                        <div class="report-summary-card">
                            <div class="report-summary-label">Available Assets</div>
                            <div class="report-summary-value"><?php echo number_format($availableCount); ?></div>
                            <div class="report-summary-note">Returned items in Supply Office still open for disposal posting.</div>
                        </div>
                        <div class="report-summary-card">
                            <div class="report-summary-label">Semi-Expendable</div>
                            <div class="report-summary-value"><?php echo number_format($semiAvailable); ?></div>
                            <div class="report-summary-note">Returned semi assets available for disposal.</div>
                        </div>
                        <div class="report-summary-card">
                            <div class="report-summary-label">Equipment</div>
                            <div class="report-summary-value"><?php echo number_format($equipmentAvailable); ?></div>
                            <div class="report-summary-note">Returned equipment assets available for disposal.</div>
                        </div>
                        <div class="report-summary-card">
                            <div class="report-summary-label">Recent Records</div>
                            <div class="report-summary-value"><?php echo number_format($recentCount); ?></div>
                            <div class="report-summary-note">Recorded disposal transactions in the module list.</div>
                        </div>
                    </div>

                    <div class="report-filter-card">
                        <h6 class="report-filter-title">Find Returned Items For Disposal</h6>
                        <form method="get" class="row g-3 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label">Inventory Type</label>
                                <select name="item_type" class="form-select">
                                    <option value="all" <?php echo $typeFilter === 'all' ? 'selected' : ''; ?>>All returned assets</option>
                                    <option value="semi_expendable" <?php echo $typeFilter === 'semi_expendable' ? 'selected' : ''; ?>>Semi-Expendable</option>
                                    <option value="equipment" <?php echo $typeFilter === 'equipment' ? 'selected' : ''; ?>>Equipment</option>
                                </select>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label">Search</label>
                                <input type="text" name="q" class="form-control" value="<?php echo h($search); ?>" placeholder="Return ref, property no., serial no., description, brand, model, or office">
                            </div>
                            <div class="col-md-2 d-flex gap-2">
                                <button type="submit" class="btn btn-primary w-100">Apply</button>
                                <a href="<?php echo base_url('modules/disposals/index.php'); ?>" class="btn btn-outline-secondary">Reset</a>
                            </div>
                        </form>
                    </div>

                    <?php if ($schemaReady): ?>
                    <div class="report-filter-card">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-2">
                            <div>
                                <h6 class="report-filter-title mb-1">Post Disposal (3 Steps)</h6>
                                <div class="text-muted small">Step 1: Choose source. Step 2: Select asset. Step 3: Complete disposal details and post.</div>
                            </div>
                        </div>
                        <form method="post" class="row g-3 align-items-end" id="disposalForm" data-submit-loading="1">
                            <input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>">
                            <input type="hidden" name="request_id" value="<?php echo h((string) $form['request_id']); ?>">
                            <div class="col-md-3">
                                <label class="form-label">Asset Source</label>
                                <select name="source_type" class="form-select" id="sourceTypeSelect">
                                    <option value="system" <?php echo $form['source_type'] === 'system' ? 'selected' : ''; ?>>Returned System Asset</option>
                                    <option value="legacy" <?php echo $form['source_type'] === 'legacy' ? 'selected' : ''; ?>>Legacy Asset (Beginning Balance)</option>
                                </select>
                                <div class="form-text">Pick where the asset record came from.</div>
                            </div>

                            <div class="col-md-9" id="systemAssetBlock">
                                <label class="form-label">Step 2: Returned Asset</label>
                                <select name="return_ids[]" id="returnIdSelect" class="form-select" multiple size="8">
                                    <option value="">Select returned asset</option>
                                    <?php foreach ($available as $asset): ?>
                                        <?php $assetLabel = disposal_asset_label($asset); ?>
                                        <option
                                            value="<?php echo (int) $asset['return_id']; ?>"
                                            data-return-ref="<?php echo h((string) ($asset['return_reference'] ?? '')); ?>"
                                            data-property="<?php echo h((string) ($asset['property_number'] ?? '')); ?>"
                                            data-serial="<?php echo h((string) ($asset['serial_no'] ?? '')); ?>"
                                            data-type="<?php echo h((string) ($asset['item_type'] ?? '')); ?>"
                                            data-label="<?php echo h($assetLabel); ?>"
                                            data-office="<?php echo h((string) ($asset['office_name'] ?? '')); ?>"
                                            data-return-date="<?php echo h(!empty($asset['return_date']) ? date('M d, Y', strtotime((string) $asset['return_date'])) : ''); ?>"
                                            <?php echo in_array((int) $asset['return_id'], $form['return_ids'], true) ? 'selected' : ''; ?>
                                        >
                                            <?php
                                            echo h(trim(implode(' | ', array_filter([
                                                $asset['return_reference'] ?? '',
                                                $asset['property_number'] ?? '',
                                                $assetLabel,
                                            ]))));
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Choose one or more returned assets to dispose. Use Ctrl/Command + click for multiple selection.</div>
                                <div id="selectedAssetPreview" class="border rounded-2 p-2 mt-2 bg-light-subtle small text-muted">No asset selected yet.</div>
                            </div>

                            <div class="col-md-9" id="legacyAssetBlock">
                                <label class="form-label">Step 2: Legacy Asset</label>
                                <?php if ($form['legacy_asset_id'] !== ''): ?>
                                    <input type="hidden" name="legacy_asset_id" value="<?php echo h($form['legacy_asset_id']); ?>">
                                    <input type="text" class="form-control" value="Legacy asset #<?php echo h($form['legacy_asset_id']); ?> selected from Asset Details" readonly>
                                <?php else: ?>
                                    <input type="number" name="legacy_asset_id" min="1" class="form-control" value="<?php echo h($form['legacy_asset_id']); ?>" placeholder="Enter legacy asset ID">
                                <?php endif; ?>
                                <div class="form-text">You can open Asset Details first, then click Dispose to auto-fill this field.</div>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label">Step 3: Disposal Date</label>
                                <input type="date" name="disposal_date" class="form-control" value="<?php echo h($form['disposal_date']); ?>" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Reason</label>
                                <select name="reason" class="form-select">
                                    <?php foreach ($reasonOptions as $reasonValue => $reasonLabel): ?>
                                        <option value="<?php echo h($reasonValue); ?>" <?php echo $form['reason'] === $reasonValue ? 'selected' : ''; ?>><?php echo h($reasonLabel); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Approved By</label>
                                <select name="approved_by" class="form-select">
                                    <option value="">Select approver</option>
                                    <?php foreach ($employees as $employee): ?>
                                        <option value="<?php echo (int) $employee['id']; ?>" <?php echo $form['approved_by'] === (string) $employee['id'] ? 'selected' : ''; ?>>
                                            <?php echo h(employee_display_name($employee)); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12"><h6 class="mb-0">Inspection and Appraisal</h6><div class="small text-muted">Required for unserviceable disposals before posting.</div></div>
                            <div class="col-md-3"><label class="form-label">Inspector / Committee</label><input type="text" name="inspection_committee" class="form-control" maxlength="200" value="<?php echo h($form['inspection_committee']); ?>"></div>
                            <div class="col-md-2"><label class="form-label">Inspection Date</label><input type="date" name="inspection_date" class="form-control" value="<?php echo h($form['inspection_date']); ?>"></div>
                            <div class="col-md-3"><label class="form-label">Condition</label><input type="text" name="inspection_condition" class="form-control" maxlength="200" value="<?php echo h($form['inspection_condition']); ?>"></div>
                            <div class="col-md-4"><label class="form-label">Findings</label><input type="text" name="inspection_findings" class="form-control" maxlength="4000" value="<?php echo h($form['inspection_findings']); ?>"></div>
                            <div class="col-md-3"><label class="form-label">Appraised Value</label><input type="number" name="appraised_value" class="form-control" min="0" step="0.01" value="<?php echo h($form['appraised_value']); ?>"></div>
                            <div class="col-md-3"><label class="form-label">Appraiser</label><input type="text" name="appraiser_name" class="form-control" maxlength="200" value="<?php echo h($form['appraiser_name']); ?>"></div>
                            <div class="col-md-2"><label class="form-label">Appraisal Date</label><input type="date" name="appraisal_date" class="form-control" value="<?php echo h($form['appraisal_date']); ?>"></div>
                            <div class="col-12"><h6 class="mb-0">Sale Proceeds and WMR (Optional)</h6></div>
                            <div class="col-md-3"><label class="form-label">Official Receipt No.</label><input type="text" name="official_receipt_no" class="form-control" maxlength="100" value="<?php echo h($form['official_receipt_no']); ?>"></div>
                            <div class="col-md-2"><label class="form-label">Proceeds Amount</label><input type="number" name="proceeds_amount" class="form-control" min="0" step="0.01" value="<?php echo h($form['proceeds_amount']); ?>"></div>
                            <div class="col-md-2"><label class="form-label">WMR Quantity</label><input type="number" name="wmr_quantity" class="form-control" min="0" step="0.001" value="<?php echo h($form['wmr_quantity']); ?>"></div>
                            <div class="col-md-2"><label class="form-label">WMR Unit</label><input type="text" name="wmr_unit" class="form-control" maxlength="50" value="<?php echo h($form['wmr_unit']); ?>"></div>
                            <div class="col-md-3"><label class="form-label">WMR Certified By (<?php echo h(get_system_setting($db, 'wmr_certified_by_title', 'Certified By')); ?>)</label><input type="text" name="wmr_certified_by" class="form-control" maxlength="200" value="<?php echo h($form['wmr_certified_by']); ?>"></div>
                            <div class="col-md-3"><label class="form-label">WMR Approved By (<?php echo h(get_system_setting($db, 'wmr_approved_by_title', 'University President')); ?>)</label><input type="text" name="wmr_approved_by" class="form-control" maxlength="200" value="<?php echo h($form['wmr_approved_by']); ?>"></div>
                            <div class="col-md-10">
                                <label class="form-label">Remarks</label>
                                <input type="text" name="remarks" class="form-control" value="<?php echo h($form['remarks']); ?>" placeholder="Optional disposal notes or basis">
                            </div>
                            <div class="col-md-2 d-grid">
                                <button class="btn btn-danger">Post Disposal</button>
                            </div>
                        </form>
                    </div>
                    <?php endif; ?>

                    <div class="report-table-card table-responsive mobile-table-frame">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th data-sort="ref">Reference <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                    <th data-sort="date">Date <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                    <th data-sort="asset">Asset <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                    <th data-sort="doc">Document <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                    <th data-sort="reason">Reason <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                    <th data-sort="approved">Approved By <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                    <th>OR / Proceeds</th>
                                    <th>Carrying Amount</th>
                                    <th>Gain / (Loss)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($rows): ?>
                                    <?php foreach ($rows as $row): ?>
                                        <tr>
                                            <td class="fw-semibold"><?php echo h($row['system_reference']); ?></td>
                                            <td><?php echo h(!empty($row['disposal_date']) ? date('M d, Y', strtotime((string) $row['disposal_date'])) : ''); ?></td>
                                            <td>
                                                <div class="fw-semibold d-flex align-items-center gap-2 flex-wrap">
                                                    <span><?php echo h($row['property_number'] ?? ''); ?></span>
                                                    <?php if (($row['source_type'] ?? 'system') === 'legacy'): ?>
                                                        <span class="badge text-bg-secondary">Legacy</span>
                                                    <?php else: ?>
                                                        <span class="badge text-bg-success">System</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div><?php echo h(disposal_asset_label($row)); ?></div>
                                                <?php if (!empty($row['serial_no'])): ?><div class="small text-muted"><?php echo h($row['serial_no']); ?></div><?php endif; ?>
                                            </td>
                                            <td><?php echo h(trim(implode(' / ', array_filter([$row['document_type'] ?? '', $row['document_no'] ?? ''])))); ?></td>
                                            <td>
                                                <div class="fw-semibold text-capitalize"><?php echo h((string) ($row['disposal_type'] ?? '')); ?></div>
                                                <div class="small"><?php echo h(disposal_reason_label($row['reason'] ?? '')); ?></div>
                                                <?php if (!empty($row['remarks'])): ?><div class="small text-muted"><?php echo h((string) $row['remarks']); ?></div><?php endif; ?>
                                            </td>
                                            <td><?php echo h(employee_display_name([
                                                'first_name' => $row['approved_first_name'] ?? '',
                                                'middle_name' => $row['approved_middle_name'] ?? '',
                                                'last_name' => $row['approved_last_name'] ?? '',
                                                'suffix_name' => $row['approved_suffix_name'] ?? '',
                                            ])); ?></td>
                                            <td><?php echo h((string) ($row['official_receipt_no'] ?? '')); ?><?php if ($row['proceeds_amount'] !== null): ?><div class="small"><?php echo h(number_format((float) $row['proceeds_amount'], 2)); ?></div><?php endif; ?></td>
                                            <td><?php if ($row['carrying_amount_at_disposal'] !== null): ?><?php echo h(number_format((float) $row['carrying_amount_at_disposal'], 2)); ?><?php elseif (!empty($row['gain_loss_not_computed_reason'])): ?>Not computed<div class="small text-muted"><?php echo h($row['gain_loss_not_computed_reason']); ?></div><?php else: ?>—<?php endif; ?></td>
                                            <td><?php if ($row['gain_loss_on_disposal'] !== null): ?><?php echo h(number_format((float) $row['gain_loss_on_disposal'], 2)); ?><?php elseif (!empty($row['gain_loss_not_computed_reason'])): ?>Not computed<div class="small text-muted"><?php echo h($row['gain_loss_not_computed_reason']); ?></div><?php else: ?>—<?php endif; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php elseif (!$schemaReady): ?>
                                    <tr><td colspan="9" class="text-center text-muted py-4">Disposal records are unavailable until the required database migration is applied.</td></tr>
                                <?php else: ?>
                                    <tr><td colspan="9" class="text-center text-muted py-4">No disposal records yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var sourceType = document.getElementById('sourceTypeSelect');
    var systemBlock = document.getElementById('systemAssetBlock');
    var legacyBlock = document.getElementById('legacyAssetBlock');
    var returnSelect = document.getElementById('returnIdSelect');
    var preview = document.getElementById('selectedAssetPreview');

    function setBlockVisibility() {
        var useLegacy = sourceType && sourceType.value === 'legacy';
        if (systemBlock) {
            systemBlock.style.display = useLegacy ? 'none' : '';
        }
        if (legacyBlock) {
            legacyBlock.style.display = useLegacy ? '' : 'none';
        }
        if (returnSelect) {
            returnSelect.required = !useLegacy;
        }
    }

    function updatePreview() {
        if (!preview || !returnSelect) {
            return;
        }

        var selectedOptions = Array.prototype.filter.call(returnSelect.options, function (opt) {
            return opt.selected && !!opt.value;
        });

        if (!selectedOptions.length) {
            preview.textContent = 'No asset selected yet.';
            return;
        }

        if (selectedOptions.length === 1) {
            var option = selectedOptions[0];
            var parts = [];
            var ref = option.getAttribute('data-return-ref') || '';
            var propertyNo = option.getAttribute('data-property') || '';
            var serialNo = option.getAttribute('data-serial') || '';
            var type = option.getAttribute('data-type') || '';
            var label = option.getAttribute('data-label') || '';
            var office = option.getAttribute('data-office') || '';
            var returnDate = option.getAttribute('data-return-date') || '';

            if (ref) parts.push('Return Ref: ' + ref);
            if (propertyNo) parts.push('Property No: ' + propertyNo);
            if (serialNo) parts.push('Serial: ' + serialNo);
            if (type) parts.push('Type: ' + type.replace('_', ' '));
            if (label) parts.push('Asset: ' + label);
            if (office) parts.push('Office: ' + office);
            if (returnDate) parts.push('Returned: ' + returnDate);

            preview.textContent = parts.join(' | ');
            return;
        }

        var previewLines = selectedOptions.slice(0, 4).map(function (option) {
            var propertyNo = option.getAttribute('data-property') || '';
            var label = option.getAttribute('data-label') || '';
            var ref = option.getAttribute('data-return-ref') || '';
            return [ref, propertyNo, label].filter(Boolean).join(' | ');
        });

        var text = selectedOptions.length + ' assets selected.';
        if (previewLines.length) {
            text += ' Preview: ' + previewLines.join(' || ');
        }
        if (selectedOptions.length > 4) {
            text += ' || +' + (selectedOptions.length - 4) + ' more';
        }
        preview.textContent = text;
    }

    if (sourceType) {
        sourceType.addEventListener('change', setBlockVisibility);
    }
    if (returnSelect) {
        returnSelect.addEventListener('change', updatePreview);
    }

    setBlockVisibility();
    updatePreview();
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

