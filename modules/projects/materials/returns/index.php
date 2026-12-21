
<?php

require_once __DIR__ . '/common.php';

/*
|--------------------------------------------------------------------------
| Permission
|--------------------------------------------------------------------------
*/

projectRequire('projects.view');

$projectId = filter_input(INPUT_GET, 'project_id', FILTER_VALIDATE_INT);

if (!$projectId || $projectId < 1) {
http_response_code(400);
exit('Invalid project ID.');
}

try {
$project = pmr_project($pdo, $projectId);
} catch (Throwable $e) {
http_response_code(404);
exit(pmr_e($e->getMessage()));
}

$flash = pmr_get_flash();

$canReturn = function_exists('projectCan')
&& projectCan('projects.update');

/*
|--------------------------------------------------------------------------
| Issued Materials and Return Balances
|--------------------------------------------------------------------------
*/

$sql = "
SELECT
pm.id,
pm.reference_number AS issue_reference,
pm.quantity AS issued_quantity,
pm.valued_quantity_used,
pm.unknown_quantity_used,
pm.valued_unit_cost,
pm.inventory_cost,
pm.cost_status,
pm.issued_at,
p.product_name AS product_name,
p.sku,
p.unit,
w.warehouse_name AS warehouse_name,
COALESCE(r.returned_quantity, 0) AS returned_quantity,
COALESCE(r.returned_valued, 0) AS returned_valued,
COALESCE(r.returned_unknown, 0) AS returned_unknown
FROM project_materials pm
INNER JOIN products p ON p.id = pm.product_id
INNER JOIN warehouses w ON w.id = pm.warehouse_id
LEFT JOIN (
SELECT
project_material_id,
SUM(quantity) AS returned_quantity,
SUM(valued_quantity_returned) AS returned_valued,
SUM(unknown_quantity_returned) AS returned_unknown
FROM project_material_returns
GROUP BY project_material_id
) r ON r.project_material_id = pm.id
WHERE pm.project_id = ?
ORDER BY pm.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$projectId]);
$materials = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Return History
|--------------------------------------------------------------------------
*/

