
<?php

require_once __DIR__ . "/../common.php";

function paymentEscape($value): string
{
return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$canManagePurchases = sf_can($pdo, "purchases.manage");

$search = trim($_GET["search"] ?? "");
$paymentMethod = trim($_GET["method"] ?? "");

$page = max(1, (int) ($_GET["page"] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

$where = [];
$params = [];

if ($search !== "") {
$where[] = "(
pp.payment_number LIKE :search
OR po.purchase_number LIKE :search
OR s.company_name LIKE :search
OR pp.payment_reference LIKE :search
)";
$params["search"] = "%" . $search . "%";
}

$allowedMethods = [
"cash",
"bank_transfer",
"mobile_money",
"cheque",
"other"
];

if (in_array($paymentMethod, $allowedMethods, true)) {
$where[] = "pp.payment_method = :method";
$params["method"] = $paymentMethod;
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

$countSql = "
SELECT COUNT(*)
FROM purchase_payments pp
INNER JOIN purchase_orders po ON po.id = pp.purchase_id
INNER JOIN suppliers s ON s.id = po.supplier_id
$whereSql
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRecords = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalRecords / $limit));

$page = min($page, $totalPages);
$offset = ($page - 1) * $limit;

$sql = "
SELECT
pp.*,
po.purchase_number,
s.company_name,
u.full_name AS received_by_name
FROM purchase_payments pp
INNER JOIN purchase_orders po ON po.id = pp.purchase_id
INNER JOIN suppliers s ON s.id = po.supplier_id
LEFT JOIN users u ON u.id = pp.received_by
$whereSql
ORDER BY pp.payment_date DESC, pp.id DESC
LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$summaryStmt = $pdo->query("
SELECT
COUNT(*) AS payment_count,
COALESCE(SUM(amount), 0) AS total_paid
FROM purchase_payments
");

$summary = $summaryStmt->fetch();

$success = $_SESSION["payment_success"] ?? "";
$error = $_SESSION["payment_error"] ?? "";

unset($_SESSION["payment_success"], $_SESSION["payment_error"]);

function paymentMethodLabel(string $method): string
{
$labels = [
"cash" => "Cash",
"bank_transfer" => "Bank Transfer",
"mobile_money" => "Mobile Money",
"cheque" => "Cheque",
"other" => "Other"
];

return $labels[$method] ?? ucfirst($method);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Purchase Payments | SolarFlow</title>

<style>
* { box-sizing: border-box; }

body {
margin: 0;
padding: 25px;
background: #f4f6f9;
color: #243044;
font-family: Arial, sans-serif;
}

.container {
max-width: 1250px;
margin: auto;
}

.header {
display: flex;
justify-content: space-between;
align-items: center;
gap: 15px;
flex-wrap: wrap;
margin-bottom: 22px;
}

h1 { margin: 0 0 7px; font-size: 27px; }

.subtitle { color: #718096; margin: 0; }

.button {
display: inline-block;
padding: 11px 16px;
border-radius: 7px;
background: #176b45;
color: white;
text-decoration: none;
font-weight: bold;
border: 0;
cursor: pointer;
}

.button:hover { background: #125638; }

.button.secondary { background: #526174; }

.alert {
padding: 13px 15px;
border-radius: 7px;
margin-bottom: 18px;
}

.success { background: #e5f6ec; color: #176b45; }
.error { background: #fdeaea; color: #a12626; }

.summary {
display: grid;
grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
gap: 16px;
margin-bottom: 22px;
}

.card {
background: white;
padding: 20px;
border-radius: 10px;
box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

.card-label {
color: #718096;
font-size: 14px;
margin-bottom: 10px;
}

.card-value { font-size: 25px; font-weight: bold; }

.filters {
display: flex;
gap: 10px;
flex-wrap: wrap;
margin-bottom: 18px;
background: white;
padding: 16px;
border-radius: 9px;
}

input, select {
padding: 11px;
border: 1px solid #d8dee8;
border-radius: 6px;
min-width: 180px;
}

.table-wrap {
overflow-x: auto;
background: white;
border-radius: 9px;
}

table {
width: 100%;
border-collapse: collapse;
min-width: 900px;
}

th, td {
padding: 14px;
text-align: left;
border-bottom: 1px solid #edf0f4;
font-size: 14px;
}

th { background: #f8fafc; color: #596579; }

.receipt-link {
color: #176b45;
font-weight: bold;
text-decoration: none;
}

.pagination {
display: flex;
gap: 7px;
margin-top: 18px;
flex-wrap: wrap;
}

.pagination a {
padding: 9px 13px;
background: white;
border-radius: 6px;
text-decoration: none;
color: #243044;
}

.pagination .active { background: #176b45; color: white; }

.empty { padding: 30px; text-align: center; color: #718096; }

@media (max-width: 600px) {
body { padding: 14px; }
h1 { font-size: 22px; }
input, select { width: 100%; }
}
</style>
</head>

<body>
<div class="container">

<div class="header">
<div>
<h1>Purchase Payments</h1>
<p class="subtitle">Track supplier payments and payment records.</p>
</div>

<?php if ($canManagePurchases): ?>
<a class="button" href="create.php">+ Record Payment</a>
<?php endif; ?>
</div>

<?php if ($success): ?>
<div class="alert success"><?= paymentEscape($success) ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert error"><?= paymentEscape($error) ?></div>
<?php endif; ?>

<div class="summary">
<div class="card">
<div class="card-label">Total Payments Recorded</div>
<div class="card-value">
<?= number_format((int) $summary["payment_count"]) ?>
</div>
</div>

<div class="card">
<div class="card-label">Total Amount Paid</div>
<div class="card-value">
$<?= number_format((float) $summary["total_paid"], 2) ?>
</div>
</div>
</div>

<form method="GET" class="filters">
<input
type="text"
name="search"
placeholder="Search payment, purchase or supplier..."
value="<?= paymentEscape($search) ?>"
>

<select name="method">
<option value="">All Payment Methods</option>

<?php foreach ($allowedMethods as $method): ?>
<option
value="<?= paymentEscape($method) ?>"
<?= $paymentMethod === $method ? "selected" : "" ?>
>
<?= paymentEscape(paymentMethodLabel($method)) ?>
</option>
<?php endforeach; ?>
</select>

<button type="submit" class="button">Search</button>

<a href="index.php" class="button secondary">Reset</a>
</form>

<div class="table-wrap">
<table>
<thead>
<tr>
<th>Payment Number</th>
<th>Purchase</th>
<th>Supplier</th>
<th>Amount</th>
<th>Method</th>
<th>Payment Date</th>
<th>Received By</th>
<th>Receipt</th>
</tr>
</thead>

<tbody>
<?php if (!$payments): ?>
<tr>
<td colspan="8" class="empty">No payment records found.</td>
</tr>
<?php else: ?>

<?php foreach ($payments as $payment): ?>
<tr>
<td><strong><?= paymentEscape($payment["payment_number"]) ?></strong></td>
<td><?= paymentEscape($payment["purchase_number"]) ?></td>
<td><?= paymentEscape($payment["company_name"]) ?></td>
<td><strong>$<?= number_format((float) $payment["amount"], 2) ?></strong></td>
<td><?= paymentEscape(paymentMethodLabel($payment["payment_method"])) ?></td>
<td><?= paymentEscape($payment["payment_date"]) ?></td>
<td><?= paymentEscape($payment["received_by_name"] ?: "Not available") ?></td>
<td>
<a class="receipt-link" href="receipt.php?id=<?= (int) $payment["id"] ?>">
View Receipt
</a>
</td>
</tr>
<?php endforeach; ?>

<?php endif; ?>
</tbody>
</table>
</div>

<?php if ($totalPages > 1): ?>
<div class="pagination">
<?php for ($i = 1; $i <= $totalPages; $i++): ?>
<?php
$query = $_GET;
$query["page"] = $i;
$url = "?" . http_build_query($query);
?>

<a
href="<?= paymentEscape($url) ?>"
class="<?= $i === $page ? "active" : "" ?>"
>
<?= $i ?>
</a>
<?php endfor; ?>
</div>
<?php endif; ?>

</div>
</body>
</html>
