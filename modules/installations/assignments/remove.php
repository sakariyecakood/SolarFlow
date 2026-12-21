
<?php

require_once __DIR__ . '/../common.php';
require_once __DIR__ . '/../../../config/permissions.php';

sf_require_permission($pdo, 'installations.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
ins_redirect('../index.php');
}

ins_verify_csrf();

$installationId = filter_input(INPUT_POST, 'installation_id', FILTER_VALIDATE_INT);
$assignmentId = filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT);

if (!$installationId || $installationId < 1 || !$assignmentId || $assignmentId < 1) {
ins_flash('error', 'Invalid installation or assignment.');
ins_redirect('../index.php');
}

try {
$pdo->beginTransaction();

// Lock installation.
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
'Assignments cannot be changed for a completed or cancelled installation.'
);
}

// Lock assignment.
$assignmentStmt = $pdo->prepare("
SELECT id, employee_id, assignment_status
FROM installation_assignments
WHERE id = ?
AND installation_id = ?
FOR UPDATE
");

$assignmentStmt->execute([$assignmentId, $installationId]);

$assignment = $assignmentStmt->fetch(PDO::FETCH_ASSOC);

if (!$assignment) {
throw new RuntimeException('Assignment was not found.');
}

if ($assignment['assignment_status'] === 'removed') {
throw new RuntimeException('This employee assignment has already been removed.');
}

// Mark assignment as removed; retain its history.
$updateStmt = $pdo->prepare("
UPDATE installation_assignments
SET assignment_status = 'removed'
WHERE id = ?
AND installation_id = ?
");

$updateStmt->execute([$assignmentId, $installationId]);

if ($updateStmt->rowCount() !== 1) {
throw new RuntimeException('The assignment could not be updated.');
}

// Record activity.
ins_log(
$pdo,
$installationId,
(int)$job['progress_percent'],
'Technician removed',
'Employee ID ' . (int)$assignment['employee_id'] .
' removed from this installation.'
);

$pdo->commit();

ins_flash('success', 'Employee assignment removed successfully.');

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log('Installation assignment removal error: ' . $e->getMessage());

ins_flash(
'error',
$e instanceof RuntimeException
? $e->getMessage()
: 'Could not remove the employee assignment. Please try again.'
);
}

ins_redirect('../view.php?id=' . $installationId);
