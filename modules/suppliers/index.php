
<?php
session_start();

if (empty($_SESSION["user_id"])) {
header("Location: ../../auth/login.php");
exit;
}

require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../config/permissions.php";

sf_current_user($pdo);
sf_require_permission($pdo, "suppliers.view");

$canManageSuppliers = sf_can($pdo, "suppliers.manage");

function e($value): string
{
return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$successMessage = $_SESSION["supplier_success"] ?? "";
$errorMessage = $_SESSION["supplier_error"] ?? "";

unset($_SESSION["supplier_success"], $_SESSION["supplier_error"]);

$search = trim($_GET["search"] ?? "");
$status = $_GET["status"] ?? "";

$allowedStatuses = ["active", "inactive"];

if (!in_array($status, $allowedStatuses, true)) {
$status = "";
}

$page = filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT);
$page = ($page && $page > 0) ? $page : 1;

$limit = 10;
$offset = ($page - 1) * $limit;

$where = [];
$params = [];

if ($search !== "") {
$where[] = "(
supplier_code LIKE :code
OR company_name LIKE :company
OR contact_person LIKE :contact
OR phone LIKE :phone
OR email LIKE :email
)";

$value = "%" . $search . "%";

$params = [
"code" => $value,
"company" => $value,
"contact" => $value,
"phone" => $value,
"email" => $value
];
}

