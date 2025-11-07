<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/PatientController.php';

requireLogin();

if ($_SESSION['user_role'] !== 'patient') {
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

$patientController = new PatientController();

// Handle appointment cancellation
if ($_POST && isset($_POST['cancel_appointment'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed. Please try again.';
    } else {
        $appointmentId = $_POST['appointment_id'];
        $result = $patientController->cancelAppointment($appointmentId, $_SESSION['user_id']);

        if ($result['success']) {
            $success = $result['message'];
        } else {
            $error = $result['message'];
        }
    }
}

// Get filter parameters
$filters = [
    'status' => $_GET['status'] ?? '',
    'doctor_id' => $_GET['doctor_id'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'specialization' => $_GET['specialization'] ?? ''
];

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$itemsPerPage = 10;

// Get appointments with filters
$appointmentsResult = $patientController->getAppointments($_SESSION['user_id'], $filters);
$allAppointments = $appointmentsResult['success'] ? $appointmentsResult['data'] : [];

// Calculate pagination
$totalItems = count($allAppointments);
$totalPages = ceil($totalItems / $itemsPerPage);
$offset = ($page - 1) * $itemsPerPage;
$appointments = array_slice($allAppointments, $offset, $itemsPerPage);

// Get unique doctors for filters
$uniqueDoctors = [];
foreach ($allAppointments as $appointment) {
    if (isset($appointment['doctor_info'])) {
        $uniqueDoctors[$appointment['doctor_id']] = $appointment['doctor_info'];
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    /* ============ MODERN UI STYLING ============ */
    :root {
        --primary: #007d87;
        --secondary: #0056b3;
        --success: #198754;
        --warning: #ffc107;
        --info: #0dcaf0;
        --danger: #dc3545;
    }

    .container-fluid.appointments-modern {
        max-width: 1400px;
        margin: 0 auto;
        padding: 2rem 1rem;
    }

    /* Page Header */
    .appointments-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 2rem;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .appointments-header-content h2 {
        margin: 0;
        font-size: 2rem;
        font-weight: 600;
        color: #212529;
    }

    .appointments-header-content p {
        margin: 0.25rem 0 0 0;
        color: #6c757d;
        font-size: 0.95rem;
    }

    /* Cards Modern */
    .card-modern {
        border: 1px solid #e9ecef;
        border-radius: 1rem;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .card-modern:hover {
        border-color: var(--primary);
        box-shadow: 0 8px 24px rgba(0, 125, 135, 0.12);
        transform: translateY(-2px);
    }

    .card-modern .card-header {
        background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
        border-bottom: 1px solid #e9ecef;
        padding: 1.5rem;
        border-radius: 1rem 1rem 0 0;
    }

    .card-modern .card-header .card-title {
        margin: 0;
        font-size: 1.1rem;
        font-weight: 600;
        color: #212529;
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .card-modern .card-body {
        padding: 2rem 1.5rem;
    }

    /* Form Styling */
    .form-filter-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 1rem;
        margin-bottom: 1rem;
    }

    .form-label {
        font-weight: 500;
        color: #495057;
        font-size: 0.9rem;
        margin-bottom: 0.5rem;
    }

    .form-control,
    .form-select {
        border: 1px solid #dee2e6;
        border-radius: 0.75rem;
        padding: 0.65rem 0.875rem;
        font-size: 0.95rem;
        transition: all 0.2s;
    }

    .form-control:focus,
    .form-select:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 0.2rem rgba(0, 125, 135, 0.15);
    }

    /* Table Responsive */
    .table-appointments {
        width: 100%;
        border-collapse: collapse;
    }

    .table-appointments thead {
        background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
        border-bottom: 2px solid #dee2e6;
    }

    .table-appointments thead th {
        padding: 1rem;
        font-weight: 600;
        color: #495057;
        text-align: left;
        font-size: 0.9rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .table-appointments tbody tr {
        border-bottom: 1px solid #e9ecef;
        transition: all 0.2s;
    }

    .table-appointments tbody tr:hover {
        background-color: #f8f9fa;
    }

    .table-appointments tbody td {
        padding: 1.25rem 1rem;
        color: #495057;
        font-size: 0.95rem;
    }

    .table-appointments tbody td strong {
        color: #212529;
    }

    /* Doctor Name Link */
    .doctor-name-link {
        color: var(--primary);
        cursor: pointer;
        text-decoration: none;
        font-weight: 600;
        transition: all 0.2s;
        display: inline-block;
    }

    .doctor-name-link:hover {
        color: var(--secondary);
        text-decoration: underline;
    }

    /* Badges */
    .badge-custom {
        display: inline-block;
        padding: 0.5rem 0.75rem;
        border-radius: 0.5rem;
        font-size: 0.8rem;
        font-weight: 600;
        text-transform: capitalize;
    }

    .badge-status-review {
        background-color: rgba(255, 193, 7, 0.15);
        color: #e08000;
    }

    .badge-status-confirmed {
        background-color: rgba(13, 202, 240, 0.15);
        color: #0056b3;
    }

    .badge-status-completed {
        background-color: rgba(25, 135, 84, 0.15);
        color: #198754;
    }

    .badge-status-accepted{
        background-color: rgba(0, 255, 4, 0.31);
        color:#198754;
    }

    .badge-status-doc-rejected{
        background-color: rgba(220, 53, 69, 0.15);
        color: #dc3545;
    }

    .badge-status-cancelled {
        background-color: rgba(255, 0, 25, 0.35);
        color: #490202ff;
    }

    .badge-payment-completed {
        background-color: rgba(25, 135, 84, 0.15);
        color: #198754;
    }

    .badge-payment-pending {
        background-color: rgba(255, 193, 7, 0.15);
        color: #e08000;
    }

    .badge-payment-failed {
        background-color: rgba(220, 53, 69, 0.15);
        color: #dc3545;
    }

    /* Buttons */
    .btn-filter-group {
        display: flex;
        gap: 0.75rem;
    }

    .btn-hover-lift {
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .btn-hover-lift:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.12);
    }

    .btn-sm-icon {
        width: 36px;
        height: 36px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 0.5rem;
        border: 1px solid #dee2e6;
        background: white;
        color: #6c757d;
        cursor: pointer;
        transition: all 0.2s;
        font-size: 0.9rem;
    }

    .btn-sm-icon:hover {
        border-color: var(--primary);
        color: var(--primary);
        background: rgba(0, 125, 135, 0.05);
    }

    /* Alerts */
    .alert-modern {
        border: none;
        border-left: 4px solid;
        border-radius: 0.75rem;
        padding: 1rem 1.25rem;
        margin-bottom: 1.5rem;
        display: flex;
        align-items: flex-start;
        gap: 1rem;
        background: rgba(0, 0, 0, 0.02);
    }

    .alert-success.alert-modern {
        border-left-color: #198754;
        color: #198754;
    }

    .alert-danger.alert-modern {
        border-left-color: #dc3545;
        color: #dc3545;
    }

    /* Empty State */
    .empty-state-modern {
        text-align: center;
        padding: 4rem 2rem;
    }

    .empty-state-modern i {
        font-size: 4rem;
        color: #dee2e6;
        margin-bottom: 1rem;
    }

    .empty-state-modern h4 {
        color: #495057;
        margin-bottom: 0.5rem;
        font-size: 1.25rem;
    }

    .empty-state-modern p {
        color: #6c757d;
        margin-bottom: 1.5rem;
    }

    /* Pagination */
    .pagination-modern {
        display: flex;
        justify-content: center;
        gap: 0.5rem;
        margin-top: 2rem;
        flex-wrap: wrap;
    }

    .pagination-item {
        width: 36px;
        height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #dee2e6;
        background: white;
        color: var(--primary);
        border-radius: 0.5rem;
        cursor: pointer;
        font-size: 0.9rem;
        font-weight: 500;
        transition: all 0.2s;
        text-decoration: none;
    }

    .pagination-item:hover:not(.disabled) {
        border-color: var(--primary);
        background: rgba(0, 125, 135, 0.1);
        transform: translateY(-2px);
    }

    .pagination-item.active {
        background: var(--primary);
        color: white;
        border-color: var(--primary);
    }

    .pagination-item.disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .pagination-info {
        text-align: center;
        margin-top: 1.5rem;
        color: #6c757d;
        font-size: 0.9rem;
    }

    /* Responsive */
    @media (max-width: 768px) {
        .form-filter-row {
            grid-template-columns: 1fr;
        }

        .appointments-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .table-appointments {
            font-size: 0.85rem;
        }

        .table-appointments thead th,
        .table-appointments tbody td {
            padding: 0.75rem 0.5rem;
        }

        .btn-group {
            flex-wrap: wrap;
        }
    }

    /* User Avatar */
    .user-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--primary), var(--secondary));
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: 600;
    }

    /* Doctor Profile Modal */
    .doctor-profile-content {
        padding: 2rem;
    }

    .doctor-profile-header {
        text-align: center;
        margin-bottom: 2rem;
        padding-bottom: 2rem;
        border-bottom: 1px solid #e9ecef;
    }

    .doctor-profile-avatar {
        width: 100px;
        height: 100px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--primary), var(--secondary));
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 3rem;
        margin: 0 auto 1rem;
    }

    .doctor-profile-name {
        font-size: 1.5rem;
        font-weight: 600;
        color: #212529;
        margin-bottom: 0.5rem;
    }

    .doctor-profile-specialty {
        color: var(--primary);
        font-weight: 500;
        margin-bottom: 1rem;
    }

    .doctor-profile-info {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 1.5rem;
        margin-top: 2rem;
    }

    .info-box {
        padding: 1rem;
        background: #f8f9fa;
        border-radius: 0.75rem;
        border-left: 3px solid var(--primary);
    }

    .info-label {
        font-size: 0.8rem;
        color: #6c757d;
        text-transform: uppercase;
        font-weight: 600;
        letter-spacing: 0.5px;
    }

    .info-value {
        font-size: 1rem;
        color: #212529;
        font-weight: 600;
        margin-top: 0.5rem;
    }
