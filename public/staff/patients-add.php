<?php

/**
 * patients-add.php - Add New Patient (AJAX Version with Client-Side Validation)
 * * Creates new patient via AJAX, generates password on client, shows credentials in modal.
 * Access: Admin & Staff
 * Location: C:\xampp\htdocs\asaa_healthcare\public\staff\patients-add.php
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
$canViewPatients = PermissionManager::hasPermission($_SESSION['user_id'], 'register_patients');

if (!$isAdmin && (!$isStaff || !$canViewPatients)) {
    $_SESSION['error'] = 'Access denied. You do not have permission to register patients.';
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}


$pageTitle = 'Add New Patient';
require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    .add-container {
        background-color: #f8f9fa;
        min-height: calc(100vh - 120px);
        padding: 2rem 0;
    }

    .add-card {
        background: white;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
        max-width: 700px;
        margin: 0 auto;
        padding: 2rem;
        border-left: 4px solid #28a745;
    }

    .add-card h3 {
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

    /* (Alert styles remain the same) */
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

    .alert ul {
        margin: 0;
        padding-left: 1.5rem;
    }

    .alert-danger ul {
        margin-top: 10px;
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

    .btn-create,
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

    .btn-create {
        background: #28a745;
        color: white;
    }

    .btn-create:hover {
        background: #218838;
        transform: translateY(-2px);
    }

    .btn-create:disabled {
        background: #6c757d;
        cursor: not-allowed;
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

    .info-text {
        font-size: 0.85rem;
        color: #6c757d;
        margin-top: 0.3rem;
    }

    .section-divider {
        margin: 2rem 0;
        padding: 1rem 0;
        border-bottom: 2px solid #e9ecef;
    }

    .section-title {
        color: #207d87;
        font-weight: 600;
        font-size: 1rem;
        margin-bottom: 1rem;
    }

    @media (max-width: 768px) {
        .form-row {
            grid-template-columns: 1fr;
        }

        .add-card {
            margin: 1rem;
            padding: 1.5rem;
        }

        .form-actions {
            flex-direction: column;
        }

        .btn-create,
        .btn-cancel,
        .btn-back {
            width: 100%;
            justify-content: center;
        }
    }
</style>

<div class="add-container">
    <div class="container-fluid px-4">
        <div class="mb-3">
            <a href="<?= BASE_URL ?>/public/staff/patients.php" class="btn-back">
                <i class="fas fa-arrow-left"></i> Back to Patients
            </a>
        </div>

        <div class="add-card">
            <h3><i class="fas fa-user-plus"></i> Add New Patient</h3>

            <!-- Error container for AJAX & Frontend Errors -->
            <div id="errorContainer" style="display: none;"></div>

            <form id="addPatientForm">
                <!-- CSRF Token for AJAX -->
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">

                <!-- Personal Information Section -->
                <div class="section-title"><i class="fas fa-user"></i> Personal Information</div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="first_name">First Name <span class="required">*</span></label>
                        <input type="text" id="first_name" name="first_name" required>
                    </div>
                    <div class="form-group">
                        <label for="last_name">Last Name <span class="required">*</span></label>
                        <input type="text" id="last_name" name="last_name" required>
                    </div>
                </div>
                <div class="form-group">
                    <label for="nic">NIC (National ID) <span class="required">*</span></label>
                    <input type="text" id="nic" name="nic" required>
                </div>

                <!-- Contact Information Section -->
                <div class="section-divider"></div>
                <div class="section-title"><i class="fas fa-phone"></i> Contact Information</div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="email">Email <span class="required">*</span></label>
                        <input type="email" id="email" name="email" required>
                        <div class="info-text">Patient will receive login credentials at this email</div>
                    </div>
                    <div class="form-group">
                        <label for="mobile_number">Phone Number <span class="required">*</span></label>
                        <input type="tel" id="mobile_number" name="mobile_number" required>
                    </div>
                </div>

                <!-- Medical Profile Section -->
                <div class="section-divider"></div>
                <div class="section-title"><i class="fas fa-heartbeat"></i> Medical Profile</div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="date_of_birth">Date of Birth</label>
                        <input type="date" id="date_of_birth" name="date_of_birth">
                    </div>
                    <div class="form-group">
                        <label for="blood_group">Blood Group</label>
                        <select id="blood_group" name="blood_group">
                            <option value="">-- Select Blood Group --</option>
                            <option value="O+">O+</option>
                            <option value="O-">O-</option>
                            <option value="A+">A+</option>
                            <option value="A-">A-</option>
                            <option value="B+">B+</option>
                            <option value="B-">B-</option>
                            <option value="AB+">AB+</option>
                            <option value="AB-">AB-</option>
                        </select>
                    </div>
                </div>

                <!-- Gender -->
                <div class="form-group">
                    <label for="gender">Gender <span class="required">*</span><label>
                            <select id="gender" name="gender" required>
                                <option value="">-- Select Gender --</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Other">Other</option>
                            </select>
                </div>

                <!-- Address Section -->
                <div class="section-divider"></div>
                <div class="section-title"><i class="fas fa-map-marker-alt"></i> Address</div>
                <div class="form-group">
                    <label for="address_line_1">Address Line 1</label>
                    <input type="text" id="address_line_1" name="address_line_1" placeholder="Street Address">
                </div>
                <div class="form-group">
                    <label for="address_line_2">Address Line 2</label>
                    <input type="text" id="address_line_2" name="address_line_2" placeholder="Apartment, suite, etc. (Optional)">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="city">City</label>
                        <input type="text" id="city" name="city">
                    </div>
                    <div class="form-group">
                        <label for="postal_code">Postal Code</label>
                        <input type="text" id="postal_code" name="postal_code">
                    </div>
                </div>


                <!-- Form Actions -->
                <div class="form-actions">
                    <button type="submit" class="btn-create" id="createBtn">
                        <i class="fas fa-user-plus"></i> Create Patient Account
                    </button>
                    <a href="<?= BASE_URL ?>/public/staff/patients.php" class="btn-cancel">
                        <i class="fas fa-times"></i> Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- NEW: Credentials Modal -->
<div class="modal fade" id="credentialsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-user-check"></i> Patient Account Created</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted">A new patient account has been successfully created. Please provide them with these temporary login details.</p>
                <div class="alert alert-warning">
                    <i class="fas fa-info-circle"></i> This password will only be shown once.
                </div>
                <div id="passwordResult">
                    <div class="form-group">
                        <label>Email / Username</label>
                        <input type="text" class="form-control" id="generatedEmail" readonly>
                    </div>
                    <div class="form-group">
                        <label>Temporary Password</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="generatedPassword" readonly>
                            <button type="button" class="btn btn-outline-secondary" onclick="copyPassword()">
                                <i class="fas fa-copy"></i> Copy
                            </button>
                        </div>
                    </div>
                    <small class="text-success mt-2" id="copyMessage" style="display: none;">
                        <i class="fas fa-check-circle"></i> Copied to clipboard!
                    </small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <a href="#" id="viewProfileBtn" class="btn btn-primary">
                    <i class="fas fa-user"></i> View Profile
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Loading Spinner Overlay -->
<div id="loadingOverlay" class="d-none" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); display: none; align-items: center; justify-content: center; z-index: 9999;">
    <div class="text-center">
        <div class="spinner-border text-primary" role="status" style="width: 4rem; height: 4rem;">
            <span class="visually-hidden">Loading...</span>
        </div>
        <p class="text-white mt-3"><strong>Processing...</strong></p>
    </div>
</div>


<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

<script>
    // --- SPINNER ---
    function showSpinner() {
        const overlay = document.getElementById('loadingOverlay');
        overlay.classList.remove('d-none');
        overlay.style.display = 'flex';
    }

    function hideSpinner() {
        const overlay = document.getElementById('loadingOverlay');
        overlay.classList.add('d-none');
        overlay.style.display = 'none';
    }

    // --- FORM VALIDATION (Client-side) ---
    function validateForm(form) {
        const errors = [];

        // Helper to get trimmed value
        const getVal = (name) => form.elements[name].value.trim();

        // 1. Required Fields
        if (getVal('first_name') === '') {
            errors.push('First Name is required.');
        }
        if (getVal('last_name') === '') {
            errors.push('Last Name is required.');
        }
        const email = getVal('email');
        if (email === '') {
            errors.push('Email is required.');
        }

        // 2. Email Format
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (email !== '' && !emailRegex.test(email)) {
            errors.push('Please enter a valid email address.');
        }

        // 3. Date of Birth Check (Must be in the past)
        const dob = getVal('date_of_birth');
        if (dob !== '') {
            const dobDate = new Date(dob);
            const today = new Date();
            // Reset time part for accurate date comparison
            today.setHours(0, 0, 0, 0);

            if (dobDate >= today) {
                errors.push('Date of Birth cannot be today or in the future.');
            }
        }

        // Display errors if any
        const errorContainer = document.getElementById('errorContainer');
        if (errors.length > 0) {
            let errorHtml = '<div class="alert alert-danger"><strong><i class="fas fa-exclamation-circle"></i> Frontend Validation Error(s):</strong><ul>';
            errors.forEach(msg => {
                errorHtml += `<li>${msg}</li>`;
            });
            errorHtml += '</ul></div>';
            errorContainer.innerHTML = errorHtml;
            errorContainer.style.display = 'block';
            return false; // Validation failed
        } else {
            errorContainer.style.display = 'none';
            return true; // Validation passed
        }
    }


    // --- PASSWORD GENERATION (Client-side) ---
    function generatePassword() {
        // This logic is copied from your generate_password.php utility
        const length = 12;
        const charset = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()_-+=[]{}|:;<>?,.";

        // Ensure at least one of each type
        let password = "";
        password += "ABCDEFGHIJKLMNOPQRSTUVWXYZ".charAt(Math.floor(Math.random() * 26));
        password += "abcdefghijklmnopqrstuvwxyz".charAt(Math.floor(Math.random() * 26));
        password += "0123456789".charAt(Math.floor(Math.random() * 10));
        password += "!@#$%^&*".charAt(Math.floor(Math.random() * 8));

        // Fill the rest
        for (let i = 4; i < length; i++) {
            password += charset.charAt(Math.floor(Math.random() * charset.length));
        }

        // Simple shuffle
        return password.split('').sort(() => 0.5 - Math.random()).join('');
    }

    // --- FORM SUBMISSION ---
    document.getElementById('addPatientForm').addEventListener('submit', async function(e) {
        e.preventDefault();
        const form = this;
        const createBtn = document.getElementById('createBtn');
        const errorContainer = document.getElementById('errorContainer');

        // 1. Run client-side validation first
        if (!validateForm(form)) {
            return; // Stop submission if validation fails
        }

        createBtn.disabled = true;
        createBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Creating...';
        showSpinner();
        errorContainer.style.display = 'none';

        // 2. Generate the password on the client
        const newPassword = generatePassword();

        // 3. Get form data
        const formData = new FormData(form);

        // 4. Add the plain-text password to the form data
        formData.append('password', newPassword);

        try {
            const response = await fetch('<?= BASE_URL ?>/api/patient_create_handler.php', {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                // Show the credentials modal
                document.getElementById('generatedEmail').value = formData.get('email');
                document.getElementById('generatedPassword').value = newPassword;

                // Set the "View Profile" button link
                document.getElementById('viewProfileBtn').href = `<?= BASE_URL ?>/public/staff/patients-view.php?id=${result.user_id}`;

                const modal = new bootstrap.Modal(document.getElementById('credentialsModal'));
                modal.show();

                // Reset the form
                document.getElementById('addPatientForm').reset();
            } else {
                // Show validation errors from the server
                let errorHtml = '<div class="alert alert-danger"><strong><i class="fas fa-exclamation-circle"></i> Server Error:</strong><ul>';
                if (Array.isArray(result.message)) {
                    result.message.forEach(msg => {
                        errorHtml += `<li>${msg}</li>`;
                    });
                } else {
                    errorHtml += `<li>${result.message}</li>`;
                }
                errorHtml += '</ul></div>';
                errorContainer.innerHTML = errorHtml;
                errorContainer.style.display = 'block';
            }
        } catch (error) {
            console.error('Error:', error);
            errorContainer.innerHTML = '<div class="alert alert-danger">A network error occurred. Please try again.</div>';
            errorContainer.style.display = 'block';
        } finally {
            createBtn.disabled = false;
            createBtn.innerHTML = '<i class="fas fa-user-plus"></i> Create Patient Account';
            hideSpinner();
        }
    });

    // --- MODAL HELPERS ---
    function copyPassword() {
        const passwordField = document.getElementById('generatedPassword');
        passwordField.select();
        passwordField.setSelectionRange(0, 99999); // For mobile

        // Use modern clipboard API
        navigator.clipboard.writeText(passwordField.value).then(() => {
            const msg = document.getElementById('copyMessage');
            msg.style.display = 'inline';
            setTimeout(() => {
                msg.style.display = 'none';
            }, 2000);
        }).catch(err => {
            console.error('Failed to copy: ', err);
            // Fallback for environments where clipboard API fails
            // document.execCommand('copy') is generally unreliable in sandboxed environments, so we rely on the user copying manually
            const copyMsg = document.createElement('div');
            copyMsg.textContent = 'Failed to copy. Please copy the password manually.';
            copyMsg.className = 'alert alert-danger mt-2';
            document.getElementById('passwordResult').appendChild(copyMsg);
            setTimeout(() => {
                copyMsg.remove();
            }, 3000);
        });
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>