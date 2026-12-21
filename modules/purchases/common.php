
<?php

if (session_status() === PHP_SESSION_NONE) {
session_start();
}

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/

if (empty($_SESSION["user_id"])) {
header("Location: ../../auth/login.php");
exit;
}

/*
|--------------------------------------------------------------------------
| Database Connection
|--------------------------------------------------------------------------
*/

require_once __DIR__ . "/../../config/database.php";

if (!isset($pdo) || !($pdo instanceof PDO)) {
error_log("SolarFlow Purchases: Database connection unavailable.");
http_response_code(500);
exit("Database connection error.");
}

/*
|--------------------------------------------------------------------------
| Role-Based Access Control
|--------------------------------------------------------------------------
*/

require_once __DIR__ . "/../../config/permissions.php";

sf_current_user($pdo);
sf_require_permission($pdo, "purchases.view");

/*
|--------------------------------------------------------------------------
| HTML Escape
|--------------------------------------------------------------------------
*/

function pe($value): string
{
return htmlspecialchars(
(string) $value,
ENT_QUOTES,
"UTF-8"
);
}

/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
*/

function purchaseCsrfToken(): string
{
if (empty($_SESSION["purchase_csrf"])) {
$_SESSION["purchase_csrf"] = bin2hex(random_bytes(32));
}

return $_SESSION["purchase_csrf"];
}

function verifyPurchaseCsrf(): void
{
$token = $_POST["csrf_token"] ?? "";

if (
!is_string($token) ||
!hash_equals(purchaseCsrfToken(), $token)
) {
http_response_code(403);
exit("Invalid security token. Please go back and try again.");
}
}

/*
|--------------------------------------------------------------------------
| Flash Messages
|--------------------------------------------------------------------------
*/

function purchaseFlash(string $type, string $message): void
{
$_SESSION["purchase_" . $type] = $message;
}

/*
|--------------------------------------------------------------------------
| Redirect
|--------------------------------------------------------------------------
*/

function purchaseRedirect(string $url): void
{
header("Location: " . $url);
exit;
}

/*
|--------------------------------------------------------------------------
| Purchase Number
|--------------------------------------------------------------------------
*/

function purchaseNumber(): string
{
return "PUR-" . date("Ymd") . "-" .
strtoupper(bin2hex(random_bytes(3)));
}
