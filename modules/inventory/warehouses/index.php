
        <?php

        session_start();

        if (!isset($_SESSION["user_id"])) {
        header("Location: ../../../auth/login.php");
        exit;
        }

        require_once __DIR__ . "/../../../config/database.php";
        require_once __DIR__ . "/../../../config/permissions.php";
        sf_require_permission($pdo, 'warehouses.view');

        if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        }

        $csrfToken = $_SESSION["csrf_token"];

        function e($value): string
        {
        return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
        }

        $successMessage = $_SESSION["warehouse_success"] ?? "";
        $errorMessage = $_SESSION["warehouse_error"] ?? "";

        unset(
        $_SESSION["warehouse_success"],
        $_SESSION["warehouse_error"]
        );

        $search = trim($_GET["search"] ?? "");

        $page = filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT);
        $page = ($page && $page > 0) ? $page : 1;

        $limit = 10;
        $offset = ($page - 1) * $limit;

        $where = "";
        $params = [];

        if ($search !== "") {
        $where = "
        WHERE w.warehouse_name LIKE :name
        OR w.location LIKE :location
        ";

        $searchValue = "%" . $search . "%";

        $params = [
        "name" => $searchValue,
        "location" => $searchValue
        ];
        }

        try {

        $countSql = "
        SELECT COUNT(*)
        FROM warehouses w
        $where
        ";

        $countStmt = $pdo->prepare($countSql);
        $countStmt->execute($params);

        $totalWarehouses = (int) $countStmt->fetchColumn();

        $totalPages = max(
        1,
        (int) ceil($totalWarehouses / $limit)
        );

        if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $limit;
        }

        $sql = "
        SELECT
        w.id,
        w.warehouse_name,
        w.location,
        w.created_at,
        COUNT(DISTINCT sm.product_id) AS product_count,
        COUNT(sm.id) AS movement_count
        FROM warehouses w
        LEFT JOIN stock_movements sm
        ON sm.warehouse_id = w.id
        $where
        GROUP BY
        w.id,
        w.warehouse_name,
        w.location,
        w.created_at
        ORDER BY w.id DESC
        LIMIT :limit OFFSET :offset
        ";

        $stmt = $pdo->prepare($sql);

        foreach ($params as $key => $value) {
        $stmt->bindValue(
        ":" . $key,
        $value,
        PDO::PARAM_STR
        );
        }

        $stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
        $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);

        $stmt->execute();

        $warehouses = $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $exception) {

        error_log($exception->getMessage());

        exit("Unable to load warehouse records. Please check the database.");
        }

        function pageUrl(int $pageNumber, string $search): string
        {
        return "?page=" . $pageNumber .
        "&search=" . urlencode($search);
        }

        ?>

        <!DOCTYPE html>
        <html lang="en">

        <head>

        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>Warehouse Management | SolarFlow</title>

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
        border: none;
        border-radius: 7px;
        font-size: 14px;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        }

        .btn-primary {
        background: #2563eb;
        color: #fff;
        }

        .btn-primary:hover {
        background: #1d4ed8;
        }

        .notification {
        margin-bottom: 20px;
        padding: 14px 18px;
        border-radius: 8px;
        font-size: 14px;
        }

        .notification.success {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        color: #166534;
        }

        .notification.error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #b91c1c;
        }

        .summary-card {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 22px;
        padding: 22px;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        }

        .summary-card h2 {
        margin: 0 0 8px;
        color: #64748b;
        font-size: 15px;
        font-weight: 500;
        }

        .summary-card strong {
        color: #0f172a;
        font-size: 30px;
        }

        .summary-icon {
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
        background: #fff;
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
        color: #fff;
        font-weight: 600;
        cursor: pointer;
        }

        .table-wrapper {
        width: 100%;
        overflow-x: auto;
        }

        table {
        width: 100%;
        min-width: 850px;
        border-collapse: collapse;
        }

        th,
        td {
        padding: 15px 12px;
        border-bottom: 1px solid #e2e8f0;
        text-align: left;
        font-size: 13px;
        }

        th {
        background: #f8fafc;
        color: #475569;
        font-weight: 600;
        white-space: nowrap;
        }

        td {
        color: #334155;
        }

        .warehouse-name {
        color: #0f172a;
        font-weight: 600;
        }

        .count-badge {
        display: inline-block;
        padding: 5px 10px;
        border-radius: 20px;
        background: #eff6ff;
        color: #1d4ed8;
        font-size: 12px;
        font-weight: 600;
        }

        .actions {
        display: flex;
        align-items: center;
        gap: 12px;
        }

        .edit-link {
        color: #2563eb;
        font-weight: 600;
        text-decoration: none;
        }

        .edit-link:hover {
        text-decoration: underline;
        }

        .delete-form {
        display: inline;
        margin: 0;
        }

        .delete-button {
        padding: 7px 11px;
        border: 1px solid #fecaca;
        border-radius: 6px;
        background: #fef2f2;
        color: #b91c1c;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        }

        .delete-button:hover {
        background: #fee2e2;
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
        color: #fff;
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

        <a href="../../../index.php" class="back-link">
        &larr; Back to Dashboard
        </a>

        <div class="page-header">

        <div>
        <h1>Warehouse Management</h1>

        <p>
        Manage your storage locations and warehouse records.
        </p>
        </div>

        <a href="create.php" class="btn btn-primary">
        + Add Warehouse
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

        <div class="summary-card">

        <div>
        <h2>Registered Warehouses</h2>

        <strong>
        <?= number_format($totalWarehouses) ?>
        </strong>
        </div>

        <div class="summary-icon">
        &#9638;
        </div>

        </div>

        <div class="content-card">

        <form method="GET" class="search-form">

        <input
        type="text"
        name="search"
        placeholder="Search warehouse name or location..."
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
        <th>Warehouse Name</th>
        <th>Location</th>
        <th>Products Tracked</th>
        <th>Stock Movements</th>
        <th>Date Created</th>
        <th>Actions</th>
        </tr>
        </thead>

        <tbody>

        <?php if ($warehouses): ?>

        <?php foreach ($warehouses as $warehouse): ?>

        <tr>

        <td class="warehouse-name">
        <?= e($warehouse["warehouse_name"]) ?>
        </td>

        <td>
        <?= e($warehouse["location"] ?: "Not specified") ?>
        </td>

        <td>
        <span class="count-badge">
        <?= (int) $warehouse["product_count"] ?>
        </span>
        </td>

        <td>
        <?= number_format((int) $warehouse["movement_count"]) ?>
        </td>

        <td>
        <?= e(date(
        "d M Y",
        strtotime($warehouse["created_at"])
        )) ?>
        </td>

        <td>

        <div class="actions">

        <a
        class="edit-link"
        href="edit.php?id=<?= (int) $warehouse["id"] ?>"
        >
        Edit
        </a>

        <form
        action="delete.php"
        method="POST"
        class="delete-form"
        onsubmit="return confirm('Are you sure you want to delete this warehouse? This action cannot be undone.');"
        >

        <input
        type="hidden"
        name="csrf_token"
        value="<?= e($csrfToken) ?>"
        >

        <input
        type="hidden"
        name="id"
        value="<?= (int) $warehouse["id"] ?>"
        >

        <button
        type="submit"
        class="delete-button"
        >
        Delete
        </button>

        </form>

        </div>

        </td>

        </tr>

        <?php endforeach; ?>

        <?php else: ?>

        <tr>
        <td colspan="6" class="empty-state">
        No warehouses found. Add your first warehouse to get started.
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

        <span class="disabled">Previous</span>

        <?php endif; ?>

        <span class="current">
        Page <?= $page ?> of <?= $totalPages ?>
        </span>

        <?php if ($page < $totalPages): ?>

        <a href="<?= e(pageUrl($page + 1, $search)) ?>">
        Next
        </a>

        <?php else: ?>

        <span class="disabled">Next</span>

        <?php endif; ?>

        </div>

        <?php endif; ?>

        </div>

        </div>

        </body>
        </html>
