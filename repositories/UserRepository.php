<?php
require_once __DIR__ . '/../config/config.php';

class UserRepository {
    private $db;
    
    public function __construct() {
        global $db;
        $this->db = $db;
    }
    
    public function findByEmail($email) {
        $stmt = $this->db->prepare("
            SELECT u.*, r.role_name, r.role_slug 
            FROM users u
            JOIN roles r ON u.role_id = r.role_id
            WHERE u.email = ?
        ");
        $stmt->execute([$email]);
        return $stmt->fetch();
    }
    
    public function findById($id) {
        $stmt = $this->db->prepare("
            SELECT u.*, r.role_name, r.role_slug 
            FROM users u
            JOIN roles r ON u.role_id = r.role_id
            WHERE u.user_id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }
    
    // public function create($data) {
    //     $stmt = $this->db->prepare("
    //         INSERT INTO users (role_id, first_name, last_name, email, password_hash, 
    //                          mobile_number, nic, gender, status, created_at)
    //         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    //     ");
        
    //     $result = $stmt->execute([
    //         $data['role_id'],
    //         $data['first_name'],
    //         $data['last_name'],
    //         $data['email'],
    //         $data['password_hash'],
    //         $data['mobile_number'],
    //         $data['nic'],
    //         $data['gender'],
    //         $data['status']
    //     ]);
        
    //     return $result ? $this->db->lastInsertId() : false;
    // }

      public function createUser($userData)
    {
        try {
            // Validation
            if (empty($userData['email']) || !filter_var($userData['email'], FILTER_VALIDATE_EMAIL)) {
                return ['success' => false, 'message' => 'Invalid email format'];
            }

            if (empty($userData['first_name']) || empty($userData['last_name'])) {
                return ['success' => false, 'message' => 'First and last name required'];
            }

            if (empty($userData['password_hash'])) {
                return ['success' => false, 'message' => 'Password hash required'];
            }

            // Check email exists
            if ($this->checkEmailExists($userData['email'])) {
                return ['success' => false, 'message' => 'Email already exists'];
            }

            // Start transaction
            $this->db->beginTransaction();

            try {
                // Prepare user data
                $query = "INSERT INTO users (
                    role_id, first_name, last_name, email, password_hash, 
                    mobile_number, nic, gender, status, created_by, position_id
                ) VALUES (
                    :role_id, :first_name, :last_name, :email, :password_hash,
                    :mobile_number, :nic, :gender, :status, :created_by, :position_id
                )";

                $stmt = $this->db->prepare($query);

                $bindParams = [
                    ':role_id' => $userData['role_id'] ?? null,
                    ':first_name' => trim($userData['first_name']),
                    ':last_name' => trim($userData['last_name']),
                    ':email' => trim(strtolower($userData['email'])),
                    ':password_hash' => $userData['password_hash'],
                    ':mobile_number' => $userData['mobile_number'] ?? null,
                    ':nic' => $userData['nic'] ?? null,
                    ':gender' => $userData['gender'] ?? null,
                    ':status' => 'ACTIVE',
                    ':created_by' => $userData['created_by'] ?? null,
                    ':position_id' => $userData['position_id'] ?? null
                ];

                $stmt->execute($bindParams);
                $userId = $this->db->lastInsertId();

                // Create user profile
                $this->createUserProfile($userId);

                // Log audit trail
                $this->logAuditTrail(
                    $userData['created_by'] ?? null,
                    'USER_CREATE',
                    'users',
                    $userId,
                    ['user_created' => $userData['email']]
                );

                // Commit transaction
                $this->db->commit();

                return [
                    'success' => true,
                    'user_id' => (int)$userId,
                    'message' => 'User created successfully'
                ];

            } catch (Exception $e) {
                $this->db->rollBack();
                error_log("User creation error: " . $e->getMessage());
                throw $e;
            }

        } catch (Exception $e) {
            error_log("Create user exception: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to create user: ' . $e->getMessage()
            ];
        }
    }


    /**
     * Create user profile record
     * 
     * @param int $userId User ID
     * @return bool
     */
    public function createUserProfile($userId)
    {
        try {
            $query = "INSERT INTO user_profiles (user_id, created_at, updated_at) 
                     VALUES (:user_id, NOW(), NOW())";
            
            $stmt = $this->db->prepare($query);
            $stmt->execute([':user_id' => $userId]);
            
            return true;
        } catch (Exception $e) {
            error_log("Create profile error: " . $e->getMessage());
            return false;
        }
    }


    /**
     * Check if email already exists
     * 
     * @param string $email Email to check
     * @return bool True if exists
     */
    public function checkEmailExists($email)
    {
        try {
            $query = "SELECT COUNT(*) as count FROM users WHERE email = :email AND status != 'DELETED'";
            $stmt = $this->db->prepare($query);
            $stmt->execute([':email' => trim(strtolower($email))]);
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result['count'] > 0;
        } catch (Exception $e) {
            error_log("Check email exists error: " . $e->getMessage());
            return false;
        }
    }

    
    public function getAllUsers($role = null) {
        $sql = "
            SELECT u.*, r.role_name, r.role_slug 
            FROM users u
            JOIN roles r ON u.role_id = r.role_id
        ";
        
        if ($role) {
            $sql .= " WHERE r.role_slug = ?";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([$role]);
        } else {
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
        }
        
        return $stmt->fetchAll();
    }

 /**
     * Get user by ID with complete details
     */
    public function getUserById($userId)
    {
        try {
            $query = "SELECT 
                u.user_id, u.role_id, u.first_name, u.last_name, u.email, 
                u.mobile_number, u.nic, u.gender, u.status, u.position_id,
                u.created_at, u.updated_at,
                r.role_name, r.role_slug,
                p.position_name, up.profile_image
            FROM users u
            LEFT JOIN user_profiles up ON u.user_id = up.user_id
            LEFT JOIN roles r ON u.role_id = r.role_id
            LEFT JOIN staff_positions p ON u.position_id = p.position_id
            WHERE u.user_id = :user_id AND u.status != 'INACTIVE'";

            $stmt = $this->db->prepare($query);
            $stmt->execute([':user_id' => $userId]);
            
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Get user by ID error: " . $e->getMessage());
            return null;
        }
    }



 /**
     * Get paginated user list
     * 
     * @param int $page Current page (1-based)
     * @param int $limit Records per page
     * @param array $filters Filter criteria
     * @return array ['users' => [], 'total' => int, 'pages' => int]
     */
    public function getUserList($page = 1, $limit = 10, $filters = [])
    {
        try {
            $offset = ($page - 1) * $limit;
            
            // Base query
            $where = "WHERE u.status != 'DELETED'";
            $params = [];

            // Apply filters
            if (!empty($filters['role_id'])) {
                $where .= " AND u.role_id = :role_id";
                $params[':role_id'] = $filters['role_id'];
            }

            if (!empty($filters['status'])) {
                $where .= " AND u.status = :status";
                $params[':status'] = $filters['status'];
            }

            if (!empty($filters['search'])) {
                $where .= " AND (u.first_name LIKE :search OR u.last_name LIKE :search OR u.email LIKE :search)";
                $params[':search'] = '%' . $filters['search'] . '%';
            }

            // Count total
            $countQuery = "SELECT COUNT(*) as total FROM users u {$where}";
            $countStmt = $this->db->prepare($countQuery);
            $countStmt->execute($params);
            $countResult = $countStmt->fetch(PDO::FETCH_ASSOC);
            $total = $countResult['total'];

            // Get paginated results
            $query = "SELECT 
                u.user_id, u.first_name, u.last_name, u.email, u.mobile_number,
                u.status, u.created_at, u.position_id,
                r.role_name, p.position_name
            FROM users u
            LEFT JOIN roles r ON u.role_id = r.role_id
            LEFT JOIN staff_positions p ON u.position_id = p.position_id
            {$where}
            ORDER BY u.created_at DESC
            LIMIT :limit OFFSET :offset";

            $stmt = $this->db->prepare($query);
            $stmt->execute(array_merge($params, [
                ':limit' => $limit,
                ':offset' => $offset
            ]));

            return [
                'users' => $stmt->fetchAll(PDO::FETCH_ASSOC),
                'total' => $total,
                'pages' => ceil($total / $limit)
            ];
        } catch (Exception $e) {
            error_log("Get user list error: " . $e->getMessage());
            return ['users' => [], 'total' => 0, 'pages' => 0];
        }
    }


    /**
     * Assign permission to staff user
     * 
     * @param int $staffId Staff user ID
     * @param string $permissionName Permission to assign
     * @param int $grantedBy Admin ID who granted
     * @return bool
     */
    public function assignPermission($staffId, $permissionName, $grantedBy)
    {
        try {
            $query = "INSERT INTO staff_permissions (staff_id, permission_name, granted, granted_by, granted_at)
                     VALUES (:staff_id, :permission_name, 1, :granted_by, NOW())
                     ON DUPLICATE KEY UPDATE granted = 1, updated_at = NOW()";

            $stmt = $this->db->prepare($query);
            $result = $stmt->execute([
                ':staff_id' => $staffId,
                ':permission_name' => $permissionName,
                ':granted_by' => $grantedBy
            ]);

            // Log to audit_permissions
            if ($result) {
                $this->logAuditPermission($staffId, $permissionName, 'GRANTED', $grantedBy);
            }

            return $result;
        } catch (Exception $e) {
            error_log("Assign permission error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get staff permissions
     * 
     * @param int $staffId Staff user ID
     * @return array Array of granted permissions
     */
    public function getStaffPermissions($staffId)
    {
        try {
            $query = "SELECT permission_name FROM staff_permissions 
                     WHERE staff_id = :staff_id AND granted = 1";

            $stmt = $this->db->prepare($query);
            $stmt->execute([':staff_id' => $staffId]);
            
            $permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return array_column($permissions, 'permission_name');
        } catch (Exception $e) {
            error_log("Get staff permissions error: " . $e->getMessage());
            return [];
        }
    }


    /**
     * Get user profile information
     */
    public function getUserProfile($userId) {
        $stmt = $this->db->prepare("SELECT * FROM user_profiles WHERE user_id = ?");
        $stmt->execute([$userId]);
        return $stmt->fetch();
    }

    /**
     * Update user basic information
     */
    public function updateUser($userId, $userData) {
        $fields = [];
        $values = [];

        foreach ($userData as $key => $value) {
            if (in_array($key, ['first_name', 'last_name', 'mobile_number'])) {
                $fields[] = "$key = ?";
                $values[] = $value;
            }
        }

        if (empty($fields)) {
            return false;
        }

        $values[] = $userId;
        $query = "UPDATE users SET " . implode(', ', $fields) . ", updated_at = NOW() WHERE user_id = ?";

        $stmt = $this->db->prepare($query);
        return $stmt->execute($values);
    }

    /**
     * Update user profile information
     */
    public function updateUserProfile($userId, $profileData) {
        // Check if profile exists
        $existingProfile = $this->getUserProfile($userId);

        if ($existingProfile) {
            // Update existing profile
            $fields = [];
            $values = [];

            $allowedFields = [
                'date_of_birth', 'address_line_1', 'address_line_2', 'city', 
                'postal_code', 'emergency_contact_name', 'emergency_contact_phone',
                'blood_group', 'allergies', 'medical_notes'
            ];

            foreach ($profileData as $key => $value) {
                if (in_array($key, $allowedFields)) {
                    $fields[] = "$key = ?";
                    $values[] = $value;
                }
            }

            if (!empty($fields)) {
                $values[] = $userId;
                $query = "UPDATE user_profiles SET " . implode(', ', $fields) . ", updated_at = NOW() WHERE user_id = ?";

                $stmt = $this->db->prepare($query);
                return $stmt->execute($values);
            }
        } else {
            // Create new profile
            $fields = ['user_id'];
            $placeholders = ['?'];
            $values = [$userId];

            $allowedFields = [
                'date_of_birth', 'address_line_1', 'address_line_2', 'city', 
                'postal_code', 'emergency_contact_name', 'emergency_contact_phone',
                'blood_group', 'allergies', 'medical_notes'
            ];

            foreach ($profileData as $key => $value) {
                if (in_array($key, $allowedFields) && !empty($value)) {
                    $fields[] = $key;
                    $placeholders[] = '?';
                    $values[] = $value;
                }
            }

            $query = "INSERT INTO user_profiles (" . implode(', ', $fields) . ", created_at, updated_at) 
                     VALUES (" . implode(', ', $placeholders) . ", NOW(), NOW())";

            $stmt = $this->db->prepare($query);
            return $stmt->execute($values);
        }

        return false;
    }

    /**
     * Get doctor information by ID
     */
    public function getDoctorById($doctorId) {
        $stmt = $this->db->prepare("
            SELECT u.user_id, u.first_name, u.last_name, u.email,
                   dd.consultation_fee, dd.qualifications, dd.bio, dd.experience_years,
                   s.specialization_name, s.specialization_id
            FROM users u
            LEFT JOIN doctor_details dd ON u.user_id = dd.user_id
            LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
            WHERE u.user_id = ? 
        ");

        $stmt->execute([$doctorId]);
        return $stmt->fetch();
    }

    /**
     * Get all patients
     */
    public function getAllPatients() {
        $stmt = $this->db->prepare("
            SELECT u.user_id, u.first_name, u.last_name, u.email, u.mobile_number, 
                   u.created_at, u.status,
                   up.date_of_birth, up.city
            FROM users u
            LEFT JOIN user_profiles up ON u.user_id = up.user_id
            LEFT JOIN roles r ON u.role_id = r.role_id
            WHERE r.role_slug = 'patient'
            ORDER BY u.first_name, u.last_name
        ");

        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Search patients by name or email
     */
    public function searchPatients($searchTerm) {
        $stmt = $this->db->prepare("
            SELECT u.user_id, u.first_name, u.last_name, u.email, u.mobile_number
            FROM users u
            LEFT JOIN roles r ON u.role_id = r.role_id
            WHERE r.role_slug = 'patient'
            AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)
            ORDER BY u.first_name, u.last_name
            LIMIT 20
        ");

        $searchWildcard = "%$searchTerm%";
        $stmt->execute([$searchWildcard, $searchWildcard, $searchWildcard]);
        return $stmt->fetchAll();
    }

    /**
     * Get user statistics
     */
    public function getUserStatistics($userId) {
        $stats = [];

        // Get appointment count
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM appointments WHERE patient_id = ?");
        $stmt->execute([$userId]);
        $stats['total_appointments'] = $stmt->fetchColumn();

        // Get completed appointments
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND status = 'COMPLETED'");
        $stmt->execute([$userId]);
        $stats['completed_appointments'] = $stmt->fetchColumn();

        // Get pending payments
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM payments p 
            JOIN appointments a ON p.appointment_id = a.appointment_id 
            WHERE a.patient_id = ? AND p.payment_status = 'PENDING'
        ");
        $stmt->execute([$userId]);
        $stats['pending_payments'] = $stmt->fetchColumn();

        return $stats;
    }

    /**
     * Update user status
     */
    public function updateUserStatus($userId, $status) {
        $stmt = $this->db->prepare("UPDATE users SET status = ?, updated_at = NOW() WHERE user_id = ?");
        return $stmt->execute([$status, $userId]);
    }

    /**
     * Check if user exists by email
     */
    public function userExistsByEmail($email, $excludeUserId = null) {
        $query = "SELECT user_id FROM users WHERE email = ?";
        $params = [$email];

        if ($excludeUserId) {
            $query .= " AND user_id != ?";
            $params[] = $excludeUserId;
        }

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchColumn() ? true : false;
    }

    /**
     * Get user role permissions
     */
    public function getUserPermissions($userId) {
        $stmt = $this->db->prepare("
            SELECT p.permission_slug, p.permission_name
            FROM users u
            JOIN roles r ON u.role_id = r.role_id
            JOIN role_permissions rp ON r.role_id = rp.role_id
            JOIN permissions p ON rp.permission_id = p.permission_id
            WHERE u.user_id = ?
        ");

        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /**
     * Log user activity
     */
    public function logUserActivity($userId, $action, $details = null) {
        $stmt = $this->db->prepare("
            INSERT INTO audit_trail (user_id, action, table_name, record_id, new_values, created_at) 
            VALUES (?, ?, 'users', ?, ?, NOW())
        ");

        return $stmt->execute([$userId, $action, $userId, json_encode($details)]);
    }


      /**
     * Log to audit_trail table
     * 
     * @param int $userId User ID
     * @param string $action Action performed
     * @param string $tableName Table affected
     * @param int $recordId Record ID
     * @param array $values Data values
     * @return bool
     */
    private function logAuditTrail($userId, $action, $tableName, $recordId, $values = [])
    {
        try {
            $query = "INSERT INTO audit_trail (user_id, action, table_name, record_id, new_values, created_at)
                     VALUES (:user_id, :action, :table_name, :record_id, :new_values, NOW())";

            $stmt = $this->db->prepare($query);
            return $stmt->execute([
                ':user_id' => $userId,
                ':action' => $action,
                ':table_name' => $tableName,
                ':record_id' => $recordId,
                ':new_values' => json_encode($values)
            ]);
        } catch (Exception $e) {
            error_log("Audit trail logging error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Log permission action to audit_permissions
     * 
     * @param int $staffId Staff ID
     * @param string $permissionName Permission name
     * @param string $action GRANTED or REVOKED
     * @param int $performedBy Admin ID
     * @return bool
     */
    private function logAuditPermission($staffId, $permissionName, $action, $performedBy)
    {
        try {
            $query = "INSERT INTO audit_permissions (staff_id, permission_name, ACTION, performed_by, created_at)
                     VALUES (:staff_id, :permission_name, :action, :performed_by, NOW())";

            $stmt = $this->db->prepare($query);
            return $stmt->execute([
                ':staff_id' => $staffId,
                ':permission_name' => $permissionName,
                ':action' => $action,
                ':performed_by' => $performedBy
            ]);
        } catch (Exception $e) {
            error_log("Audit permission logging error: " . $e->getMessage());
            return false;
        }
    }

}
?>
