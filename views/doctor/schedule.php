<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../services/AuthService.php';
require_once __DIR__ . '/../../repositories/DoctorScheduleRepository.php';

// Check authentication
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'doctor') {
    header('Location: /asaa_healthcare/index.php?error=unauthorized');
    exit;
}

$doctorId = $_SESSION['user_id'];
$scheduleRepo = new DoctorScheduleRepository($db);

// Initialize messages
$success = $_GET['success'] ?? null;
$error = $_GET['error'] ?? null;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? null;

    if ($action === 'add_override') {
        $result = $scheduleRepo->addScheduleOverride(
            $doctorId,
            $_POST['override_date'],
            $_POST['start_time'],
            $_POST['end_time'],
            $_POST['reason'] ?? null
        );
        
        if ($result['success']) {
            header('Location: schedule.php?success=' . urlencode($result['message']));
            exit;
        } else {
            $error = $result['message'];
        }
    } 
    elseif ($action === 'delete_override') {
        $scheduleRepo->deleteOverride($_POST['override_id'], $doctorId);
        header('Location: schedule.php?success=Special%20hours%20cancelled');
        exit;
    }
    elseif ($action === 'request_leave') {
        $result = $scheduleRepo->requestLeave(
            $doctorId,
            $_POST['leave_start_date'],
            $_POST['leave_end_date'],
            $_POST['reason'] ?? null
        );
        
        if ($result['success']) {
            header('Location: schedule.php?success=' . urlencode($result['message']));
            exit;
        } else {
            $error = $result['message'];
        }
    }
}

// Fetch data
$weeklySchedule = $scheduleRepo->getDoctorWeeklySchedule($doctorId);
$activeOverrides = $scheduleRepo->getActiveOverrides($doctorId, 30);
$pendingLeaves = $scheduleRepo->getPendingLeaves($doctorId);

