
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'maintenance.manage');

$customers = $pdo->query(
"SELECT id, full_name, customer_code
FROM customers
ORDER BY full_name"
)->fetchAll();

$projects = $pdo->query(
"SELECT id, customer_id, project_name, project_code
FROM projects
ORDER BY id DESC"
)->fetchAll();

$errors = [];

$customerId = 0;
$projectId = null;
$title = '';
$type = 'corrective';
$priority = 'normal';
$description = '';
$reportedIssue = '';
$serviceLocation = '';
$scheduledDate = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

mt_verify_csrf();

$customerId = filter_input(
INPUT_POST,
'customer_id',
FILTER_VALIDATE_INT
);

$rawProjectId = trim((string)($_POST['project_id'] ?? ''));

$projectId = $rawProjectId === ''
? null
: filter_var($rawProjectId, FILTER_VALIDATE_INT);

$title = trim((string)($_POST['job_title'] ?? ''));
$type = $_POST['job_type'] ?? 'corrective';
$priority = $_POST['priority'] ?? 'normal';
$description = trim((string)($_POST['description'] ?? ''));
$reportedIssue = trim((string)($_POST['reported_issue'] ?? ''));
$serviceLocation = trim((string)($_POST['service_location'] ?? ''));
$scheduledDate = trim((string)($_POST['scheduled_date'] ?? ''));

$allowedTypes = [
'preventive',
'corrective',
'emergency'
];

$allowedPriorities = [
'low',
'normal',
'high',
'urgent'
];

/*
|--------------------------------------------------------------------------
| Validate Input
|--------------------------------------------------------------------------
*/

if (!$customerId || $customerId < 1) {
$errors[] = 'Please select a valid customer.';
}

if ($title === '') {
$errors[] = 'Work order title is required.';
} elseif (mb_strlen($title) > 180) {
$errors[] = 'Work order title cannot exceed 180 characters.';
}

if (!in_array($type, $allowedTypes, true)) {
$errors[] = 'Invalid maintenance type.';
}

if (!in_array($priority, $allowedPriorities, true)) {
$errors[] = 'Invalid priority.';
}

if ($projectId !== null && (
!is_int($projectId) || $projectId < 1
)) {
$errors[] = 'Invalid project selection.';
}

if ($scheduledDate !== '') {
$date = DateTime::createFromFormat('!Y-m-d', $scheduledDate);

if (!$date || $date->format('Y-m-d') !== $scheduledDate) {
$errors[] = 'Please enter a valid scheduled date.';
}
}

/*
|--------------------------------------------------------------------------
| Verify Customer and Related Project
|--------------------------------------------------------------------------
*/

if (!$errors) {

$customerCheck = $pdo->prepare(
"SELECT id
FROM customers
WHERE id = ?
LIMIT 1"
);

$customerCheck->execute([$customerId]);

if (!$customerCheck->fetchColumn()) {
$errors[] = 'The selected customer was not found.';
}

if ($projectId !== null) {

$projectCheck = $pdo->prepare(
"SELECT id
FROM projects
WHERE id = ?
AND customer_id = ?
LIMIT 1"
);

$projectCheck->execute([
$projectId,
$customerId
]);

if (!$projectCheck->fetchColumn()) {
$errors[] = 'The selected project does not belong to this customer.';
}
}
}

/*
|--------------------------------------------------------------------------
| Create Work Order
|--------------------------------------------------------------------------
*/

