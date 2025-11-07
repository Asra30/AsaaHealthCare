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

// Handle profile update
if ($_POST && isset($_POST['update_profile'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed. Please try again.';
    } else {
        $result = $doctorController->updateProfile($_SESSION['user_id'], $_POST);

        if ($result['success']) {
            $success = $result['message'];
        } else {
            $error = $result['message'];
        }
    }
}

// ============================================
// HANDLE PASSWORD UPDATE ✅ ADDED THIS
// ============================================
if ($_POST && isset($_POST['update_password'])) {

    // Debug: Log form submission
    error_log("🔐 Password form received for user: " . $_SESSION['user_id']);

    // Validate CSRF token
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $password_error = 'Security validation failed. Please try again.';
        error_log("❌ CSRF validation failed");
    } else {
        $current_password = trim($_POST['current_password'] ?? '');
        $new_password = trim($_POST['new_password'] ?? '');
        $confirm_password = trim($_POST['confirm_password'] ?? '');

        error_log("📝 Passwords provided - current: [" . (empty($current_password) ? 'EMPTY' : 'OK') . "], new: [" . (empty($new_password) ? 'EMPTY' : 'OK') . "], confirm: [" . (empty($confirm_password) ? 'EMPTY' : 'OK') . "]");

        // Validation checks
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $password_error = 'All password fields are required.';
            error_log("❌ Empty password fields");
        } elseif ($new_password !== $confirm_password) {
            $password_error = 'New passwords do not match.';
            error_log("❌ Passwords do not match");
        } elseif (strlen($new_password) < 8) {
            $password_error = 'Password must be at least 8 characters long.';
            error_log("❌ Password too short: " . strlen($new_password) . " characters");
        } else {
            error_log("✅ All validations passed, calling updatePassword method");

            // Call controller method
            $result = $doctorController->updatePassword(
                $_SESSION['user_id'],
                $current_password,
                $new_password
            );

            error_log("📊 updatePassword result: " . json_encode($result));

            if ($result['success']) {
                $password_success = $result['message'];
                error_log("✅ Password updated successfully");
                session_destroy();

                // Show a flash message and redirect after 3 seconds
                echo "<!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <meta http-equiv='refresh' content='3;url=" . BASE_URL . "/views/auth/login.php?password_changed=1'>
        <title>Password Changed</title>
        <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
    </head>
    <body class='d-flex justify-content-center align-items-center vh-100'>
        <div class='alert alert-success text-center' style='max-width:400px;'>
            <h5 class='fw-bold mb-2'>✅ Password Updated</h5>
            <p>Your password has been changed successfully.<br>
            Redirecting to login in <span id='countdown'>3</span> seconds...</p>
        </div>
        <script>
            let seconds = 3;
            const countdown = document.getElementById('countdown');
            setInterval(() => {
                seconds--;
                if (seconds > 0) countdown.textContent = seconds;
            }, 1000);
        </script>
    </body>
    </html>";
                exit();
            } else {
                $password_error = $result['message'];
                error_log("❌ Password update failed: " . $result['message']);
            }
        }
    }
}