// Get doctor info
$stmt = $db->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
$stmt->execute([$doctorId]);
$doctor = $stmt->fetch(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="container py-4">
    <h1 class="mb-4">📅 Schedule Management</h1>

    <?php if ($success): ?>
    <div class="alert alert-success alert-dismissible fade show">
        ✅ <?php echo htmlspecialchars($success); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        ⚠️ <?php echo htmlspecialchars($error); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- TAB NAVIGATION -->
    <ul class="nav nav-tabs mb-4" role="tablist">
        <li class="nav-item">
            <a class="nav-link active" id="weekly-tab" data-bs-toggle="tab" href="#weekly" role="tab">
                📋 Weekly Schedule
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" id="special-tab" data-bs-toggle="tab" href="#special" role="tab">
                ➕ Special Hours
                <span class="badge bg-info"><?php echo count($activeOverrides); ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" id="leave-tab" data-bs-toggle="tab" href="#leave" role="tab">
                🚫 Request Leave
                <span class="badge bg-warning"><?php echo count($pendingLeaves); ?></span>
            </a>
        </li>
    </ul>

    <!-- TAB CONTENT -->
    <div class="tab-content">

 <!-- WEEKLY SCHEDULE TAB -->
<div class="tab-pane fade show active" id="weekly" role="tabpanel">
    <div class="card">
        <div class="card-header">
            <h5>Your Regular Working Schedule</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Day</th>
                            <th>Working Hours</th>
                            <th>Lunch Break</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                        foreach ($days as $day):
                            // Use old-style anonymous function instead of arrow function
                            $daySchedule = array_filter($weeklySchedule, function($s) use ($day) {
                                return $s['day_of_week'] === $day;
                            });
                            $daySchedule = reset($daySchedule);
                        ?>
                        <tr>
                            <td><strong><?php echo $day; ?></strong></td>
                            <td>
                                <?php if ($daySchedule && $daySchedule['is_available']): ?>
                                    <span class="text-success">
                                        <?php echo date('g:i A', strtotime($daySchedule['start_time'])); ?> - 
                                        <?php echo date('g:i A', strtotime($daySchedule['end_time'])); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">Off</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($daySchedule && $daySchedule['is_available']): ?>
                                    <?php echo date('g:i A', strtotime($daySchedule['lunch_start'])); ?> - 
                                    <?php echo date('g:i A', strtotime($daySchedule['lunch_end'])); ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($daySchedule && $daySchedule['is_available']): ?>
                                    <span class="badge bg-success">✅ Available</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Off</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="text-muted mt-3">
                ℹ️ To modify your regular schedule, please contact the admin.
            </p>
        </div>
    </div>
</div>

        <!-- SPECIAL HOURS TAB -->
        <div class="tab-pane fade" id="special" role="tabpanel">
            <div class="row">
                <div class="col-md-5">
                    <div class="card mb-4">
                        <div class="card-header bg-success">
                            <h5 class="mb-0">➕ Add Special Hours</h5>
                        </div>
                        <form method="POST" class="card-body">
                            <input type="hidden" name="action" value="add_override">

                            <div class="form-group mb-3">
                                <label class="form-label">📅 Date</label>
                                <input type="date" name="override_date" class="form-control" 
                                       min="<?php echo date('Y-m-d'); ?>" required>
                                <small class="text-muted">This date must be in the future</small>
                            </div>

                            <div class="form-row">
                                <div class="col-md-6 form-group mb-3">
                                    <label class="form-label">⏰ Start Time</label>
                                    <input type="time" name="start_time" class="form-control" required>
                                </div>
                                <div class="col-md-6 form-group mb-3">
                                    <label class="form-label">⏰ End Time</label>
                                    <input type="time" name="end_time" class="form-control" required>
                                </div>
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label">📝 Reason (Optional)</label>
                                <input type="text" name="reason" class="form-control" 
                                       placeholder="e.g., Emergency clinic, Special session, Extended hours">
                            </div>

                            <button type="submit" class="btn btn-success w-100">
                                ✅ Add Special Hours
                            </button>
                        </form>
                    </div>
                </div>

                <div class="col-md-7">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">📅 Active Special Hours (Next 30 Days)</h5>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Reason</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($activeOverrides)): ?>
                                        <?php foreach ($activeOverrides as $override): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo date('M j, Y', strtotime($override['date'])); ?></strong>
                                            </td>
                                            <td>
                                                <?php echo date('g:i A', strtotime($override['start_time'])); ?> - 
                                                <?php echo date('g:i A', strtotime($override['end_time'])); ?>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars($override['reason'] ?? 'N/A'); ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-success">✅ ACTIVE</span><br>
                                                <small class="text-muted">(Patients can book)</small>
                                            </td>
                                            <td>
                                                <form method="POST" style="display:inline;">
                                                    <input type="hidden" name="action" value="delete_override">
                                                    <input type="hidden" name="override_id" value="<?php echo $override['override_id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger" 
                                                            onclick="return confirm('Cancel this special hours?')">
                                                        ✕
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-3">
                                                No special hours scheduled
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- LEAVE REQUEST TAB -->
        <div class="tab-pane fade" id="leave" role="tabpanel">
            <div class="row">
                <div class="col-md-5">
                    <div class="card mb-4">
                        <div class="card-header bg-warning">
                            <h5 class="mb-0">🚫 Request Leave</h5>
                        </div>
                        <form method="POST" class="card-body">
                            <input type="hidden" name="action" value="request_leave">

                            <div class="alert alert-info">
                                ⏰ <strong>6-Hour Advance Notice Required</strong><br>
                                Leave must be requested at least 6 hours before the start date.
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label">📅 Start Date</label>
                                <input type="date" name="leave_start_date" class="form-control" required>
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label">📅 End Date</label>
                                <input type="date" name="leave_end_date" class="form-control" required>
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label">📝 Reason</label>
                                <textarea name="reason" class="form-control" rows="3" required 
                                          placeholder="Please explain the reason for your leave..."></textarea>
                            </div>

                            <button type="submit" class="btn btn-warning w-100">
                                📤 Submit Leave Request
                            </button>
                            
                            <p class="text-muted text-center mt-2">
                                <small>Admin will review and approve/reject your request</small>
                            </p>
                        </form>
                    </div>
                </div>

                <div class="col-md-7">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">🚫 Your Leave Requests</h5>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Dates</th>
                                        <th>Reason</th>
                                        <th>Status</th>
                                        <th>Requested</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    // Fetch all leaves for this doctor
                                    $stmt = $db->prepare("SELECT * FROM doctor_leaves 
                                                        WHERE doctor_id = ? 
                                                        ORDER BY created_at DESC");
                                    $stmt->execute([$doctorId]);
                                    $allLeaves = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                    
                                    if (!empty($allLeaves)):
                                        foreach ($allLeaves as $leave):
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo date('M j', strtotime($leave['leave_start_date'])); ?></strong> - 
                                            <strong><?php echo date('M j, Y', strtotime($leave['leave_end_date'])); ?></strong>
                                        </td>
                                        <td>
                                            <small><?php echo htmlspecialchars(substr($leave['reason'], 0, 40)); ?></small>
                                        </td>
                                        <td>
                                            <?php 
                                            if ($leave['leave_status'] === 'PENDING'):
                                                echo '<span class="badge bg-warning">⏳ PENDING</span>';
                                            elseif ($leave['leave_status'] === 'APPROVED'):
                                                echo '<span class="badge bg-success">✅ APPROVED</span>';
                                            else:
                                                echo '<span class="badge bg-danger">❌ REJECTED</span>';
                                            endif;
                                            ?>
                                        </td>
                                        <td>
                                            <small class="text-muted"><?php echo date('M j, H:i', strtotime($leave['created_at'])); ?></small>
                                        </td>
                                    </tr>
                                    <?php 
                                        endforeach;
                                    else:
                                    ?>
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-3">
                                            No leave requests yet
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
