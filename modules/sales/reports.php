
<?php

require_once __DIR__ . '/../sales/common.php';

/*
|--------------------------------------------------------------------------
| Date Filter
|--------------------------------------------------------------------------
*/

$today = date('Y-m-d');
$monthStart = date('Y-m-01');

$startDate = $_GET['start_date'] ?? $monthStart;
$endDate = $_GET['end_date'] ?? $today;

function reportValidDate($date): bool
{
if (!is_string($date)) {
return false;
}

$parsed = DateTime::createFromFormat('!Y-m-d', $date);

return $parsed && $parsed->format('Y-m-d') === $date;
}

if (!reportValidDate($startDate)) {
$startDate = $monthStart;
}

if (!reportValidDate($endDate)) {
$endDate = $today;
}

if ($startDate > $endDate) {
[$startDate, $endDate] = [$endDate, $startDate];
}

function reportMoney($amount): string
{
return '$' . number_format((float) $amount, 2);
}

function reportEscape($value): string
{
return htmlspecialchars(
(string) ($value ?? ''),
ENT_QUOTES,
'UTF-8'
);
}

/*
|--------------------------------------------------------------------------
| Sales Summary
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
    COUNT(*) AS total_orders,
    COALESCE(SUM(so.subtotal - so.discount), 0) AS total_revenue,
    COALESCE(SUM(COALESCE(pay.paid, 0)), 0) AS total_paid,
    COALESCE(SUM(GREATEST(so.total_amount - COALESCE(pay.paid, 0), 0)), 0) AS outstanding,
    SUM(CASE WHEN COALESCE(pay.paid, 0) >= so.total_amount THEN 1 ELSE 0 END) AS paid_orders,
    SUM(CASE WHEN COALESCE(pay.paid, 0) > 0 AND COALESCE(pay.paid, 0) < so.total_amount THEN 1 ELSE 0 END) AS partial_orders,
    SUM(CASE WHEN COALESCE(pay.paid, 0) <= 0 THEN 1 ELSE 0 END) AS unpaid_orders
FROM sales_orders so
LEFT JOIN (
    SELECT sales_id, SUM(amount) AS paid
    FROM sales_payments
    WHERE payment_date <= ?
    GROUP BY sales_id
) pay ON pay.sales_id = so.id
WHERE so.sales_status = 'confirmed'
  AND so.sales_date BETWEEN ? AND ?
");

$stmt->execute([$endDate, $startDate, $endDate]);
$summary = $stmt->fetch();

/*
|--------------------------------------------------------------------------
| Sales Status Summary
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
sales_status,
COUNT(*) AS order_count
FROM sales_orders
WHERE sales_date BETWEEN ? AND ?
GROUP BY sales_status
");

$stmt->execute([$startDate, $endDate]);
$statusRows = $stmt->fetchAll();

$statusCounts = [
'draft' => 0,
'confirmed' => 0,
'cancelled' => 0
];

foreach ($statusRows as $row) {
$statusCounts[$row['sales_status']] = (int) $row['order_count'];
}

/*
|--------------------------------------------------------------------------
| Payments Collected
|--------------------------------------------------------------------------
| Payment date is used for this figure.
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
COUNT(*) AS payment_count,
COALESCE(SUM(sp.amount), 0) AS collected
FROM sales_payments sp
INNER JOIN sales_orders so ON so.id = sp.sales_id
WHERE so.sales_status = 'confirmed'
AND sp.payment_date BETWEEN ? AND ?
");

$stmt->execute([$startDate, $endDate]);
$paymentSummary = $stmt->fetch();

/*
|--------------------------------------------------------------------------
| Top Selling Products
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
p.id,
p.product_name,
p.sku,
p.unit,
SUM(si.quantity) AS quantity_sold,
SUM(si.line_total) AS sales_value
FROM sales_items si
INNER JOIN sales_orders so ON so.id = si.sales_id
INNER JOIN products p ON p.id = si.product_id
WHERE so.sales_status = 'confirmed'
AND so.sales_date BETWEEN ? AND ?
GROUP BY p.id, p.product_name, p.sku, p.unit
ORDER BY quantity_sold DESC
LIMIT 10
");

$stmt->execute([$startDate, $endDate]);
$topProducts = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Top Customers
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
    c.id,
    c.full_name,
    c.customer_code,
    c.phone,
    COUNT(so.id) AS order_count,
    SUM(so.total_amount) AS total_sales,
    SUM(COALESCE(pay.paid, 0)) AS total_paid,
    SUM(GREATEST(so.total_amount - COALESCE(pay.paid, 0), 0)) AS outstanding
FROM sales_orders so
INNER JOIN customers c ON c.id = so.customer_id
LEFT JOIN (
    SELECT sales_id, SUM(amount) AS paid
    FROM sales_payments
    WHERE payment_date <= ?
    GROUP BY sales_id
) pay ON pay.sales_id = so.id
WHERE so.sales_status = 'confirmed'
  AND so.sales_date BETWEEN ? AND ?
GROUP BY c.id, c.full_name, c.customer_code, c.phone
ORDER BY total_sales DESC
LIMIT 10
");

$stmt->execute([$endDate, $startDate, $endDate]);
$topCustomers = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Daily Sales
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
    so.sales_date,
    COUNT(*) AS order_count,
    SUM(so.subtotal - so.discount) AS revenue,
    SUM(COALESCE(pay.paid, 0)) AS paid
FROM sales_orders so
LEFT JOIN (
    SELECT sales_id, SUM(amount) AS paid
    FROM sales_payments
    WHERE payment_date <= ?
    GROUP BY sales_id
) pay ON pay.sales_id = so.id
WHERE so.sales_status = 'confirmed'
  AND so.sales_date BETWEEN ? AND ?
GROUP BY so.sales_date
ORDER BY so.sales_date DESC
");

$stmt->execute([$endDate, $startDate, $endDate]);
$dailySales = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Maximum Daily Revenue For Bar Display
|--------------------------------------------------------------------------
*/

