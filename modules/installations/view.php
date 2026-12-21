
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'installations.view');

$canManage = sf_can($pdo, 'installations.manage');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
ins_flash('error', 'Invalid installation record.');
ins_redirect('index.php');
}

/*
|--------------------------------------------------------------------------
| Installation Details
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
ij.*,
p.project_code,
p.project_name,
p.system_capacity,
p.location AS project_location,
c.full_name AS customer_name,
c.phone AS customer_phone
FROM installation_jobs ij
INNER JOIN projects p ON p.id = ij.project_id
LEFT JOIN customers c ON c.id = p.customer_id
WHERE ij.id = ?
LIMIT 1
");

$stmt->execute([$id]);
$job = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$job) {
http_response_code(404);
exit('Installation record not found.');
}

/*
|--------------------------------------------------------------------------
| Installation Lock
|--------------------------------------------------------------------------
*/

$isLocked = in_array(
$job['installation_status'],
['completed', 'cancelled'],
true
);

$canEdit = $canManage && !$isLocked;

/*
|--------------------------------------------------------------------------
| Technician Assignments
|--------------------------------------------------------------------------
*/

$a = $pdo->prepare("
SELECT
ia.*,
e.first_name,
e.last_name,
e.employee_code,
e.phone
FROM installation_assignments ia
INNER JOIN employees e ON e.id = ia.employee_id
WHERE ia.installation_id = ?
AND ia.assignment_status <> 'removed'
ORDER BY ia.id DESC
");

$a->execute([$id]);
$assignments = $a->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Checklist
|--------------------------------------------------------------------------
*/

$c = $pdo->prepare("
SELECT
ic.*,
e.first_name,
e.last_name
FROM installation_checklist ic
LEFT JOIN employees e ON e.id = ic.completed_by
WHERE ic.installation_id = ?
ORDER BY ic.sort_order, ic.id
");

$c->execute([$id]);
$tasks = $c->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Progress History
|--------------------------------------------------------------------------
*/

$h = $pdo->prepare("
SELECT
l.*,
u.full_name AS actor
FROM installation_progress_logs l
LEFT JOIN users u ON u.id = l.recorded_by
WHERE l.installation_id = ?
ORDER BY l.recorded_at DESC, l.id DESC
LIMIT 50
");

$h->execute([$id]);
$logs = $h->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Active Employees Without Current Assignment
|--------------------------------------------------------------------------
*/

$employees = [];

if ($canEdit) {
$employeeStmt = $pdo->prepare("
SELECT
e.id,
e.first_name,
e.last_name,
e.employee_code
FROM employees e
WHERE e.employment_status = 'active'
AND NOT EXISTS (
SELECT 1
FROM installation_assignments ia
WHERE ia.installation_id = ?
AND ia.employee_id = e.id
AND ia.assignment_status <> 'removed'
)
ORDER BY e.first_name, e.last_name
");

$employeeStmt->execute([$id]);
$employees = $employeeStmt->fetchAll(PDO::FETCH_ASSOC);
}

$flash = ins_get_flash();

/*
|--------------------------------------------------------------------------
| Checklist Progress
|--------------------------------------------------------------------------
*/

$done = 0;
$active = 0;
$pending = 0;
$na = 0;

foreach ($tasks as $task) {
switch ($task['task_status']) {
case 'completed':
$done++;
break;

case 'in_progress':
$active++;
break;

case 'pending':
$pending++;
break;

case 'not_applicable':
$na++;
break;
}
}

$total = count($tasks) - $na;

$percent = $total > 0
? (int) round(($done / $total) * 100)
: 0;

/*
|--------------------------------------------------------------------------
| Display Helpers
|--------------------------------------------------------------------------
*/

$location = trim((string)($job['installation_location'] ?? ''));

if (
$location === '' ||
strtolower($location) === 'leave blank to use project location'
) {
$location = trim((string)($job['project_location'] ?? ''));
}

if ($location === '') {
$location = 'Not set';
}

if (!function_exists('ins_label')) {
function ins_label($value): string {
return ucwords(str_replace('_', ' ', (string)$value));
}
}

if (!function_exists('ins_date')) {
function ins_date($value): string {
if (!$value) {
return 'Not set';
}

$timestamp = strtotime((string)$value);

return $timestamp
? date('d M Y', $timestamp)
: 'Not set';
}
}

$statuses = [
'pending' => 'Pending',
'in_progress' => 'In Progress',
'completed' => 'Completed',
'not_applicable' => 'Not Applicable'
];

$testLabels = [
'not_tested' => 'Not tested',
'passed' => 'Passed',
'failed' => 'Failed',
'conditional' => 'Conditional'
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title><?= ins_e($job['installation_title']) ?> | SolarFlow</title>

<style>

* {
box-sizing: border-box;
}

body {
margin: 0;
background: #f4f6fa;
color: #263247;
font-family: Arial, sans-serif;
}

.wrap {
max-width: 1150px;
margin: 24px auto;
padding: 0 15px 35px;
}

.top {
display: flex;
justify-content: space-between;
align-items: center;
gap: 12px;
flex-wrap: wrap;
margin-bottom: 16px;
}

.card {
background: #fff;
border: 1px solid #e5e9f0;
border-radius: 10px;
padding: 19px;
margin-bottom: 15px;
}

h1 {
font-size: 24px;
margin: 0 0 6px;
}

h2 {
font-size: 18px;
margin: 0 0 15px;
}

h3 {
font-size: 15px;
margin: 0 0 12px;
}

.muted {
color: #718096;
font-size: 13px;
}

a,
.btn,
button {
display: inline-block;
border: 0;
border-radius: 7px;
padding: 10px 13px;
background: #176b45;
color: #fff;
text-decoration: none;
font-weight: bold;
font-size: 13px;
cursor: pointer;
}

.secondary {
background: #e8edf4;
color: #263247;
}

.danger {
background: #a52c2c;
}

.stats,
.details,
.taskgrid {
display: grid;
grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
gap: 11px;
}

.stat {
background: #f7f9fc;
padding: 12px;
border-radius: 8px;
}

.stat small,
.detail small {
display: block;
color: #718096;
font-size: 12px;
margin-bottom: 7px;
}

.stat strong {
font-size: 20px;
}

.progress {
height: 8px;
background: #e8edf2;
border-radius: 20px;
overflow: hidden;
margin-top: 9px;
}

.progress span {
display: block;
height: 100%;
background: #16865b;
}

.detail strong {
font-size: 14px;
overflow-wrap: anywhere;
}

.pill {
display: inline-block;
border-radius: 20px;
padding: 5px 9px;
background: #fff0ce;
color: #875b00;
font-size: 11px;
font-weight: bold;
}

.pill.completed,
.pill.passed {
background: #dcf5e7;
color: #17633f;
}

.pill.in_progress {
background: #dceeff;
color: #14558c;
}

.pill.not_applicable,
.pill.removed {
background: #edf0f4;
color: #596273;
}

.pill.failed {
background: #ffe6e6;
color: #a52c2c;
}

.task {
border: 1px solid #e5e9f0;
border-radius: 9px;
padding: 14px;
min-width: 0;
}

.taskhead {
display: flex;
justify-content: space-between;
gap: 8px;
align-items: flex-start;
}

label {
display: block;
font-size: 12px;
font-weight: bold;
margin: 10px 0 5px;
}

input,
select,
textarea {
width: 100%;
padding: 9px;
border: 1px solid #d8dee8;
border-radius: 6px;
font: inherit;
font-size: 13px;
background: #fff;
}

textarea {
resize: vertical;
}

.task button {
width: 100%;
margin-top: 10px;
}

.notice {
padding: 12px;
border-radius: 7px;
background: #e8f5ee;
color: #17633f;
margin-bottom: 13px;
}

.notice.error {
background: #ffeaea;
color: #a52c2c;
}

.notice.warning {
background: #fff4d9;
color: #795500;
}

.scroll {
overflow: auto;
}

table {
width: 100%;
border-collapse: collapse;
min-width: 650px;
}

th,
td {
text-align: left;
padding: 10px;
border-bottom: 1px solid #edf0f4;
font-size: 13px;
vertical-align: top;
}

th {
background: #f7f9fc;
}

.row {
display: grid;
grid-template-columns: 1fr 1fr;
gap: 12px;
}

.empty {
color: #718096;
font-size: 13px;
padding: 8px 0;
}

.inlineform {
display: inline;
}

.readonly {
padding: 12px;
background: #f7f9fc;
border-radius: 8px;
color: #596273;
font-size: 13px;
}

@media(max-width:650px) {
.wrap {
margin-top: 12px;
}

.card {
padding: 14px;
}

.row {
grid-template-columns: 1fr;
}

h1 {
font-size: 21px;
}

.top a {
width: 100%;
text-align: center;
}
}

</style>

</head>

<body>

<main class="wrap">

<header class="top">

<div>
<h1><?= ins_e($job['installation_title']) ?></h1>

<div class="muted">
<?= ins_e($job['installation_code']) ?>
</div>
</div>

<a class="secondary" href="index.php">
← Back to Installations
</a>

</header>

<?php if ($flash): ?>

<div class="notice <?= ($flash['type'] ?? '') === 'error' ? 'error' : '' ?>">
<?= ins_e($flash['message'] ?? '') ?>
</div>

<?php endif; ?>

<?php if ($isLocked): ?>

<div class="notice warning">
<?php if ($job['installation_status'] === 'completed'): ?>
This installation has been completed. Its records are now read-only.
<?php else: ?>
This installation has been cancelled. Its records are now read-only.
<?php endif; ?>
</div>

<?php endif; ?>

<!-- INSTALLATION SUMMARY -->

<section class="card">

<h2>Installation Summary</h2>

<div class="stats">

<div class="stat">
<small>Status</small>
<strong><?= ins_e(ins_label($job['installation_status'])) ?></strong>
</div>

<div class="stat">
<small>Overall Progress</small>
<strong><?= $percent ?>%</strong>

<div class="progress">
<span style="width:<?= max(0, min(100, $percent)) ?>%"></span>
</div>
</div>

<div class="stat">
<small>Completed Tasks</small>
<strong><?= $done ?>/<?= $total ?></strong>
</div>

<div class="stat">
<small>In Progress</small>
<strong><?= $active ?></strong>
</div>

<div class="stat">
<small>Pending</small>
<strong><?= $pending ?></strong>
</div>

<div class="stat">
<small>Not Applicable</small>
<strong><?= $na ?></strong>
</div>

<div class="stat">
<small>Technicians</small>
<strong><?= count($assignments) ?></strong>
</div>

</div>

</section>

<!-- PROJECT AND CUSTOMER -->

<section class="card">

<h2>Project & Customer</h2>

<div class="details">

<div class="detail">
<small>Project</small>
<strong><?= ins_e($job['project_name']) ?></strong>
</div>

<div class="detail">
<small>Project Code</small>
<strong><?= ins_e($job['project_code']) ?></strong>
</div>

<div class="detail">
<small>Customer</small>
<strong><?= ins_e($job['customer_name'] ?? 'Not available') ?></strong>
</div>

<div class="detail">
<small>Customer Phone</small>
<strong><?= ins_e($job['customer_phone'] ?? '-') ?></strong>
</div>

<div class="detail">
<small>System Capacity</small>
<strong><?= ins_e($job['system_capacity']) ?> kW</strong>
</div>

<div class="detail">
<small>Location</small>
<strong><?= ins_e($location) ?></strong>
</div>

<div class="detail">
<small>Scheduled Period</small>
<strong>
<?= ins_date($job['scheduled_start']) ?>
–
<?= ins_date($job['scheduled_end']) ?>
</strong>
</div>

<div class="detail">
<small>Actual Period</small>
<strong>
<?= ins_date($job['actual_start']) ?>
–
<?= ins_date($job['actual_end']) ?>
</strong>
</div>

</div>

</section>

<!-- WORK MANAGEMENT -->

<section class="card">

<h2>Work Management</h2>

<h3>Technician Assignments</h3>

<?php if (!$assignments): ?>

<p class="empty">No technicians assigned yet.</p>

<?php else: ?>

<div class="scroll">

<table>

<thead>
<tr>
<th>Employee</th>
<th>Role</th>
<th>Phone</th>
<th>Status</th>

<?php if ($canEdit): ?>
<th>Action</th>
<?php endif; ?>
</tr>
</thead>

<tbody>

<?php foreach ($assignments as $person): ?>

<tr>

<td>
<?= ins_e($person['first_name'] . ' ' . $person['last_name']) ?>

<div class="muted">
<?= ins_e($person['employee_code']) ?>
</div>
</td>

<td><?= ins_e($person['assignment_role']) ?></td>

<td><?= ins_e($person['phone'] ?? '-') ?></td>

<td>
<?= ins_e(ins_label($person['assignment_status'])) ?>
</td>

<?php if ($canEdit): ?>

<td>

<form
class="inlineform"
method="post"
action="assignments/remove.php"
onsubmit="return confirm('Remove this technician from the installation?')"
>

<input
type="hidden"
name="csrf_token"
value="<?= ins_e(ins_csrf_token()) ?>"
>

<input type="hidden" name="installation_id" value="<?= $id ?>">

<input
type="hidden"
name="assignment_id"
value="<?= (int)$person['id'] ?>"
>

<button class="danger" type="submit">
Remove
</button>

</form>

</td>

<?php endif; ?>

</tr>

<?php endforeach; ?>

</tbody>
</table>

</div>

<?php endif; ?>

<?php if ($canEdit): ?>

<?php if ($employees): ?>

<form method="post" action="assignments/add.php" class="row" style="margin-top:12px">

<input
type="hidden"
name="csrf_token"
value="<?= ins_e(ins_csrf_token()) ?>"
>

<input type="hidden" name="installation_id" value="<?= $id ?>">

<div>

<label>Assign Employee</label>

<select name="employee_id" required>

<option value="">Choose employee</option>

<?php foreach ($employees as $employee): ?>

<option value="<?= (int)$employee['id'] ?>">
<?= ins_e(
$employee['first_name'] . ' ' .
$employee['last_name'] . ' — ' .
$employee['employee_code']
) ?>
</option>

<?php endforeach; ?>

</select>

</div>

<div>

<label>Assignment Role</label>

<select name="assignment_role" required>
<option value="Technician">Technician</option>
<option value="Lead Technician">Lead Technician</option>
<option value="Electrician">Electrician</option>
<option value="Installer">Installer</option>
<option value="Supervisor">Supervisor</option>
<option value="Other">Other</option>
</select>

</div>

<div>
<button type="submit">Assign Technician</button>
</div>

</form>

<?php else: ?>

<p class="muted">No available active employees to assign.</p>

<?php endif; ?>

<?php elseif (!$canManage): ?>

<div class="readonly">
You have view-only access to technician assignments.
</div>

<?php endif; ?>

<hr style="border:0;border-top:1px solid #edf0f4;margin:20px 0">

<h3>Installation Checklist</h3>

<p class="muted">
Only changed task details should be added to Progress History.
Completed tasks calculate the overall progress.
</p>

<?php if (!$tasks): ?>

<p class="empty">No checklist tasks found.</p>

<?php else: ?>

<div class="taskgrid">

<?php foreach ($tasks as $task): ?>

<article class="task">

<div class="taskhead">

<strong><?= ins_e($task['task_title']) ?></strong>

<span class="pill <?= ins_e($task['task_status']) ?>">
<?= ins_e(ins_label($task['task_status'])) ?>
</span>

</div>

<?php if ($task['completed_at']): ?>

<p class="muted">
Completed: <?= ins_date($task['completed_at']) ?>
</p>

<?php endif; ?>

<?php if ($canEdit): ?>

<form method="post" action="checklist_update.php">

<input
type="hidden"
name="csrf_token"
value="<?= ins_e(ins_csrf_token()) ?>"
>

<input type="hidden" name="installation_id" value="<?= $id ?>">

<input
type="hidden"
name="task_id"
value="<?= (int)$task['id'] ?>"
>

<label>Status</label>

<select name="task_status">

<?php foreach ($statuses as $value => $label): ?>

<option
value="<?= ins_e($value) ?>"
<?= $task['task_status'] === $value ? 'selected' : '' ?>
>
<?= ins_e($label) ?>
</option>

<?php endforeach; ?>

</select>

<label>Work Notes</label>

<textarea
name="notes"
rows="3"
placeholder="Describe the work performed..."
><?= ins_e($task['notes'] ?? '') ?></textarea>

<button type="submit">Save Update</button>

</form>

<?php else: ?>

<div class="readonly">

<strong>Work Notes</strong>

<p>
<?= nl2br(ins_e($task['notes'] ?? 'No notes recorded.')) ?>
</p>

</div>

<?php endif; ?>

</article>

<?php endforeach; ?>

</div>

<?php endif; ?>

<?php if (!$canManage): ?>

<div class="readonly" style="margin-top:12px">
You have view-only access to the installation checklist.
</div>

<?php elseif ($isLocked): ?>

<div class="readonly" style="margin-top:12px">
Checklist editing is disabled because this installation is locked.
</div>

<?php endif; ?>

</section>

<!-- TESTING AND COMPLETION -->

<section class="card">

<h2>Testing & Completion</h2>

<?php if ($canEdit): ?>

<form method="post" action="workflow_update.php">

<input
type="hidden"
name="csrf_token"
value="<?= ins_e(ins_csrf_token()) ?>"
>

<input type="hidden" name="installation_id" value="<?= $id ?>">

<input type="hidden" name="action" value="save_testing">

<label>System Test Result</label>

<select name="system_test_result">

<?php foreach ($testLabels as $value => $label): ?>

<option
value="<?= ins_e($value) ?>"
<?= ($job['system_test_result'] ?? 'not_tested') === $value ? 'selected' : '' ?>
>
<?= ins_e($label) ?>
</option>

<?php endforeach; ?>

</select>

<label>Commissioning Notes</label>

<textarea name="commissioning_notes" rows="3"><?= ins_e($job['commissioning_notes'] ?? '') ?></textarea>

<button type="submit">Save Testing Details</button>

</form>

<hr style="border:0;border-top:1px solid #edf0f4;margin:18px 0">

<form
method="post"
action="workflow_update.php"
onsubmit="return confirm('Confirm that installation work and system testing have passed, and mark this installation completed?')"
>

<input
type="hidden"
name="csrf_token"
value="<?= ins_e(ins_csrf_token()) ?>"
>

<input type="hidden" name="installation_id" value="<?= $id ?>">

<input type="hidden" name="action" value="complete">

<label>Completion Notes</label>

<textarea name="completion_notes" rows="3"><?= ins_e($job['completion_notes'] ?? '') ?></textarea>

<button type="submit">
Mark Installation Completed
</button>

</form>

<?php else: ?>

<div class="readonly">

<?php if ($isLocked): ?>

<p>
<strong>
<?= $job['installation_status'] === 'completed'
? 'This installation has been completed.'
: 'This installation has been cancelled.' ?>
</strong>
</p>

<?php endif; ?>

<p>
<strong>System Test:</strong>
<?= ins_e(ins_label($job['system_test_result'] ?? 'not_tested')) ?>
</p>

<p>
<strong>Commissioning Notes:</strong>
<?= nl2br(ins_e($job['commissioning_notes'] ?? 'Not recorded.')) ?>
</p>

<p>
<strong>Completion Notes:</strong>
<?= nl2br(ins_e($job['completion_notes'] ?? 'Not recorded.')) ?>
</p>

View-only access: testing and completion cannot be changed.

</div>

<?php endif; ?>

<p class="muted">
Completion is allowed only when every checklist task is completed or not applicable and the system test result is Passed.
</p>

</section>

<!-- PROGRESS HISTORY -->

<section class="card">

<h2>Progress History</h2>

<?php if (!$logs): ?>

<p class="empty">No progress updates recorded yet.</p>

<?php else: ?>

<div class="scroll">

<table>

<thead>

<tr>
<th>Date</th>
<th>Progress</th>
<th>Update</th>
<th>Recorded By</th>
</tr>

</thead>

<tbody>

<?php foreach ($logs as $log): ?>

<tr>

<td><?= ins_date($log['recorded_at']) ?></td>

<td>
<strong><?= (int)$log['progress_percent'] ?>%</strong>
</td>

<td>

<strong><?= ins_e($log['update_title']) ?></strong>

<div class="muted">
<?= nl2br(ins_e($log['update_description'] ?? '')) ?>
</div>

</td>

<td><?= ins_e($log['actor'] ?? 'System') ?></td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>

<?php endif; ?>

</section>

</main>

</body>
</html>
