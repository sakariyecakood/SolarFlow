<?php

require_once __DIR__ . '/common.php';
$canManageExpenses = expenseCanManage($pdo);

$expenseId = filter_input(INPUT_GET, 'expense_id', FILTER_VALIDATE_INT);
$sql = "
    SELECT ep.id, ep.payment_number, ep.expense_id, ep.amount,
        ep.payment_method, ep.payment_reference, ep.payment_date,
        ep.notes, ep.recorded_by, ep.created_at,
        e.expense_number, e.expense_title
    FROM expense_payments ep
    INNER JOIN expenses e ON e.id = ep.expense_id
";
$params = [];
if ($expenseId && $expenseId > 0) {
    $sql .= " WHERE ep.expense_id = ?";
    $params[] = $expenseId;
}
$sql .= " ORDER BY ep.payment_date DESC, ep.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalPayments = 0;
foreach ($payments as $payment) $totalPayments += (float)$payment['amount'];

expenseHeader('Expense Payment History');
?>
<div class="page-title">
    <h1>Expense Payment History</h1>
    <p>Review and track all recorded expense payments.</p>
</div>
<?php expenseShowFlash(); ?>

<div class="cards">
    <div class="card"><span>Total Payments</span><strong><?= count($payments) ?></strong></div>
    <div class="card"><span>Total Amount Paid</span><strong><?= expenseMoney($totalPayments) ?></strong></div>
</div>

<div class="panel">
    <div class="actions" style="margin-bottom:18px;">
        <a class="btn btn-secondary" href="index.php">Back to Expenses</a>
        <?php if ($canManageExpenses && $expenseId && $expenseId > 0): ?>
            <a class="btn btn-primary" href="add_payment.php?expense_id=<?= (int)$expenseId ?>">Add Payment</a>
        <?php endif; ?>
        <?php if ($expenseId && $expenseId > 0): ?>
            <a class="btn btn-secondary" href="view.php?id=<?= (int)$expenseId ?>">View Expense</a>
        <?php endif; ?>
    </div>

    <div class="table-wrap">
        <table>
            <thead><tr>
                <th>Payment Number</th><th>Expense</th><th>Payment Date</th>
                <th>Method</th><th>Reference</th><th>Amount</th><th>Recorded By</th>
            </tr></thead>
            <tbody>
            <?php if (!$payments): ?>
                <tr><td colspan="7" class="empty">No payment records found.</td></tr>
            <?php else: foreach ($payments as $payment): ?>
                <tr>
                    <td><strong><?= expenseEscape($payment['payment_number']) ?></strong></td>
                    <td><?= expenseEscape($payment['expense_title']) ?><br><small><?= expenseEscape($payment['expense_number']) ?></small></td>
                    <td><?= expenseEscape($payment['payment_date']) ?></td>
                    <td><?= expenseEscape(ucwords(str_replace('_', ' ', $payment['payment_method']))) ?></td>
                    <td><?= expenseEscape($payment['payment_reference'] ?: '—') ?></td>
                    <td><strong><?= expenseMoney($payment['amount']) ?></strong></td>
                    <td><?= $payment['recorded_by'] ? 'User #' . (int)$payment['recorded_by'] : 'System / Unknown' ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php expenseFooter(); ?>
