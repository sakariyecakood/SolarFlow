
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'maintenance.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
mt_redirect('index.php');
}

mt_verify_csrf();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

$allowed = [
'requested',
'scheduled',
'in_progress',
'on_hold',
'completed',
'cancelled'
];

$status = $_POST['job_status'] ?? '';

if (!$id || $id < 1 || !in_array($status, $allowed, true)) {
mt_flash('error', 'Invalid work order update.');
mt_redirect('index.php');
}

/*
|--------------------------------------------------------------------------
| Read and Validate Submitted Fields
|--------------------------------------------------------------------------
*/

$diagnosis = trim((string)($_POST['diagnosis'] ?? ''));
$workPerformed = trim((string)($_POST['work_performed'] ?? ''));
$recommendations = trim((string)($_POST['recommendations'] ?? ''));
$customerFeedback = trim((string)($_POST['customer_feedback'] ?? ''));

$fields = [
'Diagnosis' => $diagnosis,
'Work performed' => $workPerformed,
'Recommendations' => $recommendations,
'Customer feedback' => $customerFeedback
];

foreach ($fields as $label => $value) {
if (mb_strlen($value) > 10000) {
mt_flash('error', $label . ' is too long.');
mt_redirect('view.php?id=' . $id);
}
}

$diagnosis = $diagnosis !== '' ? $diagnosis : null;
$workPerformed = $workPerformed !== '' ? $workPerformed : null;
$recommendations = $recommendations !== '' ? $recommendations : null;
$customerFeedback = $customerFeedback !== '' ? $customerFeedback : null;

try {

$pdo->beginTransaction();

/*
|--------------------------------------------------------------------------
| Lock Work Order
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
"SELECT
job_status,
diagnosis,
work_performed,
recommendations,
customer_feedback,
started_at,
completed_at
FROM maintenance_jobs
WHERE id = ?
LIMIT 1
FOR UPDATE"
);

$stmt->execute([$id]);
$old = $stmt->fetch();

if (!$old) {
throw new RuntimeException('Work order not found.');
}

/*
|--------------------------------------------------------------------------
| Protect Final Work Order States
|--------------------------------------------------------------------------
*/

if (in_array($old['job_status'], ['completed', 'cancelled'], true)) {
throw new RuntimeException(
'Completed or cancelled work orders cannot be modified.'
);
}

/*
|--------------------------------------------------------------------------
| Validate Completion
|--------------------------------------------------------------------------
*/

if ($status === 'completed') {

$check = $pdo->prepare(
"SELECT
COUNT(*) AS total_tasks,
COALESCE(SUM(
CASE
WHEN task_status NOT IN ('completed', 'not_applicable')
THEN 1
ELSE 0
END
), 0) AS unfinished_tasks
FROM maintenance_checklist
WHERE maintenance_id = ?"
);

$check->execute([$id]);
$result = $check->fetch();

$totalTasks = (int)($result['total_tasks'] ?? 0);
$unfinished = (int)($result['unfinished_tasks'] ?? 0);

if ($totalTasks === 0 || $unfinished > 0) {
throw new RuntimeException(
'Complete all checklist tasks or mark irrelevant tasks as Not Applicable before completing this work order.'
);
}

if ($diagnosis === null || $workPerformed === null) {
throw new RuntimeException(
'Please enter Diagnosis and Work Performed before completing this work order.'
);
}
}

/*
|--------------------------------------------------------------------------
| Detect Actual Changes
|--------------------------------------------------------------------------
*/

$changed =
$old['job_status'] !== $status ||
($old['diagnosis'] ?? null) !== $diagnosis ||
($old['work_performed'] ?? null) !== $workPerformed ||
($old['recommendations'] ?? null) !== $recommendations ||
($old['customer_feedback'] ?? null) !== $customerFeedback;

if (!$changed) {

$pdo->commit();

mt_flash(
'success',
'No changes detected. The work order history was not changed.'
);

mt_redirect('view.php?id=' . $id);
}

/*
|--------------------------------------------------------------------------
| Update Work Order
|--------------------------------------------------------------------------
*/

$now = date('Y-m-d H:i:s');

$sql = "
UPDATE maintenance_jobs
SET
job_status = ?,
diagnosis = ?,
work_performed = ?,
recommendations = ?,
customer_feedback = ?,

started_at = CASE
WHEN ? = 'in_progress'
THEN COALESCE(started_at, ?)
ELSE started_at
END,

completed_at = CASE
WHEN ? = 'completed'
THEN COALESCE(completed_at, ?)
ELSE NULL
END,

updated_at = NOW()

WHERE id = ?
";

$update = $pdo->prepare($sql);

$update->execute([
$status,
$diagnosis,
$workPerformed,
$recommendations,
$customerFeedback,
$status,
$now,
$status,
$now,
$id
]);

/*
|--------------------------------------------------------------------------
| Record Status Change
|--------------------------------------------------------------------------
*/

if ($old['job_status'] !== $status) {

mt_log(
$pdo,
$id,
'Status changed',
'Status changed from ' . $old['job_status'] .
' to ' . $status . '.'
);
}

/*
|--------------------------------------------------------------------------
| Record Details Change
|--------------------------------------------------------------------------
*/

$detailsChanged =
($old['diagnosis'] ?? null) !== $diagnosis ||
($old['work_performed'] ?? null) !== $workPerformed ||
($old['recommendations'] ?? null) !== $recommendations ||
($old['customer_feedback'] ?? null) !== $customerFeedback;

if ($detailsChanged) {

mt_log(
$pdo,
$id,
'Work order details updated',
'Diagnosis, work performed or customer notes changed.'
);
}

$pdo->commit();

mt_flash(
'success',
'Maintenance work order updated successfully.'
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
'Maintenance update error: ' . $e->getMessage()
);

mt_flash(
'error',
'Unable to update the work order. Please try again.'
);
}

mt_redirect('view.php?id=' . $id);
