
<?php

require_once __DIR__ . '/../common.php';

sf_require_permission($pdo, 'sales.view');

/*
|--------------------------------------------------------------------------
| Permissions
|--------------------------------------------------------------------------
*/

$canManageSales = sf_can($pdo, 'sales.manage');

/*
|--------------------------------------------------------------------------
| Sales Order ID Validation
|--------------------------------------------------------------------------
*/

$rawSalesId = $_GET['sales_id'] ?? null;

$salesId = is_scalar($rawSalesId)
? filter_var($rawSalesId, FILTER_VALIDATE_INT)
: false;

if ($salesId === false || $salesId === null || $salesId < 1) {
salesFlash('error', 'Invalid sales order.');
salesRedirect('../index.php');
}

/*
|--------------------------------------------------------------------------
| Load Sales Order
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
so.*,
c.full_name AS customer_name,
c.customer_code
FROM sales_orders so
INNER JOIN customers c ON c.id = so.customer_id
WHERE so.id = ?
LIMIT 1
");

$stmt->execute([$salesId]);
$sale = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sale) {
salesFlash('error', 'Sales order was not found.');
salesRedirect('../index.php');
}

/*
|--------------------------------------------------------------------------
| Load Payments
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
sp.*,
u.full_name AS received_by_name
FROM sales_payments sp
LEFT JOIN users u ON u.id = sp.received_by
WHERE sp.sales_id = ?
ORDER BY sp.payment_date DESC, sp.id DESC
");

$stmt->execute([$salesId]);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Financial Summary
|--------------------------------------------------------------------------
*/

$total = (float) $sale['total_amount'];
$paid = (float) $sale['amount_paid'];
$balance = max(0, $total - $paid);

$flash = getSalesFlash();

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function paymentMoney($amount): string
{
return '$' . number_format((float) $amount, 2);
}

function paymentEscape($value): string
{
return htmlspecialchars(
(string) ($value ?? ''),
ENT_QUOTES,
'UTF-8'
);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Sales Payments | SolarFlow</title>

<style>
* {
box-sizing: border-box;
}

body {
margin: 0;
padding: 30px;
background: #f4f7fb;
color: #172033;
font-family: Arial, sans-serif;
}

.container {
max-width: 1150px;
margin: auto;
}

.header {
display: flex;
justify-content: space-between;
align-items: center;
gap: 15px;
flex-wrap: wrap;
margin-bottom: 25px;
}

h1 {
margin: 0 0 8px;
font-size: 27px;
}

.muted {
color: #64748b;
font-size: 14px;
line-height: 1.7;
}

.button {
display: inline-block;
padding: 11px 17px;
border-radius: 7px;
background: #15803d;
color: white;
text-decoration: none;
font-weight: bold;
font-size: 14px;
border: 0;
margin-top: 5px;
}

.button.secondary {
background: #334155;
}

.cards {
display: grid;
grid-template-columns: repeat(3, 1fr);
gap: 18px;
margin-bottom: 25px;
}

.card {
padding: 22px;
background: white;
border: 1px solid #e2e8f0;
border-radius: 10px;
}

.card span {
display: block;
color: #64748b;
font-size: 13px;
margin-bottom: 10px;
}

.card strong {
font-size: 25px;
}

.panel {
background: white;
border: 1px solid #e2e8f0;
border-radius: 10px;
padding: 22px;
}

.panel h2 {
margin-top: 0;
font-size: 19px;
}

.alert {
padding: 13px 16px;
border-radius: 7px;
margin-bottom: 20px;
}

.alert.success {
background: #dcfce7;
color: #166534;
}

.alert.error {
background: #fee2e2;
color: #991b1b;
}

.table-wrap {
overflow-x: auto;
}

table {
width: 100%;
border-collapse: collapse;
min-width: 800px;
}

th,
td {
padding: 14px 12px;
border-bottom: 1px solid #e2e8f0;
text-align: left;
font-size: 14px;
}

th {
background: #f8fafc;
color: #475569;
}

.receipt-link {
color: #2563eb;
text-decoration: none;
font-weight: bold;
}

.receipt-link:hover {
text-decoration: underline;
}

.empty {
padding: 35px;
text-align: center;
color: #64748b;
}

@media (max-width: 700px) {
body {
padding: 16px;
}

.cards {
grid-template-columns: 1fr;
}

.panel {
padding: 15px;
}
}
</style>
</head>

<body>

<div class="container">

<div class="header">

<div>
<h1>Sales Payments</h1>

<div class="muted">
Payment history for
<strong>
<?= paymentEscape($sale['sales_number']) ?>
</strong>

<br>

Customer:
<?= paymentEscape($sale['customer_name']) ?>
</div>
</div>

<div>

<a
class="button secondary"
href="../view.php?id=<?= (int) $salesId ?>"
>
Back to Sales Order
</a>

<?php if (
$canManageSales &&
$sale['sales_status'] === 'confirmed' &&
$balance > 0
): ?>

<a
class="button"
href="create.php?sales_id=<?= (int) $salesId ?>"
>
+ Record Payment
</a>

<?php endif; ?>

</div>

</div>

<?php if ($flash): ?>

<div class="alert <?= ($flash['type'] ?? '') === 'success' ? 'success' : 'error' ?>">
<?= paymentEscape($flash['message'] ?? '') ?>
</div>

<?php endif; ?>

<div class="cards">

<div class="card">
<span>Sales Total</span>
<strong><?= paymentMoney($total) ?></strong>
</div>

<div class="card">
<span>Amount Paid</span>
<strong><?= paymentMoney($paid) ?></strong>
</div>

<div class="card">
<span>Outstanding Balance</span>
<strong><?= paymentMoney($balance) ?></strong>
</div>

</div>

<div class="panel">

<h2>Payment History</h2>

<div class="table-wrap">

<table>

<thead>
<tr>
<th>Payment Number</th>
<th>Date</th>
<th>Method</th>
<th>Reference</th>
<th>Received By</th>
<th>Amount</th>
<th>Receipt</th>
</tr>
</thead>

<tbody>

<?php if (!$payments): ?>

<tr>
<td colspan="7" class="empty">
No payments have been recorded for this sales order.
</td>
</tr>

<?php else: ?>

<?php foreach ($payments as $payment): ?>

<tr>

<td>
<strong>
<?= paymentEscape($payment['payment_number']) ?>
</strong>
</td>

<td>
<?= paymentEscape($payment['payment_date']) ?>
</td>

<td>
<?= paymentEscape(
ucwords(
str_replace(
'_',
' ',
$payment['payment_method'] ?? ''
)
)
) ?>
</td>

<td>
<?= paymentEscape(
$payment['payment_reference'] ?: '—'
) ?>
</td>

<td>
<?= paymentEscape(
$payment['received_by_name'] ?: '—'
) ?>
</td>

<td>
<strong>
<?= paymentMoney($payment['amount']) ?>
</strong>
</td>

<td>
<a
class="receipt-link"
href="receipt.php?id=<?= (int) $payment['id'] ?>"
>
View Receipt
</a>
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
