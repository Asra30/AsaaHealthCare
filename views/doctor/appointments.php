<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/DoctorController.php';

// Check authentication and role
requireLogin();

if ($_SESSION['user_role'] !== 'doctor') {
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

$doctorController = new DoctorController();

// ✅ Handle appointment status update - NO EMAIL SENDING FOR DOCTOR ACTIONS
if ($_POST && isset($_POST['update_status'])) {
    // Validate CSRF token
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed. Please try again.';
    } else {
        $appointmentId = $_POST['appointment_id'];
        $status = $_POST['status'];
        $notes = $_POST['notes'] ?? null;

        // Update appointment status (no email sending)
        $result = $doctorController->updateAppointmentStatus($appointmentId, $_SESSION['user_id'], $status, $notes);

        if ($result['success']) {
            $success = $result['message'];
            // ✅ NO EMAIL SENDING HERE - Doctor decisions are internal only
            // Emails are sent by staff when they change status to ACCEPTED/CANCELLED
        } else {
            $error = $result['message'];
        }
    }
}

// Get filter parameters
$filters = [
    'status' => $_GET['status'] ?? '',
    'date_from' => $_GET['date_from'] ?? date('Y-m-d'),
    'date_to' => $_GET['date_to'] ?? '',
    'patient_search' => $_GET['patient_search'] ?? ''
];

