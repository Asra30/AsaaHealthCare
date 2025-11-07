<?php
/**
 * Simple Logger Class for ASAA Healthcare
 * Logs to: PROJECT_ROOT/logs/app.log
 */

class Logger
{
    private static $logDir;
    private static $logFile;

    /**
     * Initialize logger - call once in your config
     */
    public static function init($projectRoot = null)
    {
        if ($projectRoot === null) {
            $projectRoot = dirname(dirname(__FILE__));
        }
        
        self::$logDir = $projectRoot . '/logs';
        self::$logFile = self::$logDir . '/app.log';

        // Create logs directory if it doesn't exist
        if (!is_dir(self::$logDir)) {
            mkdir(self::$logDir, 0755, true);
        }
    }

    /**
     * Log a message
     * @param string $message The message to log
     * @param string $level Log level (INFO, WARNING, ERROR, DEBUG)
     */
    public static function log($message, $level = 'INFO')
    {
        if (self::$logFile === null) {
            self::init();
        }

        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[{$timestamp}] [{$level}] {$message}" . PHP_EOL;

        // Write to log file
        file_put_contents(self::$logFile, $logEntry, FILE_APPEND);
    }

    /**
     * Log info message
     */
    public static function info($message)
    {
        self::log($message, 'INFO');
    }

    /**
     * Log debug message
     */
    public static function debug($message)
    {
        self::log($message, 'DEBUG');
    }

    /**
     * Log warning message
     */
    public static function warning($message)
    {
        self::log($message, 'WARNING');
    }

    /**
     * Log error message
     */
    public static function error($message)
    {
        self::log($message, 'ERROR');
    }

    /**
     * Log array/object as JSON
     */
    public static function logArray($data, $label = '', $level = 'DEBUG')
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $message = $label ? "{$label}: {$json}" : $json;
        self::log($message, $level);
    }

    /**
     * Get log file path
     */
    public static function getLogFilePath()
    {
        if (self::$logFile === null) {
            self::init();
        }
        return self::$logFile;
    }
}
?>