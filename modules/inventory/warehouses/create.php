
<?php

session_start();

if (!isset($_SESSION["user_id"])) {
header("Location: ../../../auth/login.php");
exit;
}

require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/permissions.php";
sf_require_permission($pdo, 'warehouses.manage');

/*
|--------------------------------------------------------------------------
| Helper functions
|--------------------------------------------------------------------------
*/

function e($value): string
{
return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function redirectWithError(string $message): void
{
$_SESSION["warehouse_error"] = $message;

header("Location: index.php");
exit;
}

/*
|--------------------------------------------------------------------------
| CSRF protection
|--------------------------------------------------------------------------
*/

if (empty($_SESSION["csrf_token"])) {
$_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

/*
|--------------------------------------------------------------------------
| Form values
|--------------------------------------------------------------------------
*/

$warehouseName = "";
$location = "";

$errors = [];

/*
|--------------------------------------------------------------------------
| Process form submission
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

$warehouseName = trim($_POST["warehouse_name"] ?? "");
$location = trim($_POST["location"] ?? "");

$submittedToken = $_POST["csrf_token"] ?? "";

/*
| Verify CSRF token
*/

if (!hash_equals($csrfToken, $submittedToken)) {
$errors[] = "Your session has expired. Please refresh the page and try again.";
}

/*
| Validate warehouse name
*/

if ($warehouseName === "") {
$errors[] = "Warehouse name is required.";
} elseif (mb_strlen($warehouseName) > 120) {
$errors[] = "Warehouse name cannot exceed 120 characters.";
}

/*
| Validate location
*/

if (mb_strlen($location) > 5000) {
$errors[] = "Location information is too long.";
}

/*
| Save warehouse
*/

if (empty($errors)) {

try {

/*
| Prevent duplicate warehouse names
*/

$checkSql = "
SELECT id
FROM warehouses
WHERE LOWER(warehouse_name) = LOWER(:warehouse_name)
LIMIT 1
";

$checkStmt = $pdo->prepare($checkSql);

$checkStmt->execute([
"warehouse_name" => $warehouseName
]);

if ($checkStmt->fetch()) {

$errors[] = "A warehouse with this name already exists.";

} else {

$insertSql = "
INSERT INTO warehouses (
warehouse_name,
location
)
VALUES (
:warehouse_name,
:location
)
";

$insertStmt = $pdo->prepare($insertSql);

$insertStmt->execute([
"warehouse_name" => $warehouseName,
"location" => $location !== "" ? $location : null
]);

/*
| Success notification
*/

$_SESSION["warehouse_success"] =
"Warehouse created successfully.";

/*
| Generate a fresh CSRF token
*/

$_SESSION["csrf_token"] = bin2hex(random_bytes(32));

header("Location: index.php");
exit;

}

} catch (PDOException $exception) {

error_log($exception->getMessage());

$errors[] = "Unable to create warehouse. Please try again.";

}

}

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
name="viewport"
content="width=device-width, initial-scale=1.0"
>

<title>Add Warehouse | SolarFlow</title>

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
width: 100%;
max-width: 850px;
margin: 0 auto;
}

.back-link {
display: inline-block;
margin-bottom: 22px;
color: #2563eb;
font-size: 14px;
font-weight: 600;
text-decoration: none;
}

.page-header {
margin-bottom: 25px;
}

.page-header h1 {
margin: 0 0 8px;
font-size: 27px;
}

.page-header p {
margin: 0;
color: #64748b;
font-size: 14px;
line-height: 1.6;
}

.form-card {
padding: 28px;
background: #ffffff;
border: 1px solid #e2e8f0;
border-radius: 10px;
}

.form-section-title {
margin: 0 0 22px;
padding-bottom: 15px;
border-bottom: 1px solid #e2e8f0;
font-size: 17px;
}

.form-group {
margin-bottom: 22px;
}

.form-group label {
display: block;
margin-bottom: 9px;
color: #334155;
font-size: 14px;
font-weight: 600;
}

.required {
color: #dc2626;
}

.form-control {
width: 100%;
padding: 12px 14px;
border: 1px solid #cbd5e1;
border-radius: 7px;
outline: none;
background: #ffffff;
color: #1e293b;
font-size: 14px;
transition: border-color 0.2s, box-shadow 0.2s;
}

.form-control:focus {
border-color: #2563eb;
box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
}

textarea.form-control {
min-height: 110px;
resize: vertical;
line-height: 1.6;
}

.form-help {
display: block;
margin-top: 7px;
color: #64748b;
font-size: 12px;
}

.error-box {
margin-bottom: 22px;
padding: 15px 18px;
border: 1px solid #fecaca;
border-radius: 8px;
background: #fef2f2;
color: #b91c1c;
}

.error-box ul {
margin: 8px 0 0;
padding-left: 20px;
}

.error-box li {
margin-bottom: 5px;
font-size: 13px;
}

.form-actions {
display: flex;
justify-content: flex-end;
flex-wrap: wrap;
gap: 10px;
margin-top: 30px;
padding-top: 20px;
border-top: 1px solid #e2e8f0;
}

.btn {
display: inline-block;
padding: 12px 19px;
border: none;
border-radius: 7px;
font-size: 14px;
font-weight: 600;
text-decoration: none;
cursor: pointer;
}

.btn-primary {
background: #2563eb;
color: #ffffff;
}

.btn-primary:hover {
background: #1d4ed8;
}

.btn-secondary {
background: #e2e8f0;
color: #334155;
}

.btn-secondary:hover {
background: #cbd5e1;
}

@media (max-width: 600px) {

body {
padding: 20px 12px;
}

.form-card {
padding: 20px 16px;
}

.form-actions {
flex-direction: column-reverse;
}

.form-actions .btn {
width: 100%;
text-align: center;
}

}

</style>

</head>

<body>

<div class="container">

<a href="index.php" class="back-link">
&larr; Back to Warehouses
</a>

<div class="page-header">

<h1>Add New Warehouse</h1>

<p>
Register a storage location for your solar products and equipment.
</p>

</div>

<div class="form-card">

<h2 class="form-section-title">
Warehouse Information
</h2>

<?php if (!empty($errors)): ?>

<div class="error-box">

<strong>
Please correct the following:
</strong>

<ul>

<?php foreach ($errors as $error): ?>

<li><?= e($error) ?></li>

<?php endforeach; ?>

</ul>

</div>

<?php endif; ?>

<form method="POST" action="">

<input
type="hidden"
name="csrf_token"
value="<?= e($csrfToken) ?>"
>

<div class="form-group">

<label for="warehouse_name">
Warehouse Name <span class="required">*</span>
</label>

<input
type="text"
id="warehouse_name"
name="warehouse_name"
class="form-control"
placeholder="e.g. Main Warehouse"
maxlength="120"
value="<?= e($warehouseName) ?>"
required
>

<small class="form-help">
Enter a unique name for this warehouse.
</small>

</div>

<div class="form-group">

<label for="location">
Warehouse Location
</label>

<textarea
id="location"
name="location"
class="form-control"
placeholder="Enter the warehouse address, city or other location details..."
><?= e($location) ?></textarea>

<small class="form-help">
Location is optional. You can add the address or other useful details.
</small>

</div>

<div class="form-actions">

<a href="index.php" class="btn btn-secondary">
Cancel
</a>

<button type="submit" class="btn btn-primary">
Save Warehouse
</button>

</div>

</form>

</div>

</div>

</body>
</html>
