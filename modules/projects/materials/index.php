
<?php

require_once __DIR__ . '/common.php';

/*
|--------------------------------------------------------------------------
| Permission Protection
|--------------------------------------------------------------------------
*/

projectRequire('projects.view');

$projectId = pm_project_id();
$project = pm_get_project($projectId);

/*
|--------------------------------------------------------------------------
| Project Materials Summary
|--------------------------------------------------------------------------
*/

$summaryStmt = $pdo->prepare("
SELECT
COUNT(pm.id) AS records_count,
COALESCE(SUM(pm.quantity), 0) AS issued_quantity,
COALESCE(SUM(pm.valued_quantity_used), 0) AS issued_valued,
COALESCE(SUM(pm.unknown_quantity_used), 0) AS issued_unknown,
COALESCE(SUM(pm.inventory_cost), 0) AS issued_cost,

COALESCE(SUM(r.returned_quantity), 0) AS returned_quantity,
COALESCE(SUM(r.returned_valued), 0) AS returned_valued,
COALESCE(SUM(r.returned_unknown), 0) AS returned_unknown,
COALESCE(SUM(r.returned_cost), 0) AS returned_cost

FROM project_materials pm

LEFT JOIN (
SELECT
project_material_id,
SUM(quantity) AS returned_quantity,
SUM(valued_quantity_returned) AS returned_valued,
SUM(unknown_quantity_returned) AS returned_unknown,
SUM(inventory_cost_returned) AS returned_cost
FROM project_material_returns
GROUP BY project_material_id
) r ON r.project_material_id = pm.id

WHERE pm.project_id = ?
");

$summaryStmt->execute([$projectId]);

$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);

$summary['remaining_quantity'] =
(float) $summary['issued_quantity']
- (float) $summary['returned_quantity'];

$summary['remaining_unknown'] =
(float) $summary['issued_unknown']
- (float) $summary['returned_unknown'];

$summary['remaining_cost'] =
(float) $summary['issued_cost']
- (float) $summary['returned_cost'];

/*
|--------------------------------------------------------------------------
| Issued Materials List
|--------------------------------------------------------------------------
*/