if ($status !== "") {
$where[] = "supplier_status = :status";
$params["status"] = $status;
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

try {
$statsStmt = $pdo->query("
SELECT
COUNT(*) AS total,
SUM(supplier_status = 'active') AS active,
SUM(supplier_status = 'inactive') AS inactive
FROM suppliers
");

$stats = $statsStmt->fetch();

$countStmt = $pdo->prepare("
SELECT COUNT(*)
FROM suppliers
$whereSql
");

$countStmt->execute($params);
$totalSuppliers = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalSuppliers / $limit));

if ($page > $totalPages) {
$page = $totalPages;
$offset = ($page - 1) * $limit;
}

$sql = "
SELECT
id,
supplier_code,
supplier_type,
company_name,
contact_person,
phone,
email,
supplier_status,
created_at
FROM suppliers
$whereSql
ORDER BY id DESC
LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {
$stmt->bindValue(":" . $key, $value, PDO::PARAM_STR);
}

$stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
$stmt->bindValue(":offset", $offset, PDO::PARAM_INT);

$stmt->execute();
$suppliers = $stmt->fetchAll();

} catch (PDOException $exception) {
error_log($exception->getMessage());
http_response_code(500);
exit("Unable to load supplier records.");
}

function pageUrl(int $pageNumber, string $search, string $status): string
{
return "?page=" . $pageNumber
. "&search=" . urlencode($search)
. "&status=" . urlencode($status);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Suppliers Management | SolarFlow</title>

<style>
* { box-sizing: border-box; }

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
margin: auto;
}

.back-link {
display: inline-block;
margin-bottom: 20px;
color: #2563eb;
font-size: 14px;
font-weight: 600;
text-decoration: none;
}

.page-header {
display: flex;
justify-content: space-between;
align-items: center;
gap: 20px;
margin-bottom: 25px;
}

h1 { margin: 0 0 8px; font-size: 27px; }
.subtitle { margin: 0; color: #64748b; font-size: 14px; }

.btn {
display: inline-block;
padding: 11px 16px;
border: 0;
border-radius: 7px;
font-size: 13px;
font-weight: 600;
text-decoration: none;
cursor: pointer;
}

.primary { background: #2563eb; color: white; }
.primary:hover { background: #1d4ed8; }

.stats {
display: grid;
grid-template-columns: repeat(3, 1fr);
gap: 16px;
margin-bottom: 22px;
}

.stat-card, .content-card {
padding: 20px;
background: white;
border: 1px solid #e2e8f0;
border-radius: 10px;
}

.stat-card h3 {
margin: 0 0 10px;
color: #64748b;
font-size: 14px;
font-weight: 500;
}

.stat-card strong { font-size: 28px; }

.notification {
margin-bottom: 18px;
padding: 14px 17px;
border-radius: 8px;
font-size: 14px;
}

.success {
background: #f0fdf4;
border: 1px solid #bbf7d0;
color: #166534;
}

.error {
background: #fef2f2;
border: 1px solid #fecaca;
color: #b91c1c;
}

.filters {
display: flex;
gap: 10px;
margin-bottom: 20px;
}

input, select {
min-width: 0;
padding: 11px 13px;
border: 1px solid #cbd5e1;
border-radius: 7px;
background: white;
font-size: 14px;
}

.filters input { flex: 1; }

.dark-btn {
padding: 11px 18px;
border: 0;
border-radius: 7px;
background: #0f172a;
color: white;
font-weight: 600;
cursor: pointer;
}

.reset {
display: inline-flex;
align-items: center;
color: #64748b;
font-size: 13px;
text-decoration: none;
}

.table-wrapper { overflow-x: auto; }

table {
width: 100%;
min-width: 950px;
border-collapse: collapse;
}

th, td {
padding: 14px 12px;
border-bottom: 1px solid #e2e8f0;
text-align: left;
font-size: 13px;
white-space: nowrap;
}

th {
background: #f8fafc;
color: #475569;
}

td { color: #334155; }

.muted { color: #64748b; }

.status {
display: inline-block;
padding: 5px 10px;
border-radius: 20px;
font-size: 12px;
font-weight: 600;
text-transform: capitalize;
}

.status.active { background: #dcfce7; color: #166534; }
.status.inactive { background: #fee2e2; color: #991b1b; }

.actions { display: flex; gap: 12px; }
.actions a { font-weight: 600; text-decoration: none; }
.view-link { color: #0f766e; }
.edit-link { color: #2563eb; }

.pagination {
display: flex;
justify-content: center;
align-items: center;
flex-wrap: wrap;
gap: 8px;
margin-top: 22px;
}

.pagination a, .pagination span {
padding: 9px 13px;
border: 1px solid #e2e8f0;
border-radius: 6px;
color: #334155;
font-size: 13px;
text-decoration: none;
}

.pagination .current {
background: #2563eb;
border-color: #2563eb;
color: white;
}

.empty {
padding: 35px 15px;
color: #64748b;
text-align: center;
}

@media (max-width: 700px) {
body { padding: 20px 12px; }
.page-header { align-items: flex-start; flex-direction: column; }
.stats { grid-template-columns: 1fr; }
.filters { flex-direction: column; }
.filters button, .filters select { width: 100%; }
}
</style>
</head>

<body>
<div class="container">

<a href="../../index.php" class="back-link">&larr; Back to Dashboard</a>

<div class="page-header">
<div>
<h1>Suppliers Management</h1>
<p class="subtitle">Manage your solar equipment suppliers and business contacts.</p>
</div>

<?php if ($canManageSuppliers): ?>
<a href="create.php" class="btn primary">+ Add Supplier</a>
<?php endif; ?>
</div>

<?php if ($successMessage): ?>
<div class="notification success"><?= e($successMessage) ?></div>
<?php endif; ?>

<?php if ($errorMessage): ?>
<div class="notification error"><?= e($errorMessage) ?></div>
<?php endif; ?>

<div class="stats">
<div class="stat-card">
<h3>Total Suppliers</h3>
<strong><?= number_format((int) ($stats["total"] ?? 0)) ?></strong>
</div>

<div class="stat-card">
<h3>Active Suppliers</h3>
<strong><?= number_format((int) ($stats["active"] ?? 0)) ?></strong>
</div>

<div class="stat-card">
<h3>Inactive Suppliers</h3>
<strong><?= number_format((int) ($stats["inactive"] ?? 0)) ?></strong>
</div>
</div>

<div class="content-card">

<form method="GET" class="filters">
<input
type="text"
name="search"
placeholder="Search supplier, code, contact, phone or email..."
value="<?= e($search) ?>"
>

<select name="status">
<option value="">All Statuses</option>
<option value="active" <?= $status === "active" ? "selected" : "" ?>>Active</option>
<option value="inactive" <?= $status === "inactive" ? "selected" : "" ?>>Inactive</option>
</select>

<button type="submit" class="dark-btn">Search</button>
<a href="index.php" class="reset">Reset</a>
</form>

<div class="table-wrapper">
<table>
<thead>
<tr>
<th>Supplier Code</th>
<th>Supplier / Company</th>
<th>Contact Person</th>
<th>Phone</th>
<th>Email</th>
<th>Type</th>
<th>Status</th>
<th>Actions</th>
</tr>
</thead>

<tbody>
<?php if ($suppliers): ?>
<?php foreach ($suppliers as $supplier): ?>
<tr>
<td><strong><?= e($supplier["supplier_code"]) ?></strong></td>
<td><?= e($supplier["company_name"]) ?></td>
<td><?= e($supplier["contact_person"] ?: "—") ?></td>
<td><?= e($supplier["phone"]) ?></td>
<td><?= e($supplier["email"] ?: "—") ?></td>
<td><?= e(ucfirst($supplier["supplier_type"])) ?></td>
<td>
<span class="status <?= e($supplier["supplier_status"]) ?>">
<?= e($supplier["supplier_status"]) ?>
</span>
</td>
<td>
<div class="actions">
<a class="view-link" href="view.php?id=<?= (int) $supplier["id"] ?>">View</a>

<?php if ($canManageSuppliers): ?>
<a class="edit-link" href="edit.php?id=<?= (int) $supplier["id"] ?>">Edit</a>
<?php endif; ?>
</div>
</td>
</tr>
<?php endforeach; ?>
<?php else: ?>
<tr>
<td colspan="8" class="empty">No suppliers found. Add your first supplier to get started.</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>

<div class="pagination">
<?php if ($page > 1): ?>
<a href="<?= e(pageUrl($page - 1, $search, $status)) ?>">Previous</a>
<?php else: ?>
<span>Previous</span>
<?php endif; ?>

<span class="current">Page <?= $page ?> of <?= $totalPages ?></span>

<?php if ($page < $totalPages): ?>
<a href="<?= e(pageUrl($page + 1, $search, $status)) ?>">Next</a>
<?php else: ?>
<span>Next</span>
<?php endif; ?>
</div>

<p class="muted" style="font-size:13px; margin-bottom:0;">
<?= number_format($totalSuppliers) ?> supplier record(s) found.
</p>

</div>
</div>
</body>
</html>
