<?php

/**
 * create_user.php - FINAL CORRECTED VERSION with DOCTOR DETAIL INSERT
 * * User Creation Form Handler
 * Location: C:\xampp\htdocs\asaa_healthcare\public\admin\users\create_user.php
 */

session_start();
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/database.php';

// Create DB connection if not already in config.php
if (!isset($db)) {
    try {
        $database = new Database();
        $db = $database->getConnection();
    } catch (Exception $e) {
        error_log("Database connection error: " . $e->getMessage());
        http_response_code(500);
        header('Content-Type: application/json');
        die(json_encode(['success' => false, 'message' => 'Database connection failed.']));
    }
}


// Debug: Log all errors to file for troubleshooting
error_log("=== CREATE_USER.PHP CALLED ===");
error_log("REQUEST METHOD: " . $_SERVER['REQUEST_METHOD']);
error_log("SESSION USER ID: " . ($_SESSION['user_id'] ?? 'NOT SET'));
error_log("SESSION USER ROLE: " . ($_SESSION['user_role'] ?? 'NOT SET'));
error_log("FILE PATH: " . __FILE__);

// ✅ Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    error_log("❌ ERROR: No user_id in session - user not logged in");
    http_response_code(403);
    header('Content-Type: application/json');
    die(json_encode(['success' => false, 'message' => 'Not logged in']));
}

// ✅ Check admin authorization (use your exact session variable name)
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    error_log("❌ ERROR: User is not admin. user_role: " . ($_SESSION['user_role'] ?? 'NOT SET'));
    http_response_code(403);
    header('Content-Type: application/json');
    die(json_encode(['success' => false, 'message' => 'Admin access required. Your role: ' . ($_SESSION['user_role'] ?? 'NOT SET')]));
}

error_log("✓ Admin authorization passed");

$response = ['success' => false, 'message' => ''];

