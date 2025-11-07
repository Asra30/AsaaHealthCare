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

// Handle medical record creation
if ($_POST && isset($_POST['create_record'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed. Please try again.';
    } else {
        $recordData = [
            'title' => $_POST['title'],
            'description' => $_POST['description'],
            'record_type' => $_POST['record_type']
        ];

        $result = $doctorController->createMedicalRecord($_POST['patient_id'], $_SESSION['user_id'], $recordData);

        if ($result['success']) {
            $success = $result['message'];
        } else {
            $error = $result['message'];
        }
    }
}

// Handle record search/filter
$filters = [
    'patient_search' => $_GET['patient_search'] ?? '',
    'record_type' => $_GET['record_type'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? ''
];

// Get medical records created by this doctor
try {
    global $db;

    $query = "SELECT mr.*, 
                     CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                     p.email as patient_email,
                     CONCAT(d.first_name, ' ', d.last_name) as doctor_name
              FROM medical_records mr
              JOIN users p ON mr.patient_id = p.user_id
              JOIN users d ON mr.doctor_id = d.user_id
              WHERE mr.doctor_id = ?";

    $params = [$_SESSION['user_id']];

    // Apply filters
    if (!empty($filters['patient_search'])) {
        $query .= " AND (p.first_name LIKE ? OR p.last_name LIKE ? OR p.email LIKE ?)";
        $searchTerm = "%" . $filters['patient_search'] . "%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }

    if (!empty($filters['record_type'])) {
        $query .= " AND mr.record_type = ?";
        $params[] = $filters['record_type'];
    }

    if (!empty($filters['date_from'])) {
        $query .= " AND DATE(mr.created_at) >= ?";
        $params[] = $filters['date_from'];
    }

    if (!empty($filters['date_to'])) {
        $query .= " AND DATE(mr.created_at) <= ?";
        $params[] = $filters['date_to'];
    }

    $query .= " ORDER BY mr.created_at DESC";

    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $medicalRecords = $stmt->fetchAll();

    // Get statistics
    $statsQuery = "SELECT 
                      COUNT(*) as total_records,
                      COUNT(CASE WHEN DATE(created_at) = CURDATE() THEN 1 END) as today_records,
                      COUNT(CASE WHEN YEARWEEK(created_at) = YEARWEEK(CURDATE()) THEN 1 END) as week_records,
                      COUNT(CASE WHEN YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE()) THEN 1 END) as month_records
                   FROM medical_records 
                   WHERE doctor_id = ?";

    $stmt = $db->prepare($statsQuery);
    $stmt->execute([$_SESSION['user_id']]);
    $stats = $stmt->fetch();

    // Get my patients for quick record creation
    $patientsQuery = "SELECT DISTINCT p.user_id, p.first_name, p.last_name, p.email
                      FROM users p
                      JOIN appointments a ON p.user_id = a.patient_id
                      WHERE a.doctor_id = ?
                      ORDER BY p.first_name, p.last_name";

    $stmt = $db->prepare($patientsQuery);
    $stmt->execute([$_SESSION['user_id']]);
    $myPatients = $stmt->fetchAll();

} catch (Exception $e) {
    $error = 'Failed to load medical records: ' . $e->getMessage();
    $medicalRecords = [];
    $stats = ['total_records' => 0, 'today_records' => 0, 'week_records' => 0, 'month_records' => 0];
    $myPatients = [];
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="container-fluid mt-4 fade-in">
    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2 class="mb-1 text-primary">
                        <i class="fas fa-file-medical me-2"></i>
                        Medical Records
                    </h2>
                    <p class="text-muted mb-0">Create and manage patient medical records</p>
                </div>
                <div>
                    <a href="<?= BASE_URL ?>/views/dashboard/doctor.php" class="btn btn-outline-secondary me-2 hover-lift">
                        <i class="fas fa-arrow-left me-2"></i>
                        Back to Dashboard
                    </a>
                    <button type="button" class="btn btn-primary hover-lift" 
                            data-bs-toggle="modal" data-bs-target="#createRecordModal">
                        <i class="fas fa-plus me-2"></i>
                        Create New Record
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

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card hover-lift h-100">
                <div class="card-body text-center">
                    <div class="text-primary mb-3">
                        <i class="fas fa-file-medical-alt fa-2x"></i>
                    </div>
                    <h3 class="text-primary mb-1"><?= $stats['total_records'] ?></h3>
                    <p class="text-muted mb-0">Total Records</p>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card hover-lift h-100">
                <div class="card-body text-center">
                    <div class="text-success mb-3">
                        <i class="fas fa-calendar-day fa-2x"></i>
                    </div>
                    <h3 class="text-success mb-1"><?= $stats['today_records'] ?></h3>
                    <p class="text-muted mb-0">Today</p>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card hover-lift h-100">
                <div class="card-body text-center">
                    <div class="text-warning mb-3">
                        <i class="fas fa-calendar-week fa-2x"></i>
                    </div>
                    <h3 class="text-warning mb-1"><?= $stats['week_records'] ?></h3>
                    <p class="text-muted mb-0">This Week</p>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card hover-lift h-100">
                <div class="card-body text-center">
                    <div class="text-info mb-3">
                        <i class="fas fa-calendar-alt fa-2x"></i>
                    </div>
                    <h3 class="text-info mb-1"><?= $stats['month_records'] ?></h3>
                    <p class="text-muted mb-0">This Month</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4 hover-lift">
        <div class="card-header">
            <h5 class="card-title mb-0">
                <i class="fas fa-filter me-2"></i>
                Filter Records
            </h5>
        </div>
        <div class="card-body">
            <form method="GET" action="" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Search Patient</label>
                    <input type="text" name="patient_search" class="form-control" 
                           value="<?= htmlspecialchars($filters['patient_search']) ?>"
                           placeholder="Patient name or email">
                </div>

                <div class="col-md-2">
                    <label class="form-label">Record Type</label>
                    <select name="record_type" class="form-select">
                        <option value="">All Types</option>
                        <option value="consultation" <?= $filters['record_type'] === 'consultation' ? 'selected' : '' ?>>Consultation</option>
                        <option value="diagnosis" <?= $filters['record_type'] === 'diagnosis' ? 'selected' : '' ?>>Diagnosis</option>
                        <option value="prescription" <?= $filters['record_type'] === 'prescription' ? 'selected' : '' ?>>Prescription</option>
                        <option value="lab_result" <?= $filters['record_type'] === 'lab_result' ? 'selected' : '' ?>>Lab Result</option>
                        <option value="treatment" <?= $filters['record_type'] === 'treatment' ? 'selected' : '' ?>>Treatment Plan</option>
                        <option value="follow_up" <?= $filters['record_type'] === 'follow_up' ? 'selected' : '' ?>>Follow-up</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">From Date</label>
                    <input type="date" name="date_from" class="form-control" 
                           value="<?= htmlspecialchars($filters['date_from']) ?>">
                </div>

                <div class="col-md-2">
                    <label class="form-label">To Date</label>
                    <input type="date" name="date_to" class="form-control" 
                           value="<?= htmlspecialchars($filters['date_to']) ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label">&nbsp;</label>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search me-2"></i>Apply Filters
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Medical Records List -->
    <div class="card hover-lift">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">
                    Medical Records
                    <span class="badge bg-light text-dark ms-2"><?= count($medicalRecords) ?></span>
                </h5>
                <div class="dropdown">
                    <button class="btn btn-outline-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                        <i class="fas fa-download me-1"></i> Export
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="#" onclick="exportToCSV()">
                            <i class="fas fa-file-csv me-2"></i> Export CSV
                        </a></li>
                        <li><a class="dropdown-item" href="#" onclick="printRecords()">
                            <i class="fas fa-print me-2"></i> Print Records
                        </a></li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="card-body">
            <?php if (!empty($medicalRecords)): ?>
                <div class="row g-4">
                    <?php foreach ($medicalRecords as $record): ?>
                        <div class="col-12">
                            <div class="card border-0" style="box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);">
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-8">
                                            <div class="d-flex justify-content-between align-items-start mb-3">
                                                <div>
                                                    <h6 class="card-title text-primary mb-1">
                                                        <?= htmlspecialchars($record['title']) ?>
                                                    </h6>
                                                    <div class="d-flex align-items-center mb-2">
                                                        <span class="badge bg-<?= 
                                                            ['consultation' => 'primary', 'diagnosis' => 'success', 'prescription' => 'info', 
                                                             'lab_result' => 'warning', 'treatment' => 'secondary', 'follow_up' => 'dark'][$record['record_type']] ?? 'light' 
                                                        ?> me-2">
                                                            <?= ucfirst(str_replace('_', ' ', $record['record_type'])) ?>
                                                        </span>
                                                        <small class="text-muted">
                                                            <?= date('M j, Y g:i A', strtotime($record['created_at'])) ?>
                                                        </small>
                                                    </div>
                                                </div>
                                            </div>

                                            <p class="card-text mb-3"><?= nl2br(htmlspecialchars($record['description'])) ?></p>
                                        </div>

                                        <div class="col-md-4">
                                            <div class="bg-light p-3" style="border-radius: 8px;">
                                                <h6 class="text-primary mb-2">Patient Information</h6>
                                                <div class="d-flex align-items-center mb-2">
                                                    <div class="user-avatar me-3" style="width: 35px; height: 35px; font-size: 0.8rem;">
                                                        <?= strtoupper(substr($record['patient_name'], 0, 2)) ?>
                                                    </div>
                                                    <div>
                                                        <strong><?= htmlspecialchars($record['patient_name']) ?></strong>
                                                        <br>
                                                        <small class="text-muted"><?= htmlspecialchars($record['patient_email']) ?></small>
                                                    </div>
                                                </div>
                                                <div class="mt-3">
                                                    <a href="<?= BASE_URL ?>/views/doctor/patients.php?patient_id=<?= $record['patient_id'] ?>" 
                                                       class="btn btn-outline-primary btn-sm">
                                                        <i class="fas fa-user me-1"></i> View Patient
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-file-medical fa-4x text-muted mb-4"></i>
                    <h4 class="text-muted mb-3">No Medical Records Found</h4>
                    <p class="text-muted mb-4">
                        <?php if (array_filter($filters)): ?>
                            No records match your current filters. Try adjusting your search criteria.
                        <?php else: ?>
                            You haven't created any medical records yet. Start by creating your first record.
                        <?php endif; ?>
                    </p>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createRecordModal">
                        <i class="fas fa-plus me-2"></i>
                        Create First Record
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Create Medical Record Modal -->
<div class="modal fade" id="createRecordModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-file-medical me-2"></i>
                    Create Medical Record
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">

                    <div class="row mb-3">
                        <div class="col-md-8">
                            <label for="patient_id" class="form-label">Select Patient <span class="text-danger">*</span></label>
                            <select class="form-select" id="patient_id" name="patient_id" required>
                                <option value="">Choose a patient</option>
                                <?php foreach ($myPatients as $patient): ?>
                                    <option value="<?= $patient['user_id'] ?>">
                                        <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?> 
                                        (<?= htmlspecialchars($patient['email']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="record_type" class="form-label">Record Type <span class="text-danger">*</span></label>
                            <select class="form-select" id="record_type" name="record_type" required>
                                <option value="">Select Type</option>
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
                        <label for="title" class="form-label">Record Title <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="title" name="title" required
                               placeholder="e.g., Consultation Summary - Hypertension Follow-up">
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label">Medical Details <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="description" name="description" rows="8" required
                                  placeholder="Enter detailed medical information, diagnosis, treatment recommendations, medications, follow-up instructions, etc."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="create_record" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>
                        Create Record
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function exportToCSV() {
    // Simple CSV export function
    let csv = 'Patient Name,Record Type,Title,Date Created\n';

    <?php foreach ($medicalRecords as $record): ?>
    csv += '"<?= addslashes($record['patient_name']) ?>","<?= ucfirst(str_replace('_', ' ', $record['record_type'])) ?>","<?= addslashes($record['title']) ?>","<?= date('Y-m-d H:i', strtotime($record['created_at'])) ?>"\n';
    <?php endforeach; ?>

    const blob = new Blob([csv], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'medical_records_' + new Date().toISOString().split('T')[0] + '.csv';
    a.click();
    window.URL.revokeObjectURL(url);
}

function printRecords() {
    window.print();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>