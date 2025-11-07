<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../repositories/AppointmentRepository.php';
require_once __DIR__ . '/../repositories/UserRepository.php';
require_once __DIR__ . '/../services/AppointmentService.php';

class DoctorController {
    private $appointmentRepository;
    private $userRepository;
    private $appointmentService;
    private $db;

    public function __construct() {
        // Use global $db pattern like existing code
        global $db;
        $this->db = $db;
        $this->appointmentRepository = new AppointmentRepository($this->db);
        $this->userRepository = new UserRepository($this->db);
        $this->appointmentService = new AppointmentService();
    }

    /**
     * Get doctor dashboard data with comprehensive metrics
     */
    public function getDashboardData($doctorId) {
        try {
            // Get appointment statistics
            $totalAppointments = $this->getDoctorAppointmentCount($doctorId);
            $todayAppointments = $this->getTodayAppointments($doctorId);
            $upcomingAppointments = $this->getUpcomingAppointments($doctorId);
            $completedAppointments = $this->getCompletedAppointments($doctorId);
            $pendingAppointments = $this->getPendingAppointments($doctorId);

            // Calculate revenue
            $todayRevenue = $this->calculateTodayRevenue($doctorId);
            $monthlyRevenue = $this->calculateMonthlyRevenue($doctorId);

            // Get recent patients
            $recentPatients = $this->getRecentPatients($doctorId, 5);

            return [
                'success' => true,
                'data' => [
                    'totalAppointments' => $totalAppointments,
                    'todayAppointments' => count($todayAppointments),
                    'upcomingCount' => count($upcomingAppointments),
                    'completedCount' => count($completedAppointments),
                    'pendingCount' => count($pendingAppointments),
                    'todayRevenue' => $todayRevenue,
                    'monthlyRevenue' => $monthlyRevenue,
                    'todaySchedule' => $todayAppointments,
                    'recentPatients' => $recentPatients
                ]
            ];
        } catch (Exception $e) {
            error_log("Doctor dashboard data error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to load dashboard data'];
        }
    }

    /**
     * Get doctor's appointments with filtering
     */
    public function getAppointments($doctorId, $filters = []) {
        try {
            $appointments = $this->getDoctorAppointmentsFiltered($doctorId, $filters);

            // Format appointments with patient info
            foreach ($appointments as &$appointment) {
                $patientInfo = $this->userRepository->getUserById($appointment['patient_id']);
                $appointment['patient_info'] = $patientInfo;

                // Check if appointment can be modified
                $appointment['can_modify'] = $this->canModifyAppointment($appointment);
            }

            return ['success' => true, 'data' => $appointments];
        } catch (Exception $e) {
            error_log("Get doctor appointments error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to load appointments'];
        }
    }

    /**
     * Update appointment status (confirm/complete)
     */
    public function updateAppointmentStatus($appointmentId, $doctorId, $status, $notes = null) {
        try {
            // Verify appointment belongs to doctor
            $appointment = $this->getAppointmentById($appointmentId);

            if (!$appointment || $appointment['doctor_id'] != $doctorId) {
                return ['success' => false, 'message' => 'Appointment not found or access denied'];
            }

            // Update status
            $result = $this->appointmentRepository->updateAppointmentStatus($appointmentId, $status);

            // Add notes if provided
            if ($notes && $result) {
                $this->addConsultationNotes($appointmentId, $notes);
            }

            if ($result) {
                $this->logAppointmentAction($appointmentId, 'STATUS_UPDATE', $doctorId, ['status' => $status]);
                return ['success' => true, 'message' => 'Appointment status updated successfully'];
            } else {
                return ['success' => false, 'message' => 'Failed to update appointment status'];
            }

        } catch (Exception $e) {
            error_log("Update appointment status error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update appointment status'];
        }
    }

    /**
     * Add consultation notes to appointment
     */
    public function addConsultationNotes($appointmentId, $notes) {
        try {
            $query = "UPDATE appointments SET notes = ?, updated_at = NOW() WHERE appointment_id = ?";
            $stmt = $this->db->prepare($query);
            return $stmt->execute([$notes, $appointmentId]);
        } catch (Exception $e) {
            error_log("Add consultation notes error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Create medical record for patient
     */
    public function createMedicalRecord($patientId, $doctorId, $recordData) {
    try {
        // Validate patient exists and belongs to this doctor
        $validationQuery = "SELECT a.appointment_id FROM appointments a 
                          WHERE a.patient_id = ? AND a.doctor_id = ? LIMIT 1";
        $stmt = $this->db->prepare($validationQuery);
        $stmt->execute([$patientId, $doctorId]);
        
        if (!$stmt->fetch()) {
            return ['success' => false, 'message' => 'You can only create records for your own patients'];
        }

        // Insert medical record with all required columns
        $query = "INSERT INTO medical_records 
                 (patient_id, doctor_id, title, description, record_type, created_at, updated_at) 
                 VALUES (?, ?, ?, ?, ?, NOW(), NOW())";

        $stmt = $this->db->prepare($query);
        $result = $stmt->execute([
            $patientId,
            $doctorId,
            $recordData['title'] ?? '',
            $recordData['description'] ?? '',
            $recordData['record_type'] ?? 'consultation'
        ]);

        if ($result) {
            $recordId = $this->db->lastInsertId();
            $this->logUserAction($recordId, 'MEDICAL_RECORD_CREATE', $doctorId);
            return [
                'success' => true, 
                'message' => 'Medical record created successfully', 
                'record_id' => $recordId
            ];
        } else {
            error_log("Database execute failed: " . implode(", ", $stmt->errorInfo()));
            return ['success' => false, 'message' => 'Failed to create medical record'];
        }

    } catch (PDOException $e) {
        error_log("PDO Error in createMedicalRecord: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    } catch (Exception $e) {
        error_log("Create medical record error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to create medical record: ' . $e->getMessage()];
    }
}

    /**
     * Get doctor's patients (only assigned patients)
     */
    public function getPatients($doctorId, $filters = []) {
        try {
            $query = "SELECT DISTINCT p.user_id, p.first_name, p.last_name, p.email, p.mobile_number, p.created_at,
                             up.date_of_birth, up.blood_group, up.allergies, up.profile_image,
                             COUNT(a.appointment_id) as total_appointments,
                             MAX(a.appointment_date) as last_appointment_date
                      FROM users p
                      LEFT JOIN user_profiles up ON p.user_id = up.user_id
                      JOIN appointments a ON p.user_id = a.patient_id
                      WHERE a.doctor_id = ?";

            $params = [$doctorId];

            // Apply filters
            if (!empty($filters['search'])) {
                $query .= " AND (p.first_name LIKE ? OR p.last_name LIKE ? OR p.email LIKE ?)";
                $searchTerm = "%" . $filters['search'] . "%";
                $params[] = $searchTerm;
                $params[] = $searchTerm;  
                $params[] = $searchTerm;
            }

            $query .= " GROUP BY p.user_id ORDER BY MAX(a.created_at) DESC";

            $stmt = $this->db->prepare($query);
            $stmt->execute($params);

            return ['success' => true, 'data' => $stmt->fetchAll()];

        } catch (Exception $e) {
            error_log("Get doctor patients error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to load patients'];
        }
    }

    /**
     * Get patient medical history for doctor
     */
    public function getPatientHistory($patientId, $doctorId) {
        try {
            // Verify doctor has access to this patient
            $hasAccess = $this->verifyPatientAccess($patientId, $doctorId);
            if (!$hasAccess) {
                return ['success' => false, 'message' => 'Access denied to patient records'];
            }

            // Get patient basic info
            $patientInfo = $this->userRepository->getUserById($patientId);
            $patientProfile = $this->userRepository->getUserProfile($patientId);

            // Get appointment history with this doctor
            $appointmentHistory = $this->getPatientAppointmentHistory($patientId, $doctorId);

            // Get medical records
            $medicalRecords = $this->getPatientMedicalRecords($patientId);

            return [
                'success' => true,
                'data' => [
                    'patient_info' => $patientInfo,
                    'patient_profile' => $patientProfile,
                    'appointment_history' => $appointmentHistory,
                    'medical_records' => $medicalRecords
                ]
            ];

        } catch (Exception $e) {
            error_log("Get patient history error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to load patient history'];
        }
    }

    /**
     * Update doctor profile
     */
    public function updateProfile($doctorId, $profileData) {
        try {
            // Validate input
            $validationResult = $this->validateDoctorProfileData($profileData);
            if (!$validationResult['success']) {
                return $validationResult;
            }

            // Start transaction
            $this->db->beginTransaction();

            // Update user basic info
            $userUpdateData = [
                'first_name' => $profileData['first_name'],
                'last_name' => $profileData['last_name'],
                'mobile_number' => $profileData['mobile_number']
            ];

            $userResult = $this->userRepository->updateUser($doctorId, $userUpdateData);

            // Update doctor details
            $doctorUpdateData = [
                'consultation_fee' => $profileData['consultation_fee'],
                'experience_years' => $profileData['experience_years'],
                'qualifications' => $profileData['qualifications'],
                'bio' => $profileData['bio'],
                'specialization_id' => $profileData['specialization_id']
            ];

            $doctorResult = $this->updateDoctorDetails($doctorId, $doctorUpdateData);

            if ($userResult && $doctorResult) {
                $this->db->commit();
                $this->logUserAction($doctorId, 'PROFILE_UPDATE', $doctorId);
                return ['success' => true, 'message' => 'Profile updated successfully'];
            } else {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Failed to update profile'];
            }

        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("Update doctor profile error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update profile'];
        }
    }



     /** UPDATE PATIENT PASSWORD - NEW METHOD
 * Validates current password and updates to new password
 */
public function updatePassword($userId, $currentPassword, $newPassword) {
    try {
        // Validate input
        if (empty($currentPassword) || empty($newPassword)) {
            return [
                'success' => false,
                'message' => 'Current and new passwords are required'
            ];
        }

        // Password strength validation
        if (strlen($newPassword) < 8) {
            return [
                'success' => false,
                'message' => 'Password must be at least 8 characters long'
            ];
        }

        // ✅ PDO: Use named placeholders
        $query = "SELECT password_hash FROM users WHERE user_id = :user_id";
        $stmt = $this->db->prepare($query);
        
        // ✅ PDO: Use bindParam() with PDO::PARAM_* constants
        $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();

        // ✅ PDO: Use fetch() method
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            return [
                'success' => false,
                'message' => 'User not found'
            ];
        }

        // Verify current password
        if (!password_verify($currentPassword, $user['password_hash'])) {
            $this->logUserAction($userId, 'PASSWORD_UPDATE_FAILED', $userId);
            return [
                'success' => false,
                'message' => 'Current password is incorrect'
            ];
        }

        // Hash new password
        $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);

        // ✅ PDO: Update with named placeholders
        $updateQuery = "UPDATE users SET password_hash = :password_hash, updated_at = NOW() WHERE user_id = :user_id";
        $updateStmt = $this->db->prepare($updateQuery);
        
        $updateStmt->bindParam(':password_hash', $newPasswordHash, PDO::PARAM_STR);
        $updateStmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
        
        if (!$updateStmt->execute()) {
            return [
                'success' => false,
                'message' => 'Failed to update password'
            ];
        }

        // Log successful change
        $this->logUserAction($userId, 'PASSWORD_UPDATED', $userId);

        return [
            'success' => true,
            'message' => 'Password updated successfully'
        ];

    } catch (PDOException $e) {
        error_log("PDO Error: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Database error: ' . $e->getMessage()
        ];
    } catch (Exception $e) {
        error_log("Error: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Failed to update password: ' . $e->getMessage()
        ];
    }
}


    // ===== PRIVATE HELPER METHODS =====

    private function getDoctorAppointmentCount($doctorId) {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id = ?");
        $stmt->execute([$doctorId]);
        return $stmt->fetchColumn();
    }

    private function getTodayAppointments($doctorId) {
        $stmt = $this->db->prepare("
            SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) as patient_name
            FROM appointments a 
            JOIN users u ON a.patient_id = u.user_id
            WHERE a.doctor_id = ? AND a.appointment_date = CURDATE()
            ORDER BY a.time_slot ASC
        ");
        $stmt->execute([$doctorId]);
        return $stmt->fetchAll();
    }

    private function getUpcomingAppointments($doctorId) {
        $stmt = $this->db->prepare("
            SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) as patient_name
            FROM appointments a 
            JOIN users u ON a.patient_id = u.user_id
            WHERE a.doctor_id = ? AND a.appointment_date > CURDATE() 
            AND a.status IN ('REVIEW', 'CONFIRMED')
            ORDER BY a.appointment_date ASC, a.time_slot ASC
        ");
        $stmt->execute([$doctorId]);
        return $stmt->fetchAll();
    }

    private function getCompletedAppointments($doctorId) {
        $stmt = $this->db->prepare("
            SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) as patient_name
            FROM appointments a 
            JOIN users u ON a.patient_id = u.user_id
            WHERE a.doctor_id = ? AND a.status = 'COMPLETED'
            ORDER BY a.appointment_date DESC
        ");
        $stmt->execute([$doctorId]);
        return $stmt->fetchAll();
    }

    private function getPendingAppointments($doctorId) {
        $stmt = $this->db->prepare("
            SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) as patient_name
            FROM appointments a 
            JOIN users u ON a.patient_id = u.user_id
            WHERE a.doctor_id = ? AND a.status = 'REVIEW'
            ORDER BY a.appointment_date ASC, a.time_slot ASC
        ");
        $stmt->execute([$doctorId]);
        return $stmt->fetchAll();
    }

    private function calculateTodayRevenue($doctorId) {
        $stmt = $this->db->prepare("
            SELECT COALESCE(SUM(dd.consultation_fee), 0) as revenue
            FROM appointments a 
            JOIN doctor_details dd ON a.doctor_id = dd.user_id
            WHERE a.doctor_id = ? AND a.appointment_date = CURDATE() 
            AND a.status = 'COMPLETED'
        ");
        $stmt->execute([$doctorId]);
        return $stmt->fetchColumn();
    }

    private function calculateMonthlyRevenue($doctorId) {
        $stmt = $this->db->prepare("
            SELECT COALESCE(SUM(dd.consultation_fee), 0) as revenue
            FROM appointments a 
            JOIN doctor_details dd ON a.doctor_id = dd.user_id
            WHERE a.doctor_id = ? 
            AND MONTH(a.appointment_date) = MONTH(CURDATE())
            AND YEAR(a.appointment_date) = YEAR(CURDATE())
            AND a.status = 'COMPLETED'
        ");
        $stmt->execute([$doctorId]);
        return $stmt->fetchColumn();
    }

    private function getRecentPatients($doctorId, $limit) {
        $stmt = $this->db->prepare("
            SELECT DISTINCT p.user_id, p.first_name, p.last_name, p.email, 
                   MAX(a.appointment_date) as last_visit,
                   COUNT(a.appointment_id) as total_visits
            FROM users p
            JOIN appointments a ON p.user_id = a.patient_id
            WHERE a.doctor_id = ?
            GROUP BY p.user_id
            ORDER BY MAX(a.appointment_date) DESC
            LIMIT ?
        ");
        $stmt->execute([$doctorId, $limit]);
        return $stmt->fetchAll();
    }

    private function getDoctorAppointmentsFiltered($doctorId, $filters = []) {
        $query = "
            SELECT a.*,
                   CONCAT(u.first_name, ' ', u.last_name) as patient_name,
                   u.email as patient_email,
                   u.mobile_number as patient_mobile,
                   COALESCE(p.payment_status, 'PENDING') as payment_status
            FROM appointments a 
            JOIN users u ON a.patient_id = u.user_id
            LEFT JOIN payments p ON a.appointment_id = p.appointment_id
            WHERE a.doctor_id = ?
        ";

        $params = [$doctorId];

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

        if (!empty($filters['patient_search'])) {
            $query .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
            $searchTerm = "%" . $filters['patient_search'] . "%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        $query .= " ORDER BY a.appointment_date DESC, a.time_slot DESC";

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private function getAppointmentById($appointmentId) {
        $stmt = $this->db->prepare("SELECT * FROM appointments WHERE appointment_id = ?");
        $stmt->execute([$appointmentId]);
        return $stmt->fetch();
    }

    private function canModifyAppointment($appointment) {
        // Can modify if appointment is not completed or cancelled
        return !in_array($appointment['status'], ['COMPLETED', 'CANCELLED']);
    }

    private function verifyPatientAccess($patientId, $doctorId) {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM appointments 
            WHERE patient_id = ? AND doctor_id = ?
        ");
        $stmt->execute([$patientId, $doctorId]);
        return $stmt->fetchColumn() > 0;
    }

    private function getPatientAppointmentHistory($patientId, $doctorId) {
        $stmt = $this->db->prepare("
            SELECT a.*, 
                   COALESCE(p.payment_status, 'PENDING') as payment_status
            FROM appointments a 
            LEFT JOIN payments p ON a.appointment_id = p.appointment_id
            WHERE a.patient_id = ? AND a.doctor_id = ?
            ORDER BY a.appointment_date DESC
        ");
        $stmt->execute([$patientId, $doctorId]);
        return $stmt->fetchAll();
    }

    private function getPatientMedicalRecords($patientId) {
        $stmt = $this->db->prepare("
            SELECT mr.*, CONCAT(u.first_name, ' ', u.last_name) as doctor_name
            FROM medical_records mr
            LEFT JOIN users u ON mr.doctor_id = u.user_id
            WHERE mr.patient_id = ?
            ORDER BY mr.created_at DESC
        ");
        $stmt->execute([$patientId]);
        return $stmt->fetchAll();
    }

    private function updateDoctorDetails($doctorId, $data) {
        $fields = [];
        $values = [];

        $allowedFields = ['consultation_fee', 'experience_years', 'qualifications', 'bio', 'specialization_id'];

        foreach ($data as $key => $value) {
            if (in_array($key, $allowedFields)) {
                $fields[] = "$key = ?";
                $values[] = $value;
            }
        }

        if (empty($fields)) {
            return false;
        }

        $values[] = $doctorId;
        $query = "UPDATE doctor_details SET " . implode(', ', $fields) . ", updated_at = NOW() WHERE user_id = ?";

        $stmt = $this->db->prepare($query);
        return $stmt->execute($values);
    }

    private function validateDoctorProfileData($data) {
        $errors = [];

        if (empty($data['first_name'])) $errors[] = 'First name is required';
        if (empty($data['last_name'])) $errors[] = 'Last name is required';
        if (empty($data['mobile_number'])) $errors[] = 'Mobile number is required';

        if (!empty($data['mobile_number']) && !preg_match('/^07[0-9]{8}$/', $data['mobile_number'])) {
            $errors[] = 'Invalid mobile number format';
        }

        if (!empty($data['consultation_fee']) && !is_numeric($data['consultation_fee'])) {
            $errors[] = 'Consultation fee must be numeric';
        }

        if (!empty($errors)) {
            return ['success' => false, 'message' => implode(', ', $errors)];
        }

        return ['success' => true];
    }

    private function logAppointmentAction($appointmentId, $action, $userId, $details = null) {
        try {
            $query = "INSERT INTO audit_trail (user_id, action, table_name, record_id, new_values, created_at) 
                     VALUES (?, ?, 'appointments', ?, ?, NOW())";
            $stmt = $this->db->prepare($query);
            $stmt->execute([$userId, $action, $appointmentId, json_encode($details)]);
        } catch (Exception $e) {
            error_log("Audit log error: " . $e->getMessage());
        }
    }

    private function logUserAction($recordId, $action, $userId) {
        try {
            $query = "INSERT INTO audit_trail (user_id, action, table_name, record_id, created_at) 
                     VALUES (?, ?, 'users', ?, NOW())";
            $stmt = $this->db->prepare($query);
            $stmt->execute([$userId, $action, $recordId]);
        } catch (Exception $e) {
            error_log("Audit log error: " . $e->getMessage());
        }
    }
}
?>