
<?php
require_once __DIR__ . "/common.php";
sf_require_permission($pdo, "customers.delete");

// Only allow POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: index.php");
    exit;
}

// Verify CSRF token
$token = $_POST["csrf_token"] ?? "";

if (
    empty($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $token)
) {
    $_SESSION["customer_error"] = "Invalid request. Please try again.";
    header("Location: index.php");
    exit;
}

// Validate customer ID
$id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION["customer_error"] = "Invalid customer selected.";
    header("Location: index.php");
    exit;
}

try {
    // Check whether customer exists
    $stmt = $pdo->prepare(
        "SELECT id, customer_code, full_name FROM customers WHERE id = :id"
    );

    $stmt->execute([":id" => $id]);
    $customer = $stmt->fetch();

    if (!$customer) {
        $_SESSION["customer_error"] = "Customer not found.";
        header("Location: index.php");
        exit;
    }

    // Delete customer
    $delete = $pdo->prepare(
        "DELETE FROM customers WHERE id = :id"
    );

    $delete->execute([":id" => $id]);

    $_SESSION["customer_success"] =
        "Customer " . $customer["full_name"] . " was deleted successfully.";

    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

} catch (PDOException $e) {

    error_log($e->getMessage());

    $_SESSION["customer_error"] =
        "This customer cannot be deleted because related records may exist.";

}

header("Location: index.php");
exit;
