
    <?php

    require_once __DIR__ . '/common.php';

    sf_require_permission($pdo, 'sales.manage');

    /*
    |--------------------------------------------------------------------------
    | SolarFlow - Sales Confirmation & Inventory Cost Allocation
    |--------------------------------------------------------------------------
    | 1. Unknown-cost stock is consumed first.
    | 2. Verified-cost stock is consumed when needed.
    | 3. Mixed-cost sales items are recorded as separate allocations.
    | 4. All changes are protected by one database transaction.
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | 1. Validate Request
    |--------------------------------------------------------------------------
    */

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    salesRedirect('index.php');
    }

    if (!verifySalesCsrf($_POST['csrf_token'] ?? '')) {
    salesFlash('error', 'Your session expired. Please try again.');
    salesRedirect('index.php');
    }

    $rawSalesId = $_POST['sales_id'] ?? null;

    $salesId = is_scalar($rawSalesId)
    ? filter_var($rawSalesId, FILTER_VALIDATE_INT)
    : false;

    if ($salesId === false || $salesId === null || $salesId < 1) {
    salesFlash('error', 'Invalid sales order ID.');
    salesRedirect('index.php');
    }

    try {

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | 2. Lock Sales Order
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
    SELECT *
    FROM sales_orders
    WHERE id = ?
    FOR UPDATE
    ");

    $stmt->execute([$salesId]);

    $sale = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sale) {
    throw new RuntimeException('Sales order not found.');
    }

    if ($sale['sales_status'] !== 'draft') {
    throw new RuntimeException(
    'Only draft sales orders can be confirmed.'
    );
    }

    $warehouseId = (int) $sale['warehouse_id'];
    $salesNumber = trim((string) $sale['sales_number']);
    $createdBy = (int) ($_SESSION['user_id'] ?? 0);

    if ($warehouseId < 1 || $salesNumber === '' || $createdBy < 1) {
    throw new RuntimeException(
    'Sales order information is incomplete.'
    );
    }

    /*
    |--------------------------------------------------------------------------
    | 3. Lock Warehouse
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
    SELECT id
    FROM warehouses
    WHERE id = ?
    FOR UPDATE
    ");

    $stmt->execute([$warehouseId]);

    if (!$stmt->fetchColumn()) {
    throw new RuntimeException(
    'Selected warehouse does not exist.'
    );
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Load Sales Items
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
    SELECT
    id,
    product_id,
    quantity
    FROM sales_items
    WHERE sales_id = ?
    ORDER BY product_id ASC, id ASC
    FOR UPDATE
    ");

    $stmt->execute([$salesId]);

    $salesItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$salesItems) {
    throw new RuntimeException(
    'This sales order has no products.'
    );
    }

    /*
    |--------------------------------------------------------------------------
    | 5. Group Items By Product
    |--------------------------------------------------------------------------
    */

    $products = [];

    foreach ($salesItems as $salesItem) {

    $productId = (int) $salesItem['product_id'];
    $itemId = (int) $salesItem['id'];
    $quantity = round((float) $salesItem['quantity'], 2);

    if (
    $productId < 1 ||
    $itemId < 1 ||
    !is_finite($quantity) ||
    $quantity <= 0
    ) {
    throw new RuntimeException(
    'Invalid product or sales item quantity.'
    );
    }

    if (!isset($products[$productId])) {
    $products[$productId] = [
    'total_quantity' => 0,
    'items' => []
    ];
    }

    $products[$productId]['total_quantity'] += $quantity;

    $products[$productId]['items'][] = [
    'id' => $itemId,
    'quantity' => $quantity
    ];
    }

    /*
    |--------------------------------------------------------------------------
    | 6. Prevent Duplicate Cost Allocations
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM sales_item_cost_allocations
    WHERE sales_id = ?
    ");

    $stmt->execute([$salesId]);

    if ((int) $stmt->fetchColumn() > 0) {
    throw new RuntimeException(
    'Cost allocations already exist for this sales order. '
    . 'Please review the order before confirming it again.'
    );
    }

    /*
    |--------------------------------------------------------------------------
    | 7. Prepare Database Statements
    |--------------------------------------------------------------------------
    */

    $lockProduct = $pdo->prepare("
    SELECT id
    FROM products
    WHERE id = ?
    FOR UPDATE
    ");

    $stockStmt = $pdo->prepare("
    SELECT COALESCE(SUM(
    CASE
    WHEN movement_type = 'in' THEN quantity
    WHEN movement_type = 'out' THEN -quantity
    WHEN movement_type = 'adjustment' THEN quantity
    ELSE 0
    END
    ), 0)
    FROM stock_movements
    WHERE product_id = ?
    AND warehouse_id = ?
    ");

    $lockBalance = $pdo->prepare("
    SELECT *
    FROM inventory_cost_balances
    WHERE product_id = ?
    AND warehouse_id = ?
    FOR UPDATE
    ");

    $createBalance = $pdo->prepare("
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

    $insertMovement = $pdo->prepare("
    INSERT INTO stock_movements (
    product_id,
    warehouse_id,
    movement_type,
    quantity,
    reference_number,
    notes,
    created_by
    )
    VALUES (?, ?, 'out', ?, ?, ?, ?)
    ");

    $updateBalance = $pdo->prepare("
    UPDATE inventory_cost_balances
    SET
    quantity_on_hand = ?,
    valued_quantity = ?,
    unknown_quantity = ?,
    inventory_value = ?,
    weighted_average_cost = ?,
    valuation_status = ?,
    estimated_quantity = ?,
    estimated_inventory_value = ?
    WHERE id = ?
    ");

    $insertAllocation = $pdo->prepare("
    INSERT INTO sales_item_cost_allocations (
    sales_id,
    sales_item_id,
    product_id,
    warehouse_id,
    quantity,
    unit_cost,
    line_cost,
    cost_status
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $updateSalesItemCost = $pdo->prepare("
    UPDATE sales_items
    SET unit_cost = ?
    WHERE id = ?
    AND sales_id = ?
    ");

    /*
    |--------------------------------------------------------------------------
    | 8. Process Each Product
    |--------------------------------------------------------------------------
    */

    foreach ($products as $productId => $productData) {

    $productId = (int) $productId;

    $requiredQuantity = round(
    (float) $productData['total_quantity'],
    2
    );

    /*
    | Lock Product
    */

    $lockProduct->execute([$productId]);

    if (!$lockProduct->fetchColumn()) {
    throw new RuntimeException(
    'A product in this order no longer exists.'
    );
    }

    /*
    | Calculate Physical Stock
    */

    $stockStmt->execute([
    $productId,
    $warehouseId
    ]);

    $availableStock = round(
    (float) $stockStmt->fetchColumn(),
    2
    );

    if ($availableStock < 0) {
    throw new RuntimeException(
    'Historical stock is negative for product ID '
    . $productId . '.'
    );
    }

    if ($availableStock + 0.0001 < $requiredQuantity) {
    throw new RuntimeException(
    'Insufficient stock. Available: '
    . number_format($availableStock, 2)
    . ', Required: '
    . number_format($requiredQuantity, 2)
    );
    }

    /*
    |--------------------------------------------------------------------------
    | 9. Load Inventory Cost Balance
    |--------------------------------------------------------------------------
    */

    $lockBalance->execute([
    $productId,
    $warehouseId
    ]);

    $balanceRows = $lockBalance->fetchAll(PDO::FETCH_ASSOC);

    if (count($balanceRows) > 1) {
    throw new RuntimeException(
    'Duplicate inventory valuation records detected.'
    );
    }

    /*
    | Initialize missing balance as unknown-cost stock.
    */

    if (!$balanceRows) {

    $createBalance->execute([
    $productId,
    $warehouseId,
    $availableStock,
    $availableStock
    ]);

    $lockBalance->execute([
    $productId,
    $warehouseId
    ]);

    $balanceRows = $lockBalance->fetchAll(
    PDO::FETCH_ASSOC
    );

    if (count($balanceRows) !== 1) {
    throw new RuntimeException(
    'Inventory valuation could not be initialized.'
    );
    }
    }

    $balance = $balanceRows[0];

    $balanceId = (int) $balance['id'];

    $quantityOnHand = (float) $balance['quantity_on_hand'];
    $valuedQuantity = (float) $balance['valued_quantity'];
    $unknownQuantity = (float) $balance['unknown_quantity'];
    $inventoryValue = (float) $balance['inventory_value'];

    $estimatedUnitCost = $balance['estimated_unit_cost'] !== null
    ? (float) $balance['estimated_unit_cost']
    : 0;

    /*
    |--------------------------------------------------------------------------
    | 10. Validate Inventory Balances
    |--------------------------------------------------------------------------
    */

    if (
    !is_finite($quantityOnHand) ||
    !is_finite($valuedQuantity) ||
    !is_finite($unknownQuantity) ||
    !is_finite($inventoryValue) ||
    !is_finite($estimatedUnitCost) ||
    $quantityOnHand < 0 ||
    $valuedQuantity < 0 ||
    $unknownQuantity < 0 ||
    $inventoryValue < 0 ||
    $estimatedUnitCost < 0
    ) {
    throw new RuntimeException(
    'Inventory valuation contains invalid balances.'
    );
    }

    if (
    abs(
    $quantityOnHand -
    ($valuedQuantity + $unknownQuantity)
    ) > 0.01
    ) {
    throw new RuntimeException(
    'Valued and unknown stock quantities do not match.'
    );
    }

    if (abs($quantityOnHand - $availableStock) > 0.01) {
    throw new RuntimeException(
    'Physical stock and inventory costing do not match '
    . 'for product ID ' . $productId
    . '. Reconcile inventory first.'
    );
    }

    /*
    |--------------------------------------------------------------------------
    | 11. Determine Stock Allocation
    |--------------------------------------------------------------------------
    |
    | Unknown stock is consumed first.
    | Remaining quantity is taken from verified stock.
    |--------------------------------------------------------------------------
    */

    $unknownToConsume = min(
    $unknownQuantity,
    $requiredQuantity
    );

    $verifiedToConsume = round(
    $requiredQuantity - $unknownToConsume,
    2
    );

    if (
    $verifiedToConsume > $valuedQuantity + 0.0001
    ) {
    throw new RuntimeException(
    'Insufficient combined inventory valuation balance '
    . 'for product ID ' . $productId . '.'
    );
    }

    /*
    |--------------------------------------------------------------------------
    | 12. Determine Verified Unit Cost
    |--------------------------------------------------------------------------
    */

    $averageCost = null;

    if ($verifiedToConsume > 0) {

    if (
    $balance['weighted_average_cost'] === null ||
    $valuedQuantity <= 0
    ) {
    throw new RuntimeException(
    'Verified inventory cost is unavailable for product ID '
    . $productId . '.'
    );
    }

    $averageCost = (float) $balance['weighted_average_cost'];

    if (
    !is_finite($averageCost) ||
    $averageCost < 0
    ) {
    throw new RuntimeException(
    'Invalid weighted average cost for product ID '
    . $productId . '.'
    );
    }

    $averageCost = round($averageCost, 4);
    }

    /*
    |--------------------------------------------------------------------------
    | 13. Allocate Cost To Each Sales Item
    |--------------------------------------------------------------------------
    */

    $remainingUnknown = $unknownToConsume;
    $totalVerifiedCost = 0;

    foreach ($productData['items'] as $salesItem) {

    $salesItemId = (int) $salesItem['id'];
    $itemQuantity = round(
    (float) $salesItem['quantity'],
    2
    );

    $itemUnknownQuantity = min(
    $remainingUnknown,
    $itemQuantity
    );

    $itemUnknownQuantity = round(
    $itemUnknownQuantity,
    2
    );

    $remainingUnknown = round(
    max(0, $remainingUnknown - $itemUnknownQuantity),
    2
    );

    $itemVerifiedQuantity = round(
    $itemQuantity - $itemUnknownQuantity,
    2
    );

    /*
    | Unknown-cost allocation
    */

    if ($itemUnknownQuantity > 0) {

    $insertAllocation->execute([
    $salesId,
    $salesItemId,
    $productId,
    $warehouseId,
    $itemUnknownQuantity,
    null,
    null,
    'unknown'
    ]);
    }

    /*
    | Verified-cost allocation
    */

    $itemVerifiedCost = 0;

    if ($itemVerifiedQuantity > 0) {

    if ($averageCost === null) {
    throw new RuntimeException(
    'Verified unit cost could not be calculated.'
    );
    }

    $itemVerifiedCost = round(
    $itemVerifiedQuantity * $averageCost,
    2
    );

    $totalVerifiedCost += $itemVerifiedCost;

    $insertAllocation->execute([
    $salesId,
    $salesItemId,
    $productId,
    $warehouseId,
    $itemVerifiedQuantity,
    $averageCost,
    $itemVerifiedCost,
    'verified'
    ]);
    }

    /*
    | Legacy sales_items.unit_cost
    |
    | Only set a cost when the entire sales line
    | is verified-cost inventory.
    | Mixed or unknown-cost lines remain NULL.
    */

    $salesItemUnitCost = null;

    if (
    $itemUnknownQuantity <= 0.0001 &&
    $itemVerifiedQuantity > 0
    ) {
    $salesItemUnitCost = $averageCost;
    }

    $updateSalesItemCost->execute([
    $salesItemUnitCost,
    $salesItemId,
    $salesId
    ]);

    if ($updateSalesItemCost->rowCount() > 1) {
    throw new RuntimeException(
    'Unexpected sales item costing update.'
    );
    }
    }

    /*
    |--------------------------------------------------------------------------
    | 14. Calculate New Inventory Balances
    |--------------------------------------------------------------------------
    */

    $newQuantityOnHand = round(
    $quantityOnHand - $requiredQuantity,
    2
    );

    $newUnknownQuantity = round(
    max(0, $unknownQuantity - $unknownToConsume),
    2
    );

    $newValuedQuantity = round(
    max(0, $valuedQuantity - $verifiedToConsume),
    2
    );

    $newInventoryValue = round(
    $inventoryValue - $totalVerifiedCost,
    2
    );

    if (
    $newInventoryValue < 0 &&
    $newInventoryValue > -0.02
    ) {
    $newInventoryValue = 0;
    }

    if ($newInventoryValue < 0) {
    throw new RuntimeException(
    'Inventory value cannot become negative.'
    );
    }

    if ($newValuedQuantity <= 0.0001) {
    $newValuedQuantity = 0;
    $newInventoryValue = 0;
    $newAverageCost = null;
    } else {

    $newAverageCost = round(
    $newInventoryValue / $newValuedQuantity,
    4
    );
    }

    $newQuantityOnHand = round(
    max(0, $newQuantityOnHand),
    2
    );

    /*
    |--------------------------------------------------------------------------
    | 15. Validate New Balances
    |--------------------------------------------------------------------------
    */

    if (
    abs(
    $newQuantityOnHand -
    ($newValuedQuantity + $newUnknownQuantity)
    ) > 0.01
    ) {
    throw new RuntimeException(
    'New inventory balance does not reconcile for product ID '
    . $productId . '.'
    );
    }

    if ($newUnknownQuantity > 0 && $newValuedQuantity > 0) {
    $valuationStatus = 'partial';
    } elseif ($newValuedQuantity > 0) {
    $valuationStatus = 'valued';
    } else {
    $valuationStatus = 'unvalued';
    }

    /*
    |--------------------------------------------------------------------------
    | 16. Update Estimated Valuation Separately
    |--------------------------------------------------------------------------
    |
    | Estimated values are not official inventory values.
    |--------------------------------------------------------------------------
    */

    $newEstimatedQuantity = $newUnknownQuantity;

    $newEstimatedInventoryValue = round(
    $newEstimatedQuantity * $estimatedUnitCost,
    2
    );

    /*
    |--------------------------------------------------------------------------
    | 17. Record Stock Movement
    |--------------------------------------------------------------------------
    */

    $movementNote =
    'Stock issued for confirmed sales order '
    . $salesNumber
    . '. Unknown allocated: '
    . number_format($unknownToConsume, 2)
    . ', verified allocated: '
    . number_format($verifiedToConsume, 2);

    $insertMovement->execute([
    $productId,
    $warehouseId,
    $requiredQuantity,
    $salesNumber,
    $movementNote,
    $createdBy
    ]);

    /*
    |--------------------------------------------------------------------------
    | 18. Save Inventory Cost Balance
    |--------------------------------------------------------------------------
    */

    $updateBalance->execute([
    $newQuantityOnHand,
    $newValuedQuantity,
    $newUnknownQuantity,
    $newInventoryValue,
    $newAverageCost,
    $valuationStatus,
    $newEstimatedQuantity,
    $newEstimatedInventoryValue,
    $balanceId
    ]);

    if ($updateBalance->rowCount() !== 1) {
    throw new RuntimeException(
    'Unable to update inventory valuation for product ID '
    . $productId . '.'
    );
    }
    }

    /*
    |--------------------------------------------------------------------------
    | 19. Generate Invoice Number
    |--------------------------------------------------------------------------
    */

    $invoiceNumber = 'INV-'
    . date('Ymd')
    . '-'
    . strtoupper(bin2hex(random_bytes(3)));

    /*
    |--------------------------------------------------------------------------
    | 20. Confirm Sales Order
    |--------------------------------------------------------------------------
    */

    $update = $pdo->prepare("
    UPDATE sales_orders
    SET
    sales_status = 'confirmed',
    invoice_number = ?,
    confirmed_at = NOW()
    WHERE id = ?
    AND sales_status = 'draft'
    ");

    $update->execute([
    $invoiceNumber,
    $salesId
    ]);

    if ($update->rowCount() !== 1) {
    throw new RuntimeException(
    'The sales order could not be confirmed.'
    );
    }

    /*
    |--------------------------------------------------------------------------
    | 21. Commit Transaction
    |--------------------------------------------------------------------------
    */

    $pdo->commit();

    salesFlash(
    'success',
    'Sales order confirmed successfully. Stock and cost allocations updated.'
    );

    salesRedirect('view.php?id=' . $salesId);

    } catch (Throwable $e) {

    if ($pdo->inTransaction()) {
    $pdo->rollBack();
    }

    error_log(
    'SolarFlow sales confirmation: '
    . $e->getMessage()
    );

    salesFlash(
    'error',
    $e instanceof RuntimeException
    ? $e->getMessage()
    : 'Unable to confirm this sale. No changes were saved.'
    );

    salesRedirect('view.php?id=' . $salesId);
    }
