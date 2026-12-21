
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'maintenance.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
mt_redirect('index.php');
}

mt_verify_csrf();

$assignmentId = filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT);
$jobId = filter_input(INPUT_POST, 'maintenance_id', FILTER_VALIDATE_INT);

if (
!$assignmentId || $assignmentId < 1 ||
!$jobId || $jobId < 1
) {
mt_flash('error', 'Invalid assignment.');
mt_redirect('index.php');
}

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

if (in_array($job['job_status'], ['completed', 'cancelled'], true)) {
throw new RuntimeException(
'Assignments cannot be changed on a completed or cancelled work order.'
);
}

/*
|--------------------------------------------------------------------------
| Lock Assignment
|--------------------------------------------------------------------------
*/

$assignmentStmt = $pdo->prepare(
"SELECT id, employee_id, assignment_status
FROM maintenance_assignments
WHERE id = ?
AND maintenance_id = ?
LIMIT 1
FOR UPDATE"
);

$assignmentStmt->execute([$assignmentId, $jobId]);
$assignment = $assignmentStmt->fetch();

if (!$assignment) {
throw new RuntimeException('Assignment not found.');
}

if ($assignment['assignment_status'] === 'removed') {

$pdo->commit();

mt_flash(
'success',
'This technician assignment was already removed. No changes were made.'
);

mt_redirect('view.php?id=' . $jobId);
}

/*
|--------------------------------------------------------------------------
| Mark Assignment as Removed
|--------------------------------------------------------------------------
*/

$update = $pdo->prepare(
"UPDATE maintenance_assignments
SET assignment_status = 'removed'
WHERE id = ?
AND maintenance_id = ?"
);

$update->execute([
$assignmentId,
$jobId
]);

/*
|--------------------------------------------------------------------------
| Record Service History
|--------------------------------------------------------------------------
*/

mt_log(
$pdo,
$jobId,
'Technician removed',
'Assignment ID ' . $assignmentId .
' for employee ID ' . $assignment['employee_id'] .
' marked as removed.'
);

$pdo->commit();

mt_flash(
'success',
'Technician assignment removed successfully.'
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
'Maintenance remove assignment error: ' . $e->getMessage()
);

mt_flash(
'error',
'Unable to remove technician assignment. Please try again.'
);
}

mt_redirect('view.php?id=' . $jobId);
