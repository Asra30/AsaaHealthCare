<?php

/**
 * staff_profile.php - Staff Profile Management Page
 *
 * This file handles staff profile viewing, basic information updates,
 * profile image upload (now handled by AJAX to profile_image_handler.php),
 * and password change.
 *
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/permissionManager.php';

// Check authentication and role
requireLogin();

if ($_SESSION['user_role'] !== 'staff' && $_SESSION['user_role'] !== 'admin') {
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];

$profile_error = $profile_success = '';
$password_error = $password_success = '';
$user = [];


// =========================================================================
// 1. FIX: CSRF Token Initialization (Added for form rendering)
// =========================================================================
// Ensure session is started and a CSRF token exists for form security.
// Assuming requireLogin() or config.php initiates the session.
if (empty($_SESSION['csrf_token'])) {
    // Note: bin2hex(random_bytes(32)) requires PHP 7+
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); 
}
$csrfToken = $_SESSION['csrf_token']; // Assign the token to the variable used in HTML
// =========================================================================


// =========================================================================
// 2. Handle Profile Information Update (Basic Info & Image)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    // Check CSRF token for profile update form
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $profile_error = 'Security validation failed. Please try again.';
    } else {
        // Sanitize and validate input
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $mobile_number = trim($_POST['mobile_number'] ?? '');
        $nic = trim($_POST['nic'] ?? '');
        $gender = trim($_POST['gender'] ?? '');
        $date_of_birth = trim($_POST['date_of_birth'] ?? null);
        $address_line_1 = trim($_POST['address_line_1'] ?? '');
        $address_line_2 = trim($_POST['address_line_2'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $postal_code = trim($_POST['postal_code'] ?? '');
        
        // $new_profile_image_path is handled by AJAX, but we need its current value for the profile update query
        $new_profile_image_path = $_POST['current_profile_image'] ?? '';


        if (empty($first_name) || empty($last_name) || empty($mobile_number) || empty($nic) || empty($gender)) {
            $profile_error = 'Please fill in all required personal information fields.';
        }

        if (empty($profile_error)) {
            $db->beginTransaction();
            try {
                // The image upload logic has been removed here as requested, 
                // and is now handled by profile_image_handler.php via AJAX.

                // 2.1. Update 'users' table
                $user_update_query = "
                    UPDATE users SET
                        first_name = :first_name,
                        last_name = :last_name,
                        mobile_number = :mobile_number,
                        nic = :nic,
                        gender = :gender
                    WHERE user_id = :user_id
                ";
                $user_update_stmt = $db->prepare($user_update_query);
                $user_update_stmt->execute([
                    ':first_name' => $first_name,
                    ':last_name' => $last_name,
                    ':mobile_number' => $mobile_number,
                    ':nic' => $nic,
                    ':gender' => $gender,
                    ':user_id' => $user_id
                ]);

                // 2.2. Prepare data for 'user_profiles' UPSERT (Update or Insert)
                $profile_data = [
                    ':user_id' => $user_id,
                    // Use the current_profile_image hidden field value, updated by AJAX after a successful upload
                    ':profile_image' => $new_profile_image_path, 
                    ':date_of_birth' => $date_of_birth ?: null,
                    ':address_line_1' => $address_line_1 ?: null,
                    ':address_line_2' => $address_line_2 ?: null,
                    ':city' => $city ?: null,
                    ':postal_code' => $postal_code ?: null,
                ];

                // Check if a profile row exists
                $profile_exists_query = "SELECT user_id FROM user_profiles WHERE user_id = :user_id";
                $profile_exists_stmt = $db->prepare($profile_exists_query);
                $profile_exists_stmt->execute([':user_id' => $user_id]);
                $profile_exists = $profile_exists_stmt->fetch(PDO::FETCH_ASSOC);

                if ($profile_exists) {
                    // UPDATE existing profile
                    $profile_update_query = "
                        UPDATE user_profiles SET
                            profile_image = :profile_image,
                            date_of_birth = :date_of_birth,
                            address_line_1 = :address_line_1,
                            address_line_2 = :address_line_2,
                            city = :city,
                            postal_code = :postal_code
                        WHERE user_id = :user_id
                    ";
                    $profile_update_stmt = $db->prepare($profile_update_query);
                    $profile_update_stmt->execute($profile_data);
                } else {
                    // INSERT new profile
                    // Note: Inserting profile_image here as well, although usually updated via AJAX/separate logic
                    $profile_insert_query = "
                        INSERT INTO user_profiles (
                            user_id, profile_image, date_of_birth, address_line_1, address_line_2, city, postal_code
                        ) VALUES (
                            :user_id, :profile_image, :date_of_birth, :address_line_1, :address_line_2, :city, :postal_code
                        )
                    ";
                    $profile_insert_stmt = $db->prepare($profile_insert_query);
                    $profile_insert_stmt->execute($profile_data);
                }

                $db->commit();
                $profile_success = 'Profile updated successfully!';
                $_SESSION['user_name'] = $first_name . ' ' . $last_name; // Update session name
                // To display updated data, we fetch again later.

            } catch (Exception $e) {
                $db->rollBack();
                $profile_error = 'Database error or file upload failed: ' . $e->getMessage();
            }
        }
    }
}


// =========================================================================
// 3. Handle Password Update
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_password'])) {
    // Check CSRF token for password update form
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $password_error = 'Security validation failed. Please try again.';
    } else {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $password_error = 'All password fields are required.';
        } elseif ($new_password !== $confirm_password) {
            $password_error = 'New password and confirmation do not match.';
        } elseif (strlen($new_password) < 8) {
            $password_error = 'New password must be at least 8 characters long.';
        } elseif ($current_password === $new_password) {
            $password_error = 'New password cannot be the same as the current password.';
        } else {
            try {
                // 3.1. Fetch current password hash
                $query = "SELECT password_hash FROM users WHERE user_id = :user_id";
                $stmt = $db->prepare($query);
                $stmt->execute([':user_id' => $user_id]);
                $user_row = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user_row && password_verify($current_password, $user_row['password_hash'])) {
                    // 3.2. Update password hash
                    $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT, ['cost' => 12]);
                    $update_query = "UPDATE users SET password_hash = :password_hash WHERE user_id = :user_id";
                    $update_stmt = $db->prepare($update_query);
                    $update_stmt->execute([
                        ':password_hash' => $new_password_hash,
                        ':user_id' => $user_id
                    ]);

                    $password_success = 'Password updated successfully! You will need to log in again next session.';
                } else {
                    $password_error = 'Incorrect current password.';
                }
            } catch (Exception $e) {
                $password_error = 'Error updating password: ' . $e->getMessage();
            }
        }
    }
}


// =========================================================================
// 4. Fetch Current User Data (for initial form display)
// =========================================================================

$fetch_query = "
    SELECT
        u.user_id, u.first_name, u.last_name, u.email, u.mobile_number, u.nic, u.gender,
        r.role_name, sp.position_name,
        up.profile_image, up.date_of_birth, up.address_line_1, up.address_line_2, up.city, up.postal_code
    FROM
        users u
    JOIN
        roles r ON u.role_id = r.role_id
    LEFT JOIN
        user_profiles up ON u.user_id = up.user_id
    LEFT JOIN
        staff_positions sp ON u.position_id = sp.position_id
    WHERE
        u.user_id = :user_id
";

try {
    $stmt = $db->prepare($fetch_query);
    $stmt->execute([':user_id' => $user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        session_destroy();
        header('Location: ' . BASE_URL . '/views/auth/login.php');
        exit;
    }

    // Set default values for form fields if they are null
    $user['profile_image'] = $user['profile_image'] ?? 'uploads/profile/default_profile.png';
} catch (Exception $e) {
    $profile_error = 'Error fetching user data: ' . $e->getMessage();
}

// =========================================================================
// 5. HTML Form Display
// =========================================================================

// Include the project header file
require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    .bg-teal {
        background-color: #008080 !important;
        /* Standard Teal */
    }

    .text-teal {
        color: #008080 !important;
    }

    .profile-image-preview {
        position: relative;
        width: 120px;
        height: 120px;
        border-radius: 50%;
        overflow: hidden;
        cursor: pointer;
    }

    img {
        width: 110%;
        height: 110%;
        border: #00b233ff 3px solid;
        border-radius: 50%;
        object-fit: cover;
        box-shadow: #000 0px 0px 3px;
    }


    .btn-teal {
        background-color: #008080;
        border-color: #008080;
        color: white;
    }

    .btn-teal:hover {
        background-color: #006666;
        border-color: #006666;
        color: white;
    }

    .btn-outline-teal {
        color: #008080;
        border-color: #008080;
    }

    .btn-outline-teal:hover {
        background-color: #008080;
        color: white;
    }

    /* Styles for password toggle */
    .password-toggle {
        position: absolute;
        top: 65%;
        right: 15px;
        transform: translateY(-50%);
        cursor: pointer;
        color: #6c757d;
        transition: all 0.15s ease-in-out;
    }

    .password-toggle:hover {
        color: #000;
    }
