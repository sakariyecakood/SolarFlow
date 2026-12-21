
<?php

require_once __DIR__ . '/../common.php';

sf_require_permission($pdo, 'sales.manage');

function sfPaymentEscape($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function sfPaymentMoney($amount): string
{
    return '$' . number_format((float) $amount, 2);
}

/*
|--------------------------------------------------------------------------
| Sales Order ID
|--------------------------------------------------------------------------
*/

$rawSalesId = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['sales_id'] ?? null)
    : ($_GET['sales_id'] ?? null);

$salesId = is_scalar($rawSalesId)
    ? filter_var($rawSalesId, FILTER_VALIDATE_INT)
    : false;

if ($salesId === false || $salesId === null || $salesId < 1) {
    salesFlash('error', 'Invalid sales order.');
    salesRedirect('../index.php');
}

/*
|--------------------------------------------------------------------------
| Load Sales Order
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT so.*, c.full_name AS customer_name
    FROM sales_orders so
    INNER JOIN customers c ON c.id = so.customer_id
    WHERE so.id = ?
    LIMIT 1
");

$stmt->execute([$salesId]);
$sale = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sale) {
    salesFlash('error', 'Sales order was not found.');
    salesRedirect('../index.php');
}

/*
|--------------------------------------------------------------------------
| Initial Balance
|--------------------------------------------------------------------------
*/

$total = (float) $sale['total_amount'];
$paid = (float) $sale['amount_paid'];
$balance = max(0, $total - $paid);

$error = '';

$allowedMethods = [
    'cash',
    'bank_transfer',
    'mobile_money',
    'cheque',
    'other'
];

/*
|--------------------------------------------------------------------------
| Form Values
|--------------------------------------------------------------------------
*/

