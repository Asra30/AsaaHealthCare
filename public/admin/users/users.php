<?php
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../config/config.php';

if ($_SESSION['user_role'] !== 'admin') {
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

$database = new Database();
$db = $database->getConnection();

$error = '';
$success = '';

// Handle status toggle
if ($_POST && isset($_POST['toggle_status'])) {
    try {
        $user_id = (int)$_POST['user_id'];
        $current_status = $_POST['current_status'] === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE';

        $stmt = $db->prepare("UPDATE users SET status = :status, updated_at = NOW() WHERE user_id = :user_id");
        $stmt->execute([
            ':status' => $current_status,
            ':user_id' => $user_id
        ]);

        $success = 'Status updated to ' . $current_status;
    } catch (PDOException $e) {
        $error = 'Error updating status: ' . $e->getMessage();
    }
}

// Get filters
$filters = [
    'search' => isset($_GET['search']) && !empty($_GET['search']) ? trim($_GET['search']) : '',
    'role' => isset($_GET['role']) && !empty($_GET['role']) ? $_GET['role'] : '',
    'status' => isset($_GET['status']) && !empty($_GET['status']) ? $_GET['status'] : ''
];

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$itemsPerPage = 10;


// Count query for pagination
$countQuery = "SELECT COUNT(*) as total FROM users u 
              JOIN roles r ON u.role_id = r.role_id
              WHERE 1=1";
$countParams = [];

if (!empty($filters['search'])) {
    $countQuery .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.user_id LIKE ? OR u.mobile_number LIKE ?)";
    $searchTerm = '%' . $filters['search'] . '%';
    $countParams = array_fill(0, 5, $searchTerm);
}

if (!empty($filters['role'])) {
    $countQuery .= " AND r.role_name = ?";
    $countParams[] = $filters['role'];
}

if (!empty($filters['status'])) {
    $countQuery .= " AND u.status = ?";
    $countParams[] = $filters['status'];
}

try {
    $countStmt = $db->prepare($countQuery);
    $countStmt->execute($countParams);
    $totalItems = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPages = ceil($totalItems / $itemsPerPage);
    $offset = ($page - 1) * $itemsPerPage;
} catch (PDOException $e) {
    $totalItems = 0;
    $totalPages = 1;
    $offset = 0;
}


// Build query with filters and search
$query = "SELECT u.*, r.role_name, up.profile_image, sp.position_name
          FROM users u 
          JOIN roles r ON u.role_id = r.role_id
          LEFT JOIN user_profiles up ON u.user_id = up.user_id
          LEFT JOIN staff_positions sp ON u.position_id = sp.position_id
          WHERE 1=1";

$params = [];

// Search filter - search by name, email, ID, or mobile
if (!empty($filters['search'])) {
    $query .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.user_id LIKE ? OR u.mobile_number LIKE ?)";
    $searchTerm = '%' . $filters['search'] . '%';
    $params = array_fill(0, 5, $searchTerm);
}

// Role filter
if (!empty($filters['role'])) {
    $query .= " AND r.role_name = ?";
    $params[] = $filters['role'];
}

// Status filter
if (!empty($filters['status'])) {
    $query .= " AND u.status = ?";
    $params[] = $filters['status'];
}

$query .= " ORDER BY u.created_at DESC LIMIT ? OFFSET ?";
$params[] = $itemsPerPage;
$params[] = $offset;


try {
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $users = [];
    $error = 'Error fetching users: ' . $e->getMessage();
}


// Get roles
try {
    $roleStmt = $db->prepare("SELECT role_id, role_name FROM roles ORDER BY role_name");
    $roleStmt->execute();
    $roles = $roleStmt->fetchAll();
} catch (PDOException $e) {
    $roles = [];
}

require_once __DIR__ . '/../../../includes/header.php';
?>

<style>
    .pagination-modern {
        display: flex;
        justify-content: center;
        gap: 0.5rem;
        margin-top: 2rem;
        flex-wrap: wrap;
    }

    .pagination-item {
        width: 36px;
        height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #dee2e6;
        background: white;
        color: #495057;
        border-radius: 0.25rem;
        cursor: pointer;
        transition: all 0.2s;
        text-decoration: none;
    }

    .pagination-item:hover:not(.disabled) {
        border-color: #207d87;
        /* teal border */
        background: #e0f7f9;
        /* light teal hover background */
        color: #207d87;
        /* teal text */
    }

    .pagination-item.active {
        background: #207d87;
        /* solid teal */
        color: white;
        border-color: #207d87;
    }

    .pagination-item.disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .pagination-info {
        text-align: center;
        margin-top: 1rem;
        color: #6c757d;
        font-size: 0.9rem;
    }

    .profile-img {
        width: 40px;
        /* consistent width */
        height: 40px;
        /* equal height for perfect circle */
        object-fit: cover;
        object-position: top center;
        /* crops instead of squashing */
        border-radius: 50%;
        /* ensures circular shape */
        border: 2px solid #207d87;
        /* optional teal border for polish */
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.15);
        /* subtle shadow for clarity */
    }
</style>

