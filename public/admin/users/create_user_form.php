<?php

/**
 * create_user_form.php - UPDATED WITH CORRECT API PATH & DOCTOR FIELDS
 * * HTML Form for User Creation with Header & Footer
 * Location: /public/admin/users/create_user_form.php
 */

session_start();
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/database.php';

// Check authorization
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: /asaa_healthcare/public/login.php');
    exit;
}

$database = new Database();
$db = $database->getConnection();

// Get roles
$rolesQuery = "SELECT role_id, role_name FROM roles WHERE is_system_role = 1 ORDER BY role_name";
$rolesStmt = $db->prepare($rolesQuery);
$rolesStmt->execute();
$roles = $rolesStmt->fetchAll(PDO::FETCH_ASSOC);

// Get positions (for staff role)
$positionsQuery = "SELECT position_id, position_name, department FROM staff_positions ORDER BY position_name";
$positionsStmt = $db->prepare($positionsQuery);
$positionsStmt->execute();
$positions = $positionsStmt->fetchAll(PDO::FETCH_ASSOC);

// ** NEW: Get specializations (for doctor role) **
$specializationsQuery = "SELECT specialization_id, specialization_name FROM specializations ORDER BY specialization_name";
$specializationsStmt = $db->prepare($specializationsQuery);
$specializationsStmt->execute();
$specializations = $specializationsStmt->fetchAll(PDO::FETCH_ASSOC);


// Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

// Include header
require_once __DIR__ . '/../../../includes/header.php';
?>

<style>
    .form-section {
        background: #f8f9fa;
        padding: 1.5rem;
        border-radius: 8px;
        margin-bottom: 1.5rem;
        border-left: 4px solid #207d87;
        /* teal border */
    }

    .password-display {
        font-family: 'Courier New', monospace;
        font-size: 1.1rem;
        padding: 0.75rem;
        background: #fff;
        border: 1px solid #dee2e6;
        border-radius: 4px;
        word-break: break-all;
    }

    /* Style for conditional fields */
    .role-dependent-field {
        display: none;
    }

    .role-dependent-field.show {
        display: block;
    }
</style>

