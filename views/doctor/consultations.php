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

// ============================================================
// HANDLE CONSULTATION NOTES UPDATE
// ============================================================
if ($_POST && isset($_POST['update_notes'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed. Please try again.';
    } else {
        $appointmentId = $_POST['appointment_id'];
        $notes = $_POST['consultation_notes'] ?? '';

        if (empty($notes)) {
            $error = 'Please add some notes before saving.';
        } else {
            // Update appointment notes only - no status change
            $result = $doctorController->updateAppointmentStatus($appointmentId, $_SESSION['user_id'], null, $notes);

            if ($result['success']) {
                $success = 'Notes saved successfully.';
            } else {
                $error = $result['message'] ?? 'Failed to save notes.';
            }
        }
    }
}

// ============================================================
// HANDLE MEDICAL RECORD CREATION
// ============================================================
if ($_POST && isset($_POST['create_record'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed. Please try again.';
    } else {
        $recordData = [
            'title' => $_POST['title'] ?? '',
            'description' => $_POST['description'] ?? '',
            'record_type' => $_POST['record_type'] ?? 'consultation'
        ];

        if (empty($recordData['title']) || empty($recordData['description'])) {
            $error = 'Please fill in all required fields.';
        } else {
            $result = $doctorController->createMedicalRecord($_POST['patient_id'], $_SESSION['user_id'], $recordData);

            if ($result['success']) {
                $success = 'Medical record created successfully.';
            } else {
                $error = $result['message'] ?? 'Failed to create medical record.';
            }
        }
    }
}

// ============================================================
// GET TODAY'S AND UPCOMING CONSULTATIONS
// ============================================================
$filters = ['date_from' => date('Y-m-d')];
$appointmentsResult = $doctorController->getAppointments($_SESSION['user_id'], $filters);
$allAppointments = $appointmentsResult['success'] ? $appointmentsResult['data'] : [];

// Filter for ACCEPTED, DOC-CONFIRMED, or CONSULTING consultations
$consultations = array_filter($allAppointments, function($apt) {
    return in_array($apt['status'], ['ACCEPTED', 'DOC-CONFIRMED', 'CONSULTING']);
});

// Sort by date/time
usort($consultations, function($a, $b) {
    $aTime = strtotime($a['appointment_date'] . ' ' . $a['time_slot']);
    $bTime = strtotime($b['appointment_date'] . ' ' . $b['time_slot']);
    return $aTime - $bTime;
});

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* Consultation Page Custom Styles */
.consultation-card {
    transition: all 0.3s ease;
    border: 1px solid #e0e0e0;
}

.consultation-card:hover {
    box-shadow: 0 8px 24px rgba(32, 125, 135, 0.15);
    transform: translateY(-2px);
    border-color: #207d87;
}

.status-badge {
    font-weight: 600;
    letter-spacing: 0.5px;
    padding: 6px 12px;
}

.btn-action {
    transition: all 0.3s ease;
    border-radius: 6px;
    font-weight: 500;
}

.btn-action:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

.card-header-custom {
    background: linear-gradient(135deg, #207d87 0%, #1a5f68 100%);
    border-radius: 8px 8px 0 0;
    padding: 16px;
}

.patient-avatar {
    width: 50px;
    height: 50px;
    background: linear-gradient(135deg, #207d87 0%, #1a5f68 100%);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 20px;
}

.info-section {
    padding: 12px;
    background: #f8f9fa;
    border-radius: 6px;
    margin-bottom: 8px;
}

.info-section strong {
    color: #207d87;
    font-size: 13px;
}

.action-buttons {
    gap: 8px;
}

.action-buttons .btn {
    border-radius: 6px;
    font-size: 13px;
    padding: 6px 12px;
}
</style>

<div class="container-fluid mt-4">
    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2 class="mb-1" style="color: #207d87;">
                        <i class="fas fa-stethoscope me-2"></i>
                        Consultations
                    </h2>
                    <p class="text-muted small mb-0">View and manage your active consultations</p>
                </div>
                <div>
                    <button class="btn btn-primary btn-action" onclick="showRecordModal()" style="background-color: #207d87; border-color: #207d87;">
                        <i class="fas fa-plus-circle me-2"></i>
                        Medical Record
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Success/Error Messages -->
    <?php if (isset($success)): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-left: 4px solid #198754;">
        <i class="fas fa-check-circle me-2"></i>
        <?= htmlspecialchars($success) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert" style="border-left: 4px solid #dc3545;">
        <i class="fas fa-exclamation-circle me-2"></i>
        <?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row">
        <!-- Main Consultations Section -->
        <div class="col-lg-8 mb-4">
            <div class="card" style="border: none; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                <div class="card-header-custom">
                    <h5 class="card-title mb-0" style="color: white;">
                        <i class="fas fa-list me-2"></i>
                        Active Consultations
                        <span class="badge bg-light text-dark ms-2" style="font-weight: 600;"><?= count($consultations) ?></span>
                    </h5>
                </div>
                <div class="card-body p-0">
                    <?php if (!empty($consultations)): ?>
                        <?php foreach ($consultations as $index => $consultation): ?>
                            <div class="consultation-card p-4 border-bottom">
                                <!-- Header with Patient Info and Status -->
                                <div class="d-flex justify-content-between align-items-start mb-3">
                                    <div class="d-flex align-items-center flex-grow-1">
                                        <div class="patient-avatar me-3">
                                            <i class="fas fa-user"></i>
                                        </div>
                                        <div>
                                            <h6 class="mb-0" style="color: #343a40; font-weight: 600;">
                                                <?= htmlspecialchars($consultation['patient_name']) ?>
                                            </h6>
                                            <small class="text-muted" style="font-size: 12px;">
                                                <i class="fas fa-calendar me-1" style="color: #207d87;"></i>
                                                <?= date('M j, Y', strtotime($consultation['appointment_date'])) ?>
                                                <i class="fas fa-clock ms-2 me-1" style="color: #207d87;"></i>
                                                <?= date('g:i A', strtotime($consultation['time_slot'])) ?>
                                            </small>
                                        </div>
                                    </div>
                                    <span class="status-badge" style="border-radius:5px; background-color: <?php 
                                        if($consultation['status'] === 'ACCEPTED') echo '#198754';
                                        elseif($consultation['status'] === 'DOC-CONFIRMED') echo '#0dcaf0';
                                        elseif($consultation['status'] === 'CONSULTING') echo '#ffc107';
                                        else echo '#6c757d';
                                    ?>; color: <?php echo ($consultation['status'] === 'CONSULTING') ? '#343a40' : 'white'; ?>;">
                                        <?= ucfirst(str_replace('-', ' ', strtolower($consultation['status']))) ?>
                                    </span>
                                </div>

                                <!-- Contact Information -->
                                <div class="info-section">
                                    <strong style="display: block; margin-bottom: 6px;">CONTACT INFORMATION</strong>
                                    <small class="text-muted">
                                        <i class="fas fa-envelope me-1" style="color: #207d87;"></i>
                                        <?= htmlspecialchars($consultation['patient_email']) ?>
                                        <br>
                                        <i class="fas fa-phone me-1" style="color: #207d87;"></i>
                                        <?= htmlspecialchars($consultation['patient_mobile']) ?>
                                    </small>
                                </div>

                                <!-- Current Notes Display -->
                                <div class="info-section">
                                    <strong style="display: block; margin-bottom: 6px;">CURRENT NOTES</strong>
                                    <small class="text-muted">
                                        <?php if (!empty($consultation['notes'])): ?>
                                            <?= htmlspecialchars(substr($consultation['notes'], 0, 150)) ?>
                                            <?php if (strlen($consultation['notes']) > 150): ?>
                                                <span class="text-muted">...</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <em>No notes yet</em>
                                        <?php endif; ?>
                                    </small>
                                </div>

                                <!-- Action Buttons -->
                                <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                                    <small class="text-muted">Patient ID: <strong>#<?= $consultation['patient_id'] ?></strong></small>
                                    <div class="action-buttons d-flex">
                                        <a href="<?= BASE_URL ?>/views/doctor/patients.php?patient_id=<?= $consultation['patient_id'] ?>" 
                                           class="btn btn-outline-primary btn-action" title="View Patient Profile">
                                            <i class="fas fa-user me-1"></i>Patient
                                        </a>
                                        <button type="button" class="btn btn-outline-info btn-action" 
                                                onclick="showNotesModal(<?= $consultation['appointment_id'] ?>, '<?= htmlspecialchars($consultation['patient_name']) ?>', `<?= htmlspecialchars($consultation['notes'] ?? '') ?>`)"
                                                title="Add or edit consultation notes">
                                            <i class="fas fa-notes-medical me-1"></i>Notes
                                        </button>
                                        <button type="button" class="btn btn-outline-success btn-action"
                                                onclick="showRecordModal(<?= $consultation['patient_id'] ?>, '<?= htmlspecialchars($consultation['patient_name']) ?>')"
                                                title="Create medical record">
                                            <i class="fas fa-file-medical me-1"></i>Record
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-stethoscope fa-4x text-muted mb-3" style="opacity: 0.3;"></i>
                            <h5 class="text-muted mb-2">No Active Consultations</h5>
                            <p class="text-muted small">You don't have any consultations scheduled for today.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Sidebar: Quick Navigation & Summary -->
        <div class="col-lg-4 mb-4">
            <!-- Quick Navigation -->
            <div class="card mb-4" style="border: none; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                <div class="card-header-custom">
                    <h5 class="card-title mb-0" style="color: white;">
                        <i class="fas fa-bolt me-2"></i>
                        Quick Navigation
                    </h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="<?= BASE_URL ?>/views/doctor/appointments.php" class="btn btn-outline-primary btn-action">
                            <i class="fas fa-calendar-check me-2"></i>
                            All Appointments
                        </a>
                        <a href="<?= BASE_URL ?>/views/doctor/patients.php" class="btn btn-outline-primary btn-action">
                            <i class="fas fa-users me-2"></i>
                            Browse Patients
                        </a>
                        <a href="<?= BASE_URL ?>/views/doctor/medical-records.php" class="btn btn-outline-primary btn-action">
                            <i class="fas fa-file-medical me-2"></i>
                            Medical Records
                        </a>
                    </div>
                </div>
            </div>

            <!-- Today's Summary -->
            <div class="card" style="border: none; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                <div class="card-header-custom">
                    <h5 class="card-title mb-0" style="color: white;">
                        <i class="fas fa-chart-bar me-2"></i>
                        Today's Summary
                    </h5>
                </div>
                <div class="card-body">
                    <?php
                    $todayStats = [
                        'total' => 0,
                        'accepted' => 0,
                        'confirmed' => 0,
                        'consulting' => 0
                    ];

                    foreach ($consultations as $apt) {
                        if ($apt['appointment_date'] === date('Y-m-d')) {
                            $todayStats['total']++;
                            if ($apt['status'] === 'ACCEPTED') {
                                $todayStats['accepted']++;
                            } elseif ($apt['status'] === 'DOC-CONFIRMED') {
                                $todayStats['confirmed']++;
                            } elseif ($apt['status'] === 'CONSULTING') {
                                $todayStats['consulting']++;
                            }
                        }
                    }
                    ?>

                    <!-- Stats Grid -->
                    <div class="row g-2 mb-4">
                        <div class="col-6">
                            <div class="p-3 rounded" style="background: #f0f3ff; text-align: center;">
                                <div style="font-size: 20px; font-weight: 700; color: #207d87;">
                                    <?= $todayStats['total'] ?>
                                </div>
                                <small style="color: #6c757d; font-weight: 500;">Total</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded" style="background: #f0fff4; text-align: center;">
                                <div style="font-size: 20px; font-weight: 700; color: #198754;">
                                    <?= $todayStats['accepted'] ?>
                                </div>
                                <small style="color: #6c757d; font-weight: 500;">Ready</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded" style="background: #fff0f5; text-align: center;">
                                <div style="font-size: 20px; font-weight: 700; color: #0dcaf0;">
                                    <?= $todayStats['confirmed'] ?>
                                </div>
                                <small style="color: #6c757d; font-weight: 500;">Confirmed</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded" style="background: #fffbf0; text-align: center;">
                                <div style="font-size: 20px; font-weight: 700; color: #ffc107;">
                                    <?= $todayStats['consulting'] ?>
                                </div>
                                <small style="color: #6c757d; font-weight: 500;">Consulting</small>
                            </div>
                        </div>
                    </div>

                    <!-- Status Legend -->
                    <div style="border-top: 1px solid #e0e0e0; padding-top: 12px;">
                        <small style="color: #6c757d; font-weight: 600; display: block; margin-bottom: 8px;">STATUS GUIDE</small>
                        <div style="font-size: 12px;">
                            <div class="mb-2">
                                <span class="badge" style="background-color: #198754; font-size: 11px;">ACCEPTED</span>
                                <span class="text-muted" style="font-size: 11px;">Ready to consult</span>
                            </div>
                            <div class="mb-2">
                                <span class="badge" style="background-color: #0dcaf0; font-size: 11px;">DOC-CONFIRMED</span>
                                <span class="text-muted" style="font-size: 11px;">Pending staff review</span>
                            </div>
                            <div>
                                <span class="badge" style="background-color: #ffc107; color: #343a40; font-size: 11px;">CONSULTING</span>
                                <span class="text-muted" style="font-size: 11px;">In progress</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- CONSULTATION NOTES MODAL -->
<!-- ============================================================ -->
<div class="modal fade" id="notesModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #207d87 0%, #1a5f68 100%); color: white; border: none;">
                <h5 class="modal-title">
                    <i class="fas fa-notes-medical me-2"></i>
                    Consultation Notes
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <input type="hidden" name="appointment_id" id="notesAppointmentId">

                    <div class="mb-3">
                        <label class="form-label" style="color: #207d87; font-weight: 600;">Patient</label>
                        <input type="text" class="form-control" id="notesPatientName" readonly style="background-color: #f8f9fa; border-color: #e0e0e0;">
                    </div>

                    <div class="mb-3">
                        <label for="consultationNotes" class="form-label" style="color: #207d87; font-weight: 600;">Add Notes</label>
                        <textarea class="form-control" id="consultationNotes" name="consultation_notes" rows="6" 
                                  placeholder="Enter consultation observations, diagnosis, recommendations, etc."
                                  style="border-color: #e0e0e0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;"></textarea>
                        <small class="text-muted">These notes will be displayed in consultation records.</small>
                    </div>
                </div>
                <div class="modal-footer" style="border-top: 1px solid #e0e0e0;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_notes" class="btn btn-primary" style="background-color: #207d87; border-color: #207d87;">
                        <i class="fas fa-save me-2"></i>
                        Save Notes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- MEDICAL RECORD MODAL -->
<!-- ============================================================ -->
<div class="modal fade" id="recordModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #207d87 0%, #1a5f68 100%); color: white; border: none;">
                <h5 class="modal-title">
                    <i class="fas fa-file-medical me-2"></i>
                    Create Medical Record
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <input type="hidden" name="patient_id" id="recordPatientId">

                    <div class="mb-3">
                        <label class="form-label" style="color: #207d87; font-weight: 600;">Patient</label>
                        <input type="text" class="form-control" id="recordPatientName" readonly style="background-color: #f8f9fa; border-color: #e0e0e0;">
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-8">
                            <label for="recordTitle" class="form-label" style="color: #207d87; font-weight: 600;">Title</label>
                            <input type="text" class="form-control" id="recordTitle" name="title" required
                                   placeholder="e.g., Consultation Summary, Lab Results"
                                   style="border-color: #e0e0e0;">
                        </div>
                        <div class="col-md-4">
                            <label for="recordType" class="form-label" style="color: #207d87; font-weight: 600;">Type</label>
                            <select class="form-select" id="recordType" name="record_type" style="border-color: #e0e0e0;">
                                <option value="consultation">Consultation</option>
                                <option value="diagnosis">Diagnosis</option>
                                <option value="prescription">Prescription</option>
                                <option value="lab_result">Lab Result</option>
                                <option value="treatment">Treatment Plan</option>
                                <option value="follow_up">Follow-up</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="recordDescription" class="form-label" style="color: #207d87; font-weight: 600;">Medical Details</label>
                        <textarea class="form-control" id="recordDescription" name="description" rows="8" required
                                  placeholder="Enter detailed medical information, diagnosis, treatment plan, medications, follow-up instructions, etc."
                                  style="border-color: #e0e0e0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;"></textarea>
                    </div>
                </div>
                <div class="modal-footer" style="border-top: 1px solid #e0e0e0;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="create_record" class="btn btn-primary" style="background-color: #207d87; border-color: #207d87;">
                        <i class="fas fa-plus me-2"></i>
                        Create Record
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================================ -->
<script>
function showNotesModal(appointmentId, patientName, existingNotes = '') {
    document.getElementById('notesAppointmentId').value = appointmentId;
    document.getElementById('notesPatientName').value = patientName;
    document.getElementById('consultationNotes').value = existingNotes;
    
    const modal = new bootstrap.Modal(document.getElementById('notesModal'));
    modal.show();
}

function showRecordModal(patientId = '', patientName = '') {
    document.getElementById('recordPatientId').value = patientId;
    document.getElementById('recordPatientName').value = patientName;
    document.getElementById('recordTitle').value = '';
    document.getElementById('recordDescription').value = '';
    document.getElementById('recordType').value = 'consultation';
    
    const modal = new bootstrap.Modal(document.getElementById('recordModal'));
    modal.show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>