</style>

<div class="container my-3">
    <h2 class="mb-3">Staff Profile: <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></h2>
    <h5 class="text-muted mb-3">Position - <?= htmlspecialchars($user['position_name'] ?? 'N/A') ?></h5>
    <hr>

    <div class="row">
        <div class="col-lg-8">
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-teal text-white">
                    <h5 class="mb-0">Basic Information & Contact</h5>
                </div>
                <div class="card-body">
                    <?php if ($profile_success) : ?>
                        <div class="alert alert-success"><?= htmlspecialchars($profile_success) ?></div>
                    <?php endif; ?>
                    <?php if ($profile_error) : ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($profile_error) ?></div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                        <input type="hidden" name="update_profile" value="1">
                        <input type="hidden" name="current_profile_image" value="<?= htmlspecialchars($user['profile_image'] ?? '') ?>">

                        <div class="row mb-4">
                            <div class="col-md-3 text-center">
                                <div class="profile-image-container mb-4">
                                    <div class="profile-image-preview" onclick="triggerImageUpload()">
                                        <?php
                                        $imageUrl = !empty($user['profile_image'])
                                            ? BASE_URL . '/' . htmlspecialchars($user['profile_image']) . '?v=' . time()
                                            : BASE_URL . '/uploads/profile_images/user-profile.jpg';
                                        ?>
                                        <img src="<?= $imageUrl ?>"
                                            alt="Profile Image"
                                            id="profileImagePreview"
                                            class="profile-img">

                                        <div class="profile-image-overlay">
                                            <i class="fas fa-camera"></i>
                                            <span>Change Photo</span>
                                        </div>
                                    </div>

                                    <input type="file" id="profileImageInput" class="profile-image-input"
                                        accept="image/jpeg,image/png,image/gif,image/webp"
                                        onchange="uploadProfileImage(this)" hidden>
                                </div>
                            </div>
                            <div class="col-md-9">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="first_name" class="form-label">First Name *</label>
                                        <input type="text" class="form-control" id="first_name" name="first_name" value="<?= htmlspecialchars($user['first_name'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="last_name" class="form-label">Last Name *</label>
                                        <input type="text" class="form-control" id="last_name" name="last_name" value="<?= htmlspecialchars($user['last_name'] ?? '') ?>" required>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="email" class="form-label">Email (Login ID)</label>
                                        <input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>" disabled>
                                        <small class="text-muted">Email is read-only.</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="mobile_number" class="form-label">Mobile Number *</label>
                                        <input type="text" class="form-control" id="mobile_number" name="mobile_number" value="<?= htmlspecialchars($user['mobile_number'] ?? '') ?>" required>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="nic" class="form-label">NIC *</label>
                                <input type="text" class="form-control" id="nic" name="nic" value="<?= htmlspecialchars($user['nic'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="gender" class="form-label">Gender *</label>
                                <select class="form-select" id="gender" name="gender" required>
                                    <option value="">Select Gender</option>
                                    <option value="Male" <?= (($user['gender'] ?? '') === 'Male') ? 'selected' : '' ?>>Male</option>
                                    <option value="Female" <?= (($user['gender'] ?? '') === 'Female') ? 'selected' : '' ?>>Female</option>
                                    <option value="Other" <?= (($user['gender'] ?? '') === 'Other') ? 'selected' : '' ?>>Other</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="date_of_birth" class="form-label">Date of Birth</label>
                                <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" value="<?= htmlspecialchars($user['date_of_birth'] ?? '') ?>">
                            </div>
                        </div>

                        <h6 class="mt-3 mb-3 text-teal">Address Information</h6>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="address_line_1" class="form-label">Address Line 1</label>
                                <input type="text" class="form-control" id="address_line_1" name="address_line_1" value="<?= htmlspecialchars($user['address_line_1'] ?? '') ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="address_line_2" class="form-label">Address Line 2</label>
                                <input type="text" class="form-control" id="address_line_2" name="address_line_2" value="<?= htmlspecialchars($user['address_line_2'] ?? '') ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="city" class="form-label">City</label>
                                <input type="text" class="form-control" id="city" name="city" value="<?= htmlspecialchars($user['city'] ?? '') ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="postal_code" class="form-label">Postal Code</label>
                                <input type="text" class="form-control" id="postal_code" name="postal_code" value="<?= htmlspecialchars($user['postal_code'] ?? '') ?>">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-teal mt-3"><i class="fas fa-save"></i> Save Profile</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-teal text-white">
                    <h5 class="mb-0">Update Password</h5>
                </div>
                <div class="card-body">
                    <?php if ($password_success) : ?>
                        <div class="alert alert-success"><?= htmlspecialchars($password_success) ?></div>
                    <?php endif; ?>
                    <?php if ($password_error) : ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($password_error) ?></div>
                    <?php endif; ?>
                    <form id="passwordChangeForm" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                        <input type="hidden" name="update_password" value="1">

                        <div class="mb-3 position-relative">
                            <label for="current_password" class="form-label">Current Password *</label>
                            <input type="password" class="form-control" id="current_password" name="current_password" required>
                            <i class="fas fa-eye-slash password-toggle" onclick="togglePasswordVisibility('current_password', this)" title="Show Password"></i>
                        </div>
                        <div class="mb-3 position-relative">
                            <label for="new_password" class="form-label">New Password *</label>
                            <input type="password" class="form-control" id="new_password" name="new_password" required minlength="8">
                            <i class="fas fa-eye-slash password-toggle" onclick="togglePasswordVisibility('new_password', this)" title="Show Password"></i>
                        </div>
                        <div class="mb-3 position-relative">
                            <label for="confirm_password" class="form-label">Confirm New Password *</label>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required minlength="8">
                            <i class="fas fa-eye-slash password-toggle" onclick="togglePasswordVisibility('confirm_password', this)" title="Show Password"></i>
                        </div>
                        <button type="submit" class="btn btn-teal w-100"><i class="fas fa-key"></i> Change Password</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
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
            // Ensure the CSRF token is sent with the AJAX request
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
                        
                        // IMPORTANT: Update the hidden field so the main profile update knows the new path
                        document.querySelector('input[name="current_profile_image"]').value = data.image_path;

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

    // Password visibility toggle function
    function togglePasswordVisibility(id, icon) {
        const input = document.getElementById(id);

        if (input.type === 'password') {
            input.type = 'text';
            icon.classList.replace('fa-eye-slash', 'fa-eye');
            icon.title = 'Hide Password';
        } else {
            input.type = 'password';
            icon.classList.replace('fa-eye', 'fa-eye-slash');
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

<?php
// Include the project footer file
require_once __DIR__ . '/../../includes/footer.php';
?>