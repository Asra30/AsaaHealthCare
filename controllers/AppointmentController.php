<?php

require_once __DIR__ . '/../services/PaymentService.php';
require_once __DIR__ . '/../services/AppointmentService.php';

class AppointmentController
{
    protected $paymentService;
    protected $appointmentService;

    public function __construct()
    {
        $this->paymentService = new PaymentService();
        $this->appointmentService = new AppointmentService();
    }

    /**
     * Create booking and payment record
     */
    public function createBookingAndPayment($bookingData, $paymentMethod)
    {
        return $this->paymentService->createBookingAndPayment($bookingData, $paymentMethod);
    }

    /**
     * Complete payment (called after PayHere success or cash confirmation)
     */
    public function completePayment($appointmentId, $method = 'CARD')
    {
        return $this->paymentService->completePayment($appointmentId, $method);
    }

    /**
     * Request cancellation/refund
     */
    public function requestCancellation($appointmentId)
    {
        return $this->paymentService->requestCancellation($appointmentId);
    }

    /**
     * Approve refund (admin/staff only)
     */
    public function approveRefund($appointmentId, $refundReference = '', $refundNotes = '')
    {
        return $this->paymentService->approveRefund($appointmentId, $refundReference, $refundNotes);
    }

    /**
     * Create booking session (for UI flow)
     */
    public function createBookingSession($patientId, $doctorId, $date, $timeSlot, $notes = '')
    {
        return $this->appointmentService->createBookingSession($patientId, $doctorId, $date, $timeSlot, $notes);
    }
}

?>