// Get appointments
$appointmentsResult = $doctorController->getAppointments($_SESSION['user_id'], $filters);
$appointments = $appointmentsResult['success'] ? $appointmentsResult['data'] : [];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="container-fluid mt-4 fade-in">
    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2 class="mb-1 text-primary">
                        <i class="fas fa-calendar-check me-2"></i>
                        My Appointment Schedule
                    </h2>
                    <p class="text-muted mb-0">Review and manage patient appointments</p>
                </div>
                <div>
                    <button class="btn btn-primary hover-lift" onclick="exportSchedule()">
                        <i class="fas fa-download me-2"></i>
                        Export Schedule
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Success/Error Messages -->
    <?php if (isset($success)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?= htmlspecialchars($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Filters Card -->
    <div class="card mb-4 hover-lift">
        <div class="card-header">
            <h5 class="card-title mb-0">
                <i class="fas fa-filter me-2"></i>
                Filter Appointments
            </h5>
        </div>
        <div class="card-body">
            <form method="GET" action="" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="REVIEW" <?= $filters['status'] === 'REVIEW' ? 'selected' : '' ?>>
                            ⏳ Pending Review
                        </option>
                        <option value="DOC-CONFIRMED" <?= $filters['status'] === 'DOC-CONFIRMED' ? 'selected' : '' ?>>
                            ✅ Doctor Confirmed
                        </option>
                        <option value="DOC-REJECTED" <?= $filters['status'] === 'DOC-REJECTED' ? 'selected' : '' ?>>
                            ❌ Doctor Rejected
                        </option>
                        <option value="ACCEPTED" <?= $filters['status'] === 'ACCEPTED' ? 'selected' : '' ?>>
                            ✓ Accepted
                        </option>
                        <option value="CANCELLED" <?= $filters['status'] === 'CANCELLED' ? 'selected' : '' ?>>
                            ✗ Cancelled
                        </option>
                        <option value="CONSULTING" <?= $filters['status'] === 'CONSULTING' ? 'selected' : '' ?>>
                            🔄 Consulting
                        </option>
                        <option value="COMPLETED" <?= $filters['status'] === 'COMPLETED' ? 'selected' : '' ?>>
                            ✓ Completed
                        </option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">From Date</label>
                    <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars($filters['date_from']) ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label">To Date</label>
                    <input type="date" name="date_to" class="form-control" value="<?= htmlspecialchars($filters['date_to']) ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Search Patient</label>
                    <input type="text" name="patient_search" class="form-control"
                        value="<?= htmlspecialchars($filters['patient_search']) ?>"
                        placeholder="Patient name or email">
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary me-2 hover-lift">
                        <i class="fas fa-search me-1"></i> Apply Filters
                    </button>
                    <a href="?" class="btn btn-outline-secondary hover-lift">
                        <i class="fas fa-times me-1"></i> Clear
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Appointments Table -->
    <div class="card hover-lift">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">
                    Appointment Schedule
                    <span class="badge bg-light text-dark ms-2"><?= count($appointments) ?></span>
                </h5>
                <div class="dropdown">
                    <button class="btn btn-outline-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                        <i class="fas fa-cog me-1"></i> Actions
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="#" onclick="exportToCSV()">
                                <i class="fas fa-file-csv me-2"></i> Export CSV
                            </a></li>
                        <li><a class="dropdown-item" href="#" onclick="printSchedule()">
                                <i class="fas fa-print me-2"></i> Print Schedule
                            </a></li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="card-body mt-2 p-0">
            <?php if (!empty($appointments)): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0" id="appointmentsTable">
                        <thead>
                            <tr>
                                <th class="py-3">Appt ID</th>
                                <th class="py-3">Date & Time</th>
                                <th class="py-3">Patient</th>
                                <th class="py-3">Contact</th>
                                <th class="py-3">Status</th>
                                <th class="py-3">Payment</th>
                                <th class="py-3">Notes</th>
                                <th class="py-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $appointment): ?>
                                <tr>
                                    <td class="py-3"><strong>#<?= $appointment['appointment_id'] ?></strong></td>
                                    <td class="py-3">
                                        <div>
                                            <strong><?= date('M j, Y', strtotime($appointment['appointment_date'])) ?></strong>
                                            <br>
                                            <small class="text-muted"><?= date('g:i A', strtotime($appointment['time_slot'])) ?></small>
                                        </div>
                                    </td>
                                   <td class="py-3">
    <div class="d-flex align-items-center">
        <div class="user-avatar me-3">
            <img src="<?= !empty($appointment['patient_info']['profile_image']) && file_exists(dirname(__DIR__, 2) . '/' . $appointment['patient_info']['profile_image'])
                            ? BASE_URL . '/' . htmlspecialchars($appointment['patient_info']['profile_image'])
                            : BASE_URL . '/uploads/profile_images/user-profile.jpg' ?>"
                 alt="Profile Image"
                 class="rounded-circle"
                 width="40" height="40"
                 style="object-fit: cover;">
        </div>
        <div>
            <strong><?= htmlspecialchars($appointment['patient_name']) ?></strong><br>
            <small class="text-muted">ID: #<?= $appointment['patient_id'] ?></small>
        </div>
    </div>
</td>
                                    <td class="py-3">
                                        <div>
                                            <small class="d-block"><?= htmlspecialchars($appointment['patient_email']) ?></small>
                                            <small class="text-muted"><?= htmlspecialchars($appointment['patient_mobile']) ?></small>
                                        </div>
                                    </td>
                                    <td class="py-3">
                                        <?php
                                        $statusConfig = [
                                            'REVIEW' => ['warning', '⏳ Pending Review'],
                                            'DOC-CONFIRMED' => ['success', '✅ Doctor Confirmed'],
                                            'DOC-REJECTED' => ['danger', '❌ Doctor Rejected'],
                                            'ACCEPTED' => ['success', '✓ Accepted'],
                                            'CANCELLED' => ['danger', '✗ Cancelled'],
                                            'CONSULTING' => ['info', '🔄 Consulting'],
                                            'COMPLETED' => ['success', '✓ Completed']
                                        ];
                                        $config = $statusConfig[$appointment['status']] ?? ['secondary', ucfirst($appointment['status'])];
                                        ?>
                                        <span class="badge bg-<?= $config[0] ?>">
                                            <?= $config[1] ?>
                                        </span>
                                    </td>
                                    <td class="py-3">
                                        <?php
                                        $paymentClass = [
                                            'PAID' => 'success',
                                            'PENDING' => 'warning',
                                            'FAILED' => 'danger',
                                            'COMPLETED' => 'success'
                                        ][$appointment['payment_status']] ?? 'secondary';
                                        ?>
                                        <span class="badge bg-<?= $paymentClass ?>">
                                            <?= ucfirst(strtolower($appointment['payment_status'])) ?>
                                        </span>
                                    </td>
                                    <td class="py-3">
                                        <div style="max-width: 150px;">
                                            <?php if (!empty($appointment['notes'])): ?>
                                                <small><?= htmlspecialchars(substr($appointment['notes'], 0, 50)) ?><?= strlen($appointment['notes']) > 50 ? '...' : '' ?></small>
                                            <?php else: ?>
                                                <small class="text-muted">No notes</small>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="py-3">
                                        <div class="btn-group" role="group">
                                            <a href="<?= BASE_URL ?>/views/doctor/patients.php?patient_id=<?= $appointment['patient_id'] ?>"
                                                class="btn btn-outline-primary btn-sm"
                                                title="View Patient">
                                                <i class="fas fa-user"></i>
                                            </a>

                                            <!-- ✅ ONLY SHOW FOR REVIEW STATUS -->
                                            <?php if ($appointment['status'] === 'REVIEW'): ?>
                                                <button type="button" class="btn btn-outline-success btn-sm"
                                                    onclick="updateStatus(<?= $appointment['appointment_id'] ?>, 'DOC-CONFIRMED')"
                                                    title="Confirm Appointment">
                                                    <i class="fas fa-check"></i> Confirm
                                                </button>

                                                <button type="button" class="btn btn-outline-danger btn-sm"
                                                    onclick="updateStatus(<?= $appointment['appointment_id'] ?>, 'DOC-REJECTED')"
                                                    title="Reject Appointment">
                                                    <i class="fas fa-times"></i> Reject
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-calendar-times fa-4x text-muted mb-4"></i>
                    <h4 class="text-muted mb-3">No Appointments Found</h4>
                    <p class="text-muted mb-4">
                        <?php if (array_filter($filters)): ?>
                            No appointments match your current filters. Try adjusting your search criteria.
                        <?php else: ?>
                            You don't have any appointments scheduled yet.
                        <?php endif; ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Update Status Modal - NO EMAIL SENDING -->
<div class="modal fade" id="statusModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Update Appointment Status</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <input type="hidden" name="appointment_id" id="statusAppointmentId">
                    <input type="hidden" name="status" id="statusValue">

                    <div class="mb-3">
                        <label class="form-label">Status Change</label>
                        <div id="statusInfo" class="alert alert-info mb-3"></div>
                        <select class="form-select" id="statusSelect" onchange="updateStatusValue(); updateStatusInfo()" disabled>
                            <option value="DOC-CONFIRMED">✅ Confirm Appointment</option>
                            <option value="DOC-REJECTED">❌ Reject Appointment</option>
                        </select>
                        <small class="text-muted d-block mt-2">
                            ℹ️ Your decision will be recorded. Staff can then take final action and notify the patient.
                        </small>
                    </div>

                    <div class="mb-3">
                        <label for="notes" class="form-label">Consultation Notes (Optional)</label>
                        <textarea class="form-control" id="notes" name="notes" rows="4"
                            placeholder="Add any clinical notes or recommendations..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_status" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>
                        Update Status
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function updateStatus(appointmentId, status) {
        document.getElementById('statusAppointmentId').value = appointmentId;
        document.getElementById('statusValue').value = status;
        document.getElementById('statusSelect').value = status;

        // Enable status select
        document.getElementById('statusSelect').disabled = false;
        updateStatusInfo();

        // Show modal AFTER setting values
        const modal = new bootstrap.Modal(document.getElementById('statusModal'));
        modal.show();
    }

    function updateStatusValue() {
        const select = document.getElementById('statusSelect');
        document.getElementById('statusValue').value = select.value;
    }

    function updateStatusInfo() {
        const status = document.getElementById('statusSelect').value;
        const infoDiv = document.getElementById('statusInfo');

        // ✅ Safety check - element might not exist yet
        if (!infoDiv) {
            console.warn('statusInfo element not found');
            return;
        }

        if (status === 'DOC-CONFIRMED') {
            infoDiv.innerHTML = '✅ You have confirmed this appointment. Staff will now review and send confirmation to patient.';
        } else if (status === 'DOC-REJECTED') {
            infoDiv.innerHTML = '❌ You have rejected this appointment. Staff will review and notify the patient of cancellation.';
        }
    }

    function exportToCSV() {
        const table = document.getElementById('appointmentsTable');
        if (!table) {
            alert('No appointments to export');
            return;
        }

        let csv = [];

        const headers = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());
        csv.push(headers.join(','));

        const rows = Array.from(table.querySelectorAll('tbody tr'));
        rows.forEach(row => {
            const cols = Array.from(row.querySelectorAll('td')).slice(0, -1).map(td => {
                return '"' + td.textContent.trim().replace(/"/g, '""') + '"';
            });
            csv.push(cols.join(','));
        });

        const csvContent = csv.join('\n');
        const blob = new Blob([csvContent], {
            type: 'text/csv'
        });
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'doctor_appointments_' + new Date().toISOString().split('T')[0] + '.csv';
        a.click();
        window.URL.revokeObjectURL(url);
    }

    function printSchedule() {
        window.print();
    }

    function exportSchedule() {
        exportToCSV();
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>