<?php
session_start();
require_once(__DIR__ . '/../../../config/config.php');
require_once(__DIR__ . '/../../../config/database.php');

if ($_SESSION['user_role'] !== 'admin') die('Access Denied');

$database = new Database();
$db = $database->getConnection();

$user_id = (int)($_GET['id'] ?? 0);

if ($_POST && isset($_POST['update_permissions'])) {
    try {
        $db->beginTransaction();

        // ✅ PDO: Delete existing permissions
        $query = "DELETE FROM staff_permissions WHERE staff_id = :staff_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':staff_id' => $user_id]);

        // ✅ PDO: Add new permissions
        $perms = isset($_POST['permissions']) ? $_POST['permissions'] : [];
        $insertQuery = "INSERT INTO staff_permissions (staff_id, permission_name, granted) 
                        VALUES (:staff_id, :permission_name, 1)";
        
        $insertStmt = $db->prepare($insertQuery);
        foreach ($perms as $perm) {
            $insertStmt->execute([
                ':staff_id' => $user_id,
                ':permission_name' => $perm
            ]);
        }

        $db->commit();
        $success_msg = '✓ Permissions updated!';
    } catch (PDOException $e) {
        $db->rollBack();
        $error_msg = 'Error updating permissions: ' . $e->getMessage();
    }
}

// ✅ PDO: Get current permissions
try {
    $query = "SELECT permission_name FROM staff_permissions WHERE staff_id = :staff_id";
    $stmt = $db->prepare($query);
    $stmt->execute([':staff_id' => $user_id]);
    $current = $stmt->fetchAll();
    $currentPerms = array_column($current, 'permission_name');
} catch (PDOException $e) {
    $currentPerms = [];
}

// Available permissions
$allPermissions = [
    'view_users', 'create_user', 'edit_user', 'delete_user',
    'view_appointments', 'create_appointment', 'cancel_appointment',
    'view_payments', 'process_payments',
    'view_medical_records', 'create_medical_record',
    'manage_staff', 'view_audit_log'
];
?>

<!DOCTYPE html>
<html>
<head>
    <title>Manage Permissions</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-4" style="max-width: 500px;">
        <h2>🔐 Manage Permissions</h2>

        <?php if (!empty($success_msg)): ?>
            <div class="alert alert-success"><?php echo $success_msg; ?></div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger"><?php echo $error_msg; ?></div>
        <?php endif; ?>

        <form method="POST" class="card p-4">
            <div class="mb-3">
                <?php foreach ($allPermissions as $perm): ?>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="permissions[]" 
                               value="<?php echo htmlspecialchars($perm); ?>"
                               <?php echo in_array($perm, $currentPerms) ? 'checked' : ''; ?>>
                        <label class="form-check-label">
                            <?php echo ucfirst(str_replace('_', ' ', $perm)); ?>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="submit" name="update_permissions" class="btn btn-primary">Save Permissions</button>
            <a href="index.php" class="btn btn-secondary">Back</a>
        </form>
    </div>
</body>
</html>
