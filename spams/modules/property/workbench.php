
<section class="page-section asset-registry-workbench">
    <div class="row g-4 mx-0">
        <div class="col-12">
            <div class="card">
                <div class="card-body p-4 asset-registry-workbench-body">
                    <header class="asset-registry-hero">
                        <div>
                            <div class="asset-registry-eyebrow">REGISTRY &amp; COUNTS</div>
                            <h1 class="mb-1">Asset Registry</h1>
                            <p>Search equipment and semi-expendable property from system transactions and beginning balances.</p>
                        </div>
                        <div class="asset-registry-hero-actions">
                            <a href="<?php echo h(base_url('modules/property/encode_legacy_asset.php')); ?>" class="btn btn-primary">
                                <i class="bi bi-plus-circle me-1"></i>Encode Legacy Asset
                            </a>
                            <a href="<?php echo h(build_registry_url(['export' => 'csv', 'page' => 1])); ?>" class="btn btn-outline-success">
                                <i class="bi bi-download me-1"></i>Export CSV
                            </a>
                        </div>
                    </header>

                    <div class="row g-3 mb-4 asset-registry-stat-grid">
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

                    <nav class="d-flex flex-wrap align-items-center gap-2 mb-3 asset-registry-shortcuts" aria-label="Quick registry filters">
                        <span class="small text-muted fw-semibold">Quick filters:</span>
                        <a href="<?php echo h(build_registry_url(['item_type' => 'equipment', 'source' => '', 'rpcppe' => '', 'page' => 1])); ?>" class="btn btn-sm <?php echo $itemType === 'equipment' ? 'btn-primary' : 'btn-outline-secondary'; ?>">Equipment</a>
                        <a href="<?php echo h(build_registry_url(['item_type' => 'semi_expendable', 'source' => '', 'rpcppe' => '', 'page' => 1])); ?>" class="btn btn-sm <?php echo $itemType === 'semi_expendable' ? 'btn-primary' : 'btn-outline-secondary'; ?>">Semi-Expendable</a>
                        <a href="<?php echo h(build_registry_url(['source' => 'system', 'item_type' => '', 'rpcppe' => '', 'page' => 1])); ?>" class="btn btn-sm <?php echo $sourceFilter === 'system' ? 'btn-primary' : 'btn-outline-secondary'; ?>">System Transactions</a>
                        <a href="<?php echo h(build_registry_url(['source' => 'legacy', 'item_type' => '', 'rpcppe' => '', 'page' => 1])); ?>" class="btn btn-sm <?php echo $sourceFilter === 'legacy' ? 'btn-primary' : 'btn-outline-secondary'; ?>">Beginning Balance</a>
                        <a href="<?php echo h(build_registry_url(['rpcppe' => 'candidate_only', 'item_type' => '', 'source' => '', 'page' => 1])); ?>" class="btn btn-sm <?php echo $rpcppeFilter === 'candidate_only' ? 'btn-primary' : 'btn-outline-secondary'; ?>">RPCPPE Candidates</a>
                    </nav>

                    <?php if ($registryAccessNotice !== ''): ?>
                        <div class="alert alert-info asset-registry-access-notice">
                            <?php echo h($registryAccessNotice); ?>
                        </div>
                    <?php endif; ?>

                    <form method="get" id="registryFiltersForm" class="asset-registry-filters border rounded-3 p-3 mb-3 bg-body-tertiary">
                        <input type="hidden" name="page" value="1" id="registryPageReset">
                        <div class="row g-3 align-items-end">
                            <div class="col-lg-7">
                                    <label class="form-label" for="registryQuickSearch">Search registry</label>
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

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 asset-registry-result-summary">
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
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 asset-registry-pagination-top">
                            <div class="small text-muted">
                                Page <?php echo number_format($page); ?> of <?php echo number_format(max($totalPages, $page)); ?>
                            </div>
                            <?php echo render_registry_pagination($page, max($totalPages, $page), $hasNextPage); ?>
                        </div>
                    <?php endif; ?>

                <form method="get" action="<?php echo h(base_url('modules/property/tags.php')); ?>" target="_blank" class="mb-0 asset-registry-bulk-qr" id="propertyRegistryBulkQrForm">
                    <input type="hidden" name="bulk" value="1">
                    <div class="asset-registry-bulk-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 p-3 border rounded">
                        <div><div class="fw-semibold">Print QR tags</div><div class="small text-muted">Select assets on this page to open a batch.</div></div>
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
                                    <td colspan="8" class="text-center text-muted py-4">No asset records found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    </div>
                </form>

                <?php if ($shouldShowPagination): ?>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3 asset-registry-pagination-bottom">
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
