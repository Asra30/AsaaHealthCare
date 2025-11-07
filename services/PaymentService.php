<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../repositories/PaymentRepository.php';
require_once __DIR__ . '/../repositories/AppointmentRepository.php';
require_once __DIR__ . '/./EmailService.php';

class PaymentService
{
    protected $db;
    protected $paymentRepo;
    protected $appointmentRepo;

    public function __construct()
    {
        global $db;
        $this->db = $db;
        $this->paymentRepo = new PaymentRepository();
        $this->appointmentRepo = new AppointmentRepository();
    }

    /**
     * Create appointment and payment. Returns appointment_id and payment_deadline.
     * @param $bookingData from session or POST
     * @param $paymentMethod "CARD" or "CASH"
     */
    public function createBookingAndPayment($bookingData, $paymentMethod)
    {
        try {
            // Step 1: Create Appointment
            $stmt = $this->db->prepare("
                INSERT INTO appointments (patient_id, doctor_id, appointment_date, time_slot, status, notes, clinic_fee, created_by)
                VALUES (?, ?, ?, ?, 'REVIEW', ?, ?, ?)
            ");
            $stmt->execute([
                $bookingData['patient_id'],
                $bookingData['doctor_id'],
                $bookingData['appointment_date'],
                $bookingData['time_slot'],
                $bookingData['notes'],
                $bookingData['clinic_fee'],
                $bookingData['patient_id']
            ]);
            $appointmentId = $this->db->lastInsertId();

            // Step 2: Calculate Payment Deadline
            if ($paymentMethod === 'CARD') {
                $paymentDeadline = date('Y-m-d H:i:s', strtotime('+15 minutes'));
            } else {
                $slotTimeStr = $bookingData['appointment_date'] . ' ' . $bookingData['time_slot'];
                $paymentDeadline = date('Y-m-d H:i:s', strtotime($slotTimeStr . ' +2 hours')); // <-- Customize period here!
            }

            // Step 3: Create Payment Record
            $stmt2 = $this->db->prepare("
    INSERT INTO payments (appointment_id, patient_id, doctor_id, amount, payment_method, payment_status, payment_deadline)
    VALUES (?, ?, ?, ?, ?, 'PENDING', ?)
");
            $stmt2->execute([
                $appointmentId,
                $bookingData['patient_id'],
                $bookingData['doctor_id'],
                $bookingData['total_amount'],
                $paymentMethod,          // <-- THIS FIELD must get "CASH" or "CARD" as selected!
                $paymentDeadline      
            ]);

            // Step 4: Send booking confirmation email
            EmailService::sendBookingConfirmationEmail($appointmentId, $paymentMethod);

            return [
                'success' => true,
                'appointment_id' => $appointmentId,
                'payment_deadline' => $paymentDeadline
            ];
        } catch (Exception $e) {
            error_log("PaymentService::createBookingAndPayment error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => "Booking/payment error: " . $e->getMessage()
            ];
        }
    }

    /**
     * Mark payment as completed (card or cash) and update appointment status.
     */
    public function completePayment($appointmentId, $method = 'CARD')
    {
        try {
            $this->db->beginTransaction();

            // 1. Mark payment completed
            $stmt = $this->db->prepare("
                UPDATE payments SET payment_status='COMPLETED', payment_date=NOW(), updated_at=NOW()
                WHERE appointment_id = ?
            ");
            $stmt->execute([$appointmentId]);

            // 2. Update appointment status
            $stmt2 = $this->db->prepare("
                UPDATE appointments SET status='ACCEPTED', updated_at=NOW()
                WHERE appointment_id = ?
            ");
            $stmt2->execute([$appointmentId]);

            $this->db->commit();
            return ['success' => true];
        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("PaymentService::completePayment error: " . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Patient or Staff requests cancellation/refund for an appointment (after payment).
     * Marks appointment as CANCEL_REQUESTED.
     * To be followed by manual refund approval.
     */
    public function requestCancellation($appointmentId)
    {
        try {
            $stmt = $this->db->prepare("SELECT payment_status, payment_method FROM payments WHERE appointment_id = ?");
            $stmt->execute([$appointmentId]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($payment['payment_status'] === 'COMPLETED' && $payment['payment_method'] === 'CARD') {
                $stmt2 = $this->db->prepare("UPDATE appointments SET status = 'CANCEL_REQUESTED', updated_at = NOW() WHERE appointment_id = ?");
                $stmt2->execute([$appointmentId]);
                // Notify admin for manual refund handling
                EmailService::sendCancellationRequestEmail($appointmentId);
                return ['success' => true, 'message' => 'Cancellation request sent for review/refund.'];
            }
            return ['success' => false, 'message' => 'Cannot request cancellation/refund at this stage.'];
        } catch (Exception $e) {
            error_log("PaymentService::requestCancellation error: " . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Admin/Staff approves refund for CARD payments after cancellation request.
     */
    public function approveRefund($appointmentId, $refundReference = '', $refundNotes = '')
    {
        try {
            $this->db->beginTransaction();
            // Mark payment refunded
            $stmt1 = $this->db->prepare("
                UPDATE payments SET payment_status='REFUNDED', refund_reference=?, refund_notes=?, updated_at=NOW()
                WHERE appointment_id = ?
            ");
            $stmt1->execute([$refundReference, $refundNotes, $appointmentId]);
            // Mark appointment cancelled
            $stmt2 = $this->db->prepare("
                UPDATE appointments SET status='CANCELLED', updated_at=NOW()
                WHERE appointment_id = ?
            ");
            $stmt2->execute([$appointmentId]);
            $this->db->commit();
            EmailService::sendRefundApprovedEmail($appointmentId);
            return ['success' => true, 'message' => 'Refund approved and appointment cancelled.'];
        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("PaymentService::approveRefund error: " . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Auto-cancellation (cron job) for overdue payments.
     * Run in a CLI script / cron context.
     */
    public function autoCancelOverduePayments()
    {
        $now = date('Y-m-d H:i:s');
        // CARD payments
        $stmt1 = $this->db->prepare("
            UPDATE appointments a JOIN payments p ON a.appointment_id = p.appointment_id
            SET a.status = 'CANCELLED', p.payment_status = 'FAILED'
            WHERE p.payment_method = 'CARD' AND p.payment_status = 'PENDING' AND p.payment_deadline < ?
        ");
        $stmt1->execute([$now]);
        // CASH payments
        $stmt2 = $this->db->prepare("
            UPDATE appointments a JOIN payments p ON a.appointment_id = p.appointment_id
            SET a.status = 'CANCELLED', p.payment_status = 'FAILED'
            WHERE p.payment_method = 'CASH' AND p.payment_status = 'PENDING' AND p.payment_deadline < ?
        ");
        $stmt2->execute([$now]);
    }

    // Other stats or reporting methods can be added as needed, as in the sample PaymentProcessor.

}
