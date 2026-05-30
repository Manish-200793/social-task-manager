<?php
/**
 * Authentication REST API Endpoint
 */

require_once __DIR__ . '/../config.php';

$action = $_GET['action'] ?? '';
$db = get_db();

switch ($action) {

    // 1. Get logged-in user profile (Session Check)
    case 'me':
        if (!is_logged_in()) {
            send_json(['logged_in' => false]);
        }
        
        $stmt = $db->prepare("
            SELECT u.id, u.email, u.name, u.role, u.group_id, g.name as group_name 
            FROM users u 
            LEFT JOIN groups g ON u.group_id = g.id 
            WHERE u.id = :id AND u.status = 'active'
        ");
        $stmt->execute([':id' => $_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        if (!$user) {
            session_destroy();
            send_json(['logged_in' => false]);
        }
        
        send_json([
            'logged_in' => true,
            'user' => [
                'id' => (int)$user['id'],
                'email' => $user['email'],
                'name' => $user['name'],
                'role' => $user['role'],
                'group_id' => $user['group_id'] ? (int)$user['group_id'] : null,
                'group_name' => $user['group_name'] ?: 'None'
            ]
        ]);
        break;

    // 2. User Login
    case 'login':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }
        
        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $email = trim($data['email'] ?? '');
        $password = $data['password'] ?? '';
        
        if (empty($email) || empty($password)) {
            send_json(['error' => 'Email and password are required'], 400);
        }
        
        $stmt = $db->prepare("SELECT * FROM users WHERE email = :email");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();
        
        if (!$user || !password_verify($password, $user['password_hash'])) {
            send_json(['error' => 'Invalid email or password'], 401);
        }
        
        if ($user['status'] !== 'active') {
            send_json(['error' => 'This account has not been fully verified or is suspended'], 403);
        }
        
        // Re-generate session ID to prevent session fixation
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['group_id'] = $user['group_id'];
        
        send_json([
            'message' => 'Login successful',
            'user' => [
                'id' => (int)$user['id'],
                'email' => $user['email'],
                'name' => $user['name'],
                'role' => $user['role'],
                'group_id' => $user['group_id'] ? (int)$user['group_id'] : null
            ]
        ]);
        break;

    // 3. User Logout
    case 'logout':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }
        
        // Unset all session variables
        $_SESSION = [];
        
        // Destroy session cookie
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        session_destroy();
        send_json(['message' => 'Logged out successfully']);
        break;

    // 4. Request OTP for Registration
    case 'request_otp':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }
        
        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $email = trim($data['email'] ?? '');
        $name = trim($data['name'] ?? '');
        
        if (empty($email) || empty($name)) {
            send_json(['error' => 'Name and Email are required'], 400);
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            send_json(['error' => 'Invalid email format'], 400);
        }
        
        // Check if user already exists
        $stmt = $db->prepare("SELECT id FROM users WHERE email = :email");
        $stmt->execute([':email' => $email]);
        if ($stmt->fetch()) {
            send_json(['error' => 'Email is already registered. Please log in.'], 400);
        }
        
        // Generate a cryptographically secure 6-digit OTP code
        $otp_code = sprintf("%06d", random_int(100000, 999999));
        $expires_at = date('Y-m-d H:i:s', strtotime('+10 minutes'));
        
        // Save OTP verification entry to DB
        $stmt = $db->prepare("
            INSERT INTO otp_verification (email, otp_code, expires_at, verified) 
            VALUES (:email, :otp_code, :expires_at, 0)
        ");
        $stmt->execute([
            ':email' => $email,
            ':otp_code' => $otp_code,
            ':expires_at' => $expires_at
        ]);
        
        // Send email (or log to local file in debug mode)
        $res = send_otp_email($email, $otp_code);
        
        send_json([
            'message' => $res['message'],
            'simulated' => $res['simulated'] ?? false
        ]);
        break;

    // 5. Verify OTP
    case 'verify_otp':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }
        
        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $email = trim($data['email'] ?? '');
        $otp_code = trim($data['otp_code'] ?? '');
        
        if (empty($email) || empty($otp_code)) {
            send_json(['error' => 'Email and OTP are required'], 400);
        }
        
        // Find latest valid unverified OTP for this email
        $stmt = $db->prepare("
            SELECT * FROM otp_verification 
            WHERE email = :email AND otp_code = :otp_code AND verified = 0 AND expires_at > CURRENT_TIMESTAMP
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([
            ':email' => $email,
            ':otp_code' => $otp_code
        ]);
        $otp_record = $stmt->fetch();
        
        if (!$otp_record) {
            send_json(['error' => 'Invalid or expired OTP code'], 400);
        }
        
        // Mark OTP as verified
        $stmt = $db->prepare("UPDATE otp_verification SET verified = 1 WHERE id = :id");
        $stmt->execute([':id' => $otp_record['id']]);
        
        send_json(['message' => 'OTP verified successfully. You can now set your password.']);
        break;

    // 6. Complete Registration & Set Password
    case 'register_password':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }
        
        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $email = trim($data['email'] ?? '');
        $name = trim($data['name'] ?? '');
        $password = $data['password'] ?? '';
        $group_id = !empty($data['group_id']) ? (int)$data['group_id'] : null;
        
        if (empty($email) || empty($name) || empty($password)) {
            send_json(['error' => 'Email, Name, and Password are required'], 400);
        }
        
        if (strlen($password) < 6) {
            send_json(['error' => 'Password must be at least 6 characters long'], 400);
        }
        
        // Check if OTP was verified for this email in the last 15 minutes
        $stmt = $db->prepare("
            SELECT * FROM otp_verification 
            WHERE email = :email AND verified = 1 AND created_at > :time
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([
            ':email' => $email,
            ':time' => date('Y-m-d H:i:s', strtotime('-15 minutes'))
        ]);
        if (!$stmt->fetch()) {
            send_json(['error' => 'Email verification not found or expired. Please verify your email via OTP again.'], 400);
        }
        
        // Check user duplication again
        $stmt = $db->prepare("SELECT id FROM users WHERE email = :email");
        $stmt->execute([':email' => $email]);
        if ($stmt->fetch()) {
            send_json(['error' => 'Email is already registered.'], 400);
        }
        
        // Default role is 'member' for registrations
        // Encrypt password
        $password_hash = password_hash($password, PASSWORD_BCRYPT);
        
        $stmt = $db->prepare("
            INSERT INTO users (email, password_hash, name, role, group_id, status) 
            VALUES (:email, :password_hash, :name, 'member', :group_id, 'active')
        ");
        $stmt->execute([
            ':email' => $email,
            ':password_hash' => $password_hash,
            ':name' => $name,
            ':group_id' => $group_id
        ]);
        
        send_json(['message' => 'Registration completed successfully! You can now log in.']);
        break;

    default:
        send_json(['error' => 'Invalid action endpoint'], 404);
        break;
}
