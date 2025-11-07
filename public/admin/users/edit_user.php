<?php
session_start();
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../config/config.php';

if ($_SESSION['user_role'] !== 'admin') {
    die('Access Denied');
}

$database = new Database();
$db = $database->getConnection();

$error = '';
$success = '';
$user_id = (int)($_GET['id'] ?? 0);

if ($user_id <= 0) {
    header('Location: users.php');
    exit;
}

// Get user details
try {
    $query = "SELECT u.*, r.role_id, r.role_name, up.profile_image, up.date_of_birth, up.address_line_1, 
                     up.address_line_2, up.city, up.postal_code, up.blood_group, up.allergies, 
                     up.medical_notes, up.emergency_contact_name, up.emergency_contact_phone,
                     sp.position_name
              FROM users u 
              JOIN roles r ON u.role_id = r.role_id
              LEFT JOIN user_profiles up ON u.user_id = up.user_id
              LEFT JOIN staff_positions sp ON u.position_id = sp.position_id
              WHERE u.user_id = :user_id";

    $stmt = $db->prepare($query);
    $stmt->execute([':user_id' => $user_id]);
    $user = $stmt->fetch();

    if (!$user) {
        header('Location: users.php');
        exit;
    }
} catch (PDOException $e) {
    $error = 'Error loading user: ' . $e->getMessage();
    $user = null;
}

