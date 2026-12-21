<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$response = [
    'application' => 'SolarFlow',
    'api_version' => '1.0.0',
    'status' => 'ok',
    'server' => 'online',
    'database' => 'unknown',
    'authenticated' => !empty($_SESSION['user_id']),
    'timestamp' => date('c')
];

try {
    require_once __DIR__ . '/../config/database.php';

    $pdo->query('SELECT 1');

    $response['database'] = 'connected';

    if (!$response['authenticated']) {
        http_response_code(401);
        $response['status'] = 'unauthorized';
        $response['message'] = 'Please sign in to SolarFlow.';
    }

} catch (Throwable $e) {
    http_response_code(503);
    $response['status'] = 'error';
    $response['database'] = 'disconnected';
    $response['message'] = 'SolarFlow service is temporarily unavailable.';
    error_log('SolarFlow API health check: ' . $e->getMessage());
}

echo json_encode(
    $response,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
);
