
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
| Filters
|--------------------------------------------------------------------------
*/

$searchInput = $_GET['search'] ?? '';
$statusInput = $_GET['status'] ?? '';

$search = is_scalar($searchInput)
? trim((string) $searchInput)
: '';

$status = is_scalar($statusInput)
? trim((string) $statusInput)
: '';

$allowedStatuses = [
'draft',
'confirmed',
'cancelled'
];

if (!in_array($status, $allowedStatuses, true)) {
$status = '';
}

/*
|--------------------------------------------------------------------------
| Pagination
|--------------------------------------------------------------------------
*/

$perPage = 10;

$pageInput = $_GET['page'] ?? 1;

$page = is_scalar($pageInput)
? max(1, (int) $pageInput)
: 1;

$where = [];
$params = [];

if ($search !== '') {

$where[] = "(
so.sales_number LIKE :search_number
OR so.invoice_number LIKE :search_invoice
OR c.full_name LIKE :search_customer
OR c.phone LIKE :search_phone
)";

$keyword = '%' . $search . '%';

$params['search_number'] = $keyword;
$params['search_invoice'] = $keyword;
$params['search_customer'] = $keyword;
$params['search_phone'] = $keyword;
}

if ($status !== '') {

$where[] = "so.sales_status = :sales_status";

$params['sales_status'] = $status;
}

$whereSql = $where
? 'WHERE ' . implode(' AND ', $where)
: '';

/*
|--------------------------------------------------------------------------
| Dashboard Statistics
|--------------------------------------------------------------------------
*/

$statsQuery = $pdo->query("
SELECT
COUNT(*) AS total_sales,

COALESCE(SUM(
CASE
WHEN sales_status = 'confirmed' THEN 1
ELSE 0
END
), 0) AS confirmed_sales,

COALESCE(SUM(
CASE
WHEN sales_status = 'draft' THEN 1
ELSE 0
END
), 0) AS draft_sales,

COALESCE(SUM(
CASE
WHEN sales_status = 'cancelled' THEN 1
ELSE 0
END
), 0) AS cancelled_sales,

COALESCE(SUM(
CASE
WHEN sales_status = 'confirmed'
THEN total_amount
ELSE 0
END
), 0) AS confirmed_revenue,

COALESCE(SUM(
CASE
WHEN sales_status = 'confirmed'
THEN amount_paid
ELSE 0
END
), 0) AS total_collected

FROM sales_orders
");

$stats = $statsQuery->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Filtered Sales Count
|--------------------------------------------------------------------------
*/

$countSql = "
SELECT COUNT(*)
FROM sales_orders so

INNER JOIN customers c
ON c.id = so.customer_id

{$whereSql}
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);

$totalRecords = (int) $countStmt->fetchColumn();

$totalPages = max(
1,
(int) ceil($totalRecords / $perPage)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $perPage;

/*
|--------------------------------------------------------------------------
| Sales List
|--------------------------------------------------------------------------
*/

$listSql = "
SELECT
so.id,
so.sales_number,
so.invoice_number,
so.sales_date,
so.subtotal,
so.discount,
so.tax_amount,
so.total_amount,
so.amount_paid,
so.payment_status,
so.sales_status,
so.created_at,

c.full_name AS customer_name,
c.phone AS customer_phone,

w.warehouse_name

FROM sales_orders so

INNER JOIN customers c
ON c.id = so.customer_id

INNER JOIN warehouses w
ON w.id = so.warehouse_id

{$whereSql}

ORDER BY so.id DESC

LIMIT {$perPage}
OFFSET {$offset}
";

$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);

$sales = $listStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function salesMoney($amount): string
{
return '$' . number_format((float) $amount, 2);
}

function salesStatusClass(string $status): string
{
return match ($status) {
'confirmed' => 'success',
'draft' => 'warning',
'cancelled' => 'danger',
default => 'secondary'
};
}

