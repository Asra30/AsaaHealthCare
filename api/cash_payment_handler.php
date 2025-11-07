<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../services/AppointmentService.php';

date_default_timezone_set('Asia/Colombo');
header('Content-Type: application/json');

try {
    if (!isset($_SESSION['user_id'])) {
        unset($_SESSION['booking_data']);
        unset($_SESSION['csrf_token']);
        echo json_encode(['success' => false, 'message' => 'User not logged in']);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        unset($_SESSION['booking_data']);
        unset($_SESSION['csrf_token']);
        echo json_encode(['success' => false, 'message' => 'Invalid request method']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input || !isset($input['action'])) {
        unset($_SESSION['booking_data']);
        unset($_SESSION['csrf_token']);
        echo json_encode(['success' => false, 'message' => 'Invalid request data']);
        exit;
    }

    // USE validateCSRFToken FROM config.php
    if (!validateCSRFToken($input['csrf_token'] ?? '')) {
        unset($_SESSION['booking_data']);
        unset($_SESSION['csrf_token']);
        echo json_encode(['success' => false, 'message' => 'Security validation failed']);
        exit;
    }

    if ($input['action'] === 'select_cash_payment') {
        global $db;
        
        $db->beginTransaction();
        
        $appointmentService = new AppointmentService();
        $result = $appointmentService->completeBooking('CASH');

        if ($result['success']) {
            echo json_encode([
                'success' => true,
                'message' => 'Cash payment selected successfully',
                'appointment_id' => $result['appointment_id']
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => $result['message']
            ]);
        }
    } else {
        unset($_SESSION['booking_data']);
        unset($_SESSION['csrf_token']);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
} catch (Exception $e) {
    unset($_SESSION['booking_data']);
    unset($_SESSION['csrf_token']);
    error_log("Cash payment handler error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred: ' . $e->getMessage()]);
}
exit;
?>
