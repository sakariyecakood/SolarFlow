
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'maintenance.view');

$canManage = sf_can($pdo, 'maintenance.manage');

/*
|--------------------------------------------------------------------------
| Maintenance Statistics
|--------------------------------------------------------------------------
*/

$counts = $pdo->query(
"SELECT
COUNT(*) AS total,
COALESCE(SUM(job_status = 'requested'), 0) AS requested,
COALESCE(SUM(job_status = 'scheduled'), 0) AS scheduled,
COALESCE(SUM(job_status = 'in_progress'), 0) AS in_progress,
COALESCE(SUM(job_status = 'completed'), 0) AS completed
FROM maintenance_jobs"
)->fetch() ?: [];

/*
|--------------------------------------------------------------------------
| Work Orders
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query(
"SELECT
m.*,
c.full_name AS customer_name
FROM maintenance_jobs m
INNER JOIN customers c ON c.id = m.customer_id
ORDER BY m.created_at DESC, m.id DESC"
);

$jobs = $stmt->fetchAll();

mt_layout_start('Maintenance Management');

?>

<div class="grid">

<div class="card">
<div class="muted">All Work Orders</div>
<div class="stat">
<?= (int)($counts['total'] ?? 0) ?>
</div>
</div>

<div class="card">
<div class="muted">Requested</div>
<div class="stat">
<?= (int)($counts['requested'] ?? 0) ?>
</div>
</div>

<div class="card">
<div class="muted">In Progress</div>
<div class="stat">
<?= (int)($counts['in_progress'] ?? 0) ?>
</div>
</div>

<div class="card">
<div class="muted">Completed</div>
<div class="stat">
<?= (int)($counts['completed'] ?? 0) ?>
</div>
</div>

</div>

<div class="card">

<div class="top">

<div>
<h2>Maintenance Work Orders</h2>
<div class="muted">
Track customer service and repair work.
</div>
</div>

<?php if ($canManage): ?>
<a class="btn" href="create.php">
+ New Work Order
</a>
<?php endif; ?>

</div>

<?php if (!$jobs): ?>

<p class="muted">
No maintenance work orders yet.
<?php if ($canManage): ?>
Create the first work order.
<?php endif; ?>
</p>

<?php else: ?>

<div class="table-scroll">

<table>

<thead>
<tr>
<th>Code</th>
<th>Title</th>
<th>Customer</th>
<th>Type</th>
<th>Priority</th>
<th>Status</th>
<th>Scheduled</th>
<th>Action</th>
</tr>
</thead>

<tbody>

<?php foreach ($jobs as $job): ?>

<tr>

<td>
<?= mt_e($job['job_code']) ?>
</td>

<td>
<?= mt_e($job['job_title']) ?>
</td>

<td>
<?= mt_e($job['customer_name']) ?>
</td>

<td>
<?= mt_e(ucfirst($job['job_type'])) ?>
</td>

<td>
<?= mt_e(ucfirst($job['priority'])) ?>
</td>

<td>
<span class="pill">
<?= mt_e(
ucfirst(
str_replace(
'_',
' ',
$job['job_status']
)
)
) ?>
</span>
</td>

<td>
<?= mt_e($job['scheduled_date'] ?: '—') ?>
</td>

<td>
<a
class="btn light"
href="view.php?id=<?= (int)$job['id'] ?>"
>
Open
</a>
</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>

<?php endif; ?>

</div>

<?php mt_layout_end(); ?>
