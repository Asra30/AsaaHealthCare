<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/payhereConfig.php';
require_once __DIR__ . '/../services/AppointmentService.php';

// Set timezone to Sri Lankan time
date_default_timezone_set('Asia/Colombo');

// Log all incoming webhook data for debugging
error_log("PayHere Webhook Called: " . print_r($_POST, true));

try {
    // Verify this is a POST request
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        error_log("PayHere webhook: Invalid request method");
        http_response_code(400);
        exit;
    }

    // Get PayHere data
    $merchant_id = $_POST['merchant_id'] ?? '';
    $order_id = $_POST['order_id'] ?? '';
    $payhere_amount = $_POST['payhere_amount'] ?? '';
    $payhere_currency = $_POST['payhere_currency'] ?? '';
    $status_code = $_POST['status_code'] ?? '';
    $md5sig = $_POST['md5sig'] ?? '';
    $payment_id = $_POST['payment_id'] ?? '';

    error_log("PayHere webhook data: merchant_id=$merchant_id, order_id=$order_id, amount=$payhere_amount, status=$status_code");

    // Validate required fields
    if (empty($merchant_id) || empty($order_id) || empty($status_code) || empty($md5sig)) {
        error_log("PayHere webhook: Missing required fields");
        http_response_code(400);
        exit;
    }

    // Verify merchant ID
    if ($merchant_id !== '1232593') {  // Your PayHere merchant ID
        error_log("PayHere webhook: Invalid merchant ID: $merchant_id");
        http_response_code(400);
        exit;
    }

    /**  
     * COMPLETE FIXED payment_notify.php - Part 2 (Continue from Part 1)
     */

    // Generate hash for verification
    $merchant_secret = 'MjUxMDEyMjE2MTMyMDk5ODY1NTMxOTMyNzQxNDMxNzA0MzMwNjky';  // Your merchant secret
    $hash_string = $merchant_id . $order_id . $payhere_amount . $payhere_currency . $status_code . strtoupper(md5($merchant_secret));
    $local_md5sig = strtoupper(md5($hash_string));

    error_log("PayHere webhook: Generated hash=$local_md5sig, Received hash=$md5sig");

    // Verify hash signature
    if ($local_md5sig !== $md5sig) {
        error_log("PayHere webhook: Hash verification failed");
        http_response_code(400);
        exit;
    }

    // Check payment status (2 = success, -1 = canceled, 0 = pending, -2 = failed, -3 = chargedback)
    if ($status_code == '2') {
        // Payment successful - complete the booking
        error_log("PayHere webhook: Payment successful for order $order_id");

        $appointmentService = new AppointmentService();

        // Complete the booking with card payment method
        $result = $appointmentService->completeBooking('CARD', $payment_id);

        if ($result['success']) {
            error_log("PayHere webhook: Appointment created successfully - ID: " . $result['appointment_id']);
            /**  
             * COMPLETE FIXED payment_notify.php - Part 3 (Final part)
             */

            // Update payment record with PayHere transaction details
            global $db;
            $stmt = $db->prepare("
                UPDATE payments 
                SET payment_status = 'COMPLETED', 
                    transaction_reference = ?,
                    payment_date = NOW(),
                    updated_at = NOW()
                WHERE appointment_id = ?
            ");
            $stmt->execute([$payment_id, $result['appointment_id']]);

            // Update appointment status to ACCEPTED (payment confirmed)
            $stmt = $db->prepare("
                UPDATE appointments 
                SET status = 'REVIEW', updated_at = NOW() 
                WHERE appointment_id = ?
            ");
            $stmt->execute([$result['appointment_id']]);

            error_log("PayHere webhook: Payment and appointment status updated successfully");
        } else {
            error_log("PayHere webhook: Failed to complete booking - " . $result['message']);
        }
    } else {
        // Payment failed or other status
        error_log("PayHere webhook: Payment not successful - Status code: $status_code");
    }

    // Always respond with 200 OK to PayHere
    http_response_code(200);
    echo "OK";
} catch (Exception $e) {
    error_log("PayHere webhook error: " . $e->getMessage());
    error_log("PayHere webhook stack trace: " . $e->getTraceAsString());

    // Still respond with 200 OK to prevent PayHere retries
    http_response_code(200);
    echo "ERROR";
}
