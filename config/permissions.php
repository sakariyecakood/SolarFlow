
<?php
/**
 * SolarFlow Central Permission System
 * File: config/permissions.php
 */

if (session_status() === PHP_SESSION_NONE) {
session_start();
}

require_once __DIR__ . '/database.php';

/**
 * Get the current authenticated user.
 * Refreshes role and account status from database.
 */
if (!function_exists('sf_current_user')) {
function sf_current_user(PDO $pdo): ?array
{
$userId = $_SESSION['user_id'] ?? null;

if (!$userId || !is_numeric($userId)) {
return null;
}

$stmt = $pdo->prepare("
SELECT
id,
full_name,
username,
role_id,
preferred_language,
account_status
FROM users
WHERE id = ?
LIMIT 1
");

$stmt->execute([(int)$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user || $user['account_status'] !== 'active') {
$_SESSION = [];

if (ini_get('session.use_cookies')) {
$params = session_get_cookie_params();

setcookie(
session_name(),
'',
time() - 42000,
$params['path'],
$params['domain'],
$params['secure'],
$params['httponly']
);
}

session_destroy();

header('Location: /solarflow_native/auth/login.php');
exit;
}

$_SESSION['user_id'] = (int)$user['id'];
$_SESSION['full_name'] = $user['full_name'];
$_SESSION['username'] = $user['username'];
$_SESSION['role_id'] = (int)$user['role_id'];
$_SESSION['preferred_language'] =
$user['preferred_language'] ?? 'en';

return $user;
}
}

/**
 * Check whether current user has a permission.
 */
if (!function_exists('sf_can')) {
function sf_can(PDO $pdo, string $permissionKey): bool
{
$user = sf_current_user($pdo);

if (!$user) {
return false;
}

// Super Admin has full system access.
if ((int)$user['role_id'] === 1) {
return true;
}

$stmt = $pdo->prepare("
SELECT 1
FROM role_permissions rp
INNER JOIN permissions p
ON p.id = rp.permission_id
WHERE rp.role_id = ?
AND p.permission_key = ?
LIMIT 1
");

$stmt->execute([
(int)$user['role_id'],
$permissionKey
]);

return (bool)$stmt->fetchColumn();
}
}

/**
 * Require a permission before accessing a page/action.
 */
if (!function_exists('sf_require_permission')) {
function sf_require_permission(
PDO $pdo,
string $permissionKey
): void {

$user = sf_current_user($pdo);

if (!$user) {
header('Location: /solarflow_native/auth/login.php');
exit;
}

if (!sf_can($pdo, $permissionKey)) {
http_response_code(403);

$language = $user['preferred_language'] ?? 'en';

$title = $language === 'so'
? 'Gelitaan lama oggola'
: 'Access Denied';

$message = $language === 'so'
? 'Ma lihid oggolaanshaha aad boggan ku geli lahayd. La xiriir maamulka shirkadda.'
: 'You do not have permission to access this page. Contact your administrator.';

echo '<!DOCTYPE html>
<html lang="' . htmlspecialchars($language) . '">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>' . htmlspecialchars($title) . '</title>
<style>
body {
margin: 0;
min-height: 100vh;
display: grid;
place-items: center;
background: #f3f6fa;
font-family: Arial, sans-serif;
}
.card {
max-width: 430px;
margin: 20px;
padding: 35px;
background: white;
border-radius: 14px;
text-align: center;
box-shadow: 0 8px 30px rgba(0,0,0,.08);
}
h1 { color: #b42318; }
p { color: #475467; line-height: 1.7; }
a {
display: inline-block;
margin-top: 15px;
padding: 12px 22px;
background: #176b45;
color: white;
text-decoration: none;
border-radius: 7px;
}
</style>
</head>
<body>
<div class="card">
<h1>' . htmlspecialchars($title) . '</h1>
<p>' . htmlspecialchars($message) . '</p>
<a href="/solarflow_native/index.php">Dashboard</a>
</div>
</body>
</html>';

exit;
}
}
}