<div class="container mt-4 mb-5">
    <div class="mb-3">
        <a href="users.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left"></i> 
            Back
        </a>
    </div>
    <div class="row">
        <div class="col-md-8 offset-md-2">
            <div class="card shadow-lg">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="fas fa-plus-circle"></i> Create New User</h4>
                </div>
                <div class="card-body">
                    <form id="createUserForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                        <input type="hidden" name="create_user" value="1">

                        <div class="form-section">
                            <h5 class="mb-3">
                                <i class="fas fa-user"></i> Basic Information
                            </h5>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="firstName" class="form-label">First Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="firstName" name="first_name"
                                            placeholder="Enter first name" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="lastName" class="form-label">Last Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="lastName" name="last_name"
                                            placeholder="Enter last name" required>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="email" class="form-label">Email Address <span class="text-danger">*</span></label>
                                        <input type="email" class="form-control" id="email" name="email"
                                            placeholder="user@example.com" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="mobile" class="form-label">Mobile Number</label>
                                        <input type="text" class="form-control" id="mobile" name="mobile_number"
                                            placeholder="Enter mobile number">
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="gender" class="form-label">Gender</label>
                                        <select class="form-select" id="gender" name="gender">
                                            <option value="">Select gender</option>
                                            <option value="Male">Male</option>
                                            <option value="Female">Female</option>
                                            <option value="Other">Other</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="nic" class="form-label">NIC</label>
                                        <input type="text" class="form-control" id="nic" name="nic"
                                            placeholder="National ID number">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <h5 class="mb-3">
                                <i class="fas fa-shield-check"></i> Role & Permissions
                            </h5>

                            <div class="mb-3">
                                <label for="roleId" class="form-label">Role <span class="text-danger">*</span></label>
                                <select class="form-select" id="roleId" name="role_id" required onchange="handleRoleChange()">
                                    <option value="">-- Select Role --</option>
                                    <?php foreach ($roles as $role): ?>
                                        <?php if (strtolower($role['role_name']) !== 'admin'): ?>
                                            <option 
                                                value="<?php echo $role['role_id']; ?>" 
                                                data-role-name="<?php echo strtolower($role['role_name']); ?>"
                                            >
                                                <?php echo ucfirst(htmlspecialchars($role['role_name'])); ?>
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="role-dependent-field" id="positionField">
                                <div class="mb-3">
                                    <label for="positionId" class="form-label">Position <span class="text-danger">*</span></label>
                                    <select class="form-select" id="positionId" name="position_id"
                                        onchange="handlePositionChange()">
                                        <option value="">-- Select Position --</option>
                                        <?php foreach ($positions as $pos): ?>
                                            <option value="<?php echo $pos['position_id']; ?>">
                                                <?php echo $pos['position_name']; ?>
                                                <?php if (!empty($pos['department'])): ?>
                                                    (<?php echo $pos['department']; ?>)
                                                <?php endif; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-text text-muted">
                                        Position determines default permissions
                                    </small>
                                </div>

                                <div class="mb-3" id="permissionsDisplay" style="display: none;">
                                    <label class="form-label">Default Permissions:</label>
                                    <div id="permissionsList" class="border rounded p-3" style="background: #f0f0f0; max-height: 200px; overflow-y: auto;">
                                        </div>
                                </div>
                            </div>
                        </div>

                        <div class="role-dependent-field" id="doctorDetailsSection">
                            <div class="form-section" style="border-left-color: #f79646;">
                                <h5 class="mb-3" style="color: #f79646;">
                                    <i class="fas fa-stethoscope"></i> Doctor Professional Details
                                </h5>

                                <div class="mb-3">
                                    <label for="specializationId" class="form-label">Specialization <span class="text-danger">*</span></label>
                                    <select class="form-select" id="specializationId" name="specialization_id">
                                        <option value="">-- Select Specialization --</option>
                                        <?php foreach ($specializations as $spec): ?>
                                            <option value="<?php echo $spec['specialization_id']; ?>">
                                                <?php echo htmlspecialchars($spec['specialization_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="consultationFee" class="form-label">Consultation Fee (LKR) <span class="text-danger">*</span></label>
                                            <input type="number" step="0.01" min="0" class="form-control" id="consultationFee" name="consultation_fee"
                                                placeholder="e.g., 3500.00">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="experienceYears" class="form-label">Experience (Years) <span class="text-danger">*</span></label>
                                            <input type="number" min="0" class="form-control" id="experienceYears" name="experience_years"
                                                placeholder="e.g., 10">
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="qualifications" class="form-label">Qualifications <span class="text-danger">*</span></label>
                                    <textarea class="form-control" id="qualifications" name="qualifications" rows="2"
                                        placeholder="e.g., MBBS, MD (Cardiology)"></textarea>
                                </div>

                                <div class="mb-3">
                                    <label for="bio" class="form-label">Biography / Summary</label>
                                    <textarea class="form-control" id="bio" name="bio" rows="3"
                                        placeholder="A brief summary of the doctor's experience and focus..."></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <button type="reset" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Clear
                            </button>
                            <button type="submit" class="btn btn-primary" id="submitBtn">
                                <span class="spinner" style="display: none;">
                                    <span class="spinner-border spinner-border-sm me-2"></span>
                                </span>
                                <i class="fas fa-plus"></i> Create User
                            </button>
                        </div>

                        <div id="alertContainer"></div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="credentialsModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #207d87 0%, #17a2b8 100%); color: white;">
                <h5 class="modal-title"><i class="fas fa-key"></i> User Credentials Created</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                    aria-label="Close" onclick="clearCredentials()"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning">
                    <strong>⚠ Important:</strong> These credentials will only be shown once.
                    Copy them now as you will not be able to retrieve this password again.
                </div>

                <div id="credentialsContent">
                    </div>

                <div class="mt-4 p-3 bg-light rounded">
                    <h6>Next Steps:</h6>
                    <ol class="mb-0">
                        <li>Share the credentials securely with the user</li>
                        <li>User will be prompted to change password on first login</li>
                        <li>User should update their profile information</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="clearCredentials()">
                    Close
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    const roles = <?php echo json_encode($roles); ?>;
    const positions = <?php echo json_encode($positions); ?>;
    
    // Cache the required fields for doctor
    const doctorRequiredFields = [
        document.getElementById('specializationId'),
        document.getElementById('consultationFee'),
        document.getElementById('experienceYears'),
        document.getElementById('qualifications')
    ];

    // Handle role change
    function handleRoleChange() {
        const roleSelect = document.getElementById('roleId');
        const roleId = roleSelect.value;
        const selectedOption = roleSelect.options[roleSelect.selectedIndex];
        
        // Use data attribute if available, fall back to lookup
        let roleName = null;
        if (selectedOption) {
            roleName = selectedOption.getAttribute('data-role-name');
        } else if (roleId) {
            const role = roles.find(r => r.role_id == roleId);
            roleName = role ? role.role_name.toLowerCase() : null;
        }

        const positionField = document.getElementById('positionField');
        const doctorDetailsSection = document.getElementById('doctorDetailsSection');

        // Reset all conditional fields
        positionField.classList.remove('show');
        document.getElementById('positionId').required = false;
        doctorDetailsSection.classList.remove('show');
        doctorRequiredFields.forEach(field => {
            field.required = false;
        });
        document.getElementById('permissionsDisplay').style.display = 'none';

        if (roleName === 'staff') {
            positionField.classList.add('show');
            document.getElementById('positionId').required = true;
        } else if (roleName === 'doctor') {
            doctorDetailsSection.classList.add('show');
            doctorRequiredFields.forEach(field => {
                field.required = true;
            });
        }
    }

    // Handle position change (Unchanged)
    function handlePositionChange() {
        const positionId = document.getElementById('positionId').value;
        if (positionId) {
            loadPositionPermissions(positionId);
        }
    }

    // Load permissions for position (Unchanged)
    function loadPositionPermissions(positionId) {

        const apiUrl = `/asaa_healthcare/api/get_position_permissions.php?position_id=${positionId}`;

        fetch(apiUrl, {
                method: 'GET',
                headers: {
                    'Content-Type': 'application/json'
                }
            })
            .then(response => {
                if (!response.ok) {
                    // Handle HTTP errors (400, 403, 500, etc.)
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
            if (data.success && data.position_permissions) { // <-- CHECK FOR THE CORRECT KEY
                // Only pass the array of permissions to be displayed
                displayPermissions(data.position_permissions); 
            } else {
                console.error('No permissions found:', data.message || 'The server returned an empty or invalid permission list.');
                // Even on failure, call displayPermissions with null/empty array to clear the container
                displayPermissions([]); 
                showAlert('No default permissions for this position', 'info');
            }
        })
            .catch(error => {
                console.error('Error fetching permissions:', error);
                showAlert('Error loading permissions: ' + error.message, 'danger');
            });
    }

    // Your current displayPermissions function is fine as long as it receives one array (Unchanged)
    function displayPermissions(permissions) {
        const permList = document.getElementById('permissionsList');
        
        // 🛡️ Safety check (to prevent the 'Cannot set properties of null' error):
        if (!permList) {
            console.error("Error: Element with ID 'permissionsList' not found.");
            return;
        }

        permList.innerHTML = '';

        if (!permissions || permissions.length === 0) {
            permList.innerHTML = '<small class="text-muted">No default permissions for this position</small>';
        } else {
            permissions.forEach(perm => {
                const badge = document.createElement('span');
                badge.className = 'badge bg-primary me-2 mb-2';
                badge.textContent = perm.replace('_', ' ').toUpperCase();
                permList.appendChild(badge);
            });
        }

        document.getElementById('permissionsDisplay').style.display = 'block';
    }

    // Handle form submission (Unchanged logic, just added comments for the new fields)
    document.getElementById('createUserForm').addEventListener('submit', async (e) => {
        e.preventDefault();

        const submitBtn = document.getElementById('submitBtn');
        submitBtn.disabled = true;
        submitBtn.querySelector('.spinner').style.display = 'inline';

        const formData = new FormData(document.getElementById('createUserForm'));

        try {
            // New doctor fields will be included in formData if the section is shown/filled
            const response = await fetch('/asaa_healthcare/public/admin/users/create_user.php', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();

            if (data.success) {
                // Fetch and display credentials
                const credResponse = await fetch('/asaa_healthcare/public/admin/users/create_user.php?action=get_credentials');
                const credData = await credResponse.json();

                if (credData.success) {
                    displayCredentialsModal(credData.credentials);
                    document.getElementById('createUserForm').reset();
                    // Manually re-handle role change after reset to hide doctor/staff fields
                    handleRoleChange(); 
                }
            } else {
                showAlert(data.message, 'danger');
            }
        } catch (error) {
            showAlert('Error: ' + error.message, 'danger');
        } finally {
            submitBtn.disabled = false;
            submitBtn.querySelector('.spinner').style.display = 'none';
        }
    });

    // Display credentials modal (Unchanged)
    function displayCredentialsModal(credentials) {
        const html = `
            <div class="card mb-3">
                <div class="card-body">
                    <h6 class="card-title"><i class="fas fa-check-circle text-success"></i> User Created Successfully</h6>
                    <p class="card-text">
                        <strong>Name:</strong> ${credentials.name}<br>
                        <strong>Email:</strong> ${credentials.email}<br>
                        <strong>Role:</strong> ${credentials.role}<br>
                        <strong>User ID:</strong> ${credentials.user_id}
                    </p>
                </div>
            </div>

            <div class="card">
                <div class="card-header bg-light">
                    <h6 class="mb-0"><i class="fas fa-lock"></i> Login Credentials</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Email:</label>
                        <div class="input-group">
                            <input type="text" class="form-control" value="${credentials.email}" readonly>
                            <button class="btn btn-outline-secondary" type="button" 
                                    onclick="copyToClipboard('${credentials.email}')">
                                <i class="fas fa-copy"></i> Copy
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Password:</label>
                        <div class="input-group">
                            <input type="text" class="form-control password-display" id="passwordField" 
                                   value="${credentials.password}" readonly>
                            <button class="btn btn-outline-secondary" type="button" 
                                    onclick="copyToClipboard('${credentials.password}')">
                                <i class="fas fa-copy"></i> Copy
                            </button>
                        </div>
                    </div>

                    <button class="btn btn-sm btn-primary w-100" onclick="copyAllCredentials('${credentials.email}', '${credentials.password}')">
                        <i class="fas fa-copy"></i> Copy All Credentials
                    </button>
                </div>
            </div>
        `;

        document.getElementById('credentialsContent').innerHTML = html;
        const modal = new bootstrap.Modal(document.getElementById('credentialsModal'));
        modal.show();
    }

    // Copy functions (Unchanged)
    function copyToClipboard(text) {
        navigator.clipboard.writeText(text).then(() => {
            showAlert('Copied to clipboard!', 'success');
        }).catch(err => {
            showAlert('Failed to copy', 'danger');
        });
    }

    function copyAllCredentials(email, password) {
        const text = `Email: ${email}\nPassword: ${password}`;
        navigator.clipboard.writeText(text).then(() => {
            showAlert('All credentials copied to clipboard!', 'success');
        }).catch(err => {
            showAlert('Failed to copy', 'danger');
        });
    }

    function clearCredentials() {
        fetch('/asaa_healthcare/public/admin/users/create_user.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: 'action=clear_credentials'
        });
    }

    // Show alert (Unchanged)
    function showAlert(message, type = 'info') {
        const alert = document.createElement('div');
        alert.className = `alert alert-${type} alert-dismissible fade show mt-3`;
        alert.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
        document.getElementById('alertContainer').appendChild(alert);
        setTimeout(() => alert.remove(), 5000);
    }
</script>

<?php
// Include footer
require_once __DIR__ . '/../../../includes/footer.php';
?>