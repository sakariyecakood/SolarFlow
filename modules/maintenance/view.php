
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'maintenance.view');

$canManage = sf_can($pdo, 'maintenance.manage');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
mt_flash('error', 'Invalid work order.');
mt_redirect('index.php');
}

/*
|--------------------------------------------------------------------------
| Work Order
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
"SELECT
m.*,
c.full_name AS customer_name,
c.phone AS customer_phone,
p.project_name,
p.project_code
FROM maintenance_jobs m
INNER JOIN customers c ON c.id = m.customer_id
LEFT JOIN projects p ON p.id = m.project_id
WHERE m.id = ?
LIMIT 1"
);

$stmt->execute([$id]);
$job = $stmt->fetch();

if (!$job) {
mt_flash('error', 'Work order not found.');
mt_redirect('index.php');
}

/*
|--------------------------------------------------------------------------
| Checklist
|--------------------------------------------------------------------------
*/

$tasksStmt = $pdo->prepare(
"SELECT *
FROM maintenance_checklist
WHERE maintenance_id = ?
ORDER BY sort_order, id"
);

$tasksStmt->execute([$id]);
$tasks = $tasksStmt->fetchAll();

$totalTasks = count($tasks);
$completedTasks = 0;
$inProgressTasks = 0;
$pendingTasks = 0;
$notApplicableTasks = 0;

foreach ($tasks as $task) {

switch ($task['task_status']) {

case 'completed':
$completedTasks++;
break;

case 'in_progress':
$inProgressTasks++;
break;

case 'pending':
$pendingTasks++;
break;

case 'not_applicable':
$notApplicableTasks++;
break;
}
}

$applicableTasks = $totalTasks - $notApplicableTasks;

$progress = $applicableTasks > 0
? (int)round(($completedTasks / $applicableTasks) * 100)
: ($totalTasks > 0 ? 100 : 0);

/*
|--------------------------------------------------------------------------
| Technician Assignments
|--------------------------------------------------------------------------
*/

$assignStmt = $pdo->prepare(
"SELECT
a.*,
e.first_name,
e.last_name,
e.employee_code
FROM maintenance_assignments a
INNER JOIN employees e ON e.id = a.employee_id
WHERE a.maintenance_id = ?
AND a.assignment_status <> 'removed'
ORDER BY a.id DESC"
);

$assignStmt->execute([$id]);
$assignments = $assignStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Active Employees
|--------------------------------------------------------------------------
*/

$employees = [];

if ($canManage) {

$employees = $pdo->query(
"SELECT id, first_name, last_name, employee_code
FROM employees
WHERE employment_status = 'active'
ORDER BY first_name, last_name"
)->fetchAll();
}

/*
|--------------------------------------------------------------------------
| Service History
|--------------------------------------------------------------------------
*/

$logsStmt = $pdo->prepare(
"SELECT
l.*,
u.full_name
FROM maintenance_service_logs l
LEFT JOIN users u ON u.id = l.recorded_by
WHERE l.maintenance_id = ?
ORDER BY l.recorded_at DESC, l.id DESC"
);

$logsStmt->execute([$id]);
$logs = $logsStmt->fetchAll();

mt_layout_start('Maintenance Work Order');

?>

<div class="grid">

<div class="card">
<div class="muted">Work Order</div>
<div class="stat"><?= mt_e($job['job_code']) ?></div>
</div>

<div class="card">
<div class="muted">Status</div>
<div class="stat">
<?= mt_e(ucwords(str_replace('_', ' ', $job['job_status']))) ?>
</div>
</div>

<div class="card">
<div class="muted">Checklist Progress</div>
<div class="stat"><?= $progress ?>%</div>
<div class="muted">
<?= $completedTasks ?> / <?= $totalTasks ?> tasks completed
</div>
</div>

<div class="card">
<div class="muted">Technicians</div>
<div class="stat"><?= count($assignments) ?></div>
</div>

