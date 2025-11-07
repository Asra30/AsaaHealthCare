<?php
/**
 * create_backup.php
 * Location: api/create_backup.php
 */

header('Content-Type: application/json');
session_start();
require_once(__DIR__ . '/../../config/config.php');
require_once(__DIR__ . '/../../config/database.php');

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Admin access required']));
}

try {
    // 1. Define the full path to mysqldump.exe
    // IMPORTANT: Change this path if your XAMPP installation is different!
    // We use forward slashes for cross-platform compatibility, though backslashes may also work.
    $mysqldumpPath = 'C:/xampp/mysql/bin/mysqldump.exe';

    // 2. Add DB constants (assuming they are defined in config.php)
    // If not, you may need to define them here like in the previous answer.

    // Create backups directory if not exists
    $backupDir = __DIR__ . '/../../backups';
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0755, true);
    }

    // Generate filename
    $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
    $filepath = $backupDir . '/' . $filename;

    // Build mysqldump command, using the ABSOLUTE path
    $command = sprintf(
        '%s --user=%s --password=%s --host=%s %s > %s',
        escapeshellarg($mysqldumpPath), // Use the full path here
        escapeshellarg(DB_USER),
        escapeshellarg(DB_PASSWORD),
        escapeshellarg(DB_HOST),
        escapeshellarg(DB_NAME),
        escapeshellarg($filepath)
    );
    
    // NOTE: On Windows, use 'start /B' to prevent the command prompt window from flashing
    // $command = 'start /B ' . $command; 
    
    // Execute backup
    $output = shell_exec($command . ' 2>&1');
    
    // Optional: Log output for debugging if file creation failed
    // file_put_contents($backupDir . '/debug.log', "Command: " . $command . "\nOutput: " . $output);


    if (file_exists($filepath) && filesize($filepath) > 0) {
        echo json_encode([
            'success' => true,
            'message' => 'Backup created successfully',
            'file' => $filename,
            'size' => filesize($filepath),
            'path' => $filepath
        ]);
    } else {
        // If file creation fails, include the shell output in the error message for diagnosis
        $errorMessage = 'Backup file not created or is empty. mysqldump output: ' . $output;
        throw new Exception($errorMessage);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>