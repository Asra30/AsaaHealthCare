<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/PatientController.php';

// Check authentication and role using existing pattern
requireLogin();

if ($_SESSION['user_role'] !== 'patient') {
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

$patientController = new PatientController();
$dashboardData = $patientController->getDashboardData($_SESSION['user_id']);

if (!$dashboardData['success']) {
    $error = $dashboardData['message'];
    $dashboardData['data'] = [
        'totalAppointments' => 0,
        'pendingCount' => 0,
        'confirmedCount' => 0,
        'completedCount' => 0,
        'nextAppointment' => null,
        'recentAppointments' => []
    ];
}

$data = $dashboardData['data'];
$nextAppointment = $data['nextAppointment'];
$recentAppointments = $data['recentAppointments'];

// Prepare chart data
$appointmentStats = [
    'labels' => ['Pending', 'Confirmed', 'Completed'],
    'data' => [
        $data['pendingCount'],
        $data['confirmedCount'],
        $data['completedCount']
    ],
    'colors' => ['#ffc107', '#0dcaf0', '#198754']
];

require_once __DIR__ . '/../../includes/header.php';
?>

<!-- Add Chart.js Library -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>

<div class="container-fluid mt-4 mb-5">
    <!-- Welcome Header with Gradient -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-gradient-modern text-white border-0 shadow-lg rounded-3">
                <div class="card-body p-5">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h2 class="card-title mb-2 fw-bold">
                                <i class="fas fa-heart-pulse me-3"></i>Welcome back, <?= htmlspecialchars(explode(' ', $_SESSION['user_name'])[0]) ?>!
                            </h2>
                            <p class="card-text mb-0 opacity-90">
                                <i class="far fa-calendar me-2"></i>
                                <?= date('l, F j, Y') ?> • Your health journey continues here
                            </p>
                        </div>
                        <div class="text-end">
                            <i class="fas fa-stethoscope fa-5x opacity-25"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-warning alert-dismissible fade show border-0 shadow-sm" role="alert">
            <div class="d-flex align-items-center">
                <i class="fas fa-exclamation-triangle me-3 fa-lg"></i>
                <div>
                    <strong>Attention:</strong> <?= htmlspecialchars($error) ?>
                </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Key Statistics Cards -->
    <div class="row mb-4">
        <!-- Total Appointments -->
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card stat-card h-100 border-0 shadow-sm rounded-3 overflow-hidden">
                <div class="card-body position-relative">
                    <div class="stat-icon bg-primary-light rounded-3 mb-3">
                        <i class="fas fa-calendar-alt text-primary fa-2x"></i>
                    </div>
                    <h3 class="stat-number text-primary fw-bold"><?= $data['totalAppointments'] ?></h3>
                    <p class="text-muted mb-0 fw-500">Total Appointments</p>
                    <small class="text-muted">All time</small>
                </div>
                <div class="stat-icon-bg"></div>
            </div>
        </div>

        <!-- Pending Appointments -->
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card stat-card h-100 border-0 shadow-sm rounded-3 overflow-hidden">
                <div class="card-body position-relative">
                    <div class="stat-icon bg-warning-light rounded-3 mb-3">
                        <i class="fas fa-hourglass-half text-warning fa-2x"></i>
                    </div>
                    <h3 class="stat-number text-warning fw-bold"><?= $data['pendingCount'] ?></h3>
                    <p class="text-muted mb-0 fw-500">Pending Review</p>
                    <small class="text-muted">Awaiting confirmation</small>
                </div>
                <div class="stat-icon-bg"></div>
            </div>
        </div>

        <!-- Confirmed Appointments -->
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card stat-card h-100 border-0 shadow-sm rounded-3 overflow-hidden">
                <div class="card-body position-relative">
                    <div class="stat-icon bg-info-light rounded-3 mb-3">
                        <i class="fas fa-check-square text-info fa-2x"></i>
                    </div>
                    <h3 class="stat-number text-info fw-bold"><?= $data['confirmedCount'] ?></h3>
                    <p class="text-muted mb-0 fw-500">Confirmed</p>
                    <small class="text-muted">Ready to proceed</small>
                </div>
                <div class="stat-icon-bg"></div>
            </div>
        </div>

        <!-- Completed Appointments -->
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card stat-card h-100 border-0 shadow-sm rounded-3 overflow-hidden">
                <div class="card-body position-relative">
                    <div class="stat-icon bg-success-light rounded-3 mb-3">
                        <i class="fas fa-check-circle text-success fa-2x"></i>
                    </div>
                    <h3 class="stat-number text-success fw-bold"><?= $data['completedCount'] ?></h3>
                    <p class="text-muted mb-0 fw-500">Completed</p>
                    <small class="text-muted">Past visits</small>
                </div>
                <div class="stat-icon-bg"></div>
            </div>
        </div>
    </div>

    <!-- Main Content: Charts and Appointments -->
    <div class="row mb-4">
        <!-- Appointment Status Chart -->
        <div class="col-lg-4 mb-4">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-header bg-transparent border-0 p-4">
                    <h5 class="card-title text-primary mb-0 fw-bold">
                        <i class="fas fa-chart-pie me-2"></i>
                        Appointment Status
                    </h5>
                </div>
                <div class="card-body d-flex justify-content-center align-items-center" style="min-height: 300px;">
                    <div style="width: 100%; max-width: 280px;">
                        <canvas id="appointmentChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Next Appointment Card -->
        <div class="col-lg-4 mb-4">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-header bg-transparent border-0 p-4">
                    <h5 class="card-title text-primary mb-0 fw-bold">
                        <i class="fas fa-calendar-check text-primary me-2"></i>
                        Next Appointment
                    </h5>
                </div>
                <div class="card-body">
                    <?php if ($nextAppointment): ?>
                        <div class="appointment-card p-4 rounded-3" style="background: linear-gradient(135deg, rgba(0,125,135,0.1), rgba(5,86,179,0.1));">
                            <div class="mb-4">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <h4 class="text-primary fw-bold mb-0">
                                        <?= date('M j, Y', strtotime($nextAppointment['appointment_date'])) ?>
                                    </h4>
                                    <span class="badge bg-success rounded-pill">
                                        <i class="fas fa-check me-1"></i><?= ucfirst(strtolower($nextAppointment['status'])) ?>
                                    </span>
                                </div>
                                <p class="text-muted fw-500 mb-0">
                                    <i class="fas fa-clock me-2"></i><?= date('g:i A', strtotime($nextAppointment['time_slot'])) ?>
                                </p>
                            </div>

                            <div class="border-top pt-3">
                                <p class="mb-2">
                                    <strong class="text-dark">Doctor:</strong>
                                    <br>
                                    <span class="text-primary fw-500">Dr. <?= htmlspecialchars($nextAppointment['doctor_name']) ?></span>
                                </p>
                                <p class="mb-0">
                                    <strong class="text-dark">Department:</strong>
                                    <br>
                                    <span class="text-muted"><?= htmlspecialchars($nextAppointment['specialization_name'] ?? 'General') ?></span>
                                </p>
                            </div>
                        </div>

                        <div class="d-grid gap-2 mt-4">
                            <a href="<?= BASE_URL ?>/views/patient/appointments.php" class="btn btn-outline-primary">
                                <i class="fas fa-list me-2"></i>View All Appointments
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-calendar-plus fa-4x text-muted mb-3 opacity-50"></i>
                            <p class="text-muted fw-500 mb-3">No upcoming appointments</p>
                            <p class="small text-muted mb-3">Schedule your next visit today</p>
                            <a href="<?= BASE_URL ?>/views/appointments/book.php" class="btn btn-primary">
                                <i class="fas fa-plus me-2"></i>Book Appointment
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Quick Actions Card -->
        <div class="col-lg-4 mb-4">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-header bg-transparent border-0 p-4">
                    <h5 class="card-title text-primary mb-0 fw-bold">
                        <i class="fas fa-bolt me-2"></i>
                        Quick Actions
                    </h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-3">
                        <a href="<?= BASE_URL ?>/views/appointments/book.php" class="btn btn-primary btn-lg rounded-2 shadow-sm action-btn">
                            <i class="fas fa-calendar-plus me-2"></i>
                            <span>Book Appointment</span>
                        </a>
                        <a href="<?= BASE_URL ?>/views/patient/appointments.php" class="btn btn-outline-primary btn-lg rounded-2 action-btn">
                            <i class="fas fa-list me-2"></i>
                            <span>View Appointments</span>
                        </a>
                        <a href="<?= BASE_URL ?>/views/patient/medical-records.php" class="btn btn-outline-secondary btn-lg rounded-2 action-btn">
                            <i class="fas fa-file-medical me-2"></i>
                            <span>Medical History</span>
                        </a>
                        <a href="<?= BASE_URL ?>/views/patient/profile.php" class="btn btn-outline-info btn-lg rounded-2 action-btn">
                            <i class="fas fa-user-edit me-2"></i>
                            <span>Edit Profile</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Activity Timeline -->
<div class="row mb-4">
  <div class="col-12">
    <div class="card border-0 shadow-sm" 
         style="border-radius:12px; box-shadow:0 4px 12px rgba(0,0,0,0.05); overflow:hidden;">

      <!-- Header -->
      <div class="card-header py-3 px-4" 
           style="background:#f9fbfc; border-bottom:1px solid #eee; font-size:1.05rem; font-weight:700; letter-spacing:0.5px; color:#207d87;">
        <i class="fas fa-list-alt me-2" style="color:#999;"></i>
        Recent Appointment History
      </div>

      <!-- Body -->
      <div class="card-body p-0 bg-white">
        <?php if (!empty($recentAppointments)): ?>
          <ul class="list-group list-group-flush">
            <?php foreach (array_slice($recentAppointments, 0, 5) as $index => $appointment): ?>
              <?php
                $statusColor = '#dc3545'; $statusIcon = 'fa-exclamation-circle';
                switch (strtoupper($appointment['status'])) {
                  case 'COMPLETED': $statusColor='#066a4c9a'; $statusIcon='fa-check-circle'; break;
                  case 'ACCEPTED':   $statusColor='#00b33cff'; $statusIcon='fa-thumbs-up'; break;
                  case 'CONSULTING': $statusColor='#17a2b8'; $statusIcon='fa-calendar-check'; break;
                  case 'REVIEW':    $statusColor='#ffc107'; $statusIcon='fa-hourglass-half'; break;
                }
              ?>
              <li class="list-group-item px-4 py-3 d-flex align-items-center"
                  style="border-bottom:1px solid #f5f5f5; background:#fff; transition:background 0.2s ease;"
                  onmouseover="this.style.background='#f9f9f9';" 
                  onmouseout="this.style.background='#fff';">

                <!-- Date -->
                <div class="text-center me-4" style="width:90px;">
                  <p class="mb-0 fw-bold" style="font-size:1rem; color:#495057;">
                    <?= date('M j', strtotime($appointment['appointment_date'])) ?>
                  </p>
                  <p class="mb-0 small" style="color:#999;">
                    <?= date('g:i A', strtotime($appointment['time_slot'])) ?>
                  </p>
                </div>

                <!-- Details -->
                <div class="flex-grow-1 me-3">
                  <h6 class="mb-1 fw-semibold" style="font-size:0.9rem; color:#212529;">
                    Consultation with Dr. <?= htmlspecialchars($appointment['doctor_name']) ?>
                  </h6>
                  <?php if (!empty($appointment['notes'])): ?>
                    <p class="small mb-0" 
                       style="color:#666; font-style:italic; font-size:0.8rem; border-left:3px solid #eee; padding-left:8px;">
                      <?= htmlspecialchars(substr($appointment['notes'], 0, 60)) . (strlen($appointment['notes']) > 60 ? '...' : '') ?>
                    </p>
                  <?php endif; ?>
                </div>

                <!-- Status -->
                <div class="text-end">
                  <span class="badge text-uppercase fw-medium px-3 py-1" 
                        style="font-size:0.7rem; color:<?= $statusColor ?>; border:1px solid <?= $statusColor ?>; background:rgba(<?= hexdec(substr($statusColor,1,2)) ?>,<?= hexdec(substr($statusColor,3,2)) ?>,<?= hexdec(substr($statusColor,5,2)) ?>,0.1); border-radius:20px;">
                    <i class="fas <?= $statusIcon ?> me-1"></i>
                    <?= ucfirst(strtolower($appointment['status'])) ?>
                  </span>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>

          <!-- Footer -->
          <div class="card-footer bg-white text-center py-3 border-top-0">
            <a href="<?= BASE_URL ?>/views/patient/appointments.php" 
               class="text-decoration-none fw-medium" 
               style="color:#207d87; font-size:0.85rem; transition:color 0.3s ease;"
               onmouseover="this.style.color='#125d63';" 
               onmouseout="this.style.color='#207d87';">
              View All Appointments <i class="fas fa-arrow-right ms-1"></i>
            </a>
          </div>

        <?php else: ?>
          <div class="text-center py-5">
            <i class="far fa-calendar-alt fa-3x mb-3" style="color:#ccc;"></i>
            <p class="mb-1" style="color:#666; font-weight:500;">No recent appointments recorded.</p>
            <a href="#" class="fw-semibold text-decoration-none mt-2 d-inline-block" 
               style="color:#207d87;">Schedule Now</a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

    <!-- Emergency Contact Banner -->
    <div class="row">
  <div class="col-12">
    <div class="alert shadow-sm border-0" role="alert"
         style="background:linear-gradient(135deg,#fff 0%,#fef7f7 100%); border-left:6px solid #dc3545; border-radius:12px; padding:1.25rem 1.5rem; box-shadow:0 4px 12px rgba(0,0,0,0.05);">
      <div class="d-flex align-items-center">
        <div class="me-3 d-flex align-items-center justify-content-center"
             style="width:48px; height:48px; border-radius:50%; background:#fdeaea; flex-shrink:0;">
          <i class="fas fa-phone-alt" style="color:#dc3545; font-size:1.2rem;"></i>
        </div>
        <div>
          <h6 class="mb-1 fw-bold" style="color:#212529; font-size:1rem; letter-spacing:0.3px;">
            Emergency Contact
          </h6>
          <p class="mb-0" style="color:#555; font-size:0.9rem;">
            For urgent medical concerns, please call our 24/7 hotline: 
            <strong style="color:#dc3545; font-size:1rem;">+94 77 123 4567</strong>
          </p>
        </div>
      </div>
    </div>
  </div>
</div>
</div>

<!-- Modern Styles -->
<style>
    :root {
        --primary-color: #007d87;
        --secondary-color: #0056b3;
        --success-color: #198754;
        --warning-color: #ffc107;
        --info-color: #0dcaf0;
        --danger-color: #dc3545;
    }

    /* Background Gradients */
    .bg-gradient-modern {
        background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
        position: relative;
        overflow: hidden;
    }

    .bg-gradient-modern::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -50%;
        width: 200%;
        height: 200%;
        background: radial-gradient(circle, rgba(255,255,255,0.1) 1px, transparent 1px);
        background-size: 20px 20px;
        animation: drift 20s linear infinite;
    }

    @keyframes drift {
        0% { transform: translate(0, 0); }
        100% { transform: translate(100px, 100px); }
    }

    /* Stat Cards */
    .stat-card {
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        position: relative;
        overflow: hidden;
    }

    .stat-card:hover {
        transform: translateY(-8px);
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15) !important;
    }

    .stat-icon {
        width: 60px;
        height: 60px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
        transition: all 0.3s ease;
    }

    .bg-primary-light {
        background: rgba(0, 125, 135, 0.15) !important;
    }

    .bg-success-light {
        background: rgba(25, 135, 84, 0.15) !important;
    }

    .bg-warning-light {
        background: rgba(255, 193, 7, 0.15) !important;
    }

    .bg-info-light {
        background: rgba(13, 202, 240, 0.15) !important;
    }

    .stat-number {
        font-size: 2.5rem;
        line-height: 1;
        margin-bottom: 0.5rem;
    }

    .stat-icon-bg {
        position: absolute;
        top: -20px;
        right: -20px;
        width: 120px;
        height: 120px;
        background: rgba(0, 125, 135, 0.05);
        border-radius: 50%;
    }

    /* Card Effects */
    .card {
        transition: all 0.3s ease;
        border-radius: 1rem;
    }

    .card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1) !important;
    }

    .rounded-3 {
        border-radius: 1rem !important;
    }

    /* Appointment Card */
    .appointment-card {
        border: 1px solid rgba(0, 125, 135, 0.2);
        background: linear-gradient(135deg, rgba(0, 125, 135, 0.05) 0%, rgba(5, 86, 179, 0.05) 100%);
    }

    /* Timeline */
    .timeline-container {
        position: relative;
        padding-left: 10px;
    }

    .timeline-item {
        position: relative;
    }

    .timeline-marker {
        top: 5px;
    }

    .marker-circle {
        box-shadow: 0 0 0 4px rgba(255, 255, 255, 1),
                    0 0 0 6px currentColor;
    }

    /* Action Buttons */
    .action-btn {
        text-align: left;
        font-weight: 500;
        transition: all 0.3s ease;
        border-radius: 0.75rem;
    }

    .action-btn:hover {
        transform: translateX(5px);
    }

    .btn-primary {
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        border: none;
    }

    .btn-primary:hover {
        background: linear-gradient(135deg, var(--secondary-color), var(--primary-color));
    }

    /* Charts */
    #appointmentChart {
        max-width: 100%;
        height: auto;
    }

    /* Responsive */
    @media (max-width: 768px) {
        .stat-number {
            font-size: 2rem;
        }

        .card-body {
            padding: 1.5rem !important;
        }

        .bg-gradient-modern .card-body {
            padding: 2rem 1.5rem !important;
        }
    }

    /* Animation */
    .stat-card {
        animation: slideUp 0.5s ease forwards;
        opacity: 0;
    }

    .stat-card:nth-child(1) { animation-delay: 0.1s; }
    .stat-card:nth-child(2) { animation-delay: 0.2s; }
    .stat-card:nth-child(3) { animation-delay: 0.3s; }
    .stat-card:nth-child(4) { animation-delay: 0.4s; }

    @keyframes slideUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* Shadow and Border Radius */
    .shadow-sm {
        box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
    }

    .shadow-lg {
        box-shadow: 0 1rem 3rem rgba(0, 0, 0, 0.175);
    }

    .fw-500 {
        font-weight: 500;
    }

    .fw-bold {
        font-weight: 700;
    }

    .opacity-25 {
        opacity: 0.25;
    }

    .opacity-50 {
        opacity: 0.5;
    }

    .opacity-75 {
        opacity: 0.75;
    }

    .opacity-90 {
        opacity: 0.9;
    }
</style>

<script>
    // Appointment Status Chart
    const ctx = document.getElementById('appointmentChart')?.getContext('2d');
    if (ctx) {
        const appointmentChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($appointmentStats['labels']) ?>,
                datasets: [{
                    data: <?= json_encode($appointmentStats['data']) ?>,
                    backgroundColor: <?= json_encode($appointmentStats['colors']) ?>,
                    borderColor: '#ffffff',
                    borderWidth: 3,
                    borderRadius: 8,
                    hoverOffset: 10
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            font: { size: 13, weight: '500' },
                            padding: 20,
                            usePointStyle: true,
                            pointStyle: 'circle'
                        }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(0, 0, 0, 0.8)',
                        padding: 12,
                        titleFont: { size: 13, weight: 'bold' },
                        bodyFont: { size: 12 },
                        borderColor: 'rgba(255, 255, 255, 0.2)',
                        borderWidth: 1,
                        cornerRadius: 8,
                        displayColors: true,
                        callbacks: {
                            label: function(context) {
                                return ' ' + context.parsed + ' appointment' + (context.parsed !== 1 ? 's' : '');
                            }
                        }
                    }
                }
            }
        });
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>