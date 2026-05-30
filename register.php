<?php
/**
 * Registration Page - Social Task Manager
 */
require_once __DIR__ . '/config.php';

// Redirect if logged in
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
    <title>Register - <?php echo APP_NAME; ?></title>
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
        .register-card {
            background: var(--panel-bg);
            backdrop-filter: blur(12px);
            border: 1px solid var(--border-glow);
            border-radius: 16px;
            padding: 40px;
            max-width: 480px;
            width: 100%;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
            display: flex;
            flex-direction: column;
            gap: 24px;
            text-align: center;
        }
        .register-header h1 {
            font-family: var(--font-heading);
            font-size: 28px;
            font-weight: 800;
            margin-bottom: 8px;
            background: linear-gradient(135deg, #ffffff, #9ca3af);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .register-header p {
            color: var(--text-secondary);
            font-size: 14px;
        }
        .step-container {
            text-align: left;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        .step-indicators {
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
            margin-bottom: 10px;
        }
        .step-indicators::before {
            content: '';
            position: absolute;
            background: var(--border-glow);
            height: 2px;
            width: 100%;
            top: 50%;
            left: 0;
            z-index: 1;
        }
        .step-dot {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: var(--bg-secondary);
            border: 2px solid var(--border-glow);
            color: var(--text-secondary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 12px;
            position: relative;
            z-index: 2;
            transition: var(--transition-fast);
        }
        .step-dot.active {
            border-color: var(--primary);
            background: var(--primary-glow);
            color: var(--text-primary);
            box-shadow: 0 0 10px rgba(59, 130, 246, 0.4);
        }
        .step-dot.completed {
            border-color: var(--success);
            background: var(--success);
            color: white;
        }
        .register-footer {
            margin-top: 10px;
            font-size: 14px;
            color: var(--text-secondary);
        }
        .register-footer a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
        }
        .register-footer a:hover {
            color: var(--primary-hover);
            text-decoration: underline;
        }
        .hidden {
            display: none !important;
        }
    </style>
</head>
<body>
    <div class="register-card">
        <div class="brand-container" style="justify-content: center;">
            <div class="brand-logo">S</div>
            <div class="brand-name"><?php echo APP_NAME; ?></div>
        </div>

        <div class="register-header">
            <h1>Create Account</h1>
            <p>Register using your corporate email address</p>
        </div>

        <!-- Progress Steps -->
        <div class="step-indicators">
            <div class="step-dot active" id="dot-1">1</div>
            <div class="step-dot" id="dot-2">2</div>
            <div class="step-dot" id="dot-3">3</div>
        </div>

        <!-- STEP 1: Enter Profile & Trigger OTP -->
        <div id="step-1" class="step-container">
            <form onsubmit="requestOTP(event)" class="step-container" style="gap:16px;">
                <div class="form-group">
                    <label for="reg-name" class="form-label">Full Name</label>
                    <input type="text" id="reg-name" class="text-input" placeholder="John Doe" required>
                </div>
                
                <div class="form-group">
                    <label for="reg-email" class="form-label">Email Address</label>
                    <input type="email" id="reg-email" class="text-input" placeholder="john@company.com" required>
                </div>

                <div class="form-group">
                    <label for="reg-group" class="form-label">Social Media Team (Department)</label>
                    <select id="reg-group" class="select-input" required>
                        <option value="">Select your department...</option>
                        <!-- Group options will load dynamically via JS -->
                    </select>
                </div>

                <button type="submit" class="btn" style="justify-content: center; width: 100%; padding: 12px; margin-top: 5px;">
                    Send Verification Code
                </button>
            </form>
        </div>

        <!-- STEP 2: Verify OTP -->
        <div id="step-2" class="step-container hidden">
            <div style="text-align: center; margin-bottom: 10px;">
                <p style="font-size: 14px; color: var(--text-secondary);">
                    We have sent a 6-digit OTP code to <strong id="display-email">your email</strong>. Please enter it below.
                </p>
            </div>
            
            <form onsubmit="verifyOTP(event)" class="step-container" style="gap:16px;">
                <div class="form-group">
                    <label for="reg-otp" class="form-label">6-Digit Verification Code</label>
                    <input type="text" id="reg-otp" class="text-input" placeholder="000000" maxlength="6" pattern="\d{6}" style="text-align: center; font-size: 20px; letter-spacing: 6px; font-weight: 700;" required autocomplete="one-time-code">
                </div>

                <button type="submit" class="btn" style="justify-content: center; width: 100%; padding: 12px; margin-top: 5px;">
                    Verify Code
                </button>
                
                <button type="button" onclick="goBackToStep1()" class="btn btn-secondary" style="justify-content: center; width: 100%; padding: 12px;">
                    Go Back
                </button>
            </form>
        </div>

        <!-- STEP 3: Set Password & Finalize -->
        <div id="step-3" class="step-container hidden">
            <div style="text-align: center; margin-bottom: 10px;">
                <p style="font-size: 14px; color: var(--success); font-weight: 600;">
                    ✓ Email verified successfully!
                </p>
                <p style="font-size: 13px; color: var(--text-secondary); margin-top: 4px;">
                    Now, choose a secure password to complete your account setup.
                </p>
            </div>
            
            <form onsubmit="registerPassword(event)" class="step-container" style="gap:16px;">
                <div class="form-group">
                    <label for="reg-password" class="form-label">Choose Password</label>
                    <input type="password" id="reg-password" class="text-input" placeholder="At least 6 characters" minlength="6" required>
                </div>
                
                <div class="form-group">
                    <label for="reg-password-confirm" class="form-label">Confirm Password</label>
                    <input type="password" id="reg-password-confirm" class="text-input" placeholder="Re-enter password" minlength="6" required>
                </div>

                <button type="submit" class="btn" style="justify-content: center; width: 100%; padding: 12px; margin-top: 5px;">
                    Complete Registration
                </button>
            </form>
        </div>

        <div class="register-footer" id="register-footer-text">
            Already have an account? <a href="login.php">Sign In</a>
        </div>
        
        <!-- Dev Debug box for OTP fallback -->
        <div id="dev-otp-helper" class="dev-debug-box hidden">
            <div class="dev-debug-title">🛠️ Developer Email Sandbox:</div>
            <p style="font-size: 11px; margin-bottom: 8px; color: var(--text-secondary);">
                Since you are in local testing mode, the system has logged the OTP email here:
            </p>
            <div class="dev-debug-instruction" id="otp-log-file-path">
                scratch/otp_debug_log.txt
            </div>
            <div style="margin-top: 8px; font-size: 11px; font-weight: 700; color: #34d399;">
                Latest generated OTP is: <span id="latest-otp-value" style="font-size: 14px; font-family: monospace; background: rgba(0,0,0,0.3); padding: 2px 6px; border-radius: 4px; color: #a7f3d0;">------</span>
            </div>
        </div>
    </div>

    <!-- Toast container for notifications -->
    <div id="toast-container"></div>

    <script src="assets/js/auth.js"></script>
    <script>
        // Load active groups in dropdown on page load
        document.addEventListener('DOMContentLoaded', async () => {
            try {
                const response = await fetch('api/groups.php?action=list');
                const groups = await response.json();
                const dropdown = document.getElementById('reg-group');
                
                groups.forEach(group => {
                    const option = document.createElement('option');
                    option.value = group.id;
                    option.textContent = group.name;
                    dropdown.appendChild(option);
                });
            } catch (err) {
                console.error("Failed to load departments:", err);
            }
        });
    </script>
</body>
</html>
