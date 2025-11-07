<?php
require_once __DIR__ . '/../config/config.php';

class AppointmentRepository
{
    private $db;

    public function __construct()
    {
        global $db;
        $this->db = $db;
    }

    public function isSlotBooked($doctorId, $date, $timeSlot)
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as count 
            FROM appointments 
            WHERE doctor_id = ? AND appointment_date = ? AND time_slot = ? 
            AND status NOT IN ('CANCELLED')
        ");
        $stmt->execute([$doctorId, $date, $timeSlot]);
        $result = $stmt->fetch();
        return $result['count'] > 0;
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO appointments (patient_id, doctor_id, appointment_date, time_slot, 
                                    status, notes, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        $result = $stmt->execute([
            $data['patient_id'],
            $data['doctor_id'],
            $data['appointment_date'],
            $data['time_slot'],
            $data['status'],
            $data['notes'],
            $data['created_by'] ?? $data['patient_id']
        ]);

        return $result ? $this->db->lastInsertId() : false;
    }

    public function findById($appointmentId)
    {
        $stmt = $this->db->prepare("
            SELECT a.*, 
                   CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                   CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                   s.specialization_name,
                   dd.consultation_fee
            FROM appointments a
            JOIN users p ON a.patient_id = p.user_id
            JOIN users d ON a.doctor_id = d.user_id
            LEFT JOIN doctor_details dd ON d.user_id = dd.user_id
            LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
            WHERE a.appointment_id = ?
        ");
        $stmt->execute([$appointmentId]);
        return $stmt->fetch();
    }

    public function getDoctorFee($doctorId)
    {
        $stmt = $this->db->prepare("
            SELECT consultation_fee 
            FROM doctor_details 
            WHERE user_id = ?
        ");
        $stmt->execute([$doctorId]);
        $result = $stmt->fetch();
        return $result ? $result['consultation_fee'] : 0;
    }

    public function getByPatient($patientId)
    {
        $stmt = $this->db->prepare("
            SELECT a.*, 
                   CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                   s.specialization_name,
                   dd.consultation_fee,
                   p.payment_status
            FROM appointments a
            JOIN users d ON a.doctor_id = d.user_id
            LEFT JOIN doctor_details dd ON d.user_id = dd.user_id
            LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
            LEFT JOIN payments p ON a.appointment_id = p.appointment_id
            WHERE a.patient_id = ?
            ORDER BY a.appointment_date ASC, a.time_slot ASC
        ");
        $stmt->execute([$patientId]);
        return $stmt->fetchAll();
    }

    public function getByDoctor($doctorId)
    {
        $stmt = $this->db->prepare("
            SELECT a.*, 
                   CONCAT(pt.first_name, ' ', pt.last_name) as patient_name,
                   pt.mobile_number,
                   p.payment_status
            FROM appointments a
            JOIN users pt ON a.patient_id = pt.user_id
            LEFT JOIN payments p ON a.appointment_id = p.appointment_id
            WHERE a.doctor_id = ?
            ORDER BY a.appointment_date DESC, a.time_slot DESC
        ");
        $stmt->execute([$doctorId]);
        return $stmt->fetchAll();
    }

    public function updateStatus($appointmentId, $status, $userId)
    {
        $stmt = $this->db->prepare("
            UPDATE appointments 
            SET status = ?, updated_at = NOW()
            WHERE appointment_id = ?
        ");
        return $stmt->execute([$status, $appointmentId]);
    }

    /**
     * Get all doctors with their details
     */
    public function getAllDoctors()
    {
        $query = "SELECT u.user_id, u.first_name, u.last_name,
                         dd.consultation_fee, dd.qualifications, dd.bio,
                         s.specialization_name, s.specialization_id
                  FROM users u
                  LEFT JOIN doctor_details dd ON u.user_id = dd.user_id
                  LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
                  WHERE u.role_id = (SELECT role_id FROM roles WHERE role_slug = 'doctor')
                  AND u.status = 'ACTIVE'
                  ORDER BY u.first_name, u.last_name";

        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get all specializations
     */
    public function getAllSpecializations()
    {
        $query = "SELECT * FROM specializations ORDER BY specialization_name";
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ADD THESE METHODS TO YOUR EXISTING AppointmentRepository.php CLASS

    /**
     * Get patient appointment count
     */
    public function getPatientAppointmentCount($patientId)
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM appointments WHERE patient_id = ?");
        $stmt->execute([$patientId]);
        return $stmt->fetchColumn();
    }

     /**
     * GET APPOINTMENT STATS FOR PATIENT DASHBOARD
     */
    public function getPatientStats($patientId) {
        $stmt = $this->db->prepare("
            SELECT 
                COUNT(*) as total_appointments,
                SUM(CASE WHEN status = 'REVIEW' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status IN ('DOC-CONFIRMED', 'ACCEPTED', 'CONSULTING') THEN 1 ELSE 0 END) as confirmed_count,
                SUM(CASE WHEN status = 'COMPLETED' THEN 1 ELSE 0 END) as completed_count
            FROM appointments
            WHERE patient_id = ?
        ");
        $stmt->execute([$patientId]);
        return $stmt->fetch();
    }


    /**
     * Get patient appointments by status
     */
    public function getPatientAppointmentsByStatus($patientId, $status)
    {
        $stmt = $this->db->prepare("
        SELECT a.*, 
               CONCAT(u.first_name, ' ', u.last_name) as doctor_name,
               s.specialization_name
        FROM appointments a 
        LEFT JOIN users u ON a.doctor_id = u.user_id
        LEFT JOIN doctor_details dd ON u.user_id = dd.user_id
        LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
        WHERE a.patient_id = ? AND a.status = ?
        ORDER BY a.appointment_date DESC, a.time_slot DESC
    ");

        $stmt->execute([$patientId, $status]);
        return $stmt->fetchAll();
    }

    /**
     * Get next upcoming appointment for patient
     */
    public function getNextAppointment($patientId) {
        $stmt = $this->db->prepare("
            SELECT 
                a.*,
                CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                d.email as doctor_email,
                s.specialization_name,
                dd.consultation_fee
            FROM appointments a
            JOIN users d ON a.doctor_id = d.user_id
            LEFT JOIN doctor_details dd ON d.user_id = dd.user_id
            LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
            WHERE a.patient_id = ? 
            AND a.appointment_date >= CURDATE()
            AND a.status NOT IN ('CANCELLED', 'CANCEL_REQUESTED')
            ORDER BY a.appointment_date ASC, a.time_slot ASC
            LIMIT 1
        ");
        $stmt->execute([$patientId]);
        return $stmt->fetch();
    }


    /**
     * Get patient appointments with limit
     */
    public function getPatientAppointments($patientId, $limit = 5) {
        $stmt = $this->db->prepare("
            SELECT 
                a.*,
                CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                s.specialization_name,
                dd.consultation_fee
            FROM appointments a
            JOIN users d ON a.doctor_id = d.user_id
            LEFT JOIN doctor_details dd ON d.user_id = dd.user_id
            LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
            WHERE a.patient_id = ?
            ORDER BY a.appointment_date DESC, a.time_slot DESC
            LIMIT ?
        ");
        $stmt->bindParam(1, $patientId, PDO::PARAM_INT);
        $stmt->bindParam(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Get patient appointments with filters
     */
    public function getPatientAppointmentsFiltered($patientId, $filters = []) {
        $query = "
            SELECT 
                a.*,
                CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                d.email as doctor_email,
                s.specialization_name,
                dd.consultation_fee,
                pm.payment_status,
                pm.payment_method
            FROM appointments a
            JOIN users d ON a.doctor_id = d.user_id
            LEFT JOIN doctor_details dd ON d.user_id = dd.user_id
            LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
            LEFT JOIN payments pm ON a.appointment_id = pm.appointment_id
            WHERE a.patient_id = ?
        ";
        
        $params = [$patientId];
        
        // FILTER BY STATUS
        if (!empty($filters['status']) && $filters['status'] !== 'ALL') {
            $query .= " AND a.status = ?";
            $params[] = $filters['status'];
        }
        
        // FILTER BY DOCTOR
        if (!empty($filters['doctor_id'])) {
            $query .= " AND a.doctor_id = ?";
            $params[] = $filters['doctor_id'];
        }
        
        // FILTER BY SPECIALIZATION
        if (!empty($filters['specialization'])) {
            $query .= " AND s.specialization_id = ?";
            $params[] = $filters['specialization'];
        }
        
        // FILTER BY DATE FROM
        if (!empty($filters['date_from'])) {
            $query .= " AND DATE(a.appointment_date) >= ?";
            $params[] = $filters['date_from'];
        }
        
        // FILTER BY DATE TO
        if (!empty($filters['date_to'])) {
            $query .= " AND DATE(a.appointment_date) <= ?";
            $params[] = $filters['date_to'];
        }
        
        $query .= " ORDER BY a.appointment_date DESC, a.time_slot DESC";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Get appointment by ID with complete details
     */
   public function getAppointmentById($appointmentId) {
        $stmt = $this->db->prepare("
            SELECT 
                a.*,
                CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                p.email as patient_email,
                p.mobile_number as patient_phone,
                CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                d.email as doctor_email,
                s.specialization_name,
                dd.consultation_fee,
                pm.payment_status,
                pm.payment_method,
                pm.amount as paid_amount
            FROM appointments a
            JOIN users p ON a.patient_id = p.user_id
            JOIN users d ON a.doctor_id = d.user_id
            LEFT JOIN doctor_details dd ON d.user_id = dd.user_id
            LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
            LEFT JOIN payments pm ON a.appointment_id = pm.appointment_id
            WHERE a.appointment_id = ?
        ");
        $stmt->execute([$appointmentId]);
        return $stmt->fetch();
    }


  /**
     * CANCEL APPOINTMENT (PATIENT INITIATED)
     */
    public function cancelAppointment($appointmentId, $patientId) {
        try {
            // Verify appointment belongs to patient
            $stmt = $this->db->prepare("
                SELECT appointment_id FROM appointments 
                WHERE appointment_id = ? AND patient_id = ?
            ");
            $stmt->execute([$appointmentId, $patientId]);
            if (!$stmt->fetch()) {
                return false;
            }

            // Update status to CANCEL_REQUESTED
            $stmt = $this->db->prepare("
                UPDATE appointments
                SET status = 'CANCEL_REQUESTED', cancel_requested_at = NOW()
                WHERE appointment_id = ?
            ");
            return $stmt->execute([$appointmentId]);
        } catch (Exception $e) {
            error_log("Cancel appointment error: " . $e->getMessage());
            return false;
        }
    }


    /**
     * CHECK IF PATIENT CAN CANCEL (6-hour rule)
     */
    public function canCancelAppointment($appointmentId) {
        $stmt = $this->db->prepare("
            SELECT appointment_date, time_slot FROM appointments WHERE appointment_id = ?
        ");
        $stmt->execute([$appointmentId]);
        $result = $stmt->fetch();
        
        if (!$result) {
            return false;
        }

        $appointmentDateTime = strtotime($result['appointment_date'] . ' ' . $result['time_slot']);
        $currentTime = strtotime(date('Y-m-d H:i:s', strtotime('now')));
        $sixHoursLater = $appointmentDateTime - (6 * 3600);

        return $currentTime < $sixHoursLater;
    }


    /**
     * GET COMPLETED APPOINTMENTS FOR MEDICAL RECORDS
     * Security: Only returns COMPLETED appointments
     */
    public function getCompletedAppointments($patientId) {
        $stmt = $this->db->prepare("
            SELECT 
                a.*,
                CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                s.specialization_name,
                dd.qualifications
            FROM appointments a
            JOIN users d ON a.doctor_id = d.user_id
            LEFT JOIN doctor_details dd ON d.user_id = dd.user_id
            LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
            WHERE a.patient_id = ? AND a.status = 'COMPLETED'
            ORDER BY a.appointment_date DESC
        ");
        $stmt->execute([$patientId]);
        return $stmt->fetchAll();
    }


    /**
     * Update appointment status
     */
    public function updateAppointmentStatus($appointmentId, $status)
    {
        $stmt = $this->db->prepare("UPDATE appointments SET status = ?, updated_at = NOW() WHERE appointment_id = ?");
        return $stmt->execute([$status, $appointmentId]);
    }
}
