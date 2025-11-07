<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

class DoctorScheduleRepository {
    private $db;

    public function __construct($db = null) {
         global $db;
        $this->db = $db;
        
        if (!$this->db) {
            throw new Exception("Database connection not initialized in DoctorScheduleRepository");
        }
    }

    // ========== WEEKLY SCHEDULES ==========

    /**
     * Get doctor's regular schedule for a specific day
     */
    public function getScheduleForDay($doctorId, $dayOfWeek) {
        $query = "SELECT * FROM doctor_schedules 
                  WHERE doctor_id = ? AND day_of_week = ? 
                  LIMIT 1";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$doctorId, $dayOfWeek]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Get all regular schedules for a doctor
     */
    public function getDoctorWeeklySchedule($doctorId) {
        $query = "SELECT * FROM doctor_schedules 
                  WHERE doctor_id = ? 
                  ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday')";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$doctorId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Update or create doctor's schedule
     */
    public function updateSchedule($doctorId, $dayOfWeek, $startTime, $endTime, $lunchStart = '12:00', $lunchEnd = '13:00') {
        $existing = $this->getScheduleForDay($doctorId, $dayOfWeek);
        
        if ($existing) {
            $query = "UPDATE doctor_schedules 
                     SET start_time = ?, end_time = ?, lunch_start = ?, lunch_end = ?, updated_at = NOW()
                     WHERE doctor_id = ? AND day_of_week = ?";
            $stmt = $this->db->prepare($query);
            return $stmt->execute([$startTime, $endTime, $lunchStart, $lunchEnd, $doctorId, $dayOfWeek]);
        } else {
            $query = "INSERT INTO doctor_schedules 
                     (doctor_id, day_of_week, start_time, end_time, lunch_start, lunch_end)
                     VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $this->db->prepare($query);
            return $stmt->execute([$doctorId, $dayOfWeek, $startTime, $endTime, $lunchStart, $lunchEnd]);
        }
    }

    /**
     * Disable doctor work on a specific day
     */
    public function markDayUnavailable($doctorId, $dayOfWeek) {
        $query = "UPDATE doctor_schedules 
                 SET is_available = 0 
                 WHERE doctor_id = ? AND day_of_week = ?";
        $stmt = $this->db->prepare($query);
        return $stmt->execute([$doctorId, $dayOfWeek]);
    }


    // ========== SCHEDULE OVERRIDES ==========

    /**
     * Check if doctor has override for specific date
     */
    public function getOverrideForDate($doctorId, $date) {
        $query = "SELECT * FROM doctor_schedule_overrides 
                  WHERE doctor_id = ? AND date = ? 
                  LIMIT 1";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$doctorId, $date]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Get all active overrides for a doctor (next 30 days)
     */
    public function getActiveOverrides($doctorId, $days = 30) {
        $query = "SELECT * FROM doctor_schedule_overrides 
                  WHERE doctor_id = ? 
                  AND date >= CURDATE() 
                  AND date <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
                  ORDER BY date ASC";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$doctorId, $days]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Add special hours override (immediately active)
     */
    public function addScheduleOverride($doctorId, $date, $startTime, $endTime, $reason = null) {
        // Validation
        if (strtotime($date) < strtotime(date('Y-m-d'))) {
            return ['success' => false, 'message' => 'Cannot add override for past dates'];
        }
        
        if ($startTime >= $endTime) {
            return ['success' => false, 'message' => 'Start time must be before end time'];
        }

        try {
            $query = "INSERT INTO doctor_schedule_overrides 
                     (doctor_id, date, start_time, end_time, reason, created_by)
                     VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $this->db->prepare($query);
            $result = $stmt->execute([
                $doctorId,
                $date,
                $startTime,
                $endTime,
                $reason,
                $doctorId  // Doctor creates their own override
            ]);

            if ($result) {
                error_log("[DOCTOR SCHEDULE] Doctor $doctorId added special hours on $date from $startTime to $endTime");
                return ['success' => true, 'message' => '✅ Special hours added! Patients can now book.'];
            }
            return ['success' => false, 'message' => 'Database error'];
        } catch (Exception $e) {
            error_log("[ERROR] DoctorScheduleRepository::addScheduleOverride - " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to add special hours'];
        }
    }

    /**
     * Delete schedule override
     */
    public function deleteOverride($overrideId, $doctorId) {
        $query = "DELETE FROM doctor_schedule_overrides 
                 WHERE override_id = ? AND doctor_id = ?";
        $stmt = $this->db->prepare($query);
        return $stmt->execute([$overrideId, $doctorId]);
    }


    // ========== LEAVES ==========

    /**
     * Check if doctor is on approved leave for a specific date
     */
    public function isOnLeave($doctorId, $date) {
        $query = "SELECT COUNT(*) as count FROM doctor_leaves 
                  WHERE doctor_id = ? 
                  AND leave_status = 'APPROVED'
                  AND ? BETWEEN leave_start_date AND leave_end_date";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$doctorId, $date]);
        $result = $stmt->fetch();
        return $result['count'] > 0;
    }

    /**
     * Request leave (with 6-hour advance validation)
     */
    public function requestLeave($doctorId, $startDate, $endDate, $reason = null) {
        // Validate 6-hour advance notice (before leave start date 00:00)
        $leaveStartTime = strtotime($startDate . ' 00:00:00');
        $sixHoursBefore = $leaveStartTime - (6 * 3600);
        $now = time();

        if ($now > $sixHoursBefore) {
            $deadline = date('M j, Y H:i', $sixHoursBefore);
            return ['success' => false, 'message' => "Leave must be requested at least 6 hours in advance. Deadline: $deadline"];
        }

        // Validate dates
        if (strtotime($endDate) < strtotime($startDate)) {
            return ['success' => false, 'message' => 'End date must be after start date'];
        }

        try {
            $query = "INSERT INTO doctor_leaves 
                     (doctor_id, leave_start_date, leave_end_date, reason, requested_by)
                     VALUES (?, ?, ?, ?, ?)";
            $stmt = $this->db->prepare($query);
            $result = $stmt->execute([
                $doctorId,
                $startDate,
                $endDate,
                $reason,
                $doctorId  // Doctor requests their own leave
            ]);

            if ($result) {
                error_log("[DOCTOR LEAVE] Doctor $doctorId requested leave from $startDate to $endDate");
                return ['success' => true, 'message' => '✅ Leave request submitted for admin approval'];
            }
            return ['success' => false, 'message' => 'Database error'];
        } catch (Exception $e) {
            error_log("[ERROR] DoctorScheduleRepository::requestLeave - " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to request leave'];
        }
    }

    /**
     * Get pending leave requests for admin review
     */
    public function getPendingLeaves($doctorId = null) {
        if ($doctorId) {
            $query = "SELECT dl.*, u.first_name, u.last_name, u.email 
                     FROM doctor_leaves dl
                     JOIN users u ON dl.doctor_id = u.user_id
                     WHERE dl.doctor_id = ? AND dl.leave_status = 'PENDING'
                     ORDER BY dl.created_at DESC";
            $stmt = $this->db->prepare($query);
            $stmt->execute([$doctorId]);
        } else {
            // All pending (admin view)
            $query = "SELECT dl.*, u.first_name, u.last_name, u.email 
                     FROM doctor_leaves dl
                     JOIN users u ON dl.doctor_id = u.user_id
                     WHERE dl.leave_status = 'PENDING'
                     ORDER BY dl.created_at DESC";
            $stmt = $this->db->prepare($query);
            $stmt->execute();
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Approve leave request (triggers auto-cascade cancel)
     */
    public function approveLeave($leaveId, $approvedBy, $notes = null) {
        try {
            $leave = $this->getLeaveById($leaveId);
            if (!$leave) {
                return ['success' => false, 'message' => 'Leave request not found'];
            }

            // Update leave status
            $query = "UPDATE doctor_leaves 
                     SET leave_status = 'APPROVED', approved_by = ?, approval_notes = ?, updated_at = NOW()
                     WHERE leave_id = ?";
            $stmt = $this->db->prepare($query);
            $result = $stmt->execute([$approvedBy, $notes, $leaveId]);

            if ($result) {
                // Trigger auto-cascade cancel
                $this->autoCascadeCancel($leave['doctor_id'], $leave['leave_start_date'], $leave['leave_end_date']);
                error_log("[ADMIN ACTION] Leave $leaveId approved. Auto-cascade cancel triggered.");
                return ['success' => true, 'message' => '✅ Leave approved. Auto-cascade cancel completed.'];
            }
            return ['success' => false, 'message' => 'Database error'];
        } catch (Exception $e) {
            error_log("[ERROR] DoctorScheduleRepository::approveLeave - " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to approve leave'];
        }
    }

    /**
     * Reject leave request
     */
    public function rejectLeave($leaveId, $rejectedBy, $reason = null) {
        $query = "UPDATE doctor_leaves 
                 SET leave_status = 'REJECTED', approved_by = ?, approval_notes = ?, updated_at = NOW()
                 WHERE leave_id = ?";
        $stmt = $this->db->prepare($query);
        return $stmt->execute([$rejectedBy, $reason, $leaveId]);
    }

    /**
     * Get leave by ID
     */
    public function getLeaveById($leaveId) {
        $query = "SELECT * FROM doctor_leaves WHERE leave_id = ?";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$leaveId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Auto-cascade cancel: Cancel REVIEW apts, flag DOC-CONFIRMED
     */
    private function autoCascadeCancel($doctorId, $startDate, $endDate) {
        try {
            // Find REVIEW appointments (unconfirmed)
            $query = "SELECT * FROM appointments 
                     WHERE doctor_id = ? 
                     AND status = 'REVIEW'
                     AND appointment_date BETWEEN ? AND ?";
            $stmt = $this->db->prepare($query);
            $stmt->execute([$doctorId, $startDate, $endDate]);
            $reviewApts = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Auto-cancel REVIEW appointments
            foreach ($reviewApts as $apt) {
                $cancelQuery = "UPDATE appointments 
                               SET status = 'CANCELLED', updated_at = NOW()
                               WHERE appointment_id = ?";
                $cancelStmt = $this->db->prepare($cancelQuery);
                $cancelStmt->execute([$apt['appointment_id']]);

                // Record conflict
                $conflictQuery = "INSERT INTO appointment_conflicts 
                                 (appointment_id, doctor_id, conflict_type, conflict_reason)
                                 VALUES (?, ?, 'DOCTOR_LEAVE', 'Auto-cancelled: Doctor on approved leave')";
                $conflictStmt = $this->db->prepare($conflictQuery);
                $conflictStmt->execute([$apt['appointment_id'], $doctorId]);

                error_log("[AUTO-CANCEL] Appointment {$apt['appointment_id']} auto-cancelled");
            }

            // Flag DOC-CONFIRMED appointments
            $query = "SELECT * FROM appointments 
                     WHERE doctor_id = ? 
                     AND status = 'DOC-CONFIRMED'
                     AND appointment_date BETWEEN ? AND ?";
            $stmt = $this->db->prepare($query);
            $stmt->execute([$doctorId, $startDate, $endDate]);
            $confirmedApts = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($confirmedApts as $apt) {
                // Record as conflict for manual handling
                $conflictQuery = "INSERT INTO appointment_conflicts 
                                 (appointment_id, doctor_id, conflict_type, conflict_reason)
                                 VALUES (?, ?, 'DOCTOR_LEAVE', 'Flagged: Doctor on approved leave - needs manual handling')";
                $conflictStmt = $this->db->prepare($conflictQuery);
                $conflictStmt->execute([$apt['appointment_id'], $doctorId]);

                error_log("[FLAG-CONFLICT] Appointment {$apt['appointment_id']} flagged for manual handling");
            }

            return true;
        } catch (Exception $e) {
            error_log("[ERROR] DoctorScheduleRepository::autoCascadeCancel - " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get all flagged conflicts for staff dashboard
     */
  
        public function getFlaggedConflicts() {
    try {
        $query = "
            SELECT 
                a.appointment_id,
                a.appointment_date,
                a.time_slot,
                a.status,
                a.conflict_flagged,
                a.conflict_reason,
                u.first_name AS patient_first,
                u.last_name AS patient_last,
                u.mobile_number AS patient_phone,
                d.first_name AS doctor_first,
                d.last_name AS doctor_last,
                s.specialization_name
            FROM appointments a
            JOIN users u ON a.patient_id = u.user_id
            JOIN users d ON a.doctor_id = d.user_id
            LEFT JOIN doctor_details dd ON d.user_id = dd.user_id
            LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
            WHERE a.conflict_flagged = 1
            ORDER BY a.appointment_date ASC
        ";
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

    /**
     * Mark conflict as resolved
     */
    public function resolveConflict($conflictId, $action, $resolvedBy) {
        $query = "UPDATE appointment_conflicts 
                 SET resolved_at = NOW(), resolution_action = ?, resolved_by = ?
                 WHERE conflict_id = ?";
        $stmt = $this->db->prepare($query);
        return $stmt->execute([$action, $resolvedBy, $conflictId]);
    }

public function flagConflict($appointmentId, $reason = 'Doctor Leave Conflict') {
    try {
        $stmt = $this->db->prepare("
            UPDATE appointments 
            SET conflict_flagged = 1, conflict_reason = :reason
            WHERE appointment_id = :appt_id
        ");
        return $stmt->execute([':appt_id' => $appointmentId, ':reason' => $reason]);
    } catch (Exception $e) {
        return false;
    }
}

public function clearConflictFlag($appointmentId) {
    try {
        $stmt = $this->db->prepare("
            UPDATE appointments 
            SET conflict_flagged = 0, conflict_reason = NULL
            WHERE appointment_id = :appt_id
        ");
        return $stmt->execute([':appt_id' => $appointmentId]);
    } catch (Exception $e) {
        return false;
    }
}

}
