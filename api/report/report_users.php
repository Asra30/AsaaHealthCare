<?php
/**
 * report_users.php
 * Location: api/report/report_users.php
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

    // ✅ Get users created in date range
    $query = "SELECT 
                u.user_id,
                CONCAT(u.first_name, ' ', u.last_name) as name,
                u.email,
                u.mobile_number AS phone,
                r.role_name AS role,
                DATE_FORMAT(u.created_at, '%d-%m-%Y') as created_date,
                CASE WHEN u.updated_at IS NOT NULL THEN 'Active' ELSE 'Inactive' END as status
              FROM users u
              JOIN roles r ON u.role_id = r.role_id
              WHERE DATE(u.created_at) BETWEEN :start_date AND :end_date
              ORDER BY u.created_at DESC";
    
    $stmt = $db->prepare($query);
    $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 🌟 FIX: The stats query MUST join the 'roles' table 
    // to access the 'role_name' column for aggregation.
    $statsQuery = "SELECT 
                      COUNT(u.user_id) as total_users,
                      SUM(CASE WHEN r.role_name = 'staff' THEN 1 ELSE 0 END) as staff_count,
                      SUM(CASE WHEN r.role_name = 'patient' THEN 1 ELSE 0 END) as patient_count,
                      SUM(CASE WHEN r.role_name = 'doctor' THEN 1 ELSE 0 END) as doctor_count
                  FROM users u
                  JOIN roles r ON u.role_id = r.role_id
                  WHERE DATE(u.created_at) BETWEEN :start_date AND :end_date";
    
    $statsStmt = $db->prepare($statsQuery);
    $statsStmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'data' => $users,
        'stats' => [
            ['label' => 'Total Users', 'value' => $stats['total_users'] ?? 0],
            ['label' => 'Staff', 'value' => $stats['staff_count'] ?? 0],
            ['label' => 'Patients', 'value' => $stats['patient_count'] ?? 0],
            ['label' => 'Doctors', 'value' => $stats['doctor_count'] ?? 0]
        ],
        'headers' => ['ID', 'Name', 'Email', 'Phone', 'Role', 'Created', 'Status']
    ]);

} catch (Exception $e) {
    http_response_code(500);
    // ⚠️ Crucial: Always log the error details in a production environment, 
    // but keep the message clean for the client.
    error_log("Report Users Error: " . $e->getMessage()); 
    echo json_encode(['success' => false, 'message' => 'An unexpected error occurred while generating the report.']);
}