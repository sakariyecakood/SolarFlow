<?php

require_once __DIR__ . '/common.php';
expenseRequireManage($pdo);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    expenseFlash('error', 'Invalid expense ID.');
    expenseRedirect('index.php');
}

$stmt = $pdo->prepare("SELECT * FROM expenses WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$expense = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$expense) {
    expenseFlash('error', 'Expense record not found.');
    expenseRedirect('index.php');
}

$categories = expenseGetCategories($pdo);

$paymentStmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM expense_payments
    WHERE expense_id = ?
");
$paymentStmt->execute([$id]);
$totalPaid = round((float)$paymentStmt->fetchColumn(), 2);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    expenseVerifyCsrf();

    $title = trim($_POST['expense_title'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $amountInput = trim($_POST['amount'] ?? '0');
    $amount = is_numeric($amountInput) ? round((float)$amountInput, 2) : 0;
    $method = $_POST['payment_method'] ?? 'cash';
    $date = trim($_POST['expense_date'] ?? '');
    $vendor = trim($_POST['vendor_name'] ?? '');
    $reference = trim($_POST['reference_number'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    $methods = ['cash', 'bank_transfer', 'mobile_money', 'cheque', 'other'];

    $categoryCheck = $pdo->prepare("
        SELECT id FROM expense_categories WHERE id = ? LIMIT 1
    ");
    $categoryCheck->execute([$categoryId]);

    $errors = [];
    if ($title === '') $errors[] = 'Expense title is required.';
    if (!$categoryCheck->fetchColumn()) $errors[] = 'Please select a valid category.';
    if (!is_numeric($amountInput) || $amount <= 0) $errors[] = 'Expense amount must be greater than zero.';
    if ($amount < $totalPaid) $errors[] = 'Total expense cannot be less than the amount already paid.';
    if (!in_array($method, $methods, true)) $errors[] = 'Invalid payment method.';

    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
        $errors[] = 'Please enter a valid expense date.';
    }

    if ($errors) {
        expenseFlash('error', implode(' ', $errors));
        expenseRedirect('edit.php?id=' . $id);
    }

    try {
        $pdo->beginTransaction();

        $lockStmt = $pdo->prepare("
            SELECT id, amount FROM expenses WHERE id = ? FOR UPDATE
        ");
        $lockStmt->execute([$id]);
        $lockedExpense = $lockStmt->fetch(PDO::FETCH_ASSOC);

        if (!$lockedExpense) {
            throw new RuntimeException('Expense record no longer exists.');
        }

        $paidStmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM expense_payments
            WHERE expense_id = ?
        ");
        $paidStmt->execute([$id]);
        $currentPaid = round((float)$paidStmt->fetchColumn(), 2);

        if ($amount < $currentPaid) {
            throw new RuntimeException('Total expense cannot be less than the amount already paid.');
        }

        $paymentStatus = expensePaymentStatus($amount, $currentPaid);

        $update = $pdo->prepare("
            UPDATE expenses
            SET category_id = ?, expense_title = ?, amount = ?, amount_paid = ?,
                payment_method = ?, payment_status = ?, expense_date = ?,
                vendor_name = ?, reference_number = ?, notes = ?
            WHERE id = ?
        ");
        $update->execute([
            $categoryId, $title, $amount, $currentPaid, $method, $paymentStatus,
            $date, $vendor !== '' ? $vendor : null,
            $reference !== '' ? $reference : null,
            $notes !== '' ? $notes : null, $id
        ]);

        $pdo->commit();
        expenseFlash('success', 'Expense updated successfully. Payment history was preserved.');
        expenseRedirect('view.php?id=' . $id);

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Expense update error: ' . $e->getMessage());
        expenseFlash(
            'error',
            $e instanceof RuntimeException ? $e->getMessage() : 'Unable to update this expense. Please try again.'
        );
        expenseRedirect('edit.php?id=' . $id);
    }
}

$outstanding = round((float)$expense['amount'] - $totalPaid, 2);
expenseHeader('Edit Expense');
?>

<div class="page-title">
    <h1>Edit Expense</h1>
    <p>Update expense information without changing payment history.</p>
</div>

<?php expenseShowFlash(); ?>

<div class="panel">
    <div class="topbar">
        <div>
            <h2><?= expenseEscape($expense['expense_number']) ?></h2>
            <p><?= expenseEscape($expense['expense_title']) ?></p>
        </div>
        <a href="view.php?id=<?= (int)$id ?>" class="btn btn-secondary">Back to Details</a>
    </div>
    <div class="detail-row"><span>Total Already Paid</span><strong><?= expenseMoney($totalPaid) ?></strong></div>
    <div class="detail-row"><span>Outstanding Balance</span><strong><?= expenseMoney($outstanding) ?></strong></div>
    <div class="detail-row">
        <span>Payment Status</span>
        <strong><span class="badge <?= expenseEscape(expensePaymentStatus((float)$expense['amount'], $totalPaid)) ?>">
            <?= expenseEscape(ucfirst(expensePaymentStatus((float)$expense['amount'], $totalPaid))) ?>
        </span></strong>
    </div>
</div>

<div class="panel">
    <h2>Expense Information</h2>
    <form method="POST" action="edit.php?id=<?= (int)$id ?>">
        <?= expenseCsrfField() ?>
        <div class="form-grid">
            <div class="form-group">
                <label for="expense_title">Expense Title *</label>
                <input type="text" id="expense_title" name="expense_title" value="<?= expenseEscape($expense['expense_title']) ?>" required>
            </div>
            <div class="form-group">
                <label for="category_id">Category *</label>
                <select id="category_id" name="category_id" required>
                    <option value="">Select Category</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int)$category['id'] ?>" <?= (int)$expense['category_id'] === (int)$category['id'] ? 'selected' : '' ?>>
                            <?= expenseEscape($category['category_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="amount">Total Expense Amount *</label>
                <input type="number" id="amount" name="amount" min="0.01" step="0.01" value="<?= expenseEscape($expense['amount']) ?>" required>
                <small>This amount cannot be lower than <?= expenseMoney($totalPaid) ?> already paid.</small>
            </div>
            <div class="form-group">
                <label for="payment_method">Original Payment Method</label>
                <select id="payment_method" name="payment_method" required>
                    <?php $methods = ['cash'=>'Cash','bank_transfer'=>'Bank Transfer','mobile_money'=>'Mobile Money','cheque'=>'Cheque','other'=>'Other']; ?>
                    <?php foreach ($methods as $value => $label): ?>
                        <option value="<?= expenseEscape($value) ?>" <?= $expense['payment_method'] === $value ? 'selected' : '' ?>>
                            <?= expenseEscape($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="expense_date">Expense Date *</label>
                <input type="date" id="expense_date" name="expense_date" value="<?= expenseEscape($expense['expense_date']) ?>" required>
            </div>
            <div class="form-group">
                <label for="vendor_name">Vendor / Paid To</label>
                <input type="text" id="vendor_name" name="vendor_name" value="<?= expenseEscape($expense['vendor_name'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="reference_number">Reference Number</label>
                <input type="text" id="reference_number" name="reference_number" value="<?= expenseEscape($expense['reference_number'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="notes">Notes</label>
                <textarea id="notes" name="notes" rows="4"><?= expenseEscape($expense['notes'] ?? '') ?></textarea>
            </div>
        </div>
        <div class="actions">
            <button type="submit" class="btn btn-primary">Save Changes</button>
            <a href="view.php?id=<?= (int)$id ?>" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>
<?php expenseFooter(); ?>
