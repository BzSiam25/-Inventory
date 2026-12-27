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
    $categoryFieldRequest = ($device['scope'] ?? '') === 'category_field';
    $categoryConfigRequest = ($device['scope'] ?? '') === 'category_config';
    $status = $request['status'];
    $position = $request['position_after'] ?? '';
    $placement = $position === '' ? '—' : ($position === '__last__' ? 'End of asset form'
        : 'After ' . (asset_draft_position_options($device['slug'])[$position] ?? $position));
    $id = (int)$request['id'];
    $symbol = ['approved'=>'✓','rejected'=>'✕','pending'=>'◷'][$status];
    $product = array_unique(array_filter([$categoryConfigRequest ? ($device['name'] ?? $request['label']) : ($categoryFieldRequest ? ($device['category_name'] ?? $device['requested_category'] ?? 'Product category') : ($device['item_name'] ?? $device['category_name'] ?? '')), $categoryFieldRequest ? 'All products' : ($categoryConfigRequest ? '' : ($device['brand_model'] ?? ''))]));
?>
    <tr>
        <td><?= $h(implode(' · ', $product)) ?></td>
        <td><?= $h(($categoryFieldRequest || $categoryConfigRequest) ? '—' : ($device['purbani_serial_number'] ?? '—')) ?></td>
        <td><?= $h(($categoryFieldRequest || $categoryConfigRequest) ? '—' : ($device['prd_serial_number'] ?? '—')) ?></td>
        <td><?= $categoryConfigRequest ? ucfirst($request['operation']) . ' category' : ($categoryFieldRequest ? 'Product field' : $h($types[$request['field_type']] ?? 'Text')) ?></td>
        <td><?= $h($placement) ?></td>
        <td><span class="decision <?= $h($status) ?>"><span aria-hidden="true"><?= $symbol ?></span> <?= $h(ucfirst($status)) ?></span></td>
        <td>
            <button type="button" class="request-view" aria-haspopup="dialog" aria-controls="request-<?= $id ?>"
                aria-label="View request #<?= $id ?>" title="View details"><i class="fas fa-eye" aria-hidden="true"></i></button>
            <dialog class="personal-request" id="request-<?= $id ?>" aria-labelledby="title-<?= $id ?>">
        <header>
            <div>
                <small>Request #<?= (int)$request['id'] ?> · <?= $h($request['requested_at']) ?></small>
                <h2 id="title-<?= $id ?>"><?= $categoryConfigRequest ? ucfirst($request['operation']) . ' category' : ($categoryFieldRequest ? 'Remove Add Asset field' : ($request['operation'] === 'add' ? 'Add' : 'Delete') . ' column') ?> · <?= $h($request['label']) ?></h2>
            </div>
            <span class="decision <?= $h($status) ?>"><?= $h(ucfirst($status)) ?></span>
        </header>
        <dl>
            <div><dt><?= $categoryConfigRequest ? 'Category' : 'Product' ?></dt><dd><?= $h(implode(' · ', $product)) ?></dd></div>
            <?php if (!$categoryFieldRequest && !$categoryConfigRequest): ?><div><dt>Purbani Serial</dt><dd><?= $h($device['purbani_serial_number'] ?: '—') ?></dd></div>
            <div><dt>Product Serial</dt><dd><?= $h($device['prd_serial_number'] ?: '—') ?></dd></div><?php endif; ?>
            <?php if ($categoryConfigRequest): ?><div><dt>Slug / code</dt><dd><?= $h($device['slug'] ?? '—') ?> · <?= $h($device['short_name'] ?: '—') ?></dd></div>
            <?php else: ?><div><dt>Data type</dt><dd><?= $categoryFieldRequest ? 'Product field' : $h($types[$request['field_type']] ?? 'Text') ?></dd></div><?php endif; ?>
            <?php if ($position): ?>
                <div><dt>Placement</dt><dd><?= $h($placement) ?></dd></div>
            <?php endif; ?>
        </dl>
        <div class="column-reason"><strong>Request reason</strong><?= $h($request['reason']) ?></div>
        <?php if ($status === 'rejected'): ?>
            <div class="column-reason declined"><strong>Rejection reason</strong><?= $h($device['rejection_reason'] ?? 'Not recorded') ?></div>
        <?php endif; ?>
        <footer>
            <span><?= $h($categoryConfigRequest ? ($companies[$device['requested_company'] ?? ''] ?? ($device['requested_company'] ?? 'Global category')) : ($companies[$request['company_code']] ?? $request['company_code'])) ?> · <?= $status === 'pending' ? 'Awaiting Super Admin review' : 'Reviewed ' . $h($request['decided_at']) ?></span>
            <?php if ($status === 'approved'): ?>
                <?php $openUrl = $categoryConfigRequest ? 'manage_categories.php' : ($categoryFieldRequest
                    ? 'item.php?' . http_build_query(['action'=>'entry','company'=>$request['company_code'],'category'=>$device['requested_category']])
                    : ($request['asset_id'] ? $assetUrl((int)$request['asset_id'])
                        : 'item.php?' . http_build_query(['action'=>'entry','company'=>$request['company_code'],'category'=>$device['slug'],'stock'=>$request['stock_in_id']]))); ?>
                <a class="btn btn-primary" href="<?= $h($openUrl) ?>"><?= $categoryConfigRequest ? 'Open Categories' : ($categoryFieldRequest ? 'Open Add Asset' : 'Open Asset') ?></a>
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
