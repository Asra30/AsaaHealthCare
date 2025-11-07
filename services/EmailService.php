<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/PHPMailer/src/Exception.php';
require_once __DIR__ . '/../includes/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../includes/PHPMailer/src/SMTP.php';


class EmailService
{

    public static $frmEmail = 'asaahealth@gmail.com';
    public static $frmName = 'ASAA Healthcare';

    private $fromEmail = 'asaahealth@gmail.com';
    private $fromName = 'ASAA Healthcare';

    public function sendEmail($to, $subject, $body, $attachmentPath = null)
    {
        $mail = new PHPMailer(true);

        try {
            // SMTP Configuration
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USERNAME;
            $mail->Password   = SMTP_PASSWORD;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // Or use 'ssl' if needed
            $mail->Port       = SMTP_PORT;

            // Sender & Recipient
            $mail->setFrom($this->fromEmail, $this->fromName);
            $mail->addAddress($to);

            // Attachments
            if ($attachmentPath && file_exists($attachmentPath)) {
                $mail->addAttachment($attachmentPath);
            }

            // Content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $body;

            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Email could not be sent. PHPMailer Error: {$mail->ErrorInfo}");
            return false;
        }
    }

    public static function sendMail($to, $subject, $bodyHtml)
    {
        $mail = new PHPMailer(true);


        try {
            // SMTP setup (edit these to match your server)
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USERNAME;
            $mail->Password   = SMTP_PASSWORD;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = 587;

            $mail->setFrom(self::$frmEmail, self::$frmName);
            $mail->addAddress($to);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $bodyHtml;
            $mail->AltBody = strip_tags($bodyHtml);

            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log("EmailService::sendMail error: " . $e->getMessage());
            return false;
        }
    }

    // Add the new methods for consulting and completed notifications:
    public function sendAppointmentConsultingNotification($appointment, $patient, $doctor)
    {
        $subject = "Consultation Started - ASAA Healthcare";
        $body = $this->getConsultingNotificationTemplate($appointment, $patient, $doctor);
        return $this->sendEmail($patient['email'], $subject, $body);
    }

    private function getConsultingNotificationTemplate($appointment, $patient, $doctor)
    {
        return "
            Dear " . htmlspecialchars($patient['first_name']) . ",
            Your consultation with Dr. " . htmlspecialchars($doctor['first_name']) . " has started.
            Appointment Date: " . htmlspecialchars($appointment['appointment_date']) . "
            Time: " . htmlspecialchars($appointment['time_slot']) . "
            If you have questions or need to reschedule, please contact us.
            Thank you for choosing ASAA Healthcare!";
    }

    public function sendAppointmentCompletedNotification($appointment, $patient, $doctor)
    {
        $subject = "Appointment Completed - ASAA Healthcare";
        $body = $this->getCompletedNotificationTemplate($appointment, $patient, $doctor);
        return $this->sendEmail($patient['email'], $subject, $body);
    }

    private function getCompletedNotificationTemplate($appointment, $patient, $doctor)
    {
        return "
            Dear " . htmlspecialchars($patient['first_name']) . ",
            Your appointment with Dr. " . htmlspecialchars($doctor['first_name']) . " on " . htmlspecialchars($appointment['appointment_date']) . " is now marked as COMPLETED.
            We appreciate your trust in our clinic.
            Please let us know if you wish to provide feedback or require further assistance.
            Wishing you good health,
            ASAA Healthcare";
    }


    /**
     * Send appointment confirmation email
     */
    public function sendAppointmentConfirmation($appointment, $patient, $doctor)
    {
        $subject = 'Appointment Confirmed - ASAA Healthcare';
        $message = $this->getConfirmationEmailTemplate($appointment, $patient, $doctor);

        return $this->sendEmail($patient['email'], $subject, $message);
    }

    /**
     * Send appointment reminder email
     */
    public function sendAppointmentReminder($appointment, $patient, $doctor)
    {
        $subject = 'Appointment Reminder - Tomorrow at ASAA Healthcare';
        $message = $this->getReminderEmailTemplate($appointment, $patient, $doctor);

        return $this->sendEmail($patient['email'], $subject, $message);
    }

    /**
     * Send appointment cancellation email
     */
    public function sendAppointmentCancellation($appointment, $patient, $doctor, $reason = '')
    {
        $subject = 'Appointment Cancelled - ASAA Healthcare';
        $message = $this->getCancellationEmailTemplate($appointment, $patient, $doctor, $reason);

        return $this->sendEmail($patient['email'], $subject, $message);
    }

