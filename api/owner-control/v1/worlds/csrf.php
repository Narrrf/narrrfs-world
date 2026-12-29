<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../config/admin-authorization.php';

narrrfs_require_admin_request('owner_control.world_foundry.csrf.v1');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

try {
    $rawBody = file_get_contents('php://input');
    $requestBody = json_decode(is_string($rawBody) ? $rawBody : '', true, 4, JSON_THROW_ON_ERROR);
    if (
        !is_array($requestBody)
        || count($requestBody) !== 1
        || !array_key_exists('action', $requestBody)
        || !is_string($requestBody['action'])
    ) {
        throw new InvalidArgumentException('Invalid World Foundry CSRF action.');
    }

    $scopeByAction = [
        'save' => 'owner_control.world_foundry.save.v1',
        'toggle' => 'owner_control.world_foundry.toggle.v1',
    ];
    $scope = $scopeByAction[$requestBody['action']] ?? null;
    if (!is_string($scope)) {
        throw new InvalidArgumentException('Invalid World Foundry CSRF action.');
    }

    $policies = narrrfs_load_admin_route_policies();
    if (!is_array(narrrfs_validate_admin_route_policy($policies['routes'][$scope] ?? null))) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'admin_route_unavailable'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $csrfToken = narrrfs_issue_admin_csrf_token($_SESSION, null, null, $scope);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    echo json_encode([
        'success' => true,
        'capability' => 'world_foundry_csrf',
        'version' => 1,
        'csrf_token' => $csrfToken,
        'expires_in' => NARRRFS_ADMIN_CSRF_TTL_SECONDS,
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_request'], JSON_UNESCAPED_SLASHES);
}
