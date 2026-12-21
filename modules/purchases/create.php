
<?php

require_once __DIR__ . "/common.php";

/*
|--------------------------------------------------------------------------
| Create Purchase Permission
|--------------------------------------------------------------------------
*/


sf_require_permission($pdo, "purchases.manage");

$error = "";

$suppliers = $pdo->query("
SELECT id, company_name, supplier_code
FROM suppliers
WHERE supplier_status = 'active'
ORDER BY company_name
")->fetchAll();

$products = $pdo->query("
SELECT id, sku, product_name, unit, purchase_price
FROM products
WHERE product_status = 'active'
ORDER BY product_name
")->fetchAll();

$warehouses = $pdo->query("
SELECT id, warehouse_name
FROM warehouses
ORDER BY warehouse_name
")->fetchAll();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
verifyPurchaseCsrf();

$supplierId = filter_input(INPUT_POST, "supplier_id", FILTER_VALIDATE_INT);
$warehouseId = filter_input(INPUT_POST, "warehouse_id", FILTER_VALIDATE_INT);
$purchaseDate = $_POST["purchase_date"] ?? "";
$supplierInvoice = trim($_POST["supplier_invoice"] ?? "");
$notes = trim($_POST["notes"] ?? "");

$productIds = $_POST["product_id"] ?? [];
$quantities = $_POST["quantity"] ?? [];
$unitCosts = $_POST["unit_cost"] ?? [];

$discount = filter_var($_POST["discount"] ?? "0", FILTER_VALIDATE_FLOAT);
$taxAmount = filter_var($_POST["tax_amount"] ?? "0", FILTER_VALIDATE_FLOAT);

try {
if (!$supplierId || !$warehouseId) {
throw new RuntimeException("Please select a supplier and warehouse.");
}

$dateObject = DateTime::createFromFormat("Y-m-d", $purchaseDate);

if (!$dateObject || $dateObject->format("Y-m-d") !== $purchaseDate) {
throw new RuntimeException("Please enter a valid purchase date.");
}

if (!is_array($productIds) || !is_array($quantities) || !is_array($unitCosts)) {
throw new RuntimeException("Invalid purchase items.");
}

if ($discount === false || $taxAmount === false || $discount < 0 || $taxAmount < 0) {
throw new RuntimeException("Discount and tax must be valid non-negative amounts.");
}

$supplierCheck = $pdo->prepare("
SELECT id FROM suppliers
WHERE id = ? AND supplier_status = 'active'
");
$supplierCheck->execute([$supplierId]);

if (!$supplierCheck->fetch()) {
throw new RuntimeException("Selected supplier is unavailable.");
}

$warehouseCheck = $pdo->prepare("
SELECT id FROM warehouses WHERE id = ?
");
$warehouseCheck->execute([$warehouseId]);

if (!$warehouseCheck->fetch()) {
throw new RuntimeException("Selected warehouse was not found.");
}

$items = [];
$subtotal = 0;

foreach ($productIds as $index => $productIdValue) {
$productId = filter_var($productIdValue, FILTER_VALIDATE_INT);
$quantity = filter_var($quantities[$index] ?? "", FILTER_VALIDATE_FLOAT);
$unitCost = filter_var($unitCosts[$index] ?? "", FILTER_VALIDATE_FLOAT);

if (!$productId || $quantity === false || $unitCost === false) {
throw new RuntimeException("Please complete every purchase item correctly.");
}

if ($quantity <= 0 || $unitCost < 0) {
throw new RuntimeException("Quantity must be greater than zero and cost cannot be negative.");
}

$productStmt = $pdo->prepare("
SELECT id, product_name, purchase_price
FROM products
WHERE id = ? AND product_status = 'active'
");
$productStmt->execute([$productId]);
$product = $productStmt->fetch();

if (!$product) {
throw new RuntimeException("One of the selected products is unavailable.");
}

$lineTotal = round($quantity * $unitCost, 2);
$subtotal += $lineTotal;

$items[] = [
"product_id" => $productId,
"quantity" => $quantity,
"unit_cost" => $unitCost,
"line_total" => $lineTotal
];
}

if (!$items) {
throw new RuntimeException("Add at least one product to this purchase.");
}

$subtotal = round($subtotal, 2);

if ($discount > $subtotal) {
throw new RuntimeException("Discount cannot exceed the subtotal.");
}

$total = round($subtotal - $discount + $taxAmount, 2);

if ($total < 0) {
throw new RuntimeException("Purchase total cannot be negative.");
}

$pdo->beginTransaction();

$number = purchaseNumber();

$insert = $pdo->prepare("
INSERT INTO purchase_orders (
purchase_number,
supplier_id,
warehouse_id,
supplier_invoice,
purchase_date,
subtotal,
discount,
tax_amount,
total_amount,
amount_paid,
payment_status,
purchase_status,
notes,
created_by
) VALUES (
?, ?, ?, ?, ?, ?, ?, ?, ?, 0,
'unpaid', 'draft', ?, ?
)
");

$insert->execute([
$number,
$supplierId,
$warehouseId,
$supplierInvoice !== "" ? $supplierInvoice : null,
$purchaseDate,
$subtotal,
$discount,
$taxAmount,
$total,
$notes !== "" ? $notes : null,
$_SESSION["user_id"]
]);

$purchaseId = (int)$pdo->lastInsertId();

$itemInsert = $pdo->prepare("
INSERT INTO purchase_items (
purchase_id,
product_id,
quantity,
unit_cost,
line_total
) VALUES (?, ?, ?, ?, ?)
");

foreach ($items as $item) {
$itemInsert->execute([
$purchaseId,
$item["product_id"],
$item["quantity"],
$item["unit_cost"],
$item["line_total"]
]);
}

$pdo->commit();

purchaseFlash("success", "Purchase draft created successfully.");
purchaseRedirect("view.php?id=" . $purchaseId);

} catch (Throwable $e) {
if ($pdo->inTransaction()) {
$pdo->rollBack();
}

if ($e instanceof PDOException) {
error_log($e->getMessage());
$error = "Unable to save the purchase. Please check the information and try again.";
} else {
$error = $e->getMessage();
}
}
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>New Purchase | SolarFlow</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:30px 20px;background:#f4f7fb;color:#1e293b;font-family:Arial,sans-serif}
.container{max-width:1100px;margin:auto}
.back{display:inline-block;margin-bottom:20px;color:#2563eb;text-decoration:none;font-weight:600}
.card{background:white;border:1px solid #e2e8f0;border-radius:10px;padding:24px;margin-bottom:20px}
h1{margin:0 0 8px;font-size:27px}
.muted{color:#64748b;font-size:14px}
.grid{display:grid;grid-template-columns:repeat(2,1fr);gap:17px}
label{display:block;font-size:13px;font-weight:600;margin-bottom:7px}
input,select,textarea{width:100%;padding:11px 12px;border:1px solid #cbd5e1;border-radius:7px;font-size:14px}
textarea{min-height:85px;resize:vertical}
.field{margin-bottom:16px}
table{width:100%;border-collapse:collapse;min-width:650px}
th,td{padding:11px 8px;border-bottom:1px solid #e2e8f0;text-align:left;font-size:13px}
th{background:#f8fafc}
.table-wrap{overflow-x:auto}
.item-input{min-width:90px}
button,.btn{border:0;border-radius:7px;padding:11px 16px;font-weight:600;cursor:pointer;text-decoration:none;font-size:13px}
.primary{background:#2563eb;color:white}
.secondary{background:#e2e8f0;color:#334155}
.danger{background:#fee2e2;color:#991b1b}
.error{padding:13px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:7px;margin-bottom:18px}
.total{text-align:right;font-size:15px;line-height:2}
.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}
@media(max-width:650px){body{padding:20px 12px}.grid{grid-template-columns:1fr}.card{padding:16px}}
</style>
</head>
<body>
<div class="container">

<a class="back" href="index.php">&larr; Back to Purchases</a>

<div class="card">
<h1>Create New Purchase</h1>
<p class="muted">Record products purchased from a supplier. This creates a draft and does not change stock.</p>
</div>

<?php if ($error): ?>
<div class="error"><?= pe($error) ?></div>
<?php endif; ?>

<?php if (!$suppliers || !$products || !$warehouses): ?>
<div class="card">
You need at least one active supplier, one active product and one warehouse before creating a purchase.
</div>
<?php else: ?>

<form method="POST" class="card">
<input type="hidden" name="csrf_token" value="<?= pe(purchaseCsrfToken()) ?>">

<h3>Purchase Information</h3>

<div class="grid">
<div class="field">
<label>Supplier *</label>
<select name="supplier_id" required>
<option value="">Select Supplier</option>
<?php foreach ($suppliers as $supplier): ?>
<option value="<?= (int)$supplier["id"] ?>" <?= (($_POST["supplier_id"] ?? "") == $supplier["id"]) ? "selected" : "" ?>>
<?= pe($supplier["company_name"]) ?> (<?= pe($supplier["supplier_code"]) ?>)
</option>
<?php endforeach; ?>
</select>
</div>

<div class="field">
<label>Warehouse *</label>
<select name="warehouse_id" required>
<option value="">Select Warehouse</option>
<?php foreach ($warehouses as $warehouse): ?>
<option value="<?= (int)$warehouse["id"] ?>" <?= (($_POST["warehouse_id"] ?? "") == $warehouse["id"]) ? "selected" : "" ?>>
<?= pe($warehouse["warehouse_name"]) ?>
</option>
<?php endforeach; ?>
</select>
</div>

<div class="field">
<label>Purchase Date *</label>
<input type="date" name="purchase_date" value="<?= pe($_POST["purchase_date"] ?? date("Y-m-d")) ?>" required>
</div>

<div class="field">
<label>Supplier Invoice Number</label>
<input type="text" name="supplier_invoice" maxlength="100" value="<?= pe($_POST["supplier_invoice"] ?? "") ?>">
</div>
</div>

<h3>Purchase Items</h3>

<div class="table-wrap">
<table>
<thead>
<tr>
<th>Product</th>
<th>Quantity</th>
<th>Unit Cost ($)</th>
<th>Action</th>
</tr>
</thead>
<tbody id="items">
<tr>
<td>
<select name="product_id[]" required>
<option value="">Select Product</option>
<?php foreach ($products as $product): ?>
<option value="<?= (int)$product["id"] ?>">
<?= pe($product["product_name"]) ?> — <?= pe($product["sku"]) ?>
</option>
<?php endforeach; ?>
</select>
</td>
<td><input class="item-input" type="number" name="quantity[]" min="0.01" step="0.01" required></td>
<td><input class="item-input" type="number" name="unit_cost[]" min="0" step="0.01" required></td>
<td><button type="button" class="danger" onclick="removeItem(this)">Remove</button></td>
</tr>
</tbody>
</table>
</div>

<div class="actions">
<button type="button" class="secondary" onclick="addItem()">+ Add Another Product</button>
</div>

<div class="grid" style="margin-top:20px">
<div class="field">
<label>Discount ($)</label>
<input type="number" name="discount" min="0" step="0.01" value="<?= pe($_POST["discount"] ?? "0") ?>">
</div>
<div class="field">
<label>Tax ($)</label>
<input type="number" name="tax_amount" min="0" step="0.01" value="<?= pe($_POST["tax_amount"] ?? "0") ?>">
</div>
</div>

<div class="field">
<label>Notes</label>
<textarea name="notes"><?= pe($_POST["notes"] ?? "") ?></textarea>
</div>

<p class="muted">The purchase will be saved as Draft. Stock will only increase after you receive it.</p>

<div class="actions">
<button type="submit" class="primary">Save Purchase Draft</button>
<a href="index.php" class="btn secondary">Cancel</a>
</div>
</form>

<?php endif; ?>

</div>

<script>
function addItem() {
const firstRow = document.querySelector("#items tr");
const newRow = firstRow.cloneNode(true);

newRow.querySelectorAll("input").forEach(input => {
input.value = "";
});

newRow.querySelector("select").selectedIndex = 0;
document.querySelector("#items").appendChild(newRow);
}

function removeItem(button) {
const rows = document.querySelectorAll("#items tr");

if (rows.length === 1) {
alert("At least one product is required.");
return;
}

button.closest("tr").remove();
}
</script>

</body>
</html>
