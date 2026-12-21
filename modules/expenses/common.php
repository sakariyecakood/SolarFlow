
<?php

if (session_status() === PHP_SESSION_NONE) {
session_start();
}

if (empty($_SESSION['user_id'])) {
header("Location: ../../auth/login.php");
exit;
}

require_once __DIR__ . '/../../config/database.php';

/*
|--------------------------------------------------------------------------
| Expenses Role-Based Access Control
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../config/permissions.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Database connection error.');
}

$currentUser = sf_current_user($pdo);
sf_require_permission($pdo, 'expenses.view');

function expenseCanManage(PDO $pdo): bool
{
    return sf_can($pdo, 'expenses.manage');
}

function expenseRequireManage(PDO $pdo): void
{
    sf_require_permission($pdo, 'expenses.manage');
}


/*
|--------------------------------------------------------------------------
| Security and Helpers
|--------------------------------------------------------------------------
*/

function expenseEscape($value): string
{
return htmlspecialchars(
(string)($value ?? ''),
ENT_QUOTES,
'UTF-8'
);
}

function expenseMoney($value): string
{
return '$' . number_format((float)$value, 2);
}

function expenseRedirect(string $url): void
{
header("Location: " . $url);
exit;
}

function expenseCsrfToken(): string
{
if (empty($_SESSION['expense_csrf'])) {
$_SESSION['expense_csrf'] = bin2hex(random_bytes(32));
}

return $_SESSION['expense_csrf'];
}

function expenseCsrfField(): string
{
return '<input type="hidden" name="csrf_token" value="' .
expenseEscape(expenseCsrfToken()) . '">';
}

function expenseVerifyCsrf(): void
{
$token = $_POST['csrf_token'] ?? '';

if (
!is_string($token) ||
!hash_equals(expenseCsrfToken(), $token)
) {
http_response_code(403);
exit('Security verification failed. Please go back and try again.');
}
}

function expenseFlash(string $type, string $message): void
{
$_SESSION['expense_flash'] = [
'type' => $type,
'message' => $message
];
}

function expenseShowFlash(): void
{
if (empty($_SESSION['expense_flash'])) {
return;
}

$flash = $_SESSION['expense_flash'];
unset($_SESSION['expense_flash']);

$class = $flash['type'] === 'success' ? 'success' : 'error';

echo '<div class="alert ' . $class . '">' .
expenseEscape($flash['message']) .
'</div>';
}

function expensePaymentStatus(float $amount, float $paid): string
{
if ($paid <= 0) {
return 'unpaid';
}

if ($paid >= $amount) {
return 'paid';
}

return 'partial';
}

