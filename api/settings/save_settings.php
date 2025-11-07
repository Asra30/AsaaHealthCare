<?php
/**
 * save_settings.php
 * Location: /api/settings/save_settings.php
 */

header('Content-Type: application/json');
session_start();
require_once(__DIR__ . '/../../config/config.php');
require_once(__DIR__ . '/../../config/database.php');

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Admin access required']));
}

$data = json_decode(file_get_contents('php://input'), true);

try {
    $database = new Database();
    $db = $database->getConnection();

    foreach ($data as $key => $value) {
        // Update or insert settings
        $query = "INSERT INTO system_settings (setting_key, setting_value) 
                  VALUES (:key, :value)
                  ON DUPLICATE KEY UPDATE setting_value = :value";
        
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':key' => $key,
            ':value' => is_bool($value) ? ($value ? '1' : '0') : $value
        ]);
    }

    echo json_encode(['success' => true, 'message' => 'Settings saved successfully']);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>