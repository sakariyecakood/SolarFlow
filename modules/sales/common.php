
<?php

if (session_status() === PHP_SESSION_NONE) {
session_start();
}

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['user_id'])) {
header("Location: ../../auth/login.php");
exit;
}

/*
|--------------------------------------------------------------------------
| Database
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../config/database.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
error_log('SolarFlow Sales: PDO connection unavailable.');
http_response_code(500);
exit('Database connection is unavailable.');
}

/*
|--------------------------------------------------------------------------
| RBAC
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../config/permissions.php';

sf_current_user($pdo);
sf_require_permission($pdo, 'sales.view');

/*
|--------------------------------------------------------------------------
| Safe HTML Output
|--------------------------------------------------------------------------
*/

if (!function_exists('se')) {
function se($value): string
{
if (is_array($value)) {
$value = json_encode(
$value,
JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR
) ?: '';
}

if (is_object($value)) {
$value = '[Object]';
}

return htmlspecialchars(
(string)($value ?? ''),
ENT_QUOTES,
'UTF-8'
);
}
}

/*
|--------------------------------------------------------------------------
| CSRF
|--------------------------------------------------------------------------
*/

function salesCsrfToken(): string
{
if (
!isset($_SESSION['sales_csrf_token']) ||
!is_string($_SESSION['sales_csrf_token']) ||
strlen($_SESSION['sales_csrf_token']) !== 64
) {
$_SESSION['sales_csrf_token'] = bin2hex(random_bytes(32));
}

return $_SESSION['sales_csrf_token'];
}

function verifySalesCsrf(?string $submittedToken = null): bool
{
if ($submittedToken === null) {
$submittedToken = $_POST['csrf_token'] ?? '';
}

$sessionToken = $_SESSION['sales_csrf_token'] ?? '';

if (
!is_string($submittedToken) ||
!is_string($sessionToken) ||
$sessionToken === '' ||
!hash_equals($sessionToken, $submittedToken)
) {
return false;
}

return true;
}

/*
|--------------------------------------------------------------------------
| Flash Messages
|--------------------------------------------------------------------------
*/

function salesFlash(string $type, string $message): void
{
$_SESSION['sales_flash'] = [
'type' => $type,
'message' => $message
];
}

function getSalesFlash(): ?array
{
if (empty($_SESSION['sales_flash'])) {
return null;
}

$flash = $_SESSION['sales_flash'];
unset($_SESSION['sales_flash']);

return $flash;
}

/*
|--------------------------------------------------------------------------
| Redirect
|--------------------------------------------------------------------------
*/

function salesRedirect(string $url): void
{
header('Location: ' . $url);
exit;
}

/*
|--------------------------------------------------------------------------
| Sales Number
|--------------------------------------------------------------------------
*/

function generateSalesNumber(): string
{
return 'SAL-' . date('Ymd') . '-' .
strtoupper(bin2hex(random_bytes(3)));
}

/*
|--------------------------------------------------------------------------
| Payment Number
|--------------------------------------------------------------------------
*/

function generateSalesPaymentNumber(): string
{
return 'SPAY-' . date('Ymd') . '-' .
strtoupper(bin2hex(random_bytes(3)));
}
