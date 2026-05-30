<?php
/**
 * Configuration file for the Social Media Task Manager
 */

// Basic Settings
define('APP_NAME', 'Social Task Manager');
define('DEBUG_MODE', true); // Displays simulated OTPs in UI and logs for easier testing

// Database Configuration
define('DB_TYPE', 'sqlite'); // 'sqlite' or 'mysql'

// MySQL Configurations (Only used if DB_TYPE is 'mysql')
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'social_task_manager');
define('DB_USER', 'root');
define('DB_PASS', '');

// SQLite Configurations
define('SQLITE_FILE', __DIR__ . '/database.sqlite');

// SMTP / Mail Configurations
define('SMTP_ENABLED', false); // Set to true if configuring custom SMTP
define('SMTP_HOST', 'smtp.example.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'your_email@example.com');
define('SMTP_PASS', 'your_password');
define('FROM_EMAIL', 'no-reply@socialtask.com');

// Start secure session if not already started
if (session_status() === PHP_SESSION_NONE) {
    // Session cookie security settings
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

/**
 * Get Database Connection using PDO
 */
function get_db() {
    static $db = null;
    if ($db !== null) {
        return $db;
    }

    try {
        if (DB_TYPE === 'sqlite') {
            $db = new PDO('sqlite:' . SQLITE_FILE);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            
            // Enable foreign key support in SQLite
            $db->exec('PRAGMA foreign_keys = ON;');
        } else {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $db = new PDO($dsn, DB_USER, DB_PASS);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        }
        return $db;
    } catch (PDOException $e) {
        send_json(['error' => 'Database connection failed: ' . $e->getMessage()], 500);
    }
}

/**
 * Helper to send JSON responses
 */
function send_json($data, $status_code = 200) {
    // Clear any previous buffer/output
    if (ob_get_length()) {
        ob_clean();
    }
    
    http_response_code($status_code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/**
 * Check if user is logged in
 */
function is_logged_in() {
    return isset($_SESSION['user_id']);
}

/**
 * Require login to access endpoint
 */
function require_login() {
    if (!is_logged_in()) {
        send_json(['error' => 'Authentication required'], 401);
    }
}

/**
 * Require specific role(s) to access endpoint
 */
function require_role($allowed_roles) {
    require_login();
    
    if (is_string($allowed_roles)) {
        $allowed_roles = [$allowed_roles];
    }
    
    $user_role = $_SESSION['user_role'] ?? '';
    if (!in_array($user_role, $allowed_roles)) {
        send_json(['error' => 'Forbidden: Insufficient permissions'], 403);
    }
}

/**
 * Send OTP via Email (or fallback to local debug log file)
 */
function send_otp_email($email, $otp_code) {
    $subject = "Your Verification Code - " . APP_NAME;
    $message = "Hello,\n\nYour OTP verification code is: " . $otp_code . "\n\nThis code is valid for 10 minutes.\n\nBest regards,\nThe Social Task Manager Team";
    $headers = "From: " . FROM_EMAIL . "\r\nReply-To: " . FROM_EMAIL . "\r\nX-Mailer: PHP/" . phpversion();

    $email_sent = false;

    // Try to send real email if not in forced debug mode and SMTP or native mail is possible
    if (!DEBUG_MODE) {
        try {
            // Standard mail function
            $email_sent = @mail($email, $subject, $message, $headers);
        } catch (Exception $e) {
            $email_sent = false;
        }
    }

    // Always log to a debug file if real email failed or if in DEBUG_MODE
    if (!$email_sent || DEBUG_MODE) {
        $log_dir = __DIR__ . '/scratch';
        if (!is_dir($log_dir)) {
            @mkdir($log_dir, 0777, true);
        }
        
        $log_file = $log_dir . '/otp_debug_log.txt';
        $timestamp = date('Y-m-d H:i:s');
        $log_entry = "[$timestamp] TO: $email | SUBJECT: $subject | OTP: $otp_code\n";
        @file_put_contents($log_file, $log_entry, FILE_APPEND);
        
        return [
            'success' => true,
            'simulated' => true,
            'message' => 'OTP generated successfully (logged to debug file)'
        ];
    }

    return [
        'success' => true,
        'simulated' => false,
        'message' => 'OTP sent to your email address'
    ];
}
