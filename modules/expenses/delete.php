<?php

require_once __DIR__ . '/common.php';
expenseRequireManage($pdo);

/*
|--------------------------------------------------------------------------
| Allow POST Requests Only
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    expenseRedirect('index.php');
}

expenseVerifyCsrf();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    expenseFlash('error', 'Invalid expense ID.');
    expenseRedirect('index.php');
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id, expense_number
        FROM expenses
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$id]);
    $expense = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$expense) {
        $pdo->rollBack();
        expenseFlash('error', 'Expense record was not found.');
        expenseRedirect('index.php');
    }

    $paymentCheck = $pdo->prepare("
        SELECT COUNT(*)
        FROM expense_payments
        WHERE expense_id = ?
    ");
    $paymentCheck->execute([$id]);
    $paymentCount = (int)$paymentCheck->fetchColumn();

    if ($paymentCount > 0) {
        $pdo->rollBack();
        expenseFlash(
            'error',
            'This expense cannot be deleted because it has payment history. Financial records must be preserved.'
        );
        expenseRedirect('view.php?id=' . $id);
    }

    $delete = $pdo->prepare("DELETE FROM expenses WHERE id = ?");
    $delete->execute([$id]);
    $pdo->commit();

    expenseFlash('success', 'Expense deleted successfully.');
    expenseRedirect('index.php');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Expense deletion error: ' . $e->getMessage());
    expenseFlash('error', 'Unable to delete this expense. Please try again.');
    expenseRedirect('index.php');
}
