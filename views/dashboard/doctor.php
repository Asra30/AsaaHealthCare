<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/DoctorController.php';

// Check authentication and role
requireLogin();

if ($_SESSION['user_role'] !== 'doctor') {
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

$doctorId = $_SESSION['user_id'];
$doctorController = new DoctorController();
$appointmentRepository = new AppointmentRepository();
$appointments = $appointmentRepository->getByDoctor($doctorId);

// Get today's appointments
$todayAppointmentsList = array_filter($appointments, function ($appointment) {
    return $appointment['appointment_date'] === date('Y-m-d');
});


try {
    global $db;
    $stmt = $db->prepare("
        SELECT u.first_name, u.last_name, u.email, u.mobile_number,
               dd.specialization_id, dd.consultation_fee, dd.experience_years, 
               dd.qualifications, dd.bio, s.specialization_name,
               up.profile_image
        FROM users u 
        JOIN doctor_details dd ON u.user_id = dd.user_id 
        JOIN specializations s ON dd.specialization_id = s.specialization_id 
        LEFT JOIN user_profiles up ON u.user_id = up.user_id
        WHERE u.user_id = ?
    ");
    $stmt->execute([$doctorId]);
    $doctorProfile = $stmt->fetch();
} catch (Exception $e) {
    $doctorProfile = null;
    error_log("Doctor profile error: " . $e->getMessage());
}


// Get dashboard data
$dashboardData = $doctorController->getDashboardData($doctorId);

if (!$dashboardData['success']) {
    error_log("Dashboard data error: " . $dashboardData['message']);
    $dashboardData = [
        'success' => true,
        'data' => [
            'totalAppointments' => 0,
            'todayAppointments' => 0,
            'upcomingCount' => 0,
            'completedCount' => 0,
            'pendingCount' => 0,
            'todayRevenue' => 0,
            'monthlyRevenue' => 0,
            'todaySchedule' => [],
            'recentPatients' => []
        ]
    ];
}

$data = $dashboardData['data'];

// Get revenue data for chart (last 12 months)
try {
    global $db;
    $stmt = $db->prepare("
        SELECT 
            DATE_FORMAT(a.appointment_date, '%Y-%m') as month,
            DATE_FORMAT(a.appointment_date, '%b %Y') as month_label,
            COALESCE(SUM(dd.consultation_fee), 0) as revenue
        FROM appointments a
        JOIN doctor_details dd ON a.doctor_id = dd.user_id
        WHERE a.doctor_id = ? AND a.status = 'COMPLETED'
        AND a.appointment_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        GROUP BY DATE_FORMAT(a.appointment_date, '%Y-%m')
        ORDER BY DATE_FORMAT(a.appointment_date, '%Y-%m') ASC
    ");
    $stmt->execute([$doctorId]);
    $revenueData = $stmt->fetchAll();
} catch (Exception $e) {
    $revenueData = [];
    error_log("Revenue data error: " . $e->getMessage());
}

// Format revenue data for chart
$months = [];
$revenues = [];
foreach ($revenueData as $entry) {
    $months[] = $entry['month_label'];
    $revenues[] = (float)$entry['revenue'];
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="container-fluid px-4 py-2">
    <!-- Welcome Message (Simple) -->
    <div class="mb-4">
        <h2 class="mb-1" style="color: #207d87; font-weight: 600;">
            Welcome back to your dashboard
        </h2>
        <p class="mb-2 fw-bold">
            <?= $doctorProfile ? 'Dr. ' . htmlspecialchars($doctorProfile['first_name'] . ' ' . $doctorProfile['last_name']) : '' ?> •
            <?= $doctorProfile ? htmlspecialchars($doctorProfile['specialization_name']) : 'Medical Professional' ?>
            <?= $doctorProfile && $doctorProfile['experience_years'] ? ' • ' . htmlspecialchars($doctorProfile['experience_years']) . 'years experience' : '' ?>
        </p>
        <div class="d-flex align-items-center opacity-75">
            <span class="me-4">
                <i class="fas fa-calendar-day me-2"></i>
                <?= date('l, F j, Y') ?>
            </span>
            <span class="me-4">
                <i class="fas fa-clock me-2"></i>
                <?= date('g:i A') ?>
            </span>
        </div>
    </div>

    <!-- Key Metrics Row -->
    <div class="row mb-4">
        <!-- Today's Revenue Card -->
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card border-0 h-100" style="box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1); overflow: hidden; transition: all 0.3s ease;">
                <div style="border-left: 5px solid #207d87; padding: 1.5rem;">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 small" style="font-weight: 500;">Today's Revenue</p>
                            <h3 class="mb-0" style="color: #207d87; font-weight: 700;">
                                LKR <?= number_format($data['todayRevenue'], 0) ?>
                            </h3>
                        </div>
                        <div style="font-size: 1.8rem; color: #207d87; opacity: 0.15;">
                            <i class="fas fa-rupiah-sign"></i>
                        </div>
                    </div>
                    <small class="text-muted d-block mt-2">
                        <i class="fas fa-arrow-up" style="color: #198754;"></i>
                        <?= $data['todayAppointments'] ?> appointment<?= $data['todayAppointments'] != 1 ? 's' : '' ?>
                    </small>
                </div>
            </div>
        </div>

        <!-- Monthly Revenue Card -->
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card border-0 h-100" style="box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1); overflow: hidden; transition: all 0.3s ease;">
                <div style="border-left: 5px solid #207d87; padding: 1.5rem;">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 small" style="font-weight: 500;">This Month</p>
                            <h3 class="mb-0" style="color: #207d87; font-weight: 700;">
                                LKR <?= number_format($data['monthlyRevenue'], 0) ?>
                            </h3>
                        </div>
                        <div style="font-size: 1.8rem; color: #207d87; opacity: 0.15;">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                    </div>
                    <small class="text-muted d-block mt-2">
                        <i class="fas fa-bar-chart"></i> Monthly total
                    </small>
                </div>
            </div>
        </div>

        <!-- Total Appointments Card -->
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card border-0 h-100" style="box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1); overflow: hidden; transition: all 0.3s ease;">
                <div style="border-left: 5px solid #0dcaf0; padding: 1.5rem;">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 small" style="font-weight: 500;">Total Appointments</p>
                            <h3 class="mb-0" style="color: #0dcaf0; font-weight: 700;">
                                <?= $data['totalAppointments'] ?>
                            </h3>
                        </div>
                        <div style="font-size: 1.8rem; color: #0dcaf0; opacity: 0.15;">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                    </div>
                    <small class="text-muted d-block mt-2">
                        <i class="fas fa-check-circle" style="color: #198754;"></i>
                        <?= $data['completedCount'] ?> completed
                    </small>
                </div>
            </div>
        </div>

        <!-- Pending Appointments Card -->
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card border-0 h-100" style="box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1); overflow: hidden; transition: all 0.3s ease;">
                <div style="border-left: 5px solid #ffc107; padding: 1.5rem;">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 small" style="font-weight: 500;">Pending Review</p>
                            <h3 class="mb-0" style="color: #ffc107; font-weight: 700;">
                                <?= $data['pendingCount'] ?>
                            </h3>
                        </div>
                        <div style="font-size: 1.8rem; color: #ffc107; opacity: 0.15;">
                            <i class="fas fa-hourglass-end"></i>
                        </div>
                    </div>
                    <small class="text-muted d-block mt-2">
                        <i class="fas fa-clock"></i> Awaiting action
                    </small>
                </div>
            </div>
        </div>
    </div>

    
   <div class="row mb-4">
    <!-- Revenue Chart -->
    <div class="col-md-6 mb-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-primary border-0 d-flex align-items-center" 
                 style="border-bottom: 1px solid #f0f0f0;">
                <h5 class="mb-0" style="color: fff; font-weight: 600;">
                    <i class="fas fa-chart-line me-2"></i>
                    Revenue Overview (Last 12 Months)
                </h5>
            </div>
            <div class="card-body">
                <canvas id="revenueChart" style="max-height: 300px;"></canvas>
            </div>
        </div>
    </div>

    <!-- Today's Schedule -->
    <div class="col-md-6 mb-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center"
                 style="border-bottom: 1px solid #f0f0f0;">
                <h5 class="mb-0" style="color: #207d87; font-weight: 600;">
                    <i class="fas fa-calendar-check me-2"></i>
                    Today's Schedule
                </h5>
                <a href="<?= BASE_URL ?>/views/doctor/appointments.php" 
                   class="btn btn-outline-primary btn-sm">
                    View All Appointments
                </a>
            </div>
            <div class="card-body">
                <?php if (!empty($todayAppointmentsList)): ?>
                    <div class="row">
                        <?php foreach ($todayAppointmentsList as $appointment): ?>
                            <div class="col-md-6 mb-4">
                                <div class="card border-0 shadow-sm h-100">
                                    <div class="card-header d-flex justify-content-between align-items-center"
                                         style="color:black;
                                         background-color: <?= 
                                             ['REVIEW' => '#fff3cd', 
                                             'ACCEPTED' => '#cfffd9ff',
                                              'CONFIRMED' => '#d1ecf1', 
                                              'COMPLETED' => '#d4edda', 
                                              'CANCELLED' => '#f8d7da'][$appointment['status']] ?? '#e2e3e5' ?>;">
                                        <h6 class="mb-0"><?= date('g:i A', strtotime($appointment['time_slot'])) ?></h6>
                                        <span class="badge bg-<?= 
                                            ['REVIEW' => 'warning', 
                                            'ACCEPTED' => 'primary',
                                             'CONFIRMED' => 'info', 
                                             'COMPLETED' => 'success', 
                                             'CANCELLED' => 'danger'][$appointment['status']] ?? 'secondary' ?>">
                                            <?= ucfirst(strtolower($appointment['status'])) ?>
                                        </span>
                                    </div>
                                    <div class="card-body">
                                        <p class="mb-1"><strong><?= htmlspecialchars($appointment['patient_name']) ?></strong></p>
                                        <small class="text-muted">
                                            <?= !empty($appointment['notes']) 
                                                ? htmlspecialchars(substr($appointment['notes'], 0, 100)) . '...' 
                                                : 'No notes available' ?>
                                        </small>
                                        <div class="mt-3 pb-2 d-flex gap-2">
                                            <a href="<?= BASE_URL ?>/views/doctor/patients.php?patient_id=<?= $appointment['patient_id'] ?>"
                                               class="btn btn-outline-primary btn-sm me-2">
                                                <i class="fas fa-user"></i> View Patient
                                            </a>
                                            <?php if ($appointment['status'] !== 'COMPLETED' && $appointment['status'] !== 'CANCELLED'): ?>
                                                <a href="<?= BASE_URL ?>/views/doctor/consultations.php"
                                                   class="btn btn-outline-success btn-sm">
                                                    <i class="fas fa-stethoscope"></i> Start Consultation
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5">
                        <i class="fas fa-calendar-times fa-4x text-muted mb-3"></i>
                        <h5 class="text-muted mb-2">No appointments today</h5>
                        <p class="text-muted mb-3">Enjoy your day off! Check your upcoming schedule for tomorrow.</p>
                        <a href="<?= BASE_URL ?>/views/doctor/appointments.php" class="btn btn-outline-primary">
                            View This Week's Schedule
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

    <!-- Quick Navigation Buttons -->
    <div class="row">
        <div class="col-12">
            <div class="d-flex gap-2 justify-content-center flex-wrap">
                <a href="<?= BASE_URL ?>/views/doctor/appointments.php"
                    class="btn btn-primary"
                    style="background-color: #207d87; border-color: #207d87; transition: all 0.3s ease;">
                    <i class="fas fa-calendar-check me-2"></i>Manage Appointments
                </a>
                <a href="<?= BASE_URL ?>/views/doctor/medical-records.php"
                    class="btn btn-outline-primary"
                    style="border-color:#207d87; color:#207d87; transition:all 0.3s ease;"
                    onmouseover="this.style.color='#fff'; this.style.backgroundColor='#207d87';"
                    onmouseout="this.style.color='#207d87'; this.style.backgroundColor='transparent';">
                    <i class="fas fa-file-medical me-2"></i>Medical Records
                </a>

                <a href="<?= BASE_URL ?>/views/doctor/patients.php"
                    class="btn btn-outline-primary"
                    style="border-color:#207d87; color:#207d87; transition:all 0.3s ease;"
                    onmouseover="this.style.color='#fff'; this.style.backgroundColor='#207d87';"
                    onmouseout="this.style.color='#207d87'; this.style.backgroundColor='transparent';">
                    <i class="fas fa-users me-2"></i>My Patients
                </a>

                <a href="<?= BASE_URL ?>/views/doctor/profile.php"
                    class="btn btn-outline-primary"
                    style="border-color:#207d87; color:#207d87; transition:all 0.3s ease;"
                    onmouseover="this.style.color='#fff'; this.style.backgroundColor='#207d87';"
                    onmouseout="this.style.color='#207d87'; this.style.backgroundColor='transparent';">
                    <i class="fas fa-user-circle me-2"></i>My Profile
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Include Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>

