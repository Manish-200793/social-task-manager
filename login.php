<?php
/**
 * Login Page - Social Task Manager
 */
require_once __DIR__ . '/config.php';

// Redirect to dashboard if already logged in
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo APP_NAME; ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
        }
        .login-card {
            background: var(--panel-bg);
            backdrop-filter: blur(12px);
            border: 1px solid var(--border-glow);
            border-radius: 16px;
            padding: 40px;
            max-width: 420px;
            width: 100%;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
            display: flex;
            flex-direction: column;
            gap: 24px;
            text-align: center;
        }
        .login-header h1 {
            font-family: var(--font-heading);
            font-size: 28px;
            font-weight: 800;
            margin-bottom: 8px;
            background: linear-gradient(135deg, #ffffff, #9ca3af);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .login-header p {
            color: var(--text-secondary);
            font-size: 14px;
        }
        .login-form {
            display: flex;
            flex-direction: column;
            gap: 20px;
            text-align: left;
        }
        .login-footer {
            margin-top: 10px;
            font-size: 14px;
            color: var(--text-secondary);
        }
        .login-footer a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition-fast);
        }
        .login-footer a:hover {
            color: var(--primary-hover);
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="brand-container" style="justify-content: center;">
            <div class="brand-logo">S</div>
            <div class="brand-name"><?php echo APP_NAME; ?></div>
        </div>
        
        <div class="login-header">
            <h1>Welcome Back</h1>
            <p>Enter your credentials to access your dashboard</p>
        </div>

        <form id="login-form" class="login-form" onsubmit="handleLogin(event)">
            <div class="form-group">
                <label for="email" class="form-label">Email Address</label>
                <input type="email" id="email" class="text-input" placeholder="name@company.com" required>
            </div>
            
            <div class="form-group">
                <label for="password" class="form-label">Password</label>
                <input type="password" id="password" class="text-input" placeholder="••••••••" required>
            </div>

            <button type="submit" class="btn" style="justify-content: center; width: 100%; padding: 12px;">
                Sign In
            </button>
        </form>

        <div class="login-footer">
            Don't have an account? <a href="register.php">Register via OTP</a>
        </div>
        
        <?php if (DEBUG_MODE): ?>
        <div class="dev-debug-box">
            <div class="dev-debug-title">🛠️ Developer Test Accounts:</div>
            <div style="font-size: 11px; margin-bottom: 4px; color: var(--text-secondary);">
                <strong>Admin:</strong> admin@socialtask.com (Admin@123)<br>
                <strong>SPOC:</strong> spoc@socialtask.com (Spoc@123)<br>
                <strong>Member:</strong> member@socialtask.com (Member@123)
            </div>
            <div style="font-size: 10px; color: var(--text-muted);">
                DB setup runs automatically, or access <a href="db_setup.php" style="color:#34d399; font-weight:bold;">db_setup.php</a> in your browser to seed.
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Toast container for notifications -->
    <div id="toast-container"></div>

    <script src="assets/js/auth.js"></script>
</body>
</html>
