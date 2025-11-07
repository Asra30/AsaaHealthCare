<?php
/**
 * generate_password.php
 * * API endpoint to generate and update user password
 * Location: /public/api/generate_password.php
 */

session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../utilities/PasswordGenerator.php';

header('Content-Type: application/json');

// Security checks
if ($_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Unauthorized']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['success' => false, 'message' => 'Method not allowed']));
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

// 1. UPDATED CHECK: Ensure both user_id AND the client-generated password are set
if (!isset($input['user_id'], $input['password'])) {
    http_response_code(400);
    die(json_encode(['success' => false, 'message' => 'User ID and password required']));
}

$user_id = (int)$input['user_id'];
// 2. NEW: Capture the plain-text password sent from the client
$plainTextPassword = $input['password']; 

if ($user_id <= 0 || empty($plainTextPassword)) {
    http_response_code(400);
    die(json_encode(['success' => false, 'message' => 'Invalid user ID or empty password']));
}

try {
    $database = new Database();
    $db = $database->getConnection();

    // 3. CORRECTED LOGIC: Hash the password received from the client
    $hashedPassword = PasswordGenerator::hashPassword($plainTextPassword);

    // Update password in database
    $updateQuery = "UPDATE users SET password_hash = :password_hash, updated_at = NOW() WHERE user_id = :user_id";
    $updateStmt = $db->prepare($updateQuery);
    $updateStmt->execute([
        ':password_hash' => $hashedPassword,
        ':user_id' => $user_id
    ]);

    if ($updateStmt->rowCount() === 0) {
        http_response_code(404);
        die(json_encode(['success' => false, 'message' => 'User not found']));
    }

    // 4. Clear the plain-text password from memory
    PasswordGenerator::clearPassword($plainTextPassword);

    // Note: The JS already has the correct password, we just confirm success.
    echo json_encode([
        'success' => true,
        'message' => 'Password updated successfully',
        // We no longer return the password, as the JS already displays the one it generated.
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
?>