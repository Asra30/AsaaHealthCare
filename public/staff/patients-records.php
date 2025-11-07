<?php
/**
 * patients-records.php - Patient Medical Records Management
 * * Features:
 * - Add/edit consultation records
 * - Track diagnosis and prescriptions
 * - Record medical notes
 * - View record history
 * - Delete records
 * * Database: medical_records table
 * Access: Admin & Staff
 * Location: C:\xampp\htdocs\asaa_healthcare\public\staff\patients-records.php
 */

session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/permissionManager.php';

// ✅ Check authentication & authorization
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}

$role = strtolower($_SESSION['user_role'] ?? '');

$isAdmin = ($role === 'admin');
$isStaff = ($role === 'staff');
$canViewPatients = PermissionManager::hasPermission($_SESSION['user_id'], 'add_medical_records');

if (!$isAdmin && (!$isStaff || !$canViewPatients)) {
    $_SESSION['error'] = 'Access denied. You do not have permission to update patients.';
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}


$patient_id = (int)($_GET['id'] ?? 0);
if (!$patient_id) {
    header('Location: ' . BASE_URL . '/public/staff/patients.php');
    exit;
}

// === 1. Fetch Necessary Data: Patient and Doctors ===

// Get patient data
try {
    $stmt = $db->prepare("
        SELECT u.*, up.* FROM users u
        LEFT JOIN user_profiles up ON u.user_id = up.user_id
        INNER JOIN roles r ON u.role_id = r.role_id  
        WHERE u.user_id = ? AND r.role_slug = 'patient'
    ");
    $stmt->execute([$patient_id]);
    $patient = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$patient) {
        $_SESSION['error'] = 'Patient not found or invalid user role.';
        header('Location: ' . BASE_URL . '/public/staff/patients.php');
        exit;
    }
} catch (Exception $e) {
    error_log("Patient Data Fetch Error: " . $e->getMessage());
    $_SESSION['error'] = 'Database Error loading patient data.';
    header('Location: ' . BASE_URL . '/public/staff/patients.php');
    exit;
}

