<?php if (!isset($report, $escape)) return; ?>
<?php if (!$report['employee'] && !$report['devices']): ?>
<p class="device-message" role="status">Employee ID <?= $escape($report['id']) ?> was not found in the accessible records.</p>
<?php else: ?>
<section class="device-report-layout" data-printable-report aria-label="Employee device report">
    <section class="device-panel device-profile" aria-labelledby="deviceEmployeeName">
        <header class="device-person">
            <h2 id="deviceEmployeeName"><?= $escape($report['employee']['name'] ?? 'Employee device report') ?></h2>
            <p>Employee ID <strong><?= $escape($report['id']) ?></strong></p>
        </header>
    <?php if ($report['employee']): ?>
    <dl class="device-details">
        <?php foreach (['designation' => 'Designation', 'department' => 'Department', 'section' => 'Section', 'company' => 'Employee office'] as $key => $label): ?>
        <div><dt><?= $label ?></dt><dd><?= $escape($report['employee'][$key] ?: '—') ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php endif; ?>
    </section>
    <section class="device-panel device-inventory" aria-labelledby="deviceInventoryTitle">
    <header class="device-inventory-header">
        <div class="device-inventory-heading">
            <h3 id="deviceInventoryTitle">Assigned devices</h3>
            <span class="device-total"><?= count($report['devices']) ?> total</span>
        </div>
        <p class="device-snapshot">As of <?= $escape($report['as_of']) ?></p>
    </header>
    <?php if ($report['counts']): ?>
    <dl class="device-summary" aria-label="Devices by category">
        <?php foreach ($report['counts'] as $category => $count): ?>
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
    </section>
</section>
<?php endif; ?>
