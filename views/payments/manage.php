<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../classes/PermissionManager.php';
require_once __DIR__ . '/../../classes/Logger.php';

if (empty($_SESSION['user_id']) || empty($_SESSION['user_role'])) {
    header('Location: ' . BASE_URL . '/views/auth/login.php');
    exit;
}

$userRole = $_SESSION['user_role'];
$userId = $_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'Unknown';

if (!in_array($userRole, ['admin', 'staff'])) {
    http_response_code(403);
    $_SESSION['error'] = 'Access Denied';
    header('Location: ' . BASE_URL . '/access-denied.php');
    exit;
}

$staffPermissions = [];
if ($userRole === 'staff' && $userId) {
    try {
        $staffPermissions = PermissionManager::getStaffPermissions($userId);
        if (!is_array($staffPermissions)) {
            $staffPermissions = [];
        }
    } catch (Exception $e) {
        error_log("Permission error: " . $e->getMessage());
        $staffPermissions = [];
    }
}

$canProcessPayment = false;
if ($userRole === 'admin') {
    $canProcessPayment = true;
} elseif ($userRole === 'staff' && $userId) {
    $stmt = $db->prepare("
        SELECT 1 FROM staff_permissions 
        WHERE staff_id = ? 
        AND permission_name IN ('process_payments', 'manage_payments') 
        AND granted = 1
    ");
    $stmt->execute([$userId]);
    $canProcessPayment = ($stmt->fetch() !== false);
}

// ============================================================
// HANDLE FORM PAYMENT PROCESSING - FIRST BEFORE ANY OUTPUT
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canProcessPayment && isset($_POST['action']) && $_POST['action'] === 'process_payment') {
    try {
        $paymentId = filter_var($_POST['payment_id'] ?? 0, FILTER_VALIDATE_INT);
        if (!$paymentId) {
            $_SESSION['error'] = 'Invalid payment ID';
        } else {
            global $db;
            $stmt = $db->prepare("SELECT p.*, a.appointment_id FROM payments p JOIN appointments a ON p.appointment_id = a.appointment_id WHERE p.payment_id = ?");
            $stmt->execute([$paymentId]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$payment) {
                $_SESSION['error'] = 'Payment not found';
            } elseif ($payment['payment_method'] !== 'CASH' || $payment['payment_status'] !== 'PENDING') {
                $_SESSION['error'] = 'Only pending cash payments can be processed';
            } else {
                $transactionRef = 'CASH-' . date('Ymd') . '-' . str_pad($paymentId, 5, '0', STR_PAD_LEFT);
                $updateStmt = $db->prepare("UPDATE payments SET payment_status = 'COMPLETED', payment_date = NOW(), paid_by = ?, transaction_reference = ? WHERE payment_id = ?");
                $result = $updateStmt->execute([$userId, $transactionRef, $paymentId]);
                
                if ($result) {
                    $_SESSION['success'] = 'Payment processed successfully!';
                    Logger::info("Payment $paymentId processed by $userName (Transaction: $transactionRef)");
                } else {
                    $_SESSION['error'] = 'Failed to update payment';
                }
            }
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        Logger::error("Payment processing error: " . $e->getMessage());
    }
    
    // Redirect after processing
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// ============================================================
// NOW LOAD PAGE CONTENT
// ============================================================
$pageTitle = "Payment Management";
include __DIR__ . '/../../includes/header.php';

try {
    $page = max(1, filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT));
    $recordsPerPage = 15;
    $offset = ($page - 1) * $recordsPerPage;
    $filterStatus = $_GET['status'] ?? '';
    $filterMethod = $_GET['method'] ?? '';
    $searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';

    global $db;

    $baseSelect = "SELECT p.payment_id, p.appointment_id, p.payment_method, p.payment_status, p.amount, p.payment_date, a.appointment_date, a.time_slot, u.first_name AS patient_first, u.last_name AS patient_last, u.email, d.first_name AS doctor_first, d.last_name AS doctor_last, p.paid_by, p.transaction_reference";
    $baseFrom = "FROM payments p JOIN appointments a ON p.appointment_id = a.appointment_id JOIN users u ON a.patient_id = u.user_id JOIN users d ON a.doctor_id = d.user_id";

    $whereClause = "WHERE 1=1";
    $params = [];

    if (!empty($filterStatus)) {
        $whereClause .= " AND p.payment_status = ?";
        $params[] = $filterStatus;
    }

    if (!empty($filterMethod)) {
        $whereClause .= " AND p.payment_method = ?";
        $params[] = $filterMethod;
    }

    if (!empty($searchTerm)) {
        $searchLike = '%' . $searchTerm . '%';
        $whereClause .= " AND (LOWER(u.first_name) LIKE LOWER(?) OR LOWER(u.last_name) LIKE LOWER(?) OR LOWER(u.email) LIKE LOWER(?))";
        $params[] = $searchLike;
        $params[] = $searchLike;
        $params[] = $searchLike;
    }

    $countQuery = "SELECT COUNT(*) as total " . $baseFrom . " " . $whereClause;
    $countStmt = $db->prepare($countQuery);
    $countStmt->execute($params);
    $totalRecords = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];

    $totalPages = ceil($totalRecords / $recordsPerPage);
    if ($page > $totalPages && $totalPages > 0) {
        $page = $totalPages;
    }

    $dataQuery = $baseSelect . " " . $baseFrom . " " . $whereClause . " ORDER BY p.payment_date DESC, p.payment_id DESC LIMIT " . $offset . ", " . $recordsPerPage;
    $stmt = $db->prepare($dataQuery);
    $stmt->execute($params);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    error_log("Payments error: " . $e->getMessage());
    Logger::error("FATAL Error: " . $e->getMessage());
    $_SESSION['error'] = 'Error: ' . $e->getMessage();
    $payments = [];
    $totalRecords = 0;
    $totalPages = 0;
}
?>

