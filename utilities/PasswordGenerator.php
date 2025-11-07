<?php

/**
 * PasswordGenerator.php
 * 
 * Utility class for generating and managing secure passwords
 * Location: /utilities/PasswordGenerator.php
 */

class PasswordGenerator
{
    const PASSWORD_LENGTH = 12;
    const UPPERCASE = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    const LOWERCASE = 'abcdefghijklmnopqrstuvwxyz';
    const NUMBERS = '0123456789';
    const SPECIAL = '!@#$%^&*()_-+=[]{}|:;<>?,.';

    /**
     * Generate a strong random password
     * 
     * Format: 12 characters including:
     * - Uppercase letters
     * - Lowercase letters
     * - Numbers
     * - Special characters
     * 
     * @return string Generated password
     */
    public static function generatePassword()
    {
        try {
            // Ensure at least one character from each category
            $password = '';
            
            // Add one uppercase
            $password .= self::UPPERCASE[random_int(0, strlen(self::UPPERCASE) - 1)];
            
            // Add one lowercase
            $password .= self::LOWERCASE[random_int(0, strlen(self::LOWERCASE) - 1)];
            
            // Add one number
            $password .= self::NUMBERS[random_int(0, strlen(self::NUMBERS) - 1)];
            
            // Add one special character
            $password .= self::SPECIAL[random_int(0, strlen(self::SPECIAL) - 1)];
            
            // Fill remaining with random mix
            $all_chars = self::UPPERCASE . self::LOWERCASE . self::NUMBERS . self::SPECIAL;
            
            for ($i = 4; $i < self::PASSWORD_LENGTH; $i++) {
                $password .= $all_chars[random_int(0, strlen($all_chars) - 1)];
            }
            
            // Shuffle to avoid predictable pattern
            return str_shuffle($password);
            
        } catch (Exception $e) {
            error_log("Password generation error: " . $e->getMessage());
            // Fallback to bin2hex if random_int fails
            return bin2hex(random_bytes(6));
        }
    }

    /**
     * Validate password strength
     * 
     * Requirements:
     * - Minimum 8 characters
     * - At least one uppercase
     * - At least one lowercase
     * - At least one number
     * - At least one special character
     * 
     * @param string $password Password to validate
     * @return array ['valid' => bool, 'errors' => []]
     */
    public static function validatePassword($password)
    {
        $errors = [];

        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters';
        }

        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain uppercase letters';
        }

        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'Password must contain lowercase letters';
        }

        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain numbers';
        }

        if (!preg_match('/[!@#$%^&*()_\-+=\[\]{}|:;<>?,.]/', $password)) {
            $errors[] = 'Password must contain special characters';
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }

    /**
     * Hash password using BCRYPT
     * 
     * @param string $password Plain text password
     * @return string Hashed password
     */
    public static function hashPassword($password)
    {
        return password_hash($password, PASSWORD_BCRYPT, [
            'cost' => 12
        ]);
    }

    /**
     * Verify password against hash
     * 
     * @param string $password Plain text password
     * @param string $hash Hash to verify against
     * @return bool
     */
    public static function verifyPassword($password, $hash)
    {
        return password_verify($password, $hash);
    }

    /**
     * Check if password needs rehashing
     * 
     * @param string $hash Current password hash
     * @return bool True if rehashing needed
     */
    public static function needsRehash($hash)
    {
        return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /**
     * Sanitize password from memory
     * For security: Clear password after use
     * 
     * @param string &$password Password variable to clear
     * @return void
     */
    public static function clearPassword(&$password)
    {
        $password = '';
        unset($password);
    }

    /**
     * Generate temporary password
     * For admin reset scenarios
     * 
     * @return string Temporary password
     */
    public static function generateTemporaryPassword()
    {
        return self::generatePassword();
    }
}

// Example Usage (when needed):
/*
$generator = new PasswordGenerator();

// Generate password
$password = $generator->generatePassword();
echo "Generated Password: " . $password;

// Hash it
$hash = $generator->hashPassword($password);
// Store $hash in database

// Later, verify
if ($generator->verifyPassword($userInput, $hash)) {
    // Password correct
}

// Clear from memory
$generator->clearPassword($password);
*/
?>