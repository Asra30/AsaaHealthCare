<?php
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

try {
    if (!isset($_GET['id']) || empty($_GET['id'])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Doctor ID is required'
        ]);
        exit;
    }

    $doctorId = intval($_GET['id']);

    // Create DB connection
    $db = new Database();
    $pdo = $db->getConnection();

    $query = "SELECT 
                u.user_id,
                u.first_name,
                u.last_name,
                u.email,
                u.mobile_number AS phone,
                dd.specialization_id,
                s.specialization_name,
                dd.qualifications,
                dd.experience_years AS experience,
                dd.bio
              FROM users u
              JOIN roles r ON u.role_id = r.role_id
              LEFT JOIN doctor_details dd ON u.user_id = dd.user_id
              LEFT JOIN specializations s ON dd.specialization_id = s.specialization_id
              WHERE u.user_id = :id
                AND r.role_slug = 'doctor'";

    $stmt = $pdo->prepare($query);
    $stmt->execute(['id' => $doctorId]);
    $doctor = $stmt->fetch();

    if (!$doctor) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Doctor not found'
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'user_id' => (int)$doctor['user_id'],
            'first_name' => $doctor['first_name'] ?: '',
            'last_name' => $doctor['last_name'] ?: '',
            'email' => $doctor['email'] ?: '',
            'phone' => $doctor['phone'] ?: '',
            'specialization_id' => $doctor['specialization_id'],
            'specialization_name' => $doctor['specialization_name'] ?: 'General Practitioner',
            'qualifications' => $doctor['qualifications'] ?: '',
            'experience' => (int)($doctor['experience'] ?: 0),
            'bio' => $doctor['bio'] ?: ''
        ]
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error fetching doctor profile: ' . $e->getMessage()
    ]);
}