
<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
session_start();
}

if (empty($_SESSION['user_id'])) {
header('Location: ../../auth/login.php');
exit;
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/permissions.php';

if (!isset($pdo) || !$pdo instanceof PDO) {
http_response_code(500);
exit('Database connection error.');
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

sf_current_user($pdo);

/*
|--------------------------------------------------------------------------
| Permissions
|--------------------------------------------------------------------------
*/

function projectCan(string $key): bool
{
global $pdo;
return sf_can($pdo, $key);
}

function projectRequire(string $key): void
{
global $pdo;
sf_require_permission($pdo, $key);
}

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function projectEscape(mixed $v): string
{
return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function projectRedirect(string $url): never
{
header('Location: ' . $url);
exit;
}

/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
*/

function projectCsrfToken(): string
{
if (empty($_SESSION['project_csrf'])) {
$_SESSION['project_csrf'] = bin2hex(random_bytes(32));
}

return $_SESSION['project_csrf'];
}

function projectVerifyCsrf(?string $token): void
{
$saved = $_SESSION['project_csrf'] ?? '';

if (
!is_string($token) ||
!is_string($saved) ||
$saved === '' ||
!hash_equals($saved, $token)
) {
http_response_code(403);
exit('CSRF validation failed. Refresh and try again.');
}
}

/*
|--------------------------------------------------------------------------
| Flash Messages
|--------------------------------------------------------------------------
*/

function projectFlash(string $type, string $message): void
{
$_SESSION['project_flash'] = compact('type', 'message');
}

function projectGetFlash(): ?array
{
$v = $_SESSION['project_flash'] ?? null;
unset($_SESSION['project_flash']);

return is_array($v) ? $v : null;
}

/*
|--------------------------------------------------------------------------
| Get Project
|--------------------------------------------------------------------------
*/

function projectGetById(PDO $pdo, int $id): ?array
{
$sql = "
SELECT
p.*,
c.full_name AS customer_name,
c.phone AS customer_phone,
c.email AS customer_email,
c.address AS customer_address
FROM projects p
LEFT JOIN customers c ON c.id = p.customer_id
WHERE p.id = ?
LIMIT 1
";

$q = $pdo->prepare($sql);
$q->execute([$id]);

$r = $q->fetch();

return $r ?: null;
}

/*
|--------------------------------------------------------------------------
| Formatting
|--------------------------------------------------------------------------
*/

function projectMoney(mixed $v): string
{
return '$' . number_format((float)($v ?? 0), 2);
}

function projectStatuses(): array
{
return [
'planning',
'in_progress',
'completed',
'on_hold',
'cancelled'
];
}

/*
|--------------------------------------------------------------------------
| Page Layout
|--------------------------------------------------------------------------
*/

function projectLayoutStart(string $title): void
{
echo '<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>' . projectEscape($title) . '</title>

<style>
body {
font: 15px Arial, sans-serif;
background: #f4f6f8;
color: #17212b;
margin: 0;
}

.wrap {
max-width: 1150px;
margin: 30px auto;
padding: 0 16px;
}

.card {
background: #fff;
border: 1px solid #e1e6eb;
border-radius: 12px;
padding: 20px;
margin: 14px 0;
}

.top {
display: flex;
gap: 12px;
align-items: center;
justify-content: space-between;
flex-wrap: wrap;
}

a.btn, button.btn {
display: inline-block;
padding: 9px 13px;
border: 0;
border-radius: 7px;
background: #155eef;
color: #fff;
text-decoration: none;
cursor: pointer;
}

a.muted {
background: #52606d;
}

a.danger, button.danger {
background: #b42318;
}

.muted-text {
color: #667085;
}

table {
width: 100%;
border-collapse: collapse;
}

th, td {
text-align: left;
padding: 11px;
border-bottom: 1px solid #eaecf0;
vertical-align: top;
}

input, select, textarea {
box-sizing: border-box;
width: 100%;
padding: 10px;
border: 1px solid #cfd6dd;
border-radius: 7px;
margin: 5px 0 14px;
}

label {
font-weight: 600;
}

.grid {
display: grid;
grid-template-columns: repeat(2, minmax(0, 1fr));
gap: 14px;
}

.alert {
padding: 12px;
border-radius: 8px;
background: #ecfdf3;
margin: 12px 0;
}

.actions {
display: flex;
gap: 7px;
flex-wrap: wrap;
}

.tag {
padding: 4px 8px;
background: #eef2f6;
border-radius: 20px;
font-size: 12px;
}

@media(max-width:700px) {
.grid {
    grid-template-columns: 1fr;
}

table {
    font-size: 13px;
}
}
</style>
</head>

<body>
<main class="wrap">
<div class="top">
<h1>' . projectEscape($title) . '</h1>
<a class="btn muted" href="../../index.php">Dashboard</a>
</div>';
}

function projectLayoutEnd(): void
{
echo '</main></body></html>';
}
