<?php
require_once __DIR__ . '/../../app/config/init.php';
require_role('Administrator', 'Supply Officer', 'Property Officer');

$db = db();
$page_title = 'Disposal Requests';
$body_class = 'disposal-requests-workbench';
$errors = [];
$flash = get_flash();
$requestId = max((int) ($_GET['id'] ?? 0), (int) ($_POST['request_id'] ?? 0));
$preselectedReturnId = (int) ($_GET['return_id'] ?? 0);
$hasExplicitFormType = isset($_GET['form_type']);
$preselectedFormType = trim((string) ($_GET['form_type'] ?? 'iirup'));
if (!in_array($preselectedFormType, ['iirup', 'iirusp', 'wmr'], true)) {
    $preselectedFormType = 'iirup';
}
$formTypeSelection = $preselectedFormType;
$request = null;
$requestItems = [];
$availableReturns = [];
$requests = [];
$schemaReady = $db
    && schema_has_table($db, 'disposal_requests')
    && schema_has_table($db, 'disposal_request_items')
    && schema_has_column($db, 'disposal_request_items', 'accumulated_impairment_losses');
$supplyOfficeId = $db ? return_resolve_spmu_office_id($db) : 0;

function disposal_request_candidate(mysqli $db, int $returnId, int $supplyOfficeId): ?array
{
    $returnLock = $db->prepare("SELECT id FROM returns WHERE id = ? AND status = 'posted' LIMIT 1 FOR UPDATE");
    if (!$returnLock) {
        throw new RuntimeException('Unable to lock the returned asset for a disposal request.');
    }
    $returnLock->bind_param('i', $returnId);
    $returnLock->execute();
    $locked = $returnLock->get_result()->fetch_assoc();
    $returnLock->close();
    if (!$locked) {
        return null;
    }

    $sql = "
        SELECT rt.id AS return_id, rt.source_type, rt.distribution_item_detail_id, rt.legacy_asset_id,
               COALESCE(did.id, la.id) AS asset_id,
               COALESCE(poi.item_type, si.item_type, la.item_type) AS item_type,
               COALESCE(poi.item_description, si.item_description, la.item_description) AS item_description,
               COALESCE(did.property_number, la.property_number) AS property_number,
               COALESCE(did.serial_no, la.serial_no) AS serial_no
        FROM returns rt
        LEFT JOIN distribution_item_details did ON did.id = rt.distribution_item_detail_id
        LEFT JOIN legacy_assets la ON la.id = rt.legacy_asset_id
        LEFT JOIN distribution_items di ON di.id = did.distribution_item_id
        LEFT JOIN issuance_items ii ON ii.id = di.issuance_item_id
        LEFT JOIN stock_items si ON si.id = ii.stock_item_id
        LEFT JOIN receiving_items ri ON ri.id = COALESCE(di.receiving_item_id, si.receiving_item_id)
        LEFT JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
        WHERE rt.id = ? AND rt.status = 'posted'
          AND (
            (rt.source_type = 'system'
             AND did.current_office_id = ? AND did.is_distributed = 0
             AND COALESCE(did.is_disposed, 0) = 0
             AND rt.id = (SELECT MAX(rtx.id) FROM returns rtx WHERE rtx.source_type = 'system' AND rtx.status = 'posted' AND rtx.distribution_item_detail_id = rt.distribution_item_detail_id)
             AND NOT EXISTS (SELECT 1 FROM distribution_item_details issued_again WHERE issued_again.receiving_item_detail_id = did.receiving_item_detail_id AND issued_again.is_distributed = 1 AND issued_again.id <> did.id))
            OR
            (rt.source_type = 'legacy'
             AND la.is_active = 1 AND la.office_id = ?
             AND COALESCE(la.accountability_status, 'active') = 'for_reconciliation'
             AND rt.id = (SELECT MAX(rtx.id) FROM returns rtx WHERE rtx.source_type = 'legacy' AND rtx.status = 'posted' AND rtx.legacy_asset_id = rt.legacy_asset_id)
             AND NOT EXISTS (SELECT 1 FROM disposals dp WHERE dp.source_type = 'legacy' AND dp.legacy_asset_id = la.id AND dp.status = 'posted')
             AND NOT EXISTS (SELECT 1 FROM asset_transfers at WHERE at.source_type = 'legacy' AND at.legacy_asset_id = la.id AND at.status = 'posted' AND at.created_at > rt.created_at))
          )
          AND COALESCE(poi.item_type, si.item_type, la.item_type) IN ('equipment', 'semi_expendable')
        LIMIT 1
    ";
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Unable to validate the returned asset for a disposal request.');
    }
    $stmt->bind_param('iii', $returnId, $supplyOfficeId, $supplyOfficeId);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Unable to validate the returned asset for a disposal request.');
    }
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $row;
}

function disposal_request_item_rows(mysqli $db, int $id): array
{
    $stmt = $db->prepare("
        SELECT dri.id AS request_item_id, dri.return_id, dri.status AS item_status,
               dri.accumulated_impairment_losses,
               rt.source_type, rt.return_date,
               COALESCE(did.id, la.id) AS asset_id,
               COALESCE(did.property_number, la.property_number) AS property_number,
               COALESCE(did.serial_no, la.serial_no) AS serial_no,
               COALESCE(poi.item_type, si.item_type, la.item_type) AS item_type,
               COALESCE(poi.item_description, si.item_description, la.item_description) AS item_description,
               COALESCE(ri.unit_cost, NULLIF(la.unit_cost, 0), la.acquisition_cost / GREATEST(la.quantity, 1)) AS unit_cost,
               GREATEST(COALESCE(la.quantity, 1), 1) AS quantity
        FROM disposal_request_items dri
        INNER JOIN returns rt ON rt.id = dri.return_id
        LEFT JOIN distribution_item_details did ON did.id = rt.distribution_item_detail_id
        LEFT JOIN legacy_assets la ON la.id = rt.legacy_asset_id
        LEFT JOIN distribution_items di ON di.id = did.distribution_item_id
        LEFT JOIN issuance_items ii ON ii.id = di.issuance_item_id
        LEFT JOIN stock_items si ON si.id = ii.stock_item_id
        LEFT JOIN receiving_items ri ON ri.id = COALESCE(di.receiving_item_id, si.receiving_item_id)
        LEFT JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
        WHERE dri.disposal_request_id = ?
        ORDER BY rt.return_date, rt.id
    ");
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function disposal_request_draft_for_update(mysqli $db, int $id, int $userId, bool $isAdmin): ?array
{
    $stmt = $db->prepare("SELECT id, request_number, form_type, created_by FROM disposal_requests WHERE id = ? AND status = 'draft' AND (created_by = ? OR ? = 1) LIMIT 1 FOR UPDATE");
    if (!$stmt) {
        throw new RuntimeException('Unable to load the disposal request draft.');
    }
    $stmt->bind_param('iii', $id, $userId, $isAdmin);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Unable to load the disposal request draft.');
    }
    $draft = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    if (!$draft) {
        throw new RuntimeException('Only a draft created by you or an Administrator may be changed.');
    }
    return $draft;
}

function disposal_request_for_item_edit(mysqli $db, int $id, int $userId, bool $isAdmin): array
{
    $stmt = $db->prepare("SELECT id, request_number, form_type, status, created_by FROM disposal_requests WHERE id = ? AND status IN ('draft', 'pending_approval') AND (created_by = ? OR ? = 1) LIMIT 1 FOR UPDATE");
    if (!$stmt) {
        throw new RuntimeException('Unable to load the disposal request for editing.');
    }
    $stmt->bind_param('iii', $id, $userId, $isAdmin);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Unable to load the disposal request for editing.');
    }
    $request = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    if (!$request) {
        throw new RuntimeException('Only a draft or pending request created by you or an Administrator may be changed.');
    }
    return $request;
}

