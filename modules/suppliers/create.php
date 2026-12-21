
<?php

session_start();

if (empty($_SESSION["user_id"])) {
header("Location: ../../auth/login.php");
exit;
}

require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../config/permissions.php";

sf_current_user($pdo);
sf_require_permission($pdo, "suppliers.manage");

function e($value): string
{
return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["supplier_csrf"])) {
$_SESSION["supplier_csrf"] = bin2hex(random_bytes(32));
}

$errorMessage = "";

$form = [
"supplier_type" => "business",
"company_name" => "",
"contact_person" => "",
"phone" => "",
"email" => "",
"address" => "",
"tax_number" => "",
"payment_terms" => "",
"notes" => "",
"supplier_status" => "active"
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

foreach ($form as $key => $value) {
$form[$key] = trim($_POST[$key] ?? "");
}

$token = $_POST["csrf_token"] ?? "";

if (!hash_equals($_SESSION["supplier_csrf"], $token)) {
$errorMessage = "Your session security token is invalid. Please refresh the page.";

} elseif (!in_array($form["supplier_type"], ["individual", "business"], true)) {
$errorMessage = "Please select a valid supplier type.";

} elseif (!in_array($form["supplier_status"], ["active", "inactive"], true)) {
$errorMessage = "Please select a valid supplier status.";

} elseif ($form["company_name"] === "" || $form["phone"] === "") {
$errorMessage = "Supplier name and phone number are required.";

} elseif (
strlen($form["company_name"]) > 150 ||
strlen($form["phone"]) > 30
) {
$errorMessage = "Supplier name or phone number is too long.";

} elseif (
$form["email"] !== "" &&
!filter_var($form["email"], FILTER_VALIDATE_EMAIL)
) {
$errorMessage = "Please enter a valid email address.";

} else {

try {

$supplierCode = "SUP-" . date("Ymd") . "-" .
strtoupper(bin2hex(random_bytes(3)));

$stmt = $pdo->prepare("
INSERT INTO suppliers (
supplier_code,
supplier_type,
company_name,
contact_person,
phone,
email,
address,
tax_number,
payment_terms,
notes,
supplier_status
) VALUES (
:supplier_code,
:supplier_type,
:company_name,
:contact_person,
:phone,
:email,
:address,
:tax_number,
:payment_terms,
:notes,
:supplier_status
)
");

$stmt->execute([
"supplier_code" => $supplierCode,
"supplier_type" => $form["supplier_type"],
"company_name" => $form["company_name"],
"contact_person" => $form["contact_person"] ?: null,
"phone" => $form["phone"],
"email" => $form["email"] ?: null,
"address" => $form["address"] ?: null,
"tax_number" => $form["tax_number"] ?: null,
"payment_terms" => $form["payment_terms"] ?: null,
"notes" => $form["notes"] ?: null,
"supplier_status" => $form["supplier_status"]
]);

$_SESSION["supplier_success"] =
"Supplier registered successfully. Supplier Code: " . $supplierCode;

$_SESSION["supplier_csrf"] = bin2hex(random_bytes(32));

header("Location: index.php");
exit;

} catch (PDOException $exception) {
error_log($exception->getMessage());
$errorMessage = "Unable to save supplier. Please try again.";
}
}
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Add Supplier | SolarFlow</title>

<style>
* { box-sizing: border-box; }

body {
margin: 0;
padding: 30px 20px;
background: #f4f7fb;
color: #1e293b;
font-family: Arial, sans-serif;
}

.container {
max-width: 900px;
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

h1 {
margin: 0 0 8px;
font-size: 26px;
}

.subtitle {
margin: 0 0 25px;
color: #64748b;
font-size: 14px;
}

.form-grid {
display: grid;
grid-template-columns: repeat(2, 1fr);
gap: 19px;
}

.field {
display: flex;
flex-direction: column;
gap: 8px;
}

.full {
grid-column: 1 / -1;
}

label {
color: #334155;
font-size: 13px;
font-weight: 600;
}

input, select, textarea {
width: 100%;
padding: 12px 13px;
border: 1px solid #cbd5e1;
border-radius: 7px;
background: white;
color: #1e293b;
font-size: 14px;
font-family: Arial, sans-serif;
}

textarea {
min-height: 95px;
resize: vertical;
}

input:focus, select:focus, textarea:focus {
outline: none;
border-color: #2563eb;
box-shadow: 0 0 0 3px #dbeafe;
}

.required {
color: #dc2626;
}

.error {
margin-bottom: 20px;
padding: 13px 16px;
border: 1px solid #fecaca;
border-radius: 7px;
background: #fef2f2;
color: #b91c1c;
font-size: 14px;
}

.section-title {
grid-column: 1 / -1;
margin: 8px 0 -5px;
padding-bottom: 10px;
border-bottom: 1px solid #e2e8f0;
color: #0f172a;
font-size: 15px;
font-weight: 700;
}

.actions {
display: flex;
justify-content: flex-end;
gap: 10px;
margin-top: 25px;
}

.btn {
display: inline-block;
padding: 12px 18px;
border: 0;
border-radius: 7px;
font-size: 14px;
font-weight: 600;
text-decoration: none;
cursor: pointer;
}

.primary {
background: #2563eb;
color: white;
}

.primary:hover {
background: #1d4ed8;
}

.secondary {
background: #e2e8f0;
color: #334155;
}

@media (max-width: 650px) {
body { padding: 20px 12px; }
.form-grid { grid-template-columns: 1fr; }
.full, .section-title { grid-column: auto; }
.card { padding: 18px; }
.actions { flex-direction: column-reverse; }
.actions .btn { text-align: center; }
}
</style>
</head>

<body>
<div class="container">

<a href="index.php" class="back-link">&larr; Back to Suppliers</a>

<div class="card">

<h1>Add New Supplier</h1>
<p class="subtitle">Register a supplier for your solar products and equipment.</p>

<?php if ($errorMessage): ?>
<div class="error"><?= e($errorMessage) ?></div>
<?php endif; ?>

<form method="POST">

<input
type="hidden"
name="csrf_token"
value="<?= e($_SESSION["supplier_csrf"]) ?>"
>

<div class="form-grid">

<h2 class="section-title">Supplier Information</h2>

<div class="field">
<label for="supplier_type">Supplier Type</label>

<select name="supplier_type" id="supplier_type">
<option value="business" <?= $form["supplier_type"] === "business" ? "selected" : "" ?>>
Business / Company
</option>

<option value="individual" <?= $form["supplier_type"] === "individual" ? "selected" : "" ?>>
Individual
</option>
</select>
</div>

<div class="field">
<label for="supplier_status">Status</label>

<select name="supplier_status" id="supplier_status">
<option value="active" <?= $form["supplier_status"] === "active" ? "selected" : "" ?>>
Active
</option>

<option value="inactive" <?= $form["supplier_status"] === "inactive" ? "selected" : "" ?>>
Inactive
</option>
</select>
</div>

<div class="field">
<label for="company_name">
Supplier / Company Name <span class="required">*</span>
</label>

<input
type="text"
id="company_name"
name="company_name"
maxlength="150"
required
value="<?= e($form["company_name"]) ?>"
placeholder="Enter supplier name"
>
</div>

<div class="field">
<label for="contact_person">Contact Person</label>

<input
type="text"
id="contact_person"
name="contact_person"
maxlength="150"
value="<?= e($form["contact_person"]) ?>"
placeholder="Contact person's name"
>
</div>

<div class="field">
<label for="phone">
Phone Number <span class="required">*</span>
</label>

<input
type="text"
id="phone"
name="phone"
maxlength="30"
required
value="<?= e($form["phone"]) ?>"
placeholder="Enter phone number"
>
</div>

<div class="field">
<label for="email">Email Address</label>

<input
type="email"
id="email"
name="email"
maxlength="150"
value="<?= e($form["email"]) ?>"
placeholder="supplier@example.com"
>
</div>

<div class="field full">
<label for="address">Address</label>

<textarea
id="address"
name="address"
placeholder="Supplier business address"
><?= e($form["address"]) ?></textarea>
</div>

<h2 class="section-title">Business and Payment Details</h2>

<div class="field">
<label for="tax_number">Tax / Registration Number</label>

<input
type="text"
id="tax_number"
name="tax_number"
maxlength="80"
value="<?= e($form["tax_number"]) ?>"
placeholder="Optional"
>
</div>

<div class="field">
<label for="payment_terms">Payment Terms</label>

<input
type="text"
id="payment_terms"
name="payment_terms"
maxlength="100"
value="<?= e($form["payment_terms"]) ?>"
placeholder="e.g. Cash, 15 days, 30 days"
>
</div>

<div class="field full">
<label for="notes">Additional Notes</label>

<textarea
id="notes"
name="notes"
placeholder="Additional information about this supplier"
><?= e($form["notes"]) ?></textarea>
</div>

</div>

<div class="actions">
<a href="index.php" class="btn secondary">Cancel</a>
<button type="submit" class="btn primary">Save Supplier</button>
</div>

</form>
</div>
</div>
</body>
</html>