<div class="container-fluid mt-4">
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <strong>Error:</strong> <?php echo htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <strong>Success:</strong> <?php echo htmlspecialchars($success); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Header -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h2 class="text-primary"><i class="fas fa-users"></i> User Management</h2>
        </div>
        <div class="col-md-4 text-end">
            <a href="create_user_form.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> Create New User
            </a>
        </div>
    </div>

    <!-- Search & Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <!-- Search Input -->
                <div class="col-md-3">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control"
                        placeholder="Name, Email, ID, Mobile..."
                        value="<?php echo htmlspecialchars($filters['search']); ?>">
                    <small class="text-muted">Search by name, email, ID or mobile</small>
                </div>

                <!-- Filter by Role -->
                <div class="col-md-3">
                    <label class="form-label">Filter by Role</label>
                    <select name="role" class="form-select">
                        <option value="">All Roles</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?php echo htmlspecialchars($role['role_name']); ?>"
                                <?php echo $filters['role'] === $role['role_name'] ? 'selected' : ''; ?>>
                                <?php echo ucfirst(htmlspecialchars($role['role_name'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Filter by Status -->
                <div class="col-md-2">
                    <label class="form-label">Filter by Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="ACTIVE" <?php echo $filters['status'] === 'ACTIVE' ? 'selected' : ''; ?>>Active</option>
                        <option value="INACTIVE" <?php echo $filters['status'] === 'INACTIVE' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>

                <!-- Buttons -->
                <div class="col-md-4 d-flex gap-2 align-self-center">
                    <button type="submit" class="btn btn-primary w-50">
                        <i class="fas fa-search"></i> Search
                    </button>
                    <a href="users.php" class="btn btn-outline-secondary w-50">
                        <i class="fas fa-times"></i> Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Results Info -->
    <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
        <strong>Found: <?php echo count($users); ?> user(s)</strong>
        <?php if (!empty($filters['search'])): ?>
            matching "<strong><?php echo htmlspecialchars($filters['search']); ?></strong>"
        <?php endif; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>

    <!-- Users Table -->
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover table-striped mb-0">
                <thead class="table-primary">
                    <tr>
                        <th>Profile</th>
                        <th>Name</th>
                        <th>Mobile No</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($users)): ?>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td>
                                    <?php if ($user['profile_image']): ?>
                                        <img src="/asaa_healthcare/uploads/profile_images/<?php echo htmlspecialchars(basename($user['profile_image'])); ?>"
                                            alt="Profile"
                                            class="profile-img rounded-circle">
                                    <?php else: ?>
                                        <i class="fas fa-user-circle" style="font-size: 35px; color: #ccc;"></i>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></strong>
                                    <br>
                                    <small class="text-muted">ID: <?php echo $user['user_id']; ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($user['mobile_number'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                <td>
                                    <?php
                                    // Define badge colors for each role
                                    $roleColors = [
                                        'admin'   => 'bg-danger',   // red
                                        'staff'   => 'bg-info',     // blue
                                        'doctor'  => 'bg-success',  // green
                                        'patient' => 'bg-warning',  // yellow
                                    ];

                                    $role = strtolower($user['role_name'] ?? '');
                                    $badgeClass = $roleColors[$role] ?? 'bg-secondary'; // fallback if role not found

                                    if ($role === 'staff' && !empty($user['position_name'])) {
                                        echo '<span class="badge ' . $badgeClass . '">Staff - ' . htmlspecialchars($user['position_name']) . '</span>';
                                    } else {
                                        echo '<span class="badge ' . $badgeClass . '">' . ucfirst(htmlspecialchars($user['role_name'])) . '</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <span class="badge <?php echo $user['status'] === 'ACTIVE' ? 'bg-success' : 'bg-danger'; ?>">
                                        <?php echo $user['status']; ?>
                                    </span>
                                </td>
                                <td>
                                    <!-- View Button -->
                                    <a href="view_user.php?id=<?php echo $user['user_id']; ?>" class="btn btn-sm btn-info" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>

                                    <!-- Edit Button -->
                                    <a href="edit_user.php?id=<?php echo $user['user_id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>

                                    <!-- Status Toggle Button -->
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                        <input type="hidden" name="current_status" value="<?php echo $user['status']; ?>">
                                        <button type="submit" name="toggle_status" class="btn btn-sm <?php echo $user['status'] === 'ACTIVE' ? 'btn-danger' : 'btn-success'; ?>"
                                            onclick="return confirm('Change status to <?php echo $user['status'] === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE'; ?>?');"
                                            title="Toggle Status">
                                            <i class="fas fa-sync"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                No users found
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="pagination-modern">
            <?php if ($page > 1): ?>
                <a href="?page=1<?= !empty(array_filter($filters)) ? '&' . http_build_query($filters) : '' ?>" class="pagination-item">
                    <i class="fas fa-chevron-left"></i>
                </a>
            <?php else: ?>
                <span class="pagination-item disabled"><i class="fas fa-chevron-left"></i></span>
            <?php endif; ?>

            <?php
            $start = max(1, $page - 2);
            $end = min($totalPages, $page + 2);
            for ($i = $start; $i <= $end; $i++):
                if ($i == $page):
            ?>
                    <span class="pagination-item active"><?= $i ?></span>
                <?php else: ?>
                    <a href="?page=<?= $i ?><?= !empty(array_filter($filters)) ? '&' . http_build_query($filters) : '' ?>" class="pagination-item"><?= $i ?></a>
            <?php endif;
            endfor; ?>

            <?php if ($page < $totalPages): ?>
                <a href="?page=<?= $totalPages ?><?= !empty(array_filter($filters)) ? '&' . http_build_query($filters) : '' ?>" class="pagination-item">
                    <i class="fas fa-chevron-right"></i>
                </a>
            <?php else: ?>
                <span class="pagination-item disabled"><i class="fas fa-chevron-right"></i></span>
            <?php endif; ?>
        </div>

        <div class="pagination-info">
            Showing <?= ($offset + 1) ?> to <?= min($offset + $itemsPerPage, $totalItems) ?> of <?= $totalItems ?> users (Page <?= $page ?> of <?= $totalPages ?>)
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>