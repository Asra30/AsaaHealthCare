<?php
/**
 * report_appointments.php
 * Location: /public/api/report_appointments.php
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

    // ✅ Get appointments with stats
    $query = "SELECT 
                a.appointment_id,
                DATE_FORMAT(a.appointment_date, '%d-%m-%Y') as date,
                TIME_FORMAT(a.time_slot, '%H:%i') as time,
                u_patient.first_name as patient,
                u_doctor.first_name as doctor,
                a.status,
                a.notes
              FROM appointments a
              LEFT JOIN users u_patient ON a.patient_id = u_patient.user_id
              LEFT JOIN users u_doctor ON a.doctor_id = u_doctor.user_id
              WHERE DATE(a.appointment_date) BETWEEN :start_date AND :end_date
              ORDER BY a.appointment_date DESC";
    
    $stmt = $db->prepare($query);
    $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ✅ Get stats
    $statsQuery = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                    SUM(CASE WHEN status = 'review' THEN 1 ELSE 0 END) as review,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
                  FROM appointments
                  WHERE DATE(appointment_date) BETWEEN :start_date AND :end_date";
    
    $statsStmt = $db->prepare($statsQuery);
    $statsStmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'data' => $appointments,
        'stats' => [
            ['label' => 'Total Appointments', 'value' => $stats['total'] ?? 0],
            ['label' => 'Completed', 'value' => $stats['completed'] ?? 0],
            ['label' => 'Review', 'value' => $stats['review'] ?? 0],
            ['label' => 'Cancelled', 'value' => $stats['cancelled'] ?? 0]
        ],
        'headers' => ['ID', 'Date', 'Time', 'Patient', 'Doctor', 'Status', 'Notes']
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>