// Get list of doctors for dropdown
try {
    // Doctors are users who have an entry in the doctor_details table
    $stmt = $db->prepare("
        SELECT u.user_id, u.first_name, u.last_name, s.specialization_name
        FROM users u
        INNER JOIN doctor_details dd ON u.user_id = dd.user_id
        INNER JOIN specializations s ON dd.specialization_id = s.specialization_id
        ORDER BY u.last_name, u.first_name
    ");
    $stmt->execute();
    $doctors = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Doctor List Fetch Error: " . $e->getMessage());
    $_SESSION['error'] = 'Database Error loading doctor list.';
    $doctors = [];
}


// === 2. Handle Form Submission (Add/Edit Record) ===

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $current_diagnosis = trim($_POST['current_diagnosis'] ?? '');
    $prescription = trim($_POST['prescription'] ?? '');
    $next_visit_date = $_POST['next_visit_date'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    $doctor_id = (int)($_POST['doctor_id'] ?? 0); // NEW: Get doctor_id from form
    $appointment_id = $_POST['appointment_id'] ? (int)$_POST['appointment_id'] : null; // NEW: Get appointment_id

    $record_date_input = $_POST['record_date'] ?? date('Y-m-d'); 
    $record_type = 'consultation';

    $errors = [];

    if (empty($title)) $errors[] = 'Title is required';
    if (empty($description)) $errors[] = 'Description is required';
    if (empty($doctor_id)) $errors[] = 'Doctor is required';

    if (empty($errors)) {
        try {
            if ($action === 'add') {
                $stmt = $db->prepare("
                    INSERT INTO medical_records (
                        patient_id, doctor_id, appointment_id, title, description, 
                        record_type, current_diagnosis, prescription, next_visit_date, notes
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $patient_id,
                    $doctor_id, // NEW
                    $appointment_id, // NEW
                    $title,
                    $description,
                    $record_type,
                    $current_diagnosis ?: null,
                    $prescription ?: null,
                    $next_visit_date ?: null,
                    $notes ?: null
                ]);

                $_SESSION['success'] = 'Medical record added successfully!';
            } elseif ($action === 'edit') {
                $record_id = (int)($_POST['record_id'] ?? 0);
                if ($record_id) {
                    $stmt = $db->prepare("
                        UPDATE medical_records 
                        SET title = ?, description = ?, current_diagnosis = ?, 
                            prescription = ?, next_visit_date = ?, notes = ?, 
                            doctor_id = ?, appointment_id = ?
                        WHERE record_id = ? AND patient_id = ?
                    ");
                    $stmt->execute([
                        $title,
                        $description,
                        $current_diagnosis ?: null,
                        $prescription ?: null,
                        $next_visit_date ?: null,
                        $notes ?: null,
                        $doctor_id, // NEW
                        $appointment_id, // NEW
                        $record_id,
                        $patient_id
                    ]);

                    $_SESSION['success'] = 'Medical record updated successfully!';
                }
            }

            header('Location: ' . BASE_URL . '/public/staff/patients-records.php?id=' . $patient_id);
            exit;
        } catch (Exception $e) {
            error_log($e->getMessage());
            $_SESSION['error'] = 'Error saving medical record: ' . $e->getMessage();
        }
    } else {
        $_SESSION['error'] = htmlspecialchars(implode('<br>', $errors));
    }
}

// === 3. Handle Delete ===

if (isset($_GET['delete'])) {
    $record_id = (int)$_GET['delete'];
    try {
        $stmt = $db->prepare("DELETE FROM medical_records WHERE record_id = ? AND patient_id = ?");
        $stmt->execute([$record_id, $patient_id]);
        $_SESSION['success'] = 'Record deleted successfully!';
        header('Location: ' . BASE_URL . '/public/staff/patients-records.php?id=' . $patient_id);
        exit;
    } catch (Exception $e) {
        error_log($e->getMessage());
        $_SESSION['error'] = 'Error deleting record';
    }
}

// === 4. Get all records for patient ===
try {
    $stmt = $db->prepare("
        SELECT mr.*, u.first_name, u.last_name
        FROM medical_records mr
        LEFT JOIN users u ON mr.doctor_id = u.user_id
        WHERE mr.patient_id = ?
        ORDER BY mr.created_at DESC 
    ");
    $stmt->execute([$patient_id]);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Medical Records Fetch Error: " . $e->getMessage());
    $_SESSION['error'] = 'Error retrieving medical records: ' . $e->getMessage();
    $records = [];
}

$pageTitle = 'Patient Medical Records';
require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    .records-container {
        background-color: #f8f9fa;
        min-height: calc(100vh - 120px);
        padding: 2rem 0;
    }

    .patient-header {
        background: white;
        padding: 1.5rem;
        border-radius: 8px;
        margin-bottom: 2rem;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
        border-left: 4px solid #207d87;
    }

    .patient-header h3 {
        color: #207d87;
        margin: 0;
        font-weight: 600;
    }

    .add-record-form {
        background: white;
        padding: 2rem;
        border-radius: 8px;
        margin-bottom: 2rem;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
    }

    .form-section-title {
        color: #207d87;
        font-weight: 600;
        font-size: 1rem;
        margin: 1.5rem 0 1rem 0;
        padding-bottom: 0.5rem;
        border-bottom: 2px solid #e9ecef;
    }

    .form-group {
        margin-bottom: 1rem;
    }

    .form-group label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 600;
        color: #495057;
        font-size: 0.95rem;
    }

    .form-group input,
    .form-group textarea,
    .form-group select {
        width: 100%;
        padding: 0.75rem;
        border: 1px solid #dee2e6;
        border-radius: 6px;
        font-size: 0.95rem;
        font-family: inherit;
    }

    .form-group input:focus,
    .form-group textarea:focus,
    .form-group select:focus {
        border-color: #207d87;
        outline: none;
        box-shadow: 0 0 0 3px rgba(32, 125, 135, 0.1);
    }

    .form-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 1rem;
    }
    
    .form-row-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1rem;
    }

    .btn-save,
    .btn-cancel,
    .btn-back {
        padding: 0.75rem 2rem;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 600;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        transition: all 0.3s ease;
    }

    .btn-save {
        background: #207d87;
        color: white;
    }

    .btn-save:hover {
        background: #186670;
    }

    .btn-cancel {
        background: #6c757d;
        color: white;
    }

    .btn-cancel:hover {
        background: #5a6268;
    }

    .btn-back {
        background: transparent;
        color: #207d87;
        border: 2px solid #207d87;
    }

    .btn-back:hover {
        background: #207d87;
        color: white;
    }

    .records-list {
        background: white;
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
    }

    .record-item {
        padding: 1.5rem;
        border-bottom: 1px solid #f0f0f0;
    }

    .record-item:last-child {
        border-bottom: none;
    }

    .record-item:hover {
        background-color: #f8f9fa;
    }

    .record-title {
        font-weight: 600;
        color: #207d87;
        margin-bottom: 0.5rem;
        font-size: 1.1rem;
    }

    .record-meta {
        display: flex;
        gap: 1rem;
        margin-bottom: 1rem;
        flex-wrap: wrap;
    }

    .record-meta-item {
        font-size: 0.85rem;
        color: #6c757d;
    }

    .record-meta-label {
        font-weight: 600;
        color: #495057;
    }

    .record-description {
        color: #495057;
        margin-bottom: 0.75rem;
        line-height: 1.5;
    }

    .record-diagnosis {
        background: #e8f4f8;
        padding: 1rem;
        border-radius: 6px;
        margin: 0.75rem 0;
        border-left: 4px solid #207d87;
    }

    .record-diagnosis strong {
        color: #186670;
    }

    .record-prescription {
        background: #fff3cd;
        padding: 1rem;
        border-radius: 6px;
        margin: 0.75rem 0;
        border-left: 4px solid #ffc107;
    }

    .record-prescription strong {
        color: #856404;
    }

    .record-notes {
        background: #f0f0f0;
        padding: 1rem;
        border-radius: 6px;
        margin: 0.75rem 0;
        font-style: italic;
        color: #495057;
    }

    .record-actions {
        display: flex;
        gap: 0.5rem;
        margin-top: 1rem;
    }

    .btn-view-details,
    .btn-edit,
    .btn-delete {
        padding: 0.5rem 1rem;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-size: 0.85rem;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        transition: all 0.3s ease;
    }
    
    .btn-view-details {
        background: #17a2b8; /* info color */
        color: white;
    }
    
    .btn-view-details:hover {
        background: #138496;
    }

    .btn-edit {
        background: #ffc107;
        color: black;
    }

    .btn-edit:hover {
        background: #ffb800;
    }

    .btn-delete {
        background: #dc3545;
        color: white;
    }

    .btn-delete:hover {
        background: #c82333;
    }

    .alert {
        padding: 1rem;
        border-radius: 6px;
        margin-bottom: 1.5rem;
    }

    .alert-danger {
        background: #f8d7da;
        color: #721c24;
        border: 1px solid #f5c6cb;
    }

    .alert-success {
        background: #d4edda;
        color: #155724;
        border: 1px solid #c3e6cb;
    }

    .empty-state {
        text-align: center;
        padding: 3rem;
        color: #6c757d;
    }

    .empty-state i {
        font-size: 3rem;
        margin-bottom: 1rem;
        color: #207d87;
    }

    .required {
        color: #dc3545;
    }
    
    .modal-body strong {
        color: #207d87;
        display: block;
        margin-top: 1rem;
    }
    
    .modal-content {
        border-radius: 8px;
    }

    @media (max-width: 768px) {
        .form-row, .form-row-2 {
            grid-template-columns: 1fr;
        }

        .record-actions {
            flex-direction: column;
        }

        .btn-view-details,
        .btn-edit,
        .btn-delete {
            width: 100%;
            justify-content: center;
        }
    }
