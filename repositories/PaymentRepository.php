<?php

require_once __DIR__ . '/../config/database.php';

class PaymentRepository
{
    protected $db;

    public function __construct()
    {
        global $db;
        $this->db = $db;
    }

    // Fetch a payment by its ID
    public function getPayment($paymentId)
    {
        $stmt = $this->db->prepare("SELECT * FROM payments WHERE payment_id = ?");
        $stmt->execute([$paymentId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Fetch a payment by appointment ID
    public function getPaymentByAppointment($appointmentId)
    {
        $stmt = $this->db->prepare("SELECT * FROM payments WHERE appointment_id = ?");
        $stmt->execute([$appointmentId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Insert new payment (for direct utility use, not via service)
    public function insertPayment($appointmentId, $patientId, $doctorId, $amount, $paymentMethod, $paymentDeadline)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO payments (appointment_id, patient_id, doctor_id, amount, payment_method, payment_status, payment_deadline)
            VALUES (?, ?, ?, ?, ?, 'PENDING', ?)"
        );
        return $stmt->execute([$appointmentId, $patientId, $doctorId, $amount, $paymentMethod, $paymentDeadline]);
    }

    // Update payment status and save refund/reference details if applicable
    public function updatePaymentStatus($paymentId, $status, $refundReference = null, $refundNotes = null)
    {
        $stmt = $this->db->prepare(
            "UPDATE payments SET payment_status = ?, refund_reference = ?, refund_notes = ?, updated_at = NOW()
            WHERE payment_id = ?"
        );
        return $stmt->execute([$status, $refundReference, $refundNotes, $paymentId]);
    }

    // List all payments for a patient (for dashboard)
    public function getPaymentsForPatient($patientId)
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM payments WHERE patient_id = ? ORDER BY payment_date DESC"
        );
        $stmt->execute([$patientId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
