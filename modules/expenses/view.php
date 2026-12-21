<?php

require_once __DIR__ . '/common.php';
$canManageExpenses = expenseCanManage($pdo);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    expenseFlash('error', 'Invalid expense ID.');
    expenseRedirect('index.php');
}

$stmt = $pdo->prepare("
    SELECT e.*, c.category_name, u.full_name AS created_by_name
    FROM expenses e
    INNER JOIN expense_categories c ON c.id = e.category_id
    LEFT JOIN users u ON u.id = e.created_by
    WHERE e.id = ? LIMIT 1
");
$stmt->execute([$id]);
$expense = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$expense) {
    expenseFlash('error', 'Expense record not found.');
    expenseRedirect('index.php');
}

$paymentStmt = $pdo->prepare("
    SELECT ep.*, u.full_name AS recorded_by_name
    FROM expense_payments ep
    LEFT JOIN users u ON u.id = ep.recorded_by
    WHERE ep.expense_id = ?
    ORDER BY ep.payment_date DESC, ep.id DESC
");
$paymentStmt->execute([$id]);
$payments = $paymentStmt->fetchAll(PDO::FETCH_ASSOC);

$totalAmount = (float)$expense['amount'];
$totalPaid = 0;
foreach ($payments as $payment) $totalPaid += (float)$payment['amount'];
$totalPaid = round($totalPaid, 2);
$outstanding = max(0, round($totalAmount - $totalPaid, 2));
$status = expensePaymentStatus($totalAmount, $totalPaid);

/*
 * This is a read-only page. Do not update expenses during a GET request.
 * Payment history is used to calculate the displayed totals and status.
 */
expenseHeader('Expense Details');
?>
<div class="page-title">
    <h1>Expense Details</h1>
    <p>Review expense information, financial summary and payment history.</p>
</div>
<?php expenseShowFlash(); ?>

<div class="cards">
    <div class="card"><span>Total Expense</span><strong><?= expenseMoney($totalAmount) ?></strong></div>
    <div class="card"><span>Total Paid</span><strong><?= expenseMoney($totalPaid) ?></strong></div>
    <div class="card"><span>Outstanding Balance</span><strong><?= expenseMoney($outstanding) ?></strong></div>
    <div class="card"><span>Payment Status</span><strong><span class="badge <?= expenseEscape($status) ?>"><?= expenseEscape(ucfirst($status)) ?></span></strong></div>
</div>

<div class="panel">
    <div class="topbar">
        <div><h2><?= expenseEscape($expense['expense_number']) ?></h2><p><?= expenseEscape($expense['expense_title']) ?></p></div>
        <div class="actions">
            <?php if ($canManageExpenses): ?>
                <a href="edit.php?id=<?= (int)$id ?>" class="btn btn-primary">Edit Expense</a>
            <?php endif; ?>
            <a href="index.php" class="btn btn-secondary">Back</a>
        </div>
    </div>

    <div class="detail-row"><span>Expense Title</span><strong><?= expenseEscape($expense['expense_title']) ?></strong></div>
    <div class="detail-row"><span>Category</span><strong><?= expenseEscape($expense['category_name']) ?></strong></div>
    <div class="detail-row"><span>Expense Date</span><strong><?= expenseEscape($expense['expense_date']) ?></strong></div>
    <div class="detail-row"><span>Vendor / Paid To</span><strong><?= expenseEscape($expense['vendor_name'] ?: '—') ?></strong></div>
    <div class="detail-row"><span>Reference Number</span><strong><?= expenseEscape($expense['reference_number'] ?: '—') ?></strong></div>
    <div class="detail-row"><span>Original Payment Method</span><strong><?= expenseEscape(ucwords(str_replace('_', ' ', $expense['payment_method']))) ?></strong></div>
    <div class="detail-row"><span>Total Amount</span><strong><?= expenseMoney($totalAmount) ?></strong></div>
    <div class="detail-row"><span>Total Paid</span><strong><?= expenseMoney($totalPaid) ?></strong></div>
    <div class="detail-row"><span>Outstanding</span><strong><?= expenseMoney($outstanding) ?></strong></div>
    <div class="detail-row"><span>Payment Status</span><strong><span class="badge <?= expenseEscape($status) ?>"><?= expenseEscape(ucfirst($status)) ?></span></strong></div>
    <div class="detail-row"><span>Created By</span><strong><?= expenseEscape($expense['created_by_name'] ?: 'System') ?></strong></div>
    <div class="detail-row"><span>Created At</span><strong><?= expenseEscape($expense['created_at']) ?></strong></div>
    <div class="detail-row"><span>Notes</span><strong><?= nl2br(expenseEscape($expense['notes'] ?: 'No notes')) ?></strong></div>
</div>

<div class="panel">
    <div class="topbar">
        <div><h2>Payment History</h2><p>All payments recorded against this expense.</p></div>
        <div class="actions">
            <?php if ($canManageExpenses && $outstanding > 0): ?>
                <a href="add_payment.php?expense_id=<?= (int)$id ?>" class="btn btn-primary">+ Add Payment</a>
            <?php elseif ($outstanding <= 0): ?>
                <span class="badge paid">Fully Paid</span>
            <?php endif; ?>
            <a href="payments.php?expense_id=<?= (int)$id ?>" class="btn btn-secondary">View All Payments</a>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead><tr><th>Payment Number</th><th>Payment Date</th><th>Payment Method</th><th>Reference</th><th>Amount</th><th>Recorded By</th></tr></thead>
            <tbody>
            <?php if (!$payments): ?>
                <tr><td colspan="6" class="empty">No payment history available for this expense.</td></tr>
            <?php else: foreach ($payments as $payment): ?>
                <tr>
                    <td><strong><?= expenseEscape($payment['payment_number']) ?></strong></td>
                    <td><?= expenseEscape($payment['payment_date']) ?></td>
                    <td><?= expenseEscape(ucwords(str_replace('_', ' ', $payment['payment_method']))) ?></td>
                    <td><?= expenseEscape($payment['payment_reference'] ?: '—') ?></td>
                    <td><strong><?= expenseMoney($payment['amount']) ?></strong></td>
                    <td><?= expenseEscape($payment['recorded_by_name'] ?: 'System / Unknown') ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <div class="detail-row"><span>Number of Payments</span><strong><?= count($payments) ?></strong></div>
    <div class="detail-row"><span>Total Payments Amount</span><strong><?= expenseMoney($totalPaid) ?></strong></div>
    <div class="detail-row"><span>Remaining Balance</span><strong><?= expenseMoney($outstanding) ?></strong></div>
</div>

<?php if ($canManageExpenses): ?>
<div class="panel">
    <h2>Delete Expense</h2>
    <?php if ($payments): ?>
        <div class="alert error">This expense has payment history. Deletion is restricted to protect financial records.</div>
    <?php else: ?>
        <p>Only delete this record if you are certain it was entered incorrectly.</p>
        <form method="POST" action="delete.php" onsubmit="return confirm('Are you sure you want to delete this expense?');">
            <?= expenseCsrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <button class="btn btn-danger" type="submit">Delete Expense</button>
        </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php expenseFooter(); ?>
