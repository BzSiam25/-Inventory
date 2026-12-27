<?php if (empty($mine) && (empty($super) || empty($review))) exit;
if ($mine) {
    require __DIR__ . '/my_column_requests.php';
    return;
}
$queueView = 'review'; ?>
<div class="column-summary">
    <h2>Pending requests <span><?= $pendingCount ?></span></h2>
    <span id="columnSync" role="status">Updated <?= date('H:i:s') ?> · Refreshes every 10s</span>
</div>
<?php if (asset_draft_columns_installed($pdo)): ?><a class="btn btn-sm btn-outline-primary mb-3" href="asset_draft_columns.php">Review draft requests</a><?php endif; ?>
<?php if ($reviewRequestId): ?><a class="btn btn-sm btn-outline-primary mb-3" href="?view=<?= $queueView ?>">All requests</a><?php endif; ?>
<?php if (!$requests): ?><p class="border rounded bg-white p-3"><?= ($reviewRequestId ? 'This request is no longer pending.' : 'No pending asset column or category requests.') ?></p><?php endif; ?>
<?php foreach ($requests as $request): $device = json_decode($request['asset_snapshot'], true, 512, JSON_THROW_ON_ERROR); $categoryFieldRequest = ($device['scope'] ?? '') === 'category_field'; $categoryConfigRequest = ($device['scope'] ?? '') === 'category_config'; ?>
    <article class="column-card">
        <div class="column-heading">
            <i class="fas <?= $categoryConfigRequest ? 'fa-tags' : 'fa-columns' ?> operation-icon" aria-hidden="true"></i>
            <h2><?= $categoryConfigRequest ? ucfirst($request['operation']) . ' category' : ($categoryFieldRequest ? 'Remove Add Asset field' : ($request['operation'] === 'add' ? 'Add' : 'Delete') . ' column') ?> · <?= $h($request['label']) ?></h2>

            <span>#<?= (int)$request['id'] ?> · <?= $h($request['requested_at']) ?></span>
        </div>
        <div class="column-details">
            <?php if ($categoryConfigRequest): ?><div><strong>Requested company</strong><?= $h($companies[$device['requested_company'] ?? ''] ?? ($device['requested_company'] ?? '—')) ?></div>
            <div><strong>Category name</strong><?= $h($device['name'] ?? $request['label']) ?></div>
            <div><strong>Slug / code</strong><?= $h($device['slug'] ?? '—') ?> · <?= $h($device['short_name'] ?: '—') ?></div>
            <div><strong>Status</strong><?= $h(ucfirst($device['status'] ?? 'active')) ?></div>
            <?php else: ?><div><strong>Company</strong><?= $h($companies[$device['company_code']] ?? $device['company_code']) ?></div>
            <div><strong>Product</strong><?= $categoryFieldRequest ? $h($device['category_name'] ?? $device['requested_category'] ?? 'Product category') . ' · All products in category' : $h($device['category_name'] ?? '') . ' · ' . $h($device['item_name'] ?? '') . ' ' . $h($device['brand_model'] ?? '') ?></div>
            <?php if (!$categoryFieldRequest): ?><div><strong>Purbani Serial</strong> <?= $h($device['purbani_serial_number'] ?: '—') ?></div>
            <div><strong>Product Serial</strong> <?= $h($device['prd_serial_number'] ?: '—') ?></div><?php endif; ?>
            <div><strong>Requested by</strong><?= $h($request['requester_name']) ?></div>
            <div><strong>Data type</strong><?= $categoryFieldRequest ? 'Product field' : $h($types[$request['field_type']] ?? 'Text') ?></div>
            <?php endif; ?>
            <?php if ($categoryConfigRequest): ?><div><strong>Requested by</strong><?= $h($request['requester_name']) ?></div><?php endif; ?>
            <?php if (!empty($request['position_after'])): $position = $request['position_after']; ?>
                <div><strong>Placement</strong><?= $h($position === '__last__' ? 'End of asset form' : 'After ' . (asset_draft_position_options($device['slug'])[$position] ?? $position)) ?></div>
            <?php endif; ?>
        </div>
        <div class="column-reason"><strong>Reason</strong> <?= $h($request['reason']) ?></div>

        <form method="post" class="d-flex flex-wrap gap-2">
            <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="request" value="<?= (int)$request['id'] ?>">
            <label class="w-100">Rejection reason
                <textarea class="form-control mt-1" rows="2" name="rejection_reason" maxlength="500" placeholder="Required to reject" required></textarea>
            </label>
            <button formnovalidate class="btn btn-primary btn-sm" name="decision" value="approved"><i class="fas fa-check me-1" aria-hidden="true"></i> Approve and apply</button>
            <button class="btn btn-outline-danger btn-sm" name="decision" value="rejected">Reject</button>
            <?php if ($request['asset_id']): ?><a class="btn btn-outline-secondary btn-sm" href="<?= $h($assetUrl((int)$request['asset_id'])) ?>">View asset</a>
            <?php elseif ($request['stock_in_id'] ?? null): ?><a class="btn btn-outline-secondary btn-sm" href="stock_in_details.php?id=<?= (int)$request['stock_in_id'] ?>">View Stock In unit</a><?php endif; ?>
        </form>
    </article>
<?php endforeach; ?>
<nav aria-label="Request pages" class="d-flex gap-2">
    <?php if ($page > 1): ?><a href="?view=<?= $queueView ?>&amp;page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
    <?php if ($hasNext): ?><a href="?view=<?= $queueView ?>&amp;page=<?= $page + 1 ?>">Next</a><?php endif; ?>
</nav>
