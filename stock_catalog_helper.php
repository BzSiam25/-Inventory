<?php

/** The empty company is reserved for one catalog identity per product ID. */
function stock_catalog_product(PDO $pdo, string $name, string $category, string $tracking, float $price = 0): int
{
    $name = trim($name);
    if ($name === '') throw new InvalidArgumentException('A product name is required.');
    $category = trim($category) ?: 'General';
    $identity = hash('sha256', mb_strtolower($name) . "\0" . mb_strtolower($category) . "\0" . mb_strtolower($tracking));
    $ownedTransaction = !$pdo->inTransaction();
    if ($ownedTransaction) $pdo->beginTransaction();
    $scoped = class_exists(InventoryCompanyScope::class, false) && InventoryCompanyScope::$active;
    // Catalog identities carry no office stock, and can be reused by any office.
    if ($scoped) InventoryCompanyScope::$active = false;
    try {
        $resolve = $pdo->prepare("SELECT id FROM stock_catalog WHERE LOWER(TRIM(product_name)) = LOWER(?)
            AND LOWER(TRIM(category)) = LOWER(?) AND tracking_type = ? ORDER BY id LIMIT 2");
        $resolve->execute([$name, $category, $tracking]);
        $ids = $resolve->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) > 1) throw new RuntimeException('More than one catalog product matches. Select the exact product.');
        if ($ids) {
            $id = (int)$ids[0];
        } else {
            $categoryId = $pdo->prepare("SELECT MIN(id) FROM categories WHERE LOWER(name) = LOWER(?)
                OR LOWER(REPLACE(slug, '-', '_')) = LOWER(REPLACE(REPLACE(?, ' ', '_'), '-', '_'))");
            $categoryId->execute([$category, $category]);
            $statement = $pdo->prepare("INSERT INTO branch_stocks
                (product_id,company_name,catalog_key,catalog_identity,catalog_name,catalog_category,catalog_category_id,catalog_tracking,catalog_unit_price)
                VALUES (NULL,'',?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)");
            $statement->execute(['new:' . bin2hex(random_bytes(16)), $identity, $name, $category, $categoryId->fetchColumn() ?: null, $tracking, $price]);
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE branch_stocks SET product_id = id WHERE id = ? AND company_name = '' AND product_id IS NULL")->execute([$id]);
        }
        if ($ownedTransaction) $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        if ($ownedTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    } finally {
        if ($scoped) InventoryCompanyScope::$active = true;
    }
}
