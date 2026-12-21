
<?php

if (session_status() === PHP_SESSION_NONE) {
session_start();
}

require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../config/permissions.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
http_response_code(500);
exit('Database connection error.');
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

sf_require_permission($pdo, 'inventory.view');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function sfHistoryE($value): string
{
return htmlspecialchars(
(string) ($value ?? ''),
ENT_QUOTES,
'UTF-8'
);
}

function sfHistoryValidDate(string $date): bool
{
if ($date === '') {
return false;
}

$parsed = DateTime::createFromFormat('!Y-m-d', $date);

return $parsed !== false
&& $parsed->format('Y-m-d') === $date;
}

function sfHistoryPageUrl(int $page, array $params): string
{
$params['page'] = $page;

return 'history.php?' . http_build_query($params);
}

function sfHistoryDisplayQuantity(array $movement): string
{
$quantity = (float) $movement['quantity'];

if ($movement['movement_type'] === 'in') {
return '+' . number_format($quantity, 2);
}

if ($movement['movement_type'] === 'out') {
return '-' . number_format($quantity, 2);
}

return ($quantity > 0 ? '+' : '') . number_format($quantity, 2);
}

/*
|--------------------------------------------------------------------------
| Filters
|--------------------------------------------------------------------------
*/

$movementTypes = [
'in' => 'Stock In',
'out' => 'Stock Out',
'adjustment' => 'Stock Adjustment'
];

$search = trim((string) ($_GET['search'] ?? ''));

$productId = filter_var(
$_GET['product_id'] ?? '',
FILTER_VALIDATE_INT
);

$warehouseId = filter_var(
$_GET['warehouse_id'] ?? '',
FILTER_VALIDATE_INT
);

$movementType = (string) ($_GET['movement_type'] ?? '');
$dateFrom = (string) ($_GET['date_from'] ?? '');
$dateTo = (string) ($_GET['date_to'] ?? '');

if (!isset($movementTypes[$movementType])) {
$movementType = '';
}

if (!sfHistoryValidDate($dateFrom)) {
$dateFrom = '';
}

if (!sfHistoryValidDate($dateTo)) {
$dateTo = '';
}

if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
$dateFrom = '';
$dateTo = '';
}

$conditions = [];
$params = [];

if ($search !== '') {
$conditions[] = "(
p.product_name LIKE :search_name
OR p.sku LIKE :search_sku
OR sm.reference_number LIKE :search_reference
OR sm.notes LIKE :search_notes
OR u.full_name LIKE :search_user
)";

$term = '%' . $search . '%';

$params['search_name'] = $term;
$params['search_sku'] = $term;
$params['search_reference'] = $term;
$params['search_notes'] = $term;
$params['search_user'] = $term;
}

if ($productId !== false && $productId !== null && $productId > 0) {
$conditions[] = 'sm.product_id = :product_id';
$params['product_id'] = $productId;
}

if ($warehouseId !== false && $warehouseId !== null && $warehouseId > 0) {
$conditions[] = 'sm.warehouse_id = :warehouse_id';
$params['warehouse_id'] = $warehouseId;
}

if ($movementType !== '') {
$conditions[] = 'sm.movement_type = :movement_type';
$params['movement_type'] = $movementType;
}

if ($dateFrom !== '') {
$conditions[] = 'sm.movement_date >= :date_from';
$params['date_from'] = $dateFrom . ' 00:00:00';
}

if ($dateTo !== '') {
$conditions[] = 'sm.movement_date <= :date_to';
$params['date_to'] = $dateTo . ' 23:59:59';
}

$whereSql = $conditions
? 'WHERE ' . implode(' AND ', $conditions)
: '';

$perPage = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));

/*
|--------------------------------------------------------------------------
| Load History
|--------------------------------------------------------------------------
*/

