
<?php

require_once __DIR__ . '/common.php';

/*
|--------------------------------------------------------------------------
| Permission Protection
|--------------------------------------------------------------------------
*/

projectRequire('projects.update');

/*
|--------------------------------------------------------------------------
| Load Project
|--------------------------------------------------------------------------
*/

$projectId = pm_project_id();
$project = pm_get_project($projectId);

$error = '';

$projectClosed = in_array(
$project['project_status'],
['completed', 'cancelled'],
true
);

/*
|--------------------------------------------------------------------------
| Handle Material Issue
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

pm_verify_csrf();

$productId = filter_input(
INPUT_POST,
'product_id',
FILTER_VALIDATE_INT
);

$warehouseId = filter_input(
INPUT_POST,
'warehouse_id',
FILTER_VALIDATE_INT
);

$quantity = filter_input(
INPUT_POST,
'quantity',
FILTER_VALIDATE_FLOAT
);

$notes = trim((string)($_POST['notes'] ?? ''));

if (!$productId || $productId < 1 ||
!$warehouseId || $warehouseId < 1 ||
$quantity === false || $quantity === null ||
$quantity <= 0) {

$error = 'Please select a product, warehouse and valid quantity.';

} elseif ($projectClosed) {

$error = 'Materials cannot be issued to a completed or cancelled project.';

} else {

try {

$pdo->beginTransaction();

/*
|--------------------------------------------------------------------------
| Lock Project
|--------------------------------------------------------------------------
*/

