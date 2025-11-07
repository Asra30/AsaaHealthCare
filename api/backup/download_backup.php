<?php
/**
 * download_backup.php
 * Location: /public/api/download_backup.php
 */

session_start();
require_once(__DIR__ . '/../../config/config.php');
require_once(__DIR__ . '/../../config/database.php');

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    die('Admin access required');
}

$file = $_GET['file'] ?? null;

if (!$file) {
    http_response_code(400);
    die('File not specified');
}

// Prevent directory traversal
$file = basename($file);

$backupDir = __DIR__ . '/../../backups';
$filepath = $backupDir . '/' . $file;

// Verify file exists and is in backup directory
if (!file_exists($filepath) || strpos(realpath($filepath), realpath($backupDir)) !== 0) {
    http_response_code(404);
    die('File not found');
}

// Download file
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Content-Length: ' . filesize($filepath));
header('Pragma: public');
header('Cache-Control: public, must-revalidate');

readfile($filepath);
exit;
?>