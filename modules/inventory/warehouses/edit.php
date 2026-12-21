
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
header("Location: ../../../auth/login.php");
exit;
}

require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../config/permissions.php';
sf_require_permission($pdo, 'warehouses.manage');

function e($value): string
{
return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
header("Location: index.php");
exit;
}

$stmt = $pdo->prepare("
SELECT id, warehouse_name, location, created_at
FROM warehouses
WHERE id = :id
LIMIT 1
");

$stmt->execute(['id' => $id]);
$warehouse = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$warehouse) {
$_SESSION['warehouse_error'] = "Warehouse not found.";
header("Location: index.php");
exit;
}

$errors = [];

$warehouseName = $warehouse['warehouse_name'];
$location = $warehouse['location'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

$token = $_POST['csrf_token'] ?? '';

if (!hash_equals($_SESSION['csrf_token'], $token)) {
$errors[] = "Invalid request. Please refresh the page and try again.";
}

$warehouseName = trim($_POST['warehouse_name'] ?? '');
$location = trim($_POST['location'] ?? '');

if ($warehouseName === '') {
$errors[] = "Warehouse name is required.";
} elseif (mb_strlen($warehouseName) > 120) {
$errors[] = "Warehouse name cannot exceed 120 characters.";
}

if (mb_strlen($location) > 5000) {
$errors[] = "Location information is too long.";
}

if (empty($errors)) {

$duplicateStmt = $pdo->prepare("
SELECT id
FROM warehouses
WHERE LOWER(warehouse_name) = LOWER(:warehouse_name)
AND id != :id
LIMIT 1
");

$duplicateStmt->execute([
'warehouse_name' => $warehouseName,
'id' => $id
]);

if ($duplicateStmt->fetch()) {
$errors[] = "A warehouse with this name already exists.";
}
}

if (empty($errors)) {

try {
$updateStmt = $pdo->prepare("
UPDATE warehouses
SET warehouse_name = :warehouse_name,
location = :location
WHERE id = :id
");

$updateStmt->execute([
'warehouse_name' => $warehouseName,
'location' => $location !== '' ? $location : null,
'id' => $id
]);

$_SESSION['warehouse_success'] =
"Warehouse updated successfully.";

header("Location: index.php");
exit;

} catch (PDOException $e) {
$errors[] = "Unable to update warehouse. Please try again.";
}
}
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Edit Warehouse | SolarFlow</title>

<style>
* {
box-sizing: border-box;
}

body {
margin: 0;
padding: 30px 16px;
background: #f4f7fb;
font-family: Arial, sans-serif;
color: #1e293b;
}

.container {
max-width: 760px;
margin: 0 auto;
}

.top-links {
display: flex;
justify-content: space-between;
margin-bottom: 24px;
gap: 12px;
}

.top-links a {
color: #2563eb;
text-decoration: none;
font-weight: 600;
}

.card {
background: #fff;
padding: 30px;
border-radius: 12px;
box-shadow: 0 4px 18px rgba(0, 0, 0, 0.05);
}

h1 {
margin: 0 0 8px;
font-size: 26px;
}

.description {
color: #64748b;
margin-bottom: 28px;
line-height: 1.6;
}

.form-group {
margin-bottom: 22px;
}

label {
display: block;
margin-bottom: 9px;
font-weight: 600;
}

.required {
color: #dc2626;
}

input,
textarea {
width: 100%;
padding: 13px 14px;
border: 1px solid #cbd5e1;
border-radius: 7px;
font-size: 15px;
outline: none;
}

input:focus,
textarea:focus {
border-color: #2563eb;
box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
}

textarea {
min-height: 120px;
resize: vertical;
}

.help-text {
display: block;
margin-top: 7px;
color: #64748b;
font-size: 13px;
}

.error-box {
padding: 14px 18px;
margin-bottom: 22px;
border-radius: 7px;
background: #fef2f2;
color: #b91c1c;
}

.error-box ul {
margin: 8px 0 0;
padding-left: 20px;
}

.buttons {
display: flex;
justify-content: flex-end;
gap: 12px;
margin-top: 28px;
}

.btn {
display: inline-block;
padding: 12px 20px;
border: none;
border-radius: 7px;
text-decoration: none;
font-size: 14px;
font-weight: 600;
cursor: pointer;
}

.btn-cancel {
background: #e2e8f0;
color: #334155;
}

.btn-save {
background: #2563eb;
color: #fff;
}

.btn-save:hover {
background: #1d4ed8;
}

@media (max-width: 500px) {
.card {
padding: 22px 18px;
}

.buttons {
flex-direction: column-reverse;
}

.btn {
width: 100%;
text-align: center;
}
}
</style>
</head>

<body>

<div class="container">

<div class="top-links">
<a href="index.php">← Back to Warehouses</a>
<a href="../../../index.php">Dashboard</a>
</div>

<div class="card">

<h1>Edit Warehouse</h1>

<p class="description">
Update the warehouse name and location information.
</p>

<?php if (!empty($errors)): ?>
<div class="error-box">
<strong>Please correct the following:</strong>

<ul>
<?php foreach ($errors as $error): ?>
<li><?= e($error) ?></li>
<?php endforeach; ?>
</ul>
</div>
<?php endif; ?>

<form
action="edit.php?id=<?= (int) $warehouse['id'] ?>"
method="POST"
>

<input
type="hidden"
name="csrf_token"
value="<?= e($_SESSION['csrf_token']) ?>"
>

<div class="form-group">
<label for="warehouse_name">
Warehouse Name <span class="required">*</span>
</label>

<input
type="text"
id="warehouse_name"
name="warehouse_name"
maxlength="120"
value="<?= e($warehouseName) ?>"
placeholder="Enter warehouse name"
required
>
</div>

<div class="form-group">
<label for="location">
Warehouse Location
</label>

<textarea
id="location"
name="location"
placeholder="Enter warehouse address or location"
><?= e($location) ?></textarea>

<span class="help-text">
Location is optional. Add the address or other useful details.
</span>
</div>

<div class="buttons">

<a href="index.php" class="btn btn-cancel">
Cancel
</a>

<button type="submit" class="btn btn-save">
Update Warehouse
</button>

</div>

</form>

</div>

</div>

</body>
</html>
