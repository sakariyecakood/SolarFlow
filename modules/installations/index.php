
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'installations.view');

$canManage = sf_can($pdo, 'installations.manage');

/*
|--------------------------------------------------------------------------
| Installation Records
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
SELECT
i.*,
p.project_code,
p.project_name,
c.full_name AS customer_name
FROM installation_jobs i
INNER JOIN projects p ON p.id = i.project_id
INNER JOIN customers c ON c.id = p.customer_id
ORDER BY i.created_at DESC
");

$installations = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Dashboard Summary
|--------------------------------------------------------------------------
*/

$countStmt = $pdo->query("
SELECT
COUNT(*) AS total,
SUM(installation_status = 'planning') AS planning,
SUM(installation_status = 'in_progress') AS in_progress,
SUM(installation_status = 'completed') AS completed
FROM installation_jobs
");

$summary = $countStmt->fetch() ?: [];

$flash = ins_get_flash();

?>
<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Installation Management | SolarFlow</title>

<style>

* {
box-sizing: border-box;
}

body {
margin: 0;
padding: 25px;
background: #f4f6fa;
font-family: Arial, sans-serif;
color: #263247;
}

.container {
max-width: 1200px;
margin: auto;
}

.header {
display: flex;
justify-content: space-between;
align-items: center;
gap: 15px;
flex-wrap: wrap;
}

h1 {
margin: 0 0 8px;
}

.muted {
color: #718096;
}

.btn {
display: inline-block;
padding: 11px 16px;
background: #176b45;
color: white;
text-decoration: none;
border-radius: 7px;
font-weight: bold;
}

.btn:hover {
background: #105436;
}

.cards {
display: grid;
grid-template-columns: repeat(
auto-fit,
minmax(170px, 1fr)
);
gap: 15px;
margin: 25px 0;
}

.card,
.panel {
background: white;
padding: 20px;
border-radius: 10px;
box-shadow: 0 2px 8px #0000000a;
}

.number {
font-size: 27px;
font-weight: bold;
margin-top: 8px;
}

.panel {
overflow-x: auto;
}

table {
width: 100%;
border-collapse: collapse;
min-width: 850px;
}

th,
td {
text-align: left;
padding: 13px;
border-bottom: 1px solid #edf0f4;
}

th {
background: #f8fafc;
}

.status {
display: inline-block;
padding: 5px 9px;
border-radius: 20px;
background: #edf2f7;
font-size: 12px;
}

.progress {
height: 8px;
background: #e8edf2;
border-radius: 8px;
overflow: hidden;
min-width: 90px;
}

.progress span {
display: block;
height: 100%;
background: #168451;
}

.alert {
padding: 12px;
border-radius: 7px;
margin: 15px 0;
background: #e8f5ed;
color: #176b45;
}

.empty {
text-align: center;
padding: 35px;
color: #718096;
}

a.view {
color: #176b45;
font-weight: bold;
text-decoration: none;
}

a.view:hover {
text-decoration: underline;
}

@media(max-width: 600px) {

body {
padding: 12px;
}

.card,
.panel {
padding: 15px;
}

.header {
align-items: flex-start;
}

}

</style>

</head>

<body>

<div class="container">

<!-- Header -->

<div class="header">

<div>
<h1>Installation Management</h1>

<div class="muted">
Manage solar installation projects and field work.
</div>
</div>

<?php if ($canManage): ?>

<a class="btn" href="create.php">
+ New Installation
</a>

<?php endif; ?>

</div>


<!-- Flash Message -->

<?php if ($flash): ?>

<div class="alert">
<?= ins_e($flash['message'] ?? '') ?>
</div>

<?php endif; ?>


<!-- Summary Cards -->

<div class="cards">

<div class="card">
<div class="muted">Total Installations</div>

<div class="number">
<?= (int)($summary['total'] ?? 0) ?>
</div>
</div>


<div class="card">
<div class="muted">Planning</div>

<div class="number">
<?= (int)($summary['planning'] ?? 0) ?>
</div>
</div>


<div class="card">
<div class="muted">In Progress</div>

<div class="number">
<?= (int)($summary['in_progress'] ?? 0) ?>
</div>
</div>


<div class="card">
<div class="muted">Completed</div>

<div class="number">
<?= (int)($summary['completed'] ?? 0) ?>
</div>
</div>

</div>


<!-- Installation Records -->

<div class="panel">

<h2>Installation Records</h2>

<?php if (!$installations): ?>

<div class="empty">

<h3>No installations created yet</h3>

<p>
Create an installation record for an existing project.
</p>

<?php if ($canManage): ?>

<a class="btn" href="create.php">
Create Installation
</a>

<?php endif; ?>

</div>

<?php else: ?>

<table>

<thead>

<tr>
<th>Installation Code</th>
<th>Project</th>
<th>Customer</th>
<th>Schedule</th>
<th>Status</th>
<th>Progress</th>
<th>Action</th>
</tr>

</thead>

<tbody>

<?php foreach ($installations as $item): ?>

<?php
$progress = max(
0,
min(100, (int)$item['progress_percent'])
);
?>

<tr>

<td>
<strong>
<?= ins_e($item['installation_code']) ?>
</strong>
</td>


<td>

<?= ins_e($item['project_name']) ?>

<br>

<small class="muted">
<?= ins_e($item['project_code']) ?>
</small>

</td>


<td>
<?= ins_e($item['customer_name']) ?>
</td>


<td>

<?= ins_e(
$item['scheduled_start'] ?: 'Not scheduled'
) ?>

<br>

<small class="muted">
<?= ins_e($item['scheduled_end'] ?: '') ?>
</small>

</td>


<td>

<span class="status">

<?= ins_e(
ucwords(
str_replace(
'_',
' ',
$item['installation_status']
)
)
) ?>

</span>

</td>


<td>

<strong>
<?= $progress ?>%
</strong>

<div class="progress">

<span style="width: <?= $progress ?>%"></span>

</div>

</td>


<td>

<a
class="view"
href="view.php?id=<?= (int)$item['id'] ?>"
>
View Details
</a>

</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

<?php endif; ?>

</div>

</div>

</body>
</html>
