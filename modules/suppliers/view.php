
<?php

require_once __DIR__ . "/common.php";

/*
|--------------------------------------------------------------------------
| Permissions
|--------------------------------------------------------------------------
*/

$canManageSuppliers = sf_can($pdo, "suppliers.manage");

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

if (!function_exists("supplierViewEscape")) {
function supplierViewEscape($value): string
{
return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}
}

if (!function_exists("supplierDisplayValue")) {
function supplierDisplayValue($value): string
{
return ($value !== null && trim((string) $value) !== "")
? supplierViewEscape($value)
: "—";
}
}

/*
|--------------------------------------------------------------------------
| CSRF Token
|--------------------------------------------------------------------------
*/

if (empty($_SESSION["supplier_csrf"])) {
$_SESSION["supplier_csrf"] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| Flash Messages
|--------------------------------------------------------------------------
*/

$successMessage = $_SESSION["supplier_success"] ?? "";
$errorMessage = $_SESSION["supplier_error"] ?? "";

unset($_SESSION["supplier_success"], $_SESSION["supplier_error"]);

/*
|--------------------------------------------------------------------------
| Load Supplier
|--------------------------------------------------------------------------
*/

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
$_SESSION["supplier_error"] = "Invalid supplier record.";
header("Location: index.php");
exit;
}

try {
$stmt = $pdo->prepare("
SELECT *
FROM suppliers
WHERE id = :id
LIMIT 1
");

$stmt->execute(["id" => $id]);
$supplier = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$supplier) {
$_SESSION["supplier_error"] = "Supplier not found.";
header("Location: index.php");
exit;
}

} catch (PDOException $exception) {
error_log($exception->getMessage());
http_response_code(500);
exit("Unable to load supplier details.");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Supplier Details | SolarFlow</title>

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
max-width: 1000px;
margin: auto;
}

.back-link {
display: inline-block;
margin-bottom: 20px;
color: #2563eb;
font-size: 14px;
font-weight: 600;
text-decoration: none;
}

.card {
padding: 25px;
background: white;
border: 1px solid #e2e8f0;
border-radius: 10px;
}

.header {
display: flex;
justify-content: space-between;
align-items: flex-start;
gap: 20px;
padding-bottom: 22px;
border-bottom: 1px solid #e2e8f0;
}

h1 {
margin: 0 0 8px;
font-size: 26px;
}

.subtitle {
margin: 0;
color: #64748b;
font-size: 14px;
}

.code {
display: inline-block;
margin-top: 12px;
padding: 7px 10px;
border-radius: 6px;
background: #eff6ff;
color: #1d4ed8;
font-size: 13px;
font-weight: 700;
}

.status {
display: inline-block;
padding: 6px 12px;
border-radius: 20px;
font-size: 12px;
font-weight: 700;
text-transform: capitalize;
}

.active {
background: #dcfce7;
color: #166534;
}

.inactive {
background: #fee2e2;
color: #991b1b;
}

.details-grid {
display: grid;
grid-template-columns: repeat(2, 1fr);
gap: 0 30px;
margin-top: 10px;
}

.section-title {
grid-column: 1 / -1;
margin: 24px 0 5px;
padding-bottom: 10px;
border-bottom: 1px solid #e2e8f0;
font-size: 15px;
}

.detail {
padding: 15px 0;
border-bottom: 1px solid #f1f5f9;
}

.detail label {
display: block;
margin-bottom: 7px;
color: #64748b;
font-size: 12px;
font-weight: 600;
}

.detail p {
margin: 0;
color: #1e293b;
font-size: 14px;
overflow-wrap: anywhere;
}

.full {
grid-column: 1 / -1;
}

.actions {
display: flex;
flex-wrap: wrap;
gap: 10px;
margin-top: 25px;
padding-top: 20px;
border-top: 1px solid #e2e8f0;
}

.btn {
display: inline-block;
padding: 11px 16px;
border: 0;
border-radius: 7px;
font-size: 13px;
font-weight: 600;
text-decoration: none;
cursor: pointer;
}

.primary {
background: #2563eb;
color: white;
}

.secondary {
background: #e2e8f0;
color: #334155;
}

.danger {
background: #fee2e2;
color: #b91c1c;
}

.notification {
margin-bottom: 18px;
padding: 13px 16px;
border-radius: 7px;
font-size: 14px;
}

