<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/PayhereConfig.php';
require_once __DIR__ . '/../../controllers/AppointmentController.php';
require_once __DIR__ . '/../../classes/SettingsManager.php';

date_default_timezone_set('Asia/Colombo');
requireLogin();

// Check if booking session exists
if (!isset($_SESSION['booking_data'])) {
    $_SESSION['error_message'] = "No booking session found. Please start a new appointment booking.";
    header('Location: ' . BASE_URL . '/views/dashboard/patient.php');
    exit;
}

$bookingData = $_SESSION['booking_data'];

// Verify that current user is the patient
if ($bookingData['patient_id'] != $_SESSION['user_id']) {
    $_SESSION['error_message'] = "Unauthorized access to booking session.";
    header('Location: ' . BASE_URL . '/views/dashboard/patient.php');
    exit;
}

// Get clinic settings
$clinicName = SettingsManager::getClinicName();
$clinicPhone = SettingsManager::getClinicPhone();

// Calculate amounts
$doctorFee = $bookingData['doctor_fee'];
$clinicFee = $bookingData['clinic_fee'];
$totalAmount = $bookingData['total_amount'];

$appointmentController = new AppointmentController();
$error = null;

// ✅ HANDLE CASH PAYMENT METHOD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payment_method']) && $_POST['payment_method'] === 'CASH') {
    try {
        $paymentResult = $appointmentController->createBookingAndPayment(
            $_SESSION['booking_data'],
            'CASH'
        );

        if ($paymentResult['success']) {
            $appointmentId = $paymentResult['appointment_id'];
            $_SESSION['appointment_id'] = $appointmentId;
            $_SESSION['payment_method'] = 'CASH';
            header('Location: ' . BASE_URL . '/views/payments/success.php?payment_method=cash&id=' . $appointmentId);
            exit;
        } else {
            $error = $paymentResult['message'] ?? 'Failed to create booking. Please try again.';
        }
    } catch (Exception $e) {
        $error = 'An error occurred: ' . $e->getMessage();
        error_log("Cash payment error: " . $e->getMessage());
    }
}

// ✅ HANDLE CARD PAYMENT INITIATION (AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['initiate_card_payment'])) {
    header('Content-Type: application/json');
    try {
        $paymentResult = $appointmentController->createBookingAndPayment(
            $_SESSION['booking_data'],
            'CARD'
        );

        if ($paymentResult['success']) {
            $appointmentId = $paymentResult['appointment_id'];
            $_SESSION['appointment_id'] = $appointmentId;
            $_SESSION['payment_method'] = 'CARD';
            
            // Generate PayHere hash
            $orderIdForPayment = 'ASAA-' . $appointmentId . '-' . time();
            $payhereHash = PayHereConfig::generateHash($orderIdForPayment, $totalAmount);
            
            echo json_encode([
                'success' => true,
                'order_id' => $orderIdForPayment,
                'amount' => number_format($totalAmount, 2, '.', ''),
                'hash' => $payhereHash,
                'appointment_id' => $appointmentId
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => $paymentResult['message'] ?? 'Failed to create booking'
            ]);
        }
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
    exit;
}

$pageTitle = "Payment";
include __DIR__ . '/../../includes/header.php';
?>

