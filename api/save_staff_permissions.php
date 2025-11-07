<?php
/**
 * save_staff_permissions.php
 * * API endpoint to save/update staff permissions
 * Location: /public/api/save_staff_permissions.php
 */

session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json');

// Security checks
if ($_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Unauthorized']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['success' => false, 'message' => 'Method not allowed']));
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['user_id'], $input['permissions']) || !is_array($input['permissions'])) {
    http_response_code(400);
    die(json_encode(['success' => false, 'message' => 'Invalid input']));
}

$user_id = (int)$input['user_id'];
$permissions = array_map('trim', $input['permissions']);

if ($user_id <= 0) {
    http_response_code(400);
    die(json_encode(['success' => false, 'message' => 'Invalid user ID']));
}

// FIX: Get the ID of the user performing the grant (the logged-in admin)
$admin_user_id = $_SESSION['user_id'] ?? 0;

if ($admin_user_id <= 0) {
    // This is a critical error, the admin ID should always be present
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Session error: Administrator ID not found.']));
}


try {
    $database = new Database();
    $db = $database->getConnection();

    // Start transaction
    $db->beginTransaction();

    // First, remove all existing permissions for this staff member
    $deleteQuery = "DELETE FROM staff_permissions WHERE staff_id = :staff_id";
    $deleteStmt = $db->prepare($deleteQuery);
    $deleteStmt->execute([':staff_id' => $user_id]);

    // Insert new permissions
    if (!empty($permissions)) {
        // CORRECTED QUERY: Add 'granted_by' column
        $insertQuery = "INSERT INTO staff_permissions (staff_id, permission_name, granted, granted_by) 
                        VALUES (:staff_id, :permission, 1, :granted_by)";
        $insertStmt = $db->prepare($insertQuery);

        foreach ($permissions as $permission) {
            // BINDING: Include the new ':granted_by' parameter
            $insertStmt->execute([
                ':staff_id' => $user_id,
                ':permission' => $permission,
                ':granted_by' => $admin_user_id // Passing the logged-in admin's ID
            ]);
        }
    }

    $db->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Permissions updated successfully',
        'count' => count($permissions)
    ]);

} catch (PDOException $e) {
    if ($db) {
        $db->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>