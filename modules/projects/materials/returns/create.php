
<?php

require_once __DIR__ . '/common.php';

/*
|--------------------------------------------------------------------------
| Permission
|--------------------------------------------------------------------------
*/

projectRequire('projects.update');

/*
|--------------------------------------------------------------------------
| POST Only
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
pmr_redirect('../index.php');
}

/*
|--------------------------------------------------------------------------
| Input Validation
|--------------------------------------------------------------------------
*/

$projectId = filter_input(INPUT_POST, 'project_id', FILTER_VALIDATE_INT);
$materialId = filter_input(INPUT_POST, 'project_material_id', FILTER_VALIDATE_INT);
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_FLOAT);

$reason = trim((string)($_POST['reason'] ?? ''));

if (
!$projectId ||
$projectId < 1 ||
!$materialId ||
$materialId < 1
) {
pmr_flash('error', 'Invalid project or material.');
pmr_redirect('../index.php');
}

$returnUrl = 'index.php?project_id=' . $projectId;

if (
$quantity === false ||
$quantity === null ||
!is_finite((float)$quantity) ||
$quantity <= 0
) {
pmr_flash('error', 'Enter a valid return quantity greater than zero.');
pmr_redirect($returnUrl);
}

if (strlen($reason) > 500) {
pmr_flash('error', 'Return reason must not exceed 500 characters.');
pmr_redirect($returnUrl);
}

/*
|--------------------------------------------------------------------------
| Return Processing
|--------------------------------------------------------------------------
*/

