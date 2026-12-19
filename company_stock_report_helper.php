<?php

require_once __DIR__ . '/employee_lookup_helper.php';

/** Read company balances from the branch ledger and product descriptions from the catalog. */
function company_stock_report(PDO $pdo, array $companies): array
{
    $balances = [];
    $aliases = [];
    foreach ($companies as $code => $name) {
        $balances[$code] = ['name' => $name, 'units' => 0, 'products_in_stock' => 0, 'products' => []];
        foreach (employee_company_aliases($code) as $alias) {
            $aliases[mb_strtolower(trim($alias))] = $code;
        }
    }
    if (!$aliases) {
        return $balances;
    }

    $placeholders = implode(',', array_fill(0, count($aliases), '?'));
    $query = $pdo->prepare("SELECT b.company_name, b.product_id, b.current_stock, c.product_name, c.category
        FROM branch_stocks b LEFT JOIN stock_catalog c ON c.id = b.product_id
        WHERE b.company_name <> '' AND b.product_id IS NOT NULL
          AND LOWER(TRIM(b.company_name)) IN ($placeholders)
        ORDER BY c.category, c.product_name, b.product_id");
    $query->execute(array_keys($aliases));
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $code = $aliases[mb_strtolower(trim($row['company_name']))] ?? null;
        if ($code === null) {
            continue;
        }
        $id = (int)$row['product_id'];
        $quantity = (int)$row['current_stock'];
        $balances[$code]['products'][$id] ??= [
            'name' => $row['product_name'] ?: "Product #$id",
            'category' => $row['category'] ?: 'Uncategorized',
            'quantity' => 0,
        ];
        $balances[$code]['products'][$id]['quantity'] += $quantity;
        $balances[$code]['units'] += $quantity;
    }
    foreach ($balances as &$company) {
        $company['products_in_stock'] = count(array_filter($company['products'], static fn(array $product): bool => $product['quantity'] > 0));
    }
    return $balances;
}
