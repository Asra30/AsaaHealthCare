<?php
/**
 * Payment Receipt - Download as Printable HTML
 * /views/payments/download-receipt.php
 * 
 * SOLUTION: Download as HTML (not PDF)
 * Users open in browser → Print to PDF using Ctrl+P
 */

require_once __DIR__ . '/../../config/config.php';
requireLogin();

$paymentId = filter_var($_GET['payment_id'] ?? 0, FILTER_VALIDATE_INT);

if (!$paymentId) {
    http_response_code(404);
    die('Receipt not found');
}

try {
    $stmt = $db->prepare("
        SELECT p.*, a.appointment_date, a.time_slot,
               u.first_name, u.last_name, u.email,
               d.first_name AS doctor_first, d.last_name AS doctor_last
        FROM payments p
        JOIN appointments a ON p.appointment_id = a.appointment_id
        JOIN users u ON a.patient_id = u.user_id
        JOIN users d ON a.doctor_id = d.user_id
        WHERE p.payment_id = :id
    ");
    $stmt->execute([':id' => $paymentId]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        http_response_code(404);
        die('Receipt not found');
    }

    generateReceiptHTML($payment);

} catch (Exception $e) {
    http_response_code(500);
    die('Error generating receipt: ' . $e->getMessage());
}

/**
 * Generate Receipt HTML
 */
function generateReceiptHTML($payment) {
    $receiptNo = str_pad($payment['payment_id'], 8, '0', STR_PAD_LEFT);
    $filename = 'receipt-' . $receiptNo . '.html';

    $html = '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt - ' . $receiptNo . '</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            background: #f5f5f5;
            padding: 20px;
        }
        
        .receipt-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 50px;
            box-shadow: 0 0 20px rgba(0,0,0,0.15);
        }
        
        .header {
            text-align: center;
            border-bottom: 3px solid #28a745;
            padding-bottom: 30px;
            margin-bottom: 40px;
        }
        
        .header h1 {
            font-size: 32px;
            color: #28a745;
            margin-bottom: 5px;
        }
        
        .header p {
            font-size: 14px;
            color: #666;
        }
        
        .section {
            margin-bottom: 30px;
        }
        
        .section-title {
            background: #28a745;
            color: white;
            padding: 10px 15px;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 15px;
        }
        
        .row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #eee;
            font-size: 14px;
        }
        
        .row:last-child {
            border-bottom: none;
        }
        
        .label {
            font-weight: bold;
            color: #333;
        }
        
        .value {
            color: #666;
            text-align: right;
        }
        
        .total-box {
            background: #f9f9f9;
            border: 2px solid #28a745;
            padding: 20px;
            margin: 30px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .total-box .label {
            font-size: 16px;
            color: #333;
        }
        
        .total-box .value {
            font-size: 24px;
            font-weight: bold;
            color: #28a745;
        }
        
        .footer {
            text-align: center;
            margin-top: 50px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
            font-size: 12px;
            color: #999;
        }
        
        .status-badge {
            display: inline-block;
            background: #28a745;
            color: white;
            padding: 5px 10px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .instructions {
            background: #e7f3ff;
            border: 1px solid #b3d9ff;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            text-align: center;
            color: #004085;
            font-size: 13px;
        }
        
        @media print {
            body {
                background: white;
                padding: 0;
            }
            .receipt-container {
                box-shadow: none;
                padding: 0;
            }
            .instructions {
                display: none;
            }
        }
    </style>
</head>
<body>
    <div class="receipt-container">
        <div class="instructions">
            <strong>To save as PDF:</strong> Press <code>Ctrl+P</code> (Windows) or <code>Cmd+P</code> (Mac) → Select "Save as PDF"
        </div>

        <div class="header">
            <h1>ASAA HEALTHCARE</h1>
            <p>Payment Receipt</p>
        </div>

        <div class="section">
            <div class="section-title">Receipt Information</div>
            <div class="row">
                <span class="label">Receipt Number:</span>
                <span class="value">' . $receiptNo . '</span>
            </div>
            <div class="row">
                <span class="label">Date & Time:</span>
                <span class="value">' . date('F j, Y g:i A', strtotime($payment['processed_at'])) . '</span>
            </div>
            <div class="row">
                <span class="label">Status:</span>
                <span class="value"><span class="status-badge">' . $payment['payment_status'] . '</span></span>
            </div>
        </div>

        <div class="section">
            <div class="section-title">Patient Information</div>
            <div class="row">
                <span class="label">Full Name:</span>
                <span class="value">' . htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']) . '</span>
            </div>
            <div class="row">
                <span class="label">Email Address:</span>
                <span class="value">' . htmlspecialchars($payment['email']) . '</span>
            </div>
        </div>

        <div class="section">
            <div class="section-title">Appointment Details</div>
            <div class="row">
                <span class="label">Doctor:</span>
                <span class="value">Dr. ' . htmlspecialchars($payment['doctor_first'] . ' ' . $payment['doctor_last']) . '</span>
            </div>
            <div class="row">
                <span class="label">Appointment Date:</span>
                <span class="value">' . date('F j, Y', strtotime($payment['appointment_date'])) . '</span>
            </div>
            <div class="row">
                <span class="label">Appointment Time:</span>
                <span class="value">' . date('g:i A', strtotime($payment['time_slot'])) . '</span>
            </div>
        </div>

        <div class="section">
            <div class="section-title">Payment Details</div>
            <div class="row">
                <span class="label">Payment Method:</span>
                <span class="value">' . htmlspecialchars($payment['payment_method']) . '</span>
            </div>
            <div class="row">
                <span class="label">Transaction Reference:</span>
                <span class="value">' . htmlspecialchars($payment['transaction_reference']) . '</span>
            </div>
        </div>

        <div class="total-box">
            <span class="label">TOTAL AMOUNT PAID:</span>
            <span class="value">LKR ' . number_format($payment['amount'], 2) . '</span>
        </div>

        <div class="footer">
            <p>Thank you for choosing ASAA Healthcare!</p>
            <p style="margin-top: 10px;">This is a computer-generated receipt. No signature required.</p>
            <p style="margin-top: 10px; border-top: 1px solid #ddd; padding-top: 10px;">
                Email: contact@asaahealthcare.com | Phone: +94 (0) XX XXX XXXX
            </p>
            <p style="margin-top: 10px;">Generated: ' . date('F j, Y g:i A') . '</p>
        </div>
    </div>
</body>
</html>';

    // Send as HTML - browser will display it
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');
    
    echo $html;
}
?>