
<?php

require_once __DIR__ . "/common.php";

$successMessage = $_SESSION["purchase_success"] ?? "";
$errorMessage = $_SESSION["purchase_error"] ?? "";

unset($_SESSION["purchase_success"], $_SESSION["purchase_error"]);

$search = trim($_GET["search"] ?? "");
$status = $_GET["status"] ?? "";

$allowedStatuses = ["draft", "received", "cancelled"];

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
        po.purchase_number LIKE :purchase_number
        OR po.supplier_invoice LIKE :supplier_invoice
        OR s.company_name LIKE :supplier_name
    )";

    $value = "%" . $search . "%";

    $params["purchase_number"] = $value;
    $params["supplier_invoice"] = $value;
    $params["supplier_name"] = $value;
}

if ($status !== "") {
    $where[] = "po.purchase_status = :status";
    $params["status"] = $status;
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

try {
    $countSql = "
        SELECT COUNT(*)
        FROM purchase_orders po
        INNER JOIN suppliers s ON s.id = po.supplier_id
        $whereSql
    ";

    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);

    $totalRecords = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRecords / $limit));

    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $limit;
    }

    $sql = "
        SELECT
            po.*,
            s.company_name,
            w.warehouse_name
        FROM purchase_orders po
        INNER JOIN suppliers s ON s.id = po.supplier_id
        INNER JOIN warehouses w ON w.id = po.warehouse_id
        $whereSql
        ORDER BY po.id DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue(":" . $key, $value, PDO::PARAM_STR);
    }

    $stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
    $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);

    $stmt->execute();
    $purchases = $stmt->fetchAll();

    $stats = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(purchase_status = 'draft') AS drafts,
            SUM(purchase_status = 'received') AS received,
            SUM(purchase_status = 'cancelled') AS cancelled
        FROM purchase_orders
    ")->fetch();

} catch (PDOException $e) {
    error_log($e->getMessage());
    exit("Unable to load purchase records.");
}

