<?php if (!isset($report, $escape)) return; ?>
<?php
$highlightId = (int)($report['highlight_asset_id'] ?? 0);
$isAssetMode = ($report['mode'] ?? 'employee') === 'asset';
$installedComponents = $report['installed_components'] ?? [];
$componentsByParent = [];
foreach ($installedComponents as $comp) {
    $componentsByParent[(int)$comp['parent_asset_id']][] = $comp;
}
$displayCounts = $report['counts'] ?? [];
foreach ($installedComponents as $comp) {
    $cat = (string)$comp['category'];
    $displayCounts[$cat] = ($displayCounts[$cat] ?? 0) + 1;
}
$totalAssignedItems = count($report['devices']) + count($installedComponents);
?>
<?php if (!$report['employee'] && !$report['devices']): ?>
<p class="device-message" role="status">Employee ID <?= $escape($report['id']) ?> was not found in the accessible records.</p>
<?php else: ?>
<section class="device-report-layout" data-printable-report aria-label="Employee device report">
    <section class="device-panel device-profile" aria-labelledby="deviceEmployeeName">
        <header class="device-person">
            <h2 id="deviceEmployeeName"><?= $escape($report['employee']['name'] ?? 'Employee device report') ?></h2>
            <?php if ($isAssetMode): ?>
            <p>Device <strong><?= $escape($report['id']) ?></strong></p>
            <?php else: ?>
            <p>Employee ID <strong><?= $escape($report['id']) ?></strong></p>
            <?php endif; ?>
        </header>
    <?php if ($report['employee']): ?>
    <dl class="device-details">
        <?php foreach (['designation' => 'Designation', 'department' => 'Department', 'section' => 'Section', 'company' => 'Employee office'] as $key => $label): ?>
        <div><dt><?= $label ?></dt><dd><?= $escape($report['employee'][$key] ?: '—') ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php endif; ?>
    </section>

    <div class="device-main-column">
    <section class="device-panel device-inventory" aria-labelledby="deviceInventoryTitle">
    <header class="device-inventory-header">
        <div class="device-inventory-heading">
            <h3 id="deviceInventoryTitle"><?= $isAssetMode ? 'Device record' : 'Assigned devices' ?></h3>
            <span class="device-total"><?= $totalAssignedItems ?> total</span>
        </div>
        <div class="device-inventory-tools">
            <?php if ($report['devices']): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary device-expand-all" data-expand-all="0">
                <i class="fas fa-chevron-down" aria-hidden="true"></i> Expand all details
            </button>
            <?php endif; ?>
            <p class="device-snapshot">As of <?= $escape($report['as_of']) ?></p>
        </div>
    </header>
    <?php if ($displayCounts): ?>
    <dl class="device-summary" aria-label="Devices by category">
        <?php foreach ($displayCounts as $category => $count): ?>
        <div><dt><?= $escape($category) ?></dt><dd><?= $count ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php endif; ?>
    <?php if (!$report['devices']): ?>
        <p class="device-empty">No devices are currently assigned to this employee.</p>
    <?php else: ?>
    <div class="device-table-scroll" tabindex="0" role="region" aria-label="Assigned devices table">
        <table class="device-table">
            <caption class="visually-hidden">Currently assigned devices</caption>
            <thead>
                <tr>
                    <th scope="col">Category</th>
                    <th scope="col">Asset tag</th>
                    <th scope="col">Product serial</th>
                    <th scope="col">Brand / Model</th>
                    <th scope="col">Office</th>
                    <th scope="col">Condition</th>
                    <th scope="col">Received on</th>
                    <th scope="col">Details</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($report['devices'] as $device):
                $deviceId = (int)$device['id'];
                $isHighlighted = ($highlightId > 0 && $highlightId === $deviceId);
                $fullDetails = $device['full_details'] ?? [];
                $deviceEvents = $device['component_events'] ?? [];
                $detailRowId = 'device-detail-' . $deviceId;
                $journeyQuery = $device['tag'] ?: $device['serial'];
            ?>
            <tr class="device-summary-row <?= $isHighlighted ? 'is-highlighted' : '' ?>" data-device-id="<?= $deviceId ?>">
                <td><?= $escape($device['category']) ?></td>
                <td>
                    <span class="device-tag"><?= $escape($device['tag'] ?: '—') ?></span>
                    <?php if (!empty($device['spec_summary'])): ?>
                    <div class="device-spec-hint"><?= $escape($device['spec_summary']) ?></div>
                    <?php endif; ?>
                </td>
                <td><?= $escape($device['serial'] ?: '—') ?></td>
                <td><?= $escape($device['model'] ?: '—') ?></td>
                <td><?= $escape($device['office'] ?: '—') ?></td>
                <td><?= $escape($device['condition'] ?: '—') ?></td>
                <td><?= $escape($device['received_on'] ?: '—') ?></td>
                <td class="device-detail-cell">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary device-detail-toggle"
                        data-device-toggle="<?= $deviceId ?>"
                        aria-expanded="false"
                        aria-controls="<?= $escape($detailRowId) ?>"
                    >
                        <i class="fas fa-chevron-down" aria-hidden="true"></i>
                        <span>Full data</span>
                    </button>
                </td>
            </tr>
            <tr class="device-full-row" id="<?= $escape($detailRowId) ?>" data-device-detail-for="<?= $deviceId ?>" hidden>
                <td colspan="8">
                    <div class="device-full-panel">
                        <div class="device-full-panel-head">
                            <h4>Full device details — <?= $escape($device['tag'] ?: ($device['model'] ?: ('Asset #' . $deviceId))) ?></h4>
                            <?php if ($journeyQuery): ?>
                            <a class="device-journey-link" href="product_journey.php?<?= $escape(http_build_query(['q' => $journeyQuery])) ?>">
                                <i class="fas fa-route" aria-hidden="true"></i> Product Journey
                            </a>
                            <?php endif; ?>
                        </div>
                        <?php if ($fullDetails): ?>
                        <dl class="device-full-grid">
                            <?php foreach ($fullDetails as $field): ?>
                            <div>
                                <dt><?= $escape($field['label']) ?></dt>
                                <dd><?= $escape($field['value']) ?></dd>
                            </div>
                            <?php endforeach; ?>
                        </dl>
                        <?php else: ?>
                        <p class="device-full-empty">No additional specification fields recorded for this device.</p>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php foreach (($componentsByParent[$deviceId] ?? []) as $comp):
                $compKey = (string)$comp['row_key'];
                $compDetailId = 'device-detail-' . $compKey;
                $compDetails = $comp['full_details'] ?? [];
            ?>
            <tr class="device-summary-row device-component-row" data-device-id="<?= $escape($compKey) ?>">
                <td>
                    <?= $escape($comp['category']) ?>
                    <div class="device-component-parent-badge">Installed component</div>
                </td>
                <td>
                    <span class="device-tag"><?= $escape($comp['tag'] ?: '—') ?></span>
                    <?php if (!empty($comp['spec_summary'])): ?>
                    <div class="device-spec-hint"><?= $escape($comp['spec_summary']) ?></div>
                    <?php endif; ?>
                </td>
                <td><?= $escape($comp['serial'] ?: '—') ?></td>
                <td><?= $escape($comp['model'] ?: '—') ?></td>
                <td><?= $escape($comp['office'] ?: '—') ?></td>
                <td><?= $escape($comp['condition'] ?: '—') ?></td>
                <td><?= $escape($comp['received_on'] ?: '—') ?></td>
                <td class="device-detail-cell">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary device-detail-toggle"
                        data-device-toggle="<?= $escape($compKey) ?>"
                        aria-expanded="false"
                        aria-controls="<?= $escape($compDetailId) ?>"
                    >
                        <i class="fas fa-chevron-down" aria-hidden="true"></i>
                        <span>Full data</span>
                    </button>
                </td>
            </tr>
            <tr class="device-full-row" id="<?= $escape($compDetailId) ?>" data-device-detail-for="<?= $escape($compKey) ?>" hidden>
                <td colspan="8">
                    <div class="device-full-panel">
                        <div class="device-full-panel-head">
                            <h4>Full component details — <?= $escape($comp['tag']) ?> (<?= $escape($comp['category']) ?>)</h4>
                        </div>
                        <dl class="device-full-grid">
                            <?php foreach ($compDetails as $field): ?>
                            <div>
                                <dt><?= $escape($field['label']) ?></dt>
                                <dd><?= $escape($field['value']) ?></dd>
                            </div>
                            <?php endforeach; ?>
                        </dl>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    </section>
    </div>
</section>
<?php endif; ?>
