
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'maintenance.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
mt_redirect('index.php');
}

mt_verify_csrf();

$jobId = filter_input(INPUT_POST, 'maintenance_id', FILTER_VALIDATE_INT);
$employeeId = filter_input(INPUT_POST, 'employee_id', FILTER_VALIDATE_INT);

$role = trim((string)($_POST['assignment_role'] ?? 'Technician'));

$allowedRoles = [
'Technician',
'Lead Technician',
'Electrician',
'Installer',
'Supervisor',
'Other'
];

if (!$jobId || $jobId < 1 || !$employeeId || $employeeId < 1) {
mt_flash('error', 'Please select a valid work order and employee.');
mt_redirect('index.php');
}

if (!in_array($role, $allowedRoles, true)) {
mt_flash('error', 'Invalid assignment role.');
mt_redirect('view.php?id=' . $jobId);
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
'Technicians cannot be assigned to a completed or cancelled work order.'
);
}

/*
|--------------------------------------------------------------------------
| Verify Active Employee
|--------------------------------------------------------------------------
*/

$employeeStmt = $pdo->prepare(
"SELECT id
FROM employees
WHERE id = ?
AND employment_status = 'active'
LIMIT 1
FOR UPDATE"
);

$employeeStmt->execute([$employeeId]);

if (!$employeeStmt->fetch()) {
throw new RuntimeException(
'Employee is not active or does not exist.'
);
}

/*
|--------------------------------------------------------------------------
| Prevent Duplicate Assignment
|--------------------------------------------------------------------------
*/

$duplicateStmt = $pdo->prepare(
"SELECT id
FROM maintenance_assignments
WHERE maintenance_id = ?
AND employee_id = ?
LIMIT 1"
);

$duplicateStmt->execute([$jobId, $employeeId]);

if ($duplicateStmt->fetch()) {
throw new RuntimeException(
'This employee is already assigned to this work order.'
);
}

/*
|--------------------------------------------------------------------------
| Create Assignment
|--------------------------------------------------------------------------
*/

$insert = $pdo->prepare(
"INSERT INTO maintenance_assignments
(maintenance_id, employee_id, assignment_role)
VALUES (?, ?, ?)"
);

$insert->execute([
$jobId,
$employeeId,
$role
]);

/*
|--------------------------------------------------------------------------
| Record Service History
|--------------------------------------------------------------------------
*/

mt_log(
$pdo,
$jobId,
'Technician assigned',
'Employee ID ' . $employeeId .
' assigned as ' . $role . '.'
);

$pdo->commit();

mt_flash(
'success',
'Technician assigned successfully.'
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
'Maintenance assignment error: ' . $e->getMessage()
);

mt_flash(
'error',
'Could not assign technician. Please try again.'
);
}

mt_redirect('view.php?id=' . $jobId);