<div class="container mt-5 mb-6">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="fas fa-credit-card me-2"></i>Complete Your Payment</h4>
                </div>
                <div class="card-body p-4">
                    <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- ✅ APPOINTMENT SUMMARY -->
                    <h5 class="mb-3"><i class="fas fa-calendar-alt me-2"></i>Appointment Summary</h5>
                    <table class="table table-bordered table-sm mb-4">
                        <tbody>
                            <tr>
                                <td><strong>Doctor:</strong></td>
                                <td><?= htmlspecialchars($bookingData['doctor_name']) ?></td>
                            </tr>
                            <tr>
                                <td><strong>Specialization:</strong></td>
                                <td><?= htmlspecialchars($bookingData['specialization']) ?></td>
                            </tr>
                            <tr>
                                <td><strong>Date:</strong></td>
                                <td><?= htmlspecialchars($bookingData['appointment_date']) ?></td>
                            </tr>
                            <tr>
                                <td><strong>Time:</strong></td>
                                <td><?= htmlspecialchars($bookingData['time_slot']) ?></td>
                            </tr>
                            <tr>
                                <td><strong>Doctor Fee:</strong></td>
                                <td>LKR <?= number_format($doctorFee, 2) ?></td>
                            </tr>
                            <tr>
                                <td><strong>Clinic Fee:</strong></td>
                                <td>LKR <?= number_format($clinicFee, 2) ?></td>
                            </tr>
                            <tr class="table-active">
                                <td><strong>Total Amount:</strong></td>
                                <td><strong class="text-primary">LKR <?= number_format($totalAmount, 2) ?></strong></td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- ✅ PAYMENT METHOD SELECTION -->
                    <h5 class="mb-3"><i class="fas fa-money-check me-2"></i>Select Payment Method</h5>
                    <div class="row g-3">
                        <!-- ✅ CARD PAYMENT BUTTON -->
                        <div class="col-md-6">
                            <button type="button" id="payhere-card-btn" class="btn btn-primary btn-lg w-100" 
                                style="height: 120px; display: flex; align-items: center; justify-content: center; flex-direction: column; font-weight: 600;">
                                <i class="fas fa-credit-card fa-2x mb-2"></i>
                                <span>Pay by Card</span>
                                <small class="mt-1" style="font-size: 0.75rem;">PayHere Gateway</small>
                            </button>
                            <small class="text-muted d-block text-center">Pay immediately using debit/credit card</small>
                        </div>

                        <!-- ✅ CASH PAYMENT FORM -->
                        <div class="col-md-6">
                            <form method="POST" class="h-100">
                                <input type="hidden" name="payment_method" value="CASH">
                                <button type="submit" class="btn btn-success btn-lg w-100" 
                                    style="height: 120px; display: flex; align-items: center; justify-content: center; flex-direction: column; font-weight: 600;">
                                    <i class="fas fa-money-bill-alt fa-2x mb-2"></i>
                                    <span>Pay at Clinic</span>
                                    <small class="mt-1" style="font-size: 0.75rem;">Cash Payment</small>
                                </button>
                            </form>
                            <small class="text-muted d-block text-center">Pay when you visit the clinic</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ✅ PayHere SDK Script -->
<script src="https://www.payhere.lk/lib/payhere.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var cardBtn = document.getElementById('payhere-card-btn');
    
    cardBtn.addEventListener('click', function() {
        cardBtn.disabled = true;
        cardBtn.innerHTML = '<i class="fas fa-spinner fa-spin fa-2x"></i><br><small>Processing...</small>';
        
        // ✅ CREATE APPOINTMENT FIRST via same page (not external API)
        var formData = new FormData();
        formData.append('initiate_card_payment', '1');
        
        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                throw new Error(data.message || 'Failed to create booking');
            }

            // ✅ Payment object with values from server
            var payment = {
                "sandbox": true,
                "merchant_id": "<?= PayHereConfig::MERCHANT_ID ?>",
                "return_url": "<?= PayHereConfig::RETURN_URL ?>",
                "cancel_url": "<?= PayHereConfig::CANCEL_URL ?>",
                "notify_url": "<?= PayHereConfig::NOTIFY_URL ?>",
                "order_id": data.order_id,
                "items": "ASAA Healthcare Appointment",
                "amount": data.amount,
                "currency": "LKR",
                "hash": data.hash,
                "first_name": "<?= htmlspecialchars($_SESSION['user_first_name'] ?? 'Patient') ?>",
                "last_name": "<?= htmlspecialchars($_SESSION['user_last_name'] ?? 'User') ?>",
                "email": "<?= htmlspecialchars($_SESSION['user_email'] ?? '') ?>",
                "phone": "<?= htmlspecialchars($_SESSION['user_phone'] ?? '') ?>",
                "address": "Colombo, Sri Lanka",
                "city": "Colombo",
                "country": "Sri Lanka"
            };

            console.log('✅ Payment initiated:', payment);

            // ✅ PayHere Callbacks
            payhere.onCompleted = function(orderId) {
                console.log("✅ Payment completed. Order ID: " + orderId);
                window.location.href = payment.return_url;
            };

            payhere.onDismissed = function() {
                console.log("❌ Payment dismissed");
                resetButton();
                alert("Payment cancelled. Please try again.");
            };

            payhere.onError = function(error) {
                console.log("❌ Payment error: " + error);
                resetButton();
                alert("Payment error: " + error);
            };

            // ✅ Start Payment
            payhere.startPayment(payment);
        })
        .catch(error => {
            console.error('❌ Error:', error);
            resetButton();
            alert('Error: ' + error.message);
        });

        function resetButton() {
            cardBtn.disabled = false;
            cardBtn.innerHTML = '<i class="fas fa-credit-card fa-2x mb-2"></i><br><span>Pay by Card</span><br><small class="mt-1">PayHere Gateway</small>';
        }
    });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
