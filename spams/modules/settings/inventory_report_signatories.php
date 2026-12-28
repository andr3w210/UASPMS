<?php
require_once __DIR__ . '/../../app/config/init.php';
require_role('Administrator');

$db = db();
$page_title = 'Inventory Report Signatories';
$flash = get_flash();
$errors = [];
$settingLabels = inventory_report_signatory_settings();
$settingDefaults = inventory_report_signatory_defaults();
$settings = [];
foreach ($settingLabels as $key => $label) {
    $settings[$key] = $db ? get_system_setting($db, $key, (string) ($settingDefaults[$key] ?? '')) : (string) ($settingDefaults[$key] ?? '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    request_schema_enforce(['save_signatories' => array_fill_keys(array_keys($settingLabels), ['type' => 'string', 'max' => 180])], 'action', false, 'save_signatories');
    if (!csrf_verify()) {
        $errors[] = 'Invalid CSRF token.';
    } elseif (!$db) {
        $errors[] = 'Unable to connect to the database.';
    } else {
        foreach ($settingLabels as $key => $label) {
            $settings[$key] = trim((string) ($_POST[$key] ?? ''));
        }

        $db->begin_transaction();
        try {
            $stmt = $db->prepare('INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)');
            if (!$stmt) {
                throw new RuntimeException('Unable to prepare inventory signatory settings.');
            }
            $userId = current_user_id();
            foreach ($settings as $key => $value) {
                $stmt->bind_param('ssi', $key, $value, $userId);
                if (!$stmt->execute()) {
                    throw new RuntimeException('Unable to save inventory report signatory settings.');
                }
            }
            $stmt->close();

            if (!write_audit_log($db, [
                'action' => 'update',
                'table_name' => 'system_settings',
                'record_id' => 'inventory_report_signatories',
                'module_name' => 'settings',
                'record_type' => 'system_settings',
                'action_name' => 'save_inventory_report_signatories',
                'new_values' => $settings,
                'description' => 'Updated inventory report signatory names.',
            ])) {
                throw new RuntimeException('Unable to write the settings audit record.');
            }
            $db->commit();
            if (function_exists('spams_cache_forget_prefix')) {
                spams_cache_forget_prefix('system_setting:');
            }
            set_flash('success', 'Inventory report signatories saved.');
            redirect('modules/settings/inventory_report_signatories.php');
        } catch (Throwable $e) {
            $db->rollback();
            $errors[] = $e->getMessage() !== '' ? $e->getMessage() : 'Unable to save inventory report signatory settings.';
        }
    }
}

$suppress_standard_page_header = true;
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<section class="section"><div class="row justify-content-center"><div class="col-xl-8 col-lg-10">
    <?php if ($flash): ?><div class="alert alert-<?php echo h($flash['type']); ?>"><?php echo h($flash['message']); ?></div><?php endif; ?>
    <?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?php echo h($error); ?></div><?php endforeach; ?></div><?php endif; ?>
    <div class="card shadow-sm border-0"><div class="card-body p-4"><h1 class="h3">Inventory Report Signatories</h1><p class="text-muted">Edit the role/title and name printed on IIRUP, IIRUSP, WMR, and RPCI-related reports. Supply Officer and University President are suggested defaults for request and approval roles. RPCI accountable-officer details are recorded for each supply-count session; confirm signature wording with Accounting.</p>
        <form method="post"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="save_signatories">
            <?php foreach ($settingLabels as $key => $label): ?><div class="mb-3"><label class="form-label" for="<?php echo h($key); ?>"><?php echo h($label); ?></label><input class="form-control" type="text" id="<?php echo h($key); ?>" name="<?php echo h($key); ?>" maxlength="180" value="<?php echo h($settings[$key]); ?>"></div><?php endforeach; ?>
            <div class="d-flex gap-2"><button class="btn btn-primary" type="submit">Save Signatories</button><a class="btn btn-outline-secondary" href="<?php echo h(base_url('modules/settings/index.php')); ?>">Back to Settings</a></div>
        </form>
    </div></div>
</div></div></section>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