// Handle form update
if ($_POST && isset($_POST['update_user']) && $user) {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');

    // Profile fields (all roles)
    $date_of_birth = trim($_POST['date_of_birth'] ?? '');
    $address_line_1 = trim($_POST['address_line_1'] ?? '');
    $address_line_2 = trim($_POST['address_line_2'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $postal_code = trim($_POST['postal_code'] ?? '');

    // Patient-specific fields
    $blood_group = trim($_POST['blood_group'] ?? '');
    $allergies = trim($_POST['allergies'] ?? '');
    $medical_notes = trim($_POST['medical_notes'] ?? '');
    $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
    $emergency_contact_phone = trim($_POST['emergency_contact_phone'] ?? '');

    // Staff-specific fields
    $position_id = !empty($_POST['position_id']) ? (int)$_POST['position_id'] : null;

    // Doctor-specific fields
    $specialization_id = !empty($_POST['specialization_id']) ? (int)$_POST['specialization_id'] : null;
    $consultation_fee = trim($_POST['consultation_fee'] ?? 0.00);
    $experience_years = !empty($_POST['experience_years']) ? (int)$_POST['experience_years'] : 0;
    $qualifications = trim($_POST['qualifications'] ?? '');
    $bio = trim($_POST['bio'] ?? '');

    if (empty($first_name) || empty($last_name)) {
        $error = 'First name and last name are required';
    } else {
        try {
            $db->beginTransaction();

            // Determine the position_id to save in the users table: only save for staff.
            $position_to_save = (strtolower($user['role_name']) === 'staff') ? $position_id : null;

            // Update users table
            $updateQuery = "UPDATE users SET first_name = :first_name, last_name = :last_name, 
                           mobile_number = :mobile, position_id = :position_id, updated_at = NOW()
                           WHERE user_id = :user_id";

            $updateStmt = $db->prepare($updateQuery);
            $updateStmt->execute([
                ':first_name' => $first_name,
                ':last_name' => $last_name,
                ':mobile' => $mobile,
                ':position_id' => $position_to_save,
                ':user_id' => $user_id
            ]);

            // Update user_profiles (available to all roles)
            $profileUpdate = "UPDATE user_profiles SET 
                            date_of_birth = :dob, 
                            address_line_1 = :addr1,
                            address_line_2 = :addr2,
                            city = :city,
                            postal_code = :postal,
                            blood_group = :blood,
                            allergies = :allergies,
                            medical_notes = :medical_notes,
                            emergency_contact_name = :ec_name,
                            emergency_contact_phone = :ec_phone,
                            updated_at = NOW() 
                            WHERE user_id = :user_id";

            $profileStmt = $db->prepare($profileUpdate);
            $profileStmt->execute([
                ':dob' => !empty($date_of_birth) ? $date_of_birth : null,
                ':addr1' => $address_line_1,
                ':addr2' => $address_line_2,
                ':city' => $city,
                ':postal' => $postal_code,
                // Only save patient-specific fields if the role is patient
                ':blood' => (strtolower($user['role_name']) === 'patient') ? $blood_group : null,
                ':allergies' => (strtolower($user['role_name']) === 'patient') ? $allergies : null,
                ':medical_notes' => (strtolower($user['role_name']) === 'patient') ? $medical_notes : null,
                ':ec_name' => (strtolower($user['role_name']) === 'patient') ? $emergency_contact_name : null,
                ':ec_phone' => (strtolower($user['role_name']) === 'patient') ? $emergency_contact_phone : null,
                ':user_id' => $user_id
            ]);

            // Doctor-specific profile update
            if (strtolower($user['role_name']) === 'doctor') {
                $checkDoctor = $db->prepare("SELECT COUNT(*) FROM doctor_details WHERE user_id = :user_id");
                $checkDoctor->execute([':user_id' => $user_id]);
                $exists = $checkDoctor->fetchColumn();

                if ($exists) {
                    $doctorSql = "UPDATE doctor_details SET
                                  specialization_id = :spec_id,
                                  consultation_fee = :fee,
                                  experience_years = :exp,
                                  qualifications = :qual,
                                  bio = :bio,
                                  updated_at = NOW()
                                  WHERE user_id = :user_id";
                } else {
                    $doctorSql = "INSERT INTO doctor_details (user_id, specialization_id, consultation_fee, experience_years, qualifications, bio, created_at)
                                  VALUES (:user_id, :spec_id, :fee, :exp, :qual, :bio, NOW())";
                }

                $doctorStmt = $db->prepare($doctorSql);
                $doctorStmt->execute([
                    ':user_id' => $user_id,
                    ':spec_id' => $specialization_id,
                    ':fee' => (float)$consultation_fee,
                    ':exp' => $experience_years,
                    ':qual' => $qualifications,
                    ':bio' => $bio,
                ]);
            }

            $db->commit();
            $success = 'User updated successfully!';

            // Refresh user data (for immediate display)
            $stmt = $db->prepare($query);
            $stmt->execute([':user_id' => $user_id]);
            $user = $stmt->fetch();

            // Note: Doctor info is refreshed in the logic block below

        } catch (PDOException $e) {
            $db->rollBack();
            $error = 'Error updating user: ' . $e->getMessage();
        }
    }
}

$positions = [];
$staffPermissions = [];

if ($user && strtolower($user['role_name']) === 'staff') {
    // 1. Fetch all available positions for the dropdown
    try {
        $positions = $db->query("SELECT * FROM staff_positions ORDER BY position_name")->fetchAll();
    } catch (PDOException $e) {
        // Log or handle error loading positions
        // $error = 'Error loading positions: ' . $e->getMessage();
        $positions = [];
    }

    // 2. Fetch the current staff member's permissions for the badge display
    try {
        $permsQuery = "SELECT permission_name
                       FROM staff_permissions
                       WHERE staff_id = :user_id AND granted = 1";
        $permsStmt = $db->prepare($permsQuery);
        $permsStmt->execute([':user_id' => $user['user_id']]);

        // Fetch permissions as a simple list of names (columns)
        $staffPermissions = $permsStmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        // Log or handle error loading permissions
        // $error = 'Error loading permissions: ' . $e->getMessage();
        $staffPermissions = [];
    }
}

// === NEW DOCTOR PHP LOGIC START ===
$doctor_info = [];
$specializations = [];

if ($user && strtolower($user['role_name']) === 'doctor') {
    // 1. Fetch all available specializations for the dropdown
    try {
        $specializations = $db->query("SELECT * FROM specializations ORDER BY specialization_name")->fetchAll();
    } catch (PDOException $e) {
        // Log or handle error loading specializations
        $specializations = [];
    }

    // 2. Fetch the current doctor's details
    try {
        $doctorQuery = "SELECT dd.*, s.specialization_name
                        FROM doctor_details dd
                        JOIN users u ON dd.user_id = u.user_id
                        LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
                        WHERE dd.user_id = :user_id";
        $doctorStmt = $db->prepare($doctorQuery);
        $doctorStmt->execute([':user_id' => $user['user_id']]);
        $doctor_info = $doctorStmt->fetch() ?: [];
    } catch (PDOException $e) {
        $error = 'Error loading doctor details: ' . $e->getMessage();
        $doctor_info = [];
    }
}
// === NEW DOCTOR PHP LOGIC END ===

require_once __DIR__ . '/../../../includes/header.php';
?>

<style>
    /* Centered Profile Image Container */
    .profile-image-container {
        display: flex;
        justify-content: center;
        align-items: center;
        width: 100%;
        margin-bottom: 20px;
    }

    .profile-image-preview {
        position: relative;
        width: 150px;
        height: 150px;
        border-radius: 50%;
        overflow: hidden;
        cursor: pointer;
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
    }

    .profile-img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: top center;
        border-radius: 50%;
        display: block;
    }

    .profile-image-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        border-radius: 50%;
        background: rgba(0, 0, 0, 0.5);
        color: #fff;
        display: flex;
        justify-content: center;
        align-items: center;
        text-align: center;
        opacity: 0;
        transition: opacity 0.3s ease;
    }

    .profile-image-overlay i {
        font-size: 24px;
        margin-bottom: 5px;
        display: block;
    }

    .profile-image-preview:hover .profile-image-overlay {
        opacity: 1;
    }

    .profile-image-input {
        display: none;
    }

    .info-box {
        background-color: #e7f3f9;
        /* light info background */
        border: 1px solid #b6e0f5;
        /* subtle border */
        color: #055160;
        /* info text color */
        padding: 1rem 1.25rem;
        border-radius: 0.375rem;
    }

    .warning-box {
        background-color: #fff3cd;
        /* light warning background */
        border: 1px solid #ffeeba;
        color: #856404;
        padding: 1rem 1.25rem;
        border-radius: 0.375rem;
    }
