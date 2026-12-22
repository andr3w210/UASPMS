<?php
require_once __DIR__ . '/../../app/config/init.php';
require_once __DIR__ . '/../../app/helpers/employee_assignments.php';
require_role('Administrator', 'Supply Officer');

$db = db();
$page_title = 'Issuances';
$suppress_standard_page_header = true;
$body_class = 'issuance-workbench-page';
$flash = get_flash();
$errors = [];
$issuances = [];
$stockItems = [];
$offices = [];
$employees = [];
$purchaseOrders = [];
$selectedPoId = 0;
$stockLotCount = 0;
$stockOnHandTotal = 0.00;
$stockValueTotal = 0.00;
$groupedStockItems = [];
$form = [
    'system_reference' => '',
    'issuance_date' => date('Y-m-d'),
    'office_id' => '',
    'employee_id' => '',
    'purpose' => '',
    'remarks' => '',
];

if (!$db) {
    $errors[] = 'Unable to connect to the database.';
} else {
    $stockVoidFilter = schema_has_column($db, 'stock_items', 'is_voided') ? ' AND si.is_voided = 0' : '';
    $stockVoidUpdateGuard = schema_has_column($db, 'stock_items', 'is_voided') ? ' AND is_voided = 0' : '';
    $assignmentsEnabled = employee_assignments_enabled($db);
    $selectedPoId = (int) ($_POST['po_id'] ?? ($_GET['po_id'] ?? 0));
    $form['system_reference'] = preview_module_code($db, 'issuances');

    $officeResult = $db->query("SELECT id, office_name FROM offices WHERE is_active = 1 ORDER BY office_name ASC");
    if ($officeResult) {
        $offices = $officeResult->fetch_all(MYSQLI_ASSOC);
    }

    if ($assignmentsEnabled) {
        $employeeResult = $db->query("SELECT e.id, ea.office_id, e.employee_no, e.first_name, e.middle_name, e.last_name, e.suffix_name,
                                             COALESCE(NULLIF(TRIM(ea.role_title), ''), e.position_title) AS position_title,
                                             ea.is_unit_head
                                      FROM employees e
                                      INNER JOIN employee_assignments ea ON ea.employee_id = e.id AND ea.is_active = 1
                                      WHERE e.is_active = 1
                                      ORDER BY ea.office_id ASC, ea.is_primary DESC, ea.is_unit_head DESC, e.last_name ASC, e.first_name ASC");
    } else {
        $employeeResult = $db->query("SELECT id, office_id, employee_no, first_name, middle_name, last_name, suffix_name, position_title, is_unit_head FROM employees WHERE is_active = 1 ORDER BY office_id ASC, is_unit_head DESC, last_name ASC, first_name ASC");
    }
    if ($employeeResult) {
        $employees = $employeeResult->fetch_all(MYSQLI_ASSOC);
    }

    $poResult = $db->query("
        SELECT DISTINCT po.id, po.po_number, po.po_date
        FROM stock_items si
        INNER JOIN purchase_order_items poi ON poi.id = si.purchase_order_item_id
        INNER JOIN purchase_orders po ON po.id = poi.purchase_order_id
        LEFT JOIN receivings r ON r.id = si.receiving_id
        WHERE si.item_type = 'supply'
          {$stockVoidFilter}
          AND si.quantity_on_hand > 0
                    AND (si.receiving_id IS NULL OR r.status = 'completed')
        ORDER BY po.po_date DESC, po.id DESC
    ");
    if ($poResult) {
        $purchaseOrders = $poResult->fetch_all(MYSQLI_ASSOC);
    }

    $stockSql = "
     SELECT si.id, si.system_reference, si.item_type, si.item_description, si.unit_cost, si.quantity_received, si.quantity_issued, si.quantity_on_hand,
         si.account_code_id, si.classification_id, si.unit_of_measure_id, ac.account_code, ac.account_name, c.classification_name,
         u.uom_name, u.abbreviation, r.system_reference AS receiving_reference, po.po_number, po.id AS purchase_order_id, po.po_date
        FROM stock_items si
        LEFT JOIN account_codes ac ON ac.id = si.account_code_id
        LEFT JOIN classifications c ON c.id = si.classification_id
        LEFT JOIN unit_of_measures u ON u.id = si.unit_of_measure_id
        LEFT JOIN receivings r ON r.id = si.receiving_id
        LEFT JOIN purchase_order_items poi ON poi.id = si.purchase_order_item_id
        LEFT JOIN purchase_orders po ON po.id = poi.purchase_order_id
                WHERE si.item_type = 'supply'{$stockVoidFilter} AND si.quantity_on_hand > 0
                    AND (si.receiving_id IS NULL OR r.status = 'completed')
    ";
    $stockTypes = '';
    $stockParams = [];
    if ($selectedPoId > 0) {
        $stockSql .= " AND po.id = ?";
        $stockTypes .= 'i';
        $stockParams[] = $selectedPoId;
    }
    $stockSql .= " ORDER BY po.po_date DESC, po.po_number DESC, si.created_at DESC, si.id DESC";
    $stockStmt = $db->prepare($stockSql);
    if ($stockStmt) {
        if ($stockTypes !== '') {
            $stockStmt->bind_param($stockTypes, ...$stockParams);
        }
        $stockStmt->execute();
        $stockResult = $stockStmt->get_result();
        if ($stockResult) {
            $stockItems = $stockResult->fetch_all(MYSQLI_ASSOC);
        }
        $stockStmt->close();
    }

    foreach ($stockItems as $stockItem) {
        $stockLotCount++;
        $stockOnHandTotal += (float) ($stockItem['quantity_on_hand'] ?? 0);
        $stockValueTotal += ((float) ($stockItem['quantity_on_hand'] ?? 0) * (float) ($stockItem['unit_cost'] ?? 0));

        $groupKey = strtolower(trim((string) ($stockItem['classification_name'] ?? ''))) . '|' . strtolower(trim((string) ($stockItem['item_description'] ?? '')));
        if (!isset($groupedStockItems[$groupKey])) {
            $groupedStockItems[$groupKey] = [
                'classification_name' => $stockItem['classification_name'] ?? '',
                'item_description' => $stockItem['item_description'] ?? '',
                'lots' => [],
                'lot_count' => 0,
                'total_on_hand' => 0.00,
            ];
        }
        $groupedStockItems[$groupKey]['lots'][] = $stockItem;
        $groupedStockItems[$groupKey]['lot_count']++;
        $groupedStockItems[$groupKey]['total_on_hand'] += (float) ($stockItem['quantity_on_hand'] ?? 0);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        request_schema_enforce([
            'po_id' => ['type' => 'int', 'min' => 0],
            'issuance_date' => ['type' => 'date', 'required' => true],
            'office_id' => ['type' => 'int', 'min' => 1, 'required' => true],
            'employee_id' => ['type' => 'int', 'min' => 0],
            'purpose' => ['type' => 'string', 'max' => 1000],
            'remarks' => ['type' => 'string', 'max' => 4000],
            'items' => [
                'type' => 'rows',
                'max_items' => 500,
                'items' => [
                    'issue_quantity' => ['type' => 'float', 'min' => 0],
                    'remarks' => ['type' => 'string', 'max' => 1000],
                ],
            ],
        ]);
        if (!csrf_verify()) {
            add_validation_error($errors, 'Invalid CSRF token.');
        }

        $form['system_reference'] = preview_module_code($db, 'issuances');
        $form['issuance_date'] = old($_POST, 'issuance_date', date('Y-m-d'));
        $form['office_id'] = old($_POST, 'office_id');
        $form['employee_id'] = old($_POST, 'employee_id');
        $form['purpose'] = old($_POST, 'purpose');
        $form['remarks'] = old($_POST, 'remarks');

        if ($form['issuance_date'] === '') {
            add_validation_error($errors, 'Issuance date is required.');
        } elseif (!is_valid_date_string($form['issuance_date'])) {
            add_validation_error($errors, 'Issuance date format is invalid.');
        }
        if ($form['office_id'] === '') {
            add_validation_error($errors, 'Office is required.');
        }

        $officeId = (int) ($form['office_id'] !== '' ? $form['office_id'] : 0);
        $employeeId = (int) ($form['employee_id'] !== '' ? $form['employee_id'] : 0);

        if ($officeId > 0) {
            $officeValid = false;
            foreach ($offices as $office) {
                if ((int) ($office['id'] ?? 0) === $officeId) {
                    $officeValid = true;
                    break;
                }
            }
            if (!$officeValid) {
                add_validation_error($errors, 'Selected office is invalid.');
            }
        }

        if ($employeeId > 0) {
            $employeeValid = false;
            $employeeFound = false;
            foreach ($employees as $employee) {
                if ((int) $employee['id'] === $employeeId) {
                    $employeeFound = true;
                    if ((int) ($employee['office_id'] ?? 0) === $officeId) {
                        $employeeValid = true;
                        break;
                    }
                }
            }
            if ($employeeFound && !$employeeValid) {
                add_validation_error($errors, 'Selected employee does not belong to the chosen office.');
            } elseif (!$employeeFound) {
                add_validation_error($errors, 'Selected employee is invalid.');
            }
        }

        $postedItems = $_POST['items'] ?? [];
        $validatedItems = [];
        $totalAmount = 0.00;

        foreach ($stockItems as $stockItem) {
            $stockId = (int) $stockItem['id'];
            $posted = isset($postedItems[$stockId]) && is_array($postedItems[$stockId]) ? $postedItems[$stockId] : [];
            $issueQty = isset($posted['issue_quantity']) ? (float) $posted['issue_quantity'] : 0;
            $lineRemarks = trim((string) ($posted['remarks'] ?? ''));

            if ($issueQty <= 0) {
                continue;
            }

            $onHand = (float) $stockItem['quantity_on_hand'];
            if ($issueQty > $onHand) {
                $errors[] = 'Issued quantity cannot exceed stock on hand for stock reference ' . $stockItem['system_reference'] . '.';
                continue;
            }

            $unitCost = (float) $stockItem['unit_cost'];
            $lineTotal = round($issueQty * $unitCost, 2);
            $totalAmount += $lineTotal;

            $validatedItems[] = [
                'stock_item_id' => $stockId,
                'issue_quantity' => $issueQty,
                'unit_cost' => $unitCost,
                'line_total' => $lineTotal,
                'remarks' => $lineRemarks,
                'balance_after' => round($onHand - $issueQty, 2),
            ];
        }

        if (!$validatedItems) {
            add_validation_error($errors, 'Enter at least one quantity to issue.');
        }

        if (!$errors) {
            $db->begin_transaction();
            try {
                $systemReference = next_module_code($db, 'issuances');
                $userId = current_user_id();
                $headerStmt = $db->prepare("INSERT INTO issuances (system_reference, issuance_date, office_id, employee_id, purpose, remarks, status, total_amount, created_by) VALUES (?, ?, ?, NULLIF(?, 0), ?, ?, 'posted', ?, ?)");
                $itemStmt = $db->prepare("INSERT INTO issuance_items (issuance_id, stock_item_id, quantity_issued, unit_cost, line_total, remarks) VALUES (?, ?, ?, ?, ?, ?)");
                $stockUpdateStmt = $db->prepare("UPDATE stock_items SET quantity_issued = quantity_issued + ?, quantity_on_hand = quantity_on_hand - ?, updated_by = ?, updated_at = NOW() WHERE id = ?{$stockVoidUpdateGuard} AND quantity_on_hand >= ?");
                $movementStmt = $db->prepare("INSERT INTO stock_movements (stock_item_id, movement_type, movement_date, reference_type, reference_id, quantity_in, quantity_out, balance_after, remarks, created_by) VALUES (?, 'issue', ?, 'issuance', ?, 0.00, ?, ?, ?, ?)");
                if (!$headerStmt || !$itemStmt || !$stockUpdateStmt || !$movementStmt) {
                    throw new RuntimeException('Unable to prepare issuance statements.');
                }

                $headerStmt->bind_param('ssiissdi', $systemReference, $form['issuance_date'], $officeId, $employeeId, $form['purpose'], $form['remarks'], $totalAmount, $userId);
                if (!$headerStmt->execute()) {
                    throw new RuntimeException('Unable to save the issuance header.');
                }
                $issuanceId = (int) $headerStmt->insert_id;
                $headerStmt->close();

                foreach ($validatedItems as $item) {
                    $itemStmt->bind_param('iiddds', $issuanceId, $item['stock_item_id'], $item['issue_quantity'], $item['unit_cost'], $item['line_total'], $item['remarks']);
                    if (!$itemStmt->execute()) {
                        throw new RuntimeException('Unable to save issuance line items.');
                    }

                    $stockUpdateStmt->bind_param('ddiid', $item['issue_quantity'], $item['issue_quantity'], $userId, $item['stock_item_id'], $item['issue_quantity']);
                    if (!$stockUpdateStmt->execute() || $stockUpdateStmt->affected_rows !== 1) {
                        throw new RuntimeException('Unable to update stock balances for issuance.');
                    }

                    $movementRemarks = $item['remarks'] !== '' ? $item['remarks'] : ('Issued through ' . $systemReference);
                    $movementStmt->bind_param('isiddsi', $item['stock_item_id'], $form['issuance_date'], $issuanceId, $item['issue_quantity'], $item['balance_after'], $movementRemarks, $userId);
                    if (!$movementStmt->execute()) {
                        throw new RuntimeException('Unable to write stock movement entries for issuance.');
                    }
                }

                $movementStmt->close();
                $stockUpdateStmt->close();
                $itemStmt->close();

                if (!write_audit_log($db, [
                    'action' => 'insert',
                    'table_name' => 'issuances',
                    'record_id' => $issuanceId,
                    'module_name' => 'issuances',
                    'record_type' => 'issuance',
                    'action_name' => 'post_issuance',
                    'new_values' => [
                        'system_reference' => $systemReference,
                        'issuance_date' => $form['issuance_date'],
                        'office_id' => $officeId,
                        'employee_id' => $employeeId,
                        'total_amount' => $totalAmount,
                        'item_count' => count($validatedItems),
                    ],
                    'description' => 'Posted issuance transaction.',
                ])) {
                    throw new RuntimeException('Unable to write the issuance audit log.');
                }

                $db->commit();
                set_flash('success', 'Issuance posted successfully.');
                redirect('modules/issuances/index.php');
            } catch (Throwable $e) {
                $db->rollback();
                $errors[] = 'Unable to save the issuance.';
            }
        }
    }

    $issuanceResult = $db->query("
        SELECT i.id, i.system_reference, i.issuance_date, i.total_amount, i.status,
               o.office_name, e.employee_no, e.first_name, e.middle_name, e.last_name, e.suffix_name
        FROM issuances i
        INNER JOIN offices o ON o.id = i.office_id
        LEFT JOIN employees e ON e.id = i.employee_id
        ORDER BY i.issuance_date DESC, i.id DESC
    ");
    if ($issuanceResult) {
        $issuances = $issuanceResult->fetch_all(MYSQLI_ASSOC);
    }
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
?>
<?php require __DIR__ . '/workbench.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var quantityInputs = Array.prototype.slice.call(document.querySelectorAll('.issuance-quantity-input'));
    var selectedCount = document.getElementById('issuanceSelectedCount');
    var selectedValue = document.getElementById('issuanceSelectedValue');
    function updateIssuanceSummary() {
        var lots = 0;
        var amount = 0;
        quantityInputs.forEach(function (input) {
            var quantity = Math.max(0, Number(input.value) || 0);
            var max = Number(input.max) || 0;
            input.classList.toggle('is-invalid', quantity > max);
            if (quantity > 0) {
                lots += 1;
                amount += quantity * (Number(input.dataset.unitCost) || 0);
            }
        });
        if (selectedCount) selectedCount.textContent = String(lots);
        if (selectedValue) selectedValue.textContent = amount.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    quantityInputs.forEach(function (input) { input.addEventListener('input', updateIssuanceSummary); });
    updateIssuanceSummary();

    var officeSelect = document.getElementById('office_id');
    var employeeSelect = document.getElementById('employee_id');
    var stockSearch = document.getElementById('stockSearch');
    var stockPerPage = document.getElementById('stockPerPage');
    var stockPrevPage = document.getElementById('stockPrevPage');
    var stockNextPage = document.getElementById('stockNextPage');
    var stockPageInfo = document.getElementById('stockPageInfo');
    var poFilter = document.getElementById('poFilter');
    var stockCurrentPage = 1;
    var stockPageSize = parseInt(stockPerPage?.value || '25', 10);

    function findUnitHeadOption(officeId) {
        if (!officeId || !employeeSelect) return null;
        return Array.prototype.find.call(employeeSelect.options, function (option) {
            return option.value &&
                option.getAttribute('data-office-id') === officeId &&
                option.getAttribute('data-is-unit-head') === '1';
        }) || null;
    }

    function filterEmployees(autoSelectHead) {
        if (!officeSelect || !employeeSelect) return;
        var selectedOffice = officeSelect.value;
        var currentEmployeeStillValid = false;

        Array.prototype.forEach.call(employeeSelect.options, function (option) {
            if (!option.value) {
                option.hidden = false;
                return;
            }
            var matches = !selectedOffice || option.getAttribute('data-office-id') === selectedOffice;
            option.hidden = !matches;
            if (matches && option.value === employeeSelect.value) {
                currentEmployeeStillValid = true;
            }
        });

        if (!currentEmployeeStillValid && employeeSelect.value) {
            employeeSelect.value = '';
        }

        if (autoSelectHead && selectedOffice) {
            var unitHead = findUnitHeadOption(selectedOffice);
            if (unitHead) {
                employeeSelect.value = unitHead.value;
            }
        }

        if (window.SPAMS && window.SPAMS.refreshSelect2) {
            window.SPAMS.refreshSelect2(employeeSelect);
        }
    }

    function getStockRows() {
        return Array.prototype.slice.call(document.querySelectorAll('#stockTable tbody tr')).filter(function (row) {
            return row.cells.length > 1 && row.dataset.groupHeader !== '1';
        });
    }

    function renderStockTable() {
        var allRows = getStockRows();
        var visibleRows = allRows.filter(function (row) { return row.dataset.visible !== '0'; });
        var total = visibleRows.length;
        var pages = Math.max(1, Math.ceil(total / stockPageSize));
        stockCurrentPage = Math.min(stockCurrentPage, pages);

        allRows.forEach(function (row) { row.style.display = 'none'; });
        var start = (stockCurrentPage - 1) * stockPageSize;
        visibleRows.slice(start, start + stockPageSize).forEach(function (row) { row.style.display = ''; });

        if (stockPageInfo) {
            stockPageInfo.textContent = 'Page ' + stockCurrentPage + ' of ' + pages + ' (' + total + ' lots)';
        }
        if (stockPrevPage) stockPrevPage.disabled = stockCurrentPage <= 1;
        if (stockNextPage) stockNextPage.disabled = stockCurrentPage >= pages;
    }

    function applyStockFilter() {
        var term = (stockSearch?.value || '').toLowerCase();
        getStockRows().forEach(function (row) {
            row.dataset.visible = (!term || row.textContent.toLowerCase().includes(term)) ? '1' : '0';
        });
        stockCurrentPage = 1;
        renderStockTable();
    }

    if (officeSelect) {
        officeSelect.addEventListener('change', function () { filterEmployees(true); });
        if (window.jQuery) {
            window.jQuery(officeSelect).on('select2:select select2:clear', function () { filterEmployees(true); });
        }
        filterEmployees(true);
    }

    if (stockSearch) {
        stockSearch.addEventListener('input', applyStockFilter);
    }
    if (poFilter) {
        poFilter.addEventListener('change', function () {
            var url = new URL(window.location.href);
            if (this.value) {
                url.searchParams.set('po_id', this.value);
            } else {
                url.searchParams.delete('po_id');
            }
            window.location.href = url.toString();
        });
    }
    if (stockPerPage) {
        stockPerPage.addEventListener('change', function () {
            stockPageSize = parseInt(this.value || '25', 10);
            stockCurrentPage = 1;
            renderStockTable();
        });
    }
    if (stockPrevPage) {
        stockPrevPage.addEventListener('click', function () {
            stockCurrentPage--;
            renderStockTable();
        });
    }
    if (stockNextPage) {
        stockNextPage.addEventListener('click', function () {
            stockCurrentPage++;
            renderStockTable();
        });
    }

    applyStockFilter();
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

