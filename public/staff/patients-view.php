<?php

/**
 * patients-view.php - View Patient Details & Records
 * * Access: Admin & Staff
 * Location: /public/staff/patients-view.php
 */

session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/permissionManager.php';

// ✅ Check authentication
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}

// ✅ Check authorization
// if (!in_array($_SESSION['user_role'], ['admin', 'staff'])) {
//     $_SESSION['error'] = 'Access denied';
//     header('Location: ' . BASE_URL . '/index.php');
//     exit;
// }

$role = strtolower($_SESSION['user_role'] ?? '');

$isAdmin = ($role === 'admin');
$isStaff = ($role === 'staff');
$canViewPatients = PermissionManager::hasPermission($_SESSION['user_id'], 'view_patients');

if (!$isAdmin && (!$isStaff || !$canViewPatients)) {
    $_SESSION['error'] = 'Access denied. You do not have permission to view patients.';
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$patient_id = (int)($_GET['id'] ?? 0);

if (!$patient_id) {
    header('Location: ' . BASE_URL . '/public/staff/patients.php');
    exit;
}

$patient = null;
$appointments = [];

try {
    // FIX 2: Instantiate database connection
    $database = new Database();
    $db = $database->getConnection();

    // FIX 3: Correct Patient Profile Query
    // - Joined 'roles' table
    // - Changed WHERE clause to check r.role_name
    $stmt = $db->prepare("
        SELECT u.*, up.*, r.role_name,
               (SELECT COUNT(*) FROM appointments WHERE patient_id = u.user_id AND status = 'COMPLETED') as completed_appointments,
               (SELECT COUNT(*) FROM appointments WHERE patient_id = u.user_id AND status = 'ACCEPTED' AND appointment_date >= CURDATE()) as upcoming_appointments
        FROM users u
        LEFT JOIN user_profiles up ON u.user_id = up.user_id
        JOIN roles r ON u.role_id = r.role_id
        WHERE u.user_id = ? AND LOWER(r.role_name) = 'patient'
    ");
    $stmt->execute([$patient_id]);
    $patient = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$patient) {
        // Patient not found or is not a patient, so we set $patient to null
        // to trigger the "Not Found" message in the HTML.
        $patient = null;
    } else {
        $stmt = $db->prepare("
            SELECT a.*, 
                   CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                   s.specialization_name
            FROM appointments a
            LEFT JOIN users d ON a.doctor_id = d.user_id
            LEFT JOIN doctor_details dd ON d.user_id = dd.user_id
            LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
            WHERE a.patient_id = ?
            ORDER BY a.appointment_date DESC
            LIMIT 5
        ");
        $stmt->execute([$patient_id]);
        $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log("Error fetching patient: " . $e->getMessage());
    $patient = null;
}

$pageTitle = 'Patient Details';
require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    /* (Your existing CSS styles...) */
    .patient-detail-container {
        background-color: #f8f9fa;
        min-height: calc(100vh - 120px);
        padding: 2rem 0;
    }

    .patient-header {
        background: white;
        padding: 2rem;
        border-radius: 8px;
        margin-bottom: 2rem;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
        border-left: 4px solid #207d87;
    }

    .patient-info-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 2rem;
        margin-bottom: 2rem;
    }

    .info-item {
        border-bottom: 1px solid #e9ecef;
        padding-bottom: 1rem;
    }

    .info-item:last-child {
        border-bottom: none;
    }

    .info-label {
        font-weight: 600;
        color: #207d87;
        font-size: 0.85rem;
        text-transform: uppercase;
        margin-bottom: 0.3rem;
    }

    .info-value {
        color: #495057;
        font-size: 1rem;
    }

    .info-value.address-value {
        font-size: 1rem;
        line-height: 1.5;
    }

    .card-section {
        background: white;
        padding: 1.5rem;
        border-radius: 8px;
        margin-bottom: 2rem;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
    }

    .card-section h5 {
        color: #207d87;
        margin-bottom: 1.5rem;
        font-weight: 600;
        padding-bottom: 0.75rem;
        border-bottom: 2px solid #207d87;
    }

    .appointment-item {
        padding: 1rem;
        border-left: 3px solid #207d87;
        background: #f8f9fa;
        margin-bottom: 1rem;
        border-radius: 4px;
    }

    .appointment-date {
        font-weight: 600;
        color: #207d87;
        margin-bottom: 0.3rem;
    }

    .appointment-doctor {
        font-size: 0.9rem;
        color: #6c757d;
        margin-bottom: 0.5rem;
    }

    .appointment-status {
        display: inline-block;
        padding: 0.25rem 0.75rem;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: 600;
    }

    .status-completed {
        background: #d4edda;
        color: #155724;
    }

    .status-accepted {
        background: #cce5ff;
        color: #004085;
    }

    .status-pending {
        background: #fff3cd;
        color: #856404;
    }

    .status-review {
        background: #fff3cd;
        color: #856404;
    }

    .status-consulting {
        background-color: #d1ecf1;
        color: #0c5460;
    }

    .status-cancelled {
        background-color: #f8d7da;
        color: #721c24;
    }

    .action-buttons {
        display: flex;
        gap: 1rem;
        margin-top: 2rem;
        flex-wrap: wrap;
    }

    .btn-primary,
    .btn-secondary,
    .btn-back {
        padding: 0.75rem 1.5rem;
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

    .btn-primary {
        background: #207d87;
        color: white;
    }

    .btn-primary:hover {
        background: #186670;
        transform: translateY(-2px);
    }

    .btn-secondary {
        background: #6c757d;
        color: white;
    }

    .btn-secondary:hover {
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

    .profile-section {
        display: grid;
        grid-template-columns: auto 1fr;
        gap: 2rem;
        align-items: start;
    }

    .profile-avatar {
        width: 120px;
        height: 120px;
        background: #207d87;
        color: white;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 3rem;
    }

    .profile-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        border: #28a745 3px solid;
        border-radius: 50%;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.15);
    }

    @media (max-width: 768px) {
        .patient-info-row {
            grid-template-columns: 1fr;
        }

        .profile-section {
            grid-template-columns: 1fr;
            text-align: center;
        }

        .profile-avatar {
            margin: 0 auto;
        }

        .action-buttons {
            flex-direction: column;
        }
    }
</style>

<div class="patient-detail-container">
    <div class="container-fluid px-4">
        <!-- Back Button -->
        <div class="mb-4 d-flex justify-content-between align-items-center">
            <div>
                <a href="<?= BASE_URL ?>/public/staff/patients.php" class="btn-back">
                    <i class="fas fa-arrow-left"></i> Back to Patients
                </a>
            </div>
            <div class="d-flex gap-2">
                <?php if (PermissionManager::hasPermission($user_id, 'update_patient_info')): ?>
                    <a href="<?= BASE_URL ?>/public/staff/patients-edit.php?id=<?= $patient_id ?>" class="btn-primary">
                        <i class="fas fa-edit"></i> Edit Patient Info
                    </a>
                <?php endif; ?>
                <?php if (PermissionManager::hasPermission($user_id, 'add_medical_records')): ?>
                    <a href="<?= BASE_URL ?>/public/staff/patients-records.php?id=<?= $patient_id ?>" class="btn-secondary">
                        <i class="fas fa-file-medical"></i> Medical Records
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($patient): ?>
            <!-- Patient Header -->
            <div class="patient-header">
                <div class="profile-section d-flex align-items-center gap-3">
                    <div class="profile-avatar">
                        <?php if (!empty($patient['profile_image']) && file_exists(dirname(__DIR__, 2) . '/' . $patient['profile_image'])): ?>
                            <img src="<?= BASE_URL . '/' . htmlspecialchars($patient['profile_image']) . '?v=' . time() ?>"
                                alt="Profile Image"
                                class="profile-img">
                        <?php else: ?>
                            <img src="<?= BASE_URL ?>/uploads/profile_images/user-profile.jpg"
                                alt="Default Profile"
                                class="profile-img">
                        <?php endif; ?>
                    </div>
                    <div>
                        <h2 style="color: #207d87; margin-bottom: 0.5rem;">
                            <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?>
                        </h2>
                        <p class="text-muted mb-2">
                            <i class="fas fa-envelope"></i> <?= htmlspecialchars($patient['email']) ?> |
                            <i class="fas fa-phone"></i> <?= htmlspecialchars($patient['mobile_number'] ?? 'N/A') ?>
                        </p>
                        <p class="text-muted" style="font-size: 0.9rem;">
                            Patient ID: #<?= $patient_id ?> | Registered: <?= date('M d, Y', strtotime($patient['created_at'])) ?>
                        </p>
                    </div>
                </div>

                <!-- Patient Info -->
                <div class="patient-info-row mt-4">
                    <div class="info-item">
                        <div class="info-label">Date of Birth</div>
                        <div class="info-value">
                            <?= $patient['date_of_birth'] ? date('M d, Y', strtotime($patient['date_of_birth'])) : 'Not Provided' ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Blood Group</div>
                        <div class="info-value"><?= htmlspecialchars($patient['blood_group'] ?? 'Not Provided') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Gender</div>
                        <div class="info-value"><?= htmlspecialchars($patient['gender'] ?? 'Not Provided') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Emergency Contact Name</div>
                        <div class="info-value"><?= htmlspecialchars($patient['emergency_contact_name'] ?? 'Not Provided') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Emergency Contact Number</div>
                        <div class="info-value"><?= htmlspecialchars($patient['emergency_contact_phone'] ?? 'Not Provided') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Allergies</div>
                        <div class="info-value"><?= htmlspecialchars($patient['allergies'] ?? 'Not Provided') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Medical Notes</div>
                        <div class="info-value"><?= htmlspecialchars($patient['medical_notes'] ?? 'Not Provided') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Completed Appointments</div>
                        <div class="info-value" style="font-weight: 600; color: #28a745;">
                            <?= $patient['completed_appointments'] ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Upcoming Appointments</div>
                        <div class="info-value" style="font-weight: 600; color: #17a2b8;">
                            <?= $patient['upcoming_appointments'] ?>
                        </div>
                    </div>
                </div>

                <!-- Address -->
                <div class="info-item">
                    <div class="info-label">Address</div>
                    <!-- FIX 6: Construct the address from available fields -->
                    <div class="info-value address-value">
                        <?php
                        $addressParts = [
                            $patient['address_line_1'],
                            $patient['address_line_2'],
                            $patient['city'],
                            $patient['postal_code']
                        ];
                        $address = implode(', ', array_filter($addressParts));
                        echo $address ? htmlspecialchars($address) : 'Not Provided';
                        ?>
                    </div>
                </div>

            </div>

            <!-- Appointment History -->
            <div class="card-section">
                <h5><i class="fas fa-calendar-check"></i> Appointment History (Last 05)</h5>
                <?php if (!empty($appointments)): ?>
                    <?php foreach ($appointments as $apt): ?>
                        <div class="appointment-item">
                            <div class="appointment-date">
                                <!-- FIX 7: Use 'time_slot' -->
                                <?= date('M d, Y', strtotime($apt['appointment_date'])) ?> at <?= date('g:i A', strtotime($apt['time_slot'])) ?>
                            </div>
                            <div class="appointment-doctor">
                                <strong>Dr. <?= htmlspecialchars($apt['doctor_name'] ?? 'N/A') ?></strong>
                                <!-- FIX 8: Use 'specialization_name' -->
                                <?php if (!empty($apt['specialization_name'])): ?>
                                    <span style="color: #999;">- <?= htmlspecialchars($apt['specialization_name']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div>
                                <span class="appointment-status status-<?= strtolower($apt['status']) ?>">
                                    <?= htmlspecialchars($apt['status']) ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted">No appointment history found.</p>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <div class="card-section">
                <div style="text-align: center; padding: 3rem;">
                    <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: #dc3545; margin-bottom: 1rem;"></i>
                    <p style="color: #6c757d;">Patient not found or access denied.</p>
                    <a href="<?= BASE_URL ?>/public/staff/patients.php" class="btn-back">
                        <i class="fas fa-arrow-left"></i> Back to Patients
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>