function disposal_request_validate_item_type(string $formType, array $candidate): void
{
    $candidateForm = disposal_request_form_type_for_item_type((string) ($candidate['item_type'] ?? ''));
    if ($candidateForm === null) {
        throw new RuntimeException('A selected return does not have a supported property type.');
    }
    if ($formType !== 'wmr' && $formType !== $candidateForm) {
        throw new RuntimeException('IIRUP accepts equipment only and IIRUSP accepts semi-expendable items only.');
    }
}

function disposal_request_assert_not_active(mysqli $db, int $returnId, int $exceptRequestId = 0): void
{
    $stmt = $db->prepare("SELECT dr.id FROM disposal_request_items dri INNER JOIN disposal_requests dr ON dr.id = dri.disposal_request_id WHERE dri.return_id = ? AND dr.status IN ('pending_approval', 'approved') AND dr.id <> ? LIMIT 1 FOR UPDATE");
    if (!$stmt) {
        throw new RuntimeException('Unable to check whether the return is already in an active disposal request.');
    }
    $stmt->bind_param('ii', $returnId, $exceptRequestId);
    $stmt->execute();
    $activeRequest = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($activeRequest) {
        throw new RuntimeException('This return is already held by a pending or approved disposal request.');
    }
}

if (!$db) {
    $errors[] = 'Unable to connect to the database.';
} elseif (!$schemaReady) {
    $errors[] = 'Database schema is outdated. Apply migrations 138 through 140 to enable disposal request balance fields.';
} elseif ($supplyOfficeId <= 0) {
    $errors[] = 'Configure the Supply Office before preparing a disposal request.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    if ($action === 'create_draft') {
        request_schema_enforce([
            'create_draft' => [
                'form_type' => ['type' => 'enum', 'enum' => ['iirup', 'iirusp', 'wmr'], 'required' => true],
                'return_id' => ['type' => 'int', 'min' => 1],
            ],
        ], 'action', false, 'create_draft');
    } elseif ($action === 'add_draft_item') {
        request_schema_enforce([
            'add_draft_item' => [
                'request_id' => ['type' => 'int', 'min' => 1, 'required' => true],
                'return_id' => ['type' => 'int', 'min' => 1, 'required' => true],
            ],
        ], 'action', false, 'add_draft_item');
    } elseif ($action === 'remove_draft_item') {
        request_schema_enforce([
            'remove_draft_item' => [
                'request_id' => ['type' => 'int', 'min' => 1, 'required' => true],
                'request_item_id' => ['type' => 'int', 'min' => 1, 'required' => true],
            ],
        ], 'action', false, 'remove_draft_item');
    } elseif ($action === 'save_iirusp_balances') {
        request_schema_enforce([
            'save_iirusp_balances' => [
                'request_id' => ['type' => 'int', 'min' => 1, 'required' => true],
                'request_item_id' => ['type' => 'int', 'min' => 1, 'required' => true],
                'accumulated_impairment_losses' => ['type' => 'float', 'min' => 0, 'max' => 999999999999.99, 'required' => true],
            ],
        ], 'action', false, 'save_iirusp_balances');
    } elseif (in_array($action, ['submit_draft', 'cancel_draft'], true)) {
        request_schema_enforce([
            'submit_draft' => ['request_id' => ['type' => 'int', 'min' => 1, 'required' => true]],
            'cancel_draft' => ['request_id' => ['type' => 'int', 'min' => 1, 'required' => true]],
        ], 'action', false, $action);
    } elseif ($action === 'record_approval') {
        request_schema_enforce([
            'record_approval' => [
                'request_id' => ['type' => 'int', 'min' => 1, 'required' => true],
                'decision' => ['type' => 'enum', 'enum' => ['approved', 'rejected'], 'required' => true],
                'approval_reference' => ['type' => 'string', 'max' => 180],
                'approval_remarks' => ['type' => 'string', 'max' => 2000],
            ],
        ], 'action', false, 'record_approval');
    } elseif ($action === 'cancel_request') {
        request_schema_enforce([
            'cancel_request' => ['request_id' => ['type' => 'int', 'min' => 1, 'required' => true]],
        ], 'action', false, 'cancel_request');
    } elseif ($action === 'delete_draft') {
        request_schema_enforce([
            'delete_draft' => ['request_id' => ['type' => 'int', 'min' => 1, 'required' => true]],
        ], 'action', false, 'delete_draft');
    } else {
        request_schema_enforce(['action' => ['type' => 'enum', 'enum' => ['create_draft', 'add_draft_item', 'remove_draft_item', 'save_iirusp_balances', 'submit_draft', 'cancel_draft', 'record_approval', 'cancel_request', 'delete_draft'], 'required' => true]]);
    }

    if (!csrf_verify()) {
        $errors[] = 'Invalid CSRF token.';
    }

    if (!$errors && $action === 'create_draft') {
        $formType = trim((string) ($_POST['form_type'] ?? ''));
        $selectedReturnId = (int) ($_POST['return_id'] ?? 0);
        $formTypeSelection = $formType;
        $db->begin_transaction();
        try {
            $candidate = null;
            if ($selectedReturnId > 0) {
                $candidate = disposal_request_candidate($db, $selectedReturnId, $supplyOfficeId);
                if (!$candidate) {
                    throw new RuntimeException('The selected return is no longer eligible in the Supply Pool. Refresh and try again.');
                }
                disposal_request_validate_item_type($formType, $candidate);
                disposal_request_assert_not_active($db, $selectedReturnId);
            }
            $signatoryValues = inventory_report_signatory_defaults();
            foreach ($signatoryValues as $key => $default) {
                $signatoryValues[$key] = get_system_setting($db, $key, $default);
            }
            $requesterTitle = trim((string) $signatoryValues[$formType . '_requester_title']);
            $requesterName = trim((string) $signatoryValues[$formType . '_requester_name']);
            $snapshot = json_encode($signatoryValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($snapshot)) {
                throw new RuntimeException('Unable to snapshot disposal request signatories.');
            }
            $temporaryNumber = 'DRAFT-' . bin2hex(random_bytes(8));
            $createdBy = (int) current_user_id();
            $stmt = $db->prepare("INSERT INTO disposal_requests (request_number, form_type, status, requested_by_title, requested_by_name, signatories_snapshot, created_by) VALUES (?, ?, 'draft', ?, ?, ?, ?)");
            if (!$stmt) {
                throw new RuntimeException('Unable to create the disposal request draft.');
            }
            $stmt->bind_param('sssssi', $temporaryNumber, $formType, $requesterTitle, $requesterName, $snapshot, $createdBy);
            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('Unable to create the disposal request draft.');
            }
            $newRequestId = (int) $db->insert_id;
            $stmt->close();
            $requestNumber = strtoupper($formType) . '-' . date('Y') . '-' . str_pad((string) $newRequestId, 6, '0', STR_PAD_LEFT);
            $stmt = $db->prepare("UPDATE disposal_requests SET request_number = ? WHERE id = ? AND status = 'draft'");
            if (!$stmt) {
                throw new RuntimeException('Unable to assign the disposal request number.');
            }
            $stmt->bind_param('si', $requestNumber, $newRequestId);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                $stmt->close();
                throw new RuntimeException('Unable to assign the disposal request number.');
            }
            $stmt->close();
            if ($candidate) {
                $itemInsert = $db->prepare("INSERT INTO disposal_request_items (disposal_request_id, return_id, status) VALUES (?, ?, 'draft')");
                if (!$itemInsert) {
                    throw new RuntimeException('Unable to add the selected return to the draft.');
                }
                $itemInsert->bind_param('ii', $newRequestId, $selectedReturnId);
                if (!$itemInsert->execute()) {
                    $itemInsert->close();
                    throw new RuntimeException('Unable to add the selected return to the draft.');
                }
                $itemInsert->close();
            }
            if (!write_audit_log($db, [
                'action' => 'create', 'table_name' => 'disposal_requests', 'record_id' => $newRequestId,
                'module_name' => 'disposals', 'record_type' => 'disposal_request', 'action_name' => 'create_disposal_request_draft',
                'new_values' => ['request_number' => $requestNumber, 'form_type' => $formType, 'return_id' => $selectedReturnId ?: null, 'status' => 'draft'],
                'description' => 'Created a disposal request draft; returned assets remain available in the Supply Pool.',
            ])) {
                throw new RuntimeException('Unable to write the disposal request audit log.');
            }
            $db->commit();
            set_flash('success', $requestNumber . ' draft saved. Add items one at a time; they remain available in the Return Pool until submission.');
            redirect('modules/disposals/requests.php?id=' . $newRequestId);
        } catch (Throwable $e) {
            $db->rollback();
            $errors[] = $e->getMessage();
        }
    } elseif (!$errors && $action === 'add_draft_item') {
        $id = (int) ($_POST['request_id'] ?? 0);
        $selectedReturnId = (int) ($_POST['return_id'] ?? 0);
        $userId = (int) current_user_id();
        $isAdmin = current_user_role() === 'Administrator';
        $db->begin_transaction();
        try {
            $draft = disposal_request_for_item_edit($db, $id, $userId, $isAdmin);
            $candidate = disposal_request_candidate($db, $selectedReturnId, $supplyOfficeId);
            if (!$candidate) {
                throw new RuntimeException('This return is no longer eligible in the Supply Pool. Refresh and try again.');
            }
            disposal_request_validate_item_type((string) $draft['form_type'], $candidate);
            disposal_request_assert_not_active($db, $selectedReturnId, $id);
            $duplicate = $db->prepare('SELECT id FROM disposal_request_items WHERE disposal_request_id = ? AND return_id = ? LIMIT 1 FOR UPDATE');
            if (!$duplicate) {
                throw new RuntimeException('Unable to check the draft item list.');
            }
            $duplicate->bind_param('ii', $id, $selectedReturnId);
            $duplicate->execute();
            $alreadyAdded = $duplicate->get_result()->fetch_assoc();
            $duplicate->close();
            if ($alreadyAdded) {
                throw new RuntimeException('This return is already listed in the request.');
            }
            $itemStatus = ($draft['status'] ?? '') === 'pending_approval' ? 'pending_disposal' : 'draft';
            $stmt = $db->prepare('INSERT INTO disposal_request_items (disposal_request_id, return_id, status) VALUES (?, ?, ?)');
            if (!$stmt) {
                throw new RuntimeException('Unable to add the item to the request.');
            }
            $stmt->bind_param('iis', $id, $selectedReturnId, $itemStatus);
            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('Unable to add the item to the request.');
            }
            $requestItemId = (int) $db->insert_id;
            $stmt->close();
            if (!write_audit_log($db, [
                'action' => 'create', 'table_name' => 'disposal_request_items', 'record_id' => $requestItemId,
                'module_name' => 'disposals', 'record_type' => 'disposal_request_item', 'action_name' => 'add_disposal_request_item',
                'new_values' => ['disposal_request_id' => $id, 'return_id' => $selectedReturnId, 'status' => $itemStatus],
                'description' => 'Added one returned asset to a disposal request; it remains available in the Supply Pool until approval.',
            ])) {
                throw new RuntimeException('Unable to write the draft item audit log.');
            }
            $db->commit();
            set_flash('success', 'One item added to the request.');
            redirect('modules/disposals/requests.php?id=' . $id);
        } catch (Throwable $e) {
            $db->rollback();
            $errors[] = $e->getMessage();
        }
    } elseif (!$errors && $action === 'save_iirusp_balances') {
        $id = (int) ($_POST['request_id'] ?? 0);
        $requestItemId = (int) ($_POST['request_item_id'] ?? 0);
        $accumulatedImpairmentLosses = round((float) ($_POST['accumulated_impairment_losses'] ?? 0), 2);
        $userId = (int) current_user_id();
        $isAdmin = current_user_role() === 'Administrator';
        $db->begin_transaction();
        try {
            $draft = disposal_request_for_item_edit($db, $id, $userId, $isAdmin);
            if (($draft['form_type'] ?? '') !== 'iirusp') {
                throw new RuntimeException('Accounting balances can only be entered on an IIRUSP request.');
            }
            $itemRow = null;
            foreach (disposal_request_item_rows($db, $id) as $candidateRow) {
                if ((int) ($candidateRow['request_item_id'] ?? 0) === $requestItemId
                    && ($candidateRow['item_status'] ?? '') === (($draft['status'] ?? '') === 'pending_approval' ? 'pending_disposal' : 'draft')
                    && ($candidateRow['item_type'] ?? '') === 'semi_expendable') {
                    $itemRow = $candidateRow;
                    break;
                }
            }
            if (!$itemRow) {
                throw new RuntimeException('The IIRUSP item could not be found or is no longer editable.');
            }
            $totalCost = (float) ($itemRow['unit_cost'] ?? 0) * max(1, (int) ($itemRow['quantity'] ?? 1));
            if ($accumulatedImpairmentLosses > $totalCost + 0.005) {
                throw new RuntimeException('Accumulated impairment losses cannot exceed the item total cost.');
            }
            $stmt = $db->prepare("UPDATE disposal_request_items SET accumulated_impairment_losses = ? WHERE id = ? AND disposal_request_id = ? AND status IN ('draft', 'pending_disposal')");
            if (!$stmt) {
                throw new RuntimeException('Unable to save the IIRUSP accounting balances.');
            }
            $stmt->bind_param('dii', $accumulatedImpairmentLosses, $requestItemId, $id);
            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('Unable to save the IIRUSP accounting balances.');
            }
            $stmt->close();
            if (!write_audit_log($db, [
                'action' => 'update', 'table_name' => 'disposal_request_items', 'record_id' => $requestItemId,
                'module_name' => 'disposals', 'record_type' => 'disposal_request_item', 'action_name' => 'save_iirusp_accounting_balances',
                'old_values' => ['accumulated_impairment_losses' => (float) ($itemRow['accumulated_impairment_losses'] ?? 0)],
                'new_values' => ['accumulated_impairment_losses' => $accumulatedImpairmentLosses],
                'description' => 'Updated accumulated impairment balance on an IIRUSP request item.',
            ])) {
                throw new RuntimeException('Unable to write the IIRUSP balance audit log.');
            }
            $db->commit();
            set_flash('success', 'IIRUSP accounting balances saved.');
            redirect('modules/disposals/requests.php?id=' . $id);
        } catch (Throwable $e) {
            $db->rollback();
            $errors[] = $e->getMessage();
        }
    } elseif (!$errors && $action === 'remove_draft_item') {
        $id = (int) ($_POST['request_id'] ?? 0);
        $requestItemId = (int) ($_POST['request_item_id'] ?? 0);
        $userId = (int) current_user_id();
        $isAdmin = current_user_role() === 'Administrator';
        $db->begin_transaction();
        try {
            $editableRequest = disposal_request_for_item_edit($db, $id, $userId, $isAdmin);
            $itemStatus = ($editableRequest['status'] ?? '') === 'pending_approval' ? 'pending_disposal' : 'draft';
            $stmt = $db->prepare('DELETE FROM disposal_request_items WHERE id = ? AND disposal_request_id = ? AND status = ?');
            if (!$stmt) {
                throw new RuntimeException('Unable to remove the item from the draft.');
            }
            $stmt->bind_param('iis', $requestItemId, $id, $itemStatus);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                $stmt->close();
                throw new RuntimeException('The draft item could not be found or was already changed.');
            }
            $stmt->close();
            if (!write_audit_log($db, [
                'action' => 'delete', 'table_name' => 'disposal_request_items', 'record_id' => $requestItemId,
                'module_name' => 'disposals', 'record_type' => 'disposal_request_item', 'action_name' => 'remove_disposal_request_item',
                'new_values' => ['disposal_request_id' => $id],
                'description' => 'Removed one item from a disposal request; the asset remains available in the Supply Pool.',
            ])) {
                throw new RuntimeException('Unable to write the draft item audit log.');
            }
            $db->commit();
            set_flash('success', 'Item removed from the request.');
            redirect('modules/disposals/requests.php?id=' . $id);
        } catch (Throwable $e) {
            $db->rollback();
            $errors[] = $e->getMessage();
        }
    } elseif (!$errors && $action === 'submit_draft') {
        $id = (int) ($_POST['request_id'] ?? 0);
        $userId = (int) current_user_id();
        $isAdmin = current_user_role() === 'Administrator';
        $db->begin_transaction();
        try {
            $draft = disposal_request_draft_for_update($db, $id, $userId, $isAdmin);
            $stmt = $db->prepare("SELECT return_id FROM disposal_request_items WHERE disposal_request_id = ? AND status = 'draft' ORDER BY id FOR UPDATE");
            if (!$stmt) {
                throw new RuntimeException('Unable to load the saved draft items.');
            }
            $stmt->bind_param('i', $id);
            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('Unable to load the saved draft items.');
            }
            $draftItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            if (!$draftItems) {
                throw new RuntimeException('Add at least one eligible returned asset before submitting this draft.');
            }
            foreach ($draftItems as $draftItem) {
                $returnId = (int) $draftItem['return_id'];
                $candidate = disposal_request_candidate($db, $returnId, $supplyOfficeId);
                if (!$candidate) {
                    throw new RuntimeException('Return #' . $returnId . ' is no longer eligible in the Supply Pool. Remove it from the draft and try again.');
                }
                disposal_request_validate_item_type((string) $draft['form_type'], $candidate);
                disposal_request_assert_not_active($db, $returnId);
            }
            $stmt = $db->prepare("UPDATE disposal_request_items SET status = 'pending_disposal' WHERE disposal_request_id = ? AND status = 'draft'");
            if (!$stmt) {
                throw new RuntimeException('Unable to submit the saved draft items.');
            }
            $stmt->bind_param('i', $id);
            if (!$stmt->execute() || $stmt->affected_rows !== count($draftItems)) {
                $stmt->close();
                throw new RuntimeException('The draft items changed before submission. Refresh and try again.');
            }
            $stmt->close();
            $stmt = $db->prepare("UPDATE disposal_requests SET status = 'pending_approval' WHERE id = ? AND status = 'draft'");
            if (!$stmt) {
                throw new RuntimeException('Unable to submit the disposal request.');
            }
            $stmt->bind_param('i', $id);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                $stmt->close();
                throw new RuntimeException('The draft has already changed. Refresh and try again.');
            }
            $stmt->close();
            if (!write_audit_log($db, [
                'action' => 'update', 'table_name' => 'disposal_requests', 'record_id' => $id,
                'module_name' => 'disposals', 'record_type' => 'disposal_request', 'action_name' => 'submit_disposal_request_draft',
                'new_values' => ['status' => 'pending_approval', 'item_count' => count($draftItems)],
                'description' => 'Submitted a disposal request draft for paper approval after rechecking its items.',
            ])) {
                throw new RuntimeException('Unable to write the draft submission audit log.');
            }
            $db->commit();
            set_flash('success', 'Draft submitted for paper approval. Its items are now held pending the approval decision.');
            redirect('modules/disposals/requests.php?id=' . $id);
        } catch (Throwable $e) {
            $db->rollback();
            $errors[] = $e->getMessage();
        }
    } elseif (!$errors && $action === 'cancel_draft') {
        $id = (int) ($_POST['request_id'] ?? 0);
        $userId = (int) current_user_id();
        $isAdmin = current_user_role() === 'Administrator';
        $db->begin_transaction();
        try {
            $draft = disposal_request_draft_for_update($db, $id, $userId, $isAdmin);
            $stmt = $db->prepare("UPDATE disposal_requests SET status = 'cancelled' WHERE id = ? AND status = 'draft'");
            if (!$stmt) {
                throw new RuntimeException('Unable to cancel the disposal request draft.');
            }
            $stmt->bind_param('i', $id);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                $stmt->close();
                throw new RuntimeException('The draft has already changed. Refresh and try again.');
            }
            $stmt->close();
            if (!write_audit_log($db, [
                'action' => 'update', 'table_name' => 'disposal_requests', 'record_id' => $id,
                'module_name' => 'disposals', 'record_type' => 'disposal_request', 'action_name' => 'cancel_disposal_request_draft',
                'new_values' => ['request_number' => $draft['request_number'], 'status' => 'cancelled'],
                'description' => 'Cancelled an unsubmitted disposal request draft; its assets remain available in the Supply Pool.',
            ])) {
                throw new RuntimeException('Unable to write the draft cancellation audit log.');
            }
            $db->commit();
            set_flash('success', 'Draft cancelled. Its items remain available in the Return Pool.');
            redirect('modules/disposals/requests.php?id=' . $id);
        } catch (Throwable $e) {
            $db->rollback();
            $errors[] = $e->getMessage();
        }
    } elseif (!$errors && $action === 'record_approval') {
        if (current_user_role() !== 'Administrator') {
            $errors[] = 'Only an Administrator may record the paper approval decision.';
        } else {
            $id = (int) ($_POST['request_id'] ?? 0);
            $decision = trim((string) ($_POST['decision'] ?? ''));
            $reference = trim((string) ($_POST['approval_reference'] ?? ''));
            $remarks = trim((string) ($_POST['approval_remarks'] ?? ''));
            if ($decision === 'approved' && $reference === '') {
                $errors[] = 'Enter the signed approval document or reference before recording approval.';
            }
            if (!$errors) {
                $recorderId = (int) current_user_id();
                $db->begin_transaction();
                try {
                    $stmt = $db->prepare("UPDATE disposal_requests SET status = ?, approval_reference = NULLIF(?, ''), approval_remarks = NULLIF(?, ''), approval_recorded_by = ?, approval_recorded_at = NOW(), decision_recorded_by = ?, decision_recorded_at = NOW() WHERE id = ? AND status = 'pending_approval'");
                    if (!$stmt) {
                        throw new RuntimeException('Unable to record the approval decision.');
                    }
                    $stmt->bind_param('sssiii', $decision, $reference, $remarks, $recorderId, $recorderId, $id);
                    if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                        $stmt->close();
                        throw new RuntimeException('Only a pending request can receive an approval decision.');
                    }
                    $stmt->close();
                    if (!write_audit_log($db, [
                        'action' => 'update',
                        'table_name' => 'disposal_requests',
                        'record_id' => $id,
                        'module_name' => 'disposals',
                        'record_type' => 'disposal_request',
                        'action_name' => 'record_disposal_request_decision',
                        'new_values' => ['status' => $decision, 'approval_reference' => $reference, 'approval_remarks' => $remarks],
                        'description' => 'Recorded paper approval decision for disposal request.',
                    ])) {
                        throw new RuntimeException('Unable to write the approval audit log.');
                    }
                    $db->commit();
                    set_flash('success', 'Paper approval decision recorded.');
                    redirect('modules/disposals/requests.php?id=' . $id);
                } catch (Throwable $e) {
                    $db->rollback();
                    $errors[] = $e->getMessage();
                }
            }
        }
    } elseif (!$errors && $action === 'cancel_request') {
        $id = (int) ($_POST['request_id'] ?? 0);
        $userId = (int) current_user_id();
        $db->begin_transaction();
        $stmt = $db->prepare("UPDATE disposal_requests SET status = 'cancelled', decision_recorded_by = ?, decision_recorded_at = NOW() WHERE id = ? AND status = 'pending_approval' AND (created_by = ? OR ? = 1)");
        $isAdmin = current_user_role() === 'Administrator' ? 1 : 0;
        if (!$stmt) {
            $db->rollback();
            $errors[] = 'Unable to cancel the disposal request.';
        } else {
            $stmt->bind_param('iiii', $userId, $id, $userId, $isAdmin);
            $stmt->execute();
            $changed = $stmt->affected_rows;
            $stmt->close();
            if ($changed !== 1) {
                $db->rollback();
                $errors[] = 'Only a pending request created by you or an Administrator may be cancelled.';
            } elseif (!write_audit_log($db, [
                'action' => 'update',
                'table_name' => 'disposal_requests',
                'record_id' => $id,
                'module_name' => 'disposals',
                'record_type' => 'disposal_request',
                'action_name' => 'cancel_disposal_request',
                'new_values' => ['status' => 'cancelled'],
                'description' => 'Cancelled a pending disposal request; returned assets remain in the Return Pool.',
            ])) {
                $db->rollback();
                $errors[] = 'Unable to write the cancellation audit log.';
            } else {
                $db->commit();
                set_flash('success', 'Request cancelled. Its assets remain in the Return Pool.');
                redirect('modules/disposals/requests.php?id=' . $id);
            }
        }
    } elseif (!$errors && $action === 'delete_draft') {
        if (current_user_role() !== 'Administrator') {
            $errors[] = 'Only an Administrator may delete a disposal request draft.';
        } else {
            $id = (int) ($_POST['request_id'] ?? 0);
            $db->begin_transaction();
            try {
                $stmt = $db->prepare("SELECT id, request_number, form_type FROM disposal_requests WHERE id = ? AND status = 'draft' LIMIT 1 FOR UPDATE");
                if (!$stmt) {
                    throw new RuntimeException('Unable to load the disposal request draft.');
                }
                $stmt->bind_param('i', $id);
                if (!$stmt->execute()) {
                    $stmt->close();
                    throw new RuntimeException('Unable to load the disposal request draft.');
                }
                $draft = $stmt->get_result()->fetch_assoc() ?: null;
                $stmt->close();
                if (!$draft) {
                    throw new RuntimeException('Only an existing draft may be deleted. Submitted, approved, or cancelled requests cannot be deleted.');
                }

                $countStmt = $db->prepare('SELECT COUNT(*) AS item_count FROM disposal_request_items WHERE disposal_request_id = ?');
                if (!$countStmt) {
                    throw new RuntimeException('Unable to count the draft items.');
                }
                $countStmt->bind_param('i', $id);
                $countStmt->execute();
                $itemCount = (int) ($countStmt->get_result()->fetch_assoc()['item_count'] ?? 0);
                $countStmt->close();

                $itemStmt = $db->prepare('DELETE FROM disposal_request_items WHERE disposal_request_id = ? AND status = \'draft\'');
                if (!$itemStmt) {
                    throw new RuntimeException('Unable to remove the draft items.');
                }
                $itemStmt->bind_param('i', $id);
                if (!$itemStmt->execute()) {
                    $itemStmt->close();
                    throw new RuntimeException('Unable to remove the draft items.');
                }
                $itemStmt->close();

                $deleteStmt = $db->prepare("DELETE FROM disposal_requests WHERE id = ? AND status = 'draft'");
                if (!$deleteStmt) {
                    throw new RuntimeException('Unable to delete the disposal request draft.');
                }
                $deleteStmt->bind_param('i', $id);
                if (!$deleteStmt->execute() || $deleteStmt->affected_rows !== 1) {
                    $deleteStmt->close();
                    throw new RuntimeException('The draft has already changed. Refresh and try again.');
                }
                $deleteStmt->close();

                if (!write_audit_log($db, [
                    'action' => 'delete', 'table_name' => 'disposal_requests', 'record_id' => $id,
                    'module_name' => 'disposals', 'record_type' => 'disposal_request', 'action_name' => 'delete_disposal_request_draft',
                    'old_values' => ['request_number' => $draft['request_number'], 'form_type' => $draft['form_type'], 'status' => 'draft', 'item_count' => $itemCount],
                    'description' => 'Administrator deleted an unsubmitted disposal request draft; its assets remain available in the Supply Pool.',
                ])) {
                    throw new RuntimeException('Unable to write the draft deletion audit log.');
                }
                $db->commit();
                set_flash('success', $draft['request_number'] . ' draft deleted. Its items remain available in the Return Pool.');
                redirect('modules/disposals/requests.php');
            } catch (Throwable $e) {
                $db->rollback();
                $errors[] = $e->getMessage();
            }
        }
    }
}

