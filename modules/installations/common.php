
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

// Validate the logged-in account.
sf_current_user($pdo);

/*
|--------------------------------------------------------------------------
| Output and Navigation Helpers
|--------------------------------------------------------------------------
*/

if (!function_exists('ins_e')) {
function ins_e($value): string {
return htmlspecialchars(
(string)($value ?? ''),
ENT_QUOTES,
'UTF-8'
);
}
}

if (!function_exists('ins_redirect')) {
function ins_redirect(string $url): void {
header('Location: ' . $url);
exit;
}
}

/*
|--------------------------------------------------------------------------
| Flash Messages
|--------------------------------------------------------------------------
*/

if (!function_exists('ins_flash')) {
function ins_flash(string $type, string $message): void {
$_SESSION['installation_flash'] = [
'type' => $type,
'message' => $message
];
}
}

if (!function_exists('ins_get_flash')) {
function ins_get_flash(): ?array {
$flash = $_SESSION['installation_flash'] ?? null;

unset($_SESSION['installation_flash']);

return is_array($flash) ? $flash : null;
}
}

/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
*/

if (!function_exists('ins_csrf_token')) {
function ins_csrf_token(): string {
if (empty($_SESSION['installation_csrf'])) {
$_SESSION['installation_csrf'] = bin2hex(
random_bytes(32)
);
}

return $_SESSION['installation_csrf'];
}
}

if (!function_exists('ins_verify_csrf')) {
function ins_verify_csrf(): void {
$token = $_POST['csrf_token'] ?? '';

if (
!is_string($token) ||
empty($_SESSION['installation_csrf']) ||
!hash_equals($_SESSION['installation_csrf'], $token)
) {
http_response_code(419);
exit(
'Your security session expired. Refresh the page and try again.'
);
}
}
}

/*
|--------------------------------------------------------------------------
| Installation Reference
|--------------------------------------------------------------------------
*/

if (!function_exists('ins_reference')) {
function ins_reference(): string {
return 'INS-' . date('Ymd') . '-' .
strtoupper(bin2hex(random_bytes(3)));
}
}

/*
|--------------------------------------------------------------------------
| Formatting
|--------------------------------------------------------------------------
*/

if (!function_exists('ins_money')) {
function ins_money($amount): string {
return '$' . number_format((float)$amount, 2);
}
}

/*
|--------------------------------------------------------------------------
| Project Helper
|--------------------------------------------------------------------------
*/

if (!function_exists('ins_project')) {
function ins_project(PDO $pdo, int $projectId): ?array {
$stmt = $pdo->prepare("
SELECT
p.id,
p.project_code,
p.project_name,
p.project_status,
p.location,
p.system_capacity,
c.full_name AS customer_name
FROM projects p
INNER JOIN customers c ON c.id = p.customer_id
WHERE p.id = ?
LIMIT 1
");

$stmt->execute([$projectId]);

return $stmt->fetch() ?: null;
}
}

/*
|--------------------------------------------------------------------------
| Installation Activity History
|--------------------------------------------------------------------------
*/

if (!function_exists('ins_log')) {
function ins_log(
PDO $pdo,
int $installationId,
int $progress,
string $title,
string $description = ''
): void {
$stmt = $pdo->prepare("
INSERT INTO installation_progress_logs (
installation_id,
progress_percent,
update_title,
update_description,
recorded_by
) VALUES (?, ?, ?, ?, ?)
");

$stmt->execute([
$installationId,
$progress,
$title,
$description !== '' ? $description : null,
$_SESSION['user_id'] ?? null
]);
}
}

/*
|--------------------------------------------------------------------------
| Checklist Progress Calculation
|--------------------------------------------------------------------------
*/

if (!function_exists('ins_recalculate_progress')) {
function ins_recalculate_progress(
PDO $pdo,
int $installationId
): int {
$stmt = $pdo->prepare("
SELECT
COUNT(*) AS total_tasks,
SUM(
CASE
WHEN task_status = 'completed' THEN 1
ELSE 0
END
) AS completed_tasks
FROM installation_checklist
WHERE installation_id = ?
AND task_status <> 'not_applicable'
");

$stmt->execute([$installationId]);

$row = $stmt->fetch() ?: [
'total_tasks' => 0,
'completed_tasks' => 0
];

$total = (int)$row['total_tasks'];
$completed = (int)$row['completed_tasks'];

$percent = $total > 0
? (int)round(($completed / $total) * 100)
: 0;

$update = $pdo->prepare("
UPDATE installation_jobs
SET progress_percent = ?, updated_at = NOW()
WHERE id = ?
");

$update->execute([$percent, $installationId]);

return $percent;
}
}

/*
|--------------------------------------------------------------------------
| Installation Existence Check
|--------------------------------------------------------------------------
*/

if (!function_exists('ins_installation_exists')) {
function ins_installation_exists(
PDO $pdo,
int $id
): bool {
$stmt = $pdo->prepare("
SELECT id
FROM installation_jobs
WHERE id = ?
LIMIT 1
");

$stmt->execute([$id]);

return (bool)$stmt->fetchColumn();
}
}