try {

pmr_verify_csrf();

$returnQuantity = round((float)$quantity, 2);

if ($returnQuantity <= 0) {
throw new RuntimeException('Return quantity must be greater than zero.');
}

$userId = (int)($_SESSION['user_id'] ?? 0);

if ($userId < 1) {
throw new RuntimeException('Your login session has expired.');
}

$pdo->beginTransaction();

/*
|--------------------------------------------------------------------------
| Lock Project
|--------------------------------------------------------------------------
*/

$projectStmt = $pdo->prepare("
SELECT
id,
project_code,
project_name,
project_status
FROM projects
WHERE id = ?
FOR UPDATE
");

$projectStmt->execute([$projectId]);

$project = $projectStmt->fetch();

if (!$project) {
throw new RuntimeException('Project not found.');
}

if (
in_array(
$project['project_status'],
['completed', 'cancelled'],
true
)
) {
throw new RuntimeException(
'Materials cannot be returned to a completed or cancelled project.'
);
}

/*
|--------------------------------------------------------------------------
| Lock Original Material Issue
|--------------------------------------------------------------------------
*/

$materialStmt = $pdo->prepare("
SELECT *
FROM project_materials
WHERE id = ?
AND project_id = ?
FOR UPDATE
");

$materialStmt->execute([
$materialId,
$projectId
]);

$material = $materialStmt->fetch();

if (!$material) {
throw new RuntimeException(
'The issued material was not found for this project.'
);
}

$issuedQuantity = round((float)$material['quantity'], 2);
$issuedUnknown = round((float)$material['unknown_quantity_used'], 2);
$issuedValued = round((float)$material['valued_quantity_used'], 2);

if (
$issuedQuantity <= 0 ||
$issuedUnknown < 0 ||
$issuedValued < 0 ||
abs(($issuedUnknown + $issuedValued) - $issuedQuantity) > 0.02
) {
throw new RuntimeException(
'Original material quantities or valuation records are inconsistent.'
);
}

/*
|--------------------------------------------------------------------------
| Calculate Previous Returns
|--------------------------------------------------------------------------
*/

$returnedStmt = $pdo->prepare("
SELECT
COALESCE(SUM(quantity), 0) AS total_quantity,
COALESCE(SUM(unknown_quantity_returned), 0) AS unknown_quantity,
COALESCE(SUM(valued_quantity_returned), 0) AS valued_quantity
FROM project_material_returns
WHERE project_material_id = ?
");

$returnedStmt->execute([$materialId]);

$previousReturns = $returnedStmt->fetch();

$alreadyReturned = round((float)$previousReturns['total_quantity'], 2);
$alreadyUnknown = round((float)$previousReturns['unknown_quantity'], 2);
$alreadyValued = round((float)$previousReturns['valued_quantity'], 2);

$remainingReturnable = round(
$issuedQuantity - $alreadyReturned,
2
);

if ($remainingReturnable <= 0) {
throw new RuntimeException(
'All of this material has already been returned.'
);
}

if ($returnQuantity > $remainingReturnable + 0.00001) {
throw new RuntimeException(
'Return quantity exceeds the remaining issued quantity of ' .
number_format($remainingReturnable, 2) . '.'
);
}

/*
|--------------------------------------------------------------------------
| Preserve Original Valuation Split
|--------------------------------------------------------------------------
*/

$remainingUnknown = round(
$issuedUnknown - $alreadyUnknown,
2
);

$remainingValued = round(
$issuedValued - $alreadyValued,
2
);

if (
$remainingUnknown < -0.01 ||
$remainingValued < -0.01 ||
abs(($remainingUnknown + $remainingValued) - $remainingReturnable) > 0.02
) {
throw new RuntimeException(
'Material valuation quantities do not match the remaining returnable quantity. Review the return records.'
);
}

$remainingUnknown = max(0, $remainingUnknown);
$remainingValued = max(0, $remainingValued);

/*
|--------------------------------------------------------------------------
| Unknown-Cost Units First
|--------------------------------------------------------------------------
*/

$unknownToReturn = round(
min($returnQuantity, $remainingUnknown),
2
);

$valuedToReturn = round(
$returnQuantity - $unknownToReturn,
2
);

if ($valuedToReturn > $remainingValued + 0.00001) {
throw new RuntimeException(
'The valuation allocation is invalid.'
);
}

/*
|--------------------------------------------------------------------------
| Restore Actual Recorded Cost
|--------------------------------------------------------------------------
*/

$unitCost = null;
$inventoryCostReturned = 0.00;

if ($valuedToReturn > 0) {

if ($material['valued_unit_cost'] !== null) {

$unitCost = (float)$material['valued_unit_cost'];

} elseif (
$issuedValued > 0 &&
(float)$material['inventory_cost'] > 0
) {

$unitCost = (
(float)$material['inventory_cost'] / $issuedValued
);
}

if ($unitCost === null || $unitCost < 0) {
throw new RuntimeException(
'The original known unit cost is unavailable. This valued quantity cannot be returned automatically.'
);
}

$inventoryCostReturned = round(
$valuedToReturn * $unitCost,
2
);
}

/*
|--------------------------------------------------------------------------
| Lock Warehouse Valuation Balance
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
$material['product_id'],
$material['warehouse_id']
]);

$balance = $balanceStmt->fetch();

if (!$balance) {
throw new RuntimeException(
'Inventory valuation balance was not found for this warehouse.'
);
}

$onHand = (float)$balance['quantity_on_hand'];
$valuedOnHand = (float)$balance['valued_quantity'];
$unknownOnHand = (float)$balance['unknown_quantity'];
$inventoryValue = (float)$balance['inventory_value'];

if (
$onHand < 0 ||
$valuedOnHand < 0 ||
$unknownOnHand < 0 ||
$inventoryValue < 0
) {
throw new RuntimeException(
'Warehouse inventory balance contains invalid negative values.'
);
}

if (
abs(($valuedOnHand + $unknownOnHand) - $onHand) > 0.02
) {
throw new RuntimeException(
'Warehouse valuation balance is inconsistent. No return was recorded.'
);
}

/*
|--------------------------------------------------------------------------
| Calculate New Warehouse Balance
|--------------------------------------------------------------------------
*/

$newOnHand = round(
$onHand + $returnQuantity,
2
);

$newValued = round(
$valuedOnHand + $valuedToReturn,
2
);

$newUnknown = round(
$unknownOnHand + $unknownToReturn,
2
);

$newInventoryValue = round(
$inventoryValue + $inventoryCostReturned,
2
);

$newAverageCost = $newValued > 0
? round($newInventoryValue / $newValued, 4)
: null;

if ($newValued <= 0) {
$newStatus = 'unvalued';
} elseif ($newUnknown > 0) {
$newStatus = 'partial';
} else {
$newStatus = 'valued';
}

/*
|--------------------------------------------------------------------------
| Generate Reference
|--------------------------------------------------------------------------
*/

$reference = pmr_reference();

$movementNotes =
'Project material return for ' .
$project['project_code'] .
'. Original issue: ' .
$material['reference_number'] .
'. Return reference: ' .
$reference;

if ($reason !== '') {
$movementNotes .= '. Reason: ' . $reason;
}

/*
|--------------------------------------------------------------------------
| Create Stock Movement
|--------------------------------------------------------------------------
*/

$movementStmt = $pdo->prepare("
INSERT INTO stock_movements (
product_id,
warehouse_id,
movement_type,
quantity,
reference_number,
notes,
created_by
) VALUES (?, ?, 'in', ?, ?, ?, ?)
");

$movementStmt->execute([
$material['product_id'],
$material['warehouse_id'],
$returnQuantity,
$reference,
$movementNotes,
$userId
]);

$movementId = (int)$pdo->lastInsertId();

/*
|--------------------------------------------------------------------------
| Record Material Return
|--------------------------------------------------------------------------
*/

$returnStmt = $pdo->prepare("
INSERT INTO project_material_returns (
project_material_id,
project_id,
product_id,
warehouse_id,
reference_number,
quantity,
valued_quantity_returned,
unknown_quantity_returned,
valued_unit_cost,
inventory_cost_returned,
movement_id,
reason,
returned_by
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$returnStmt->execute([
$materialId,
$projectId,
$material['product_id'],
$material['warehouse_id'],
$reference,
$returnQuantity,
$valuedToReturn,
$unknownToReturn,
$valuedToReturn > 0 ? $unitCost : null,
$inventoryCostReturned,
$movementId,
$reason !== '' ? $reason : null,
$userId
]);

/*
|--------------------------------------------------------------------------
| Update Inventory Cost Balance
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
$newValued,
$newUnknown,
$newInventoryValue,
$newAverageCost,
$newStatus,
$balance['id']
]);

/*
|--------------------------------------------------------------------------
| Commit
|--------------------------------------------------------------------------
*/

$pdo->commit();

pmr_flash(
'success',
'Materials returned successfully. Reference: ' .
$reference .
'. Returned quantity: ' .
number_format($returnQuantity, 2) .
'. Inventory cost restored: $' .
number_format($inventoryCostReturned, 2)
);

pmr_redirect($returnUrl);

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

pmr_flash('error', $e->getMessage());

pmr_redirect($returnUrl);
}