if ($schemaReady) {
    if ($requestId > 0) {
        $stmt = $db->prepare('SELECT dr.*, u.full_name AS approval_recorder_name FROM disposal_requests dr LEFT JOIN users u ON u.id = dr.approval_recorded_by WHERE dr.id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $requestId);
            $stmt->execute();
            $request = $stmt->get_result()->fetch_assoc() ?: null;
            $stmt->close();
            if ($request) {
                $requestItems = disposal_request_item_rows($db, $requestId);
            } else {
                $errors[] = 'Disposal request not found.';
            }
        }
    }

    $availableSql = "
        SELECT rt.id AS return_id, 'system' AS source_type, rt.return_date, did.property_number, did.serial_no,
               COALESCE(poi.item_type, si.item_type) AS item_type,
               COALESCE(poi.item_description, si.item_description) AS item_description
        FROM returns rt
        INNER JOIN distribution_item_details did ON did.id = rt.distribution_item_detail_id
        INNER JOIN distribution_items di ON di.id = did.distribution_item_id
        LEFT JOIN issuance_items ii ON ii.id = di.issuance_item_id
        LEFT JOIN stock_items si ON si.id = ii.stock_item_id
        LEFT JOIN receiving_items ri ON ri.id = COALESCE(di.receiving_item_id, si.receiving_item_id)
        LEFT JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
        WHERE rt.source_type = 'system' AND rt.status = 'posted' AND did.current_office_id = ?
          AND did.is_distributed = 0 AND COALESCE(did.is_disposed, 0) = 0
          AND rt.id = (SELECT MAX(rtx.id) FROM returns rtx WHERE rtx.source_type = 'system' AND rtx.status = 'posted' AND rtx.distribution_item_detail_id = rt.distribution_item_detail_id)
          AND COALESCE(poi.item_type, si.item_type) IN ('equipment', 'semi_expendable')
          AND NOT EXISTS (SELECT 1 FROM distribution_item_details issued_again WHERE issued_again.receiving_item_detail_id = did.receiving_item_detail_id AND issued_again.is_distributed = 1 AND issued_again.id <> did.id)
          AND NOT EXISTS (SELECT 1 FROM disposal_request_items dri INNER JOIN disposal_requests dr ON dr.id = dri.disposal_request_id WHERE dri.return_id = rt.id AND dr.status IN ('pending_approval', 'approved'))
        UNION ALL
        SELECT rt.id AS return_id, 'legacy' AS source_type, rt.return_date, la.property_number, la.serial_no,
               la.item_type, la.item_description
        FROM returns rt INNER JOIN legacy_assets la ON la.id = rt.legacy_asset_id
        WHERE rt.source_type = 'legacy' AND rt.status = 'posted' AND la.is_active = 1 AND la.office_id = ?
          AND COALESCE(la.accountability_status, 'active') = 'for_reconciliation'
          AND rt.id = (SELECT MAX(rtx.id) FROM returns rtx WHERE rtx.source_type = 'legacy' AND rtx.status = 'posted' AND rtx.legacy_asset_id = rt.legacy_asset_id)
          AND la.item_type IN ('equipment', 'semi_expendable')
          AND NOT EXISTS (SELECT 1 FROM disposals dp WHERE dp.source_type = 'legacy' AND dp.legacy_asset_id = la.id AND dp.status = 'posted')
          AND NOT EXISTS (SELECT 1 FROM asset_transfers at WHERE at.source_type = 'legacy' AND at.legacy_asset_id = la.id AND at.status = 'posted' AND at.created_at > rt.created_at)
          AND NOT EXISTS (SELECT 1 FROM disposal_request_items dri INNER JOIN disposal_requests dr ON dr.id = dri.disposal_request_id WHERE dri.return_id = rt.id AND dr.status IN ('pending_approval', 'approved'))
        ORDER BY return_date DESC, property_number ASC
    ";
    $stmt = $db->prepare($availableSql);
    if ($stmt) {
        $stmt->bind_param('ii', $supplyOfficeId, $supplyOfficeId);
        $stmt->execute();
        $availableReturns = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }

    if (!$request && $preselectedReturnId > 0 && !$hasExplicitFormType) {
        foreach ($availableReturns as $asset) {
            if ((int) ($asset['return_id'] ?? 0) === $preselectedReturnId) {
                $formTypeSelection = disposal_request_form_type_for_item_type((string) ($asset['item_type'] ?? '')) ?? $formTypeSelection;
                break;
            }
        }
    }

    if ($request && in_array(($request['status'] ?? ''), ['draft', 'pending_approval'], true)) {
        $draftReturnIds = array_fill_keys(array_map('intval', array_column($requestItems, 'return_id')), true);
        $availableReturns = array_values(array_filter($availableReturns, static function (array $asset) use ($draftReturnIds, $request): bool {
            $returnId = (int) ($asset['return_id'] ?? 0);
            if (isset($draftReturnIds[$returnId])) {
                return false;
            }
            if (($request['form_type'] ?? '') === 'wmr') {
                return true;
            }
            return disposal_request_form_type_for_item_type((string) ($asset['item_type'] ?? '')) === ($request['form_type'] ?? '');
        }));
    }

    $requestResult = $db->query("SELECT dr.id, dr.request_number, dr.form_type, dr.status, dr.created_at, dr.requested_by_name, COUNT(dri.id) AS item_count FROM disposal_requests dr LEFT JOIN disposal_request_items dri ON dri.disposal_request_id = dr.id GROUP BY dr.id ORDER BY dr.created_at DESC LIMIT 100");
    if ($requestResult) {
        $requests = $requestResult->fetch_all(MYSQLI_ASSOC);
    }
}

