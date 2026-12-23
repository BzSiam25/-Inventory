<?php if ($activeModule==='custom' || isset($selectedSet['events'])): ?>
<section class="ur-section" data-section="events" <?= isset($selectedSet['events']) ? '' : 'hidden' ?>>
    <h3 data-base-title="Activity details"><span>Activity details</span></h3>
    <?php if ($meta['missing']): ?>
        <p class="ur-empty">Unavailable sources · <?= $h(implode(', ', $meta['missing'])) ?></p>
    <?php endif; ?>
    <?php if (!$report['events']): ?>
        <p class="ur-empty">No matching activity.</p>
    <?php else: ?>
        <p>Rows without a reference show daily totals by office and status. Activity does not increase inventory totals.</p>
        <div class="ur-table-wrap">
            <table class="ur-table">
                <thead><tr><th>Date</th><th>Office</th><th>Module</th><th>Reference</th><th>Status / type</th><th>Count / units</th><th>BDT</th></tr></thead>
                <tbody>
                <?php foreach ($report['events'] as $row): ?>
                    <tr>
                        <td><?= $h($row['day'] ?: 'Undated') ?></td><td><?= $h($row['office']) ?></td>
                        <td><?= $h($row['module']) ?></td><td><?= $h($row['reference'] ?: '—') ?></td>
                        <td><?= $h($row['status']) ?></td><td class="num"><?= $fmt($row['qty']) ?></td>
                        <td class="num"><?= in_array($row['module'], ['Purchases','Repairs','Upgrades'], true) ? $h($bdt($row['amount']/100)) : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; if ($activeModule==='custom' || isset($selectedSet['asset_list'])): ?>
<section class="ur-section" data-section="asset_list" <?= isset($selectedSet['asset_list']) ? '' : 'hidden' ?>>
    <h3 data-base-title="Asset register"><span>Asset register <small><?= $fmt($kpi['total']) ?> units</small></span></h3>
    <?php if (!$report['asset_list']): ?>
        <p class="ur-empty">No matching assets.</p>
    <?php else: ?>
        <div class="ur-table-wrap">
            <table class="ur-table ur-table-compact">
                <thead><tr><?php foreach ($chosen as $key): ?><th><?= $h($columns[$key]) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach ($report['asset_list'] as $item): ?>
                    <tr><?php foreach ($chosen as $key): ?><td><?= $h($item[$key] === '' ? '—' : $item[$key]) ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php endif; ?>
