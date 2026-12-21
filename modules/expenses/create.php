
<?php

require_once __DIR__ . '/common.php';

expenseRequireManage($pdo);

$categories = expenseGetCategories($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
expenseVerifyCsrf();

$title = trim($_POST['expense_title'] ?? '');
$categoryId = (int)($_POST['category_id'] ?? 0);
$amount = round((float)($_POST['amount'] ?? 0), 2);
$amountPaid = round((float)($_POST['amount_paid'] ?? 0), 2);
$method = $_POST['payment_method'] ?? 'cash';
$date = $_POST['expense_date'] ?? '';
$vendor = trim($_POST['vendor_name'] ?? '');
$reference = trim($_POST['reference_number'] ?? '');
$notes = trim($_POST['notes'] ?? '');

$methods = [
'cash',
'bank_transfer',
'mobile_money',
'cheque',
'other'
];

$categoryCheck = $pdo->prepare("
SELECT id FROM expense_categories
WHERE id = ? AND category_status = 'active'
");
$categoryCheck->execute([$categoryId]);

$dateObject = DateTime::createFromFormat('Y-m-d', $date);

$errors = [];

if ($title === '') {
$errors[] = 'Expense title is required.';
}

if (!$categoryCheck->fetchColumn()) {
$errors[] = 'Select a valid active category.';
}

if ($amount <= 0) {
$errors[] = 'Amount must be greater than zero.';
}

if ($amountPaid < 0 || $amountPaid > $amount) {
$errors[] = 'Amount paid cannot exceed the expense total.';
}

if (!in_array($method, $methods, true)) {
$errors[] = 'Invalid payment method.';
}

if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
$errors[] = 'Invalid expense date.';
}

if ($errors) {
expenseFlash('error', implode(' ', $errors));
expenseRedirect('create.php');
}

$expenseNumber = 'EXP-' . date('Ymd') . '-' .
strtoupper(bin2hex(random_bytes(3)));

try {
$pdo->beginTransaction();

// Create expense initially with zero paid.
$stmt = $pdo->prepare("
INSERT INTO expenses (
expense_number,
category_id,
expense_title,
amount,
amount_paid,
payment_method,
payment_status,
expense_date,
vendor_name,
reference_number,
notes,
created_by
) VALUES (?, ?, ?, ?, 0, ?, 'unpaid', ?, ?, ?, ?, ?)
");

$stmt->execute([
$expenseNumber,
$categoryId,
$title,
$amount,
$method,
$date,
$vendor ?: null,
$reference ?: null,
$notes ?: null,
$_SESSION['user_id']
]);

$expenseId = (int)$pdo->lastInsertId();

// Record initial payment in payment history.
if ($amountPaid > 0) {
$paymentNumber = 'EXPAY-' . date('Ymd') . '-' .
strtoupper(bin2hex(random_bytes(4)));

$payment = $pdo->prepare("
INSERT INTO expense_payments (
expense_id,
payment_number,
amount,
payment_method,
payment_reference,
payment_date,
notes,
recorded_by
) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
");

$payment->execute([
$expenseId,
$paymentNumber,
$amountPaid,
$method,
$reference ?: null,
$date,
'Initial payment when expense was created.',
$_SESSION['user_id']
]);

$status = expensePaymentStatus($amount, $amountPaid);

$update = $pdo->prepare("
UPDATE expenses
SET amount_paid = ?, payment_status = ?
WHERE id = ?
");

$update->execute([
$amountPaid,
$status,
$expenseId
]);
}

$pdo->commit();

expenseFlash('success', 'Expense created successfully.');
expenseRedirect('view.php?id=' . $expenseId);

} catch (Throwable $e) {
if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log('Expense creation error: ' . $e->getMessage());

expenseFlash('error', 'Unable to create expense. Please try again.');
expenseRedirect('create.php');
}
}

$data = [
'expense_title' => '',
'category_id' => 0,
'amount' => '',
'amount_paid' => '0.00',
'payment_method' => 'cash',
'expense_date' => date('Y-m-d'),
'vendor_name' => '',
'reference_number' => '',
'notes' => ''
];

expenseRenderForm(
'Add New Expense',
'create.php',
$data,
$categories
);
