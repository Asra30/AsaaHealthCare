<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../classes/PermissionManager.php';
require_once __DIR__ . '/../../classes/Logger.php';

$logger = new Logger();

try {
    // ========================================================
    // AUTHORIZATION CHECK - FIXED VERSION
    // ========================================================
    $userRole = $_SESSION['user_role'] ?? null;
    $userId = $_SESSION['user_id'] ?? null;

    if (!$userRole || !$userId) {
        http_response_code(403);
        $_SESSION['error'] = 'Not authenticated';
        header('Location: ' . BASE_URL . '/access-denied.php');
        exit;
    }

    // Check: Only admin and staff can view details
    if ($userRole !== 'admin' && $userRole !== 'staff') {
        http_response_code(403);
        $_SESSION['error'] = 'Access Denied: Only ADMIN and STAFF can view appointment details';
        $logger->warning("User $userId (role: $userRole) denied access to details");
        header('Location: ' . BASE_URL . '/access-denied.php');
        exit;
    }

    // For staff: Check permission
    if ($userRole === 'staff') {
        $permissionsObjects = PermissionManager::getStaffPermissions($userId);

        // FIX: Extract permission_name from each permission object
        $staffPermissions = [];
        foreach ($permissionsObjects as $perm) {
            if (is_array($perm) && isset($perm['permission_name'])) {
                $staffPermissions[] = $perm['permission_name'];
            }
        }

        $logger->info("Extracted permission names: " . json_encode($staffPermissions));

        $canViewDetails = in_array('view_appointment_details', $staffPermissions)
            || in_array('view_appointments', $staffPermissions);

        if (!$canViewDetails) {
            http_response_code(403);
            $_SESSION['error'] = 'Access Denied: You do not have permission to view appointment details';
            $logger->warning("Staff $userId denied view permissions");
            header('Location: ' . BASE_URL . '/access-denied.php');
            exit;
        }
    }

    $logger->info("User $userId (role: $userRole) authorized for appointment details");

    // ========================================================
    // LOAD APPOINTMENT DATA (REST OF CODE SAME)
    // ========================================================

    $appointmentId = filter_var($_GET['appointment_id'] ?? 0, FILTER_VALIDATE_INT);

    if (!$appointmentId) {
        $_SESSION['error'] = 'Invalid appointment ID';
        header('Location: ' . BASE_URL . '/views/appointments/manage.php');
        exit;
    }

    $stmt = $db->prepare("
        SELECT 
            a.appointment_id, 
            a.appointment_date, 
            a.time_slot, 
            a.status, 
            a.notes, 
            a.created_at, 
            a.updated_at,
            u.user_id AS patient_id, 
            u.first_name AS patient_first, 
            u.last_name AS patient_last, 
            u.email AS patient_email, 
            u.mobile_number AS patient_phone,
            d.user_id AS doctor_id, 
            d.first_name AS doctor_first, 
            d.last_name AS doctor_last,
            s.specialization_name,
            p.payment_id, 
            p.payment_method, 
            p.payment_status, 
            p.amount
        FROM appointments a
        JOIN users u ON a.patient_id = u.user_id
        JOIN users d ON a.doctor_id = d.user_id
        JOIN doctor_details dd ON d.user_id = dd.user_id
        JOIN specializations s ON dd.specialization_id = s.specialization_id
        LEFT JOIN payments p ON a.appointment_id = p.appointment_id
        WHERE a.appointment_id = :id
        LIMIT 1
    ");

    $stmt->execute([':id' => $appointmentId]);
    $apt = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$apt) {
        $_SESSION['error'] = 'Appointment not found';
        $logger->warning("Appointment $appointmentId not found");
        header('Location: ' . BASE_URL . '/views/appointments/manage.php');
        exit;
    }

    // ========================================================
    // CHECK ADDITIONAL PERMISSIONS FOR ACTIONS
    // ========================================================
    if ($userRole === 'staff') {
        $permissionsObjects = PermissionManager::getStaffPermissions($userId);
        $staffPermissions = [];
        foreach ($permissionsObjects as $perm) {
            if (is_array($perm) && isset($perm['permission_name'])) {
                $staffPermissions[] = $perm['permission_name'];
            }
        }
    } else {
        $staffPermissions = [];
    }

    $canManageStatus = $userRole === 'admin' ||
        in_array('manage_appointment_status', $staffPermissions) ||
        in_array('edit_appointment_status', $staffPermissions);

    $canProcessPayment = $userRole === 'admin' ||
        in_array('process_payments', $staffPermissions) ||
        in_array('manage_payments', $staffPermissions);

    $pageTitle = "Appointment Details";
    include __DIR__ . '/../../includes/header.php';
} catch (Exception $e) {
    error_log("Details page error: " . $e->getMessage());
    $logger->error("Details page exception: " . $e->getMessage());
    $_SESSION['error'] = 'Error loading appointment details: ' . $e->getMessage();
    header('Location: ' . BASE_URL . '/views/appointments/manage.php');
    exit;
}
?>


