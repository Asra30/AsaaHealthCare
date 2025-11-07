<?php
session_start();
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../config/config.php';

if ($_SESSION['user_role'] !== 'admin') {
    die('Access Denied');
}

$database = new Database();
$db = $database->getConnection();

$user_id = (int)($_GET['id'] ?? 0);

if ($user_id <= 0) {
    header('Location: users.php');
    exit;
}

// Get user details with role-specific information
try {
    // NOTE: u.mobile_number and u.position_id are still on the users table,
    // but fields like blood_group must come from user_profiles, which is loaded next.
    $query = "
        SELECT u.*, r.role_name, up.profile_image, sp.position_name, u.mobile_number
        FROM users u
        JOIN roles r ON u.role_id = r.role_id
        LEFT JOIN user_profiles up ON u.user_id = up.user_id
        LEFT JOIN staff_positions sp ON u.position_id = sp.position_id
        WHERE u.user_id = :user_id
    ";

    $stmt = $db->prepare($query);
    $stmt->execute([':user_id' => $user_id]);
    $user = $stmt->fetch();

    if (!$user) {
        header('Location: users.php');
        exit;
    }
} catch (PDOException $e) {
    die('Error loading user: ' . $e->getMessage());
}

// Get role-specific details from user_profiles
$user_details = [];
try {
    $detailsStmt = $db->prepare("SELECT * FROM user_profiles WHERE user_id = :user_id");
    $detailsStmt->execute([':user_id' => $user_id]);
    $user_details = $detailsStmt->fetch() ?: [];
} catch (PDOException $e) {
    $user_details = [];
}

// Get permissions for staff
$user_permissions = [];
if (strtolower($user['role_name']) === 'staff') {
    try {
        $permStmt = $db->prepare("SELECT permission_name FROM staff_permissions WHERE staff_id = :id AND granted = 1");
        $permStmt->execute([':id' => $user_id]);
        $user_permissions = $permStmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        $user_permissions = [];
    }
}

$doctor_info = [];
if (strtolower($user['role_name']) === 'doctor') {
    try {
        // FIX: Changed JOIN to LEFT JOIN to ensure doctor details load even if specialization is missing.
        $doctorQuery = "
            SELECT dd.consultation_fee,
                   dd.experience_years,
                   dd.qualifications,
                   dd.bio,
                   s.specialization_name
            FROM doctor_details dd
            LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
            WHERE dd.user_id = :user_id
        ";

        $doctorStmt = $db->prepare($doctorQuery);
        $doctorStmt->execute([':user_id' => $user_id]);
        $doctor_info = $doctorStmt->fetch() ?: [];
    } catch (PDOException $e) {
        error_log("Error loading doctor details for user $user_id: " . $e->getMessage());
        $doctor_info = [];
    }
}

require_once __DIR__ . '/../../../includes/header.php';
?>

