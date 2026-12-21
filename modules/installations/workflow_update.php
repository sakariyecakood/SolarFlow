
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'installations.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
ins_redirect('index.php');
}

ins_verify_csrf();

$id = filter_input(INPUT_POST, 'installation_id', FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';

$result = trim((string)($_POST['system_test_result'] ?? ''));
$commissioning = trim((string)($_POST['commissioning_notes'] ?? ''));
$completion = trim((string)($_POST['completion_notes'] ?? ''));

$allowedResults = [
'not_tested',
'passed',
'failed',
'conditional'
];

if (!$id || $id < 1) {
ins_flash('error', 'Installation information is invalid.');
ins_redirect('index.php');
}

if (strlen($commissioning) > 10000 || strlen($completion) > 10000) {
ins_flash('error', 'The notes are too long.');
ins_redirect('view.php?id=' . $id);
}

try {
$pdo->beginTransaction();

$lock = $pdo->prepare("
SELECT
installation_status,
progress_percent,
system_test_result,
commissioning_notes,
completion_notes
FROM installation_jobs
WHERE id = ?
LIMIT 1
FOR UPDATE
");

$lock->execute([$id]);
$job = $lock->fetch(PDO::FETCH_ASSOC);

if (!$job) {
throw new RuntimeException('Installation record was not found.');
}

if (in_array($job['installation_status'], ['completed', 'cancelled'], true)) {
throw new RuntimeException(
'A completed or cancelled installation cannot be updated.'
);
}

if ($action === 'save_testing') {

if (!in_array($result, $allowedResults, true)) {
throw new RuntimeException('Choose a valid system test result.');
}

if ($result === 'passed') {
$counts = $pdo->prepare("
SELECT COUNT(*)
FROM installation_checklist
WHERE installation_id = ?
AND task_status NOT IN ('completed', 'not_applicable')
");
$counts->execute([$id]);

if ((int)$counts->fetchColumn() > 0) {
throw new RuntimeException(
'Complete all checklist tasks before marking the system test as passed.'
);
}
}

$newCommissioning = $commissioning !== ''
? $commissioning
: null;

$oldCommissioning = $job['commissioning_notes'] !== ''
? $job['commissioning_notes']
: null;

$changed = (
$job['system_test_result'] !== $result ||
$oldCommissioning !== $newCommissioning
);

if (!$changed) {
$pdo->commit();
ins_flash(
'success',
'No changes detected. Testing history was not changed.'
);
ins_redirect('view.php?id=' . $id);
}

$newStatus = $job['installation_status'];

if ($result === 'not_tested') {
if ($newStatus === 'testing') {
$newStatus = 'in_progress';
}
} else {
$newStatus = 'testing';
}

$up = $pdo->prepare("
UPDATE installation_jobs
SET
system_test_result = ?,
commissioning_notes = ?,
installation_status = ?,
updated_at = NOW()
WHERE id = ?
");

$up->execute([
$result,
$newCommissioning,
$newStatus,
$id
]);

$description = 'Test result: ' . $result;

if ($newCommissioning !== null) {
$description .= '. ' . $newCommissioning;
}

ins_log(
$pdo,
$id,
(int)$job['progress_percent'],
'Testing & commissioning updated',
$description
);

$message = 'Testing information saved successfully.';

} elseif ($action === 'complete') {

if (($job['system_test_result'] ?? '') !== 'passed') {
throw new RuntimeException(
'Save a Passed system test result before completing this installation.'
);
}

$counts = $pdo->prepare("
SELECT COUNT(*)
FROM installation_checklist
WHERE installation_id = ?
AND task_status NOT IN ('completed', 'not_applicable')
");
$counts->execute([$id]);

if ((int)$counts->fetchColumn() > 0) {
throw new RuntimeException(
'All checklist tasks must be completed or marked not applicable.'
);
}

$newCompletion = $completion !== ''
? $completion
: ($job['completion_notes'] ?: null);

$up = $pdo->prepare("
UPDATE installation_jobs
SET
completion_notes = ?,
installation_status = 'completed',
actual_end = COALESCE(actual_end, CURDATE()),
progress_percent = 100,
updated_at = NOW()
WHERE id = ?
");

$up->execute([
$newCompletion,
$id
]);

ins_log(
$pdo,
$id,
100,
'Installation completed',
$newCompletion ?: 'Installation marked as completed.'
);

$message = 'Installation completed successfully.';

} else {
throw new RuntimeException('Unknown workflow action.');
}

$pdo->commit();

ins_flash('success', $message);

} catch (RuntimeException $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

ins_flash('error', $e->getMessage());

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log('Installation workflow error: ' . $e->getMessage());

ins_flash(
'error',
'Unable to update the installation. Please try again.'
);
}

ins_redirect('view.php?id=' . $id);
