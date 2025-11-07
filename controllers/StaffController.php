<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../repositories/AppointmentRepository.php';
require_once __DIR__ . '/../repositories/UserRepository.php';
require_once __DIR__ . '/../classes/PermissionManager.php';

class StaffController {
    private $db;
    private $appointmentRepository;
    private $userRepository;


    public function __construct() {
        global $db;
        $this->db = $db;
        $this->appointmentRepository = new AppointmentRepository($this->db);
        $this->userRepository = new UserRepository($this->db);
    }

    /**
     * Get staff dashboard data based on permissions
     */
    public function getDashboardData($staffId) {
        try {
            $data = [];

            // Today's appointments (if has permission)
            if (PermissionManager::hasPermission($staffId, 'view_appointments')) {
                $data['todayAppointments'] = $this->getTodayAppointments();
            }

            // Pending appointments needing staff attention
            if (PermissionManager::hasPermission($staffId, 'view_appointments')) {
                $data['pendingAppointments'] = $this->getPendingAppointments();
            }

            // Statistics based on permissions
            $data['stats'] = $this->getStaffStatistics($staffId);

            return [
                'success' => true,
                'data' => $data
            ];
        } catch (Exception $e) {
            error_log("Staff dashboard data error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to load dashboard data'];
        }
    }

    /**
     * PERMISSION-CONTROLLED: Get appointments based on staff permissions
     */
    public function getAllAppointments($staffId, $filters = []) {
        // Check permission
        if (!PermissionManager::hasPermission($staffId, 'view_appointments')) {
            return ['success' => false, 'message' => 'Permission denied'];
        }

        try {
            $query = "SELECT a.*, 
                             CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                             p.email as patient_email, p.mobile_number as patient_mobile,
                             CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                             s.specialization_name,
                             COALESCE(pay.payment_status, 'PENDING') as payment_status
                      FROM appointments a 
                      JOIN users p ON a.patient_id = p.user_id
                      JOIN users d ON a.doctor_id = d.user_id
                      JOIN doctor_details dd ON d.user_id = dd.user_id
                      JOIN specializations s ON dd.specialization_id = s.specialization_id
                      LEFT JOIN payments pay ON a.appointment_id = pay.appointment_id
                      WHERE 1=1";

            $params = [];

            // Apply filters
            if (!empty($filters['status'])) {
                $query .= " AND a.status = ?";
                $params[] = $filters['status'];
            }

            if (!empty($filters['date'])) {
                $query .= " AND a.appointment_date = ?";
                $params[] = $filters['date'];
            }

            if (!empty($filters['doctor_id'])) {
                $query .= " AND a.doctor_id = ?";
                $params[] = $filters['doctor_id'];
            }

            if (!empty($filters['patient_search'])) {
                $query .= " AND (p.first_name LIKE ? OR p.last_name LIKE ? OR p.email LIKE ?)";
                $searchTerm = "%" . $filters['patient_search'] . "%";
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }

            $query .= " ORDER BY a.appointment_date DESC, a.time_slot DESC";

            $stmt = $this->db->prepare($query);
            $stmt->execute($params);

            return ['success' => true, 'data' => $stmt->fetchAll()];

        } catch (Exception $e) {
            error_log("Get all appointments error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to load appointments'];
        }
    }

    /**
     * PERMISSION-CONTROLLED: Update appointment status
     */
    public function updateAppointmentStatus($staffId, $appointmentId, $status, $notes = null) {
        // Check permission based on action
        $requiredPermission = 'view_appointments';
        if ($status === 'CANCELLED') {
            $requiredPermission = 'cancel_appointments';
        }

        if (!PermissionManager::hasPermission($staffId, $requiredPermission)) {
            return ['success' => false, 'message' => 'Permission denied for this action'];
        }

        try {
            $query = "UPDATE appointments SET status = ?, updated_at = NOW()";
            $params = [$status];

            if ($notes !== null) {
                $query .= ", notes = ?";
                $params[] = $notes;
            }

            $query .= " WHERE appointment_id = ?";
            $params[] = $appointmentId;

            $stmt = $this->db->prepare($query);
            $result = $stmt->execute($params);

            if ($result) {
                $this->logStaffAction($staffId, $appointmentId, 'STAFF_STATUS_UPDATE', ['status' => $status]);
                return ['success' => true, 'message' => 'Appointment status updated successfully'];
            } else {
                return ['success' => false, 'message' => 'Failed to update appointment status'];
            }

        } catch (Exception $e) {
            error_log("Staff update appointment status error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update appointment status'];
        }
    }

    /**
     * PERMISSION-CONTROLLED: Create walk-in appointment
     */
    public function createWalkInAppointment($staffId, $appointmentData) {
        if (!PermissionManager::hasPermission($staffId, 'create_walkin')) {
            return ['success' => false, 'message' => 'Permission denied'];
        }

        try {
            $this->db->beginTransaction();

            // Create appointment
            $appointmentData['created_by'] = $staffId;
            $appointmentId = $this->appointmentRepository->create($appointmentData);

            if ($appointmentId) {
                $this->db->commit();
                $this->logStaffAction($staffId, $appointmentId, 'STAFF_WALKIN_CREATE', $appointmentData);
                return ['success' => true, 'message' => 'Walk-in appointment created successfully', 'appointment_id' => $appointmentId];
            } else {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Failed to create walk-in appointment'];
            }

        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("Create walk-in appointment error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to create appointment'];
        }
    }

    /**
     * PERMISSION-CONTROLLED: Register new patient
     */
    public function registerPatient($staffId, $patientData) {
        if (!PermissionManager::hasPermission($staffId, 'register_patients')) {
            return ['success' => false, 'message' => 'Permission denied'];
        }

        try {
            $this->db->beginTransaction();

            // Check if email already exists
            $stmt = $this->db->prepare("SELECT user_id FROM users WHERE email = ?");
            $stmt->execute([$patientData['email']]);
            if ($stmt->fetch()) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Email already registered'];
            }

            // Get patient role ID
            $stmt = $this->db->prepare("SELECT role_id FROM roles WHERE role_name = 'patient'");
            $stmt->execute();
            $patientRoleId = $stmt->fetchColumn();

            // Create user
            $query = "INSERT INTO users (first_name, last_name, email, mobile_number, password_hash, role_id, status, created_at) 
                     VALUES (?, ?, ?, ?, ?, ?, 'ACTIVE', NOW())";

            $stmt = $this->db->prepare($query);
            $result = $stmt->execute([
                $patientData['first_name'],
                $patientData['last_name'],
                $patientData['email'],
                $patientData['mobile_number'],
                password_hash($patientData['password'], PASSWORD_DEFAULT),
                $patientRoleId
            ]);

            if ($result) {
                $userId = $this->db->lastInsertId();

                // Create user profile
                $profileQuery = "INSERT INTO user_profiles (user_id, date_of_birth, blood_group, allergies, created_at) 
                                VALUES (?, ?, ?, ?, NOW())";
                $stmt = $this->db->prepare($profileQuery);
                $stmt->execute([
                    $userId,
                    $patientData['date_of_birth'] ?? null,
                    $patientData['blood_group'] ?? null,
                    $patientData['allergies'] ?? null
                ]);

                $this->db->commit();
                $this->logStaffAction($staffId, $userId, 'STAFF_PATIENT_REGISTER', $patientData);
                return ['success' => true, 'message' => 'Patient registered successfully', 'patient_id' => $userId];
            } else {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Failed to register patient'];
            }

        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("Register patient error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to register patient'];
        }
    }

    /**
     * PERMISSION-CONTROLLED: Process payment
     */
    public function processPayment($staffId, $appointmentId, $paymentData) {
        if (!PermissionManager::hasPermission($staffId, 'process_payments')) {
            return ['success' => false, 'message' => 'Permission denied'];
        }

        try {
            $this->db->beginTransaction();

            // Check if payment already exists
            $stmt = $this->db->prepare("SELECT payment_id FROM payments WHERE appointment_id = ?");
            $stmt->execute([$appointmentId]);
            $existingPayment = $stmt->fetch();

            if ($existingPayment) {
                // Update existing payment
                $query = "UPDATE payments SET payment_status = 'PAID', payment_method = ?, 
                         transaction_reference = ?, amount = ?, updated_at = NOW() 
                         WHERE appointment_id = ?";
                $params = [$paymentData['payment_method'], $paymentData['reference'], $paymentData['amount'], $appointmentId];
            } else {
                // Create new payment
                $query = "INSERT INTO payments (appointment_id, payment_status, payment_method, 
                         transaction_reference, amount, created_at, updated_at) 
                         VALUES (?, 'PAID', ?, ?, ?, NOW(), NOW())";
                $params = [$appointmentId, $paymentData['payment_method'], $paymentData['reference'], $paymentData['amount']];
            }

            $stmt = $this->db->prepare($query);
            $result = $stmt->execute($params);

            if ($result) {
                // Update appointment status if needed
                $this->db->prepare("UPDATE appointments SET status = 'CONFIRMED' WHERE appointment_id = ? AND status = 'REVIEW'")->execute([$appointmentId]);

                $this->db->commit();
                $this->logStaffAction($staffId, $appointmentId, 'STAFF_PAYMENT_PROCESS', $paymentData);
                return ['success' => true, 'message' => 'Payment processed successfully'];
            } else {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Failed to process payment'];
            }

        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("Process payment error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to process payment'];
        }
    }

    /**
     * PERMISSION-CONTROLLED: Get all patients
     */
    public function getAllPatients($staffId, $filters = []) {
        if (!PermissionManager::hasPermission($staffId, 'register_patients') && 
            !PermissionManager::hasPermission($staffId, 'view_medical_records')) {
            return ['success' => false, 'message' => 'Permission denied'];
        }

        try {
            $query = "SELECT u.*, up.date_of_birth, up.blood_group, up.allergies,
                             COUNT(a.appointment_id) as total_appointments,
                             MAX(a.appointment_date) as last_appointment
                      FROM users u
                      LEFT JOIN user_profiles up ON u.user_id = up.user_id
                      LEFT JOIN appointments a ON u.user_id = a.patient_id
                      WHERE u.role_id = (SELECT role_id FROM roles WHERE role_name = 'patient')";

            $params = [];

            if (!empty($filters['search'])) {
                $query .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
                $searchTerm = "%" . $filters['search'] . "%";
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }

            $query .= " GROUP BY u.user_id ORDER BY u.created_at DESC";

            $stmt = $this->db->prepare($query);
            $stmt->execute($params);

            return ['success' => true, 'data' => $stmt->fetchAll()];

        } catch (Exception $e) {
            error_log("Get all patients error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to load patients'];
        }
    }

    /**
     * PERMISSION-CONTROLLED: Check-in patient
     */
    public function checkInPatient($staffId, $appointmentId) {
        if (!PermissionManager::hasPermission($staffId, 'check_in_patients')) {
            return ['success' => false, 'message' => 'Permission denied'];
        }

        try {
            // Update appointment status to CONSULTING or CONFIRMED
            $query = "UPDATE appointments SET status = 'CONFIRMED', updated_at = NOW() WHERE appointment_id = ? AND status IN ('REVIEW', 'CONFIRMED')";
            $stmt = $this->db->prepare($query);
            $result = $stmt->execute([$appointmentId]);

            if ($result && $stmt->rowCount() > 0) {
                $this->logStaffAction($staffId, $appointmentId, 'STAFF_PATIENT_CHECKIN', ['appointment_id' => $appointmentId]);
                return ['success' => true, 'message' => 'Patient checked in successfully'];
            } else {
                return ['success' => false, 'message' => 'Failed to check in patient or appointment not found'];
            }

        } catch (Exception $e) {
            error_log("Check in patient error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to check in patient'];
        }
    }

    // Private helper methods
    private function getTodayAppointments() {
        $stmt = $this->db->prepare("
            SELECT a.*, 
                   CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                   CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                   p.mobile_number as patient_mobile,
                   s.specialization_name
            FROM appointments a 
            JOIN users p ON a.patient_id = p.user_id
            JOIN users d ON a.doctor_id = d.user_id
            JOIN doctor_details dd ON a.doctor_id = dd.user_id
            JOIN specializations s ON dd.specialization_id = s.specialization_id
            WHERE a.appointment_date = CURDATE()
            ORDER BY a.time_slot ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private function getPendingAppointments() {
        $stmt = $this->db->prepare("
            SELECT a.*, 
                   CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                   CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                   p.mobile_number as patient_mobile
            FROM appointments a 
            JOIN users p ON a.patient_id = p.user_id
            JOIN users d ON a.doctor_id = d.user_id
            WHERE a.status = 'REVIEW'
            ORDER BY a.created_at ASC
            LIMIT 10
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private function getStaffStatistics($staffId) {
        $stats = [];

        // Today's stats (if has permission)
        if (PermissionManager::hasPermission($staffId, 'view_appointments')) {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE()");
            $stmt->execute();
            $stats['today_appointments'] = $stmt->fetchColumn();

            $stmt = $this->db->prepare("SELECT COUNT(*) FROM appointments WHERE status = 'REVIEW'");
            $stmt->execute();
            $stats['pending_reviews'] = $stmt->fetchColumn();
        }

        // Financial stats (if has permission)
        if (PermissionManager::hasPermission($staffId, 'process_payments')) {
            $stmt = $this->db->prepare("
                SELECT COALESCE(SUM(p.amount), 0) 
                FROM payments p 
                JOIN appointments a ON p.appointment_id = a.appointment_id
                WHERE DATE(p.created_at) = CURDATE() AND p.payment_status = 'PAID'
            ");
            $stmt->execute();
            $stats['today_revenue'] = $stmt->fetchColumn();
        }

        // Patient stats (if has permission)
        if (PermissionManager::hasPermission($staffId, 'register_patients')) {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE role_id = (SELECT role_id FROM roles WHERE role_name = 'patient') AND status = 'ACTIVE'");
            $stmt->execute();
            $stats['total_patients'] = $stmt->fetchColumn();
        }

        return $stats;
    }

    private function logStaffAction($staffId, $recordId, $action, $details) {
        try {
            // Use audit_permissions table for staff actions
            $stmt = $this->db->prepare("
                INSERT INTO audit_permissions (staff_id, permission_name, action, performed_by, reason, created_at) 
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $staffId, 
                'staff_action', 
                $action, 
                $staffId,
                json_encode($details)
            ]);
        } catch (Exception $e) {
            error_log("Staff audit log error: " . $e->getMessage());
        }
    }


 /**
     * Load default permissions for a staff position
     * 
     * Reads from permission_templates table by position_id
     * Returns array of permission names
     * 
     * @param int $positionId Staff position ID
     * @return array ['success' => bool, 'permissions' => [], 'message' => string]
     */
    public function loadPositionPermissions($positionId)
    {
        try {
            // Get position first
            $query = "SELECT position_name FROM staff_positions WHERE position_id = :position_id";
            $stmt = $this->db->prepare($query);
            $stmt->execute([':position_id' => $positionId]);
            $position = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$position) {
                return ['success' => false, 'permissions' => [], 'message' => 'Position not found'];
            }

            // Get permission template for this position
            $query = "SELECT default_permissions FROM permission_templates 
                     WHERE position_name = :position_name";
            $stmt = $this->db->prepare($query);
            $stmt->execute([':position_name' => $position['position_name']]);
            $template = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$template) {
                return ['success' => false, 'permissions' => [], 'message' => 'No template for position'];
            }

            // Parse JSON permissions
            $permissions = json_decode($template['default_permissions'], true);
            if (!is_array($permissions)) {
                $permissions = [];
            }

            return [
                'success' => true,
                'permissions' => $permissions,
                'position_name' => $position['position_name'],
                'message' => 'Permissions loaded successfully'
            ];

        } catch (Exception $e) {
            error_log("Load position permissions error: " . $e->getMessage());
            return ['success' => false, 'permissions' => [], 'message' => $e->getMessage()];
        }
    }


 /**
     * Assign default permissions to staff user based on position
     * 
     * Step 1: Load position defaults from permission_templates
     * Step 2: Insert each permission into staff_permissions
     * Step 3: Log to audit_permissions
     * 
     * @param int $staffId Staff user ID
     * @param int $positionId Staff position ID
     * @param int $grantedBy Admin ID who granted
     * @return array ['success' => bool, 'count' => int, 'message' => string]
     */
    public function assignDefaultPermissions($staffId, $positionId, $grantedBy)
    {
        try {
            // Load position permissions
            $posResult = $this->loadPositionPermissions($positionId);

            if (!$posResult['success']) {
                return $posResult;
            }

            $permissions = $posResult['permissions'];
            $assignedCount = 0;

            // Begin transaction
            $this->db->beginTransaction();

            try {
                foreach ($permissions as $permissionName) {
                    // Insert into staff_permissions
                    $query = "INSERT INTO staff_permissions (staff_id, permission_name, granted, granted_by, granted_at)
                             VALUES (:staff_id, :permission_name, 1, :granted_by, NOW())
                             ON DUPLICATE KEY UPDATE granted = 1, updated_at = NOW()";

                    $stmt = $this->db->prepare($query);
                    $result = $stmt->execute([
                        ':staff_id' => $staffId,
                        ':permission_name' => $permissionName,
                        ':granted_by' => $grantedBy
                    ]);

                    if ($result) {
                        $assignedCount++;

                        // Log to audit_permissions
                        $this->logPermissionAction(
                            $staffId,
                            $permissionName,
                            'GRANTED',
                            $grantedBy,
                            'Position template: ' . $posResult['position_name']
                        );
                    }
                }

                // Commit transaction
                $this->db->commit();

                return [
                    'success' => true,
                    'count' => $assignedCount,
                    'message' => "Assigned {$assignedCount} permissions from position template"
                ];

            } catch (Exception $e) {
                $this->db->rollBack();
                throw $e;
            }

        } catch (Exception $e) {
            error_log("Assign default permissions error: " . $e->getMessage());
            return ['success' => false, 'count' => 0, 'message' => $e->getMessage()];
        }
    }

    /**
     * Grant individual permission to staff user
     * 
     * @param int $staffId Staff user ID
     * @param string $permissionName Permission to grant
     * @param int $grantedBy Admin ID who granted
     * @param string $reason Reason for grant (optional)
     * @return array ['success' => bool, 'message' => string]
     */
    public function grantPermission($staffId, $permissionName, $grantedBy, $reason = null)
    {
        try {
            // Validate permission exists
            $query = "SELECT permission_id FROM permission_definitions WHERE permission_name = :permission_name";
            $stmt = $this->db->prepare($query);
            $stmt->execute([':permission_name' => $permissionName]);

            if (!$stmt->fetch()) {
                return ['success' => false, 'message' => 'Permission does not exist'];
            }

            // Insert or update permission
            $query = "INSERT INTO staff_permissions (staff_id, permission_name, granted, granted_by, granted_at)
                     VALUES (:staff_id, :permission_name, 1, :granted_by, NOW())
                     ON DUPLICATE KEY UPDATE granted = 1, updated_at = NOW()";

            $stmt = $this->db->prepare($query);
            $result = $stmt->execute([
                ':staff_id' => $staffId,
                ':permission_name' => $permissionName,
                ':granted_by' => $grantedBy
            ]);

            if ($result) {
                // Log action
                $this->logPermissionAction(
                    $staffId,
                    $permissionName,
                    'GRANTED',
                    $grantedBy,
                    $reason
                );

                return ['success' => true, 'message' => 'Permission granted successfully'];
            }

            return ['success' => false, 'message' => 'Failed to grant permission'];

        } catch (Exception $e) {
            error_log("Grant permission error: " . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Revoke permission from staff user
     * 
     * @param int $staffId Staff user ID
     * @param string $permissionName Permission to revoke
     * @param int $revokedBy Admin ID who revoked
     * @param string $reason Reason for revoke (optional)
     * @return array ['success' => bool, 'message' => string]
     */
    public function revokePermission($staffId, $permissionName, $revokedBy, $reason = null)
    {
        try {
            // Update permission to revoked
            $query = "UPDATE staff_permissions 
                     SET granted = 0, updated_at = NOW() 
                     WHERE staff_id = :staff_id AND permission_name = :permission_name";

            $stmt = $this->db->prepare($query);
            $result = $stmt->execute([
                ':staff_id' => $staffId,
                ':permission_name' => $permissionName
            ]);

            if ($result) {
                // Log action
                $this->logPermissionAction(
                    $staffId,
                    $permissionName,
                    'REVOKED',
                    $revokedBy,
                    $reason
                );

                return ['success' => true, 'message' => 'Permission revoked successfully'];
            }

            return ['success' => false, 'message' => 'Failed to revoke permission'];

        } catch (Exception $e) {
            error_log("Revoke permission error: " . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Get all permissions for a staff user
     * 
     * @param int $staffId Staff user ID
     * @return array ['granted' => [], 'revoked' => []]
     */
    public function getStaffPermissions($staffId)
    {
        try {
            $query = "SELECT permission_name, granted FROM staff_permissions 
                     WHERE staff_id = :staff_id
                     ORDER BY permission_name";

            $stmt = $this->db->prepare($query);
            $stmt->execute([':staff_id' => $staffId]);

            $permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $granted = [];
            $revoked = [];

            foreach ($permissions as $perm) {
                if ($perm['granted']) {
                    $granted[] = $perm['permission_name'];
                } else {
                    $revoked[] = $perm['permission_name'];
                }
            }

            return ['granted' => $granted, 'revoked' => $revoked];

        } catch (Exception $e) {
            error_log("Get staff permissions error: " . $e->getMessage());
            return ['granted' => [], 'revoked' => []];
        }
    }

    /**
     * Log permission action to audit_permissions table
     * 
     * @param int $staffId Staff ID
     * @param string $permissionName Permission name
     * @param string $action GRANTED or REVOKED
     * @param int $performedBy Admin ID
     * @param string $reason Optional reason
     * @return bool
     */
    private function logPermissionAction($staffId, $permissionName, $action, $performedBy, $reason = null)
    {
        try {
            $query = "INSERT INTO audit_permissions (staff_id, permission_name, ACTION, performed_by, reason, created_at)
                     VALUES (:staff_id, :permission_name, :action, :performed_by, :reason, NOW())";

            $stmt = $this->db->prepare($query);
            return $stmt->execute([
                ':staff_id' => $staffId,
                ':permission_name' => $permissionName,
                ':action' => $action,
                ':performed_by' => $performedBy,
                ':reason' => $reason
            ]);

        } catch (Exception $e) {
            error_log("Log permission action error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get role permissions
     * 
     * For non-staff roles (Admin, Doctor, Patient)
     * Fetch permissions from role_permissions table
     * 
     * @param int $roleId Role ID
     * @return array Array of permission names
     */
    public function getRolePermissions($roleId)
    {
        try {
            $query = "SELECT p.permission_name 
                     FROM role_permissions rp
                     JOIN permission_definitions p ON rp.permission_id = p.permission_id
                     WHERE rp.role_id = :role_id";

            $stmt = $this->db->prepare($query);
            $stmt->execute([':role_id' => $roleId]);

            $permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return array_column($permissions, 'permission_name');

        } catch (Exception $e) {
            error_log("Get role permissions error: " . $e->getMessage());
            return [];
        }
    }

}
?>