<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/PatientController.php';

// Check authentication and role using existing pattern
requireLogin();

if ($_SESSION['user_role'] !== 'patient') {
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

$patientController = new PatientController();

// Get medical records
$recordsResult = $patientController->getMedicalRecords($_SESSION['user_id']);
if (!$recordsResult['success']) {
    $error = $recordsResult['message'];
    $medicalRecords = [];
    $completedAppointments = [];
} else {
    $medicalRecords = $recordsResult['data']['medical_records'];
    $completedAppointments = $recordsResult['data']['completed_appointments'];
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="container-fluid mt-4">
    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2 class="mb-1">
                        <i class="fas fa-file-medical text-primary me-2"></i>
                        Medical Records
                    </h2>
                    <p class="text-muted mb-0">Your complete medical history and health records</p>
                </div>
                <div>
                    <button class="btn btn-outline-primary" onclick="printRecords()">
                        <i class="fas fa-print me-2"></i>
                        Print Records
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row">
        <!-- Medical Summary Card -->
        <div class="col-lg-4 mb-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-primary text-white border-0">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-chart-line me-2"></i>
                        Medical Summary
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-6 mb-3">
                            <div class="border-end">
                                <h3 class="text-primary mb-1"><?= count($completedAppointments) ?></h3>
                                <small class="text-muted">Consultations</small>
                            </div>
                        </div>
                        <div class="col-6 mb-3">
                            <h3 class="text-success mb-1"><?= count($medicalRecords) ?></h3>
                            <small class="text-muted">Medical Records</small>
                        </div>
                    </div>

                    <hr>

                    <div class="medical-info">
                        <?php
                        // Get patient profile for medical info
                        $profileResult = $patientController->getProfile($_SESSION['user_id']);
                        $profileData = $profileResult['success'] ? $profileResult['data']['profile'] : [];
                        ?>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Blood Group</label>
                            <div class="bg-light rounded p-2">
                                <?= !empty($profileData['blood_group']) ? htmlspecialchars($profileData['blood_group']) : 'Not specified' ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Known Allergies</label>
                            <div class="bg-light rounded p-2">
                                <?= !empty($profileData['allergies']) ? htmlspecialchars($profileData['allergies']) : 'No known allergies' ?>
                            </div>
                        </div>

                        <?php if (!empty($profileData['medical_notes'])): ?>
                            <div class="mb-3">
                                <label class="form-label fw-bold">Medical Notes</label>
                                <div class="bg-light rounded p-2">
                                    <?= htmlspecialchars($profileData['medical_notes']) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="text-center mt-3">
                        <a href="<?= BASE_URL ?>/views/patient/profile.php" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-edit me-2"></i>
                            Update Medical Info
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Medical Records & Consultation History -->
        <div class="col-lg-8">
            <!-- Navigation Tabs -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white border-0">
                    <ul class="nav nav-tabs card-header-tabs" id="recordsTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="consultations-tab" data-bs-toggle="tab"
                                data-bs-target="#consultations" type="button" role="tab">
                                <i class="fas fa-stethoscope me-2"></i>
                                Consultation History (<?= count($completedAppointments) ?>)
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="records-tab" data-bs-toggle="tab"
                                data-bs-target="#records" type="button" role="tab">
                                <i class="fas fa-file-medical-alt me-2"></i>
                                Medical Records (<?= count($medicalRecords) ?>)
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="tab-content" id="recordsTabContent">
                    <!-- Consultation History Tab -->
                    <div class="tab-pane fade show active" id="consultations" role="tabpanel">
                        <div class="card-body">
                            <?php if (!empty($completedAppointments)): ?>
                                <div class="timeline">
                                    <?php foreach ($completedAppointments as $index => $appointment): ?>
                                        <div class="timeline-item <?= $index === count($completedAppointments) - 1 ? 'timeline-last' : '' ?>">
                                            <div class="timeline-marker">
                                                <div class="bg-success rounded-circle d-flex align-items-center justify-content-center">
                                                    <i class="fas fa-check text-white"></i>
                                                </div>
                                            </div>
                                            <div class="timeline-content">
                                                <div class="card border-start border-4 border-success">
                                                    <div class="card-body">
                                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                                            <h6 class="card-title mb-0">
                                                                Consultation with Dr. <?= htmlspecialchars($appointment['doctor_info']['first_name'] . ' ' . $appointment['doctor_info']['last_name']) ?>
                                                            </h6>
                                                            <span class="badge bg-success rounded-pill">Completed</span>
                                                        </div>

                                                        <div class="row mb-3">
                                                            <div class="col-md-6">
                                                                <small class="text-muted d-block">Date & Time</small>
                                                                <strong>
                                                                    <?= date('M j, Y', strtotime($appointment['appointment_date'])) ?>
                                                                    at <?= date('g:i A', strtotime($appointment['time_slot'])) ?>
                                                                </strong>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <small class="text-muted d-block">Department</small>
                                                                <strong><?= htmlspecialchars($appointment['doctor_info']['specialization_name'] ?? 'General Medicine') ?></strong>
                                                            </div>
                                                        </div>

                                                        <?php if (!empty($appointment['notes'])): ?>
                                                            <div class="mb-3">
                                                                <small class="text-muted d-block">Consultation Notes</small>
                                                                <p class="mb-0"><?= htmlspecialchars($appointment['notes']) ?></p>
                                                            </div>
                                                        <?php endif; ?>

                                                        <div class="d-flex justify-content-between align-items-center">
                                                            <small class="text-muted">
                                                                <i class="fas fa-clock me-1"></i>
                                                                Completed on <?= date('M j, Y', strtotime($appointment['updated_at'])) ?>
                                                            </small>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-stethoscope fa-4x text-muted mb-4"></i>
                                    <h4 class="text-muted mb-3">No Consultation History</h4>
                                    <p class="text-muted mb-4">You haven't completed any consultations yet.</p>
                                    <a href="<?= BASE_URL ?>/views/appointments/book.php" class="btn btn-primary">
                                        <i class="fas fa-calendar-plus me-2"></i>
                                        Book Your First Consultation
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Medical Records Tab -->
                    <div class="tab-pane fade" id="records" role="tabpanel">
                        <div class="card-body">
                            <?php if (!empty($medicalRecords)): ?>
                                <div class="row g-3">
                                    <?php foreach ($medicalRecords as $record): ?>
                                        <div class="col-12">
                                            <div class="card border-0 shadow-sm">
                                                <div class="card-body">
                                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                                        <h6 class="card-title mb-0"><?= htmlspecialchars($record['title'] ?? 'Medical Record') ?></h6>
                                                        <span class="badge bg-info rounded-pill">
                                                            <?= date('M j, Y', strtotime($record['created_at'])) ?>
                                                        </span>
                                                    </div>

                                                    <?php if (!empty($record['description'])): ?>
                                                        <p class="card-text mb-3"><?= htmlspecialchars($record['description']) ?></p>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-file-medical-alt fa-4x text-muted mb-4"></i>
                                    <h4 class="text-muted mb-3">No Medical Records</h4>
                                    <p class="text-muted mb-4">
                                        Your medical records will appear here as they become available from your healthcare providers.
                                    </p>
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>
                                        Medical records are typically added by doctors after consultations or medical procedures.
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .timeline {
        position: relative;
        padding-left: 30px;
    }

    .timeline-item {
        position: relative;
        margin-bottom: 2rem;
    }

    .timeline-marker {
        position: absolute;
        left: -37px;
        top: 0;
        width: 30px;
        height: 30px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .timeline-item::before {
        content: '';
        position: absolute;
        left: -23px;
        top: 30px;
        width: 2px;
        height: calc(100% + 20px);
        background-color: #dee2e6;
    }

    .timeline-last::before {
        display: none;
    }

    .nav-tabs .nav-link {
        border: none;
        color: #6c757d;
        background: none;
    }

    .nav-tabs .nav-link.active {
        color: #007d87;
        background: none;
        border-bottom: 2px solid #007d87;
    }

    @media print {

        .btn,
        .nav-tabs {
            display: none !important;
        }

        .card {
            border: 1px solid #dee2e6 !important;
            box-shadow: none !important;
        }
    }
</style>

<script>
    function printRecords() {
        window.print();
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>