<?php
require_once '../services/AppointmentService.php';
require_once '../services/PaymentService.php';
$now = date('Y-m-d H:i:s');
// Auto-cancel cards past payment_deadline
$stmt = $db->prepare("UPDATE appointments a JOIN payments p ON a.appointment_id=p.appointment_id SET a.status='CANCELLED', p.payment_status='FAILED' WHERE p.payment_status='PENDING' AND p.payment_method='CARD' AND p.payment_deadline < ?");
$stmt->execute([$now]);
// Auto-cancel cash after the slot/grace period
$stmt = $db->prepare("UPDATE appointments a JOIN payments p ON a.appointment_id=p.appointment_id SET a.status='CANCELLED', p.payment_status='FAILED' WHERE p.payment_status='PENDING' AND p.payment_method='CASH' AND p.payment_deadline < ?");
$stmt->execute([$now]);
?>
