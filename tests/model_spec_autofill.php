<?php
// tests/model_spec_autofill.php
if (PHP_SAPI !== 'cli') exit;

function runTest($query) {
    $script = '<?php $_GET = ' . var_export($query, true) . '; require "fetch_model_specs.php";';
    $process = proc_open('php', [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w']
    ], $pipes);
    if (is_resource($process)) {
        fwrite($pipes[0], $script);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        proc_close($process);
        return $stdout;
    }
    return '';
}

chdir(__DIR__ . '/..');

// Test 1: Model lookup for HP Elitebook 840-g6
$json1 = runTest(['category' => 'laptop', 'brand_model' => 'HP Elitebook 840-g6']);
$data1 = json_decode($json1, true);

if (!$data1 || empty($data1['found']) || empty($data1['specs']['processor'])) {
    fwrite(STDERR, "FAIL: HP Elitebook 840-g6 specs not found: $json1\n");
    exit(1);
}

// Test 2: Model list
$json2 = runTest(['category' => 'laptop', 'action' => 'list']);
$data2 = json_decode($json2, true);

if (!$data2 || empty($data2['models']) || empty(preg_grep('/^dell vostro 3401$/i', $data2['models']))) {
    fwrite(STDERR, "FAIL: Model list missing Dell Vostro 3401: $json2\n");
    exit(1);
}

echo "PASS: dynamic real-time model spec lookup and catalog list.\n";
