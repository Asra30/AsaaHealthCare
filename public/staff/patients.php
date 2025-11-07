<?php
session_start();
require_once __DIR__ . '/../../config/config.php';
// FIX 1: Include database.php to get the Database class
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/permissionManager.php';

// ✅ Check authentication
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/views/auth/login.php');
    exit;
}

$role = strtolower($_SESSION['user_role'] ?? '');

$isAdmin = ($role === 'admin');
$isStaff = ($role === 'staff');
$canViewPatients = PermissionManager::hasPermission($_SESSION['user_id'], 'view_patients');

if (!$isAdmin && (!$isStaff || !$canViewPatients)) {
    $_SESSION['error'] = 'Access denied. You do not have permission to view patients.';
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// FIX 2: Ensure $db connection is established
try {
    if (!isset($db) || !($db instanceof PDO)) {
        $database = new Database();
        $db = $database->getConnection();
    }
} catch (Exception $e) {
    die("Database connection failed: " . $e->getMessage());
}


// Get search & filter parameters
$search = $_GET['search'] ?? '';
$filter = $_GET['filter'] ?? 'all';
$page = (int)($_GET['page'] ?? 1);
$per_page = 10;

// --- CORRECTED QUERY LOGIC ---

// 1. Base query parts
$baseQuery = "FROM users u
              JOIN roles r ON u.role_id = r.role_id
              LEFT JOIN user_profiles up ON u.user_id = up.user_id
              WHERE LOWER(r.role_name) = 'patient' AND u.status = 'ACTIVE'"; // FIX 3: Use LOWER() for role_name
$params = [];

// 2. Add search conditions (FIX 4: Added mobile_number to search)
if ($search) {
    $baseQuery .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.mobile_number LIKE ?)";
    $search_term = "%{$search}%";
    $params = [$search_term, $search_term, $search_term, $search_term];
}

// 3. Get total count (FIX 5: Rebuilt count query logic)
$count_query = "SELECT COUNT(u.user_id) as total " . $baseQuery;
$stmt = $db->prepare($count_query);
$stmt->execute($params);
$total = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
$total_pages = $total > 0 ? ceil($total / $per_page) : 1;
$page = max(1, min($page, $total_pages)); // Ensure page is within valid range
$offset = ($page - 1) * $per_page;

// 4. Get patients for the current page
$data_query = "SELECT u.user_id, u.first_name, u.last_name, u.email, u.mobile_number, 
                      u.created_at, up.profile_image, up.date_of_birth, up.blood_group, up.city 
               " . $baseQuery . " 
               ORDER BY u.created_at DESC LIMIT ? OFFSET ?";

// Add pagination params to the existing search params
$params[] = $per_page;
$params[] = $offset;

$stmt = $db->prepare($data_query);
$stmt->execute($params);
$patients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- END OF QUERY LOGIC ---

