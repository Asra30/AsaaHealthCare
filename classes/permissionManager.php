<?php

/**
 * Permission Manager - ASAA Healthcare Management System
 * FIXED VERSION - Uses global $db connection
 */

class PermissionManager
{
    private static $db = null;

    /**
     * Initialize the permission manager - NOW USES GLOBAL CONNECTION
     */
    public static function init()
    {
        global $db;
        self::$db = $db;

        if (!self::$db) {
            error_log("PermissionManager: Failed to initialize - no global database connection");
        }
    }

    /**
     * FIXED: Check if staff member has specific permission
     */
    public static function hasPermission($staffId, $permission)
    {
        try {
            // CRITICAL FIX: Use global $db directly
            global $db;

            if (!$db) {
                error_log("PermissionManager: Global database connection not available");
                return false;
            }

            $stmt = $db->prepare("
                SELECT granted FROM staff_permissions
                WHERE staff_id = ? AND permission_name = ? AND granted = TRUE
            ");

            $stmt->execute([$staffId, $permission]);
            $result = $stmt->fetch();

            $hasPermission = $result ? true : false;

            // Debug logging (remove after testing)
            error_log("Permission check: Staff $staffId, Permission '$permission', Result: " . ($hasPermission ? 'YES' : 'NO'));

            return $hasPermission;
        } catch (Exception $e) {
            error_log("Permission check error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Check multiple permissions (requires ALL to be true)
     */
    public static function hasAllPermissions($staffId, $permissions)
    {
        foreach ($permissions as $permission) {
            if (!self::hasPermission($staffId, $permission)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Check if user has ANY of the specified permissions
     */
    public static function hasAnyPermission($staffId, $permissions)
    {
        foreach ($permissions as $permission) {
            if (self::hasPermission($staffId, $permission)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get staff member's position
     */
    public static function getStaffPosition($staffId)
    {
        try {
            global $db;

            $stmt = $db->prepare("
                SELECT up.position FROM user_profiles up
                JOIN users u ON up.user_id = u.user_id
                WHERE u.user_id = ? AND u.role = 'staff'
            ");
            $stmt->execute([$staffId]);
            return $stmt->fetchColumn() ?: 'staff member';
        } catch (Exception $e) {
            error_log("Get staff position error: " . $e->getMessage());
            return 'staff member';
        }
    }

    /**
     * Get all permissions for staff member
     */
    public static function getStaffPermissions($staffId)
    {
        try {
            global $db;
            if (self::isAdmin($staffId)) {
                return self::getAllPermissionDefinitions();
            }

            $stmt = $db->prepare("
            SELECT sp.permission_name, pd.display_name, pd.category, pd.risk_level, pd.description
            FROM staff_permissions sp
            JOIN permission_definitions pd ON sp.permission_name = pd.permission_name
            WHERE sp.staff_id = ? AND sp.granted = TRUE
            ORDER BY pd.category, pd.display_name
        ");

            $stmt->execute([$staffId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Get staff permissions error: " . $e->getMessage());
            return [];
        }
    }


    /**
     * Grant permission to staff member
     */
    public static function grantPermission($staffId, $permission, $grantedBy)
    {
        try {
            global $db;

            // Insert or update permission
            $stmt = $db->prepare("
                INSERT INTO staff_permissions (staff_id, permission_name, granted, granted_by, granted_at)
                VALUES (?, ?, TRUE, ?, NOW())
                ON DUPLICATE KEY UPDATE
                granted = TRUE, granted_by = ?, updated_at = NOW()
            ");

            $result = $stmt->execute([$staffId, $permission, $grantedBy, $grantedBy]);

            if ($result) {
                self::auditPermissionChange($staffId, $permission, 'GRANTED', $grantedBy);
                return true;
            }

            return false;
        } catch (Exception $e) {
            error_log("Grant permission error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Revoke permission from staff member
     */
    public static function revokePermission($staffId, $permission, $revokedBy)
    {
        try {
            global $db;

            $stmt = $db->prepare("
                UPDATE staff_permissions
                SET granted = FALSE, granted_by = ?, updated_at = NOW()
                WHERE staff_id = ? AND permission_name = ?
            ");

            $result = $stmt->execute([$revokedBy, $staffId, $permission]);

            if ($result) {
                self::auditPermissionChange($staffId, $permission, 'REVOKED', $revokedBy);
                return true;
            }

            return false;
        } catch (Exception $e) {
            error_log("Revoke permission error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Quick permission check function for templates
     */
    public static function can($permission, $staffId = null)
    {
        $staffId = $staffId ?? $_SESSION['user_id'];
        return self::hasPermission($staffId, $permission);
    }

    /**
     * Permission-based redirect
     */
    public static function requirePermission($permission, $redirectUrl = null)
    {
        if (!self::hasPermission($_SESSION['user_id'], $permission)) {
            $redirectUrl = $redirectUrl ?? BASE_URL . '/access-denied.php';
            header('Location: ' . $redirectUrl);
            exit;
        }
    }

    // Private helper methods
    private static function isAdmin($userId)
    {
        try {
            global $db;

            $stmt = $db->prepare("
                SELECT role FROM users WHERE user_id = ?
            ");
            $stmt->execute([$userId]);
            return $stmt->fetchColumn() === 'admin';
        } catch (Exception $e) {
            return false;
        }
    }

    private static function getAllPermissionDefinitions()
    {
        try {
            global $db;

            $stmt = $db->prepare("
                SELECT permission_name, display_name, category, risk_level, description
                FROM permission_definitions
                ORDER BY category, display_name
            ");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return [];
        }
    }

    private static function auditPermissionChange($staffId, $permission, $action, $performedBy)
    {
        try {
            global $db;

            // Only audit if audit table exists
            $stmt = $db->prepare("SHOW TABLES LIKE 'audit_permissions'");
            $stmt->execute();
            if ($stmt->rowCount() > 0) {
                $stmt = $db->prepare("
                    INSERT INTO audit_permissions (staff_id, permission_name, action, performed_by, ip_address, user_agent)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $staffId,
                    $permission,
                    $action,
                    $performedBy,
                    $_SERVER['REMOTE_ADDR'] ?? null,
                    $_SERVER['HTTP_USER_AGENT'] ?? null
                ]);
            }
        } catch (Exception $e) {
            error_log("Permission audit error: " . $e->getMessage());
        }
    }
}

// Auto-initialize on include
PermissionManager::init();
