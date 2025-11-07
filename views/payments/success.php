<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../classes/Logger.php';
require_once __DIR__ . '/../../controllers/AppointmentController.php';

date_default_timezone_set('Asia/Colombo');
requireLogin();

// Initialize logger
Logger::init(dirname(dirname(dirname(__FILE__))));

Logger::info("=== SUCCESS.PHP LOADED ===");
Logger::info("User ID: " . $_SESSION['user_id']);

// Get query parameters
$appointmentId = $_GET['id'] ?? $_SESSION['appointment_id'] ?? null;
$paymentMethod = $_SESSION['payment_method'] ?? null;

Logger::debug("Appointment ID: " . ($appointmentId ?? 'NULL'));
Logger::debug("Payment Method from Session: " . ($paymentMethod ?? 'NULL'));

// Validate
if (!$appointmentId) {
    Logger::error("Invalid appointment ID - redirecting to dashboard");
    $_SESSION['error_message'] = 'Invalid appointment ID.';
    header('Location: ' . BASE_URL . '/views/dashboard/patient.php');
    exit;
}

// ✅ GENERATE TRANSACTION REFERENCE (APT-000115 format)
$transactionReference = 'APT-' . str_pad($appointmentId, 6, '0', STR_PAD_LEFT);
Logger::debug("Generated Transaction Reference: " . $transactionReference);

