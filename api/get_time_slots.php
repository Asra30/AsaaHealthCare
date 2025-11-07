<?php
require_once '../config/config.php';
require_once '../services/AppointmentService.php';

date_default_timezone_set('Asia/Colombo');

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

try {
    if (!isset($_GET['doctor_id']) || !isset($_GET['date'])) {
        echo json_encode(['error' => 'Missing required parameters']);
        exit;
    }

    $doctorId = intval($_GET['doctor_id']);
    $date = $_GET['date'];

    if (!DateTime::createFromFormat('Y-m-d', $date)) {
        echo json_encode(['error' => 'Invalid date format']);
        exit;
    }

    $now = new DateTime('now', new DateTimeZone('Asia/Colombo'));
    if ($date < $now->format('Y-m-d')) {
        echo json_encode(['error' => 'Cannot book past dates']);
        exit;
    }

    global $db;
    $stmt = $db->prepare("
        SELECT COUNT(*) as count 
        FROM users u
        JOIN doctor_details dd ON u.user_id = dd.user_id
        WHERE u.user_id = ? AND u.role_id = 3 AND u.status = 'ACTIVE'
    ");
    $stmt->execute([$doctorId]);
    $result = $stmt->fetch();
    
    if ($result['count'] == 0) {
        echo json_encode(['error' => 'Invalid doctor']);
        exit;
    }

    // Get slots from service
    $appointmentService = new AppointmentService();
    $result = $appointmentService->getAvailableSlots($doctorId, $date);
    
    // ✅ FIX: Return slots array directly (not wrapped object)
    if (isset($result['slots']) && count($result['slots']) > 0) {
        echo json_encode($result['slots']);  // Array only
    } else {
        echo json_encode(['error' => $result['reason'] ?? 'No slots available']);
    }

} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    echo json_encode(['error' => 'Unable to load time slots']);
}
?>
