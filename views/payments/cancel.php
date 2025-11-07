<?php
require_once __DIR__ . '/../../config/config.php';

date_default_timezone_set('Asia/Colombo');
requireLogin();

// Clear any pending session data
unset($_SESSION['booking_data']);
unset($_SESSION['csrf_token']);
unset($_SESSION['appointment_id']);
unset($_SESSION['payment_method']);

// Get cancel reason from URL (optional)
$reason = $_GET['reason'] ?? 'user_cancelled';
$reasons = [
    'user_cancelled' => 'You cancelled the payment.',
    'payment_failed' => 'Payment processing failed.',
    'session_expired' => 'Your session expired.',
    'invalid_data' => 'Invalid payment data.'
];

$errorMessage = $reasons[$reason] ?? $reasons['user_cancelled'];

$_SESSION['error_message'] = 'Payment was cancelled. ' . $errorMessage . ' Your appointment booking was not completed. Please try again.';

header('Location: ' . BASE_URL . '/views/bookings/book.php');
exit;
?>