<div class="container-fluid mt-4">
    <div class="row mb-4">
        <div class="col-md-8">
            <h2 class="text-primary"><i class="fas fa-user"></i> User Details</h2>
        </div>
        <div class="col-md-4 text-end">
            <a href="edit_user.php?id=<?php echo $user['user_id']; ?>" class="btn btn-primary">
                <i class="fas fa-edit"></i> Edit User
            </a>
            <a href="users.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back
            </a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-md-3">
            <div class="card text-center">
                <div class="card-body">
                    <?php if ($user['profile_image']): ?>
                        <img style="object-fit: cover; border-radius: 50%; border: 2px solid #207d87; box-shadow: 0 2px 6px rgba(0,0,0,0.15);"
                            src="/asaa_healthcare/uploads/profile_images/<?php echo htmlspecialchars(basename($user['profile_image'])); ?>"
                            alt="Profile" class="rounded-circle" width="120" height="120">
                    <?php else: ?>
                        <i class="fas fa-user-circle" style="font-size: 120px; color: #ccc;"></i>
                    <?php endif; ?>
                    <h5 class="mt-3"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h5>
                    <p class="text-muted"><?php echo htmlspecialchars($user['email']); ?></p>
                    <span class="badge bg-primary"><?php echo ucfirst(htmlspecialchars($user['role_name'])); ?></span>
                    <span class="badge <?php echo $user['status'] === 'ACTIVE' ? 'bg-success' : 'bg-warning'; ?>">
                        <?php echo $user['status']; ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="col-md-9">
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-id-card"></i> Basic Information</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>User ID:</strong></div>
                                <div class="col-7"><?php echo $user['user_id']; ?></div>
                            </div>
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>First Name:</strong></div>
                                <div class="col-7"><?php echo htmlspecialchars($user['first_name']); ?></div>
                            </div>
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>Last Name:</strong></div>
                                <div class="col-7"><?php echo htmlspecialchars($user['last_name']); ?></div>
                            </div>
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>Gender:</strong></div>
                                <div class="col-7"><?php echo htmlspecialchars(ucfirst($user['gender'])); ?></div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>Date of Birth:</strong></div>
                                <div class="col-7"><?php echo $user_details['date_of_birth'] ? date('M j, Y', strtotime($user_details['date_of_birth'])) : 'N/A'; ?></div>
                            </div>
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>Email:</strong></div>
                                <div class="col-7"><?php echo htmlspecialchars($user['email']); ?></div>
                            </div>
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>Mobile:</strong></div>
                                <div class="col-7"><?php echo htmlspecialchars($user['mobile_number'] ?? 'Not provided'); ?></div>
                            </div>
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>Joined:</strong></div>
                                <div class="col-7"><?php echo date('M j, Y \a\t g:i A', strtotime($user['created_at'])); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-address-card"></i> Address & Profile Information</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>Address Line 1:</strong></div>
                                <div class="col-7"><?php echo htmlspecialchars($user_details['address_line_1'] ?? 'N/A'); ?></div>
                            </div>
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>City:</strong></div>
                                <div class="col-7"><?php echo htmlspecialchars($user_details['city'] ?? 'N/A'); ?></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>Address Line 2:</strong></div>
                                <div class="col-7"><?php echo htmlspecialchars($user_details['address_line_2'] ?? 'N/A'); ?></div>
                            </div>
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>Postal Code:</strong></div>
                                <div class="col-7"><?php echo htmlspecialchars($user_details['postal_code'] ?? 'N/A'); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-briefcase"></i> Role & Status</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>Role:</strong></div>
                                <div class="col-7"><span class="badge bg-info"><?php echo ucfirst(htmlspecialchars($user['role_name'])); ?></span></div>
                            </div>
                            <?php if (strtolower($user['role_name']) === 'staff' && !empty($user['position_name'])): ?>
                                <div class="row mb-2">
                                    <div class="col-5 text-start text-sm-end"><strong>Position:</strong></div>
                                    <div class="col-7"><?php echo htmlspecialchars($user['position_name']); ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <div class="row mb-2">
                                <div class="col-5 text-start text-sm-end"><strong>Status:</strong></div>
                                <div class="col-7">
                                    <span class="badge <?php echo $user['status'] === 'ACTIVE' ? 'bg-success' : 'bg-warning'; ?>">
                                        <?php echo $user['status']; ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (strtolower($user['role_name']) === 'doctor' && !empty($doctor_info)): ?>
                <div class="card mb-4">
                    <div style="background-color: #f79646;" class="card-header text-white">
                        <h5 class="mb-0"><i class="fas fa-stethoscope"></i> Doctor Professional Details</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="row mb-2">
                                    <div class="col-5 text-start text-sm-end"><strong>Specialization:</strong></div>
                                    <div class="col-7"><?php echo htmlspecialchars($doctor_info['specialization_name'] ?? 'N/A'); ?></div>
                                </div>
                                <div class="row mb-2">
                                    <div class="col-5 text-start text-sm-end"><strong>Consultation Fee:</strong></div>
                                    <div class="col-7"><?php echo 'LKR ' . number_format((float)($doctor_info['consultation_fee'] ?? 0.00), 2); ?></div>
                                </div>
                                <div class="row mb-2">
                                    <div class="col-5 text-start text-sm-end"><strong>Experience:</strong></div>
                                    <div class="col-7"><?php echo htmlspecialchars($doctor_info['experience_years'] ?? '0') . ' Years'; ?></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <p class="mb-1"><strong>Qualifications:</strong></p>
                                <div class="alert alert-light p-3 border">
                                    <?php echo nl2br(htmlspecialchars($doctor_info['qualifications'] ?? 'N/A')); ?>
                                </div>
                            </div>
                        </div>
                        <div class="row mt-3">
                            <div class="col-12">
                                <p class="mb-1"><strong>Biography / Summary:</strong></p>
                                <div class="alert alert-light p-3 border">
                                    <?php echo nl2br(htmlspecialchars($doctor_info['bio'] ?? 'Not provided.')); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (strtolower($user['role_name']) === 'patient'): ?>
                <div class="card mb-4">
                    <div style="background-color: #03c430ff;" class="card-header text-white">
                        <h5 class="mb-0"><i class="fas fa-heartbeat"></i> Medical Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="row mb-2">
                                    <div class="col-5 text-start text-sm-end"><strong>Blood Group:</strong></div>
                                    <div class="col-7"><?php echo htmlspecialchars($user_details['blood_group'] ?? 'N/A'); ?></div>
                                </div>
                                <div class="row mb-2">
                                    <div class="col-5 text-start text-sm-end"><strong>Emergency Contact Name:</strong></div>
                                    <div class="col-7"><?php echo htmlspecialchars($user_details['emergency_contact_name'] ?? 'N/A'); ?></div>
                                </div>
                                <div class="row mb-2">
                                    <div class="col-5 text-start text-sm-end"><strong>Emergency Contact Phone:</strong></div>
                                    <div class="col-7"><?php echo htmlspecialchars($user_details['emergency_contact_phone'] ?? 'N/A'); ?></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <p class="mb-1"><strong>Allergies:</strong></p>
                                <div class="alert alert-light p-3 border mb-3">
                                    <?php echo nl2br(htmlspecialchars($user_details['allergies'] ?? 'None specified')); ?>
                                </div>
                                <p class="mb-1"><strong>Medical Notes:</strong></p>
                                <div class="alert alert-light p-3 border">
                                    <?php echo nl2br(htmlspecialchars($user_details['medical_notes'] ?? 'None')); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (strtolower($user['role_name']) === 'staff' && !empty($user_permissions)): ?>
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-shield"></i> Permissions</h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-2">
                            <?php foreach ($user_permissions as $permission): ?>
                                <div class="col-md-6">
                                    <span class="badge bg-success">
                                        <?php echo ucfirst(str_replace('_', ' ', htmlspecialchars($permission))); ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>