<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../repositories/AppointmentRepository.php';
require_once __DIR__ . '/../classes/PermissionManager.php';

class AdminController
{
    private $db;
    private $appointmentRepository;

    public function __construct()
    {
        global $db;
        $this->db = $db;
        $this->appointmentRepository = new AppointmentRepository($this->db);
    }

    /**
     * ADMIN OVERRIDE: Get all system users with full details
     */
    public function getAllUsers($filters = [])
    {
        try {
            $query = "SELECT u.*, r.role_name,
                             up.profile_image, COUNT(CASE WHEN r.role_name = 'patient' THEN a.appointment_id END) as appointment_count,
                             MAX(CASE WHEN r.role_name = 'patient' THEN a.appointment_date END) as last_appointment
                      FROM users u
                      JOIN roles r ON u.role_id = r.role_id
                      LEFT JOIN user_profiles up ON u.user_id = up.user_id
                      LEFT JOIN appointments a ON u.user_id = a.patient_id
                      WHERE 1=1";

            $params = [];

            if (!empty($filters['role'])) {
                $query .= " AND r.role_name = ?";
                $params[] = $filters['role'];
            }

            if (!empty($filters['status'])) {
                $query .= " AND u.status = ?";
                $params[] = $filters['status'];
            }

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
            error_log("Get all users error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to load users'];
        }
    }

    /**
     * ADMIN OVERRIDE: Create any type of user (doctor, patient, staff)
     */
    public function createUser($userData)
    {
        try {
            $this->db->beginTransaction();

            // Validate role
            $validRoles = ['admin', 'staff', 'doctor', 'patient'];
            if (!in_array($userData['role'], $validRoles)) {
                return ['success' => false, 'message' => 'Invalid role specified'];
            }

            // Check if email already exists
            $stmt = $this->db->prepare("SELECT user_id FROM users WHERE email = ?");
            $stmt->execute([$userData['email']]);
            if ($stmt->fetch()) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Email already registered'];
            }

            // Get role ID
            $stmt = $this->db->prepare("SELECT role_id FROM roles WHERE role_name = ?");
            $stmt->execute([$userData['role']]);
            $roleId = $stmt->fetchColumn();

            if (!$roleId) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Invalid role'];
            }

            // Create user
            $query = "INSERT INTO users (first_name, last_name, email, mobile_number, password_hash, role_id, position, status, created_at) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'ACTIVE', NOW())";

            $stmt = $this->db->prepare($query);
            $result = $stmt->execute([
                $userData['first_name'],
                $userData['last_name'],
                $userData['email'],
                $userData['mobile_number'],
                password_hash($userData['password'], PASSWORD_DEFAULT),
                $roleId,
                $userData['position'] ?? null
            ]);

            if ($result) {
                $userId = $this->db->lastInsertId();

                // Create role-specific details
                if ($userData['role'] === 'doctor') {
                    $this->createDoctorDetails($userId, $userData);
                } elseif ($userData['role'] === 'patient') {
                    $this->createPatientProfile($userId, $userData);
                } elseif ($userData['role'] === 'staff' && !empty($userData['position'])) {
                    $this->createStaffProfile($userId, $userData);
                }

                $this->db->commit();
                $this->logAdminAction($userId, 'ADMIN_USER_CREATE', $userData);
                return ['success' => true, 'message' => ucfirst($userData['role']) . ' created successfully', 'user_id' => $userId];
            } else {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Failed to create user'];
            }
        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("Create user error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to create user: ' . $e->getMessage()];
        }
    }

