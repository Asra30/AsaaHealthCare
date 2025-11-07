<?php

/**
 * Payment Receipt - ONE PAGE RECEIPT (No Header/Footer/Sidebar)
 * Location: /views/payments/receipt.php
 * 
 * This generates a clean one-page receipt suitable for printing and downloading
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../classes/Logger.php';

requireLogin();

$receiptData = $_SESSION['receipt_data'] ?? null;
$paymentId = filter_var($_GET['payment_id'] ?? 0, FILTER_VALIDATE_INT);

if ($paymentId) {
    try {
        $stmt = $db->prepare("
            SELECT p.*, 
                   a.appointment_date, 
                   a.time_slot,
                   u.first_name, 
                   u.last_name, 
                   u.email, 
                   u.mobile_number,
                   d.first_name AS doctor_first, 
                   d.last_name AS doctor_last,
                   s.specialization_name,
                   staff.first_name AS staff_first, 
                   staff.last_name AS staff_last, 
                   staff.email AS staff_email
            FROM payments p
            JOIN appointments a ON p.appointment_id = a.appointment_id
            JOIN users u ON a.patient_id = u.user_id
            JOIN users d ON a.doctor_id = d.user_id
            JOIN doctor_details dd ON d.user_id = dd.user_id
            JOIN specializations s ON dd.specialization_id = s.specialization_id
            LEFT JOIN users staff ON p.processed_by = staff.user_id
            WHERE p.payment_id = :id
        ");
        $stmt->execute([':id' => $paymentId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($payment) {
            $transactionRef = $payment['transaction_reference'] ?? 
                             'CASH-' . date('Ymd') . '-' . str_pad($paymentId, 5, '0', STR_PAD_LEFT);
            
            $receiptData = [
                'payment_id' => $payment['payment_id'],
                'appointment_id' => $payment['appointment_id'],
                'amount' => $payment['amount'],
                'patient_name' => $payment['first_name'] . ' ' . $payment['last_name'],
                'patient_email' => $payment['email'] ?? 'N/A',
                'patient_phone' => $payment['mobile_number'] ?? 'N/A',
                'doctor_name' => $payment['doctor_first'] . ' ' . $payment['doctor_last'],
                'specialization' => $payment['specialization_name'] ?? 'N/A',
                'appointment_date' => $payment['appointment_date'],
                'appointment_time' => $payment['time_slot'],
                'payment_method' => $payment['payment_method'],
                'payment_status' => $payment['payment_status'],
                'payment_date' => $payment['processed_at'] ?? date('Y-m-d H:i:s'),
                'processed_by' => ($payment['staff_first'] ?? 'System') . ' ' . ($payment['staff_last'] ?? ''),
                'processed_by_email' => $payment['staff_email'] ?? 'N/A',
                'transaction_reference' => $transactionRef,
                'timestamp' => date('Y-m-d H:i:s', strtotime($payment['processed_at'] ?? 'now'))
            ];
        }
    } catch (Exception $e) {
        Logger::error("Receipt fetch error: " . $e->getMessage());
    }
}

if (!$receiptData) {
    http_response_code(404);
    echo 'Receipt data not found';
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt #RCP-<?= date('Ymd') ?>-<?= str_pad($receiptData['payment_id'], 5, '0', STR_PAD_LEFT) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: #f5f5f5;
            padding: 20px;
        }
        
        .receipt-container {
            background: white;
            max-width: 800px;
            margin: 0 auto;
            padding: 40px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            font-family: 'Courier New', monospace;
        }

        .receipt-header {
            text-align: center;
            border-bottom: 2px solid #28a745;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }

        .receipt-header h2 {
            color: #28a745;
            margin: 0;
            font-weight: bold;
        }

        .receipt-header p {
            color: #666;
            margin: 5px 0 0 0;
            font-size: 0.9em;
        }

        .receipt-section {
            margin-bottom: 25px;
            padding-bottom: 20px;
            border-bottom: 1px solid #ddd;
        }

        .receipt-section:last-of-type {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .section-title {
            font-weight: bold;
            color: #28a745;
            font-size: 0.95em;
            margin-bottom: 12px;
        }

        .receipt-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 0.9em;
        }

        .receipt-row label {
            font-weight: bold;
            color: #333;
        }

        .receipt-row value {
            color: #555;
            text-align: right;
        }

        .amount-display {
            text-align: center;
            padding: 20px;
            background: #f0fdf4;
            border: 2px solid #28a745;
            border-radius: 5px;
            margin: 30px 0;
        }

        .amount-display .label {
            font-size: 0.85em;
            color: #666;
            margin-bottom: 10px;
        }

        .amount-display .amount {
            font-size: 2.5em;
            color: #28a745;
            font-weight: bold;
            letter-spacing: 1px;
        }

        .receipt-footer {
            text-align: center;
            padding-top: 20px;
            font-size: 0.85em;
            color: #666;
            border-top: 1px solid #ddd;
        }

        .receipt-footer .divider {
            margin: 15px 0;
            color: #999;
        }

        .buttons {
            display: flex;
            gap: 10px;
            margin-top: 30px;
            justify-content: center;
        }

        .btn {
            padding: 10px 20px;
            font-size: 0.95em;
        }

        @media print {
            body {
                background: white;
                padding: 0;
            }
            
            .receipt-container {
                box-shadow: none;
                padding: 0;
                max-width: 100%;
            }

            .buttons {
                display: none;
            }

            * {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }

        @media (max-width: 600px) {
            .receipt-container {
                padding: 20px;
            }

            .amount-display .amount {
                font-size: 2em;
            }
        }
    </style>
</head>
<body>
    <div class="receipt-container">
        <!-- Header -->
        <div class="receipt-header">
            <h2><i class="fas fa-receipt"></i> PAYMENT RECEIPT</h2>
            <p>ASAA Healthcare System</p>
        </div>

        <!-- Receipt Numbers -->
        <div class="receipt-section">
            <div class="receipt-row">
                <label>Receipt #:</label>
                <value style="font-weight: bold; color: #28a745;">RCP-<?= date('Ymd') ?>-<?= str_pad($receiptData['payment_id'], 5, '0', STR_PAD_LEFT) ?></value>
            </div>
            <div class="receipt-row">
                <label>Transaction Ref:</label>
                <value style="font-weight: bold; color: #28a745;"><?= htmlspecialchars($receiptData['transaction_reference']) ?></value>
            </div>
        </div>

        <!-- Date & Time -->
        <div class="receipt-section">
            <div class="receipt-row">
                <label>Processing Date:</label>
                <value><?= date('F j, Y', strtotime($receiptData['appointment_date'])) ?></value>
            </div>
            <div class="receipt-row">
                <label>Processing Time:</label>
                <value><?= date('H:i:s', strtotime($receiptData['timestamp'])) ?></value>
            </div>
        </div>

        <!-- Patient Information -->
        <div class="receipt-section">
            <div class="section-title">PATIENT INFORMATION</div>
            <div class="receipt-row">
                <label>Name:</label>
                <value><?= htmlspecialchars($receiptData['patient_name']) ?></value>
            </div>
            <div class="receipt-row">
                <label>Email:</label>
                <value><?= htmlspecialchars($receiptData['patient_email']) ?></value>
            </div>
            <div class="receipt-row">
                <label>Phone:</label>
                <value><?= htmlspecialchars($receiptData['patient_phone']) ?></value>
            </div>
        </div>

        <!-- Appointment Details -->
        <div class="receipt-section">
            <div class="section-title">APPOINTMENT DETAILS</div>
            <div class="receipt-row">
                <label>Appointment ID:</label>
                <value><?= $receiptData['appointment_id'] ?></value>
            </div>
            <div class="receipt-row">
                <label>Doctor:</label>
                <value>Dr. <?= htmlspecialchars($receiptData['doctor_name']) ?></value>
            </div>
            <div class="receipt-row">
                <label>Specialization:</label>
                <value><?= htmlspecialchars($receiptData['specialization']) ?></value>
            </div>
            <div class="receipt-row">
                <label>Appointment Date:</label>
                <value><?= date('F j, Y', strtotime($receiptData['appointment_date'])) ?></value>
            </div>
            <div class="receipt-row">
                <label>Appointment Time:</label>
                <value><?= date('g:i A', strtotime($receiptData['appointment_time'])) ?></value>
            </div>
        </div>

        <!-- Payment Details -->
        <div class="receipt-section">
            <div class="section-title">PAYMENT DETAILS</div>
            <div class="receipt-row">
                <label>Payment Method:</label>
                <value><?= htmlspecialchars($receiptData['payment_method']) ?></value>
            </div>
            <div class="receipt-row">
                <label>Payment Status:</label>
                <value style="color: #28a745; font-weight: bold;"><?= htmlspecialchars($receiptData['payment_status']) ?></value>
            </div>
        </div>

        <!-- Amount -->
        <div class="amount-display">
            <div class="label">AMOUNT PAID</div>
            <div class="amount">LKR <?= number_format($receiptData['amount'], 2) ?></div>
        </div>

        <!-- Staff Information -->
        <div class="receipt-section">
            <div class="section-title">PROCESSED BY</div>
            <div class="receipt-row">
                <label>Staff Member:</label>
                <value><?= htmlspecialchars(trim($receiptData['processed_by'])) ?></value>
            </div>
            <div class="receipt-row">
                <label>Email:</label>
                <value><?= htmlspecialchars($receiptData['processed_by_email']) ?></value>
            </div>
            <div class="receipt-row">
                <label>Processing DateTime:</label>
                <value><?= date('F j, Y H:i:s', strtotime($receiptData['timestamp'])) ?></value>
            </div>
        </div>

        <!-- Footer -->
        <div class="receipt-footer">
            <div class="divider">-----------------------------------</div>
            <p>Thank you for choosing ASAA Healthcare!</p>
            <p>This is an automated receipt. Please keep it for your records.</p>
            <p style="margin-top: 10px; font-size: 0.8em;">For inquiries: support@asaahealthcare.lk</p>
        </div>

        <!-- Action Buttons -->
        <div class="buttons">
            <button class="btn btn-success" onclick="window.print()">
                <i class="fas fa-print"></i> Print Receipt
            </button>
            <button class="btn btn-primary" onclick="downloadPDF()">
                <i class="fas fa-download"></i> Download PDF
            </button>
            <button class="btn btn-secondary" onclick="window.history.back()">
                <i class="fas fa-arrow-left"></i> Back
            </button>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        function downloadPDF() {
            const element = document.querySelector('.receipt-container');
            const opt = {
                margin: 10,
                filename: 'Receipt-RCP-<?= date('Ymd') ?>-<?= str_pad($receiptData['payment_id'], 5, '0', STR_PAD_LEFT) ?>.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2 },
                jsPDF: { orientation: 'portrait', unit: 'mm', format: 'a4' }
            };
            html2pdf().set(opt).from(element).save();
        }
    </script>
</body>
</html>