<div class="container-fluid py-4">

    <!-- Appointment Header -->
    <div class="row mb-4">
        <div class="col-md-8">
            <div class="card">
                <div class="card-body">
                    <h3>
                        <i class="fas fa-calendar-check text-primary"></i>
                        Appointment #<?= htmlspecialchars($apt['appointment_id']) ?>
                    </h3>
                    <hr>

                    <!-- Appointment Info -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <p><strong>Date:</strong> <?= date('F d, Y', strtotime($apt['appointment_date'])) ?></p>
                            <p><strong>Time:</strong> <?= htmlspecialchars($apt['time_slot']) ?></p>
                            <p><strong>Status:</strong>
                                <span class="badge bg-<?=
                                                        $apt['status'] === 'COMPLETED' ? 'success' : ($apt['status'] === 'CANCELLED' ? 'danger' : ($apt['status'] === 'ACCEPTED' ? 'info' : 'warning'))
                                                        ?>">
                                    <?= htmlspecialchars($apt['status']) ?>
                                </span>
                            </p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Created:</strong> <?= date('M d, Y H:i', strtotime($apt['created_at'])) ?></p>
                            <p><strong>Updated:</strong> <?= date('M d, Y H:i', strtotime($apt['updated_at'])) ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Status Card -->
        <div class="col-md-4">
            <div class="card border-info">
                <div class="card-header bg-info text-white">
                    <h5>Appointment Status</h5>
                </div>
                <div class="card-body">
                    <p class="mb-3">Current: <strong><?= htmlspecialchars($apt['status']) ?></strong></p>

                    <?php if ($canManageStatus): ?>
                        <select class="form-select" id="statusSelect">
                            <option value="">Change Status</option>
                            <option value="REVIEW">Review</option>
                            <option value="ACCEPTED">Accepted</option>
                            <option value="CONSULTING">Consulting</option>
                            <option value="COMPLETED">Completed</option>
                            <option value="CANCELLED">Cancelled</option>
                        </select>
                        <button class="btn btn-primary w-100 mt-2" onclick="updateStatus()">
                            <i class="fas fa-save"></i> Update Status
                        </button>
                    <?php else: ?>
                        <p class="text-muted">You don't have permission to change status</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Patient & Doctor Info -->
    <div class="row mb-4">
        <!-- Patient Info -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-success text-white">
                    <h5><i class="fas fa-user"></i> Patient Information</h5>
                </div>
                <div class="card-body">
                    <p><strong>Name:</strong> <?= htmlspecialchars($apt['patient_first'] . ' ' . $apt['patient_last']) ?></p>
                    <p><strong>Email:</strong> <?= htmlspecialchars($apt['patient_email']) ?></p>
                    <p><strong>Phone:</strong> <?= htmlspecialchars($apt['patient_phone']) ?></p>
                </div>
            </div>
        </div>

        <!-- Doctor Info -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5><i class="fas fa-user-md"></i> Doctor Information</h5>
                </div>
                <div class="card-body">
                    <p><strong>Name:</strong> <?= htmlspecialchars($apt['doctor_first'] . ' ' . $apt['doctor_last']) ?></p>
                    <p><strong>Specialization:</strong> <?= htmlspecialchars($apt['specialization_name']) ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Info -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-warning text-dark">
                    <h5><i class="fas fa-money-bill"></i> Payment Information</h5>
                </div>
                <div class="card-body">
                    <?php if ($apt['payment_id']): ?>
                        <div class="row">
                            <div class="col-md-4">
                                <p><strong>Payment ID:</strong> #<?= htmlspecialchars($apt['payment_id']) ?></p>
                            </div>
                            <div class="col-md-4">
                                <p><strong>Amount:</strong> Rs. <?= number_format($apt['amount'], 2) ?></p>
                            </div>
                            <div class="col-md-4">
                                <p><strong>Status:</strong>
                                    <span class="badge bg-<?= $apt['payment_status'] === 'COMPLETED' ? 'success' : 'warning' ?>">
                                        <?= htmlspecialchars($apt['payment_status']) ?>
                                    </span>
                                </p>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12">
                                <p><strong>Method:</strong> <?= htmlspecialchars($apt['payment_method'] ?? 'N/A') ?></p>
                            </div>
                        </div>

                        <!-- <?php if ($canProcessPayment && $apt['payment_status'] !== 'COMPLETED' && $apt['payment_method'] === 'CASH'): ?>
                            <button class="btn btn-success" onclick="processPayment()">
                                <i class="fas fa-money-bill"></i> Process Payment
                            </button>
                        <?php endif; ?> -->
                    <?php else: ?>
                        <p class="text-muted">No payment record found</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Notes -->
    <div class="row">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-secondary text-white">
                    <h5><i class="fas fa-sticky-note"></i> Notes</h5>
                </div>
                <div class="card-body">
                    <p><?= nl2br(htmlspecialchars($apt['notes'] ?? 'No notes')) ?></p>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="loadingOverlay" class="d-none" style="
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.6);
    display: none; /* Initial hidden state, overridden by d-none */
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

