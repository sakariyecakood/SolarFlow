
<?php

require_once __DIR__ . "/../common.php";

sf_require_permission($pdo, "purchases.view");

function receiptEscape($value): string
{
return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$paymentId = (int) ($_GET["id"] ?? 0);

if ($paymentId <= 0) {
http_response_code(404);
exit("Payment receipt not found.");
}

$stmt = $pdo->prepare("
SELECT
pp.*,
po.purchase_number,
po.total_amount AS purchase_total,
po.amount_paid AS purchase_amount_paid,
po.payment_status,
po.purchase_date,
s.company_name,
s.contact_person,
s.phone,
s.email,
s.address,
w.warehouse_name,
u.full_name AS received_by_name
FROM purchase_payments pp
INNER JOIN purchase_orders po ON po.id = pp.purchase_id
INNER JOIN suppliers s ON s.id = po.supplier_id
INNER JOIN warehouses w ON w.id = po.warehouse_id
LEFT JOIN users u ON u.id = pp.received_by
WHERE pp.id = :id
LIMIT 1
");

$stmt->execute(["id" => $paymentId]);
$payment = $stmt->fetch();

if (!$payment) {
http_response_code(404);
exit("Payment receipt not found.");
}

$purchaseTotal = (float) $payment["purchase_total"];
$totalPaid = (float) $payment["purchase_amount_paid"];
$remainingBalance = max(0, $purchaseTotal - $totalPaid);

$methodLabels = [
"cash" => "Cash",
"bank_transfer" => "Bank Transfer",
"mobile_money" => "Mobile Money",
"cheque" => "Cheque",
"other" => "Other"
];

$paymentMethod =
$methodLabels[$payment["payment_method"]] ??
ucfirst($payment["payment_method"]);

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payment Receipt | SolarFlow</title>

<style>
* {
box-sizing: border-box;
}

body {
margin: 0;
padding: 30px;
background: #f1f3f6;
color: #263244;
font-family: Arial, sans-serif;
}

.receipt {
max-width: 760px;
margin: auto;
background: white;
padding: 38px;
border-radius: 10px;
box-shadow: 0 3px 15px rgba(0,0,0,.06);
}

.top {
display: flex;
justify-content: space-between;
gap: 20px;
align-items: flex-start;
border-bottom: 2px solid #176b45;
padding-bottom: 22px;
}

.brand {
font-size: 27px;
font-weight: bold;
color: #176b45;
margin-bottom: 7px;
}

.muted {
color: #718096;
font-size: 13px;
}

.receipt-title {
text-align: right;
}

.receipt-title h1 {
margin: 0 0 8px;
font-size: 24px;
}

.receipt-number {
font-weight: bold;
color: #176b45;
}

.section {
margin-top: 27px;
}

.section h3 {
font-size: 15px;
color: #176b45;
margin: 0 0 13px;
}

.details {
display: grid;
grid-template-columns: 1fr 1fr;
gap: 14px 25px;
}

.detail-label {
color: #718096;
font-size: 12px;
margin-bottom: 5px;
}

.detail-value {
font-size: 14px;
font-weight: bold;
overflow-wrap: anywhere;
}

.amount-box {
margin-top: 28px;
padding: 22px;
background: #f0f7f3;
border: 1px solid #d8ebdf;
border-radius: 8px;
text-align: center;
}

.amount-label {
color: #53675b;
font-size: 14px;
}

.amount-value {
font-size: 34px;
font-weight: bold;
color: #176b45;
margin-top: 8px;
}

.balance-table {
width: 100%;
border-collapse: collapse;
}

.balance-table td {
padding: 12px 0;
border-bottom: 1px solid #edf0f4;
font-size: 14px;
}

.balance-table td:last-child {
text-align: right;
font-weight: bold;
}

.status {
display: inline-block;
padding: 6px 11px;
border-radius: 20px;
font-size: 12px;
background: #e5f6ec;
color: #176b45;
text-transform: capitalize;
}

.notes {
padding: 13px;
background: #f8fafc;
border-radius: 7px;
font-size: 14px;
white-space: pre-wrap;
}

.footer {
border-top: 1px solid #e5e9ef;
margin-top: 30px;
padding-top: 20px;
text-align: center;
color: #718096;
font-size: 12px;
}

.actions {
max-width: 760px;
margin: 18px auto 0;
display: flex;
gap: 10px;
flex-wrap: wrap;
}

.button {
padding: 11px 16px;
background: #176b45;
color: white;
border-radius: 6px;
text-decoration: none;
border: 0;
cursor: pointer;
font-weight: bold;
}

.secondary {
background: #526174;
}

@media print {
body {
padding: 0;
background: white;
}

.receipt {
max-width: none;
padding: 15px;
box-shadow: none;
border-radius: 0;
}

.actions {
display: none;
}
}

@media (max-width: 600px) {
body {
padding: 12px;
}

.receipt {
padding: 20px;
}

.top {
flex-direction: column;
}

.receipt-title {
text-align: left;
}

.details {
grid-template-columns: 1fr;
}
}
</style>
</head>

<body>

<div class="receipt">

<div class="top">

<div>
<div class="brand">SolarFlow</div>
<div class="muted">
Solar Company Management System
</div>
<div class="muted">
Supplier Payment Record
</div>
</div>

<div class="receipt-title">
<h1>PAYMENT RECEIPT</h1>

<div class="receipt-number">
<?= receiptEscape($payment["payment_number"]) ?>
</div>

<div class="muted">
<?= receiptEscape($payment["payment_date"]) ?>
</div>
</div>

</div>

<div class="section">

<h3>Supplier Information</h3>

<div class="details">

<div>
<div class="detail-label">Supplier / Company</div>
<div class="detail-value">
<?= receiptEscape($payment["company_name"]) ?>
</div>
</div>

<div>
<div class="detail-label">Contact Person</div>
<div class="detail-value">
<?= receiptEscape($payment["contact_person"] ?: "-") ?>
</div>
</div>

<div>
<div class="detail-label">Phone</div>
<div class="detail-value">
<?= receiptEscape($payment["phone"]) ?>
</div>
</div>

<div>
<div class="detail-label">Address</div>
<div class="detail-value">
<?= receiptEscape($payment["address"] ?: "-") ?>
</div>
</div>

</div>

</div>

<div class="section">

<h3>Payment Information</h3>

<div class="details">

<div>
<div class="detail-label">Purchase Number</div>
<div class="detail-value">
<?= receiptEscape($payment["purchase_number"]) ?>
</div>
</div>

<div>
<div class="detail-label">Warehouse</div>
<div class="detail-value">
<?= receiptEscape($payment["warehouse_name"]) ?>
</div>
</div>

<div>
<div class="detail-label">Payment Method</div>
<div class="detail-value">
<?= receiptEscape($paymentMethod) ?>
</div>
</div>

<div>
<div class="detail-label">Payment Reference</div>
<div class="detail-value">
<?= receiptEscape($payment["payment_reference"] ?: "-") ?>
</div>
</div>

<div>
<div class="detail-label">Received By</div>
<div class="detail-value">
<?= receiptEscape($payment["received_by_name"] ?: "Not available") ?>
</div>
</div>

<div>
<div class="detail-label">Payment Status</div>
<div>
<span class="status">
<?= receiptEscape($payment["payment_status"]) ?>
</span>
</div>
</div>

</div>

</div>

<div class="amount-box">
<div class="amount-label">Amount Paid in This Transaction</div>

<div class="amount-value">
$<?= number_format((float) $payment["amount"], 2) ?>
</div>
</div>

<div class="section">

<h3>Purchase Balance Summary</h3>

<table class="balance-table">

<tr>
<td>Purchase Total</td>
<td>$<?= number_format($purchaseTotal, 2) ?></td>
</tr>

<tr>
<td>Total Paid So Far</td>
<td>$<?= number_format($totalPaid, 2) ?></td>
</tr>

<tr>
<td>Outstanding Balance</td>
<td>$<?= number_format($remainingBalance, 2) ?></td>
</tr>

</table>

</div>

<?php if (!empty($payment["notes"])): ?>
<div class="section">
<h3>Notes</h3>

<div class="notes">
<?= receiptEscape($payment["notes"]) ?>
</div>
</div>
<?php endif; ?>

<div class="footer">
This receipt was generated by SolarFlow.<br>
Please keep this document for your records.
</div>

</div>

<div class="actions">
<button class="button" onclick="window.print()">
Print Receipt
</button>

<a href="index.php" class="button secondary">
Back to Payments
</a>
</div>

</body>
</html>
