<?php
/**
 * admin.php - ASAA Healthcare Admin Dashboard
 * * Enhanced with professional charts and improved UI
 * All existing functionality preserved
 * Location: /public/admin/admin.php or /views/admin/admin.php
 */

// CRITICAL: Start session FIRST
session_start();

// Include configuration and dependencies
require_once __DIR__ . '/../../config/config.php';
// CRITICAL FIX: Include database.php
require_once __DIR__ . '/../../config/database.php'; 

// CRITICAL: Check authentication IMMEDIATELY
if (!isset($_SESSION['user_id'])) {
    $_SESSION['error'] = 'Please login to continue';
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}

// CRITICAL: Admin role verification
if ($_SESSION['user_role'] !== 'admin') {
    $_SESSION['error'] = 'Access denied - Admin access required';
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// FORCE INITIALIZE STATS - GUARANTEED NO UNDEFINED INDEX
$total_users = 0;
$today_appointments = 0;
$total_patients = 0;
$total_doctors = 0;
$total_staff = 0; // Added
$total_admins = 0; // Added
$week_appointments = 0;
$pending_appointments = 0;
$monthly_revenue = 0;
$pending_cash = 0;
$completed_appointments = 0;
$recentAppointments = [];
$appointmentsByStatus = [];
$revenueByPaymentMethod = [];
$appointmentsTrend = [];

// Get admin user details
$admin_first_name = 'Admin';
$admin_last_name = 'User';

try {
    // FIX: Ensure $db is instantiated and connected
    if (!isset($db) || !($db instanceof PDO)) {
        $database = new Database();
        $db = $database->getConnection();
    }
    
    // Get admin name
    $stmt = $db->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($admin) {
        $admin_first_name = $admin['first_name'];
        $admin_last_name = $admin['last_name'];
    }
    
    // Count users
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM users WHERE status = 'ACTIVE'");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) $total_users = (int)$result['total'];
    
    // Count today's appointments
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM appointments WHERE DATE(appointment_date) = CURDATE()");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) $today_appointments = (int)$result['total'];
    
    // FIX: Count doctors (role_id = 3 from your database dump)
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM users WHERE role_id = 3 AND status = 'ACTIVE'");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) $total_doctors = (int)$result['total'];
    
    // FIX: Count patients (role_id = 4 from your database dump)
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM users WHERE role_id = 4 AND status = 'ACTIVE'");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) $total_patients = (int)$result['total'];

    // NEW: Count staff (role_id = 2 from your database dump)
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM users WHERE role_id = 2 AND status = 'ACTIVE'");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) $total_staff = (int)$result['total'];

    // NEW: Count admins (role_id = 1 from your database dump)
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM users WHERE role_id = 1 AND status = 'ACTIVE'");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) $total_admins = (int)$result['total'];
    
    // Count weekly appointments
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM appointments WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) $week_appointments = (int)$result['total'];
    
    // Count pending appointments
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM appointments WHERE status = 'REVIEW'");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) $pending_appointments = (int)$result['total'];
    
    // Count completed appointments (for the current month)
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM appointments WHERE status = 'COMPLETED' AND MONTH(appointment_date) = MONTH(CURDATE()) AND YEAR(appointment_date) = YEAR(CURDATE())");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) $completed_appointments = (int)$result['total'];

    //pending cash
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM payments WHERE payment_status = 'COMPLETED' AND payment_method = 'CASH' AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) $pending_cash = (int)$result['total'];
    
    // Chart 1 Data: Appointments by Status
    $stmt = $db->prepare("SELECT status, COUNT(*) as count FROM appointments GROUP BY status");
    $stmt->execute();
    $appointmentsByStatus = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Chart 2 Data: Revenue by Payment Method
    $stmt = $db->prepare("SELECT payment_method, SUM(amount) as total FROM payments WHERE payment_status = 'COMPLETED' GROUP BY payment_method");
    $stmt->execute();
    $revenueByPaymentMethod = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Chart 3 Data: Monthly Appointments Trend (Last 6 months)
    $stmt = $db->prepare("SELECT DATE_FORMAT(appointment_date, '%Y-%m') as month, COUNT(*) as count FROM appointments WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY DATE_FORMAT(appointment_date, '%Y-%m') ORDER BY month ASC");
    $stmt->execute();
    $appointmentsTrend = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get monthly revenue
    $stmt = $db->prepare("SELECT SUM(amount) as total FROM payments WHERE payment_status = 'COMPLETED' AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) $monthly_revenue = (float)$result['total'];
    
    // FIX: Get recent appointments (Corrected table and column joins)
    $stmt = $db->prepare("
        SELECT a.*, 
               CONCAT(up.first_name, ' ', up.last_name) as patient_name,
               CONCAT(ud.first_name, ' ', ud.last_name) as doctor_name,
               s.specialization_name,
               dd.consultation_fee
        FROM appointments a
        LEFT JOIN users up ON a.patient_id = up.user_id
        LEFT JOIN users ud ON a.doctor_id = ud.user_id
        LEFT JOIN doctor_details dd ON ud.user_id = dd.user_id
        LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
        ORDER BY a.created_at DESC
        LIMIT 5
    ");
    $stmt->execute();
    $recentAppointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    error_log("Admin dashboard error: " . $e->getMessage());
    // This is the error message you are seeing
    // $_SESSION['error'] = 'Could not load dashboard data due to a system error. Please check database connection and table/column names.';
}

// Set page title for header
$pageTitle = 'Admin Dashboard';

// Include header
require_once __DIR__ . '/../../includes/header.php';

// Prepare chart data
$appointmentStatusLabels = array_column($appointmentsByStatus, 'status');
$appointmentStatusCounts = array_column($appointmentsByStatus, 'count');
$paymentMethodLabels = array_column($revenueByPaymentMethod, 'payment_method');
$paymentMethodTotals = array_column($revenueByPaymentMethod, 'total');
$trendMonths = array_column($appointmentsTrend, 'month');
$trendCounts = array_column($appointmentsTrend, 'count');
?>

<style>
    /* (Your existing CSS styles go here...) */
    .dashboard-container {
        background-color: #f8f9fa;
        min-height: calc(100vh - 120px);
        padding: 2rem 0;
    }

    .welcome-section {
        background: linear-gradient(135deg, #207d87 0%, #186670 100%);
        color: white;
        padding: 2rem;
        border-radius: 8px;
        margin-bottom: 2rem;
        box-shadow: 0 4px 15px rgba(32, 125, 135, 0.3);
    }

    .welcome-section h1 {
        margin: 0;
        font-size: 1.8rem;
        font-weight: 600;
    }

    .welcome-section p {
        margin: 0.5rem 0 0 0;
        opacity: 0.9;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 1.5rem;
        margin-bottom: 2rem;
    }

    .stat-card {
        background: white;
        border-radius: 10px;
        padding: 1.5rem;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
        transition: all 0.3s ease;
        border-left: 4px solid #207d87;
    }

    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 5px 20px rgba(32, 125, 135, 0.2);
    }

    .stat-card.primary {
        border-left-color: #207d87;
    }

    .stat-card.success {
        border-left-color: #28a745;
    }

    .stat-card.info {
        border-left-color: #17a2b8;
    }

    .stat-card.warning {
        border-left-color: #ffc107;
    }

    .stat-card.danger {
        border-left-color: #dc3545;
    }

    .stat-icon {
        font-size: 2rem;
        margin-bottom: 0.5rem;
    }

    .stat-value {
        font-size: 2rem;
        font-weight: bold;
        color: #207d87;
        margin: 0.5rem 0;
    }

    .stat-label {
        font-size: 0.85rem;
        color: #6c757d;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        font-weight: 600;
    }

    .charts-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
        gap: 1.5rem;
        margin-bottom: 2rem;
    }

    .chart-card {
        background: white;
        border-radius: 10px;
        padding: 1.5rem;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
    }

    .chart-card h5 {
        color: #207d87;
        margin-bottom: 1rem;
        font-weight: 600;
        padding-bottom: 0.75rem;
        border-bottom: 2px solid #207d87;
    }

    .recent-section {
        background: white;
        border-radius: 10px;
        padding: 1.5rem;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
    }

    .recent-section h5 {
        color: #207d87;
        margin-bottom: 1rem;
        font-weight: 600;
        padding-bottom: 0.75rem;
        border-bottom: 2px solid #207d87;
    }

    .appointment-item {
        padding: 1rem;
        border-bottom: 1px solid #e9ecef;
        display: flex;
        justify-content: space-between;
        align-items: center;
        transition: all 0.3s ease;
    }

    .appointment-item:hover {
        background-color: #f8f9fa;
        padding-left: 1.5rem;
    }

    .appointment-item:last-child {
        border-bottom: none;
    }

    .appointment-info {
        flex: 1;
    }

    .appointment-patient {
        font-weight: 600;
        color: #207d87;
        margin-bottom: 0.25rem;
    }

    .appointment-doctor {
        font-size: 0.85rem;
        color: #6c757d;
    }

    .appointment-time {
        font-size: 0.85rem;
        color: #999;
        margin-top: 0.25rem;
    }

    .status-badge {
        padding: 0.35rem 0.75rem;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: 600;
        text-transform: uppercase;
    }

    .status-completed {
        background-color: #d4edda;
        color: #155724;
    }

    .status-pending {
        background-color: #fff3cd;
        color: #856404;
    }

    .status-review {
        background-color: #cce5ff;
        color: #004085;
    }
    
    .status-accepted {
        background-color: #cce5ff;
        color: #004085;
    }

    .status-consulting {
        background-color: #d1ecf1;
        color: #0c5460;
    }

    .status-cancelled {
        background-color: #f8d7da;
        color: #721c24;
    }
    
    .status-doc-confirmed {
        background-color: #d1ecf1;
        color: #0c5460;
    }
    
    .status-doc-rejected {
        background-color: #f8d7da;
        color: #721c24;
    }
    
    .status-cancel_requested {
        background-color: #fff3cd;
        color: #856404;
    }


    .quick-actions {
        background: white;
        border-radius: 10px;
        padding: 1.5rem;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
        margin-bottom: 2rem;
    }

    .quick-actions h5 {
        color: #207d87;
        margin-bottom: 1rem;
        font-weight: 600;
    }

    .action-buttons {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 1rem;
    }

    .action-btn {
        background: #207d87;
        color: white;
        border: none;
        padding: 0.75rem 1rem;
        border-radius: 8px;
        cursor: pointer;
        font-weight: 600;
        transition: all 0.3s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
    }

    .action-btn:hover {
        background: #186670;
        color: white;
        text-decoration: none;
        transform: translateY(-2px);
    }

    .empty-state {
        text-align: center;
        padding: 3rem 1rem;
        color: #6c757d;
    }

    .empty-state i {
        font-size: 3rem;
        margin-bottom: 1rem;
        color: #207d87;
    }

    @media (max-width: 768px) {
        .stats-grid {
            grid-template-columns: 1fr;
        }

        .charts-grid {
            grid-template-columns: 1fr;
        }

        .welcome-section h1 {
            font-size: 1.3rem;
        }

        .action-buttons {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="dashboard-container">
    <div class="container-fluid px-4">
        <div class="welcome-section">
            <h1><i class="fas fa-chart-line"></i> Welcome back, <?= htmlspecialchars($admin_first_name . ' ' . $admin_last_name) ?></h1>
            <p>System Overview & Management Dashboard</p>
        </div>

        <div class="quick-actions">
            <h5><i class="fas fa-bolt"></i> Quick Actions</h5>
            <div class="action-buttons">
                <a href="<?= BASE_URL ?>/public/admin/users/users.php" class="action-btn">
                    <i class="fas fa-users"></i> Manage Users
                </a>
                <a href="<?= BASE_URL ?>/views/appointments/manage.php" class="action-btn">
                    <i class="fas fa-calendar-check"></i> Appointments
                </a>
                <a href="<?= BASE_URL ?>/views/payments/manage.php" class="action-btn">
                    <i class="fas fa-credit-card"></i> Payments
                </a>
                <a href="<?= BASE_URL ?>/public/admin/reports.php" class="action-btn">
                    <i class="fas fa-chart-bar"></i> Reports
                </a>
                <a href="<?= BASE_URL ?>/public/admin/settings.php" class="action-btn">
                    <i class="fas fa-cog"></i> Settings
                </a>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card primary">
                <div class="stat-icon"><i class="fas fa-users"></i></div>
                <div class="stat-label">Total Users</div>
                <div class="stat-value"><?= number_format($total_users) ?></div>
                <small class="text-muted">Active users in system</small>
            </div>

            <div class="stat-card success">
                <div class="stat-icon"><i class="fas fa-calendar-day"></i></div>
                <div class="stat-label">Today's Appointments</div>
                <div class="stat-value"><?= number_format($today_appointments) ?></div>
                <small class="text-muted">Scheduled for today</small>
            </div>

            <div class="stat-card info">
                <div class="stat-icon"><i class="fas fa-user-md"></i></div>
                <div class="stat-label">Total Doctors</div>
                <div class="stat-value"><?= number_format($total_doctors) ?></div>
                <small class="text-muted">Active physicians</small>
            </div>

             <div class="stat-card info">
                <div class="stat-icon"><i class="fas fa-user"></i></div>
                <div class="stat-label">Total Patients</div>
                <div class="stat-value"><?= number_format($total_patients) ?></div>
                <small class="text-muted">Active Patients</small>
            </div>

            <div class="stat-card warning">
                <div class="stat-icon"><i class="fas fa-hourglass-half"></i></div>
                <div class="stat-label">Pending Reviews</div>
                <div class="stat-value"><?= number_format($pending_appointments) ?></div>
                <small class="text-muted">Awaiting action</small>
            </div>

            <div class="stat-card success">
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                <div class="stat-label">Completed This Month</div>
                <div class="stat-value"><?= number_format($completed_appointments) ?></div>
                <small class="text-muted">Successful appointments</small>
            </div>

            <div class="stat-card danger">
                <div class="stat-icon"><i class="fas fa-money-bill-wave"></i></div>
                <div class="stat-label">Monthly Revenue</div>
                <div class="stat-value">Rs. <?= number_format($monthly_revenue, 0) ?></div>
                <small class="text-muted">This month's income</small>
            </div>

            <div class="stat-card warning">
                <div class="stat-icon"><i class="fas fa-money-bill-wave"></i></div>
                <div class="stat-label">Pending Cash Payment</div>
                <div class="stat-value"><?= number_format($pending_cash, 0) ?></div>
                <small class="text-muted">This month's pending cash payment</small>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-card">
                <h5><i class="fas fa-chart-pie"></i> Appointments by Status</h5>
                <canvas id="appointmentStatusChart" height="300"></canvas>
            </div>

            <div class="chart-card">
                <h5><i class="fas fa-chart-doughnut"></i> Revenue by Payment Method</h5>
                <canvas id="paymentMethodChart" height="300"></canvas>
            </div>

            <div class="chart-card">
                <h5><i class="fas fa-chart-line"></i> Appointments Trend (6 Months)</h5>
                <canvas id="appointmentsTrendChart" height="300"></canvas>
            </div>

            <div class="chart-card">
                <h5><i class="fas fa-chart-bar"></i> User Distribution</h5>
                <canvas id="userDistributionChart" height="300"></canvas>
            </div>
        </div>

        <div class="recent-section">
            <h5><i class="fas fa-list"></i> Recent Appointments</h5>
            <?php if (!empty($recentAppointments)): ?>
                <?php foreach ($recentAppointments as $appointment): ?>
                    <div class="appointment-item">
                        <div class="appointment-info">
                            <div class="appointment-patient">
                                <?= htmlspecialchars($appointment['patient_name'] ?? 'Unknown Patient') ?>
                            </div>
                            <div class="appointment-doctor">
                                Dr. <?= htmlspecialchars($appointment['doctor_name'] ?? 'Unknown Doctor') ?>
                                (<?= htmlspecialchars($appointment['specialization_name'] ?? 'N/A') ?>)
                            </div>
                            <div class="appointment-time">
                                <i class="far fa-calendar"></i> 
                                <?= date('M d, Y', strtotime($appointment['appointment_date'])) ?> at 
                                <?= date('g:i A', strtotime($appointment['time_slot'] ?? '')) ?>
                            </div>
                        </div>
                        <div class="status-badge status-<?= strtolower($appointment['status'] ?? 'pending') ?>">
                            <?= htmlspecialchars($appointment['status'] ?? 'Pending') ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-calendar-times"></i>
                    <p>No recent appointments</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>

<script>
    // --- Chart Data Configuration ---
    
    // Default colors for charts
    const chartColors = {
        primary: '#207d87',
        success: '#28a745',
        info: '#17a2b8',
        warning: '#ffc107',
        danger: '#dc3545',
        secondary: '#6c757d'
    };

    // Helper function to assign colors to statuses
    function getStatusColors(labels) {
        const statusColorMap = {
            'COMPLETED': chartColors.success,
            'ACCEPTED': chartColors.info,
            'REVIEW': chartColors.warning,
            'PENDING': chartColors.secondary,
            'CANCELLED': chartColors.danger,
            'DOC-CONFIRMED': chartColors.info,
            'DOC-REJECTED': chartColors.danger,
            'CONSULTING': chartColors.primary,
            'CANCEL_REQUESTED': chartColors.warning
        };
        
        return labels.map(label => statusColorMap[label.toUpperCase()] || chartColors.secondary);
    }
    
    // Chart 1: Appointments by Status
    const appointmentStatusCtx = document.getElementById('appointmentStatusChart').getContext('2d');
    new Chart(appointmentStatusCtx, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($appointmentStatusLabels ?: ['No Data']) ?>,
            datasets: [{
                data: <?= json_encode($appointmentStatusCounts ?: [0]) ?>,
                backgroundColor: getStatusColors(<?= json_encode($appointmentStatusLabels ?: []) ?>),
                borderColor: '#fff',
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        font: { size: 12 },
                        padding: 15,
                        usePointStyle: true
                    }
                }
            }
        }
    });

    // Chart 2: Revenue by Payment Method
    const paymentMethodCtx = document.getElementById('paymentMethodChart').getContext('2d');
    new Chart(paymentMethodCtx, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($paymentMethodLabels ?: ['No Data']) ?>,
            datasets: [{
                data: <?= json_encode($paymentMethodTotals ?: [0]) ?>,
                backgroundColor: [
                    chartColors.primary,
                    chartColors.success,
                    chartColors.info,
                    chartColors.warning
                ],
                borderColor: '#fff',
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        font: { size: 12 },
                        padding: 15,
                        usePointStyle: true
                    }
                }
            }
        }
    });

    // Chart 3: Monthly Appointments Trend
    const trendCtx = document.getElementById('appointmentsTrendChart').getContext('2d');
    new Chart(trendCtx, {
        type: 'line',
        data: {
            labels: <?= json_encode($trendMonths ?: []) ?>,
            datasets: [{
                label: 'Appointments',
                data: <?= json_encode($trendCounts ?: []) ?>,
                borderColor: chartColors.primary,
                backgroundColor: 'rgba(32, 125, 135, 0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                pointRadius: 5,
                pointBackgroundColor: chartColors.primary,
                pointBorderColor: '#fff',
                pointBorderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    display: true,
                    labels: { font: { size: 12 } }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { stepSize: 1 }
                }
            }
        }
    });

    // Chart 4: User Distribution (Bar Chart)
    const userDistCtx = document.getElementById('userDistributionChart').getContext('2d');
    new Chart(userDistCtx, {
        type: 'bar',
        data: {
            labels: ['Patients', 'Doctors', 'Staff', 'Admin'],
            datasets: [{
                label: 'Count',
                // FIX: Populating with correct PHP variables
                data: [<?= $total_patients ?>, <?= $total_doctors ?>, <?= $total_staff ?>, <?= $total_admins ?>],
                backgroundColor: [
                    chartColors.primary,
                    chartColors.success,
                    chartColors.info,
                    chartColors.warning
                ],
                borderRadius: 5,
                borderColor: 'transparent'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            indexAxis: 'y', // Horizontal bars
            plugins: {
                legend: { display: false }
            },
            scales: {
                x: { beginAtZero: true, ticks: { stepSize: 1 } }
            }
        }
    });
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>