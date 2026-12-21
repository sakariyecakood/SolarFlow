<?php

session_start();

if (!isset($_SESSION["user_id"])) {
header("Location: ../../auth/login.php");
exit;
}

require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../config/permissions.php";
sf_require_permission($pdo, 'inventory.view');

/**
 * Escape output before displaying it in HTML.
 */
function e($value): string
{
return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

/*
|--------------------------------------------------------------------------
| Notifications
|--------------------------------------------------------------------------
*/

$successMessage = $_SESSION["inventory_success"] ?? "";
$errorMessage = $_SESSION["inventory_error"] ?? "";

unset(
$_SESSION["inventory_success"],
$_SESSION["inventory_error"]
);

/*
|--------------------------------------------------------------------------
| Search and pagination
|--------------------------------------------------------------------------
*/

$search = trim($_GET["search"] ?? "");

$page = filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT);

$page = ($page && $page > 0) ? $page : 1;

$limit = 10;
$offset = ($page - 1) * $limit;

$searchCondition = "";
$params = [];

if ($search !== "") {
$searchCondition = "
WHERE sku LIKE :search_sku
OR product_name LIKE :search_name
OR category LIKE :search_category
OR brand LIKE :search_brand
";

$searchValue = "%" . $search . "%";

$params = [
"search_sku" => $searchValue,
"search_name" => $searchValue,
"search_category" => $searchValue,
"search_brand" => $searchValue
];
}

/*
|--------------------------------------------------------------------------
| Load product count and product records
|--------------------------------------------------------------------------
*/

try {
$countSql = "
SELECT COUNT(*)
FROM products
$searchCondition
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);

$totalProducts = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalProducts / $limit));

if ($page > $totalPages) {
$page = $totalPages;
$offset = ($page - 1) * $limit;
}

$productSql = "
SELECT
id,
sku,
product_name,
category,
brand,
unit,
purchase_price,
selling_price,
product_status,
created_at
FROM products
$searchCondition
ORDER BY id DESC
LIMIT :limit OFFSET :offset
";

$productStmt = $pdo->prepare($productSql);

foreach ($params as $key => $value) {
$productStmt->bindValue(":" . $key, $value, PDO::PARAM_STR);
}

$productStmt->bindValue(":limit", $limit, PDO::PARAM_INT);
$productStmt->bindValue(":offset", $offset, PDO::PARAM_INT);

$productStmt->execute();

$products = $productStmt->fetchAll();

} catch (PDOException $e) {
error_log($e->getMessage());
exit("Unable to load inventory records.");
}

/*
|--------------------------------------------------------------------------
| Pagination URL
|--------------------------------------------------------------------------
*/