$maxDailyRevenue = 0;

foreach ($dailySales as $day) {
$maxDailyRevenue = max(
$maxDailyRevenue,
(float) $day['revenue']
);
}

$flash = getSalesFlash();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Sales Reports | SolarFlow</title>

<style>

* {
box-sizing: border-box;
}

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
}

.button {
display: inline-block;
padding: 11px 17px;
border-radius: 7px;
background: #334155;
color: white;
text-decoration: none;
border: 0;
cursor: pointer;
font-weight: bold;
}

.button.primary {
background: #15803d;
}

.filter-panel,
.panel {
background: white;
border: 1px solid #e2e8f0;
border-radius: 10px;
padding: 22px;
margin-bottom: 22px;
}

.filter-form {
display: flex;
align-items: end;
gap: 15px;
flex-wrap: wrap;
}

.field {
min-width: 190px;
}

label {
display: block;
font-size: 13px;
font-weight: bold;
margin-bottom: 8px;
}

input {
width: 100%;
padding: 11px;
border: 1px solid #cbd5e1;
border-radius: 7px;
font-size: 14px;
}

.cards {
display: grid;
grid-template-columns: repeat(4, 1fr);
gap: 17px;
margin-bottom: 22px;
}

.card {
background: white;
border: 1px solid #e2e8f0;
border-radius: 10px;
padding: 21px;
}

.card span {
display: block;
color: #64748b;
font-size: 13px;
margin-bottom: 12px;
}

.card strong {
display: block;
font-size: 25px;
overflow-wrap: anywhere;
}

.card small {
display: block;
color: #64748b;
margin-top: 8px;
font-size: 12px;
}

.green {
color: #15803d;
}

.orange {
color: #c2410c;
}

.red {
color: #b91c1c;
}

.section-grid {
display: grid;
grid-template-columns: 1fr 1fr;
gap: 20px;
}

.panel h2 {
margin: 0 0 20px;
font-size: 18px;
}

.table-wrap {
overflow-x: auto;
}

table {
width: 100%;
border-collapse: collapse;
min-width: 600px;
}

th, td {
padding: 13px 11px;
border-bottom: 1px solid #e2e8f0;
text-align: left;
font-size: 13px;
}

th {
background: #f8fafc;
color: #475569;
}

.status-row {
display: flex;
justify-content: space-between;
padding: 14px 0;
border-bottom: 1px solid #e2e8f0;
font-size: 14px;
}

.status-row:last-child {
border-bottom: 0;
}

.bar-item {
margin-bottom: 19px;
}

.bar-heading {
display: flex;
justify-content: space-between;
gap: 12px;
margin-bottom: 8px;
font-size: 13px;
}

