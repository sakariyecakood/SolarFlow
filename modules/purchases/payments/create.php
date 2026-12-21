
<?php

require_once __DIR__ . "/../common.php";

sf_require_permission($pdo, "purchases.manage");

function paymentCreateEscape($value): string
{
return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["payment_csrf"])) {
$_SESSION["payment_csrf"] = bin2hex(random_bytes(32));
}

$errors = [];

$purchaseId = (int) ($_POST["purchase_id"] ?? 0);
$amount = trim($_POST["amount"] ?? "");
$method = $_POST["payment_method"] ?? "cash";
$reference = trim($_POST["payment_reference"] ?? "");
$paymentDate = $_POST["payment_date"] ?? date("Y-m-d");
$notes = trim($_POST["notes"] ?? "");

$methods = [
"cash",
"bank_transfer",
"mobile_money",
"cheque",
"other"
];

$purchaseStmt = $pdo->query("
SELECT
po.id,
po.purchase_number,
po.total_amount,
po.amount_paid,
po.payment_status,
po.purchase_status,
po.purchase_date,
s.company_name,
w.warehouse_name
FROM purchase_orders po
INNER JOIN suppliers s ON s.id = po.supplier_id
INNER JOIN warehouses w ON w.id = po.warehouse_id
WHERE po.purchase_status = 'received'
AND po.payment_status IN ('unpaid', 'partial')
AND po.total_amount > po.amount_paid
ORDER BY po.id DESC
");

$availablePurchases = $purchaseStmt->fetchAll();

if ($_SERVER["REQUEST_METHOD"] === "POST") {

if (
!isset($_POST["csrf_token"]) ||
!hash_equals($_SESSION["payment_csrf"], $_POST["csrf_token"])
) {
$errors[] = "Security validation failed. Please refresh the page and try again.";
}

if ($purchaseId <= 0) {
$errors[] = "Please select a purchase.";
}

if (!is_numeric($amount) || (float) $amount <= 0) {
$errors[] = "Enter a valid payment amount greater than zero.";
}

if (!in_array($method, $methods, true)) {
$errors[] = "Select a valid payment method.";
}

$dateObject = DateTime::createFromFormat("Y-m-d", $paymentDate);

if (!$dateObject || $dateObject->format("Y-m-d") !== $paymentDate) {
$errors[] = "Enter a valid payment date.";
}

if (!$errors) {

$amountCents = (int) round((float) $amount * 100);

if ($amountCents <= 0) {
$errors[] = "The payment amount must be at least $0.01.";
} else {

try {
$pdo->beginTransaction();

$lockStmt = $pdo->prepare("
SELECT
id,
purchase_number,
total_amount,
amount_paid,
purchase_status
FROM purchase_orders
WHERE id = :id
FOR UPDATE
");

$lockStmt->execute(["id" => $purchaseId]);
$purchase = $lockStmt->fetch();

if (!$purchase) {
throw new RuntimeException("The selected purchase was not found.");
}

if ($purchase["purchase_status"] !== "received") {
throw new RuntimeException(
"Payments can only be recorded for received purchases."
);
}

$totalCents = (int) round((float) $purchase["total_amount"] * 100);
$paidCents = (int) round((float) $purchase["amount_paid"] * 100);
$remainingCents = $totalCents - $paidCents;

if ($remainingCents <= 0) {
throw new RuntimeException(
"This purchase has already been fully paid."
);
}

if ($amountCents > $remainingCents) {
throw new RuntimeException(
"Payment exceeds the outstanding balance of $" .
number_format($remainingCents / 100, 2) . "."
);
}

$newPaidCents = $paidCents + $amountCents;

if ($newPaidCents >= $totalCents) {
$newStatus = "paid";
} elseif ($newPaidCents > 0) {
$newStatus = "partial";
} else {
$newStatus = "unpaid";
}

$paymentNumber =
"PAY-" . date("Ymd") . "-" .
strtoupper(bin2hex(random_bytes(3)));

$insertStmt = $pdo->prepare("
INSERT INTO purchase_payments (
purchase_id,
payment_number,
amount,
payment_method,
payment_reference,
payment_date,
notes,
received_by
) VALUES (
:purchase_id,
:payment_number,
:amount,
:payment_method,
:payment_reference,
:payment_date,
:notes,
:received_by
)
");

$insertStmt->execute([
"purchase_id" => $purchaseId,
"payment_number" => $paymentNumber,
"amount" => number_format($amountCents / 100, 2, ".", ""),
"payment_method" => $method,
"payment_reference" => $reference !== "" ? $reference : null,
"payment_date" => $paymentDate,
"notes" => $notes !== "" ? $notes : null,
"received_by" => $_SESSION["user_id"] ?? null
]);

$paymentId = (int) $pdo->lastInsertId();

$updateStmt = $pdo->prepare("
UPDATE purchase_orders
SET
amount_paid = :amount_paid,
payment_status = :payment_status
WHERE id = :id
");

$updateStmt->execute([
"amount_paid" => number_format(
$newPaidCents / 100,
2,
".",
""
),
"payment_status" => $newStatus,
"id" => $purchaseId
]);

$pdo->commit();

header("Location: receipt.php?id=" . $paymentId);
exit;

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log("Purchase payment error: " . $e->getMessage());
$errors[] = $e->getMessage();
}
}
}
}

$selectedPurchase = null;

if ($purchaseId > 0) {
foreach ($availablePurchases as $item) {
if ((int) $item["id"] === $purchaseId) {
$selectedPurchase = $item;
break;
}
}

if (!$selectedPurchase) {
$checkStmt = $pdo->prepare("
SELECT
po.id,
po.purchase_number,
po.total_amount,
po.amount_paid,
po.payment_status,
po.purchase_status,
s.company_name,
w.warehouse_name
FROM purchase_orders po
INNER JOIN suppliers s ON s.id = po.supplier_id
INNER JOIN warehouses w ON w.id = po.warehouse_id
WHERE po.id = :id
");

$checkStmt->execute(["id" => $purchaseId]);
$selectedPurchase = $checkStmt->fetch() ?: null;
}
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Record Purchase Payment | SolarFlow</title>

<style>
* { box-sizing: border-box; }

body {
margin: 0;
padding: 25px;
background: #f4f6f9;
color: #243044;
font-family: Arial, sans-serif;
}

.container { max-width: 850px; margin: auto; }

.panel {
background: white;
padding: 25px;
border-radius: 10px;
box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

h1 { margin: 0 0 8px; font-size: 26px; }

.subtitle { color: #718096; margin: 0 0 24px; }

.field { margin-bottom: 18px; }

label {
display: block;
font-weight: bold;
margin-bottom: 8px;
font-size: 14px;
}

input, select, textarea {
width: 100%;
padding: 12px;
border: 1px solid #d8dee8;
border-radius: 6px;
font-size: 14px;
}

textarea { min-height: 90px; resize: vertical; }

.button {
display: inline-block;
padding: 12px 18px;
border: 0;
border-radius: 7px;
background: #176b45;
color: white;
font-weight: bold;
text-decoration: none;
cursor: pointer;
}

.button:hover { background: #125638; }
.secondary { background: #526174; }

.error-box {
background: #fdeaea;
color: #a12626;
padding: 14px;
border-radius: 7px;
margin-bottom: 18px;
}

.error-box ul { margin: 7px 0 0; padding-left: 20px; }

.purchase-info {
display: none;
background: #f0f7f3;
border: 1px solid #d8ebdf;
border-radius: 8px;
padding: 16px;
margin-bottom: 20px;
}

.purchase-info div { margin-bottom: 7px; }
.purchase-info strong { color: #176b45; }

.no-purchases {
padding: 15px;
border-radius: 7px;
background: #fff5df;
color: #795719;
margin-bottom: 18px;
}

.actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 22px; }

@media (max-width: 600px) {
body { padding: 14px; }
.panel { padding: 18px; }
}
</style>
</head>

<body>
<div class="container">
<div class="panel">

<h1>Record Purchase Payment</h1>

<p class="subtitle">
Record a payment against an outstanding received purchase.
</p>

<?php if ($errors): ?>
<div class="error-box">
<strong>Please correct the following:</strong>
<ul>
<?php foreach ($errors as $message): ?>
<li><?= paymentCreateEscape($message) ?></li>
<?php endforeach; ?>
</ul>
</div>
<?php endif; ?>

<?php if (!$availablePurchases && !$selectedPurchase): ?>

<div class="no-purchases">
There are no received purchases with outstanding balances.
</div>

<a href="index.php" class="button secondary">Back to Payments</a>

<?php else: ?>

<form method="POST" id="paymentForm">

<input
type="hidden"
name="csrf_token"
value="<?= paymentCreateEscape($_SESSION["payment_csrf"]) ?>"
>

<div class="field">
<label for="purchase_id">Select Purchase *</label>

<select
name="purchase_id"
id="purchase_id"
required
onchange="showPurchaseInfo()"
>
<option value="">Choose a purchase</option>

<?php foreach ($availablePurchases as $purchase): ?>
<option
value="<?= (int) $purchase["id"] ?>"
data-total="<?= paymentCreateEscape($purchase["total_amount"]) ?>"
data-paid="<?= paymentCreateEscape($purchase["amount_paid"]) ?>"
data-supplier="<?= paymentCreateEscape($purchase["company_name"]) ?>"
data-number="<?= paymentCreateEscape($purchase["purchase_number"]) ?>"
data-warehouse="<?= paymentCreateEscape($purchase["warehouse_name"]) ?>"
<?= $purchaseId === (int) $purchase["id"] ? "selected" : "" ?>
>
<?= paymentCreateEscape($purchase["purchase_number"]) ?>
— <?= paymentCreateEscape($purchase["company_name"]) ?>
</option>
<?php endforeach; ?>
</select>
</div>

<div class="purchase-info" id="purchaseInfo">
<div>Purchase: <strong id="infoNumber">-</strong></div>
<div>Supplier: <strong id="infoSupplier">-</strong></div>
<div>Warehouse: <strong id="infoWarehouse">-</strong></div>
<div>Total: <strong id="infoTotal">$0.00</strong></div>
<div>Previously Paid: <strong id="infoPaid">$0.00</strong></div>
<div>Outstanding Balance: <strong id="infoBalance">$0.00</strong></div>
</div>

<div class="field">
<label for="amount">Payment Amount (USD) *</label>
<input
type="number"
name="amount"
id="amount"
min="0.01"
step="0.01"
required
value="<?= paymentCreateEscape($amount) ?>"
placeholder="Enter payment amount"
>
</div>

<div class="field">
<label for="payment_method">Payment Method *</label>
<select name="payment_method" id="payment_method" required>
<option value="cash" <?= $method === "cash" ? "selected" : "" ?>>Cash</option>
<option value="bank_transfer" <?= $method === "bank_transfer" ? "selected" : "" ?>>Bank Transfer</option>
<option value="mobile_money" <?= $method === "mobile_money" ? "selected" : "" ?>>Mobile Money</option>
<option value="cheque" <?= $method === "cheque" ? "selected" : "" ?>>Cheque</option>
<option value="other" <?= $method === "other" ? "selected" : "" ?>>Other</option>
</select>
</div>

<div class="field">
<label for="payment_reference">Payment Reference</label>
<input
type="text"
name="payment_reference"
id="payment_reference"
maxlength="100"
value="<?= paymentCreateEscape($reference) ?>"
placeholder="Bank transaction ID or receipt reference"
>
</div>

<div class="field">
<label for="payment_date">Payment Date *</label>
<input
type="date"
name="payment_date"
id="payment_date"
required
value="<?= paymentCreateEscape($paymentDate) ?>"
>
</div>

<div class="field">
<label for="notes">Notes</label>
<textarea
name="notes"
id="notes"
placeholder="Additional payment details..."
><?= paymentCreateEscape($notes) ?></textarea>
</div>

<div class="actions">
<button type="submit" class="button">Save Payment</button>
<a href="index.php" class="button secondary">Cancel</a>
</div>

</form>

<?php endif; ?>

</div>
</div>

<script>
function showPurchaseInfo() {
const select = document.getElementById("purchase_id");
const option = select.options[select.selectedIndex];
const panel = document.getElementById("purchaseInfo");

if (!option || !option.value) {
panel.style.display = "none";
return;
}

const total = Number(option.dataset.total || 0);
const paid = Number(option.dataset.paid || 0);
const balance = total - paid;

document.getElementById("infoNumber").textContent =
option.dataset.number || "-";

document.getElementById("infoSupplier").textContent =
option.dataset.supplier || "-";

document.getElementById("infoWarehouse").textContent =
option.dataset.warehouse || "-";

document.getElementById("infoTotal").textContent =
"$" + total.toFixed(2);

document.getElementById("infoPaid").textContent =
"$" + paid.toFixed(2);

document.getElementById("infoBalance").textContent =
"$" + balance.toFixed(2);

document.getElementById("amount").max =
balance.toFixed(2);

panel.style.display = "block";
}

showPurchaseInfo();
</script>

</body>
</html>
