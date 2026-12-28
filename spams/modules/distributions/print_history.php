<?php
require_once __DIR__ . '/../../app/config/init.php';
require_login();
require_role('Administrator', 'Supply Officer', 'Property Officer', 'Viewer');

$db = db();
$page_title = 'Distribution Print History';
$body_class = 'distribution-print-history-workbench';
$suppress_standard_page_header = true;
$filter = (string) ($_GET['type'] ?? 'all');
$actionMap = [
    'par' => ['print_par'],
    'ics' => ['print_ics'],
    'acknowledgment' => ['print_acknowledgment_receipt'],
];
if ($filter !== 'all' && !isset($actionMap[$filter])) {
    $filter = 'all';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 50;
$where = "((al.record_type = 'distribution_print' AND al.action_name IN ('print_par', 'print_ics', 'print_acknowledgment_receipt'))
          OR (al.table_name = 'request_activity' AND al.action_name = 'view_page'
              AND (al.new_values LIKE ? OR al.new_values LIKE ? OR al.new_values LIKE ?)))";
$params = ['%modules/distributions/par.php%', '%modules/distributions/ics.php%', '%modules/distributions/acknowledgment_receipt.php%'];
$types = 'sss';
if ($filter !== 'all') {
    $action = $actionMap[$filter][0];
    $routeName = $filter === 'acknowledgment' ? 'acknowledgment_receipt.php' : $filter . '.php';
    $where = "((al.record_type = 'distribution_print' AND al.action_name = ?)
              OR (al.table_name = 'request_activity' AND al.action_name = 'view_page' AND al.new_values LIKE ?))";
    $params = [$action, '%modules/distributions/' . $routeName . '%'];
    $types = 'ss';
}

