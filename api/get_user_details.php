<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/PermissionManager.php';

header('Content-Type: application/json');

// Check authentication and admin role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

$userId = $_GET['id'] ?? null;

if (!$userId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'User ID required']);
    exit;
}

try {
    global $db;

    // Get user details with role and profile
    $stmt = $db->prepare("
        SELECT u.*, r.role_name, up.position, up.date_of_birth, up.blood_group, 
               up.allergies, up.profile_image, up.permissions_updated_at
        FROM users u
        JOIN roles r ON u.role_id = r.role_id
        LEFT JOIN user_profiles up ON u.user_id = up.user_id
        WHERE u.user_id = ?
    ");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }

    // Get role-specific details
    $roleDetails = [];
    if ($user['role_name'] === 'doctor') {
        $stmt = $db->prepare("
            SELECT dd.*, s.specialization_name
            FROM doctor_details dd
            JOIN specializations s ON dd.specialization_id = s.specialization_id
            WHERE dd.user_id = ?
        ");
        $stmt->execute([$userId]);
        $roleDetails = $stmt->fetch() ?: [];
    } elseif ($user['role_name'] === 'patient') {
        $stmt = $db->prepare("
            SELECT COUNT(*) as appointment_count,
                   MAX(appointment_date) as last_appointment
            FROM appointments WHERE patient_id = ?
        ");
        $stmt->execute([$userId]);
        $roleDetails = $stmt->fetch() ?: [];
    } elseif ($user['role_name'] === 'staff') {
        $permissions = PermissionManager::getStaffPermissions($userId);
        $roleDetails = ['permissions' => $permissions];
    }

    // Generate HTML for modal
    $html = generateUserDetailsHTML($user, $roleDetails);

    echo json_encode([
        'success' => true,
        'html' => $html,
        'user' => $user
    ]);
} catch (Exception $e) {
    error_log("Get user details API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to load user details']);
}

function generateUserDetailsHTML($user, $roleDetails)
{
    ob_start();
?>
    <div class="row">
        <div class="col-md-4 text-center">
            <div class="user-avatar mx-auto mb-3" style="width: 80px; height: 80px; font-size: 2rem; background-color: <?=
                                                                                                                        ['admin' => '#dc3545', 'doctor' => '#17a2b8', 'staff' => '#fd7e14', 'patient' => '#28a745'][$user['role_name']] ?? '#6c757d'
                                                                                                                        ?>;">
                <?php if ($user['profile_image'] && file_exists('../' . $user['profile_image'])): ?>
                    <img src="<?= BASE_URL ?>/<?= htmlspecialchars($user['profile_image']) ?>"
                        alt="Profile" style="width: 100%; height: 100%; object-fit: cover;">
                <?php else: ?>
                    <?= strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1)) ?>
                <?php endif; ?>
            </div>
            <h5><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></h5>
            <span class="badge bg-<?=
                                    ['admin' => 'danger', 'doctor' => 'info', 'staff' => 'warning', 'patient' => 'success'][$user['role_name']] ?? 'secondary'
                                    ?> mb-3">
                <?= ucfirst($user['role_name']) ?>
            </span>
        </div>

        <div class="col-md-8">
            <table class="table table-borderless">
                <tr>
                    <td><strong>User ID:</strong></td>
                    <td>#<?= $user['user_id'] ?></td>
                </tr>
                <tr>
                    <td><strong>Email:</strong></td>
                    <td><?= htmlspecialchars($user['email']) ?></td>
                </tr>
                <tr>
                    <td><strong>Mobile:</strong></td>
                    <td><?= htmlspecialchars($user['mobile_number']) ?></td>
                </tr>
                <tr>
                    <td><strong>Status:</strong></td>
                    <td>
                        <span class="badge bg-<?=
                                                ['ACTIVE' => 'success', 'INACTIVE' => 'warning', 'DELETED' => 'danger'][$user['status']] ?? 'secondary'
                                                ?>">
                            <?= ucfirst(strtolower($user['status'])) ?>
                        </span>
                    </td>
                </tr>
                <?php if ($user['position']): ?>
                    <tr>
                        <td><strong>Position:</strong></td>
                        <td><?= ucfirst($user['position']) ?></td>
                    </tr>
                <?php endif; ?>
                <tr>
                    <td><strong>Created:</strong></td>
                    <td><?= date('F j, Y g:i A', strtotime($user['created_at'])) ?></td>
                </tr>
                <?php if ($user['updated_at']): ?>
                    <tr>
                        <td><strong>Last Updated:</strong></td>
                        <td><?= date('F j, Y g:i A', strtotime($user['updated_at'])) ?></td>
                    </tr>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <?php if ($user['role_name'] === 'doctor' && !empty($roleDetails)): ?>
        <hr>
        <h6 class="text-primary">Doctor Details</h6>
        <div class="row">
            <div class="col-md-6">
                <table class="table table-sm">
                    <tr>
                        <td><strong>Specialization:</strong></td>
                        <td><?= htmlspecialchars($roleDetails['specialization_name'] ?? '-') ?></td>
                    </tr>
                    <tr>
                        <td><strong>Consultation Fee:</strong></td>
                        <td>LKR <?= number_format($roleDetails['consultation_fee'] ?? 0, 2) ?></td>
                    </tr>
                </table>
            </div>
            <div class="col-md-6">
                <table class="table table-sm">
                    <tr>
                        <td><strong>Experience:</strong></td>
                        <td><?= $roleDetails['experience_years'] ?? 0 ?> years</td>
                    </tr>
                    <tr>
                        <td><strong>Qualifications:</strong></td>
                        <td><?= htmlspecialchars($roleDetails['qualifications'] ?? '-') ?></td>
                    </tr>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($user['role_name'] === 'patient'): ?>
        <hr>
        <h6 class="text-success">Patient Information</h6>
        <div class="row">
            <div class="col-md-6">
                <table class="table table-sm">
                    <tr>
                        <td><strong>Date of Birth:</strong></td>
                        <td><?= $user['date_of_birth'] ? date('F j, Y', strtotime($user['date_of_birth'])) : '-' ?></td>
                    </tr>
                    <tr>
                        <td><strong>Blood Group:</strong></td>
                        <td><?= htmlspecialchars($user['blood_group'] ?? '-') ?></td>
                    </tr>
                </table>
            </div>
            <div class="col-md-6">
                <table class="table table-sm">
                    <tr>
                        <td><strong>Appointments:</strong></td>
                        <td><?= $roleDetails['appointment_count'] ?? 0 ?></td>
                    </tr>
                    <?php if (!empty($roleDetails['last_appointment'])): ?>
                        <tr>
                            <td><strong>Last Visit:</strong></td>
                            <td><?= date('M j, Y', strtotime($roleDetails['last_appointment'])) ?></td>
                        </tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
        <?php if ($user['allergies']): ?>
            <div class="mt-2">
                <strong>Allergies:</strong>
                <p class="text-muted"><?= htmlspecialchars($user['allergies']) ?></p>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($user['role_name'] === 'staff' && !empty($roleDetails['permissions'])): ?>
        <hr>
        <h6 class="text-warning">Staff Permissions (<?= count($roleDetails['permissions']) ?>)</h6>
        <div class="row">
            <?php
            $grouped = [];
            foreach ($roleDetails['permissions'] as $perm) {
                $grouped[$perm['category']][] = $perm;
            }
            ?>
            <?php foreach ($grouped as $category => $perms): ?>
                <div class="col-md-6 mb-3">
                    <h6 class="text-primary"><?= ucfirst(str_replace('_', ' ', $category)) ?></h6>
                    <?php foreach ($perms as $perm): ?>
                        <div class="d-flex align-items-center mb-1">
                            <i class="fas fa-check-circle text-success me-2"></i>
                            <small><?= htmlspecialchars($perm['display_name']) ?></small>
                            <?php if ($perm['risk_level'] === 'HIGH'): ?>
                                <span class="badge bg-danger ms-auto" style="font-size: 0.6rem;">HIGH</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php
    return ob_get_clean();
}
?>