$listStmt = $pdo->prepare("
SELECT
pm.*,

p.product_name AS product_name,
p.sku,
p.unit,

w.warehouse_name AS warehouse_name,

u.full_name AS issued_by_name,

COALESCE(r.returned_quantity, 0) AS returned_quantity,
COALESCE(r.returned_valued, 0) AS returned_valued,
COALESCE(r.returned_unknown, 0) AS returned_unknown,
COALESCE(r.returned_cost, 0) AS returned_cost

FROM project_materials pm

INNER JOIN products p
ON p.id = pm.product_id

INNER JOIN warehouses w
ON w.id = pm.warehouse_id

LEFT JOIN users u
ON u.id = pm.issued_by

LEFT JOIN (
SELECT
project_material_id,
SUM(quantity) AS returned_quantity,
SUM(valued_quantity_returned) AS returned_valued,
SUM(unknown_quantity_returned) AS returned_unknown,
SUM(inventory_cost_returned) AS returned_cost
FROM project_material_returns
GROUP BY project_material_id
) r ON r.project_material_id = pm.id

WHERE pm.project_id = ?

ORDER BY pm.issued_at DESC, pm.id DESC
");

$listStmt->execute([$projectId]);

$materials = $listStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Permissions
|--------------------------------------------------------------------------
*/

$canUpdate = projectCan('projects.update');

/*
|--------------------------------------------------------------------------
| Flash Message
|--------------------------------------------------------------------------
*/

$flash = pm_get_flash();

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Project Materials | SolarFlow</title>

<style>
*{box-sizing:border-box}

body{
margin:0;
padding:25px;
background:#f4f7fb;
color:#1e293b;
font-family:Arial,sans-serif
}

.container{
max-width:1300px;
margin:auto
}

.header{
display:flex;
justify-content:space-between;
align-items:center;
gap:15px;
flex-wrap:wrap;
margin-bottom:22px
}

h1{margin:0 0 8px}

.muted{color:#64748b}

.card{
background:white;
padding:22px;
border-radius:12px;
margin-bottom:20px;
box-shadow:0 2px 10px rgba(0,0,0,.05)
}

.stats{
display:grid;
grid-template-columns:repeat(auto-fit,minmax(170px,1fr));
gap:14px
}

.stat{
border:1px solid #e2e8f0;
border-radius:9px;
padding:17px
}

.stat small{
display:block;
color:#64748b;
margin-bottom:9px
}

.stat strong{font-size:22px}

.button{
display:inline-block;
padding:11px 16px;
border-radius:7px;
text-decoration:none;
border:0;
font-weight:bold;
cursor:pointer;
font-size:13px;
margin:3px
}

.primary{background:#2563eb;color:white}
.secondary{background:#e2e8f0;color:#334155}
.return-button{background:#0f766e;color:white}

.alert{
padding:13px;
border-radius:7px;
margin-bottom:18px
}

.success{background:#dcfce7;color:#166534}
.error{background:#fee2e2;color:#991b1b}

.table-wrap{overflow-x:auto}

table{
width:100%;
border-collapse:collapse;
min-width:1000px
}

th,td{
padding:13px 11px;
text-align:left;
border-bottom:1px solid #e2e8f0;
font-size:13px
}

th{
background:#f8fafc;
color:#475569
}

.tag{
display:inline-block;
padding:5px 9px;
border-radius:20px;
font-size:11px;
font-weight:bold
}

.valued{background:#dcfce7;color:#166534}
.partial{background:#fef3c7;color:#92400e}
.unknown{background:#e2e8f0;color:#475569}

.empty{
text-align:center;
padding:35px;
color:#64748b
}

@media(max-width:550px){
body{padding:13px}
}
</style>

</head>

<body>

<div class="container">

<div class="header">

<div>
<h1>Project Materials</h1>

<div class="muted">
<?= pm_e($project['project_name']) ?>
·
<?= pm_e($project['project_code']) ?>
</div>
</div>

<div>

<?php if ($canUpdate): ?>

<a class="button primary"
href="issue.php?project_id=<?= $projectId ?>">
+ Issue Materials
</a>

<a class="button return-button"
href="returns/index.php?project_id=<?= $projectId ?>">
Material Returns
</a>

<?php endif; ?>

<a class="button secondary"
href="../view.php?id=<?= $projectId ?>">
Back to Project
</a>

</div>

</div>

<?php if ($flash): ?>

<?php
$flashType = $flash['type'] === 'success'
? 'success'
: 'error';
?>

<div class="alert <?= $flashType ?>">
<?= pm_e($flash['message']) ?>
</div>

<?php endif; ?>

<div class="card">

<div class="stats">

<div class="stat">
<small>Material Records</small>
<strong>
<?= number_format((int)$summary['records_count']) ?>
</strong>
</div>

<div class="stat">
<small>Total Issued</small>
<strong>
<?= number_format((float)$summary['issued_quantity'], 2) ?>
</strong>
</div>

<div class="stat">
<small>Total Returned</small>
<strong>
<?= number_format((float)$summary['returned_quantity'], 2) ?>
</strong>
</div>

<div class="stat">
<small>Net Materials Used</small>
<strong>
<?= number_format((float)$summary['remaining_quantity'], 2) ?>
</strong>
</div>

<div class="stat">
<small>Net Known Cost</small>
<strong>
<?= pm_money($summary['remaining_cost']) ?>
</strong>
</div>

<div class="stat">
<small>Unknown Cost Units Remaining</small>
<strong>
<?= number_format((float)$summary['remaining_unknown'], 2) ?>
</strong>
</div>

</div>

</div>

<div class="card">

<h2>Issued Materials</h2>

<div class="table-wrap">

<table>

<thead>
<tr>
<th>Reference</th>
<th>Product</th>
<th>Warehouse</th>
<th>Issued</th>
<th>Returned</th>
<th>Net Used</th>
<th>Known Units Remaining</th>
<th>Unknown Units Remaining</th>
<th>Net Cost</th>
<th>Cost Status</th>
<th>Issued At</th>
</tr>
</thead>

<tbody>

<?php if (!$materials): ?>

<tr>
<td colspan="11" class="empty">
No materials have been issued to this project yet.
</td>
</tr>

<?php else: ?>

<?php foreach ($materials as $item): ?>

<?php

$issued = (float)$item['quantity'];
$returned = (float)$item['returned_quantity'];

$netUsed = max(0, $issued - $returned);

$knownRemaining = max(
0,
(float)$item['valued_quantity_used']
- (float)$item['returned_valued']
);

$unknownRemaining = max(
0,
(float)$item['unknown_quantity_used']
- (float)$item['returned_unknown']
);

$netCost = max(
0,
(float)$item['inventory_cost']
- (float)$item['returned_cost']
);

?>

<tr>

<td>
<?= pm_e($item['reference_number']) ?>
</td>

<td>
<strong>
<?= pm_e($item['product_name']) ?>
</strong>
<br>
<small>
<?= pm_e($item['sku']) ?>
</small>
</td>

<td>
<?= pm_e($item['warehouse_name']) ?>
</td>

<td>
<?= number_format($issued, 2) ?>
<?= pm_e($item['unit']) ?>
</td>

<td>
<?= number_format($returned, 2) ?>
</td>

<td>
<strong>
<?= number_format($netUsed, 2) ?>
</strong>
</td>

<td>
<?= number_format($knownRemaining, 2) ?>
</td>

<td>
<?= number_format($unknownRemaining, 2) ?>
</td>

<td>
<?= pm_money($netCost) ?>
</td>

<td>
<span class="tag <?= pm_e($item['cost_status']) ?>">
<?= ucfirst(pm_e($item['cost_status'])) ?>
</span>
</td>

<td>
<?= pm_e($item['issued_at']) ?>
</td>

</tr>

<?php endforeach; ?>

<?php endif; ?>

</tbody>

</table>

</div>

</div>

</div>

</body>
</html>
