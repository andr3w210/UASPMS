<?php
require_once __DIR__ . '/../../app/config/init.php';
require_role('Administrator', 'Supply Officer', 'Property Officer');

$db = db();
$page_title = 'Disposal Requests';
$errors = [];
$flash = get_flash();
$requestId = (int) ($_GET['id'] ?? 0);
$preselectedReturnId = (int) ($_GET['return_id'] ?? 0);
$preselectedFormType = trim((string) ($_GET['form_type'] ?? 'iirup'));
if (!in_array($preselectedFormType, ['iirup', 'iirusp', 'wmr'], true)) {
    $preselectedFormType = 'iirup';
}
$request = null;
$requestItems = [];
$availableReturns = [];
$requests = [];
$schemaReady = $db
    && schema_has_table($db, 'disposal_requests')
    && schema_has_table($db, 'disposal_request_items');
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
               rt.source_type, rt.return_date,
               COALESCE(did.id, la.id) AS asset_id,
               COALESCE(did.property_number, la.property_number) AS property_number,
               COALESCE(did.serial_no, la.serial_no) AS serial_no,
               COALESCE(poi.item_type, si.item_type, la.item_type) AS item_type,
               COALESCE(poi.item_description, si.item_description, la.item_description) AS item_description,
               COALESCE(ri.unit_cost, la.unit_cost, la.acquisition_cost) AS unit_cost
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

