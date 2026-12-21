
<?php

require_once __DIR__ . "/common.php";

/*
|--------------------------------------------------------------------------
| Permission
|--------------------------------------------------------------------------
*/

sf_require_permission($pdo, "suppliers.manage");

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

if (!function_exists("supplierEditEscape")) {
function supplierEditEscape($value): string
{
return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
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
exit("Unable to load supplier record.");
}

/*
|--------------------------------------------------------------------------
| Form Defaults
|--------------------------------------------------------------------------
*/

$errorMessage = "";

$form = [
"supplier_type" => $supplier["supplier_type"],
"company_name" => $supplier["company_name"],
"contact_person" => $supplier["contact_person"] ?? "",
"phone" => $supplier["phone"],
"email" => $supplier["email"] ?? "",
"address" => $supplier["address"] ?? "",
"tax_number" => $supplier["tax_number"] ?? "",
"payment_terms" => $supplier["payment_terms"] ?? "",
"notes" => $supplier["notes"] ?? "",
"supplier_status" => $supplier["supplier_status"]
];

/*
|--------------------------------------------------------------------------
| Update Supplier
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

foreach ($form as $key => $value) {
$form[$key] = trim((string) ($_POST[$key] ?? ""));
}

$token = $_POST["csrf_token"] ?? "";

if (
!is_string($token) ||
!hash_equals($_SESSION["supplier_csrf"], $token)
) {
$errorMessage = "Your session security token is invalid. Please refresh the page.";

} elseif (
!in_array($form["supplier_type"], ["individual", "business"], true)
) {
$errorMessage = "Please select a valid supplier type.";

} elseif (
!in_array($form["supplier_status"], ["active", "inactive"], true)
) {
$errorMessage = "Please select a valid supplier status.";

} elseif (
$form["company_name"] === "" ||
$form["phone"] === ""
) {
$errorMessage = "Supplier name and phone number are required.";

} elseif (
strlen($form["company_name"]) > 150 ||
strlen($form["phone"]) > 30
) {
$errorMessage = "Supplier name or phone number is too long.";

} elseif (
strlen($form["contact_person"]) > 150 ||
strlen($form["email"]) > 150 ||
strlen($form["tax_number"]) > 80 ||
strlen($form["payment_terms"]) > 100
) {
$errorMessage = "One or more supplier fields exceed the allowed length.";

} elseif (
$form["email"] !== "" &&
!filter_var($form["email"], FILTER_VALIDATE_EMAIL)
) {
$errorMessage = "Please enter a valid email address.";

} else {

try {

$update = $pdo->prepare("
UPDATE suppliers SET
supplier_type = :supplier_type,
company_name = :company_name,
contact_person = :contact_person,
phone = :phone,
email = :email,
address = :address,
tax_number = :tax_number,
payment_terms = :payment_terms,
notes = :notes,
supplier_status = :supplier_status
WHERE id = :id
");

$update->execute([
"supplier_type" => $form["supplier_type"],
"company_name" => $form["company_name"],
"contact_person" => $form["contact_person"] ?: null,
"phone" => $form["phone"],
"email" => $form["email"] ?: null,
"address" => $form["address"] ?: null,
"tax_number" => $form["tax_number"] ?: null,
"payment_terms" => $form["payment_terms"] ?: null,
"notes" => $form["notes"] ?: null,
"supplier_status" => $form["supplier_status"],
"id" => $id
]);

$_SESSION["supplier_success"] =
"Supplier details updated successfully.";

$_SESSION["supplier_csrf"] = bin2hex(random_bytes(32));

header("Location: view.php?id=" . $id);
exit;

} catch (PDOException $exception) {

error_log($exception->getMessage());

$errorMessage =
"Unable to update supplier. Please try again.";
}
}
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Edit Supplier | SolarFlow</title>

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
margin: 0 0 22px;
color: #64748b;
font-size: 14px;
}

.code {
display: inline-block;
margin-bottom: 22px;
padding: 8px 11px;
border-radius: 6px;
background: #eff6ff;
color: #1d4ed8;
font-size: 13px;
font-weight: 700;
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

.full,
.section-title {
grid-column: 1 / -1;
}

.section-title {
margin: 8px 0 -5px;
padding-bottom: 10px;
border-bottom: 1px solid #e2e8f0;
color: #0f172a;
font-size: 15px;
}

label {
color: #334155;
font-size: 13px;
font-weight: 600;
}

input,
select,
textarea {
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

input:focus,
select:focus,
textarea:focus {
outline: none;
border-color: #2563eb;
box-shadow: 0 0 0 3px #dbeafe;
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

.required {
color: #dc2626;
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
body {
padding: 20px 12px;
}

.card {
padding: 18px;
}

.form-grid {
grid-template-columns: 1fr;
}

.full,
.section-title {
grid-column: auto;
}

.actions {
flex-direction: column-reverse;
}

.actions .btn {
text-align: center;
}
}
</style>

</head>

<body>

<div class="container">

<a href="view.php?id=<?= (int) $id ?>" class="back-link">
&larr; Back to Supplier
</a>

<div class="card">

<h1>Edit Supplier</h1>

<p class="subtitle">
Update supplier information and business details.
</p>

<div class="code">
Supplier Code: <?= supplierEditEscape($supplier["supplier_code"]) ?>
</div>

<?php if ($errorMessage): ?>

<div class="error">
<?= supplierEditEscape($errorMessage) ?>
</div>

<?php endif; ?>

<form method="POST">

<input
type="hidden"
name="csrf_token"
value="<?= supplierEditEscape($_SESSION["supplier_csrf"]) ?>"
>

<div class="form-grid">

<h2 class="section-title">Supplier Information</h2>

<div class="field">

<label for="supplier_type">Supplier Type</label>

<select name="supplier_type" id="supplier_type">

<option value="business"
<?= $form["supplier_type"] === "business" ? "selected" : "" ?>>
Business / Company
</option>

<option value="individual"
<?= $form["supplier_type"] === "individual" ? "selected" : "" ?>>
Individual
</option>

</select>

</div>

<div class="field">

<label for="supplier_status">Status</label>

<select name="supplier_status" id="supplier_status">

<option value="active"
<?= $form["supplier_status"] === "active" ? "selected" : "" ?>>
Active
</option>

<option value="inactive"
<?= $form["supplier_status"] === "inactive" ? "selected" : "" ?>>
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
value="<?= supplierEditEscape($form["company_name"]) ?>"
>

</div>

<div class="field">

<label for="contact_person">Contact Person</label>

<input
type="text"
id="contact_person"
name="contact_person"
maxlength="150"
value="<?= supplierEditEscape($form["contact_person"]) ?>"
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
value="<?= supplierEditEscape($form["phone"]) ?>"
>

</div>

<div class="field">

<label for="email">Email Address</label>

<input
type="email"
id="email"
name="email"
maxlength="150"
value="<?= supplierEditEscape($form["email"]) ?>"
>

</div>

<div class="field full">

<label for="address">Address</label>

<textarea
id="address"
name="address"
><?= supplierEditEscape($form["address"]) ?></textarea>

</div>

<h2 class="section-title">
Business and Payment Details
</h2>

<div class="field">

<label for="tax_number">
Tax / Registration Number
</label>

<input
type="text"
id="tax_number"
name="tax_number"
maxlength="80"
value="<?= supplierEditEscape($form["tax_number"]) ?>"
>

</div>

<div class="field">

<label for="payment_terms">Payment Terms</label>

<input
type="text"
id="payment_terms"
name="payment_terms"
maxlength="100"
value="<?= supplierEditEscape($form["payment_terms"]) ?>"
placeholder="e.g. Cash, 15 days, 30 days"
>

</div>

<div class="field full">

<label for="notes">Additional Notes</label>

<textarea
id="notes"
name="notes"
><?= supplierEditEscape($form["notes"]) ?></textarea>

</div>

</div>

<div class="actions">

<a
href="view.php?id=<?= (int) $id ?>"
class="btn secondary"
>
Cancel
</a>

<button type="submit" class="btn primary">
Update Supplier
</button>

</div>

</form>

</div>
</div>

</body>
</html>