if (!$errors) {

try {

$pdo->beginTransaction();

/*
* Recheck customer and project inside the transaction.
*/

$customerCheck = $pdo->prepare(
"SELECT id
FROM customers
WHERE id = ?
FOR UPDATE"
);

$customerCheck->execute([$customerId]);

if (!$customerCheck->fetchColumn()) {
throw new RuntimeException(
'Customer is no longer available.'
);
}

if ($projectId !== null) {

$projectCheck = $pdo->prepare(
"SELECT id
FROM projects
WHERE id = ?
AND customer_id = ?
FOR UPDATE"
);

$projectCheck->execute([
$projectId,
$customerId
]);

if (!$projectCheck->fetchColumn()) {
throw new RuntimeException(
'The selected project is no longer available for this customer.'
);
}
}

$code = 'MNT-' . date('Ymd') . '-'
. strtoupper(bin2hex(random_bytes(3)));

$stmt = $pdo->prepare(
"INSERT INTO maintenance_jobs
(
job_code,
customer_id,
project_id,
job_title,
job_type,
priority,
description,
reported_issue,
service_location,
scheduled_date,
created_by
)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
);

$stmt->execute([
$code,
$customerId,
$projectId,
$title,
$type,
$priority,
$description !== '' ? $description : null,
$reportedIssue !== '' ? $reportedIssue : null,
$serviceLocation !== '' ? $serviceLocation : null,
$scheduledDate !== '' ? $scheduledDate : null,
$_SESSION['user_id']
]);

$id = (int)$pdo->lastInsertId();

/*
|--------------------------------------------------------------------------
| Default Maintenance Checklist
|--------------------------------------------------------------------------
*/

$tasks = [
'Initial inspection',
'Confirm customer-reported issue',
'Electrical and safety checks',
'Diagnose fault or maintenance needs',
'Perform maintenance work',
'Test system operation',
'Clean work area and hand over',
'Customer confirmation'
];

$insertTask = $pdo->prepare(
"INSERT INTO maintenance_checklist
(maintenance_id, task_title, sort_order)
VALUES (?, ?, ?)"
);

foreach ($tasks as $i => $task) {
$insertTask->execute([
$id,
$task,
$i + 1
]);
}

/*
|--------------------------------------------------------------------------
| Record Activity
|--------------------------------------------------------------------------
*/

mt_log(
$pdo,
$id,
'Work order created',
'Maintenance work order registered.'
);

$pdo->commit();

mt_flash(
'success',
'Maintenance work order created successfully.'
);

mt_redirect('view.php?id=' . $id);

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log(
'Maintenance creation error: ' . $e->getMessage()
);

$errors[] = 'Could not create the work order. Please try again.';
}
}
}

mt_layout_start('Create Maintenance Work Order');

foreach ($errors as $error) {
echo '<div class="flash error">' . mt_e($error) . '</div>';
}

?>

<form method="post" class="card">

<input
type="hidden"
name="csrf_token"
value="<?= mt_e(mt_csrf_token()) ?>"
>

<div class="row">

<div>
<label>Customer *</label>

<select name="customer_id" required>
<option value="">Select customer</option>

<?php foreach ($customers as $c): ?>
<option
value="<?= (int)$c['id'] ?>"
<?= (string)$customerId === (string)$c['id'] ? 'selected' : '' ?>
>
<?= mt_e($c['full_name'] . ' — ' . $c['customer_code']) ?>
</option>
<?php endforeach; ?>

</select>
</div>

<div>
<label>Related Project (optional)</label>

<select name="project_id">
<option value="">No project</option>

<?php foreach ($projects as $p): ?>
<option
value="<?= (int)$p['id'] ?>"
<?= (string)$projectId === (string)$p['id'] ? 'selected' : '' ?>
>
<?= mt_e($p['project_name'] . ' — ' . $p['project_code']) ?>
</option>
<?php endforeach; ?>

</select>
</div>

<div>
<label>Work Order Title *</label>

<input
name="job_title"
required
maxlength="180"
value="<?= mt_e($title) ?>"
placeholder="e.g. Inverter inspection and repair"
>
</div>

<div>
<label>Maintenance Type</label>

<select name="job_type">

<?php foreach ([
'preventive' => 'Preventive',
'corrective' => 'Corrective',
'emergency' => 'Emergency'
] as $v => $label): ?>

<option
value="<?= mt_e($v) ?>"
<?= $type === $v ? 'selected' : '' ?>
>
<?= mt_e($label) ?>
</option>

<?php endforeach; ?>

</select>
</div>

<div>
<label>Priority</label>

<select name="priority">

<?php foreach ([
'low' => 'Low',
'normal' => 'Normal',
'high' => 'High',
'urgent' => 'Urgent'
] as $v => $label): ?>

<option
value="<?= mt_e($v) ?>"
<?= $priority === $v ? 'selected' : '' ?>
>
<?= mt_e($label) ?>
</option>

<?php endforeach; ?>

</select>
</div>

<div>
<label>Scheduled Date</label>

<input
type="date"
name="scheduled_date"
value="<?= mt_e($scheduledDate) ?>"
>
</div>

<div>
<label>Service Location</label>

<input
name="service_location"
value="<?= mt_e($serviceLocation) ?>"
>
</div>

</div>

<label>Description</label>

<textarea name="description"><?= mt_e($description) ?></textarea>

<label>Customer-Reported Issue</label>

<textarea name="reported_issue"><?= mt_e($reportedIssue) ?></textarea>

<div class="actions">

<button class="btn" type="submit">
Create Work Order
</button>

<a class="btn secondary" href="index.php">
Cancel
</a>

</div>

</form>

<?php mt_layout_end(); ?>