</div>

<div class="grid">

<div class="card">
<div class="muted">Completed Tasks</div>
<div class="stat"><?= $completedTasks ?></div>
</div>

<div class="card">
<div class="muted">In Progress Tasks</div>
<div class="stat"><?= $inProgressTasks ?></div>
</div>

<div class="card">
<div class="muted">Pending Tasks</div>
<div class="stat"><?= $pendingTasks ?></div>
</div>

<div class="card">
<div class="muted">Not Applicable</div>
<div class="stat"><?= $notApplicableTasks ?></div>
</div>

</div>

<div class="card">

<h2><?= mt_e($job['job_title']) ?></h2>

<p>
<b>Customer:</b>
<?= mt_e($job['customer_name']) ?>
· <?= mt_e($job['customer_phone']) ?>
</p>

<p>
<b>Project:</b>
<?= mt_e($job['project_name'] ?: '—') ?>
· <b>Type:</b>
<?= mt_e(ucfirst($job['job_type'])) ?>
· <b>Priority:</b>
<?= mt_e(ucfirst($job['priority'])) ?>
</p>

<p>
<b>Scheduled:</b>
<?= mt_e($job['scheduled_date'] ?: '—') ?>
· <b>Location:</b>
<?= mt_e($job['service_location'] ?: '—') ?>
</p>

<p>
<b>Reported Issue:</b><br>
<?= nl2br(mt_e($job['reported_issue'] ?: '—')) ?>
</p>

<p>
<b>Description:</b><br>
<?= nl2br(mt_e($job['description'] ?: '—')) ?>
</p>

</div>

<?php if ($canManage): ?>

<div class="card">

<h2>Update Work Order</h2>

<form method="post" action="update.php">

<input
type="hidden"
name="csrf_token"
value="<?= mt_e(mt_csrf_token()) ?>"
>

<input type="hidden" name="id" value="<?= $id ?>">

<div class="row">

<div>
<label>Status</label>

<select name="job_status">

<?php foreach (
['requested', 'scheduled', 'in_progress', 'on_hold', 'completed', 'cancelled']
as $s
): ?>

<option
value="<?= mt_e($s) ?>"
<?= $job['job_status'] === $s ? 'selected' : '' ?>
>
<?= mt_e(ucwords(str_replace('_', ' ', $s))) ?>
</option>

<?php endforeach; ?>

</select>
</div>

<div>
<label>Diagnosis</label>

<input
name="diagnosis"
value="<?= mt_e($job['diagnosis']) ?>"
>
</div>

</div>

<label>Work Performed</label>
<textarea name="work_performed"><?= mt_e($job['work_performed']) ?></textarea>

<label>Recommendations</label>
<textarea name="recommendations"><?= mt_e($job['recommendations']) ?></textarea>

<label>Customer Feedback</label>
<textarea name="customer_feedback"><?= mt_e($job['customer_feedback']) ?></textarea>

<button class="btn" type="submit">
Save Work Order
</button>

</form>

</div>

<?php endif; ?>

<div class="card">

<h2>Technician Assignments</h2>

<?php if ($canManage): ?>

<form method="post" action="assign.php" class="row">

<input
type="hidden"
name="csrf_token"
value="<?= mt_e(mt_csrf_token()) ?>"
>

<input type="hidden" name="maintenance_id" value="<?= $id ?>">

<div>
<label>Employee</label>

<select name="employee_id" required>
<option value="">Select active employee</option>

<?php foreach ($employees as $e): ?>

<option value="<?= (int)$e['id'] ?>">
<?= mt_e(
$e['first_name'] . ' ' .
$e['last_name'] . ' — ' .
$e['employee_code']
) ?>
</option>

<?php endforeach; ?>

</select>
</div>

<div>
<label>Assignment Role</label>
<input name="assignment_role" value="Technician">
</div>

<div class="actions">
<button class="btn" type="submit">
Assign Technician
</button>
</div>

