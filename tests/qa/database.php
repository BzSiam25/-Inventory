<?php

function inventory_qa_connection(): PDO
{
    $name = getenv('DB_DATABASE');
    $host = getenv('DB_HOST');
    $port = getenv('DB_PORT');
    $user = getenv('DB_USERNAME');
    $password = getenv('DB_PASSWORD');

    if (!preg_match('/^inventory_qa(?:_[a-z0-9]+)*$/D', (string) $name)
        || $host !== '127.0.0.1' || !ctype_digit((string) $port)
        || (int) $port < 1 || (int) $port > 65535
        || !$user || !$password) {
        throw new RuntimeException('Set explicit loopback DB credentials for a disposable inventory_qa schema.');
    }

    $connection = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    if ($connection->query('SELECT DATABASE()')->fetchColumn() !== $name) {
        throw new RuntimeException('Unexpected QA database.');
    }

    $scoped = false;
    // A literal underscore is escaped in database-level MariaDB grants.
    $grantDatabase = str_replace('_', '\\_', $name);
    $scope = '/^GRANT [A-Z ,_]+ ON `' . preg_quote($grantDatabase, '/') . '`\.\* TO /i';
    foreach ($connection->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
        if (stripos($grant, 'GRANT USAGE ON *.* TO ') === 0 && stripos($grant, 'WITH GRANT OPTION') === false) {
            continue;
        }
        if (!preg_match($scope, $grant) || stripos($grant, 'WITH GRANT OPTION') !== false) {
            throw new RuntimeException('The QA account must have privileges on only the selected QA schema.');
        }
        $scoped = true;
    }
    if (!$scoped) {
        throw new RuntimeException('A schema-scoped QA account is required.');
    }

    return $connection;
}
