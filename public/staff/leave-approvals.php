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
$userName = $_SESSION['user_name'];

// ========== PERMISSION CHECK ==========
$canApproveLeaves = false;

if ($userRole === 'admin') {
    $canApproveLeaves = true;
} else if ($userRole === 'staff') {
    $permissionsObjects = PermissionManager::getStaffPermissions($staffId);
    $staffPermissions = [];
    foreach ($permissionsObjects as $perm) {
        if (is_array($perm) && isset($perm['permission_name'])) {
            $staffPermissions[] = $perm['permission_name'];
        }
    }
    $canApproveLeaves = in_array('approve_leaves', $staffPermissions);
} else {
    http_response_code(403);
    $_SESSION['error'] = 'Access Denied: Only ADMIN and STAFF can approve leaves';
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

if (!$canApproveLeaves) {
    http_response_code(403);
    $_SESSION['error'] = 'Access Denied: You do not have permission to approve leaves';
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

// Initialize repository
try {
    $scheduleRepo = new DoctorScheduleRepository();
} catch (Exception $e) {
    die("Database Error: " . $e->getMessage());
}

// Handle approve/reject actions
$message = '';
$msgType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $leaveId = $_POST['leave_id'] ?? null;

    if ($action === 'approve') {
        $result = $scheduleRepo->approveLeave($leaveId, $_SESSION['user_id'], $_POST['notes'] ?? null);
        $message = $result['success'] ? $result['message'] : $result['message'];
        $msgType = $result['success'] ? 'success' : 'danger';
    } elseif ($action === 'reject') {
        $scheduleRepo->rejectLeave($leaveId, $_SESSION['user_id'], $_POST['reason'] ?? null);
        $message = '❌ Leave request rejected';
        $msgType = 'warning';
    }

    if (isset($message)) {
        header("Location: leave-approvals.php?msg=" . urlencode($message) . "&type=$msgType");
        exit;
    }
}

// Get pending leaves
$pendingLeaves = $scheduleRepo->getPendingLeaves();

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    .leave-card {
        border-left: 5px solid #20c997;
        /* teal */
        transition: all 0.3s ease;
    }

    .leave-card:hover {
        box-shadow: 0 4px 12px rgba(32, 201, 151, 0.15);
        /* teal shadow */
        transform: translateY(-2px);
    }

    .leave-card.urgent {
        border-left-color: #dc3545;
        /* keep urgent red */
    }

    .status-badge {
        display: inline-block;
        padding: 0.35rem 0.75rem;
        border-radius: 20px;
        font-size: 0.85rem;
        font-weight: 600;
    }

    .status-pending {
        background: #e6f7f4;
        /* soft mint */
        color: #0f5132;
        /* deep teal text */
    }

    .doctor-info {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .doctor-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: linear-gradient(135deg, #20c997 0%, #17a2b8 100%);
        /* teal to aqua */
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: bold;
        font-size: 1.1rem;
    }

    .date-range {
        background: #f8fdfd;
        /* very light teal */
        padding: 8px 12px;
        border-radius: 6px;
        display: inline-block;
        font-size: 0.95rem;
    }

    .reason-box {
        background: #f8fdfd;
        padding: 12px;
        border-left: 3px solid #20c997;
        /* teal accent */
        margin: 10px 0;
        border-radius: 4px;
    }

    .action-buttons {
        display: flex;
        gap: 8px;
    }

    .leave-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }

    .stat-card {
        background: linear-gradient(135deg, #20c997 0%, #17a2b8 100%);
        /* teal gradient */
        color: white;
        padding: 20px;
        border-radius: 8px;
        text-align: center;
    }

    .stat-card.pending {
        background: linear-gradient(135deg, #5eead4 0%, #2dd4bf 100%);
        /* aqua/mint */
    }

    .stat-card.approved {
        background: linear-gradient(135deg, #0dcaf0 0%, #20c997 100%);
        /* cyan to teal */
    }

    .stat-number {
        font-size: 2.5rem;
        font-weight: bold;
        display: block;
    }

    .stat-label {
        font-size: 0.9rem;
        margin-top: 5px;
    }

    .empty-state {
        text-align: center;
        padding: 60px 20px;
        color: #6c757d;
    }

    .empty-state-icon {
        font-size: 4rem;
        margin-bottom: 20px;
        opacity: 0.5;
    }

    @media (max-width: 768px) {
        .action-buttons {
            flex-direction: column;
        }

        .leave-stats {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="container-fluid py-4">
    <!-- Header -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="d-flex justify-content-between align-items-center">
                <h1 class="mb-0">
                    <i class="fas fa-calendar-check"></i> Leave Approvals Management
                </h1>
                <span class="badge bg-warning text-dark p-2 d-block w-25 fs-6">
                    <?php echo count($pendingLeaves); ?> Pending
                </span>
            </div>
        </div>
    </div>

    <!-- Success/Error Messages -->
    <?php if (isset($_GET['msg'])): ?>
        <div class="alert alert-<?php echo $_GET['type'] ?? 'info'; ?> alert-dismissible fade show" role="alert" style="animation: slideInDown 0.3s ease;">
            <i class="fas fa-<?php echo ($_GET['type'] === 'success') ? 'check-circle' : (($_GET['type'] === 'warning') ? 'exclamation-circle' : 'info-circle'); ?>"></i>
            <?php echo htmlspecialchars($_GET['msg']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="leave-stats">
        <div class="stat-card pending">
            <span class="stat-number"><?php echo count($pendingLeaves); ?></span>
            <span class="stat-label">Pending Requests</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo count($pendingLeaves) > 0 ? round(count($pendingLeaves) * 0.3) : 0; ?></span>
            <span class="stat-label">Urgent Today</span>
        </div>
        <div class="stat-card approved">
            <span class="stat-number">📊</span>
            <span class="stat-label">Review Status</span>
        </div>
    </div>

    <!-- Leave Requests -->
    <div class="row">
        <div class="col-md-12">
            <?php if (count($pendingLeaves) > 0): ?>
                <div style="display:flex; flex-direction:column; gap:20px;">
                    <?php foreach ($pendingLeaves as $leave):
                        $leaveStart = new DateTime($leave['leave_start_date']);
                        $leaveEnd = new DateTime($leave['leave_end_date']);
                        $days = $leaveStart->diff($leaveEnd)->days + 1;
                        $isUrgent = $leaveStart->diff(new DateTime())->days <= 2 && $leaveStart->diff(new DateTime())->invert === 1;
                    ?>
                        <div class="card leave-card <?php echo $isUrgent ? 'urgent' : ''; ?> mb-3">
                            <div class="card-body">
                                <div class="row align-items-start">
                                    <!-- Doctor Info -->
                                    <div class="col-md-3">
                                        <div class="doctor-info">
                                            <div class="doctor-avatar">
                                                <?php echo strtoupper(substr($leave['first_name'], 0, 1) . substr($leave['last_name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <h6 class="mb-0">Dr. <?php echo htmlspecialchars($leave['first_name'] . ' ' . $leave['last_name']); ?></h6>
                                                <small class="text-muted">
                                                    <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($leave['email']); ?>
                                                </small>
                                                <br>
                                                <span class="status-badge status-pending">
                                                    <i class="fas fa-clock"></i> Pending
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Leave Details -->
                                    <div class="col-md-3">
                                        <div>
                                            <h6 class="text-muted mb-2">Leave Dates</h6>
                                            <div class="date-range">
                                                <i class="fas fa-calendar-alt"></i>
                                                <strong><?php echo $leaveStart->format('M d'); ?></strong>
                                                to
                                                <strong><?php echo $leaveEnd->format('M d, Y'); ?></strong>
                                            </div>
                                            <p class="mb-0 mt-2">
                                                <small class="text-muted">
                                                    <i class="fas fa-hourglass-half"></i>
                                                    <strong><?php echo $days; ?></strong> day<?php echo $days > 1 ? 's' : ''; ?>
                                                </small>
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Reason -->
                                    <div class="col-md-3">
                                        <h6 class="text-muted mb-2">Reason</h6>
                                        <div class="reason-box">
                                            <?php echo htmlspecialchars($leave['reason'] ?? 'No reason provided'); ?>
                                        </div>
                                    </div>

                                    <!-- Actions -->
                                    <div class="col-md-3 mt-4 text-end">
                                        <div class="action-buttons">
                                            <button class="btn btn-sm btn-success w-100" data-bs-toggle="modal"
                                                data-bs-target="#approveModal<?php echo $leave['leave_id']; ?>"
                                                title="Approve this leave request">
                                                <i class="fas fa-check"></i> Approve
                                            </button>
                                            <button class="btn btn-sm btn-danger w-100" data-bs-toggle="modal"
                                                data-bs-target="#rejectModal<?php echo $leave['leave_id']; ?>"
                                                title="Reject this leave request">
                                                <i class="fas fa-times"></i> Reject
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Approve Modal -->
                        <div class="modal fade" id="approveModal<?php echo $leave['leave_id']; ?>" tabindex="-1">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content border-success">
                                    <div class="modal-header bg-success text-white">
                                        <h5 class="modal-title">
                                            <i class="fas fa-check-circle"></i> Approve Leave Request
                                        </h5>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST">
                                        <div class="modal-body">
                                            <div class="alert alert-info mb-3">
                                                <i class="fas fa-info-circle"></i>
                                                <strong>Note:</strong> Approving will auto-cancel unconfirmed appointments during this period.
                                            </div>
                                            <p><strong>Doctor:</strong> Dr. <?php echo htmlspecialchars($leave['first_name'] . ' ' . $leave['last_name']); ?></p>
                                            <p><strong>Leave Period:</strong><br>
                                                <?php echo $leaveStart->format('M d'); ?> to <?php echo $leaveEnd->format('M d, Y'); ?>
                                                <span class="badge bg-secondary"><?php echo $days; ?> days</span>
                                            </p>
                                            <div class="mb-3">
                                                <label for="approveNotes" class="form-label">Approval Notes (Optional)</label>
                                                <textarea class="form-control" id="approveNotes" name="notes" rows="3"
                                                    placeholder="Add any special instructions or notes..."></textarea>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <input type="hidden" name="action" value="approve">
                                            <input type="hidden" name="leave_id" value="<?php echo $leave['leave_id']; ?>">
                                            <button type="submit" class="btn btn-success">
                                                <i class="fas fa-check"></i> Confirm Approval
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Reject Modal -->
                        <div class="modal fade" id="rejectModal<?php echo $leave['leave_id']; ?>" tabindex="-1">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content border-danger">
                                    <div class="modal-header bg-danger text-white">
                                        <h5 class="modal-title">
                                            <i class="fas fa-times-circle"></i> Reject Leave Request
                                        </h5>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST">
                                        <div class="modal-body">
                                            <div class="alert alert-warning mb-3">
                                                <i class="fas fa-exclamation-triangle"></i>
                                                <strong>Important:</strong> The doctor will be notified of the rejection reason.
                                            </div>
                                            <p><strong>Doctor:</strong> Dr. <?php echo htmlspecialchars($leave['first_name'] . ' ' . $leave['last_name']); ?></p>
                                            <p><strong>Leave Period:</strong><br>
                                                <?php echo $leaveStart->format('M d'); ?> to <?php echo $leaveEnd->format('M d, Y'); ?>
                                            </p>
                                            <div class="mb-3">
                                                <label for="rejectReason" class="form-label">Reason for Rejection <span class="text-danger">*</span></label>
                                                <textarea class="form-control" id="rejectReason" name="reason" rows="3" required
                                                    placeholder="Provide a clear reason for rejection..."></textarea>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <input type="hidden" name="action" value="reject">
                                            <input type="hidden" name="leave_id" value="<?php echo $leave['leave_id']; ?>">
                                            <button type="submit" class="btn btn-danger">
                                                <i class="fas fa-times"></i> Confirm Rejection
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="card border-0 bg-light">
                    <div class="card-body empty-state">
                        <div class="empty-state-icon">
                            <i class="fas fa-inbox"></i>
                        </div>
                        <h5>All Caught Up! 🎉</h5>
                        <p class="mb-0">No pending leave requests to review at the moment.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Help Section -->
    <div class="row mt-5">
        <div class="col-md-12">
            <div class="card bg-light border-0">
                <div class="card-body">
                    <h6 class="card-title">
                        <i class="fas fa-question-circle"></i> How to Use
                    </h6>
                    <ul class="mb-0">
                        <li><strong>Approve:</strong> Click "Approve" to accept a leave request. This will auto-cancel unconfirmed appointments.</li>
                        <li><strong>Reject:</strong> Click "Reject" to decline a leave request with a reason.</li>
                        <li><strong>Notes:</strong> Add optional notes or instructions when approving.</li>
                        <li><strong>Auto-Cascade:</strong> Confirmed appointments are flagged for manual review.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Auto-dismiss alerts after 5 seconds
    document.addEventListener('DOMContentLoaded', function() {
        const alert = document.querySelector('[role="alert"]');
        if (alert && alert.classList.contains('show')) {
            setTimeout(() => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            }, 5000);
        }
    });

    // Keyboard shortcuts
    document.addEventListener('keydown', function(e) {
        // Ctrl/Cmd + A for first approve button
        if ((e.ctrlKey || e.metaKey) && e.key === 'a') {
            e.preventDefault();
            const approveBtn = document.querySelector('[data-bs-target^="#approveModal"]');
            if (approveBtn) approveBtn.click();
        }
    });
</script>

<style>
    @keyframes slideInDown {
        from {
            transform: translateY(-20px);
            opacity: 0;
        }

        to {
            transform: translateY(0);
            opacity: 1;
        }
    }

    .alert {
        border-radius: 8px;
    }

    .modal-content {
        border-radius: 8px;
        border-width: 2px;
    }

    .btn {
        border-radius: 6px;
        font-weight: 500;
    }

    .card {
        border-radius: 8px;
        border: 1px solid #e9ecef;
    }
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>