<style>

    /* Pagination */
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
  color: var(--asaa-primary); /* teal */
  border-radius: 0.5rem;
  cursor: pointer;
  font-size: 0.9rem;
  font-weight: 500;
  transition: all 0.2s;
  text-decoration: none;
}

.pagination-item:hover:not(.disabled) {
  border-color: var(--asaa-primary);
  background: rgba(32, 125, 135, 0.1); /* light teal tint */
  transform: translateY(-2px);
}

.pagination-item.active {
  background: var(--asaa-primary);
  color: white;
  border-color: var(--asaa-primary);
}

.pagination-item.disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.pagination-info {
  text-align: center;
  margin-top: 1.5rem;
  color: #6c757d;
  font-size: 0.9rem;
}
    </style>

<div class="container-fluid py-4">
    <!-- Status Messages -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle"></i> <?= $_SESSION['success'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle"></i> <?= $_SESSION['error'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="row mb-4">
        <div class="col-12">
            <h2><i class="fas fa-credit-card"></i> Payment Management
                <?php if ($userRole === 'admin'): ?>
                    <span class="badge bg-danger">Admin</span>
                <?php elseif ($canProcessPayment): ?>
                    <span class="badge bg-success">Staff</span>
                <?php else: ?>
                    <span class="badge bg-secondary">View Only</span>
                <?php endif; ?>
            </h2>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <input type="text" name="search" class="form-control" placeholder="Search patient..." value="<?= htmlspecialchars($searchTerm) ?>">
                    <small class="text-muted">First name, last name, or email</small>
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="PENDING" <?= $filterStatus === 'PENDING' ? 'selected' : '' ?>>Pending</option>
                        <option value="COMPLETED" <?= $filterStatus === 'COMPLETED' ? 'selected' : '' ?>>Completed</option>
                        <option value="FAILED" <?= $filterStatus === 'FAILED' ? 'selected' : '' ?>>Failed</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="method" class="form-select">
                        <option value="">All Methods</option>
                        <option value="CASH" <?= $filterMethod === 'CASH' ? 'selected' : '' ?>>Cash</option>
                        <option value="CARD" <?= $filterMethod === 'CARD' ? 'selected' : '' ?>>Card</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search"></i> Filter</button>
                </div>
                <div class="col-md-2">
                    <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn btn-secondary w-100"><i class="fas fa-redo"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <?php if (!empty($searchTerm) || !empty($filterStatus) || !empty($filterMethod)): ?>
    <div class="alert alert-info mb-3">
        <strong>Filters Applied:</strong>
        <?php if (!empty($searchTerm)): ?>Search: <strong><?= htmlspecialchars($searchTerm) ?></strong><?php endif; ?>
        <?php if (!empty($filterStatus)): ?>Status: <strong><?= htmlspecialchars($filterStatus) ?></strong><?php endif; ?>
        <?php if (!empty($filterMethod)): ?>Method: <strong><?= htmlspecialchars($filterMethod) ?></strong><?php endif; ?>
        <br><strong>Results:</strong> <?= $totalRecords ?> payment<?= $totalRecords !== 1 ? 's' : '' ?>
    </div>
    <?php endif; ?>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Payment ID</th>
                        <th>Appointment ID</th>
                        <th>Patient</th>
                        <th>Doctor</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td><strong>#<?= $payment['payment_id'] ?></strong></td>
                            <td><strong>#<?= $payment['appointment_id'] ?></strong></td>
                            <td>
                                <?= htmlspecialchars($payment['patient_first'] . ' ' . $payment['patient_last']) ?>
                                <br><small class="text-muted"><?= htmlspecialchars($payment['email']) ?></small>
                            </td>
                            <td>Dr. <?= htmlspecialchars($payment['doctor_first'] . ' ' . $payment['doctor_last']) ?></td>
                            <td><strong>LKR <?= number_format($payment['amount'] ?? 0, 2) ?></strong></td>
                            <td><span class="badge bg-<?= $payment['payment_method'] === 'CASH' ? 'warning text-dark' : 'info' ?>"><?= htmlspecialchars($payment['payment_method']) ?></span></td>
                            <td><span class="badge bg-<?= $payment['payment_status'] === 'PENDING' ? 'danger' : ($payment['payment_status'] === 'COMPLETED' ? 'success' : 'secondary') ?>"><?= htmlspecialchars($payment['payment_status']) ?></span></td>
                            <td><?= !empty($payment['payment_date']) ? date('M d, Y', strtotime($payment['payment_date'])) : 'Pending' ?></td>
                            <td>
                                <?php if ($payment['payment_status'] === 'PENDING' && $payment['payment_method'] === 'CASH' && $canProcessPayment): ?>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="action" value="process_payment">
                                        <input type="hidden" name="payment_id" value="<?= $payment['payment_id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-success" onclick="return confirm('Process this payment? ID: #<?= $payment['payment_id'] ?>')"><i class="fas fa-check"></i> Pay</button>
                                    </form>
                                <?php elseif ($payment['payment_status'] === 'COMPLETED'): ?>
                                    <a href="<?= BASE_URL ?>/views/payments/receipt.php?payment_id=<?= $payment['payment_id'] ?>" class="btn btn-sm btn-info"><i class="fas fa-download"></i> Receipt</a>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($payments)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                <i class="fas fa-inbox"></i> <?php if (!empty($searchTerm) || !empty($filterStatus) || !empty($filterMethod)): ?>No payments found matching your criteria<?php else: ?>No payments found<?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="card-footer">
    <nav aria-label="Page navigation">
        <div class="pagination-modern">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a 
                    class="pagination-item <?= $i === $page ? 'active' : '' ?>" 
                    href="<?= $_SERVER['PHP_SELF'] ?>?page=<?= $i ?>&status=<?= urlencode($filterStatus) ?>&method=<?= urlencode($filterMethod) ?>&search=<?= urlencode($searchTerm) ?>">
                    <?= $i ?>
                </a>
            <?php endfor; ?>
        </div>
    </nav>
</div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>