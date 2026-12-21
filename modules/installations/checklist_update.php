
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'installations.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
ins_redirect('index.php');
}

ins_verify_csrf();

$installationId = filter_input(
INPUT_POST,
'installation_id',
FILTER_VALIDATE_INT
);

$taskId = filter_input(
INPUT_POST,
'task_id',
FILTER_VALIDATE_INT
);

$status = $_POST['task_status'] ?? '';
$notes = trim((string)($_POST['notes'] ?? ''));

$allowed = [
'pending',
'in_progress',
'completed',
'not_applicable'
];

if (
!$installationId ||
$installationId < 1 ||
!$taskId ||
$taskId < 1 ||
!in_array($status, $allowed, true)
) {
ins_flash('error', 'Checklist information is invalid.');
ins_redirect('index.php');
}

if (strlen($notes) > 10000) {
ins_flash('error', 'Work notes are too long.');
ins_redirect('view.php?id=' . $installationId);
}

try {

$pdo->beginTransaction();

/*
|--------------------------------------------------------------------------
| Lock Installation
|--------------------------------------------------------------------------
*/

$jobStmt = $pdo->prepare(
"SELECT
id,
installation_status,
system_test_result
FROM installation_jobs
WHERE id = ?
LIMIT 1
FOR UPDATE"
);

$jobStmt->execute([$installationId]);

$job = $jobStmt->fetch(PDO::FETCH_ASSOC);

if (!$job) {
throw new RuntimeException(
'Installation record not found.'
);
}

if ($job['installation_status'] === 'completed') {
throw new RuntimeException(
'A completed installation cannot be modified.'
);
}

if ($job['installation_status'] === 'cancelled') {
throw new RuntimeException(
'A cancelled installation cannot be modified.'
);
}

/*
|--------------------------------------------------------------------------
| Lock Checklist Task
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
"SELECT
id,
task_title,
task_status,
notes
FROM installation_checklist
WHERE id = ?
AND installation_id = ?
LIMIT 1
FOR UPDATE"
);

$stmt->execute([
$taskId,
$installationId
]);

$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
throw new RuntimeException(
'Checklist task not found.'
);
}

/*
|--------------------------------------------------------------------------
| Compare Old and New Values
|--------------------------------------------------------------------------
*/

$newNotes = $notes !== '' ? $notes : null;
$oldNotes = $task['notes'] ?? null;

$changed = (
$task['task_status'] !== $status ||
$oldNotes !== $newNotes
);

if (!$changed) {

$pdo->commit();

ins_flash(
'success',
'No changes detected; nothing new was logged.'
);

ins_redirect(
'view.php?id=' . $installationId
);
}

/*
|--------------------------------------------------------------------------
| Update Checklist Task
|--------------------------------------------------------------------------
*/

$update = $pdo->prepare(
"UPDATE installation_checklist
SET
task_status = ?,
notes = ?,
completed_at = CASE
WHEN ? = 'completed'
THEN COALESCE(completed_at, NOW())
ELSE NULL
END
WHERE id = ?
AND installation_id = ?"
);

$update->execute([
$status,
$newNotes,
$status,
$taskId,
$installationId
]);

/*
|--------------------------------------------------------------------------
| Recalculate Progress
|--------------------------------------------------------------------------
*/

$percent = ins_recalculate_progress(
$pdo,
$installationId
);

/*
|--------------------------------------------------------------------------
| Invalidate Previous Passed Test
|--------------------------------------------------------------------------
*/

$testWasInvalidated = (
$job['system_test_result'] === 'passed'
);

if ($testWasInvalidated) {

$newInstallationStatus =
$job['installation_status'] === 'testing'
? 'in_progress'
: $job['installation_status'];

$resetTest = $pdo->prepare(
"UPDATE installation_jobs
SET
system_test_result = 'not_tested',
installation_status = ?,
updated_at = NOW()
WHERE id = ?"
);

$resetTest->execute([
$newInstallationStatus,
$installationId
]);
}

/*
|--------------------------------------------------------------------------
| Update Installation Start Status
|--------------------------------------------------------------------------
*/

if (
in_array($status, ['in_progress', 'completed'], true) &&
in_array(
$job['installation_status'],
['planning', 'scheduled'],
true
)
) {

$statusUpdate = $pdo->prepare(
"UPDATE installation_jobs
SET
installation_status = 'in_progress',
actual_start = COALESCE(actual_start, CURDATE()),
updated_at = NOW()
WHERE id = ?"
);

$statusUpdate->execute([
$installationId
]);
}

/*
|--------------------------------------------------------------------------
| Record Checklist History
|--------------------------------------------------------------------------
*/

$description = 'Checklist status: ' . $status;

if ($newNotes !== null) {
$description .= '. Notes: ' . $newNotes;
}

if ($testWasInvalidated) {
$description .=
'. Previous Passed system test was reset to Not Tested because checklist details changed.';
}

ins_log(
$pdo,
$installationId,
$percent,
'Checklist updated: ' . $task['task_title'],
$description
);

/*
|--------------------------------------------------------------------------
| Commit
|--------------------------------------------------------------------------
*/

$pdo->commit();

ins_flash(
'success',
$testWasInvalidated
? 'Checklist updated. Previous system test was reset and must be performed again.'
: 'Checklist task updated successfully.'
);

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log(
'Installation checklist error: ' . $e->getMessage()
);

ins_flash(
'error',
$e instanceof RuntimeException
? $e->getMessage()
: 'Unable to update checklist. Please try again.'
);
}

ins_redirect(
'view.php?id=' . $installationId
);
