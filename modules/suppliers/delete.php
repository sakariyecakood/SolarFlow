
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
| POST Only
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
header("Location: index.php");
exit;
}

/*
|--------------------------------------------------------------------------
| CSRF Verification
|--------------------------------------------------------------------------
*/

$token = $_POST["csrf_token"] ?? "";
$id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

if (
empty($_SESSION["supplier_csrf"]) ||
!is_string($token) ||
!hash_equals($_SESSION["supplier_csrf"], $token)
) {
$_SESSION["supplier_error"] =
    "Security verification failed. Please try again.";

header("Location: index.php");
exit;
}

/*
|--------------------------------------------------------------------------
| Validate Supplier ID
|--------------------------------------------------------------------------
*/

if (!$id || $id < 1) {
$_SESSION["supplier_error"] = "Invalid supplier record.";

header("Location: index.php");
exit;
}

/*
|--------------------------------------------------------------------------
| Delete Supplier
|--------------------------------------------------------------------------
*/

try {

$stmt = $pdo->prepare("
    DELETE FROM suppliers
    WHERE id = :id
");

$stmt->execute([
    "id" => $id
]);

if ($stmt->rowCount() > 0) {

    $_SESSION["supplier_success"] =
        "Supplier deleted successfully.";

} else {

    $_SESSION["supplier_error"] =
        "Supplier not found or already deleted.";
}

$_SESSION["supplier_csrf"] = bin2hex(random_bytes(32));

} catch (PDOException $exception) {

error_log($exception->getMessage());

/*
|--------------------------------------------------------------------------
| Foreign Key / Database Error
|--------------------------------------------------------------------------
*/

$_SESSION["supplier_error"] =
    "Unable to delete this supplier. It may be linked to purchases or other business records.";
}

/*
|--------------------------------------------------------------------------
| Redirect
|--------------------------------------------------------------------------
*/

header("Location: index.php");
exit;
