
<?php

/*
|--------------------------------------------------------------------------
| SolarFlow - Project Material Returns Shared Bootstrap
|--------------------------------------------------------------------------
| Reuse the Materials module authentication, database and RBAC system.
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
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Safe Output
|--------------------------------------------------------------------------
*/

function pmr_e($value): string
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

function pmr_redirect(string $url): void
{
header('Location: ' . $url);
exit;
}

/*
|--------------------------------------------------------------------------
| Flash Messages
|--------------------------------------------------------------------------
*/

function pmr_flash(string $type, string $message): void
{
$_SESSION['pmr_flash'] = [
'type' => $type,
'message' => $message
];
}

function pmr_get_flash(): ?array
{
$flash = $_SESSION['pmr_flash'] ?? null;

unset($_SESSION['pmr_flash']);

return is_array($flash) ? $flash : null;
}

/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
*/

function pmr_csrf_token(): string
{
if (
empty($_SESSION['pmr_csrf']) ||
!is_string($_SESSION['pmr_csrf'])
) {
$_SESSION['pmr_csrf'] = bin2hex(random_bytes(32));
}

return $_SESSION['pmr_csrf'];
}

function pmr_verify_csrf(): void
{
$token = $_POST['csrf_token'] ?? '';

if (
!is_string($token) ||
empty($_SESSION['pmr_csrf']) ||
!is_string($_SESSION['pmr_csrf']) ||
!hash_equals($_SESSION['pmr_csrf'], $token)
) {
throw new RuntimeException(
'Security token is invalid. Refresh the page and try again.'
);
}
}

/*
|--------------------------------------------------------------------------
| Project Lookup
|--------------------------------------------------------------------------
*/

function pmr_project(PDO $pdo, int $projectId): array
{
if ($projectId < 1) {
throw new InvalidArgumentException('Invalid project ID.');
}

$stmt = $pdo->prepare(
"SELECT
id,
project_code,
project_name,
project_status
FROM projects
WHERE id = ?
LIMIT 1"
);

$stmt->execute([$projectId]);

$project = $stmt->fetch();

if (!$project) {
throw new RuntimeException('Project not found.');
}

return $project;
}

/*
|--------------------------------------------------------------------------
| Currency Formatting
|--------------------------------------------------------------------------
*/

function pmr_money($amount): string
{
return '$' . number_format((float)$amount, 2);
}

/*
|--------------------------------------------------------------------------
| Return Reference Number
|--------------------------------------------------------------------------
*/

function pmr_reference(): string
{
return 'RET-' . date('Ymd') . '-' .
strtoupper(bin2hex(random_bytes(4)));
}
