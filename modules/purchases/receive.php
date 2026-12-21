
<?php

require_once __DIR__ . '/../../config/permissions.php';


require_once __DIR__ . "/common.php";

sf_require_permission($pdo, "purchases.manage");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
purchaseRedirect("index.php");
}

verifyPurchaseCsrf();

$id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
purchaseFlash("error", "Invalid purchase record.");
purchaseRedirect("index.php");
}

try {
$pdo->beginTransaction();

/*
|--------------------------------------------------------------------------
| 1. Lock and validate purchase
|--------------------------------------------------------------------------
*/

$orderStmt = $pdo->prepare("
SELECT *
FROM purchase_orders
WHERE id = ?
FOR UPDATE
");
$orderStmt->execute([$id]);

$purchase = $orderStmt->fetch(PDO::FETCH_ASSOC);

if (!$purchase) {
throw new RuntimeException("Purchase record not found.");
}

if ($purchase["purchase_status"] !== "draft") {
throw new RuntimeException(
"Only draft purchases can be received. This purchase may already have been processed."
);
}

$warehouseId = (int)($purchase["warehouse_id"] ?? 0);

if ($warehouseId < 1) {
throw new RuntimeException("Invalid purchase warehouse.");
}

$warehouseStmt = $pdo->prepare("
SELECT id
FROM warehouses
WHERE id = ?
FOR UPDATE
");
$warehouseStmt->execute([$warehouseId]);

if (!$warehouseStmt->fetchColumn()) {
throw new RuntimeException("Purchase warehouse does not exist.");
}

/*
|--------------------------------------------------------------------------
| 2. Load purchase items
|--------------------------------------------------------------------------
*/

$itemsStmt = $pdo->prepare("
SELECT product_id, quantity, unit_cost
FROM purchase_items
WHERE purchase_id = ?
ORDER BY product_id ASC
");
$itemsStmt->execute([$id]);

$items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

if (!$items) {
throw new RuntimeException("This purchase has no products.");
}

$purchaseNumber = trim(
(string)($purchase["purchase_number"] ?? "")
);

if ($purchaseNumber === "") {
throw new RuntimeException("Purchase reference number is missing.");
}

$createdBy = (int)($_SESSION["user_id"] ?? 0);

if ($createdBy < 1) {
throw new RuntimeException("Your login session has expired.");
}

/*
|--------------------------------------------------------------------------
| 3. Prepare database statements
|--------------------------------------------------------------------------
*/

$productLockStmt = $pdo->prepare("
SELECT id
FROM products
WHERE id = ?
FOR UPDATE
");

$balanceLockStmt = $pdo->prepare("
SELECT *
FROM inventory_cost_balances
WHERE product_id = ?
AND warehouse_id = ?
FOR UPDATE
");

$historicalStockStmt = $pdo->prepare("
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

$balanceInsertStmt = $pdo->prepare("
INSERT INTO inventory_cost_balances (
product_id,
warehouse_id,
quantity_on_hand,
valued_quantity,
unknown_quantity,
inventory_value,
weighted_average_cost,
valuation_status
)
VALUES (?, ?, ?, 0, ?, 0, NULL, 'unvalued')
");

$movementStmt = $pdo->prepare("
INSERT INTO stock_movements (
product_id,
warehouse_id,
movement_type,
quantity,
reference_number,
notes,
created_by
)
VALUES (?, ?, 'in', ?, ?, ?, ?)
");

$balanceUpdateStmt = $pdo->prepare("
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

/*
|--------------------------------------------------------------------------
| 4. Receive each purchase item
|--------------------------------------------------------------------------
*/

foreach ($items as $item) {

$productId = (int)$item["product_id"];
$quantity = (float)$item["quantity"];

$unitCost = $item["unit_cost"] === null
? null
: (float)$item["unit_cost"];

if ($productId < 1 || !is_finite($quantity) || $quantity <= 0) {
throw new RuntimeException(
"Purchase contains an invalid product quantity."
);
}

if (
$unitCost !== null &&
(!is_finite($unitCost) || $unitCost < 0)
) {
throw new RuntimeException(
"Purchase contains an invalid unit cost."
);
}

/*
| Lock product so stock operations for this product
| are serialized during this transaction.
*/

$productLockStmt->execute([$productId]);

if (!$productLockStmt->fetchColumn()) {
throw new RuntimeException(
"A product in this purchase no longer exists."
);
}

/*
| Load existing valuation row.
*/

$balanceLockStmt->execute([
$productId,
$warehouseId
]);

$balanceRows = $balanceLockStmt->fetchAll(PDO::FETCH_ASSOC);

if (count($balanceRows) > 1) {
throw new RuntimeException(
"Duplicate inventory valuation records exist for a product and warehouse. Please correct them before receiving this purchase."
);
}

/*
| If no valuation record exists, rebuild its opening
| quantity from movement history as UNKNOWN-COST stock.
| Never invent a purchase cost for historical stock.
*/

if (!$balanceRows) {

$historicalStockStmt->execute([
$productId,
$warehouseId
]);

$historicalQuantity = round(
(float)$historicalStockStmt->fetchColumn(),
2
);

if ($historicalQuantity < 0) {
throw new RuntimeException(
"Historical stock is negative. Inventory must be reconciled before receiving this purchase."
);
}

$balanceInsertStmt->execute([
$productId,
$warehouseId,
$historicalQuantity,
$historicalQuantity
]);

$balanceLockStmt->execute([
$productId,
$warehouseId
]);

$balanceRows = $balanceLockStmt->fetchAll(PDO::FETCH_ASSOC);

if (count($balanceRows) !== 1) {
throw new RuntimeException(
"Inventory valuation record could not be initialized."
);
}
}

$balance = $balanceRows[0];

$balanceId = (int)$balance["id"];

$currentQuantity = (float)$balance["quantity_on_hand"];
$valuedQuantity = (float)$balance["valued_quantity"];
$unknownQuantity = (float)$balance["unknown_quantity"];
$inventoryValue = (float)$balance["inventory_value"];

/*
| Validate existing valuation before changing it.
*/

if (
abs(
$currentQuantity -
($valuedQuantity + $unknownQuantity)
) > 0.01
) {
throw new RuntimeException(
"Inventory valuation quantities do not balance. Please reconcile this product before receiving."
);
}

$historicalStockStmt->execute([
$productId,
$warehouseId
]);

$physicalQuantity = round(
(float)$historicalStockStmt->fetchColumn(),
2
);

if (abs($physicalQuantity - $currentQuantity) > 0.01) {
throw new RuntimeException(
"Physical stock and inventory valuation do not match for product ID "
. $productId
. ". Please reconcile inventory before receiving."
);
}

/*
| Add received quantity.
*/

$newQuantity = $currentQuantity + $quantity;

if ($unitCost === null) {

// Unknown-cost stock stays unknown.
$newValuedQuantity = $valuedQuantity;
$newUnknownQuantity = $unknownQuantity + $quantity;
$newInventoryValue = $inventoryValue;

} else {

// Only known-cost stock contributes to WAC.
$newValuedQuantity = $valuedQuantity + $quantity;
$newUnknownQuantity = $unknownQuantity;
$newInventoryValue =
$inventoryValue + ($quantity * $unitCost);
}

$newQuantity = round($newQuantity, 2);
$newValuedQuantity = round($newValuedQuantity, 2);
$newUnknownQuantity = round($newUnknownQuantity, 2);
$newInventoryValue = round($newInventoryValue, 2);

$newAverageCost = null;

if ($newValuedQuantity > 0) {
$newAverageCost = round(
$newInventoryValue / $newValuedQuantity,
4
);
}

if ($newValuedQuantity > 0 && $newUnknownQuantity > 0) {
$valuationStatus = "partial";
} elseif ($newValuedQuantity > 0) {
$valuationStatus = "valued";
} else {
$valuationStatus = "unvalued";
}

/*
| Record the stock movement.
*/

$movementStmt->execute([
$productId,
$warehouseId,
round($quantity, 2),
$purchaseNumber,
"Received from purchase " . $purchaseNumber,
$createdBy
]);

/*
| Update exactly one valuation record.
*/

$balanceUpdateStmt->execute([
$newQuantity,
$newValuedQuantity,
$newUnknownQuantity,
$newInventoryValue,
$newAverageCost,
$valuationStatus,
$balanceId
]);

if ($balanceUpdateStmt->rowCount() > 1) {
throw new RuntimeException(
"Unexpected inventory valuation update."
);
}
}

/*
|--------------------------------------------------------------------------
| 5. Mark purchase as received
|--------------------------------------------------------------------------
*/

$updateStmt = $pdo->prepare("
UPDATE purchase_orders
SET
purchase_status = 'received',
received_at = NOW()
WHERE id = ?
AND purchase_status = 'draft'
");

$updateStmt->execute([$id]);

if ($updateStmt->rowCount() !== 1) {
throw new RuntimeException(
"Purchase status could not be updated."
);
}

/*
|--------------------------------------------------------------------------
| 6. Commit everything together
|--------------------------------------------------------------------------
*/

$pdo->commit();

purchaseFlash(
"success",
"Purchase received successfully. Stock and inventory costing have been updated."
);

purchaseRedirect("view.php?id=" . $id);

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log("SolarFlow purchase receiving: " . $e->getMessage());

purchaseFlash(
"error",
$e instanceof RuntimeException
? $e->getMessage()
: "Unable to receive this purchase. No stock or costing changes were saved."
);

purchaseRedirect("view.php?id=" . $id);
}