$returnStmt = $pdo->prepare("
SELECT
r.reference_number,
r.quantity,
r.valued_quantity_returned,
r.unknown_quantity_returned,
r.inventory_cost_returned,
r.reason,
r.returned_at,
p.product_name AS product_name,
p.sku,
w.warehouse_name AS warehouse_name,
u.full_name
FROM project_material_returns r
INNER JOIN products p ON p.id = r.product_id
INNER JOIN warehouses w ON w.id = r.warehouse_id
LEFT JOIN users u ON u.id = r.returned_by
WHERE r.project_id = ?
ORDER BY r.id DESC
");

$returnStmt->execute([$projectId]);
$returns = $returnStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Summary Statistics
|--------------------------------------------------------------------------
*/

$totalIssued = 0.0;
$totalReturned = 0.0;
$totalReturnable = 0.0;
$totalReturnCost = 0.0;

foreach ($materials as $material) {
$issued = (float)$material['issued_quantity'];
$returned = (float)$material['returned_quantity'];

$totalIssued += $issued;
$totalReturned += $returned;
$totalReturnable += max(0, $issued - $returned);
}

foreach ($returns as $return) {
$totalReturnCost += (float)$return['inventory_cost_returned'];
}

$projectAllowsReturn = !in_array(
$project['project_status'],
['completed', 'cancelled'],
true
);

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Material Returns</title>

<style>
*{box-sizing:border-box}
body{font-family:Arial,sans-serif;background:#f4f6f9;color:#172033;margin:0;padding:24px}
.container{max-width:1200px;margin:auto}
.header,.panel,.stat{background:#fff;border-radius:12px;padding:20px;margin-bottom:18px;box-shadow:0 2px 10px #0000000b}
.header h1{margin:0 0 8px}
.muted{color:#64748b}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px}
.stat strong{display:block;font-size:25px;margin-top:8px}
table{width:100%;border-collapse:collapse;min-width:850px}
th,td{padding:12px;text-align:left;border-bottom:1px solid #e5e7eb;font-size:14px}
th{background:#f8fafc}
.table-wrap{overflow-x:auto}
.btn{display:inline-block;padding:10px 14px;border-radius:7px;background:#0f766e;color:white;text-decoration:none;border:0;cursor:pointer}
.btn.secondary{background:#475569}
.alert{padding:13px;border-radius:8px;margin-bottom:16px}
.success{background:#dcfce7;color:#166534}
.error{background:#fee2e2;color:#991b1b}
input[type=number],input[type=text]{padding:9px;border:1px solid #cbd5e1;border-radius:6px;width:110px}
small{color:#64748b}
@media(max-width:600px){body{padding:12px}.header,.panel,.stat{padding:14px}}
</style>
</head>

<body>
<div class="container">

<div class="header">
<h1>Material Returns</h1>

<strong><?= pmr_e($project['project_name']) ?></strong>

<div class="muted">
<?= pmr_e($project['project_code']) ?>
</div>

<p>
<a class="btn secondary"
href="../index.php?project_id=<?= (int)$projectId ?>">
Back to Project Materials
</a>

<a class="btn secondary"
href="../../view.php?id=<?= (int)$projectId ?>">
Back to Project
</a>
</p>
</div>

<?php if ($flash): ?>
<div class="alert <?= ($flash['type'] ?? '') === 'success' ? 'success' : 'error' ?>">
<?= pmr_e($flash['message'] ?? '') ?>
</div>
<?php endif; ?>

<div class="stats">

<div class="stat">
Total Issued
<strong><?= number_format($totalIssued, 2) ?></strong>
</div>

<div class="stat">
Total Returned
<strong><?= number_format($totalReturned, 2) ?></strong>
</div>

<div class="stat">
Available to Return
<strong><?= number_format($totalReturnable, 2) ?></strong>
</div>

<div class="stat">
Returned Inventory Cost
<strong><?= pmr_money($totalReturnCost) ?></strong>
</div>

</div>

<div class="panel">

<h2>Materials Available for Return</h2>

<p class="muted">
Only quantities previously issued to this project can be returned.
</p>

<div class="table-wrap">
<table>

<thead>
<tr>
<th>Issue Reference</th>
<th>Product</th>
<th>Warehouse</th>
<th>Issued</th>
<th>Returned</th>
<th>Remaining</th>
<th>Cost Status</th>
<th>Return</th>
</tr>
</thead>

<tbody>

<?php if (!$materials): ?>

<tr>
<td colspan="8">No materials have been issued to this project.</td>
</tr>

<?php else: ?>

<?php foreach ($materials as $m):

$remaining = max(
0,
(float)$m['issued_quantity'] - (float)$m['returned_quantity']
);

?>

<tr>

<td><?= pmr_e($m['issue_reference']) ?></td>

<td>
<strong><?= pmr_e($m['product_name']) ?></strong><br>
<small><?= pmr_e($m['sku']) ?></small>
</td>

<td><?= pmr_e($m['warehouse_name']) ?></td>

<td>
<?= number_format((float)$m['issued_quantity'], 2) ?>
<?= pmr_e($m['unit']) ?>
</td>

<td><?= number_format((float)$m['returned_quantity'], 2) ?></td>

<td>
<strong><?= number_format($remaining, 2) ?></strong>
</td>

<td><?= pmr_e(ucfirst($m['cost_status'])) ?></td>

<td>

<?php if ($canReturn && $remaining > 0 && $projectAllowsReturn): ?>

<form method="post" action="create.php">

<input type="hidden"
name="csrf_token"
value="<?= pmr_e(pmr_csrf_token()) ?>">

<input type="hidden"
name="project_id"
value="<?= (int)$projectId ?>">

<input type="hidden"
name="project_material_id"
value="<?= (int)$m['id'] ?>">

<input type="number"
name="quantity"
min="0.01"
max="<?= pmr_e(number_format($remaining, 2, '.', '')) ?>"
step="0.01"
required
placeholder="Quantity">

<br><br>

<input type="text"
name="reason"
maxlength="500"
placeholder="Return reason">

<br><br>

<button class="btn" type="submit">
Return to Stock
</button>

</form>

<?php elseif (!$canReturn): ?>

<small>Permission required: projects.update</small>

<?php else: ?>

<small>No return available</small>

<?php endif; ?>

</td>
</tr>

<?php endforeach; ?>
<?php endif; ?>

</tbody>
</table>
</div>
</div>

<div class="panel">

<h2>Return History</h2>

<div class="table-wrap">
<table>

<thead>
<tr>
<th>Reference</th>
<th>Product</th>
<th>Warehouse</th>
<th>Quantity</th>
<th>Known Units</th>
<th>Unknown Units</th>
<th>Inventory Cost</th>
<th>Reason</th>
<th>Returned By</th>
<th>Date</th>
</tr>
</thead>

<tbody>

<?php if (!$returns): ?>

<tr>
<td colspan="10">No materials have been returned yet.</td>
</tr>

<?php else: ?>

<?php foreach ($returns as $r): ?>

<tr>

<td><?= pmr_e($r['reference_number']) ?></td>

<td>
<?= pmr_e($r['product_name']) ?><br>
<small><?= pmr_e($r['sku']) ?></small>
</td>

<td><?= pmr_e($r['warehouse_name']) ?></td>

<td><?= number_format((float)$r['quantity'], 2) ?></td>

<td><?= number_format((float)$r['valued_quantity_returned'], 2) ?></td>

<td><?= number_format((float)$r['unknown_quantity_returned'], 2) ?></td>

<td><?= pmr_money($r['inventory_cost_returned']) ?></td>

<td><?= pmr_e($r['reason']) ?></td>

<td><?= pmr_e($r['full_name'] ?? 'Unknown') ?></td>

<td><?= pmr_e($r['returned_at']) ?></td>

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