function expenseGetCategories(PDO $pdo): array
{
$stmt = $pdo->query("
SELECT id, category_name
FROM expense_categories
WHERE category_status = 'active'
ORDER BY category_name ASC
");

return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| Page Layout
|--------------------------------------------------------------------------
*/

function expenseHeader(string $title): void
{
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= expenseEscape($title) ?> | SolarFlow</title>

<style>
* {
box-sizing: border-box;
}

body {
margin: 0;
padding: 25px;
background: #f4f7fb;
color: #1e293b;
font-family: Arial, sans-serif;
}

.container {
max-width: 1250px;
margin: auto;
}

.topbar {
display: flex;
justify-content: space-between;
align-items: center;
flex-wrap: wrap;
gap: 15px;
margin-bottom: 25px;
}

.brand {
font-size: 22px;
font-weight: 800;
color: #0f766e;
}

.brand small {
display: block;
margin-top: 5px;
color: #64748b;
font-size: 12px;
font-weight: normal;
}

.navigation {
display: flex;
flex-wrap: wrap;
gap: 9px;
}

a {
text-decoration: none;
}

.nav-link,
.btn {
display: inline-block;
padding: 10px 15px;
border-radius: 7px;
font-size: 13px;
font-weight: 600;
border: none;
cursor: pointer;
}

.nav-link {
background: #e2e8f0;
color: #334155;
}

.btn-primary {
background: #0f766e;
color: white;
}

.btn-secondary {
background: #e2e8f0;
color: #334155;
}

.btn-danger {
background: #dc2626;
color: white;
}

.page-title {
margin-bottom: 20px;
}

.page-title h1 {
margin: 0 0 7px;
font-size: 25px;
}

.page-title p {
margin: 0;
color: #64748b;
font-size: 14px;
}

.cards {
display: grid;
grid-template-columns: repeat(4, 1fr);
gap: 15px;
margin-bottom: 22px;
}

.card,
.panel {
background: white;
border: 1px solid #e5eaf1;
border-radius: 10px;
padding: 20px;
box-shadow: 0 2px 8px rgba(15, 23, 42, .03);
}

.card span {
display: block;
color: #64748b;
font-size: 13px;
margin-bottom: 10px;
}

.card strong {
font-size: 23px;
}

.panel {
margin-bottom: 20px;
}

.panel h2 {
margin-top: 0;
font-size: 18px;
}

.form-grid {
display: grid;
grid-template-columns: repeat(2, 1fr);
gap: 17px;
}

.field {
margin-bottom: 15px;
}

.field.full {
grid-column: 1 / -1;
}

label {
display: block;
font-size: 13px;
font-weight: 700;
margin-bottom: 7px;
}

input,
select,
textarea {
width: 100%;
padding: 11px;
border: 1px solid #cbd5e1;
border-radius: 7px;
font-size: 14px;
background: white;
}

input:focus,
select:focus,
textarea:focus {
outline: none;
border-color: #0f766e;
box-shadow: 0 0 0 3px rgba(15, 118, 110, .10);
}

input[readonly] {
background: #f1f5f9;
cursor: not-allowed;
}

textarea {
min-height: 95px;
resize: vertical;
}

table {
width: 100%;
border-collapse: collapse;
min-width: 750px;
}

th,
td {
padding: 13px 12px;
text-align: left;
border-bottom: 1px solid #e9edf3;
font-size: 13px;
}

th {
background: #f8fafc;
color: #475569;
}

.table-wrap {
overflow-x: auto;
}

.badge {
display: inline-block;
padding: 5px 9px;
border-radius: 20px;
font-size: 11px;
font-weight: 700;
text-transform: capitalize;
}

.paid {
background: #dcfce7;
color: #166534;
}

.partial {
background: #fef3c7;
color: #92400e;
}

.unpaid {
background: #fee2e2;
color: #991b1b;
}

.active {
background: #dcfce7;
color: #166534;
}

.inactive {
background: #e2e8f0;
color: #475569;
}

.alert {
padding: 13px 16px;
border-radius: 7px;
margin-bottom: 18px;
font-size: 14px;
}

.alert.success {
background: #dcfce7;
color: #166534;
}

.alert.error {
background: #fee2e2;
color: #991b1b;
}

.filters {
display: flex;
flex-wrap: wrap;
gap: 10px;
margin-bottom: 15px;
}

.filters input,
.filters select {
max-width: 230px;
}

.actions {
display: flex;
flex-wrap: wrap;
gap: 7px;
}

.pagination {
display: flex;
gap: 7px;
margin-top: 20px;
flex-wrap: wrap;
}

.pagination a,
.pagination span {
padding: 8px 12px;
background: #e2e8f0;
border-radius: 6px;
color: #334155;
font-size: 13px;
}

.pagination .current {
background: #0f766e;
color: white;
}

.detail-row {
display: flex;
justify-content: space-between;
gap: 20px;
padding: 13px 0;
border-bottom: 1px solid #e9edf3;
}

.detail-row span {
color: #64748b;
}

.empty {
padding: 30px;
text-align: center;
color: #64748b;
}

.form-note {
display: block;
margin-top: 6px;
color: #64748b;
font-size: 12px;
}

@media (max-width: 850px) {
.cards {
grid-template-columns: repeat(2, 1fr);
}
}

@media (max-width: 600px) {
body {
padding: 13px;
}

.cards,
.form-grid {
grid-template-columns: 1fr;
}

.field.full {
grid-column: auto;
}

.page-title h1 {
font-size: 21px;
}
}
</style>
</head>

<body>
<div class="container">

<div class="topbar">

<div class="brand">
SolarFlow
<small>Solar & Energy Management System</small>
</div>

<div class="navigation">
<a class="nav-link" href="../../index.php">Dashboard</a>
<a class="nav-link" href="index.php">Expenses</a>
<a class="nav-link" href="categories.php">Categories</a>
<a class="nav-link" href="payments.php">Payments</a>
</div>

</div>

<?php
}

function expenseFooter(): void
{
?>
</div>
</body>
</html>
<?php
}

/*
|--------------------------------------------------------------------------
| Shared Expense Form
|--------------------------------------------------------------------------
*/

function expenseRenderForm(
string $title,
string $action,
array $data,
array $categories,
bool $showPaidInput = true
): void {

expenseHeader($title);
?>

<div class="page-title">
<h1><?= expenseEscape($title) ?></h1>
<p>Enter the expense information below.</p>
</div>

<?php expenseShowFlash(); ?>

<div class="panel">

<form method="POST" action="<?= expenseEscape($action) ?>">

<?= expenseCsrfField() ?>

<div class="form-grid">

<div class="field">
<label>Expense Title *</label>

<input
type="text"
name="expense_title"
maxlength="180"
required
value="<?= expenseEscape($data['expense_title'] ?? '') ?>"
placeholder="e.g. Office electricity bill"
>
</div>

<div class="field">
<label>Expense Category *</label>

<select name="category_id" required>

<option value="">Select category</option>

<?php foreach ($categories as $category): ?>

<option
value="<?= (int)$category['id'] ?>"
<?= (int)($data['category_id'] ?? 0) === (int)$category['id'] ? 'selected' : '' ?>
>
<?= expenseEscape($category['category_name']) ?>
</option>

<?php endforeach; ?>

</select>
</div>

<div class="field">
<label>Total Amount ($) *</label>

<input
type="number"
name="amount"
min="0.01"
step="0.01"
required
value="<?= expenseEscape($data['amount'] ?? '') ?>"
>
</div>

<div class="field">

<label>Amount Paid ($)</label>

<?php if ($showPaidInput): ?>

<input
type="number"
name="amount_paid"
min="0"
step="0.01"
required
value="<?= expenseEscape($data['amount_paid'] ?? '0.00') ?>"
>

<small class="form-note">
Enter any initial payment for this expense.
</small>

<?php else: ?>

<input
type="text"
value="<?= expenseEscape(number_format(
(float)($data['amount_paid'] ?? 0),
2,
'.',
''
)) ?>"
readonly
>

<small class="form-note">
Automatically calculated from payment history.
</small>

<?php endif; ?>

</div>

<div class="field">
<label>Payment Method *</label>

<select name="payment_method" required>

<?php
$methods = [
'cash' => 'Cash',
'bank_transfer' => 'Bank Transfer',
'mobile_money' => 'Mobile Money',
'cheque' => 'Cheque',
'other' => 'Other'
];
?>

<?php foreach ($methods as $value => $label): ?>

<option
value="<?= expenseEscape($value) ?>"
<?= ($data['payment_method'] ?? 'cash') === $value ? 'selected' : '' ?>
>
<?= expenseEscape($label) ?>
</option>

<?php endforeach; ?>

</select>
</div>

<div class="field">
<label>Expense Date *</label>

<input
type="date"
name="expense_date"
required
value="<?= expenseEscape($data['expense_date'] ?? date('Y-m-d')) ?>"
>
</div>

<div class="field">
<label>Vendor / Paid To</label>

<input
type="text"
name="vendor_name"
maxlength="150"
value="<?= expenseEscape($data['vendor_name'] ?? '') ?>"
placeholder="Person or company name"
>
</div>

<div class="field">
<label>Reference Number</label>

<input
type="text"
name="reference_number"
maxlength="100"
value="<?= expenseEscape($data['reference_number'] ?? '') ?>"
placeholder="Receipt or transaction reference"
>
</div>

<div class="field full">
<label>Notes</label>

<textarea
name="notes"
placeholder="Additional information..."
><?= expenseEscape($data['notes'] ?? '') ?></textarea>
</div>

</div>

<div class="actions">

<button class="btn btn-primary" type="submit">
Save Expense
</button>

<a class="btn btn-secondary" href="index.php">
Cancel
</a>

</div>

</form>

</div>

<?php
expenseFooter();
}