.bar-track {
height: 10px;
background: #e2e8f0;
border-radius: 20px;
overflow: hidden;
}

.bar-fill {
height: 100%;
background: #16a34a;
border-radius: 20px;
}

.empty {
text-align: center;
color: #64748b;
padding: 28px;
}

.alert {
padding: 13px 16px;
margin-bottom: 20px;
border-radius: 7px;
background: #dcfce7;
color: #166534;
}

.footer-note {
color: #64748b;
font-size: 12px;
line-height: 1.7;
margin-top: 15px;
}

@media (max-width: 1000px) {
.cards {
grid-template-columns: repeat(2, 1fr);
}
}

@media (max-width: 700px) {
body {
padding: 14px;
}

.cards,
.section-grid {
grid-template-columns: 1fr;
}

.filter-form,
.field {
width: 100%;
}
}

@media print {
body {
padding: 0;
background: white;
}

.filter-panel,
.header .button,
.no-print {
display: none !important;
}

.card,
.panel {
break-inside: avoid;
}
}

</style>

</head>

<body>

<div class="container">

<div class="header">

<div>
<h1>Sales Reports & Analytics</h1>

<div class="muted">
Monitor sales performance, collections and customer balances.
</div>
</div>

<div>
<a class="button"
href="../sales/index.php">
← Back to Sales
</a>

<button class="button primary no-print"
onclick="window.print()">
Print Report
</button>
</div>

</div>

<?php if ($flash): ?>

<div class="alert">
<?= reportEscape($flash['message'] ?? '') ?>
</div>

<?php endif; ?>

<!-- Date Filter -->

<div class="filter-panel">

<form method="GET" class="filter-form">

<div class="field">
<label for="start_date">Start Date</label>

<input
type="date"
id="start_date"
name="start_date"
value="<?= reportEscape($startDate) ?>"
required
>
</div>

<div class="field">
<label for="end_date">End Date</label>

<input
type="date"
id="end_date"
name="end_date"
value="<?= reportEscape($endDate) ?>"
required
>
</div>

<button type="submit" class="button primary">
Apply Filter
</button>

<a class="button"
href="?start_date=<?= reportEscape($monthStart) ?>&amp;end_date=<?= reportEscape($today) ?>">
This Month
</a>

</form>

</div>

<!-- Main Statistics -->

<div class="cards">

<div class="card">
<span>Confirmed Sales Revenue</span>

<strong class="green">
<?= reportMoney($summary['total_revenue']) ?>
</strong>

<small>
<?= (int) $summary['total_orders'] ?> confirmed orders
</small>
</div>

<div class="card">
<span>Payments Collected</span>

<strong class="green">
<?= reportMoney($paymentSummary['collected']) ?>
</strong>

<small>
<?= (int) $paymentSummary['payment_count'] ?>
payment transactions
</small>
</div>

<div class="card">
<span>Outstanding Customer Balances</span>

<strong class="orange">
<?= reportMoney($summary['outstanding']) ?>
</strong>

<small>
Balance on confirmed orders in this sales-date period
</small>
</div>

<div class="card">
<span>Total Confirmed Orders</span>

<strong>
<?= (int) $summary['total_orders'] ?>
</strong>

<small>
Selected sales-date period
</small>
</div>

</div>

<!-- Payment Status -->

<div class="section-grid">

<div class="panel">

<h2>Payment Status Overview</h2>

<div class="status-row">
<span>Paid Orders</span>
<strong class="green">
<?= (int) $summary['paid_orders'] ?>
</strong>
</div>

<div class="status-row">
<span>Partially Paid Orders</span>
<strong class="orange">
<?= (int) $summary['partial_orders'] ?>
</strong>
</div>

<div class="status-row">
<span>Unpaid Orders</span>
<strong class="red">
<?= (int) $summary['unpaid_orders'] ?>
</strong>
</div>

<div class="status-row">
<span>Amount Received Against These Sales</span>
<strong class="green">
<?= reportMoney($summary['total_paid']) ?>
</strong>
</div>

</div>

<div class="panel">

<h2>Sales Order Status</h2>

<div class="status-row">
<span>Confirmed</span>
<strong class="green">
<?= $statusCounts['confirmed'] ?>
</strong>
</div>

<div class="status-row">
<span>Draft</span>
<strong>
<?= $statusCounts['draft'] ?>
</strong>
</div>

