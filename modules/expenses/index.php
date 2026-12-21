<?php

require_once __DIR__ . '/common.php';
$canManageExpenses = expenseCanManage($pdo);

$search = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';
$allowedStatuses = ['paid', 'partial', 'unpaid'];
if (!in_array($status, $allowedStatuses, true)) $status = '';

$limit = 15;
$page = max(1, (int)($_GET['page'] ?? 1));

$paymentJoin = "
LEFT JOIN (
    SELECT expense_id, SUM(amount) AS paid_total
    FROM expense_payments GROUP BY expense_id
) p ON p.expense_id = e.id
";
$paidExpression = "COALESCE(p.paid_total, 0)";
$statusExpression = "
CASE
    WHEN $paidExpression <= 0 THEN 'unpaid'
    WHEN $paidExpression >= e.amount THEN 'paid'
    ELSE 'partial'
END
";

$conditions = [];
$params = [];
if ($search !== '') {
    $conditions[] = "(e.expense_number LIKE ? OR e.expense_title LIKE ? OR e.vendor_name LIKE ? OR c.category_name LIKE ?)";
    $term = '%' . $search . '%';
    $params = array_merge($params, [$term, $term, $term, $term]);
}
if ($status !== '') {
    $conditions[] = "($statusExpression) = ?";
    $params[] = $status;
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

$countStmt = $pdo->prepare("
    SELECT COUNT(*) FROM expenses e
    INNER JOIN expense_categories c ON c.id = e.category_id
    $paymentJoin $where
");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $limit));
$page = min($page, $totalPages);
$offset = ($page - 1) * $limit;

$stmt = $pdo->prepare("
    SELECT e.*, c.category_name,
        $paidExpression AS paid_total,
        GREATEST(e.amount - $paidExpression, 0) AS due_total,
        $statusExpression AS calculated_status
    FROM expenses e
    INNER JOIN expense_categories c ON c.id = e.category_id
    $paymentJoin $where
    ORDER BY e.expense_date DESC, e.id DESC
    LIMIT $limit OFFSET $offset
");
$stmt->execute($params);
$expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

$summary = $pdo->query("
    SELECT
        COALESCE(SUM(e.amount), 0) AS total_amount,
        COALESCE(SUM(COALESCE(p.paid_total, 0)), 0) AS total_paid,
        COALESCE(SUM(GREATEST(e.amount - COALESCE(p.paid_total, 0), 0)), 0) AS total_due,
        COUNT(*) AS total_expenses,
        SUM(CASE WHEN COALESCE(p.paid_total, 0) <= 0 THEN 1 ELSE 0 END) AS unpaid_count,
        SUM(CASE WHEN COALESCE(p.paid_total, 0) > 0 AND COALESCE(p.paid_total, 0) < e.amount THEN 1 ELSE 0 END) AS partial_count,
        SUM(CASE WHEN COALESCE(p.paid_total, 0) >= e.amount THEN 1 ELSE 0 END) AS paid_count
    FROM expenses e
    LEFT JOIN (
        SELECT expense_id, SUM(amount) AS paid_total
        FROM expense_payments GROUP BY expense_id
    ) p ON p.expense_id = e.id
")->fetch(PDO::FETCH_ASSOC);

expenseHeader('Expenses Management');
?>
<div class="page-title">
    <h1>Expenses Management</h1>
    <p>Track and manage your company's operating expenses.</p>
</div>
<?php expenseShowFlash(); ?>

<div class="cards">
    <div class="card"><span>Total Expenses</span><strong><?= expenseMoney($summary['total_amount']) ?></strong></div>
    <div class="card"><span>Total Paid</span><strong><?= expenseMoney($summary['total_paid']) ?></strong></div>
    <div class="card"><span>Outstanding Balance</span><strong><?= expenseMoney($summary['total_due']) ?></strong></div>
    <div class="card"><span>Expense Records</span><strong><?= number_format((int)$summary['total_expenses']) ?></strong></div>
    <div class="card"><span>Fully Paid</span><strong><?= number_format((int)$summary['paid_count']) ?></strong></div>
    <div class="card"><span>Partially Paid</span><strong><?= number_format((int)$summary['partial_count']) ?></strong></div>
    <div class="card"><span>Unpaid</span><strong><?= number_format((int)$summary['unpaid_count']) ?></strong></div>
</div>

<div class="panel">
    <div class="topbar">
        <div><h2>Expense Records</h2><p><?= number_format($totalRows) ?> matching records</p></div>
        <?php if ($canManageExpenses): ?>
            <a href="create.php" class="btn btn-primary">+ Add Expense</a>
        <?php endif; ?>
    </div>

    <form method="GET" class="filters">
        <input type="text" name="q" value="<?= expenseEscape($search) ?>" placeholder="Search expenses...">
        <select name="status">
            <option value="">All Payment Statuses</option>
            <option value="paid" <?= $status === 'paid' ? 'selected' : '' ?>>Paid</option>
            <option value="partial" <?= $status === 'partial' ? 'selected' : '' ?>>Partial</option>
            <option value="unpaid" <?= $status === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
        </select>
        <button class="btn btn-primary" type="submit">Search</button>
        <a href="index.php" class="btn btn-secondary">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead><tr>
                <th>Expense Number</th><th>Title</th><th>Category</th><th>Date</th>
                <th>Total</th><th>Paid</th><th>Due</th><th>Status</th><th>Actions</th>
            </tr></thead>
            <tbody>
            <?php if (!$expenses): ?>
                <tr><td colspan="9" class="empty">No expense records found.</td></tr>
            <?php else: ?>
                <?php foreach ($expenses as $expense):
                    $paid = (float)$expense['paid_total'];
                    $total = (float)$expense['amount'];
                    $due = (float)$expense['due_total'];
                    $currentStatus = $expense['calculated_status'];
                ?>
                    <tr>
                        <td><strong><?= expenseEscape($expense['expense_number']) ?></strong></td>
                        <td><?= expenseEscape($expense['expense_title']) ?></td>
                        <td><?= expenseEscape($expense['category_name']) ?></td>
                        <td><?= expenseEscape($expense['expense_date']) ?></td>
                        <td><?= expenseMoney($total) ?></td>
                        <td><?= expenseMoney($paid) ?></td>
                        <td><?= expenseMoney($due) ?></td>
                        <td><span class="badge <?= expenseEscape($currentStatus) ?>"><?= expenseEscape(ucfirst($currentStatus)) ?></span></td>
                        <td><div class="actions">
                            <a class="btn btn-primary" href="view.php?id=<?= (int)$expense['id'] ?>">View</a>
                            <?php if ($canManageExpenses): ?>
                                <a class="btn btn-secondary" href="edit.php?id=<?= (int)$expense['id'] ?>">Edit</a>
                                <?php if ($paid <= 0): ?>
                                    <form method="POST" action="delete.php" onsubmit="return confirm('Are you sure you want to delete this expense?');" style="display:inline;">
                                        <?= expenseCsrfField() ?>
                                        <input type="hidden" name="id" value="<?= (int)$expense['id'] ?>">
                                        <button type="submit" class="btn btn-danger">Delete</button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge paid">Payment Protected</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
                <a href="?<?= expenseEscape(http_build_query(['q'=>$search,'status'=>$status,'page'=>$page-1])) ?>">Previous</a>
            <?php endif; ?>
            <?php for ($i=1; $i<=$totalPages; $i++): ?>
                <a class="<?= $page === $i ? 'current' : '' ?>" href="?<?= expenseEscape(http_build_query(['q'=>$search,'status'=>$status,'page'=>$i])) ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($page < $totalPages): ?>
                <a href="?<?= expenseEscape(http_build_query(['q'=>$search,'status'=>$status,'page'=>$page+1])) ?>">Next</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<?php expenseFooter(); ?>