function paymentStatusClass(string $status): string
{
return match ($status) {
'paid' => 'success',
'partial' => 'info',
'unpaid' => 'danger',
default => 'secondary'
};
}

/*
|--------------------------------------------------------------------------
| Flash Message
|--------------------------------------------------------------------------
*/

$flash = getSalesFlash();

$flashMessage = is_array($flash)
? ($flash['message'] ?? '')
: ($flash ?? '');

$flashType = is_array($flash)
? ($flash['type'] ?? 'success')
: 'success';

/*
|--------------------------------------------------------------------------
| Pagination Query String
|--------------------------------------------------------------------------
*/

$queryString = http_build_query([
'search' => $search,
'status' => $status
]);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Sales Management | SolarFlow</title>

<style>

* {
box-sizing: border-box;
margin: 0;
padding: 0;
}

body {
font-family: Arial, Helvetica, sans-serif;
background: #f4f7fb;
color: #1e293b;
padding: 30px;
}

.container {
max-width: 1450px;
margin: auto;
}

.page-header {
display: flex;
justify-content: space-between;
align-items: center;
gap: 20px;
margin-bottom: 28px;
flex-wrap: wrap;
}

.page-header h1 {
font-size: 27px;
margin-bottom: 7px;
}

.page-header p {
color: #64748b;
font-size: 14px;
}

.btn {
display: inline-block;
padding: 12px 18px;
border-radius: 7px;
text-decoration: none;
font-size: 13px;
font-weight: 600;
border: none;
cursor: pointer;
}

.btn-primary {
background: #0f766e;
color: white;
}

.btn-primary:hover {
background: #115e59;
}

.stats-grid {
display: grid;
grid-template-columns: repeat(4, 1fr);
gap: 18px;
margin-bottom: 25px;
}

.stat-card {
background: white;
padding: 22px;
border-radius: 10px;
border: 1px solid #e5eaf1;
}

.stat-card .label {
color: #64748b;
font-size: 13px;
margin-bottom: 12px;
}

.stat-card .value {
font-size: 25px;
font-weight: 700;
color: #172554;
}

.stat-card .description {
font-size: 12px;
color: #94a3b8;
margin-top: 8px;
}

.financial-grid {
display: grid;
grid-template-columns: repeat(2, 1fr);
gap: 18px;
margin-bottom: 25px;
}

.financial-card {
background: white;
border: 1px solid #e5eaf1;
border-radius: 10px;
padding: 22px;
}

.financial-card .label {
color: #64748b;
font-size: 13px;
margin-bottom: 10px;
}

.financial-card .value {
font-size: 26px;
font-weight: 700;
color: #0f766e;
}

.panel {
background: white;
border: 1px solid #e5eaf1;
border-radius: 10px;
overflow: hidden;
}

.panel-header {
padding: 22px;
border-bottom: 1px solid #e5eaf1;
}

.panel-header h2 {
font-size: 18px;
margin-bottom: 6px;
}

.panel-header p {
font-size: 13px;
color: #64748b;
}

.filters {
display: flex;
gap: 10px;
padding: 18px 22px;
flex-wrap: wrap;
}

.filters input,
.filters select {
padding: 11px 13px;
border: 1px solid #dbe2ea;
border-radius: 7px;
font-size: 13px;
outline: none;
}

.filters input {
flex: 1;
min-width: 220px;
}

.filters input:focus,
.filters select:focus {
border-color: #0f766e;
}

.btn-search {
background: #1e293b;
color: white;
}

.btn-reset {
background: #e9eef5;
color: #334155;
}

.table-wrapper {
overflow-x: auto;
}

table {
width: 100%;
border-collapse: collapse;
min-width: 1050px;
}

th {
background: #f8fafc;
color: #64748b;
font-size: 11px;
text-transform: uppercase;
letter-spacing: .4px;
text-align: left;
padding: 15px;
white-space: nowrap;
}

td {
padding: 16px 15px;
border-top: 1px solid #edf1f5;
font-size: 13px;
vertical-align: middle;
}

