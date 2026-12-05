<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

function fetch_model_fixture(array $query): array
{
    $root = dirname(__DIR__);
    $payload = <<<'PHP'
<?php
require 'tests/qa/database.php';
inventory_qa_connection();
require 'config.php';
$pdo->beginTransaction();
register_shutdown_function(static function () use ($pdo) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
});
$insert = $pdo->prepare("INSERT INTO assets (category_id, company_code, item_name, brand_model, custom_fields)
    SELECT id, 'HO', 'Laptop', ?, ? FROM categories WHERE slug='laptop'");
$insert->execute(['QA Atlas 840-g6', '{"processor":"QA Processor"}']);
$insert->execute(['QA Beacon 3401', '{"ram":"16 GB"}']);
PHP;
    $payload .= PHP_EOL . '$_GET = ' . var_export($query, true) . '; require "fetch_model_specs.php";';
    $process = proc_open([PHP_BINARY], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the model specs endpoint.');
    }
    fwrite($pipes[0], $payload);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException($error ?: 'Model specs endpoint failed.');
    }
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

$lookup = fetch_model_fixture(['category' => 'laptop', 'brand_model' => 'QA Atlas 840-g6']);
if (empty($lookup['found']) || ($lookup['specs']['processor'] ?? '') !== 'QA Processor') {
    throw new RuntimeException('Synthetic model specifications were not found.');
}
$catalog = fetch_model_fixture(['category' => 'laptop', 'action' => 'list']);
if (!in_array('QA Beacon 3401', $catalog['models'] ?? [], true)) {
    throw new RuntimeException('Synthetic model was missing from the catalog.');
}
echo "PASS: dynamic model spec lookup and catalog list using rollback fixtures.\n";
