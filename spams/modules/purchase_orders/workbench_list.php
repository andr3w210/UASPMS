<?php
$statusLabels = [
    'all' => 'All purchase orders',
    'encoded' => 'Awaiting receiving',
    'partial' => 'Partially received',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
];
$currentStatus = (string) ($_GET['status'] ?? 'all');
if (!isset($statusLabels[$currentStatus])) {
    $currentStatus = 'all';
}
$encodedCount = count(array_filter($purchaseOrders, static fn(array $po): bool => ($po['status'] ?? 'encoded') === 'encoded'));
$partialCount = count(array_filter($purchaseOrders, static fn(array $po): bool => ($po['status'] ?? '') === 'partial'));
$completedCount = count(array_filter($purchaseOrders, static fn(array $po): bool => ($po['status'] ?? '') === 'completed'));
?>
<style>
.po-preview { --po-navy:#12345b; --po-blue:#1e5b91; background:#f3f6fa; display:grid; gap:1rem; margin:-1rem -1.25rem; min-height:calc(100vh - 6rem); min-width:0; padding:1.25rem; }
.po-preview > * { min-width:0; }
.po-preview-hero { align-items:center; background:linear-gradient(118deg,#102b50,#174a77 68%,#166d78); border-radius:1rem; color:#fff; display:flex; flex-wrap:wrap; gap:1rem; justify-content:space-between; padding:1.4rem 1.6rem; }
.po-preview-hero h1 { font-size:clamp(1.5rem,2.3vw,2rem); font-weight:750; letter-spacing:-.03em; margin:.15rem 0 .35rem; }
.po-preview-hero p { color:rgba(255,255,255,.8); margin:0; max-width:48rem; }
.po-preview-kicker { color:#a8e2e0; font-size:.75rem; font-weight:700; letter-spacing:.12em; text-transform:uppercase; }
.po-preview-stats { display:grid; gap:.8rem; grid-template-columns:repeat(4,minmax(0,1fr)); }
.po-preview-stat,.po-preview-panel { background:#fff; border:1px solid #dfe7ef; border-radius:.9rem; box-shadow:0 5px 20px rgba(20,44,72,.04); }
.po-preview-stat { padding:1rem 1.1rem; transition:border-color .15s ease,box-shadow .15s ease,transform .15s ease; }
.po-preview-stat:hover { border-color:#9ebbd5; box-shadow:0 8px 20px rgba(31,95,155,.1); transform:translateY(-1px); }
.po-preview-stat span { color:#62738a; display:block; font-size:.82rem; }
.po-preview-stat strong { color:#173552; display:block; font-size:1.45rem; margin-top:.15rem; }
.po-preview-panel { padding:1.1rem; }
.po-preview-filters { align-items:end; background:#f5f8fb; border:1px solid #e2eaf2; border-radius:.8rem; display:grid; gap:.7rem; grid-template-columns:1fr 1.1fr 1.1fr 1.1fr 1.5fr auto; padding:.8rem; }
.po-preview-filters > * { min-width:0; }
.po-preview-filters .form-control,.po-preview-filters .form-select:not(.select2-hidden-accessible),.po-preview-filters .select2-container { max-width:100%; min-width:0; width:100% !important; }
.po-preview-table th { color:#5a6d83; font-size:.76rem; letter-spacing:.04em; text-transform:uppercase; white-space:nowrap; }
.po-preview-table td { vertical-align:middle; }
.po-preview-progress { background:#e8edf3; border-radius:1rem; height:.42rem; min-width:5rem; overflow:hidden; }
.po-preview-progress span { background:#24816f; display:block; height:100%; }
@media(max-width:900px){.po-preview{margin-inline:-12px}.po-preview-filters{grid-template-columns:repeat(2,minmax(0,1fr))}.po-preview-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.po-preview{margin:-.75rem -10px;padding:.75rem}.po-preview-filters{grid-template-columns:minmax(0,1fr)}.po-preview-stats{gap:.55rem}.po-preview-stat{padding:.8rem}.po-preview-stat strong{font-size:1.2rem}}
</style>
<div class="po-preview" id="poWorkbenchMain">
    <section class="po-preview-hero">
        <div><div class="po-preview-kicker">Procurement workspace</div><h1>Purchase Orders</h1><p>Find an order, check its receiving progress, and continue to encoding or review from one place.</p></div>
        <a class="btn btn-light" href="<?php echo h(base_url('modules/purchase_orders/create.php')); ?>"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Encode Purchase Order</a>
    </section>
    <section class="po-preview-stats" aria-label="Purchase order summary">
        <a class="po-preview-stat text-decoration-none" href="<?php echo h(base_url('modules/purchase_orders/index.php?status=all')); ?>"><span>Total in this view</span><strong><?php echo count($purchaseOrders); ?></strong></a>
        <a class="po-preview-stat text-decoration-none" href="<?php echo h(base_url('modules/purchase_orders/index.php?status=encoded')); ?>"><span>Awaiting receiving</span><strong><?php echo $encodedCount; ?></strong></a>
        <a class="po-preview-stat text-decoration-none" href="<?php echo h(base_url('modules/purchase_orders/index.php?status=partial')); ?>"><span>Partially received</span><strong><?php echo $partialCount; ?></strong></a>
        <a class="po-preview-stat text-decoration-none" href="<?php echo h(base_url('modules/purchase_orders/index.php?status=completed')); ?>"><span>Completed</span><strong><?php echo $completedCount; ?></strong></a>
    </section>
    <section class="po-preview-panel" aria-labelledby="poPreviewQueueTitle">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3"><div><h2 class="h5 mb-1" id="poPreviewQueueTitle">Purchase order queue</h2><p class="text-muted small mb-0">Filter the queue, then open a PO to see its items and next actions.</p></div><a class="btn btn-outline-success btn-sm" href="<?php echo h(base_url('modules/purchase_orders/index.php?' . http_build_query(array_merge($_GET, ['export' => 'csv'])))); ?>">Export CSV</a></div>
        <form method="get" action="<?php echo h(base_url('modules/purchase_orders/index.php')); ?>" class="po-preview-filters mb-3">
            <div><label class="form-label small" for="poPreviewStatus">Status</label><select class="form-select" id="poPreviewStatus" name="status"><?php foreach ($statusLabels as $value => $label): ?><option value="<?php echo h($value); ?>" <?php echo $currentStatus === $value ? 'selected' : ''; ?>><?php echo h($label); ?></option><?php endforeach; ?></select></div>
            <div><label class="form-label small" for="poPreviewSupplier">Supplier</label><select class="form-select" id="poPreviewSupplier" name="supplier_id"><option value="">All suppliers</option><?php foreach ($suppliers as $supplier): ?><option value="<?php echo (int) $supplier['id']; ?>" <?php echo (string) ($_GET['supplier_id'] ?? '') === (string) $supplier['id'] ? 'selected' : ''; ?>><?php echo h($supplier['supplier_name']); ?></option><?php endforeach; ?></select></div>
            <div><label class="form-label small" for="poPreviewFrom">Date from</label><input class="form-control" id="poPreviewFrom" type="date" name="date_from" value="<?php echo h($_GET['date_from'] ?? ''); ?>"></div>
            <div><label class="form-label small" for="poPreviewTo">Date to</label><input class="form-control" id="poPreviewTo" type="date" name="date_to" value="<?php echo h($_GET['date_to'] ?? ''); ?>"></div>
            <div><label class="form-label small" for="poPreviewSearch">Search PO or supplier</label><input class="form-control" id="poPreviewSearch" name="q" value="<?php echo h($_GET['q'] ?? ''); ?>" placeholder="PO number, reference, supplier"></div>
            <div class="d-flex gap-2"><button class="btn btn-primary" type="submit">Apply</button><a class="btn btn-link" href="<?php echo h(base_url('modules/purchase_orders/index.php')); ?>">Reset</a></div>
        </form>
        <div class="table-responsive"><table id="poPreviewTable" class="table table-hover po-preview-table align-middle"><thead><tr><th>PO / system ref</th><th>Supplier / fund</th><th>Date</th><th>Receiving progress</th><th>Status</th><th class="text-end">Amount</th><th class="text-end">Actions</th></tr></thead><tbody>
            <?php if ($purchaseOrders): foreach ($purchaseOrders as $po): $qty = (float) ($po['total_qty'] ?? 0); $received = (float) ($po['total_received_qty'] ?? 0); $percent = $qty > 0 ? min(100, (int) round($received / $qty * 100)) : 0; ?>
                <tr><td><a class="fw-semibold" href="<?php echo h(base_url('modules/purchase_orders/view.php?id=' . (int) $po['id'])); ?>"><?php echo h($po['po_number']); ?></a><div class="small text-muted"><?php echo h($po['system_reference']); ?></div></td><td><strong><?php echo h($po['supplier_name']); ?></strong><div class="small text-muted"><?php echo h($po['fund_name']); ?></div></td><td><?php echo h(date('M d, Y', strtotime($po['po_date']))); ?></td><td><div class="d-flex align-items-center gap-2"><div class="po-preview-progress flex-grow-1"><span style="width:<?php echo $percent; ?>%"></span></div><span class="small text-muted"><?php echo $percent; ?>%</span></div><div class="small text-muted"><?php echo h(number_format($received, 2)); ?> / <?php echo h(number_format($qty, 2)); ?> units</div></td><td><?php echo po_status_badge((string) ($po['status'] ?? 'encoded')); ?><?php echo po_entry_status_badge((string) ($po['po_entry_status'] ?? ''), !empty($po['is_partial_entry'])); ?></td><td class="text-end text-nowrap">₱<?php echo h(number_format((float) ($po['display_total_amount'] ?? $po['total_amount'] ?? 0), 2)); ?></td><td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="<?php echo h(base_url('modules/purchase_orders/view.php?id=' . (int) $po['id'])); ?>">Review</a><?php if (in_array((string) ($po['status'] ?? 'encoded'), ['encoded', 'partial'], true)): ?><a class="btn btn-sm btn-success ms-1" href="<?php echo h(base_url('modules/receiving/index.php?po_id=' . (int) $po['id'])); ?>">Receive</a><?php endif; ?><?php if (($po['status'] ?? '') === 'encoded' || !empty($po['is_partial_entry'])): ?><a class="btn btn-sm btn-outline-secondary ms-1" href="<?php echo h(base_url('modules/purchase_orders/edit.php?id=' . (int) $po['id'])); ?>">Edit</a><?php endif; ?></td></tr>
            <?php endforeach; else: ?><tr><td colspan="7" class="text-center text-muted py-5">No purchase orders match these filters. Try clearing a filter or encode a new PO.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof initDataTable === 'function') {
        initDataTable('poPreviewTable', {pageLength: 25, order: [[2, 'desc']]});
    }
});
</script>
