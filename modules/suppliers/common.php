
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../../config/permissions.php";

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit("Database connection is unavailable.");
}

sf_current_user($pdo);

sf_require_permission($pdo, "suppliers.view");
