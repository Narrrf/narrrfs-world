<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/admin-authorization.php';
narrrfs_require_admin_request('owner_control.partner_management.csrf.v1');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
try {
    $input = json_decode((string)file_get_contents('php://input'), true, 4, JSON_THROW_ON_ERROR);
    $action = is_array($input) ? ($input['action'] ?? null) : null;
    $scopeByAction = [
        'save' => 'owner_control.partner_management.save.v1',
        'media_upload' => 'owner_control.partner_management.media_upload.v1',
    ];
    $scope = is_string($action) ? ($scopeByAction[$action] ?? null) : null;
    if (!is_string($scope)) throw new InvalidArgumentException('Invalid action.');
    $policies = narrrfs_load_admin_route_policies();
    if (!is_array(narrrfs_validate_admin_route_policy($policies['routes'][$scope] ?? null))) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'admin_route_unavailable']);
        exit;
    }
    $token = narrrfs_issue_admin_csrf_token($_SESSION, null, null, $scope);
    echo json_encode([
        'success' => true, 'csrf_token' => $token,
        'expires_in' => NARRRFS_ADMIN_CSRF_TTL_SECONDS,
    ]);
} catch (Throwable $e) {
    $clientError = $e instanceof InvalidArgumentException || $e instanceof JsonException;
    http_response_code($clientError ? 400 : 500);
    echo json_encode(['success' => false, 'error' => $clientError ? 'invalid_action' : 'csrf_unavailable']);
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
}
