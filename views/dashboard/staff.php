<?php
/**
 * MODERN LUXURY STAFF DASHBOARD - ASAA Healthcare
 * Professional UI with Analytics & Charts
 */

session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../classes/PermissionManager.php';

requireLogin();

// Check staff role using correct session variable
if (strtolower($_SESSION['user_role']) !== 'staff') {
    $_SESSION['error'] = 'Access denied - Staff access required';
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// FORCE INITIALIZE ALL STATS - GUARANTEED NO UNDEFINED INDEX
$today_total = 0;
$pending_reviews = 0;
$today_revenue = 0;
$completed_today = 0;
$pending_payments = 0;

// Get staff profile
$staff_name = $_SESSION['user_name'];
$staff_position = 'Staff Member';
$staffId = $_SESSION['user_id'];

// Chart data arrays
$weekly_appointments = [0, 0, 0, 0, 0, 0, 0];
$appointment_statuses = ['COMPLETED' => 0, 'REVIEW' => 0, 'CANCELLED' => 0, 'PENDING' => 0];

try {
    global $db; // $db is already available from config.php

    // Get staff name and position (Corrected Query)
    $stmt = $db->prepare("
        SELECT u.first_name, u.last_name, sp.position_name 
        FROM users u 
        LEFT JOIN staff_positions sp ON u.position_id = sp.position_id 
        WHERE u.user_id = ?
    ");
    $stmt->execute([$staffId]);
    $staff = $stmt->fetch();
    if ($staff) {
        $staff_name = $staff['first_name'] . ' ' . $staff['last_name'];
        $staff_position = $staff['position_name'] ?: 'Staff Member';
    }

    // Count today's appointments
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM appointments WHERE appointment_date = CURDATE()");
    $stmt->execute();
    $result = $stmt->fetch();
    if ($result) $today_total = (int)$result['total'];

    // Count pending reviews
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM appointments WHERE status = 'REVIEW'");
    $stmt->execute();
    $result = $stmt->fetch();
    if ($result) $pending_reviews = (int)$result['total'];

    // Calculate today's revenue
    $stmt = $db->prepare("
        SELECT SUM(COALESCE(dd.consultation_fee, 1500)) as total 
        FROM appointments a
        LEFT JOIN doctor_details dd ON a.doctor_id = dd.user_id
        WHERE a.appointment_date = CURDATE()
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    if ($result) $today_revenue = (float)$result['total'];

    // Count completed today
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM appointments WHERE appointment_date = CURDATE() AND status = 'COMPLETED'");
    $stmt->execute();
    $result = $stmt->fetch();
    if ($result) $completed_today = (int)$result['total'];

    // Count pending payments
    $stmt = $db->prepare("
        SELECT COUNT(*) as total 
        FROM appointments a
        LEFT JOIN payments p ON a.appointment_id = p.appointment_id
        WHERE COALESCE(p.payment_status, 'PENDING') IN ('PENDING', 'FAILED') AND payment_method = 'CASH'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    if ($result) $pending_payments = (int)$result['total'];

    // Get weekly appointment data for chart
    $stmt = $db->prepare("
        SELECT DAYOFWEEK(appointment_date) as day_num, COUNT(*) as total
        FROM appointments
        WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        GROUP BY DAYOFWEEK(appointment_date)
    ");
    $stmt->execute();
    while ($row = $stmt->fetch()) {
        $day_index = ($row['day_num'] + 5) % 7; // Convert MySQL day to Monday-start
        $weekly_appointments[$day_index] = (int)$row['total'];
    }

    // Get appointment status distribution for chart
    $stmt = $db->prepare("
        SELECT status, COUNT(*) as count
        FROM appointments
        WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY status
    ");
    $stmt->execute();
    while ($row = $stmt->fetch()) {
        if (isset($appointment_statuses[$row['status']])) {
            $appointment_statuses[$row['status']] = (int)$row['count'];
        }
    }
} catch (Exception $e) {
    error_log("Staff stats error: " . $e->getMessage());
    // All stats already initialized to 0 above
}

// ** FIX: Include header file AFTER all PHP logic **
require_once __DIR__ . '/../../includes/header.php';
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<style>
    :root {
        --primary-teal: #207d87;
        --dark-teal: #15545c;
        --light-teal: #e0f2f4;
        --gold: #d4af37;
        --dark-bg: #1a1a2e;
        --card-bg: #ffffff;
        --text-dark: #2d3748;
        --text-muted: #718096;
        --success: #28a745;
        --warning: #ffc107;
        --danger: #dc3545;
        --info: #17a2b8;
    }

    /* Style the main content area provided by header.php */
    .main-content {
        background: linear-gradient(135deg, var(--light-teal) 0%, #f8f9fa 100%);
    }

    /* Luxury Cards */
    .luxury-card {
        background: var(--card-bg);
        border-radius: 16px;
        padding: 1.5rem;
        box-shadow: 0 8px 32px rgba(32, 125, 135, 0.12);
        border: 1px solid rgba(32, 125, 135, 0.08);
        transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        position: relative;
        overflow: hidden;
    }

    .luxury-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 4px;
        background: linear-gradient(90deg, var(--primary-teal), var(--gold));
    }

    .luxury-card:hover {
        transform: translateY(-8px);
        box-shadow: 0 16px 48px rgba(32, 125, 135, 0.2);
    }

    /* Stat Cards */
    .stat-card {
        background: linear-gradient(135deg, var(--card-bg) 0%, rgba(255, 255, 255, 0.9) 100%);
        border-radius: 20px;
        padding: 2rem;
        position: relative;
        overflow: hidden;
        border: none;
        box-shadow: 0 10px 40px rgba(32, 125, 135, 0.15);
        transition: all 0.3s ease;
    }

    .stat-card::after {
        content: '';
        position: absolute;
        top: -50%;
        right: -50%;
        width: 200%;
        height: 200%;
        background: radial-gradient(circle, rgba(32, 125, 135, 0.03) 0%, transparent 70%);
        transition: all 0.5s ease;
    }

    .stat-card:hover::after {
        top: -30%;
        right: -30%;
    }

    .stat-card:hover {
        transform: translateY(-10px) scale(1.02);
        box-shadow: 0 20px 60px rgba(32, 125, 135, 0.25);
    }

    .stat-icon {
        width: 70px;
        height: 70px;
        border-radius: 18px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 2rem;
        margin-bottom: 1rem;
        position: relative;
        z-index: 1;
    }

    .stat-primary {
        background: linear-gradient(135deg, var(--primary-teal), var(--dark-teal));
        color: white;
    }

    .stat-warning {
        background: linear-gradient(135deg, #ffc107, #ff9800);
        color: white;
    }

    .stat-success {
        background: linear-gradient(135deg, #28a745, #20c997);
        color: white;
    }

    .stat-info {
        background: linear-gradient(135deg, #17a2b8, #138496);
        color: white;
    }

    .stat-label {
        font-size: 0.85rem;
        color: var(--text-muted);
        text-transform: uppercase;
        letter-spacing: 1px;
        font-weight: 600;
        margin-bottom: 0.5rem;
    }

    .stat-value {
        font-size: 2.5rem;
        font-weight: 800;
        color: var(--text-dark);
        line-height: 1;
        margin-bottom: 0.5rem;
    }

    .stat-subtitle {
        font-size: 0.9rem;
        color: var(--text-muted);
        font-weight: 500;
    }

    /* Welcome Header */
    .welcome-section {
        background: linear-gradient(135deg, var(--primary-teal) 0%, var(--dark-teal) 100%);
        border-radius: 24px;
        padding: 2.5rem;
        color: white;
        margin-bottom: 2rem;
        position: relative;
        overflow: hidden;
        box-shadow: 0 12px 48px rgba(32, 125, 135, 0.3);
    }

    .welcome-section::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -10%;
        width: 400px;
        height: 400px;
        background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
        border-radius: 50%;
    }

    .welcome-title {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 0.5rem;
        position: relative;
        z-index: 1;
    }

    .welcome-subtitle {
        font-size: 1rem;
        opacity: 0.9;
        position: relative;
        z-index: 1;
    }

    /* Quick Actions */
    .quick-action-btn {
        background: white;
        border-radius: 16px;
        padding: 1.5rem 1rem;
        text-align: center;
        transition: all 0.3s ease;
        border: 2px solid rgba(32, 125, 135, 0.1);
        text-decoration: none;
        display: block;
        height: 100%;
        box-shadow: 0 4px 16px rgba(32, 125, 135, 0.08);
    }

    .quick-action-btn:hover {
        transform: translateY(-8px) scale(1.05);
        box-shadow: 0 12px 32px rgba(32, 125, 135, 0.2);
        border-color: var(--primary-teal);
    }

    .quick-action-icon {
        font-size: 2.5rem;
        background: linear-gradient(135deg, #20c997, var(--gold));
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        margin-bottom: 0.75rem;
    }

    .quick-action-label {
        font-size: 0.9rem;
        font-weight: 600;
        color: var(--text-dark);
    }

    /* Charts */
    .chart-container {
        position: relative;
        height: 300px;
        padding: 1.5rem;
        background: white;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(32, 125, 135, 0.08);
    }

    .section-title {
        font-size: 1.3rem;
        font-weight: 700;
        color: var(--text-dark);
        margin-bottom: 1.5rem;
        position: relative;
        padding-left: 1rem;
    }

    .section-title::before {
        content: '';
        position: absolute;
        left: 0;
        top: 50%;
        transform: translateY(-50%);
        width: 4px;
        height: 70%;
        background: linear-gradient(180deg, var(--primary-teal), var(--gold));
        border-radius: 2px;
    }

    /* Appointment Preview */
    .appointment-card {
        background: white;
        border-radius: 12px;
        padding: 1.5rem;
        margin-bottom: 1rem;
        border-left: 4px solid var(--primary-teal);
        transition: all 0.3s ease;
    }

    .appointment-card:hover {
        transform: translateX(8px);
        box-shadow: 0 8px 24px rgba(32, 125, 135, 0.15);
    }

    /* Badge */
    .luxury-badge {
        background: linear-gradient(135deg, #20c997, #20c93cff);
        color: white;
        padding: 0.5rem 1rem;
        border-radius: 20px;
        font-size: 0.85rem;
        font-weight: 600;
        display: inline-block;
        box-shadow: 0 4px 12px rgba(32, 125, 135, 0.3);
    }

    /* Animations */
    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(30px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .fade-in-up {
        animation: fadeInUp 0.6s ease-out forwards;
    }

    .fade-in-up-delay-1 {
        animation-delay: 0.1s;
        opacity: 0;
    }

    .fade-in-up-delay-2 {
        animation-delay: 0.2s;
        opacity: 0;
    }

    .fade-in-up-delay-3 {
        animation-delay: 0.3s;
        opacity: 0;
    }

    .fade-in-up-delay-4 {
        animation-delay: 0.4s;
        opacity: 0;
    }

    @media (max-width: 768px) {
        .stat-value {
            font-size: 2rem;
        }

        .welcome-title {
            font-size: 1.5rem;
        }

        .chart-container {
            height: 250px;
        }
    }
</style>

<div class="container-fluid px-2 py-4">

    <div class="welcome-section fade-in-up">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="welcome-title">
                    <i class="fas fa-hand-sparkles me-2"></i>
                    Welcome back, <?= htmlspecialchars($staff_name) ?>
                </h1>
                <p class="welcome-subtitle mb-0">
                    <i class="fas fa-briefcase me-2"></i><?= htmlspecialchars($staff_position) ?> •
                    <i class="fas fa-calendar ms-2 me-2"></i><?= date('l, F j, Y') ?>
                </p>
            </div>
            <div class="col-md-4 text-md-end mt-3 mt-md-0">
                <span class="luxury-badge">
                    <i class="fas fa-check-circle me-2"></i>System Online
                </span>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-md-6 fade-in-up fade-in-up-delay-1">
            <div class="stat-card">
                <div class="stat-icon stat-primary">
                    <i class="fas fa-calendar-day"></i>
                </div>
                <div class="stat-label">Today's Total</div>
                <div class="stat-value"><?= number_format($today_total) ?></div>
                <div class="stat-subtitle">Appointments scheduled</div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 fade-in-up fade-in-up-delay-2">
            <div class="stat-card">
                <div class="stat-icon stat-warning">
                    <i class="fas fa-exclamation-circle"></i>
                </div>
                <div class="stat-label">Pending Reviews</div>
                <div class="stat-value"><?= number_format($pending_reviews) ?></div>
                <div class="stat-subtitle">Need attention</div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 fade-in-up fade-in-up-delay-3">
            <div class="stat-card">
                <div class="stat-icon stat-success">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div class="stat-label">Today Revenue</div>
                <div class="stat-value">Rs. <?= number_format($today_revenue, 0) ?></div>
                <div class="stat-subtitle">Expected revenue</div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 fade-in-up fade-in-up-delay-4">
            <div class="stat-card">
                <div class="stat-icon stat-info">
                    <i class="fas fa-credit-card"></i>
                </div>
                <div class="stat-label">Pending Payments</div>
                <div class="stat-value"><?= number_format($pending_payments) ?></div>
                <div class="stat-subtitle">Awaiting processing</div>
            </div>
        </div>
    </div>

    <div class="luxury-card mb-4 fade-in-up">
        <h5 class="section-title">
            <i class="fas fa-bolt"></i> Quick Actions
        </h5>
        <div class="row g-3 justify-content-center">
            <div class="col-lg-2 col-md-4 col-6">
                <a href="<?= BASE_URL ?>/public/staff/patients-add.php" class="quick-action-btn">
                    <div class="quick-action-icon"><i class="fas fa-user-plus"></i></div>
                    <div class="quick-action-label">Register Patient</div>
                </a>
            </div>
            <div class="col-lg-2 col-md-4 col-6">
                <a href="<?= BASE_URL ?>/views/appointments/manage.php" class="quick-action-btn">
                    <div class="quick-action-icon"><i class="fas fa-calendar-check"></i></div>
                    <div class="quick-action-label">Appointments</div>
                </a>
            </div>
            <div class="col-lg-2 col-md-4 col-6">
                <a href="<?= BASE_URL ?>/views/payments/manage.php" class="quick-action-btn">
                    <div class="quick-action-icon"><i class="fas fa-credit-card"></i></div>
                    <div class="quick-action-label">Payments</div>
                </a>
            </div>
            <div class="col-lg-2 col-md-4 col-6">
                <a href="<?= BASE_URL ?>/views/staff/profile.php" class="quick-action-btn">
                    <div class="quick-action-icon"><i class="fas fa-user-cog"></i></div>
                    <div class="quick-action-label">My Profile</div>
                </a>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-8 fade-in-up">
            <div class="luxury-card">
                <h5 class="section-title">
                    <i class="fas fa-chart-line"></i> Weekly Appointments
                </h5>
                <div class="chart-container">
                    <canvas id="weeklyAppointmentsChart"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-4 fade-in-up">
            <div class="luxury-card">
                <h5 class="section-title">
                    <i class="fas fa-chart-pie"></i> Status Distribution
                </h5>
                <div class="chart-container">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8 fade-in-up">
            <div class="luxury-card">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="section-title mb-0">
                        <i class="fas fa-calendar-day"></i> Today's Overview
                    </h5>
                </div>
                <?php if ($today_total == 0): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-calendar-times" style="font-size: 4rem; color: var(--text-muted); opacity: 0.3;"></i>
                        <p class="mt-3 text-muted">No appointments scheduled for today.</p>
                    </div>
                <?php else: ?>
                    <div class="appointment-card">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 style="color: var(--primary-teal); font-weight: 700;">
                                    <i class="fas fa-check-circle me-2"></i><?= $today_total ?> Appointments Today
                                </h6>
                                <p class="mb-0 text-muted">Total appointments scheduled for <?= date('F j, Y') ?></p>
                            </div>
                            <a href="<?= BASE_URL ?>/views/appointments/manage.php" class="btn" style="background: linear-gradient(135deg, var(--primary-teal), var(--dark-teal)); color: white; border-radius: 12px;">
                                <i class="fas fa-eye me-2"></i>View Details
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-lg-4 fade-in-up">
            <div class="luxury-card">
                <h5 class="section-title">
                    <i class="fas fa-money-check-alt"></i> Payment Status
                </h5>
                <div class="text-center py-4">
                    <?php if ($pending_payments > 0): ?>
                        <div class="stat-icon stat-warning mx-auto mb-3">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <h3 style="color: var(--warning); font-weight: 800;"><?= $pending_payments ?></h3>
                        <p class="text-muted mb-3">Payments need processing</p>
                        <a href="<?= BASE_URL ?>/views/payments/manage.php" class="btn" style="background: linear-gradient(135deg, var(--success), #20c997); color: white; border-radius: 20px; padding: 0.75rem 2rem;">
                            <i class="fas fa-money-bill me-2"></i>Process Now
                        </a>
                    <?php else: ?>
                        <div class="stat-icon stat-success mx-auto mb-3">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <h5 style="color: var(--success); font-weight: 700;">All Clear!</h5>
                        <p class="text-muted mb-0">All payments are up to date</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Weekly Appointments Chart
    const weeklyCtx = document.getElementById('weeklyAppointmentsChart').getContext('2d');
    new Chart(weeklyCtx, {
        type: 'line',
        data: {
            labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
            datasets: [{
                label: 'Appointments',
                data: <?= json_encode($weekly_appointments) ?>,
                borderColor: '#207d87',
                backgroundColor: 'rgba(32, 125, 135, 0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#207d87',
                pointBorderColor: '#fff',
                pointBorderWidth: 3,
                pointRadius: 6,
                pointHoverRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    backgroundColor: '#207d87',
                    padding: 12,
                    borderRadius: 8,
                    titleFont: {
                        size: 14,
                        weight: 'bold'
                    },
                    bodyFont: {
                        size: 13
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1,
                        font: {
                            size: 12
                        }
                    },
                    grid: {
                        color: 'rgba(32, 125, 135, 0.1)'
                    }
                },
                x: {
                    ticks: {
                        font: {
                            size: 12,
                            weight: '600'
                        }
                    },
                    grid: {
                        display: false
                    }
                }
            }
        }
    });

    // Status Distribution Chart
    const statusCtx = document.getElementById('statusChart').getContext('2d');
    new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: ['Completed', 'Review', 'Cancelled', 'Pending'],
            datasets: [{
                data: [
                    <?= $appointment_statuses['COMPLETED'] ?>,
                    <?= $appointment_statuses['REVIEW'] ?>,
                    <?= $appointment_statuses['CANCELLED'] ?>,
                    <?= $appointment_statuses['PENDING'] ?>
                ],
                backgroundColor: [
                    '#28a745',
                    '#ffc107',
                    '#dc3545',
                    '#17a2b8'
                ],
                borderWidth: 3,
                borderColor: '#fff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        padding: 15,
                        font: {
                            size: 12,
                            weight: '600'
                        },
                        usePointStyle: true,
                        pointStyle: 'circle'
                    }
                },
                tooltip: {
                    backgroundColor: '#207d87',
                    padding: 12,
                    borderRadius: 8,
                    titleFont: {
                        size: 14,
                        weight: 'bold'
                    },
                    bodyFont: {
                        size: 13
                    }
                }
            }
        }
    });
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>