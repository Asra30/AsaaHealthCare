<?php
require_once __DIR__ . '/../repositories/AppointmentRepository.php';
require_once __DIR__ . '/../repositories/DoctorScheduleRepository.php';
require_once __DIR__ . '/../classes/SettingsManager.php';
require_once __DIR__ . '/EmailService.php';

class AppointmentService
{
    private $appointmentRepo;
    private $doctorScheduleRepo;
    
    public function __construct()
    {
        $this->appointmentRepo = new AppointmentRepository();
        $this->doctorScheduleRepo = new DoctorScheduleRepository();
        date_default_timezone_set('Asia/Colombo');
    }

      public function getAvailableSlots($doctorId, $date) {
        date_default_timezone_set('Asia/Colombo');

        // Step 1: Determine working hours for this date
        $workingHours = $this->getWorkingHours($doctorId, $date);
        
        if (!$workingHours['available']) {
            return ['slots' => [], 'reason' => $workingHours['reason']];
        }

        // Step 2: Check if doctor is on approved leave
        if ($this->doctorScheduleRepo->isOnLeave($doctorId, $date)) {
            return ['slots' => [], 'reason' => 'Doctor is on approved leave this date'];
        }

        // Step 3: Generate time slots
        $slots = [];
        $startTime = new DateTime($workingHours['start_time'], new DateTimeZone('Asia/Colombo'));
        $endTime = new DateTime($workingHours['end_time'], new DateTimeZone('Asia/Colombo'));
        $lunchStart = new DateTime($workingHours['lunch_start'], new DateTimeZone('Asia/Colombo'));
        $lunchEnd = new DateTime($workingHours['lunch_end'], new DateTimeZone('Asia/Colombo'));

        $current = clone $startTime;
        $now = new DateTime('now', new DateTimeZone('Asia/Colombo'));

        while ($current <= $endTime) {
            $timeStr = $current->format('H:i:s');

            // Skip lunch time
            if ($current >= $lunchStart && $current < $lunchEnd) {
                $current->add(new DateInterval('PT1H'));
                continue;
            }

            $isBooked = $this->appointmentRepo->isSlotBooked($doctorId, $date, $timeStr);
            $isPast = false;
            $isTooSoon = false;

            // Check 3-hour advance booking rule
            if ($date === $now->format('Y-m-d')) {
                $slotDateTime = new DateTime($date . ' ' . $timeStr, new DateTimeZone('Asia/Colombo'));
                $isPast = $slotDateTime <= $now;
                if (!$isPast) {
                    $hourDiff = ($slotDateTime->getTimestamp() - $now->getTimestamp()) / 3600;
                    $isTooSoon = $hourDiff < 3;
                }
            }

            $slots[] = [
                'time' => $timeStr,
                'display' => $current->format('g:i A'),
                'available' => !$isBooked && !$isPast && !$isTooSoon,
                'booked' => $isBooked,
                'past' => $isPast,
                'too_soon' => $isTooSoon
            ];

            $current->add(new DateInterval('PT1H'));
        }

        return ['slots' => $slots, 'reason' => 'Success'];
    }

    /**
     * Helper: Determine working hours for a date
     * Checks: Schedule overrides first, then weekly schedule
     */
    private function getWorkingHours($doctorId, $date) {
        // Check for schedule override first
        $override = $this->doctorScheduleRepo->getOverrideForDate($doctorId, $date);
        if ($override) {
            return [
                'available' => true,
                'start_time' => $override['start_time'],
                'end_time' => $override['end_time'],
                'lunch_start' => '12:00:00',
                'lunch_end' => '13:00:00',
                'reason' => 'Override'
            ];
        }

        // Check regular schedule
        $dayOfWeek = date('l', strtotime($date)); // Monday, Tuesday, etc
        $schedule = $this->doctorScheduleRepo->getScheduleForDay($doctorId, $dayOfWeek);

        if (!$schedule || !$schedule['is_available']) {
            return [
                'available' => false,
                'reason' => "Doctor doesn't work on $dayOfWeek"
            ];
        }

        return [
            'available' => true,
            'start_time' => $schedule['start_time'],
            'end_time' => $schedule['end_time'],
            'lunch_start' => $schedule['lunch_start'],
            'lunch_end' => $schedule['lunch_end'],
            'reason' => 'Regular schedule'
        ];
    }


