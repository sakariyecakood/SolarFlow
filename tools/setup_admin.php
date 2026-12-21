<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../config/database.php';

$password = getenv('SOLARFLOW_ADMIN_PASSWORD') ?: '';
putenv('SOLARFLOW_ADMIN_PASSWORD');

if (strlen($password) < 12) {
    exit("Password must contain at least 12 characters.\n");
}

$lockAcquired = false;

try {
    $lockAcquired = (int)$pdo
        ->query("SELECT GET_LOCK('solarflow_first_admin_setup', 10)")
        ->fetchColumn() === 1;

    if (!$lockAcquired) {
        throw new RuntimeException("Could not obtain setup lock.");
    }

    echo "SolarFlow - First Super Admin Setup\n\n";

    echo "Full name: ";
    $fullName = trim((string)fgets(STDIN));

    echo "Username: ";
    $username = trim((string)fgets(STDIN));

    echo "Email (optional): ";
    $email = trim((string)fgets(STDIN));

    if ($fullName === '' || strlen($fullName) > 600) {
        throw new RuntimeException("Invalid full name.");
    }

    if (!preg_match('/^[a-zA-Z0-9_.-]{3,80}$/', $username)) {
        throw new RuntimeException("Invalid username.");
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException("Invalid email address.");
    }

    $pdo->beginTransaction();

    if ((int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() > 0) {
        throw new RuntimeException("Users already exist. Setup cancelled.");
    }

    $roleStmt = $pdo->query(
        "SELECT role_name FROM roles WHERE id = 1 LIMIT 1"
    );

    $roleName = $roleStmt->fetchColumn();

    if ($roleName === false) {
        if ((int)$pdo->query("SELECT COUNT(*) FROM roles")->fetchColumn() > 0) {
            throw new RuntimeException(
                "Existing roles found without role ID 1. Manual review required."
            );
        }

        $stmt = $pdo->prepare(
            "INSERT INTO roles (id, role_name, description)
             VALUES (1, 'Super Admin', 'Full system administrator access')"
        );
        $stmt->execute();

    } elseif (strcasecmp((string)$roleName, 'Super Admin') !== 0) {
        throw new RuntimeException(
            "Role ID 1 is not Super Admin. Setup cancelled for security."
        );
    }

    $stmt = $pdo->prepare(
        "INSERT INTO users
        (role_id, full_name, username, email, password, preferred_language, account_status)
        VALUES (1, :full_name, :username, :email, :password, 'en', 'active')"
    );

    $stmt->execute([
        ':full_name' => $fullName,
        ':username' => $username,
        ':email' => $email === '' ? null : $email,
        ':password' => password_hash($password, PASSWORD_DEFAULT)
    ]);

    $pdo->commit();

    echo "\nSUCCESS: Super Admin account created.\n";
    echo "Username: {$username}\n";

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, "\nSETUP STOPPED: " . $e->getMessage() . "\n");
    exit(1);

} finally {
    $password = '';

    if ($lockAcquired) {
        $pdo->query("SELECT RELEASE_LOCK('solarflow_first_admin_setup')");
    }
}