</style>

<div class="records-container">
    <div class="container-fluid px-4">
        <div class="mb-3">
            <a href="<?= BASE_URL ?>/public/staff/patients.php" class="btn-back">
                <i class="fas fa-arrow-left"></i> Back to Patient
            </a>
        </div>

        <div class="patient-header">
            <h3><i class="fas fa-file-medical"></i> Medical Records - <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?></h3>
        </div>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_SESSION['success']) ?>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?= $_SESSION['error'] ?>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <div class="add-record-form">
            <h4 style="color: #207d87; margin-top: 0;"><i class="fas fa-plus-circle"></i> Add New Medical Record</h4>

            <form method="POST" action="">
                <input type="hidden" name="action" value="add">

                <div class="form-section-title">Record & Doctor Information</div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Consultation Date <span class="required">*</span></label>
                        <input type="date" name="record_date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Attending Doctor <span class="required">*</span></label>
                        <select name="doctor_id" required>
                            <option value="">-- Select Doctor --</option>
                            <?php foreach ($doctors as $doctor): ?>
                                <option value="<?= $doctor['user_id'] ?>">
                                    Dr. <?= htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']) ?> (<?= htmlspecialchars($doctor['specialization_name']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Appointment ID (Optional)</label>
                        <input type="text" name="appointment_id" placeholder="Enter Appointment ID (optional)">
                    </div>
                    
                    <div class="form-group">
                        <label>Next Visit Date (Optional)</label>
                        <input type="date" name="next_visit_date">
                    </div>
                </div>

                <div class="form-section-title">Consultation Details</div>
                <div class="form-group">
                    <label>Title <span class="required">*</span></label>
                    <input type="text" name="title" placeholder="e.g., Fever, Cough, etc." required>
                </div>

                <div class="form-group">
                    <label>Description <span class="required">*</span></label>
                    <textarea name="description" rows="4" placeholder="Detailed description of the consultation..." required></textarea>
                </div>

                <div class="form-section-title">Diagnosis & Treatment</div>
                <div class="form-group">
                    <label>Current Diagnosis</label>
                    <textarea name="current_diagnosis" rows="3" placeholder="Diagnosis details..."></textarea>
                </div>

                <div class="form-group">
                    <label>Prescription</label>
                    <textarea name="prescription" rows="3" placeholder="Prescribed medications and instructions..."></textarea>
                </div>

                <div class="form-section-title">Additional Notes</div>
                <div class="form-group">
                    <label>Notes</label>
                    <textarea name="notes" rows="3" placeholder="Additional clinical notes..."></textarea>
                </div>

                <div style="display: flex; gap: 1rem; margin-top: 2rem;">
                    <button type="submit" class="btn-save">
                        <i class="fas fa-save"></i> Save Record
                    </button>
                    <button type="reset" class="btn-cancel">
                        <i class="fas fa-times"></i> Clear Form
                    </button>
                </div>
            </form>
        </div>

        <div class="records-list">
            <?php if (!empty($records)): ?>
                <div style="padding: 1rem; background: #e8f4f8; color: #186670; font-weight: 600;">
                    <i class="fas fa-list"></i> Total Records: <?= count($records) ?>
                </div>

                <?php foreach ($records as $record): 
                    $doctor_full_name = htmlspecialchars($record['first_name'] . ' ' . $record['last_name'] ?? 'N/A');
                    $next_visit_date = $record['next_visit_date'] ? date('Y-m-d', strtotime($record['next_visit_date'])) : '';
                ?>
                    <div class="record-item">
                        <div class="record-title"><?= htmlspecialchars($record['title']) ?></div>

                        <div class="record-meta">
                            <span class="record-meta-item">
                                <span class="record-meta-label">Date:</span>
                                <?= date('M d, Y', strtotime($record['created_at'])) ?>
                            </span>
                            <span class="record-meta-item">
                                <span class="record-meta-label">Doctor ID:</span>
                                <?= htmlspecialchars($record['doctor_id']) ?>
                            </span>
                            <span class="record-meta-item">
                                <span class="record-meta-label">Appt ID:</span>
                                <?= htmlspecialchars($record['appointment_id'] ?? 'N/A') ?>
                            </span>
                            <?php if ($record['next_visit_date']): ?>
                                <span class="record-meta-item">
                                    <span class="record-meta-label">Next Visit:</span>
                                    <?= date('M d, Y', strtotime($record['next_visit_date'])) ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($record['first_name']): ?>
                                <span class="record-meta-item">
                                    <span class="record-meta-label">By:</span>
                                    Dr. <?= $doctor_full_name ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="record-description">
                            <?= nl2br(htmlspecialchars(substr($record['description'], 0, 150)) . (strlen($record['description']) > 150 ? '...' : '')) ?>
                        </div>

                        <div class="record-actions">
                                    <?php if ($isAdmin || (PermissionManager::hasPermission($user_id, 'view_medical_records'))): ?>
                            <button class="btn-view-details"
                                    data-bs-toggle="modal" 
                                    data-bs-target="#viewRecordModal"
                                    data-record-id="<?= htmlspecialchars($record['record_id']) ?>"
                                    data-title="<?= htmlspecialchars($record['title']) ?>"
                                    data-description="<?= htmlspecialchars($record['description']) ?>"
                                    data-diagnosis="<?= htmlspecialchars($record['current_diagnosis'] ?? '') ?>"
                                    data-prescription="<?= htmlspecialchars($record['prescription'] ?? '') ?>"
                                    data-notes="<?= htmlspecialchars($record['notes'] ?? '') ?>"
                                    data-created-at="<?= date('M d, Y H:i', strtotime($record['created_at'])) ?>"
                                    data-updated-at="<?= date('M d, Y H:i', strtotime($record['updated_at'])) ?>"
                                    data-next-visit-date="<?= $record['next_visit_date'] ? date('M d, Y', strtotime($record['next_visit_date'])) : 'N/A' ?>"
                                    data-doctor-name="Dr. <?= $doctor_full_name ?>"
                                    data-doctor-id="<?= htmlspecialchars($record['doctor_id']) ?>"
                                    data-appointment-id="<?= htmlspecialchars($record['appointment_id'] ?? 'N/A') ?>">
                                <i class="fas fa-eye"></i> View Details
                            </button>
                            <?php endif; ?>
                            
                            <?php if ($isAdmin || (PermissionManager::hasPermission($user_id, 'update_medical_records'))): ?>
                            
                            <button class="btn-edit" 
                                    data-bs-toggle="modal"
                                    data-bs-target="#editRecordModal"
                                    data-record-id="<?= htmlspecialchars($record['record_id']) ?>"
                                    data-title="<?= htmlspecialchars($record['title']) ?>"
                                    data-description="<?= htmlspecialchars($record['description']) ?>"
                                    data-diagnosis="<?= htmlspecialchars($record['current_diagnosis'] ?? '') ?>"
                                    data-prescription="<?= htmlspecialchars($record['prescription'] ?? '') ?>"
                                    data-notes="<?= htmlspecialchars($record['notes'] ?? '') ?>"
                                    data-next-visit-date="<?= $next_visit_date ?>"
                                    data-doctor-id="<?= htmlspecialchars($record['doctor_id']) ?>"
                                    data-appointment-id="<?= htmlspecialchars($record['appointment_id'] ?? '') ?>"
                                    onclick="prepareEditModal(this)">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                            <?php endif; ?>
                            
                            <?php if ($isAdmin || (PermissionManager::hasPermission($user_id, 'delete_medical_records'))): ?>
                            <a href="?id=<?= $patient_id ?>&delete=<?= $record['record_id'] ?>"
                                class="btn-delete"
                                onclick="return confirm('Are you sure you want to permanently delete this medical record?')">
                                <i class="fas fa-trash"></i> Delete
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-file-medical"></i>
                    <p>No medical records found. Add the first record above.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="viewRecordModal" tabindex="-1" aria-labelledby="viewRecordModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="viewRecordModalLabel" style="color: #207d87;"><i class="fas fa-notes-medical"></i> Record Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <h4 id="modal-view-title" class="mb-3"></h4>
                
                <div class="row mb-3">
                    <div class="col-md-6"><small><strong>Record ID:</strong> <span id="modal-view-record-id"></span></small></div>
                    <div class="col-md-6"><small><strong>Appointment ID:</strong> <span id="modal-view-appointment-id"></span></small></div>
                </div>

                <div class="row mb-4">
                    <div class="col-md-6"><small><strong>Doctor:</strong> <span id="modal-view-doctor-name"></span> (<span id="modal-view-doctor-id"></span>)</small></div>
                    <div class="col-md-6"><small><strong>Next Visit:</strong> <span id="modal-view-next-visit-date"></span></small></div>
                </div>

                <strong style="color: #495057;">Consultation Description:</strong>
                <p id="modal-view-description" class="p-3 bg-light rounded"></p>
                
                <strong style="color: #495057;">Current Diagnosis:</strong>
                <p id="modal-view-diagnosis" class="p-3 record-diagnosis"></p>

                <strong style="color: #495057;">Prescription:</strong>
                <p id="modal-view-prescription" class="p-3 record-prescription"></p>

                <strong style="color: #495057;">Additional Notes:</strong>
                <p id="modal-view-notes" class="p-3 bg-light rounded"></p>

                <hr>
                <small class="text-muted">
                    Created: <span id="modal-view-created-at"></span> | 
                    Last Updated: <span id="modal-view-updated-at"></span>
                </small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editRecordModal" tabindex="-1" aria-labelledby="editRecordModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="record_id" id="modal-edit-record-id">

                <div class="modal-header">
                    <h5 class="modal-title" id="editRecordModalLabel" style="color: #ffc107;"><i class="fas fa-edit"></i> Edit Medical Record: <span id="modal-edit-title-display"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    
                    <div class="form-section-title">Record & Doctor Information</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Attending Doctor <span class="required">*</span></label>
                            <select name="doctor_id" id="modal-edit-doctor-id" required>
                                <option value="">-- Select Doctor --</option>
                                <?php foreach ($doctors as $doctor): ?>
                                    <option value="<?= $doctor['user_id'] ?>">
                                        Dr. <?= htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']) ?> (<?= htmlspecialchars($doctor['specialization_name']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>Appointment ID (Optional)</label>
                            <input type="text" name="appointment_id" id="modal-edit-appointment-id" placeholder="Enter Appointment ID (optional)">
                        </div>
                        
                        <div class="form-group">
                            <label>Next Visit Date (Optional)</label>
                            <input type="date" name="next_visit_date" id="modal-edit-next-visit-date">
                        </div>
                    </div>

                    <div class="form-section-title">Consultation Details</div>
                    <div class="form-group">
                        <label>Title <span class="required">*</span></label>
                        <input type="text" name="title" id="modal-edit-title" placeholder="e.g., Fever, Cough, etc." required>
                    </div>

                    <div class="form-group">
                        <label>Description <span class="required">*</span></label>
                        <textarea name="description" id="modal-edit-description" rows="4" placeholder="Detailed description of the consultation..." required></textarea>
                    </div>

                    <div class="form-section-title">Diagnosis & Treatment</div>
                    <div class="form-group">
                        <label>Current Diagnosis</label>
                        <textarea name="current_diagnosis" id="modal-edit-diagnosis" rows="3" placeholder="Diagnosis details..."></textarea>
                    </div>

                    <div class="form-group">
                        <label>Prescription</label>
                        <textarea name="prescription" id="modal-edit-prescription" rows="3" placeholder="Prescribed medications and instructions..."></textarea>
                    </div>

                    <div class="form-section-title">Additional Notes</div>
                    <div class="form-group">
                        <label>Notes</label>
                        <textarea name="notes" id="modal-edit-notes" rows="3" placeholder="Additional clinical notes..."></textarea>
                    </div>

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // === View Modal Script ===
        var viewRecordModal = document.getElementById('viewRecordModal');
        viewRecordModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget;
            
            // Extract info from data-bs-* attributes
            var recordId = button.getAttribute('data-record-id');
            var title = button.getAttribute('data-title');
            var description = button.getAttribute('data-description');
            var diagnosis = button.getAttribute('data-diagnosis');
            var prescription = button.getAttribute('data-prescription');
            var notes = button.getAttribute('data-notes');
            var createdAt = button.getAttribute('data-created-at');
            var updatedAt = button.getAttribute('data-updated-at');
            var nextVisitDate = button.getAttribute('data-next-visit-date');
            var doctorName = button.getAttribute('data-doctor-name');
            var doctorId = button.getAttribute('data-doctor-id');
            var appointmentId = button.getAttribute('data-appointment-id');

            // Update the modal's content
            viewRecordModal.querySelector('#modal-view-record-id').textContent = recordId;
            viewRecordModal.querySelector('#modal-view-appointment-id').textContent = appointmentId;
            viewRecordModal.querySelector('#modal-view-doctor-name').textContent = doctorName;
            viewRecordModal.querySelector('#modal-view-doctor-id').textContent = doctorId;
            viewRecordModal.querySelector('#modal-view-next-visit-date').textContent = nextVisitDate;

            viewRecordModal.querySelector('#modal-view-title').textContent = title;
            viewRecordModal.querySelector('#modal-view-description').innerHTML = description.replace(/\n/g, '<br>');
            
            // Helper function to handle text and set styling
            function updateContent(selector, text, isSpecial) {
                var el = viewRecordModal.querySelector(selector);
                el.innerHTML = text ? text.replace(/\n/g, '<br>') : 'N/A';
                if (isSpecial) {
                    el.classList.toggle('record-diagnosis', selector === '#modal-view-diagnosis' && text);
                    el.classList.toggle('record-prescription', selector === '#modal-view-prescription' && text);
                    el.classList.toggle('bg-light', !text);
                }
            }
            
            updateContent('#modal-view-diagnosis', diagnosis, true);
            updateContent('#modal-view-prescription', prescription, true);
            updateContent('#modal-view-notes', notes, false); // Notes don't need the special class

            viewRecordModal.querySelector('#modal-view-created-at').textContent = createdAt;
            viewRecordModal.querySelector('#modal-view-updated-at').textContent = updatedAt;
        });
    });

    // === Edit Modal Script (NEW) ===
    function prepareEditModal(button) {
        // Extract data from button attributes
        var recordId = button.getAttribute('data-record-id');
        var title = button.getAttribute('data-title');
        var description = button.getAttribute('data-description');
        var diagnosis = button.getAttribute('data-diagnosis');
        var prescription = button.getAttribute('data-prescription');
        var notes = button.getAttribute('data-notes');
        var nextVisitDate = button.getAttribute('data-next-visit-date');
        var doctorId = button.getAttribute('data-doctor-id');
        var appointmentId = button.getAttribute('data-appointment-id');

        // Populate the modal fields
        document.getElementById('modal-edit-record-id').value = recordId;
        document.getElementById('modal-edit-title-display').textContent = title;
        document.getElementById('modal-edit-title').value = title;
        document.getElementById('modal-edit-description').value = description;
        document.getElementById('modal-edit-diagnosis').value = diagnosis;
        document.getElementById('modal-edit-prescription').value = prescription;
        document.getElementById('modal-edit-notes').value = notes;
        document.getElementById('modal-edit-next-visit-date').value = nextVisitDate;
        document.getElementById('modal-edit-appointment-id').value = appointmentId;
        
        // Select the correct doctor in the dropdown
        document.getElementById('modal-edit-doctor-id').value = doctorId;
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>