function pageUrl(int $pageNumber, string $search): string
{
return "?page=" . $pageNumber . "&search=" . urlencode($search);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Inventory Management | SolarFlow</title>

<style>
* {
box-sizing: border-box;
}

body {
margin: 0;
padding: 30px 20px;
background: #f4f7fb;
color: #1e293b;
font-family: Arial, sans-serif;
}

.container {
width: 100%;
max-width: 1250px;
margin: 0 auto;
}

.page-header {
display: flex;
justify-content: space-between;
align-items: center;
gap: 20px;
margin-bottom: 25px;
}

.page-header h1 {
margin: 0 0 8px;
font-size: 27px;
}

.page-header p {
margin: 0;
color: #64748b;
font-size: 14px;
}

.btn {
display: inline-block;
padding: 12px 17px;
border-radius: 7px;
font-size: 14px;
font-weight: 600;
text-decoration: none;
cursor: pointer;
}

.btn-primary {
background: #2563eb;
color: #ffffff;
}

.btn-primary:hover {
background: #1d4ed8;
}

.back-link {
display: inline-block;
margin-bottom: 20px;
color: #2563eb;
font-size: 14px;
font-weight: 600;
text-decoration: none;
}

.notification {
margin-bottom: 20px;
padding: 14px 18px;
border-radius: 8px;
font-size: 14px;
}

.notification.success {
border: 1px solid #bbf7d0;
background: #f0fdf4;
color: #166534;
}

.notification.error {
border: 1px solid #fecaca;
background: #fef2f2;
color: #b91c1c;
}

.stats-card {
display: flex;
justify-content: space-between;
align-items: center;
gap: 15px;
margin-bottom: 22px;
padding: 22px;
background: #ffffff;
border: 1px solid #e2e8f0;
border-radius: 10px;
}

.stats-card h2 {
margin: 0 0 7px;
font-size: 15px;
color: #64748b;
font-weight: 500;
}

.stats-card strong {
font-size: 30px;
color: #0f172a;
}

.stats-icon {
display: flex;
justify-content: center;
align-items: center;
width: 48px;
height: 48px;
border-radius: 10px;
background: #eff6ff;
color: #2563eb;
font-size: 23px;
}

.content-card {
padding: 22px;
background: #ffffff;
border: 1px solid #e2e8f0;
border-radius: 10px;
}

.search-form {
display: flex;
gap: 10px;
margin-bottom: 22px;
}

.search-form input {
flex: 1;
min-width: 0;
padding: 12px 14px;
border: 1px solid #cbd5e1;
border-radius: 7px;
font-size: 14px;
}

.search-form button {
padding: 12px 20px;
border: none;
border-radius: 7px;
background: #0f172a;
color: #ffffff;
font-weight: 600;
cursor: pointer;
}

.search-form button:hover {
background: #334155;
}

.table-wrapper {
width: 100%;
overflow-x: auto;
}

table {
width: 100%;
min-width: 950px;
border-collapse: collapse;
}

th,
td {
padding: 14px 12px;
border-bottom: 1px solid #e2e8f0;
text-align: left;
font-size: 13px;
white-space: nowrap;
}

th {
background: #f8fafc;
color: #475569;
font-weight: 600;
}

td {
color: #334155;
}

.status {
display: inline-block;
padding: 5px 10px;
border-radius: 20px;
font-size: 12px;
font-weight: 600;
text-transform: capitalize;
}

.status.active {
background: #dcfce7;
color: #166534;
}

.status.inactive {
background: #fee2e2;
color: #991b1b;
}

.edit-link {
color: #2563eb;
font-weight: 600;
text-decoration: none;
}

.edit-link:hover {
text-decoration: underline;
}

.empty-state {
padding: 35px 15px;
color: #64748b;
text-align: center;
}

.pagination {
display: flex;
justify-content: center;
align-items: center;
flex-wrap: wrap;
gap: 8px;
margin-top: 25px;
}

.pagination a,
.pagination span {
padding: 9px 13px;
border: 1px solid #e2e8f0;
border-radius: 6px;
color: #334155;
font-size: 13px;
text-decoration: none;
}

.pagination .current {
border-color: #2563eb;
background: #2563eb;
color: #ffffff;
}

.pagination .disabled {
color: #94a3b8;
pointer-events: none;
}

@media (max-width: 650px) {
body {
padding: 20px 12px;
}

.page-header {
align-items: flex-start;
flex-direction: column;
}

.content-card {
padding: 15px;
}

.search-form {
flex-direction: column;
}

.search-form button {
width: 100%;
}
}
</style>

</head>

<body>

<div class="container">

<a href="../../index.php" class="back-link">
&larr; Back to Dashboard
</a>

<div class="page-header">

<div>
<h1>Inventory Management</h1>

<p>
Manage your solar products and equipment.
</p>
</div>

<a href="create.php" class="btn btn-primary">
+ Add Product
</a>

</div>

<?php if ($successMessage): ?>

<div class="notification success">
<?= e($successMessage) ?>
</div>

<?php endif; ?>

<?php if ($errorMessage): ?>

<div class="notification error">
<?= e($errorMessage) ?>
</div>

<?php endif; ?>

<div class="stats-card">

<div>
<h2>Registered Products</h2>

<strong><?= number_format($totalProducts) ?></strong>

<p style="margin: 6px 0 0; color: #64748b; font-size: 13px;">
Products matching your current search
</p>
</div>

<div class="stats-icon">
&#9638;
</div>

</div>

<div class="content-card">

<form method="GET" class="search-form">

<input
type="text"
name="search"
placeholder="Search by SKU, product name, category or brand..."
value="<?= e($search) ?>"
>

<button type="submit">
Search
</button>

</form>

<div class="table-wrapper">

<table>

<thead>
<tr>
<th>SKU</th>
<th>Product Name</th>
<th>Category</th>
<th>Brand</th>
<th>Unit</th>
<th>Purchase Price</th>
<th>Selling Price</th>
<th>Status</th>
<th>Actions</th>
</tr>
</thead>

<tbody>

<?php if ($products): ?>

<?php foreach ($products as $product): ?>

    <tr>

        <td>
            <?= e($product["sku"]) ?>
        </td>

        <td>
            <strong>
                <?= e($product["product_name"]) ?>
            </strong>
        </td>

        <td>
            <?= e($product["category"] ?: "—") ?>
        </td>

        <td>
            <?= e($product["brand"] ?: "—") ?>
        </td>

        <td>
            <?= e($product["unit"] ?: "—") ?>
        </td>

        <td>
            $<?= number_format((float) ($product["purchase_price"] ?? 0), 2) ?>
        </td>

        <td>
            $<?= number_format((float) ($product["selling_price"] ?? 0), 2) ?>
        </td>

        <td>

            <span class="status <?= e($product["product_status"]) ?>">
                <?= e($product["product_status"]) ?>
            </span>

        </td>

        <td>

            <a
                href="edit.php?id=<?= (int) $product["id"] ?>"
                class="edit-link"
            >
                Edit
            </a>

        </td>

    </tr>

<?php endforeach; ?>

<?php else: ?>

<tr>
    <td colspan="9" class="empty-state">
        No products found.
    </td>
</tr>

<?php endif; ?>

</tbody>

</table>

</div>

<?php if ($totalPages > 1): ?>

<div class="pagination">

<?php if ($page > 1): ?>

<a href="<?= e(pageUrl($page - 1, $search)) ?>">
Previous
</a>

<?php else: ?>

<span class="disabled">
Previous
</span>

<?php endif; ?>

<span class="current">
Page <?= $page ?> of <?= $totalPages ?>
</span>

<?php if ($page < $totalPages): ?>

<a href="<?= e(pageUrl($page + 1, $search)) ?>">
Next
</a>

<?php else: ?>

<span class="disabled">
Next
</span>

<?php endif; ?>

</div>

<?php endif; ?>

</div>

</div>

</body>
</html>