    /**
     * ADMIN OVERRIDE: Update user details
     */
    public function updateUser($userId, $userData)
    {
        try {
            $this->db->beginTransaction();

            // Update basic user information
            $query = "UPDATE users SET first_name = ?, last_name = ?, email = ?, mobile_number = ?, status = ?, updated_at = NOW()";
            $params = [
                $userData['first_name'],
                $userData['last_name'],
                $userData['email'],
                $userData['mobile_number'],
                $userData['status']
            ];

            // Add password update if provided
            if (!empty($userData['new_password'])) {
                $query .= ", password_hash = ?";
                $params[] = password_hash($userData['new_password'], PASSWORD_DEFAULT);
            }

            $query .= " WHERE user_id = ?";
            $params[] = $userId;

            $stmt = $this->db->prepare($query);
            $userResult = $stmt->execute($params);

            if (!$userResult) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Failed to update user'];
            }

            // Update user profile
            $this->updateUserProfile($userId, $userData);

            // Update role-specific details
            if (isset($userData['role_name'])) {
                if ($userData['role_name'] === 'doctor') {
                    $this->updateDoctorDetails($userId, $userData);
                } elseif ($userData['role_name'] === 'patient') {
                    $this->updatePatientProfile($userId, $userData);
                } elseif ($userData['role_name'] === 'staff') {
                    $this->updateStaffProfile($userId, $userData);
                }
            }

            $this->db->commit();
            $this->logAdminAction($userId, 'ADMIN_USER_UPDATE', $userData);
            return ['success' => true, 'message' => 'User updated successfully'];
        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("Update user error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update user: ' . $e->getMessage()];
        }
    }