<div class="status-row">
<span>Cancelled</span>
<strong class="red">
<?= $statusCounts['cancelled'] ?>
</strong>
</div>

</div>

</div>

<!-- Top Products -->

<div class="section-grid">

<div class="panel">

<h2>Top Selling Products</h2>

<div class="table-wrap">

<table>

<thead>
<tr>
<th>Product</th>
<th>SKU</th>
<th>Quantity Sold</th>
<th>Sales Value</th>
</tr>
</thead>

<tbody>

<?php if (!$topProducts): ?>

<tr>
<td colspan="4" class="empty">
No product sales found for this period.
</td>
</tr>

<?php else: ?>

<?php foreach ($topProducts as $product): ?>

<tr>
<td>
<strong>
<?= reportEscape($product['product_name']) ?>
</strong>
</td>

<td>
<?= reportEscape($product['sku']) ?>
</td>

<td>
<?= number_format(
(float) $product['quantity_sold'],
2
) ?>
<?= reportEscape($product['unit']) ?>
</td>

<td>
<strong>
<?= reportMoney($product['sales_value']) ?>
</strong>
</td>
</tr>

<?php endforeach; ?>

<?php endif; ?>

</tbody>

</table>

</div>

</div>

<!-- Top Customers -->

<div class="panel">

<h2>Top Customers</h2>

<div class="table-wrap">

<table>

<thead>
<tr>
<th>Customer</th>
<th>Orders</th>
<th>Total Sales</th>
<th>Outstanding</th>
</tr>
</thead>

<tbody>

<?php if (!$topCustomers): ?>

<tr>
<td colspan="4" class="empty">
No customer sales found for this period.
</td>
</tr>

<?php else: ?>

<?php foreach ($topCustomers as $customer): ?>

<tr>
<td>
<strong>
<?= reportEscape($customer['full_name']) ?>
</strong>

<br>

<span class="muted">
<?= reportEscape($customer['customer_code']) ?>
</span>
</td>

<td>
<?= (int) $customer['order_count'] ?>
</td>

<td>
<?= reportMoney($customer['total_sales']) ?>
</td>

<td class="orange">
<?= reportMoney($customer['outstanding']) ?>
</td>
</tr>

<?php endforeach; ?>

<?php endif; ?>

</tbody>

</table>

</div>

</div>

</div>

<!-- Daily Sales -->

<div class="panel">

<h2>Daily Sales Performance</h2>

<?php if (!$dailySales): ?>

<div class="empty">
No confirmed sales recorded for the selected period.
</div>

<?php else: ?>

<?php foreach ($dailySales as $day): ?>

<?php

$percentage = $maxDailyRevenue > 0
? ((float) $day['revenue'] / $maxDailyRevenue) * 100
: 0;

?>

<div class="bar-item">

<div class="bar-heading">

<strong>
<?= reportEscape($day['sales_date']) ?>
</strong>

<span>
<?= reportMoney($day['revenue']) ?>
· <?= (int) $day['order_count'] ?> orders
</span>

</div>

<div class="bar-track">

<div
class="bar-fill"
style="width: <?= min(100, $percentage) ?>%;"
></div>

</div>

</div>

<?php endforeach; ?>

<?php endif; ?>

</div>

<!-- Daily Sales Table -->

<div class="panel">

<h2>Daily Sales Details</h2>

<div class="table-wrap">

<table>

<thead>
<tr>
<th>Sales Date</th>
<th>Orders</th>
<th>Revenue</th>
<th>Amount Paid</th>
</tr>
</thead>

<tbody>

<?php if (!$dailySales): ?>

<tr>
<td colspan="4" class="empty">
No daily sales data available.
</td>
</tr>

<?php else: ?>

<?php foreach ($dailySales as $day): ?>

<tr>
<td>
<?= reportEscape($day['sales_date']) ?>
</td>

<td>
<?= (int) $day['order_count'] ?>
</td>

<td>
<strong>
<?= reportMoney($day['revenue']) ?>
</strong>
</td>

<td>
<?= reportMoney($day['paid']) ?>
</td>
</tr>

<?php endforeach; ?>

<?php endif; ?>

</tbody>

</table>

</div>

<div class="footer-note">
Revenue is calculated from confirmed sales orders using sales date.
Payments Collected uses payment transaction dates.
Outstanding balances are calculated from confirmed sales orders
within the selected sales-date period.
</div>

</div>

</div>

</body>
</html>
