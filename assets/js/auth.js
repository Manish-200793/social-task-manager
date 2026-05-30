/**
 * Authentication Frontend Logic
 * Handles login, registration stages, OTP loops, and UI states.
 */

// Global State
let registrationData = {
    name: '',
    email: '',
    group_id: ''
};

/**
 * Custom Toast Notification System
 */
function showToast(message, type = 'success') {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    
    // Add icon based on type
    let icon = 'ℹ️';
    if (type === 'success') icon = '✅';
    if (type === 'error') icon = '❌';
    
    toast.innerHTML = `<span>${icon}</span> <span>${message}</span>`;
    container.appendChild(toast);

    // Slide out after 3.5s
    setTimeout(() => {
        toast.classList.add('toast-out');
        toast.addEventListener('animationend', () => {
            toast.remove();
        });
    }, 3500);
}

/**
 * Handle Login Submission
 */
async function handleLogin(event) {
    event.preventDefault();
    
    const email = document.getElementById('email').value.trim();
    const password = document.getElementById('password').value;
    
    try {
        const response = await fetch('api/auth.php?action=login', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email, password })
        });
        
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.error || 'Login failed');
        }
        
        showToast(result.message || 'Login successful! Redirecting...', 'success');
        
        setTimeout(() => {
            window.location.href = 'index.php';
        }, 1200);
        
    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * Step 1: Request OTP Registration
 */
async function requestOTP(event) {
    event.preventDefault();
    
    const name = document.getElementById('reg-name').value.trim();
    const email = document.getElementById('reg-email').value.trim();
    const group_id = document.getElementById('reg-group').value;
    
    if (!name || !email || !group_id) {
        showToast('Please fill all fields', 'error');
        return;
    }
    
    registrationData = { name, email, group_id };
    
    try {
        const response = await fetch('api/auth.php?action=request_otp', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name, email })
        });
        
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.error || 'Failed to request OTP');
        }
        
        showToast(result.message || 'OTP Sent successfully!', 'success');
        
        // Transition to Step 2
        document.getElementById('step-1').classList.add('hidden');
        document.getElementById('step-2').classList.remove('hidden');
        document.getElementById('display-email').textContent = email;
        
        // Update dots
        document.getElementById('dot-1').classList.remove('active');
        document.getElementById('dot-1').classList.add('completed');
        document.getElementById('dot-2').classList.add('active');
        
        // If simulated OTP is logged (in development), show the debug helper box
        if (result.simulated) {
            const debugBox = document.getElementById('dev-otp-helper');
            if (debugBox) {
                debugBox.classList.remove('hidden');
                // Automatically fetch the active simulated OTP to overlay in the debug box
                fetchSimulatedOTP(email);
            }
        }
        
    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * Fetch simulated OTP from backend in development mode
 */
async function fetchSimulatedOTP(email) {
    try {
        const response = await fetch(`api/debug_otp.php?email=${encodeURIComponent(email)}`);
        const result = await response.json();
        
        if (result.otp) {
            const otpSpan = document.getElementById('latest-otp-value');
            if (otpSpan) {
                otpSpan.textContent = result.otp;
                showToast(`[DEV Sandbox] Simulated OTP retrieved: ${result.otp}`, 'info');
            }
        }
    } catch (err) {
        console.warn("Failed to fetch simulated OTP:", err);
    }
}

/**
 * Go back from Step 2 to Step 1
 */
function goBackToStep1() {
    document.getElementById('step-2').classList.add('hidden');
    document.getElementById('step-1').classList.remove('hidden');
    
    document.getElementById('dot-2').classList.remove('active');
    document.getElementById('dot-1').classList.remove('completed');
    document.getElementById('dot-1').classList.add('active');
    
    const debugBox = document.getElementById('dev-otp-helper');
    if (debugBox) debugBox.classList.add('hidden');
}

/**
 * Step 2: Verify OTP
 */
async function verifyOTP(event) {
    event.preventDefault();
    
    const otp_code = document.getElementById('reg-otp').value.trim();
    
    if (otp_code.length !== 6) {
        showToast('Please enter a 6-digit code', 'error');
        return;
    }
    
    try {
        const response = await fetch('api/auth.php?action=verify_otp', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email: registrationData.email, otp_code })
        });
        
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.error || 'Invalid verification code');
        }
        
        showToast(result.message || 'OTP verified successfully!', 'success');
        
        // Hide dev debug box
        const debugBox = document.getElementById('dev-otp-helper');
        if (debugBox) debugBox.classList.add('hidden');
        
        // Transition to Step 3
        document.getElementById('step-2').classList.add('hidden');
        document.getElementById('step-3').classList.remove('hidden');
        
        // Update dots
        document.getElementById('dot-2').classList.remove('active');
        document.getElementById('dot-2').classList.add('completed');
        document.getElementById('dot-3').classList.add('active');
        
    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * Step 3: Register Password & complete profile
 */
async function registerPassword(event) {
    event.preventDefault();
    
    const password = document.getElementById('reg-password').value;
    const confirm = document.getElementById('reg-password-confirm').value;
    
    if (password.length < 6) {
        showToast('Password must be at least 6 characters', 'error');
        return;
    }
    
    if (password !== confirm) {
        showToast('Passwords do not match', 'error');
        return;
    }
    
    try {
        const response = await fetch('api/auth.php?action=register_password', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                email: registrationData.email,
                name: registrationData.name,
                password: password,
                group_id: registrationData.group_id
            })
        });
        
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.error || 'Failed to complete registration');
        }
        
        showToast(result.message || 'Registration complete! Redirecting to login...', 'success');
        
        // Update dots
        document.getElementById('dot-3').classList.remove('active');
        document.getElementById('dot-3').classList.add('completed');
        
        setTimeout(() => {
            window.location.href = 'login.php';
        }, 1500);
        
    } catch (err) {
        showToast(err.message, 'error');
    }
}
