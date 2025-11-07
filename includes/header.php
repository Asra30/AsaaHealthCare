<?php
// Start output buffering and session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Get current page info for active navigation
$current_page = basename($_SERVER['PHP_SELF']);
$current_directory = basename(dirname($_SERVER['PHP_SELF']));

// Get user info from session
$user_name = $_SESSION['user_name'] ?? 'Guest';
$user_role = $_SESSION['user_role'] ?? '';
$user_id = $_SESSION['user_id'] ?? '';

// Get user profile image
$profile_image = '';
if ($user_id) {
    try {
        global $db;
        $stmt = $db->prepare("SELECT profile_image FROM user_profiles WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $profile_image = $stmt->fetchColumn();
    } catch (Exception $e) {
        error_log("Profile image fetch error: " . $e->getMessage());
    }
}

// Determine page title based on current page
$page_titles = [
    'patient.php' => 'Patient Dashboard',
    'doctor.php' => 'Doctor Dashboard',
    'admin.php' => 'Admin Dashboard',
    'staff.php' => 'Staff Dashboard',
    'book.php' => 'Book Appointment',
    'appointments.php' => 'My Appointments',
    'manage.php' => 'Manage Appointments',
    'profile.php' => 'My Profile',
    'medical-records.php' => 'Medical Records',
    'list.php' => 'Appointment Management',
    'index.php' => 'Welcome'
];

$page_title = $page_titles[$current_page] ?? 'ASAA Healthcare';

require_once __DIR__ . '/../components/PaymentProcessor.php';

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?> - ASAA Healthcare</title>

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

    <!-- ASAA Healthcare Custom CSS -->
    <link href="<?= BASE_URL ?>/assets/css/custom.css" rel="stylesheet">

    <!-- Additional CSS for specific pages -->
    <?php if ($current_page === 'book.php'): ?>
        <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet">
    <?php endif; ?>

    <meta name="csrf-token" content="<?= generateCSRFToken() ?>">

    <style>
        .top-header {
            background: #f8f9fa;
        }

        .page-title {
            font-weight: 600;
            color: #207d87;
            /* teal accent */
        }

        .page-subtitle {
            font-size: 0.9rem;
        }

        .user-info {
            gap: 0.75rem;
        }

        .logout-link {
            display: inline-flex;
            align-items: center;
            padding: 6px 12px;
            border-radius: 4px;
            background-color: #207d87;
            /* teal */
            color: #fff;
            text-decoration: none;
            font-size: 0.9rem;
            transition: background-color 0.3s ease, transform 0.2s ease;
        }

        .logout-link:hover {
            background-color: #145c63;
            /* darker teal */
            transform: translateY(-2px);
            text-decoration: none;
        }
    </style>

</head>

<body class="<?= strtolower($user_role) ?>-theme">
    <!-- Toast Container for notifications -->
    <div class="toast-container" id="toastContainer"></div>

    <!-- Sidebar Navigation -->
    <div class="sidebar <?= strtolower($user_role) ?>-sidebar">
        <!-- Brand -->
        <div class="sidebar-brand">
            <div class="brand-icon">
                <i class="fas fa-heartbeat"></i>
            </div>
            <a href="<?= BASE_URL ?>" class="brand-link">ASAA Healthcare</a>
            <div class="text-light opacity-75">
                <?= ucfirst(strtolower($user_role)) ?> Portal
            </div>
        </div>

        <!-- Navigation Menu -->
        <nav class="sidebar-nav">
            <ul class="nav flex-column">
                <?php if ($user_role === 'patient'): ?>
                    <!-- Patient Navigation -->
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'patient.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/dashboard/patient.php">
                            <i class="fas fa-chart-line"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'book.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/appointments/book.php">
                            <i class="fas fa-calendar-plus"></i>
                            <span>Book Appointment</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page === 'appointments.php' && $current_directory === 'patient') ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/patient/appointments.php">
                            <i class="fas fa-calendar-alt"></i>
                            <span>My Appointments</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'profile.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/patient/profile.php">
                            <i class="fas fa-user-circle"></i>
                            <span>My Profile</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'medical-records.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/patient/medical-records.php">
                            <i class="fas fa-file-medical-alt"></i>
                            <span>Medical Records</span>
                        </a>
                    </li>

                <?php elseif ($user_role === 'doctor'): ?>
                    <!-- Doctor Navigation -->
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'doctor.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/dashboard/doctor.php">
                            <i class="fas fa-chart-line"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page === 'appointments.php' && $current_directory === 'doctor') ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/doctor/appointments.php">
                            <i class="fa fa-address-book"></i>
                            <span>My Appointments</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page === 'schedule.php' && $current_directory === 'doctor') ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/doctor/schedule.php">
                            <i class="fas fa-calendar-check"></i>
                            <span>My Schedule</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'patients.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/doctor/patients.php">
                            <i class="fas fa-users"></i>
                            <span>My Patients</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'consultations.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/doctor/consultations.php">
                            <i class="fas fa-stethoscope"></i>
                            <span>Consultations</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'profile.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/doctor/profile.php">
                            <i class="fas fa-user-md"></i>
                            <span>My Profile</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'medical-records.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/doctor/medical-records.php">
                            <i class="fa fa-plus-square"></i>
                            <span>Medical Records</span>
                        </a>
                    </li>

                <?php elseif ($user_role === 'admin'): ?>
                    <!-- Admin Navigation -->
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'admin.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/dashboard/admin.php">
                            <i class="fas fa-chart-line"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <!-- APPOINTMENTS LINK FOR ADMIN -->
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'manage.php' && $current_directory === 'appointments' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/appointments/manage.php">
                            <i class="fas fa-calendar-check"></i>
                            <span>Appointments</span>
                            <?php
                            // Requires the Database class to be included/defined
                            try {
                                global $db;

                                // Base query for appointments in REVIEW status
                                $reviewQuery = "SELECT COUNT(*) FROM appointments WHERE status = 'REVIEW'";
                                $queryParams = [];

                                // If the user is not an admin, filter by their doctor_id.
                                // This assumes 'staff' or 'doctor' roles only see appointments assigned to them.
                                if ($user_role !== 'admin') {
                                    $reviewQuery .= " AND doctor_id = :user_id";
                                    $queryParams[':user_id'] = $user_id;
                                }

                                $stmt = $db->prepare($reviewQuery);
                                $stmt->execute($queryParams);
                                $reviewCount = $stmt->fetchColumn();

                                if ($reviewCount > 0):
                            ?>
                                    <span class="badge bg-warning text-dark ms-4" title="<?= $reviewCount ?> appointments awaiting review"><?= $reviewCount ?></span>
                            <?php
                                endif;
                            } catch (Exception $e) {
                                error_log("Appointments Review count error: " . $e->getMessage());
                                // Fail silently on the UI if DB connection or query fails
                            }
                            ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'users.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/public/admin/users/users.php">
                            <i class="fas fa-users-cog"></i>
                            <span>User Management</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'patients.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/public/staff/patients.php">
                            <i class="fa fa-user-plus"></i>
                            <span>Patients Management</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'schedule-management.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/public/staff/schedule-management.php">
                            <i class="fas fa-user-md"></i>
                            <span>Doctor Schedule Management</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'manage.php' && $current_directory === 'payments' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/payments/manage.php">
                            <i class="fas fa-credit-card"></i>
                            <span>Process Payments</span>
                            <?php
                            try {
                                $paymentProcessor = new PaymentProcessor();
                                $stats = $paymentProcessor->getPaymentStats($user_id, $user_role);
                                $pendingCount = $stats['pending_cash_payments']['count'] ?? 0;
                                if ($pendingCount > 0):
                            ?>
                                    <span class="badge bg-warning text-dark ms-1"><?= $pendingCount ?></span>
                            <?php
                                endif;
                            } catch (Exception $e) {
                                error_log("Staff payment stats error: " . $e->getMessage());
                            }
                            ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'reports.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/public/admin/reports.php">
                            <i class="fas fa-chart-bar"></i>
                            <span>Reports</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'settings.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/public/admin/settings.php">
                            <i class="fa fa-cog"></i>
                            <span>Settings & Backup</span>
                        </a>
                    </li>


                <?php elseif ($user_role === 'staff'): ?>
                    <!-- Staff Navigation -->
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'staff.php' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/dashboard/staff.php">
                            <i class="fas fa-chart-line"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <!-- APPOINTMENTS LINK FOR STAFF -->
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === 'manage.php' && $current_directory === 'appointments' ? 'active' : '' ?>"
                            href="<?= BASE_URL ?>/views/appointments/manage.php">
                            <i class="fas fa-calendar-check"></i>
                            <span>Appointments</span>
                            <?php
                            // Requires the Database class to be included/defined
                            try {
                                global $db;

                                // Base query for appointments in REVIEW status
                                $reviewQuery = "SELECT COUNT(*) FROM appointments WHERE status = 'REVIEW'";
                                $queryParams = [];

                                // If the user is not an admin, filter by their doctor_id.
                                // This assumes 'staff' or 'doctor' roles only see appointments assigned to them.
                                if ($user_role !== 'staff') {
                                    $reviewQuery .= " AND doctor_id = :user_id";
                                    $queryParams[':user_id'] = $user_id;
                                }

                                $stmt = $db->prepare($reviewQuery);
                                $stmt->execute($queryParams);
                                $reviewCount = $stmt->fetchColumn();

                                if ($reviewCount > 0):
                            ?>
                                    <span class="badge bg-warning text-dark ms-4" title="<?= $reviewCount ?> appointments awaiting review"><?= $reviewCount ?></span>
                            <?php
                                endif;
                            } catch (Exception $e) {
                                error_log("Appointments Review count error: " . $e->getMessage());
                                // Fail silently on the UI if DB connection or query fails
                            }
                            ?>
                        </a>
                    </li>
                    <?php if (PermissionManager::hasPermission($user_id, 'view_patients')): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $current_page === 'patients.php' ? 'active' : '' ?>"
                                href="<?= BASE_URL ?>/public/staff/patients.php">
                                <i class="fas fa-user-plus"></i>
                                <span>Patient Management</span>
                            </a>
                        </li>
                    <?php endif; ?>
                    <?php if (PermissionManager::hasPermission($user_id, 'view_schedules') || PermissionManager::hasPermission($user_id, 'edit_schedules')): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $current_page === 'schedule-management.php' && $current_directory === 'payments' ? 'active' : '' ?>"
                                href="<?= BASE_URL ?>/public/staff/schedule-management.php">
                                <i class="fas fa-user-md"></i>
                                <span>Doctor Schedule Management</span>
                            </a>
                        </li>
                    <?php endif; ?>
                    <!-- UPDATED: Link to unified manage.php for staff with permission-based access -->
                    <?php if (PermissionManager::hasPermission($user_id, 'process_payments') || PermissionManager::hasPermission($user_id, 'manage_payments')): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $current_page === 'manage.php' && $current_directory === 'payments' ? 'active' : '' ?>"
                                href="<?= BASE_URL ?>/views/payments/manage.php">
                                <i class="fas fa-money-bill-wave"></i>
                                <span>Process Payments</span>
                                <?php
                                try {
                                    $paymentProcessor = new PaymentProcessor();
                                    $stats = $paymentProcessor->getPaymentStats($user_id, $user_role);
                                    $pendingCount = $stats['pending_cash_payments']['count'] ?? 0;
                                    if ($pendingCount > 0):
                                ?>
                                        <span class="badge bg-warning text-dark ms-1"><?= $pendingCount ?></span>
                                <?php endif;
                                } catch (Exception $e) {
                                    error_log("Staff payment stats error: " . $e->getMessage());
                                }
                                ?>
                            </a>
                        </li>
                        <?php endif; ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $current_page === 'profile.php' ? 'active' : '' ?>"
                                href="<?= BASE_URL ?>/views/staff/profile.php">
                                <i class="fas fa-user"></i>
                                <span>Profile</span>
                            </a>
                        </li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>

    <!-- Main Content Area -->
    <div class="main-content">
        <!-- Top Header -->
        <div class="top-header py-2 px-3 border-bottom">
            <div class="d-flex justify-content-between align-items-center">
                <!-- Page Title + Subtitle -->
                <div>
                    <h4 class="page-title mb-0 d-flex align-items-center">
                        <i class="fas fa-<?= $user_role === 'patient' ? 'chart-line' : ($user_role === 'doctor' ? 'stethoscope' : ($user_role === 'admin' ? 'cogs' : 'clipboard-check')) ?> me-2"></i>
                        <?= $page_title ?>
                    </h4>
                    <?php if ($page_title !== 'ASAA Healthcare'): ?>
                        <small class="page-subtitle text-muted">
                            <?php
                            $descriptions = [
                                'Patient Dashboard' => 'Manage your healthcare journey',
                                'Doctor Dashboard' => 'Manage your practice and patients',
                                'Admin Dashboard' => 'System administration and oversight',
                                'Staff Dashboard' => 'Administrative support and operations',
                                'Book Appointment' => 'Schedule your healthcare visit',
                                'My Appointments' => 'View and manage your appointments',
                                'Manage Appointments' => 'Oversee all system appointments',
                                'My Profile' => 'Update your personal information',
                                'Medical Records' => 'View your health history',
                                'Payment Management' => 'Manage and process patient payments'
                            ];
                            echo $descriptions[$page_title] ?? 'ASAA Healthcare Management System';
                            ?>
                        </small>
                    <?php endif; ?>
                </div>

                <!-- User Info + Logout -->
                <?php if ($user_role !== ''): ?>
                    <div class="user-info d-flex align-items-center">
                        <div class="me-3 text-start">
                            <strong class="asaa-text-primary"><?= htmlspecialchars($user_name) ?></strong><br>
                            <small class="text-muted"><?= date('l, F j, Y') ?></small>
                        </div>

                        <div class="user-avatar user-avatar-sm me-3">
                            <img style="object-fit: cover; object-position: top center;"
                                src="<?= ($profile_image && file_exists(dirname(__DIR__) . '/' . $profile_image))
                                            ? BASE_URL . '/' . htmlspecialchars($profile_image)
                                            : BASE_URL . '/uploads/profile_images/user-profile.jpg' ?>"
                                alt="<?= htmlspecialchars($user_name) ?>"
                                title="<?= htmlspecialchars($user_name) ?>"
                                class="rounded-circle" width="40" height="40" style="object-fit: cover;">
                        </div>

                        <div class="logout-btn">
                            <a href="<?= BASE_URL ?>/controllers/AuthController.php?action=logout" class="logout-link">
                                <i class="fas fa-sign-out-alt me-1"></i> Logout
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Page Content Starts Here -->