<script>
    // Revenue Chart
    const revenueCtx = document.getElementById('revenueChart')?.getContext('2d');
    if (revenueCtx) {
        const months = <?= json_encode($months) ?>;
        const revenues = <?= json_encode($revenues) ?>;

        const gradientBg = revenueCtx.createLinearGradient(0, 0, 0, 300);
        gradientBg.addColorStop(0, 'rgba(32, 125, 135, 0.2)');
        gradientBg.addColorStop(1, 'rgba(32, 125, 135, 0)');

        new Chart(revenueCtx, {
            type: 'line',
            data: {
                labels: months.length > 0 ? months : ['No data'],
                datasets: [{
                    label: 'Monthly Revenue (LKR)',
                    data: revenues.length > 0 ? revenues : [0],
                    borderColor: '#207d87',
                    backgroundColor: gradientBg,
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointRadius: 6,
                    pointBackgroundColor: '#207d87',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointHoverRadius: 8,
                    pointHoverBackgroundColor: '#186670'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        display: true,
                        labels: {
                            color: '#207d87',
                            font: {
                                weight: '600',
                                size: 12
                            },
                            padding: 15,
                            usePointStyle: true
                        }
                    },
                    filler: {
                        propagate: true
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            color: '#666',
                            callback: function(value) {
                                return 'LKR ' + value.toLocaleString();
                            }
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)',
                            drawBorder: false
                        }
                    },
                    x: {
                        ticks: {
                            color: '#666'
                        },
                        grid: {
                            display: false,
                            drawBorder: false
                        }
                    }
                }
            }
        });
    }
</script>

<style>
    .card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(32, 125, 135, 0.15) !important;
    }

    .btn:hover {
        transform: translateY(-2px);
        transition: all 0.3s ease;
    }
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>