<?php defined('INVENTORY_CONFIG_LOADED') || exit; ?>
<section class="company-stock-totals" data-stock-totals aria-label="Stock totals">
    <div class="company-stock-metric">
        <span class="company-stock-icon" aria-hidden="true"><i class="fas fa-cubes"></i></span>
        <div><span>Units in branch stock</span><strong><?= number_format($totalUnits) ?></strong></div>
    </div>
    <div class="company-stock-metric">
        <span class="company-stock-icon" aria-hidden="true"><i class="fas fa-building"></i></span>
        <div><span>Companies with stock</span><strong><?= $companyCount ?> <small>/ <?= count($report) ?></small></strong></div>
    </div>
</section>

<div class="company-stock-tables">
    <section class="company-stock-panel" aria-labelledby="companyStockTotals">
        <h2 id="companyStockTotals">Company totals</h2>
        <div class="company-stock-scroll" tabindex="0" role="region" aria-labelledby="companyStockTotals">
            <table class="company-stock-table">
                <thead><tr><th scope="col">Company</th><th scope="col">Code</th><th scope="col" class="num">Products in stock</th><th scope="col" class="num">Units</th></tr></thead>
                <tbody data-stock-companies>
                <?php foreach ($report as $code => $company): ?>
                    <tr>
                        <th scope="row">
                            <?php if (count($report) > 1): ?>
                                <a href="<?= $escape($url(['company' => $code])) ?>"><?= $escape($company['name']) ?> <i class="fas fa-angle-right" aria-hidden="true"></i></a>
                            <?php else: ?>
                                <?= $escape($company['name']) ?>
                            <?php endif; ?>
                        </th>
                        <td><span class="company-stock-code"><?= $escape($code) ?></span></td>
                        <td class="num"><?= number_format($company['products_in_stock']) ?></td>
                        <td class="num company-stock-unit"><?= number_format($company['units']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="company-stock-panel" aria-labelledby="companyStockProducts">
        <h2 id="companyStockProducts">Product breakdown</h2>
        <div class="company-stock-scroll" tabindex="0" role="region" aria-labelledby="companyStockProducts">
            <table class="company-stock-table">
                <thead><tr><th scope="col">Product</th><th scope="col">Category</th><th scope="col">Company</th><th scope="col" class="num">Units</th></tr></thead>
                <tbody data-stock-products>
                <?php $productRows = 0; ?>
                <?php foreach ($report as $code => $company): ?>
                    <?php foreach ($company['products'] as $product): ?>
                        <?php ++$productRows; ?>
                        <tr>
                            <th scope="row"><?= $escape($product['name']) ?></th>
                            <td><?= $escape($product['category']) ?></td>
                            <td><span class="company-stock-code"><?= $escape($code) ?></span></td>
                            <td class="num company-stock-unit"><?= number_format($product['quantity']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                <?php if (!$productRows): ?>
                    <tr><td colspan="4" class="company-stock-empty">No product balances recorded for this selection.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
