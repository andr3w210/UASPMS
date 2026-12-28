<?php
require_once __DIR__ . '/../../app/config/init.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_login();
require_role('Administrator', 'Supply Officer', 'Property Officer');

function classifications_has_reference(mysqli $db, int $recordId): bool
{
    return has_foreign_key_reference($db, 'classifications', $recordId, [
        "SELECT 1 FROM purchase_order_items WHERE classification_id = ? LIMIT 1",
        "SELECT 1 FROM stock_catalog WHERE classification_id = ? LIMIT 1",
    ]);
}

$db = db();
$page_title = 'Inventory Classes';
$body_class = 'inventory-classes-workbench';
$suppress_standard_page_header = true;
$flash = get_flash();
$errors = [];
$classifications = [];
$accountCodes = [];
$generatedCode = '';
$form = ['id'=>0,'classification_code'=>'','classification_name'=>'','classification_family'=>'','useful_life_years'=>'','classification_group'=>'asset','account_code_id'=>'','description'=>'','is_active'=>'1'];

if (!$db) {
    $errors[] = 'Unable to connect to the database.';
} else {
    $generatedCode = preview_module_code($db, 'classifications');
    $accountCodeResult = $db->query("SELECT id, account_code, account_name, account_group FROM account_codes WHERE is_active = 1 ORDER BY account_code ASC");
    if ($accountCodeResult) $accountCodes = $accountCodeResult->fetch_all(MYSQLI_ASSOC);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        request_schema_enforce([
            'save' => [
                'id' => ['type' => 'int', 'min' => 0, 'required' => true],
                'classification_code' => ['type' => 'string', 'max' => 50],
                'classification_name' => ['type' => 'string', 'max' => 150],
                'classification_group' => ['type' => 'enum', 'enum' => ['supply', 'asset', 'semi_expendable']],
                'account_code_id' => ['type' => 'int', 'min' => 1],
                'useful_life_years' => ['type' => 'int', 'min' => 0, 'max' => 255],
                'description' => ['type' => 'string', 'max' => 255],
                'is_active' => ['type' => 'bool'],
            ],
            'delete' => ['id' => ['type' => 'int', 'min' => 1, 'required' => true]],
            'reactivate' => ['id' => ['type' => 'int', 'min' => 1, 'required' => true]],
            'hard_delete' => ['id' => ['type' => 'int', 'min' => 1, 'required' => true]],
        ], 'action', false, 'save');
        $action = $_POST['action'] ?? 'save';
        if (!csrf_verify()) {
            $errors[] = 'Invalid CSRF token.';
        } elseif ($action === 'save') {
            $form['id'] = (int) ($_POST['id'] ?? 0);
            $form['classification_code'] = $form['id'] > 0 ? strtoupper(old($_POST, 'classification_code')) : $generatedCode;
            $form['classification_name'] = old($_POST, 'classification_name');
            $form['classification_family'] = '';
            $form['useful_life_years'] = old($_POST, 'useful_life_years');
            $form['classification_group'] = old($_POST, 'classification_group', 'asset');
            $form['account_code_id'] = old($_POST, 'account_code_id');
            $form['description'] = old($_POST, 'description');
            $form['is_active'] = isset($_POST['is_active']) ? '1' : '0';
            if ($form['classification_name'] === '') $errors[] = 'Inventory class name is required.';
            if ($form['account_code_id'] === '') $errors[] = 'Account code is required.';
            if ($form['useful_life_years'] === '') {
                $errors[] = 'Useful life is required.';
            } elseif (!is_numeric($form['useful_life_years']) || (int) $form['useful_life_years'] < 0) {
                $errors[] = 'Useful life must be zero or greater.';
            }

            $selectedAccountCode = null; foreach ($accountCodes as $accountCode) { if ((string) $accountCode['id'] === $form['account_code_id']) { $selectedAccountCode = $accountCode; break; } }
            if ($form['account_code_id'] !== '' && !$selectedAccountCode) $errors[] = 'Selected account code is invalid.';
            if ($selectedAccountCode) {
                $derivedGroup = (string) ($selectedAccountCode['account_group'] ?? '');
                if (!in_array($derivedGroup, ['supply', 'asset', 'semi_expendable'], true)) {
                    $errors[] = 'Selected account code has invalid account group mapping.';
                } else {
                    $form['classification_group'] = $derivedGroup;
                    $derivedFamily = trim((string) ($selectedAccountCode['account_name'] ?? ''));
                    if ($derivedFamily === '') {
                        $derivedFamily = trim((string) ($selectedAccountCode['account_code'] ?? ''));
                    }
                    if ($derivedFamily === '') {
                        $errors[] = 'Selected account code has no name to copy as classification family.';
                    } else {
                        $form['classification_family'] = $derivedFamily;
                    }
                }
            }

            // New records receive their code only immediately before insertion. The
            // preview can be stale when classifications were imported, so it must
            // not be used to decide whether this new record is a duplicate.
            if ($form['id'] === 0) $form['classification_code'] = '';
            $duplicateStmt = $db->prepare("SELECT id, classification_code, classification_name, classification_family, classification_group, account_code_id, is_active FROM classifications WHERE (classification_code = ? OR (classification_group = ? AND LOWER(TRIM(COALESCE(classification_family, ''))) = LOWER(TRIM(?)) AND LOWER(TRIM(classification_name)) = LOWER(TRIM(?)))) AND id != ? LIMIT 1");
            if ($duplicateStmt) {
                $recordId = (int) $form['id'];
                $duplicateStmt->bind_param('ssssi', $form['classification_code'], $form['classification_group'], $form['classification_family'], $form['classification_name'], $recordId);
                $duplicateStmt->execute();
                $duplicateRow = $duplicateStmt->get_result()->fetch_assoc();
                if ($duplicateRow) {
                    $duplicateCode = trim((string) ($duplicateRow['classification_code'] ?? ''));
                    $duplicateName = trim((string) ($duplicateRow['classification_name'] ?? ''));
                    $duplicateGroup = str_replace('_', ' ', (string) ($duplicateRow['classification_group'] ?? 'asset'));
                    $duplicateFamily = trim((string) ($duplicateRow['classification_family'] ?? ''));
                    $duplicateStatus = (int) ($duplicateRow['is_active'] ?? 0) === 1 ? 'active' : 'inactive';
                    if (strcasecmp($duplicateCode, $form['classification_code']) === 0) {
                        $errors[] = 'Inventory class code already exists for ' . $duplicateName . ' (' . $duplicateGroup . ', ' . $duplicateStatus . ').';
                    } else {
                        $familyLabel = $duplicateFamily !== '' ? $duplicateFamily : 'the selected account code family';
                        $errors[] = 'Inventory class name already exists under ' . $familyLabel . ' as ' . $duplicateCode . ' (' . $duplicateGroup . ', ' . $duplicateStatus . ').';
                    }
                }
                $duplicateStmt->close();
            }
            if (!$errors) {
                $isActive = (int) $form['is_active']; $userId = current_user_id(); $accountCodeId = $form['account_code_id'] !== '' ? (int) $form['account_code_id'] : null;
                if ($form['id'] > 0) {
                    $stmt = $db->prepare("UPDATE classifications SET classification_code = ?, classification_name = ?, classification_family = ?, useful_life_years = NULLIF(?,0), classification_group = ?, account_code_id = ?, description = ?, is_active = ?, updated_by = ?, updated_at = NOW() WHERE id = ?");
                    if ($stmt) { $recordId = (int) $form['id']; $stmt->bind_param('sssisisiii', $form['classification_code'], $form['classification_name'], $form['classification_family'], $form['useful_life_years'], $form['classification_group'], $accountCodeId, $form['description'], $isActive, $userId, $recordId); $saved = $stmt->execute(); $stmt->close(); if ($saved) { write_audit_log($db, ['action' => 'update', 'table_name' => 'classifications', 'record_id' => $recordId, 'module_name' => 'classifications', 'record_type' => 'classification', 'action_name' => 'update_classification', 'description' => 'Updated inventory class.', 'new_values' => ['classification_code' => $form['classification_code'], 'classification_name' => $form['classification_name'], 'classification_family' => $form['classification_family'], 'useful_life_years' => $form['useful_life_years'], 'classification_group' => $form['classification_group'], 'account_code_id' => $accountCodeId, 'is_active' => $isActive]]); set_flash('success', 'Inventory class updated successfully.'); redirect('modules/classifications/index.php'); } }
                } else {
                    // Imported records may be ahead of series_numbers. Advance the
                    // series until an unused code is found instead of rejecting an
                    // unrelated inventory class as a duplicate.
                    $codeInUse = true;
                    for ($attempt = 0; $attempt < 100 && $codeInUse; $attempt++) {
                        $form['classification_code'] = next_module_code($db, 'classifications');
                        if ($form['classification_code'] === '') break;
                        $codeStmt = $db->prepare("SELECT 1 FROM classifications WHERE classification_code = ? LIMIT 1");
                        if (!$codeStmt) break;
                        $codeStmt->bind_param('s', $form['classification_code']);
                        $codeStmt->execute();
                        $codeInUse = (bool) $codeStmt->get_result()->fetch_row();
                        $codeStmt->close();
                    }
                    if ($form['classification_code'] === '' || $codeInUse) {
                        $errors[] = 'Unable to generate a unique inventory class code.';
                    } else {
                        $stmt = $db->prepare("INSERT INTO classifications (classification_code, classification_name, classification_family, useful_life_years, classification_group, account_code_id, description, is_active, created_by) VALUES (?, ?, ?, NULLIF(?,0), ?, ?, ?, ?, ?)");
                        if ($stmt) { $stmt->bind_param('sssisisii', $form['classification_code'], $form['classification_name'], $form['classification_family'], $form['useful_life_years'], $form['classification_group'], $accountCodeId, $form['description'], $isActive, $userId); $saved = $stmt->execute(); $newId = (int) $stmt->insert_id; $stmt->close(); if ($saved) { write_audit_log($db, ['action' => 'insert', 'table_name' => 'classifications', 'record_id' => $newId, 'module_name' => 'classifications', 'record_type' => 'classification', 'action_name' => 'create_classification', 'description' => 'Created inventory class.', 'new_values' => ['classification_code' => $form['classification_code'], 'classification_name' => $form['classification_name'], 'classification_family' => $form['classification_family'], 'useful_life_years' => $form['useful_life_years'], 'classification_group' => $form['classification_group'], 'account_code_id' => $accountCodeId, 'is_active' => $isActive]]); set_flash('success', 'Inventory class created successfully.'); redirect('modules/classifications/index.php'); } }
                    }
                }
                $errors[] = 'Unable to save the inventory class.';
            }
        } elseif ($action === 'delete') {
            $recordId = (int) ($_POST['id'] ?? 0); $userId = current_user_id();
            $stmt = $db->prepare("UPDATE classifications SET is_active = 0, updated_by = ?, updated_at = NOW() WHERE id = ?");
            if ($stmt) { $stmt->bind_param('ii', $userId, $recordId); $saved = $stmt->execute(); $stmt->close(); if ($saved) { write_audit_log($db, ['action' => 'update', 'table_name' => 'classifications', 'record_id' => $recordId, 'module_name' => 'classifications', 'record_type' => 'classification', 'action_name' => 'deactivate_classification', 'description' => 'Deactivated inventory class.', 'new_values' => ['is_active' => 0]]); set_flash('success', 'Inventory class deactivated successfully.'); redirect('modules/classifications/index.php'); } }
            $errors[] = 'Unable to deactivate the inventory class.';
        } elseif ($action === 'reactivate') {
            $recordId = (int) ($_POST['id'] ?? 0); $userId = current_user_id();
            $stmt = $db->prepare("UPDATE classifications SET is_active = 1, updated_by = ?, updated_at = NOW() WHERE id = ?");
            if ($stmt) { $stmt->bind_param('ii', $userId, $recordId); $saved = $stmt->execute(); $stmt->close(); if ($saved) { write_audit_log($db, ['action' => 'update', 'table_name' => 'classifications', 'record_id' => $recordId, 'module_name' => 'classifications', 'record_type' => 'classification', 'action_name' => 'reactivate_classification', 'description' => 'Reactivated inventory class.', 'new_values' => ['is_active' => 1]]); set_flash('success', 'Inventory class reactivated successfully.'); redirect('modules/classifications/index.php'); } }
            $errors[] = 'Unable to reactivate the inventory class.';
        } elseif ($action === 'hard_delete') {
            if (($_SESSION['user_role'] ?? '') !== 'Administrator') { set_flash('error', 'Only administrators can permanently delete records.'); redirect('modules/classifications/index.php'); }
            $recordId = (int) ($_POST['id'] ?? 0);
            if (classifications_has_reference($db, $recordId)) { set_flash('error', 'Cannot delete: record is used in existing transactions.'); redirect('modules/classifications/index.php'); }
            $auditSnapshot = ['id' => $recordId]; $auditStmt = $db->prepare("SELECT classification_code, classification_name, classification_group FROM classifications WHERE id = ? LIMIT 1"); if ($auditStmt) { $auditStmt->bind_param('i', $recordId); $auditStmt->execute(); $auditRow = $auditStmt->get_result()->fetch_assoc(); $auditStmt->close(); if ($auditRow) $auditSnapshot = $auditRow; }
            $stmt = $db->prepare("DELETE FROM classifications WHERE id = ? LIMIT 1");
            if ($stmt) { $stmt->bind_param('i', $recordId); $saved = $stmt->execute(); $stmt->close(); if ($saved) { write_audit_log($db, ['action' => 'delete', 'table_name' => 'classifications', 'record_id' => $recordId, 'module_name' => 'classifications', 'record_type' => 'classification', 'action_name' => 'hard_delete_classification', 'description' => 'Permanently deleted inventory class.', 'old_values' => $auditSnapshot]); set_flash('success', 'Record permanently deleted.'); redirect('modules/classifications/index.php'); } }
            $errors[] = 'Unable to permanently delete the inventory class.';
        }
    }

    if (isset($_GET['edit'])) {
        $recordId = (int) $_GET['edit'];
        $stmt = $db->prepare("SELECT id, classification_code, classification_name, classification_family, useful_life_years, classification_group, account_code_id, description, is_active FROM classifications WHERE id = ? LIMIT 1");
        if ($stmt) { $stmt->bind_param('i', $recordId); $stmt->execute(); $record = $stmt->get_result()->fetch_assoc(); $stmt->close(); if ($record) $form = ['id'=>(int)$record['id'],'classification_code'=>$record['classification_code'],'classification_name'=>$record['classification_name'],'classification_family'=>$record['classification_family'] ?? '','useful_life_years'=>(string)($record['useful_life_years'] ?? ''),'classification_group'=>$record['classification_group'],'account_code_id'=>(string)($record['account_code_id'] ?? ''),'description'=>$record['description'] ?? '','is_active'=>(string)(int)$record['is_active']]; }
    }

    $result = $db->query("SELECT c.id, c.classification_code, c.classification_name, c.classification_family, c.useful_life_years, c.classification_group, c.account_code_id, c.description, c.is_active, c.created_at, ac.account_code, ac.account_name, creator.full_name AS creator_name FROM classifications c LEFT JOIN account_codes ac ON ac.id = c.account_code_id LEFT JOIN users creator ON creator.id = c.created_by ORDER BY COALESCE(c.classification_family, ''), c.classification_name ASC");
    if ($result) {
        $classifications = $result->fetch_all(MYSQLI_ASSOC);
    }
}