$projectLock = $pdo->prepare("
SELECT id, project_status, project_code
FROM projects
WHERE id = ?
FOR UPDATE
");

$projectLock->execute([$projectId]);

$lockedProject = $projectLock->fetch(PDO::FETCH_ASSOC);

if (
!$lockedProject ||
in_array(
$lockedProject['project_status'],
['completed', 'cancelled'],
true
)
) {
throw new RuntimeException(
'This project cannot receive materials.'
);
}

/*
|--------------------------------------------------------------------------
| Validate Product
|--------------------------------------------------------------------------
*/

$productStmt = $pdo->prepare("
SELECT id, product_name AS name, sku, unit
FROM products
WHERE id = ?
AND product_status = 'active'
LIMIT 1
");

$productStmt->execute([$productId]);

$product = $productStmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
throw new RuntimeException(
'Selected product is not active or does not exist.'
);
}

/*
|--------------------------------------------------------------------------
| Validate Warehouse
|--------------------------------------------------------------------------
*/

$warehouseStmt = $pdo->prepare("
SELECT id, warehouse_name AS name
FROM warehouses
WHERE id = ?
LIMIT 1
");

$warehouseStmt->execute([$warehouseId]);

$warehouse = $warehouseStmt->fetch(PDO::FETCH_ASSOC);

if (!$warehouse) {
throw new RuntimeException(
'Selected warehouse does not exist.'
);
}

/*
|--------------------------------------------------------------------------
| Lock Inventory Cost Balance
|--------------------------------------------------------------------------
*/

$balanceStmt = $pdo->prepare("
SELECT *
FROM inventory_cost_balances
WHERE product_id = ?
AND warehouse_id = ?
FOR UPDATE
");

$balanceStmt->execute([
$productId,
$warehouseId
]);

$balance = $balanceStmt->fetch(PDO::FETCH_ASSOC);

if (!$balance) {
throw new RuntimeException(
'No inventory cost balance exists for this product and warehouse. Check stock setup first.'
);
}

/*
|--------------------------------------------------------------------------
| Validate Inventory Quantities
|--------------------------------------------------------------------------
*/

$onHand = round(
(float)$balance['quantity_on_hand'],
2
);

$valuedQty = round(
(float)$balance['valued_quantity'],
2
);

$unknownQty = round(
(float)$balance['unknown_quantity'],
2
);

$inventoryValue = round(
(float)$balance['inventory_value'],
2
);

if (
$onHand < 0 ||
$valuedQty < 0 ||
$unknownQty < 0 ||
$inventoryValue < 0 ||
abs(($valuedQty + $unknownQty) - $onHand) > 0.01
) {
throw new RuntimeException(
'Inventory valuation quantities do not match the stock balance. No changes were made.'
);
}

if ($quantity > $onHand + 0.0001) {
throw new RuntimeException(
'Insufficient stock. Available quantity: ' .
number_format($onHand, 2)
);
}

/*
|--------------------------------------------------------------------------
| Consume Unknown-Cost Units First
|--------------------------------------------------------------------------
*/

$unknownUsed = min(
(float)$quantity,
$unknownQty
);

$remainingToConsume =
(float)$quantity - $unknownUsed;

$valuedUsed = $remainingToConsume;

if ($valuedUsed > $valuedQty + 0.0001) {
throw new RuntimeException(
'Inventory valuation data is inconsistent.'
);
}

/*
|--------------------------------------------------------------------------
| Calculate Known Inventory Cost
|--------------------------------------------------------------------------
*/

$unitCost = null;
$inventoryCost = 0.00;

if ($valuedUsed > 0) {

if (
$valuedQty <= 0 ||
$balance['weighted_average_cost'] === null
) {
throw new RuntimeException(
'Known-cost inventory is missing its average cost. No changes were made.'
);
}

$unitCost = (float)$balance['weighted_average_cost'];

$inventoryCost = round(
$valuedUsed * $unitCost,
2
);

if ($inventoryCost > $inventoryValue + 0.01) {
throw new RuntimeException(
'Calculated issue cost exceeds the recorded inventory value.'
);
}
}

/*
|--------------------------------------------------------------------------
| Calculate New Inventory Balance
|--------------------------------------------------------------------------
*/

$newOnHand = round(
$onHand - (float)$quantity,
2
);

$newValuedQty = round(
$valuedQty - $valuedUsed,
2
);

$newUnknownQty = round(
$unknownQty - $unknownUsed,
2
);

$newInventoryValue = round(
$inventoryValue - $inventoryCost,
2
);

if (
$newOnHand < -0.001 ||
$newValuedQty < -0.001 ||
$newUnknownQty < -0.001 ||
$newInventoryValue < -0.01
) {
throw new RuntimeException(
'Inventory balance would become negative.'
);
}

$newOnHand = max(0, $newOnHand);
$newValuedQty = max(0, $newValuedQty);
$newUnknownQty = max(0, $newUnknownQty);
$newInventoryValue = max(0, $newInventoryValue);

if ($newValuedQty <= 0.0001) {

$newValuedQty = 0;
$newInventoryValue = 0;
$newAverageCost = null;

} else {

$newAverageCost = round(
$newInventoryValue / $newValuedQty,
4
);
}

if ($newValuedQty <= 0.0001) {

$valuationStatus = 'unvalued';

} elseif ($newUnknownQty > 0.0001) {

$valuationStatus = 'partial';

} else {

$valuationStatus = 'valued';
}

/*
|--------------------------------------------------------------------------
| Generate Reference
|--------------------------------------------------------------------------
*/

$reference = 'PM-' .
date('Ymd') . '-' .
strtoupper(bin2hex(random_bytes(4)));

/*
|--------------------------------------------------------------------------
| Create Stock Movement
|--------------------------------------------------------------------------
*/

$movementNotes =
'Project issue: ' . $lockedProject['project_code'];

if ($notes !== '') {
$movementNotes .= ' | ' . $notes;
}

$movementStmt = $pdo->prepare("
INSERT INTO stock_movements (
product_id,
warehouse_id,
movement_type,
quantity,
reference_number,
notes,
created_by
) VALUES (?, ?, 'out', ?, ?, ?, ?)
");

$movementStmt->execute([
$productId,
$warehouseId,
$quantity,
$reference,
$movementNotes,
(int)$_SESSION['user_id']
]);

$movementId = (int)$pdo->lastInsertId();

/*
|--------------------------------------------------------------------------
| Determine Cost Status
|--------------------------------------------------------------------------
*/

if ($unknownUsed > 0 && $valuedUsed > 0) {

$costStatus = 'partial';

} elseif ($unknownUsed > 0) {

$costStatus = 'unknown';

} else {

$costStatus = 'valued';
}

/*
|--------------------------------------------------------------------------
| Record Project Material
|--------------------------------------------------------------------------
*/

$materialStmt = $pdo->prepare("
INSERT INTO project_materials (
project_id,
product_id,
warehouse_id,
reference_number,
quantity,
valued_quantity_used,
unknown_quantity_used,
valued_unit_cost,
inventory_cost,
cost_status,
movement_id,
notes,
issued_by
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$materialStmt->execute([
$projectId,
$productId,
$warehouseId,
$reference,
$quantity,
$valuedUsed,
$unknownUsed,
$unitCost,
$inventoryCost,
$costStatus,
$movementId,
$notes !== '' ? $notes : null,
(int)$_SESSION['user_id']
]);

/*
|--------------------------------------------------------------------------
| Update Inventory Balance
|--------------------------------------------------------------------------
*/

$updateBalance = $pdo->prepare("
UPDATE inventory_cost_balances
SET
quantity_on_hand = ?,
valued_quantity = ?,
unknown_quantity = ?,
inventory_value = ?,
weighted_average_cost = ?,
valuation_status = ?
WHERE id = ?
");

$updateBalance->execute([
$newOnHand,
$newValuedQty,
$newUnknownQty,
$newInventoryValue,
$newAverageCost,
$valuationStatus,
(int)$balance['id']
]);

/*
|--------------------------------------------------------------------------
| Commit Transaction
|--------------------------------------------------------------------------
*/

$pdo->commit();

pm_flash(
'success',
'Materials issued successfully. Reference: ' .
$reference .
'. Recorded inventory cost: ' .
pm_money($inventoryCost)
);

pm_redirect(
'index.php?project_id=' . $projectId
);

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log(
'Project material issue error: ' . $e->getMessage()
);

$error = $e instanceof PDOException
? 'The operation could not be completed. Please check the database structure and try again.'
: $e->getMessage();
}
}
}

/*
|--------------------------------------------------------------------------
| Load Active Products
|--------------------------------------------------------------------------
*/

$products = $pdo->query("
SELECT id, product_name AS name, sku, unit
FROM products
WHERE product_status = 'active'
ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Load Warehouses
|--------------------------------------------------------------------------
*/

$warehouses = $pdo->query("
SELECT id, warehouse_name AS name
FROM warehouses
ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Issue Project Materials | SolarFlow</title>

<style>
* { box-sizing: border-box; }

body {
margin: 0;
padding: 25px;
background: #f4f7fb;
color: #1e293b;
font-family: Arial, sans-serif;
}

.container {
max-width: 720px;
margin: auto;
}

.card {
background: white;
padding: 25px;
border-radius: 12px;
box-shadow: 0 2px 10px rgba(0,0,0,.05);
}

h1 { margin-top: 0; }

.muted { color: #64748b; }

label {
display: block;
font-weight: bold;
font-size: 13px;
margin: 17px 0 7px;
}

input, select, textarea {
width: 100%;
padding: 12px;
border: 1px solid #cbd5e1;
border-radius: 7px;
font-size: 14px;
}

textarea {
min-height: 100px;
resize: vertical;
}

.button {
display: inline-block;
padding: 12px 17px;
border-radius: 7px;
border: 0;
text-decoration: none;
font-weight: bold;
cursor: pointer;
margin-top: 20px;
}

.primary { background: #2563eb; color: white; }
.secondary { background: #e2e8f0; color: #334155; }

.alert {
padding: 13px;
border-radius: 7px;
background: #fee2e2;
color: #991b1b;
margin-bottom: 15px;
}

.notice {
margin-top: 18px;
padding: 14px;
background: #eff6ff;
border-radius: 8px;
color: #1e40af;
font-size: 13px;
line-height: 1.6;
}

@media(max-width: 600px) {
body { padding: 12px; }
}
</style>

</head>

<body>

<div class="container">

<div class="card">

<h1>Issue Project Materials</h1>

<p class="muted">
Project: <strong><?= pm_e($project['project_name']) ?></strong><br>
Code: <?= pm_e($project['project_code']) ?>
</p>

<?php if ($error !== ''): ?>

<div class="alert">
<?= pm_e($error) ?>
</div>

<?php endif; ?>

<?php if ($projectClosed): ?>

<div class="alert">
Materials cannot be issued to a completed or cancelled project.
</div>

<a href="index.php?project_id=<?= $projectId ?>"
class="button secondary">
Back to Materials
</a>

<?php else: ?>

<form method="POST">

<input
type="hidden"
name="csrf_token"
value="<?= pm_e(pm_csrf_token()) ?>"
>

<input
type="hidden"
name="project_id"
value="<?= $projectId ?>"
>

<label for="product_id">Product</label>

<select name="product_id" id="product_id" required>

<option value="">Select product</option>

<?php foreach ($products as $product): ?>

<option
value="<?= (int)$product['id'] ?>"
<?= isset($_POST['product_id']) &&
(int)$_POST['product_id'] === (int)$product['id']
? 'selected'
: '' ?>
>
<?= pm_e($product['name']) ?>
(<?= pm_e($product['sku']) ?>)
</option>

<?php endforeach; ?>

</select>

<label for="warehouse_id">Warehouse</label>

<select name="warehouse_id" id="warehouse_id" required>

<option value="">Select warehouse</option>

<?php foreach ($warehouses as $warehouse): ?>

<option
value="<?= (int)$warehouse['id'] ?>"
<?= isset($_POST['warehouse_id']) &&
(int)$_POST['warehouse_id'] === (int)$warehouse['id']
? 'selected'
: '' ?>
>
<?= pm_e($warehouse['name']) ?>
</option>

<?php endforeach; ?>

</select>

<label for="quantity">Quantity to Issue</label>

<input
type="number"
name="quantity"
id="quantity"
min="0.01"
step="0.01"
required
value="<?= isset($_POST['quantity'])
? pm_e($_POST['quantity'])
: '' ?>"
>

<label for="notes">Notes</label>

<textarea
name="notes"
id="notes"
placeholder="Describe why this material is needed for the project..."
><?= pm_e($_POST['notes'] ?? '') ?></textarea>

<div class="notice">

<strong>Important:</strong>

Submitting this form will deduct stock from the selected warehouse
and create a permanent stock movement.

Unknown historical stock cost will remain unknown;
no estimated purchase price will be invented.

</div>

<button type="submit" class="button primary">
Issue Materials
</button>

<a
href="index.php?project_id=<?= $projectId ?>"
class="button secondary"
>
Cancel
</a>

</form>

<?php endif; ?>

</div>

</div>

</body>
</html>
