<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/PermissionManager.php';

header('Content-Type: application/json');

// Check authentication and admin role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

// Get staff ID from request
$staffId = $_GET['staff_id'] ?? null;

if (!$staffId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Staff ID required']);
    exit;
}

try {
    // Get current permissions for staff member
    $permissions = PermissionManager::getStaffPermissions($staffId);
    $permissionNames = array_column($permissions, 'permission_name');

    echo json_encode([
        'success' => true,
        'permissions' => $permissionNames,
        'details' => $permissions
    ]);

} catch (Exception $e) {
    error_log("Get staff permissions API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to load permissions']);
}
?>