$suppress_standard_page_header = true;
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<section class="row g-4 page-section mx-0"><div class="col-12"><div class="card"><div class="card-body p-4">
    <div class="workspace-header mb-4"><div class="workspace-header-copy"><h1 class="page-title h3 fw-bold mb-1">Disposal Requests</h1><p class="text-muted mb-0">Prepare IIRUP, IIRUSP, or separate WMR paperwork and record paper approval here. This does not post a disposal.</p></div><div class="workspace-actions"><a class="btn btn-outline-secondary" href="<?php echo h(base_url('modules/returns/index.php?tab=supply-pool')); ?>">Return Pool</a></div></div>
    <?php if ($flash): ?><div class="alert alert-<?php echo h($flash['type']); ?>"><?php echo h($flash['message']); ?></div><?php endif; ?>
    <?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?php echo h($error); ?></div><?php endforeach; ?></div><?php endif; ?>
    <?php if ($request): ?>
        <?php
        $snapshot = json_decode((string) ($request['signatories_snapshot'] ?? ''), true);
        $snapshot = is_array($snapshot) ? inventory_report_signatory_values($snapshot) : inventory_report_signatory_defaults();
        $requestStatus = (string) ($request['status'] ?? '');
        $requestFormType = (string) ($request['form_type'] ?? '');
        $requestReport = $requestFormType === 'iirup' ? 'iirup' : ($requestFormType === 'iirusp' ? 'iirusp' : 'wmr');
        $canEditDraft = $requestStatus === 'draft' && ((int) ($request['created_by'] ?? 0) === (int) current_user_id() || current_user_role() === 'Administrator');
        $canEditItems = in_array($requestStatus, ['draft', 'pending_approval'], true) && ((int) ($request['created_by'] ?? 0) === (int) current_user_id() || current_user_role() === 'Administrator');
        $canPostDisposal = $requestStatus === 'approved';
        $canCancelRequest = $requestStatus === 'pending_approval' && ((int) ($request['created_by'] ?? 0) === (int) current_user_id() || current_user_role() === 'Administrator');
        $requesterTitleKey = $requestFormType . '_requester_title';
        $approverTitleKey = $requestFormType . '_approver_title';
        ?>
        <div class="report-filter-card mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h2 class="h5 mb-1"><?php echo h((string) $request['request_number']); ?></h2>
                    <div><?php echo h(strtoupper($requestFormType)); ?> · <span class="badge text-bg-secondary"><?php echo h(ucwords(str_replace('_', ' ', $requestStatus))); ?></span> <span class="badge text-bg-primary"><?php echo number_format(count($requestItems)); ?> item<?php echo count($requestItems) === 1 ? '' : 's'; ?> in this request</span></div>
                    <div class="small text-muted mt-1">Requested by: <?php echo h(trim((string) $request['requested_by_title'] . ' ' . (string) $request['requested_by_name'])); ?> · Created <?php echo h(format_date($request['created_at'] ?? null)); ?></div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-outline-secondary" href="<?php echo h(base_url('modules/disposals/requests.php')); ?>">All Requests</a>
                    <?php if ($requestStatus !== 'draft'): ?><a class="btn btn-primary" target="_blank" href="<?php echo h(base_url('modules/reports/' . $requestReport . '.php?request_id=' . $requestId . '&print=1')); ?>">Print <?php echo h(strtoupper($requestFormType)); ?></a><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="table-responsive mobile-table-frame mb-4">
            <table class="table align-middle">
                <thead><tr><th scope="col">Property No.</th><th scope="col">Item</th><th scope="col">Serial No.</th><th scope="col">Type</th><th scope="col">Unit Cost</th><?php if ($requestFormType === 'iirusp'): ?><th scope="col">Accumulated Depreciation</th><th scope="col">Accumulated Impairment Losses</th><th scope="col">Carrying Amount</th><?php endif; ?><th scope="col">Return Date</th><th scope="col">Status</th><?php if ($canEditItems || $canPostDisposal): ?><th scope="col">Action</th><?php endif; ?></tr></thead>
                <tbody>
                <?php if ($requestItems): foreach ($requestItems as $item): ?>
                    <?php
                    $itemTotalCost = (float) ($item['unit_cost'] ?? 0) * max(1, (int) ($item['quantity'] ?? 1));
                    $itemAccumulatedDepreciation = 0.0;
                    $itemAccumulatedImpairmentLosses = (float) ($item['accumulated_impairment_losses'] ?? 0);
                    $itemCarryingAmount = max(0, $itemTotalCost - $itemAccumulatedDepreciation - $itemAccumulatedImpairmentLosses);
                    $balanceFormId = 'iirusp-balances-' . (int) $item['request_item_id'];
                    ?>
                    <tr>
                        <td><?php echo h($item['property_number'] ?? ''); ?></td>
                        <td><?php echo h($item['item_description'] ?? ''); ?></td>
                        <td><?php echo h($item['serial_no'] ?? ''); ?></td>
                        <td><?php echo h(($item['item_type'] ?? '') === 'equipment' ? 'Equipment' : 'Semi-Expendable'); ?></td>
                        <td><?php echo h(format_currency((float) ($item['unit_cost'] ?? 0))); ?></td>
                        <?php if ($requestFormType === 'iirusp'): ?>
                            <td><?php echo h(format_currency($itemAccumulatedDepreciation)); ?> <span class="small text-muted">Not applicable</span></td>
                            <td><?php if ($canEditItems): ?><input class="form-control form-control-sm" type="number" step="0.01" min="0" max="<?php echo h(number_format($itemTotalCost, 2, '.', '')); ?>" name="accumulated_impairment_losses" value="<?php echo h(number_format($itemAccumulatedImpairmentLosses, 2, '.', '')); ?>" form="<?php echo h($balanceFormId); ?>" aria-label="Accumulated impairment losses for item <?php echo (int) $item['request_item_id']; ?>"><?php else: ?><?php echo h(format_currency($itemAccumulatedImpairmentLosses)); ?><?php endif; ?></td>
                            <td><?php echo h(format_currency($itemCarryingAmount)); ?></td>
                        <?php endif; ?>
                        <td><?php echo h(format_date($item['return_date'] ?? null)); ?></td>
                        <td><?php echo h(ucwords(str_replace('_', ' ', (string) $item['item_status']))); ?></td>
                        <?php if ($canEditItems || $canPostDisposal): ?><td><?php if ($canEditItems): ?><?php if ($requestFormType === 'iirusp'): ?><form method="post" id="<?php echo h($balanceFormId); ?>" class="mb-2"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="save_iirusp_balances"><input type="hidden" name="request_id" value="<?php echo $requestId; ?>"><input type="hidden" name="request_item_id" value="<?php echo (int) $item['request_item_id']; ?>"><button class="btn btn-sm btn-outline-primary" type="submit">Save Balances</button></form><?php endif; ?><form method="post"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="remove_draft_item"><input type="hidden" name="request_id" value="<?php echo $requestId; ?>"><input type="hidden" name="request_item_id" value="<?php echo (int) $item['request_item_id']; ?>"><button class="btn btn-sm btn-outline-danger" type="submit">Remove</button></form><?php elseif ($canPostDisposal && ($item['item_status'] ?? '') === 'pending_disposal'): ?><a class="btn btn-sm btn-outline-danger" href="<?php echo h(base_url('modules/disposals/index.php?request_id=' . $requestId . '&source=' . urlencode((string) $item['source_type']) . ($item['source_type'] === 'legacy' ? '&legacy_asset_id=' . (int) $item['asset_id'] : ''))); ?>">Post Disposal</a><?php endif; ?></td><?php endif; ?>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="<?php echo 7 + ($requestFormType === 'iirusp' ? 3 : 0) + (($canEditItems || $canPostDisposal) ? 1 : 0); ?>" class="text-center text-muted py-4">No items added yet. Add eligible returned assets below.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($canEditItems): ?>
            <div class="report-filter-card mb-4">
                <h3 class="h6">Add one item to this <?php echo $requestStatus === 'pending_approval' ? 'pending request' : 'draft'; ?></h3>
                <p class="small text-muted">Select one asset, then click <strong>Add Selected Item</strong> to save it. Selecting a row alone does not add it; repeat for each asset. Items remain in the Return Pool until approval. <?php echo $requestFormType === 'iirup' ? 'IIRUP accepts equipment only; semi-expendable assets need a separate IIRUSP request.' : ($requestFormType === 'iirusp' ? 'IIRUSP accepts semi-expendable assets only; equipment needs a separate IIRUP request. Enter accumulated balances from accounting records; the system does not calculate depreciation for semi-expendable property.' : 'WMR may include equipment or semi-expendable assets.'); ?><?php if ($requestStatus === 'pending_approval'): ?> Changes will not change its Pending Approval status.<?php endif; ?></p>
                <form method="post" id="add-draft-item-form">
                    <input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="action" value="add_draft_item">
                    <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                    <label class="form-label" for="draft-return-search">Search eligible returned items</label>
                    <input class="form-control mb-3" type="search" id="draft-return-search" placeholder="Property number, serial number, or description">
                    <div class="table-responsive mobile-table-frame mb-3">
                        <table class="table align-middle" id="draft-return-table">
                            <thead><tr><th scope="col">Select one</th><th scope="col">Property No.</th><th scope="col">Asset</th><th scope="col">Returned</th></tr></thead>
                            <tbody>
                            <?php if ($availableReturns): foreach ($availableReturns as $asset): $returnId = (int) $asset['return_id']; ?>
                                <tr>
                                    <td><input class="form-check-input" type="radio" name="return_id" value="<?php echo $returnId; ?>" required <?php echo $preselectedReturnId === $returnId ? 'checked' : ''; ?> aria-label="Select <?php echo h((string) ($asset['property_number'] ?? 'asset')); ?>"></td>
                                    <td><?php echo h((string) ($asset['property_number'] ?? '')); ?><?php if (!empty($asset['serial_no'])): ?><div class="small text-muted">SN: <?php echo h((string) $asset['serial_no']); ?></div><?php endif; ?></td>
                                    <td><div class="fw-semibold"><?php echo h((string) ($asset['item_description'] ?? '')); ?></div><span class="small text-muted"><?php echo h(($asset['item_type'] ?? '') === 'equipment' ? 'Equipment' : 'Semi-Expendable'); ?> · <?php echo h(ucfirst((string) ($asset['source_type'] ?? ''))); ?></span></td>
                                    <td><?php echo h(format_date($asset['return_date'] ?? null)); ?></td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="4" class="text-center text-muted py-4">No eligible returned items are available for this form.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <button class="btn btn-primary" type="submit" <?php echo !$availableReturns ? 'disabled' : ''; ?>>Add Selected Item</button>
                </form>
            </div>
            <?php if ($canEditDraft): ?>
                <div class="d-flex flex-wrap gap-2 mb-4">
                    <form method="post"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="submit_draft"><input type="hidden" name="request_id" value="<?php echo $requestId; ?>"><button class="btn btn-danger" type="submit" <?php echo !$requestItems ? 'disabled' : ''; ?>>Submit for Paper Approval</button></form>
                    <form method="post"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="cancel_draft"><input type="hidden" name="request_id" value="<?php echo $requestId; ?>"><button class="btn btn-outline-secondary" type="submit">Cancel Draft</button></form>
                </div>
            <?php endif; ?>
        <?php elseif ($requestStatus === 'draft'): ?>
            <p class="text-muted">This draft can only be changed by its creator or an Administrator.</p>
        <?php endif; ?>
        <?php if (!empty($request['approval_reference'])): ?><div class="alert alert-info">Paper approval reference: <?php echo h((string) $request['approval_reference']); ?><?php if (!empty($request['approval_recorded_at'])): ?> · Recorded <?php echo h(format_date($request['approval_recorded_at'])); ?> by <?php echo h((string) ($request['approval_recorder_name'] ?? 'authorized staff')); ?><?php endif; ?></div><?php endif; ?>
        <?php if ($requestStatus === 'pending_approval'): ?>
            <?php if (current_user_role() === 'Administrator'): ?><form method="post" class="report-filter-card mb-4"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="record_approval"><input type="hidden" name="request_id" value="<?php echo $requestId; ?>"><h3 class="h6">Record Paper Approval Decision</h3><div class="row g-3"><div class="col-md-3"><label class="form-label" for="decision">Decision</label><select class="form-select" name="decision" id="decision" required><option value="approved">Approved</option><option value="rejected">Rejected</option></select></div><div class="col-md-5"><label class="form-label" for="approval_reference">Signed form / approval reference</label><input class="form-control" name="approval_reference" id="approval_reference" maxlength="180" placeholder="Required when approved"></div><div class="col-md-4"><label class="form-label" for="approval_remarks">Remarks</label><input class="form-control" name="approval_remarks" id="approval_remarks" maxlength="2000"></div><div class="col-12"><button class="btn btn-primary" type="submit">Record Decision</button></div></div><div class="form-text">The authority signs the paper form. This records the signed decision in SPAMS; it is not an electronic signature.</div></form><?php endif; ?>
            <?php if ($canCancelRequest): ?><form method="post" class="mb-4"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="cancel_request"><input type="hidden" name="request_id" value="<?php echo $requestId; ?>"><button class="btn btn-outline-secondary" type="submit">Cancel Request</button></form><?php endif; ?>
        <?php endif; ?>
        <h3 class="h5">Request Signatories Snapshot</h3><div class="small text-muted mb-4">Requester: <?php echo h((string) ($snapshot[$requesterTitleKey] ?? '')); ?> · Approver: <?php echo h((string) ($snapshot[$approverTitleKey] ?? '')); ?></div>
    <?php else: ?>
        <div class="report-filter-card mb-4">
            <h2 class="h5">Start a Disposal Request</h2>
            <p class="small text-muted">Create a saved draft, then add returned assets one at a time. Draft items stay available in the Return Pool until submission.</p>
            <?php if ($preselectedReturnId > 0): ?><p class="small">The selected Return Pool item will be added to this draft when you create it.</p><?php endif; ?>
            <form method="post" class="row g-3 align-items-end">
                <input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>">
                <input type="hidden" name="action" value="create_draft">
                <?php if ($preselectedReturnId > 0): ?><input type="hidden" name="return_id" value="<?php echo $preselectedReturnId; ?>"><?php endif; ?>
                <div class="col-md-6"><label class="form-label" for="request-form-type">Request form</label><select class="form-select" name="form_type" id="request-form-type" required><option value="iirup" <?php echo $formTypeSelection === 'iirup' ? 'selected' : ''; ?>>IIRUP — Equipment only</option><option value="iirusp" <?php echo $formTypeSelection === 'iirusp' ? 'selected' : ''; ?>>IIRUSP — Semi-expendable only</option><option value="wmr" <?php echo $formTypeSelection === 'wmr' ? 'selected' : ''; ?>>WMR — Waste materials / scrap</option></select></div>
                <div class="col-md-3"><button class="btn btn-primary" type="submit">Create Draft</button></div>
            </form>
        </div>
    <?php endif; ?>
    <div class="workspace-header mb-2"><h2 class="h5 fw-bold mb-0">Recent Requests</h2><label class="form-label visually-hidden" for="disposal-request-search">Search recent requests</label><input class="form-control" type="search" id="disposal-request-search" placeholder="Search requests"></div><div class="table-responsive mobile-table-frame"><table class="table table-hover align-middle" id="disposal-requests-table"><thead><tr><th scope="col">Request</th><th scope="col">Form</th><th scope="col">Items</th><th scope="col">Status</th><th scope="col">Created</th><th scope="col">Action</th></tr></thead><tbody><?php if ($requests): foreach ($requests as $item): ?><tr><td><?php echo h((string) $item['request_number']); ?></td><td><?php echo h(strtoupper((string) $item['form_type'])); ?></td><td><?php echo number_format((int) $item['item_count']); ?></td><td><?php echo h(ucwords(str_replace('_', ' ', (string) $item['status']))); ?></td><td><?php echo h(format_date($item['created_at'] ?? null)); ?></td><td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="<?php echo h(base_url('modules/disposals/requests.php?id=' . (int) $item['id'])); ?>">View</a><?php if (current_user_role() === 'Administrator' && ($item['status'] ?? '') === 'draft'): ?><form method="post" class="d-inline" onsubmit="return confirm('Delete this draft and its saved item list? The items will remain available in the Return Pool. This cannot be undone.');"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="delete_draft"><input type="hidden" name="request_id" value="<?php echo (int) $item['id']; ?>"><button class="btn btn-sm btn-outline-danger ms-1" type="submit">Delete Draft</button></form><?php endif; ?></td></tr><?php endforeach; else: ?><tr><td colspan="6" class="text-center text-muted">No disposal requests have been prepared.</td></tr><?php endif; ?></tbody></table></div>
</div></div></div></section>
<script>
document.querySelectorAll('#draft-return-search, #disposal-request-search').forEach(function (input) {
    input.addEventListener('input', function () {
        var tableId = input.id === 'draft-return-search' ? 'draft-return-table' : 'disposal-requests-table';
        var table = document.getElementById(tableId);
        if (!table) return;
        var query = input.value.trim().toLocaleLowerCase();
        table.querySelectorAll('tbody tr').forEach(function (row) {
            row.hidden = query !== '' && !row.textContent.toLocaleLowerCase().includes(query);
        });
    });
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