</form>

<?php endif; ?>

<?php if ($assignments): ?>

<div class="table-scroll">

<table>

<thead>
<tr>
<th>Technician</th>
<th>Employee Code</th>
<th>Role</th>
<th>Status</th>

<?php if ($canManage): ?>
<th>Action</th>
<?php endif; ?>

</tr>
</thead>

<tbody>

<?php foreach ($assignments as $a): ?>

<tr>

<td>
<?= mt_e($a['first_name'] . ' ' . $a['last_name']) ?>
</td>

<td>
<?= mt_e($a['employee_code']) ?>
</td>

<td>
<?= mt_e($a['assignment_role']) ?>
</td>

<td>
<?= mt_e($a['assignment_status']) ?>
</td>

<?php if ($canManage): ?>

<td>

<form
method="post"
action="remove_assignment.php"
onsubmit="return confirm('Remove this technician from the work order?')"
>

<input
type="hidden"
name="csrf_token"
value="<?= mt_e(mt_csrf_token()) ?>"
>

<input
type="hidden"
name="assignment_id"
value="<?= (int)$a['id'] ?>"
>

<input
type="hidden"
name="maintenance_id"
value="<?= $id ?>"
>

<button class="btn danger" type="submit">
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

<?php else: ?>

<p class="muted">No technicians assigned.</p>

<?php endif; ?>

</div>

<div class="card">

<h2>Maintenance Checklist</h2>

<?php foreach ($tasks as $task): ?>

<?php if ($canManage): ?>

<form
method="post"
action="checklist_update.php"
style="border-top:1px solid #eaecf0;padding:12px 0"
>

<input
type="hidden"
name="csrf_token"
value="<?= mt_e(mt_csrf_token()) ?>"
>

<input
type="hidden"
name="task_id"
value="<?= (int)$task['id'] ?>"
>

<input
type="hidden"
name="maintenance_id"
value="<?= $id ?>"
>

<b><?= mt_e($task['task_title']) ?></b>

<div class="row">

<div>
<label>Status</label>

<select name="task_status">

<?php foreach (
['pending', 'in_progress', 'completed', 'not_applicable']
as $s
): ?>

<option
value="<?= mt_e($s) ?>"
<?= $task['task_status'] === $s ? 'selected' : '' ?>
>
<?= mt_e(ucwords(str_replace('_', ' ', $s))) ?>
</option>

<?php endforeach; ?>

</select>
</div>

<div>
<label>Notes</label>

<input
name="notes"
value="<?= mt_e($task['notes']) ?>"
>
</div>

</div>

<button class="btn light" type="submit">
Save Task
</button>

</form>

<?php else: ?>

<div style="border-top:1px solid #eaecf0;padding:12px 0">

<b><?= mt_e($task['task_title']) ?></b>

<p>
<b>Status:</b>
<?= mt_e(ucwords(str_replace('_', ' ', $task['task_status']))) ?>
</p>

<p>
<b>Notes:</b>
<?= nl2br(mt_e($task['notes'] ?: '—')) ?>
</p>

</div>

<?php endif; ?>

<?php endforeach; ?>

</div>

<div class="card">

<h2>Service History</h2>

<?php if (!$logs): ?>

<p class="muted">No service history recorded yet.</p>

<?php else: ?>

<div class="table-scroll">

<table>

<thead>
<tr>
<th>Date</th>
<th>Activity</th>
<th>Details</th>
<th>By</th>
</tr>
</thead>

<tbody>

<?php foreach ($logs as $l): ?>

<tr>

<td><?= mt_e($l['recorded_at']) ?></td>

<td><?= mt_e($l['log_title']) ?></td>

<td><?= nl2br(mt_e($l['log_description'])) ?></td>

<td><?= mt_e($l['full_name'] ?: 'System') ?></td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>

<?php endif; ?>

</div>

<?php mt_layout_end(); ?>
