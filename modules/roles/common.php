
<?php

require_once __DIR__ . '/../../config/permissions.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
exit('Database connection is not available.');
}

sf_require_permission($pdo, 'roles.manage');

/*
|--------------------------------------------------------------------------
| Language
|--------------------------------------------------------------------------
*/

$currentUser = sf_current_user($pdo);
$lang = $currentUser['preferred_language'] ?? 'en';
$isSomali = ($lang === 'so');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function role_h($value)
{
return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function role_text($english, $somali)
{
global $isSomali;
return $isSomali ? $somali : $english;
}

function role_redirect($url)
{
header('Location: ' . $url);
exit;
}

function role_csrf_token()
{
if (empty($_SESSION['roles_csrf'])) {
$_SESSION['roles_csrf'] = bin2hex(random_bytes(32));
}

return $_SESSION['roles_csrf'];
}

function role_verify_csrf($token)
{
return is_string($token)
&& isset($_SESSION['roles_csrf'])
&& hash_equals($_SESSION['roles_csrf'], $token);
}

function role_flash($type, $message)
{
$_SESSION['roles_flash'] = [
'type' => $type,
'message' => $message
];
}

function role_take_flash()
{
$flash = $_SESSION['roles_flash'] ?? null;
unset($_SESSION['roles_flash']);

return $flash;
}

/*
|--------------------------------------------------------------------------
| Page Header
|--------------------------------------------------------------------------
*/

function role_header($title)
{
global $isSomali;

$dashboardUrl = '/solarflow_native/dashboard.php';

echo '<!DOCTYPE html>
<html lang="' . ($isSomali ? 'so' : 'en') . '">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>' . role_h($title) . ' - SolarFlow</title>

<style>
* {
box-sizing: border-box;
}

body {
margin: 0;
padding: 25px;
background: #f4f7fb;
color: #1e293b;
font-family: Arial, sans-serif;
}

.container {
max-width: 1100px;
margin: 0 auto;
}

.topbar {
display: flex;
justify-content: space-between;
align-items: center;
flex-wrap: wrap;
gap: 15px;
margin-bottom: 25px;
}

h1 {
margin: 0;
font-size: 25px;
}

.subtitle {
color: #64748b;
margin-top: 7px;
}

.card {
background: #fff;
padding: 22px;
border-radius: 12px;
border: 1px solid #e2e8f0;
margin-bottom: 20px;
}

.btn {
display: inline-block;
padding: 10px 16px;
border: 0;
border-radius: 7px;
background: #2563eb;
color: #fff;
text-decoration: none;
cursor: pointer;
font-size: 14px;
}

.btn-secondary {
background: #64748b;
}

.btn-danger {
background: #dc2626;
}

input, textarea, select {
width: 100%;
padding: 11px;
border: 1px solid #cbd5e1;
border-radius: 7px;
font-size: 14px;
margin-top: 7px;
}

label {
display: block;
font-weight: 600;
margin-top: 17px;
}

table {
width: 100%;
border-collapse: collapse;
}

th, td {
padding: 13px;
border-bottom: 1px solid #e2e8f0;
text-align: left;
}

th {
background: #f8fafc;
color: #475569;
}

.badge {
display: inline-block;
padding: 5px 9px;
border-radius: 20px;
background: #e0f2fe;
color: #075985;
font-size: 12px;
}

.alert {
padding: 13px;
border-radius: 8px;
margin-bottom: 18px;
}

.success {
background: #dcfce7;
color: #166534;
}

.error {
background: #fee2e2;
color: #991b1b;
}

.permission-grid {
display: grid;
grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
gap: 10px;
margin-top: 15px;
}

.permission-item {
padding: 12px;
border: 1px solid #e2e8f0;
border-radius: 8px;
background: #f8fafc;
}

.permission-item label {
display: flex;
align-items: center;
gap: 9px;
margin: 0;
font-weight: normal;
cursor: pointer;
}

.permission-item input {
width: auto;
margin: 0;
}

.actions {
display: flex;
gap: 8px;
flex-wrap: wrap;
}

@media(max-width: 650px) {
body {
padding: 12px;
}

.table-wrap {
overflow-x: auto;
}
}
</style>
</head>
<body>
<div class="container">

<div class="topbar">
<div>
<h1>' . role_h($title) . '</h1>
<div class="subtitle">SolarFlow - ' .
($isSomali ? 'Maamulka Doorarka iyo Awoodaha' : 'Role & Permission Management') .
'</div>
</div>

<a class="btn btn-secondary" href="' . $dashboardUrl . '">' .
($isSomali ? 'Dashboard-ka' : 'Dashboard') .
'</a>
</div>';
}

/*
|--------------------------------------------------------------------------
| Page Footer
|--------------------------------------------------------------------------
*/

function role_footer()
{
echo '
</div>
</body>
</html>';
}

/*
|--------------------------------------------------------------------------
| Flash Messages
|--------------------------------------------------------------------------
*/

function role_show_flash()
{
$flash = role_take_flash();

if (!$flash) {
return;
}

echo '<div class="alert ' .
($flash['type'] === 'success' ? 'success' : 'error') .
'">' . role_h($flash['message']) . '</div>';
}
