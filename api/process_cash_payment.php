<?php
/**
 * process_cash_payment.php
 * API endpoint for processing cash payments
 * Used by both Staff and Admin interfaces
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../components/PaymentProcessor.php';

// Set JSON response header
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required']);
    exit;
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Verify CSRF token
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit;
}

try {
    $paymentProcessor = new PaymentProcessor();
    $userId = $_SESSION['user_id'];
    $userRole = $_SESSION['user_role'];
    
    // Check permission
    if (!$paymentProcessor->checkPaymentPermission($userId, $userRole)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Permission denied']);
        exit;
    }
    
    // Get request data
    $paymentId = filter_var($_POST['payment_id'], FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? 'COMPLETED';
    $notes = trim($_POST['notes'] ?? '');
    
    // Validate inputs
    if (!$paymentId) {
        echo json_encode(['success' => false, 'message' => 'Invalid payment ID']);
        exit;
    }
    
    $allowedActions = ['COMPLETED', 'FAILED', 'REFUNDED'];
    if (!in_array($action, $allowedActions)) {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        exit;
    }
    
    // Process the payment
    $result = $paymentProcessor->processCashPayment($paymentId, $userId, $action, $notes);
    
    // Return result
    echo json_encode($result);
    
} catch (Exception $e) {
    error_log("Cash payment processing API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal server error']);
}
?>