$total = 0;
$logs = [];
if ($db) {
    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM audit_logs al WHERE {$where}");
    if ($countStmt) {
        if ($types !== '') {
            $bind = [$types];
            foreach ($params as $index => $value) {
                $bind[] = &$params[$index];
            }
            call_user_func_array([$countStmt, 'bind_param'], $bind);
        }
        $countStmt->execute();
        $total = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
        $countStmt->close();
    }
    $pageCount = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pageCount);
    $offset = ($page - 1) * $perPage;
    $sql = "SELECT al.id, al.action_name, al.description, al.record_id, al.new_values,
                   al.created_at, COALESCE(NULLIF(u.full_name, ''), u.username, 'Unknown') AS printed_by,
                   d.document_no, d.system_reference, d.document_type
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            LEFT JOIN distributions d ON d.id = al.record_id
            WHERE {$where}
            ORDER BY al.created_at DESC, al.id DESC
            LIMIT ? OFFSET ?";
    $stmt = $db->prepare($sql);
    if ($stmt) {
        $queryParams = $params;
        $queryTypes = $types . 'ii';
        $queryParams[] = $perPage;
        $queryParams[] = $offset;
        $bind = [$queryTypes];
        foreach ($queryParams as $index => $value) {
            $bind[] = &$queryParams[$index];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind);
        $stmt->execute();
        $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
} else {
    $pageCount = 1;
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<section class="page-section">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div><div class="page-kicker">Distribution records</div><h1 class="mb-1">Print history</h1><div class="text-muted">Audit trail of opened PAR, ICS, and acknowledgment receipt print pages.</div></div>
        <a class="btn btn-outline-secondary" href="<?php echo h(base_url('modules/distributions/index.php')); ?>"><i class="bi bi-arrow-left me-1"></i>Back to Distributions</a>
    </div>
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h2 class="h5 mb-1">PAR, ICS &amp; acknowledgment receipt print requests</h2><div class="small text-muted">Opening a print page is logged; this does not confirm that a physical printer completed the job.</div></div>
            <a class="btn btn-sm btn-outline-secondary" href="<?php echo h(base_url('modules/distributions/index.php')); ?>">Back to Distributions</a>
        </div>
        <div class="card-body">
            <form method="get" class="d-flex flex-wrap align-items-end gap-2 mb-3">
                <div><label class="form-label" for="type">Document</label><select class="form-select form-select-sm" id="type" name="type"><option value="all" <?php echo $filter === 'all' ? 'selected' : ''; ?>>All</option><option value="par" <?php echo $filter === 'par' ? 'selected' : ''; ?>>PAR</option><option value="ics" <?php echo $filter === 'ics' ? 'selected' : ''; ?>>ICS</option><option value="acknowledgment" <?php echo $filter === 'acknowledgment' ? 'selected' : ''; ?>>Acknowledgment Receipt</option></select></div>
                <button class="btn btn-sm btn-primary" type="submit">Filter</button>
                <span class="small text-muted ms-auto"><?php echo number_format($total); ?> request(s)</span>
            </form>
            <div class="table-responsive"><table class="table table-sm table-striped align-middle">
                <thead><tr><th>Date / Time</th><th>Document</th><th>Document No.</th><th>Format</th><th>Opened by</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <?php
                    $metadata = json_decode((string) ($log['new_values'] ?? ''), true);
                    $actionName = (string) $log['action_name'];
                    $routePath = is_array($metadata) ? (string) ($metadata['route'] ?? '') : '';
                    if ($actionName === 'view_page') {
                        $route = basename($routePath);
                        $query = is_array($metadata['query'] ?? null) ? $metadata['query'] : [];
                        $formatValue = (string) ($query['print_format'] ?? 'long');
                        $detailId = (int) ($query['detail_id'] ?? 0);
                    } else {
                        $route = $actionName === 'print_par' ? 'par.php' : ($actionName === 'print_ics' ? 'ics.php' : 'acknowledgment_receipt.php');
                        $formatValue = is_array($metadata) ? (string) ($metadata['print_format'] ?? 'long') : 'long';
                        $detailId = is_array($metadata) ? (int) ($metadata['detail_id'] ?? 0) : 0;
                    }
                    if (!empty($metadata['consolidated'])) {
                        $route = 'consolidated_print.php';
                    }
                    $documentLabel = $route === 'par.php' ? 'PAR' : ($route === 'ics.php' ? 'ICS' : 'Acknowledgment Receipt');
                    $format = ucfirst($formatValue);
                    $documentNo = trim((string) ($log['document_no'] ?? '')) ?: (string) ($log['system_reference'] ?? '');
                    if (!empty($metadata['consolidated'])) {
                        $printUrl = base_url('modules/distributions/' . $route . '?' . http_build_query([
                            'distribution_ids' => (array) ($metadata['distribution_ids'] ?? [(int) $log['record_id']]),
                            'detail_ids' => (array) ($metadata['detail_ids'] ?? []),
                            'output_document' => 'acknowledgment_receipt',
                            'print_format' => strtolower($format),
                        ]));
                    } else {
                        $printUrl = base_url('modules/distributions/' . $route . '?id=' . (int) $log['record_id'] . ($detailId > 0 ? '&detail_id=' . $detailId : '') . '&print_format=' . strtolower($format));
                    }
                    ?>
                    <tr><td><?php echo h((string) $log['created_at']); ?></td><td><?php echo h($documentLabel); ?></td><td><?php echo h($documentNo); ?></td><td><?php echo h($format); ?></td><td><?php echo h((string) $log['printed_by']); ?></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" target="_blank" href="<?php echo h($printUrl); ?>">Open</a></td></tr>
                <?php endforeach; ?>
                <?php if (!$logs): ?><tr><td colspan="6" class="text-center text-muted py-4">No print requests recorded yet.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
            <?php if ($pageCount > 1): ?><nav aria-label="Print history pages"><ul class="pagination pagination-sm mb-0">
                <?php for ($pageNumber = max(1, $page - 4); $pageNumber <= min($pageCount, $page + 4); $pageNumber++): ?>
                    <li class="page-item <?php echo $pageNumber === $page ? 'active' : ''; ?>"><a class="page-link" href="?<?php echo h(http_build_query(['type' => $filter, 'page' => $pageNumber])); ?>"><?php echo $pageNumber; ?></a></li>
                <?php endfor; ?>
            </ul></nav><?php endif; ?>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
