<?php
/**
 * report_payments.php
 * Location: api/report/report_payments.php
 */

header('Content-Type: application/json');
session_start();
require_once(__DIR__ . '/../../config/config.php');
require_once(__DIR__ . '/../../config/database.php');

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Admin access required']));
}

$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-d');

try {
    $database = new Database();
    $db = $database->getConnection();

    // ✅ Get payments
    $query = "SELECT 
                p.payment_id,
                DATE_FORMAT(p.payment_date, '%d-%m-%Y') as date,
                u.first_name as patient,
                p.amount,
                p.payment_method,
                p.payment_status as status
              FROM payments p
              LEFT JOIN users u ON p.patient_id = u.user_id
              WHERE DATE(p.payment_date) BETWEEN :start_date AND :end_date
              ORDER BY p.payment_date DESC";
    
    $stmt = $db->prepare($query);
    $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ✅ Get stats
    $statsQuery = "SELECT 
                    COUNT(*) as total_payments,
                    SUM(amount) as total_amount,
                    COUNT(CASE WHEN payment_method = 'card' THEN 1 END) as card_count,
                    COUNT(CASE WHEN payment_method = 'cash' THEN 1 END) as cash_count
                  FROM payments
                  WHERE DATE(payment_date) BETWEEN :start_date AND :end_date";
    
    $statsStmt = $db->prepare($statsQuery);
    $statsStmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'data' => $payments,
        'stats' => [
            ['label' => 'Total Payments', 'value' => $stats['total_payments'] ?? 0],
            ['label' => 'Total Amount', 'value' => 'Rs. ' . number_format($stats['total_amount'] ?? 0, 2)],
            ['label' => 'Card', 'value' => $stats['card_count'] ?? 0],
            ['label' => 'Cash', 'value' => $stats['cash_count'] ?? 0]
        ],
        'headers' => ['ID', 'Date', 'Patient', 'Amount', 'Method', 'Status']
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>