    /**
     * Generate rebook link for canceled appointments
     * ✅ FIXED: Changed from getById() to findById()
     */
    public function generateRebookLink($appointmentId, $baseUrl) {
        try {
            // ✅ FIXED: Using findById() instead of getById()
            $apt = $this->appointmentRepo->findById($appointmentId);
            if (!$apt) {
                return null;
            }

            $params = [
                'doctor_id' => $apt['doctor_id'],
                'reason' => urlencode($apt['reason'] ?? ''),
                'cancel_ref' => $appointmentId,
                'utm_source' => 'cancel_email'
            ];

            return $baseUrl . '/views/appointments/book.php?' . http_build_query($params);
        } catch (Exception $e) {
            error_log("[ERROR] Failed to generate rebook link: " . $e->getMessage());
            return null;
        }
    }


    public function createBookingSession($patientId, $doctorId, $date, $timeSlot, $notes = '')
    {
        try {
            if (empty($patientId) || empty($doctorId) || empty($date) || empty($timeSlot)) {
                return ['success' => false, 'message' => 'All fields are required.'];
            }

            global $db;
            $stmt = $db->prepare("
                SELECT u.first_name, u.last_name, dd.consultation_fee, s.specialization_name
                FROM users u 
                JOIN doctor_details dd ON u.user_id = dd.user_id
                JOIN specializations s ON dd.specialization_id = s.specialization_id
                WHERE u.user_id = ? AND u.role_id = (SELECT role_id FROM roles WHERE role_name = 'doctor')
            ");
            $stmt->execute([$doctorId]);
            $doctor = $stmt->fetch();

            if (!$doctor) {
                return ['success' => false, 'message' => 'Doctor not found.'];
            }

            $clinicFee = SettingsManager::getClinicFee();
            $totalAmount = $doctor['consultation_fee'] + $clinicFee;

            $_SESSION['booking_data'] = [
                'patient_id' => $patientId,
                'doctor_id' => $doctorId,
                'doctor_name' => $doctor['first_name'] . ' ' . $doctor['last_name'],
                'specialization' => $doctor['specialization_name'],
                'appointment_date' => $date,
                'time_slot' => $timeSlot,
                'notes' => $notes,
                'doctor_fee' => $doctor['consultation_fee'],
                'clinic_fee' => $clinicFee,
                'total_amount' => $totalAmount,
                'created_at' => date('Y-m-d H:i:s')
            ];

            return [
                'success' => true,
                'message' => 'Booking session created successfully',
                'booking_data' => $_SESSION['booking_data']
            ];
        } catch (Exception $e) {
            error_log("AppointmentService::createBookingSession error: " . $e->getMessage());
            return ['success' => false, 'message' => 'System error occurred.'];
        }
    }

    /**
     * Complete appointment booking after payment selection
     * $paymentMethod: 'CARD' or 'CASH'
     */
public function completeBooking($paymentMethod, $paymentReference = null)
{
    try {
        if (!isset($_SESSION['booking_data'])) {
            return ['success' => false, 'message' => 'No booking session found.'];
        }

        $bookingData = $_SESSION['booking_data'];

        if (!in_array($paymentMethod, ['CARD', 'CASH'])) {
            unset($_SESSION['booking_data']);
            return ['success' => false, 'message' => 'Invalid payment method.'];
        }

        global $db;

        try {
            // Transaction already started in calling function
            $appointmentData = [
                'patient_id' => $bookingData['patient_id'],
                'doctor_id' => $bookingData['doctor_id'],
                'appointment_date' => $bookingData['appointment_date'],
                'time_slot' => $bookingData['time_slot'],
                'status' => 'REVIEW',
                'clinic_fee' => $bookingData['clinic_fee'],
                'notes' => $bookingData['notes'],
                'created_by' => $bookingData['patient_id']
            ];

            $appointmentId = $this->appointmentRepo->create($appointmentData);

            if (!$appointmentId) {
                throw new Exception('Failed to create appointment record');
            }

            // Calculate payment deadline based on payment method
            $paymentDeadline = $this->getPaymentDeadline($bookingData, $paymentMethod);

            $stmt = $db->prepare("
                INSERT INTO payments (appointment_id, patient_id, doctor_id, amount, payment_method, payment_status, transaction_reference, payment_deadline, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $paymentStatus = 'PENDING';
            $stmt->execute([
                $appointmentId,
                $bookingData['patient_id'],
                $bookingData['doctor_id'],
                $bookingData['total_amount'],
                $paymentMethod,
                $paymentStatus,
                $paymentReference,
                $paymentDeadline
            ]);

            $paymentId = $db->lastInsertId();

            // Log payment creation in audit
            $stmt = $db->prepare("
                INSERT INTO payment_audit_log (payment_id, action, performed_by, reason, new_status, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $paymentId,
                'PAYMENT_CREATED',
                $bookingData['patient_id'],
                'Appointment booking - ' . $paymentMethod . ' payment',
                $paymentStatus
            ]);

            $db->commit();

           EmailService::sendBookingConfirmationEmail($appointmentId, $paymentMethod);
            unset($_SESSION['booking_data']);

            return [
                'success' => true,
                'message' => 'Appointment booked successfully',
                'appointment_id' => $appointmentId,
                'payment_id' => $paymentId,
                'payment_method' => $paymentMethod,
                'total_amount' => $bookingData['total_amount']
            ];
        } catch (PDOException $e) {
            $db->rollBack();
            unset($_SESSION['booking_data']);
            
            // CATCH DUPLICATE SLOT ERROR
            if ($e->getCode() === '23000' && strpos($e->getMessage(), 'unique_appointment') !== false) {
                return ['success' => false, 'message' => 'The selected time slot is no longer available. Please select a different time.'];
            }
            
            throw $e;
        }
    } catch (Exception $e) {
        error_log("AppointmentService::completeBooking error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to complete booking: ' . $e->getMessage()];
    }
}


    private function getPaymentDeadline($bookingData, $paymentMethod)
    {
        if ($paymentMethod === 'CARD') {
            return date('Y-m-d H:i:s', strtotime('+15 minutes'));
        } else { // 'CASH'
            $dateTimeStr = $bookingData['appointment_date'] . ' ' . $bookingData['time_slot'];
            return date('Y-m-d H:i:s', strtotime($dateTimeStr));
        }
    }

    public function getAppointmentWithPayment($appointmentId)
    {
        try {
            global $db;
            $stmt = $db->prepare("
                SELECT a.*, 
                       CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                       p.email as patient_email,
                       CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
                       d.email as doctor_email,
                       s.specialization_name,
                       dd.consultation_fee,
                       pay.amount,
                       pay.payment_method,
                       pay.payment_status,
                       pay.transaction_reference
                FROM appointments a
                JOIN users p ON a.patient_id = p.user_id
                JOIN users d ON a.doctor_id = d.user_id
                JOIN doctor_details dd ON d.user_id = dd.user_id
                JOIN specializations s ON dd.specialization_id = s.specialization_id
                LEFT JOIN payments pay ON a.appointment_id = pay.appointment_id
                WHERE a.appointment_id = ?
            ");
            $stmt->execute([$appointmentId]);
            return $stmt->fetch();
        } catch (Exception $e) {
            error_log("AppointmentService::getAppointmentWithPayment error: " . $e->getMessage());
            return false;
        }
    }

    public function updateStatus($appointmentId, $newStatus, $updatedBy)
    {
        try {
            $validStatuses = ['REVIEW', 'ACCEPTED', 'CONSULTING', 'COMPLETED', 'CANCELLED'];
            if (!in_array($newStatus, $validStatuses)) {
                return ['success' => false, 'message' => 'Invalid status.'];
            }

            global $db;
            $stmt = $db->prepare("UPDATE appointments SET status = ?, updated_at = NOW() WHERE appointment_id = ?");
            $result = $stmt->execute([$newStatus, $appointmentId]);

            if ($result) {
                $stmt = $db->prepare("
                    INSERT INTO audit_trail (user_id, action, table_name, record_id, new_values, created_at)
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    $updatedBy,
                    'STATUS_UPDATE',
                    'appointments',
                    $appointmentId,
                    json_encode(['status' => $newStatus])
                ]);

                $appointmentDetails = $this->getAppointmentWithPayment($appointmentId);
                $emailService = new EmailService();

                switch ($newStatus) {
                    case 'ACCEPTED':
                        $emailService->sendAppointmentConfirmation(
                            $appointmentDetails,
                            ['email' => $appointmentDetails['patient_email']],
                            ['email' => $appointmentDetails['doctor_email']]
                        );
                        break;
                    case 'CONSULTING':
                        $emailService->sendAppointmentConsultingNotification(
                            $appointmentDetails,
                            ['email' => $appointmentDetails['patient_email']],
                            ['email' => $appointmentDetails['doctor_email']]
                        );
                        break;
                    case 'COMPLETED':
                        $emailService->sendAppointmentCompletedNotification(
                            $appointmentDetails,
                            ['email' => $appointmentDetails['patient_email']],
                            ['email' => $appointmentDetails['doctor_email']]
                        );
                        break;
                    case 'CANCELLED':
                        $emailService->sendAppointmentCancellation(
                            $appointmentDetails,
                            ['email' => $appointmentDetails['patient_email']],
                            ['email' => $appointmentDetails['doctor_email']],
                            "Appointment cancelled by staff/admin."
                        );
                        break;
                }

                return ['success' => true, 'message' => 'Status updated & notification sent.'];
            }
            return ['success' => false, 'message' => 'Failed to update status.'];
        } catch (Exception $e) {
            error_log("AppointmentService::updateStatus error: " . $e->getMessage());
            return ['success' => false, 'message' => 'System error occurred.'];
        }
    }
}
?>
