<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../../config.php';

$apply = in_array('--apply', $argv, true);
$office = null;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--apply') continue;
    if (!str_starts_with($argument, '--company=') || isset($office)) {
        fwrite(STDERR, "Usage: php tools/maintenance/route_asset_conditions.php [--company=HO] [--apply]\n");
        exit(1);
    }
    $office = substr($argument, strlen('--company='));
    if (!isset(get_factory_names()[$office])) {
        fwrite(STDERR, "Unknown company code.\n");
        exit(1);
    }
}

if (session_status() === PHP_SESSION_NONE) session_start();
$_SESSION = ['is_super_admin'=>true, 'role'=>'super_admin', 'emp_id'=>'0'];

try {
    $db = $pdo->query('SELECT DATABASE()')->fetchColumn();
    $params = $office === null ? [] : [$office];
    $scope = $office === null ? '' : ' AND a.company_code=?';
    $query = $pdo->prepare("SELECT a.id,a.company_code,c.name AS category,a.purbani_serial_number,a.present_condition
        FROM assets a JOIN categories c ON c.id=a.category_id
        WHERE COALESCE(a.delete_flag,0)=0 AND COALESCE(a.scrap_flag,0)=0
          AND LOWER(TRIM(a.present_condition)) IN ('stock in hand','out of order')$scope ORDER BY a.id");
    $query->execute($params);
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    $result = $apply ? asset_condition_transaction($pdo, static function () use ($pdo, $rows): array {
        $moves = [];
        foreach ($rows as $row) {
            $destination = route_asset_condition($pdo, (int)$row['id']);
            if ($destination !== null) $moves[] = $row + ['destination'=>$destination];
        }
        return $moves;
    }) : array_map(static fn(array $row): array => $row + ['destination'=>asset_condition_destination($row['present_condition'])], $rows);
    echo json_encode(['database'=>$db,'applied'=>$apply,'assets'=>$result], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
