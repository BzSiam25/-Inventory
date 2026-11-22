<?php
// Password help. Signed-in accounts use the Password Reset module; signed-out users are told who can reset theirs.
session_start();
if (!empty($_SESSION['logged_in'])) { header('Location: password_reset.php'); exit; }
http_response_code(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 403 : 200);
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Password help — IT Asset Management</title>
<link rel="icon" href="img/logo_purbani.png"></head>
<body style="font:14px/1.6 system-ui,-apple-system,'Segoe UI',sans-serif;background:linear-gradient(180deg,#193b66 0 220px,#f3f6fa 220px);color:#193b60;margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px">
<main style="max-width:440px;width:100%;background:#fff;border:1px solid #d6e2f3;border-radius:14px;padding:26px 28px;box-shadow:0 24px 60px #19345426">
<h1 style="font-size:21px;margin:0 0 10px;color:#193b66">Forgot your password?</h1>
<ul style="padding-left:18px;margin:0 0 16px;color:#41597a">
<li><strong>Moderator:</strong> ask your Company Admin to reset it.</li>
<li><strong>Company Admin:</strong> ask a Super Admin to reset it.</li>
<li><strong>Super Admin:</strong> ask another Super Admin to reset it.</li>
</ul>
<p style="color:#596f89;font-size:13px;margin:0 0 16px">Once signed in, anyone can change their own password from <strong>Password Reset</strong> in the menu.</p>
<p style="margin:0;font-size:13px"><a href="login.php" style="color:#2459ba;font-weight:600">Company sign in</a> · <a href="super_admin_login.php" style="color:#2459ba;font-weight:600">Super Admin sign in</a></p>
</main></body></html>
