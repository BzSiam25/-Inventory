<?php if (empty($mine) && (empty($super) || empty($review))) exit;
$queueView = $mine ? 'mine' : 'review'; ?>
<div class="column-summary">
    <h2>Pending requests <span><?= $pendingCount ?></span></h2>
    <span id="columnSync" role="status">Updated <?= date('H:i:s') ?> · Refreshes every 10s</span>
</div>
<?php if (!$mine && asset_draft_columns_installed($pdo)): ?><a class="btn btn-sm btn-outline-primary mb-3" href="asset_draft_columns.php">Review draft requests</a><?php endif; ?>
<?php if ($reviewRequestId): ?><a class="btn btn-sm btn-outline-primary mb-3" href="?view=<?= $queueView ?>">All requests</a><?php endif; ?>
<?php if (!$requests): ?><p class="border rounded bg-white p-3"><?= $mine ? 'No matching requests.' : ($reviewRequestId ? 'This request is no longer pending.' : 'No pending asset column requests.') ?></p><?php endif; ?>
<?php foreach ($requests as $request): $device = json_decode($request['asset_snapshot'], true, 512, JSON_THROW_ON_ERROR); ?>
    <article class="column-card">
        <div class="column-heading">
            <h2><?= $request['operation'] === 'add' ? 'Add' : 'Delete' ?> column · <?= $h($request['label']) ?></h2>
            <?php if ($mine): ?>
                <strong class="badge <?= ['approved'=>'bg-success','rejected'=>'bg-danger','pending'=>'bg-warning text-dark'][$request['status']] ?>"><?= ucfirst($request['status']) ?></strong>
            <?php endif; ?>
            <span>#<?= (int)$request['id'] ?> · <?= $h($request['requested_at']) ?></span>
        </div>
        <div class="column-details">
            <div><strong>Company</strong><?= $h($companies[$device['company_code']] ?? $device['company_code']) ?></div>
            <div><strong>Product</strong><?= $h($device['category_name']) ?> · <?= $h($device['item_name']) ?> <?= $h($device['brand_model']) ?></div>
            <div><strong>Purbani Serial</strong> <?= $h($device['purbani_serial_number'] ?: '—') ?></div>
            <div><strong>Product Serial</strong> <?= $h($device['prd_serial_number'] ?: '—') ?></div>
            <div><strong>Requested by</strong><?= $h($request['requester_name']) ?></div>
            <div><strong>Data type</strong><?= $h($types[$request['field_type']]) ?></div>
            <?php if (!empty($request['position_after'])): $position = $request['position_after']; ?>
                <div><strong>Placement</strong><?= $h($position === '__last__' ? 'End of asset form' : 'After ' . (asset_draft_position_options($device['slug'])[$position] ?? $position)) ?></div>
            <?php endif; ?>
        </div>
        <div class="column-reason"><strong>Reason</strong> <?= $h($request['reason']) ?></div>
        <?php if ($mine): ?>
            <?php if ($request['status'] === 'rejected'): ?>
                <div class="column-reason text-danger"><strong>Rejection reason</strong><?= $h($device['rejection_reason'] ?? 'Not recorded') ?></div>
            <?php elseif ($request['status'] === 'approved'): ?>
                <?php $openUrl = $request['asset_id'] ? $assetUrl((int)$request['asset_id'])
                    : 'item.php?' . http_build_query(['action'=>'entry','company'=>$request['company_code'],'category'=>$device['slug'],'stock'=>$request['stock_in_id']]); ?>
                <a class="btn btn-primary ms-3 mb-3" href="<?= $h($openUrl) ?>">Open Asset</a>
            <?php endif; ?>
        <?php else: ?>
        <form method="post" class="d-flex flex-wrap gap-2">
            <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="request" value="<?= (int)$request['id'] ?>">
            <label class="w-100">Rejection reason
                <textarea class="form-control mt-1" rows="2" name="rejection_reason" maxlength="500" placeholder="Required to reject" required></textarea>
            </label>
            <button formnovalidate class="btn btn-primary btn-sm" name="decision" value="approved">Approve and apply</button>
            <button class="btn btn-outline-danger btn-sm" name="decision" value="rejected">Reject</button>
            <?php if ($request['asset_id']): ?><a class="btn btn-outline-secondary btn-sm" href="<?= $h($assetUrl((int)$request['asset_id'])) ?>">View asset</a>
            <?php elseif ($request['stock_in_id'] ?? null): ?><a class="btn btn-outline-secondary btn-sm" href="stock_in_details.php?id=<?= (int)$request['stock_in_id'] ?>">View Stock In unit</a><?php endif; ?>
        </form>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
<nav aria-label="Request pages" class="d-flex gap-2">
    <?php if ($page > 1): ?><a href="?view=<?= $queueView ?>&amp;page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
    <?php if ($hasNext): ?><a href="?view=<?= $queueView ?>&amp;page=<?= $page + 1 ?>">Next</a><?php endif; ?>
</nav>