    /**
     * ADMIN OVERRIDE: Update user status, role, or any details
     */
    public function updateUserStatus($userId, $status)
    {
        try {
            $query = "UPDATE users SET status = ?, updated_at = NOW() WHERE user_id = ?";
            $stmt = $this->db->prepare($query);
            $result = $stmt->execute([$status, $userId]);

            if ($result) {
                $this->logAdminAction($userId, 'ADMIN_USER_STATUS_UPDATE', ['status' => $status]);
                return ['success' => true, 'message' => 'User status updated successfully'];
            } else {
                return ['success' => false, 'message' => 'Failed to update user status'];
            }
        } catch (Exception $e) {
            error_log("Update user status error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update user status'];
        }
    }

    /**
     * ADMIN OVERRIDE: Get comprehensive system analytics
     */
    public function getSystemAnalytics()
    {
        try {
            $analytics = [];

            // User statistics
            $stmt = $this->db->prepare("
                SELECT r.role_name, COUNT(*) as count, 
                       COUNT(CASE WHEN u.status = 'ACTIVE' THEN 1 END) as active_count
                FROM users u
                JOIN roles r ON u.role_id = r.role_id
                GROUP BY r.role_name
            ");
            $stmt->execute();
            $analytics['user_stats'] = $stmt->fetchAll();

            // Appointment trends (last 7 days)
            $stmt = $this->db->prepare("
                SELECT DATE(appointment_date) as date, 
                       COUNT(*) as total,
                       COUNT(CASE WHEN status = 'COMPLETED' THEN 1 END) as completed,
                       COUNT(CASE WHEN status = 'CANCELLED' THEN 1 END) as cancelled
                FROM appointments 
                WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                GROUP BY DATE(appointment_date)
                ORDER BY date ASC
            ");
            $stmt->execute();
            $analytics['appointment_trends'] = $stmt->fetchAll();

            // Revenue analytics
            $stmt = $this->db->prepare("
                SELECT DATE(p.created_at) as date,
                       COUNT(*) as transaction_count,
                       SUM(p.amount) as daily_revenue
                FROM payments p
                WHERE p.payment_status = 'PAID' 
                AND p.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                GROUP BY DATE(p.created_at)
                ORDER BY date DESC
            ");
            $stmt->execute();
            $analytics['revenue_trends'] = $stmt->fetchAll();

            // Doctor performance
            $stmt = $this->db->prepare("
                SELECT d.user_id, CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                       s.specialization_name,
                       COUNT(a.appointment_id) as total_appointments,
                       COUNT(CASE WHEN a.status = 'COMPLETED' THEN 1 END) as completed_appointments,
                       COALESCE(SUM(CASE WHEN a.status = 'COMPLETED' THEN dd.consultation_fee END), 0) as revenue
                FROM users d
                JOIN doctor_details dd ON d.user_id = dd.user_id
                JOIN specializations s ON dd.specialization_id = s.specialization_id
                LEFT JOIN appointments a ON d.user_id = a.doctor_id
                WHERE d.role_id = (SELECT role_id FROM roles WHERE role_name = 'doctor') AND d.status = 'ACTIVE'
                GROUP BY d.user_id
                ORDER BY total_appointments DESC
            ");
            $stmt->execute();
            $analytics['doctor_performance'] = $stmt->fetchAll();

            return ['success' => true, 'data' => $analytics];
        } catch (Exception $e) {
            error_log("Get system analytics error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to load analytics'];
        }
    }

    /**
     * ADMIN OVERRIDE: Delete any user (soft delete)
     */
    // public function deleteUser($userId)
    // {
    //     try {
    //         // Soft delete - set status to DELETED
    //         $query = "UPDATE users SET status = 'DELETED', updated_at = NOW() WHERE user_id = ?";
    //         $stmt = $this->db->prepare($query);
    //         $result = $stmt->execute([$userId]);

    //         if ($result) {
    //             $this->logAdminAction($userId, 'ADMIN_USER_DELETE', ['user_id' => $userId]);
    //             return ['success' => true, 'message' => 'User deleted successfully'];
    //         } else {
    //             return ['success' => false, 'message' => 'Failed to delete user'];
    //         }
    //     } catch (Exception $e) {
    //         error_log("Delete user error: " . $e->getMessage());
    //         return ['success' => false, 'message' => 'Failed to delete user'];
    //     }
    // }

    /**
     * ADMIN OVERRIDE: Get all appointments with full control
     */
    public function getAllAppointments($filters = [])
    {
        try {
            $query = "SELECT a.*, 
                             CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                             p.email as patient_email, p.mobile_number as patient_mobile,
                             CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                             s.specialization_name,
                             COALESCE(pay.payment_status, 'PENDING') as payment_status,
                             pay.amount as payment_amount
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

            if (!empty($filters['date_from'])) {
                $query .= " AND a.appointment_date >= ?";
                $params[] = $filters['date_from'];
            }

            if (!empty($filters['date_to'])) {
                $query .= " AND a.appointment_date <= ?";
                $params[] = $filters['date_to'];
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
     * ADMIN OVERRIDE: Update any appointment (complete override)
     */
    public function updateAppointmentStatus($appointmentId, $status, $notes = null, $reason = null)
    {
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
                $this->logAdminAction($appointmentId, 'ADMIN_APPOINTMENT_UPDATE', [
                    'status' => $status,
                    'notes' => $notes,
                    'reason' => $reason
                ]);
                return ['success' => true, 'message' => 'Appointment status updated successfully'];
            } else {
                return ['success' => false, 'message' => 'Failed to update appointment status'];
            }
        } catch (Exception $e) {
            error_log("Admin update appointment status error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update appointment status'];
        }
    }

    // Private helper methods
    private function createDoctorDetails($userId, $userData)
    {
        try {
            $query = "INSERT INTO doctor_details (user_id, specialization_id, consultation_fee, experience_years, qualifications, created_at) 
                     VALUES (?, ?, ?, ?, ?, NOW())";
            $stmt = $this->db->prepare($query);
            return $stmt->execute([
                $userId,
                $userData['specialization_id'] ?? 1,
                $userData['consultation_fee'] ?? 1000,
                $userData['experience_years'] ?? 0,
                $userData['qualifications'] ?? null
            ]);
        } catch (Exception $e) {
            error_log("Create doctor details error: " . $e->getMessage());
            return false;
        }
    }

    private function createPatientProfile($userId, $userData)
    {
        try {
            $query = "INSERT INTO user_profiles (user_id, date_of_birth, blood_group, allergies, 
                     gender, address_line_1, address_line_2, city, postal_code, created_at) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            $stmt = $this->db->prepare($query);
            return $stmt->execute([
                $userId,
                $userData['date_of_birth'] ?? null,
                $userData['blood_group'] ?? null,
                $userData['allergies'] ?? null,
                $userData['gender'] ?? null,
                $userData['address_line_1'] ?? null,
                $userData['address_line_2'] ?? null,
                $userData['city'] ?? null,
                $userData['postal_code'] ?? null
            ]);
        } catch (Exception $e) {
            error_log("Create patient profile error: " . $e->getMessage());
            return false;
        }
    }

    private function createStaffProfile($userId, $userData)
    {
        try {
            $query = "INSERT INTO user_profiles (user_id, position, permissions_updated_at, created_at) 
                     VALUES (?, ?, NOW(), NOW())";
            $stmt = $this->db->prepare($query);
            return $stmt->execute([
                $userId,
                $userData['position']
            ]);
        } catch (Exception $e) {
            error_log("Create staff profile error: " . $e->getMessage());
            return false;
        }
    }

    private function updateUserProfile($userId, $userData)
    {
        try {
            $query = "INSERT INTO user_profiles (user_id, position, date_of_birth, blood_group, allergies, 
                     gender, address_line_1, address_line_2, city, postal_code, updated_at) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE 
                     position = VALUES(position),
                     date_of_birth = VALUES(date_of_birth),
                     blood_group = VALUES(blood_group),
                     allergies = VALUES(allergies),
                     gender = VALUES(gender),
                     address_line_1 = VALUES(address_line_1),
                     address_line_2 = VALUES(address_line_2),
                     city = VALUES(city),
                     postal_code = VALUES(postal_code),
                     updated_at = NOW()";

            $stmt = $this->db->prepare($query);
            return $stmt->execute([
                $userId,
                $userData['position'] ?? null,
                $userData['date_of_birth'] ?? null,
                $userData['blood_group'] ?? null,
                $userData['allergies'] ?? null,
                $userData['gender'] ?? null,
                $userData['address_line_1'] ?? null,
                $userData['address_line_2'] ?? null,
                $userData['city'] ?? null,
                $userData['postal_code'] ?? null
            ]);
        } catch (Exception $e) {
            error_log("Update user profile error: " . $e->getMessage());
            return false;
        }
    }

    private function updateDoctorDetails($userId, $userData)
    {
        try {
            $query = "INSERT INTO doctor_details (user_id, specialization_id, consultation_fee, experience_years, qualifications, updated_at)
                     VALUES (?, ?, ?, ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE
                     specialization_id = VALUES(specialization_id),
                     consultation_fee = VALUES(consultation_fee),
                     experience_years = VALUES(experience_years),
                     qualifications = VALUES(qualifications),
                     updated_at = NOW()";

            $stmt = $this->db->prepare($query);
            return $stmt->execute([
                $userId,
                $userData['specialization_id'] ?? null,
                $userData['consultation_fee'] ?? null,
                $userData['experience_years'] ?? null,
                $userData['qualifications'] ?? null
            ]);
        } catch (Exception $e) {
            error_log("Update doctor details error: " . $e->getMessage());
            return false;
        }
    }

    private function updatePatientProfile($userId, $userData)
    {
        // Patient profile is handled by updateUserProfile method
        return true;
    }

    private function updateStaffProfile($userId, $userData)
    {
        // Staff profile is handled by updateUserProfile method
        return true;
    }

    private function logAdminAction($recordId, $action, $details)
    {
        try {
            // Check if audit_trail table exists, if not create it
            if (!$this->auditTableExists()) {
                $this->createAuditTable();
            }

            $stmt = $this->db->prepare("
                INSERT INTO audit_trail (user_id, action, table_name, record_id, new_values, created_at) 
                VALUES (?, ?, 'users', ?, ?, NOW())
            ");
            $stmt->execute([$_SESSION['user_id'], $action, $recordId, json_encode($details)]);
        } catch (Exception $e) {
            error_log("Admin audit log error: " . $e->getMessage());
        }
    }

    private function auditTableExists()
    {
        try {
            $stmt = $this->db->prepare("SHOW TABLES LIKE 'audit_trail'");
            $stmt->execute();
            return $stmt->rowCount() > 0;
        } catch (Exception $e) {
            return false;
        }
    }

    private function createAuditTable()
    {
        try {
            $query = "CREATE TABLE IF NOT EXISTS audit_trail (
                audit_id INT PRIMARY KEY AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                action VARCHAR(100) NOT NULL,
                table_name VARCHAR(50) NOT NULL,
                record_id INT UNSIGNED NOT NULL,
                old_values JSON,
                new_values JSON,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_user_id (user_id),
                INDEX idx_action (action),
                INDEX idx_table_record (table_name, record_id),
                FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
            )";
            $this->db->exec($query);
        } catch (Exception $e) {
            error_log("Create audit table error: " . $e->getMessage());
        }
    }
}
