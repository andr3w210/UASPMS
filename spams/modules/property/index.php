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

$body_class = 'asset-registry-workbench';
$suppress_standard_page_header = true;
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
?><?php require __DIR__ . '/workbench.php'; ?>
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
