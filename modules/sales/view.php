
<?php

require_once __DIR__ . '/common.php';

sf_require_permission($pdo, 'sales.view');

/*
|--------------------------------------------------------------------------
| Permissions
|--------------------------------------------------------------------------
*/

$canManageSales = sf_can($pdo, 'sales.manage');
$canViewSales = sf_can($pdo, 'sales.view');

/*
|--------------------------------------------------------------------------
| Sales Order ID
|--------------------------------------------------------------------------
*/

$rawId = $_GET['id'] ?? null;

$id = is_scalar($rawId)
? filter_var($rawId, FILTER_VALIDATE_INT)
: false;

if ($id === false || $id === null || $id < 1) {
salesFlash('error', 'Invalid sales order ID.');
salesRedirect('index.php');
}

/*
|--------------------------------------------------------------------------
| Load Sales Order
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
so.*,
c.customer_code,
c.full_name AS customer_name,
c.phone AS customer_phone,
c.email AS customer_email,
c.address AS customer_address,
w.warehouse_name,
w.location AS warehouse_location,
u.full_name AS created_by_name
FROM sales_orders so
INNER JOIN customers c ON c.id = so.customer_id
INNER JOIN warehouses w ON w.id = so.warehouse_id
LEFT JOIN users u ON u.id = so.created_by
WHERE so.id = ?
LIMIT 1
");

$stmt->execute([$id]);
$sale = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sale) {
http_response_code(404);
exit('Sales order not found.');
}

/*
|--------------------------------------------------------------------------
| Load Sales Items
|--------------------------------------------------------------------------
*/

