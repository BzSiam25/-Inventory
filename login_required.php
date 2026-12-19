<?php

function inventory_login_required(string $message = 'Please sign in to access the inventory.'): never
{
    http_response_code(401);
    header('Cache-Control: private, no-store');

    $destination = $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '';
    $accept = strtolower($_SERVER['HTTP_ACCEPT'] ?? '');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $isAjax = strcasecmp($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '', 'XMLHttpRequest') === 0;
    $isDocument = $destination !== ''
        ? in_array($destination, ['document', 'iframe', 'frame'], true)
        : str_contains($accept, 'text/html')
            || (in_array($method, ['GET', 'HEAD'], true) && ($accept === '' || $accept === '*/*'));

    if ($isAjax || !$isDocument) {
        header('Content-Type: text/plain; charset=utf-8');
        exit($message);
    }

    header('Content-Type: text/html; charset=utf-8');
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $directory = trim(str_replace('\\', '/', dirname($script)), '/');
    $loginPath = ($directory === '' || $directory === '.' ? '' : '/' . $directory) . '/login.php';
    $loginUrl = htmlspecialchars($loginPath, ENT_QUOTES, 'UTF-8');
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login required | Purbani IT Inventory</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            padding: 1rem;
            background: #34465e;
            color: #173252;
            font: 16px/1.5 system-ui, sans-serif;
        }
        .login-dialog {
            width: min(100%, 25rem);
            padding: 2rem;
            border: 1px solid #cbd9eb;
            border-radius: .875rem;
            background: #fff;
            box-shadow: 0 1rem 2.75rem rgb(15 30 51 / 24%);
            text-align: center;
        }
        h1 { margin: 0 0 1.25rem; font-size: 1.25rem; line-height: 1.35; }
        a {
            display: inline-block;
            min-width: 6rem;
            padding: .625rem 1rem;
            border-radius: .5rem;
            background: #2456a6;
            color: #fff;
            font-weight: 600;
            text-decoration: none;
        }
        a:hover { background: #1b4488; }
        a:focus-visible { outline: 3px solid #1b4488; outline-offset: 3px; }
    </style>
</head>
<body>
    <main class="login-dialog" role="dialog" aria-modal="true" aria-labelledby="login-required-title">
        <h1 id="login-required-title">You have to login first.</h1>
        <a href="<?= $loginUrl ?>">Login</a>
    </main>
</body>
</html>
    <?php
    exit;
}
