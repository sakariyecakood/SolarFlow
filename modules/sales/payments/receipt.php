
<?php

require_once __DIR__ . '/../common.php';

/*
|--------------------------------------------------------------------------
| Permission
|--------------------------------------------------------------------------
*/

sf_require_permission($pdo, 'sales.view');

/*
|--------------------------------------------------------------------------
| Payment ID Validation
|--------------------------------------------------------------------------
*/

$rawPaymentId = $_GET['id'] ?? null;

$paymentId = is_scalar($rawPaymentId)
? filter_var($rawPaymentId, FILTER_VALIDATE_INT)
: false;

if ($paymentId === false || $paymentId === null || $paymentId < 1) {
salesFlash('error', 'Invalid payment receipt.');
salesRedirect('../index.php');
}

/*
|--------------------------------------------------------------------------
| Load Payment Receipt
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
sp.*,
so.sales_number,
so.invoice_number,
so.total_amount,
so.sales_status,
c.full_name AS customer_name,
c.customer_code,
c.phone AS customer_phone,
c.email AS customer_email,

(
SELECT COALESCE(SUM(sp2.amount), 0)
FROM sales_payments sp2
WHERE sp2.sales_id = sp.sales_id
AND (
sp2.payment_date < sp.payment_date
OR (
sp2.payment_date = sp.payment_date
AND sp2.id <= sp.id
)
)
) AS paid_after_payment

FROM sales_payments sp

INNER JOIN sales_orders so
ON so.id = sp.sales_id

INNER JOIN customers c
ON c.id = so.customer_id

WHERE sp.id = ?

LIMIT 1
");

$stmt->execute([$paymentId]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
salesFlash('error', 'Payment receipt was not found.');
salesRedirect('../index.php');
}

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function receiptEscape($value): string
{
return htmlspecialchars(
(string) ($value ?? ''),
ENT_QUOTES,
'UTF-8'
);
}

function receiptMoney($amount): string
{
return '$' . number_format((float) $amount, 2);
}

/*
|--------------------------------------------------------------------------
| Calculations
|--------------------------------------------------------------------------
*/

$paymentAmount = (float) $payment['amount'];
$salesTotal = (float) $payment['total_amount'];
$paidAfterPayment = (float) $payment['paid_after_payment'];

$remainingBalance = max(
0,
$salesTotal - $paidAfterPayment
);

$method = ucwords(
str_replace(
'_',
' ',
(string) $payment['payment_method']
)
);

$flash = getSalesFlash();

$flashMessage = is_array($flash)
? ($flash['message'] ?? '')
: ($flash ?? '');

$flashType = is_array($flash)
? ($flash['type'] ?? 'success')
: 'success';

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
background: #f1f5f9;
color: #172033;
font-family: Arial, sans-serif;
}

.container {
max-width: 760px;
margin: auto;
}

.actions {
display: flex;
justify-content: space-between;
gap: 12px;
flex-wrap: wrap;
margin-bottom: 20px;
}

.button {
display: inline-block;
padding: 11px 17px;
border-radius: 7px;
text-decoration: none;
font-weight: bold;
background: #334155;
color: white;
border: 0;
cursor: pointer;
font-size: 14px;
}

.button.primary {
background: #15803d;
}

.receipt {
background: white;
border: 1px solid #e2e8f0;
border-radius: 10px;
padding: 38px;
}

.brand {
font-size: 27px;
font-weight: bold;
color: #15803d;
}

.subtitle {
color: #64748b;
margin-top: 6px;
}

.receipt-heading {
text-align: center;
padding: 25px 0;
margin: 25px 0;
border-top: 1px solid #e2e8f0;
border-bottom: 1px solid #e2e8f0;
}

.receipt-heading h1 {
margin: 0 0 8px;
font-size: 24px;
}

.receipt-heading p {
margin: 0;
color: #64748b;
}

.details {
display: grid;
grid-template-columns: 1fr 1fr;
gap: 22px;
}

.section {
margin-bottom: 25px;
}

.section h2 {
font-size: 15px;
margin: 0 0 13px;
color: #475569;
}

.item {
margin-bottom: 12px;
}

.item span {
display: block;
color: #64748b;
font-size: 12px;
margin-bottom: 4px;
}

.item strong {
font-size: 14px;
overflow-wrap: anywhere;
}

.amount-box {
margin-top: 10px;
padding: 25px;
text-align: center;
background: #f0fdf4;
border: 1px solid #bbf7d0;
border-radius: 9px;
}