if (!$db) {
    $errors[] = 'Unable to connect to the database.';
} elseif (!$schemaReady) {
    $errors[] = 'Database schema is outdated. Apply migration 138 to enable disposal requests.';
} elseif ($supplyOfficeId <= 0) {
    $errors[] = 'Configure the Supply Office before preparing a disposal request.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    if ($action === 'create_request') {
        request_schema_enforce([
            'action' => ['type' => 'enum', 'enum' => ['create_request'], 'required' => true],
            'form_type' => ['type' => 'enum', 'enum' => ['iirup', 'iirusp', 'wmr'], 'required' => true],
            'return_ids' => ['type' => 'list', 'items' => ['type' => 'int', 'min' => 1], 'max_items' => 100, 'required' => true],
        ], 'action', false, 'create_request');
    } elseif ($action === 'record_approval') {
        request_schema_enforce([
            'action' => ['type' => 'enum', 'enum' => ['record_approval'], 'required' => true],
            'request_id' => ['type' => 'int', 'min' => 1, 'required' => true],
            'decision' => ['type' => 'enum', 'enum' => ['approved', 'rejected'], 'required' => true],
            'approval_reference' => ['type' => 'string', 'max' => 180],
            'approval_remarks' => ['type' => 'string', 'max' => 2000],
        ], 'action', false, 'record_approval');
    } elseif ($action === 'cancel_request') {
        request_schema_enforce([
            'action' => ['type' => 'enum', 'enum' => ['cancel_request'], 'required' => true],
            'request_id' => ['type' => 'int', 'min' => 1, 'required' => true],
        ], 'action', false, 'cancel_request');
    } else {
        request_schema_enforce(['action' => ['type' => 'enum', 'enum' => ['create_request', 'record_approval', 'cancel_request'], 'required' => true]], 'action');
    }

    if (!csrf_verify()) {
        $errors[] = 'Invalid CSRF token.';
    }

    if (!$errors && $action === 'create_request') {
        $returnIds = array_values(array_unique(array_map('intval', (array) ($_POST['return_ids'] ?? []))));
        $returnIds = array_values(array_filter($returnIds, static fn (int $id): bool => $id > 0));
        if (!$returnIds || count($returnIds) > 100) {
            $errors[] = 'Select between 1 and 100 returned assets for a request.';
        }

        if (!$errors) {
            $db->begin_transaction();
            try {
                $eligible = [];
                $formType = trim((string) ($_POST['form_type'] ?? ''));
                foreach ($returnIds as $selectedReturnId) {
                    $candidate = disposal_request_candidate($db, $selectedReturnId, $supplyOfficeId);
                    if (!$candidate) {
                        throw new RuntimeException('Return #' . $selectedReturnId . ' is no longer eligible in the Supply Pool. Refresh and try again.');
                    }
                    $candidateForm = disposal_request_form_type_for_item_type((string) ($candidate['item_type'] ?? ''));
                    if ($candidateForm === null) {
                        throw new RuntimeException('A selected return does not have a supported property type.');
                    }
                    if ($formType !== 'wmr' && $formType !== $candidateForm) {
                        throw new RuntimeException('Create separate IIRUP and IIRUSP requests; a request cannot mix equipment and semi-expendable items.');
                    }
                    $lock = $db->prepare("SELECT dr.id FROM disposal_request_items dri INNER JOIN disposal_requests dr ON dr.id = dri.disposal_request_id WHERE dri.return_id = ? AND dr.status IN ('pending_approval', 'approved') LIMIT 1 FOR UPDATE");
                    if (!$lock) {
                        throw new RuntimeException('Unable to check existing disposal requests.');
                    }
                    $lock->bind_param('i', $selectedReturnId);
                    $lock->execute();
                    $alreadyRequested = $lock->get_result()->fetch_assoc();
                    $lock->close();
                    if ($alreadyRequested) {
                        throw new RuntimeException('A selected return is already held by a pending or approved disposal request.');
                    }
                    $eligible[] = $candidate;
                }

                $signatoryValues = inventory_report_signatory_defaults();
                foreach ($signatoryValues as $key => $default) {
                    $signatoryValues[$key] = get_system_setting($db, $key, $default);
                }
                $requesterTitle = $formType === 'wmr'
                    ? trim((string) $signatoryValues['wmr_requester_title'])
                    : trim((string) $signatoryValues[$formType . '_requester_title']);
                $requesterName = $formType === 'wmr'
                    ? trim((string) $signatoryValues['wmr_requester_name'])
                    : trim((string) $signatoryValues[$formType . '_requester_name']);
                $snapshot = json_encode($signatoryValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (!is_string($snapshot)) {
                    throw new RuntimeException('Unable to snapshot disposal request signatories.');
                }
                $temporaryNumber = 'PENDING-' . bin2hex(random_bytes(8));
                $createdBy = (int) current_user_id();
                $stmt = $db->prepare('INSERT INTO disposal_requests (request_number, form_type, status, requested_by_title, requested_by_name, signatories_snapshot, created_by) VALUES (?, ?, \'pending_approval\', ?, ?, ?, ?)');
                if (!$stmt) {
                    throw new RuntimeException('Unable to create the disposal request.');
                }
                $stmt->bind_param('sssssi', $temporaryNumber, $formType, $requesterTitle, $requesterName, $snapshot, $createdBy);
                if (!$stmt->execute()) {
                    $stmt->close();
                    throw new RuntimeException('Unable to create the disposal request.');
                }
                $newRequestId = (int) $db->insert_id;
                $stmt->close();
                $requestNumber = strtoupper($formType) . '-' . date('Y') . '-' . str_pad((string) $newRequestId, 6, '0', STR_PAD_LEFT);
                $stmt = $db->prepare('UPDATE disposal_requests SET request_number = ? WHERE id = ?');
                if (!$stmt) {
                    throw new RuntimeException('Unable to assign the disposal request number.');
                }
                $stmt->bind_param('si', $requestNumber, $newRequestId);
                if (!$stmt->execute()) {
                    $stmt->close();
                    throw new RuntimeException('Unable to assign the disposal request number.');
                }
                $stmt->close();
                $itemInsert = $db->prepare("INSERT INTO disposal_request_items (disposal_request_id, return_id) VALUES (?, ?)");
                if (!$itemInsert) {
                    throw new RuntimeException('Unable to add returned assets to the request.');
                }
                foreach ($eligible as $candidate) {
                    $candidateReturnId = (int) $candidate['return_id'];
                    $itemInsert->bind_param('ii', $newRequestId, $candidateReturnId);
                    if (!$itemInsert->execute()) {
                        $itemInsert->close();
                        throw new RuntimeException('Unable to add a returned asset to the request.');
                    }
                }
                $itemInsert->close();
                if (!write_audit_log($db, [
                    'action' => 'create',
                    'table_name' => 'disposal_requests',
                    'record_id' => $newRequestId,
                    'module_name' => 'disposals',
                    'record_type' => 'disposal_request',
                    'action_name' => 'create_disposal_request',
                    'new_values' => ['request_number' => $requestNumber, 'form_type' => $formType, 'return_ids' => $returnIds],
                    'description' => 'Prepared an unserviceable-property request; no disposal was posted.',
                ])) {
                    throw new RuntimeException('Unable to write the disposal request audit log.');
                }
                $db->commit();
                set_flash('success', $requestNumber . ' prepared. The assets remain in the Return Pool pending approval.');
                redirect('modules/disposals/requests.php?id=' . $newRequestId);
            } catch (Throwable $e) {
                $db->rollback();
                $errors[] = $e->getMessage();
            }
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
    }
}

if ($schemaReady && !$errors) {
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

    $requestResult = $db->query("SELECT dr.id, dr.request_number, dr.form_type, dr.status, dr.created_at, dr.requested_by_name, COUNT(dri.id) AS item_count FROM disposal_requests dr LEFT JOIN disposal_request_items dri ON dri.disposal_request_id = dr.id GROUP BY dr.id ORDER BY dr.created_at DESC LIMIT 100");
    if ($requestResult) {
        $requests = $requestResult->fetch_all(MYSQLI_ASSOC);
    }
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<section class="row g-4 mx-0"><div class="col-12"><div class="card"><div class="card-body p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4"><div><h1 class="h3 mb-1">Disposal Requests</h1><p class="text-muted mb-0">Prepare IIRUP, IIRUSP, or separate WMR paperwork and record paper approval here. This does not post a disposal.</p></div><a class="btn btn-outline-secondary" href="<?php echo h(base_url('modules/returns/index.php?tab=supply-pool')); ?>">Return Pool</a></div>
    <?php if ($flash): ?><div class="alert alert-<?php echo h($flash['type']); ?>"><?php echo h($flash['message']); ?></div><?php endif; ?>
    <?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?php echo h($error); ?></div><?php endforeach; ?></div><?php endif; ?>
    <?php if ($request): ?>
        <?php $snapshot = json_decode((string) ($request['signatories_snapshot'] ?? ''), true); $snapshot = is_array($snapshot) ? inventory_report_signatory_values($snapshot) : inventory_report_signatory_defaults(); ?>
        <?php $requestReport = $request['form_type'] === 'iirup' ? 'iirup' : ($request['form_type'] === 'iirusp' ? 'iirusp' : 'wmr'); ?>
        <div class="report-filter-card mb-3"><div class="d-flex flex-wrap justify-content-between gap-3"><div><h2 class="h5 mb-1"><?php echo h((string) $request['request_number']); ?></h2><div><?php echo h(strtoupper((string) $request['form_type'])); ?> · <span class="badge text-bg-secondary"><?php echo h(ucwords(str_replace('_', ' ', (string) $request['status']))); ?></span></div><div class="small text-muted mt-1">Requested by: <?php echo h(trim((string) $request['requested_by_title'] . ' ' . (string) $request['requested_by_name'])); ?> · Created <?php echo h(format_date($request['created_at'] ?? null)); ?></div></div><div class="d-flex flex-wrap gap-2"><a class="btn btn-primary" target="_blank" href="<?php echo h(base_url('modules/reports/' . $requestReport . '.php?request_id=' . $requestId . '&print=1')); ?>">Print <?php echo h(strtoupper((string) $request['form_type'])); ?></a></div></div></div>
        <div class="table-responsive mb-4"><table class="table align-middle"><thead><tr><th>Property No.</th><th>Item</th><th>Serial No.</th><th>Type</th><th>Unit Cost</th><th>Return Date</th><th>Status</th><th></th></tr></thead><tbody><?php foreach ($requestItems as $item): ?><tr><td><?php echo h($item['property_number'] ?? ''); ?></td><td><?php echo h($item['item_description'] ?? ''); ?></td><td><?php echo h($item['serial_no'] ?? ''); ?></td><td><?php echo h(($item['item_type'] ?? '') === 'equipment' ? 'Equipment' : 'Semi-Expendable'); ?></td><td><?php echo h(format_currency((float) ($item['unit_cost'] ?? 0))); ?></td><td><?php echo h(format_date($item['return_date'] ?? null)); ?></td><td><?php echo h(ucwords(str_replace('_', ' ', (string) $item['item_status']))); ?></td><td><?php if ($request['status'] === 'approved' && $item['item_status'] === 'pending_disposal'): ?><a class="btn btn-sm btn-outline-danger" href="<?php echo h(base_url('modules/disposals/index.php?request_id=' . $requestId . '&source=' . urlencode((string) $item['source_type']) . ($item['source_type'] === 'legacy' ? '&legacy_asset_id=' . (int) $item['asset_id'] : ''))); ?>">Post Disposal</a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div>
        <?php if (!empty($request['approval_reference'])): ?><div class="alert alert-info">Paper approval reference: <?php echo h((string) $request['approval_reference']); ?><?php if (!empty($request['approval_recorded_at'])): ?> · Recorded <?php echo h(format_date($request['approval_recorded_at'])); ?> by <?php echo h((string) ($request['approval_recorder_name'] ?? 'authorized staff')); ?><?php endif; ?></div><?php endif; ?>
        <?php if ($request['status'] === 'pending_approval'): ?>
            <?php if (current_user_role() === 'Administrator'): ?><form method="post" class="report-filter-card mb-4"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="record_approval"><input type="hidden" name="request_id" value="<?php echo $requestId; ?>"><h3 class="h6">Record Paper Approval Decision</h3><div class="row g-3"><div class="col-md-3"><label class="form-label" for="decision">Decision</label><select class="form-select" name="decision" id="decision" required><option value="approved">Approved</option><option value="rejected">Rejected</option></select></div><div class="col-md-5"><label class="form-label" for="approval_reference">Signed form / approval reference</label><input class="form-control" name="approval_reference" id="approval_reference" maxlength="180" placeholder="Required when approved"></div><div class="col-md-4"><label class="form-label" for="approval_remarks">Remarks</label><input class="form-control" name="approval_remarks" id="approval_remarks" maxlength="2000"></div><div class="col-12"><button class="btn btn-primary" type="submit">Record Decision</button></div></div><div class="form-text">The authority signs the paper form. This records the signed decision in SPAMS; it is not an electronic signature.</div></form><?php endif; ?>
            <form method="post" class="mb-4"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="cancel_request"><input type="hidden" name="request_id" value="<?php echo $requestId; ?>"><button class="btn btn-outline-secondary" type="submit">Cancel Request</button></form>
        <?php endif; ?>
        <?php $signatoryPrefix = in_array($request['form_type'], ['iirup', 'iirusp'], true) ? (string) $request['form_type'] : 'wmr'; $requesterTitleKey = $signatoryPrefix . '_requester_title'; $approverTitleKey = $signatoryPrefix . '_approver_title'; ?>
        <h3 class="h5">Request Signatories Snapshot</h3><div class="small text-muted mb-4">Requester: <?php echo h((string) ($snapshot[$requesterTitleKey] ?? '')); ?> · Approver: <?php echo h((string) ($snapshot[$approverTitleKey] ?? '')); ?></div>
    <?php else: ?>
        <div class="report-filter-card mb-4"><h2 class="h5">Prepare a Request</h2><p class="small text-muted">IIRUP is for equipment; IIRUSP is for semi-expendable property. WMR can be created separately for selected waste/scrap items. Selected items stay held in the Return Pool while approval is pending.</p>
            <form method="post"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="create_request"><div class="row g-3 align-items-end mb-3"><div class="col-md-5"><label class="form-label" for="request-form-type">Request form</label><select class="form-select" name="form_type" id="request-form-type" required><option value="iirup" <?php echo $preselectedFormType === 'iirup' ? 'selected' : ''; ?>>IIRUP — Equipment only</option><option value="iirusp" <?php echo $preselectedFormType === 'iirusp' ? 'selected' : ''; ?>>IIRUSP — Semi-expendable only</option><option value="wmr" <?php echo $preselectedFormType === 'wmr' ? 'selected' : ''; ?>>WMR — Waste materials / scrap</option></select><div class="form-text">For IIRUP/IIRUSP, the selected items must match the form. WMR may include eligible returned equipment or semi-expendable items.</div></div></div><div class="mb-3"><label class="form-label" for="return-pool-search">Search returned items</label><input class="form-control" type="search" id="return-pool-search" placeholder="Property no., serial no., or description"></div><div class="table-responsive"><table class="table align-middle" id="return-pool-table"><thead><tr><th>Select</th><th>Property No.</th><th>Asset</th><th>Type</th><th>Returned</th></tr></thead><tbody><?php if ($availableReturns): foreach ($availableReturns as $asset): ?><tr><td><input class="form-check-input" type="checkbox" name="return_ids[]" value="<?php echo (int) $asset['return_id']; ?>" <?php echo $preselectedReturnId === (int) $asset['return_id'] ? 'checked' : ''; ?> aria-label="Select <?php echo h((string) ($asset['property_number'] ?? 'asset')); ?>"></td><td><?php echo h((string) ($asset['property_number'] ?? '')); ?><?php if (!empty($asset['serial_no'])): ?><div class="small text-muted">SN: <?php echo h((string) $asset['serial_no']); ?></div><?php endif; ?></td><td><?php echo h((string) ($asset['item_description'] ?? '')); ?></td><td><?php echo h(($asset['item_type'] ?? '') === 'equipment' ? 'Equipment' : 'Semi-Expendable'); ?></td><td><?php echo h(format_date($asset['return_date'] ?? null)); ?></td></tr><?php endforeach; else: ?><tr><td colspan="5" class="text-center text-muted">No eligible returned assets are available for a disposal request.</td></tr><?php endif; ?></tbody></table></div><button class="btn btn-danger" type="submit" <?php echo !$availableReturns ? 'disabled' : ''; ?>>Prepare Request</button></form></div>
    <?php endif; ?>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-2"><h2 class="h5 mb-0">Recent Requests</h2><div><label class="form-label visually-hidden" for="disposal-request-search">Search recent requests</label><input class="form-control" type="search" id="disposal-request-search" placeholder="Search requests"></div></div><div class="table-responsive"><table class="table align-middle" id="disposal-requests-table"><thead><tr><th>Request</th><th>Form</th><th>Items</th><th>Status</th><th>Created</th><th></th></tr></thead><tbody><?php if ($requests): foreach ($requests as $item): ?><tr><td><?php echo h((string) $item['request_number']); ?></td><td><?php echo h(strtoupper((string) $item['form_type'])); ?></td><td><?php echo number_format((int) $item['item_count']); ?></td><td><?php echo h(ucwords(str_replace('_', ' ', (string) $item['status']))); ?></td><td><?php echo h(format_date($item['created_at'] ?? null)); ?></td><td><a class="btn btn-sm btn-outline-primary" href="<?php echo h(base_url('modules/disposals/requests.php?id=' . (int) $item['id'])); ?>">View</a></td></tr><?php endforeach; else: ?><tr><td colspan="6" class="text-center text-muted">No disposal requests have been prepared.</td></tr><?php endif; ?></tbody></table></div>
</div></div></div></section>
<script>
document.querySelectorAll('#return-pool-search, #disposal-request-search').forEach(function (input) {
    input.addEventListener('input', function () {
        var tableId = input.id === 'return-pool-search' ? 'return-pool-table' : 'disposal-requests-table';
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
