<?php
session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../repositories/DoctorScheduleRepository.php';
require_once __DIR__ . '/../../classes/PermissionManager.php';

// Check authentication
if (!isset($_SESSION['user_id'])) {
    header('Location: /asaa_healthcare/public/auth/login.php');
    exit;
}

$userRole = $_SESSION['user_role'];
$staffId = $_SESSION['user_id'];

// ========== PERMISSION CHECK ==========
$canManageSchedules = false;

if ($userRole === 'admin') {
    $canManageSchedules = true;
} else if ($userRole === 'staff') {
    $permissionsObjects = PermissionManager::getStaffPermissions($staffId);
    $staffPermissions = [];
    foreach ($permissionsObjects as $perm) {
        if (is_array($perm) && isset($perm['permission_name'])) {
            $staffPermissions[] = $perm['permission_name'];
        }
    }
    // Check for manage_schedules or view_schedules permission
    $canManageSchedules = in_array('manage_schedules', $staffPermissions) || 
                         in_array('edit_schedules', $staffPermissions);
} else {
    http_response_code(403);
    $_SESSION['error'] = 'Access Denied: Only ADMIN and STAFF can manage schedules';
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

if (!$canManageSchedules) {
    http_response_code(403);
    $_SESSION['error'] = 'Access Denied: You do not have permission to manage schedules';
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

// Initialize repository
$dbInstance = new Database();
$db = $dbInstance->getConnection();
$scheduleRepo = new DoctorScheduleRepository();


// Get all doctors
$doctorQuery = "SELECT u.user_id, u.first_name, u.last_name, u.email, 
                       dd.specialization_id, s.specialization_name
                FROM users u
                LEFT JOIN doctor_details dd ON u.user_id = dd.user_id
                LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
                WHERE u.role_id = 3
                ORDER BY u.first_name ASC";
$doctorStmt = $db->prepare($doctorQuery);
$doctorStmt->execute();
$doctors = $doctorStmt->fetchAll(PDO::FETCH_ASSOC);

$selectedDoctorId = $_GET['doctor_id'] ?? null;
$selectedDoctor = null;
$doctorSchedule = [];

if ($selectedDoctorId) {
    // Find selected doctor
    foreach ($doctors as $doc) {
        if ($doc['user_id'] == $selectedDoctorId) {
            $selectedDoctor = $doc;
            break;
        }
    }
    
    if ($selectedDoctor) {
        $doctorSchedule = $scheduleRepo->getDoctorWeeklySchedule($selectedDoctorId);
    }
}

// Handle schedule update
$message = '';
$msgType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_schedule') {
    $doctorId = $_POST['doctor_id'] ?? null;
    $dayOfWeek = $_POST['day_of_week'] ?? null;
    $startTime = $_POST['start_time'] ?? null;
    $endTime = $_POST['end_time'] ?? null;
    $lunchStart = $_POST['lunch_start'] ?? '12:00';
    $lunchEnd = $_POST['lunch_end'] ?? '13:00';

    if ($doctorId && $dayOfWeek && $startTime && $endTime) {
        $result = $scheduleRepo->updateSchedule($doctorId, $dayOfWeek, $startTime, $endTime, $lunchStart, $lunchEnd);
        if ($result) {
            $message = '✅ Schedule updated successfully';
            $msgType = 'success';
            $doctorSchedule = $scheduleRepo->getDoctorWeeklySchedule($doctorId);
        } else {
            $message = '❌ Failed to update schedule';
            $msgType = 'danger';
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.schedule-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.day-card {
    border-radius: 8px;
    border: 2px solid #e9ecef;
    padding: 20px;
    transition: all 0.3s ease;
}

.day-card:hover {
    border-color: #20c997; /* teal */
    box-shadow: 0 2px 8px rgba(32, 201, 151, 0.15);
}

.day-header {
    font-size: 1.1rem;
    font-weight: 600;
    color: #20c997; /* teal */
    margin-bottom: 15px;
    padding-bottom: 10px;
    border-bottom: 2px solid #20c997;
}

.time-slot {
    background: #f8fdfd; /* very light teal background */
    padding: 10px;
    border-radius: 6px;
    margin: 8px 0;
    font-size: 0.95rem;
}

.time-slot strong {
    color: #495057;
}

.lunch-time {
    background: #e6f7f4; /* soft mint */
    border-left: 3px solid #17a2b8; /* aqua accent */
}

.doctor-selector {
    background: linear-gradient(135deg, #20c997 0%, #17a2b8 100%); /* teal to aqua */
    color: white;
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 30px;
}

.doctor-card {
    background: white;
    border: 2px solid #e9ecef;
    padding: 15px;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.3s ease;
    margin-bottom: 10px;
}

.doctor-card:hover {
    border-color: #20c997; /* teal */
    background: #f0fdfa; /* light teal tint */
    transform: translateX(5px);
}

.doctor-card.active {
    border-color: #28a745; /* keep green for active status */
    background: #f0f8f0;
}

.doctor-name {
    font-weight: 600;
    color: #134e4a; /* deep teal */
}

.doctor-spec {
    font-size: 0.85rem;
    color: #6c757d;
}

.schedule-form {
    background: #f8fdfd;
    padding: 20px;
    border-radius: 8px;
    margin-top: 20px;
}

.form-group-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
    margin-bottom: 15px;
}

@media (max-width: 768px) {
    .schedule-grid {
        grid-template-columns: 1fr;
    }
    
    .form-group-row {
        grid-template-columns: 1fr;
    }
}

.status-indicator {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #20c997; /* teal indicator */
    margin-right: 8px;
}
</style>

<div class="container-fluid py-4">
    <!-- Header -->
   <div class="row mb-4">
        <div class="col-md-9">
            <h1>
                <i class="fas fa-calendar-alt"></i> Doctor Schedule Management
            </h1>
            <p class="text-muted">View and manage weekly schedules for all doctors</p>
        </div>
        <div class="col-md-3 text-start">
        <a href="/asaa_healthcare/public/staff/leave-approvals.php" class="btn btn-primary w-100 mt-4">Approve Leaves</a>
    </div>
    </div>

    <!-- Messages -->
    <?php if ($message): ?>
        <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show" role="alert">
            <?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row">
        <!-- Doctor Selection -->
        <div class="col-md-3">
            <div class="doctor-selector">
                <h5 class="mb-3">Select Doctor</h5>
            </div>
            <div class="doctor-list">
                <?php foreach ($doctors as $doc): ?>
                    <a href="?doctor_id=<?php echo $doc['user_id']; ?>" class="text-decoration-none">
                        <div class="doctor-card <?php echo ($selectedDoctorId == $doc['user_id']) ? 'active' : ''; ?>">
                            <div class="doctor-name">
                                Dr. <?php echo htmlspecialchars($doc['first_name'] . ' ' . $doc['last_name']); ?>
                            </div>
                            <div class="doctor-spec">
                                <?php echo htmlspecialchars($doc['specialization_name'] ?? 'N/A'); ?>
                            </div>
                            <small class="text-muted">
                                <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($doc['email']); ?>
                            </small>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Schedule Display & Edit -->
        <div class="col-md-9">
            <?php if ($selectedDoctor): ?>
                <!-- Doctor Info Header -->
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h4 class="mb-0">
                                    Dr. <?php echo htmlspecialchars($selectedDoctor['first_name'] . ' ' . $selectedDoctor['last_name']); ?>
                                </h4>
                                <p class="text-muted mb-0">
                                    <i class="fas fa-stethoscope"></i> 
                                    <?php echo htmlspecialchars($selectedDoctor['specialization_name'] ?? 'General Practitioner'); ?>
                                </p>
                            </div>
                            <div class="col-md-4 text-end">
                                <span class="status-indicator"></span>
                                <span class="badge bg-success">Active</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Weekly Schedule -->
                <h5 class="mb-3">
                    <i class="fas fa-clock"></i> Weekly Schedule
                </h5>
                <div class="schedule-grid">
                    <?php 
                    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                    $scheduleByDay = [];
                    foreach ($doctorSchedule as $sched) {
                        $scheduleByDay[$sched['day_of_week']] = $sched;
                    }
                    
                    foreach ($days as $day): 
                        $schedule = $scheduleByDay[$day] ?? null;
                        $isWorking = $schedule && $schedule['is_available'];
                    ?>
                        <div class="day-card">
                            <div class="day-header">
                                <?php echo $day; ?>
                                <?php if ($isWorking): ?>
                                    <span class="badge bg-success float-end">Working</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary float-end">Off</span>
                                <?php endif; ?>
                            </div>

                            <?php if ($schedule && $isWorking): ?>
                                <div class="time-slot">
                                    <strong>Clinic Hours:</strong><br>
                                    <?php echo date('h:i A', strtotime($schedule['start_time'])); ?> - 
                                    <?php echo date('h:i A', strtotime($schedule['end_time'])); ?>
                                </div>
                                <div class="time-slot lunch-time">
                                    <strong><i class="fas fa-utensils"></i> Break:</strong><br>
                                    <?php echo date('h:i A', strtotime($schedule['lunch_start'])); ?> - 
                                    <?php echo date('h:i A', strtotime($schedule['lunch_end'])); ?>
                                </div>
                                <button class="btn btn-sm btn-primary w-100 mt-3" data-bs-toggle="modal" 
                                        data-bs-target="#editScheduleModal" 
                                        onclick="populateEditForm('<?php echo $day; ?>', '<?php echo $schedule['start_time']; ?>', '<?php echo $schedule['end_time']; ?>', '<?php echo $schedule['lunch_start']; ?>', '<?php echo $schedule['lunch_end']; ?>')">
                                    <i class="fas fa-edit"></i> Edit
                                </button>
                            <?php else: ?>
                                <p class="text-muted mb-3">No schedule set for this day</p>
                                <button class="btn btn-sm btn-outline-primary w-100" data-bs-toggle="modal" 
                                        data-bs-target="#editScheduleModal"
                                        onclick="populateEditForm('<?php echo $day; ?>', '', '', '', '')">
                                    <i class="fas fa-plus"></i> Set Schedule
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Edit Schedule Modal -->
                <div class="modal fade" id="editScheduleModal" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header bg-primary text-white">
                                <h5 class="modal-title">
                                    <i class="fas fa-edit"></i> Edit Schedule
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <form method="POST" class="schedule-form">
                                <div class="modal-body">
                                    <input type="hidden" name="action" value="update_schedule">
                                    <input type="hidden" name="doctor_id" value="<?php echo $selectedDoctorId; ?>">
                                    <input type="hidden" name="day_of_week" id="editDayOfWeek" value="">

                                    <div class="form-group mb-3">
                                        <label class="form-label">Day</label>
                                        <input type="text" class="form-control" id="dayDisplay" disabled>
                                    </div>

                                    <div class="form-group-row">
                                        <div class="form-group">
                                            <label for="startTime" class="form-label">Start Time</label>
                                            <input type="time" class="form-control" id="startTime" name="start_time" required>
                                        </div>
                                        <div class="form-group">
                                            <label for="endTime" class="form-label">End Time</label>
                                            <input type="time" class="form-control" id="endTime" name="end_time" required>
                                        </div>
                                    </div>

                                    <h6 class="mt-4 mb-3">Lunch Break</h6>
                                    <div class="form-group-row">
                                        <div class="form-group">
                                            <label for="lunchStart" class="form-label">Start</label>
                                            <input type="time" class="form-control" id="lunchStart" name="lunch_start" value="12:00">
                                        </div>
                                        <div class="form-group">
                                            <label for="lunchEnd" class="form-label">End</label>
                                            <input type="time" class="form-control" id="lunchEnd" name="lunch_end" value="13:00">
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Save Schedule
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="card bg-light border-0">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-calendar" style="font-size: 3rem; color: #ccc; margin-bottom: 20px;"></i>
                        <h5>Select a Doctor</h5>
                        <p class="text-muted mb-0">Choose a doctor from the list to view and manage their schedule</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function populateEditForm(day, startTime, endTime, lunchStart, lunchEnd) {
    document.getElementById('editDayOfWeek').value = day;
    document.getElementById('dayDisplay').value = day;
    document.getElementById('startTime').value = startTime;
    document.getElementById('endTime').value = endTime;
    document.getElementById('lunchStart').value = lunchStart || '12:00';
    document.getElementById('lunchEnd').value = lunchEnd || '13:00';
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>