$activeClassCount = count(array_filter($classifications, static fn(array $row): bool => (int) ($row['is_active'] ?? 0) === 1));
$inactiveClassCount = count($classifications) - $activeClassCount;
$classFamilies = count(array_unique(array_filter(array_map(static fn(array $row): string => trim((string) ($row['classification_family'] ?? '')), $classifications))));

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<section class="master-data-page inventory-classes-page"><div class="card master-data-page-card inventory-classes-shell"><div class="card-body p-4 p-xl-4">
<?php if ($errors): ?><div class="alert alert-danger mb-4"><?php foreach ($errors as $error): ?><div><?php echo h($error); ?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($flash): ?><div class="alert alert-<?php echo $flash['type'] === 'success' ? 'success' : 'info'; ?> mb-4"><?php echo h($flash['message']); ?></div><?php endif; ?>
<div class="master-data-header inventory-classes-hero mb-3"><div><div class="inventory-classes-kicker"><i class="bi bi-journal-check me-1" aria-hidden="true"></i> COA classification registry</div><h1 class="mb-1">Inventory Classes</h1><div id="recordCount" class="inventory-classes-subtitle">Showing <?php echo count($classifications); ?> of <?php echo count($classifications); ?> records. Account mapping and class family are maintained together.</div></div><div class="d-flex gap-2 flex-wrap align-items-center"><?php if ($form['id'] > 0): ?><a href="<?php echo base_url('modules/classifications/index.php'); ?>" class="btn btn-outline-light">Cancel Edit</a><?php endif; ?><button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#formCollapse" aria-expanded="<?php echo $form['id'] > 0 ? 'true' : 'false'; ?>"><i class="bi bi-plus-circle me-1"></i><?php echo $form['id'] > 0 ? 'Continue Editing' : 'Add Inventory Class'; ?></button></div></div>
<div class="inventory-classes-summary mb-4" aria-label="Inventory class overview"><div><i class="bi bi-collection" aria-hidden="true"></i><span><small>Inventory classes</small><strong><?php echo number_format(count($classifications)); ?></strong></span></div><div><i class="bi bi-check2-circle" aria-hidden="true"></i><span><small>Active classes</small><strong><?php echo number_format($activeClassCount); ?></strong></span></div><div><i class="bi bi-diagram-3" aria-hidden="true"></i><span><small>Class families</small><strong><?php echo number_format($classFamilies); ?></strong></span></div><div><i class="bi bi-pause-circle" aria-hidden="true"></i><span><small>Inactive classes</small><strong><?php echo number_format($inactiveClassCount); ?></strong></span></div></div>
<div class="collapse <?php echo $form['id'] > 0 ? 'show' : ''; ?> mb-4" id="formCollapse"><div class="master-data-editor"><div class="master-data-editor-header"><div><h5 class="mb-1"><?php echo $form['id'] > 0 ? 'Edit Inventory Class' : 'New Inventory Class'; ?></h5><div class="text-muted small">Inventory Class is the old system's Inventory Class equivalent. Type bucket and default account mapping are preserved in the backend.</div></div></div><form method="post" class="workspace-form-section mt-3"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?php echo (int) $form['id']; ?>"><input type="hidden" name="classification_group" value="<?php echo h($form['classification_group']); ?>"><div class="row g-3"><div class="col-md-6"><label class="form-label">Account Code <span class="text-danger">*</span></label><select class="form-select" name="account_code_id" required><option value="">Select account code</option><?php foreach ($accountCodes as $accountCode): ?><option value="<?php echo (int) ($accountCode['id'] ?? 0); ?>" <?php echo (string) ($form['account_code_id'] ?? '') === (string) ($accountCode['id'] ?? '') ? 'selected' : ''; ?>><?php echo h(($accountCode['account_code'] ?? '') . ' - ' . ($accountCode['account_name'] ?? '') . ' [' . str_replace('_', ' ', (string) ($accountCode['account_group'] ?? '')) . ']'); ?></option><?php endforeach; ?></select><div class="form-text">Classification family and type bucket are derived from the selected account code.</div></div><div class="col-md-3"><label class="form-label">Inventory Class Code</label><input type="text" class="form-control" name="classification_code" value="<?php echo h($form['id'] > 0 ? $form['classification_code'] : $generatedCode); ?>" readonly></div><div class="col-md-5"><label class="form-label">Inventory Class Name</label><input type="text" class="form-control" name="classification_name" value="<?php echo h($form['classification_name']); ?>" required></div><div class="col-md-3"><label class="form-label">Useful Life</label><input type="number" class="form-control" name="useful_life_years" value="<?php echo h($form['useful_life_years']); ?>" min="0"></div><div class="col-12"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="3"><?php echo h($form['description']); ?></textarea></div><div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?php echo $form['is_active'] === '1' ? 'checked' : ''; ?>><label class="form-check-label">Active inventory class</label></div></div><div class="col-12 d-grid gap-2 d-sm-flex justify-content-sm-end pt-2"><?php if ($form['id'] > 0): ?><a href="<?php echo base_url('modules/classifications/index.php'); ?>" class="btn btn-outline-secondary">Cancel</a><?php endif; ?><button type="submit" class="btn btn-primary px-4"><?php echo $form['id'] > 0 ? 'Update Inventory Class' : 'Save Inventory Class'; ?></button></div></div></form></div></div>
<div class="master-data-toolbar mb-3"><div class="row g-3 align-items-end"><div class="col-lg-7"><label class="form-label">Search</label><input type="search" id="tableSearch" class="form-control" placeholder="Search code, inventory class, family, account code, creator, or description"></div><div class="col-sm-6 col-lg-2"><label class="form-label">Status</label><select id="statusFilter" class="form-select"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></div><div class="col-sm-6 col-lg-3"><label class="form-label">Rows Per Page</label><select id="perPageSelect" class="form-select"><option value="25" selected>25 rows</option><option value="50">50 rows</option><option value="100">100 rows</option><option value="250">250 rows</option></select></div></div></div>
<div class="master-data-table-shell"><div class="table-responsive mobile-table-frame master-data-table-scroll"><table class="table align-middle" id="dataTable"><thead><tr><th class="text-nowrap" data-sort="code">Code <i class="bi bi-arrow-down-up text-muted small"></i></th><th data-sort="class" class="ua-style-min-width-280px-c71f9e7">Inventory Class <i class="bi bi-arrow-down-up text-muted small"></i></th><th class="text-nowrap" data-sort="family">Family <i class="bi bi-arrow-down-up text-muted small"></i></th><th class="text-nowrap" data-sort="life">Useful Life <i class="bi bi-arrow-down-up text-muted small"></i></th><th data-sort="account" class="ua-style-min-width-170px-01c44e3">Account Code <i class="bi bi-arrow-down-up text-muted small"></i></th><th class="text-nowrap" data-sort="bucket">Type Bucket <i class="bi bi-arrow-down-up text-muted small"></i></th><th class="text-nowrap" data-sort="status">Status <i class="bi bi-arrow-down-up text-muted small"></i></th><th class="text-nowrap" data-sort="created">Created <i class="bi bi-arrow-down-up text-muted small"></i></th><th class="text-end text-nowrap">Actions</th></tr></thead><tbody><?php if ($classifications): foreach ($classifications as $classification): ?><tr data-status="<?php echo (int) $classification['is_active'] ? 'active' : 'inactive'; ?>"><td class="fw-semibold text-nowrap"><?php echo h($classification['classification_code']); ?></td><td><div class="fw-semibold"><?php echo h($classification['classification_name']); ?></div><?php if (!empty($classification['description'])): ?><small class="text-muted"><?php echo h($classification['description']); ?></small><?php else: ?><small class="text-muted">No description provided</small><?php endif; ?></td><td><?php echo h($classification['classification_family'] ?: '-'); ?></td><td class="text-nowrap"><?php echo $classification['useful_life_years'] ? h($classification['useful_life_years']) . ' yr(s)' : '-'; ?></td><td><div class="fw-semibold"><?php echo h($classification['account_code'] ?? '-'); ?></div><small class="text-muted"><?php echo h($classification['account_name'] ?? 'No linked account code'); ?></small></td><td><span class="master-data-chip"><?php echo h(str_replace('_', ' ', $classification['classification_group'])); ?></span></td><td><span class="badge <?php echo (int) $classification['is_active'] === 1 ? 'text-bg-success' : 'text-bg-secondary'; ?>"><?php echo (int) $classification['is_active'] === 1 ? 'Active' : 'Inactive'; ?></span></td><td class="text-nowrap"><div class="fw-semibold"><?php echo h(date('M d, Y', strtotime($classification['created_at']))); ?></div><small class="text-muted"><?php echo h($classification['creator_name'] ?: 'System'); ?></small></td><td class="text-end"><div class="dropdown"><button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Actions</button><div class="dropdown-menu dropdown-menu-end p-2 gap-1 master-data-actions-menu"><a href="<?php echo base_url('modules/classifications/index.php?edit=' . (int) $classification['id']); ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil-square"></i> Edit</a><?php if ((int) $classification['is_active'] === 1): ?><form method="post" class="m-0"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int) $classification['id']; ?>"><button type="submit" class="btn btn-sm btn-outline-warning"><i class="bi bi-slash-circle"></i> Deactivate</button></form><?php else: ?><form method="post" class="m-0"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="reactivate"><input type="hidden" name="id" value="<?php echo (int) $classification['id']; ?>"><button type="submit" class="btn btn-sm btn-outline-success"><i class="bi bi-arrow-counterclockwise"></i> Reactivate</button></form><?php endif; ?><?php if (($_SESSION['user_role'] ?? '') === 'Administrator'): ?><form method="post" class="m-0" onsubmit="return confirm('Permanently delete this record?');"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="hard_delete"><input type="hidden" name="id" value="<?php echo (int) $classification['id']; ?>"><button type="submit" class="btn btn-sm btn-outline-danger w-100"><i class="bi bi-trash3"></i> Delete</button></form><?php endif; ?></div></div></td></tr><?php endforeach; else: ?><tr data-status="inactive"><td colspan="9" class="text-center text-muted py-4">No inventory classes found yet.</td></tr><?php endif; ?></tbody></table></div><div class="master-data-pagination"><div id="recordCountMobile" class="master-data-pagination-meta">Search updates the table instantly.</div><div class="master-data-pagination-controls"><button class="btn btn-sm btn-outline-secondary" id="prevPage" type="button">Previous</button><span id="pageInfo" class="small text-muted">Page 1 of 1</span><button class="btn btn-sm btn-outline-secondary" id="nextPage" type="button">Next</button></div></div></div>
</div></div></section><script>
document.addEventListener('DOMContentLoaded', function () {
    var recordCountMobile = document.getElementById('recordCountMobile');
    var options = {
        recordCountFormatter: function (visible, total) {
            var text = 'Showing ' + visible + ' of ' + total + ' records';
            if (recordCountMobile) {
                recordCountMobile.textContent = text;
            }
            return text;
        },
        pageInfoFormatter: function (state) {
            return 'Page ' + state.currentPage + ' of ' + state.totalPages + ' (' + state.totalVisible + ' matches)';
        },
        emptyMessage: 'No inventory classes matched your search or status filter.'
    };
    if (typeof window.initMasterDataList === 'function') {
        window.initMasterDataList('dataTable', options);
        return;
    }
    window.__spamsPendingMasterDataLists = window.__spamsPendingMasterDataLists || [];
    window.__spamsPendingMasterDataLists.push(['dataTable', options]);
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

