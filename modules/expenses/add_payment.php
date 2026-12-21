
<?php

require_once __DIR__ . '/common.php';

expenseRequireManage($pdo);

$expenseId = filter_input(INPUT_GET, 'expense_id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
$expenseId = filter_input(INPUT_POST, 'expense_id', FILTER_VALIDATE_INT);
}

if (!$expenseId || $expenseId < 1) {
expenseFlash('error', 'Invalid expense record.');
expenseRedirect('index.php');
}

$stmt = $pdo->prepare("
SELECT
e.*,
c.category_name
FROM expenses e
INNER JOIN expense_categories c ON c.id = e.category_id
WHERE e.id = ?
LIMIT 1
");
$stmt->execute([$expenseId]);
$expense = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$expense) {
expenseFlash('error', 'The requested expense could not be found.');
expenseRedirect('index.php');
}

$methods = [
'cash',
'bank_transfer',
'mobile_money',
'cheque',
'other'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
expenseVerifyCsrf();

$amount = trim($_POST['amount'] ?? '');
$method = trim($_POST['payment_method'] ?? 'cash');
$reference = trim($_POST['payment_reference'] ?? '');
$date = trim($_POST['payment_date'] ?? '');
$notes = trim($_POST['notes'] ?? '');

$errors = [];

if (!is_numeric($amount) || (float)$amount <= 0) {
$errors[] = 'Enter a valid payment amount greater than zero.';
}

if (!in_array($method, $methods, true)) {
$errors[] = 'Select a valid payment method.';
}

$dateObject = DateTime::createFromFormat('Y-m-d', $date);

if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
$errors[] = 'Enter a valid payment date.';
}

if (strlen($reference) > 100) {
$errors[] = 'Payment reference cannot exceed 100 characters.';
}

