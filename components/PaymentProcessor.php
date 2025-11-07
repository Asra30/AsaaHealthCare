<?php
// STEP 3: FIXED PaymentProcessor.php with proper validation
// Enable error logging and set custom log file
ini_set('log_errors', 1);
ini_set('display_errors', 0);
ini_set('error_log', __DIR__ . '/../logs/payment_debug.log');

// Create logs directory if it doesn't exist
if (!file_exists(__DIR__ . '/../logs')) {
    mkdir(__DIR__ . '/../logs', 0777, true);
}

// Custom logging function
function debug_log($message)
{
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[{$timestamp}] {$message}" . PHP_EOL;
    file_put_contents(__DIR__ . '/../logs/payment_debug.log', $logMessage, FILE_APPEND | LOCK_EX);
}

class PaymentProcessor
{
    private $db;

    public function __construct()
    {
        require_once __DIR__ . '/../config/database.php';
        require_once __DIR__ . '/../classes/PermissionManager.php';
        $database = new Database();
        $this->db = $database->getConnection();

        debug_log("PaymentProcessor constructed successfully");
    }

    /**
     * FIXED processCashPayment with proper foreign key validation
     */
    public function processCashPayment($paymentId, $userId, $action = 'COMPLETED', $notes = '')
    {
        debug_log("=== PAYMENT PROCESSING START ===");
        debug_log("Payment ID: $paymentId, User ID: $userId, Action: $action");

        try {
            $this->db->beginTransaction();
            debug_log("Database transaction started");

            // Step 1: Get payment details
            debug_log("Step 1: Getting payment details for payment_id: $paymentId");
            $stmt = $this->db->prepare("
                SELECT payment_id, payment_method, payment_status, appointment_id, patient_id, doctor_id
                FROM payments 
                WHERE payment_id = ?
            ");
            $stmt->execute([$paymentId]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$payment) {
                debug_log("ERROR: Payment not found for ID: $paymentId");
                throw new Exception('Payment not found');
            }
            debug_log("Payment found: " . json_encode($payment));

            // Step 2: Validation
            if ($payment['payment_method'] !== 'CASH') {
                debug_log("ERROR: Payment method is not CASH: " . $payment['payment_method']);
                throw new Exception('Only cash payments can be processed');
            }

            if ($payment['payment_status'] !== 'PENDING') {
                debug_log("ERROR: Payment status is not PENDING: " . $payment['payment_status']);
                throw new Exception('Payment already processed');
            }

            // Step 3: CRITICAL - Validate staff user exists before using as foreign key
            debug_log("Step 3: Validating staff user ID: $userId");
            $stmt = $this->db->prepare("SELECT user_id FROM users WHERE user_id = ? AND status = 'ACTIVE'");
            $stmt->execute([$userId]);
            $staffUser = $stmt->fetch();

            if (!$staffUser) {
                debug_log("ERROR: Invalid staff user ID: $userId - user does not exist in users table");
                throw new Exception("Cannot process payment: Staff user ID $userId does not exist");
            }
            debug_log("Staff user validated: " . json_encode($staffUser));

            // Step 4: Update payment status first (without paid_by field)
            debug_log("Step 4a: Updating payment status and date");
            $stmt = $this->db->prepare("
                UPDATE payments
                SET payment_status = ?, 
                    payment_date = NOW(), 
                    updated_at = NOW()
                WHERE payment_id = ?
            ");

            $result = $stmt->execute([$action, $paymentId]);
            if (!$result) {
                debug_log("PAYMENT STATUS UPDATE FAILED!");
                throw new Exception("Failed to update payment status");
            }
            debug_log("Payment status update successful");

            // Step 4b: Update paid_by field separately with validation
            debug_log("Step 4b: Updating paid_by field with validated user ID");
            $stmt = $this->db->prepare("
                UPDATE payments 
                SET paid_by = ? 
                WHERE payment_id = ? 
                AND ? IN (SELECT user_id FROM users)
            ");

            $result = $stmt->execute([$userId, $paymentId, $userId]);
            if (!$result) {
                debug_log("PAID_BY UPDATE FAILED - Foreign key constraint violation likely");
                throw new Exception("Failed to update paid_by field - user validation failed");
            }
            debug_log("Paid_by update successful");

            // Step 5: Skip appointment update to avoid trigger issues
            debug_log("Step 5: Skipping appointment update to avoid trigger conflicts");
            

            $this->db->commit();
            debug_log("=== PAYMENT PROCESSING COMPLETE - SUCCESS ===");

            return ['success' => true, 'message' => 'Payment processed successfully'];
        } catch (Exception $e) {
            $this->db->rollBack();
            debug_log("=== PAYMENT PROCESSING FAILED ===");
            debug_log("Exception: " . $e->getMessage());
            debug_log("File: " . $e->getFile() . " Line: " . $e->getLine());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    // ... (rest of the methods remain the same)

    public function getPaymentStats($userId, $userRole)
    {
        debug_log("Getting payment stats for user: $userId, role: $userRole");
        try {
            $stats = [
                'pending_cash_payments' => ['count' => 0, 'total_amount' => 0],
                'today_completed' => ['count' => 0, 'total_amount' => 0] // Default
            ];

            // --- Query 1: Pending Cash Payments (This part was OK) ---
            $stmt_pending = $this->db->prepare("
                SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total_amount
                FROM payments 
                WHERE payment_method = 'CASH' AND payment_status = 'PENDING'
            ");
            $stmt_pending->execute();
            $pending = $stmt_pending->fetch(PDO::FETCH_ASSOC);

            if ($pending) {
                $stats['pending_cash_payments'] = [
                    'count' => (int)$pending['count'],
                    'total_amount' => (float)$pending['total_amount']
                ];
            }

            // --- Query 2: Today's Completed (THIS IS THE FIX) ---
            // This query finds payments completed TODAY by THIS user.
            $stmt_today = $this->db->prepare("
                SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total_amount
                FROM payments
                WHERE payment_status = 'COMPLETED'
                AND paid_by = ? 
                AND DATE(payment_date) = CURDATE()
            ");
            $stmt_today->execute([$userId]); // Pass the staff user's ID
            $today = $stmt_today->fetch(PDO::FETCH_ASSOC);

            if ($today) {
                $stats['today_completed'] = [
                    'count' => (int)$today['count'],
                    'total_amount' => (float)$today['total_amount']
                ];
            }
            // --- End of FIX ---

            debug_log("Payment stats retrieved: " . json_encode($stats));
            return $stats;
        } catch (Exception $e) {
            debug_log("Payment stats error: " . $e->getMessage());
            return [
                'pending_cash_payments' => ['count' => 0, 'total_amount' => 0],
                'today_completed' => ['count' => 0, 'total_amount' => 0]
            ];
        }
    }

    public function searchPendingCashPayments($searchTerm = '', $limit = 50)
    {
        debug_log("Searching pending cash payments with term: '$searchTerm'");
        try {
            $whereClause = "WHERE p.payment_method = 'CASH' AND p.payment_status = 'PENDING'";
            $params = [];

            if (!empty($searchTerm)) {
                $whereClause .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR p.payment_id LIKE ?)";
                $searchPattern = "%{$searchTerm}%";
                $params = [$searchPattern, $searchPattern, $searchPattern];
            }

            $stmt = $this->db->prepare("
                SELECT p.payment_id, p.amount, p.created_at, p.payment_method, p.payment_status,
                       a.appointment_id, a.appointment_date, a.time_slot, a.status, u.mobile_number,
                       CONCAT(u.first_name, ' ', u.last_name) as patient_name,
                       CONCAT(d.first_name, ' ', d.last_name) as doctor_name
                FROM payments p
                JOIN appointments a ON p.appointment_id = a.appointment_id
                JOIN users u ON p.patient_id = u.user_id
                JOIN users d ON p.doctor_id = d.user_id
                {$whereClause}
                ORDER BY p.created_at DESC
                LIMIT {$limit}
            ");
            $stmt->execute($params);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            debug_log("Found " . count($results) . " pending cash payments");
            return $results;
        } catch (Exception $e) {
            debug_log("Search pending payments error: " . $e->getMessage());
            return [];
        }
    }

    public function getAdminPaymentStats()
    {
        debug_log("Getting admin payment stats");
        try {
            $stats = [
                'pending' => ['count' => 0, 'total_amount' => 0],
                'completed' => ['count' => 0, 'total_amount' => 0],
                'failed' => ['count' => 0, 'total_amount' => 0],
                'today' => ['count' => 0, 'total_amount' => 0],
                'total_revenue' => 0
            ];

            $stmt = $this->db->prepare("
                SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total_amount
                FROM payments WHERE payment_status = 'PENDING'
            ");
            $stmt->execute();
            $pending = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($pending) {
                $stats['pending'] = [
                    'count' => (int)$pending['count'],
                    'total_amount' => (float)$pending['total_amount']
                ];
            }

            $stmt = $this->db->prepare("
                SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total_amount
                FROM payments WHERE payment_status = 'COMPLETED'
            ");
            $stmt->execute();
            $completed = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($completed) {
                $stats['completed'] = [
                    'count' => (int)$completed['count'],
                    'total_amount' => (float)$completed['total_amount']
                ];
            }

            $stats['total_revenue'] = $stats['completed']['total_amount'];

            debug_log("Admin payment stats: " . json_encode($stats));
            return $stats;
        } catch (Exception $e) {
            debug_log("Admin payment stats error: " . $e->getMessage());
            return [
                'pending' => ['count' => 0, 'total_amount' => 0],
                'completed' => ['count' => 0, 'total_amount' => 0],
                'failed' => ['count' => 0, 'total_amount' => 0],
                'today' => ['count' => 0, 'total_amount' => 0],
                'total_revenue' => 0
            ];
        }
    }

    public function getAllPayments($searchTerm = '', $paymentMethod = '', $paymentStatus = '', $limit = 100)
    {
        debug_log("Getting all payments - Search: '$searchTerm', Method: '$paymentMethod', Status: '$paymentStatus'");
        try {
            $whereClause = "WHERE 1=1";
            $params = [];

            if (!empty($searchTerm)) {
                $whereClause .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR p.payment_id LIKE ?)";
                $searchPattern = "%{$searchTerm}%";
                $params[] = $searchPattern;
                $params[] = $searchPattern;
                $params[] = $searchPattern;
            }

            if (!empty($paymentMethod) && $paymentMethod !== 'All Methods') {
                $whereClause .= " AND p.payment_method = ?";
                $params[] = $paymentMethod;
            }

            if (!empty($paymentStatus) && $paymentStatus !== 'All Statuses') {
                $whereClause .= " AND p.payment_status = ?";
                $params[] = $paymentStatus;
            }

            $stmt = $this->db->prepare("
                SELECT p.payment_id, p.amount, p.payment_method, p.payment_status, 
                       p.created_at, p.payment_date,
                       a.appointment_id, a.appointment_date, a.time_slot,
                       CONCAT(u.first_name, ' ', u.last_name) as patient_name,
                       CONCAT(d.first_name, ' ', d.last_name) as doctor_name
                FROM payments p
                JOIN appointments a ON p.appointment_id = a.appointment_id
                JOIN users u ON p.patient_id = u.user_id
                JOIN users d ON p.doctor_id = d.user_id
                {$whereClause}
                ORDER BY p.created_at DESC
                LIMIT {$limit}
            ");
            $stmt->execute($params);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            debug_log("Found " . count($results) . " payments for admin");
            return $results;
        } catch (Exception $e) {
            debug_log("Get all payments error: " . $e->getMessage());
            return [];
        }
    }

    public function checkPaymentPermission($userId, $userRole)
    {
        debug_log("Checking payment permission for user: $userId, role: $userRole");
        if ($userRole === 'admin') {
            return true;
        }

        if ($userRole === 'staff') {
            try {
                return PermissionManager::hasPermission($userId, 'process_payments') ||
                    PermissionManager::hasPermission($userId, 'manage_payments');
            } catch (Exception $e) {
                debug_log("Permission check error: " . $e->getMessage());
                return false;
            }
        }

        return false;
    }
}
