<?php if (!isset($report, $escape)) return; ?>
<?php if (!$report['employee'] && !$report['devices']): ?>
<p class="device-panel device-message">Employee ID <?= $escape($report['id']) ?> was not found in the accessible records.</p>
<?php else: ?>
<section class="device-panel" data-printable-report>
    <header class="device-person">
        <div class="device-identity">
            <span class="device-person-icon" aria-hidden="true"><i class="fas fa-id-card"></i></span>
            <div>
                <h2><?= $escape($report['employee']['name'] ?? 'Employee device report') ?></h2>
                <p>Employee ID <strong><?= $escape($report['id']) ?></strong></p>
            </div>
        </div>
        <p class="device-snapshot"><i class="far fa-clock" aria-hidden="true"></i> As of <?= $escape($report['as_of']) ?></p>
    </header>
    <?php if ($report['employee']): ?>
    <dl class="device-details">
        <?php foreach (['designation' => 'Designation', 'department' => 'Department', 'section' => 'Section', 'company' => 'Employee office'] as $key => $label): ?>
        <div><dt><?= $label ?></dt><dd><?= $escape($report['employee'][$key] ?: '—') ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php endif; ?>
    <div class="device-summary" aria-label="Device totals">
        <div class="device-total"><span>Total devices</span><strong><?= count($report['devices']) ?></strong></div>
        <?php foreach ($report['counts'] as $category => $count): ?>
        <div><span><?= $escape($category) ?></span><strong><?= $count ?></strong></div>
        <?php endforeach; ?>
    </div>
    <div class="device-inventory">
    <h3 id="deviceInventoryTitle">Assigned devices</h3>
    <?php if (!$report['devices']): ?>
        <p class="device-empty">No devices are currently assigned to this employee.</p>
    <?php else: ?>
    <div class="device-table-scroll" tabindex="0" role="region" aria-labelledby="deviceInventoryTitle">
        <table class="device-table">
            <caption class="visually-hidden">Currently assigned devices</caption>
            <thead><tr><th scope="col">Category</th><th scope="col">Asset tag</th><th scope="col">Product serial</th><th scope="col">Brand / Model</th><th scope="col">Office</th><th scope="col">Condition</th><th scope="col">Received on</th></tr></thead>
            <tbody>
            <?php foreach ($report['devices'] as $device): ?>
            <tr>
                <td><?= $escape($device['category']) ?></td>
                <td><span class="device-tag"><?= $escape($device['tag'] ?: '—') ?></span></td>
                <td><?= $escape($device['serial'] ?: '—') ?></td>
                <td><?= $escape($device['model'] ?: '—') ?></td>
                <td><?= $escape($device['office'] ?: '—') ?></td>
                <td><?= $escape($device['condition'] ?: '—') ?></td>
                <td><?= $escape($device['received_on'] ?: '—') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    </div>
</section>
<?php endif; ?>
