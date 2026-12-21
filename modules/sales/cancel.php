
<?php

require_once __DIR__ . '/common.php';

/*
|--------------------------------------------------------------------------
| Permission
|--------------------------------------------------------------------------
*/

sf_require_permission($pdo, 'sales.manage');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function cancelEscape($value): string
{
return htmlspecialchars(
(string) ($value ?? ''),
ENT_QUOTES,
'UTF-8'
);
}

/*
|--------------------------------------------------------------------------
| Request Validation
|--------------------------------------------------------------------------
*/

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($isPost) {
if (!verifySalesCsrf($_POST['csrf_token'] ?? '')) {
salesFlash('error', 'Your session expired. Please try again.');
salesRedirect('index.php');
}

$salesId = filter_input(
INPUT_POST,
'sales_id',
FILTER_VALIDATE_INT
);
} else {
$salesId = filter_input(
INPUT_GET,
'id',
FILTER_VALIDATE_INT
);
}

if (!$salesId || $salesId < 1) {
salesFlash('error', 'Invalid sales order.');
salesRedirect('index.php');
}

/*
|--------------------------------------------------------------------------
| Load Sales Order
|--------------------------------------------------------------------------
*/

function loadCancellationSale(PDO $pdo, int $salesId): array|false
{
$stmt = $pdo->prepare("
SELECT
so.*,
c.full_name AS customer_name
FROM sales_orders so
INNER JOIN customers c ON c.id = so.customer_id
WHERE so.id = ?
LIMIT 1
");

$stmt->execute([$salesId]);

return $stmt->fetch(PDO::FETCH_ASSOC);
}

$sale = loadCancellationSale($pdo, $salesId);

if (!$sale) {
salesFlash('error', 'Sales order was not found.');
salesRedirect('index.php');
}

$error = '';

/*
|--------------------------------------------------------------------------
| Process Cancellation
|--------------------------------------------------------------------------
*/

if ($isPost) {
try {
$pdo->beginTransaction();

/*
| Lock order
*/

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

/*
| Draft only
*/

if ($lockedSale['sales_status'] !== 'draft') {
throw new RuntimeException(
'Only draft sales orders can be cancelled.'
);
}

/*
| Payment protection
*/

$stmt = $pdo->prepare("
SELECT COUNT(*)
FROM sales_payments
WHERE sales_id = ?
");

$stmt->execute([$salesId]);

$paymentCount = (int) $stmt->fetchColumn();

if (
$paymentCount > 0 ||
(float) $lockedSale['amount_paid'] > 0
) {
throw new RuntimeException(
'This order has recorded payments and cannot be cancelled here.'
);
}

/*
| Stock movement protection
*/

$stmt = $pdo->prepare("
SELECT COUNT(*)
FROM stock_movements
WHERE reference_number = ?
");

$stmt->execute([$lockedSale['sales_number']]);

if ((int) $stmt->fetchColumn() > 0) {
throw new RuntimeException(
'Stock movements exist for this order. Cancellation is blocked.'
);
}

/*
| Cancel order
*/

$stmt = $pdo->prepare("
UPDATE sales_orders
SET sales_status = 'cancelled'
WHERE id = ?
AND sales_status = 'draft'
");

$stmt->execute([$salesId]);

if ($stmt->rowCount() !== 1) {
throw new RuntimeException(
'The sales order could not be cancelled.'
);
}

$pdo->commit();

salesFlash(
'success',
'Draft sales order cancelled successfully.'
);

salesRedirect('index.php');

} catch (Throwable $e) {
if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log(
'SolarFlow Sales Cancellation: ' . $e->getMessage()
);

$error = $e instanceof RuntimeException
? $e->getMessage()
: 'Unable to cancel this sales order. Please try again.';

$sale = loadCancellationSale($pdo, $salesId);

if (!$sale) {
salesFlash('error', 'Sales order was not found.');
salesRedirect('index.php');
}
}
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Cancel Sales Order | SolarFlow</title>

<style>
* {
box-sizing: border-box;
}

body {
margin: 0;
padding: 30px;
background: #f1f5f9;
color: #172033;
font-family: Arial, sans-serif;
}

.container {
max-width: 650px;
margin: 40px auto;
}

.panel {
background: #fff;
border: 1px solid #e2e8f0;
border-radius: 12px;
padding: 28px;
}

h1 {
margin-top: 0;
font-size: 25px;
}

.info {
background: #f8fafc;
border: 1px solid #e2e8f0;
border-radius: 8px;
padding: 17px;
margin: 20px 0;
}

.info p {
margin: 8px 0;
font-size: 14px;
}

.warning {
background: #fff7ed;
color: #9a3412;
border: 1px solid #fed7aa;
padding: 14px;
border-radius: 8px;
line-height: 1.6;
margin-bottom: 20px;
font-size: 14px;
}

.error {
background: #fee2e2;
color: #991b1b;
padding: 13px;
border-radius: 8px;
margin-bottom: 18px;
}

.actions {
display: flex;
gap: 12px;
flex-wrap: wrap;
margin-top: 22px;
}

button,
.back {
padding: 12px 18px;
border: 0;
border-radius: 7px;
font-weight: bold;
font-size: 14px;
text-decoration: none;
cursor: pointer;
}

button {
background: #dc2626;
color: white;
}

button:hover {
background: #b91c1c;
}

.back {
background: #e2e8f0;
color: #334155;
}

@media (max-width: 600px) {
body {
padding: 14px;
}

.panel {
padding: 20px;
}
}
</style>
</head>

<body>

<div class="container">
<div class="panel">

<h1>Cancel Sales Order</h1>

<p>Review the sales order before proceeding.</p>

<?php if ($error !== ''): ?>
<div class="error">
<?= cancelEscape($error) ?>
</div>
<?php endif; ?>

<div class="info">

<p>
<strong>Sales Number:</strong>
<?= cancelEscape($sale['sales_number']) ?>
</p>

<p>
<strong>Customer:</strong>
<?= cancelEscape($sale['customer_name']) ?>
</p>

<p>
<strong>Total Amount:</strong>
$<?= number_format((float) $sale['total_amount'], 2) ?>
</p>

<p>
<strong>Amount Paid:</strong>
$<?= number_format((float) $sale['amount_paid'], 2) ?>
</p>

<p>
<strong>Status:</strong>
<?= cancelEscape(
ucwords(str_replace('_', ' ', $sale['sales_status']))
) ?>
</p>

</div>

<?php if ($sale['sales_status'] === 'draft'): ?>

<div class="warning">
<strong>Important:</strong>
Only draft orders without recorded payments or stock movements
can be cancelled here.
</div>

<form method="POST" action="cancel.php">

<input
type="hidden"
name="csrf_token"
value="<?= cancelEscape(salesCsrfToken()) ?>"
>

<input
type="hidden"
name="sales_id"
value="<?= (int) $salesId ?>"
>

<div class="actions">

<button
type="submit"
onclick="return confirm('Are you sure you want to cancel this draft sales order?');"
>
Confirm Cancellation
</button>

<a
class="back"
href="view.php?id=<?= (int) $salesId ?>"
>
Go Back
</a>

</div>
</form>

<?php else: ?>

<div class="warning">
This sales order cannot be cancelled using this page.
Confirmed orders require a separate controlled reversal process.
</div>

<div class="actions">
<a
class="back"
href="view.php?id=<?= (int) $salesId ?>"
>
Back to Sales Order
</a>
</div>

<?php endif; ?>

</div>
</div>

</body>
</html>
