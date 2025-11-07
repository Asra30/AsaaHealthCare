<?php

/**
 * patients-edit.php - Edit Patient Information
 * * Features:
 * - Edit patient personal information
 * - Update contact details
 * - Modify medical profile (DOB, blood group, gender)
 * - Update address
 * - Form validation
 * * Access: Admin & Staff
 * Location: C:\xampp\htdocs\asaa_healthcare\public\staff\patients-edit.php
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
$canViewPatients = PermissionManager::hasPermission($_SESSION['user_id'], 'update_patient_info');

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

// Get patient data
try {
    // Corrected SQL query to use role_id and join the roles table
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
    error_log($e->getMessage());
    $_SESSION['error'] = 'Error loading patient data';
    header('Location: ' . BASE_URL . '/public/staff/patients.php');
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $mobile_number = trim($_POST['mobile_number'] ?? '');
    $date_of_birth = $_POST['date_of_birth'] ?? '';
    $blood_group = $_POST['blood_group'] ?? '';
    $gender = $_POST['gender'] ?? '';

    // NEW Profile Fields
    $address_line_1 = trim($_POST['address_line_1'] ?? '');
    $address_line_2 = trim($_POST['address_line_2'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $postal_code = trim($_POST['postal_code'] ?? '');
    $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
    $emergency_contact_number = trim($_POST['emergency_contact_number'] ?? '');

    // Validation
    $errors = [];

    if (empty($first_name)) $errors[] = 'First name is required';
    if (empty($last_name)) $errors[] = 'Last name is required';
    if (empty($email)) $errors[] = 'Email is required';
    if (empty($mobile_number)) $errors[] = 'Mobile Number is required.';
    if (empty($gender)) $errors[] = 'Gender is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format';

    // Basic validation for new required fields
    if (empty($emergency_contact_name)) $errors[] = 'Emergency Contact Name is required.';
    if (empty($emergency_contact_number)) $errors[] = 'Emergency Contact Number is required.';


    if (empty($errors)) {
        try {
            $db->beginTransaction();

            // 1. Update users table (now including gender)
            $stmt = $db->prepare("
                UPDATE users 
                SET first_name = ?, last_name = ?, email = ?, mobile_number = ?, gender = ?
                WHERE user_id = ?
            ");
            $stmt->execute([$first_name, $last_name, $email, $mobile_number, $gender, $patient_id]);

            // 2. Update user_profiles table (with all address and emergency fields)
            $stmt = $db->prepare("
                UPDATE user_profiles 
                SET date_of_birth = ?, blood_group = ?, 
                    address_line_1 = ?, address_line_2 = ?, city = ?, postal_code = ?,
                    emergency_contact_name = ?, emergency_contact_phone = ?
                WHERE user_id = ?
            ");
            $stmt->execute([
                $date_of_birth ?: null,
                $blood_group ?: null,
                $address_line_1 ?: null,
                $address_line_2 ?: null,
                $city ?: null,
                $postal_code ?: null,
                $emergency_contact_name,
                $emergency_contact_number,
                $patient_id
            ]);

            $db->commit();

            $_SESSION['success'] = 'Patient information updated successfully!';
            header('Location: ' . BASE_URL . '/public/staff/patients-edit.php?id=' . $patient_id);
            exit;
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log($e->getMessage());
            $_SESSION['error'] = 'Error updating patient information: ' . $e->getMessage();
        }
    }
}

// If form submission failed or for initial load, make sure $errors are accessible for the view
if (!empty($errors) && !isset($_SESSION['error'])) {
    // If validation errors occurred on POST, set the error session variable
    $_SESSION['error'] = $errors;
}


$pageTitle = 'Edit Patient';
require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    .edit-container {
        background-color: #f8f9fa;
        min-height: calc(100vh - 120px);
        padding: 2rem 0;
    }

    .edit-card {
        background: white;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
        max-width: 600px;
        margin: 0 auto;
        padding: 2rem;
        border-left: 4px solid #207d87;
    }

    .edit-card h3 {
        color: #207d87;
        margin-bottom: 2rem;
        font-weight: 600;
    }

    .form-group {
        margin-bottom: 1.5rem;
    }

    .form-group label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 600;
        color: #495057;
        font-size: 0.95rem;
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
        width: 100%;
        padding: 0.75rem;
        border: 1px solid #dee2e6;
        border-radius: 6px;
        font-size: 0.95rem;
        font-family: inherit;
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
        border-color: #207d87;
        outline: none;
        box-shadow: 0 0 0 3px rgba(32, 125, 135, 0.1);
    }

    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1rem;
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

    .alert ul {
        margin: 0;
        padding-left: 1.5rem;
    }

    .alert li {
        margin: 0.25rem 0;
    }

    .form-actions {
        display: flex;
        gap: 1rem;
        margin-top: 2rem;
        flex-wrap: wrap;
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
        transform: translateY(-2px);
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

    .required {
        color: #dc3545;
    }

    @media (max-width: 768px) {
        .form-row {
            grid-template-columns: 1fr;
        }

        .edit-card {
            margin: 1rem;
            padding: 1.5rem;
        }

        .form-actions {
            flex-direction: column;
        }

        .btn-save,
        .btn-cancel,
        .btn-back {
            width: 100%;
            justify-content: center;
        }
    }
</style>

<div class="edit-container">
    <div class="container-fluid px-4">
        <div class="mb-3">
            <a href="<?= BASE_URL ?>/public/staff/patients.php" class="btn-back">
                <i class="fas fa-arrow-left"></i> Back to Patient
            </a>
        </div>

        <div class="edit-card">
            <h3><i class="fas fa-edit"></i> Edit Patient Information</h3>

            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php
                    // Display error message correctly whether it's an array of errors or a single string
                    $display_errors = $_SESSION['error'];
                    if (is_array($display_errors) && !empty($display_errors)):
                    ?>
                        <ul>
                            <?php foreach ($display_errors as $error): ?>
                                <li><?= htmlspecialchars($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <?= htmlspecialchars($display_errors) ?>
                    <?php endif; ?>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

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

            <form method="POST" action="">

                <h5 class="text-secondary mt-4 mb-3">Personal & Contact Details</h5>

                <div class="form-row">
                    <div class="form-group">
                        <label>First Name <span class="required">*</span></label>
                        <input type="text" name="first_name" value="<?= htmlspecialchars($patient['first_name'] ?? '') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Last Name <span class="required">*</span></label>
                        <input type="text" name="last_name" value="<?= htmlspecialchars($patient['last_name'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Email <span class="required">*</span></label>
                        <input type="email" name="email" value="<?= htmlspecialchars($patient['email'] ?? '') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Mobile Number <span class="required">*</span></label>
                        <input type="tel" name="mobile_number" value="<?= htmlspecialchars($patient['mobile_number'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Gender <span class="required">*</span></label>
                    <select name="gender" required>
                        <option value="">-- Select Gender --</option>
                        <option value="Male" <?= ($patient['gender'] ?? '') === 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= ($patient['gender'] ?? '') === 'Female' ? 'selected' : '' ?>>Female</option>
                        <option value="Other" <?= ($patient['gender'] ?? '') === 'Other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>

                <h5 class="text-secondary mt-4 mb-3">Medical & Address</h5>

                <div class="form-row">
                    <div class="form-group">
                        <label>Date of Birth</label>
                        <input type="date" name="date_of_birth" value="<?= htmlspecialchars($patient['date_of_birth'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Blood Group</label>
                        <select name="blood_group">
                            <option value="">-- Select Blood Group --</option>
                            <option value="O+" <?= ($patient['blood_group'] ?? '') === 'O+' ? 'selected' : '' ?>>O+</option>
                            <option value="O-" <?= ($patient['blood_group'] ?? '') === 'O-' ? 'selected' : '' ?>>O-</option>
                            <option value="A+" <?= ($patient['blood_group'] ?? '') === 'A+' ? 'selected' : '' ?>>A+</option>
                            <option value="A-" <?= ($patient['blood_group'] ?? '') === 'A-' ? 'selected' : '' ?>>A-</option>
                            <option value="B+" <?= ($patient['blood_group'] ?? '') === 'B+' ? 'selected' : '' ?>>B+</option>
                            <option value="B-" <?= ($patient['blood_group'] ?? '') === 'B-' ? 'selected' : '' ?>>B-</option>
                            <option value="AB+" <?= ($patient['blood_group'] ?? '') === 'AB+' ? 'selected' : '' ?>>AB+</option>
                            <option value="AB-" <?= ($patient['blood_group'] ?? '') === 'AB-' ? 'selected' : '' ?>>AB-</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Address Line 1</label>
                    <input type="text" name="address_line_1" value="<?= htmlspecialchars($patient['address_line_1'] ?? '') ?>" placeholder="Street address or P.O. Box">
                </div>
                <div class="form-group">
                    <label>Address Line 2</label>
                    <input type="text" name="address_line_2" value="<?= htmlspecialchars($patient['address_line_2'] ?? '') ?>" placeholder="Apartment, suite, unit, building, floor, etc.">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>City</label>
                        <input type="text" name="city" value="<?= htmlspecialchars($patient['city'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Postal Code</label>
                        <input type="text" name="postal_code" value="<?= htmlspecialchars($patient['postal_code'] ?? '') ?>">
                    </div>
                </div>

                <h5 class="text-secondary mt-4 mb-3">Emergency Contact</h5>

                <div class="form-row">
                    <div class="form-group">
                        <label>Contact Name <span class="required">*</span></label>
                        <input type="text" name="emergency_contact_name" value="<?= htmlspecialchars($patient['emergency_contact_name'] ?? '') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Contact Number <span class="required">*</span></label>
                        <input type="tel" name="emergency_contact_number" value="<?= htmlspecialchars($patient['emergency_contact_phone'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-save">
                        <i class="fas fa-save"></i> Save Changes
                    </button>
                    <a href="<?= BASE_URL ?>/public/staff/patients-view.php?id=<?= $patient_id ?>" class="btn-cancel">
                        <i class="fas fa-times"></i> Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>