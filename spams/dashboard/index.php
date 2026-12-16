<?php
require_once __DIR__ . '/../app/config/init.php';
require_login();

$page_title = 'Dashboard';
$db = db();
$displayName = trim((string) ($_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User'));
$roleName = trim((string) ($_SESSION['role_name'] ?? $_SESSION['user_role'] ?? 'User'));
$isAdministrator = $roleName === 'Administrator';
$isRequestingOfficer = $roleName === 'Requesting Officer';
$requestingOfficeId = 0;
if ($isRequestingOfficer && $db && schema_has_column($db, 'users', 'office_id')) {
    $officeStmt = $db->prepare('SELECT office_id FROM users WHERE id = ? LIMIT 1');
    if ($officeStmt) {
        $dashboardUserId = (int) ($_SESSION['user_id'] ?? 0);
        $officeStmt->bind_param('i', $dashboardUserId);
        $officeStmt->execute();
        $requestingOfficeId = (int) ($officeStmt->get_result()->fetch_assoc()['office_id'] ?? 0);
        $officeStmt->close();
    }
}
$summary = [
    'active_pos' => 0,
    'pending_receivings' => 0,
    'pending_distribution_units' => 0,
    'distributed_items' => 0,
    'disposed_this_year' => 0,
    'returned_this_year' => 0,
    'open_inventory_counts' => 0,
    'unresolved_property_discrepancies' => 0,
    'open_supply_counts' => 0,
    'pending_stock_adjustments' => 0,
    'unserviceable_review_items' => 0,
    'missing_qr_tags' => 0,
];
$recentPurchaseOrders = [];
$recentDistributions = [];
$actionableQueueItems = [];
$lowStockItems = [];
$procurementStatusMix = [];
$movementMonthlyTrend = [];
$assetLifecycleMix = [];
$topAccountableOffices = [];
$inventoryExceptionMix = [];
$stockRiskSummary = [
    'total_supply_items' => 0,
    'low_stock_items' => 0,
    'zero_stock_items' => 0,
    'supply_on_hand' => 0,
];
$lowStockThreshold = defined('LOW_STOCK_THRESHOLD') ? max(0, (int) LOW_STOCK_THRESHOLD) : 5;

if ($db && !$isRequestingOfficer) {
    $currentYear = (int) date('Y');
    $tableExists = static fn (mysqli $connection, string $tableName): bool => schema_has_table($connection, $tableName);
    $columnExists = static fn (mysqli $connection, string $tableName, string $columnName): bool => schema_has_column($connection, $tableName, $columnName);
    $fetchRows = static function (mysqli $connection, string $sql, string $types = '', array $params = []): array {
        try {
            $stmt = $connection->prepare($sql);
        } catch (mysqli_sql_exception $exception) {
            $stmt = false;
        }

        if (!$stmt) {
            return [];
        }

        if ($types !== '' && $params) {
            $bindValues = [$types];
            foreach ($params as $index => $value) {
                $bindValues[] = &$params[$index];
            }
            $stmt->bind_param(...$bindValues);
        }

        try {
            $stmt->execute();
            return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        } catch (mysqli_sql_exception $exception) {
            return [];
        } finally {
            $stmt->close();
        }
    };
    $receivingDetailHasDisposedFlag = false;
    $receivingDetailDisposedCondition = '1 = 1';
    $receivingDetailHasDisposedFlag = schema_has_column($db, 'receiving_item_details', 'is_disposed');
    if ($receivingDetailHasDisposedFlag) {
        $receivingDetailDisposedCondition = 'COALESCE(rid.is_disposed, 0) = 0';
    }

    $queries = [
        'active_pos' => [
            'tables' => ['purchase_orders'],
            'sql' => "
                SELECT COUNT(*) AS total
                FROM purchase_orders
                WHERE status != 'cancelled'
            ",
        ],
        'pending_receivings' => [
            'tables' => ['purchase_orders', 'purchase_order_items', 'receiving_items', 'receivings'],
            'sql' => "
                SELECT COUNT(*) AS total
                FROM (
                    SELECT po.id
                    FROM purchase_orders po
                    LEFT JOIN purchase_order_items poi ON poi.purchase_order_id = po.id
                    LEFT JOIN (
                        SELECT
                            poi2.purchase_order_id,
                            SUM(COALESCE(ri2.quantity_accepted, 0)) AS total_received_qty
                        FROM receiving_items ri2
                        INNER JOIN receivings r2 ON r2.id = ri2.receiving_id
                        INNER JOIN purchase_order_items poi2 ON poi2.id = ri2.purchase_order_item_id
                        WHERE r2.status != 'cancelled'
                        GROUP BY poi2.purchase_order_id
                    ) received_totals ON received_totals.purchase_order_id = po.id
                    WHERE po.status != 'cancelled'
                    GROUP BY po.id
                    HAVING COALESCE(SUM(poi.quantity), 0) > COALESCE(MAX(received_totals.total_received_qty), 0)
                ) pending_receiving_rows
            ",
        ],
        'distributed_items' => [
            'tables' => ['distribution_item_details'],
            'sql' => "
                SELECT COUNT(*) AS total
                FROM distribution_item_details
                WHERE is_distributed = 1
                  AND is_disposed = 0
            ",
        ],
        'pending_distribution_units' => [
            'tables' => ['receiving_item_details', 'receiving_items', 'receivings', 'purchase_order_items'],
            'sql' => "
                SELECT COUNT(*) AS total
                FROM receiving_item_details rid
                INNER JOIN receiving_items ri ON ri.id = rid.receiving_item_id
                INNER JOIN receivings r ON r.id = ri.receiving_id
                INNER JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
                WHERE r.status != 'cancelled'
                  AND poi.item_type IN ('semi_expendable', 'equipment')
                  AND rid.is_distributed = 0
                  AND {$receivingDetailDisposedCondition}
            ",
        ],
        'disposed_this_year' => [
            'tables' => ['disposals'],
            'sql' => "
                SELECT COUNT(*) AS total
                FROM disposals
                WHERE status = 'posted'
                  AND YEAR(disposal_date) = ?
            ",
        ],
        'returned_this_year' => [
            'tables' => ['returns'],
            'sql' => "
                SELECT COUNT(*) AS total
                FROM returns
                WHERE status = 'posted'
                  AND YEAR(return_date) = ?
            ",
        ],
        'open_inventory_counts' => [
            'tables' => ['inventory_count_sessions'],
            'sql' => "
                SELECT COUNT(*) AS total
                FROM inventory_count_sessions
                WHERE status = 'open'
            ",
        ],
        'unresolved_property_discrepancies' => [
            'tables' => ['inventory_count_items'],
            'sql' => "
                SELECT COUNT(*) AS total
                FROM inventory_count_items
                WHERE status IN ('missing', 'for_repair', 'for_disposal', 'wrong_office', 'wrong_accountable')
                  AND resolution_status = 'unresolved'
            ",
        ],
        'open_supply_counts' => [
            'tables' => ['supply_count_sessions'],
            'sql' => "
                SELECT COUNT(*) AS total
                FROM supply_count_sessions
                WHERE status = 'open'
            ",
        ],
        'pending_stock_adjustments' => [
            'tables' => ['stock_adjustments'],
            'sql' => "
                SELECT COUNT(*) AS total
                FROM stock_adjustments
                WHERE status = 'pending'
            ",
        ],
        'unserviceable_review_items' => [
            'tables' => ['inventory_count_items'],
            'sql' => "
                SELECT COUNT(*) AS total
                FROM inventory_count_items
                WHERE status IN ('for_repair', 'for_disposal')
            ",
        ],
    ];

    foreach ($queries as $key => $queryConfig) {
        $requiredTables = $queryConfig['tables'] ?? [];
        $canRunQuery = true;
        foreach ($requiredTables as $requiredTable) {
            if (!$tableExists($db, $requiredTable)) {
                $canRunQuery = false;
                break;
            }
        }
        if (!$canRunQuery) {
            continue;
        }

        try {
            $stmt = $db->prepare($queryConfig['sql']);
        } catch (mysqli_sql_exception $exception) {
            $stmt = false;
        }

        if ($stmt) {
            if (in_array($key, ['disposed_this_year', 'returned_this_year'], true)) {
                $stmt->bind_param('i', $currentYear);
            }
            try {
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $summary[$key] = (int) ($row['total'] ?? 0);
            } catch (mysqli_sql_exception $exception) {
                $summary[$key] = 0;
            } finally {
                $stmt->close();
            }
        }
    }

    $poStmt = $db->prepare("
        SELECT po.po_number, po.po_date, po.status, s.supplier_name
        FROM purchase_orders po
        LEFT JOIN suppliers s ON s.id = po.supplier_id
        ORDER BY po.po_date DESC, po.id DESC
        LIMIT 5
    ");
    if ($poStmt) {
        $poStmt->execute();
        $recentPurchaseOrders = $poStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $poStmt->close();
    }

    $distributionStmt = $db->prepare("
        SELECT d.document_no, d.document_type, d.distribution_date,
               o.office_name,
               e.employee_no, e.first_name, e.middle_name, e.last_name, e.suffix_name
        FROM distributions d
        LEFT JOIN offices o ON o.id = d.office_id
        LEFT JOIN employees e ON e.id = d.employee_id
        ORDER BY d.distribution_date DESC, d.id DESC
        LIMIT 5
    ");
    if ($distributionStmt) {
        $distributionStmt->execute();
        $recentDistributions = $distributionStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $distributionStmt->close();
    }

    if ($tableExists($db, 'stock_items') && $tableExists($db, 'stock_catalog') && $tableExists($db, 'classifications')) {
        try {
            $lowStockStmt = $db->prepare("
                SELECT
                    COALESCE(sc.stock_no, si.system_reference) AS stock_no,
                    COALESCE(sc.item_name, si.item_description) AS item_name,
                    COALESCE(c.classification_name, '') AS classification_name,
                    SUM(si.quantity_on_hand) AS quantity_on_hand
                FROM stock_items si
                LEFT JOIN stock_catalog sc ON sc.id = si.stock_catalog_id
                LEFT JOIN classifications c ON c.id = COALESCE(sc.classification_id, si.classification_id)
                WHERE si.item_type = 'supply'
                GROUP BY
                    COALESCE(sc.id, 0),
                    COALESCE(sc.stock_no, si.system_reference),
                    COALESCE(sc.item_name, si.item_description),
                    COALESCE(c.classification_name, '')
                HAVING SUM(si.quantity_on_hand) <= ?
                ORDER BY SUM(si.quantity_on_hand) ASC, COALESCE(sc.item_name, si.item_description) ASC
                LIMIT 5
            ");
        } catch (mysqli_sql_exception $exception) {
            $lowStockStmt = false;
        }
        if ($lowStockStmt) {
            $lowStockStmt->bind_param('i', $lowStockThreshold);
            try {
                $lowStockStmt->execute();
                $lowStockItems = $lowStockStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            } catch (mysqli_sql_exception $exception) {
                $lowStockItems = [];
            } finally {
                $lowStockStmt->close();
            }
        }
    }

    if ($tableExists($db, 'purchase_orders')) {
        $procurementStatusMix = $fetchRows($db, "
            SELECT status AS label, COUNT(*) AS total
            FROM purchase_orders
            GROUP BY status
            ORDER BY total DESC, status ASC
        ");
    }

    if ($tableExists($db, 'distributions') && $tableExists($db, 'returns') && $tableExists($db, 'disposals')) {
        $movementMonthlyTrend = $fetchRows($db, "
            SELECT month_key, month_label, SUM(distributed) AS distributed, SUM(returned) AS returned, SUM(disposed) AS disposed
            FROM (
                SELECT DATE_FORMAT(distribution_date, '%Y-%m') AS month_key,
                       DATE_FORMAT(distribution_date, '%b %Y') AS month_label,
                       COUNT(*) AS distributed,
                       0 AS returned,
                       0 AS disposed
                FROM distributions
                WHERE distribution_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
                  AND status != 'cancelled'
                GROUP BY DATE_FORMAT(distribution_date, '%Y-%m'), DATE_FORMAT(distribution_date, '%b %Y')
                UNION ALL
                SELECT DATE_FORMAT(return_date, '%Y-%m') AS month_key,
                       DATE_FORMAT(return_date, '%b %Y') AS month_label,
                       0 AS distributed,
                       COUNT(*) AS returned,
                       0 AS disposed
                FROM returns
                WHERE return_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
                  AND status != 'cancelled'
                GROUP BY DATE_FORMAT(return_date, '%Y-%m'), DATE_FORMAT(return_date, '%b %Y')
                UNION ALL
                SELECT DATE_FORMAT(disposal_date, '%Y-%m') AS month_key,
                       DATE_FORMAT(disposal_date, '%b %Y') AS month_label,
                       0 AS distributed,
                       0 AS returned,
                       COUNT(*) AS disposed
                FROM disposals
                WHERE disposal_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
                  AND status != 'cancelled'
                GROUP BY DATE_FORMAT(disposal_date, '%Y-%m'), DATE_FORMAT(disposal_date, '%b %Y')
            ) movement
            GROUP BY month_key, month_label
            ORDER BY month_key ASC
        ");
    }

    if ($tableExists($db, 'distribution_item_details')) {
        $assetLifecycleMix = $fetchRows($db, "
            SELECT lifecycle_status AS label, COUNT(*) AS total
            FROM (
                SELECT
                    CASE
                        WHEN COALESCE(is_disposed, 0) = 1 THEN 'Disposed or Returned'
                        WHEN COALESCE(is_distributed, 0) = 1 THEN 'In Accountability'
                        ELSE 'Available'
                    END AS lifecycle_status
                FROM distribution_item_details
            ) lifecycle_rows
            GROUP BY lifecycle_status
            ORDER BY FIELD(lifecycle_status, 'In Accountability', 'Available', 'Disposed or Returned'), lifecycle_status
        ");
    }

    if ($tableExists($db, 'distribution_item_details') && $tableExists($db, 'distribution_items') && $tableExists($db, 'distributions') && $tableExists($db, 'offices')) {
        $topAccountableOffices = $fetchRows($db, "
            SELECT COALESCE(o.office_name, 'Unassigned') AS office_name,
                   COUNT(did.id) AS total_assets,
                   COALESCE(SUM(di.unit_cost), 0) AS total_value
            FROM distribution_item_details did
            INNER JOIN distribution_items di ON di.id = did.distribution_item_id
            INNER JOIN distributions d ON d.id = di.distribution_id
            LEFT JOIN offices o ON o.id = d.office_id
            WHERE COALESCE(did.is_distributed, 0) = 1
              AND COALESCE(did.is_disposed, 0) = 0
              AND d.status != 'cancelled'
            GROUP BY o.id, o.office_name
            ORDER BY total_assets DESC, total_value DESC, office_name ASC
            LIMIT 5
        ");
    }

    if ($tableExists($db, 'inventory_count_items')) {
        $inventoryExceptionMix = $fetchRows($db, "
            SELECT status AS label, COUNT(*) AS total
            FROM inventory_count_items
            WHERE status != 'found'
            GROUP BY status
            ORDER BY total DESC, status ASC
        ");
    }

    if ($tableExists($db, 'stock_items')) {
        $stockRows = $fetchRows($db, "
            SELECT
                COUNT(*) AS total_supply_items,
                SUM(CASE WHEN quantity_on_hand <= ? THEN 1 ELSE 0 END) AS low_stock_items,
                SUM(CASE WHEN quantity_on_hand <= 0 THEN 1 ELSE 0 END) AS zero_stock_items,
                SUM(quantity_on_hand) AS supply_on_hand
            FROM stock_items
            WHERE item_type = 'supply'
        ", 'i', [$lowStockThreshold]);
        if ($stockRows) {
            $stockRiskSummary = [
                'total_supply_items' => (int) ($stockRows[0]['total_supply_items'] ?? 0),
                'low_stock_items' => (int) ($stockRows[0]['low_stock_items'] ?? 0),
                'zero_stock_items' => (int) ($stockRows[0]['zero_stock_items'] ?? 0),
                'supply_on_hand' => (float) ($stockRows[0]['supply_on_hand'] ?? 0),
            ];
        }
    }

    $qrCountTables = ['distribution_item_details', 'distribution_items', 'distributions', 'receiving_items', 'receivings', 'purchase_order_items'];
    $qrCountSchemaReady = $columnExists($db, 'distribution_item_details', 'qr_tag_code');
    foreach ($qrCountTables as $qrCountTable) {
        $qrCountSchemaReady = $qrCountSchemaReady && $tableExists($db, $qrCountTable);
    }
    if ($qrCountSchemaReady) {
        $missingQrRows = $fetchRows($db, "
            SELECT COUNT(DISTINCT did.id) AS total
            FROM distribution_item_details did
            INNER JOIN distribution_items di ON di.id = did.distribution_item_id
            INNER JOIN distributions d ON d.id = di.distribution_id
            INNER JOIN receiving_items ri ON ri.id = di.receiving_item_id
            INNER JOIN receivings r ON r.id = ri.receiving_id
            INNER JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
            WHERE COALESCE(did.is_distributed, 0) = 1
              AND COALESCE(did.is_disposed, 0) = 0
              AND (did.qr_tag_code IS NULL OR TRIM(did.qr_tag_code) = '')
              AND d.status != 'cancelled'
        ");
        if ($missingQrRows) {
            $summary['missing_qr_tags'] = (int) ($missingQrRows[0]['total'] ?? 0);
        }
    }

    // Keep these detail rows aligned with the same role scopes as their queue cards.
    $queueDefinitions = [
        'receiving' => [
            'roles' => ['Administrator', 'Supply Officer'],
            'tables' => ['purchase_orders', 'purchase_order_items', 'receiving_items', 'receivings', 'suppliers'],
            'sql' => "
                SELECT LEFT(COALESCE(NULLIF(TRIM(poi.item_description), ''), CONCAT('PO line ', poi.line_no)), 72) AS item_name,
                       CONCAT(COALESCE(s.supplier_name, 'No supplier'), ' · PO ', po.po_number) AS context_name,
                       GREATEST(DATEDIFF(CURDATE(), po.po_date), 0) AS age_days,
                       'POs Awaiting Receiving' AS queue_label,
                       'warning' AS tone,
                       ? AS action_url
                FROM purchase_orders po
                INNER JOIN purchase_order_items poi ON poi.purchase_order_id = po.id
                LEFT JOIN suppliers s ON s.id = po.supplier_id
                LEFT JOIN (
                    SELECT ri.purchase_order_item_id, SUM(COALESCE(ri.quantity_accepted, 0)) AS received_qty
                    FROM receiving_items ri
                    INNER JOIN receivings r ON r.id = ri.receiving_id
                    WHERE r.status != 'cancelled'
                    GROUP BY ri.purchase_order_item_id
                ) received ON received.purchase_order_item_id = poi.id
                WHERE po.status != 'cancelled'
                  AND poi.quantity > COALESCE(received.received_qty, 0)
                ORDER BY po.po_date ASC, po.id ASC, poi.line_no ASC
                LIMIT 3
            ",
            'url' => 'modules/receivings/index.php',
        ],
        'distribution' => [
            'roles' => ['Administrator', 'Supply Officer', 'Property Officer'],
            'tables' => ['receiving_item_details', 'receiving_items', 'receivings', 'purchase_order_items', 'purchase_orders', 'suppliers'],
            'sql' => "
                SELECT LEFT(COALESCE(NULLIF(TRIM(poi.item_description), ''), 'Received property unit'), 72) AS item_name,
                       CONCAT(COALESCE(s.supplier_name, 'No supplier'), ' · PO ', po.po_number) AS context_name,
                       GREATEST(DATEDIFF(CURDATE(), r.received_date), 0) AS age_days,
                       'Received Units For Distribution' AS queue_label,
                       'primary' AS tone,
                       ? AS action_url
                FROM receiving_item_details rid
                INNER JOIN receiving_items ri ON ri.id = rid.receiving_item_id
                INNER JOIN receivings r ON r.id = ri.receiving_id
                INNER JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
                INNER JOIN purchase_orders po ON po.id = r.purchase_order_id
                LEFT JOIN suppliers s ON s.id = po.supplier_id
                WHERE r.status != 'cancelled'
                  AND poi.item_type IN ('semi_expendable', 'equipment')
                  AND rid.is_distributed = 0
                  AND {$receivingDetailDisposedCondition}
                ORDER BY r.received_date ASC, rid.id ASC
                LIMIT 3
            ",
            'url' => 'modules/distributions/index.php',
        ],
        'reconciliation' => [
            'roles' => ['Administrator', 'Property Officer'],
            'tables' => ['inventory_count_items', 'inventory_count_sessions', 'offices'],
            'sql' => "
                SELECT LEFT(COALESCE(NULLIF(TRIM(ici.item_description), ''), ici.property_number), 72) AS item_name,
                       CONCAT(COALESCE(o.office_name, 'Unassigned office'), ' · ', ici.property_number) AS context_name,
                       GREATEST(DATEDIFF(CURDATE(), ics.count_date), 0) AS age_days,
                       'Inventory Discrepancies' AS queue_label,
                       'danger' AS tone,
                       ? AS action_url
                FROM inventory_count_items ici
                INNER JOIN inventory_count_sessions ics ON ics.id = ici.session_id
                LEFT JOIN offices o ON o.id = COALESCE(ici.office_id, ics.office_id)
                WHERE ici.status IN ('missing', 'for_repair', 'for_disposal', 'wrong_office', 'wrong_accountable')
                  AND ici.resolution_status = 'unresolved'
                ORDER BY ics.count_date ASC, ici.id ASC
                LIMIT 3
            ",
            'url' => 'modules/property/inventory_reconciliation.php?resolution=unresolved',
        ],
        'unserviceable' => [
            'roles' => ['Administrator', 'Property Officer'],
            'tables' => ['inventory_count_items', 'inventory_count_sessions', 'offices'],
            'sql' => "
                SELECT LEFT(COALESCE(NULLIF(TRIM(ici.item_description), ''), ici.property_number), 72) AS item_name,
                       CONCAT(COALESCE(o.office_name, 'Unassigned office'), ' · ', ici.property_number) AS context_name,
                       GREATEST(DATEDIFF(CURDATE(), ics.count_date), 0) AS age_days,
                       'Unserviceable Items' AS queue_label,
                       'dark' AS tone,
                       ? AS action_url
                FROM inventory_count_items ici
                INNER JOIN inventory_count_sessions ics ON ics.id = ici.session_id
                LEFT JOIN offices o ON o.id = COALESCE(ici.office_id, ics.office_id)
                WHERE ici.status IN ('for_repair', 'for_disposal')
                ORDER BY ics.count_date ASC, ici.id ASC
                LIMIT 3
            ",
            'url' => 'modules/property/unserviceable_review.php',
        ],
    ];
    if (in_array($roleName, ['Administrator', 'Supply Officer', 'Property Officer'], true)) {
        $queueDefinitions['qr_tags'] = [
            'roles' => ['Administrator', 'Supply Officer', 'Property Officer'],
            'tables' => ['distribution_item_details', 'distribution_items', 'distributions', 'receiving_items', 'receivings', 'purchase_order_items', 'offices'],
            'sql' => "
                SELECT LEFT(COALESCE(NULLIF(TRIM(poi.item_description), ''), 'Accountable asset'), 72) AS item_name,
                       CONCAT(COALESCE(o.office_name, 'Unassigned office'), ' · ', COALESCE(did.property_number, 'No property number')) AS context_name,
                       did.id AS qr_detail_id,
                       GREATEST(DATEDIFF(CURDATE(), d.distribution_date), 0) AS age_days,
                       'QR Tags Needed' AS queue_label,
                       'info' AS tone,
                       ? AS action_url
                FROM distribution_item_details did
                INNER JOIN distribution_items di ON di.id = did.distribution_item_id
                INNER JOIN distributions d ON d.id = di.distribution_id
                INNER JOIN receiving_items ri ON ri.id = di.receiving_item_id
                INNER JOIN purchase_order_items poi ON poi.id = ri.purchase_order_item_id
                LEFT JOIN offices o ON o.id = d.office_id
                WHERE COALESCE(did.is_distributed, 0) = 1
                  AND COALESCE(did.is_disposed, 0) = 0
                  AND (did.qr_tag_code IS NULL OR TRIM(did.qr_tag_code) = '')
                  AND d.status != 'cancelled'
                ORDER BY d.distribution_date ASC, did.id ASC
                LIMIT 3
            ",
            'url' => 'modules/property/tags.php',
        ];
    }
    if ($roleName === 'Administrator') {
        $queueDefinitions['low_stock'] = [
            'roles' => ['Administrator'],
            'tables' => ['stock_items'],
            'sql' => "
                SELECT LEFT(COALESCE(NULLIF(TRIM(item_description), ''), 'Supply item'), 72) AS item_name,
                       CONCAT('On hand: ', FORMAT(quantity_on_hand, 2)) AS context_name,
                       GREATEST(DATEDIFF(CURDATE(), COALESCE(updated_at, created_at)), 0) AS age_days,
                       'Low Stock Supplies' AS queue_label,
                       'warning' AS tone,
                       ? AS action_url
                FROM stock_items
                WHERE item_type = 'supply' AND quantity_on_hand <= ?
                ORDER BY quantity_on_hand ASC, created_at ASC, id ASC
                LIMIT 3
            ",
            'url' => 'modules/stock_catalog/index.php',
            'types' => 'i',
            'params' => [$lowStockThreshold],
        ];
    }

    foreach ($queueDefinitions as $definition) {
        if (!in_array($roleName, $definition['roles'], true)) {
            continue;
        }
        foreach ($definition['tables'] as $requiredTable) {
            if (!$tableExists($db, $requiredTable)) {
                continue 2;
            }
        }
        if ($definition['url'] === 'modules/property/tags.php'
            && !$columnExists($db, 'distribution_item_details', 'qr_tag_code')) {
            continue;
        }
        $rows = $fetchRows(
            $db,
            $definition['sql'],
            's' . ($definition['types'] ?? ''),
            array_merge([base_url($definition['url'])], $definition['params'] ?? [])
        );
        foreach ($rows as $row) {
            $row['age_days'] = (int) ($row['age_days'] ?? 0);
            if ($definition['url'] === 'modules/property/tags.php') {
                $row['action_url'] = base_url('modules/property/tags.php') . '?' . http_build_query([
                    'detail_id' => (int) ($row['qr_detail_id'] ?? 0),
                ]);
                $row['action_label'] = 'View QR';
                unset($row['qr_detail_id']);
            } else {
                $row['action_label'] = 'Open';
            }
            $actionableQueueItems[] = $row;
        }
    }
    usort($actionableQueueItems, static fn (array $left, array $right): int => $right['age_days'] <=> $left['age_days']);
    $actionableQueueItems = array_slice($actionableQueueItems, 0, 8);
}

$inventoryCards = [
    [
        'label' => 'Open Inventory Counts',
        'value' => $summary['open_inventory_counts'],
        'note' => 'Property count sessions still in progress',
        'icon' => 'bi-clipboard-check',
        'tone' => 'info',
        'href' => base_url('modules/property/inventory_counts.php'),
        'cta' => 'Open Counts',
    ],
    [
        'label' => 'Pending Stock Adjustments',
        'value' => $summary['pending_stock_adjustments'],
        'note' => 'Supply adjustments waiting for approval',
        'icon' => 'bi-sliders2-vertical',
        'tone' => 'danger',
        'href' => base_url('modules/property/stock_adjustments.php'),
        'cta' => 'Review Adjustments',
    ],
    [
        'label' => 'Property Discrepancies',
        'value' => $summary['unresolved_property_discrepancies'],
        'note' => 'Count exceptions still unresolved',
        'icon' => 'bi-exclamation-octagon',
        'tone' => 'warning',
        'href' => base_url('modules/property/inventory_reconciliation.php?resolution=unresolved'),
        'cta' => 'Resolve Items',
    ],
];

$stockRiskRate = $stockRiskSummary['total_supply_items'] > 0
    ? round(($stockRiskSummary['low_stock_items'] / $stockRiskSummary['total_supply_items']) * 100)
    : 0;
$controlExceptionTotal = array_sum(array_map(static fn ($row): int => (int) ($row['total'] ?? 0), $inventoryExceptionMix));
$movementTrendPeak = 0;
foreach ($movementMonthlyTrend as $row) {
    $movementTrendPeak = max($movementTrendPeak, (int) ($row['distributed'] ?? 0) + (int) ($row['returned'] ?? 0) + (int) ($row['disposed'] ?? 0));
}
$procurementStatusTotal = array_sum(array_map(static fn ($row): int => (int) ($row['total'] ?? 0), $procurementStatusMix));
$assetLifecycleTotal = array_sum(array_map(static fn ($row): int => (int) ($row['total'] ?? 0), $assetLifecycleMix));
$topOfficePeak = 0;
foreach ($topAccountableOffices as $row) {
    $topOfficePeak = max($topOfficePeak, (int) ($row['total_assets'] ?? 0));
}
$workQueueCards = [
    [
        'label' => 'POs Awaiting Receiving',
        'value' => $summary['pending_receivings'],
        'note' => 'Purchase orders with remaining quantities to receive',
        'icon' => 'bi-inbox',
        'tone' => 'warning',
        'href' => base_url('modules/receivings/index.php'),
        'cta' => 'Receive Items',
    ],
    [
        'label' => 'Received Units For Distribution',
        'value' => $summary['pending_distribution_units'],
        'note' => 'Equipment and semi-expendable units not yet issued',
        'icon' => 'bi-send-check',
        'tone' => 'primary',
        'href' => base_url('modules/distributions/index.php'),
        'cta' => 'Open Distribution',
    ],
    [
        'label' => 'QR Tags Needed',
        'value' => $summary['missing_qr_tags'],
        'note' => $summary['missing_qr_tags'] > 0
            ? 'Generate printable QR tags for all active assets missing a tag code'
            : 'All active assets have QR codes; open the full printable tag sheet',
        'icon' => 'bi-qr-code',
        'tone' => 'info',
        'href' => base_url('modules/property/tags.php?missing=1'),
        'cta' => $summary['missing_qr_tags'] > 0 ? 'Create Missing QR Tags' : 'Print QR Tags',
    ],
    [
        'label' => 'Inventory Discrepancies',
        'value' => $summary['unresolved_property_discrepancies'],
        'note' => 'Missing, wrong office, repair, or disposal findings',
        'icon' => 'bi-exclamation-triangle',
        'tone' => 'danger',
        'href' => base_url('modules/property/inventory_reconciliation.php?resolution=unresolved'),
        'cta' => 'Reconcile',
    ],
    [
        'label' => 'Low Stock Supplies',
        'value' => $stockRiskSummary['low_stock_items'],
        'note' => 'Supply stock items at or below threshold',
        'icon' => 'bi-thermometer-low',
        'tone' => 'warning',
        'href' => base_url('modules/stock_catalog/index.php'),
        'cta' => 'Review Stock',
    ],
    [
        'label' => 'Unserviceable Items',
        'value' => $summary['unserviceable_review_items'],
        'note' => 'Assets flagged for repair or disposal follow-up',
        'icon' => 'bi-tools',
        'tone' => 'dark',
        'href' => base_url('modules/property/unserviceable_review.php'),
        'cta' => 'Review Items',
    ],
];
$movementCards = [
    [
        'label' => 'Distributed Assets',
        'value' => $summary['distributed_items'],
        'note' => 'Units already assigned and in circulation',
        'icon' => 'bi-diagram-3',
        'tone' => 'success',
        'href' => base_url('modules/property/index.php'),
        'cta' => 'Open Registry',
    ],
    [
        'label' => 'Disposed This Year',
        'value' => $summary['disposed_this_year'],
        'note' => 'Posted disposal transactions for ' . date('Y'),
        'icon' => 'bi-trash3',
        'tone' => 'danger',
        'href' => base_url('modules/disposals/index.php'),
        'cta' => 'Review Disposals',
    ],
    [
        'label' => 'Returned This Year',
        'value' => $summary['returned_this_year'],
        'note' => 'Posted return transactions for ' . date('Y'),
        'icon' => 'bi-arrow-counterclockwise',
        'tone' => 'info',
        'href' => base_url('modules/returns/index.php'),
        'cta' => 'Review Returns',
    ],
];
$analyticsCards = [
    [
        'label' => 'Low Stock Rate',
        'value' => $stockRiskRate . '%',
        'note' => number_format($stockRiskSummary['low_stock_items']) . ' of ' . number_format($stockRiskSummary['total_supply_items']) . ' supply items at or below threshold',
        'icon' => 'bi-activity',
        'tone' => $stockRiskRate > 0 ? 'warning' : 'success',
        'href' => base_url('modules/stock_catalog/index.php'),
        'cta' => 'Open Catalog',
    ],
    [
        'label' => 'Control Exceptions',
        'value' => $controlExceptionTotal,
        'note' => 'Inventory count lines that are not marked found',
        'icon' => 'bi-clipboard-pulse',
        'tone' => $controlExceptionTotal > 0 ? 'danger' : 'success',
        'href' => base_url('modules/property/inventory_reconciliation.php'),
        'cta' => 'Open Reconciliation',
    ],
    [
        'label' => 'Supply On Hand',
        'value' => format_quantity($stockRiskSummary['supply_on_hand']),
        'note' => 'Combined quantity on hand across supply stock items',
        'icon' => 'bi-boxes',
        'tone' => 'info',
        'href' => base_url('modules/stock_catalog/index.php'),
        'cta' => 'Review Stock',
    ],
];
$quickLinks = [
    ['label' => 'Registry', 'href' => base_url('modules/property/index.php'), 'icon' => 'bi-grid-1x2'],
    ['label' => 'Receive Items', 'href' => base_url('modules/receivings/index.php'), 'icon' => 'bi-box-arrow-in-down'],
    ['label' => 'Distribution', 'href' => base_url('modules/distributions/index.php'), 'icon' => 'bi-send-check'],
    ['label' => 'Inventory Counts', 'href' => base_url('modules/property/inventory_counts.php'), 'icon' => 'bi-clipboard-check'],
    ['label' => 'Reports', 'href' => base_url('modules/reports/index.php'), 'icon' => 'bi-bar-chart-line'],
];
if ($isAdministrator) {
    $quickLinks[] = ['label' => 'Audit Log', 'href' => base_url('modules/audit_log/index.php'), 'icon' => 'bi-shield-check'];
}

$cardVisibleForRole = static function (array $item) use ($roleName): bool {
    $href = (string) ($item['href'] ?? '');
    if ($href === '') {
        return true;
    }

    $rules = [
        '/modules/receivings/' => ['Administrator', 'Supply Officer'],
        '/modules/issuances/' => ['Administrator', 'Supply Officer'],
        '/modules/distributions/' => ['Administrator', 'Supply Officer', 'Property Officer'],
        '/modules/transfers/' => ['Administrator', 'Supply Officer', 'Property Officer'],
        '/modules/returns/' => ['Administrator', 'Supply Officer', 'Property Officer'],
        '/modules/disposals/' => ['Administrator', 'Supply Officer', 'Property Officer'],
        '/modules/reports/qr_printing.php' => ['Administrator', 'Supply Officer', 'Property Officer'],
        '/modules/property/inventory_counts.php' => ['Administrator', 'Supply Officer', 'Property Officer'],
        '/modules/property/inventory_reconciliation.php' => ['Administrator', 'Property Officer'],
        '/modules/property/unserviceable_review.php' => ['Administrator', 'Property Officer'],
        '/modules/property/stock_card.php' => ['Administrator', 'Supply Officer'],
        '/modules/property/supply_counts.php' => ['Administrator', 'Supply Officer'],
        '/modules/property/stock_adjustments.php' => ['Administrator', 'Supply Officer'],
        '/modules/suppliers/monitoring_calendar.php' => ['Administrator', 'Supply Officer'],
        '/modules/stock_catalog/' => ['Administrator'],
        '/modules/audit_log/' => ['Administrator'],
    ];

    foreach ($rules as $needle => $roles) {
        if (str_contains($href, $needle)) {
            return in_array($roleName, $roles, true);
        }
    }

    return true;
};

if ($isRequestingOfficer) {
    // Requesting Officers get a deliberately office-scoped snapshot. Do not
    // reuse the all-office summary queries above for their visible dashboard.
    $officeAssets = 0;
    $officeOpenCounts = 0;
    $officeFindings = 0;
    $officeDistributions = 0;
    $recentDistributions = [];
    if ($requestingOfficeId > 0 && $db
        && schema_has_table($db, 'distribution_item_details')
        && schema_has_table($db, 'distribution_items')
        && schema_has_table($db, 'distributions')
        && schema_has_table($db, 'inventory_count_sessions')
        && schema_has_table($db, 'inventory_count_items')) {
        try {
            $officeMetricsStmt = $db->prepare("
            SELECT
                (SELECT COUNT(*)
                 FROM distribution_item_details did
                 INNER JOIN distribution_items di ON di.id = did.distribution_item_id
                 INNER JOIN distributions d ON d.id = di.distribution_id
                 WHERE d.office_id = ?
                   AND COALESCE(did.is_distributed, 0) = 1
                   AND COALESCE(did.is_disposed, 0) = 0
                   AND d.status != 'cancelled') AS active_assets,
                (SELECT COUNT(*) FROM inventory_count_sessions
                 WHERE office_id = ? AND status = 'open') AS open_counts,
                (SELECT COUNT(*) FROM inventory_count_items
                 WHERE office_id = ?
                   AND status IN ('missing', 'for_repair', 'for_disposal', 'wrong_office', 'wrong_accountable')
                   AND resolution_status = 'unresolved') AS unresolved_findings,
                (SELECT COUNT(*) FROM distributions
                 WHERE office_id = ? AND status != 'cancelled') AS distributions
            ");
        } catch (mysqli_sql_exception $exception) {
            $officeMetricsStmt = false;
        }
        if ($officeMetricsStmt) {
            $officeMetricsStmt->bind_param('iiii', $requestingOfficeId, $requestingOfficeId, $requestingOfficeId, $requestingOfficeId);
            $officeMetricsStmt->execute();
            $officeMetrics = $officeMetricsStmt->get_result()->fetch_assoc() ?: [];
            $officeAssets = (int) ($officeMetrics['active_assets'] ?? 0);
            $officeOpenCounts = (int) ($officeMetrics['open_counts'] ?? 0);
            $officeFindings = (int) ($officeMetrics['unresolved_findings'] ?? 0);
            $officeDistributions = (int) ($officeMetrics['distributions'] ?? 0);
            $officeMetricsStmt->close();
        }

        try {
            $officeRecentStmt = $db->prepare("
            SELECT d.document_no, d.document_type, d.distribution_date,
                   o.office_name,
                   e.employee_no, e.first_name, e.middle_name, e.last_name, e.suffix_name
            FROM distributions d
            LEFT JOIN offices o ON o.id = d.office_id
            LEFT JOIN employees e ON e.id = d.employee_id
            WHERE d.office_id = ? AND d.status != 'cancelled'
            ORDER BY d.distribution_date DESC, d.id DESC
            LIMIT 5
            ");
        } catch (mysqli_sql_exception $exception) {
            $officeRecentStmt = false;
        }
        if ($officeRecentStmt) {
            $officeRecentStmt->bind_param('i', $requestingOfficeId);
            $officeRecentStmt->execute();
            $recentDistributions = $officeRecentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $officeRecentStmt->close();
        }
    }

    $summary = array_fill_keys(array_keys($summary), 0);
    $summary['distributed_items'] = $officeAssets;
    $summary['open_inventory_counts'] = $officeOpenCounts;
    $summary['unresolved_property_discrepancies'] = $officeFindings;
    $recentPurchaseOrders = [];
    $actionableQueueItems = [];
    $lowStockItems = [];
    $procurementStatusMix = [];
    $movementMonthlyTrend = [];
    $assetLifecycleMix = [];
    $topAccountableOffices = [];
    $inventoryExceptionMix = [];
    $stockRiskSummary = ['total_supply_items' => 0, 'low_stock_items' => 0, 'zero_stock_items' => 0, 'supply_on_hand' => 0];
    $workQueueCards = [
        ['label' => 'Active PPE in your office', 'value' => $officeAssets, 'note' => 'Currently assigned assets for your office', 'href' => base_url('modules/property/index.php')],
        ['label' => 'Open physical counts', 'value' => $officeOpenCounts, 'note' => 'Physical count sessions for your office', 'href' => base_url('modules/property/inventory_counts.php')],
        ['label' => 'Unresolved count findings', 'value' => $officeFindings, 'note' => 'Findings awaiting resolution in your office', 'href' => base_url('modules/property/inventory_reconciliation.php')],
        ['label' => 'Recorded distributions', 'value' => $officeDistributions, 'note' => 'Non-cancelled distribution records for your office', 'href' => base_url('modules/distributions/index.php')],
    ];
    $inventoryCards = [];
    $movementCards = [];
    $analyticsCards = [];
    $quickLinks = $requestingOfficeId > 0 ? [
        ['label' => 'Inventory Counts', 'href' => base_url('modules/property/inventory_counts.php'), 'icon' => 'bi-clipboard-check'],
        ['label' => 'Property Registry', 'href' => base_url('modules/property/index.php'), 'icon' => 'bi-grid-1x2'],
    ] : [];
}

$workQueueCards = array_values(array_filter($workQueueCards, $cardVisibleForRole));
$inventoryCards = array_values(array_filter($inventoryCards, $cardVisibleForRole));
$movementCards = array_values(array_filter($movementCards, $cardVisibleForRole));
$analyticsCards = array_values(array_filter($analyticsCards, $cardVisibleForRole));
$quickLinks = array_values(array_filter($quickLinks, $cardVisibleForRole));
$activeQueueCount = count(array_filter($workQueueCards, static fn (array $item): bool => (int) ($item['value'] ?? 0) > 0));

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';
?>
<section class="dashboard-v2 container-fluid px-0">
    <header class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3 mb-4">
        <div>
            <h2 class="h2 fw-bold mb-1">Daily operations</h2>
            <p class="text-secondary mb-0">As of <?php echo h(date('M j, Y')); ?></p>
        </div>
        <nav class="d-flex flex-wrap gap-2" aria-label="Dashboard shortcuts">
            <?php foreach ($quickLinks as $index => $link): ?>
                <a class="btn <?php echo $index === 0 ? 'btn-primary' : 'btn-outline-primary'; ?> btn-sm" href="<?php echo h($link['href']); ?>">
                    <i class="bi <?php echo h($link['icon']); ?> me-1" aria-hidden="true"></i><?php echo h($link['label']); ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </header>

    <nav class="nav nav-pills gap-2 mb-4" aria-label="Dashboard sections">
        <a class="nav-link active" href="#today">Today</a>
        <a class="nav-link" href="#inventory">Inventory</a>
        <a class="nav-link" href="#movement">Movement</a>
        <a class="nav-link" href="#analytics">Analytics</a>
    </nav>

    <section id="today" class="dashboard-v2-section mb-4" aria-labelledby="today-heading">
        <h2 id="today-heading" class="visually-hidden">Today</h2>
        <?php if ($cardVisibleForRole(['href' => base_url('modules/property/inventory_reconciliation.php?resolution=unresolved')])): ?>
            <?php $unresolvedDiscrepancyCount = (int) ($summary['unresolved_property_discrepancies'] ?? 0); ?>
            <a class="alert <?php echo $unresolvedDiscrepancyCount > 0 ? 'alert-warning' : 'alert-success'; ?> d-flex align-items-center justify-content-between gap-3 text-decoration-none mb-3" href="<?php echo base_url('modules/property/inventory_reconciliation.php?resolution=unresolved'); ?>">
                <span>
                    <strong>Important exceptions</strong>
                    <span class="d-block small"><?php echo $unresolvedDiscrepancyCount > 0 ? 'Inventory discrepancies need review.' : 'No unresolved inventory discrepancies.'; ?></span>
                </span>
                <span class="badge <?php echo $unresolvedDiscrepancyCount > 0 ? 'text-bg-warning' : 'text-bg-success'; ?> fs-6"><?php echo number_format($unresolvedDiscrepancyCount); ?></span>
            </a>
        <?php endif; ?>

        <div class="row g-4 mx-0">
            <div class="col-12 col-xl-7">
                <article class="card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-4 px-4 d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <h2 class="h5 fw-bold mb-1">Work queue</h2>
                            <p class="small text-secondary mb-0">Open the items that need follow-up.</p>
                        </div>
                        <span class="small text-secondary"><?php echo number_format($activeQueueCount); ?> active queues</span>
                    </div>
                    <div class="card-body px-4 pt-2">
                        <?php if ($workQueueCards): ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($workQueueCards as $item): ?>
                                    <a href="<?php echo h($item['href']); ?>" class="list-group-item list-group-item-action px-0 py-3 d-flex align-items-center gap-3">
                                        <span class="flex-grow-1 min-w-0">
                                            <span class="d-block fw-semibold text-body"><?php echo h($item['label']); ?></span>
                                            <span class="d-block small text-secondary text-truncate"><?php echo h($item['note']); ?></span>
                                        </span>
                                        <span class="fw-semibold text-body"><?php echo number_format((int) $item['value']); ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-success mb-0"><i class="bi bi-check-circle me-2"></i>No pending work is assigned to your role.</div>
                        <?php endif; ?>
                        <?php if ($actionableQueueItems): ?>
                            <div class="mt-4">
                                <h3 class="h6 fw-bold mb-3">Oldest actionable items</h3>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0 dashboard-actionable-table" data-no-table-search>
                                        <thead>
                                            <tr>
                                                <th scope="col" class="text-nowrap">Action</th>
                                                <th scope="col">Queue</th>
                                                <th scope="col">Item</th>
                                                <th scope="col">Office / supplier / details</th>
                                                <th scope="col" class="text-nowrap">Age</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($actionableQueueItems as $queueItem): ?>
                                                <tr>
                                                    <td><a class="btn btn-sm btn-outline-primary" href="<?php echo h((string) $queueItem['action_url']); ?>"><?php echo h((string) ($queueItem['action_label'] ?? 'Open')); ?></a></td>
                                                    <td><span class="badge text-bg-<?php echo h((string) $queueItem['tone']); ?>"><?php echo h((string) $queueItem['queue_label']); ?></span></td>
                                                    <td class="fw-semibold"><?php echo h((string) $queueItem['item_name']); ?></td>
                                                    <td class="text-secondary"><?php echo h((string) $queueItem['context_name']); ?></td>
                                                    <td class="text-nowrap"><?php echo number_format((int) $queueItem['age_days']); ?> days</td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </article>
            </div>

            <div class="col-12 col-xl-5">
                <article class="card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-4 px-4 d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <h2 class="h5 fw-bold mb-1">Recent purchase orders</h2>
                            <p class="small text-secondary mb-0">Latest procurement activity.</p>
                        </div>
                        <a class="btn btn-sm btn-outline-secondary" href="<?php echo base_url('modules/purchase_orders/index.php'); ?>">All orders</a>
                    </div>
                    <div class="card-body px-4 pt-2">
                        <?php if ($recentPurchaseOrders): ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($recentPurchaseOrders as $po): ?>
                                    <?php
                                        $poStatus = (string) ($po['status'] ?? 'pending');
                                        $poBadge = $poStatus === 'completed' ? 'text-bg-success' : ($poStatus === 'cancelled' ? 'text-bg-secondary' : 'text-bg-warning');
                                    ?>
                                    <div class="list-group-item px-0 py-3 d-flex justify-content-between align-items-center gap-3">
                                        <div class="min-w-0">
                                            <div class="fw-semibold text-truncate"><?php echo h((string) ($po['po_number'] ?? 'No PO Number')); ?></div>
                                            <div class="small text-secondary text-truncate"><?php echo h((string) ($po['supplier_name'] ?? 'No supplier')); ?>
                                                <span class="mx-1">·</span><?php echo !empty($po['po_date']) ? h(date('M d, Y', strtotime($po['po_date']))) : 'No date'; ?>
                                            </div>
                                        </div>
                                        <span class="badge <?php echo $poBadge; ?>"><?php echo h(ucfirst($poStatus)); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-secondary mb-0 py-3"><?php echo $isRequestingOfficer ? 'Purchase order activity is not included in this office-scoped view.' : 'No purchase orders yet.'; ?></p>
                        <?php endif; ?>
                    </div>
                </article>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center gap-3 mb-2">
            <h2 class="h5 fw-bold mb-0">Key indicators</h2>
        </div>
        <div class="row g-3">
            <?php
                if ($isRequestingOfficer) {
                $overviewMetrics = [
                    ['label' => 'Open physical counts', 'value' => $summary['open_inventory_counts'], 'href' => base_url('modules/property/inventory_counts.php')],
                    ['label' => 'Active PPE in your office', 'value' => $summary['distributed_items'], 'href' => base_url('modules/property/index.php')],
                    ['label' => 'Unresolved findings', 'value' => $summary['unresolved_property_discrepancies'], 'href' => base_url('modules/property/inventory_reconciliation.php?resolution=unresolved')],
                    ['label' => 'Office distributions', 'value' => $officeDistributions, 'href' => base_url('modules/distributions/index.php')],
                ];
                } else {
                $overviewMetrics = [
                    ['label' => 'Awaiting receiving', 'value' => $summary['pending_receivings'], 'icon' => 'bi-inbox', 'tone' => 'warning', 'href' => base_url('modules/receivings/index.php')],
                    ['label' => 'Ready to distribute', 'value' => $summary['pending_distribution_units'], 'icon' => 'bi-send-check', 'tone' => 'primary', 'href' => base_url('modules/distributions/index.php')],
                    ['label' => 'Assets in circulation', 'value' => $summary['distributed_items'], 'icon' => 'bi-boxes', 'tone' => 'success', 'href' => base_url('modules/property/index.php')],
                    ['label' => 'Unresolved discrepancies', 'value' => $summary['unresolved_property_discrepancies'], 'icon' => 'bi-exclamation-triangle', 'tone' => 'danger', 'href' => base_url('modules/property/inventory_reconciliation.php?resolution=unresolved')],
                ];
            }
            ?>
            <?php foreach ($overviewMetrics as $metric): ?>
                <?php if ($cardVisibleForRole(['href' => $metric['href']])): ?>
                    <div class="col-12 col-sm-6 col-xxl-3">
                        <a href="<?php echo h($metric['href']); ?>" class="card h-100 text-decoration-none border-0 shadow-sm dashboard-v2-metric">
                            <div class="card-body d-flex align-items-center gap-3">
                                <span class="flex-grow-1">
                                    <span class="d-block small text-secondary"><?php echo h($metric['label']); ?></span>
                                    <strong class="d-block fs-3 text-body lh-1 mt-1"><?php echo number_format((int) $metric['value']); ?></strong>
                                </span>
                            </div>
                        </a>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </section>

    <section id="inventory" class="dashboard-v2-section mb-4" aria-labelledby="inventory-heading">
        <div class="d-flex justify-content-between align-items-end gap-3 mb-3">
            <div>
                <div class="small text-uppercase fw-semibold text-primary">Stock and accountability</div>
                <h2 id="inventory-heading" class="h4 fw-bold mb-0">Inventory overview</h2>
            </div>
            <a class="btn btn-sm btn-outline-primary" href="<?php echo base_url('modules/property/index.php'); ?>">Open registry</a>
        </div>
        <div class="row g-3">
            <div class="col-12 col-lg-7">
                <article class="card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-4 px-4">
                        <h3 class="h6 fw-bold mb-1">Inventory controls</h3>
                        <p class="small text-secondary mb-0">Counts, exceptions, and supply approvals.</p>
                    </div>
                    <div class="card-body px-4 pt-2">
                        <div class="list-group list-group-flush">
                            <?php foreach ($inventoryCards as $item): ?>
                                <a href="<?php echo h($item['href']); ?>" class="list-group-item list-group-item-action px-0 py-3 d-flex align-items-center gap-3">
                                    <i class="bi <?php echo h($item['icon']); ?> fs-5 text-primary" aria-hidden="true"></i>
                                    <span class="flex-grow-1">
                                        <span class="d-block fw-semibold"><?php echo h($item['label']); ?></span>
                                        <span class="d-block small text-secondary"><?php echo h($item['note']); ?></span>
                                    </span>
                                    <span class="badge text-bg-light border text-dark fs-6"><?php echo number_format((int) $item['value']); ?></span>
                                    <i class="bi bi-chevron-right small text-secondary" aria-hidden="true"></i>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </article>
            </div>
            <div class="col-12 col-lg-5">
                <article class="card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-4 px-4 d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <h3 class="h6 fw-bold mb-1">Low stock</h3>
                            <p class="small text-secondary mb-0">Items at or below <?php echo number_format($lowStockThreshold); ?> on hand.</p>
                        </div>
                        <?php if ($cardVisibleForRole(['href' => base_url('modules/stock_catalog/index.php')])): ?>
                            <a class="btn btn-sm btn-outline-secondary" href="<?php echo base_url('modules/stock_catalog/index.php'); ?>">Catalog</a>
                        <?php endif; ?>
                    </div>
                    <div class="card-body px-4 pt-2">
                        <?php if ($lowStockItems): ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($lowStockItems as $item): ?>
                                    <div class="list-group-item px-0 py-3 d-flex justify-content-between align-items-center gap-3">
                                        <div class="min-w-0">
                                            <div class="fw-semibold text-truncate"><?php echo h((string) ($item['item_name'] ?? 'Supply item')); ?></div>
                                            <div class="small text-secondary text-truncate"><?php echo h((string) ($item['stock_no'] ?? '')); ?></div>
                                        </div>
                                        <span class="badge <?php echo (float) ($item['quantity_on_hand'] ?? 0) <= 0 ? 'text-bg-danger' : 'text-bg-warning'; ?>"><?php echo h(format_quantity($item['quantity_on_hand'] ?? 0)); ?> on hand</span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-light mb-0"><?php echo $isRequestingOfficer ? 'Supply stock totals are not included in this office-scoped view.' : '<i class="bi bi-check-circle me-2"></i>No supplies are below the stock threshold.'; ?></div>
                        <?php endif; ?>
                    </div>
                </article>
            </div>
        </div>
        <div class="row g-3 mt-1">
            <div class="col-12 col-lg-4">
                <article class="card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-4 px-4">
                        <h3 class="h6 fw-bold mb-1">Asset lifecycle</h3>
                        <p class="small text-secondary mb-0">Current accountability status.</p>
                    </div>
                    <div class="card-body px-4">
                        <?php if ($assetLifecycleMix): ?>
                            <?php foreach ($assetLifecycleMix as $row): ?>
                                <?php $total = (int) ($row['total'] ?? 0); $percent = $assetLifecycleTotal > 0 ? (int) round(($total / $assetLifecycleTotal) * 100) : 0; ?>
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between small mb-1"><span><?php echo h((string) ($row['label'] ?? 'Unknown')); ?></span><strong><?php echo number_format($total); ?></strong></div>
                                    <?php $lifecycleLabel = (string) ($row['label'] ?? 'Unknown'); ?>
                                    <div class="progress" role="img" aria-label="<?php echo h($lifecycleLabel); ?>: <?php echo $percent; ?> percent"><div class="progress-bar <?php echo $lifecycleLabel === 'In Accountability' ? 'bg-primary' : ($lifecycleLabel === 'Available' ? 'bg-success' : 'bg-secondary'); ?> <?php echo progress_width_class($percent); ?>"></div></div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-secondary mb-0">No asset lifecycle data available.</p>
                        <?php endif; ?>
                    </div>
                </article>
            </div>
            <div class="col-12 col-lg-4">
                <article class="card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-4 px-4">
                        <h3 class="h6 fw-bold mb-1">Top accountable offices</h3>
                        <p class="small text-secondary mb-0">Offices with the most assigned active assets.</p>
                    </div>
                    <div class="card-body px-4">
                        <?php if ($topAccountableOffices): ?>
                            <?php foreach ($topAccountableOffices as $row): ?>
                                <?php $totalAssets = (int) ($row['total_assets'] ?? 0); $percent = $topOfficePeak > 0 ? (int) round(($totalAssets / $topOfficePeak) * 100) : 0; ?>
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between small mb-1 gap-2"><span class="text-truncate"><?php echo h((string) ($row['office_name'] ?? 'Unassigned')); ?></span><strong><?php echo number_format($totalAssets); ?></strong></div>
                                    <div class="progress" role="img" aria-label="<?php echo h((string) ($row['office_name'] ?? 'Unassigned')); ?>: <?php echo number_format($totalAssets); ?> assets"><div class="progress-bar bg-info <?php echo progress_width_class($percent); ?>"></div></div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-secondary mb-0">No office accountability data available.</p>
                        <?php endif; ?>
                    </div>
                </article>
            </div>
            <div class="col-12 col-lg-4">
                <article class="card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-4 px-4">
                        <h3 class="h6 fw-bold mb-1">Inventory findings</h3>
                        <p class="small text-secondary mb-0">Recorded count findings grouped by status.</p>
                    </div>
                    <div class="card-body px-4">
                        <?php if ($inventoryExceptionMix): ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($inventoryExceptionMix as $row): ?>
                                    <div class="list-group-item px-0 py-2 d-flex justify-content-between gap-3">
                                        <span><?php echo h(ucwords(str_replace('_', ' ', (string) ($row['label'] ?? 'Unknown')))); ?></span>
                                        <span class="badge text-bg-warning"><?php echo number_format((int) ($row['total'] ?? 0)); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-success mb-0">No inventory count findings need follow-up.</div>
                        <?php endif; ?>
                    </div>
                </article>
            </div>
        </div>
    </section>

    <section id="movement" class="dashboard-v2-section mb-4" aria-labelledby="movement-heading">
        <div class="d-flex justify-content-between align-items-end gap-3 mb-3">
            <div>
                <div class="small text-uppercase fw-semibold text-primary">Recent transactions</div>
                <h2 id="movement-heading" class="h4 fw-bold mb-0">Movement and accountability</h2>
            </div>
            <a class="btn btn-sm btn-outline-primary" href="<?php echo base_url('modules/reports/index.php'); ?>">Reports</a>
        </div>
        <div class="row g-3 mb-3">
            <?php foreach ($movementCards as $item): ?>
                <div class="col-12 col-md-4">
                    <a href="<?php echo h($item['href']); ?>" class="card h-100 border-0 shadow-sm text-decoration-none dashboard-v2-metric">
                        <div class="card-body d-flex align-items-center gap-3">
                            <i class="bi <?php echo h($item['icon']); ?> fs-3 text-primary" aria-hidden="true"></i>
                            <span><span class="d-block small text-secondary"><?php echo h($item['label']); ?></span><strong class="fs-4 text-body"><?php echo h((string) $item['value']); ?></strong></span>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
        <article class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0 pt-4 px-4 d-flex justify-content-between align-items-start gap-2">
                <div>
                    <h3 class="h6 fw-bold mb-1">Latest distributions</h3>
                    <p class="small text-secondary mb-0">Most recently recorded property movements.</p>
                </div>
                <a class="btn btn-sm btn-outline-secondary" href="<?php echo base_url('modules/distributions/index.php'); ?>">All distributions</a>
            </div>
            <div class="card-body px-4 pt-2">
                <?php if ($recentDistributions): ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th scope="col">Document</th><th scope="col">Office</th><th scope="col">Accountable person</th><th scope="col">Date</th></tr></thead>
                            <tbody>
                            <?php foreach ($recentDistributions as $distribution): ?>
                                <tr>
                                    <td class="fw-semibold"><?php echo h((string) ($distribution['document_no'] ?? 'No document')); ?></td>
                                    <td><?php echo h((string) ($distribution['office_name'] ?? 'No office')); ?></td>
                                    <td><?php echo !empty($distribution['employee_no']) ? h(employee_display_name($distribution) . ' · ' . $distribution['employee_no']) : 'Not specified'; ?></td>
                                    <td><?php echo !empty($distribution['distribution_date']) ? h(date('M d, Y', strtotime($distribution['distribution_date']))) : '—'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-secondary mb-0 py-3">No distribution records yet.</p>
                <?php endif; ?>
            </div>
        </article>
    </section>

    <section id="analytics" class="dashboard-v2-section mb-5" aria-labelledby="analytics-heading">
        <div class="d-flex justify-content-between align-items-end gap-3 mb-3">
            <div>
                <div class="small text-uppercase fw-semibold text-primary">Trends and indicators</div>
                <h2 id="analytics-heading" class="h4 fw-bold mb-0">Analytics</h2>
            </div>
            <a class="btn btn-sm btn-outline-primary" href="<?php echo base_url('modules/reports/index.php'); ?>">Open reports</a>
        </div>
        <div class="row g-3 mb-4">
            <?php foreach ($analyticsCards as $item): ?>
                <div class="col-12 col-md-6 col-xl-4">
                    <a href="<?php echo h($item['href']); ?>" class="card h-100 border-0 shadow-sm text-decoration-none dashboard-v2-metric">
                        <div class="card-body">
                            <div class="small text-secondary"><?php echo h($item['label']); ?></div>
                            <div class="d-flex align-items-baseline gap-2 mt-1">
                                <strong class="fs-3 text-body"><?php echo h((string) $item['value']); ?></strong>
                                <i class="bi <?php echo h($item['icon']); ?> text-primary" aria-hidden="true"></i>
                            </div>
                            <div class="small text-secondary mt-2"><?php echo h($item['note']); ?></div>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="row g-3">
            <div class="col-12 col-xl-7">
                <article class="card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-4 px-4">
                        <h3 class="h6 fw-bold mb-1">Six-month movement</h3>
                        <p class="small text-secondary mb-0">Distributions, returns, and disposals by month.</p>
                    </div>
                    <div class="card-body px-4">
                        <?php if ($movementMonthlyTrend): ?>
                            <?php foreach ($movementMonthlyTrend as $row): ?>
                                <?php
                                    $distributed = (int) ($row['distributed'] ?? 0);
                                    $returned = (int) ($row['returned'] ?? 0);
                                    $disposed = (int) ($row['disposed'] ?? 0);
                                    $rowTotal = $distributed + $returned + $disposed;
                                    $peak = max(1, $movementTrendPeak);
                                ?>
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between small mb-1"><span><?php echo h((string) ($row['month_label'] ?? '')); ?></span><strong><?php echo number_format($rowTotal); ?></strong></div>
                                    <div class="progress" role="img" aria-label="<?php echo h((string) ($row['month_label'] ?? '')); ?>: <?php echo number_format($rowTotal); ?> movements">
                                        <div class="progress-bar bg-primary <?php echo progress_width_class((int) round(($distributed / $peak) * 100)); ?>" title="Distributed: <?php echo $distributed; ?>"></div>
                                        <div class="progress-bar bg-info <?php echo progress_width_class((int) round(($returned / $peak) * 100)); ?>" title="Returned: <?php echo $returned; ?>"></div>
                                        <div class="progress-bar bg-danger <?php echo progress_width_class((int) round(($disposed / $peak) * 100)); ?>" title="Disposed: <?php echo $disposed; ?>"></div>
                                    </div>
                                    <div class="small text-secondary mt-1">Distributed <?php echo number_format($distributed); ?> <span class="mx-1">·</span> Returned <?php echo number_format($returned); ?> <span class="mx-1">·</span> Disposed <?php echo number_format($disposed); ?></div>
                                </div>
                            <?php endforeach; ?>
                            <div class="small text-secondary"><span class="badge text-bg-primary me-1"> </span>Distributed <span class="badge text-bg-info ms-2 me-1"> </span>Returned <span class="badge text-bg-danger ms-2 me-1"> </span>Disposed</div>
                        <?php else: ?>
                            <p class="text-secondary mb-0">No posted movement data for the last six months.</p>
                        <?php endif; ?>
                    </div>
                </article>
            </div>
            <div class="col-12 col-xl-5">
                <article class="card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-4 px-4">
                        <h3 class="h6 fw-bold mb-1">Purchase order status</h3>
                        <p class="small text-secondary mb-0">Current procurement mix.</p>
                    </div>
                    <div class="card-body px-4">
                        <?php if ($procurementStatusMix): ?>
                            <?php foreach ($procurementStatusMix as $row): ?>
                                <?php
                                    $total = (int) ($row['total'] ?? 0);
                                    $percent = $procurementStatusTotal > 0 ? (int) round(($total / $procurementStatusTotal) * 100) : 0;
                                    $statusName = ucwords(str_replace('_', ' ', (string) ($row['label'] ?? 'Unknown')));
                                    $statusTone = strtolower((string) ($row['label'] ?? '')) === 'completed' ? 'bg-success' : (strtolower((string) ($row['label'] ?? '')) === 'cancelled' ? 'bg-secondary' : 'bg-warning');
                                ?>
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between small mb-1"><span><?php echo h($statusName); ?></span><strong><?php echo number_format($total); ?> <span class="text-secondary fw-normal">(<?php echo $percent; ?>%)</span></strong></div>
                                    <div class="progress" role="img" aria-label="<?php echo h($statusName); ?>: <?php echo $percent; ?> percent"><div class="progress-bar <?php echo $statusTone; ?> <?php echo progress_width_class($percent); ?>"></div></div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-secondary mb-0">No purchase order data available.</p>
                        <?php endif; ?>
                    </div>
                </article>
            </div>
        </div>
    </section>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