if ($errors) {
expenseFlash('error', implode(' ', $errors));
} else {
try {
$pdo->beginTransaction();

// Lock the expense while calculating its outstanding balance.
$lock = $pdo->prepare("
SELECT id, amount
FROM expenses
WHERE id = ?
FOR UPDATE
");
$lock->execute([$expenseId]);
$lockedExpense = $lock->fetch(PDO::FETCH_ASSOC);

if (!$lockedExpense) {
throw new RuntimeException('Expense record no longer exists.');
}

// Payment history is the source of truth.
$sumStmt = $pdo->prepare("
SELECT COALESCE(SUM(amount), 0)
FROM expense_payments
WHERE expense_id = ?
");
$sumStmt->execute([$expenseId]);
$alreadyPaid = (float)$sumStmt->fetchColumn();

$totalAmount = (float)$lockedExpense['amount'];
$paymentAmount = round((float)$amount, 2);
$outstanding = round($totalAmount - $alreadyPaid, 2);

if ($paymentAmount > $outstanding + 0.001) {
throw new RuntimeException(
'Payment exceeds the outstanding balance of ' .
expenseMoney(max(0, $outstanding)) . '.'
);
}

if ($outstanding <= 0) {
throw new RuntimeException(
'This expense has already been fully paid.'
);
}

$paymentNumber = 'EXPAY-' .
date('Ymd') . '-' .
strtoupper(bin2hex(random_bytes(4)));

$insert = $pdo->prepare("
INSERT INTO expense_payments (
expense_id,
payment_number,
amount,
payment_method,
payment_reference,
payment_date,
notes,
recorded_by
) VALUES (
:expense_id,
:payment_number,
:amount,
:payment_method,
:payment_reference,
:payment_date,
:notes,
:recorded_by
)
");

$insert->execute([
':expense_id' => $expenseId,
':payment_number' => $paymentNumber,
':amount' => $paymentAmount,
':payment_method' => $method,
':payment_reference' => $reference !== '' ? $reference : null,
':payment_date' => $date,
':notes' => $notes !== '' ? $notes : null,
':recorded_by' => (int)$_SESSION['user_id']
]);

$newPaid = round($alreadyPaid + $paymentAmount, 2);
$newStatus = expensePaymentStatus($totalAmount, $newPaid);

$update = $pdo->prepare("
UPDATE expenses
SET amount_paid = ?,
payment_status = ?
WHERE id = ?
");
$update->execute([
$newPaid,
$newStatus,
$expenseId
]);

$pdo->commit();

expenseFlash(
'success',
'Payment recorded successfully. Payment Number: ' . $paymentNumber
);

expenseRedirect('payments.php?expense_id=' . $expenseId);

} catch (Throwable $e) {
if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log('Expense payment error: ' . $e->getMessage());

expenseFlash(
'error',
$e instanceof RuntimeException
? $e->getMessage()
: 'Unable to record payment. Please try again.'
);
}
}
}

// Refresh payment totals for the form.
$sumStmt = $pdo->prepare("
SELECT COALESCE(SUM(amount), 0)
FROM expense_payments
WHERE expense_id = ?
");
$sumStmt->execute([$expenseId]);
$totalPaid = (float)$sumStmt->fetchColumn();

$outstanding = max(0, (float)$expense['amount'] - $totalPaid);

expenseHeader('Record Expense Payment');
?>

<div class="page-title">
<h1>Record Expense Payment</h1>
<p>Record a new payment against this expense.</p>
</div>

<?php expenseShowFlash(); ?>

<div class="cards">
<div class="card">
<span>Expense Total</span>
<strong><?= expenseMoney($expense['amount']) ?></strong>
</div>

<div class="card">
<span>Total Paid</span>
<strong><?= expenseMoney($totalPaid) ?></strong>
</div>

<div class="card">
<span>Outstanding Balance</span>
<strong><?= expenseMoney($outstanding) ?></strong>
</div>

<div class="card">
<span>Payment Status</span>
<strong>
<span class="badge <?= expenseEscape(
expensePaymentStatus((float)$expense['amount'], $totalPaid)
) ?>">
<?= expenseEscape(
expensePaymentStatus((float)$expense['amount'], $totalPaid)
) ?>
</span>
</strong>
</div>
</div>

<div class="panel">
<h2><?= expenseEscape($expense['expense_title']) ?></h2>

<div class="detail-row">
<span>Expense Number</span>
<strong><?= expenseEscape($expense['expense_number']) ?></strong>
</div>

<div class="detail-row">
<span>Category</span>
<strong><?= expenseEscape($expense['category_name']) ?></strong>
</div>

<div class="detail-row">
<span>Vendor / Paid To</span>
<strong><?= expenseEscape($expense['vendor_name'] ?: '—') ?></strong>
</div>
</div>

<div class="panel">
<h2>Payment Information</h2>

<?php if ($outstanding <= 0): ?>
<div class="alert success">
This expense has been fully paid. No additional payment is required.
</div>
<?php else: ?>
<form method="POST">
<?= expenseCsrfField() ?>

<input type="hidden" name="expense_id" value="<?= (int)$expenseId ?>">

<div class="form-grid">
<div class="field">
<label>Payment Amount ($) *</label>
<input
type="number"
name="amount"
min="0.01"
max="<?= expenseEscape(number_format($outstanding, 2, '.', '')) ?>"
step="0.01"
required
value="<?= expenseEscape($_POST['amount'] ?? '') ?>"
placeholder="Enter payment amount"
>
<small>
Maximum payable:
<?= expenseMoney($outstanding) ?>
</small>
</div>

<div class="field">
<label>Payment Method *</label>
<select name="payment_method" required>
<?php
$labels = [
'cash' => 'Cash',
'bank_transfer' => 'Bank Transfer',
'mobile_money' => 'Mobile Money',
'cheque' => 'Cheque',
'other' => 'Other'
];
?>

<?php foreach ($labels as $value => $label): ?>
<option
value="<?= expenseEscape($value) ?>"
<?= ($_POST['payment_method'] ?? 'cash') === $value
? 'selected'
: '' ?>
>
<?= expenseEscape($label) ?>
</option>
<?php endforeach; ?>
</select>
</div>

<div class="field">
<label>Payment Date *</label>
<input
type="date"
name="payment_date"
required
value="<?= expenseEscape($_POST['payment_date'] ?? date('Y-m-d')) ?>"
>
</div>

<div class="field">
<label>Payment Reference</label>
<input
type="text"
name="payment_reference"
maxlength="100"
value="<?= expenseEscape($_POST['payment_reference'] ?? '') ?>"
placeholder="Transaction or receipt reference"
>
</div>

<div class="field full">
<label>Notes</label>
<textarea
name="notes"
placeholder="Additional payment details..."
><?= expenseEscape($_POST['notes'] ?? '') ?></textarea>
</div>
</div>

<div class="actions">
<button class="btn btn-primary" type="submit">
Record Payment
</button>

<a
class="btn btn-secondary"
href="payments.php?expense_id=<?= (int)$expenseId ?>"
>
Payment History
</a>

<a class="btn btn-secondary" href="view.php?id=<?= (int)$expenseId ?>">
Cancel
</a>
</div>
</form>
<?php endif; ?>
</div>

<?php expenseFooter(); ?>
