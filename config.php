<?php
// config.php
require_once __DIR__ . '/config/app.php';

$host = "127.0.0.1";
$port = 3306;
$db_name = "inventory_db";
$username = "root";
$password = "";

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$db_name", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    $is_json_request = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') ||
                       (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) ||
                       preg_match('/(process|fetch|get)_.*\.php$/', $_SERVER['PHP_SELF']);

    if ($is_json_request) {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        echo json_encode(['status' => 'error', 'message' => 'Database connection failed: ' . $e->getMessage()]);
        exit;
    } else {
        die("<html><body style='font-family: sans-serif; padding: 20px; text-align: center;'>
            <h2 style='color: #d9534f;'>Database Connection Error</h2>
            <p>Could not connect to the database. Please ensure the MySQL service is running on port 3306.</p>
            <p style='color: #777; font-size: 0.9em;'>Error: " . htmlspecialchars($e->getMessage()) . "</p>
            <button onclick='location.reload()' style='padding: 10px 20px; cursor: pointer;'>Retry</button>
        </body></html>");
    }
}

if (!function_exists('get_factory_names')) {
    function get_factory_names() {
        global $pdo;
        static $cache = null;
        if ($cache !== null) return $cache;
        try {
            $stmt = $pdo->query("SELECT company_code, company_name FROM companies WHERE is_active = 1 ORDER BY company_code");
            $cache = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $cache[$row['company_code']] = $row['company_name'];
            }
        } catch (Exception $e) {
            $cache = [
                'HO' => 'Head Office',
                'STML' => 'Shohagpur Textiles Mills LTD.',
                'KSML' => 'Karim Spinning Mills LTD.',
                'KTL' => 'Karim Textile LTD.',
                'PFL' => 'Purbani Fabrics LTD.',
                'PYDL' => 'Purbani Yarn Dyeing LTD.',
                'PRSL' => 'Purbani Rotor Spinning LTD.',
                'PSSL' => 'Purbani Synthetic Spinning LTD.',
                'PFS' => 'Purbani Fashion LTD.',
            ];
        }
        return $cache;
    }
}