$amountInput = '';
$paymentMethod = 'cash';
$paymentDate = date('Y-m-d');
$reference = '';
$notes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $amountInput = is_scalar($_POST['amount'] ?? null)
        ? trim((string) $_POST['amount'])
        : '';

    $paymentMethod = is_scalar($_POST['payment_method'] ?? null)
        ? trim((string) $_POST['payment_method'])
        : '';

    $paymentDate = is_scalar($_POST['payment_date'] ?? null)
        ? trim((string) $_POST['payment_date'])
        : '';

    $reference = is_scalar($_POST['payment_reference'] ?? null)
        ? trim((string) $_POST['payment_reference'])
        : '';

    $notes = is_scalar($_POST['notes'] ?? null)
        ? trim((string) $_POST['notes'])
        : '';

    /*
    |--------------------------------------------------------------------------
    | CSRF
    |--------------------------------------------------------------------------
    */

    if (!verifySalesCsrf()) {
        $error = 'Your session has expired. Please refresh and try again.';
    }

    /*
    |--------------------------------------------------------------------------
    | Amount Validation
    |--------------------------------------------------------------------------
    */

    $amountCents = 0;

    if (
        !$error &&
        (
            $amountInput === '' ||
            !preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $amountInput)
        )
    ) {
        $error = 'Enter a valid amount with up to two decimal places.';
    }

    if (!$error) {
        $parts = explode('.', $amountInput, 2);

        $whole = (int) $parts[0];

        $fraction = isset($parts[1])
            ? (int) str_pad($parts[1], 2, '0')
            : 0;

        $amountCents = ($whole * 100) + $fraction;

        if ($amountCents <= 0) {
            $error = 'Payment amount must be greater than zero.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Payment Method
    |--------------------------------------------------------------------------
    */

    if (
        !$error &&
        !in_array($paymentMethod, $allowedMethods, true)
    ) {
        $error = 'Select a valid payment method.';
    }

    /*
    |--------------------------------------------------------------------------
    | Payment Date
    |--------------------------------------------------------------------------
    */

    if (!$error) {
        $dateObject = DateTime::createFromFormat('!Y-m-d', $paymentDate);

        if (
            !$dateObject ||
            $dateObject->format('Y-m-d') !== $paymentDate
        ) {
            $error = 'Select a valid payment date.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Optional Fields
    |--------------------------------------------------------------------------
    */

    if (!$error && strlen($reference) > 100) {
        $error = 'Payment reference cannot exceed 100 characters.';
    }

    if (!$error && strlen($notes) > 2000) {
        $error = 'Payment notes cannot exceed 2000 characters.';
    }

    /*
    |--------------------------------------------------------------------------
    | Process Payment
    |--------------------------------------------------------------------------
    */

    if (!$error) {

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT *
                FROM sales_orders
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$salesId]);
            $lockedSale = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$lockedSale) {
                throw new RuntimeException('Sales order was not found.');
            }

            if ($lockedSale['sales_status'] !== 'confirmed') {
                throw new RuntimeException(
                    'Payments can only be recorded for confirmed sales.'
                );
            }

            $currentTotalCents = (int) round(
                (float) $lockedSale['total_amount'] * 100
            );

            $currentPaidCents = (int) round(
                (float) $lockedSale['amount_paid'] * 100
            );

            $remainingCents = $currentTotalCents - $currentPaidCents;

            if ($remainingCents <= 0) {
                throw new RuntimeException(
                    'This sales order has already been fully paid.'
                );
            }

            if ($amountCents > $remainingCents) {
                throw new RuntimeException(
                    'Payment exceeds the outstanding balance.'
                );
            }

            $newPaidCents = $currentPaidCents + $amountCents;

            $newPaymentStatus = $newPaidCents >= $currentTotalCents
                ? 'paid'
                : 'partial';

            /*
            |--------------------------------------------------------------------------
            | Generate Payment Number
            |--------------------------------------------------------------------------
            */

            $paymentNumber = generateSalesPaymentNumber();

            /*
            |--------------------------------------------------------------------------
            | Insert Payment
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                INSERT INTO sales_payments (
                    sales_id,
                    payment_number,
                    amount,
                    payment_method,
                    payment_reference,
                    payment_date,
                    notes,
                    received_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $salesId,
                $paymentNumber,
                number_format($amountCents / 100, 2, '.', ''),
                $paymentMethod,
                $reference !== '' ? $reference : null,
                $paymentDate,
                $notes !== '' ? $notes : null,
                (int) $_SESSION['user_id']
            ]);

            $paymentId = (int) $pdo->lastInsertId();

            /*
            |--------------------------------------------------------------------------
            | Update Sales Order
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                UPDATE sales_orders
                SET amount_paid = ?,
                    payment_status = ?
                WHERE id = ?
            ");

            $stmt->execute([
                number_format($newPaidCents / 100, 2, '.', ''),
                $newPaymentStatus,
                $salesId
            ]);

            $pdo->commit();

            salesFlash(
                'success',
                'Payment recorded successfully. Payment Number: ' . $paymentNumber
            );

            salesRedirect('receipt.php?id=' . $paymentId);

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'SolarFlow Sales Payment Error: ' . $e->getMessage()
            );

            $error = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to record payment. Please try again.';

            $stmt = $pdo->prepare("
                SELECT *
                FROM sales_orders
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([$salesId]);
            $sale = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($sale) {
                $total = (float) $sale['total_amount'];
                $paid = (float) $sale['amount_paid'];
                $balance = max(0, $total - $paid);
            }
        }
    }
}

$flash = getSalesFlash();

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Record Payment | SolarFlow</title>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    padding: 30px;
    background: #f4f7fb;
    color: #172033;
    font-family: Arial, sans-serif;
}

.container {
    max-width: 760px;
    margin: auto;
}

.panel {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 11px;
    padding: 28px;
}

h1 {
    margin-top: 0;
    font-size: 26px;
}

.muted {
    color: #64748b;
    font-size: 14px;
    line-height: 1.6;
}

.summary {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
    margin: 22px 0;
}

.summary div {
    padding: 16px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
}

.summary span {
    display: block;
    color: #64748b;
    font-size: 12px;
    margin-bottom: 8px;
}

.summary strong {
    font-size: 19px;
}

.field {
    margin-bottom: 18px;
}

label {
    display: block;
    margin-bottom: 8px;
    font-weight: bold;
    font-size: 14px;
}

input, select, textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    font-size: 14px;
    background: white;
}

textarea {
    min-height: 90px;
    resize: vertical;
}

.alert {
    padding: 13px 15px;
    margin-bottom: 18px;
    border-radius: 7px;
}

.alert.error {
    background: #fee2e2;
    color: #991b1b;
}

.alert.success {
    background: #dcfce7;
    color: #166534;
}

.actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 22px;
}

button, .back {
    display: inline-block;
    padding: 12px 18px;
    border: 0;
    border-radius: 7px;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
    font-size: 14px;
}

button {
    background: #15803d;
    color: white;
}

.back {
    background: #e2e8f0;
    color: #334155;
}

@media (max-width: 600px) {
    body { padding: 14px; }
    .summary { grid-template-columns: 1fr; }
    .panel { padding: 19px; }
}
</style>
</head>

<body>

<div class="container">
<div class="panel">

<h1>Record Sales Payment</h1>

<p class="muted">
    Record a customer payment for sales order
    <strong><?= sfPaymentEscape($sale['sales_number']) ?></strong>.
</p>

<?php if ($flash): ?>
    <div class="alert <?= ($flash['type'] ?? '') === 'success' ? 'success' : 'error' ?>">
        <?= sfPaymentEscape($flash['message'] ?? '') ?>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert error">
        <?= sfPaymentEscape($error) ?>
    </div>
<?php endif; ?>

<div class="summary">
    <div>
        <span>Sales Total</span>
        <strong><?= sfPaymentMoney($total) ?></strong>
    </div>

    <div>
        <span>Amount Paid</span>
        <strong><?= sfPaymentMoney($paid) ?></strong>
    </div>

    <div>
        <span>Balance Due</span>
        <strong><?= sfPaymentMoney($balance) ?></strong>
    </div>
</div>

<?php if ($sale['sales_status'] !== 'confirmed'): ?>

    <div class="alert error">
        Only confirmed sales orders can receive payments.
    </div>

<?php elseif ($balance <= 0): ?>

    <div class="alert error">
        This sales order has already been fully paid.
    </div>

<?php else: ?>

<form method="POST">

    <input
        type="hidden"
        name="csrf_token"
        value="<?= sfPaymentEscape(salesCsrfToken()) ?>"
    >

    <input
        type="hidden"
        name="sales_id"
        value="<?= (int) $salesId ?>"
    >

    <div class="field">
        <label for="amount">Payment Amount ($)</label>
        <input
            type="number"
            id="amount"
            name="amount"
            min="0.01"
            max="<?= sfPaymentEscape(number_format($balance, 2, '.', '')) ?>"
            step="0.01"
            value="<?= sfPaymentEscape($amountInput) ?>"
            placeholder="Enter payment amount"
            required
        >
    </div>

    <div class="field">
        <label for="payment_method">Payment Method</label>
        <select id="payment_method" name="payment_method" required>

            <?php foreach ($allowedMethods as $method): ?>
                <option
                    value="<?= sfPaymentEscape($method) ?>"
                    <?= $paymentMethod === $method ? 'selected' : '' ?>
                >
                    <?= sfPaymentEscape(ucwords(str_replace('_', ' ', $method))) ?>
                </option>
            <?php endforeach; ?>

        </select>
    </div>

    <div class="field">
        <label for="payment_date">Payment Date</label>
        <input
            type="date"
            id="payment_date"
            name="payment_date"
            value="<?= sfPaymentEscape($paymentDate) ?>"
            required
        >
    </div>

    <div class="field">
        <label for="payment_reference">Payment Reference (Optional)</label>
        <input
            type="text"
            id="payment_reference"
            name="payment_reference"
            maxlength="100"
            value="<?= sfPaymentEscape($reference) ?>"
            placeholder="Transaction ID or reference"
        >
    </div>

    <div class="field">
        <label for="notes">Notes (Optional)</label>
        <textarea
            id="notes"
            name="notes"
            maxlength="2000"
            placeholder="Additional payment information..."
        ><?= sfPaymentEscape($notes) ?></textarea>
    </div>

    <div class="actions">
        <button type="submit">Save Payment</button>

        <a
            class="back"
            href="index.php?sales_id=<?= (int) $salesId ?>"
        >
            Cancel
        </a>
    </div>

</form>

<?php endif; ?>

</div>
</div>

</body>
</html>
