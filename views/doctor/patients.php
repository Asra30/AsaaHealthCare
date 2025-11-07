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

// Handle viewing specific patient
$selectedPatientId = $_GET['patient_id'] ?? null;
$patientHistory = null;

if ($selectedPatientId) {
    $historyResult = $doctorController->getPatientHistory($selectedPatientId, $_SESSION['user_id']);
    if ($historyResult['success']) {
        $patientHistory = $historyResult['data'];
    } else {
        $error = $historyResult['message'];
    }
}

// Get search filters
$filters = [
    'search' => $_GET['search'] ?? ''
];

// Get doctor's patients
$patientsResult = $doctorController->getPatients($_SESSION['user_id'], $filters);
$patients = $patientsResult['success'] ? $patientsResult['data'] : [];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="container-fluid mt-4 fade-in">
    <!-- Custom CSS for Teal Active State -->
    <style>
        /* Override Bootstrap's default blue active state for the patient list */
        .list-group-item.active {
            /* Vibrant Teal Background */
            background-color: rgb(2, 178, 178) !important;
            /* Matching Border */
            border-color: #008080 !important;
            /* Ensure primary text is white */
            color: white !important;
        }

        /* Ensure all nested text elements (like small and h6) are white in the active state */
        .list-group-item.active h6,
        .list-group-item.active small,
        .list-group-item.active .text-muted {
            color: white !important;
            opacity: 0.9;
            /* Slight opacity for subtle contrast on smaller text */
        }

        /* Ensure the right arrow icon also looks good in the active state */
        .list-group-item.active .fa-chevron-right {
            color: #E0FFFF !important;
            /* Very light cyan/white for emphasis */
        }

        /* Basic Avatar Styling for patient list */
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: #e9ecef;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            color: var(--asaa-primary);
            flex-shrink: 0;
        }

        /* Tabs container border */
        .nav-tabs {
            border-bottom: 2px solid #207d87;
        }

        /* Default tab link */
        .nav-tabs .nav-link {
            color: #207d87;
            border: none;
            border-bottom: 2px solid transparent;
            background-color: transparent;
            transition: all 0.3s ease;
        }

        /* Hover effect */
        .nav-tabs .nav-link:hover {
            color: #145c63;
            border-bottom: 2px solid #145c63;
            background-color: rgba(32, 125, 135, 0.1);
        }

        /* Active tab */
        .nav-tabs .nav-link.active {
            color: #fff;
            background-color: #207d87;
            border-radius: 4px 4px 0 0;
            border: none;
        }
    </style>

    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2 class="mb-1 text-primary">
                        <i class="fas fa-users me-2"></i>
                        My Patients
                    </h2>
                    <p class="text-muted mb-0">Manage your patient records and medical history</p>
                </div>
                <div>
                    <a href="<?= BASE_URL ?>/views/dashboard/doctor.php" class="btn btn-outline-secondary hover-lift">
                        <i class="fas fa-arrow-left me-2"></i>
                        Back to Dashboard
                    </a>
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
        <!-- Patients List -->
        <div class="col-lg-<?= $selectedPatientId ? '4' : '12' ?> mb-4">
            <!-- Search -->
            <div class="card mb-4 hover-lift">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-search me-2"></i>
                        Search Patients
                    </h5>
                </div>
                <div class="card-body">
                    <form method="GET" action="">
                        <?php if ($selectedPatientId): ?>
                            <input type="hidden" name="patient_id" value="<?= $selectedPatientId ?>">
                        <?php endif; ?>
                        <div class="input-group">
                            <input type="text" name="search" class="form-control"
                                value="<?= htmlspecialchars($filters['search']) ?>"
                                placeholder="Search by name or email...">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Patients List -->
            <div class="card hover-lift">
                <div class="card-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">
                            Patient List
                            <span class="badge bg-light text-dark ms-2"><?= count($patients) ?></span>
                        </h5>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php if (!empty($patients)): ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($patients as $patient): ?>
                                <a href="?patient_id=<?= $patient['user_id'] ?><?= $filters['search'] ? '&search=' . urlencode($filters['search']) : '' ?>"
                                    class="list-group-item list-group-item-action <?= $selectedPatientId == $patient['user_id'] ? 'active' : '' ?>">
                                    <div class="d-flex align-items-center">
                                        <div class="user-avatar me-3">
                                            <?php
                                            $imagePath = !empty($patient['profile_image'])
                                                ? dirname(__DIR__, 2) . '/' . $patient['profile_image']
                                                : null;

                                            $imageUrl = (!empty($patient['profile_image']) && file_exists($imagePath))
                                                ? BASE_URL . '/' . htmlspecialchars($patient['profile_image'])
                                                : BASE_URL . '/uploads/profile_images/user-profile.jpg';
                                            ?>
                                            <img src="<?= $imageUrl ?>" ...>
                                        </div>
                                        <div class="flex-grow-1">
                                            <h6 class="mb-1"><?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?></h6>
                                            <small class="text-muted d-block"><?= htmlspecialchars($patient['email']) ?></small>
                                            <small class="text-muted">
                                                <?= $patient['total_appointments'] ?> appointments •
                                                Last visit: <?= $patient['last_appointment_date'] ? date('M j, Y', strtotime($patient['last_appointment_date'])) : 'Never' ?>
                                            </small>
                                        </div>
                                        <?php if ($selectedPatientId == $patient['user_id']): ?>
                                            <i class="fas fa-chevron-right text-warning"></i>
                                        <?php endif; ?>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-users fa-3x text-muted mb-3"></i>
                            <h5 class="text-muted">No Patients Found</h5>
                            <p class="text-muted mb-0">
                                <?= $filters['search'] ? 'No patients match your search criteria.' : 'You haven\'t seen any patients yet.' ?>
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Patient Details -->
        <?php if ($selectedPatientId && $patientHistory): ?>
            <div class="col-lg-8">
                <div class="card hover-lift">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-user-circle me-2"></i>
                            Patient Details: <?= htmlspecialchars($patientHistory['patient_info']['first_name'] . ' ' . $patientHistory['patient_info']['last_name']) ?>
                        </h5>
                    </div>
                    <div class="card-body">
                        <!-- Patient Info -->
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <h6 class="text-primary mb-3">Basic Information</h6>
                                <table class="table table-sm table-borderless">
                                    <tr>
                                        <td class="text-muted" style="width: 40%;">Patient ID:</td>
                                        <td><strong>#<?= $patientHistory['patient_info']['user_id'] ?></strong></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Email:</td>
                                        <td><?= htmlspecialchars($patientHistory['patient_info']['email']) ?></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Mobile:</td>
                                        <td><?= htmlspecialchars($patientHistory['patient_info']['mobile_number']) ?></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Date of Birth:</td>
                                        <td><?= $patientHistory['patient_profile']['date_of_birth'] ?? 'Not specified' ?></td>
                                    </tr>
                                </table>
                            </div>

                            <div class="col-md-6">
                                <h6 class="text-primary mb-3">Medical Information</h6>
                                <table class="table table-sm table-borderless">
                                    <tr>
                                        <td class="text-muted" style="width: 40%;">Blood Group:</td>
                                        <td><strong><?= $patientHistory['patient_profile']['blood_group'] ?? 'Not specified' ?></strong></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Allergies:</td>
                                        <td><?= $patientHistory['patient_profile']['allergies'] ?? 'None known' ?></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Medical Notes:</td>
                                        <td><?= $patientHistory['patient_profile']['medical_notes'] ? htmlspecialchars(substr($patientHistory['patient_profile']['medical_notes'], 0, 100)) : 'None' ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <!-- Tabs for History -->
                        <ul class="nav nav-tabs" id="patientTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="appointments-tab" data-bs-toggle="tab"
                                    data-bs-target="#appointments" type="button" role="tab">
                                    <i class="fas fa-calendar-alt me-2"></i>
                                    Appointment History (<?= count($patientHistory['appointment_history']) ?>)
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="records-tab" data-bs-toggle="tab"
                                    data-bs-target="#records" type="button" role="tab">
                                    <i class="fas fa-file-medical me-2"></i>
                                    Medical Records (<?= count($patientHistory['medical_records']) ?>)
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content mt-3" id="patientTabContent">
                            <!-- Appointments Tab -->
                            <div class="tab-pane fade show active" id="appointments" role="tabpanel">
                                <?php if (!empty($patientHistory['appointment_history'])): ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Date & Time</th>
                                                    <th>Status</th>
                                                    <th>Payment</th>
                                                    <th>Notes</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($patientHistory['appointment_history'] as $apt): ?>
                                                    <tr>
                                                        <td>
                                                            <?= date('M j, Y', strtotime($apt['appointment_date'])) ?>
                                                            <br>
                                                            <small class="text-muted"><?= date('g:i A', strtotime($apt['time_slot'])) ?></small>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-<?= ['REVIEW' => 'warning', 'CONFIRMED' => 'info', 'COMPLETED' => 'success', 'CANCELLED' => 'danger'][$apt['status']] ?? 'secondary' ?>">
                                                                <?= ucfirst(strtolower($apt['status'])) ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-<?= ['PAID' => 'success', 'PENDING' => 'warning', 'FAILED' => 'danger'][$apt['payment_status']] ?? 'secondary' ?>">
                                                                <?= ucfirst(strtolower($apt['payment_status'])) ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <?= !empty($apt['notes']) ? htmlspecialchars(substr($apt['notes'], 0, 50)) . (strlen($apt['notes']) > 50 ? '...' : '') : '-' ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else: ?>
                                    <p class="text-muted text-center py-3">No appointment history found.</p>
                                <?php endif; ?>
                            </div>

                            <!-- Medical Records Tab -->
                            <div class="tab-pane fade" id="records" role="tabpanel">
                                <?php if (!empty($patientHistory['medical_records'])): ?>
                                    <div class="row g-3">
                                        <?php foreach ($patientHistory['medical_records'] as $record): ?>
                                            <div class="col-12">
                                                <div class="card border-0" style="box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                                                    <div class="card-body">
                                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                                            <h6 class="card-title text-primary mb-0"><?= htmlspecialchars($record['title'] ?? 'Medical Record') ?></h6>
                                                            <span class="badge bg-info"><?= date('M j, Y', strtotime($record['created_at'])) ?></span>
                                                        </div>
                                                        <p class="card-text"><?= htmlspecialchars($record['description'] ?? 'No description') ?></p>
                                                        <?php if ($record['doctor_name']): ?>
                                                            <small class="text-muted">By: Dr. <?= htmlspecialchars($record['doctor_name']) ?></small>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <p class="text-muted text-center py-3">No medical records found.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>