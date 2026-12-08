<?php if (!isset($directory)) return; ?>
<?php
$systemColumnKeys = array_fill_keys(array_filter(array_keys($columns), 'asset_system_info_is_system_column'), true);
$groups = [];
$systemStarts = [];
foreach (array_keys($columns) as $key) {
    $system = isset($systemColumnKeys[$key]);
    if (!$groups || $groups[array_key_last($groups)]['system'] !== $system) {
        $groups[] = ['system' => $system, 'count' => 0];
        if ($system) $systemStarts[$key] = true;
    }
    $groups[array_key_last($groups)]['count']++;
}
$systemCellClass = static function (string $key) use ($systemColumnKeys, $systemStarts): string {
    if (!isset($systemColumnKeys[$key])) {
        return '';
    }
    return isset($systemStarts[$key]) ? 'directory-system-cell directory-system-start' : 'directory-system-cell';
};
?>
<section id="directory-results" class="stripe-table-container directory-card"
    data-pdf-url="<?= $h($exportLink('pdf')) ?>" data-excel-url="<?= $h($exportLink('xlsx')) ?>" aria-label="System Info directory">
    <div class="directory-table-toolbar">
        <div class="directory-table-title">
            <h2>Assets</h2>
            <span class="directory-count"><?= number_format($directory['total']) ?></span>
        </div>
    </div>
    <div class="table-responsive directory-scroll" id="directory-scroll" role="region" aria-label="Asset table. Scroll horizontally for more columns." tabindex="0">
        <table class="table stripe-table directory-table align-middle">
            <?php foreach ($groups as $group): ?><colgroup span="<?= $group['count'] ?>"></colgroup><?php endforeach; ?>
            <thead>
                <tr class="directory-groups">
                    <?php foreach ($groups as $group): ?>
                        <th scope="colgroup" colspan="<?= $group['count'] ?>" <?= $group['system'] ? 'class="directory-system-group directory-system-start"' : '' ?>><?= $group['system'] ? 'System Info' : 'Asset Information' ?></th>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <?php foreach ($columns as $key => $label): ?>
                        <th scope="col" class="<?= $systemCellClass($key) ?>"><?= $h($label) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (!$directory['rows']): ?>
                <tr><td colspan="<?= count($columns) ?>" class="text-center py-4">No assets match these filters.</td></tr>
            <?php endif; ?>
            <?php foreach ($directory['rows'] as $row):
                $values = asset_system_info_row_values($row, $directory, $columns, $legacyLabels);
                ?>
                <tr>
                    <?php foreach ($columns as $key => $label): ?>
                        <?php $value = $values[$key] ?? ''; ?>
                        <td class="<?= $key === 'asset_tag' ? 'directory-tag' : $systemCellClass($key) ?>">
                            <?php if ($key === 'additional_info' && $value): ?>
                                <details class="directory-detail">
                                    <summary>View <?= count($value) ?> fields</summary>
                                    <dl class="mt-1 mb-0">
                                        <?php foreach ($value as $field): ?><dt><?= $h($field['label']) ?></dt><dd><?= $h($field['value']) ?></dd><?php endforeach; ?>
                                    </dl>
                                </details>
                            <?php elseif ($value === '' || $key === 'additional_info'): ?>—
                            <?php elseif (asset_system_info_cell_is_secret($key, $label)): ?>
                                <details class="directory-detail"><summary aria-label="<?= $h('Show ' . $label) ?>">Show</summary><div class="directory-value"><?= $h($value) ?></div></details>
                            <?php else: ?><div class="directory-value"><?= $h($value) ?></div><?php endif; ?>
                            <?php if ($key === 'asset_tag' && $row['asset_id'] === null): ?>
                                <span class="d-block text-secondary fw-normal">Legacy record</span>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <footer class="directory-footer">
        <span><?= number_format($firstRecord) ?>–<?= number_format($lastRecord) ?> of <?= number_format($directory['total']) ?> records</span>
        <?php if ($directory['pages'] > 1): ?>
            <nav aria-label="System Info pages" class="d-flex align-items-center gap-2">
                <?php if ($directory['page'] > 1): ?><a class="btn btn-sm btn-outline-primary" data-directory-page href="<?= $h($pageLink($directory['page'] - 1)) ?>">Previous</a><?php endif; ?>
                <span>Page <?= $directory['page'] ?> of <?= $directory['pages'] ?></span>
                <?php if ($directory['page'] < $directory['pages']): ?><a class="btn btn-sm btn-outline-primary" data-directory-page href="<?= $h($pageLink($directory['page'] + 1)) ?>">Next</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </footer>
</section>
