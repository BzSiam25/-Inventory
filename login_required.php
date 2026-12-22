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
            background: radial-gradient(ellipse at top, #e2ecfc, transparent 68%), #f5f7fb;
            color: #172b46;
            font: 14px/1.5 "Segoe UI", system-ui, sans-serif;
        }
        .login-dialog {
            width: min(100%, 24rem);
            overflow: hidden;
            padding-bottom: 2rem;
            border: 1px solid #e3e9f1;
            border-radius: 1rem;
            background: #fff;
            box-shadow: 0 18px 48px rgb(22 47 84 / 12%);
            text-align: center;
        }
        .brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 14px;
            padding: 8px 12px 26px;
            color: white;
            background: radial-gradient(circle at 100% 0, #ffffff0d 28%, transparent 28.5%),
                        linear-gradient(115deg, #101d35, #214b83);
            font-size: 1rem;
            font-weight: 600;
        }
        .brand img { width: 106px; height: 72px; object-fit: contain; filter: contrast(1.4); mix-blend-mode: screen; }
        .brand span { border-left: 1px solid #ffffff50; padding-left: 14px; }
        svg {
            display: block;
            position: relative;
            margin: -26px auto 1rem;
            width: 52px;
            height: 52px;
            border: 4px solid white;
            padding: 10px;
            border-radius: 50%;
            background: #edf3ff;
            color: #2456ae;
        }
        h1 { margin: 0 0 1.25rem; font-size: 1.125rem; font-weight: 600; line-height: 1.4; }
        a {
            display: inline-block;
            width: calc(100% - 4rem);
            padding: .75rem 1rem;
            border-radius: .5rem;
            background: #2256b5;
            color: #fff;
            font-weight: 600;
            text-decoration: none;
        }
        a::after { content: " →"; margin-left: 6px; }
        a:hover { background: #1b4488; }
        a:focus-visible { outline: 3px solid #1b4488; outline-offset: 3px; }
    </style>
</head>
<body>
    <main class="login-dialog" role="dialog" aria-modal="true" aria-labelledby="login-required-title">
        <div class="brand">
            <img src="img/logo.png" alt="Purbani">
            <span>IT Inventory</span>
        </div>
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
            <rect x="4.5" y="10" width="15" height="11" rx="2.5"/>
            <path d="M7.5 10V7a4.5 4.5 0 0 1 9 0v3M12 14.5v2"/>
        </svg>
        <h1 id="login-required-title">You have to login first.</h1>
        <a href="<?= $loginUrl ?>" aria-label="Login">Login</a>
    </main>
</body>
</html>
    <?php
    exit;
}
