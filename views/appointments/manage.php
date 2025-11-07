<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../classes/permissionManager.php';
require_once __DIR__ . '/../../classes/Logger.php';
require_once __DIR__ . '/../../services/EmailService.php';

requireLogin();

$userRole = $_SESSION['user_role'];
$staffId = $_SESSION['user_id'];
$userName = $_SESSION['user_name'];
$userEmail = $_SESSION['user_email'] ?? '';

$canManageStatus = false;
$canProcessPayment = false;

if ($userRole === 'admin') {
    $canManageStatus = true;
    $canProcessPayment = true;
} else if ($userRole === 'staff') {
    $staffId = $_SESSION['user_id'];
    $permissionsObjects = PermissionManager::getStaffPermissions($staffId);
    
 
    // FIX: Extract permission_name from permission objects
    $staffPermissions = [];
    foreach ($permissionsObjects as $perm) {
        if (is_array($perm) && isset($perm['permission_name'])) {
            $staffPermissions[] = $perm['permission_name'];
        }
    }


    $canManageStatus = in_array('manage_appointment_status', $staffPermissions)
        || in_array('edit_appointment_status', $staffPermissions);

    $canProcessPayment = in_array('process_payments', $staffPermissions)
        || in_array('manage_payments', $staffPermissions);


} else {
    http_response_code(403);
    $_SESSION['error'] = 'Access Denied: Only ADMIN and STAFF can manage appointments';
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

// ============================================================
// AJAX ENDPOINT FOR STATUS UPDATE (NO PAGE RELOAD)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManageStatus && isset($_POST['ajax']) && $_POST['ajax'] === '1') {
    header('Content-Type: application/json');

    $appointmentId = filter_var($_POST['appointment_id'] ?? 0, FILTER_VALIDATE_INT);
    $newStatus = $_POST['status'] ?? null;
    $validStatuses = ['REVIEW', 'ACCEPTED', 'CONSULTING', 'COMPLETED', 'CANCELLED', 'CANCEL_REQUESTED'];

    if ($appointmentId && in_array($newStatus, $validStatuses)) {
        try {
            $getAppt = $db->prepare("
                SELECT a.*, u.email AS patient_email, u.first_name AS patient_first,
                       u.last_name AS patient_last, d.first_name AS doctor_first,
                       d.last_name AS doctor_last
                FROM appointments a
                JOIN users u ON a.patient_id = u.user_id
                JOIN users d ON a.doctor_id = d.user_id
                WHERE a.appointment_id = :id
            ");
            $getAppt->execute([':id' => $appointmentId]);
            $apptData = $getAppt->fetch(PDO::FETCH_ASSOC);

            $stmt = $db->prepare("
                UPDATE appointments 
                SET status = :status, updated_at = NOW() 
                WHERE appointment_id = :id
            ");

            if ($stmt->execute([':status' => $newStatus, ':id' => $appointmentId])) {
                // If cancelled, update payment to FAILED
                if ($newStatus === 'CANCELLED') {
                    $updatePaymentStmt = $db->prepare("
                        UPDATE payments 
                        SET payment_status = 'FAILED'
                        WHERE appointment_id = :appt_id AND payment_status != 'COMPLETED'
                    ");
                    $updatePaymentStmt->execute([':appt_id' => $appointmentId]);
                }

                // Send email
                $emailService = new EmailService();
                $emailBody = "";
                $emailSubject = "";

                if ($newStatus === 'REVIEW') {
                    $emailSubject = "Appointment Under Review - ASAA Healthcare";
                    $emailBody = "Dear " . htmlspecialchars($apptData['patient_first']) . ",\n\n";
                    $emailBody .= "Your appointment request has been received and is currently under review.\n\n";
                    $emailBody .= "Appointment Details:\n";
                    $emailBody .= "Date: " . date('F j, Y', strtotime($apptData['appointment_date'])) . "\n";
                    $emailBody .= "Time: " . date('g:i A', strtotime($apptData['time_slot'])) . "\n";
                    $emailBody .= "Doctor: Dr. " . htmlspecialchars($apptData['doctor_first'] . ' ' . $apptData['doctor_last']) . "\n\n";
                    $emailBody .= "We will notify you once your appointment has been confirmed.\n\n";
                    $emailBody .= "Thank you for choosing ASAA Healthcare!";
                } elseif ($newStatus === 'ACCEPTED') {
                    $emailSubject = "Appointment Confirmed - ASAA Healthcare";
                    $emailBody = "Dear " . htmlspecialchars($apptData['patient_first']) . ",\n\n";
                    $emailBody .= "Great news! Your appointment has been accepted and confirmed.\n\n";
                    $emailBody .= "📅 APPOINTMENT DETAILS\n";
                    $emailBody .= "========================================\n";
                    $emailBody .= "Appointment ID: " . $appointmentId . "\n";
                    $emailBody .= "Date: " . date('F j, Y', strtotime($apptData['appointment_date'])) . "\n";
                    $emailBody .= "Time: " . date('g:i A', strtotime($apptData['time_slot'])) . "\n";
                    $emailBody .= "Doctor: Dr. " . htmlspecialchars($apptData['doctor_first'] . ' ' . $apptData['doctor_last']) . "\n";
                    $emailBody .= "Status: ACCEPTED\n";
                    $emailBody .= "========================================\n\n";
                    $emailBody .= "⏰ IMPORTANT REMINDERS:\n";
                    $emailBody .= "• Please arrive 15 minutes before your scheduled time\n";
                    $emailBody .= "• Bring a valid ID and your payment confirmation\n";
                    $emailBody .= "• If you need to reschedule, contact us at least 24 hours in advance\n\n";
                    $emailBody .= "Thank you for choosing ASAA Healthcare!";
                } elseif ($newStatus === 'CONSULTING') {
                    $emailSubject = "Your Consultation is Starting - ASAA Healthcare";
                    $emailBody = "Dear " . htmlspecialchars($apptData['patient_first']) . ",\n\n";
                    $emailBody .= "Your consultation is now starting!\n\n";
                    $emailBody .= "📅 APPOINTMENT DETAILS\n";
                    $emailBody .= "========================================\n";
                    $emailBody .= "Appointment ID: " . $appointmentId . "\n";
                    $emailBody .= "Doctor: Dr. " . htmlspecialchars($apptData['doctor_first'] . ' ' . $apptData['doctor_last']) . "\n";
                    $emailBody .= "Status: CONSULTING (In Progress)\n";
                    $emailBody .= "========================================\n\n";
                    $emailBody .= "Your consultation with our healthcare provider is underway.\n";
                    $emailBody .= "Please have your medical documents ready if needed.\n\n";
                    $emailBody .= "Thank you for choosing ASAA Healthcare!";
                } elseif ($newStatus === 'COMPLETED') {
                    $emailSubject = "Your Consultation is Complete - ASAA Healthcare";
                    $emailBody = "Dear " . htmlspecialchars($apptData['patient_first']) . ",\n\n";
                    $emailBody .= "Your consultation has been completed successfully!\n\n";
                    $emailBody .= "📅 APPOINTMENT DETAILS\n";
                    $emailBody .= "========================================\n";
                    $emailBody .= "Appointment ID: " . $appointmentId . "\n";
                    $emailBody .= "Doctor: Dr. " . htmlspecialchars($apptData['doctor_first'] . ' ' . $apptData['doctor_last']) . "\n";
                    $emailBody .= "Status: COMPLETED\n";
                    $emailBody .= "========================================\n\n";
                    $emailBody .= "✅ Next Steps:\n";
                    $emailBody .= "• Your medical records and recommendations are now available in your account\n";
                    $emailBody .= "• Please log in to view your consultation summary\n";
                    $emailBody .= "• Follow any prescribed treatments as recommended by your doctor\n\n";
                    $emailBody .= "If you have any questions or concerns, please contact us.\n\n";
                    $emailBody .= "Thank you for visiting ASAA Healthcare!";
                } elseif ($newStatus === 'CANCELLED') {
                    $emailSubject = "Appointment Cancellation Notice - ASAA Healthcare";
                    $emailBody = "Dear " . htmlspecialchars($apptData['patient_first']) . ",\n\n";
                    $emailBody .= "Your appointment has been cancelled.\n\n";
                    $emailBody .= "📅 APPOINTMENT DETAILS\n";
                    $emailBody .= "========================================\n";
                    $emailBody .= "Appointment ID: " . $appointmentId . "\n";
                    $emailBody .= "Original Date: " . date('F j, Y', strtotime($apptData['appointment_date'])) . "\n";
                    $emailBody .= "Original Time: " . date('g:i A', strtotime($apptData['time_slot'])) . "\n";
                    $emailBody .= "Doctor: Dr. " . htmlspecialchars($apptData['doctor_first'] . ' ' . $apptData['doctor_last']) . "\n";
                    $emailBody .= "Status: CANCELLED\n";
                    $emailBody .= "========================================\n\n";
                    $emailBody .= "💰 REFUND INFORMATION:\n";
                    $emailBody .= "Your payment will be processed for a refund within 3-5 business days.\n\n";
                    $emailBody .= "If you'd like to reschedule or have questions, please contact us.\n\n";
                    $emailBody .= "Thank you for understanding.";
                } elseif ($newStatus === 'CANCEL_REQUESTED') {
                    $emailSubject = "Cancellation Request Received - ASAA Healthcare";
                    $emailBody = "Dear " . htmlspecialchars($apptData['patient_first']) . ",\n\n";
                    $emailBody .= "We have received your appointment cancellation request.\n\n";
                    $emailBody .= "📅 APPOINTMENT DETAILS\n";
                    $emailBody .= "========================================\n";
                    $emailBody .= "Appointment ID: " . $appointmentId . "\n";
                    $emailBody .= "Date: " . date('F j, Y', strtotime($apptData['appointment_date'])) . "\n";
                    $emailBody .= "Time: " . date('g:i A', strtotime($apptData['time_slot'])) . "\n";
                    $emailBody .= "Doctor: Dr. " . htmlspecialchars($apptData['doctor_first'] . ' ' . $apptData['doctor_last']) . "\n";
                    $emailBody .= "Status: CANCELLATION REQUESTED\n";
                    $emailBody .= "========================================\n\n";
                    $emailBody .= "Your cancellation request is being processed.\n";
                    $emailBody .= "We will send you a confirmation once the cancellation is completed.\n\n";
                    $emailBody .= "Thank you for your understanding.";
                }

                $emailService->sendEmail($apptData['patient_email'], $emailSubject, $emailBody);
                Logger::info("Appointment $appointmentId updated to $newStatus by $userName via AJAX");

                echo json_encode(['success' => true, 'message' => "Status updated to $newStatus and email sent"]);
                exit;
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
            exit;
        }
    }

    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

// ============================================================
// PAYMENT PROCESSING (Regular form with timeout spinner)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canProcessPayment) {
    if (isset($_POST['action']) && $_POST['action'] === 'process_payment') {
        $paymentId = filter_var($_POST['payment_id'], FILTER_VALIDATE_INT);
        $appointmentId = filter_var($_POST['appointment_id'], FILTER_VALIDATE_INT);

        if ($paymentId && $appointmentId) {
            try {
                $stmt = $db->prepare("
                    SELECT p.*, a.appointment_date, a.time_slot,
                           u.first_name, u.last_name, u.email,
                           d.first_name AS doctor_first, d.last_name AS doctor_last
                    FROM payments p
                    JOIN appointments a ON p.appointment_id = a.appointment_id
                    JOIN users u ON a.patient_id = u.user_id
                    JOIN users d ON a.doctor_id = d.user_id
                    WHERE p.payment_id = :id AND a.appointment_id = :appt_id
                ");
                $stmt->execute([':id' => $paymentId, ':appt_id' => $appointmentId]);
                $payment = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($payment && $payment['payment_method'] === 'CASH' && $payment['payment_status'] === 'PENDING') {
                    $transactionRef = 'CASH-' . date('Ymd') . '-' . str_pad($paymentId, 5, '0', STR_PAD_LEFT);

                    $updateStmt = $db->prepare("
                        UPDATE payments 
                        SET payment_status = 'COMPLETED', 
                            processed_at = NOW(), 
                            processed_by = :staff_id,
                            transaction_reference = :trans_ref
                        WHERE payment_id = :id
                    ");
                    $updateStmt->execute([
                        ':staff_id' => $staffId,
                        ':id' => $paymentId,
                        ':trans_ref' => $transactionRef
                    ]);

                    $_SESSION['receipt_data'] = [
                        'payment_id' => $payment['payment_id'],
                        'appointment_id' => $appointmentId,
                        'amount' => $payment['amount'],
                        'patient_name' => $payment['first_name'] . ' ' . $payment['last_name'],
                        'doctor_name' => $payment['doctor_first'] . ' ' . $payment['doctor_last'],
                        'appointment_date' => $payment['appointment_date'],
                        'appointment_time' => $payment['time_slot'],
                        'payment_method' => $payment['payment_method'],
                        'transaction_reference' => $transactionRef,
                        'processed_by' => $userName,
                        'processed_by_email' => $userEmail,
                        'timestamp' => date('Y-m-d H:i:s')
                    ];

                    $_SESSION['payment_id'] = $paymentId;
                    $_SESSION['show_receipt_download'] = true;
                    $_SESSION['success'] = "Payment processed successfully!";

                    header('Location: ' . $_SERVER['PHP_SELF']);
                    exit;
                }
            } catch (Exception $e) {
                $_SESSION['error'] = 'Payment processing error: ' . $e->getMessage();
                Logger::error("Payment process error: " . $e->getMessage());
            }
            $page = $_GET['page'] ?? 1;
            header('Location: ' . $_SERVER['PHP_SELF'] . '?page=' . $page);
            exit;
        }
    }
}

// ============================================================
// PAGINATION & DATA FETCHING
// ============================================================
$page = max(1, filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT));
$recordsPerPage = 15;
$offset = ($page - 1) * $recordsPerPage;

$filterDoctor = $_GET['doctor'] ?? '';
$filterStatus = $_GET['status'] ?? '';
$filterDate = $_GET['date'] ?? '';
$searchTerm = $_GET['search'] ?? '';

// Count total records
$countQuery = "
    SELECT COUNT(*) as total
    FROM appointments a
    JOIN users u ON a.patient_id = u.user_id
    JOIN users d ON a.doctor_id = d.user_id
    JOIN doctor_details dd ON d.user_id = dd.user_id
    JOIN specializations s ON dd.specialization_id = s.specialization_id
    LEFT JOIN payments p ON a.appointment_id = p.appointment_id
    WHERE 1=1
";

$countParams = [];
if (!empty($filterDoctor)) {
    $countQuery .= " AND d.user_id = :doctor_id";
    $countParams[':doctor_id'] = $filterDoctor;
}
if (!empty($filterStatus)) {
    $countQuery .= " AND a.status = :status";
    $countParams[':status'] = $filterStatus;
}
if (!empty($filterDate)) {
    $countQuery .= " AND DATE(a.appointment_date) = :date";
    $countParams[':date'] = $filterDate;
}
if (!empty($searchTerm)) {
    $countQuery .= " AND (u.first_name LIKE :search_name OR u.last_name LIKE :search_lastname OR u.mobile_number LIKE :search_phone OR u.email LIKE :search_email)";
    $countParams[':search_name'] = '%' . $searchTerm . '%';
    $countParams[':search_lastname'] = '%' . $searchTerm . '%';
    $countParams[':search_phone'] = '%' . $searchTerm . '%';
    $countParams[':search_email'] = '%' . $searchTerm . '%';
}

try {
    $countStmt = $db->prepare($countQuery);
    $countStmt->execute($countParams);
    $totalRecords = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPages = ceil($totalRecords / $recordsPerPage);

    if ($page > $totalPages && $totalPages > 0) {
        $page = $totalPages;
    }
} catch (Exception $e) {
    $totalRecords = 0;
    $totalPages = 1;
}

$startRecord = ($page - 1) * $recordsPerPage + 1;
$endRecord = min($page * $recordsPerPage, $totalRecords);

// Get appointments
$query = "
    SELECT a.appointment_id, a.appointment_date, a.time_slot, a.status,
           u.first_name AS patient_first, u.last_name AS patient_last, 
           u.mobile_number AS patient_phone, u.email AS patient_email,
           d.first_name AS doctor_first, d.last_name AS doctor_last,
           s.specialization_name,
           p.payment_id, p.payment_method, p.payment_status, p.amount
    FROM appointments a
    JOIN users u ON a.patient_id = u.user_id
    JOIN users d ON a.doctor_id = d.user_id
    JOIN doctor_details dd ON d.user_id = dd.user_id
    JOIN specializations s ON dd.specialization_id = s.specialization_id
    LEFT JOIN payments p ON a.appointment_id = p.appointment_id
    WHERE 1=1
";

$params = [];
if (!empty($filterDoctor)) {
    $query .= " AND d.user_id = :doctor_id";
    $params[':doctor_id'] = $filterDoctor;
}
if (!empty($filterStatus)) {
    $query .= " AND a.status = :status";
    $params[':status'] = $filterStatus;
}
if (!empty($filterDate)) {
    $query .= " AND DATE(a.appointment_date) = :date";
    $params[':date'] = $filterDate;
}
if (!empty($searchTerm)) {
    $query .= " AND (u.first_name LIKE :search_name OR u.last_name LIKE :search_lastname OR u.mobile_number LIKE :search_phone OR u.email LIKE :search_email)";
    $params[':search_name'] = '%' . $searchTerm . '%';
    $params[':search_lastname'] = '%' . $searchTerm . '%';
    $params[':search_phone'] = '%' . $searchTerm . '%';
    $params[':search_email'] = '%' . $searchTerm . '%';
}

$query .= " ORDER BY a.appointment_date DESC, a.time_slot DESC LIMIT :offset, :limit";

try {
    $stmt = $db->prepare($query);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $recordsPerPage, PDO::PARAM_INT);
    $stmt->execute();
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $_SESSION['error'] = 'Database error: ' . $e->getMessage();
    $appointments = [];
}

// Get doctors
try {
    $stmt = $db->query("
        SELECT DISTINCT u.user_id, u.first_name, u.last_name
        FROM users u
        JOIN doctor_details dd ON u.user_id = dd.user_id
        ORDER BY u.first_name, u.last_name
    ");
    $doctors = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $doctors = [];
}

// Status Badge Color Mapping
$statusBadges = [
   'REVIEW' => ['bg-warning text-dark', 'Under Review'],
    'DOC-CONFIRMED' => ['bg-info', 'Doctor Confirmed'],
    'DOC-REJECTED' => ['bg-danger', 'Doctor Rejected'],
    'ACCEPTED' => ['bg-success', 'Accepted'],
    'CONSULTING' => ['bg-primary', 'Consulting'],
    'COMPLETED' => ['bg-secondary', 'Completed'],
    'CANCELLED' => ['bg-dark', 'Cancelled'],
    'CANCEL_REQUESTED' => ['bg-warning text-dark', 'Cancel Req.']
];

$conflicts = [];
if ($_SESSION['user_role'] === 'staff' || $_SESSION['user_role'] === 'admin') {
    require_once __DIR__ . '/../../repositories/DoctorScheduleRepository.php';
    $scheduleRepo = new DoctorScheduleRepository();
    $conflicts = $scheduleRepo->getFlaggedConflicts();
}

$pageTitle = "Appointment Management";
include __DIR__ . '/../../includes/header.php';
?>

<!-- LOADING SPINNER OVERLAY -->
<div id="loadingOverlay" class="d-none" style="
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.6);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 9999;
">
    <div class="text-center">
        <div class="spinner-border text-primary" role="status" style="width: 4rem; height: 4rem;">
            <span class="visually-hidden">Loading...</span>
        </div>
        <p class="text-white mt-3"><strong>Processing...</strong></p>
    </div>
</div>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-md-12">
            <h1 class="mb-2">
                <i class="fas fa-calendar-check"></i> Appointment Management
            </h1>
        </div>
    </div>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_SESSION['success']) ?>

            <!-- Download Receipt Button -->
            <?php if (isset($_SESSION['show_receipt_download']) && $_SESSION['show_receipt_download']): ?>
                <br><br>
                <a href="<?= BASE_URL ?>/views/payments/download-receipt.php?payment_id=<?= $_SESSION['payment_id'] ?>"
                    class="btn btn-sm btn-primary" target="_blank">
                    <i class="fas fa-download"></i> Download Receipt
                </a>
            <?php endif; ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php
        unset($_SESSION['success']);
        unset($_SESSION['payment_id']);
        unset($_SESSION['show_receipt_download']);
    endif;
    ?>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($_SESSION['error']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php unset($_SESSION['error']);
    endif; ?>

    <!-- FILTERS -->
    <div class="card mb-4">
        <div class="card-header">
            <h6 class="mb-0"><i class="fas fa-filter"></i> Filters</h6>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-2">
                    <label class="form-label"><strong>Doctor</strong></label>
                    <select name="doctor" class="form-select">
                        <option value="">All Doctors</option>
                        <?php foreach ($doctors as $doctor): ?>
                            <option value="<?= $doctor['user_id'] ?>" <?= $filterDoctor == $doctor['user_id'] ? 'selected' : '' ?>>
                                Dr. <?= htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label"><strong>Status</strong></label>
                    <select name="status" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="REVIEW" <?= $filterStatus === 'REVIEW' ? 'selected' : '' ?>>Review</option>
                        <option value="DOC-CONFIRMED" <?= $filterStatus === 'DOC-CONFIRMED' ? 'selected' : '' ?>>Doctor-Confirmed</option>
                        <option value="DOC-REJECTED" <?= $filterStatus === 'DOC-REJECTED' ? 'selected' : '' ?>>Doctor-Rejected</option>
                        <option value="ACCEPTED" <?= $filterStatus === 'ACCEPTED' ? 'selected' : '' ?>>Accepted</option>
                        <option value="CONSULTING" <?= $filterStatus === 'CONSULTING' ? 'selected' : '' ?>>Consulting</option>
                        <option value="COMPLETED" <?= $filterStatus === 'COMPLETED' ? 'selected' : '' ?>>Completed</option>
                        <option value="CANCELLED" <?= $filterStatus === 'CANCELLED' ? 'selected' : '' ?>>Cancelled</option>
                        <option value="CANCEL_REQUESTED" <?= $filterStatus === 'CANCEL_REQUESTED' ? 'selected' : '' ?>>Cancel Req.</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label"><strong>Date</strong></label>
                    <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($filterDate) ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label"><strong>Search</strong></label>
                    <input type="text" name="search" class="form-control" placeholder="Name, Phone, Email"
                        value="<?= htmlspecialchars($searchTerm) ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-search"></i> Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- TABLE -->
    <div class="card">
        <div class="card-header bg-light">
            <h6 class="mb-0 text-primary">
                <i class="fas fa-list"></i>
                <?php if ($totalRecords > 0): ?>
                    Appointments <?= $startRecord ?>-<?= $endRecord ?> of <?= $totalRecords ?>
                <?php else: ?>
                    Appointments
                <?php endif; ?>
            </h6>
        </div>
        <div class="card-body">
            <?php if (empty($appointments)): ?>
                <div class="alert alert-info" role="alert">
                    <i class="fas fa-info-circle"></i> No appointments found.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover table-striped table-sm">
                        <thead class="table-light">
                            <tr>
                                <th>Appt ID</th>
                                <th>Date & Time</th>
                                <th>Patient</th>
                                <th>Doctor</th>
                                <th>Payment</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $apt):
                                $badgeClass = $statusBadges[$apt['status']][0] ?? 'bg-secondary';
                                $badgeText = $statusBadges[$apt['status']][1] ?? $apt['status'];
                                $isCancelled = $apt['status'] === 'CANCELLED';
                            ?>
                                <tr>
                                    <td style="font-size: 0.9em;">
                                        <strong>#<?= $apt['appointment_id'] ?></strong>
                                    </td>

                                    <td style="font-size: 0.9em;">
                                        <strong><?= date('M d, Y', strtotime($apt['appointment_date'])) ?></strong><br>
                                        <small class="text-muted"><?= date('g:i A', strtotime($apt['time_slot'])) ?></small>
                                    </td>

                                    <td style="font-size: 0.9em;">
                                        <strong><?= htmlspecialchars($apt['patient_first'] . ' ' . $apt['patient_last']) ?></strong><br>
                                        <small class="text-muted"><?= htmlspecialchars($apt['patient_phone']) ?></small><br>
                                        <small class="text-muted"><?= htmlspecialchars($apt['patient_email']) ?></small>
                                    </td>

                                    <td style="font-size: 0.9em;">
                                        <strong>Dr. <?= htmlspecialchars($apt['doctor_first'] . ' ' . $apt['doctor_last']) ?></strong><br>
                                        <small class="text-muted"><?= htmlspecialchars($apt['specialization_name']) ?></small>
                                    </td>

                                    <td style="font-size: 0.85em;">
                                        <?php if ($apt['payment_method'] === 'CASH' && $apt['payment_status'] === 'PENDING'): ?>
                                            <span class="badge bg-warning">CASH - PENDING</span><br>
                                            <strong>LKR <?= number_format($apt['amount'] ?? 0, 2) ?></strong>
                                        <?php elseif ($apt['payment_method']): ?>
                                            <span class="badge bg-<?= $apt['payment_method'] === 'CARD' ? 'primary' : 'warning' ?>">
                                                <?= htmlspecialchars($apt['payment_method']) ?>
                                            </span><br>
                                            <span class="badge bg-<?= $apt['payment_status'] === 'COMPLETED' ? 'success' : 'danger' ?>">
                                                <?= htmlspecialchars($apt['payment_status']) ?>
                                            </span><br>
                                            <strong>LKR <?= number_format($apt['amount'] ?? 0, 2) ?></strong>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">N/A</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- STATUS BADGE -->
                                    <td>
                                        <span class="badge <?= $badgeClass ?>" style="font-size: 0.9em;">
                                            <?= $badgeText ?>
                                        </span>
                                    </td>

                                    <td style="white-space: nowrap; font-size: 0.85em;">
                                        <a href="<?= BASE_URL ?>/views/appointments/details.php?appointment_id=<?= $apt['appointment_id'] ?>"
                                            class="btn btn-sm btn-outline-primary" title="View">
                                            <i class="fas fa-eye"></i>
                                        </a>

                                        <!-- STATUS CHANGE - AJAX (No page reload) -->
                                        <?php if ($canManageStatus && !$isCancelled): ?>
                                            <select class="form-select form-select-sm"
                                                data-appointment-id="<?= $apt['appointment_id'] ?>"
                                                onchange="changeStatusAjax(this)"
                                                style="width: auto; display: inline-block; min-width: 110px; font-size: 0.85em;">
                                                <option value="">Change Status</option>
                                                <option value="REVIEW" <?= $apt['status'] === 'REVIEW' ? 'selected' : '' ?>>Review</option>
                                                <option value="ACCEPTED" <?= $apt['status'] === 'ACCEPTED' ? 'selected' : '' ?>>Accept</option>
                                                <option value="CONSULTING" <?= $apt['status'] === 'CONSULTING' ? 'selected' : '' ?>>Consult</option>
                                                <option value="COMPLETED" <?= $apt['status'] === 'COMPLETED' ? 'selected' : '' ?>>Complete</option>
                                                <option value="CANCELLED" <?= $apt['status'] === 'CANCELLED' ? 'selected' : '' ?>>Cancel</option>
                                                <option value="CANCEL_REQUESTED" <?= $apt['status'] === 'CANCEL_REQUESTED' ? 'selected' : '' ?>>Cancel Req.</option>
                                            </select>
                                        <?php elseif ($isCancelled): ?>
                                            <span class="badge bg-danger" style="font-size: 0.85em;">
                                                No Actions
                                            </span>
                                        <?php endif; ?>

                                        <!-- PAY BUTTON - OPENS MODAL -->
                                        <?php if ($canProcessPayment && !$isCancelled && $apt['payment_method'] === 'CASH' && $apt['payment_status'] === 'PENDING'): ?>
                                            <button type="button" class="btn btn-sm btn-success"
                                                data-bs-toggle="modal"
                                                data-bs-target="#paymentConfirmModal"
                                                data-appointment-id="<?= $apt['appointment_id'] ?>"
                                                data-payment-id="<?= $apt['payment_id'] ?>"
                                                data-amount="<?= $apt['amount'] ?? 5000; ?>"
                                                title="Process Payment">
                                                <i class="fas fa-money-bill"></i> Pay
                                            </button>
                                        <?php elseif (!$isCancelled && $apt['payment_status'] === 'COMPLETED'): ?>
                                            <a href="<?= BASE_URL ?>/views/payments/download-receipt.php?payment_id=<?= $apt['payment_id'] ?>"
                                                class="btn btn-sm btn-info" target="_blank" title="Download Receipt">
                                                <i class="fas fa-receipt"></i> Receipt
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php
    // Count conflicts
$conflictCount = count($conflicts);

// Only show conflicts tab if there are flagged appointments
if ($conflictCount > 0): ?>

    <!-- CONFLICTS TAB SECTION -->
    <div class="card mt-4">
        <div class="card-header bg-danger text-white">
            <h5 class="card-title mb-0">
                ⚠️ CONFLICTS 
                <span class="badge bg-light text-danger"><?php echo $conflictCount; ?></span>
            </h5>
        </div>

        <div class="card-body">
            <div class="alert alert-danger" role="alert">
                <strong>⚠️ Flagged for Manual Review</strong><br>
                These appointments have conflicts from doctor leave requests and require staff attention.
            </div>

            <div class="table-responsive">
                <table class="table table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>Appt ID</th>
                            <th>Date & Time</th>
                            <th>Patient</th>
                            <th>Doctor</th>
                            <th>Current Status</th>
                            <th>Conflict Reason</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($conflicts as $conflict): ?>
                        <tr class="table-danger">
                            <td><strong>#<?php echo $conflict['appointment_id']; ?></strong></td>
                            <td>
                                <strong><?php echo date('M d, Y', strtotime($conflict['appointment_date'])); ?></strong><br>
                                <small class="text-muted"><?php echo date('g:i A', strtotime($conflict['time_slot'])); ?></small>
                            </td>
                            <td>
                                <strong><?php echo htmlspecialchars($conflict['patient_first'] . ' ' . $conflict['patient_last']); ?></strong><br>
                                <small><?php echo htmlspecialchars($conflict['patient_phone']); ?></small>
                            </td>
                            <td>
                                <strong>Dr. <?php echo htmlspecialchars($conflict['doctor_first'] . ' ' . $conflict['doctor_last']); ?></strong><br>
                                <small class="text-muted"><?php echo htmlspecialchars($conflict['specialization_name'] ?? 'N/A'); ?></small>
                            </td>
                            <td>
                                <span class="badge bg-info">
                                    <?php echo isset($statusBadges[$conflict['status']]) ? $statusBadges[$conflict['status']][1] : ucfirst($conflict['status']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-warning text-dark">
                                    <?php echo htmlspecialchars($conflict['conflict_reason'] ?? 'Doctor Leave'); ?>
                                </span>
                            </td>
                            <td>
                                <a href="details.php?id=<?php echo $conflict['appointment_id']; ?>" class="btn btn-sm btn-primary">
                                    View Details
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

<?php endif; ?>

    

    <!-- PAGINATION - GREEN COLOR -->
    <?php if ($totalPages > 1): ?>
        <nav aria-label="Page navigation" class="mt-4">
            <ul class="pagination justify-content-center">
                <?php if ($page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="?page=1<?= !empty($filterDoctor) ? '&doctor=' . $filterDoctor : '' ?><?= !empty($filterStatus) ? '&status=' . $filterStatus : '' ?><?= !empty($filterDate) ? '&date=' . $filterDate : '' ?><?= !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '' ?>" style="color: #207d87; font-weight: 600;">
                            <i class="fas fa-chevron-left"></i> First
                        </a>
                    </li>
                    <li class="page-item">
                        <a class="page-link" href="?page=<?= $page - 1 ?><?= !empty($filterDoctor) ? '&doctor=' . $filterDoctor : '' ?><?= !empty($filterStatus) ? '&status=' . $filterStatus : '' ?><?= !empty($filterDate) ? '&date=' . $filterDate : '' ?><?= !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '' ?>" style="color: #207d87; font-weight: 600;">
                            <i class="fas fa-chevron-left"></i> Prev
                        </a>
                    </li>
                <?php endif; ?>

                <?php
                $startPage = max(1, $page - 2);
                $endPage = min($totalPages, $page + 2);

                if ($startPage > 1): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>

                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>" <?= $i === $page ? 'style="background-color: #207d87;"' : '' ?>>
                        <a class="page-link" href="?page=<?= $i ?><?= !empty($filterDoctor) ? '&doctor=' . $filterDoctor : '' ?><?= !empty($filterStatus) ? '&status=' . $filterStatus : '' ?><?= !empty($filterDate) ? '&date=' . $filterDate : '' ?><?= !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '' ?>"
                            style="<?= $i === $page ? 'color: white; background-color: #207d87; border-color: #207d87; font-weight: 600;' : 'color: #207d87; font-weight: 600;' ?>">
                            <?= $i ?>
                        </a>
                    </li>
                <?php endfor; ?>

                <?php if ($endPage < $totalPages): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>

                <?php if ($page < $totalPages): ?>
                    <li class="page-item">
                        <a class="page-link" href="?page=<?= $page + 1 ?><?= !empty($filterDoctor) ? '&doctor=' . $filterDoctor : '' ?><?= !empty($filterStatus) ? '&status=' . $filterStatus : '' ?><?= !empty($filterDate) ? '&date=' . $filterDate : '' ?><?= !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '' ?>" style="color: #207d87; font-weight: 600;">
                            Next <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                    <li class="page-item">
                        <a class="page-link" href="?page=<?= $totalPages ?><?= !empty($filterDoctor) ? '&doctor=' . $filterDoctor : '' ?><?= !empty($filterStatus) ? '&status=' . $filterStatus : '' ?><?= !empty($filterDate) ? '&date=' . $filterDate : '' ?><?= !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '' ?>" style="color: #207d87; font-weight: 600;">
                            Last <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </nav>

        <div class="text-center text-muted mt-2">
            <small>Page <strong><?= $page ?></strong> of <strong><?= $totalPages ?></strong> | Total: <strong><?= $totalRecords ?></strong> records</small>
        </div>
    <?php endif; ?>

</div>

<!-- ================================================================
     PAYMENT CONFIRMATION MODAL
     ================================================================ -->
<div class="modal fade" id="paymentConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title">💳 Confirm Payment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to proceed with the payment of <strong>LKR <span id="modalAmount">5000</span></strong>?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">✕ No, Cancel</button>
                <button type="button" class="btn btn-success" id="confirmPayBtn">✓ Yes, Pay</button>
            </div>
        </div>
    </div>
</div>

<!-- JAVASCRIPT -->
<script>
    function showSpinner() {
        document.getElementById('loadingOverlay').classList.remove('d-none');
        document.getElementById('loadingOverlay').style.display = 'flex';
    }

    function hideSpinner() {
        document.getElementById('loadingOverlay').classList.add('d-none');
        document.getElementById('loadingOverlay').style.display = 'none';
    }

    // AUTO HIDE SPINNER AFTER 3 SECONDS (for pay button redirect)
    function autoHideSpinner() {
        setTimeout(hideSpinner, 3000);
    }

    // AJAX STATUS CHANGE
    function changeStatusAjax(selectElement) {
        const newStatus = selectElement.value;
        const appointmentId = selectElement.getAttribute('data-appointment-id');

        if (!newStatus || !confirm('Change status to ' + newStatus + '?')) {
            selectElement.value = '';
            return;
        }

        showSpinner();

        fetch('<?= $_SERVER['PHP_SELF'] ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: 'appointment_id=' + appointmentId + '&status=' + newStatus + '&ajax=1'
            })
            .then(response => response.json())
            .then(data => {
                hideSpinner();
                if (data.success) {
                    alert(data.message);
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                    selectElement.value = '';
                }
            })
            .catch(error => {
                hideSpinner();
                alert('Error: ' + error);
                selectElement.value = '';
            });
    }

    // PAYMENT MODAL LOGIC
    let currentAppointmentId = null;
    let currentPaymentId = null;

    document.getElementById('paymentConfirmModal').addEventListener('show.bs.modal', function(e) {
        const button = e.relatedTarget;
        currentAppointmentId = button.getAttribute('data-appointment-id');
        currentPaymentId = button.getAttribute('data-payment-id');
        const amount = button.getAttribute('data-amount');
        document.getElementById('modalAmount').textContent = parseInt(amount).toLocaleString();
    });

    document.getElementById('confirmPayBtn').addEventListener('click', function() {
        if (!currentAppointmentId || !currentPaymentId) return;

        showSpinner();
        autoHideSpinner();

        // Submit the form
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="appointment_id" value="${currentAppointmentId}">
            <input type="hidden" name="payment_id" value="${currentPaymentId}">
            <input type="hidden" name="action" value="process_payment">
        `;
        document.body.appendChild(form);
        form.submit();
    });
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>