<script>
    function updateStatus() {
        const status = document.getElementById('statusSelect').value;
        if (!status) {
            alert('Please select a status');
            return;
        }

        if (confirm('Change status to ' + status + '?')) {
            // 1. SHOW SPINNER BEFORE FETCH
            showSpinner();

            // FIX: Ensure 'ajax=1' is included to get a JSON response from manage.php
            const requestBody = 'appointment_id=<?= $apt["appointment_id"] ?>&status=' + status + '&ajax=1';

            fetch('<?= BASE_URL ?>/views/appointments/manage.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: requestBody
                })
                .then(r => r.json())
                .then(data => {
                    // 2. HIDE SPINNER ON SUCCESS/FAILURE RESPONSE
                    hideSpinner();
                    if (data.success) {
                        alert('Status updated!');
                        location.reload();
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(e => {
                    // 3. HIDE SPINNER ON NETWORK/JSON PARSE ERROR
                    hideSpinner();
                    alert('Error: ' + e);
                });
        }
    }

    function processPayment() {
        if (confirm('Process this payment?')) {
            fetch('<?= BASE_URL ?>/views/appointments/manage.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: 'action=process_payment&payment_id=<?= $apt["payment_id"] ?>&appointment_id=<?= $apt["appointment_id"] ?>'
                })
                .then(r => {
                    if (r.redirected) {
                        window.location.href = r.url;
                    } else {
                        return r.json();
                    }
                })
                .catch(e => alert('Error: ' + e));
        }
    }

    function showSpinner() {
        // Remove d-none and set display to flex to center the spinner
        const overlay = document.getElementById('loadingOverlay');
        overlay.classList.remove('d-none');
        overlay.style.display = 'flex';
    }

    function hideSpinner() {
        // Add d-none and hide the spinner
        const overlay = document.getElementById('loadingOverlay');
        overlay.classList.add('d-none');
        overlay.style.display = 'none';
    }
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>