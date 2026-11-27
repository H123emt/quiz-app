<?php
/**
 * Application Configuration
 * Centralizes constants, paths, session settings, and security defaults.
 */

declare(strict_types=1);

// Application metadata
define('APP_NAME', 'Online Quiz System');
define('APP_VERSION', '1.0.0');

// Auto-detect base URL relative to web root (works on XAMPP /online-quiz-system/quiz-system or virtual host)
if (!defined('BASE_URL')) {
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    // Determine project root URL by stripping known module subdirectories
    $basePath = preg_replace('#/(admin|instructor|student|api)/[^/]*$#', '', $scriptName);
    $basePath = preg_replace('#/[^/]*\.php$#', '', (string) $basePath);
    define('BASE_URL', rtrim((string) $basePath, '/'));
}

// Filesystem paths
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('CSV_UPLOAD_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'csv');
define('PDF_UPLOAD_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'pdf');
define('LOG_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'logs');

// Ensure writable directories exist
foreach ([CSV_UPLOAD_PATH, PDF_UPLOAD_PATH, LOG_PATH] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

// Database credentials (XAMPP defaults)
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'online_quiz_system');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

// Security & Session settings
define('SESSION_TIMEOUT_SECONDS', 1800); // 30 minutes inactivity timeout
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_SECONDS', 900);    // 15 minutes lockout window

// Error logging (hide raw DB/system errors from end users)
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', LOG_PATH . DIRECTORY_SEPARATOR . 'app_error.log');

// Timezone
date_default_timezone_set('UTC');