// Get current profile data
try {
    global $db;

    // Get user basic info
    $stmt = $db->prepare("SELECT * FROM users WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);

    // Get doctor details
    $stmt = $db->prepare("SELECT dd.*, s.specialization_name 
                         FROM doctor_details dd 
                         LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id 
                         WHERE dd.user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $doctorData = $stmt->fetch(PDO::FETCH_ASSOC);

    // Get user profile info
    $stmt = $db->prepare("SELECT * FROM user_profiles WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $profileData = $stmt->fetch(PDO::FETCH_ASSOC);

    // Get all specializations for dropdown
    $stmt = $db->prepare("SELECT * FROM specializations ORDER BY specialization_name");
    $stmt->execute();
    $specializations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $error = 'Failed to load profile data';
    error_log("Doctor profile load error: " . $e->getMessage());
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    .password-toggle {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        cursor: pointer;
        color: var(--primary-color);
        font-size: 1rem;
        /* adjust size to match input text */
        transition: all 0.2s ease;
        z-index: 2;
    }

    .password-toggle:hover {
        color: #196872;
    }
</style>

<div class="container-fluid mt-4 fade-in">
    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2 class="mb-1 text-primary">
                        <i class="fas fa-user-md me-2"></i>
                        My Profile
                    </h2>
                    <p class="text-muted mb-0">Manage your professional information and credentials</p>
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

    <!-- Success/Error Messages -->
    <?php
    // Collect all possible messages into a single array
    $alerts = [];

    // Success messages
    if (!empty($success)) {
        $alerts[] = ['type' => 'success', 'icon' => 'check-circle', 'message' => $success];
    }
    if (!empty($password_success)) {
        $alerts[] = ['type' => 'success', 'icon' => 'check-circle', 'message' => '<strong>Success!</strong> ' . htmlspecialchars($password_success)];
    }

    // Error messages
    if (!empty($password_error)) {
        $alerts[] = ['type' => 'danger', 'icon' => 'exclamation-triangle', 'message' => '<strong>Error!</strong> ' . htmlspecialchars($password_error)];
    }
    if (!empty($error)) {
        $alerts[] = ['type' => 'danger', 'icon' => 'exclamation-triangle', 'message' => $error];
    }
    ?>

    <?php foreach ($alerts as $alert): ?>
        <div class="alert alert-<?= $alert['type'] ?> alert-dismissible fade show mb-3" role="alert">
            <i class="fas fa-<?= $alert['icon'] ?> me-2"></i>
            <?= $alert['message'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endforeach; ?>

    <!-- PROFILE UPDATE FORM -->
    <form method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">

        <div class="row">
            <!-- Basic Information -->
            <div class="col-lg-8 mb-4">
                <div class="card hover-lift">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-user me-2"></i>
                            Basic Information
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="first_name" class="form-label">First Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="first_name" name="first_name"
                                    value="<?= htmlspecialchars($userData['first_name'] ?? '') ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label for="last_name" class="form-label">Last Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="last_name" name="last_name"
                                    value="<?= htmlspecialchars($userData['last_name'] ?? '') ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label for="email" class="form-label">Email Address</label>
                                <input type="email" class="form-control" id="email" name="email"
                                    value="<?= htmlspecialchars($userData['email'] ?? '') ?>" readonly>
                                <div class="form-text">Email cannot be changed. Contact admin if needed.</div>
                            </div>

                            <div class="col-md-6">
                                <label for="mobile_number" class="form-label">Mobile Number <span class="text-danger">*</span></label>
                                <input type="tel" class="form-control" id="mobile_number" name="mobile_number"
                                    value="<?= htmlspecialchars($userData['mobile_number'] ?? '') ?>" required
                                    pattern="07[0-9]{8}" placeholder="07XXXXXXXX">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Profile Summary & Image -->
            <div class="col-lg-4 mb-4">
                <div class="card hover-lift">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-id-card me-2"></i>
                            Profile Summary
                        </h5>
                    </div>
                    <div class="card-body text-center">
                        <!-- Profile Image Upload -->
                        <div class="profile-image-container mb-4">
                            <div class="profile-image-preview" onclick="triggerImageUpload()">
                                <img src="<?= (!empty($profileData['profile_image']) && file_exists(dirname(__DIR__, 2) . '/' . $profileData['profile_image']))
                                                ? BASE_URL . '/' . htmlspecialchars($profileData['profile_image']) . '?v=' . time()
                                                : BASE_URL . '/uploads/profile_images/user-profile.jpg' ?>"
                                    alt="Profile Image" id="profileImagePreview">

                                <div class="profile-image-overlay">
                                    <i class="fas fa-camera"></i>
                                    <span>Change Photo</span>
                                </div>
                            </div>

                            <input type="file" id="profileImageInput" class="profile-image-input"
                                accept="image/jpeg,image/png,image/gif,image/webp"
                                onchange="uploadProfileImage(this)">
                        </div>

                        <h5 class="mb-1 text-primary">Dr. <?= htmlspecialchars(($userData['first_name'] ?? '') . ' ' . ($userData['last_name'] ?? '')) ?></h5>
                        <p class="text-muted mb-3"><?= htmlspecialchars($doctorData['specialization_name'] ?? 'General Medicine') ?></p>

                        <div class="row text-start g-2">
                            <div class="col-12">
                                <div class="d-flex justify-content-between align-items-center p-2 bg-light" style="border-radius: 8px;">
                                    <small class="text-muted">Doctor ID:</small>
                                    <span>#<?= $userData['user_id'] ?? 'N/A' ?></span>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="d-flex justify-content-between align-items-center p-2 bg-light" style="border-radius: 8px;">
                                    <small class="text-muted">Experience:</small>
                                    <span><?= $doctorData['experience_years'] ?? '0' ?> years</span>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="d-flex justify-content-between align-items-center p-2 bg-light" style="border-radius: 8px;">
                                    <small class="text-muted">Consultation Fee:</small>
                                    <span>LKR <?= number_format($doctorData['consultation_fee'] ?? 0, 2) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Professional Information -->
            <div class="col-lg-8 mb-4">
                <div class="card hover-lift">
                    <div class="card-header" style="background-color: #28a745; color: white;">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-stethoscope me-2"></i>
                            Professional Information
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="specialization_id" class="form-label">Specialization <span class="text-danger">*</span></label>
                                <select class="form-select" id="specialization_id" name="specialization_id" required>
                                    <option value="">Select Specialization</option>
                                    <?php foreach ($specializations as $spec): ?>
                                        <option value="<?= $spec['specialization_id'] ?>"
                                            <?= ($doctorData['specialization_id'] ?? '') == $spec['specialization_id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($spec['specialization_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label for="experience_years" class="form-label">Experience (Years)</label>
                                <input type="number" class="form-control" id="experience_years" name="experience_years"
                                    value="<?= htmlspecialchars($doctorData['experience_years'] ?? '') ?>" min="0" max="50">
                            </div>

                            <div class="col-md-3">
                                <label for="consultation_fee" class="form-label">Consultation Fee (LKR)</label>
                                <input type="number" class="form-control" id="consultation_fee" name="consultation_fee"
                                    value="<?= htmlspecialchars($doctorData['consultation_fee'] ?? '') ?>" min="0" step="0.01">
                            </div>

                            <div class="col-12">
                                <label for="qualifications" class="form-label">Qualifications & Certifications</label>
                                <textarea class="form-control" id="qualifications" name="qualifications" rows="3"
                                    placeholder="e.g., MBBS, MD, Fellowship details, Board certifications..."><?= htmlspecialchars($doctorData['qualifications'] ?? '') ?></textarea>
                            </div>

                            <div class="col-12">
                                <label for="bio" class="form-label">Professional Bio</label>
                                <textarea class="form-control" id="bio" name="bio" rows="4"
                                    placeholder="Brief description of your expertise, experience, and areas of interest..."><?= htmlspecialchars($doctorData['bio'] ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Schedule & Availability -->
            <div class="col-lg-4 mb-4">
                <div class="card hover-lift">
                    <div class="card-header" style="background-color: #17a2b8; color: white;">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-clock me-2"></i>
                            Schedule Settings
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Schedule Management</strong><br>
                            Contact administration to set up your consultation hours, availability, and time slots.
                        </div>

                        <div class="d-grid">
                            <button type="button" class="btn btn-outline-info" onclick="alert('Contact admin for schedule changes')">
                                <i class="fas fa-calendar-cog me-2"></i>
                                Request Schedule Change
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Buttons for Profile -->
        <div class="row mb-4">
            <div class="col-12">
                <button type="button" class="btn btn-outline-secondary me-2 hover-lift" onclick="resetForm()">
                    <i class="fas fa-undo me-2"></i>
                    Reset Changes
                </button>
                <button type="submit" name="update_profile" class="btn btn-primary hover-lift">
                    <i class="fas fa-save me-2"></i>
                    Update Profile
                </button>
            </div>
        </div>
    </form>
</div>


<!-- ============================================ -->
<!-- SEPARATE FORM FOR PASSWORD CHANGE ✅ NEW  -->
<!-- ============================================ -->

<!-- Password Change Success/Error Messages -->

<!-- Password Change Form -->
<div class="row justify-content-center">
    <div class="col-lg-6 col-md-8 col-12">
        <div class="card shadow-sm border-0" style="border-radius:12px; overflow:hidden;">

            <!-- Header -->
            <div class="card-header"
                style="background:linear-gradient(135deg,#207d87,#17a2b8); color:#fff; padding:1rem 1.25rem;">
                <h5 class="card-title mb-0 fw-bold" style="font-size:1.05rem;">
                    <i class="fas fa-lock me-2"></i> Change Password
                </h5>
            </div>

            <!-- Body -->
            <div class="card-body p-4">
                <form method="POST" action="" id="passwordChangeForm">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <input type="hidden" name="update_password" value="1">

                    <!-- Current Password -->
                    <div class="mb-3">
                        <label for="current_password" class="form-label fw-semibold">
                            Current Password <span class="text-danger">*</span>
                        </label>
                        <div class="position-relative">
                            <input type="password" class="form-control pe-5" id="current_password"
                                name="current_password" placeholder="Enter your current password" required
                                style="border-radius:8px;">
                            <i class="fas fa-eye password-toggle"
                                onclick="togglePasswordVisibility('current_password', this)"
                                title="Show Password"></i>
                        </div>
                    </div>

                    <!-- New Password -->
                    <div class="mb-3">
                        <label for="new_password" class="form-label fw-semibold">
                            New Password <span class="text-danger">*</span>
                        </label>
                        <div class="position-relative">
                            <input type="password" class="form-control pe-5" id="new_password"
                                name="new_password" placeholder="Enter new password" minlength="8" required
                                style="border-radius:8px;">
                            <i class="fas fa-eye password-toggle"
                                onclick="togglePasswordVisibility('new_password', this)"
                                title="Show Password"></i>
                        </div>
                        <small class="text-muted">
                            <i class="fas fa-info-circle me-1"></i> Minimum 8 characters long
                        </small>
                    </div>

                    <!-- Confirm Password -->
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label fw-semibold">
                            Confirm Password <span class="text-danger">*</span>
                        </label>
                        <div class="position-relative">
                            <input type="password" class="form-control pe-5" id="confirm_password"
                                name="confirm_password" placeholder="Confirm new password" minlength="8" required
                                style="border-radius:8px;">
                            <i class="fas fa-eye password-toggle"
                                onclick="togglePasswordVisibility('confirm_password', this)"
                                title="Show Password"></i>
                        </div>
                    </div>

                    <!-- Password Requirements -->
                    <div class="alert alert-info mb-3" role="alert" style="border-radius:8px;">
                        <h6 class="alert-heading fw-bold mb-2">
                            <i class="fas fa-lock me-2"></i> Password Requirements
                        </h6>
                        <ul class="mb-0 ps-3 small">
                            <li>Minimum 8 characters long</li>
                            <li>Both passwords must match</li>
                            <li>Current password must be correct</li>
                        </ul>
                    </div>

                    <!-- Buttons -->
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary px-4" style="border-radius:8px; background:#6f42c1; border:none;">
                            <i class="fas fa-save me-2"></i> Update Password
                        </button>
                        <button type="reset" class="btn btn-outline-secondary px-4" style="border-radius:8px;">
                            <i class="fas fa-undo me-2"></i> Clear
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

</div>

<script>
    // Profile Image Upload Functions (same as patient)
    function triggerImageUpload() {
        document.getElementById('profileImageInput').click();
    }

    function uploadProfileImage(input) {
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
            formData.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);

            // Upload via AJAX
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
                    input.value = ''; // Reset input
                });
        }
    }

    function resetForm() {
        if (confirm('Are you sure you want to reset all changes? This will reload the page with original values.')) {
            location.reload();
        }
    }

    // Form validation
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.querySelector('form');
        const mobileInput = document.getElementById('mobile_number');

        // Mobile number validation
        mobileInput.addEventListener('input', function() {
            const pattern = /^07[0-9]{8}$/;
            if (this.value && !pattern.test(this.value)) {
                this.setCustomValidity('Please enter a valid mobile number (07XXXXXXXX)');
            } else {
                this.setCustomValidity('');
            }
        });
    });


    function togglePasswordVisibility(inputId, icon) {
        const passwordInput = document.getElementById(inputId);

        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            icon.classList.replace('fa-eye', 'fa-eye-slash');
            icon.title = 'Hide Password';
        } else {
            passwordInput.type = 'password';
            icon.classList.replace('fa-eye-slash', 'fa-eye');
            icon.title = 'Show Password';
        }

        // Small bounce animation
        icon.style.transform = 'translateY(-50%) scale(0.9)';
        setTimeout(() => {
            icon.style.transform = 'translateY(-50%) scale(1)';
        }, 150);
    }

    // Password Change Form Validation
    document.getElementById('passwordChangeForm')?.addEventListener('submit', function(e) {
        const currentPassword = document.getElementById('current_password').value;
        const newPassword = document.getElementById('new_password').value;
        const confirmPassword = document.getElementById('confirm_password').value;

        if (!validatePasswordChange(currentPassword, newPassword, confirmPassword)) {
            e.preventDefault();
            return false;
        }
    });

    function validatePasswordChange(current, newPass, confirm) {
        if (newPass !== confirm) {
            alert('❌ New passwords do not match. Please try again.');
            return false;
        }

        if (newPass.length < 8) {
            alert('❌ Password must be at least 8 characters long.');
            return false;
        }

        if (current === newPass) {
            alert('⚠️ New password must be different from current password.');
            return false;
        }

        return true;
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>