
<?php

require_once __DIR__ . '/../common.php';
require_once __DIR__ . '/../../../config/permissions.php';

sf_require_permission($pdo, 'installations.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
ins_redirect('../index.php');
}

ins_verify_csrf();

$installationId = filter_input(INPUT_POST, 'installation_id', FILTER_VALIDATE_INT);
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

if (!$installationId || $installationId < 1 || !$employeeId || $employeeId < 1) {
ins_flash('error', 'Please choose a valid installation and employee.');
ins_redirect('../index.php');
}

if (!in_array($role, $allowedRoles, true)) {
ins_flash('error', 'Please select a valid assignment role.');
ins_redirect('../view.php?id=' . $installationId);
}

try {
$pdo->beginTransaction();

// Lock installation to prevent conflicting updates.
$jobStmt = $pdo->prepare("
SELECT id, installation_status, progress_percent
FROM installation_jobs
WHERE id = ?
FOR UPDATE
");
$jobStmt->execute([$installationId]);

$job = $jobStmt->fetch(PDO::FETCH_ASSOC);

if (!$job) {
throw new RuntimeException('Installation record was not found.');
}

if (in_array($job['installation_status'], ['completed', 'cancelled'], true)) {
throw new RuntimeException(
'Employees cannot be assigned to a completed or cancelled installation.'
);
}

// Verify employee is active.
$employeeStmt = $pdo->prepare("
SELECT id
FROM employees
WHERE id = ?
AND employment_status = 'active'
FOR UPDATE
");
$employeeStmt->execute([$employeeId]);

if (!$employeeStmt->fetch()) {
throw new RuntimeException('The selected employee is not active or does not exist.');
}

// Prevent duplicate active assignment.
$duplicateStmt = $pdo->prepare("
SELECT id
FROM installation_assignments
WHERE installation_id = ?
AND employee_id = ?
AND assignment_status <> 'removed'
LIMIT 1
");
$duplicateStmt->execute([$installationId, $employeeId]);

if ($duplicateStmt->fetch()) {
throw new RuntimeException(
'This employee is already assigned to this installation.'
);
}

// Create assignment.
$insertStmt = $pdo->prepare("
INSERT INTO installation_assignments (
installation_id,
employee_id,
assignment_role,
assigned_date,
assignment_status
) VALUES (?, ?, ?, CURDATE(), 'assigned')
");

$insertStmt->execute([
$installationId,
$employeeId,
$role
]);

// Record activity history.
ins_log(
$pdo,
$installationId,
(int)$job['progress_percent'],
'Technician assigned',
'Employee ID ' . $employeeId . ' assigned as ' . $role . '.'
);

$pdo->commit();

ins_flash('success', 'Employee assigned successfully.');

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log('Installation assignment error: ' . $e->getMessage());

if ($e instanceof PDOException) {
ins_flash('error', 'The assignment could not be saved. Please check whether this employee is already assigned.');
} else {
ins_flash('error', $e->getMessage());
}
}

ins_redirect('../view.php?id=' . $installationId);
