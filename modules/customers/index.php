
<?php
require_once __DIR__ . "/common.php";
sf_require_permission($pdo, "customers.view");

$canCreateCustomers = sf_can($pdo, "customers.create");
$canUpdateCustomers = sf_can($pdo, "customers.update");
$canDeleteCustomers = sf_can($pdo, "customers.delete");

function e($value)
{
return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// CSRF protection
if (empty($_SESSION["csrf_token"])) {
$_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Success and error messages
$successMessage = $_SESSION["customer_success"] ?? "";
$errorMessage = $_SESSION["customer_error"] ?? "";

unset($_SESSION["customer_success"], $_SESSION["customer_error"]);

// Search
$search = trim($_GET["search"] ?? "");

// Pagination
$limit = 10;
$page = max(1, (int)($_GET["page"] ?? 1));

$where = "";
$params = [];

if ($search !== "") {
$where = "WHERE customer_code LIKE :code
OR full_name LIKE :name
OR phone LIKE :phone
OR email LIKE :email";

$term = "%" . $search . "%";

$params = [
":code"  => $term,
":name"  => $term,
":phone" => $term,
":email" => $term
];
}

// Total customers
$countSql = "SELECT COUNT(*) FROM customers $where";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);

$totalCustomers = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalCustomers / $limit));

$page = min($page, $totalPages);
$offset = ($page - 1) * $limit;

// Get customers
$sql = "SELECT * FROM customers
$where
ORDER BY id DESC
LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);

// Bind named search parameters
foreach ($params as $key => $value) {
$stmt->bindValue($key, $value, PDO::PARAM_STR);
}

// Bind pagination parameters
$stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
$stmt->bindValue(":offset", $offset, PDO::PARAM_INT);

$stmt->execute();
$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Customers | SolarFlow</title>

<link rel="stylesheet" href="../../assets/css/style.css">

<style>
.customers-page {
padding: 30px;
color: #243047;
}

.customers-header {
display: flex;
justify-content: space-between;
align-items: center;
gap: 15px;
flex-wrap: wrap;
margin-bottom: 25px;
}

.customers-header h1 {
margin: 0 0 7px;
}

.customers-header p {
color: #718096;
margin: 0;
}

.customer-button {
background: #16865b;
color: white;
padding: 11px 18px;
border-radius: 7px;
text-decoration: none;
font-weight: 600;
}

.customer-card {
background: white;
padding: 22px;
border-radius: 12px;
box-shadow: 0 2px 12px rgba(0,0,0,.05);
overflow-x: auto;
}

.customer-search {
display: flex;
gap: 10px;
margin-bottom: 20px;
}

.customer-search input {
padding: 11px;
border: 1px solid #ddd;
border-radius: 7px;
width: 300px;
max-width: 100%;
}

.customer-search button {
padding: 10px 18px;
border: none;
background: #243047;
color: white;
border-radius: 7px;
cursor: pointer;
}

.customer-table {
width: 100%;
border-collapse: collapse;
min-width: 750px;
}

.customer-table th,
.customer-table td {
padding: 14px 12px;
text-align: left;
border-bottom: 1px solid #edf0f4;
}

.customer-table th {
background: #f7f9fc;
color: #596579;
font-size: 13px;
}

.customer-table td {
font-size: 14px;
}

.customer-type {
background: #e8f5ee;
color: #16865b;
padding: 5px 9px;
border-radius: 20px;
font-size: 12px;
}

.pagination {
display: flex;
gap: 8px;
margin-top: 22px;
flex-wrap: wrap;
}

.pagination a {
padding: 8px 13px;
border: 1px solid #ddd;
border-radius: 6px;
text-decoration: none;
color: #243047;
}

.pagination a.active {
background: #16865b;
color: white;
border-color: #16865b;
}

.empty-message {
text-align: center !important;
padding: 35px !important;
color: #718096;
}

.alert-success {
background: #e8f5ee;
color: #167347;
padding: 14px;
border-radius: 8px;
margin-bottom: 18px;
}

.alert-error {
background: #fff0f0;
color: #a12626;
padding: 14px;
border-radius: 8px;
margin-bottom: 18px;
}

.action-buttons {
display: flex;
align-items: center;
gap: 12px;
}

.delete-button {
background: #fff0f0;
color: #b42318;
border: none;
padding: 7px 10px;
border-radius: 5px;
cursor: pointer;
}

@media (max-width: 650px) {
.customers-page {
padding: 15px;
}
}
</style>
</head>

<body>

<div class="customers-page">

<?php if ($successMessage !== ""): ?>
<div class="alert-success">
<?php echo e($successMessage); ?>
</div>
<?php endif; ?>

<?php if ($errorMessage !== ""): ?>
<div class="alert-error">
<?php echo e($errorMessage); ?>
</div>
<?php endif; ?>

<div class="customers-header">
<div>
<h1>Customers</h1>
<p>Manage your solar company customers.</p>
</div>

<?php if ($canCreateCustomers): ?>
<a href="create.php" class="customer-button">+ Add New Customer</a>
<?php endif; ?>
</div>

<div class="customer-card">

<form method="GET" class="customer-search">
<input
type="text"
name="search"
placeholder="Search by name, code, phone or email..."
value="<?php echo e($search); ?>"
>

<button type="submit">Search</button>
</form>

<table class="customer-table">
<thead>
<tr>
<th>Customer ID</th>
<th>Customer Name</th>
<th>Type</th>
<th>Phone</th>
<th>Email</th>
<th>Address</th>
<th>Actions</th>
</tr>
</thead>

<tbody>

<?php if (count($customers) > 0): ?>

<?php foreach ($customers as $customer): ?>
<tr>
<td><?php echo e($customer["customer_code"]); ?></td>

<td><?php echo e($customer["full_name"]); ?></td>

<td>
<span class="customer-type">
<?php echo e(ucfirst($customer["customer_type"])); ?>
</span>
</td>

<td><?php echo e($customer["phone"]); ?></td>

<td><?php echo e($customer["email"] ?: "—"); ?></td>

<td><?php echo e($customer["address"] ?: "—"); ?></td>

<td>
<div class="action-buttons">

<?php if ($canUpdateCustomers): ?>
<a href="edit.php?id=<?php echo (int)$customer["id"]; ?>">Edit</a>
<?php endif; ?>

<?php if ($canDeleteCustomers): ?>
<form method="POST" action="delete.php"
onsubmit="return confirm('Are you sure you want to delete this customer?');">

<input type="hidden" name="id"
value="<?php echo (int)$customer["id"]; ?>">

<input type="hidden" name="csrf_token"
value="<?php echo e($_SESSION["csrf_token"]); ?>">

<button type="submit" class="delete-button">
Delete
</button>
</form>
<?php endif; ?>

</div>
</td>
</tr>
<?php endforeach; ?>

<?php else: ?>

<tr>
<td colspan="7" class="empty-message">
No customers found.
</td>
</tr>

<?php endif; ?>

</tbody>
</table>

<div class="pagination">
<?php for ($i = 1; $i <= $totalPages; $i++): ?>
<a
class="<?php echo $page === $i ? 'active' : ''; ?>"
href="?search=<?php echo urlencode($search); ?>&page=<?php echo $i; ?>"
>
<?php echo $i; ?>
</a>
<?php endfor; ?>
</div>

<p>
Total Customers:
<strong><?php echo $totalCustomers; ?></strong>
</p>

</div>
</div>

</body>
</html>