function purchasePageUrl(int $page, string $search, string $status): string
{
    return "?page=" . $page .
        "&search=" . urlencode($search) .
        "&status=" . urlencode($status);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Purchases Management | SolarFlow</title>

<style>
*{box-sizing:border-box}
body{margin:0;padding:30px 20px;background:#f4f7fb;color:#1e293b;font-family:Arial,sans-serif}
.container{max-width:1250px;margin:auto}
a{text-decoration:none}
.back{display:inline-block;margin-bottom:20px;color:#2563eb;font-weight:600}
.header{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:25px}
h1{margin:0 0 8px;font-size:27px}
.muted{color:#64748b;font-size:14px}
.btn{display:inline-block;padding:11px 16px;border-radius:7px;font-weight:600;font-size:13px}
.primary{background:#2563eb;color:white}
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:15px;margin-bottom:22px}
.stat,.card{background:white;border:1px solid #e2e8f0;border-radius:10px;padding:20px}
.stat span{display:block;color:#64748b;font-size:13px;margin-bottom:9px}
.stat strong{font-size:26px}
.card{margin-bottom:20px}
.notice{padding:13px 16px;border-radius:8px;margin-bottom:18px}
.success{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
.error{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
.filters{display:flex;gap:10px;margin-bottom:20px}
input,select{padding:11px 12px;border:1px solid #cbd5e1;border-radius:7px;font-size:14px}
.filters input{flex:1;min-width:150px}
.filters button{border:0;border-radius:7px;background:#0f172a;color:white;padding:11px 18px;cursor:pointer}
.reset{padding:11px;color:#2563eb;font-weight:600}
.table-wrap{overflow-x:auto}
table{width:100%;min-width:900px;border-collapse:collapse}
th,td{padding:13px 11px;border-bottom:1px solid #e2e8f0;text-align:left;font-size:13px}
th{background:#f8fafc;color:#475569}
.status{padding:5px 9px;border-radius:20px;font-size:12px;font-weight:600;text-transform:capitalize}
.draft{background:#fef3c7;color:#92400e}
.received{background:#dcfce7;color:#166534}
.cancelled{background:#fee2e2;color:#991b1b}
.action{color:#2563eb;font-weight:600}
.pagination{display:flex;justify-content:center;gap:8px;align-items:center;margin-top:22px}
.pagination a,.pagination span{padding:9px 13px;border:1px solid #e2e8f0;border-radius:6px;color:#334155;font-size:13px}
.pagination .current{background:#2563eb;color:white;border-color:#2563eb}
.empty{text-align:center;padding:30px;color:#64748b}
@media(max-width:750px){body{padding:20px 12px}.header{align-items:flex-start;flex-direction:column}.stats{grid-template-columns:repeat(2,1fr)}.filters{flex-direction:column}.filters input,.filters select{width:100%}}
</style>
</head>

<body>
<div class="container">

<a class="back" href="../../index.php">&larr; Back to Dashboard</a>

<div class="header">
    <div>
        <h1>Purchases Management</h1>
        <p class="muted">Manage supplier purchases and incoming inventory.</p>
    </div>
    <a class="btn primary" href="create.php">+ New Purchase</a>
</div>

<?php if ($successMessage): ?>
<div class="notice success"><?= pe($successMessage) ?></div>
<?php endif; ?>

<?php if ($errorMessage): ?>
<div class="notice error"><?= pe($errorMessage) ?></div>
<?php endif; ?>

<div class="stats">
    <div class="stat"><span>Total Purchases</span><strong><?= number_format((int)($stats["total"] ?? 0)) ?></strong></div>
    <div class="stat"><span>Draft</span><strong><?= number_format((int)($stats["drafts"] ?? 0)) ?></strong></div>
    <div class="stat"><span>Received</span><strong><?= number_format((int)($stats["received"] ?? 0)) ?></strong></div>
    <div class="stat"><span>Cancelled</span><strong><?= number_format((int)($stats["cancelled"] ?? 0)) ?></strong></div>
</div>

<div class="card">

<form method="GET" class="filters">
    <input type="text" name="search" placeholder="Search purchase number, invoice or supplier..." value="<?= pe($search) ?>">

    <select name="status">
        <option value="">All Statuses</option>
        <option value="draft" <?= $status === "draft" ? "selected" : "" ?>>Draft</option>
        <option value="received" <?= $status === "received" ? "selected" : "" ?>>Received</option>
        <option value="cancelled" <?= $status === "cancelled" ? "selected" : "" ?>>Cancelled</option>
    </select>

    <button type="submit">Search</button>
    <a class="reset" href="index.php">Reset</a>
</form>

<div class="table-wrap">
<table>
<thead>
<tr>
    <th>Purchase Number</th>
    <th>Supplier</th>
    <th>Warehouse</th>
    <th>Purchase Date</th>
    <th>Total</th>
    <th>Payment</th>
    <th>Status</th>
    <th>Action</th>
</tr>
</thead>
<tbody>

<?php if ($purchases): ?>
<?php foreach ($purchases as $purchase): ?>
<tr>
    <td><strong><?= pe($purchase["purchase_number"]) ?></strong></td>
    <td><?= pe($purchase["company_name"]) ?></td>
    <td><?= pe($purchase["warehouse_name"]) ?></td>
    <td><?= pe($purchase["purchase_date"]) ?></td>
    <td>$<?= number_format((float)$purchase["total_amount"], 2) ?></td>
    <td><?= pe(ucfirst($purchase["payment_status"])) ?></td>
    <td><span class="status <?= pe($purchase["purchase_status"]) ?>"><?= pe($purchase["purchase_status"]) ?></span></td>
    <td><a class="action" href="view.php?id=<?= (int)$purchase["id"] ?>">View</a></td>
</tr>
<?php endforeach; ?>
<?php else: ?>
<tr><td colspan="8" class="empty">No purchase records found.</td></tr>
<?php endif; ?>

</tbody>
</table>
</div>

<?php if ($totalPages > 1): ?>
<div class="pagination">
    <?php if ($page > 1): ?>
        <a href="<?= pe(purchasePageUrl($page - 1, $search, $status)) ?>">Previous</a>
    <?php endif; ?>

    <span class="current">Page <?= $page ?> of <?= $totalPages ?></span>

    <?php if ($page < $totalPages): ?>
        <a href="<?= pe(purchasePageUrl($page + 1, $search, $status)) ?>">Next</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<p class="muted"><?= number_format($totalRecords) ?> purchase record(s) found.</p>

</div>
</div>
</body>
</html>
