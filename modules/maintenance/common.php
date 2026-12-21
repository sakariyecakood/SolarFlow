
<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
session_start();
}

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['user_id'])) {
header('Location: ../../auth/login.php');
exit;
}

/*
|--------------------------------------------------------------------------
| Database
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/permissions.php';

if (!isset($pdo) || !$pdo instanceof PDO) {
http_response_code(500);
exit('Database connection error.');
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Maintenance View Permission
|--------------------------------------------------------------------------
*/

sf_require_permission($pdo, 'maintenance.view');

/*
|--------------------------------------------------------------------------
| Escape Output
|--------------------------------------------------------------------------
*/

function mt_e($value): string
{
return htmlspecialchars(
(string)($value ?? ''),
ENT_QUOTES,
'UTF-8'
);
}

/*
|--------------------------------------------------------------------------
| Redirect
|--------------------------------------------------------------------------
*/

function mt_redirect(string $path): void
{
header('Location: ' . $path);
exit;
}

/*
|--------------------------------------------------------------------------
| Flash Messages
|--------------------------------------------------------------------------
*/

function mt_flash(string $type, string $message): void
{
$_SESSION['maintenance_flash'] = [
'type' => $type,
'message' => $message
];
}

function mt_get_flash(): ?array
{
$flash = $_SESSION['maintenance_flash'] ?? null;

unset($_SESSION['maintenance_flash']);

return $flash;
}

/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
*/

function mt_csrf_token(): string
{
if (empty($_SESSION['maintenance_csrf'])) {
$_SESSION['maintenance_csrf'] = bin2hex(random_bytes(32));
}

return $_SESSION['maintenance_csrf'];
}

function mt_verify_csrf(): void
{
$token = $_POST['csrf_token'] ?? '';

if (
!is_string($token) ||
empty($_SESSION['maintenance_csrf']) ||
!hash_equals($_SESSION['maintenance_csrf'], $token)
) {
http_response_code(419);
exit('Security token expired. Refresh the page and try again.');
}
}

/*
|--------------------------------------------------------------------------
| Maintenance Activity History
|--------------------------------------------------------------------------
*/

function mt_log(
PDO $pdo,
int $jobId,
string $title,
string $description = ''
): void {

$stmt = $pdo->prepare(
'INSERT INTO maintenance_service_logs
(maintenance_id, log_title, log_description, recorded_by)
VALUES (?, ?, ?, ?)'
);

$stmt->execute([
$jobId,
$title,
$description !== '' ? $description : null,
$_SESSION['user_id'] ?? null
]);
}

/*
|--------------------------------------------------------------------------
| Page Layout
|--------------------------------------------------------------------------
*/

function mt_layout_start(string $title): void
{
$flash = mt_get_flash();

echo '<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">';

echo '<title>' . mt_e($title) . ' - SolarFlow</title>';

echo '<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f6f9;color:#182230;font:15px Arial,sans-serif}
.wrap{max-width:1180px;margin:28px auto;padding:0 16px}
.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:20px}
h1{font-size:25px;margin:0 0 6px}
.muted{color:#667085}
.card{background:#fff;border:1px solid #e4e7ec;border-radius:12px;padding:18px;margin-bottom:16px}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}
.stat{font-size:25px;font-weight:700;margin-top:8px}
label{display:block;font-weight:600;margin:12px 0 6px}
input,select,textarea{width:100%;padding:10px 12px;border:1px solid #cfd4dc;border-radius:8px;font:inherit;background:#fff}
textarea{min-height:90px;resize:vertical}
.btn{display:inline-block;border:0;border-radius:8px;padding:10px 14px;background:#1769aa;color:#fff;text-decoration:none;font-weight:600;cursor:pointer}
.btn.secondary{background:#475467}
.btn.light{background:#eaf2f8;color:#17517d}
.btn.danger{background:#b42318}
table{width:100%;border-collapse:collapse}
th,td{text-align:left;padding:11px 9px;border-bottom:1px solid #eaecf0;vertical-align:top}
th{background:#f9fafb}
.flash{padding:12px;border-radius:8px;margin-bottom:14px;background:#ecfdf3;color:#027a48}
.flash.error{background:#fef3f2;color:#b42318}
.row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}
.pill{display:inline-block;padding:4px 8px;border-radius:20px;background:#eef2f6;font-size:12px}
@media(max-width:650px){
.row{grid-template-columns:1fr}
.table-scroll{overflow-x:auto}
table{min-width:700px}
}
</style>
</head>
<body>
<main class="wrap">';

echo '<div class="top">
<div>
<h1>' . mt_e($title) . '</h1>
<div class="muted">SolarFlow Maintenance Management</div>
</div>
<a class="btn secondary" href="index.php">Maintenance Home</a>
</div>';

if ($flash) {
$flashClass = ($flash['type'] ?? '') === 'error'
? ' error'
: '';

echo '<div class="flash' . $flashClass . '">'
. mt_e($flash['message'] ?? '')
. '</div>';
}
}

function mt_layout_end(): void
{
echo '</main></body></html>';
}
