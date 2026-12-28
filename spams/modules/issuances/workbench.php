<section class="row g-4 page-section mx-0 issuance-workbench">
    <div class="col-12">
        <div class="card">
            <div class="card-body p-4">
                <div class="issuance-workbench-hero mb-4">
                    <div>
                        <div class="issuance-workbench-eyebrow">SUPPLIES · RIS WORKFLOW</div>
                        <h1>Issue supplies</h1>
                        <p>Choose who receives the supplies, enter quantities from available stock, and review the RIS before posting.</p>
                    </div>
                    <div class="issuance-workbench-hero-badge" aria-hidden="true"><i class="bi bi-box-arrow-up-right"></i></div>
                </div>
                <?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?php echo h($error); ?></div><?php endforeach; ?></div><?php endif; ?>
                <?php if ($flash): ?><div class="alert alert-<?php echo $flash['type'] === 'success' ? 'success' : 'info'; ?>"><?php echo h($flash['message']); ?></div><?php endif; ?>

                <form method="post">
                    <input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="po_id" value="<?php echo (int) $selectedPoId; ?>">
                    <section class="workspace-form-section mb-4 issuance-recipient-panel" aria-labelledby="issuance-details-heading">
                        <div class="d-flex align-items-start gap-3 mb-3">
                            <span class="issuance-step-number" aria-hidden="true">1</span>
                            <div><h3 id="issuance-details-heading" class="h6 fw-bold mb-1">Who is receiving these supplies?</h3><p class="small text-muted mb-0">Set the date, office, and end user before selecting stock.</p></div>
                        </div>
                        <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">System Reference</label>
                            <input type="text" class="form-control" value="<?php echo h($form['system_reference']); ?>" readonly>
                        </div>
                        <div class="col-md-3">
                            <label for="issuance_date" class="form-label">Issuance Date</label>
                            <input type="date" class="form-control" id="issuance_date" name="issuance_date" value="<?php echo h($form['issuance_date']); ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label for="office_id" class="form-label">Office</label>
                            <select class="form-select" id="office_id" name="office_id" required data-placeholder="Select office">
                                <option value="">Select office</option>
                                <?php foreach ($offices as $office): ?>
                                    <option value="<?php echo (int) $office['id']; ?>" <?php echo $form['office_id'] === (string) $office['id'] ? 'selected' : ''; ?>>
                                        <?php echo h($office['office_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="employee_id" class="form-label">Employee / End User</label>
                            <select class="form-select" id="employee_id" name="employee_id" data-placeholder="Select employee">
                                <option value="">Select employee</option>
                                <?php foreach ($employees as $employee): ?>
                                    <option value="<?php echo (int) $employee['id']; ?>"
                                            data-office-id="<?php echo (int) ($employee['office_id'] ?? 0); ?>"
                                            data-is-unit-head="<?php echo (int) ($employee['is_unit_head'] ?? 0); ?>"
                                            <?php echo $form['employee_id'] === (string) $employee['id'] ? 'selected' : ''; ?>>
                                        <?php echo h(employee_display_name($employee) . ' - ' . $employee['employee_no'] . (!empty($employee['position_title']) ? ' (' . $employee['position_title'] . ')' : '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="purpose" class="form-label">Purpose</label>
                            <textarea class="form-control" id="purpose" name="purpose" rows="2"><?php echo h($form['purpose']); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label for="remarks" class="form-label">Remarks</label>
                            <textarea class="form-control" id="remarks" name="remarks" rows="2"><?php echo h($form['remarks']); ?></textarea>
                        </div>
                        </div>
                    </section>

                    <div class="issuance-stock-workspace">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <div>
                            <h3 class="h5 fw-bold mb-1"><span class="issuance-step-number me-2" aria-hidden="true">2</span>Choose supply stock</h3>
                            <div class="small text-muted">Issue directly from supply lots on hand, optionally narrowed to one PO.</div>
                        </div>
                    </div>

                    <?php if ($stockItems): ?>
                    <div class="workspace-summary-grid mb-3">
                        <div class="workspace-summary-card">
                            <div class="workspace-summary-label">Loaded Stock Lots</div>
                            <div class="workspace-summary-value"><?php echo h(number_format($stockLotCount)); ?></div>
                        </div>
                        <div class="workspace-summary-card">
                            <div class="workspace-summary-label">Total On Hand</div>
                            <div class="workspace-summary-value"><?php echo h(format_quantity($stockOnHandTotal)); ?></div>
                        </div>
                        <div class="workspace-summary-card">
                            <div class="workspace-summary-label">Estimated Stock Value</div>
                            <div class="workspace-summary-value"><?php echo h(number_format($stockValueTotal, 2)); ?></div>
                        </div>
                    </div>

                    <div class="row g-2 align-items-end mb-3 workspace-filter-panel">
                        <div class="col-md-3">
                            <label for="poFilter" class="form-label mb-0">Purchase Order</label>
                            <select id="poFilter" class="form-select form-select-sm">
                                <option value="">All POs</option>
                                <?php foreach ($purchaseOrders as $po): ?>
                                    <option value="<?php echo (int) $po['id']; ?>" <?php echo $selectedPoId === (int) $po['id'] ? 'selected' : ''; ?>>
                                        <?php echo h(($po['po_number'] ?: ('PO #' . (int) $po['id'])) . (!empty($po['po_date']) ? ' - ' . date('M d, Y', strtotime($po['po_date'])) : '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="stockSearch" class="form-label mb-0">Search Supply Stock</label>
                            <input type="search" id="stockSearch" class="form-control form-control-sm" placeholder="Search stock ref, description, class, account, PO...">
                        </div>
                        <div class="col-md-2">
                            <label for="stockPerPage" class="form-label mb-0">Rows</label>
                            <select id="stockPerPage" class="form-select form-select-sm">
                                <option value="15">15</option>
                                <option value="25" selected>25</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                            </select>
                        </div>
                        <div class="col-md-3 text-md-end ms-auto">
                            <div id="stockPageInfo" class="small text-muted mb-1"></div>
                            <div class="btn-group btn-group-sm">
                                <button type="button" id="stockPrevPage" class="btn btn-outline-secondary">Prev</button>
                                <button type="button" id="stockNextPage" class="btn btn-outline-secondary">Next</button>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive mobile-table-frame mb-4">
                        <table class="table table-sm align-middle" data-no-table-search id="stockTable">
                            <colgroup>
                                <col class="issuance-stock-lot-column">
                                <col class="issuance-stock-description-column">
                                <col class="issuance-stock-balance-column">
                                <col class="issuance-stock-issue-column">
                                <col class="issuance-stock-remarks-column">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th scope="col">Stock Lot</th>
                                    <th scope="col">Account / Class / Description</th>
                                    <th scope="col" class="text-end">On Hand</th>
                                    <th scope="col">Issue Qty</th>
                                    <th scope="col">Line Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($stockItems): ?>
                                    <?php foreach ($groupedStockItems as $group): ?>
                                        <tr class="table-light" data-group-header="1">
                                            <td colspan="5">
                                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                    <div>
                                                        <span class="fw-semibold"><?php echo h($group['classification_name'] ?: 'No inventory class'); ?></span>
                                                        <span class="text-muted"> - <?php echo h($group['item_description']); ?></span>
                                                    </div>
                                                    <div class="small text-muted">
                                                        <?php echo h(format_quantity($group['total_on_hand'] ?? 0)); ?> on hand across <?php echo h((string) $group['lot_count']); ?> lot(s)
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php foreach ($group['lots'] as $stockItem): ?>
                                        <?php
                                        $uomLabel = trim((string) ($stockItem['uom_name'] ?? ''));
                                        if ($uomLabel === '' && !empty($stockItem['abbreviation'])) {
                                            $uomLabel = $stockItem['abbreviation'];
                                        } elseif (!empty($stockItem['abbreviation'])) {
                                            $uomLabel .= ' (' . $stockItem['abbreviation'] . ')';
                                        }
                                        ?>
                                        <tr data-po-id="<?php echo (int) ($stockItem['purchase_order_id'] ?? 0); ?>">
                                            <td>
                                                <div class="fw-semibold"><?php echo h($stockItem['system_reference']); ?></div>
                                                <div class="small text-muted"><?php echo h($stockItem['receiving_reference'] ?? ''); ?><?php echo !empty($stockItem['po_number']) ? ' | PO ' . h($stockItem['po_number']) : ''; ?></div>
                                                <div class="small text-muted">Received <?php echo h(format_quantity($stockItem['quantity_received'])); ?> · Issued <?php echo h(format_quantity($stockItem['quantity_issued'])); ?></div>
                                            </td>
                                            <td>
                                                <div class="fw-semibold"><?php echo h($stockItem['classification_name'] ?: 'No inventory class'); ?></div>
                                                <div><?php echo h($stockItem['item_description']); ?></div>
                                                <div class="small text-muted">
                                                    <?php echo h($stockItem['account_code'] ?: ''); ?><?php echo $stockItem['account_name'] ? ' - ' . h($stockItem['account_name']) : ''; ?>
                                                    <?php echo $uomLabel ? ' | ' . h($uomLabel) : ''; ?>
                                                </div>
                                            </td>
                                            <td class="text-end fw-semibold"><?php echo h(format_quantity($stockItem['quantity_on_hand'])); ?></td>
                                            <td>
                                                <input type="number" class="form-control form-control-sm issuance-quantity-input" step="1" min="0" max="<?php echo h((string) floor((float) $stockItem['quantity_on_hand'])); ?>" data-unit-cost="<?php echo h((string) $stockItem['unit_cost']); ?>" aria-label="Quantity to issue for <?php echo h($stockItem['system_reference']); ?>" name="items[<?php echo (int) $stockItem['id']; ?>][issue_quantity]" value="0">
                                            </td>
                                            <td>
                                                <input type="text" class="form-control form-control-sm" aria-label="Remarks for <?php echo h($stockItem['system_reference']); ?>" name="items[<?php echo (int) $stockItem['id']; ?>][remarks]" value="">
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="5" class="text-center text-muted py-4">No supply lots match your search.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="issuance-empty-stock" role="status">
                        <span class="issuance-empty-stock-icon" aria-hidden="true"><i class="bi bi-box-seam"></i></span>
                        <div>
                            <h4>No supply stock available</h4>
                            <p>Receive and accept supply items before issuing them. Available lots will appear here.</p>
                            <a class="btn btn-sm btn-outline-primary" href="<?php echo h(base_url('modules/receiving/index.php')); ?>"><i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Go to Receiving</a>
                        </div>
                    </div>
                    <?php endif; ?>
                    </div>

                    <?php if ($stockItems): ?>
                    <div class="issuance-post-bar d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div>
                            <div class="small text-muted">Selected supply lots</div>
                            <div class="fw-bold"><span id="issuanceSelectedCount">0</span> lot(s) <span class="text-muted mx-1">·</span> Estimated value ₱<span id="issuanceSelectedValue">0.00</span></div>
                            <div class="small text-muted">Stock balances are updated when the issuance is posted.</div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-lg" <?php echo $stockItems ? '' : 'disabled'; ?>><i class="bi bi-send-check me-1" aria-hidden="true"></i> Post issuance &amp; prepare RIS</button>
                    </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div><div class="small fw-semibold text-primary text-uppercase mb-1">RIS history</div><h2 class="h4 fw-bold mb-0">Posted issuances</h2></div>
                    <span class="badge text-bg-light"><?php echo count($issuances); ?> record(s)</span>
                </div>
                <div class="table-responsive mobile-table-frame">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th scope="col" data-sort="ref">Reference <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                <th scope="col" data-sort="date">Date <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                <th scope="col" data-sort="office">Office <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                <th scope="col" data-sort="employee">Employee <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                <th scope="col" data-sort="status">Status <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                <th scope="col" class="text-end" data-sort="amount">Amount <i class="bi bi-arrow-down-up text-muted small"></i></th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($issuances): ?>
                                <?php foreach ($issuances as $issuance): ?>
                                    <tr>
                                        <td class="fw-semibold"><?php echo h($issuance['system_reference']); ?></td>
                                        <td><?php echo h(date('M d, Y', strtotime($issuance['issuance_date']))); ?></td>
                                        <td><?php echo h($issuance['office_name']); ?></td>
                                        <td><?php echo $issuance['employee_no'] ? h(employee_display_name($issuance)) . ' - ' . h($issuance['employee_no']) : '<span class="text-muted">Not specified</span>'; ?></td>
                                        <td><span class="badge text-bg-light text-uppercase"><?php echo h($issuance['status']); ?></span></td>
                                        <td class="text-end"><?php echo h(number_format((float) $issuance['total_amount'], 2)); ?></td>
                                        <td>
                                            <a href="<?php echo base_url('modules/issuances/ris.php?id=' . (int)$issuance['id']); ?>" class="btn btn-sm btn-outline-primary" target="_blank">Print RIS</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="7" class="text-center text-muted py-4">No issuance records yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>
