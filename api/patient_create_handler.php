<?php
/**
 * api/patient_create_handler.php
 * Backend for creating a new patient account.
 * Receives AJAX POST request from patients-add.php.
 * Securely hashes password and creates user + profile.
 */

session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utilities/PasswordGenerator.php';

// --- Validation and Security ---
$errors = [];

// 1. Check Authentication & Authorization
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    $errors[] = 'Unauthorized access.';
}

// 2. Check CSRF Token
if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
    $errors[] = 'Security token validation failed. Please refresh and try again.';
}

// 3. Get and normalize form data
$first_name     = trim($_POST['first_name'] ?? '');
$last_name      = trim($_POST['last_name'] ?? '');
$email          = strtolower(trim($_POST['email'] ?? ''));
$mobile_number  = trim($_POST['mobile_number'] ?? '');
$plain_password = $_POST['password'] ?? ''; // Password generated on client
$nic            = strtoupper(trim($_POST['nic'] ?? ''));
$gender         = $_POST['gender'] ?? '';

// Profile fields
$date_of_birth   = $_POST['date_of_birth'] ?? '';
$blood_group     = $_POST['blood_group'] ?? '';
$address_line_1  = trim($_POST['address_line_1'] ?? '');
$address_line_2  = trim($_POST['address_line_2'] ?? '');
$city            = trim($_POST['city'] ?? '');
$postal_code     = trim($_POST['postal_code'] ?? '');

// --- Business Logic Validation ---
if (empty($first_name)) $errors[] = 'First name is required';
if (empty($last_name)) $errors[] = 'Last name is required';
if (empty($email)) $errors[] = 'Email is required';
if (empty($nic)) $errors[] = 'NIC (National ID) is required.';
if (empty($mobile_number)) $errors[] = 'Mobile number is required.';
if (empty($plain_password)) $errors[] = 'Password was not generated.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format';
if (strlen($nic) > 12) $errors[] = 'NIC must be 12 characters or fewer.';

if (!empty($errors)) {
    echo json_encode(['success' => false, 'message' => $errors]);
    exit;
}

// --- Database Operations ---
try {
    $database = new Database();
    $db = $database->getConnection();

    // 4. Check for duplicates (Email, NIC, Mobile Number)
    $stmt = $db->prepare("SELECT user_id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        $errors[] = 'This email address is already registered in the system.';
    }

    if (!empty($nic)) {
        $stmt = $db->prepare("SELECT user_id FROM users WHERE nic = ?");
        $stmt->execute([$nic]);
        if ($stmt->fetch()) {
            $errors[] = 'The NIC is already registered to another user.';
        }
    }

    if (!empty($mobile_number)) {
        $stmt = $db->prepare("SELECT user_id FROM users WHERE mobile_number = ?");
        $stmt->execute([$mobile_number]);
        if ($stmt->fetch()) {
            $errors[] = 'The mobile number is already registered to another user.';
        }
    }

    if (!empty($errors)) {
        echo json_encode(['success' => false, 'message' => $errors]);
        exit;
    }

    // 5. Get the 'patient' role_id
    $stmt = $db->prepare("SELECT role_id FROM roles WHERE role_slug = 'patient' LIMIT 1");
    $stmt->execute();
    $role_id = $stmt->fetchColumn();
    if (!$role_id) {
        throw new Exception("Critical error: 'patient' role not found in database.");
    }

    // 6. Hash the password
    $hashed_password = PasswordGenerator::hashPassword($plain_password);

    // 7. Start Transaction
    $db->beginTransaction();

    // 8. Insert into 'users' table
    $userQuery = "INSERT INTO users 
                      (first_name, last_name, email, mobile_number, password_hash, role_id, nic, gender, status, created_by, management_tier, position_id)
                  VALUES 
                      (:first_name, :last_name, :email, :mobile_number, :password_hash, :role_id, :nic, :gender, 'ACTIVE', :created_by, :management_tier, :position_id)";

    $stmt = $db->prepare($userQuery);
    $stmt->execute([
        ':first_name'      => $first_name,
        ':last_name'       => $last_name,
        ':email'           => $email,
        ':mobile_number'   => $mobile_number,
        ':password_hash'   => $hashed_password,
        ':role_id'         => $role_id,
        ':nic'             => $nic,
        ':gender'          => $gender ?: null,
        ':created_by'      => $_SESSION['user_id'],
        ':management_tier' => 0,    // Patients default to tier 0
        ':position_id'     => null  // Patients have no position
    ]);

    $patient_id = $db->lastInsertId();

    // 9. Insert into 'user_profiles' table
    $profileQuery = "INSERT INTO user_profiles 
                          (user_id, date_of_birth, blood_group, address_line_1, address_line_2, city, postal_code)
                     VALUES 
                          (:user_id, :dob, :blood, :addr1, :addr2, :city, :postal)";

    $stmt = $db->prepare($profileQuery);
    $stmt->execute([
        ':user_id' => $patient_id,
        ':dob'     => !empty($date_of_birth) ? $date_of_birth : null,
        ':blood'   => !empty($blood_group) ? $blood_group : null,
        ':addr1'   => $address_line_1 ?: null,
        ':addr2'   => $address_line_2 ?: null,
        ':city'    => $city ?: null,
        ':postal'  => $postal_code ?: null
    ]);

    // 10. Commit Transaction
    $db->commit();

    // 11. Send Success Response
    echo json_encode([
        'success' => true,
        'message' => 'Patient account created successfully!',
        'user_id' => $patient_id
    ]);
} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    $message = 'An unexpected database error occurred.';

    if ($e->getCode() === '23000') {
        // Show exact duplicate entry info for clarity
        $message = 'Duplicate entry detected: ' . $e->getMessage();
    }

    error_log("Patient Create PDO Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log("Patient Create Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}
?>