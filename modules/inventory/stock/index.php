
<?php

if (session_status() === PHP_SESSION_NONE) {
session_start();
}

if (empty($_SESSION['user_id'])) {
header('Location: ../../../auth/login.php');
exit;
}

require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../config/permissions.php';

if (!isset($pdo) || !$pdo instanceof PDO) {
die('Database connection error. Check config/database.php');
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/*
|--------------------------------------------------------------------------
| Permissions
|--------------------------------------------------------------------------
*/

sf_require_permission($pdo, 'inventory.view');

$canManageStock = sf_can($pdo, 'stock.manage');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function sfStockE($value): string
{
return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function sfStockRedirect(string $type, string $message): void
{
$_SESSION['stock_message'] = [
'type' => $type,
'text' => $message
];

header('Location: index.php');
exit;
}

function sfStockStatus(float $valued, float $unknown): string
{
if ($valued > 0 && $unknown > 0) {
return 'partial';
}

if ($valued > 0 && $unknown <= 0.001) {
return 'valued';
}

return 'unvalued';
}

function sfStockRecalculate(
float $valuedQuantity,
float $inventoryValue
): ?float {
if ($valuedQuantity <= 0.001) {
return null;
}

return round($inventoryValue / $valuedQuantity, 4);
}

function sfStockMovementLabel(string $type): string
{
return match ($type) {
'in' => 'Stock In',
'out' => 'Stock Out',
'adjustment' => 'Adjustment',
default => 'Unknown'
};
}

function sfStockMovementClass(string $type): string
{
return match ($type) {
'in' => 'in',
'out' => 'out',
'adjustment' => 'adjustment',
default => ''
};
}

/*
|--------------------------------------------------------------------------
| CSRF and flash messages
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['stock_csrf'])) {
$_SESSION['stock_csrf'] = bin2hex(random_bytes(32));
}

$message = $_SESSION['stock_message'] ?? null;
unset($_SESSION['stock_message']);

$error = null;

/*
|--------------------------------------------------------------------------
| Process stock movements
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

// Only users with stock.manage can change inventory.
sf_require_permission($pdo, 'stock.manage');

try {
$token = $_POST['csrf_token'] ?? '';

if (
!is_string($token) ||
!hash_equals($_SESSION['stock_csrf'], $token)
) {
throw new Exception('Security check failed. Please try again.');
}

$action = $_POST['action'] ?? '';

$productId = filter_var(
$_POST['product_id'] ?? null,
FILTER_VALIDATE_INT
);

$warehouseId = filter_var(
$_POST['warehouse_id'] ?? null,
FILTER_VALIDATE_INT
);

$reference = trim((string) ($_POST['reference_number'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

$userId = (int) $_SESSION['user_id'];

if (!$productId || !$warehouseId) {
throw new Exception('Please select a product and warehouse.');
}

if (!in_array($action, [
'stock_in',
'stock_out',
'adjustment'
], true)) {
throw new Exception('Invalid stock operation.');
}

if (strlen($reference) > 80) {
throw new Exception('Reference number cannot exceed 80 characters.');
}

$quantityInput = $_POST['quantity'] ?? '';

if (
$quantityInput === '' ||
!is_numeric($quantityInput) ||
!is_finite((float) $quantityInput) ||
(float) $quantityInput < 0
) {
throw new Exception('Please enter a valid quantity.');
}

$quantityInput = round((float) $quantityInput, 2);

if ($action !== 'adjustment' && $quantityInput <= 0) {
throw new Exception('Quantity must be greater than zero.');
}

/*
* Unit cost is optional.
* Blank means unknown cost.
*/

$unitCostInput = trim((string) ($_POST['unit_cost'] ?? ''));

$unitCost = null;

if ($unitCostInput !== '') {
if (
!is_numeric($unitCostInput) ||
!is_finite((float) $unitCostInput) ||
(float) $unitCostInput <= 0
) {
throw new Exception('Unit cost must be greater than zero.');
}

$unitCost = round((float) $unitCostInput, 4);
}

$pdo->beginTransaction();

/*
* Lock product and warehouse.
*/

$productStmt = $pdo->prepare("
SELECT id
FROM products
WHERE id = ?
AND product_status = 'active'
FOR UPDATE
");

$productStmt->execute([$productId]);

if (!$productStmt->fetchColumn()) {
throw new Exception('Selected product does not exist or is inactive.');
}

$warehouseStmt = $pdo->prepare("
SELECT id
FROM warehouses
WHERE id = ?
FOR UPDATE
");

$warehouseStmt->execute([$warehouseId]);

if (!$warehouseStmt->fetchColumn()) {
throw new Exception('Selected warehouse was not found.');
}

/*
* Calculate physical stock from movements.
*/

$movementBalanceStmt = $pdo->prepare("
SELECT COALESCE(
SUM(
CASE
WHEN movement_type = 'in' THEN quantity
WHEN movement_type = 'out' THEN -quantity
WHEN movement_type = 'adjustment' THEN quantity
ELSE 0
END
), 0
)
FROM stock_movements
WHERE product_id = ?
AND warehouse_id = ?
");

$movementBalanceStmt->execute([
$productId,
$warehouseId
]);

$movementBalance = round(
(float) $movementBalanceStmt->fetchColumn(),
2
);

if ($movementBalance < -0.01) {
throw new Exception(
'Stock movements show a negative balance. Please investigate the stock history.'
);
}

/*
* Load valuation balance.
*/

$valuationStmt = $pdo->prepare("
SELECT *
FROM inventory_cost_balances
WHERE product_id = ?
AND warehouse_id = ?
FOR UPDATE
");

$valuationStmt->execute([
$productId,
$warehouseId
]);

$valuation = $valuationStmt->fetch(PDO::FETCH_ASSOC);

/*
* Missing valuation record:
* Existing physical stock is treated as unknown cost.
*/

if (!$valuation) {
$initialUnknown = max(0, $movementBalance);

$insertBalance = $pdo->prepare("
INSERT INTO inventory_cost_balances (
product_id,
warehouse_id,
quantity_on_hand,
valued_quantity,
unknown_quantity,
inventory_value,
weighted_average_cost,
valuation_status
) VALUES (?, ?, ?, 0, ?, 0, NULL, 'unvalued')
");

$insertBalance->execute([
$productId,
$warehouseId,
$initialUnknown,
$initialUnknown
]);

$valuationStmt->execute([
$productId,
$warehouseId
]);

$valuation = $valuationStmt->fetch(PDO::FETCH_ASSOC);
}

if (!$valuation) {
throw new Exception('Could not initialize inventory valuation.');
}

$quantityOnHand = round(
(float) $valuation['quantity_on_hand'],
2
);

$valuedQuantity = round(
(float) $valuation['valued_quantity'],
2
);

$unknownQuantity = round(
(float) $valuation['unknown_quantity'],
2
);

$inventoryValue = round(
(float) $valuation['inventory_value'],
2
);

/*
* Never silently overwrite mismatched balances.
*/

if (abs($quantityOnHand - $movementBalance) > 0.01) {
throw new Exception(
'Stock quantity and valuation quantity do not match. ' .
'Movement balance: ' . number_format($movementBalance, 2) .
', valuation balance: ' . number_format($quantityOnHand, 2) .
'. Please reconcile before recording another movement.'
);
}

if (
abs(
$quantityOnHand -
($valuedQuantity + $unknownQuantity)
) > 0.01
) {
throw new Exception(
'Valuation quantities are inconsistent. Please investigate before continuing.'
);
}

$movementType = '';
$movementQuantity = 0.0;

/*
|--------------------------------------------------------------------------
| STOCK IN
|--------------------------------------------------------------------------
*/

if ($action === 'stock_in') {
$movementType = 'in';
$movementQuantity = $quantityInput;

if ($unitCost !== null) {
$valuedQuantity += $quantityInput;

$inventoryValue += round(
$quantityInput * $unitCost,
2
);
} else {
$unknownQuantity += $quantityInput;
}

$quantityOnHand += $quantityInput;
}

/*
|--------------------------------------------------------------------------
| STOCK OUT
|--------------------------------------------------------------------------
*/

if ($action === 'stock_out') {
$movementType = 'out';
$movementQuantity = $quantityInput;

if ($quantityInput > $quantityOnHand + 0.001) {
throw new Exception(
'Insufficient stock. Available quantity: ' .
number_format($quantityOnHand, 2)
);
}

// Consume unknown-cost stock first.
$unknownConsumed = min(
$unknownQuantity,
$quantityInput
);

$unknownConsumed = round($unknownConsumed, 2);

$valuedConsumed = round(
$quantityInput - $unknownConsumed,
2
);

$unknownQuantity -= $unknownConsumed;

if ($valuedConsumed > 0) {
$averageCost = $valuation['weighted_average_cost'];

if (
$averageCost === null ||
(float) $averageCost <= 0
) {
throw new Exception(
'Valued stock has no valid weighted average cost. Please investigate valuation.'
);
}

if ($valuedConsumed > $valuedQuantity + 0.001) {
throw new Exception(
'Valuation quantity is insufficient for this stock issue.'
);
}

$costToRemove = round(
$valuedConsumed * (float) $averageCost,
2
);

$inventoryValue = round(
$inventoryValue - $costToRemove,
2
);

$valuedQuantity -= $valuedConsumed;
}

$quantityOnHand -= $quantityInput;
}

/*
|--------------------------------------------------------------------------
| STOCK ADJUSTMENT
|--------------------------------------------------------------------------
*/

if ($action === 'adjustment') {
$actualCount = $quantityInput;

$difference = round(
$actualCount - $quantityOnHand,
2
);

if (abs($difference) < 0.01) {
throw new Exception(
'Physical stock already matches the system balance.'
);
}

$movementType = 'adjustment';
$movementQuantity = $difference;

if ($difference > 0) {
if ($unitCost !== null) {
$valuedQuantity += $difference;

$inventoryValue += round(
$difference * $unitCost,
2
);
} else {
$unknownQuantity += $difference;
}
} else {
$quantityToRemove = abs($difference);

$unknownConsumed = min(
$unknownQuantity,
$quantityToRemove
);

$unknownConsumed = round($unknownConsumed, 2);

$valuedConsumed = round(
$quantityToRemove - $unknownConsumed,
2
);

$unknownQuantity -= $unknownConsumed;

if ($valuedConsumed > 0) {
$averageCost = $valuation['weighted_average_cost'];

if (
$averageCost === null ||
(float) $averageCost <= 0
) {
throw new Exception(
'Cannot remove valued stock because its weighted average cost is missing.'
);
}

if ($valuedConsumed > $valuedQuantity + 0.001) {
throw new Exception(
'Valuation quantity is insufficient for this adjustment.'
);
}

$costToRemove = round(
$valuedConsumed * (float) $averageCost,
2
);

$inventoryValue = round(
$inventoryValue - $costToRemove,
2
);

$valuedQuantity -= $valuedConsumed;
}
}

$quantityOnHand = $actualCount;
}

/*
* Normalize decimal rounding.
*/

$quantityOnHand = round($quantityOnHand, 2);
$valuedQuantity = round($valuedQuantity, 2);
$unknownQuantity = round($unknownQuantity, 2);
$inventoryValue = round($inventoryValue, 2);

if (
$quantityOnHand < -0.001 ||
$valuedQuantity < -0.001 ||
$unknownQuantity < -0.001 ||
$inventoryValue < -0.01
) {
throw new Exception(
'The operation would create an invalid inventory valuation.'
);
}

if ($inventoryValue < 0) {
$inventoryValue = 0;
}

if ($valuedQuantity < 0) {
$valuedQuantity = 0;
}

if ($unknownQuantity < 0) {
$unknownQuantity = 0;
}

$weightedAverageCost = sfStockRecalculate(
$valuedQuantity,
$inventoryValue
);

$valuationStatus = sfStockStatus(
$valuedQuantity,
$unknownQuantity
);

/*
* Record movement.
*/

$insertMovement = $pdo->prepare("
INSERT INTO stock_movements (
product_id,
warehouse_id,
movement_type,
quantity,
reference_number,
notes,
created_by
) VALUES (?, ?, ?, ?, ?, ?, ?)
");

$insertMovement->execute([
$productId,
$warehouseId,
$movementType,
$movementQuantity,
$reference !== '' ? $reference : null,
$notes !== '' ? $notes : null,
$userId
]);

/*
* Update valuation in the same transaction.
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
WHERE product_id = ?
AND warehouse_id = ?
");

$updateBalance->execute([
$quantityOnHand,
$valuedQuantity,
$unknownQuantity,
$inventoryValue,
$weightedAverageCost,
$valuationStatus,
$productId,
$warehouseId
]);

$pdo->commit();

if ($action === 'stock_in') {
sfStockRedirect(
'success',
$unitCost !== null
? 'Stock received and inventory cost valuation updated successfully.'
: 'Stock received successfully as unknown-cost stock.'
);
}

if ($action === 'stock_out') {
sfStockRedirect(
'success',
'Stock issued and inventory valuation updated successfully.'
);
}

sfStockRedirect(
'success',
'Physical stock adjustment and inventory valuation completed successfully.'
);

} catch (Throwable $exception) {
if ($pdo->inTransaction()) {
$pdo->rollBack();
}

$error = $exception->getMessage();
}
}

/*
|--------------------------------------------------------------------------
| Load products and warehouses
|--------------------------------------------------------------------------
*/

$products = $pdo->query("
SELECT id, sku, product_name, unit, minimum_stock
FROM products
WHERE product_status = 'active'
ORDER BY product_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$warehouses = $pdo->query("
SELECT id, warehouse_name
FROM warehouses
ORDER BY warehouse_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$selectedWarehouse = filter_input(
INPUT_GET,
'warehouse_id',
FILTER_VALIDATE_INT
);

if (!$selectedWarehouse && !empty($warehouses)) {
$selectedWarehouse = (int) $warehouses[0]['id'];
}

$selectedWarehouse = $selectedWarehouse ?: 0;

/*
|--------------------------------------------------------------------------
| Stock and valuation balances
|--------------------------------------------------------------------------
*/

$balanceSql = "
SELECT
p.id,
p.sku,
p.product_name,
p.category,
p.unit,
p.minimum_stock,

COALESCE(
SUM(
CASE
WHEN sm.movement_type = 'in' THEN sm.quantity
WHEN sm.movement_type = 'out' THEN -sm.quantity
WHEN sm.movement_type = 'adjustment' THEN sm.quantity
ELSE 0
END
), 0
) AS stock_balance,

COALESCE(icb.valued_quantity, 0) AS valued_quantity,
COALESCE(icb.unknown_quantity, 0) AS unknown_quantity,
COALESCE(icb.inventory_value, 0) AS inventory_value,
icb.weighted_average_cost,
COALESCE(icb.valuation_status, 'unvalued') AS valuation_status

FROM products p

LEFT JOIN stock_movements sm
ON sm.product_id = p.id
AND sm.warehouse_id = ?

LEFT JOIN inventory_cost_balances icb
ON icb.product_id = p.id
AND icb.warehouse_id = ?

WHERE p.product_status = 'active'

GROUP BY
p.id,
p.sku,
p.product_name,
p.category,
p.unit,
p.minimum_stock,
icb.valued_quantity,
icb.unknown_quantity,
icb.inventory_value,
icb.weighted_average_cost,
icb.valuation_status

ORDER BY p.product_name ASC
";

$balanceStmt = $pdo->prepare($balanceSql);
$balanceStmt->execute([
$selectedWarehouse,
$selectedWarehouse
]);

$balances = $balanceStmt->fetchAll(PDO::FETCH_ASSOC);

$totalProducts = count($balances);
$totalStock = 0;
$lowStockCount = 0;
$outOfStockCount = 0;
$totalValuedQuantity = 0;
$totalUnknownQuantity = 0;
$totalInventoryValue = 0;

foreach ($balances as $item) {
$balance = (float) $item['stock_balance'];

$totalStock += $balance;
$totalValuedQuantity += (float) $item['valued_quantity'];
$totalUnknownQuantity += (float) $item['unknown_quantity'];
$totalInventoryValue += (float) $item['inventory_value'];

if ($balance <= (float) $item['minimum_stock']) {
$lowStockCount++;
}

if ($balance <= 0) {
$outOfStockCount++;
}
}

/*
|--------------------------------------------------------------------------
| Recent movement history
|--------------------------------------------------------------------------
*/

$historyStmt = $pdo->prepare("
SELECT
sm.id,
sm.movement_type,
sm.quantity,
sm.reference_number,
sm.notes,
sm.movement_date,
p.product_name,
p.sku,
p.unit,
w.warehouse_name,
u.full_name AS created_by_name
FROM stock_movements sm
INNER JOIN products p ON p.id = sm.product_id
INNER JOIN warehouses w ON w.id = sm.warehouse_id
LEFT JOIN users u ON u.id = sm.created_by
WHERE sm.warehouse_id = ?
ORDER BY sm.id DESC
LIMIT 20
");

$historyStmt->execute([$selectedWarehouse]);
$history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Stock Management | SolarFlow</title>

<style>
* { box-sizing: border-box; }

body {
margin: 0;
padding: 28px;
background: #f4f7fb;
color: #172033;
font-family: Arial, sans-serif;
}

.container {
max-width: 1450px;
margin: auto;
}

.topbar {
display: flex;
justify-content: space-between;
align-items: center;
gap: 15px;
flex-wrap: wrap;
margin-bottom: 25px;
}

h1 {
margin: 0 0 7px;
font-size: 27px;
}

.subtitle {
color: #718096;
font-size: 14px;
}

.back-link {
color: #176b55;
text-decoration: none;
font-weight: bold;
}

.message {
padding: 14px 17px;
border-radius: 8px;
margin-bottom: 18px;
line-height: 1.5;
}

.success {
background: #e7f8ef;
color: #167344;
}

.danger {
background: #fff0f0;
color: #b42318;
}

.info {
background: #edf5ff;
color: #245b91;
}

.stats {
display: grid;
grid-template-columns: repeat(4, 1fr);
gap: 16px;
margin-bottom: 25px;
}

.stat {
background: #fff;
padding: 21px;
border-radius: 12px;
border: 1px solid #e7ebf1;
}

.stat-label {
color: #718096;
font-size: 13px;
margin-bottom: 12px;
}

.stat-value {
font-size: 25px;
font-weight: bold;
overflow-wrap: anywhere;
}

.section {
background: #fff;
border: 1px solid #e7ebf1;
border-radius: 12px;
padding: 22px;
margin-bottom: 22px;
}

.section-title {
font-size: 18px;
font-weight: bold;
margin: 0 0 18px;
}

.warehouse-select {
max-width: 330px;
margin-bottom: 20px;
}

.forms {
display: grid;
grid-template-columns: repeat(3, 1fr);
gap: 17px;
}

.form-card {
border: 1px solid #e7ebf1;
border-radius: 10px;
padding: 18px;
}

.form-card h3 {
margin: 0 0 7px;
font-size: 17px;
}

.form-card p {
font-size: 13px;
color: #718096;
min-height: 42px;
line-height: 1.5;
}

label {
display: block;
margin: 13px 0 7px;
font-size: 13px;
font-weight: bold;
}

input, select, textarea {
width: 100%;
padding: 11px;
border: 1px solid #dce2ea;
border-radius: 7px;
background: #fff;
font-size: 14px;
}

textarea {
min-height: 65px;
resize: vertical;
}

button {
width: 100%;
margin-top: 15px;
padding: 12px;
border: 0;
border-radius: 7px;
background: #176b55;
color: white;
font-weight: bold;
cursor: pointer;
}

button:hover { opacity: .9; }

.out-button { background: #c24141; }
.adjust-button { background: #5365a8; }

.table-wrap { overflow-x: auto; }

table {
width: 100%;
border-collapse: collapse;
min-width: 750px;
}

th, td {
padding: 13px 12px;
border-bottom: 1px solid #edf0f4;
text-align: left;
font-size: 13px;
white-space: nowrap;
}

th {
background: #f8fafc;
color: #64748b;
font-weight: bold;
}

.badge {
display: inline-block;
padding: 5px 9px;
border-radius: 20px;
font-size: 11px;
font-weight: bold;
}

.badge.in, .badge.valued {
color: #167344;
background: #e7f8ef;
}

.badge.out {
color: #b42318;
background: #fff0f0;
}

.badge.adjustment, .badge.partial {
color: #4556a1;
background: #eef0ff;
}

.badge.unvalued {
color: #9a5b08;
background: #fff4df;
}

.low { color: #b45309; font-weight: bold; }
.zero { color: #b42318; font-weight: bold; }
.normal { color: #167344; font-weight: bold; }

.empty {
text-align: center;
color: #718096;
padding: 25px;
}

.hint {
color: #718096;
font-size: 12px;
line-height: 1.5;
margin-top: 7px;
}

@media (max-width: 1000px) {
.forms { grid-template-columns: 1fr 1fr; }
.stats { grid-template-columns: repeat(2, 1fr); }
}

@media (max-width: 650px) {
body { padding: 15px; }
.forms { grid-template-columns: 1fr; }
.stats {
grid-template-columns: 1fr 1fr;
gap: 9px;
}
.stat { padding: 14px; }
.stat-value { font-size: 21px; }
}
</style>
</head>

<body>
<div class="container">

<div class="topbar">
<div>
<h1>Stock Management</h1>
<div class="subtitle">
Monitor inventory, stock movements and warehouse valuation.
</div>
</div>

<a class="back-link" href="../index.php">
← Back to Inventory
</a>
</div>

<?php if ($message): ?>
<div class="message <?= sfStockE($message['type']) ?>">
<?= sfStockE($message['text']) ?>
</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="message danger">
<?= sfStockE($error) ?>
</div>
<?php endif; ?>

<div class="section">

<label for="warehouse-filter">Select Warehouse</label>

<form method="GET" class="warehouse-select">
<select
name="warehouse_id"
id="warehouse-filter"
onchange="this.form.submit()"
>
<?php foreach ($warehouses as $warehouse): ?>
<option
value="<?= (int) $warehouse['id'] ?>"
<?= $selectedWarehouse === (int) $warehouse['id'] ? 'selected' : '' ?>
>
<?= sfStockE($warehouse['warehouse_name']) ?>
</option>
<?php endforeach; ?>
</select>
</form>

<?php if (empty($warehouses)): ?>
<div class="message danger">
No warehouses found. Create a warehouse before managing stock.
</div>
<?php endif; ?>

<div class="stats">

<div class="stat">
<div class="stat-label">Active Products</div>
<div class="stat-value"><?= number_format($totalProducts) ?></div>
</div>

<div class="stat">
<div class="stat-label">Total Stock Units</div>
<div class="stat-value"><?= number_format($totalStock, 2) ?></div>
</div>

<div class="stat">
<div class="stat-label">Low Stock Items</div>
<div class="stat-value"><?= number_format($lowStockCount) ?></div>
</div>

<div class="stat">
<div class="stat-label">Out of Stock</div>
<div class="stat-value"><?= number_format($outOfStockCount) ?></div>
</div>

<div class="stat">
<div class="stat-label">Valued Stock Units</div>
<div class="stat-value"><?= number_format($totalValuedQuantity, 2) ?></div>
</div>

<div class="stat">
<div class="stat-label">Unknown Cost Units</div>
<div class="stat-value"><?= number_format($totalUnknownQuantity, 2) ?></div>
</div>

<div class="stat">
<div class="stat-label">Inventory Value</div>
<div class="stat-value">$<?= number_format($totalInventoryValue, 2) ?></div>
</div>

<div class="stat">
<div class="stat-label">Valuation Coverage</div>
<div class="stat-value">
<?= $totalStock > 0
? number_format(($totalValuedQuantity / $totalStock) * 100, 1) . '%'
: '0.0%' ?>
</div>
</div>

</div>
</div>

<div class="section">

<h2 class="section-title">Record Stock Movement</h2>

<div class="message info">
Stock In: enter the actual unit purchase cost when known.
Leave it blank if the cost is unknown.
Manual Stock Out is for non-sales issues only.
Customer sales must use the Sales module.
</div>

<?php if ($canManageStock): ?>

<div class="forms">

<!-- STOCK IN -->
<div class="form-card">
<h3>Stock In</h3>
<p>Record new products received into this warehouse.</p>

<form method="POST">
<input type="hidden" name="csrf_token" value="<?= sfStockE($_SESSION['stock_csrf']) ?>">
<input type="hidden" name="action" value="stock_in">
<input type="hidden" name="warehouse_id" value="<?= (int) $selectedWarehouse ?>">

<label>Product</label>
<select name="product_id" required>
<option value="">Select product</option>
<?php foreach ($products as $product): ?>
<option value="<?= (int) $product['id'] ?>">
<?= sfStockE($product['product_name']) ?>
(<?= sfStockE($product['sku']) ?>)
</option>
<?php endforeach; ?>
</select>

<label>Quantity Received</label>
<input type="number" name="quantity" min="0.01" step="0.01" required>

<label>Unit Cost ($)</label>
<input
type="number"
name="unit_cost"
min="0.0001"
step="0.0001"
placeholder="Leave blank if unknown"
>

<div class="hint">
This is the actual cost per unit, not the selling price.
</div>

<label>Reference Number</label>
<input type="text" name="reference_number" maxlength="80" placeholder="Optional">

<label>Notes</label>
<textarea name="notes" placeholder="Optional details"></textarea>

<button type="submit">+ Receive Stock</button>
</form>
</div>

<!-- STOCK OUT -->
<div class="form-card">
<h3>Stock Out</h3>
<p>Record products issued for internal use or projects, not customer sales.</p>

<form method="POST">
<input type="hidden" name="csrf_token" value="<?= sfStockE($_SESSION['stock_csrf']) ?>">
<input type="hidden" name="action" value="stock_out">
<input type="hidden" name="warehouse_id" value="<?= (int) $selectedWarehouse ?>">

<label>Product</label>
<select name="product_id" required>
<option value="">Select product</option>
<?php foreach ($products as $product): ?>
<option value="<?= (int) $product['id'] ?>">
<?= sfStockE($product['product_name']) ?>
(<?= sfStockE($product['sku']) ?>)
</option>
<?php endforeach; ?>
</select>

<label>Quantity Issued</label>
<input type="number" name="quantity" min="0.01" step="0.01" required>

<label>Reference Number</label>
<input type="text" name="reference_number" maxlength="80" placeholder="Optional">

<label>Notes</label>
<textarea name="notes" placeholder="Project or internal issue details"></textarea>

<button type="submit" class="out-button">- Issue Stock</button>
</form>
</div>

<!-- STOCK ADJUSTMENT -->
<div class="form-card">
<h3>Stock Adjustment</h3>
<p>Enter the actual physical quantity counted in the warehouse.</p>

<form method="POST">
<input type="hidden" name="csrf_token" value="<?= sfStockE($_SESSION['stock_csrf']) ?>">
<input type="hidden" name="action" value="adjustment">
<input type="hidden" name="warehouse_id" value="<?= (int) $selectedWarehouse ?>">

<label>Product</label>
<select name="product_id" required>
<option value="">Select product</option>
<?php foreach ($products as $product): ?>
<option value="<?= (int) $product['id'] ?>">
<?= sfStockE($product['product_name']) ?>
(<?= sfStockE($product['sku']) ?>)
</option>
<?php endforeach; ?>
</select>

<label>Actual Physical Count</label>
<input type="number" name="quantity" min="0" step="0.01" required>

<label>Unit Cost ($) — Optional</label>
<input
type="number"
name="unit_cost"
min="0.0001"
step="0.0001"
placeholder="Only for additional stock"
>

<div class="hint">
Used only when physical count is higher than system stock.
A reduction consumes unknown-cost units first.
</div>

<label>Reference Number</label>
<input type="text" name="reference_number" maxlength="80" placeholder="Optional">

<label>Notes</label>
<textarea name="notes" placeholder="Reason for adjustment"></textarea>

<button type="submit" class="adjust-button">Adjust Stock</button>
</form>
</div>

</div>

<?php else: ?>

<div class="message info">
You have view-only access. Contact your administrator
if you need permission to manage stock.
</div>

<?php endif; ?>

</div>

<!-- STOCK BALANCE AND VALUATION -->
<div class="section">

<h2 class="section-title">Stock Balance & Valuation</h2>

<div class="table-wrap">
<table>
<thead>
<tr>
<th>SKU</th>
<th>Product</th>
<th>Available Stock</th>
<th>Valued Qty</th>
<th>Unknown Qty</th>
<th>Inventory Value</th>
<th>Average Cost</th>
<th>Minimum Stock</th>
<th>Valuation</th>
<th>Stock Status</th>
</tr>
</thead>

<tbody>
<?php if (empty($balances)): ?>
<tr>
<td colspan="10" class="empty">No active products found.</td>
</tr>
<?php else: ?>

<?php foreach ($balances as $item): ?>
<?php
$balance = (float) $item['stock_balance'];
$minimum = (float) $item['minimum_stock'];

if ($balance <= 0) {
$status = 'Out of Stock';
$statusClass = 'zero';
} elseif ($balance <= $minimum) {
$status = 'Low Stock';
$statusClass = 'low';
} else {
$status = 'In Stock';
$statusClass = 'normal';
}

$valuationStatus = $item['valuation_status'];
?>

<tr>
<td><?= sfStockE($item['sku']) ?></td>

<td>
<strong><?= sfStockE($item['product_name']) ?></strong>
<br>
<small><?= sfStockE($item['unit']) ?></small>
</td>

<td><strong><?= number_format($balance, 2) ?></strong></td>

<td><?= number_format((float) $item['valued_quantity'], 2) ?></td>

<td><?= number_format((float) $item['unknown_quantity'], 2) ?></td>

<td>$<?= number_format((float) $item['inventory_value'], 2) ?></td>

<td>
<?= $item['weighted_average_cost'] !== null
? '$' . number_format((float) $item['weighted_average_cost'], 4)
: 'Unknown' ?>
</td>

<td><?= number_format($minimum, 2) ?></td>

<td>
<span class="badge <?= sfStockE($valuationStatus) ?>">
<?= sfStockE(ucfirst($valuationStatus)) ?>
</span>
</td>

<td class="<?= $statusClass ?>">
<?= sfStockE($status) ?>
</td>
</tr>

<?php endforeach; ?>

<?php endif; ?>
</tbody>
</table>
</div>
</div>

<!-- MOVEMENT HISTORY -->
<div class="section">

<h2 class="section-title">Recent Stock Movements</h2>

<div class="table-wrap">
<table>
<thead>
<tr>
<th>Date</th>
<th>Product</th>
<th>Movement</th>
<th>Quantity / Difference</th>
<th>Reference</th>
<th>Recorded By</th>
</tr>
</thead>

<tbody>
<?php if (empty($history)): ?>
<tr>
<td colspan="6" class="empty">
No stock movements recorded yet.
</td>
</tr>
<?php else: ?>

<?php foreach ($history as $movement): ?>
<tr>
<td><?= sfStockE($movement['movement_date']) ?></td>

<td>
<?= sfStockE($movement['product_name']) ?>
<br>
<small><?= sfStockE($movement['sku']) ?></small>
</td>

<td>
<span class="badge <?= sfStockMovementClass($movement['movement_type']) ?>">
<?= sfStockE(sfStockMovementLabel($movement['movement_type'])) ?>
</span>
</td>

<td>
<?= number_format((float) $movement['quantity'], 2) ?>
<?= sfStockE($movement['unit']) ?>
</td>

<td>
<?= sfStockE($movement['reference_number'] ?? '—') ?>
</td>

<td>
<?= sfStockE($movement['created_by_name'] ?? 'System') ?>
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
