<?php
/**
 * FIXED PatientController.php
 * Complete Patient Module Controller with all fixes
 * 
 * File: C:\xampp\htdocs\asaa_healthcare\controllers\PatientController.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/EmailService.php';
require_once __DIR__ . '/../repositories/AppointmentRepository.php';
require_once __DIR__ . '/../repositories/UserRepository.php';
require_once __DIR__ . '/../services/AppointmentService.php';

class PatientController {
    private $appointmentRepository;
    private $userRepository;
    private $appointmentService;
    private $db;

    public function __construct() {
        // FIXED: Use global $db instead of creating new instance
        global $db;
        $this->db = $db;
        
        // Initialize repositories with the global db
        $this->appointmentRepository = new AppointmentRepository($this->db);
        $this->userRepository = new UserRepository($this->db);
        $this->appointmentService = new AppointmentService();
    }

    /**
     * GET DASHBOARD DATA FOR PATIENT
     */
    public function getDashboardData($patientId) {
        try {
            // Get appointment statistics
            $stats = $this->appointmentRepository->getPatientStats($patientId);

            // Get next appointment
            $nextAppointment = $this->appointmentRepository->getNextAppointment($patientId);

            // Get recent appointments (last 5)
            $recentAppointments = $this->appointmentRepository->getPatientAppointments($patientId, 5);

            return [
                'success' => true,
                'data' => [
                    'totalAppointments' => $stats['total_appointments'] ?? 0,
                    'pendingCount' => $stats['pending_count'] ?? 0,
                    'confirmedCount' => $stats['confirmed_count'] ?? 0,
                    'completedCount' => $stats['completed_count'] ?? 0,
                    'nextAppointment' => $nextAppointment,
                    'recentAppointments' => $recentAppointments ?? []
                ]
            ];
        } catch (Exception $e) {
            error_log("Get dashboard data error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to load dashboard data'
            ];
        }
    }

    /**
     * GET APPOINTMENTS WITH FILTERING
     */
    public function getAppointments($patientId, $filters = []) {
        try {
            $appointments = $this->appointmentRepository->getPatientAppointmentsFiltered($patientId, $filters);
            
            if (!$appointments) {
                return [
                    'success' => true,
                    'data' => [],
                    'message' => 'No appointments found'
                ];
            }

            // Format appointment data
            $formattedAppointments = [];
            foreach ($appointments as $apt) {
                $formattedAppointments[] = [
                    'appointment_id' => $apt['appointment_id'],
                    'doctor_id' => $apt['doctor_id'],
                    'doctor_name' => $apt['doctor_name'],
                    'doctor_info' => [
                        'name' => $apt['doctor_name'],
                        'email' => $apt['doctor_email'] ?? '',
                        'specialization' => $apt['specialization_name'] ?? 'General'
                    ],
                    'appointment_date' => $apt['appointment_date'],
                    'time_slot' => $apt['time_slot'],
                    'status' => $apt['status'],
                    'consultation_fee' => $apt['consultation_fee'] ?? 0,
                    'payment_status' => $apt['payment_status'] ?? 'PENDING',
                    'payment_method' => $apt['payment_method'] ?? 'N/A',
                    'notes' => $apt['notes'] ?? ''
                ];
            }

            return [
                'success' => true,
                'data' => $formattedAppointments
            ];
        } catch (Exception $e) {
            error_log("Get appointments error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to fetch appointments'
            ];
        }
    }

    /**
     * GET APPOINTMENT BY STATUS
     */
    public function getAppointmentsByStatus($patientId, $status) {
        try {
            $filters = ['status' => $status];
            return $this->getAppointments($patientId, $filters);
        } catch (Exception $e) {
            error_log("Get appointments by status error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to fetch appointments'
            ];
        }
    }

    /**
     * CANCEL APPOINTMENT - FIXED
     * Now sends email notification to doctor
     */
    public function cancelAppointment($appointmentId, $patientId) {
        try {
            // Check if can cancel (6-hour rule)
            if (!$this->appointmentRepository->canCancelAppointment($appointmentId)) {
                return [
                    'success' => false,
                    'message' => 'Appointment cannot be cancelled. Must cancel at least 6 hours before appointment.'
                ];
            }

            // Get appointment details BEFORE cancelling
            $appointment = $this->appointmentRepository->getAppointmentById($appointmentId);
            
            if (!$appointment || $appointment['patient_id'] != $patientId) {
                return [
                    'success' => false,
                    'message' => 'Appointment not found'
                ];
            }

            // Cancel appointment
            $result = $this->appointmentRepository->cancelAppointment($appointmentId, $patientId);
            
            if (!$result) {
                return [
                    'success' => false,
                    'message' => 'Failed to cancel appointment'
                ];
            }

            // SEND EMAIL NOTIFICATION TO DOCTOR (NEW)
            try {
                $emailService = new EmailService();
                $emailService->sendAppointmentCancellation(
                    $appointmentId,
                    $appointment['doctor_id'],
                    $patientId,
                    'Cancelled by patient'
                );
            } catch (Exception $emailError) {
                error_log("Email sending error (non-fatal): " . $emailError->getMessage());
                // Don't fail the cancellation if email fails
            }

            // Log action
            $this->logUserAction($patientId, 'APPOINTMENT_CANCELLED', $appointmentId);

            return [
                'success' => true,
                'message' => 'Appointment cancelled successfully. Doctor has been notified.'
            ];
        } catch (Exception $e) {
            error_log("Cancel appointment error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to cancel appointment: ' . $e->getMessage()
            ];
        }
    }

    /**
     * UPDATE PATIENT PROFILE
     */
    public function updateProfile($patientId, $profileData) {
        try {
            // INPUT VALIDATION
            $errors = $this->validateProfileData($profileData);
            if (!empty($errors)) {
                return [
                    'success' => false,
                    'message' => implode(', ', $errors)
                ];
            }

            // Update user data
            $userUpdateData = [
                'first_name' => trim($profileData['first_name']),
                'last_name' => trim($profileData['last_name']),
                'mobile_number' => trim($profileData['mobile_number'] ?? ''),
                'gender' => $profileData['gender'] ?? ''
            ];

            // Update profile data
            $profileUpdateData = [
                'date_of_birth' => $profileData['date_of_birth'] ?? null,
                'blood_group' => $profileData['blood_group'] ?? null,
                'allergies' => trim($profileData['allergies'] ?? ''),
                'medical_notes' => trim($profileData['medical_notes'] ?? ''),
                'emergency_contact_name' => trim($profileData['emergency_contact_name'] ?? ''),
                'emergency_contact_phone' => trim($profileData['emergency_contact_phone'] ?? '')
            ];

            $userResult = $this->userRepository->updateUser($patientId, $userUpdateData);
            $profileResult = $this->userRepository->updateUserProfile($patientId, $profileUpdateData);

            if ($userResult && $profileResult) {
                $this->logUserAction($patientId, 'PROFILE_UPDATE', $patientId);
                return ['success' => true, 'message' => 'Profile updated successfully'];
            } else {
                return ['success' => false, 'message' => 'Failed to update profile'];
            }
        } catch (Exception $e) {
            error_log("Update profile error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update profile: ' . $e->getMessage()];
        }
    }


    /**
 * UPDATE PATIENT PASSWORD - NEW METHOD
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



    /**
     * GET PATIENT PROFILE DATA
     */
    public function getProfile($patientId) {
        try {
            $userData = $this->userRepository->getUserById($patientId);
            $profileData = $this->userRepository->getUserProfile($patientId);

            if (!$userData) {
                return ['success' => false, 'message' => 'User not found'];
            }

            return [
                'success' => true,
                'data' => [
                    'user' => $userData,
                    'profile' => $profileData ?: []
                ]
            ];
        } catch (Exception $e) {
            error_log("Get profile error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to load profile'];
        }
    }

    /**
     * GET PATIENT MEDICAL RECORDS - FIXED
     * SECURITY FIX: Now uses local $db instead of global $database
     * Only gets records for COMPLETED appointments
     */
    public function getMedicalRecords($patientId) {
        try {
            // Get completed appointments
            $completedAppointments = $this->appointmentRepository->getCompletedAppointments($patientId);

            if (!$completedAppointments) {
                return [
                    'success' => true,
                    'data' => [
                        'medical_records' => [],
                        'completed_appointments' => []
                    ]
                ];
            }

            // Get medical records (secured to completed appointments only)
            $medicalRecords = [];
            $appointmentIds = array_column($completedAppointments, 'appointment_id');

            if (!empty($appointmentIds)) {
                $placeholders = implode(',', array_fill(0, count($appointmentIds), '?'));
                $query = "
                    SELECT mr.*, a.appointment_date, 
                           CONCAT(d.first_name, ' ', d.last_name) as doctor_name
                    FROM medical_records mr
                    JOIN appointments a ON mr.appointment_id = a.appointment_id
                    JOIN users d ON a.doctor_id = d.user_id
                    WHERE a.appointment_id IN ($placeholders)
                    ORDER BY a.appointment_date DESC
                ";
                
                // FIXED: Use $this->db instead of global $database
                $stmt = $this->db->prepare($query);
                $stmt->execute($appointmentIds);
                $medicalRecords = $stmt->fetchAll();
            }

            return [
                'success' => true,
                'data' => [
                    'medical_records' => $medicalRecords,
                    'completed_appointments' => $completedAppointments
                ]
            ];
        } catch (Exception $e) {
            error_log("Get medical records error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to fetch medical records: ' . $e->getMessage()
            ];
        }
    }

    /**
     * VALIDATE PROFILE DATA
     */
    private function validateProfileData($data) {
        $errors = [];

        // Name validation
        if (empty($data['first_name'])) {
            $errors[] = 'First name is required';
        } elseif (strlen($data['first_name']) < 2) {
            $errors[] = 'First name must be at least 2 characters';
        }

        if (empty($data['last_name'])) {
            $errors[] = 'Last name is required';
        } elseif (strlen($data['last_name']) < 2) {
            $errors[] = 'Last name must be at least 2 characters';
        }

        // Phone validation (Sri Lankan format: 07 or 011)
        if (!empty($data['mobile_number'])) {
            if (!preg_match('/^0[0-9]{9}$/', $data['mobile_number'])) {
                $errors[] = 'Phone number must be 10 digits starting with 0';
            }
        }

        // Emergency contact validation
        if (!empty($data['emergency_contact_phone'])) {
            if (!preg_match('/^0[0-9]{9}$/', $data['emergency_contact_phone'])) {
                $errors[] = 'Emergency contact phone must be 10 digits starting with 0';
            }
        }

        // Date of birth validation
        if (!empty($data['date_of_birth'])) {
            if (!strtotime($data['date_of_birth'])) {
                $errors[] = 'Invalid date of birth';
            } else {
                $dob = strtotime($data['date_of_birth']);
                $currentDate = strtotime(date('Y-m-d'));
                $age = floor(($currentDate - $dob) / (365.25 * 24 * 3600));
                
                if ($age < 18) {
                    $errors[] = 'Must be at least 18 years old';
                }
            }
        }

        return $errors;
    }

    /**
     * LOG USER ACTION
     */
    private function logUserAction($userId, $action, $targetId) {
        try {
            $query = "
                INSERT INTO audit_logs (user_id, action, target_id, created_at) 
                VALUES (?, ?, ?, NOW())
            ";
            $stmt = $this->db->prepare($query);
            $stmt->execute([$userId, $action, $targetId]);
        } catch (Exception $e) {
            error_log("Audit log error: " . $e->getMessage());
            // Don't throw, just log
        }
    }
}
?>