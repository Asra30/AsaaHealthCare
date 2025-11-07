<?php
header('Content-Type: application/json');

session_start();
require_once(__DIR__ . '/../config/config.php');
require_once(__DIR__ . '/../config/database.php');

// ✅ Check admin authorization
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Admin access required']));
}

try {
    $database = new Database();
    $db = $database->getConnection();

    $position_id = isset($_GET['position_id']) ? (int)$_GET['position_id'] : 0;
    $user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
    
    if (!$position_id && !$user_id) {
        http_response_code(400);
        die(json_encode(['success' => false, 'message' => 'Position ID or User ID required']));
    }

    // ✅ Get ALL available permissions from system
    $allPermQuery = "SELECT DISTINCT permission_name FROM permission_definitions ORDER BY permission_name";
    $allPermStmt = $db->prepare($allPermQuery);
    $allPermStmt->execute();
    $allPermissions = $allPermStmt->fetchAll(PDO::FETCH_COLUMN);

    // ✅ Get current permissions for staff member (if editing existing staff)
    $currentPermissions = [];
    if ($user_id > 0) {
        $currentQuery = "SELECT permission_name FROM staff_permissions WHERE staff_id = :staff_id AND granted = 1 ORDER BY permission_name";
        $currentStmt = $db->prepare($currentQuery);
        $currentStmt->execute([':staff_id' => $user_id]);
        $currentPermissions = $currentStmt->fetchAll(PDO::FETCH_COLUMN);
    }

    // ✅ Get default permissions for position (if creating new user)
    $positionPermissions = [];
    if ($position_id > 0) {
        $permTemplateQuery = "SELECT default_permissions FROM permission_templates WHERE template_id = :position_id LIMIT 1";
        $permTemplateStmt = $db->prepare($permTemplateQuery);
        $permTemplateStmt->execute([':position_id' => $position_id]);
        $permTemplateResult = $permTemplateStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($permTemplateResult && !empty($permTemplateResult['default_permissions'])) {
            $positionPermissions = json_decode($permTemplateResult['default_permissions'], true);
            if (!is_array($positionPermissions)) {
                $positionPermissions = [$permTemplateResult['default_permissions']];
            }
        }
    }

    echo json_encode([
        'success' => true,
        'all_permissions' => $allPermissions,
        'current_permissions' => $currentPermissions,
        'position_permissions' => $positionPermissions,
        'count' => count($allPermissions),
        'current_count' => count($currentPermissions)
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
?>