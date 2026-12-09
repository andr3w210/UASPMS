<?php
require_once __DIR__ . '/../../app/config/init.php';
require_login();
$page_title = 'Asset Registry';

$db = db();
$officeId = isset($_GET['office_id']) ? (int) $_GET['office_id'] : 0;
$fundCodeFilter = trim((string) ($_GET['fund_code'] ?? ''));
$allowedFundCodes = ['01', '05', '06', '07'];
if (!in_array($fundCodeFilter, $allowedFundCodes, true)) {
    $fundCodeFilter = '';
}
$accountCodeId = max(0, (int) ($_GET['account_code_id'] ?? 0));
$search = trim($_GET['q'] ?? '');
$itemType = trim($_GET['item_type'] ?? '');
$sourceFilter = trim($_GET['source'] ?? '');
$rpcppeFilter = trim($_GET['rpcppe'] ?? '');
$brandModelFilter = trim($_GET['brand_model'] ?? '');
$serialFilter = trim($_GET['serial_no'] ?? '');
$amountMinRaw = trim($_GET['amount_min'] ?? '');
$amountMaxRaw = trim($_GET['amount_max'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 25);
$allowedPerPage = [25, 50, 100];
if (!in_array($perPage, $allowedPerPage, true)) {
    $perPage = 25;
}

if (!in_array($itemType, ['', 'equipment', 'semi_expendable'], true)) {
    $itemType = '';
}
if (!in_array($sourceFilter, ['', 'system', 'legacy'], true)) {
    $sourceFilter = '';
}
if (!in_array($rpcppeFilter, ['', 'excluded', 'included_draft', 'submitted_to_accounting', 'reconciled', 'candidate_only'], true)) {
    $rpcppeFilter = '';
}

$searchTerms = [];
if ($search !== '') {
    $searchTerms = preg_split('/\s+/', $search);
    if (!is_array($searchTerms)) {
        $searchTerms = [];
    }
    $searchTerms = array_values(array_filter(array_map('trim', $searchTerms), static function ($term) {
        return $term !== '';
    }));
}

$parseAmountFilter = static function (string $value): ?float {
    if ($value === '') {
        return null;
    }
    $normalized = str_replace(',', '', $value);
    if (!is_numeric($normalized)) {
        return null;
    }
    return (float) $normalized;
};

$amountMin = $parseAmountFilter($amountMinRaw);
$amountMax = $parseAmountFilter($amountMaxRaw);
if ($amountMin !== null && $amountMax !== null && $amountMin > $amountMax) {
    [$amountMin, $amountMax] = [$amountMax, $amountMin];
}

$rows = [];
$offices = [];
$accountCodes = [];
$summary = ['total' => 0, 'equipment' => 0, 'semi_expendable' => 0, 'legacy' => 0];
$total = 0;
$totalPages = 0;
$hasNextPage = false;
$registryAccessNotice = '';
$canViewAllOffices = false;

if ($db) {
    if (function_exists('ensure_receiving_item_variance_columns')) {
        ensure_receiving_item_variance_columns($db);
    }
    ensure_distribution_item_rpcppe_tracking_columns($db);
    ensure_legacy_assets_rpcppe_tracking_columns($db);
    ensure_legacy_assets_accountability_tracking_columns($db);

    $res = $db->query("SELECT id, office_name FROM offices WHERE is_active = 1 ORDER BY office_name ASC");
    if ($res instanceof mysqli_result) {
        $offices = $res->fetch_all(MYSQLI_ASSOC);
    }
    $accountCodeResult = $db->query("SELECT id, account_code, account_name, account_group FROM account_codes WHERE is_active = 1 AND account_group IN ('asset', 'fixed_asset', 'semi_expendable') ORDER BY account_code");
    if ($accountCodeResult instanceof mysqli_result) {
        $accountCodes = $accountCodeResult->fetch_all(MYSQLI_ASSOC);
    }
    $canViewAllOffices = rbac_has_full_registry_access();
    $allowedOfficeIds = $canViewAllOffices ? [] : current_user_active_designated_office_ids($db);
    if (!$canViewAllOffices) {
        $offices = array_values(array_filter($offices, static function (array $office) use ($allowedOfficeIds): bool {
            return in_array((int) ($office['id'] ?? 0), $allowedOfficeIds, true);
        }));

        if ($officeId <= 0 || !in_array($officeId, $allowedOfficeIds, true)) {
            $officeId = -1;
            $registryAccessNotice = 'Select an office where you have an active designation to view its property registry.';
        }
    }

    $queries = [];
    $params = [];
    $types = '';

    if ($sourceFilter !== 'legacy') {
        $systemSql = "SELECT
                did.id AS detail_id,
                did.property_number AS property_no,
                CONCAT('system:', did.id) AS asset_key,
                poi.item_type,
                COALESCE(NULLIF(ri.actual_item_description, ''), poi.item_description) AS description,
                c.classification_name,
                c.classification_family,
                did.brand,
                did.model,
                did.serial_no,
            ri.unit_cost AS amount,
                COALESCE(curr_o.office_name, o.office_name) AS office_name,
                COALESCE(curr_e.first_name, e.first_name) AS first_name,
                COALESCE(curr_e.middle_name, e.middle_name) AS middle_name,
                COALESCE(curr_e.last_name, e.last_name) AS last_name,
                COALESCE(curr_e.suffix_name, e.suffix_name) AS suffix_name,
            r.received_date AS date_acquired,
                d.distribution_date AS record_date,
                d.document_no AS document_no,
                d.document_type,
                d.id AS distribution_id,
                'system' AS source_type,
                COALESCE(did.is_rpcppe_candidate, 0) AS is_rpcppe_candidate,
                COALESCE(did.rpcppe_status, 'excluded') AS rpcppe_status,
                'active' AS accountability_status,
                '' AS last_office_name,
                '' AS last_first_name,
                '' AS last_middle_name,
                '' AS last_last_name,
                '' AS last_suffix_name
            FROM distribution_item_details did
            INNER JOIN distribution_items di ON di.id = did.distribution_item_id
            INNER JOIN distributions d ON d.id = di.distribution_id AND d.status = 'posted'
            INNER JOIN receiving_items ri ON ri.id = di.receiving_item_id
            INNER JOIN receivings r ON r.id = ri.receiving_id
            INNER JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
            LEFT JOIN purchase_orders po ON po.id = r.purchase_order_id
            LEFT JOIN funds f ON f.id = po.fund_id
            LEFT JOIN account_codes ac ON ac.id = poi.account_code_id
            LEFT JOIN classifications c ON c.id = poi.classification_id
            LEFT JOIN offices o ON o.id = d.office_id
            LEFT JOIN employees e ON e.id = d.employee_id
            LEFT JOIN offices curr_o ON curr_o.id = did.current_office_id
            LEFT JOIN employees curr_e ON curr_e.id = did.current_employee_id
            WHERE poi.item_type IN ('equipment', 'semi_expendable')
              AND did.is_distributed = 1
              AND (did.is_disposed IS NULL OR did.is_disposed = 0)
              AND UPPER(COALESCE(NULLIF(ri.actual_item_description, ''), poi.item_description)) NOT LIKE '%RPCPPE%RECONCILIATION%ADJUSTMENT%'
              AND UPPER(TRIM(COALESCE(NULLIF(ri.actual_item_description, ''), poi.item_description))) NOT IN ('SUBTOTAL', 'TOTAL', 'GRAND TOTAL')";

        if ($officeId !== 0) {
            $systemSql .= " AND COALESCE(did.current_office_id, d.office_id) = ?";
            $types .= 'i';
            $params[] = $officeId;
        }
        if ($fundCodeFilter !== '') {
            $systemSql .= " AND LPAD(COALESCE(NULLIF(TRIM(f.fund_source), ''), NULLIF(TRIM(f.fund_code), '')), 2, '0') = ?";
            $types .= 's';
            $params[] = $fundCodeFilter;
        }
        if ($accountCodeId > 0) {
            $systemSql .= " AND poi.account_code_id = ?";
            $types .= 'i';
            $params[] = $accountCodeId;
        }
        if ($searchTerms !== []) {
            $systemSearchColumns = [
                'did.property_number',
                "COALESCE(NULLIF(ri.actual_item_description, ''), poi.item_description)",
                'c.classification_name',
                'c.classification_family',
                'COALESCE(curr_o.office_name, o.office_name)',
                'COALESCE(curr_e.first_name, e.first_name)',
                'COALESCE(curr_e.last_name, e.last_name)',
                'did.brand',
                'did.model',
                'did.serial_no',
            ];

            foreach ($searchTerms as $term) {
                $orParts = [];
                foreach ($systemSearchColumns as $column) {
                    $orParts[] = $column . ' LIKE ?';
                }
                $systemSql .= ' AND (' . implode(' OR ', $orParts) . ')';

                $searchLike = '%' . $term . '%';
                $types .= str_repeat('s', count($systemSearchColumns));
                foreach ($systemSearchColumns as $_unused) {
                    $params[] = $searchLike;
                }
            }
        }
        if ($itemType !== '') {
            $systemSql .= " AND poi.item_type = ?";
            $types .= 's';
            $params[] = $itemType;
        }
        if ($brandModelFilter !== '') {
            $systemSql .= " AND (did.brand LIKE ? OR did.model LIKE ? OR CONCAT(COALESCE(did.brand, ''), ' ', COALESCE(did.model, '')) LIKE ?)";
            $brandModelLike = '%' . $brandModelFilter . '%';
            $types .= 'sss';
            $params[] = $brandModelLike;
            $params[] = $brandModelLike;
            $params[] = $brandModelLike;
        }
        if ($serialFilter !== '') {
            $systemSql .= " AND did.serial_no LIKE ?";
            $types .= 's';
            $params[] = '%' . $serialFilter . '%';
        }
        if ($amountMin !== null) {
            $systemSql .= " AND ri.unit_cost >= ?";
            $types .= 'd';
            $params[] = $amountMin;
        }
        if ($amountMax !== null) {
            $systemSql .= " AND ri.unit_cost <= ?";
            $types .= 'd';
            $params[] = $amountMax;
        }
        if ($dateFrom !== '') {
            $systemSql .= " AND d.distribution_date >= ?";
            $types .= 's';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $systemSql .= " AND d.distribution_date <= ?";
            $types .= 's';
            $params[] = $dateTo;
        }
        if ($rpcppeFilter !== '') {
            if ($rpcppeFilter === 'candidate_only') {
                $systemSql .= " AND COALESCE(did.is_rpcppe_candidate, 0) = 1";
            } else {
                $systemSql .= " AND COALESCE(did.rpcppe_status, 'excluded') = ?";
                $types .= 's';
                $params[] = $rpcppeFilter;
            }
        }

        $queries[] = $systemSql;
    }

    if ($sourceFilter !== 'system') {
        $legacySql = "SELECT
                la.id AS detail_id,
                la.property_number AS property_no,
                CONCAT('legacy:', la.id) AS asset_key,
                la.item_type,
                la.item_description AS description,
                c.classification_name,
                c.classification_family,
                la.brand,
                la.model,
                la.serial_no,
            la.acquisition_cost AS amount,
                o.office_name,
                e.first_name,
                e.middle_name,
                e.last_name,
                e.suffix_name,
            la.acquisition_date AS date_acquired,
                la.acquisition_date AS record_date,
                'Beginning Balance' AS document_no,
                'legacy' AS document_type,
                0 AS distribution_id,
                'legacy' AS source_type,
                COALESCE(la.is_rpcppe_candidate, 0) AS is_rpcppe_candidate,
                COALESCE(la.rpcppe_status, 'excluded') AS rpcppe_status,
                COALESCE(la.accountability_status, 'active') AS accountability_status,
                COALESCE(last_o.office_name, '') AS last_office_name,
                COALESCE(last_e.first_name, '') AS last_first_name,
                COALESCE(last_e.middle_name, '') AS last_middle_name,
                COALESCE(last_e.last_name, '') AS last_last_name,
                COALESCE(last_e.suffix_name, '') AS last_suffix_name
            FROM legacy_assets la
            LEFT JOIN classifications c ON c.id = la.classification_id
            LEFT JOIN funds f ON f.id = la.fund_id
            LEFT JOIN account_codes ac ON ac.id = la.account_code_id
            LEFT JOIN offices o ON o.id = la.office_id
            LEFT JOIN employees e ON e.id = la.employee_id
            LEFT JOIN offices last_o ON last_o.id = la.last_office_id
            LEFT JOIN employees last_e ON last_e.id = la.last_employee_id
            WHERE la.is_active = 1
              AND UPPER(la.item_description) NOT LIKE '%RPCPPE%RECONCILIATION%ADJUSTMENT%'
              AND UPPER(TRIM(la.item_description)) NOT IN ('SUBTOTAL', 'TOTAL', 'GRAND TOTAL')
              AND la.item_type IN ('equipment', 'semi_expendable')";

        if ($officeId !== 0) {
            $legacySql .= " AND (la.office_id = ? OR (COALESCE(la.accountability_status, 'active') = 'for_reconciliation' AND la.last_office_id = ?))";
            $types .= 'ii';
            $params[] = $officeId;
            $params[] = $officeId;
        }
        if ($fundCodeFilter !== '') {
            $legacySql .= " AND LPAD(COALESCE(NULLIF(TRIM(f.fund_source), ''), NULLIF(TRIM(f.fund_code), '')), 2, '0') = ?";
            $types .= 's';
            $params[] = $fundCodeFilter;
        }
        if ($accountCodeId > 0) {
            $legacySql .= " AND la.account_code_id = ?";
            $types .= 'i';
            $params[] = $accountCodeId;
        }
        if ($searchTerms !== []) {
            $legacySearchColumns = [
                'la.property_number',
                'la.item_description',
                'c.classification_name',
                'c.classification_family',
                'o.office_name',
                'last_o.office_name',
                'e.first_name',
                'e.last_name',
                'last_e.first_name',
                'last_e.last_name',
                'la.brand',
                'la.model',
                'la.serial_no',
                "CASE WHEN COALESCE(la.accountability_status, 'active') = 'for_reconciliation' THEN 'For Reconciliation' ELSE 'Active' END",
            ];

            foreach ($searchTerms as $term) {
                $orParts = [];
                foreach ($legacySearchColumns as $column) {
                    $orParts[] = $column . ' LIKE ?';
                }
                $legacySql .= ' AND (' . implode(' OR ', $orParts) . ')';

                $searchLike = '%' . $term . '%';
                $types .= str_repeat('s', count($legacySearchColumns));
                foreach ($legacySearchColumns as $_unused) {
                    $params[] = $searchLike;
                }
            }
        }
        if ($itemType !== '') {
            $legacySql .= " AND la.item_type = ?";
            $types .= 's';
            $params[] = $itemType;
        }
        if ($brandModelFilter !== '') {
            $legacySql .= " AND (la.brand LIKE ? OR la.model LIKE ? OR CONCAT(COALESCE(la.brand, ''), ' ', COALESCE(la.model, '')) LIKE ?)";
            $brandModelLike = '%' . $brandModelFilter . '%';
            $types .= 'sss';
            $params[] = $brandModelLike;
            $params[] = $brandModelLike;
            $params[] = $brandModelLike;
        }
        if ($serialFilter !== '') {
            $legacySql .= " AND la.serial_no LIKE ?";
            $types .= 's';
            $params[] = '%' . $serialFilter . '%';
        }
        if ($amountMin !== null) {
            $legacySql .= " AND la.acquisition_cost >= ?";
            $types .= 'd';
            $params[] = $amountMin;
        }
        if ($amountMax !== null) {
            $legacySql .= " AND la.acquisition_cost <= ?";
            $types .= 'd';
            $params[] = $amountMax;
        }
        if ($dateFrom !== '') {
            $legacySql .= " AND (la.acquisition_date IS NULL OR la.acquisition_date >= ?)";
            $types .= 's';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $legacySql .= " AND (la.acquisition_date IS NULL OR la.acquisition_date <= ?)";
            $types .= 's';
            $params[] = $dateTo;
        }
        if ($rpcppeFilter !== '') {
            if ($rpcppeFilter === 'candidate_only') {
                $legacySql .= " AND COALESCE(la.is_rpcppe_candidate, 0) = 1";
            } else {
                $legacySql .= " AND COALESCE(la.rpcppe_status, 'excluded') = ?";
                $types .= 's';
                $params[] = $rpcppeFilter;
            }
        }

        $queries[] = $legacySql;
    }

    if ($queries) {
        $unionSql = implode(" UNION ALL ", $queries);
        $countSql = "SELECT COUNT(*) AS total FROM (" . $unionSql . ") asset_registry_rows";
        $dataSql = "SELECT * FROM (" . $unionSql . ") asset_registry_rows ORDER BY record_date DESC, property_no DESC, detail_id DESC";
        $summarySql = "
            SELECT
                COUNT(*) AS total_count,
                SUM(CASE WHEN item_type = 'equipment' THEN 1 ELSE 0 END) AS equipment_count,
                SUM(CASE WHEN item_type = 'semi_expendable' THEN 1 ELSE 0 END) AS semi_count,
                SUM(CASE WHEN source_type = 'legacy' THEN 1 ELSE 0 END) AS legacy_count
            FROM (" . $unionSql . ") asset_registry_rows
        ";

        $pageData = paginate($db, $countSql, $dataSql, $params, $types, $page, $perPage);
        $rows = $pageData['data'];
        $total = $pageData['total'];
        $page = $pageData['page'];
        $totalPages = $pageData['total_pages'];
        $hasNextPage = $page < $totalPages;

        if (!$hasNextPage && !empty($rows) && count($rows) === $perPage) {
            $probeSql = "SELECT 1 FROM (" . $unionSql . ") asset_registry_rows ORDER BY record_date DESC, property_no DESC, detail_id DESC LIMIT 1 OFFSET ?";
            $probeStmt = $db->prepare($probeSql);
            if ($probeStmt) {
                $probeTypes = $types . 'i';
                $probeParams = $params;
                $probeParams[] = $page * $perPage;

                $refs = [$probeTypes];
                foreach ($probeParams as $key => $value) {
                    $refs[] = &$probeParams[$key];
                }
                call_user_func_array([$probeStmt, 'bind_param'], $refs);

                $probeStmt->execute();
                $probeResult = $probeStmt->get_result();
                $hasNextPage = $probeResult instanceof mysqli_result && (bool) $probeResult->fetch_row();
                $probeStmt->close();
            }
        }

        if ($hasNextPage && $totalPages <= $page) {
            $totalPages = $page + 1;
        }

        $summaryStmt = $db->prepare($summarySql);
        if ($summaryStmt) {
            if ($types !== '') {
                $refs = [$types];
                foreach ($params as $key => $value) {
                    $refs[] = &$params[$key];
                }
                call_user_func_array([$summaryStmt, 'bind_param'], $refs);
            }
            $summaryStmt->execute();
            $summaryRow = $summaryStmt->get_result()->fetch_assoc();
            $summaryStmt->close();

            if ($summaryRow) {
                $summary = [
                    'total' => (int) ($summaryRow['total_count'] ?? 0),
                    'equipment' => (int) ($summaryRow['equipment_count'] ?? 0),
                    'semi_expendable' => (int) ($summaryRow['semi_count'] ?? 0),
                    'legacy' => (int) ($summaryRow['legacy_count'] ?? 0),
                ];
            }
        }

        if (isset($_GET['export']) && $_GET['export'] === 'csv') {
            $exportStmt = $db->prepare($dataSql);
            $exportRows = [];
            if ($exportStmt) {
                if ($types !== '') {
                    $refs = [$types];
                    foreach ($params as $key => $value) {
                        $refs[] = &$params[$key];
                    }
                    call_user_func_array([$exportStmt, 'bind_param'], $refs);
                }
                $exportStmt->execute();
                $result = $exportStmt->get_result();
                if ($result instanceof mysqli_result) {
                    $exportRows = $result->fetch_all(MYSQLI_ASSOC);
                }
                $exportStmt->close();
            }

            $filename = 'asset_registry_export_' . date('Y-m-d_H-i-s') . '.csv';
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');

            $output = fopen('php://output', 'w');
            if ($output !== false) {
                fputcsv($output, [
                    'Source',
                    'Property Number',
                    'Item Type',
                    'Classification',
                    'Classification Family',
                    'Description',
                    'Brand',
                    'Model',
                    'Serial No',
                    'Amount',
                    'Date Acquired',
                    'Office',
                    'Accountable Person',
                    'Reference',
                    'Record Date',
                    'RPCPPE',
                ]);

                foreach ($exportRows as $row) {
                    fputcsv($output, [
                        registry_source_label((string) ($row['source_type'] ?? 'system')),
                        $row['property_no'] ?? '',
                        $row['item_type'] ?? '',
                        $row['classification_name'] ?? '',
                        $row['classification_family'] ?? '',
                        preg_replace('/\s+/', ' ', (string) ($row['description'] ?? '')),
                        $row['brand'] ?? '',
                        $row['model'] ?? '',
                        $row['serial_no'] ?? '',
                        number_format((float) ($row['amount'] ?? 0), 2, '.', ''),
                        $row['date_acquired'] ?? '',
                        $row['office_name'] ?? '',
                        employee_display_name_from_row($row),
                        $row['document_no'] ?? '',
                        $row['record_date'] ?? '',
                        ($row['source_type'] ?? '') === 'legacy'
                            ? rpcppe_status_label((string) ($row['rpcppe_status'] ?? 'excluded'))
                            : 'System Asset',
                    ]);
                }

                fclose($output);
            }
            exit;
        }
    }
}

function employee_display_name_from_row(array $row): string
{
    if (function_exists('employee_display_name')) {
        return employee_display_name($row);
    }
    $parts = [
        trim((string) ($row['first_name'] ?? '')),
        trim((string) ($row['middle_name'] ?? '')),
        trim((string) ($row['last_name'] ?? '')),
        trim((string) ($row['suffix_name'] ?? '')),
    ];
    return trim(implode(' ', array_filter($parts)));
}

function employee_display_name_from_prefixed_row(array $row, string $prefix): string
{
    $parts = [
        trim((string) ($row[$prefix . 'first_name'] ?? '')),
        trim((string) ($row[$prefix . 'middle_name'] ?? '')),
        trim((string) ($row[$prefix . 'last_name'] ?? '')),
        trim((string) ($row[$prefix . 'suffix_name'] ?? '')),
    ];
    return trim(implode(' ', array_filter($parts)));
}

function registry_source_label(string $sourceType): string
{
    return $sourceType === 'legacy' ? 'Beginning Balance' : 'System Transaction';
}

function build_registry_url(array $overrides = []): string
{
    $params = [
        'office_id' => $_GET['office_id'] ?? '',
        'fund_code' => $_GET['fund_code'] ?? '',
        'account_code_id' => $_GET['account_code_id'] ?? '',
        'q' => $_GET['q'] ?? '',
        'item_type' => $_GET['item_type'] ?? '',
        'source' => $_GET['source'] ?? '',
        'rpcppe' => $_GET['rpcppe'] ?? '',
        'brand_model' => $_GET['brand_model'] ?? '',
        'serial_no' => $_GET['serial_no'] ?? '',
        'amount_min' => $_GET['amount_min'] ?? '',
        'amount_max' => $_GET['amount_max'] ?? '',
        'date_from' => $_GET['date_from'] ?? '',
        'date_to' => $_GET['date_to'] ?? '',
        'per_page' => $_GET['per_page'] ?? 25,
        'page' => $_GET['page'] ?? 1,
    ];

    foreach ($overrides as $key => $value) {
        $params[$key] = $value;
    }

    return '?' . http_build_query(array_filter($params, static function ($value) {
        return $value !== '' && $value !== null;
    }));
}

function render_registry_pagination(int $page, int $totalPages, bool $hasNextPage): string
{
    $startPage = max(1, $page - 2);
    $endPage = min($totalPages, $page + 2);
    $nextDisabled = !$hasNextPage && $page >= $totalPages;

    ob_start();
    ?>
    <nav aria-label="Asset registry pagination">
        <ul class="pagination pagination-sm mb-0">
            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                <a class="page-link" href="<?php echo $page <= 1 ? '#' : h(build_registry_url(['page' => $page - 1])); ?>">Previous</a>
            </li>
            <?php for ($pageNumber = $startPage; $pageNumber <= $endPage; $pageNumber++): ?>
                <li class="page-item <?php echo $pageNumber === $page ? 'active' : ''; ?>">
                    <a class="page-link" href="<?php echo h(build_registry_url(['page' => $pageNumber])); ?>">
                        <?php echo number_format($pageNumber); ?>
                    </a>
                </li>
            <?php endfor; ?>
            <li class="page-item <?php echo $nextDisabled ? 'disabled' : ''; ?>">
                <a class="page-link" href="<?php echo $nextDisabled ? '#' : h(build_registry_url(['page' => $page + 1])); ?>">Next</a>
            </li>
        </ul>
    </nav>
    <?php

    return (string) ob_get_clean();
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';

$rangeStart = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$rangeEnd = $total > 0 ? min($total, $rangeStart + count($rows) - 1) : 0;
$shouldShowPagination = $total > $perPage || $totalPages > 1 || $page > 1 || $hasNextPage;
$activeFilterCount = ($officeId > 0 ? 1 : 0) + ($accountCodeId > 0 ? 1 : 0);
foreach ([$fundCodeFilter, $search, $itemType, $sourceFilter, $brandModelFilter, $serialFilter, $dateFrom, $dateTo] as $filterValue) {
    if ((string) $filterValue !== '') {
        $activeFilterCount++;
    }
}
$amountFilterCount = ($amountMin !== null ? 1 : 0) + ($amountMax !== null ? 1 : 0);
$activeFilterCount += $amountFilterCount;
$hasAdvancedFiltersActive = $officeId > 0
    || $fundCodeFilter !== ''
    || $accountCodeId > 0
    || $itemType !== ''
    || $sourceFilter !== ''
    || $rpcppeFilter !== ''
    || $brandModelFilter !== ''
    || $serialFilter !== ''
    || $amountMin !== null
    || $amountMax !== null
    || $dateFrom !== ''
    || $dateTo !== '';
$advancedFilterCount = ($officeId > 0 ? 1 : 0) + ($accountCodeId > 0 ? 1 : 0);
foreach ([$fundCodeFilter, $itemType, $sourceFilter, $rpcppeFilter, $brandModelFilter, $serialFilter, $dateFrom, $dateTo] as $advancedValue) {
    if ((string) $advancedValue !== '') {
        $advancedFilterCount++;
    }
}

$selectedFundLabel = $fundCodeFilter !== '' ? $fundCodeFilter : '';
$selectedAccountCodeLabel = '';
foreach ($accountCodes as $accountCode) {
    if ((int) ($accountCode['id'] ?? 0) === $accountCodeId) {
        $selectedAccountCodeLabel = trim((string) ($accountCode['account_code'] ?? '') . ' - ' . (string) ($accountCode['account_name'] ?? ''));
        break;
    }
}
$advancedFilterCount += $amountFilterCount;

$selectedOfficeName = '';
if ($officeId > 0) {
    foreach ($offices as $office) {
        if ((int) ($office['id'] ?? 0) === $officeId) {
            $selectedOfficeName = trim((string) ($office['office_name'] ?? ''));
            break;
        }
    }
}

$activeFilters = [];
if ($search !== '') {
    $activeFilters[] = [
        'label' => 'Search: ' . $search,
        'url' => build_registry_url(['q' => '', 'page' => 1]),
    ];
}
if ($selectedOfficeName !== '') {
    $activeFilters[] = [
        'label' => 'Office: ' . $selectedOfficeName,
        'url' => build_registry_url(['office_id' => '', 'page' => 1]),
    ];
}
if ($selectedFundLabel !== '') {
    $activeFilters[] = [
        'label' => 'Fund Code: ' . $selectedFundLabel,
        'url' => build_registry_url(['fund_code' => '', 'page' => 1]),
    ];
}
if ($selectedAccountCodeLabel !== '') {
    $activeFilters[] = [
        'label' => 'Account Code: ' . $selectedAccountCodeLabel,
        'url' => build_registry_url(['account_code_id' => '', 'page' => 1]),
    ];
}
if ($itemType !== '') {
    $activeFilters[] = [
        'label' => 'Type: ' . ($itemType === 'semi_expendable' ? 'Semi-Expendable' : 'Equipment'),
        'url' => build_registry_url(['item_type' => '', 'page' => 1]),
    ];
}
if ($sourceFilter !== '') {
    $activeFilters[] = [
        'label' => 'Source: ' . ($sourceFilter === 'legacy' ? 'Beginning Balance' : 'System Transactions'),
        'url' => build_registry_url(['source' => '', 'page' => 1]),
    ];
}
if ($rpcppeFilter !== '') {
    $rpcppeLabelMap = [
        'candidate_only' => 'RPCPPE Candidate Only',
        'excluded' => 'RPCPPE Excluded',
        'included_draft' => 'RPCPPE Included Draft',
        'submitted_to_accounting' => 'RPCPPE Submitted',
        'reconciled' => 'RPCPPE Reconciled',
    ];
    $activeFilters[] = [
        'label' => $rpcppeLabelMap[$rpcppeFilter] ?? ('RPCPPE: ' . $rpcppeFilter),
        'url' => build_registry_url(['rpcppe' => '', 'page' => 1]),
    ];
}
if ($brandModelFilter !== '') {
    $activeFilters[] = [
        'label' => 'Brand/Model: ' . $brandModelFilter,
        'url' => build_registry_url(['brand_model' => '', 'page' => 1]),
    ];
}
if ($serialFilter !== '') {
    $activeFilters[] = [
        'label' => 'Serial: ' . $serialFilter,
        'url' => build_registry_url(['serial_no' => '', 'page' => 1]),
    ];
}
if ($amountMin !== null || $amountMax !== null) {
    $amountLabel = 'Amount';
    if ($amountMin !== null && $amountMax !== null) {
        $amountLabel .= ': ' . number_format($amountMin, 2) . ' to ' . number_format($amountMax, 2);
    } elseif ($amountMin !== null) {
        $amountLabel .= ': min ' . number_format($amountMin, 2);
    } else {
        $amountLabel .= ': max ' . number_format((float) $amountMax, 2);
    }
    $activeFilters[] = [
        'label' => $amountLabel,
        'url' => build_registry_url(['amount_min' => '', 'amount_max' => '', 'page' => 1]),
    ];
}
if ($dateFrom !== '' || $dateTo !== '') {
    $dateLabel = 'Date';
    if ($dateFrom !== '' && $dateTo !== '') {
        $dateLabel .= ': ' . $dateFrom . ' to ' . $dateTo;
    } elseif ($dateFrom !== '') {
        $dateLabel .= ': from ' . $dateFrom;
    } else {
        $dateLabel .= ': up to ' . $dateTo;
    }
    $activeFilters[] = [
        'label' => $dateLabel,
        'url' => build_registry_url(['date_from' => '', 'date_to' => '', 'page' => 1]),
    ];
}
?>
<section class="page-section">
    <div class="row g-4 mx-0">
        <div class="col-12">
            <div class="card">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
                        <div>
                            <div class="text-uppercase small text-muted fw-semibold">Registry Workspace</div>
                            <h4 class="mb-1">Asset Registry</h4>
                            <div class="text-muted">List and search all active equipment and semi-expendable assets from system and beginning balance records.</div>
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            <a href="<?php echo h(base_url('modules/property/encode_legacy_asset.php')); ?>" class="btn btn-primary">
                                <i class="bi bi-plus-circle me-1"></i>Encode Legacy Asset
                            </a>
                            <a href="<?php echo h(build_registry_url(['export' => 'csv', 'page' => 1])); ?>" class="btn btn-outline-success">
                                <i class="bi bi-download me-1"></i>Export CSV
                            </a>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-sm-6 col-xl-3">
                            <div class="border rounded-3 p-3 h-100 bg-light-subtle">
                                <div class="small text-muted">Total Active Assets</div>
                                <div class="fs-4 fw-semibold"><?php echo number_format((int) $summary['total']); ?></div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-xl-3">
                            <div class="border rounded-3 p-3 h-100 bg-light-subtle">
                                <div class="small text-muted">Equipment</div>
                                <div class="fs-4 fw-semibold"><?php echo number_format((int) $summary['equipment']); ?></div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-xl-3">
                            <div class="border rounded-3 p-3 h-100 bg-light-subtle">
                                <div class="small text-muted">Semi-Expendable</div>
                                <div class="fs-4 fw-semibold"><?php echo number_format((int) $summary['semi_expendable']); ?></div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-xl-3">
                            <div class="border rounded-3 p-3 h-100 bg-light-subtle">
                                <div class="small text-muted">Beginning Balance</div>
                                <div class="fs-4 fw-semibold"><?php echo number_format((int) $summary['legacy']); ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <span class="small text-muted fw-semibold">Quick filters:</span>
                        <a href="<?php echo h(build_registry_url(['item_type' => 'equipment', 'source' => '', 'rpcppe' => '', 'page' => 1])); ?>" class="btn btn-sm <?php echo $itemType === 'equipment' ? 'btn-primary' : 'btn-outline-secondary'; ?>">Equipment</a>
                        <a href="<?php echo h(build_registry_url(['item_type' => 'semi_expendable', 'source' => '', 'rpcppe' => '', 'page' => 1])); ?>" class="btn btn-sm <?php echo $itemType === 'semi_expendable' ? 'btn-primary' : 'btn-outline-secondary'; ?>">Semi-Expendable</a>
                        <a href="<?php echo h(build_registry_url(['source' => 'system', 'item_type' => '', 'rpcppe' => '', 'page' => 1])); ?>" class="btn btn-sm <?php echo $sourceFilter === 'system' ? 'btn-primary' : 'btn-outline-secondary'; ?>">System Transactions</a>
                        <a href="<?php echo h(build_registry_url(['source' => 'legacy', 'item_type' => '', 'rpcppe' => '', 'page' => 1])); ?>" class="btn btn-sm <?php echo $sourceFilter === 'legacy' ? 'btn-primary' : 'btn-outline-secondary'; ?>">Beginning Balance</a>
                        <a href="<?php echo h(build_registry_url(['rpcppe' => 'candidate_only', 'item_type' => '', 'source' => '', 'page' => 1])); ?>" class="btn btn-sm <?php echo $rpcppeFilter === 'candidate_only' ? 'btn-primary' : 'btn-outline-secondary'; ?>">RPCPPE Candidates</a>
                    </div>

                    <?php if ($registryAccessNotice !== ''): ?>
                        <div class="alert alert-info">
                            <?php echo h($registryAccessNotice); ?>
                        </div>
                    <?php endif; ?>

                    <form method="get" id="registryFiltersForm" class="asset-registry-filters border rounded-3 p-3 mb-3 bg-body-tertiary">
                        <input type="hidden" name="page" value="1" id="registryPageReset">
                        <div class="row g-3 align-items-end">
                            <div class="col-lg-7">
                                <label class="form-label">Quick Search</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                                    <input type="search" name="q" id="registryQuickSearch" class="form-control" value="<?php echo h($search); ?>" placeholder="Property no., description, classification, office, accountable, brand, model, serial">
                                </div>
                            </div>
                            <div class="col-sm-6 col-lg-2">
                                <label class="form-label">Rows</label>
                                <select name="per_page" class="form-select" data-autosubmit="true">
                                    <?php foreach ($allowedPerPage as $perPageOption): ?>
                                        <option value="<?php echo $perPageOption; ?>" <?php echo $perPage === $perPageOption ? 'selected' : ''; ?>>
                                            <?php echo $perPageOption; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-6 col-lg-3 d-grid gap-2 d-sm-flex justify-content-sm-end">
                                <button class="btn btn-primary" type="submit">Search</button>
                                <button class="btn btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#registryAdvancedFilters" aria-expanded="<?php echo $hasAdvancedFiltersActive ? 'true' : 'false'; ?>">
                                    Advanced<?php echo $advancedFilterCount > 0 ? ' (' . number_format($advancedFilterCount) . ')' : ''; ?>
                                </button>
                                <a href="<?php echo h(build_registry_url(['office_id' => '', 'fund_code' => '', 'account_code_id' => '', 'q' => '', 'item_type' => '', 'source' => '', 'brand_model' => '', 'serial_no' => '', 'amount_min' => '', 'amount_max' => '', 'date_from' => '', 'date_to' => '', 'per_page' => 25, 'page' => 1])); ?>" class="btn btn-outline-danger">Clear</a>
                            </div>
                        </div>
                        <div class="small text-muted mt-2">Enter a keyword, then click Search. Use Advanced for office, fund, account code, type, source, brand/model, serial, amount, and date filters.</div>
                        <div id="registryAdvancedFilters" class="collapse <?php echo $hasAdvancedFiltersActive ? 'show' : ''; ?> mt-3">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label">Office</label>
                                    <select name="office_id" class="form-select" data-autosubmit="true">
                                        <?php if (!empty($canViewAllOffices)): ?>
                                            <option value="">All Offices</option>
                                        <?php else: ?>
                                            <option value="">Select Office</option>
                                        <?php endif; ?>
                                        <?php foreach ($offices as $office): ?>
                                            <option value="<?php echo (int) $office['id']; ?>" <?php echo $officeId === (int) $office['id'] ? 'selected' : ''; ?>>
                                                <?php echo h($office['office_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Fund Code</label>
                                    <select name="fund_code" class="form-select" data-autosubmit="true">
                                        <option value="">All Fund Codes</option>
                                        <option value="01" <?php echo $fundCodeFilter === '01' ? 'selected' : ''; ?>>01</option>
                                        <option value="05" <?php echo $fundCodeFilter === '05' ? 'selected' : ''; ?>>05</option>
                                        <option value="06" <?php echo $fundCodeFilter === '06' ? 'selected' : ''; ?>>06</option>
                                        <option value="07" <?php echo $fundCodeFilter === '07' ? 'selected' : ''; ?>>07</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Account Code</label>
                                    <select name="account_code_id" class="form-select" data-autosubmit="true">
                                        <option value="">All Account Codes</option>
                                        <?php foreach ($accountCodes as $accountCode): ?>
                                            <option value="<?php echo (int) $accountCode['id']; ?>" <?php echo $accountCodeId === (int) $accountCode['id'] ? 'selected' : ''; ?>>
                                                <?php echo h(($accountCode['account_code'] ?? '') . ' - ' . ($accountCode['account_name'] ?? '')); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Item Type</label>
                                    <select name="item_type" class="form-select" data-autosubmit="true">
                                        <option value="">All Types</option>
                                        <option value="equipment" <?php echo $itemType === 'equipment' ? 'selected' : ''; ?>>Equipment</option>
                                        <option value="semi_expendable" <?php echo $itemType === 'semi_expendable' ? 'selected' : ''; ?>>Semi-Expendable</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Source</label>
                                    <select name="source" class="form-select" data-autosubmit="true">
                                        <option value="">All Sources</option>
                                        <option value="system" <?php echo $sourceFilter === 'system' ? 'selected' : ''; ?>>System Transactions</option>
                                        <option value="legacy" <?php echo $sourceFilter === 'legacy' ? 'selected' : ''; ?>>Beginning Balance</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">RPCPPE</label>
                                    <select name="rpcppe" class="form-select" data-autosubmit="true">
                                        <option value="">All RPCPPE States</option>
                                        <option value="candidate_only" <?php echo $rpcppeFilter === 'candidate_only' ? 'selected' : ''; ?>>Candidate Only</option>
                                        <option value="excluded" <?php echo $rpcppeFilter === 'excluded' ? 'selected' : ''; ?>>Excluded</option>
                                        <option value="included_draft" <?php echo $rpcppeFilter === 'included_draft' ? 'selected' : ''; ?>>Included Draft</option>
                                        <option value="submitted_to_accounting" <?php echo $rpcppeFilter === 'submitted_to_accounting' ? 'selected' : ''; ?>>Submitted</option>
                                        <option value="reconciled" <?php echo $rpcppeFilter === 'reconciled' ? 'selected' : ''; ?>>Reconciled</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Serial No.</label>
                                    <input type="text" name="serial_no" class="form-control" value="<?php echo h($serialFilter); ?>" placeholder="Search serial">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Brand / Model</label>
                                    <input type="text" name="brand_model" class="form-control" value="<?php echo h($brandModelFilter); ?>" placeholder="Search brand or model">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Amount Min</label>
                                    <input type="number" name="amount_min" class="form-control" value="<?php echo h($amountMinRaw); ?>" placeholder="0.00" min="0" step="0.01">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Amount Max</label>
                                    <input type="number" name="amount_max" class="form-control" value="<?php echo h($amountMaxRaw); ?>" placeholder="0.00" min="0" step="0.01">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">From</label>
                                    <input type="date" name="date_from" class="form-control" value="<?php echo h($dateFrom); ?>" data-autosubmit="true">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">To</label>
                                    <input type="date" name="date_to" class="form-control" value="<?php echo h($dateTo); ?>" data-autosubmit="true">
                                </div>
                            </div>
                        </div>
                    </form>

                    <?php if (!empty($activeFilters)): ?>
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 asset-registry-active-filters">
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($activeFilters as $filter): ?>
                                    <a href="<?php echo h($filter['url']); ?>" class="asset-filter-chip text-decoration-none" title="Remove filter">
                                        <span><?php echo h($filter['label']); ?></span>
                                        <i class="bi bi-x-circle-fill" aria-hidden="true"></i>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                            <a href="<?php echo h(build_registry_url(['office_id' => '', 'fund_code' => '', 'account_code_id' => '', 'q' => '', 'item_type' => '', 'source' => '', 'brand_model' => '', 'serial_no' => '', 'amount_min' => '', 'amount_max' => '', 'date_from' => '', 'date_to' => '', 'per_page' => 25, 'page' => 1])); ?>" class="small text-decoration-none">Clear all filters</a>
                        </div>
                    <?php endif; ?>

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <div class="small text-muted">
                            <?php if ($total > 0): ?>
                                Showing <?php echo number_format($rangeStart); ?>-<?php echo number_format($rangeEnd); ?> of <?php echo number_format($total); ?> matching assets
                            <?php else: ?>
                                No assets matched the current filters
                            <?php endif; ?>
                        </div>
                        <div class="small text-muted"><?php echo $activeFilterCount > 0 ? number_format($activeFilterCount) . ' active filter(s)' : 'No active filters'; ?></div>
                    </div>

                    <?php if ($shouldShowPagination): ?>
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <div class="small text-muted">
                                Page <?php echo number_format($page); ?> of <?php echo number_format(max($totalPages, $page)); ?>
                            </div>
                            <?php echo render_registry_pagination($page, max($totalPages, $page), $hasNextPage); ?>
                        </div>
                    <?php endif; ?>

                <form method="get" action="<?php echo h(base_url('modules/property/tags.php')); ?>" target="_blank" class="mb-0" id="propertyRegistryBulkQrForm">
                    <input type="hidden" name="bulk" value="1">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 p-3 border rounded bg-light">
                        <div class="small text-muted">Select rows to open their QR tags in a single print batch.</div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <label class="small mb-0 ua-style-cursor-pointer-63d058f">
                                <input type="checkbox" id="selectAllRegistryAssets" class="me-1"> Select all visible rows
                            </label>
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-printer me-1"></i>Open Selected QR Tags
                            </button>
                        </div>
                    </div>
                    <div class="table-responsive mobile-table-frame asset-registry-table-frame workspace-filter-panel" id="assetRegistryTableFrame">
                    <table class="table table-sm align-middle" id="assetRegistryTable" data-no-table-search>
                        <thead>
                            <tr>
                                <th class="ua-style-width-42px-9620550"><span class="visually-hidden">Select</span></th>
                                <th class="asset-col-primary ua-style-min-width-180px-a3a2743">Asset</th>
                                <th class="asset-col-classification ua-style-min-width-300px-7796e52">Asset Details</th>
                                <th class="asset-col-item-details ua-style-min-width-180px-a3a2743">Item Details</th>
                                <th class="asset-col-amount ua-style-min-width-180px-a3a2743">Amount</th>
                                <th class="asset-col-date ua-style-min-width-160px-1cf2946">Date Acquired</th>
                                <th class="asset-col-assignment ua-style-min-width-220px-1576afc">Assignment</th>
                                <th class="asset-col-reference ua-style-min-width-200px-b450225">Reference / Source</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($rows): ?>
                                <?php foreach ($rows as $row): ?>
                                    <?php
                                    $classificationText = trim((string) ($row['classification_name'] ?? ''));
                                    $rowSourceType = (string) ($row['source_type'] ?? 'system');
                                    $rowDetailId = (int) ($row['detail_id'] ?? 0);
                                    $rowCheckboxValue = $rowSourceType === 'legacy' ? 'legacy:' . $rowDetailId : 'system:' . $rowDetailId;
                                    $classificationLabel = trim((!empty($row['classification_family']) ? $row['classification_family'] . ' / ' : '') . $classificationText);
                                    $brandModel = trim(trim((string) ($row['brand'] ?? '')) . ' ' . trim((string) ($row['model'] ?? '')));
                                    $descriptionFull = trim((string) ($row['description'] ?? ''));
                                    $descriptionShort = $descriptionFull;
                                    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
                                        if (mb_strlen($descriptionShort) > 180) {
                                            $descriptionShort = rtrim(mb_substr($descriptionShort, 0, 180)) . '...';
                                        }
                                    } elseif (strlen($descriptionShort) > 180) {
                                        $descriptionShort = rtrim(substr($descriptionShort, 0, 180)) . '...';
                                    }
                                    $accountable = employee_display_name_from_row($row);
                                    $accountabilityStatus = (string) ($row['accountability_status'] ?? 'active');
                                    $isForReconciliation = ($row['source_type'] ?? '') === 'legacy' && $accountabilityStatus === 'for_reconciliation';
                                    $lastAccountable = employee_display_name_from_prefixed_row($row, 'last_');
                                    $sourceLabel = registry_source_label((string) ($row['source_type'] ?? 'system'));
                                    $detailId = (int) ($row['detail_id'] ?? 0);
                                    $amountValue = (float) ($row['amount'] ?? 0);
                                    $dateAcquiredLabel = format_date($row['date_acquired'] ?? null);
                                    $dateAcquiredLabel = $dateAcquiredLabel !== '' ? $dateAcquiredLabel : '-';
                                    $recordDateLabel = format_date($row['record_date'] ?? null);
                                    $rpcppeLabel = ($row['source_type'] ?? '') === 'legacy'
                                        ? rpcppe_status_label((string) ($row['rpcppe_status'] ?? 'excluded'))
                                        : 'System Asset';
                                    $rpcppeBadge = ($row['source_type'] ?? '') === 'legacy'
                                        ? rpcppe_status_badge_class((string) ($row['rpcppe_status'] ?? 'excluded'))
                                        : 'text-bg-light';
                                    ?>
                                    <tr class="asset-registry-row">
                                        <td>
                                            <input class="form-check-input registry-asset-checkbox" type="checkbox" name="asset_ids[]" value="<?php echo h($rowCheckboxValue); ?>" aria-label="Select <?php echo h((string) ($row['property_no'] ?? '')); ?>">
                                        </td>
                                        <td class="asset-registry-cell-primary asset-col-primary">
                                            <div class="asset-registry-primary"><?php echo h($row['property_no'] ?? ''); ?></div>
                                            <?php if (($row['item_type'] ?? '') === 'semi_expendable'): ?>
                                                <span class="badge text-bg-info">Semi-Expendable</span>
                                            <?php else: ?>
                                                <span class="badge text-bg-primary">Equipment</span>
                                            <?php endif; ?>
                                            <?php if ($isForReconciliation): ?>
                                                <span class="badge text-bg-warning">For Reconciliation</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="asset-col-classification">
                                            <div class="asset-registry-classification"><?php echo h($classificationLabel !== '' ? $classificationLabel : 'Unclassified'); ?></div>
                                            <div class="text-muted small asset-registry-description" title="<?php echo h($descriptionFull); ?>"><?php echo h($descriptionShort); ?></div>
                                            <div class="mt-2 d-flex flex-wrap gap-2 align-items-center">
                                                <?php if (($row['source_type'] ?? '') === 'legacy'): ?>
                                                    <span class="badge <?php echo h($rpcppeBadge); ?>">RPCPPE: <?php echo h($rpcppeLabel); ?></span>
                                                    <span class="small text-muted"><?php echo ((int) ($row['is_rpcppe_candidate'] ?? 0) === 1) ? 'Included candidate' : 'Not included'; ?></span>
                                                <?php else: ?>
                                                    <span class="badge text-bg-light">RPCPPE: System Asset</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="mt-2 d-flex flex-wrap gap-2 asset-registry-inline-actions">
                                                <?php if (!empty($canViewAllOffices)): ?>
                                                    <a href="<?php echo base_url('modules/property/view.php?source=' . urlencode((string) ($row['source_type'] ?? 'system')) . '&id=' . $detailId); ?>" class="btn btn-sm btn-outline-primary asset-registry-inline-open">Open Asset Details</a>
                                                <?php else: ?>
                                                    <span class="badge text-bg-light border">Office registry view</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($canViewAllOffices)): ?>
                                                <div class="small text-muted mt-1">All actions are available in Asset Details.</div>
                                            <?php endif; ?>
                                            <div class="asset-registry-compact-meta">
                                                <div class="small text-muted">Item: <?php echo h($brandModel !== '' ? $brandModel : 'No brand / model'); ?> | SN: <?php echo h($row['serial_no'] !== '' ? $row['serial_no'] : '-'); ?></div>
                                                <div class="small text-muted">Amount: <?php echo h(number_format($amountValue, 2)); ?> | Acquired: <?php echo h($dateAcquiredLabel); ?></div>
                                                <div class="small text-muted">Assigned: <?php echo h($row['office_name'] ?? '-'); ?><?php echo $accountable !== '' ? ' / ' . h($accountable) : ''; ?></div>
                                                <?php if ($isForReconciliation): ?>
                                                    <div class="small text-muted">Last accountable: <?php echo h($row['last_office_name'] !== '' ? $row['last_office_name'] : '-'); ?><?php echo $lastAccountable !== '' ? ' / ' . h($lastAccountable) : ''; ?></div>
                                                <?php endif; ?>
                                                <div class="small text-muted">Ref: <?php echo h($row['document_no'] ?? ''); ?> | <?php echo h($recordDateLabel); ?> | <?php echo h($sourceLabel); ?></div>
                                            </div>
                                        </td>
                                        <td class="asset-col-item-details">
                                            <div class="asset-registry-detail-line"><?php echo h($brandModel !== '' ? $brandModel : 'No brand / model'); ?></div>
                                            <div class="text-muted small">Serial No.: <?php echo h($row['serial_no'] !== '' ? $row['serial_no'] : '-'); ?></div>
                                        </td>
                                        <td class="asset-col-amount">
                                            <div class="asset-registry-detail-line text-end"><?php echo h(number_format($amountValue, 2)); ?></div>
                                        </td>
                                        <td class="asset-col-date">
                                            <div class="asset-registry-detail-line"><?php echo h($dateAcquiredLabel); ?></div>
                                        </td>
                                        <td class="asset-col-assignment">
                                            <div class="asset-registry-detail-line"><?php echo h($row['office_name'] ?? '-'); ?></div>
                                            <div class="text-muted small"><?php echo h($accountable !== '' ? $accountable : 'No accountable employee'); ?></div>
                                            <?php if ($isForReconciliation): ?>
                                                <div class="mt-1"><span class="badge text-bg-warning">For Reconciliation</span></div>
                                                <div class="text-muted small">Last: <?php echo h($row['last_office_name'] !== '' ? $row['last_office_name'] : '-'); ?><?php echo $lastAccountable !== '' ? ' / ' . h($lastAccountable) : ''; ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="asset-col-reference">
                                            <div class="asset-registry-detail-line"><?php echo h($row['document_no'] ?? ''); ?></div>
                                            <div class="text-muted small"><?php echo h($recordDateLabel); ?></div>
                                            <?php if (($row['source_type'] ?? '') === 'legacy'): ?>
                                                <div class="mt-1"><span class="badge text-bg-secondary"><?php echo h($sourceLabel); ?></span></div>
                                            <?php else: ?>
                                                <div class="mt-1"><span class="badge text-bg-success"><?php echo h($sourceLabel); ?></span></div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">No asset records found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    </div>
                </form>

                <?php if ($shouldShowPagination): ?>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
                        <div class="small text-muted">
                            Page <?php echo number_format($page); ?> of <?php echo number_format(max($totalPages, $page)); ?>
                        </div>
                        <?php echo render_registry_pagination($page, max($totalPages, $page), $hasNextPage); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var selectAllRegistryAssets = document.getElementById('selectAllRegistryAssets');
    var registryAssetCheckboxes = Array.prototype.slice.call(document.querySelectorAll('.registry-asset-checkbox'));
    if (selectAllRegistryAssets) {
        selectAllRegistryAssets.addEventListener('change', function () {
            registryAssetCheckboxes.forEach(function (checkbox) {
                checkbox.checked = selectAllRegistryAssets.checked;
            });
        });
    }

    registryAssetCheckboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', function () {
            if (!checkbox.checked && selectAllRegistryAssets) {
                selectAllRegistryAssets.checked = false;
            }
        });
    });

    var form = document.getElementById('registryFiltersForm');
    if (form) {
        var pageField = document.getElementById('registryPageReset');

        var submitWithPageReset = function () {
            if (pageField) {
                pageField.value = '1';
            }
            form.submit();
        };

        var autoSubmitFields = form.querySelectorAll('[data-autosubmit="true"]');
        autoSubmitFields.forEach(function (field) {
            field.addEventListener('change', submitWithPageReset);
        });
    }

    var tableFrame = document.getElementById('assetRegistryTableFrame');
    if (tableFrame) {
        var syncRegistryOverflowState = function () {
            var hasOverflow = tableFrame.scrollWidth > tableFrame.clientWidth + 8;
            var isAtEnd = !hasOverflow || tableFrame.scrollLeft + tableFrame.clientWidth >= tableFrame.scrollWidth - 8;
            tableFrame.classList.toggle('is-overflowing', hasOverflow);
            tableFrame.classList.toggle('is-scrolled-end', isAtEnd);
        };

        syncRegistryOverflowState();
        tableFrame.addEventListener('scroll', syncRegistryOverflowState, { passive: true });
        window.addEventListener('resize', syncRegistryOverflowState);
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
