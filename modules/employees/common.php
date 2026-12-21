<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/permissions.php';

if (!isset($pdo) || !$pdo instanceof PDO) {
    http_response_code(500);
    exit('Database connection error.');
}

sf_current_user($pdo);
sf_require_permission($pdo, 'employees.view');

if (!function_exists('emp_escape')) {
    function emp_escape($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('emp_can_manage')) {
    function emp_can_manage(PDO $pdo): bool {
        return sf_can($pdo, 'employees.manage');
    }
}
if (!function_exists('emp_require_manage')) {
    function emp_require_manage(PDO $pdo): void {
        sf_require_permission($pdo, 'employees.manage');
    }
}
if (!function_exists('emp_csrf_token')) {
    function emp_csrf_token(): string {
        if (empty($_SESSION['emp_csrf'])) {
            $_SESSION['emp_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['emp_csrf'];
    }
}
if (!function_exists('emp_verify_csrf')) {
    function emp_verify_csrf(): void {
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || empty($_SESSION['emp_csrf']) ||
            !hash_equals($_SESSION['emp_csrf'], $token)) {
            http_response_code(419);
            exit('Your session token expired. Refresh the page and try again.');
        }
    }
}
if (!function_exists('emp_flash')) {
    function emp_flash(string $type, string $message): void {
        $_SESSION['emp_flash'] = ['type' => $type, 'message' => $message];
    }
}
if (!function_exists('emp_take_flash')) {
    function emp_take_flash(): ?array {
        $flash = $_SESSION['emp_flash'] ?? null;
        unset($_SESSION['emp_flash']);
        return $flash;
    }
}
if (!function_exists('emp_redirect')) {
    function emp_redirect(string $path): void {
        header('Location: ' . $path);
        exit;
    }
}
if (!function_exists('emp_code')) {
    function emp_code(): string {
        return 'EMP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
}
