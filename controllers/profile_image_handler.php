<?php
require_once __DIR__ . '/../config/config.php';

// Check if user is logged in
requireLogin();

class ProfileImageHandler
{
    private $uploadDir;
    private $allowedTypes;
    private $maxFileSize;

    public function __construct()
    {
        $this->uploadDir = dirname(__DIR__) . '/uploads/profile_images/';
        $this->allowedTypes = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $this->maxFileSize = 5 * 1024 * 1024; // 5MB

        // Create upload directory if it doesn't exist
        if (!file_exists($this->uploadDir)) {
            mkdir($this->uploadDir, 0777, true);
        }
    }

    public function uploadImage($file, $userId)
    {
        try {
            // Validate file upload
            $validation = $this->validateFile($file);
            if (!$validation['success']) {
                return $validation;
            }

            // Generate unique filename
            $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $fileName = 'profile_' . $userId . '_' . time() . '.' . $fileExtension;
            $filePath = $this->uploadDir . $fileName;

            // Delete old profile image if exists
            $this->deleteOldImage($userId);

            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $filePath)) {
                // Resize and optimize image
                $this->processImage($filePath, $fileExtension);

                // Update database
                $relativePath = 'uploads/profile_images/' . $fileName;
                $updateResult = $this->updateDatabase($userId, $relativePath);

                if ($updateResult) {
                    return [
                        'success' => true,
                        'message' => 'Profile image uploaded successfully',
                        'image_path' => $relativePath
                    ];
                } else {
                    // Delete uploaded file if database update fails
                    unlink($filePath);
                    return [
                        'success' => false,
                        'message' => 'Failed to update database'
                    ];
                }
            } else {
                return [
                    'success' => false,
                    'message' => 'Failed to upload file'
                ];
            }
        } catch (Exception $e) {
            error_log("Profile image upload error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Upload failed: ' . $e->getMessage()
            ];
        }
    }

    private function validateFile($file)
    {
        // Check if file was uploaded
        if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
            return ['success' => false, 'message' => 'No file selected'];
        }

        // Check for upload errors
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors = [
                UPLOAD_ERR_INI_SIZE => 'File too large (server limit)',
                UPLOAD_ERR_FORM_SIZE => 'File too large (form limit)',
                UPLOAD_ERR_PARTIAL => 'File upload incomplete',
                UPLOAD_ERR_NO_FILE => 'No file selected',
                UPLOAD_ERR_NO_TMP_DIR => 'No temporary directory',
                UPLOAD_ERR_CANT_WRITE => 'Cannot write to disk',
                UPLOAD_ERR_EXTENSION => 'File upload stopped by extension'
            ];

            $message = $errors[$file['error']] ?? 'Unknown upload error';
            return ['success' => false, 'message' => $message];
        }

        // Check file size
        if ($file['size'] > $this->maxFileSize) {
            return ['success' => false, 'message' => 'File too large. Maximum size is 5MB'];
        }

        // Check file type
        $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($fileExtension, $this->allowedTypes)) {
            return ['success' => false, 'message' => 'Invalid file type. Allowed: ' . implode(', ', $this->allowedTypes)];
        }

        // Verify it's actually an image
        $imageInfo = getimagesize($file['tmp_name']);
        if (!$imageInfo) {
            return ['success' => false, 'message' => 'Invalid image file'];
        }

        return ['success' => true];
    }

    private function processImage($filePath, $extension)
    {
        try {
            // Create image resource based on type
            switch ($extension) {
                case 'jpg':
                case 'jpeg':
                    $image = imagecreatefromjpeg($filePath);
                    break;
                case 'png':
                    $image = imagecreatefrompng($filePath);
                    break;
                case 'gif':
                    $image = imagecreatefromgif($filePath);
                    break;
                case 'webp':
                    $image = imagecreatefromwebp($filePath);
                    break;
                default:
                    return false;
            }

            if (!$image) {
                return false;
            }

            // Get original dimensions
            $originalWidth = imagesx($image);
            $originalHeight = imagesy($image);

            // Calculate new dimensions (max 400x400)
            $maxSize = 400;
            if ($originalWidth > $maxSize || $originalHeight > $maxSize) {
                $ratio = min($maxSize / $originalWidth, $maxSize / $originalHeight);
                $newWidth = round($originalWidth * $ratio);
                $newHeight = round($originalHeight * $ratio);

                // Create new image
                $newImage = imagecreatetruecolor($newWidth, $newHeight);

                // Preserve transparency for PNG and GIF
                if ($extension === 'png' || $extension === 'gif') {
                    imagealphablending($newImage, false);
                    imagesavealpha($newImage, true);
                    $transparent = imagecolorallocatealpha($newImage, 255, 255, 255, 127);
                    imagefill($newImage, 0, 0, $transparent);
                }

                // Resize image
                imagecopyresampled($newImage, $image, 0, 0, 0, 0, $newWidth, $newHeight, $originalWidth, $originalHeight);

                // Save resized image
                switch ($extension) {
                    case 'jpg':
                    case 'jpeg':
                        imagejpeg($newImage, $filePath, 85);
                        break;
                    case 'png':
                        imagepng($newImage, $filePath, 6);
                        break;
                    case 'gif':
                        imagegif($newImage, $filePath);
                        break;
                    case 'webp':
                        imagewebp($newImage, $filePath, 85);
                        break;
                }

                // Clean up
                imagedestroy($newImage);
            }

            imagedestroy($image);
            return true;
        } catch (Exception $e) {
            error_log("Image processing error: " . $e->getMessage());
            return false;
        }
    }

    private function updateDatabase($userId, $imagePath)
    {
        global $db;

        try {
            // Check if user profile exists
            $stmt = $db->prepare("SELECT user_id FROM user_profiles WHERE user_id = ?");
            $stmt->execute([$userId]);
            $profileExists = $stmt->fetch();

            if ($profileExists) {
                // Update existing profile
                $stmt = $db->prepare("UPDATE user_profiles SET profile_image = ?, updated_at = NOW() WHERE user_id = ?");
                return $stmt->execute([$imagePath, $userId]);
            } else {
                // Create new profile
                $stmt = $db->prepare("INSERT INTO user_profiles (user_id, profile_image, created_at, updated_at) VALUES (?, ?, NOW(), NOW())");
                return $stmt->execute([$userId, $imagePath]);
            }
        } catch (Exception $e) {
            error_log("Database update error: " . $e->getMessage());
            return false;
        }
    }

    private function deleteOldImage($userId)
    {
        global $db;

        try {
            $stmt = $db->prepare("SELECT profile_image FROM user_profiles WHERE user_id = ? AND profile_image IS NOT NULL");
            $stmt->execute([$userId]);
            $oldImage = $stmt->fetchColumn();

            if ($oldImage) {
                $oldImagePath = dirname(__DIR__) . '/' . $oldImage;
                if (file_exists($oldImagePath)) {
                    unlink($oldImagePath);
                }
            }
        } catch (Exception $e) {
            error_log("Delete old image error: " . $e->getMessage());
        }
    }

    public function deleteImage($userId)
    {
        global $db;

        try {
            // Delete file
            $this->deleteOldImage($userId);

            // Update database
            $stmt = $db->prepare("UPDATE user_profiles SET profile_image = NULL, updated_at = NOW() WHERE user_id = ?");
            $result = $stmt->execute([$userId]);

            if ($result) {
                return ['success' => true, 'message' => 'Profile image deleted successfully'];
            } else {
                return ['success' => false, 'message' => 'Failed to delete profile image'];
            }
        } catch (Exception $e) {
            error_log("Delete image error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to delete profile image'];
        }
    }
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $handler = new ProfileImageHandler();

    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'upload':
                if (isset($_FILES['profile_image'])) {
                    // Use target_user_id if provided, otherwise fall back to current session user
                    $targetUserId = isset($_POST['target_user_id'])
                        ? (int)$_POST['target_user_id']
                        : (int)$_SESSION['user_id'];

                    $currentUserId = (int)$_SESSION['user_id'];
                    $currentUserRole = $_SESSION['user_role'] ?? '';

                    // 🛡️ Security check: only allow admin to edit others, or user to edit self
                    if ($currentUserRole !== 'admin' && $targetUserId !== $currentUserId) {
                        header('Content-Type: application/json');
                        http_response_code(403);
                        echo json_encode(['success' => false, 'message' => 'Unauthorized to modify this profile.']);
                        exit;
                    }

                    $result = $handler->uploadImage($_FILES['profile_image'], $targetUserId);
                    header('Content-Type: application/json');
                    echo json_encode($result);
                    exit;
                } else {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'No file uploaded.']);
                    exit;
                }
                break;

            case 'delete':
                $result = $handler->deleteImage($_SESSION['user_id']);
                header('Content-Type: application/json');
                echo json_encode($result);
                exit;
                break;
        }
    }
}

// Redirect back if not AJAX request
header('Location: ' . BASE_URL . '/views/patient/profile.php');
exit;
