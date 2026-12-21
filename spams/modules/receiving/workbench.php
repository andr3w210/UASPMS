<?php
$page_title = 'Receiving Desk';
$workbenchUrl = base_url('modules/receiving/index.php');
$typeLabel = static fn(string $type): string => receiving_type_label($type);
$partialPurchaseOrderCount = (int) ($receivingQueuePartialCount ?? count(array_filter($purchaseOrders, static fn(array $po): bool => ($po['status'] ?? '') === 'partial')));
?>
<style>
.receiving-workbench-shell { --desk-navy: #12345b; --desk-blue: #1f5f9b; --desk-teal: #167d83; background: #f3f6fa; display: grid; gap: 1.15rem; margin: -1rem -1.25rem; min-height: calc(100vh - 6rem); padding: 1.25rem; }
.receiving-workbench-hero { align-items: center; background: radial-gradient(circle at 90% 10%, rgba(77, 169, 193, .35), transparent 25%), linear-gradient(118deg, #102b50 0%, #174a77 65%, #166d78 130%); border: 0; border-radius: 1.15rem; box-shadow: 0 16px 35px rgba(16, 43, 80, .16); color: #fff; display: flex; flex-wrap: wrap; gap: 1.25rem; justify-content: space-between; min-height: 150px; overflow: hidden; padding: 1.5rem 1.75rem; position: relative; }
.receiving-workbench-hero::after { border: 1px solid rgba(255,255,255,.14); border-radius: 50%; content: ""; height: 230px; position: absolute; right: 14%; top: -150px; width: 230px; }
.receiving-workbench-hero h1 { font-size: clamp(1.6rem, 2.3vw, 2.2rem); font-weight: 750; letter-spacing: -.035em; margin: .1rem 0 .35rem; }
.receiving-workbench-hero p { color: rgba(255,255,255,.78); margin: 0; max-width: 42rem; }
.receiving-workbench-hero .desk-eyebrow { color: #a8e2e0; letter-spacing: .12em; }
.receiving-workbench-hero .btn { position: relative; z-index: 1; }
.receiving-workbench-flow { align-items: center; background: #fff; border: 1px solid #dce5ef; border-radius: .9rem; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); padding: .4rem; }
.receiving-workbench-flow-step { align-items: center; color: #718198; display: flex; gap: .65rem; min-height: 52px; padding: .5rem .85rem; position: relative; }
.receiving-workbench-flow-step + .receiving-workbench-flow-step::before { background: #e3eaf2; content: ""; height: 1px; left: -.4rem; position: absolute; top: 50%; width: .8rem; }
.receiving-workbench-flow-step strong { color: inherit; font-size: .88rem; }
.receiving-workbench-flow-step small { color: #8491a3; display: block; font-size: .72rem; }
.receiving-workbench-flow-step[aria-current="step"] { background: #eaf3fb; border-radius: .7rem; color: var(--desk-blue); }
.receiving-workbench-flow-number { align-items: center; background: #e8edf3; border-radius: 50%; color: #5e6d80; display: inline-flex; flex: 0 0 30px; font-size: .8rem; font-weight: 700; height: 30px; justify-content: center; }
.receiving-workbench-flow-step[aria-current="step"] .receiving-workbench-flow-number { background: var(--desk-blue); color: #fff; }
.receiving-workbench-grid { display: grid; gap: 1rem; grid-template-columns: minmax(250px, 330px) minmax(0, 1fr); }
.receiving-workbench-card { background: #fff; border: 1px solid #e0e7ef; border-radius: 1rem; box-shadow: 0 5px 20px rgba(20, 44, 72, .045); min-width: 0; padding: 1.15rem; }
.receiving-workbench-po-list { display: grid; gap: .8rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.receiving-workbench-queue-filters { align-items: end; background: #f5f8fb; border: 1px solid #e2eaf2; border-radius: .85rem; display: grid; gap: .75rem; grid-template-columns: minmax(230px, 1fr) minmax(190px, 260px) auto; padding: .85rem; }
.receiving-workbench-queue-filters .form-label { color: #52647a; margin-bottom: .35rem; }
.receiving-workbench-pagination { align-items: center; border-top: 1px solid #e5ebf1; display: flex; flex-wrap: wrap; gap: .8rem; justify-content: space-between; padding-top: .9rem; }
.receiving-workbench-po { background: #fff; border: 1px solid #dce5ef; border-left: 4px solid #b6c7d9; border-radius: .85rem; color: inherit; display: block; min-height: 142px; padding: .95rem 1rem; text-decoration: none; transition: background-color .15s ease, border-color .15s ease, box-shadow .15s ease, transform .15s ease; }
.receiving-workbench-po:hover, .receiving-workbench-po:focus-visible { background: #f9fcff; border-color: #83a9c9; border-left-color: var(--desk-blue); box-shadow: 0 8px 22px rgba(31, 95, 155, .1); color: inherit; outline: 0; transform: translateY(-1px); }
.receiving-workbench-po .po-number { color: var(--desk-navy); font-size: 1.02rem; font-weight: 750; letter-spacing: .01em; }
.receiving-workbench-po .po-supplier { font-size: .96rem; font-weight: 600; margin-top: .45rem; }
.receiving-workbench-po .po-meta { color: #728197; font-size: .78rem; margin-top: .2rem; }
.receiving-workbench-po .progress { background: #e7edf3; }
.receiving-workbench-po .progress-bar { background: var(--desk-teal); }
.receiving-workbench-dashboard-stats { display: grid; gap: .8rem; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.receiving-workbench-dashboard-stat { align-items: center; background: #fff; border: 1px solid #e0e7ef; border-radius: .9rem; display: flex; gap: .8rem; padding: .85rem 1rem; }
.receiving-workbench-dashboard-icon { align-items: center; background: #eaf3fb; border-radius: .7rem; color: var(--desk-blue); display: inline-flex; flex: 0 0 40px; height: 40px; justify-content: center; }
.receiving-workbench-dashboard-stat small { color: #748298; display: block; font-size: .76rem; }
.receiving-workbench-dashboard-stat strong { color: var(--desk-navy); display: block; font-size: 1.25rem; font-variant-numeric: tabular-nums; line-height: 1.2; }
.receiving-workbench-stats { display: grid; gap: .65rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.receiving-workbench-stat { background: #f2f6fa; border: 1px solid #e2eaf2; border-radius: .7rem; padding: .7rem .8rem; }
.receiving-workbench-stat small { color: #718198; display: block; }
.receiving-workbench-stat strong { color: var(--desk-navy); font-size: 1.05rem; font-variant-numeric: tabular-nums; }
.receiving-workbench-lines { display: grid; gap: .8rem; grid-template-columns: minmax(205px, 270px) minmax(0, 1fr); }
.receiving-workbench-line-nav { align-content: start; display: grid; gap: .5rem; }
.receiving-workbench-line-button { background: #fff; border: 1px solid #dce5ef; border-radius: .8rem; color: #334155; min-height: 58px; padding: .75rem; text-align: left; transition: .15s ease; }
.receiving-workbench-line-button:hover { background: #f8fbfe; border-color: #9fb9d1; }
.receiving-workbench-line-button[aria-current="true"] { background: #eaf3fb; border-color: var(--desk-blue); box-shadow: inset 3px 0 var(--desk-blue); color: var(--desk-navy); }
.receiving-workbench-line-panel { background: #fff; border: 1px solid #dce5ef; border-radius: .95rem; padding: 1.1rem; }
.receiving-workbench-line-panel[hidden] { display: none !important; }
.receiving-workbench-line-title { border-bottom: 1px solid var(--bs-border-color); margin: 0 0 1rem; padding-bottom: .85rem; }
.receiving-workbench-line-title h3 { font-size: 1.05rem; margin: 0 0 .25rem; }
.receiving-workbench-qty-grid { display: grid; gap: .65rem; grid-template-columns: repeat(6, minmax(0, 1fr)); margin: 1rem 0; }
.receiving-workbench-qty { background: var(--bs-tertiary-bg); border-radius: .7rem; padding: .65rem .75rem; }
.receiving-workbench-qty small { color: var(--bs-secondary-color); display: block; }
.receiving-workbench-qty strong { font-variant-numeric: tabular-nums; }
.receiving-workbench-input-grid { display: grid; gap: .8rem; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.receiving-workbench-input-grid .form-label, .receiving-workbench-detail .form-label { font-size: .8rem; font-weight: 600; }
.receiving-workbench-details { background: var(--bs-tertiary-bg); border: 1px solid var(--bs-border-color); border-radius: .75rem; margin-top: 1rem; padding: .85rem; }
.receiving-workbench-detail { align-items: end; border-bottom: 1px solid var(--bs-border-color); display: grid; gap: .5rem; grid-template-columns: repeat(4, minmax(0, 1fr)) auto; padding: .7rem 0; }
.receiving-workbench-detail:last-child { border-bottom: 0; }
.receiving-workbench-review { background: rgba(255,255,255,.97); border: 1px solid #cfdce8; border-radius: 1rem; bottom: .75rem; box-shadow: 0 10px 32px rgba(16,43,80,.16); padding: 1rem 1.15rem; position: sticky; z-index: 10; }
.receiving-workbench-review-total { background: #edf5fb; border-radius: .8rem; min-width: 155px; padding: .75rem 1rem; }
.receiving-workbench-review-total small { color: #63768b; display: block; }
.receiving-workbench-review-total strong { color: var(--desk-navy); display: block; font-size: 1.3rem; font-variant-numeric: tabular-nums; }
.receiving-workbench-card[aria-labelledby="selectedPurchaseOrderHeading"] { background: linear-gradient(120deg, #fff 60%, #f0f7fb); border-left: 4px solid var(--desk-teal); }
.receiving-workbench-record-table { min-width: 850px; }
.receiving-workbench-record-table thead th { background: var(--bs-tertiary-bg); color: var(--bs-secondary-color); font-size: .74rem; white-space: nowrap; }
.receiving-workbench-record-table td { vertical-align: middle; }
@media (max-width: 991.98px) { .receiving-workbench-grid, .receiving-workbench-lines { grid-template-columns: 1fr; } .receiving-workbench-po-list { grid-template-columns: 1fr; } }
@media (max-width: 767.98px) { .receiving-workbench-shell { margin: -.5rem -.75rem; padding: .75rem; } .receiving-workbench-hero { border-radius: .9rem; min-height: 0; padding: 1.25rem; } .receiving-workbench-flow { gap: .25rem; grid-template-columns: 1fr; } .receiving-workbench-flow-step { min-height: 44px; } .receiving-workbench-flow-step + .receiving-workbench-flow-step::before { display: none; } .receiving-workbench-dashboard-stats { grid-template-columns: 1fr; } .receiving-workbench-queue-filters { grid-template-columns: 1fr; } .receiving-workbench-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } .receiving-workbench-qty-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .receiving-workbench-input-grid { grid-template-columns: 1fr; } .receiving-workbench-detail { grid-template-columns: 1fr; } .receiving-workbench-review { bottom: .4rem; padding: .8rem; } }
</style>
<section class="container-fluid receiving-workbench-shell py-3">
    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert" aria-live="assertive"><strong>Review these items before saving:</strong><ul class="mb-0 mt-2"><?php foreach ($errors as $error): ?><li><?php echo h($error); ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <?php if ($flash): ?><div class="alert alert-<?php echo $flash['type'] === 'success' ? 'success' : 'info'; ?>" role="status"><?php echo h($flash['message']); ?></div><?php endif; ?>

    <header class="receiving-workbench-hero">
        <div style="position:relative;z-index:1"><div class="desk-eyebrow text-uppercase small fw-bold">Supply chain / receiving</div><h1>Receiving Desk</h1><p>A dedicated workspace to match supplier deliveries to the PO, inspect each line, and route accepted items to their next step.</p></div>
        <div class="d-flex flex-wrap gap-2"><?php if ($selectedPurchaseOrder): ?><a class="btn btn-outline-light" href="<?php echo h($workbenchUrl); ?>">Choose another PO</a><?php endif; ?></div>
    </header>

    <nav class="receiving-workbench-flow" aria-label="Receiving steps">
        <div class="receiving-workbench-flow-step" aria-current="<?php echo $selectedPurchaseOrder ? 'false' : 'step'; ?>"><span class="receiving-workbench-flow-number">1</span><span><strong>Choose PO</strong><small>Find an open order</small></span></div>
        <div class="receiving-workbench-flow-step" aria-current="<?php echo $selectedPurchaseOrder ? 'step' : 'false'; ?>"><span class="receiving-workbench-flow-number">2</span><span><strong>Inspect delivery</strong><small>Enter quantities and condition</small></span></div>
        <div class="receiving-workbench-flow-step" aria-current="false"><span class="receiving-workbench-flow-number">3</span><span><strong>Review &amp; save</strong><small>Verify the receiving record</small></span></div>
    </nav>

    <?php if (!$selectedPurchaseOrderId): ?>
        <section class="receiving-workbench-dashboard-stats" aria-label="Receiving overview">
            <div class="receiving-workbench-dashboard-stat"><span class="receiving-workbench-dashboard-icon"><i class="bi bi-inboxes" aria-hidden="true"></i></span><span><small>POs waiting for delivery</small><strong><?php echo (int) $receivingQueueTotalCount; ?></strong></span></div>
            <div class="receiving-workbench-dashboard-stat"><span class="receiving-workbench-dashboard-icon"><i class="bi bi-arrow-repeat" aria-hidden="true"></i></span><span><small>Partially received</small><strong><?php echo $partialPurchaseOrderCount; ?></strong></span></div>
            <div class="receiving-workbench-dashboard-stat"><span class="receiving-workbench-dashboard-icon"><i class="bi bi-journal-check" aria-hidden="true"></i></span><span><small>Receipt records</small><strong><?php echo count($receivings); ?></strong></span></div>
        </section>
        <section class="receiving-workbench-card" aria-labelledby="receivingPoQueueHeading">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><div class="small text-uppercase fw-bold text-primary mb-1">01 / Open orders</div><h2 class="h4 mb-1" id="receivingPoQueueHeading">Choose a purchase order</h2><p class="text-muted mb-0">Open a PO to view its remaining lines and record today’s delivery.</p></div><span class="badge rounded-pill text-bg-light border px-3 py-2"><?php echo (int) $receivingQueueTotalCount; ?> open</span></div>
            <form method="get" action="<?php echo h($workbenchUrl); ?>" class="receiving-workbench-queue-filters mb-3" role="search">
                <div class="receiving-workbench-queue-search"><label for="receivingPoSearch" class="form-label small fw-semibold">Search open POs</label><div class="input-group"><span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span><input class="form-control" id="receivingPoSearch" name="po_q" type="search" value="<?php echo h($receivingQueueSearch); ?>" placeholder="PO number or supplier" aria-label="Search by PO number or supplier"></div></div>
                <div><label for="receivingPoStatus" class="form-label small fw-semibold">Delivery status</label><select class="form-select" id="receivingPoStatus" name="po_status"><option value="all" <?php echo $receivingQueueStatus === 'all' ? 'selected' : ''; ?>>All open POs</option><option value="new" <?php echo $receivingQueueStatus === 'new' ? 'selected' : ''; ?>>Not yet received</option><option value="partial" <?php echo $receivingQueueStatus === 'partial' ? 'selected' : ''; ?>>Partially received</option></select></div>
                <div class="d-flex gap-2"><button class="btn btn-primary" type="submit">Apply filters</button><a class="btn btn-outline-secondary" href="<?php echo h($workbenchUrl); ?>">Reset</a></div>
            </form>
            <?php if ($purchaseOrders): ?>
                <div class="receiving-workbench-po-list" id="receivingWorkbenchPoList">
                    <?php foreach ($purchaseOrders as $po): ?>
                        <a class="receiving-workbench-po" href="<?php echo h($workbenchUrl . '?po_id=' . (int) $po['id']); ?>" data-search="<?php echo h(mb_strtolower($po['po_number'] . ' ' . $po['supplier_name'])); ?>">
                            <div class="d-flex justify-content-between gap-2"><strong class="po-number"><?php echo h($po['po_number']); ?></strong><span class="badge <?php echo $po['status'] === 'partial' ? 'text-bg-warning' : 'text-bg-success'; ?>"><?php echo $po['status'] === 'partial' ? 'Partial delivery' : 'New'; ?></span></div>
                            <div class="po-supplier"><?php echo h($po['supplier_name']); ?></div><div class="po-meta"><?php echo h($po['fund_code'] . ' · ' . date('M d, Y', strtotime($po['po_date']))); ?></div>
                            <div class="d-flex align-items-center gap-2 mt-2"><div class="progress flex-grow-1" style="height: 6px"><div class="progress-bar" role="progressbar" style="width: <?php echo (int) ($po['pct'] ?? 0); ?>%" aria-valuenow="<?php echo (int) ($po['pct'] ?? 0); ?>" aria-valuemin="0" aria-valuemax="100"></div></div><small class="text-muted"><?php echo (int) ($po['pct'] ?? 0); ?>% received</small></div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php if ($receivingQueuePageCount > 1): ?>
                    <nav class="receiving-workbench-pagination mt-3" aria-label="Purchase order pages">
                        <span class="small text-muted">Showing <?php echo min(($receivingQueuePage - 1) * $receivingQueuePageSize + 1, $receivingQueueFilteredCount); ?>–<?php echo min($receivingQueuePage * $receivingQueuePageSize, $receivingQueueFilteredCount); ?> of <?php echo $receivingQueueFilteredCount; ?> matching POs</span>
                        <div class="d-flex gap-2"><a class="btn btn-sm btn-outline-secondary <?php echo $receivingQueuePage <= 1 ? 'disabled' : ''; ?>" <?php echo $receivingQueuePage <= 1 ? 'aria-disabled="true" tabindex="-1"' : ''; ?> href="<?php echo h($workbenchUrl . '?' . http_build_query(['po_q' => $receivingQueueSearch, 'po_status' => $receivingQueueStatus, 'po_page' => max(1, $receivingQueuePage - 1)])); ?>">Previous</a><span class="btn btn-sm btn-light disabled" aria-current="page">Page <?php echo $receivingQueuePage; ?> of <?php echo $receivingQueuePageCount; ?></span><a class="btn btn-sm btn-outline-secondary <?php echo $receivingQueuePage >= $receivingQueuePageCount ? 'disabled' : ''; ?>" <?php echo $receivingQueuePage >= $receivingQueuePageCount ? 'aria-disabled="true" tabindex="-1"' : ''; ?> href="<?php echo h($workbenchUrl . '?' . http_build_query(['po_q' => $receivingQueueSearch, 'po_status' => $receivingQueueStatus, 'po_page' => min($receivingQueuePageCount, $receivingQueuePage + 1)])); ?>">Next</a></div>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="text-center py-5"><i class="bi <?php echo $receivingQueueTotalCount > 0 ? 'bi-search' : 'bi-check2-circle'; ?> display-6 <?php echo $receivingQueueTotalCount > 0 ? 'text-primary' : 'text-success'; ?>" aria-hidden="true"></i><h3 class="h6 mt-2"><?php echo $receivingQueueTotalCount > 0 ? 'No POs match these filters' : 'No outstanding PO balances'; ?></h3><p class="text-muted mb-0"><?php echo $receivingQueueTotalCount > 0 ? 'Try another PO number, supplier, or delivery status.' : 'Every available purchase order is fully received.'; ?></p><?php if ($receivingQueueTotalCount > 0): ?><a class="btn btn-sm btn-outline-secondary mt-3" href="<?php echo h($workbenchUrl); ?>">Clear filters</a><?php endif; ?></div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="receiving-workbench-card" aria-labelledby="selectedPurchaseOrderHeading">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3"><div><div class="small text-uppercase fw-semibold text-muted">Receiving against</div><h2 class="h4 mb-1" id="selectedPurchaseOrderHeading"><?php echo h($selectedPurchaseOrder['po_number']); ?></h2><div class="fs-5"><?php echo h($selectedPurchaseOrder['supplier_name']); ?></div><div class="small text-muted mt-1"><?php echo h($selectedPurchaseOrder['fund_code']); ?> · <?php echo h($selectedPurchaseOrder['mode_name'] ?: 'Procurement mode not specified'); ?></div></div><div class="receiving-workbench-stat"><small>PO date</small><strong><?php echo h(date('M d, Y', strtotime($selectedPurchaseOrder['po_date']))); ?></strong></div></div>
            <div class="receiving-workbench-stats mt-3"><div class="receiving-workbench-stat"><small>Open lines</small><strong><?php echo count($receivingItems); ?></strong></div><div class="receiving-workbench-stat"><small>Place of delivery</small><strong class="fs-6"><?php echo h($selectedPurchaseOrder['place_of_delivery'] ?: 'Not specified'); ?></strong></div><div class="receiving-workbench-stat"><small>Supplier address</small><strong class="fs-6"><?php echo h($selectedPurchaseOrder['supplier_address'] ?: 'Not specified'); ?></strong></div></div>
        </section>

        <?php if (!$receivingItems): ?>
            <section class="receiving-workbench-card text-center py-5" role="status"><i class="bi bi-check2-circle display-6 text-success" aria-hidden="true"></i><h2 class="h5 mt-2">No remaining items to receive</h2><p class="text-muted mb-0">All PO lines have been fully accepted.</p></section>
        <?php else: ?>
            <form method="post" action="<?php echo h($workbenchUrl . '?po_id=' . $selectedPurchaseOrderId); ?>" id="receivingWorkbenchForm" data-submit-loading="1">
                <input type="hidden" name="action" value="save"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="purchase_order_id" value="<?php echo (int) $selectedPurchaseOrder['id']; ?>"><input type="hidden" name="confirm_physical_receipt_checked" id="confirm_physical_receipt_checked" value="<?php echo $form['confirm_physical_receipt'] === '1' ? '1' : '0'; ?>">
                <section class="receiving-workbench-card" aria-labelledby="deliveryHeaderHeading">
                    <div class="d-flex flex-wrap align-items-end gap-3 mb-3"><div class="me-auto"><h2 class="h5 mb-1" id="deliveryHeaderHeading">Delivery documents and inspection</h2><p class="small text-muted mb-0">Record the documents for this delivery. Partial receipts can be entered on separate dates.</p></div><div><label class="form-label" for="received_date">Received date <span class="text-danger">*</span></label><input class="form-control" type="date" id="received_date" name="received_date" value="<?php echo h($form['received_date']); ?>" required></div></div>
                    <div class="row g-3"><div class="col-sm-6 col-lg-3"><label class="form-label" for="systemReference">System reference</label><input class="form-control" id="systemReference" value="<?php echo h($form['system_reference']); ?>" readonly></div><div class="col-sm-6 col-lg-3"><label class="form-label" for="ris_no">RIS number</label><input class="form-control" id="ris_no" value="<?php echo h($form['ris_no']); ?>" readonly></div><div class="col-sm-6 col-lg-3"><label class="form-label" for="delivery_receipt_no">Delivery receipt no.</label><input class="form-control" id="delivery_receipt_no" name="delivery_receipt_no" value="<?php echo h($form['delivery_receipt_no']); ?>"></div><div class="col-sm-6 col-lg-3"><label class="form-label" for="invoice_no">Invoice no.</label><input class="form-control" id="invoice_no" name="invoice_no" value="<?php echo h($form['invoice_no']); ?>"></div><div class="col-md-4"><label class="form-label" for="inspected_by">Inspected by</label><input class="form-control" id="inspected_by" name="inspected_by" value="<?php echo h($form['inspected_by']); ?>" placeholder="Inspector / inspection committee"></div><div class="col-md-8"><label class="form-label" for="remarks">Receiving remarks</label><input class="form-control" id="remarks" name="remarks" value="<?php echo h($form['remarks']); ?>"></div></div>
                </section>

                <section class="receiving-workbench-card" aria-labelledby="deliveryLinesHeading">
                    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3"><div><h2 class="h5 mb-1" id="deliveryLinesHeading">Inspect PO lines</h2><p class="small text-muted mb-0">Enter any items delivered today. Ordered, previously accepted, and remaining balances stay visible for each line.</p></div><div class="receiving-workbench-stats"><div class="receiving-workbench-stat"><small>Lines entered</small><strong id="workbenchTouched">0 / <?php echo count($receivingItems); ?></strong></div><div class="receiving-workbench-stat"><small>Delivered / Accepted / Rejected lines</small><strong><span id="workbenchDelivered">0</span> / <span id="workbenchAccepted">0</span> / <span id="workbenchRejected">0</span></strong></div><div class="receiving-workbench-stat"><small>Missing tracked details</small><strong id="workbenchMissingDetails">0</strong></div><div class="receiving-workbench-stat"><small>Accepted value</small><strong id="workbenchAmount">0.00</strong></div></div></div>
                    <div class="receiving-workbench-lines">
                        <nav class="receiving-workbench-line-nav" aria-label="Purchase order lines" id="receivingWorkbenchLineNav">
                            <?php foreach ($receivingItems as $navIndex => $item): $lineId = (int) $item['id']; ?>
                                <button class="receiving-workbench-line-button" type="button" data-workbench-line="<?php echo $lineId; ?>" aria-current="<?php echo $navIndex === 0 ? 'true' : 'false'; ?>"><span class="d-flex justify-content-between gap-2"><strong>Line <?php echo (int) $item['line_no']; ?></strong><span class="badge text-bg-light"><?php echo h($typeLabel((string) $item['item_type'])); ?></span></span><span class="d-block mt-1"><?php echo h($item['catalog_item_name'] ?: ($item['classification_name'] ?: 'Unclassified item')); ?></span><small class="text-muted">Remaining <?php echo h(format_quantity($item['remaining_quantity'])); ?></small></button>
                            <?php endforeach; ?>
                        </nav>
                        <div class="receiving-workbench-line-editors">
                            <?php foreach ($receivingItems as $lineIndex => $item): ?>
                                <?php
                                $itemId = (int) $item['id'];
                                $lineNo = (int) $item['line_no'];
                                $tracked = receiving_tracks_identity((string) $item['item_type']);
                                $step = $tracked ? '1' : '0.01';
                                $condition = trim((string) $item['item_condition']);
                                $conditionOptions = ['Good Condition', 'Fair Condition', 'Damaged', 'Defective'];
                                if (!in_array($condition, $conditionOptions, true)) $condition = 'Good Condition';
                                $detailRows = $tracked ? ($item['detail_rows'] ?: [receiving_blank_detail()]) : [];
                                ?>
                                <article class="receiving-workbench-line-panel" data-workbench-panel="<?php echo $itemId; ?>" data-unit-cost="<?php echo h(number_format((float) $item['unit_cost'], 2, '.', '')); ?>" <?php echo $lineIndex === 0 ? '' : 'hidden'; ?>>
                                    <input type="hidden" name="items[<?php echo $itemId; ?>][actual_item_description]" value="<?php echo h($item['actual_item_description'] ?? $item['item_description']); ?>">
                                    <input type="hidden" name="items[<?php echo $itemId; ?>][variance_type]" value="<?php echo h($item['variance_type'] ?? 'none'); ?>">
                                    <input type="hidden" name="items[<?php echo $itemId; ?>][variance_note]" value="<?php echo h($item['variance_note'] ?? ''); ?>">
                                    <input type="hidden" name="items[<?php echo $itemId; ?>][item_condition]" value="<?php echo h($condition); ?>">
                                    <input type="hidden" name="items[<?php echo $itemId; ?>][remarks]" value="<?php echo h($item['remarks']); ?>">
                                    <div class="receiving-workbench-line-title"><div class="d-flex align-items-start justify-content-between gap-2"><div><h3><?php echo h($item['catalog_item_name'] ?: ($item['classification_name'] ?: 'Unclassified item')); ?></h3><p class="mb-1"><?php echo h($item['item_description']); ?></p><small class="text-muted"><?php echo h(trim(($item['account_code'] ?: '') . ' ' . ($item['account_name'] ? '· ' . $item['account_name'] : ''))); ?><?php echo !empty($item['uom_name']) ? ' · ' . h($item['uom_name']) : ''; ?></small></div><span class="badge text-bg-primary-subtle text-primary"><?php echo h($typeLabel((string) $item['item_type'])); ?></span></div><button type="button" class="btn btn-sm btn-link px-0 mt-2 workbench-variance-toggle" aria-expanded="false">Add delivery description / variance</button><div class="workbench-variance-fields d-none mt-2"><label class="form-label">Actual delivered description/specs</label><textarea class="form-control form-control-sm" data-item-field="actual_item_description" data-item-id="<?php echo $itemId; ?>" rows="2"><?php echo h($item['actual_item_description'] ?? $item['item_description']); ?></textarea><div class="row g-2 mt-1"><div class="col-md-5"><label class="form-label">Variance</label><select class="form-select form-select-sm" data-item-field="variance_type" data-item-id="<?php echo $itemId; ?>"><?php foreach (['none' => 'No variance', 'higher_specs' => 'Higher / equivalent specs', 'substitution' => 'Substitution / review needed', 'defective' => 'Defective / rejected issue', 'short_delivery' => 'Short delivery', 'other' => 'Other variance'] as $value => $label): ?><option value="<?php echo h($value); ?>" <?php echo ($item['variance_type'] ?? 'none') === $value ? 'selected' : ''; ?>><?php echo h($label); ?></option><?php endforeach; ?></select></div><div class="col-md-7"><label class="form-label">Inspection / variance note</label><input class="form-control form-control-sm" data-item-field="variance_note" data-item-id="<?php echo $itemId; ?>" value="<?php echo h($item['variance_note'] ?? ''); ?>"></div></div><div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="items[<?php echo $itemId; ?>][accepted_no_additional_cost]" value="1" <?php echo !empty($item['accepted_no_additional_cost']) ? 'checked' : ''; ?>><label class="form-check-label small">Higher/equivalent specs accepted at no additional cost</label></div></div></div>
                                    <div class="receiving-workbench-qty-grid"><div class="receiving-workbench-qty"><small>Ordered</small><strong><?php echo h(format_quantity($item['quantity'])); ?></strong></div><div class="receiving-workbench-qty"><small>Previously accepted</small><strong><?php echo h(format_quantity($item['quantity_already_received'])); ?></strong></div><div class="receiving-workbench-qty"><small>Remaining</small><strong><?php echo h(format_quantity($item['remaining_quantity'])); ?></strong></div><div class="receiving-workbench-qty"><label class="form-label mb-1" for="delivered-<?php echo $itemId; ?>">Delivered</label><input class="form-control form-control-sm workbench-quantity" id="delivered-<?php echo $itemId; ?>" type="number" min="0" max="<?php echo h((string) (float) $item['remaining_quantity']); ?>" step="<?php echo $step; ?>" name="items[<?php echo $itemId; ?>][deliver_quantity]" value="<?php echo h((string) (float) $item['deliver_quantity']); ?>"></div><div class="receiving-workbench-qty"><label class="form-label mb-1" for="accepted-<?php echo $itemId; ?>">Accepted</label><input class="form-control form-control-sm workbench-quantity" id="accepted-<?php echo $itemId; ?>" type="number" min="0" max="<?php echo h((string) (float) $item['remaining_quantity']); ?>" step="<?php echo $step; ?>" name="items[<?php echo $itemId; ?>][accept_quantity]" value="<?php echo h((string) (float) $item['accept_quantity']); ?>"></div><div class="receiving-workbench-qty"><label class="form-label mb-1" for="rejected-<?php echo $itemId; ?>">Rejected</label><input class="form-control form-control-sm workbench-quantity" id="rejected-<?php echo $itemId; ?>" type="number" min="0" max="<?php echo h((string) (float) $item['remaining_quantity']); ?>" step="<?php echo $step; ?>" name="items[<?php echo $itemId; ?>][reject_quantity]" value="<?php echo h((string) (float) $item['reject_quantity']); ?>"></div></div>
                                    <div class="receiving-workbench-input-grid"><div><label class="form-label" for="condition-<?php echo $itemId; ?>">Condition</label><select class="form-select form-select-sm" id="condition-<?php echo $itemId; ?>" data-item-field="item_condition" data-item-id="<?php echo $itemId; ?>"><?php foreach ($conditionOptions as $option): ?><option value="<?php echo h($option); ?>" <?php echo $condition === $option ? 'selected' : ''; ?>><?php echo h($option); ?></option><?php endforeach; ?></select></div><div><label class="form-label" for="remarks-<?php echo $itemId; ?>">Receiving remarks</label><input class="form-control form-control-sm" id="remarks-<?php echo $itemId; ?>" data-item-field="remarks" data-item-id="<?php echo $itemId; ?>" value="<?php echo h($item['remarks']); ?>"></div><div class="small text-muted align-self-center">Accepted + rejected must equal delivered.</div></div>
                                    <?php if ($tracked): ?>
                                        <details class="receiving-workbench-details" data-workbench-details="<?php echo $itemId; ?>"><summary class="fw-semibold">Unit identity details <span class="text-muted fw-normal">(one row per accepted unit)</span></summary><div class="workbench-detail-rows mt-2" data-detail-rows="<?php echo $itemId; ?>">
                                            <?php foreach ($detailRows as $detailIndex => $detail): ?>
                                                <div class="receiving-workbench-detail" data-detail-index="<?php echo $detailIndex; ?>">
                                                    <div><label class="form-label">Brand</label><select class="form-select form-select-sm" name="items[<?php echo $itemId; ?>][details][<?php echo $detailIndex; ?>][brand_id]" <?php echo !empty($detail['no_brand_model']) ? 'disabled' : ''; ?>><option value="">Select brand</option><?php foreach ($brands as $brand): ?><option value="<?php echo (int) $brand['id']; ?>" <?php echo $detail['brand_id'] === (string) $brand['id'] ? 'selected' : ''; ?>><?php echo h($brand['brand_name']); ?></option><?php endforeach; ?></select><input type="hidden" name="items[<?php echo $itemId; ?>][details][<?php echo $detailIndex; ?>][brand]" value="<?php echo h($detail['brand']); ?>"></div>
                                                    <div><label class="form-label">Model</label><select class="form-select form-select-sm" name="items[<?php echo $itemId; ?>][details][<?php echo $detailIndex; ?>][model_id]" <?php echo !empty($detail['no_brand_model']) ? 'disabled' : ''; ?>><option value="">Select model</option><?php foreach ($models as $model): ?><option value="<?php echo (int) $model['id']; ?>" data-brand-id="<?php echo (int) $model['brand_id']; ?>" <?php echo $detail['model_id'] === (string) $model['id'] ? 'selected' : ''; ?>><?php echo h($model['model_name']); ?></option><?php endforeach; ?></select><input type="hidden" name="items[<?php echo $itemId; ?>][details][<?php echo $detailIndex; ?>][model]" value="<?php echo h($detail['model']); ?>"></div>
                                                    <div><label class="form-label">Serial no.</label><input class="form-control form-control-sm" name="items[<?php echo $itemId; ?>][details][<?php echo $detailIndex; ?>][serial_no]" value="<?php echo h($detail['serial_no']); ?>"></div><div><label class="form-label">Unit remarks</label><input class="form-control form-control-sm" name="items[<?php echo $itemId; ?>][details][<?php echo $detailIndex; ?>][remarks]" value="<?php echo h($detail['remarks']); ?>"></div><div class="d-flex flex-column gap-2"><label class="form-check small"><input class="form-check-input" type="checkbox" name="items[<?php echo $itemId; ?>][details][<?php echo $detailIndex; ?>][no_brand_model]" value="1" <?php echo !empty($detail['no_brand_model']) ? 'checked' : ''; ?>> No brand/model</label><label class="form-check small"><input class="form-check-input" type="checkbox" name="items[<?php echo $itemId; ?>][details][<?php echo $detailIndex; ?>][no_serial_no]" value="1" <?php echo !empty($detail['no_serial_no']) ? 'checked' : ''; ?>> No serial no.</label><label class="form-check small"><input class="form-check-input" type="checkbox" name="items[<?php echo $itemId; ?>][details][<?php echo $detailIndex; ?>][no_remarks]" value="1" <?php echo !empty($detail['no_remarks']) ? 'checked' : ''; ?>> No remarks</label></div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div><div class="small text-muted mt-2" data-detail-status="<?php echo $itemId; ?>"></div><div class="small text-muted mt-1">Brand is required per accepted unit unless “No brand/model” is checked. Serial number and remarks may be marked not applicable.</div></details>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>

                <section class="receiving-workbench-review" aria-labelledby="receivingWorkbenchReviewHeading"><div class="d-flex flex-wrap align-items-center justify-content-between gap-3"><div class="me-auto"><div class="small text-uppercase fw-bold text-primary mb-1">03 / Final check</div><h2 class="h5 mb-1" id="receivingWorkbenchReviewHeading">Ready to save this delivery?</h2><p class="small text-muted mb-2">Accepted units update stock or property records. Rejected units remain documented in this receipt.</p><div class="form-check"><input class="form-check-input" type="checkbox" id="confirm_physical_receipt" name="confirm_physical_receipt" value="1" <?php echo $form['confirm_physical_receipt'] === '1' ? 'checked' : ''; ?>><label class="form-check-label" for="confirm_physical_receipt">I confirm accepted equipment and high-value semi-expendables were physically verified.</label></div><div class="form-text">Required only when qualifying property units are accepted.</div></div><div class="receiving-workbench-review-total"><small>Accepted value</small><strong id="workbenchReviewAmount">0.00</strong><div class="small text-muted"><span id="workbenchReviewLines">0 lines</span> entered</div></div><div class="d-flex flex-column align-items-stretch gap-2"><a class="btn btn-link" href="<?php echo h($workbenchUrl); ?>">Cancel</a><button class="btn btn-primary btn-lg" type="submit"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Save receiving</button></div></div></section>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <section class="receiving-workbench-card" aria-labelledby="receivingHistoryHeading"><div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><h2 class="h5 mb-1" id="receivingHistoryHeading">Saved receiving records</h2><p class="small text-muted mb-0">Review delivery history, open receipt details, and access gated documents.</p></div><a class="btn btn-outline-success btn-sm" href="<?php echo h(base_url('modules/receiving/index.php?' . http_build_query(array_merge($_GET, ['export' => 'csv'])))); ?>">Export CSV</a></div>
        <form method="get" action="<?php echo h($workbenchUrl); ?>" class="row g-2 align-items-end mb-3"><div class="col-md-5"><label class="form-label small" for="receivingHistorySearch">PO, supplier, or reference</label><input class="form-control" id="receivingHistorySearch" name="q" value="<?php echo h($filterPoNumber); ?>"></div><div class="col-md-3"><label class="form-label small" for="receivingHistoryStatus">Status</label><select class="form-select" id="receivingHistoryStatus" name="filter_status"><option value="">All statuses</option><?php foreach (['partial' => 'Partial', 'completed' => 'Completed', 'rejected' => 'With rejected items', 'cancelled' => 'Cancelled'] as $value => $label): ?><option value="<?php echo h($value); ?>" <?php echo $filterStatus === $value ? 'selected' : ''; ?>><?php echo h($label); ?></option><?php endforeach; ?></select></div><div class="col-auto"><button class="btn btn-outline-secondary" type="submit">Filter records</button></div><div class="col-auto"><a class="btn btn-link" href="<?php echo h($workbenchUrl); ?>">Clear</a></div></form>
        <div class="table-responsive"><table class="table table-hover align-middle receiving-workbench-record-table"><thead><tr><th>Reference</th><th>Received</th><th>PO / Supplier</th><th>DR No.</th><th>Status</th><th class="text-end">Amount</th><th class="text-end">Actions</th></tr></thead><tbody><?php if ($receivings): foreach ($receivings as $receiving): ?><tr><td><strong><?php echo h($receiving['system_reference']); ?></strong><div class="small text-muted"><?php echo h($receiving['ris_no']); ?></div></td><td><?php echo h(date('M d, Y', strtotime($receiving['received_date']))); ?></td><td><strong><?php echo h($receiving['po_number']); ?></strong><div class="small text-muted"><?php echo h($receiving['supplier_name']); ?></div></td><td><?php echo h($receiving['delivery_receipt_no'] ?: '—'); ?></td><td><?php echo receiving_status_badge((string) $receiving['status']); ?></td><td class="text-end"><?php echo h(number_format((float) $receiving['total_received_amount'], 2)); ?></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?php echo h(base_url('modules/receiving/view.php?id=' . (int) $receiving['id'])); ?>">View receipt</a><?php if (in_array($receiving['status'], ['completed', 'partial'], true)): ?><div class="dropdown d-inline-block ms-1"><button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Actions</button><ul class="dropdown-menu dropdown-menu-end"><li><a class="dropdown-item" target="_blank" href="<?php echo h(base_url('modules/receivings/iar.php?id=' . (int) $receiving['id'])); ?>">Print IAR</a></li><?php if (!empty($receiving['has_ris_items'])): ?><li><a class="dropdown-item" target="_blank" href="<?php echo h(base_url('modules/receivings/ris.php?receiving_id=' . (int) $receiving['id'])); ?>">Prepare stock RIS</a></li><?php endif; ?><?php if (!empty($receiving['has_distribution_items'])): ?><li><a class="dropdown-item" href="<?php echo h(base_url('modules/distributions/create.php?receiving_id=' . (int) $receiving['id'])); ?>">Distribute accepted property</a></li><?php endif; ?><?php if ($receivingCorrectionSchemaReady): ?><li><a class="dropdown-item" href="<?php echo h(base_url('modules/receivings/correct_receiving.php?id=' . (int) $receiving['id'])); ?>">Correct receipt</a></li><?php endif; ?><?php if (receiving_can_cancel()): ?><li><hr class="dropdown-divider"></li><?php if ($receivingCorrectionSchemaReady): ?><li><form method="post" action="<?php echo h($workbenchUrl); ?>" onsubmit="return confirm('Cancel this receiving record?');"><input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="cancel_receiving"><input type="hidden" name="receiving_id" value="<?php echo (int) $receiving['id']; ?>"><input type="hidden" name="cancel_reason" value="Admin cancelled receiving from receiving list"><button type="submit" class="dropdown-item text-danger">Cancel receiving</button></form></li><?php else: ?><li><span class="dropdown-item-text small text-muted">Cancellation requires migration 128</span></li><?php endif; ?><?php endif; ?></ul></div><?php endif; ?></td></tr><?php endforeach; else: ?><tr><td colspan="7" class="py-4 text-center text-muted">No receiving records match these filters.</td></tr><?php endif; ?></tbody></table></div>
    </section>
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-workbench-line]').forEach(function (button) {
        button.addEventListener('click', function () {
            var lineId = button.getAttribute('data-workbench-line');
            document.querySelectorAll('[data-workbench-line]').forEach(function (item) { item.setAttribute('aria-current', item === button ? 'true' : 'false'); });
            document.querySelectorAll('[data-workbench-panel]').forEach(function (panel) { panel.hidden = panel.getAttribute('data-workbench-panel') !== lineId; });
        });
    });

    document.querySelectorAll('.workbench-variance-toggle').forEach(function (button) {
        button.addEventListener('click', function () {
            var panel = button.nextElementSibling;
            var open = panel.classList.toggle('d-none') === false;
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    document.querySelectorAll('[data-item-field]').forEach(function (field) {
        field.addEventListener('input', syncWorkbenchField);
        field.addEventListener('change', syncWorkbenchField);
    });
    function syncWorkbenchField(event) {
        var field = event.currentTarget;
        var itemId = field.getAttribute('data-item-id');
        var name = field.getAttribute('data-item-field');
        var target = document.querySelector('input[name="items[' + itemId + '][' + name + ']"],textarea[name="items[' + itemId + '][' + name + ']"]');
        if (target && field.type !== 'checkbox') target.value = field.value;
        if (field.type === 'checkbox') {
            var hidden = document.querySelector('input[name="items[' + itemId + '][' + name + ']"]');
            if (!field.checked) {
                if (hidden) hidden.remove();
            } else if (!hidden) {
                hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = 'items[' + itemId + '][' + name + ']'; document.querySelector('[data-workbench-panel="' + itemId + '"]').appendChild(hidden);
                hidden.value = '1';
            }
        }
    }

    function updateWorkbenchSummary() {
        var touched = 0;
        var deliveredLines = 0;
        var acceptedLines = 0;
        var rejectedLines = 0;
        var missingDetails = 0;
        var amount = 0;
        document.querySelectorAll('.receiving-workbench-line-panel').forEach(function (panel) {
            var delivered = parseFloat(panel.querySelector('[name$="[deliver_quantity]"]').value || 0) || 0;
            var accepted = parseFloat(panel.querySelector('[name$="[accept_quantity]"]').value || 0) || 0;
            var rejected = parseFloat(panel.querySelector('[name$="[reject_quantity]"]').value || 0) || 0;
            if (delivered > 0 || accepted > 0 || rejected > 0) touched++;
            if (delivered > 0) deliveredLines++;
            if (accepted > 0) acceptedLines++;
            if (rejected > 0) rejectedLines++;
            amount += accepted * (parseFloat(panel.getAttribute('data-unit-cost') || 0) || 0);
            var detailContainer = panel.querySelector('[data-detail-rows]');
            if (detailContainer && accepted > 0) {
                var expectedDetails = Math.max(0, Math.round(accepted));
                if (detailContainer.querySelectorAll('[data-detail-index]').length < expectedDetails) missingDetails++;
                detailContainer.querySelectorAll('[data-detail-index]').forEach(function (row) {
                    var noBrand = row.querySelector('input[name$="[no_brand_model]"]');
                    var brand = row.querySelector('select[name$="[brand_id]"]');
                    if (!(noBrand && noBrand.checked) && !(brand && brand.value)) missingDetails++;
                });
            }
            var lineButton = document.querySelector('[data-workbench-line="' + panel.getAttribute('data-workbench-panel') + '"]');
            if (lineButton) lineButton.classList.toggle('border-primary', delivered > 0);
        });
        var touchedLabel = document.getElementById('workbenchTouched');
        if (touchedLabel) touchedLabel.textContent = touched + ' / ' + document.querySelectorAll('.receiving-workbench-line-panel').length;
        var amountLabel = document.getElementById('workbenchAmount');
        if (amountLabel) amountLabel.textContent = amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        var reviewAmount = document.getElementById('workbenchReviewAmount');
        if (reviewAmount) reviewAmount.textContent = amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        var reviewLines = document.getElementById('workbenchReviewLines');
        if (reviewLines) reviewLines.textContent = touched + (touched === 1 ? ' line' : ' lines');
        [['workbenchDelivered', deliveredLines], ['workbenchAccepted', acceptedLines], ['workbenchRejected', rejectedLines], ['workbenchMissingDetails', missingDetails]].forEach(function (entry) {
            var label = document.getElementById(entry[0]);
            if (label) label.textContent = String(entry[1]);
        });
    }
    document.querySelectorAll('.workbench-quantity').forEach(function (input) {
        input.addEventListener('input', function () {
            var match = input.name.match(/^items\[(\d+)\]\[accept_quantity\]$/);
            if (match) resizeWorkbenchDetails(match[1], input.value);
            updateWorkbenchSummary();
        });
    });
    document.querySelectorAll('input[name$="[accept_quantity]"]').forEach(function (input) {
        var match = input.name.match(/^items\[(\d+)\]\[accept_quantity\]$/);
        if (match) resizeWorkbenchDetails(match[1], input.value);
    });
    function resizeWorkbenchDetails(itemId, acceptedValue) {
        var container = document.querySelector('[data-detail-rows="' + itemId + '"]');
        if (!container) return;
        var expected = Math.max(1, Math.round(parseFloat(acceptedValue || 0) || 0));
        var rows = Array.from(container.querySelectorAll('[data-detail-index]'));
        while (rows.length < expected) {
            var clone = rows.length ? rows[rows.length - 1].cloneNode(true) : null;
            if (!clone) break;
            clone.querySelectorAll('[name]').forEach(function (field) {
                field.name = field.name.replace(/\[details\]\[\d+\]/, '[details][' + rows.length + ']');
                if (field.name.endsWith('[serial_no]') || field.name.endsWith('[remarks]')) field.value = '';
                if (field.type === 'checkbox' && !field.name.endsWith('[no_brand_model]')) field.checked = false;
            });
            var noBrandModel = clone.querySelector('input[name$="[no_brand_model]"]');
            clone.querySelectorAll('select[name$="[brand_id]"],select[name$="[model_id]"]').forEach(function (select) {
                select.disabled = !!(noBrandModel && noBrandModel.checked);
            });
            clone.setAttribute('data-detail-index', String(rows.length));
            container.appendChild(clone);
            rows = Array.from(container.querySelectorAll('[data-detail-index]'));
        }
        while (rows.length > expected && rows.length > 0) {
            rows.pop().remove();
        }
        var status = document.querySelector('[data-detail-status="' + itemId + '"]');
        if (status) status.textContent = expected === 0 ? 'No detail rows needed yet' : container.querySelectorAll('[data-detail-index]').length + ' of ' + expected + ' unit detail row(s)';
    }
    updateWorkbenchSummary();

    var receivedDate = document.getElementById('received_date');
    var risNumber = document.getElementById('ris_no');
    if (receivedDate && risNumber) receivedDate.addEventListener('change', function () {
        if (!receivedDate.value) return;
        var parts = receivedDate.value.split('-');
        if (parts.length !== 3) return;
        var current = risNumber.value.split('-');
        var series = current.length === 4 && current[1] === parts[0] && current[2] === parts[1] ? current[3] : '0001';
        risNumber.value = 'RIS-' + parts[0] + '-' + parts[1] + '-' + series;
    });

    var form = document.getElementById('receivingWorkbenchForm');
    if (form) form.addEventListener('submit', function () {
        var confirmation = document.getElementById('confirm_physical_receipt');
        document.getElementById('confirm_physical_receipt_checked').value = confirmation && confirmation.checked ? '1' : '0';
    });
});
</script>
