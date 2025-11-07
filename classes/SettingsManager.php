<?php
require_once __DIR__ . '/../config/config.php';

/**
 * SettingsManager - Handles system-wide configurable settings
 * Created for ASAA Healthcare Management System
 */
class SettingsManager {
    private static $db;
    private static $cache = [];
    
    // Initialize database connection
    public static function init() {
        global $db;
        self::$db = $db;
    }
    
    /**
     * Get a setting value by key
     * @param string $key Setting key
     * @param mixed $default Default value if setting not found
     * @return mixed Setting value
     */
    public static function get($key, $default = null) {
        try {
            if (!self::$db) self::init();
            
            // Check cache first
            if (isset(self::$cache[$key])) {
                return self::$cache[$key];
            }
            
            $stmt = self::$db->prepare("SELECT setting_value, setting_type FROM system_settings WHERE setting_key = ?");
            $stmt->execute([$key]);
            $result = $stmt->fetch();
            
            if ($result) {
                // Convert value based on type
                $value = self::convertValue($result['setting_value'], $result['setting_type']);
                self::$cache[$key] = $value;
                return $value;
            }
            
            return $default;
            
        } catch (Exception $e) {
            error_log("SettingsManager::get error: " . $e->getMessage());
            return $default;
        }
    }
    
    /**
     * Set a setting value
     * @param string $key Setting key
     * @param mixed $value Setting value
     * @param string $type Setting type (string, number, boolean, json)
     * @param string $description Setting description
     * @return bool Success status
     */
    public static function set($key, $value, $type = 'string', $description = '') {
        try {
            if (!self::$db) self::init();
            
            // Convert value to string for storage
            $stringValue = self::valueToString($value, $type);
            
            $stmt = self::$db->prepare("
                INSERT INTO system_settings (setting_key, setting_value, setting_type, description) 
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                    setting_value = VALUES(setting_value),
                    setting_type = VALUES(setting_type),
                    description = VALUES(description)
            ");
            
            $result = $stmt->execute([$key, $stringValue, $type, $description]);
            
            // Update cache
            if ($result) {
                self::$cache[$key] = $value;
            }
            
            return $result;
            
        } catch (Exception $e) {
            error_log("SettingsManager::set error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get clinic fee (frequently used setting)
     * @return float Clinic fee amount
     */
    public static function getClinicFee() {
        return (float) self::get('clinic_fee', 1000.00);
    }
    
    /**
     * Set clinic fee
     * @param float $amount Clinic fee amount
     * @return bool Success status
     */
    public static function setClinicFee($amount) {
        return self::set('clinic_fee', $amount, 'number', 'Default clinic administrative fee added to all appointments');
    }
    
    /**
     * Get clinic name
     * @return string Clinic name
     */
    public static function getClinicName() {
        return self::get('clinic_name', 'ASAA Healthcare');
    }
    
    /**
     * Get clinic email
     * @return string Clinic email
     */
    public static function getClinicEmail() {
        return self::get('clinic_email', 'asaahealth@gmail.com');
    }
    
    /**
     * Get clinic phone
     * @return string Clinic phone
     */
    public static function getClinicPhone() {
        return self::get('clinic_phone', '+94 77 123 4567');
    }
    
    /**
     * Get all settings
     * @return array All settings
     */
    public static function getAll() {
        try {
            if (!self::$db) self::init();
            
            $stmt = self::$db->prepare("SELECT * FROM system_settings ORDER BY setting_key");
            $stmt->execute();
            $results = $stmt->fetchAll();
            
            $settings = [];
            foreach ($results as $row) {
                $settings[$row['setting_key']] = [
                    'value' => self::convertValue($row['setting_value'], $row['setting_type']),
                    'type' => $row['setting_type'],
                    'description' => $row['description'],
                    'created_at' => $row['created_at'],
                    'updated_at' => $row['updated_at']
                ];
            }
            
            return $settings;
            
        } catch (Exception $e) {
            error_log("SettingsManager::getAll error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Clear settings cache
     */
    public static function clearCache() {
        self::$cache = [];
    }
    
    /**
     * Convert stored string value to appropriate type
     * @param string $value Stored value
     * @param string $type Value type
     * @return mixed Converted value
     */
    private static function convertValue($value, $type) {
        switch ($type) {
            case 'number':
                return is_numeric($value) ? (float) $value : 0;
            case 'boolean':
                return in_array(strtolower($value), ['1', 'true', 'yes', 'on']);
            case 'json':
                $decoded = json_decode($value, true);
                return $decoded !== null ? $decoded : [];
            default:
                return $value;
        }
    }
    
    /**
     * Convert value to string for storage
     * @param mixed $value Value to convert
     * @param string $type Value type
     * @return string String representation
     */
    private static function valueToString($value, $type) {
        switch ($type) {
            case 'boolean':
                return $value ? '1' : '0';
            case 'json':
                return json_encode($value);
            default:
                return (string) $value;
        }
    }
}

// Auto-initialize on include
SettingsManager::init();
?>