    /**
     * Send payment confirmation email (for both card and cash payments)
     * @param array $appointment Appointment details
     * @return bool Success status
     */
    public function sendPaymentConfirmation($appointment)
    {
        try {
            if (empty($appointment['patient_email'])) {
                return false;
            }

            $clinicName = SettingsManager::getClinicName();
            $clinicPhone = SettingsManager::getClinicPhone();

            $appointmentDate = new DateTime($appointment['appointment_date']);
            $timeSlot = new DateTime($appointment['time_slot']);

            $paymentMethod = strtoupper($appointment['payment_method']) === 'CARD' ? 'Card Payment' : 'Cash Payment';

            $subject = "Payment Confirmed - Appointment with " . $appointment['doctor_name'];

            $body = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <div style='background: linear-gradient(135deg, #007bff, #0056b3); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0;'>
                <h1 style='margin: 0; font-size: 28px;'>âœ… Payment Confirmed!</h1>
                <p style='margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;'>$clinicName</p>
            </div>
            
            <div style='background: #ffffff; padding: 30px; border: 1px solid #dee2e6; border-radius: 0 0 10px 10px;'>
                <div style='background: #d1ecf1; border: 1px solid #b8daff; border-radius: 8px; padding: 20px; margin-bottom: 30px;'>
                    <h3 style='color: #004085; margin: 0 0 15px 0;'>ðŸŽ‰ Your appointment is confirmed!</h3>
                    <p style='color: #004085; margin: 0;'>Payment has been received successfully. Please arrive 15 minutes before your scheduled time.</p>
                </div>
                
                <h2 style='color: #007bff; border-bottom: 2px solid #007bff; padding-bottom: 10px;'>ðŸ“‹ Appointment Details</h2>
                <table style='width: 100%; border-collapse: collapse; margin-bottom: 30px;'>
                    <tr style='background: #f8f9fa;'>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Doctor:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6;'>" . htmlspecialchars($appointment['doctor_name']) . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Specialization:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6;'>" . htmlspecialchars($appointment['specialization_name']) . "</td>
                    </tr>
                    <tr style='background: #f8f9fa;'>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Date:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6;'>" . $appointmentDate->format('l, F j, Y') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Time:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6;'>" . $timeSlot->format('h:i A') . "</td>
                    </tr>
                    <tr style='background: #f8f9fa;'>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Status:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6;'><span style='background: #28a745; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px;'>CONFIRMED</span></td>
                    </tr>
                </table>
                
                <h2 style='color: #28a745; border-bottom: 2px solid #28a745; padding-bottom: 10px;'>ðŸ’³ Payment Information</h2>
                <table style='width: 100%; border-collapse: collapse; margin-bottom: 30px;'>
                    <tr style='background: #f8f9fa;'>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Payment Method:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6;'>$paymentMethod</td>
                    </tr>
                    <tr>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Amount Paid:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold; color: #28a745;'>Rs. " . number_format($appointment['total_amount'], 2) . "</td>
                    </tr>";

            if (!empty($appointment['transaction_reference'])) {
                $body .= "
                    <tr style='background: #f8f9fa;'>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Transaction ID:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-family: monospace;'>" . htmlspecialchars($appointment['transaction_reference']) . "</td>
                    </tr>";
            }

            $body .= "
                </table>
                
                <h2 style='color: #ffc107; border-bottom: 2px solid #ffc107; padding-bottom: 10px;'>ðŸ“ What to Bring</h2>
                <ul style='color: #333; padding-left: 20px;'>
                    <li style='margin-bottom: 10px;'>Valid photo ID (NIC, Passport, or Driving License)</li>
                    <li style='margin-bottom: 10px;'>Previous medical records (if any)</li>
                    <li style='margin-bottom: 10px;'>List of current medications</li>
                    <li>This appointment confirmation email</li>
                </ul>
                
                <h2 style='color: #dc3545; border-bottom: 2px solid #dc3545; padding-bottom: 10px;'>âš ï¸ Important Reminders</h2>
                <div style='background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 8px; padding: 20px; margin-bottom: 30px;'>
                    <ul style='margin: 0; padding-left: 20px; color: #721c24;'>
                        <li style='margin-bottom: 10px;'>Arrive 15 minutes before your appointment time</li>
                        <li style='margin-bottom: 10px;'>If you need to reschedule, please call us at least 24 hours in advance</li>
                        <li>Late arrivals may result in appointment rescheduling</li>
                    </ul>
                </div>
                
                <h2 style='color: #007bff; border-bottom: 2px solid #007bff; padding-bottom: 10px;'>ðŸ“ž Contact Us</h2>
                <p style='margin-bottom: 5px;'><strong>Phone:</strong> $clinicPhone</p>
                <p style='margin-bottom: 20px;'><strong>For any questions or to make changes to your appointment.</strong></p>
                
                <div style='background: #e9ecef; border-radius: 8px; padding: 20px; text-align: center; margin-top: 30px;'>
                    <p style='margin: 0; color: #6c757d; font-style: italic;'>Thank you for choosing $clinicName. We look forward to seeing you!</p>
                </div>
            </div>
        </div>";

            $result = $this->sendEmail($appointment['patient_email'], $subject, $body);

            if ($result) {
                $this->logEmail($appointment['patient_email'], $subject, 'SENT', null, $appointment['appointment_id']);
            } else {
                $this->logEmail($appointment['patient_email'], $subject, 'FAILED', 'Email sending failed', $appointment['appointment_id']);
            }

            return $result;
        } catch (Exception $e) {
            error_log("Error sending payment confirmation: " . $e->getMessage());
            $this->logEmail($appointment['patient_email'] ?? 'unknown', 'Payment Confirmation', 'FAILED', $e->getMessage());
            return false;
        }
    }

