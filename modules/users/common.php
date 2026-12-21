<?php
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../../config/permissions.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    throw new RuntimeException('Database connection is not available.');
}

sf_require_permission($pdo, 'users.manage');

function ua_h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function ua_redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}
function ua_csrf_token(): string {
    if (empty($_SESSION['ua_csrf'])) {
        $_SESSION['ua_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['ua_csrf'];
}
function ua_verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['ua_csrf'] ?? '', $token)) {
        http_response_code(419);
        exit('Your session expired. Please go back and try again.');
    }
}
function ua_flash(string $message, string $type = 'success'): void {
    $_SESSION['ua_flash'] = ['message' => $message, 'type' => $type];
}
function ua_take_flash(): ?array {
    $flash = $_SESSION['ua_flash'] ?? null;
    unset($_SESSION['ua_flash']);
    return $flash;
}
function ua_header(string $title): void {
    $flash = ua_take_flash();
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.ua_h($title).' - SolarFlow</title><style>
    *{box-sizing:border-box}body{margin:0;background:#f4f7fb;color:#172b4d;font:15px Arial,sans-serif}.wrap{max-width:1150px;margin:35px auto;padding:0 18px}.top{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}.card{background:#fff;border:1px solid #e4eaf1;border-radius:12px;padding:22px;margin-top:18px;box-shadow:0 3px 14px #172b4d0a}h1{font-size:25px;margin:0 0 7px}p.muted{color:#667085;margin:0}.btn{display:inline-block;background:#176b45;color:white;padding:10px 15px;border-radius:7px;text-decoration:none;border:0;cursor:pointer;font-weight:600}.btn.secondary{background:#475467}.btn.danger{background:#b42318}.btn.small{padding:7px 10px;font-size:13px}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:12px 10px;border-bottom:1px solid #edf0f4;vertical-align:top}th{color:#667085;font-size:12px;text-transform:uppercase}label{display:block;font-weight:600;margin:15px 0 6px}input,select{width:100%;padding:11px;border:1px solid #cfd7e3;border-radius:7px;font:inherit;background:white}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 18px}.actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.notice{padding:12px 15px;border-radius:8px;margin:15px 0;background:#ecfdf3;color:#067647}.notice.error{background:#fef3f2;color:#b42318}.badge{padding:4px 8px;border-radius:20px;background:#ecfdf3;color:#067647;font-size:12px}.badge.off{background:#f2f4f7;color:#475467}@media(max-width:700px){.grid{grid-template-columns:1fr}.tablewrap{overflow:auto}}
    </style></head><body><main class="wrap"><div class="top"><div><h1>'.ua_h($title).'</h1><p class="muted">SolarFlow User Account Management</p></div><div class="actions"><a class="btn secondary" href="../../index.php">Dashboard</a><a class="btn secondary" href="index.php">User Accounts</a></div></div>';
    if ($flash) echo '<div class="notice '.($flash['type']==='error'?'error':'').'">'.ua_h($flash['message']).'</div>';
}
function ua_footer(): void { echo '</main></body></html>'; }