// ✅ Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_user'])) {
    try {
        error_log("Processing user creation...");

        // CSRF Token Validation
        if (!isset($_POST['csrf_token'])) {
            throw new Exception('Missing CSRF token');
        }

        if (!validateCSRFToken($_POST['csrf_token'])) {
            error_log("❌ ERROR: Invalid CSRF token");
            throw new Exception('Invalid CSRF token');
        }

        error_log("✓ CSRF token validated");

        // --- 1. Basic Input Validation ---
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $mobile = trim($_POST['mobile_number'] ?? '');
        $roleId = (int)($_POST['role_id'] ?? 0);
        $positionId = !empty($_POST['position_id']) ? (int)$_POST['position_id'] : null;

        if (empty($firstName) || empty($lastName) || empty($email) || empty($roleId)) {
            throw new Exception('All required fields must be filled (First Name, Last Name, Email, Role)');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Invalid email address format');
        }
        if ($roleId < 1) {
            throw new Exception('Invalid role selected');
        }
        
        // Check email exists
        $checkQuery = "SELECT user_id FROM users WHERE email = :email AND status != 'DELETED' LIMIT 1";
        $checkStmt = $db->prepare($checkQuery);
        $checkStmt->execute([':email' => strtolower($email)]);
        if ($checkStmt->fetch(PDO::FETCH_ASSOC)) {
            throw new Exception('Email address already registered in system');
        }

        // Get role name from database
        $roleQuery = "SELECT role_name FROM roles WHERE role_id = :role_id LIMIT 1";
        $roleStmt = $db->prepare($roleQuery);
        $roleStmt->execute([':role_id' => $roleId]);
        $role = $roleStmt->fetch(PDO::FETCH_ASSOC);

        if (!$role) {
            throw new Exception('Invalid role selected - role not found in database');
        }
        $roleName = strtolower($role['role_name']);
        error_log("✓ Role found: " . $roleName);

        // --- 2. Doctor-Specific Validation (NEW) ---
        $isDoctor = ($roleName === 'doctor');
        $doctorDetails = [];

        if ($isDoctor) {
            $doctorDetails['specialization_id'] = (int)($_POST['specialization_id'] ?? 0);
            $doctorDetails['consultation_fee'] = trim($_POST['consultation_fee'] ?? '');
            $doctorDetails['experience_years'] = (int)($_POST['experience_years'] ?? 0);
            $doctorDetails['qualifications'] = trim($_POST['qualifications'] ?? '');
            $doctorDetails['bio'] = trim($_POST['bio'] ?? '');

            if (empty($doctorDetails['specialization_id']) || empty($doctorDetails['consultation_fee']) || empty($doctorDetails['experience_years']) || empty($doctorDetails['qualifications'])) {
                 throw new Exception('Doctor details (Specialization, Fee, Experience, Qualifications) are required for the Doctor role.');
            }
            if (!is_numeric($doctorDetails['consultation_fee']) || $doctorDetails['consultation_fee'] < 0) {
                 throw new Exception('Consultation Fee must be a valid positive number.');
            }
            if ($doctorDetails['experience_years'] < 0) {
                 throw new Exception('Experience must be a non-negative number.');
            }
            error_log("✓ Doctor details validated");
        }


        // ✅ Generate password using helper function
        require_once __DIR__ . '/../../../utilities/PasswordGenerator.php';
        $passwordGenerator = new PasswordGenerator();
        $plainPassword = $passwordGenerator->generatePassword();
        $hashedPassword = $passwordGenerator->hashPassword($plainPassword);

        // Prepare user data
        $userData = [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => strtolower($email),
            'password_hash' => $hashedPassword,
            'mobile_number' => !empty($mobile) ? $mobile : null,
            'role_id' => $roleId,
            'position_id' => ($roleName === 'staff' && $positionId) ? $positionId : null,
            'created_by' => $_SESSION['user_id'],
            'gender' => $_POST['gender'] ?? null,
            'nic' => $_POST['nic'] ?? null,
            'status' => 'ACTIVE'
        ];

        // --- 3. Database Transaction ---
        try {
            $db->beginTransaction();
            error_log("Transaction started");

            // Insert user into `users` table
            $insertQuery = "INSERT INTO users (
                role_id, first_name, last_name, email, password_hash, 
                mobile_number, nic, gender, status, created_by, position_id
            ) VALUES (
                :role_id, :first_name, :last_name, :email, :password_hash,
                :mobile_number, :nic, :gender, :status, :created_by, :position_id
            )";

            $insertStmt = $db->prepare($insertQuery);
            $inserted = $insertStmt->execute([
                ':role_id' => $userData['role_id'],
                ':first_name' => $userData['first_name'],
                ':last_name' => $userData['last_name'],
                ':email' => $userData['email'],
                ':password_hash' => $userData['password_hash'],
                ':mobile_number' => $userData['mobile_number'],
                ':nic' => $userData['nic'],
                ':gender' => $userData['gender'],
                ':status' => $userData['status'],
                ':created_by' => $userData['created_by'],
                ':position_id' => $userData['position_id']
            ]);

            if (!$inserted) {
                throw new Exception('Failed to insert user into users table');
            }

            $userId = $db->lastInsertId();
            error_log("✓ User created with ID: " . $userId);

            // ** NEW: Insert doctor details into `doctor_details` table **
            if ($isDoctor) {
                $doctorInsertQuery = "INSERT INTO doctor_details (
                    user_id, specialization_id, consultation_fee, experience_years, 
                    qualifications, bio
                ) VALUES (
                    :user_id, :specialization_id, :consultation_fee, :experience_years, 
                    :qualifications, :bio
                )";
                $doctorInsertStmt = $db->prepare($doctorInsertQuery);
                $doctorInserted = $doctorInsertStmt->execute([
                    ':user_id' => $userId,
                    ':specialization_id' => $doctorDetails['specialization_id'],
                    ':consultation_fee' => $doctorDetails['consultation_fee'],
                    ':experience_years' => $doctorDetails['experience_years'],
                    ':qualifications' => $doctorDetails['qualifications'],
                    ':bio' => $doctorDetails['bio'] ?: null
                ]);

                if (!$doctorInserted) {
                    throw new Exception('Failed to insert doctor details.');
                }
                error_log("✓ Doctor details inserted successfully.");
            }

            // Create user profile (optional but recommended)
            try {
                $profileQuery = "INSERT INTO user_profiles (user_id, created_at, updated_at) 
                               VALUES (:user_id, NOW(), NOW())";
                $profileStmt = $db->prepare($profileQuery);
                $profileStmt->execute([':user_id' => $userId]);
                error_log("✓ User profile created");
            } catch (Exception $e) {
                error_log("⚠ Profile creation warning: " . $e->getMessage());
            }

            // Log to audit_trail (optional but recommended)
            try {
                $auditQuery = "INSERT INTO audit_trail (user_id, action, table_name, record_id, new_values, created_at) 
                             VALUES (:user_id, :action, :table_name, :record_id, :new_values, NOW())";
                $auditStmt = $db->prepare($auditQuery);
                $auditData = ['email' => $userData['email'], 'role_id' => $roleId];
                if ($isDoctor) {
                    $auditData['doctor_details'] = $doctorDetails;
                }

                $auditStmt->execute([
                    ':user_id' => $_SESSION['user_id'],
                    ':action' => 'USER_CREATE',
                    ':table_name' => 'users',
                    ':record_id' => $userId,
                    ':new_values' => json_encode($auditData)
                ]);
                error_log("✓ Audit trail recorded");
            } catch (Exception $e) {
                error_log("⚠ Audit trail warning: " . $e->getMessage());
            }

            $db->commit();
            error_log("✓ Transaction committed");

            // Store credentials in SESSION for display (ONE TIME ONLY)
            $_SESSION['new_user_credentials'] = [
                'user_id' => $userId,
                'email' => $userData['email'],
                'password' => $plainPassword,  // Plain text for display ONLY
                'name' => $firstName . ' ' . $lastName,
                'role' => ucfirst($roleName),
                'created_at' => date('Y-m-d H:i:s')
            ];

            $response = [
                'success' => true,
                'message' => 'User created successfully!',
                'user_id' => $userId,
                'show_credentials_modal' => true
            ];

            error_log("✓✓✓ SUCCESS: User creation complete ✓✓✓");

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("❌ TRANSACTION ERROR: " . $e->getMessage());
            $response = [
                'success' => false,
                'message' => 'Database Transaction Error: ' . $e->getMessage()
            ];
        }

    } catch (Exception $e) {
        error_log("❌ USER CREATION ERROR: " . $e->getMessage());
        $response = [
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ];
    }
}

// ✅ Handle credentials display request (Unchanged)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_credentials') {
    error_log("Getting credentials from session");
    
    if (isset($_SESSION['new_user_credentials'])) {
        $response = [
            'success' => true,
            'credentials' => $_SESSION['new_user_credentials']
        ];
        error_log("✓ Credentials retrieved");
    } else {
        $response = [
            'success' => false,
            'message' => 'No credentials available (session expired or already viewed)'
        ];
        error_log("⚠ No credentials in session");
    }
}

// ✅ Handle credentials clear (after modal closes) (Unchanged)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'clear_credentials') {
    error_log("Clearing credentials from session");
    
    // Remove credentials from SESSION (IMPORTANT: One-time display)
    unset($_SESSION['new_user_credentials']);
    
    $response = ['success' => true, 'message' => 'Credentials cleared from session'];
    error_log("✓ Credentials cleared");
}

// ✅ Return JSON response
header('Content-Type: application/json');
echo json_encode($response);
error_log("Response sent: " . json_encode($response) . "\n\n");
?>