$itemStmt = $pdo->prepare("
SELECT
si.*,
p.sku,
p.product_name,
p.unit
FROM sales_items si
INNER JOIN products p ON p.id = si.product_id
WHERE si.sales_id = ?
ORDER BY si.id ASC
");

$itemStmt->execute([$id]);
$items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Calculations
|--------------------------------------------------------------------------
*/

$total = (float) $sale['total_amount'];
$paid = (float) $sale['amount_paid'];
$remaining = max(0, $total - $paid);

$paymentStatus = ucfirst(
str_replace('_', ' ', $sale['payment_status'])
);

$salesStatus = ucfirst(
str_replace('_', ' ', $sale['sales_status'])
);

/*
|--------------------------------------------------------------------------
| Status Badge
|--------------------------------------------------------------------------
*/

function salesStatusClass(string $status): string
{
return match ($status) {
'confirmed', 'paid' => 'success',
'draft', 'partial' => 'warning',
'cancelled', 'unpaid' => 'danger',
default => 'neutral'
};
}

$flash = getSalesFlash();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>
Sales Order <?= se($sale['sales_number']) ?> | SolarFlow
</title>

<style>

* {
box-sizing: border-box;
}

body {
margin: 0;
padding: 30px;
background: #f4f7fb;
color: #1e293b;
font-family: Arial, sans-serif;
}

.container {
max-width: 1150px;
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
color: #64748b;
font-size: 14px;
}

.actions {
display: flex;
align-items: center;
gap: 10px;
flex-wrap: wrap;
}

.actions form {
margin: 0;
}

.btn {
display: inline-block;
padding: 11px 17px;
border-radius: 7px;
text-decoration: none;
border: none;
cursor: pointer;
font-size: 14px;
font-weight: 600;
}

.btn-primary {
background: #2563eb;
color: white;
}

.btn-success {
background: #16a34a;
color: white;
}

.btn-danger {
background: #dc2626;
color: white;
}

.btn-secondary {
background: #e2e8f0;
color: #334155;
}

.card {
background: white;
border: 1px solid #e2e8f0;
border-radius: 11px;
padding: 23px;
margin-bottom: 20px;
box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
}

.card h2 {
font-size: 17px;
margin: 0 0 20px;
}

.summary-grid {
display: grid;
grid-template-columns: repeat(4, 1fr);
gap: 15px;
margin-bottom: 20px;
}

.summary-item {
padding: 17px;
background: white;
border: 1px solid #e2e8f0;
border-radius: 8px;
}

.summary-item span {
display: block;
color: #64748b;
font-size: 12px;
margin-bottom: 9px;
}

.summary-item strong {
font-size: 19px;
}

.details-grid {
display: grid;
grid-template-columns: 1fr 1fr;
gap: 25px;
}

.detail-row {
display: flex;
justify-content: space-between;
gap: 15px;
padding: 10px 0;
border-bottom: 1px solid #f1f5f9;
font-size: 14px;
}

.detail-row span:first-child {
color: #64748b;
}

.detail-row strong {
text-align: right;
overflow-wrap: anywhere;
}

.badge {
display: inline-block;
padding: 6px 11px;
border-radius: 20px;
font-size: 12px;
font-weight: 700;
}

.success {
background: #dcfce7;
color: #166534;
}

.warning {
background: #fef3c7;
color: #92400e;
}

.danger {
background: #fee2e2;
color: #991b1b;
}

.neutral {
background: #e2e8f0;
color: #475569;
}

.table-wrapper {
overflow-x: auto;
}

table {
width: 100%;
border-collapse: collapse;
min-width: 650px;
}

th,
td {
padding: 14px 12px;
text-align: left;
border-bottom: 1px solid #e2e8f0;
font-size: 13px;
}

th {
background: #f8fafc;
color: #64748b;
font-size: 12px;
text-transform: uppercase;
}

.text-right {
text-align: right;
}

.totals {
max-width: 380px;
margin-left: auto;
margin-top: 20px;
}

.total-row {
display: flex;
justify-content: space-between;
padding: 10px 0;
font-size: 14px;
}

.grand-total {
border-top: 2px solid #e2e8f0;
margin-top: 8px;
padding-top: 15px;
font-size: 19px;
font-weight: 700;
}

.notes {
color: #475569;
line-height: 1.6;
white-space: pre-wrap;
}

.notice {
padding: 14px 16px;
border-radius: 8px;
background: #eff6ff;
border: 1px solid #bfdbfe;
color: #1e40af;
font-size: 13px;
margin-bottom: 20px;
}

.flash {
padding: 14px 16px;
border-radius: 8px;
margin-bottom: 20px;
font-size: 14px;
}

.flash-success {
background: #dcfce7;
color: #166534;
border: 1px solid #bbf7d0;
}

.flash-error {
background: #fee2e2;
color: #991b1b;
border: 1px solid #fecaca;
}

@media (max-width: 750px) {
body {
padding: 15px;
}

.summary-grid {
grid-template-columns: repeat(2, 1fr);
}

.details-grid {
grid-template-columns: 1fr;
}
}

@media (max-width: 450px) {
.summary-grid {
grid-template-columns: 1fr;
}
}

@media print {
body {
background: white;
padding: 0;
}

.actions,
.flash {
display: none !important;
}

.card {
box-shadow: none;
break-inside: avoid;
}
}

</style>

</head>

<body>

<div class="container">

<div class="topbar">

<div>
<h1>Sales Order Details</h1>
<div class="subtitle">
<?= se($sale['sales_number']) ?>
</div>
</div>

<div class="actions">

<a href="index.php" class="btn btn-secondary">
← Back to Sales
</a>

<?php if (
$sale['sales_status'] === 'draft' &&
$canManageSales
): ?>

<form
method="POST"
action="confirm.php"
onsubmit="return confirm('Confirm this sale? Stock will be deducted.');"
>

<input
type="hidden"
name="sales_id"
value="<?= (int) $sale['id'] ?>"
>

<input
type="hidden"
name="csrf_token"
value="<?= se(salesCsrfToken()) ?>"
>

<button type="submit" class="btn btn-success">
Confirm Sale
</button>

</form>

<form
method="POST"
action="cancel.php"
onsubmit="return confirm('Are you sure you want to cancel this draft?');"
>

<input
type="hidden"
name="sales_id"
value="<?= (int) $sale['id'] ?>"
>

<input
type="hidden"
name="csrf_token"
value="<?= se(salesCsrfToken()) ?>"
>

<button type="submit" class="btn btn-danger">
Cancel Draft
</button>

</form>

<?php endif; ?>

<a
href="print.php?id=<?= (int) $sale['id'] ?>"
target="_blank"
rel="noopener"
class="btn btn-primary"
>
Print Sales Order
</a>

</div>

</div>

<?php if ($flash): ?>

<?php
$flashMessage = is_array($flash)
? ($flash['message'] ?? '')
: $flash;

$flashType = is_array($flash)
? ($flash['type'] ?? 'success')
: 'success';
?>

<div class="flash <?= $flashType === 'error' ? 'flash-error' : 'flash-success' ?>">
<?= se($flashMessage) ?>
</div>

<?php endif; ?>

<?php if ($sale['sales_status'] === 'draft'): ?>

<div class="notice">
This sales order is currently a Draft.
Inventory has not been deducted.
</div>

<?php elseif ($sale['sales_status'] === 'confirmed'): ?>

<div class="notice">
This sales order has been confirmed.
</div>

<?php elseif ($sale['sales_status'] === 'cancelled'): ?>

<div class="notice">
This sales order has been cancelled.
</div>

<?php endif; ?>

<div class="summary-grid">

<div class="summary-item">
<span>Sales Total</span>
<strong>$<?= number_format($total, 2) ?></strong>
</div>

<div class="summary-item">
<span>Amount Paid</span>
<strong>$<?= number_format($paid, 2) ?></strong>
</div>

<div class="summary-item">
<span>Outstanding</span>
<strong>$<?= number_format($remaining, 2) ?></strong>
</div>

<div class="summary-item">
<span>Sales Status</span>
<strong>
<span class="badge <?= salesStatusClass($sale['sales_status']) ?>">
<?= se($salesStatus) ?>
</span>
</strong>
</div>

</div>

<div class="card">

<div class="details-grid">

<div>

<h2>Customer Information</h2>

<div class="detail-row">
<span>Customer</span>
<strong><?= se($sale['customer_name']) ?></strong>
</div>

<div class="detail-row">
<span>Customer Code</span>
<strong><?= se($sale['customer_code']) ?></strong>
</div>

<div class="detail-row">
<span>Phone</span>
<strong><?= se($sale['customer_phone']) ?></strong>
</div>

<div class="detail-row">
<span>Email</span>
<strong><?= se($sale['customer_email'] ?: '—') ?></strong>
</div>

<div class="detail-row">
<span>Address</span>
<strong><?= se($sale['customer_address'] ?: '—') ?></strong>
</div>

</div>

<div>

<h2>Sales Information</h2>

<div class="detail-row">
<span>Sales Number</span>
<strong><?= se($sale['sales_number']) ?></strong>
</div>

<div class="detail-row">
<span>Invoice Number</span>
<strong><?= se($sale['invoice_number'] ?: 'Not assigned') ?></strong>
</div>

<div class="detail-row">
<span>Sales Date</span>
<strong><?= se($sale['sales_date']) ?></strong>
</div>

<div class="detail-row">
<span>Warehouse</span>
<strong><?= se($sale['warehouse_name']) ?></strong>
</div>

<div class="detail-row">
<span>Created By</span>
<strong><?= se($sale['created_by_name'] ?: 'System') ?></strong>
</div>

<div class="detail-row">
<span>Created At</span>
<strong><?= se($sale['created_at']) ?></strong>
</div>

</div>

</div>

</div>

<div class="card">

<h2>Products & Items</h2>

<div class="table-wrapper">

<table>

<thead>
<tr>
<th>#</th>
<th>Product</th>
<th>SKU</th>
<th>Quantity</th>
<th>Unit Price</th>
<th class="text-right">Line Total</th>
</tr>
</thead>

<tbody>

<?php if (empty($items)): ?>

<tr>
<td colspan="6">
No products found in this sales order.
</td>
</tr>

<?php else: ?>

<?php foreach ($items as $index => $item): ?>

<tr>
<td><?= $index + 1 ?></td>

<td>
<strong><?= se($item['product_name']) ?></strong>
</td>

<td><?= se($item['sku']) ?></td>

<td>
<?= number_format((float) $item['quantity'], 2) ?>
<?= se($item['unit']) ?>
</td>

<td>
$<?= number_format((float) $item['unit_price'], 2) ?>
</td>

<td class="text-right">
<strong>
$<?= number_format((float) $item['line_total'], 2) ?>
</strong>
</td>
</tr>

<?php endforeach; ?>

<?php endif; ?>

</tbody>

</table>

</div>

<div class="totals">

<div class="total-row">
<span>Subtotal</span>
<strong>$<?= number_format((float) $sale['subtotal'], 2) ?></strong>
</div>

<div class="total-row">
<span>Discount</span>
<strong>$<?= number_format((float) $sale['discount'], 2) ?></strong>
</div>

<div class="total-row">
<span>Tax</span>
<strong>$<?= number_format((float) $sale['tax_amount'], 2) ?></strong>
</div>

<div class="total-row grand-total">
<span>Grand Total</span>
<strong>$<?= number_format($total, 2) ?></strong>
</div>

</div>

</div>

<div class="card">

<h2>Payment Summary</h2>

<div class="detail-row">
<span>Payment Status</span>
<strong>
<span class="badge <?= salesStatusClass($sale['payment_status']) ?>">
<?= se($paymentStatus) ?>
</span>
</strong>
</div>

<div class="detail-row">
<span>Total Amount</span>
<strong>$<?= number_format($total, 2) ?></strong>
</div>

<div class="detail-row">
<span>Amount Paid</span>
<strong>$<?= number_format($paid, 2) ?></strong>
</div>

<div class="detail-row">
<span>Remaining Balance</span>
<strong>$<?= number_format($remaining, 2) ?></strong>
</div>

<?php if (
$canManageSales &&
$sale['sales_status'] === 'confirmed' &&
$remaining > 0
): ?>

<div style="margin-top:20px;">
<a
href="payments/create.php?sales_id=<?= (int) $sale['id'] ?>"
class="btn btn-success"
>
Record Payment
</a>
</div>

<?php endif; ?>

<?php if ($canViewSales): ?>

<div style="margin-top:15px;">
<a
href="payments/index.php?sales_id=<?= (int) $sale['id'] ?>"
class="btn btn-secondary"
>
View Payment History
</a>
</div>

<?php endif; ?>

</div>

<?php if (!empty($sale['notes'])): ?>

<div class="card">
<h2>Additional Notes</h2>
<div class="notes"><?= se($sale['notes']) ?></div>
</div>

<?php endif; ?>

</div>

</body>
</html>