.sales-number {
font-weight: 700;
color: #0f766e;
}

.muted {
color: #94a3b8;
font-size: 11px;
margin-top: 5px;
}

.badge {
display: inline-block;
padding: 6px 9px;
border-radius: 20px;
font-size: 11px;
font-weight: 700;
text-transform: capitalize;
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

.info {
background: #dbeafe;
color: #1e40af;
}

.secondary {
background: #e2e8f0;
color: #475569;
}

.action-link {
color: #0f766e;
font-weight: 700;
text-decoration: none;
}

.action-link:hover {
text-decoration: underline;
}

.empty-state {
text-align: center;
padding: 55px 20px;
color: #64748b;
}

.empty-state h3 {
color: #334155;
margin-bottom: 8px;
}

.pagination {
display: flex;
justify-content: space-between;
align-items: center;
padding: 18px 22px;
border-top: 1px solid #edf1f5;
flex-wrap: wrap;
gap: 12px;
}

.pagination-info {
color: #64748b;
font-size: 12px;
}

.pagination-links {
display: flex;
gap: 7px;
}

.pagination-links a {
padding: 8px 11px;
border: 1px solid #dbe2ea;
border-radius: 6px;
color: #334155;
text-decoration: none;
font-size: 12px;
}

.pagination-links a.active {
background: #0f766e;
color: white;
border-color: #0f766e;
}

.alert {
padding: 14px 18px;
margin-bottom: 20px;
border-radius: 7px;
font-size: 13px;
}

.alert-success {
background: #dcfce7;
color: #166534;
}

.alert-error {
background: #fee2e2;
color: #991b1b;
}

@media (max-width: 950px) {
.stats-grid {
grid-template-columns: repeat(2, 1fr);
}
}

@media (max-width: 600px) {

body {
padding: 15px;
}

.stats-grid,
.financial-grid {
grid-template-columns: 1fr;
}

.page-header h1 {
font-size: 22px;
}

.page-header .btn {
width: 100%;
text-align: center;
}

.filters input {
width: 100%;
flex: auto;
}
}

</style>

</head>

<body>

<div class="container">

<!-- HEADER -->

<header class="page-header">

<div>

<h1>Sales Management</h1>

<p>
Manage customer sales, orders and payments
in one place.
</p>

</div>

<?php if ($canManageSales): ?>

<a href="create.php" class="btn btn-primary">
+ Create New Sale
</a>

<?php endif; ?>

</header>

<!-- FLASH MESSAGE -->

<?php if ($flashMessage !== ''): ?>

<div class="alert <?= $flashType === 'success' ? 'alert-success' : 'alert-error' ?>">
<?= se($flashMessage) ?>
</div>

<?php endif; ?>

<!-- STATISTICS -->

<section class="stats-grid">

<div class="stat-card">

<div class="label">Total Sales Orders</div>

<div class="value">
<?= number_format((int) $stats['total_sales']) ?>
</div>

<div class="description">All recorded sales</div>

</div>

<div class="stat-card">

<div class="label">Confirmed Sales</div>

<div class="value">
<?= number_format((int) $stats['confirmed_sales']) ?>
</div>

<div class="description">Successfully confirmed orders</div>

</div>

<div class="stat-card">

<div class="label">Draft Orders</div>

<div class="value">
<?= number_format((int) $stats['draft_sales']) ?>
</div>

<div class="description">Orders awaiting confirmation</div>

</div>

<div class="stat-card">

<div class="label">Cancelled Sales</div>

<div class="value">
<?= number_format((int) $stats['cancelled_sales']) ?>
</div>

<div class="description">Cancelled orders</div>

</div>

</section>

<!-- FINANCIAL SUMMARY -->

<section class="financial-grid">

<div class="financial-card">

<div class="label">Confirmed Sales Revenue</div>

<div class="value">
<?= salesMoney($stats['confirmed_revenue']) ?>
</div>

</div>

<div class="financial-card">

<div class="label">Total Customer Payments Collected</div>

<div class="value">
<?= salesMoney($stats['total_collected']) ?>
</div>

</div>

</section>

<!-- SALES TABLE -->

<section class="panel">

<div class="panel-header">

<h2>Sales Orders</h2>

<p>
Search, review and manage customer sales.
</p>

</div>

<!-- FILTERS -->

<form method="GET" class="filters">

<input
type="text"
name="search"
placeholder="Search sale number, invoice, customer or phone..."
value="<?= se($search) ?>"
>

<select name="status">

<option value="">All Sales Statuses</option>

<option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>
Draft
</option>

<option value="confirmed" <?= $status === 'confirmed' ? 'selected' : '' ?>>
Confirmed
</option>

<option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>
Cancelled
</option>

</select>

<button type="submit" class="btn btn-search">
Search
</button>

<a href="index.php" class="btn btn-reset">
Reset
</a>

</form>

<!-- TABLE -->

<div class="table-wrapper">

<table>

<thead>

<tr>
    <th>Sales Number</th>
    <th>Customer</th>
    <th>Warehouse</th>
    <th>Sales Date</th>
    <th>Total Amount</th>
    <th>Amount Paid</th>
    <th>Payment</th>
    <th>Sales Status</th>
    <th>Action</th>
</tr>

</thead>

<tbody>

<?php if (!$sales): ?>

    <tr>

        <td colspan="9">

            <div class="empty-state">

                <h3>No Sales Orders Found</h3>

                <p>
                    There are no sales matching your search.
                </p>

            </div>

        </td>

    </tr>

<?php else: ?>

    <?php foreach ($sales as $sale): ?>

        <tr>

            <td>

                <div class="sales-number">
                    <?= se($sale['sales_number']) ?>
                </div>

                <div class="muted">
                    <?= se($sale['invoice_number'] ?: 'No invoice yet') ?>
                </div>

            </td>

            <td>

                <strong>
                    <?= se($sale['customer_name']) ?>
                </strong>

                <div class="muted">
                    <?= se($sale['customer_phone']) ?>
                </div>

            </td>

            <td>
                <?= se($sale['warehouse_name']) ?>
            </td>

            <td>
                <?= se(date(
                    'd M Y',
                    strtotime($sale['sales_date'])
                )) ?>
            </td>

            <td>
                <strong>
                    <?= salesMoney($sale['total_amount']) ?>
                </strong>
            </td>

            <td>
                <?= salesMoney($sale['amount_paid']) ?>
            </td>

            <td>

                <span class="badge <?= paymentStatusClass(
                    $sale['payment_status']
                ) ?>">
                    <?= se($sale['payment_status']) ?>
                </span>

            </td>

            <td>

                <span class="badge <?= salesStatusClass(
                    $sale['sales_status']
                ) ?>">
                    <?= se($sale['sales_status']) ?>
                </span>

            </td>

            <td>

                <a
                    href="view.php?id=<?= (int) $sale['id'] ?>"
                    class="action-link"
                >
                    View Details
                </a>

            </td>

        </tr>

    <?php endforeach; ?>

<?php endif; ?>

</tbody>

</table>

</div>

<!-- PAGINATION -->

<?php if ($totalRecords > 0): ?>

<div class="pagination">

<div class="pagination-info">

Showing
<?= number_format($offset + 1) ?>

to

<?= number_format(
    min($offset + $perPage, $totalRecords)
) ?>

of

<?= number_format($totalRecords) ?>

sales orders

</div>

<div class="pagination-links">

<?php if ($page > 1): ?>

    <a href="?<?= se($queryString) ?>&page=<?= $page - 1 ?>">
        Previous
    </a>

<?php endif; ?>

<?php if ($page < $totalPages): ?>

    <a href="?<?= se($queryString) ?>&page=<?= $page + 1 ?>">
        Next
    </a>

<?php endif; ?>

</div>

</div>

<?php endif; ?>

</section>

</div>

</body>
</html>
