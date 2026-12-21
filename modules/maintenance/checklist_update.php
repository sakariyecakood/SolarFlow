
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'maintenance.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
mt_redirect('index.php');
}

mt_verify_csrf();

$taskId = filter_input(INPUT_POST, 'task_id', FILTER_VALIDATE_INT);
$jobId = filter_input(INPUT_POST, 'maintenance_id', FILTER_VALIDATE_INT);

$status = $_POST['task_status'] ?? '';

$allowed = [
'pending',
'in_progress',
'completed',
'not_applicable'
];

if (
!$taskId || $taskId < 1 ||
!$jobId || $jobId < 1 ||
!in_array($status, $allowed, true)
) {
mt_flash('error', 'Invalid checklist update.');
mt_redirect('index.php');
}

$notes = trim((string)($_POST['notes'] ?? ''));

if (mb_strlen($notes) > 10000) {
mt_flash('error', 'Checklist notes are too long.');
mt_redirect('view.php?id=' . $jobId);
}

$notes = $notes !== '' ? $notes : null;

try {

$pdo->beginTransaction();

/*
|--------------------------------------------------------------------------
| Lock Work Order
|--------------------------------------------------------------------------
*/

$jobStmt = $pdo->prepare(
"SELECT id, job_status
FROM maintenance_jobs
WHERE id = ?
LIMIT 1
FOR UPDATE"
);

$jobStmt->execute([$jobId]);
$job = $jobStmt->fetch();

if (!$job) {
throw new RuntimeException('Maintenance work order not found.');
}

/*
|--------------------------------------------------------------------------
| Protect Final Work Order States
|--------------------------------------------------------------------------
*/

if (in_array($job['job_status'], ['completed', 'cancelled'], true)) {
throw new RuntimeException(
'This work order is completed or cancelled. Its checklist cannot be changed.'
);
}

/*
|--------------------------------------------------------------------------
| Lock Checklist Task
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
"SELECT id, task_status, notes, completed_at, completed_by
FROM maintenance_checklist
WHERE id = ?
AND maintenance_id = ?
LIMIT 1
FOR UPDATE"
);

$stmt->execute([$taskId, $jobId]);
$task = $stmt->fetch();

if (!$task) {
throw new RuntimeException('Checklist task not found.');
}

/*
|--------------------------------------------------------------------------
| Detect Actual Changes
|--------------------------------------------------------------------------
*/

$changed =
$task['task_status'] !== $status ||
($task['notes'] ?? null) !== $notes;

if (!$changed) {

$pdo->commit();

mt_flash(
'success',
'No changes detected. The service history was not changed.'
);

mt_redirect('view.php?id=' . $jobId);
}

/*
|--------------------------------------------------------------------------
| Update Checklist
|--------------------------------------------------------------------------
*/

$done = in_array($status, ['completed', 'not_applicable'], true);

$completedAt = $done
? ($task['completed_at'] ?: date('Y-m-d H:i:s'))
: null;

$completedBy = $done
? ($task['completed_by'] ?: ($_SESSION['user_id'] ?? null))
: null;

$update = $pdo->prepare(
"UPDATE maintenance_checklist
SET
task_status = ?,
notes = ?,
completed_at = ?,
completed_by = ?
WHERE id = ?
AND maintenance_id = ?"
);

$update->execute([
$status,
$notes,
$completedAt,
$completedBy,
$taskId,
$jobId
]);

/*
|--------------------------------------------------------------------------
| Recalculate Progress
|--------------------------------------------------------------------------
*/

$progressQuery = $pdo->prepare(
"SELECT
COUNT(*) AS total_tasks,
COALESCE(SUM(
CASE
WHEN task_status = 'completed' THEN 1
ELSE 0
END
), 0) AS completed_tasks,
COALESCE(SUM(
CASE
WHEN task_status <> 'not_applicable' THEN 1
ELSE 0
END
), 0) AS applicable_tasks
FROM maintenance_checklist
WHERE maintenance_id = ?"
);

$progressQuery->execute([$jobId]);
$progressData = $progressQuery->fetch();

$applicable = (int)($progressData['applicable_tasks'] ?? 0);
$completed = (int)($progressData['completed_tasks'] ?? 0);

$progress = $applicable > 0
? (int)round(($completed / $applicable) * 100)
: 100;

/*
|--------------------------------------------------------------------------
| Update Work Order Status
|--------------------------------------------------------------------------
*/

if (in_array($status, ['in_progress', 'completed'], true)) {

$jobUpdate = $pdo->prepare(
"UPDATE maintenance_jobs
SET
job_status = CASE
WHEN job_status IN ('requested', 'scheduled')
THEN 'in_progress'
ELSE job_status
END,
started_at = COALESCE(started_at, NOW()),
updated_at = NOW()
WHERE id = ?"
);

$jobUpdate->execute([$jobId]);

} else {

$jobUpdate = $pdo->prepare(
"UPDATE maintenance_jobs
SET updated_at = NOW()
WHERE id = ?"
);

$jobUpdate->execute([$jobId]);
}

/*
|--------------------------------------------------------------------------
| Record Service History
|--------------------------------------------------------------------------
*/

$description =
'Task #' . $taskId .
' (' . $task['task_status'] . ' → ' . $status . ')' .
'. Checklist progress: ' . $progress . '%.' .
($notes ? ' Notes: ' . $notes : '');

mt_log(
$pdo,
$jobId,
'Checklist updated',
$description
);

$pdo->commit();

mt_flash(
'success',
'Checklist task saved successfully.'
);

} catch (RuntimeException $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

mt_flash('error', $e->getMessage());

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log(
'Maintenance checklist error: ' . $e->getMessage()
);

mt_flash(
'error',
'Unable to save checklist task. Please try again.'
);
}

mt_redirect('view.php?id=' . $jobId);
