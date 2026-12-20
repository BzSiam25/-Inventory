<?php if (empty($mine)) exit; ?>
<div class="column-summary personal-summary">
    <nav aria-label="Filter by status">
        <?php foreach ($statusCounts as $key => $total): ?>
            <a href="?view=mine&amp;status=<?= $key ?>" <?= !$reviewRequestId && $filter === $key ? 'aria-current="page"' : '' ?>>
                <?= $key === 'all' ? 'All requests' : ucfirst($key) ?> <b><?= (int)$total ?></b>
            </a>
        <?php endforeach; ?>
    </nav>
    <span id="columnSync" role="status">Updated <?= date('H:i:s') ?> · Refreshes every 10s</span>
</div>
<?php if (!$requests): ?>
    <div class="column-card p-4 text-center"><?= $reviewRequestId ? 'Request unavailable.' : 'No requests in this view.' ?></div>
<?php endif; ?>
<?php if ($requests): ?>
<div class="column-card table-responsive">
<table class="request-table">
    <thead><tr>
        <?php foreach (['Product','Purbani Serial','Product Serial','Data type','Placement','Status','View'] as $heading): ?>
            <th scope="col"><?= $heading ?></th>
        <?php endforeach; ?>
    </tr></thead>
    <tbody>
<?php foreach ($requests as $request):
    $device = json_decode($request['asset_snapshot'], true, 512, JSON_THROW_ON_ERROR);
    $status = $request['status'];
    $position = $request['position_after'] ?? '';
    $placement = $position === '' ? '—' : ($position === '__last__' ? 'End of asset form'
        : 'After ' . (asset_draft_position_options($device['slug'])[$position] ?? $position));
    $id = (int)$request['id'];
    $symbol = ['approved'=>'✓','rejected'=>'✕','pending'=>'◷'][$status];
    $product = array_unique(array_filter([$device['item_name'] ?? $device['category_name'], $device['brand_model'] ?? '']));
?>
    <tr>
        <td><?= $h(implode(' · ', $product)) ?></td>
        <td><?= $h($device['purbani_serial_number'] ?: '—') ?></td>
        <td><?= $h($device['prd_serial_number'] ?: '—') ?></td>
        <td><?= $h($types[$request['field_type']]) ?></td>
        <td><?= $h($placement) ?></td>
        <td><span class="decision <?= $h($status) ?>"><span aria-hidden="true"><?= $symbol ?></span> <?= $h(ucfirst($status)) ?></span></td>
        <td>
            <button type="button" class="request-view" aria-haspopup="dialog" aria-controls="request-<?= $id ?>"
                aria-label="View request #<?= $id ?>" title="View details"><i class="fas fa-eye" aria-hidden="true"></i></button>
            <dialog class="personal-request" id="request-<?= $id ?>" aria-labelledby="title-<?= $id ?>">
        <header>
            <div>
                <small>Request #<?= (int)$request['id'] ?> · <?= $h($request['requested_at']) ?></small>
                <h2 id="title-<?= $id ?>"><?= $request['operation'] === 'add' ? 'Add' : 'Delete' ?> column · <?= $h($request['label']) ?></h2>
            </div>
            <span class="decision <?= $h($status) ?>"><?= $h(ucfirst($status)) ?></span>
        </header>
        <dl>
            <div><dt>Product</dt><dd><?= $h(implode(' · ', $product)) ?></dd></div>
            <div><dt>Purbani Serial</dt><dd><?= $h($device['purbani_serial_number'] ?: '—') ?></dd></div>
            <div><dt>Product Serial</dt><dd><?= $h($device['prd_serial_number'] ?: '—') ?></dd></div>
            <div><dt>Data type</dt><dd><?= $h($types[$request['field_type']]) ?></dd></div>
            <?php if ($position): ?>
                <div><dt>Placement</dt><dd><?= $h($placement) ?></dd></div>
            <?php endif; ?>
        </dl>
        <div class="column-reason"><strong>Request reason</strong><?= $h($request['reason']) ?></div>
        <?php if ($status === 'rejected'): ?>
            <div class="column-reason declined"><strong>Rejection reason</strong><?= $h($device['rejection_reason'] ?? 'Not recorded') ?></div>
        <?php endif; ?>
        <footer>
            <span><?= $h($companies[$request['company_code']] ?? $request['company_code']) ?> · <?= $status === 'pending' ? 'Awaiting Super Admin review' : 'Reviewed ' . $h($request['decided_at']) ?></span>
            <?php if ($status === 'approved'): ?>
                <?php $openUrl = $request['asset_id'] ? $assetUrl((int)$request['asset_id'])
                    : 'item.php?' . http_build_query(['action'=>'entry','company'=>$request['company_code'],'category'=>$device['slug'],'stock'=>$request['stock_in_id']]); ?>
                <a class="btn btn-primary" href="<?= $h($openUrl) ?>">Open Asset</a>
            <?php endif; ?>
            <form method="dialog"><button class="btn btn-outline-secondary">Close</button></form>
        </footer>
            </dialog>
        </td>
    </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<nav aria-label="Request pages" class="d-flex gap-3">
    <?php if ($page > 1): ?><a href="?view=mine&amp;status=<?= $filter ?>&amp;page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
    <?php if ($hasNext): ?><a href="?view=mine&amp;status=<?= $filter ?>&amp;page=<?= $page + 1 ?>">Next</a><?php endif; ?>
</nav>
