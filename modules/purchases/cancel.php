
    <?php

    require_once __DIR__ . "/common.php";

    sf_require_permission($pdo, "purchases.manage");

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    purchaseRedirect("index.php");
    }

    verifyPurchaseCsrf();

    $id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

    if (!$id || $id < 1) {
    purchaseFlash("error", "Invalid purchase record.");
    purchaseRedirect("index.php");
    }

    try {
    $stmt = $pdo->prepare("
    UPDATE purchase_orders
    SET purchase_status = 'cancelled'
    WHERE id = ?
    AND purchase_status = 'draft'
    ");

    $stmt->execute([$id]);

    if ($stmt->rowCount() !== 1) {
    throw new RuntimeException(
    "This purchase cannot be cancelled. It may already be received or cancelled."
    );
    }

    purchaseFlash("success", "Draft purchase cancelled successfully.");

    } catch (Throwable $e) {
    error_log($e->getMessage());

    purchaseFlash(
    "error",
    $e instanceof RuntimeException
    ? $e->getMessage()
    : "Unable to cancel this purchase."
    );
    }

    purchaseRedirect("view.php?id=" . $id);
