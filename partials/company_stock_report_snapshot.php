<?php defined('INVENTORY_CONFIG_LOADED') || exit; ?>
<section class="company-stock-totals<?= $totalView ? ' company-stock-grand-total' : '' ?>" data-stock-totals aria-label="Report totals">
    <?php
    $metrics = $totalView ? [['Total products', $totalUnits, 'fa-boxes-stacked']] : ($assigned ? [['Assigned to employees', $totalUnits, 'fa-user-check']] : [
        ['Stock in total', $totalUnits, 'fa-cubes'],
        ['Old Stock In', array_sum(array_column($report, 'old')), 'fa-box-archive'],
        ['New Stock In', array_sum(array_column($report, 'new')), 'fa-box-open'],
    ]);
    foreach ($metrics as [$label, $count, $icon]):
    ?>
        <div class="company-stock-metric">
            <span class="company-stock-icon" aria-hidden="true"><i class="fas <?= $escape($icon) ?>"></i></span>
            <div><span><?= $escape($label) ?></span><strong><?= number_format($count) ?></strong></div>
        </div>
    <?php endforeach; ?>
</section>

<?php if ($totalView): ?>
    <p class="company-stock-note">Total products = Dashboard Assigned Assets + Old Stock In + New Stock In.</p>
<?php elseif (!$assigned): ?>
    <p class="company-stock-note">Old Stock In includes available items and items under repair.</p>
<?php endif; ?>

<div class="company-stock-tables<?= $totalView ? ' company-stock-tables-single' : '' ?>">
    <section class="company-stock-panel" aria-labelledby="companyStockTotals">
        <h2 id="companyStockTotals">Company totals</h2>
        <div class="company-stock-scroll" tabindex="0" role="region" aria-labelledby="companyStockTotals">
            <table class="company-stock-table">
                <thead>
                    <tr>
                        <th scope="col">Company</th>
                        <?php if ($totalView): ?>
                            <th scope="col" class="num">Assigned Assets</th>
                        <?php endif; ?>
                        <?php if (!$assigned): ?>
                            <th scope="col" class="num">Old</th>
                            <th scope="col" class="num">New</th>
                        <?php endif; ?>
                        <th scope="col" class="num"><?= $totalView ? 'Total products' : ($assigned ? 'Assigned' : 'Stock In') ?></th>
                    </tr>
                </thead>
                <tbody data-stock-companies>
                <?php foreach ($report as $code => $company): ?>
                    <tr>
                        <th scope="row">
                            <?php if (count($report) > 1): ?>
                                <a href="<?= $escape($url(['company' => $code])) ?>"><?= $escape($company['name']) ?> <i class="fas fa-angle-right" aria-hidden="true"></i></a>
                            <?php else: ?>
                                <?= $escape($company['name']) ?>
                            <?php endif; ?>
                            <span class="company-stock-code"><?= $escape($code) ?></span>
                        </th>
                        <?php if ($totalView): ?>
                            <td class="num"><?= number_format($company['assigned']) ?></td>
                        <?php endif; ?>
                        <?php if (!$assigned): ?>
                            <td class="num"><?= number_format($company['old']) ?></td>
                            <td class="num"><?= number_format($company['new']) ?></td>
                        <?php endif; ?>
                        <td class="num company-stock-unit"><?= number_format($company['units']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if (!$totalView): ?>
    <section class="company-stock-panel" aria-labelledby="companyStockProducts">
        <h2 id="companyStockProducts"><?= $assigned ? 'Assignments by employee' : 'Product breakdown' ?></h2>
        <div class="company-stock-scroll" tabindex="0" role="region" aria-labelledby="companyStockProducts">
            <table class="company-stock-table">
                <thead>
                    <tr>
                        <th scope="col">Product / Category</th>
                        <th scope="col">Office</th>
                        <?php if ($assigned): ?>
                            <th scope="col">Employee</th>
                        <?php else: ?>
                            <th scope="col" class="num">Old</th>
                            <th scope="col" class="num">New</th>
                        <?php endif; ?>
                        <th scope="col" class="num">Total</th>
                    </tr>
                </thead>
                <tbody data-stock-products>
                <?php $hasProducts = false; ?>
                <?php foreach ($report as $code => $company): ?>
                    <?php foreach ($company['products'] as $product): ?>
                        <?php $hasProducts = true; ?>
                        <tr>
                            <th scope="row">
                                <?= $escape($product['name']) ?>
                                <?php if ($product['category'] !== $product['name']): ?>
                                    <small><?= $escape($product['category']) ?></small>
                                <?php endif; ?>
                            </th>
                            <td><span class="company-stock-code"><?= $escape($code) ?></span></td>
                            <?php if ($assigned): ?>
                                <td>
                                    <?= $escape($product['employee'] ?: $product['employee_id']) ?>
                                    <?php if ($product['employee'] !== '' && $product['employee_id'] !== ''): ?>
                                        <small><?= $escape($product['employee_id']) ?></small>
                                    <?php endif; ?>
                                </td>
                            <?php else: ?>
                                <td class="num"><?= number_format($product['old']) ?></td>
                                <td class="num"><?= number_format($product['new']) ?></td>
                            <?php endif; ?>
                            <td class="num company-stock-unit"><?= number_format($product['quantity']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                <?php if (!$hasProducts): ?>
                    <tr><td colspan="<?= $assigned ? 4 : 5 ?>" class="company-stock-empty"><?= $assigned ? 'No assigned products for this selection.' : 'No products in stock for this selection.' ?></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>
</div>
