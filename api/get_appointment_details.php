<?php
require_once __DIR__ . '/../config/config.php';

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set content type to JSON
header('Content-Type: application/json');

try {
    // Check if user is logged in and is a patient
    requireLogin();

    if ($_SESSION['user_role'] !== 'patient') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Access denied']);
        exit;
    }

    // Check if appointment ID is provided
    if (!isset($_GET['id']) || empty($_GET['id'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Appointment ID is required']);
        exit;
    }

    $appointmentId = intval($_GET['id']);
    $patientId = $_SESSION['user_id'];

    // Use the global database connection
    global $db;

    if (!$db) {
        throw new Exception('Database connection not available');
    }

    $query = "SELECT a.*, 
       CONCAT(u.first_name, ' ', u.last_name) as doctor_name,
       r.role_name,
       s.specialization_name,
       dd.consultation_fee,
       dd.qualifications,
       COALESCE(p.payment_status, 'PENDING') as payment_status,
       p.payment_method,
       p.transaction_reference,
       p.amount as payment_amount
FROM appointments a 
LEFT JOIN users u ON a.doctor_id = u.user_id
LEFT JOIN roles r ON u.role_id = r.role_id           -- Add role join
LEFT JOIN doctor_details dd ON u.user_id = dd.user_id
LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
LEFT JOIN payments p ON a.appointment_id = p.appointment_id
WHERE a.appointment_id = ? AND a.patient_id = ?
";

    $stmt = $db->prepare($query);
    $stmt->execute([$appointmentId, $patientId]);
    $appointment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$appointment) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Appointment not found or access denied']);
        exit;
    }

    // Format the appointment data for display
    $formattedAppointment = [
        'appointment_id' => $appointment['appointment_id'],
        'appointment_date' => date('F j, Y', strtotime($appointment['appointment_date'])),
        'time_slot' => date('g:i A', strtotime($appointment['time_slot'])),
        'status' => ucfirst(strtolower($appointment['status'])),
        'status_class' => [
            'REVIEW' => 'warning',
            'CONFIRMED' => 'info',
            'COMPLETED' => 'success',
            'CANCELLED' => 'danger'
        ][$appointment['status']] ?? 'secondary',
        'doctor_name' => $appointment['doctor_name'] ?? 'Unknown Doctor',
        // 'doctor_position' => $appointment['doctor_position'] ?? 'Doctor',
        'specialization' => $appointment['specialization_name'] ?? 'General Medicine',
        'consultation_fee' => number_format($appointment['consultation_fee'] ?? 0, 2),
        'qualifications' => $appointment['qualifications'] ?? 'Not specified',
        'notes' => $appointment['notes'] ?? 'No additional notes',
        'payment_status' => ucfirst(strtolower($appointment['payment_status'])),
        'payment_class' => [
            'PAID' => 'success',
            'PENDING' => 'warning',
            'FAILED' => 'danger'
        ][$appointment['payment_status']] ?? 'secondary',
        'payment_method' => $appointment['payment_method'] ?? 'Not specified',
        'transaction_reference' => $appointment['transaction_reference'] ?? 'N/A',
        'payment_amount' => number_format($appointment['payment_amount'] ?? $appointment['consultation_fee'] ?? 0, 2),
        'created_at' => date('F j, Y g:i A', strtotime($appointment['created_at'])),
        'updated_at' => date('F j, Y g:i A', strtotime($appointment['updated_at']))
    ];

    // Generate HTML content for the modal
    $html = '
    <div class="row">
        <div class="col-md-6">
            <h6 class="text-primary mb-3">
                <i class="fas fa-info-circle me-2"></i>
                Appointment Information
            </h6>
            <table class="table table-sm table-borderless">
                <tr>
                    <td class="text-muted" style="width: 40%;">Appointment ID:</td>
                    <td><strong>#' . $formattedAppointment['appointment_id'] . '</strong></td>
                </tr>
                <tr>
                    <td class="text-muted">Date & Time:</td>
                    <td><strong>' . $formattedAppointment['appointment_date'] . ' at ' . $formattedAppointment['time_slot'] . '</strong></td>
                </tr>
                <tr>
                    <td class="text-muted">Status:</td>
                    <td><span class="badge bg-' . $formattedAppointment['status_class'] . '">' . $formattedAppointment['status'] . '</span></td>
                </tr>
                <tr>
                    <td class="text-muted">Booked On:</td>
                    <td>' . $formattedAppointment['created_at'] . '</td>
                </tr>
                <tr>
                    <td class="text-muted">Last Updated:</td>
                    <td>' . $formattedAppointment['updated_at'] . '</td>
                </tr>
            </table>
        </div>

        <div class="col-md-6">
            <h6 class="text-primary mb-3">
                <i class="fas fa-user-md me-2"></i>
                Doctor Information
            </h6>
            <table class="table table-sm table-borderless">
                <tr>
                    <td class="text-muted" style="width: 40%;">Doctor:</td>
                    <td><strong>Dr. ' . htmlspecialchars($formattedAppointment['doctor_name']) . '</strong></td>
                </tr>
                <tr>
                    <td class="text-muted">Specialization:</td>
                    <td>' . htmlspecialchars($formattedAppointment['specialization']) . '</td>
                </tr>
                <tr>
                    <td class="text-muted">Qualifications:</td>
                    <td>' . htmlspecialchars($formattedAppointment['qualifications']) . '</td>
                </tr>
                <tr>
                    <td class="text-muted">Consultation Fee:</td>
                    <td><strong>LKR ' . $formattedAppointment['consultation_fee'] . '</strong></td>
                </tr>
            </table>
        </div>
    </div>

    <div class="row mt-3">
        <div class="col-md-6">
            <h6 class="text-primary mb-3">
                <i class="fas fa-credit-card me-2"></i>
                Payment Information
            </h6>
            <table class="table table-sm table-borderless">
                <tr>
                    <td class="text-muted" style="width: 40%;">Payment Status:</td>
                    <td><span class="badge bg-' . $formattedAppointment['payment_class'] . '">' . $formattedAppointment['payment_status'] . '</span></td>
                </tr>
                <tr>
                    <td class="text-muted">Payment Method:</td>
                    <td>' . htmlspecialchars($formattedAppointment['payment_method']) . '</td>
                </tr>
                <tr>
                    <td class="text-muted">Reference:</td>
                    <td>' . htmlspecialchars($formattedAppointment['transaction_reference']) . '</td>
                </tr>
                <tr>
                    <td class="text-muted">Amount:</td>
                    <td><strong>LKR ' . $formattedAppointment['payment_amount'] . '</strong></td>
                </tr>
            </table>
        </div>

        <div class="col-md-6">
            <h6 class="text-primary mb-3">
                <i class="fas fa-sticky-note me-2"></i>
                Additional Notes
            </h6>
            <div class="bg-light p-3" style="border-radius: 8px;">
                <p class="mb-0">' . nl2br(htmlspecialchars($formattedAppointment['notes'])) . '</p>
            </div>
        </div>
    </div>';

    echo json_encode([
        'success' => true,
        'data' => $formattedAppointment,
        'html' => $html
    ]);
} catch (Exception $e) {
    error_log("Appointment details API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage(),
        'debug' => [
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]
    ]);
}