$pageTitle = 'Manage Patients';
require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    .patients-container {
        background-color: #f8f9fa;
        min-height: calc(100vh - 120px);
        padding: 2rem 0;
    }

    .search-section {
        background: white;
        padding: 1.5rem;
        border-radius: 8px;
        margin-bottom: 2rem;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
    }

    .search-form {
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
        align-items: flex-end;
    }

    .form-group {
        flex: 1;
        min-width: 200px;
    }

    .form-group label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 600;
        color: #207d87;
        font-size: 0.9rem;
    }

    .form-group input,
    .form-group select {
        width: 100%;
        padding: 0.7rem;
        border: 1px solid #dee2e6;
        border-radius: 6px;
        font-size: 0.95rem;
    }

    .form-group input:focus,
    .form-group select:focus {
        border-color: #207d87;
        outline: none;
        box-shadow: 0 0 0 3px rgba(32, 125, 135, 0.1);
    }

    .btn-search {
        background: #207d87;
        color: white;
        border: none;
        padding: 0.7rem 1.5rem;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .btn-search:hover {
        background: #186670;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(32, 125, 135, 0.3);
    }

    .btn-add {
        background: #28a745;
        color: white;
        border: none;
        padding: 0.7rem 1.5rem;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 600;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        transition: all 0.3s ease;
    }

    .btn-add:hover {
        background: #218838;
        transform: translateY(-2px);
    }

    .patients-table {
        background: white;
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
        margin-bottom: 2rem;
    }

    .table {
        margin: 0;
    }

    .table thead {
        background: #207d87;
        color: white;
    }

    .table th {
        font-weight: 600;
        padding: 1.25rem;
        border: none;
        text-align: left;
    }

    .table td {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid #f0f0f0;
    }

    .table tbody tr:hover {
        background-color: #f8f9fa;
    }

    .patient-name {
        font-weight: 600;
        color: #207d87;
    }

    .action-buttons {
        display: flex;
        gap: 0.5rem;
    }

    .btn-view,
    .btn-edit,
    .btn-records {
        padding: 0.5rem 0.75rem;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-size: 0.85rem;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        transition: all 0.3s ease;
    }

    .btn-view {
        background: #17a2b8;
        color: white;
    }

    .btn-view:hover {
        background: #138496;
    }

    .btn-edit {
        background: #ffc107;
        color: black;
    }

    .btn-edit:hover {
        background: #ffb800;
    }

    .btn-records {
        background: #6c757d;
        color: white;
    }

    .btn-records:hover {
        background: #5a6268;
    }

    .pagination {
        display: flex;
        gap: 0.5rem;
        justify-content: center;
        margin-top: 2rem;
    }

    .pagination a,
    .pagination span {
        padding: 0.5rem 0.75rem;
        border: 1px solid #dee2e6;
        border-radius: 4px;
        text-decoration: none;
        color: #207d87;
    }

    .pagination a:hover {
        background: #207d87;
        color: white;
    }

    .pagination .active {
        background: #207d87;
        color: white;
        border-color: #207d87;
    }

    .empty-state {
        text-align: center;
        padding: 3rem;
        color: #6c757d;
    }

    .empty-state i {
        font-size: 3rem;
        margin-bottom: 1rem;
        color: #207d87;
    }

    .info-badge {
        display: inline-block;
        background: #e9ecef;
        padding: 0.35rem 0.75rem;
        border-radius: 4px;
        font-size: 0.85rem;
        color: #495057;
    }

    @media (max-width: 768px) {
        .search-form {
            flex-direction: column;
        }

        .form-group {
            min-width: 100%;
        }

        .table {
            font-size: 0.9rem;
        }

        .action-buttons {
            flex-direction: column;
        }
    }
</style>

<div class="patients-container">
    <div class="container-fluid px-4">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="mb-0" style="color: #207d87;">
                <i class="fas fa-hospital-user"></i> Manage Patients
            </h2>
             <?php if (PermissionManager::hasPermission($user_id, 'register_patients')): ?>
            <a href="<?= BASE_URL ?>/public/staff/patients-add.php" class="btn-add">
                <i class="fas fa-plus-circle"></i> Add New Patient
            </a>
            <?php endif; ?>
        </div>

        <!-- Search Section -->
        <div class="search-section">
            <form method="GET" class="search-form">
                <div class="form-group" style="flex: 2;">
                    <label>Search Patient</label>
                    <input type="text" name="search" placeholder="Name, Email, or Phone..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="form-group">
                    <label>Filter</label>
                    <select name="filter">
                        <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All Patients</option>
                        <option value="new" <?= $filter === 'new' ? 'selected' : '' ?>>New (7 days)</option>
                        <option value="active" <?= $filter === 'active' ? 'selected' : '' ?>>Active</option>
                    </select>
                </div>
                <button type="submit" class="btn-search">
                    <i class="fas fa-search"></i> Search
                </button>
                <?php if ($search): ?>
                    <a href="?page=1" style="padding: 0.7rem 1.5rem; background: #6c757d; color: white; text-decoration: none; border-radius: 6px; font-weight: 600;">
                        <i class="fas fa-times"></i> Clear
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Patients Table -->
        <?php if (!empty($patients)): ?>
            <div class="patients-table">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Patient ID</th>
                            <th>Patient Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Registration Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($patients as $patient): ?>
                            <tr>
                                <td><?= $patient['user_id'] ?></td>
                               <td>
    <div class="patient-name d-flex align-items-center">
        <img src="<?= !empty($patient['profile_image']) 
                        ? BASE_URL . '/uploads/profile_images/' . htmlspecialchars(basename($patient['profile_image'])) 
                        : BASE_URL . '/uploads/profile_images/user-profile.jpg' ?>"
             alt="Profile Image"
             class="rounded-circle me-2"
             width="40" height="40"
             style="object-fit: cover; border: 3px solid #207d87; box-shadow: 0 2px 6px rgba(0, 0, 0, 0.15);">
        
        <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?>
    </div>
</td>
                                <td><?= htmlspecialchars($patient['email']) ?></td>
                                <td><?= htmlspecialchars($patient['mobile_number'] ?? 'N/A') ?></td>
                               
                                <td><?= date('M d, Y', strtotime($patient['created_at'])) ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <?php if ($isAdmin || (PermissionManager::hasPermission($user_id, 'view_patients'))): ?>
                                        <a href="<?= BASE_URL ?>/public/staff/patients-view.php?id=<?= $patient['user_id'] ?>" class="btn-view">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                        <?php endif;?>
                                        <?php if ($isAdmin || (PermissionManager::hasPermission($user_id, 'update_patient_info'))): ?>
                                        <a href="<?= BASE_URL ?>/public/staff/patients-edit.php?id=<?= $patient['user_id'] ?>" class="btn-edit">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                        <?php endif;?>
                                        <?php if ($isAdmin || (PermissionManager::hasPermission($user_id, 'add_medical_records'))): ?>
                                        <a href="<?= BASE_URL ?>/public/staff/patients-records.php?id=<?= $patient['user_id'] ?>" class="btn-records">
                                            <i class="fas fa-file-medical"></i> Records
                                        </a>
                                        <?php endif;?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=1&search=<?= urlencode($search) ?>">First</a>
                        <a href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>">Previous</a>
                    <?php endif; ?>

                    <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                        <?php if ($i == $page): ?>
                            <span class="active"><?= $i ?></span>
                        <?php else: ?>
                            <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>">Next</a>
                        <a href="?page=<?= $total_pages ?>&search=<?= urlencode($search) ?>">Last</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="patients-table">
                <div class="empty-state">
                    <i class="fas fa-users-slash"></i>
                    <p>No patients found. <?= $search ? 'Try a different search.' : 'Start by adding a new patient.' ?></p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>