.amount-box span {
display: block;
color: #166534;
font-size: 13px;
margin-bottom: 9px;
}

.amount-box strong {
color: #166534;
font-size: 34px;
}

.balance {
display: flex;
justify-content: space-between;
gap: 15px;
padding: 16px 0;
margin-top: 10px;
border-top: 1px solid #e2e8f0;
font-weight: bold;
}

.footer {
text-align: center;
color: #64748b;
font-size: 12px;
margin-top: 35px;
padding-top: 20px;
border-top: 1px solid #e2e8f0;
}

.alert {
padding: 12px;
border-radius: 7px;
margin-bottom: 15px;
}

.alert.success {
background: #dcfce7;
color: #166534;
}

.alert.error {
background: #fee2e2;
color: #991b1b;
}

@media (max-width: 600px) {

body {
padding: 12px;
}

.receipt {
padding: 22px;
}

.details {
grid-template-columns: 1fr;
gap: 0;
}

}

@media print {

body {
padding: 0;
background: white;
}

.actions,
.alert {
display: none !important;
}

.receipt {
border: none;
padding: 15px;
}

}

</style>

</head>

<body>

<div class="container">

<div class="actions">

<a
class="button"
href="index.php?sales_id=<?= (int) $payment['sales_id'] ?>"
>
&larr; Payment History
</a>

<button
class="button primary"
onclick="window.print()"
type="button"
>
Print Receipt
</button>

</div>

<?php if ($flashMessage !== ''): ?>

<div class="alert <?= $flashType === 'error' ? 'error' : 'success' ?>">
<?= receiptEscape($flashMessage) ?>
</div>

<?php endif; ?>

<div class="receipt">

<div class="brand">
SolarFlow
</div>

<div class="subtitle">
Solar & Energy Management System
</div>

<div class="receipt-heading">

<h1>PAYMENT RECEIPT</h1>

<p>
<?= receiptEscape($payment['payment_number']) ?>
</p>

</div>

<div class="details">

<div class="section">

<h2>Customer Information</h2>

<div class="item">
<span>Customer Name</span>
<strong>
<?= receiptEscape($payment['customer_name']) ?>
</strong>
</div>

<div class="item">
<span>Customer Code</span>
<strong>
<?= receiptEscape($payment['customer_code']) ?>
</strong>
</div>

<div class="item">
<span>Phone</span>
<strong>
<?= receiptEscape($payment['customer_phone'] ?: '—') ?>
</strong>
</div>

<div class="item">
<span>Email</span>
<strong>
<?= receiptEscape($payment['customer_email'] ?: '—') ?>
</strong>
</div>

</div>

<div class="section">

<h2>Payment Information</h2>

<div class="item">
<span>Payment Date</span>
<strong>
<?= receiptEscape($payment['payment_date']) ?>
</strong>
</div>

<div class="item">
<span>Payment Method</span>
<strong>
<?= receiptEscape($method) ?>
</strong>
</div>

<div class="item">
<span>Payment Reference</span>
<strong>
<?= receiptEscape($payment['payment_reference'] ?: '—') ?>
</strong>
</div>

<div class="item">
<span>Sales Number</span>
<strong>
<?= receiptEscape($payment['sales_number']) ?>
</strong>
</div>

<div class="item">
<span>Invoice Number</span>
<strong>
<?= receiptEscape($payment['invoice_number'] ?: '—') ?>
</strong>
</div>

</div>

</div>

<div class="amount-box">

<span>AMOUNT RECEIVED</span>

<strong>
<?= receiptMoney($paymentAmount) ?>
</strong>

</div>

<div class="balance">
<span>Sales Order Total</span>
<span><?= receiptMoney($salesTotal) ?></span>
</div>

<div class="balance">
<span>Total Paid After This Payment</span>
<span><?= receiptMoney($paidAfterPayment) ?></span>
</div>

<div class="balance">
<span>Remaining Balance After This Payment</span>
<span><?= receiptMoney($remainingBalance) ?></span>
</div>

<?php if (!empty($payment['notes'])): ?>

<div class="section" style="margin-top: 25px;">

<h2>Payment Notes</h2>

<p>
<?= nl2br(receiptEscape($payment['notes'])) ?>
</p>

</div>

<?php endif; ?>

<div class="footer">
Thank you for your payment.
<br>
Generated by SolarFlow.
</div>

</div>

</div>

</body>
</html>