// Get appointment details
global $db;
$stmt = $db->prepare("
    SELECT a.*, 
           CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
           s.specialization_name,
           p.payment_method, p.payment_status, p.amount
    FROM appointments a
    JOIN users d ON a.doctor_id = d.user_id
    JOIN doctor_details dd ON d.user_id = dd.user_id
    JOIN specializations s ON dd.specialization_id = s.specialization_id
    LEFT JOIN payments p ON a.appointment_id = p.appointment_id
    WHERE a.appointment_id = ? AND a.patient_id = ?
");
$stmt->execute([$appointmentId, $_SESSION['user_id']]);
$appointment = $stmt->fetch();

Logger::debug("Appointment Status from DB: " . ($appointment ? $appointment['payment_status'] : 'NOT FOUND'));

// Verify ownership
if (!$appointment) {
    Logger::error("Appointment not found or access denied for user: " . $_SESSION['user_id']);
    $_SESSION['error_message'] = 'Appointment not found or access denied.';
    header('Location: ' . BASE_URL . '/views/dashboard/patient.php');
    exit;
}

// ✅ UPDATE PAYMENTS TABLE FOR CARD PAYMENT (with transaction reference)
if ($paymentMethod === 'CARD' && $appointment['payment_status'] !== 'COMPLETED') {
    Logger::info("Updating payment status to COMPLETED for appointment: " . $appointmentId);
    Logger::info("Transaction Reference: " . $transactionReference);
    
    $updateStmt = $db->prepare("UPDATE payments SET payment_status = 'COMPLETED', transaction_reference = ?, paid_by = ? WHERE appointment_id = ?");
    
    if ($updateStmt) {
        $result = $updateStmt->execute([$transactionReference, $appointment['patient_id'], $appointmentId]);
        
        if ($result) {
            Logger::info("✓ Payment updated successfully for appointment: " . $appointmentId);
            Logger::debug("Transaction Reference Stored: " . $transactionReference);
            
            // Re-fetch the updated appointment details
            $stmt->execute([$appointmentId, $_SESSION['user_id']]);
            $appointment = $stmt->fetch();
            
            Logger::debug("Updated Payment Status: " . $appointment['payment_status']);
        } else {
            Logger::error("Payment update FAILED for appointment: " . $appointmentId);
            Logger::error("Error: " . ($updateStmt->errorInfo()[2] ?? 'Unknown error'));
        }
    } else {
        Logger::error("Could not prepare payment update statement");
    }
} elseif ($paymentMethod === 'CASH') {
    Logger::info("Cash payment method - no database update needed. Appointment: " . $appointmentId);
    Logger::info("Transaction Reference generated but not used for cash: " . $transactionReference);
} else {
    Logger::debug("Payment already completed or no payment method provided");
}

Logger::info("Session cleanup - clearing booking data");

// Clear session data
unset($_SESSION['booking_data']);
unset($_SESSION['csrf_token']);
unset($_SESSION['appointment_id']);
unset($_SESSION['payment_method']);

Logger::info("=== SUCCESS.PHP COMPLETE ===");

$pageTitle = "Booking Confirmed - ASAA Healthcare";
include __DIR__ . '/../../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-lg">
                <div class="card-header bg-success text-white text-center py-4">
                    <h3 class="mb-0">
                        <i class="fas fa-check-circle me-2"></i>Booking Confirmed!
                    </h3>
                </div>
                
                <div class="card-body p-4">
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Your appointment has been successfully confirmed!</strong>
                        <?php if ($paymentMethod === 'CASH'): ?>
                            <br>Please pay <strong>LKR <?= number_format($appointment['amount'] ?? $appointment['clinic_fee'], 2) ?></strong> 
                            when you visit the clinic.
                        <?php else: ?>
                            <br>Payment has been processed through PayHere.
                        <?php endif; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>

                    <div class="row mt-4">
                        <div class="col-md-6 mb-3">
                            <div class="card bg-light">
                                <div class="card-header bg-primary text-white">
                                    <h6 class="mb-0"><i class="fas fa-stethoscope me-2"></i>Appointment Details</h6>
                                </div>
                                <div class="card-body">
                                    <div class="row mb-2">
                                        <div class="col-5"><strong>Doctor:</strong></div>
                                        <div class="col-7"><?= htmlspecialchars($appointment['doctor_name']) ?></div>
                                    </div>
                                    <div class="row mb-2">
                                        <div class="col-5"><strong>Specialization:</strong></div>
                                        <div class="col-7"><?= htmlspecialchars($appointment['specialization_name']) ?></div>
                                    </div>
                                    <div class="row mb-2">
                                        <div class="col-5"><strong>Date:</strong></div>
                                        <div class="col-7"><?= date('l, F j, Y', strtotime($appointment['appointment_date'])) ?></div>
                                    </div>
                                    <div class="row mb-2">
                                        <div class="col-5"><strong>Time:</strong></div>
                                        <div class="col-7"><?= date('g:i A', strtotime($appointment['time_slot'])) ?></div>
                                    </div>
                                    <div class="row">
                                        <div class="col-5"><strong>Status:</strong></div>
                                        <div class="col-7">
                                            <span class="badge bg-info"><?= ucfirst($appointment['status']) ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <div class="card bg-light">
                                <div class="card-header bg-primary text-white">
                                    <h6 class="mb-0"><i class="fas fa-money-bill me-2"></i>Payment Details</h6>
                                </div>
                                <div class="card-body">
                                    <div class="row mb-2">
                                        <div class="col-5"><strong>Amount:</strong></div>
                                        <div class="col-7">
                                            LKR <?= number_format($appointment['amount'] ?? $appointment['clinic_fee'], 2) ?>
                                        </div>
                                    </div>
                                    <div class="row mb-2">
                                        <div class="col-5"><strong>Method:</strong></div>
                                        <div class="col-7">
                                            <?php if ($appointment['payment_method'] === 'CARD'): ?>
                                                <span class="badge bg-primary">Card (PayHere)</span>
                                            <?php elseif ($appointment['payment_method'] === 'CASH'): ?>
                                                <span class="badge bg-warning text-dark">Cash at Clinic</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">N/A</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="row mb-2">
                                        <div class="col-5"><strong>Status:</strong></div>
                                        <div class="col-7">
                                            <?php if ($appointment['payment_status'] === 'COMPLETED'): ?>
                                                <span class="badge bg-success">Completed</span>
                                            <?php elseif ($appointment['payment_status'] === 'PENDING'): ?>
                                                <span class="badge bg-warning text-dark">Pending</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary"><?= ucfirst($appointment['payment_status']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-5"><strong>Ref ID:</strong></div>
                                        <div class="col-7">
                                            <small class="text-muted"><?= $transactionReference ?></small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-info mt-4" role="alert">
                        <h6 class="alert-heading"><i class="fas fa-bell me-2"></i>Important Reminders</h6>
                        <ul class="mb-0">
                            <li>Please arrive <strong>15 minutes before</strong> your scheduled appointment time</li>
                            <li>Bring a valid ID and your payment confirmation</li>
                            <li>If you need to reschedule, please contact us <strong>at least 24 hours</strong> in advance</li>
                            <li>A confirmation email has been sent to your registered email address</li>
                        </ul>
                    </div>

                    <div class="row mt-4 g-3">
                        <div class="col-md-6">
                            <a href="<?= BASE_URL ?>/views/dashboard/patient.php" class="btn btn-primary btn-lg w-100">
                                <i class="fas fa-home me-2"></i>Go to Dashboard
                            </a>
                        </div>
                        <div class="col-md-6">
                            <a href="<?= BASE_URL ?>/views/patient/appointments.php" class="btn btn-outline-primary btn-lg w-100">
                                <i class="fas fa-calendar me-2"></i>View All Appointments
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-body">
                    <h6 class="mb-3"><i class="fas fa-phone-alt me-2"></i>Need Help?</h6>
                    <p class="mb-0">
                        If you have any questions, please contact us at 
                        <strong><?= htmlspecialchars(SettingsManager::getClinicPhone()) ?></strong> or visit our clinic.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>