.success {
border: 1px solid #bbf7d0;
background: #f0fdf4;
color: #166534;
}

.error {
border: 1px solid #fecaca;
background: #fef2f2;
color: #b91c1c;
}

.permission-note {
width: 100%;
padding: 12px;
border-radius: 7px;
background: #f8fafc;
color: #64748b;
font-size: 13px;
}

@media (max-width: 650px) {
body {
padding: 20px 12px;
}

.card {
padding: 18px;
}

.header {
flex-direction: column;
}

.details-grid {
grid-template-columns: 1fr;
}

.full,
.section-title {
grid-column: auto;
}

.actions {
flex-direction: column;
}

.actions .btn {
text-align: center;
}
}
</style>
</head>

<body>

<div class="container">

<a href="index.php" class="back-link">
&larr; Back to Suppliers
</a>

<?php if ($successMessage): ?>
<div class="notification success">
<?= supplierViewEscape($successMessage) ?>
</div>
<?php endif; ?>

<?php if ($errorMessage): ?>
<div class="notification error">
<?= supplierViewEscape($errorMessage) ?>
</div>
<?php endif; ?>

<div class="card">

<div class="header">

<div>
<h1>
<?= supplierViewEscape($supplier["company_name"]) ?>
</h1>

<p class="subtitle">
Supplier profile and business information.
</p>

<div class="code">
<?= supplierViewEscape($supplier["supplier_code"]) ?>
</div>
</div>

<span class="status <?= supplierViewEscape($supplier["supplier_status"]) ?>">
<?= supplierViewEscape($supplier["supplier_status"]) ?>
</span>

</div>

<div class="details-grid">

<h2 class="section-title">Supplier Information</h2>

<div class="detail">
<label>Supplier / Company Name</label>
<p><?= supplierViewEscape($supplier["company_name"]) ?></p>
</div>

<div class="detail">
<label>Supplier Type</label>
<p><?= supplierViewEscape(ucfirst($supplier["supplier_type"])) ?></p>
</div>

<div class="detail">
<label>Contact Person</label>
<p><?= supplierDisplayValue($supplier["contact_person"]) ?></p>
</div>

<div class="detail">
<label>Phone Number</label>
<p><?= supplierDisplayValue($supplier["phone"]) ?></p>
</div>

<div class="detail">
<label>Email Address</label>
<p><?= supplierDisplayValue($supplier["email"]) ?></p>
</div>

<div class="detail">
<label>Address</label>
<p><?= nl2br(supplierDisplayValue($supplier["address"])) ?></p>
</div>

<h2 class="section-title">Business and Payment Details</h2>

<div class="detail">
<label>Tax / Registration Number</label>
<p><?= supplierDisplayValue($supplier["tax_number"]) ?></p>
</div>

<div class="detail">
<label>Payment Terms</label>
<p><?= supplierDisplayValue($supplier["payment_terms"]) ?></p>
</div>

<div class="detail full">
<label>Additional Notes</label>
<p><?= nl2br(supplierDisplayValue($supplier["notes"])) ?></p>
</div>

<h2 class="section-title">Record Information</h2>

<div class="detail">
<label>Supplier ID</label>
<p>#<?= (int) $supplier["id"] ?></p>
</div>

<div class="detail">
<label>Date Registered</label>
<p>
<?= supplierViewEscape(
date("d M Y, H:i", strtotime($supplier["created_at"]))
) ?>
</p>
</div>

</div>

<div class="actions">

<a href="index.php" class="btn secondary">
Back to List
</a>

<?php if ($canManageSuppliers): ?>

<a
href="edit.php?id=<?= (int) $supplier["id"] ?>"
class="btn primary"
>
Edit Supplier
</a>

<form
method="POST"
action="delete.php"
onsubmit="return confirm('Are you sure you want to delete this supplier? This action cannot be undone.');"
>

<input
type="hidden"
name="id"
value="<?= (int) $supplier["id"] ?>"
>

<input
type="hidden"
name="csrf_token"
value="<?= supplierViewEscape($_SESSION["supplier_csrf"]) ?>"
>

<button type="submit" class="btn danger">
Delete Supplier
</button>

</form>

<?php else: ?>

<div class="permission-note">
You can view supplier information, but you do not have
permission to edit or delete supplier records.
</div>

<?php endif; ?>

</div>

</div>
</div>

</body>
</html>