</style>

<div class="container-fluid appointments-modern mt-4 fade-in">
    <!-- Page Header -->
    <div class="appointments-header">
        <div class="appointments-header-content">
            <h2><i class="fas fa-calendar-alt me-2"></i>My Appointments</h2>
            <p>View and manage your appointment history</p>
        </div>
        <div>
            <a href="<?= BASE_URL ?>/views/appointments/book.php" class="btn btn-primary btn-hover-lift">
                <i class="fas fa-plus me-2"></i>Book New Appointment
            </a>
        </div>
    </div>

    <!-- Success/Error Messages -->
    <?php if (isset($success)): ?>
        <div class="alert alert-success alert-modern alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle"></i>
            <span><?= htmlspecialchars($success) ?></span>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-modern alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle"></i>
            <span><?= htmlspecialchars($error) ?></span>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Filters Card -->
    <div class="card card-modern mb-4">
        <div class="card-header">
            <h5 class="card-title">
                <i class="fas fa-filter"></i>Filter Appointments
            </h5>
        </div>
        <div class="card-body">
            <form method="GET" action="">
                <div class="form-filter-row">
                    <div>
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">All Statuses</option>
                            <option value="REVIEW" <?= $filters['status'] === 'REVIEW' ? 'selected' : '' ?>>Pending Review</option>
                            <option value="CONFIRMED" <?= $filters['status'] === 'CONFIRMED' ? 'selected' : '' ?>>Confirmed</option>
                            <option value="COMPLETED" <?= $filters['status'] === 'COMPLETED' ? 'selected' : '' ?>>Completed</option>
                            <option value="CANCELLED" <?= $filters['status'] === 'CANCELLED' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                    </div>

                    <div>
                        <label class="form-label">Doctor</label>
                        <select name="doctor_id" class="form-select">
                            <option value="">All Doctors</option>
                            <?php foreach ($uniqueDoctors as $doctorId => $doctor): ?>
                                <option value="<?= $doctorId ?>" <?= $filters['doctor_id'] == $doctorId ? 'selected' : '' ?>>
                                    Dr. <?= htmlspecialchars($doctor['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="form-label">From Date</label>
                        <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars($filters['date_from']) ?>">
                    </div>

                    <div>
                        <label class="form-label">To Date</label>
                        <input type="date" name="date_to" class="form-control" value="<?= htmlspecialchars($filters['date_to']) ?>">
                    </div>
                </div>

                <div class="btn-filter-group">
                    <button type="submit" class="btn btn-primary btn-hover-lift">
                        <i class="fas fa-search me-1"></i> Apply Filters
                    </button>
                    <a href="?" class="btn btn-outline-secondary btn-hover-lift">
                        <i class="fas fa-times me-1"></i> Clear
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Appointments Table -->
    <div class="card card-modern">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
              <h5 class="card-title bg-primary p-2 text-white rounded">
                    Appointment History
                    <span class="badge bg-light text-dark ms-2"><?= $totalItems ?></span>
                </h5>
                <div class="dropdown">
                    <button class="btn btn-outline-primary btn-sm dropdown-toggle btn-hover-lift" type="button" data-bs-toggle="dropdown">
                        <i class="fas fa-download me-1"></i> Export
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="javascript:void(0);" onclick="exportToCSV()">
                                <i class="fas fa-file-csv me-2"></i> Export CSV
                            </a></li>
                        <li><a class="dropdown-item" href="javascript:void(0);" onclick="printTable()">
                                <i class="fas fa-print me-2"></i> Print
                            </a></li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <?php if (!empty($appointments)): ?>
                <div class="table-responsive">
                    <table class="table-appointments" id="appointmentsTable">
                        <thead>
                            <tr>
                                <th>Appt-ID </th>
                                <th>Date & Time</th>
                                <th>Doctor</th>
                                <th>Appt-Status</th>
                                <th>Payment</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $appointment): ?>
                                <tr>
                                    <td><strong>#<?= htmlspecialchars($appointment['appointment_id']) ?></strong></td>
                                    <td>
                                        <strong><?= date('M j, Y', strtotime($appointment['appointment_date'])) ?></strong>
                                        <br>
                                        <small style="color: #6c757d;"><i class="fas fa-clock me-1"></i><?= date('g:i A', strtotime($appointment['time_slot'])) ?></small>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="user-avatar">
                                                <i class="fas fa-user-md"></i>
                                            </div>
                                            <a style="text-decoration: none;" href="javascript:void(0);"
                                                onclick="viewDoctorProfile(<?= $appointment['doctor_id'] ?>)">
                                               <strong>Dr. <?= htmlspecialchars($appointment['doctor_info']['name']) ?></strong>
                                            </a>
                                        </div>
                                    </td>
                                    <td>
                                        <?php
                                        $statusClass = 'badge-status-' . strtolower($appointment['status']);
                                        ?>
                                        <span class="badge-custom <?= $statusClass ?>">
                                            <?= ucfirst(strtolower($appointment['status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php
                                        $paymentClass = 'badge-payment-' . strtolower($appointment['payment_status']);
                                        ?>
                                        <span class="badge-custom <?= $paymentClass ?>">
                                            <?= ucfirst(strtolower($appointment['payment_status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <button type="button" class="btn-sm-icon"
                                                onclick="viewAppointment(<?= $appointment['appointment_id'] ?>)"
                                                title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>

                                            <?php if ($appointment['can_cancel'] && $appointment['status'] !== 'CANCELLED' && $appointment['status'] !== 'COMPLETED'): ?>
                                                <button type="button" class="btn-sm-icon"
                                                    onclick="cancelAppointment(<?= $appointment['appointment_id'] ?>)"
                                                    title="Cancel Appointment" style="color: #dc3545;">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <div class="pagination-modern">
                        <!-- Previous Button -->
                        <?php if ($page > 1): ?>
                            <a href="?page=1<?= !empty(array_filter($filters)) ? '&' . http_build_query($filters) : '' ?>" class="pagination-item" title="First Page">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        <?php else: ?>
                            <span class="pagination-item disabled">
                                <i class="fas fa-chevron-left"></i>
                            </span>
                        <?php endif; ?>

                        <!-- Page Numbers -->
                        <?php
                        $start = max(1, $page - 2);
                        $end = min($totalPages, $page + 2);

                        for ($i = $start; $i <= $end; $i++):
                            if ($i == $page):
                        ?>
                                <span class="pagination-item active"><?= $i ?></span>
                            <?php else: ?>
                                <a href="?page=<?= $i ?><?= !empty(array_filter($filters)) ? '&' . http_build_query($filters) : '' ?>" class="pagination-item">
                                    <?= $i ?>
                                </a>
                        <?php
                            endif;
                        endfor;
                        ?>

                        <!-- Next Button -->
                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?= $totalPages ?><?= !empty(array_filter($filters)) ? '&' . http_build_query($filters) : '' ?>" class="pagination-item" title="Last Page">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php else: ?>
                            <span class="pagination-item disabled">
                                <i class="fas fa-chevron-right"></i>
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="pagination-info">
                        Showing <?= ($offset + 1) ?> to <?= min($offset + $itemsPerPage, $totalItems) ?> of <?= $totalItems ?> appointments (Page <?= $page ?> of <?= $totalPages ?>)
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <div class="empty-state-modern">
                    <i class="fas fa-calendar-times"></i>
                    <h4>No Appointments Found</h4>
                    <p>
                        <?php if (array_filter($filters)): ?>
                            No appointments match your current filters. Try adjusting your search criteria.
                        <?php else: ?>
                            You haven't booked any appointments yet. Ready to get started?
                        <?php endif; ?>
                    </p>
                    <a href="<?= BASE_URL ?>/views/appointments/book.php" class="btn btn-primary btn-hover-lift">
                        <i class="fas fa-plus me-2"></i>Book Your First Appointment
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- View Appointment Details Modal -->
<div class="modal fade" id="viewModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="border-radius: 1rem; border: none; box-shadow: 0 20px 60px rgba(0,0,0,0.15);">
            <div class="modal-header" style="border-bottom: 1px solid #e9ecef; border-radius: 1rem 1rem 0 0;">
                <h5 class="modal-title">
                    <i class="fas fa-calendar-check me-2"></i>Appointment Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="appointmentDetails">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2 text-muted">Loading appointment details...</p>
                </div>
            </div>
            <div class="modal-footer" style="border-top: 1px solid #e9ecef;">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Doctor Profile Modal -->
<div class="modal fade" id="doctorProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #007d87; color: white;">
                <h5 class="modal-title">Doctor Profile</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="doctorProfileContent"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>


<!-- Cancel Confirmation Modal -->
<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 1rem; border: none; box-shadow: 0 20px 60px rgba(0,0,0,0.15);">
            <div class="modal-header" style="border-bottom: 1px solid #e9ecef; border-radius: 1rem 1rem 0 0; background: rgba(220, 53, 69, 0.1);">
                <h5 class="modal-title" style="color: #dc3545;">
                    <i class="fas fa-exclamation-triangle me-2"></i>Cancel Appointment
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to cancel this appointment?</p>
                <div class="alert alert-warning" style="border-radius: 0.75rem;">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    This action cannot be undone.
                </div>
            </div>
            <div class="modal-footer" style="border-top: 1px solid #e9ecef;">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <input type="hidden" name="appointment_id" id="cancelAppointmentId">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Keep Appointment</button>
                    <button type="submit" name="cancel_appointment" class="btn btn-danger">
                        <i class="fas fa-times me-2"></i>Yes, Cancel Appointment
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    // View Appointment Details
    function viewAppointment(appointmentId) {
        const modal = new bootstrap.Modal(document.getElementById('viewModal'));
        modal.show();

        document.getElementById('appointmentDetails').innerHTML = `
            <div class="text-center py-4">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2 text-muted">Loading appointment details...</p>
            </div>
        `;

        fetch('<?= BASE_URL ?>/api/get_appointment_details.php?id=' + appointmentId)
            .then(response => {
                if (!response.ok) throw new Error('Network response was not ok');
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    document.getElementById('appointmentDetails').innerHTML = data.html;
                } else {
                    document.getElementById('appointmentDetails').innerHTML = `
                        <div class="alert alert-danger" style="border-radius: 0.75rem;">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            ${data.message || 'Failed to load appointment details'}
                        </div>
                    `;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                document.getElementById('appointmentDetails').innerHTML = `
                    <div class="alert alert-danger" style="border-radius: 0.75rem;">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        Failed to load appointment details. Please try again.
                    </div>
                `;
            });
    }

    // View Doctor Profile

function viewDoctorProfile(doctorId) {
    const modal = new bootstrap.Modal(document.getElementById('doctorProfileModal'));
    modal.show();

    document.getElementById('doctorProfileContent').innerHTML =
        '<div class="text-center py-5"><div class="spinner-border text-primary"></div></div>';

    fetch('<?= BASE_URL ?>/api/get_doctor_profile.php?id=' + doctorId)
        .then(r => r.json())
        .then(data => {
            if (data.success && data.data) {
                const d = data.data;
                document.getElementById('doctorProfileContent').innerHTML = `
                    <div class="p-4" style="background:#f9fbfc; border-radius:12px;">
                        <div class="text-center mb-3">
                            <div style="width:80px; height:80px; border-radius:50%; background:#e9f5f6; display:flex; align-items:center; justify-content:center; margin:0 auto;">
                                <i class="fas fa-user-md" style="font-size:2rem; color:#207d87;"></i>
                            </div>
                            <h5 class="mt-3 mb-1 fw-bold" style="color:#212529;">${d.first_name} ${d.last_name}</h5>
                            <p class="mb-0" style="color:#207d87; font-weight:500;">${d.specialization_name}</p>
                        </div>

                        <div class="mb-3">
                            ${d.email ? `<p class="mb-1"><i class="fas fa-envelope text-muted me-2"></i><span style="color:#555;">${d.email}</span></p>` : ''}
                            ${d.phone ? `<p class="mb-1"><i class="fas fa-phone text-muted me-2"></i><span style="color:#555;">${d.phone}</span></p>` : ''}
                        </div>

                        ${d.qualifications ? `
                            <div class="mb-3">
                                <h6 class="fw-semibold mb-1" style="color:#444;"><i class="fas fa-graduation-cap me-2 text-primary"></i>Qualifications</h6>
                                <p class="small mb-0" style="color:#666;">${d.qualifications}</p>
                            </div>` : ''}

                        ${d.experience ? `
                            <div class="mb-3">
                                <h6 class="fw-semibold mb-1" style="color:#444;"><i class="fas fa-briefcase me-2 text-success"></i>Experience</h6>
                                <p class="small mb-0" style="color:#666;">${d.experience} years</p>
                            </div>` : ''}

                        ${d.bio ? `
                            <div>
                                <h6 class="fw-semibold mb-1" style="color:#444;"><i class="fas fa-info-circle me-2 text-warning"></i>About</h6>
                                <p class="small mb-0" style="color:#666; line-height:1.5;">${d.bio}</p>
                            </div>` : ''}
                    </div>
                `;
            } else {
                document.getElementById('doctorProfileContent').innerHTML =
                    '<div class="text-center py-5 text-muted">Doctor profile not found.</div>';
            }
        })
        .catch(() => {
            document.getElementById('doctorProfileContent').innerHTML =
                '<div class="text-center py-5 text-danger">Error loading profile.</div>';
        });
}


    // Cancel Appointment
    function cancelAppointment(appointmentId) {
        document.getElementById('cancelAppointmentId').value = appointmentId;
        new bootstrap.Modal(document.getElementById('cancelModal')).show();
    }

    // Export to CSV
    function exportToCSV() {
        const table = document.getElementById('appointmentsTable');
        let csv = [];

        const headers = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());
        csv.push(headers.join(','));

        const rows = Array.from(table.querySelectorAll('tbody tr'));
        rows.forEach(row => {
            const cols = Array.from(row.querySelectorAll('td')).map(td => {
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
        a.download = 'appointments_' + new Date().toISOString().split('T')[0] + '.csv';
        a.click();
        window.URL.revokeObjectURL(url);
    }

    // Print Table
    function printTable() {
        window.print();
    }

    // Initialize tooltips
    document.addEventListener('DOMContentLoaded', function() {
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[title]'));
        const tooltipList = tooltipTriggerList.map(function(tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    });
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>