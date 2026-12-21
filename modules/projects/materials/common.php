
<?php

/*
|--------------------------------------------------------------------------
| SolarFlow Project Materials - Shared Bootstrap
|--------------------------------------------------------------------------
| Reuse the main Projects authentication, database and RBAC system.
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../common.php';

/*
|--------------------------------------------------------------------------
| Database Validation
|--------------------------------------------------------------------------
*/

if (!isset($pdo) || !$pdo instanceof PDO) {
http_response_code(500);
exit('Database connection error.');
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/*
|--------------------------------------------------------------------------
| Safe Output
|--------------------------------------------------------------------------
*/

if (!function_exists('pm_e')) {
function pm_e($value): string
{
return htmlspecialchars(
(string) ($value ?? ''),
ENT_QUOTES,
'UTF-8'
);
}
}

/*
|--------------------------------------------------------------------------
| Redirect
|--------------------------------------------------------------------------
*/

if (!function_exists('pm_redirect')) {
function pm_redirect(string $url): void
{
header('Location: ' . $url);
exit;
}
}

/*
|--------------------------------------------------------------------------
| Flash Messages
|--------------------------------------------------------------------------
*/

if (!function_exists('pm_flash')) {
function pm_flash(string $type, string $message): void
{
$_SESSION['pm_flash'] = [
'type' => $type,
'message' => $message
];
}
}

if (!function_exists('pm_get_flash')) {
function pm_get_flash(): ?array
{
if (!isset($_SESSION['pm_flash'])) {
return null;
}

$flash = $_SESSION['pm_flash'];

unset($_SESSION['pm_flash']);

return $flash;
}
}

/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
*/

if (!function_exists('pm_csrf_token')) {
function pm_csrf_token(): string
{
if (
empty($_SESSION['pm_csrf']) ||
!is_string($_SESSION['pm_csrf'])
) {
$_SESSION['pm_csrf'] = bin2hex(random_bytes(32));
}

return $_SESSION['pm_csrf'];
}
}

if (!function_exists('pm_verify_csrf')) {
function pm_verify_csrf(): void
{
$token = $_POST['csrf_token'] ?? '';

if (
!is_string($token) ||
empty($_SESSION['pm_csrf']) ||
!hash_equals($_SESSION['pm_csrf'], $token)
) {
http_response_code(403);
exit('Security validation failed. Please go back and try again.');
}
}
}

/*
|--------------------------------------------------------------------------
| Project Lookup
|--------------------------------------------------------------------------
*/

if (!function_exists('pm_get_project')) {
function pm_get_project(int $id): array
{
global $pdo;

if ($id < 1) {
http_response_code(400);
exit('Invalid project ID.');
}

$stmt = $pdo->prepare("
SELECT
    p.*,
    c.full_name AS customer_name
FROM projects p
INNER JOIN customers c
    ON c.id = p.customer_id
WHERE p.id = ?
LIMIT 1
");

$stmt->execute([$id]);

$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project) {
http_response_code(404);
exit('Project not found.');
}

return $project;
}
}

/*
|--------------------------------------------------------------------------
| Project ID
|--------------------------------------------------------------------------
*/

if (!function_exists('pm_project_id')) {
function pm_project_id(): int
{
$id = filter_input(
INPUT_GET,
'project_id',
FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
$id = filter_input(
    INPUT_POST,
    'project_id',
    FILTER_VALIDATE_INT
);
}

if (!$id || $id < 1) {
http_response_code(400);
exit('Invalid project ID.');
}

return (int) $id;
}
}

/*
|--------------------------------------------------------------------------
| Money Formatting
|--------------------------------------------------------------------------
*/

if (!function_exists('pm_money')) {
function pm_money($value): string
{
return '$' . number_format((float) $value, 2);
}
}