try {
// Products: use the real database column names.
$products = $pdo->query("
SELECT id, product_name, sku
FROM products
ORDER BY product_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Warehouses: use the real database column names.
$warehouses = $pdo->query("
SELECT id, warehouse_name
FROM warehouses
ORDER BY warehouse_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$countSql = "
SELECT COUNT(*)
FROM stock_movements sm
INNER JOIN products p ON p.id = sm.product_id
INNER JOIN warehouses w ON w.id = sm.warehouse_id
LEFT JOIN users u ON u.id = sm.created_by
$whereSql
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

$sql = "
SELECT
sm.id,
sm.movement_type,
sm.quantity,
sm.reference_number,
sm.notes,
sm.movement_date,
p.product_name,
p.sku,
p.unit,
w.warehouse_name,
u.full_name AS recorded_by
FROM stock_movements sm
INNER JOIN products p ON p.id = sm.product_id
INNER JOIN warehouses w ON w.id = sm.warehouse_id
LEFT JOIN users u ON u.id = sm.created_by
$whereSql
ORDER BY sm.movement_date DESC, sm.id DESC
LIMIT $perPage OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$movements = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $exception) {
error_log(
'SolarFlow stock history error: ' . $exception->getMessage()
);

http_response_code(500);
exit('Unable to load stock movement history.');
}

$queryParams = $_GET;
unset($queryParams['page']);

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Stock Movement History | SolarFlow</title>

<style>
* {
box-sizing: border-box;
}

body {
margin: 0;
padding: 28px;
background: #f4f7fb;
color: #1e293b;
font-family: Arial, sans-serif;
}

.container {
max-width: 1450px;
margin: auto;
}

.topbar,
.summary,
.pagination {
display: flex;
justify-content: space-between;
align-items: center;
flex-wrap: wrap;
gap: 14px;
}

.topbar {
margin-bottom: 24px;
}

h1 {
margin: 0 0 8px;
font-size: 27px;
}

h2 {
font-size: 19px;
margin: 0 0 18px;
}

.subtitle,
.muted {
color: #64748b;
}

.card {
background: white;
border: 1px solid #e2e8f0;
border-radius: 10px;
padding: 22px;
margin-bottom: 22px;
}

.links,
.filter-actions,
.pages {
display: flex;
gap: 9px;
flex-wrap: wrap;
}

.btn {
display: inline-block;
padding: 11px 16px;
border: 0;
border-radius: 7px;
background: #0f766e;
color: white;
text-decoration: none;
cursor: pointer;
}

.btn.secondary {
background: #334155;
}

.filters {
display: grid;
grid-template-columns: repeat(3, minmax(180px, 1fr));
gap: 16px;
}

.field {
display: flex;
flex-direction: column;
gap: 7px;
}

label {
font-size: 13px;
font-weight: 600;
}

input,
select {
width: 100%;
padding: 11px;
border: 1px solid #cbd5e1;
border-radius: 7px;
background: white;
}

.table-wrap {
overflow-x: auto;
}

table {
width: 100%;
min-width: 950px;
border-collapse: collapse;
}

th,
td {
padding: 13px 12px;
border-bottom: 1px solid #e2e8f0;
text-align: left;
font-size: 13px;
vertical-align: top;
}

th {
background: #f8fafc;
color: #475569;
}

.movement {
display: inline-block;
padding: 6px 9px;
border-radius: 20px;
font-size: 12px;
font-weight: 700;
}

.movement.in {
background: #dcfce7;
color: #166534;
}

.movement.out {
background: #fee2e2;
color: #991b1b;
}

.movement.adjustment {
background: #fef3c7;
color: #92400e;
}

.quantity {
font-weight: 700;
white-space: nowrap;
}

.positive {
color: #15803d;
}

.negative {
color: #dc2626;
}

.product-name {
font-weight: 700;
}

.muted {
display: block;
margin-top: 5px;
font-size: 12px;
}

.pages a,
.pages span {
padding: 8px 11px;
border: 1px solid #cbd5e1;
border-radius: 6px;
text-decoration: none;
color: #334155;
}

.pages .current {
background: #0f766e;
color: white;
}

.empty {
padding: 35px;
text-align: center;
color: #64748b;
}

@media (max-width: 850px) {
body {
padding: 16px;
}

.filters {
grid-template-columns: repeat(2, minmax(0, 1fr));
}
}

@media (max-width: 550px) {
.filters {
grid-template-columns: 1fr;
}
}
</style>
</head>

<body>

<div class="container">

<div class="topbar">
<div>
<h1>Stock Movement History</h1>
<p class="subtitle">
Review inventory movements recorded in SolarFlow.
</p>
</div>

<div class="links">
<a class="btn secondary" href="../index.php">
Back to Inventory
</a>

<a class="btn" href="index.php">
Stock Management
</a>
</div>
</div>

<section class="card">

<h2>Filter Stock Movements</h2>

<form method="GET" action="history.php">

<div class="filters">

<div class="field">
<label for="search">Search</label>

<input
type="text"
id="search"
name="search"
placeholder="Product, SKU or reference..."
value="<?= sfHistoryE($search) ?>"
>
</div>

<div class="field">
<label for="product_id">Product</label>

<select id="product_id" name="product_id">
<option value="">All Products</option>

<?php foreach ($products as $product): ?>
<option
value="<?= (int) $product['id'] ?>"
<?= (string) $productId === (string) $product['id'] ? 'selected' : '' ?>
>
<?= sfHistoryE($product['product_name']) ?>
(<?= sfHistoryE($product['sku']) ?>)
</option>
<?php endforeach; ?>

</select>
</div>

<div class="field">
<label for="warehouse_id">Warehouse</label>

<select id="warehouse_id" name="warehouse_id">
<option value="">All Warehouses</option>

<?php foreach ($warehouses as $warehouse): ?>
<option
value="<?= (int) $warehouse['id'] ?>"
<?= (string) $warehouseId === (string) $warehouse['id'] ? 'selected' : '' ?>
>
<?= sfHistoryE($warehouse['warehouse_name']) ?>
</option>
<?php endforeach; ?>

</select>
</div>

<div class="field">
<label for="movement_type">Movement Type</label>

<select id="movement_type" name="movement_type">
<option value="">All Movements</option>

<?php foreach ($movementTypes as $key => $label): ?>
<option
value="<?= sfHistoryE($key) ?>"
<?= $movementType === $key ? 'selected' : '' ?>
>
<?= sfHistoryE($label) ?>
</option>
<?php endforeach; ?>

</select>
</div>

<div class="field">
<label for="date_from">Date From</label>

<input
type="date"
id="date_from"
name="date_from"
value="<?= sfHistoryE($dateFrom) ?>"
>
</div>

<div class="field">
<label for="date_to">Date To</label>

<input
type="date"
id="date_to"
name="date_to"
value="<?= sfHistoryE($dateTo) ?>"
>
</div>

<div class="filter-actions">
<button class="btn" type="submit">
Search
</button>

<a class="btn secondary" href="history.php">
Reset
</a>
</div>

</div>

</form>

</section>

<section class="card">

<div class="summary">
<h2>Movement Records</h2>

<strong>
<?= number_format($totalRecords) ?> Records Found
</strong>
</div>

<div class="table-wrap">

<table>

<thead>
<tr>
<th>Date</th>
<th>Product</th>
<th>Warehouse</th>
<th>Movement</th>
<th>Quantity / Difference</th>
<th>Reference</th>
<th>Recorded By</th>
<th>Notes</th>
</tr>
</thead>

<tbody>

<?php if (!$movements): ?>

<tr>
<td colspan="8" class="empty">
No stock movements found.
</td>
</tr>

<?php else: ?>

<?php foreach ($movements as $movement): ?>

<?php
$type = $movement['movement_type'];
$quantity = (float) $movement['quantity'];

$quantityClass = $quantity < 0
? 'negative'
: 'positive';
?>

<tr>

<td>
<?= sfHistoryE($movement['movement_date']) ?>
</td>

<td>
<span class="product-name">
<?= sfHistoryE($movement['product_name']) ?>
</span>

<span class="muted">
<?= sfHistoryE($movement['sku']) ?>
</span>
</td>

<td>
<?= sfHistoryE($movement['warehouse_name']) ?>
</td>

<td>
<span class="movement <?= sfHistoryE($type) ?>">
<?= sfHistoryE($movementTypes[$type] ?? $type) ?>
</span>
</td>

<td>
<span class="quantity <?= $quantityClass ?>">
<?= sfHistoryE(sfHistoryDisplayQuantity($movement)) ?>
<?= sfHistoryE($movement['unit']) ?>
</span>
</td>

<td>
<?= sfHistoryE($movement['reference_number'] ?: '—') ?>
</td>

<td>
<?= sfHistoryE($movement['recorded_by'] ?: 'System') ?>
</td>

<td>
<?= sfHistoryE($movement['notes'] ?: '—') ?>
</td>

</tr>

<?php endforeach; ?>

<?php endif; ?>

</tbody>

</table>

</div>

<div class="pagination">

<span class="muted">
Page <?= $page ?> of <?= $totalPages ?>
</span>

<div class="pages">

<?php if ($page > 1): ?>
<a href="<?= sfHistoryE(sfHistoryPageUrl($page - 1, $queryParams)) ?>">
Previous
</a>
<?php endif; ?>

<?php
$startPage = max(1, $page - 2);
$endPage = min($totalPages, $page + 2);
?>

<?php for ($i = $startPage; $i <= $endPage; $i++): ?>

<?php if ($i === $page): ?>

<span class="current"><?= $i ?></span>

<?php else: ?>

<a href="<?= sfHistoryE(sfHistoryPageUrl($i, $queryParams)) ?>">
<?= $i ?>
</a>

<?php endif; ?>

<?php endfor; ?>

<?php if ($page < $totalPages): ?>
<a href="<?= sfHistoryE(sfHistoryPageUrl($page + 1, $queryParams)) ?>">
Next
</a>
<?php endif; ?>

</div>

</div>

</section>

</div>

</body>
</html>