</style>

<div class="container-fluid mt-4">
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <strong><i class="fas fa-exclamation-circle"></i> Error:</strong> <?php echo htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <strong><i class="fas fa-check-circle"></i> Success:</strong> <?php echo htmlspecialchars($success); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row mb-4">
        <div class="col-md-8">
            <h2 class="text-primary"><i class="fas fa-user-edit"></i> Edit User</h2>
            <small class="text-muted">User ID: #<?php echo $user['user_id']; ?> | Role: <span class="badge bg-primary"><?php echo ucfirst($user['role_name']); ?></span></small>
        </div>
        <div class="col-md-4 text-end">
            <a href="users.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left"></i> Back to Users
            </a>
            <a href="view_user.php?id=<?php echo $user['user_id']; ?>" class="btn btn-info">
                <i class="fas fa-eye"></i> View Profile
            </a>
        </div>
    </div>

    <?php if ($user): ?>
        <div class="card">
            <div class="card-body">
                <div class="row mb-5">
                    <div class="col-md-12">
                        <div class="profile-image-container">
                            <div class="profile-image-preview" onclick="triggerImageUpload()">
                                <img src="<?= (!empty($user['profile_image']) && file_exists(ROOT_PATH . '/' . $user['profile_image']))
                                                ? BASE_URL . '/' . htmlspecialchars($user['profile_image']) . '?v=' . time()
                                                : BASE_URL . '/uploads/profile_images/user-profile.jpg' ?>"
                                    alt="Profile Image"
                                    id="profileImagePreview"
                                    class="profile-img">

                                <div class="profile-image-overlay">
                                    <div>
                                        <i class="fas fa-camera"></i>
                                        <span>Change Photo</span>
                                    </div>
                                </div>
                            </div>

                            <input type="file" id="profileImageInput" class="profile-image-input"
                                accept="image/jpeg,image/png,image/gif,image/webp"
                                onchange="uploadProfileImage(this, <?php echo $user['user_id']; ?>)">
                        </div>
                        <p class="text-center text-muted small mt-2">Click image to upload. Max 5MB. Formats: JPG, PNG, GIF, WebP</p>
                    </div>
                </div>

                <form method="POST">
                    <h4 class="text-primary mb-3"><i class="fas fa-user-circle"></i> Personal Information</h4>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">First Name <span class="text-danger">*</span></label>
                            <input type="text" name="first_name" class="form-control"
                                value="<?php echo htmlspecialchars($user['first_name']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Last Name <span class="text-danger">*</span></label>
                            <input type="text" name="last_name" class="form-control"
                                value="<?php echo htmlspecialchars($user['last_name']); ?>" required>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Email Address</label>
                            <input type="email" class="form-control"
                                value="<?php echo htmlspecialchars($user['email']); ?>" disabled>
                            <small class="text-muted">Email cannot be changed</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Mobile Number</label>
                            <input type="tel" name="mobile" class="form-control"
                                value="<?php echo htmlspecialchars($user['mobile_number'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Role</label>
                            <input type="text" class="form-control"
                                value="<?php echo ucfirst(htmlspecialchars($user['role_name'])); ?>" disabled>
                            <small class="text-muted">Role cannot be changed</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">&nbsp;</label>
                            <button type="button" class="btn btn-warning w-100" data-bs-toggle="modal" data-bs-target="#passwordModal">
                                <i class="fas fa-key"></i> Generate New Password
                            </button>
                        </div>
                    </div>

                    <hr>
                    <h4 class="text-primary mb-3"><i class="fas fa-address-card"></i> Address & Profile Information</h4>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Date of Birth</label>
                            <input type="date" name="date_of_birth" class="form-control"
                                value="<?php echo $user['date_of_birth'] ?? ''; ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Address Line 1</label>
                            <input type="text" name="address_line_1" class="form-control"
                                value="<?php echo htmlspecialchars($user['address_line_1'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Address Line 2</label>
                            <input type="text" name="address_line_2" class="form-control"
                                value="<?php echo htmlspecialchars($user['address_line_2'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">City</label>
                            <input type="text" name="city" class="form-control"
                                value="<?php echo htmlspecialchars($user['city'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Postal Code</label>
                            <input type="text" name="postal_code" class="form-control"
                                value="<?php echo htmlspecialchars($user['postal_code'] ?? ''); ?>">
                        </div>
                    </div>

                    <?php if (isset($user['role_name']) && strtolower($user['role_name']) === 'staff'): ?>
                        <hr>
                        <h4 class="text-primary mb-3"><i class="fas fa-briefcase"></i> Position & Permissions</h4>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Position</label>
                                <select name="position_id" class="form-select">
                                    <option value="">Select Position</option>
                                    <?php foreach ($positions as $position): ?>
                                        <option value="<?php echo $position['position_id']; ?>"
                                            <?php echo $user['position_id'] == $position['position_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($position['position_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">&nbsp;</label>
                                <button type="button" class="btn btn-success w-100" data-bs-toggle="modal" data-bs-target="#permissionsModal">
                                    <i class="fas fa-shield-alt"></i> Manage Permissions
                                </button>
                            </div>
                        </div>

                        <?php if (!empty($staffPermissions)): ?>

                            <div class="info-box mb-3">
                                <strong><i class="fas fa-info-circle"></i> Current Permissions:</strong>
                                <div class="mt-2">
                                    <?php foreach ($staffPermissions as $perm): ?>
                                        <span class="badge bg-info">
                                            <?php echo ucfirst(str_replace('_', ' ', htmlspecialchars($perm))); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="warning-box mb-3">
                                <i class="fas fa-exclamation-triangle"></i> No permissions assigned yet.
                            </div>
                        <?php endif; ?>

                    <?php endif; ?>

                    <?php if (isset($user['role_name']) && strtolower($user['role_name']) === 'doctor'): ?>
                        <hr>
                        <h4 style="color: #f79646;" class="mb-3"><i class="fas fa-stethoscope"></i> Doctor Professional Details</h4>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Specialization</label>
                                <select name="specialization_id" class="form-select">
                                    <option value="">Select Specialization</option>
                                    <?php foreach ($specializations as $specialization): ?>
                                        <option value="<?php echo $specialization['specialization_id']; ?>"
                                            <?php echo ($doctor_info['specialization_id'] ?? '') == $specialization['specialization_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($specialization['specialization_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Consultation Fee (LKR)</label>
                                <input type="number" name="consultation_fee" class="form-control" step="0.01" min="0"
                                    value="<?php echo htmlspecialchars($doctor_info['consultation_fee'] ?? '0.00'); ?>">
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Experience (Years)</label>
                                <input type="number" name="experience_years" class="form-control" min="0"
                                    value="<?php echo htmlspecialchars($doctor_info['experience_years'] ?? '0'); ?>">
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label class="form-label">Qualifications</label>
                                <textarea name="qualifications" class="form-control" rows="3" placeholder="List degrees, certifications, etc."><?php echo htmlspecialchars($doctor_info['qualifications'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label class="form-label">Biography / Summary</label>
                                <textarea name="bio" class="form-control" rows="4" placeholder="Brief summary of professional experience and focus..."><?php echo htmlspecialchars($doctor_info['bio'] ?? ''); ?></textarea>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($user['role_name']) && strtolower($user['role_name']) === 'patient'): ?>
                        <hr>
                        <h4 class="text-primary mb-3"><i class="fas fa-heartbeat"></i> Medical Information</h4>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Blood Group</label>
                                <select name="blood_group" class="form-select">
                                    <option value="">Select Blood Group</option>
                                    <option value="O+" <?php echo $user['blood_group'] === 'O+' ? 'selected' : ''; ?>>O+</option>
                                    <option value="O-" <?php echo $user['blood_group'] === 'O-' ? 'selected' : ''; ?>>O-</option>
                                    <option value="A+" <?php echo $user['blood_group'] === 'A+' ? 'selected' : ''; ?>>A+</option>
                                    <option value="A-" <?php echo $user['blood_group'] === 'A-' ? 'selected' : ''; ?>>A-</option>
                                    <option value="B+" <?php echo $user['blood_group'] === 'B+' ? 'selected' : ''; ?>>B+</option>
                                    <option value="B-" <?php echo $user['blood_group'] === 'B-' ? 'selected' : ''; ?>>B-</option>
                                    <option value="AB+" <?php echo $user['blood_group'] === 'AB+' ? 'selected' : ''; ?>>AB+</option>
                                    <option value="AB-" <?php echo $user['blood_group'] === 'AB-' ? 'selected' : ''; ?>>AB-</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Emergency Contact Name</label>
                                <input type="text" name="emergency_contact_name" class="form-control"
                                    value="<?php echo htmlspecialchars($user['emergency_contact_name'] ?? ''); ?>">
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Emergency Contact Phone</label>
                                <input type="tel" name="emergency_contact_phone" class="form-control"
                                    value="<?php echo htmlspecialchars($user['emergency_contact_phone'] ?? ''); ?>">
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label class="form-label">Allergies</label>
                                <textarea name="allergies" class="form-control" rows="2" placeholder="List any allergies..."><?php echo htmlspecialchars($user['allergies'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label class="form-label">Medical Notes</label>
                                <textarea name="medical_notes" class="form-control" rows="3" placeholder="Additional medical information..."><?php echo htmlspecialchars($user['medical_notes'] ?? ''); ?></textarea>
                            </div>
                        </div>
                    <?php endif; ?>

                    <hr>
                    <div class="d-flex gap-2">
                        <button type="submit" name="update_user" class="btn btn-primary">
                            <i class="fas fa-save"></i> Save Changes
                        </button>
                        <button type="reset" class="btn btn-secondary">
                            <i class="fas fa-undo"></i> Reset
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="passwordModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-key"></i> Generate New Password</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted">Click the button below to generate a new password for this user. The password will be updated in the system and displayed below.</p>
                <div class="alert alert-warning">
                    <i class="fas fa-info-circle"></i> Share this password securely with the user. They can change it after first login.
                </div>
                <button type="button" class="btn btn-primary w-100 mb-3" onclick="generatePassword()">
                    <i class="fas fa-refresh"></i> Generate Password
                </button>
                <div id="passwordResult" style="display: none;">
                    <div class="input-group">
                        <input type="text" class="form-control" id="generatedPassword" readonly>
                        <button type="button" class="btn btn-outline-secondary" onclick="copyPassword()">
                            <i class="fas fa-copy"></i> Copy
                        </button>
                    </div>
                    <small class="text-success mt-2" id="copyMessage" style="display: none;">
                        <i class="fas fa-check-circle"></i> Copied to clipboard!
                    </small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<?php if (isset($user['role_name']) && strtolower($user['role_name']) === 'staff'): ?>
    <div class="modal fade" id="permissionsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-shield-alt"></i> Manage Staff Permissions</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="permissionsContainer" style="max-height: 500px; overflow-y: auto;">
                    <p class="text-muted">Loading permissions...</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-success" onclick="savePermissions()">
                        <i class="fas fa-save"></i> Save Permissions
                    </button>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
    function triggerImageUpload() {
        document.getElementById('profileImageInput').click();
    }

    function uploadProfileImage(input, userId) {
        if (input.files && input.files[0]) {
            const file = input.files[0];

            // Validate file size (5MB max)
            if (file.size > 5 * 1024 * 1024) {
                alert('File size must be less than 5MB');
                return;
            }

            // Validate file type
            const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!allowedTypes.includes(file.type)) {
                alert('Please select a valid image file (JPG, PNG, GIF, WebP)');
                return;
            }

            // Create FormData
            const formData = new FormData();
            formData.append('profile_image', file);
            formData.append('action', 'upload');
            formData.append('target_user_id', userId);
            formData.append('csrf_token', '<?php echo $_SESSION['csrf_token'] ?? ''; ?>');

            // Upload via AJAX - CORRECTED PATH
            fetch('<?= BASE_URL ?>/controllers/profile_image_handler.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Update preview
                        const img = document.getElementById('profileImagePreview');
                        img.src = '<?= BASE_URL ?>/' + data.image_path + '?v=' + Date.now();
                        alert(data.message);
                    } else {
                        alert(data.message);
                    }
                })
                .catch(error => {
                    console.error('Upload error:', error);
                    alert('Upload failed. Please try again.');
                })
                .finally(() => {
                    input.value = '';
                });
        }
    }

    function generatePassword() {
        // Generate random password
        const length = 12;
        const charset = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789@#$%";
        let password = "";
        for (let i = 0; i < length; i++) {
            password += charset.charAt(Math.floor(Math.random() * charset.length));
        }

        // Save password to database
        fetch('<?= BASE_URL ?>/api/generate_password.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    user_id: <?php echo $user['user_id']; ?>,
                    password: password,
                    csrf_token: '<?php echo $_SESSION['csrf_token'] ?? ''; ?>'
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('generatedPassword').value = password;
                    document.getElementById('passwordResult').style.display = 'block';
                    document.getElementById('copyMessage').style.display = 'none';
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Failed to generate password');
            });
    }

    function copyPassword() {
        const passwordField = document.getElementById('generatedPassword');
        passwordField.select();
        document.execCommand('copy');

        const message = document.getElementById('copyMessage');
        message.style.display = 'block';
        setTimeout(() => {
            message.style.display = 'none';
        }, 2000);
    }

    <?php if (isset($user['role_name']) && strtolower($user['role_name']) === 'staff'): ?>

        function savePermissions() {
            const selectedPermissions = [];
            document.querySelectorAll('.permission-checkbox:checked').forEach(checkbox => {
                selectedPermissions.push(checkbox.value);
            });

            fetch('<?= BASE_URL ?>/api/save_staff_permissions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        user_id: <?php echo $user['user_id']; ?>,
                        permissions: selectedPermissions,
                        csrf_token: '<?php echo $_SESSION['csrf_token'] ?? ''; ?>'
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Permissions updated successfully!');
                        bootstrap.Modal.getInstance(document.getElementById('permissionsModal')).hide();
                        location.reload();
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Failed to save permissions');
                });
        }

        function loadPermissions() {
            const url = '<?= BASE_URL ?>/api/get_position_permissions.php?position_id=' + <?php echo $user['position_id'] ?? 0; ?> + '&user_id=' + <?php echo $user['user_id']; ?>;

            // Optionally show a loading state first (though you have one in the HTML)
            document.getElementById('permissionsContainer').innerHTML = '<p class="text-muted"><i class="fas fa-spinner fa-spin"></i> Loading permissions...</p>';

            fetch(url)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    const container = document.getElementById('permissionsContainer');

                    if (data.success && data.all_permissions) {
                        let html = '<div class="permissions-list">';

                        data.all_permissions.forEach(perm => {
                            // Use current_permissions for an existing user (Edit mode)
                            const isGranted = data.current_permissions.includes(perm);

                            // Capitalize and replace underscore for display
                            const displayName = perm.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());

                            html += `
                            <div class="form-check mb-2">
                                <input class="form-check-input permission-checkbox" type="checkbox" 
                                    id="perm_${perm}" name="permissions[]" value="${perm}" ${isGranted ? 'checked' : ''}>
                                <label class="form-check-label" for="perm_${perm}">
                                    ${displayName}
                                </label>
                            </div>
                        `;
                        });

                        html += '</div>';
                        container.innerHTML = html;
                    } else {
                        container.innerHTML = '<p class="text-warning">Failed to load permissions list.</p>';
                    }
                })
                .catch(error => {
                    console.error('Error fetching permissions:', error);
                    document.getElementById('permissionsContainer').innerHTML = '<p class="text-danger">Error loading permissions</p>';
                });
        }

        //Event listener to trigger the function when the modal is opened
        document.addEventListener('DOMContentLoaded', function() {
            const permissionsModal = document.getElementById('permissionsModal');

            if (permissionsModal) {
                // Bootstrap event: 'show.bs.modal' fires immediately when the show instance method is called.
                permissionsModal.addEventListener('show.bs.modal', function() {
                    loadPermissions();
                });
            }
        });

        // Load permissions when modal is shown
        document.getElementById('permissionsModal')?.addEventListener('show.bs.modal', loadPermissions);
    <?php endif; ?>
</script>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>