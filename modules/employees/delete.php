
<?php

require_once __DIR__ . '/common.php';

emp_require_manage($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    emp_redirect('index.php');
}

emp_verify_csrf();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    emp_flash('error', 'Invalid employee record.');
    emp_redirect('index.php');
}

try {

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Lock Employee Record
    |--------------------------------------------------------------------------
    */

    $employeeStmt = $pdo->prepare(
        "SELECT id, first_name, last_name
         FROM employees
         WHERE id = ?
         LIMIT 1
         FOR UPDATE"
    );

    $employeeStmt->execute([$id]);
    $employee = $employeeStmt->fetch(PDO::FETCH_ASSOC);

    if (!$employee) {
        throw new RuntimeException('Employee record not found.');
    }

    /*
    |--------------------------------------------------------------------------
    | Check Related Records
    |--------------------------------------------------------------------------
    */

    $check = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM users
             WHERE employee_id = ?) AS user_links,

            (SELECT COUNT(*) FROM installation_assignments
             WHERE employee_id = ?) AS installation_links,

            (SELECT COUNT(*) FROM maintenance_assignments
             WHERE employee_id = ?) AS maintenance_links"
    );

    $check->execute([$id, $id, $id]);

    $links = $check->fetch(PDO::FETCH_ASSOC);

    $totalLinks =
        (int)$links['user_links'] +
        (int)$links['installation_links'] +
        (int)$links['maintenance_links'];

    if ($totalLinks > 0) {

        throw new RuntimeException(
            'This employee is linked to a user account or work assignment. Set the employee to Inactive instead.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Delete Employee
    |--------------------------------------------------------------------------
    */

    $delete = $pdo->prepare(
        "DELETE FROM employees WHERE id = ?"
    );

    $delete->execute([$id]);

    if ($delete->rowCount() !== 1) {
        throw new RuntimeException(
            'Employee record could not be deleted.'
        );
    }

    $pdo->commit();

    emp_flash(
        'success',
        'Employee record deleted successfully.'
    );

} catch (RuntimeException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    emp_flash('error', $e->getMessage());

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Employee deletion error: ' . $e->getMessage()
    );

    emp_flash(
        'error',
        'Employee could not be deleted. Set the employee to Inactive if the record is still needed.'
    );
}

emp_redirect('index.php');