    /**
     * FIXED: Get appointment confirmation email template
     */
    private function getConfirmationEmailTemplate($appointment, $patient, $doctor)
    {
        $appointmentDate = date('l, F j, Y', strtotime($appointment['appointment_date']));
        $appointmentTime = date('g:i A', strtotime($appointment['time_slot']));
        $consultationFee = number_format($appointment['consultation_fee'] ?? 0, 2);

        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <style>
                body { 
                    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
                    line-height: 1.6; 
                    color: #333; 
                    margin: 0; 
                    padding: 0; 
                    background-color: #f8f9fa;
                }
                .container { 
                    max-width: 600px; 
                    margin: 0 auto; 
                    background: white; 
                    border-radius: 12px; 
                    overflow: hidden; 
                    box-shadow: 0 4px 20px rgba(32, 125, 135, 0.1);
                }
                .header { 
                    background: linear-gradient(135deg, #207d87, #4dd0e1); 
                    color: white; 
                    padding: 2.5rem 2rem; 
                    text-align: center; 
                }
                .header h1 { 
                    margin: 0 0 0.5rem 0; 
                    font-size: 2rem; 
                    font-weight: bold; 
                }
                .header p { 
                    margin: 0; 
                    font-size: 1.1rem; 
                    opacity: 0.9; 
                }
                .content { 
                    padding: 2rem; 
                }
                .appointment-details { 
                    background: linear-gradient(135deg, #f0f8ff, #e6f3ff); 
                    padding: 2rem; 
                    border-radius: 12px; 
                    margin: 1.5rem 0; 
                    border-left: 4px solid #207d87;
                }
                .appointment-details h3 { 
                    color: #207d87; 
                    margin-top: 0; 
                    font-size: 1.3rem;
                }
                .detail-row { 
                    display: flex; 
                    justify-content: space-between; 
                    margin-bottom: 0.75rem; 
                    padding: 0.5rem 0;
                    border-bottom: 1px solid rgba(32, 125, 135, 0.1);
                }
                .detail-row:last-child {
                    border-bottom: none;
                }
                .detail-label { 
                    font-weight: 600; 
                    color: #207d87; 
                }
                .detail-value { 
                    color: #333; 
                    font-weight: 500;
                }
                .important-note { 
                    background: #fff3cd; 
                    border: 1px solid #ffeaa7; 
                    padding: 1rem; 
                    border-radius: 8px; 
                    margin: 1.5rem 0;
                }
                .footer { 
                    background: #f8f9fa; 
                    padding: 2rem; 
                    text-align: center; 
                    font-size: 0.9rem; 
                    color: #6c757d; 
                    border-top: 1px solid #e9ecef;
                }
                .btn-primary {
                    display: inline-block;
                    background: linear-gradient(135deg, #207d87, #4dd0e1);
                    color: white;
                    padding: 0.75rem 2rem;
                    text-decoration: none;
                    border-radius: 8px;
                    font-weight: 600;
                    margin: 1rem 0;
                }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>ðŸ¥ ASAA Healthcare</h1>
                    <p>Your Appointment is Confirmed!</p>
                </div>
                
                <div class='content'>
                    <h2>Dear " . htmlspecialchars($patient['first_name']) . ",</h2>
                    <p>We're pleased to confirm your medical appointment has been successfully scheduled.</p>
                    
                    <div class='appointment-details'>
                        <h3>ðŸ“… Appointment Details</h3>
                        <div class='detail-row'>
                            <span class='detail-label'>Doctor:</span>
                            <span class='detail-value'>Dr. " . htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']) . "</span>
                        </div>
                        <div class='detail-row'>
                            <span class='detail-label'>Specialization:</span>
                            <span class='detail-value'>" . htmlspecialchars($appointment['specialization_name'] ?? 'General') . "</span>
                        </div>
                        <div class='detail-row'>
                            <span class='detail-label'>Date:</span>
                            <span class='detail-value'>{$appointmentDate}</span>
                        </div>
                        <div class='detail-row'>
                            <span class='detail-label'>Time:</span>
                            <span class='detail-value'>{$appointmentTime}</span>
                        </div>
                        <div class='detail-row'>
                            <span class='detail-label'>Consultation Fee:</span>
                            <span class='detail-value'>LKR {$consultationFee}</span>
                        </div>
                        <div class='detail-row'>
                            <span class='detail-label'>Appointment ID:</span>
                            <span class='detail-value'>#" . htmlspecialchars($appointment['appointment_id']) . "</span>
                        </div>
                    </div>
                    
                    <div class='important-note'>
                        <strong>â° Important Reminders:</strong>
                        <ul>
                            <li>Please arrive <strong>15 minutes before</strong> your scheduled time</li>
                            <li>Bring a valid ID and your payment confirmation</li>
                            <li>If you need to reschedule, please contact us at least 24 hours in advance</li>
                        </ul>
                    </div>
                    
                    <p>If you have any questions or need to make changes to your appointment, please don't hesitate to contact us.</p>
                    
                    <p><strong>Thank you for choosing ASAA Healthcare!</strong></p>
                </div>
                
                <div class='footer'>
                    <p><strong>ASAA Healthcare</strong></p>
                    <p>ðŸ“§ Email: info@asaahealthcare.com | ðŸ“ž Phone: +94 11 123 4567</p>
                    <p>ðŸ¥ Address: No. 123, Healthcare Street, Colombo 03, Sri Lanka</p>
                    <p><small>This is an automated email. Please do not reply directly to this message.</small></p>
                </div>
            </div>
        </body>
        </html>
        ";
    }

    /**
     * FIXED: Get appointment reminder email template
     */
    private function getReminderEmailTemplate($appointment, $patient, $doctor)
    {
        $appointmentDate = date('l, F j, Y', strtotime($appointment['appointment_date']));
        $appointmentTime = date('g:i A', strtotime($appointment['time_slot']));

        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <style>
                body { 
                    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
                    line-height: 1.6; 
                    color: #333; 
                    margin: 0; 
                    padding: 0; 
                    background-color: #f8f9fa;
                }
                .container { 
                    max-width: 600px; 
                    margin: 0 auto; 
                    background: white; 
                    border-radius: 12px; 
                    overflow: hidden; 
                    box-shadow: 0 4px 20px rgba(255, 193, 7, 0.1);
                }
                .header { 
                    background: linear-gradient(135deg, #ffc107, #ffca28); 
                    color: #212529; 
                    padding: 2.5rem 2rem; 
                    text-align: center; 
                }
                .content { 
                    padding: 2rem; 
                }
                .reminder-box { 
                    background: linear-gradient(135deg, #fff3cd, #ffeaa7); 
                    border: 2px solid #ffc107; 
                    padding: 2rem; 
                    border-radius: 12px; 
                    margin: 1.5rem 0; 
                    text-align: center;
                }
                .appointment-info { 
                    background: #f0f8ff; 
                    padding: 1.5rem; 
                    border-radius: 8px; 
                    margin: 1rem 0;
                }
                .footer { 
                    background: #f8f9fa; 
                    padding: 2rem; 
                    text-align: center; 
                    font-size: 0.9rem; 
                    color: #6c757d;
                }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>â° Appointment Reminder</h1>
                    <p>ASAA Healthcare</p>
                </div>
                
                <div class='content'>
                    <h2>Hello " . htmlspecialchars($patient['first_name']) . ",</h2>
                    
                    <div class='reminder-box'>
                        <h3>ðŸ”” Your appointment is tomorrow!</h3>
                        <p>Don't forget your scheduled consultation at ASAA Healthcare.</p>
                    </div>
                    
                    <div class='appointment-info'>
                        <h4>ðŸ“‹ Appointment Details:</h4>
                        <p><strong>Doctor:</strong> Dr. " . htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']) . "</p>
                        <p><strong>Date:</strong> {$appointmentDate}</p>
                        <p><strong>Time:</strong> {$appointmentTime}</p>
                        <p><strong>Appointment ID:</strong> #" . htmlspecialchars($appointment['appointment_id']) . "</p>
                    </div>
                    
                    <p><strong>ðŸ“ Preparation Checklist:</strong></p>
                    <ul>
                        <li>âœ… Arrive 15 minutes early</li>
                        <li>âœ… Bring valid identification</li>
                        <li>âœ… Bring payment confirmation</li>
                        <li>âœ… List any current medications</li>
                        <li>âœ… Prepare questions for your doctor</li>
                    </ul>
                    
                    <p>We look forward to seeing you tomorrow!</p>
                </div>
                
                <div class='footer'>
                    <p><strong>ASAA Healthcare</strong></p>
                    <p>ðŸ“ž +94 11 123 4567 | ðŸ“§ info@asaahealthcare.com</p>
                </div>
            </div>
        </body>
        </html>
        ";
    }

    /**
     * FIXED: Get appointment cancellation email template
     */
    private function getCancellationEmailTemplate($appointment, $patient, $doctor, $reason = '')
    {
        $appointmentDate = date('l, F j, Y', strtotime($appointment['appointment_date']));
        $appointmentTime = date('g:i A', strtotime($appointment['time_slot']));

        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { 
                    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
                    line-height: 1.6; 
                    color: #333; 
                    background-color: #f8f9fa;
                }
                .container { 
                    max-width: 600px; 
                    margin: 0 auto; 
                    background: white; 
                    border-radius: 12px; 
                    overflow: hidden; 
                    box-shadow: 0 4px 20px rgba(220, 53, 69, 0.1);
                }
                .header { 
                    background: linear-gradient(135deg, #dc3545, #c82333); 
                    color: white; 
                    padding: 2.5rem 2rem; 
                    text-align: center; 
                }
                .content { 
                    padding: 2rem; 
                }
                .cancellation-notice { 
                    background: #f8d7da; 
                    border: 1px solid #dc3545; 
                    padding: 1.5rem; 
                    border-radius: 8px; 
                    margin: 1.5rem 0;
                }
                .footer { 
                    background: #f8f9fa; 
                    padding: 2rem; 
                    text-align: center; 
                    font-size: 0.9rem; 
                    color: #6c757d;
                }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>Appointment Cancelled</h1>
                    <p>ASAA Healthcare</p>
                </div>
                
                <div class='content'>
                    <h2>Dear " . htmlspecialchars($patient['first_name']) . ",</h2>
                    
                    <div class='cancellation-notice'>
                        <h4>Your appointment has been cancelled</h4>
                        <p><strong>Patient:</strong> Dr. " . htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) . "</p>
                        <p><strong>Date:</strong> {$appointmentDate}</p>
                        <p><strong>Time:</strong> {$appointmentTime}</p>" .
            ($reason ? "<p><strong>Reason:</strong> " . htmlspecialchars($reason) . "</p>" : "") . "
                    </div>
                    
                    <p>You have cancelled your appointment. If you would like to reschedule, please contact us or book a new appointment online.</p>
                    
                    <p>Thank you for your understanding.</p>
                </div>
                
                <div class='footer'>
                    <p><strong>ASAA Healthcare</strong></p>
                    <p>+94 11 123 4567 | info@asaahealthcare.com</p>
                </div>
            </div>
        </body>
        </html>
        ";
    }

    /**
     * FIXED: Get payment confirmation email template
     */
    private function getPaymentConfirmationTemplate($appointment, $patient, $paymentDetails)
    {
        $appointmentDate = date('l, F j, Y', strtotime($appointment['appointment_date']));
        $amount = number_format($paymentDetails['amount'] ?? 0, 2);

        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { 
                    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
                    line-height: 1.6; 
                    color: #333; 
                    background-color: #f8f9fa;
                }
                .container { 
                    max-width: 600px; 
                    margin: 0 auto; 
                    background: white; 
                    border-radius: 12px; 
                    overflow: hidden; 
                    box-shadow: 0 4px 20px rgba(40, 167, 69, 0.1);
                }
                .header { 
                    background: linear-gradient(135deg, #28a745, #20c997); 
                    color: white; 
                    padding: 2.5rem 2rem; 
                    text-align: center; 
                }
                .content { 
                    padding: 2rem; 
                }
                .payment-summary { 
                    background: #d4edda; 
                    border: 1px solid #28a745; 
                    padding: 1.5rem; 
                    border-radius: 8px; 
                    margin: 1.5rem 0;
                }
                .footer { 
                    background: #f8f9fa; 
                    padding: 2rem; 
                    text-align: center; 
                    font-size: 0.9rem; 
                    color: #6c757d;
                }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>ðŸ’³ Payment Confirmed</h1>
                    <p>ASAA Healthcare</p>
                </div>
                
                <div class='content'>
                    <h2>Dear " . htmlspecialchars($patient['first_name']) . ",</h2>
                    
                    <p>Your payment has been successfully processed!</p>
                    
                    <div class='payment-summary'>
                        <h4>ðŸ’° Payment Details</h4>
                        <p><strong>Amount:</strong> LKR {$amount}</p>
                        <p><strong>Payment Method:</strong> " . htmlspecialchars($paymentDetails['method'] ?? 'PayHere') . "</p>
                        <p><strong>Transaction ID:</strong> " . htmlspecialchars($paymentDetails['transaction_id'] ?? 'N/A') . "</p>
                        <p><strong>Date:</strong> " . date('F j, Y g:i A') . "</p>
                    </div>
                    
                    <p>Your appointment on {$appointmentDate} is now fully confirmed.</p>
                    
                    <p>Thank you for choosing ASAA Healthcare!</p>
                </div>
                
                <div class='footer'>
                    <p><strong>ASAA Healthcare</strong></p>
                    <p>ðŸ“ž +94 11 123 4567 | ðŸ“§ info@asaahealthcare.com</p>
                </div>
            </div>
        </body>
        </html>
        ";
    }



    /**
     * Send bulk notification emails
     */
    public function sendBulkNotification($recipients, $subject, $message)
    {
        $results = [];

        foreach ($recipients as $recipient) {
            $results[$recipient] = $this->sendEmail($recipient, $subject, $message);
        }

        return $results;
    }

    /**
     * Test email configuration
     */
    public function testEmailConfiguration($testEmail = null)
    {
        $testRecipient = $testEmail ?? $this->fromEmail;
        $subject = 'ASAA Healthcare - Email Test';
        $message = $this->getTestEmailTemplate();

        return $this->sendEmail($testRecipient, $subject, $message);
    }

    /**
     * Get test email template
     */
    private function getTestEmailTemplate()
    {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .header { background: linear-gradient(135deg, #207d87, #4dd0e1); color: white; padding: 2rem; text-align: center; }
                .content { padding: 2rem; }
            </style>
        </head>
        <body>
            <div class='header'>
                <h1>ðŸ¥ ASAA Healthcare</h1>
                <p>Email Configuration Test</p>
            </div>
            <div class='content'>
                <h2>Email System Working!</h2>
                <p>This is a test email to verify that the ASAA Healthcare email system is working correctly.</p>
                <p><strong>Timestamp:</strong> " . date('Y-m-d H:i:s') . "</p>
                <p>If you receive this email, the email configuration is successful.</p>
            </div>
        </body>
        </html>
        ";
    }

    /**
     * ADD THESE METHODS TO YOUR EXISTING EmailService.php CLASS
     * (Add them inside the EmailService class, after your existing methods)
     */

    /**
     * Send cash payment instructions email
     * @param array $appointment Appointment details
     * @return bool Success status
     */
    public static function sendCashPaymentInstructions($appointment)
    {
        try {
            if (empty($appointment['patient_email'])) {
                return false;
            }

            $clinicName = SettingsManager::getClinicName();
            $clinicPhone = SettingsManager::getClinicPhone();

            $appointmentDate = new DateTime($appointment['appointment_date']);
            $timeSlot = new DateTime($appointment['time_slot']);

            $subject = "Payment Instructions - Appointment with " . $appointment['doctor_name'];

            $body = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <div style='background: linear-gradient(135deg, #28a745, #20c997); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0;'>
                <h1 style='margin: 0; font-size: 28px;'>ðŸ’° Cash Payment Instructions</h1>
                <p style='margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;'>$clinicName</p>
            </div>
            
            <div style='background: #ffffff; padding: 30px; border: 1px solid #dee2e6; border-radius: 0 0 10px 10px;'>
                <div style='background: #d4edda; border: 1px solid #c3e6cb; border-radius: 8px; padding: 20px; margin-bottom: 30px;'>
                    <h3 style='color: #155724; margin: 0 0 15px 0;'>âœ… Your Appointment is Booked!</h3>
                    <p style='color: #155724; margin: 0;'>Please complete your payment at the clinic before your appointment.</p>
                </div>
                
                <h2 style='color: #28a745; border-bottom: 2px solid #28a745; padding-bottom: 10px;'>ðŸ“‹ Appointment Details</h2>
                <table style='width: 100%; border-collapse: collapse; margin-bottom: 30px;'>
                    <tr style='background: #f8f9fa;'>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Doctor:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6;'>" . htmlspecialchars($appointment['doctor_name']) . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Specialization:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6;'>" . htmlspecialchars($appointment['specialization_name']) . "</td>
                    </tr>
                    <tr style='background: #f8f9fa;'>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Date:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6;'>" . $appointmentDate->format('l, F j, Y') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold;'>Time:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6;'>" . $timeSlot->format('h:i A') . "</td>
                    </tr>
                    <tr style='background: #fff3cd; border: 2px solid #ffeaa7;'>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold; color: #856404;'>Total Amount:</td>
                        <td style='padding: 12px; border: 1px solid #dee2e6; font-weight: bold; color: #856404; font-size: 18px;'>Rs. " . number_format($appointment['total_amount'], 2) . "</td>
                    </tr>
                </table>
                
                <h2 style='color: #dc3545; border-bottom: 2px solid #dc3545; padding-bottom: 10px;'>âš ï¸ Important Payment Instructions</h2>
                <div style='background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 8px; padding: 20px; margin-bottom: 30px;'>
                    <ul style='margin: 0; padding-left: 20px; color: #721c24;'>
                        <li style='margin-bottom: 10px;'><strong>Arrive 30 minutes early</strong> to complete payment</li>
                        <li style='margin-bottom: 10px;'>Bring exact amount: <strong>Rs. " . number_format($appointment['total_amount'], 2) . "</strong></li>
                        <li style='margin-bottom: 10px;'>Payment must be completed before seeing the doctor</li>
                        <li style='margin-bottom: 10px;'>Bring a valid ID for verification</li>
                        <li>Receipt will be provided after payment</li>
                    </ul>
                </div>
                
                <h2 style='color: #007bff; border-bottom: 2px solid #007bff; padding-bottom: 10px;'>ðŸ“ž Contact Information</h2>
                <p style='margin-bottom: 5px;'><strong>Phone:</strong> $clinicPhone</p>
                <p style='margin-bottom: 20px;'><strong>For questions or to reschedule, please call us.</strong></p>
                
                <div style='background: #e9ecef; border-radius: 8px; padding: 20px; text-align: center; margin-top: 30px;'>
                    <p style='margin: 0; color: #6c757d; font-style: italic;'>Thank you for choosing $clinicName for your healthcare needs!</p>
                </div>
            </div>
        </div>";

            $result = self::sendEmail($appointment['patient_email'], $subject, $body);

            if ($result) {
                self::logEmail($appointment['patient_email'], $subject, 'SENT', null, $appointment['appointment_id']);
            } else {
                self::logEmail($appointment['patient_email'], $subject, 'FAILED', 'Email sending failed', $appointment['appointment_id']);
            }

            return $result;
        } catch (Exception $e) {
            error_log("Error sending cash payment instructions: " . $e->getMessage());
            self::logEmail($appointment['patient_email'] ?? 'unknown', 'Cash Payment Instructions', 'FAILED', $e->getMessage());
            return false;
        }
    }



    public static function sendBookingConfirmationEmail($appointmentId, $paymentMethod)
    {
        global $db;
        // Get appointment, patient, doctor, payment details
        $stmt = $db->prepare("
        SELECT a.appointment_date, a.time_slot, a.status, a.clinic_fee,
       u.email AS patient_email, u.first_name AS patient_first, u.last_name AS patient_last,
       d.first_name AS doctor_first, d.last_name AS doctor_last,
       p.amount, p.payment_method,
       dd.consultation_fee,
       (a.clinic_fee + dd.consultation_fee) AS total_amount
FROM appointments a
JOIN users u ON a.patient_id = u.user_id
JOIN users d ON a.doctor_id = d.user_id
JOIN doctor_details dd ON a.doctor_id = dd.user_id
LEFT JOIN payments p ON a.appointment_id = p.appointment_id
WHERE a.appointment_id = ?
        ");

        $stmt->execute([$appointmentId]);
        $details = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$details) return false;

         $amount = !empty($details['amount'])
            ? $details['amount']
            : $details['total_amount'];

        $subject = "Your Appointment is Under Review - ASAA Healthcare";
        $body = "Dear " . htmlspecialchars($details['patient_first']) . ",<br><br>"
            . "Thank you for booking your appointment.<br>"
            . "Your appointment is currently under review by our staff and will be accepted soon. Please monitor your email or dashboard for confirmation.<br>"
            . "Appointment Date: <b>" . htmlspecialchars($details['appointment_date']) . "</b><br>"
            . "Time Slot: <b>" . htmlspecialchars($details['time_slot']) . "</b><br>"
            . "Doctor: <b>Dr. " . htmlspecialchars($details['doctor_first']) . " " . htmlspecialchars($details['doctor_last']) . "</b><br>"
            . "Amount: <b>LKR " . number_format($amount, 2) . "</b><br>"
            . "Payment Method: <b>" . htmlspecialchars($paymentMethod) . "</b><br><br>"
            . "Best regards,<br>ASAA Healthcare";

        // Use your internal PHPMailer wrapper here
        return self::sendMail($details['patient_email'], $subject, $body);
    }

    public static function sendCancellationRequestEmail($appointmentId)
    {
        global $db;
        // Get appointment, patient, doctor, payment details
        $stmt = $db->prepare("
            SELECT a.appointment_date, a.time_slot, a.status, u.first_name AS patient_first, u.last_name AS patient_last,
                   d.first_name AS doctor_first, d.last_name AS doctor_last,
                   p.amount
            FROM appointments a
            JOIN users u ON a.patient_id = u.user_id
            JOIN users d ON a.doctor_id = d.user_id
            JOIN payments p ON a.appointment_id = p.appointment_id
            WHERE a.appointment_id = ?
        ");
        $stmt->execute([$appointmentId]);
        $details = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$details) return false;

        // Set staff/admin email
        $adminEmail = 'admin@asaahealthcare.com'; // Change to your real admin/staff email

        $subject = "Cancellation/Refund Request: Patient " . $details['patient_first'];
        $body = "Dear Admin/Staff,<br><br>"
            . "A cancellation and refund request has been submitted by " . htmlspecialchars($details['patient_first']) . " " . htmlspecialchars($details['patient_last']) . ".<br>"
            . "Appointment Date: <b>" . htmlspecialchars($details['appointment_date']) . "</b><br>"
            . "Time Slot: <b>" . htmlspecialchars($details['time_slot']) . "</b><br>"
            . "Doctor: <b>Dr. " . htmlspecialchars($details['doctor_first']) . " " . htmlspecialchars($details['doctor_last']) . "</b><br>"
            . "Amount to Refund: <b>LKR " . number_format($details['amount'], 2) . "</b><br><br>"
            . "Please review and process this request in the admin dashboard.<br><br>ASAA Healthcare System";

        return self::sendMail($adminEmail, $subject, $body);
    }

    public static function sendRefundApprovedEmail($appointmentId)
    {
        global $db;
        $stmt = $db->prepare("
            SELECT a.appointment_date, a.time_slot, u.email AS patient_email, u.first_name AS patient_first, u.last_name AS patient_last,
                   d.first_name AS doctor_first, d.last_name AS doctor_last, p.amount, p.refund_reference
            FROM appointments a
            JOIN users u ON a.patient_id = u.user_id
            JOIN users d ON a.doctor_id = d.user_id
            JOIN payments p ON a.appointment_id = p.appointment_id
            WHERE a.appointment_id = ?
        ");
        $stmt->execute([$appointmentId]);
        $details = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$details) return false;

        $subject = "Your Refund Has Been Processed - ASAA Healthcare";
        $body = "Dear " . htmlspecialchars($details['patient_first']) . ",<br><br>"
            . "Your cancellation and refund request for the following appointment has been processed.<br>"
            . "Appointment Date: <b>" . htmlspecialchars($details['appointment_date']) . "</b><br>"
            . "Time Slot: <b>" . htmlspecialchars($details['time_slot']) . "</b><br>"
            . "Doctor: <b>Dr. " . htmlspecialchars($details['doctor_first']) . " " . htmlspecialchars($details['doctor_last']) . "</b><br>"
            . "Refunded Amount: <b>LKR " . number_format($details['amount'], 2) . "</b><br>"
            . "Refund Reference: <b>" . htmlspecialchars($details['refund_reference']) . "</b><br><br>"
            . "Thank you,<br>ASAA Healthcare Finance Team";

        return self::sendMail($details['patient_email'], $subject, $body);
    }


    /**
     * Enhanced email logging with appointment reference
     * @param string $email Recipient email
     * @param string $subject Email subject
     * @param string $status Email status (SENT, FAILED, PENDING)
     * @param string $error Error message if failed
     * @param int $appointmentId Related appointment ID
     * @return bool Success status
     */
    private static function logEmail($email, $subject, $status, $error = null, $appointmentId = null)
    {
        try {
            global $db;

            $stmt = $db->prepare("
            INSERT INTO email_logs (recipient_email, subject, status, sent_at, error_message, appointment_id, created_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");

            $sentAt = ($status === 'SENT') ? date('Y-m-d H:i:s') : null;

            return $stmt->execute([
                $email,
                $subject,
                $status,
                $sentAt,
                $error,
                $appointmentId
            ]);
        } catch (Exception $e) {
            error_log("Error logging email: " . $e->getMessage());
            return false;
        }
    }
}
