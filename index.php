<?php
// Only start session if not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include 'config/db.php';
include 'security/session_manager.php';

// Create logs directory if it doesn't exist
$log_dir = __DIR__ . '/logs';
if (!is_dir($log_dir)) {
    mkdir($log_dir, 0755, true);
}

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Referrer-Policy: strict-origin-when-cross-origin");

// Security configuration
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_DURATION', 1 * 60); // 1 minute

// OTP Configuration
define('OTP_LENGTH', 6);
define('OTP_EXPIRY_MINUTES', 10);
define('MAX_OTP_ATTEMPTS', 3);
define('OTP_LOCKOUT_MINUTES', 15);

// Email Configuration
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'perosjonathan529@gmail.com');
define('SMTP_PASSWORD', 'buopeoczkmwhdjzr');
define('SMTP_FROM_EMAIL', 'perosjonathan529@gmail.com');
define('SMTP_FROM_NAME', 'SLATE System');

// If user is already logged in and OTP verified, redirect to dashboard
if (isset($_SESSION['user']) && isset($_SESSION['role']) && isset($_SESSION['otp_verified'])) {
    if (!validateSession()) {
        logoutUser();
        header('Location: index.php?error=session_expired');
        exit();
    }
    header('Location: dashboard/index.php');
    exit();
}

// Initialize login attempts if not set
if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['last_attempt_time'] = 0;
}

// Handle OTP cancellation
if (isset($_GET['cancel_otp'])) {
    unset($_SESSION['otp_user_id']);
    unset($_SESSION['otp_username']);
    unset($_SESSION['otp_role']);
    unset($_SESSION['otp_name']);
    unset($_SESSION['otp_pending']);
    unset($_SESSION['debug_otp']);
    header('Location: index.php');
    exit();
}

// Check if we're in OTP verification stage
$isOTPStage = isset($_SESSION['otp_user_id']) && isset($_SESSION['otp_pending']);

// Process OTP verification if in OTP stage
if ($isOTPStage && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_otp'])) {
    $enteredOTP = sanitizeInput($_POST['otp_code'] ?? '');

    if (empty($enteredOTP)) {
        $otpError = "Please enter the OTP code.";
    } else {
        $verification = verifyOTP($_SESSION['otp_user_id'], $enteredOTP);

        if ($verification['success']) {
            // OTP verified successfully
            $_SESSION['otp_verified'] = true;
            $_SESSION['user_id'] = $_SESSION['otp_user_id'];
            $_SESSION['user'] = $_SESSION['otp_username'];
            $_SESSION['role'] = $_SESSION['otp_role'];
            $_SESSION['name'] = $_SESSION['otp_name'];
            $_SESSION['theme'] = 'light';
            $_SESSION['LAST_ACTIVITY'] = time();
            $_SESSION['CREATED'] = time();

            // Clear OTP session data
            unset($_SESSION['otp_user_id']);
            unset($_SESSION['otp_username']);
            unset($_SESSION['otp_role']);
            unset($_SESSION['otp_name']);
            unset($_SESSION['otp_pending']);
            unset($_SESSION['debug_otp']);

            // Redirect to dashboard
            header('Location: dashboard/index.php');
            exit();
        } else {
            $otpError = $verification['message'];
        }
    }
}

// Process resend OTP request
if ($isOTPStage && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend_otp'])) {
    $newOTP = generateOTP();
    if (storeOTP($_SESSION['otp_user_id'], $newOTP)) {
        // Send the new OTP to email
        if (sendOTPEmail($_SESSION['otp_username'], $newOTP, $_SESSION['otp_name'])) {
            $otpSuccess = "New OTP has been sent to your email address.";
            unset($_SESSION['debug_otp']);
        } else {
            $_SESSION['debug_otp'] = $newOTP;
            $otpSuccess = "New OTP generated. Check the debug display below.";
        }
    } else {
        $otpError = "Failed to generate new OTP. Please try again.";
    }
}

// Process login if form is submitted (initial login)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isOTPStage && !isset($_POST['verify_otp']) && !isset($_POST['resend_otp'])) {
    // Check if user is temporarily locked out
    if (isAccountLockedOut()) {
        $error = "Too many failed login attempts. Please try again in " . getRemainingLockoutTime() . " minutes.";
    } else {
        $username = sanitizeInput($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $terms = isset($_POST['terms']);

        // Validate input
        if (empty($username) || empty($password)) {
            $error = "Username and password are required!";
            logLoginAttempt($username, 'FAILED', 'Empty credentials');
            incrementLoginAttempts();
        } elseif (!validateUsername($username)) {
            $error = "Invalid username format!";
            logLoginAttempt($username, 'FAILED', 'Invalid username format');
            incrementLoginAttempts();
        } elseif (!$terms) {
            $error = "You must accept the Terms and Conditions to login!";
            logLoginAttempt($username, 'FAILED', 'Terms not accepted');
        } else {
            // Database authentication
            try {
                // Check if database connection is established
                if (!isset($pdo)) {
                    throw new PDOException("Database connection not established");
                }

                // Prepare SQL statement to prevent SQL injection
                $stmt = $pdo->prepare("SELECT id, username, password, name, role, status, email FROM users WHERE username = ?");
                $stmt->execute([$username]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                // Check if user exists, is active, and password is correct
                if ($user && $user['status'] === 'active') {
                    // Check if password is hashed (starts with $2y$) or plain text
                    $authenticated = false;

                    if (password_verify($password, $user['password'])) {
                        // Password is correct and hashed
                        $authenticated = true;
                        logLoginAttempt($username, 'SUCCESS', 'Login successful (hashed password)');
                    } elseif ($user['password'] === $password) {
                        // Password is correct but stored as plain text
                        $authenticated = true;

                        // Upgrade to hashed password for security
                        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                        $updateStmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                        $updateStmt->execute([$hashedPassword, $user['id']]);

                        logLoginAttempt($username, 'SUCCESS', 'Login successful (upgraded plain text to hashed)');
                    }

                    if ($authenticated) {
                        // Reset login attempts on successful login
                        $_SESSION['login_attempts'] = 0;
                        $_SESSION['last_attempt_time'] = 0;

                        // Generate and send OTP
                        $otpCode = generateOTP();
                        if (storeOTP($user['id'], $otpCode)) {
                            // Try to send OTP email
                            $emailSent = sendOTPEmail($user['username'], $otpCode, $user['name'], $user['email']);

                            if (!$emailSent) {
                                // If email fails, store OTP in session for debugging
                                $_SESSION['debug_otp'] = $otpCode;
                            }

                            // Store user data in session for OTP verification
                            $_SESSION['otp_user_id'] = $user['id'];
                            $_SESSION['otp_username'] = $user['username'];
                            $_SESSION['otp_role'] = $user['role'];
                            $_SESSION['otp_name'] = $user['name'];
                            $_SESSION['otp_pending'] = true;

                            // Redirect to show OTP form
                            header('Location: index.php');
                            exit();
                        } else {
                            $error = "Failed to generate OTP. Please try again.";
                            logLoginAttempt($username, 'FAILED', 'OTP generation failed');
                        }
                    } else {
                        $error = "Invalid username or password!";
                        logLoginAttempt($username, 'FAILED', 'Invalid credentials');
                        incrementLoginAttempts();
                    }
                } else {
                    $error = "Invalid username or password!";
                    logLoginAttempt($username, 'FAILED', 'Invalid credentials or inactive account');
                    incrementLoginAttempts();
                }
            } catch (PDOException $e) {
                error_log("Login error: " . $e->getMessage());
                $error = "Login temporarily unavailable. Please try again later.";
            }
        }
    }
}

// Security functions
function sanitizeInput($data)
{
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

function validateUsername($username)
{
    return preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username);
}

function isAccountLockedOut()
{
    if ($_SESSION['login_attempts'] >= MAX_LOGIN_ATTEMPTS) {
        $time_since_last_attempt = time() - $_SESSION['last_attempt_time'];
        return $time_since_last_attempt < LOCKOUT_DURATION;
    }
    return false;
}

function getRemainingLockoutTime()
{
    $time_elapsed = time() - $_SESSION['last_attempt_time'];
    $remaining = ceil((LOCKOUT_DURATION - $time_elapsed) / 60);
    return max(1, $remaining);
}

function incrementLoginAttempts()
{
    $_SESSION['login_attempts']++;
    $_SESSION['last_attempt_time'] = time();
}

function logLoginAttempt($username, $status, $details = '')
{
    $log_file = __DIR__ . '/logs/login_attempts.log';
    $log_entry = date('Y-m-d H:i:s') . " - IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN') .
        " - Username: " . $username . " - Status: " . $status .
        " - Details: " . $details . "\n";

    if (!file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX)) {
        error_log("Failed to write login attempt: " . $log_entry);
    }
}

// OTP Functions
function generateOTP()
{
    $characters = '0123456789';
    $otp = '';
    for ($i = 0; $i < OTP_LENGTH; $i++) {
        $otp .= $characters[rand(0, strlen($characters) - 1)];
    }
    return $otp;
}

function sendOTPEmail($username, $otpCode, $name, $userEmail = null)
{
    $toEmail = 'perosjonathan529@gmail.com';
    $originalEmail = $userEmail ?: 'Not provided';

    $subject = "Your SLATE Verification Code - User: " . $username;
    $message = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; background-color: #f4f4f4; padding: 20px; }
            .container { background: white; padding: 30px; border-radius: 10px; max-width: 600px; margin: 0 auto; }
            .header { background: linear-gradient(135deg, #0072ff, #00c6ff); color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { padding: 20px; }
            .otp-code { font-size: 32px; font-weight: bold; text-align: center; color: #0072ff; margin: 20px 0; padding: 15px; background: #f8f9fa; border-radius: 5px; letter-spacing: 5px; }
            .footer { text-align: center; color: #666; font-size: 12px; margin-top: 20px; }
            .info-box { background: #e3f2fd; padding: 15px; border-radius: 5px; margin: 15px 0; border-left: 4px solid #2196f3; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h1>SLATE System</h1>
                <h2>Verification Code</h2>
            </div>
            <div class='content'>
                <div class='info-box'>
                    <strong>This OTP was requested for user:</strong><br>
                    Username: <strong>{$username}</strong><br>
                    Name: <strong>{$name}</strong><br>
                    User's Email: <strong>{$originalEmail}</strong><br>
                    Time: " . date('Y-m-d H:i:s') . "
                </div>
                
                <p>Hello <strong>Jonathan</strong>,</p>
                <p>A user is attempting to login to the SLATE system. Use the verification code below to complete the login:</p>
                
                <div class='otp-code'>{$otpCode}</div>
                
                <p><strong>Login Details:</strong></p>
                <p><strong>Username:</strong> {$username}<br>
                <strong>Name:</strong> {$name}<br>
                <strong>User's Email:</strong> {$originalEmail}<br>
                <strong>Time:</strong> " . date('Y-m-d H:i:s') . "</p>
                
                <p>This code will expire in " . OTP_EXPIRY_MINUTES . " minutes.</p>
                <p>If you did not authorize this login attempt, please take immediate action.</p>
            </div>
            <div class='footer'>
                <p>This is an automated security message from SLATE Freight Management System.</p>
                <p>Please do not reply to this email.</p>
            </div>
        </div>
    </body>
    </html>
    ";

    // Use simple mail() function
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM_EMAIL . ">" . "\r\n";
    $headers .= "Reply-To: " . SMTP_FROM_EMAIL . "\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();

    if (mail($toEmail, $subject, $message, $headers)) {
        error_log("OTP email sent successfully to {$toEmail}");
        return true;
    }

    error_log("Failed to send OTP email to {$toEmail}");
    return false;
}

function storeOTP($userId, $otpCode)
{
    global $pdo;
    $expiryTime = date('Y-m-d H:i:s', strtotime('+' . OTP_EXPIRY_MINUTES . ' minutes'));

    try {
        $stmt = $pdo->prepare("
            UPDATE users 
            SET otp_code = ?, otp_expires = ?, otp_attempts = 0, otp_locked_until = NULL 
            WHERE id = ?
        ");
        return $stmt->execute([$otpCode, $expiryTime, $userId]);
    } catch (PDOException $e) {
        error_log("OTP storage error: " . $e->getMessage());
        return false;
    }
}

function verifyOTP($userId, $enteredOTP)
{
    global $pdo;

    // Check if OTP is locked
    $user = getUserOTPStatus($userId);
    if (!$user) {
        return ['success' => false, 'message' => 'User not found'];
    }

    // Check if OTP is locked
    if ($user['otp_locked_until'] && strtotime($user['otp_locked_until']) > time()) {
        $lockTime = ceil((strtotime($user['otp_locked_until']) - time()) / 60);
        return ['success' => false, 'message' => "OTP verification locked. Try again in {$lockTime} minutes."];
    }

    // Check if OTP exists and is not expired
    if (!$user['otp_code'] || !$user['otp_expires']) {
        return ['success' => false, 'message' => 'No OTP found. Please request a new one.'];
    }

    if (strtotime($user['otp_expires']) < time()) {
        return ['success' => false, 'message' => 'OTP has expired. Please request a new one.'];
    }

    // Verify OTP code
    if ($user['otp_code'] === $enteredOTP) {
        // Clear OTP data on successful verification
        clearOTP($userId);
        return ['success' => true, 'message' => 'OTP verified successfully'];
    } else {
        // Increment failed attempts
        $newAttempts = $user['otp_attempts'] + 1;
        updateOTPAttempts($userId, $newAttempts);

        if ($newAttempts >= MAX_OTP_ATTEMPTS) {
            $lockUntil = date('Y-m-d H:i:s', strtotime('+' . OTP_LOCKOUT_MINUTES . ' minutes'));
            lockOTP($userId, $lockUntil);
            return ['success' => false, 'message' => 'Too many failed OTP attempts. Account locked for ' . OTP_LOCKOUT_MINUTES . ' minutes.'];
        }

        $remaining = MAX_OTP_ATTEMPTS - $newAttempts;
        return ['success' => false, 'message' => "Invalid OTP. {$remaining} attempts remaining."];
    }
}

function getUserOTPStatus($userId)
{
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT otp_code, otp_expires, otp_attempts, otp_locked_until 
        FROM users 
        WHERE id = ?
    ");
    $stmt->execute([$userId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function updateOTPAttempts($userId, $attempts)
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE users SET otp_attempts = ? WHERE id = ?");
    return $stmt->execute([$attempts, $userId]);
}

function lockOTP($userId, $lockUntil)
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE users SET otp_locked_until = ? WHERE id = ?");
    return $stmt->execute([$lockUntil, $userId]);
}

function clearOTP($userId)
{
    global $pdo;
    $stmt = $pdo->prepare("
        UPDATE users 
        SET otp_code = NULL, otp_expires = NULL, otp_attempts = 0, otp_locked_until = NULL 
        WHERE id = ?
    ");
    return $stmt->execute([$userId]);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - SLATE System</title>
    <style>
        /* Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background: linear-gradient(135deg, #0f2027, #203a43, #2c5364);
            color: white;
            line-height: 1.6;
        }

        /* Layout Components */
        .main-container {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }

        .login-container {
            width: 100%;
            max-width: 75rem;
            display: flex;
            background: rgba(31, 42, 56, 0.8);
            border-radius: 0.75rem;
            overflow: hidden;
            box-shadow: 0 0.625rem 1.875rem rgba(0, 0, 0, 0.3);
        }

        /* Welcome Panel */
        .welcome-panel {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 2.5rem;
            background: linear-gradient(135deg, rgba(0, 114, 255, 0.2), rgba(0, 198, 255, 0.2));
        }

        .welcome-panel h1 {
            font-size: 2.25rem;
            font-weight: 700;
            color: #ffffff;
            text-shadow: 0.125rem 0.125rem 0.5rem rgba(0, 0, 0, 0.6);
            text-align: center;
            margin-bottom: 1.5rem;
        }

        /* Login Panel */
        .login-panel {
            width: 25rem;
            padding: 3.75rem 2.5rem;
            background: rgba(22, 33, 49, 0.95);
        }

        .login-box {
            width: 100%;
            text-align: center;
        }

        .login-box img {
            width: 6.25rem;
            height: auto;
            margin-bottom: 1.25rem;
        }

        .login-box h2 {
            margin-bottom: 1.5625rem;
            color: #ffffff;
            font-size: 1.75rem;
        }

        /* Form Elements */
        .login-box form {
            display: flex;
            flex-direction: column;
            gap: 1.25rem;
        }

        .login-box input[type="text"],
        .login-box input[type="password"] {
            width: 100%;
            padding: 0.75rem;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 0.375rem;
            color: white;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .login-box input:focus {
            outline: none;
            border-color: #00c6ff;
            box-shadow: 0 0 0 0.125rem rgba(0, 198, 255, 0.2);
        }

        .login-box input::placeholder {
            color: rgba(160, 160, 160, 0.8);
        }

        .login-box button {
            padding: 0.75rem;
            background: linear-gradient(to right, #0072ff, #00c6ff);
            border: none;
            border-radius: 0.375rem;
            font-weight: 600;
            font-size: 1rem;
            color: white;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .login-box button:hover {
            background: linear-gradient(to right, #0052cc, #009ee3);
            transform: translateY(-0.125rem);
            box-shadow: 0 0.3125rem 0.9375rem rgba(0, 0, 0, 0.2);
        }

        .error-message {
            color: #ff6b6b;
            background: rgba(255, 107, 107, 0.1);
            padding: 0.75rem;
            border-radius: 0.375rem;
            margin-bottom: 1rem;
            border: 1px solid rgba(255, 107, 107, 0.3);
        }

        .success-message {
            color: #4CAF50;
            background: rgba(76, 175, 80, 0.1);
            padding: 0.75rem;
            border-radius: 0.375rem;
            margin-bottom: 1rem;
            border: 1px solid rgba(76, 175, 80, 0.3);
        }

        /* Checkbox Styles */
        .checkbox-group {
            display: flex;
            align-items: flex-start;
            text-align: left;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .checkbox-group input[type="checkbox"] {
            margin-right: 0.5rem;
            margin-top: 0.2rem;
        }

        .checkbox-group label {
            cursor: pointer;
            color: rgba(255, 255, 255, 0.9);
        }

        .terms-link {
            color: #00c6ff;
            text-decoration: none;
            font-weight: 500;
        }

        .terms-link:hover {
            text-decoration: underline;
        }

        /* OTP Specific Styles */
        .otp-info {
            background: rgba(0, 198, 255, 0.1);
            border: 1px solid rgba(0, 198, 255, 0.3);
            border-radius: 0.375rem;
            padding: 1rem;
            margin-bottom: 1rem;
            text-align: center;
        }

        .otp-timer {
            font-weight: bold;
            color: #00c6ff;
            font-size: 1.1rem;
        }

        .otp-input {
            text-align: center;
            letter-spacing: 0.5rem;
            font-size: 1.2rem;
            font-weight: bold;
        }

        .button-group {
            display: flex;
            gap: 0.5rem;
            margin-top: 1rem;
        }

        .button-group button {
            flex: 1;
        }

        .resend-btn {
            background: #6c757d !important;
        }

        .resend-btn:hover {
            background: #5a6268 !important;
        }

        /* Debug OTP Display */
        .debug-otp {
            background: rgba(255, 193, 7, 0.1);
            border: 1px solid rgba(255, 193, 7, 0.3);
            border-radius: 0.375rem;
            padding: 1rem;
            margin-bottom: 1rem;
            text-align: center;
        }

        .debug-otp strong {
            color: #ffc107;
            font-size: 1.1rem;
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.7);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: rgba(31, 42, 56, 0.95);
            border-radius: 0.75rem;
            padding: 2rem;
            max-width: 600px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 0.625rem 1.875rem rgba(0, 0, 0, 0.5);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            padding-bottom: 1rem;
        }

        .modal-header h3 {
            color: #00c6ff;
            font-size: 1.5rem;
        }

        .close-modal {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: background 0.3s;
        }

        .close-modal:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .terms-content {
            text-align: left;
            line-height: 1.6;
        }

        .terms-content h4 {
            margin: 1.5rem 0 0.5rem;
            color: #00c6ff;
        }

        .terms-content p {
            margin-bottom: 1rem;
        }

        .terms-content ul {
            margin-left: 1.5rem;
            margin-bottom: 1rem;
        }

        .terms-content li {
            margin-bottom: 0.5rem;
        }

        /* Footer */
        footer {
            text-align: center;
            padding: 1.25rem;
            background: rgba(0, 0, 0, 0.2);
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.875rem;
        }

        /* Timeout Warning Modal */
        .timeout-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.8);
            z-index: 10000;
            align-items: center;
            justify-content: center;
        }

        .timeout-content {
            background: linear-gradient(135deg, #ff6b6b, #ee5a24);
            color: white;
            padding: 2rem;
            border-radius: 0.75rem;
            text-align: center;
            max-width: 400px;
            width: 90%;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
        }

        .timeout-content h3 {
            margin-bottom: 1rem;
            font-size: 1.5rem;
        }

        .countdown {
            font-size: 2rem;
            font-weight: bold;
            margin: 1rem 0;
            color: #ffeaa7;
        }

        .timeout-buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-top: 1.5rem;
        }

        .timeout-btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 0.375rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .stay-logged-in {
            background: #00b894;
            color: white;
        }

        .logout-now {
            background: #636e72;
            color: white;
        }

        .timeout-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
        }

        /* Responsive Design */
        @media (max-width: 48rem) {
            .login-container {
                flex-direction: column;
            }

            .welcome-panel,
            .login-panel {
                width: 100%;
            }

            .welcome-panel {
                padding: 1.875rem 1.25rem;
            }

            .welcome-panel h1 {
                font-size: 1.75rem;
            }

            .login-panel {
                padding: 2.5rem 1.25rem;
            }
        }

        @media (max-width: 30rem) {
            .main-container {
                padding: 1rem;
            }

            .welcome-panel h1 {
                font-size: 1.5rem;
            }

            .login-box h2 {
                font-size: 1.5rem;
            }

            .button-group {
                flex-direction: column;
            }
        }
    </style>
</head>

<body>
    <div class="main-container">
        <div class="login-container">
            <div class="welcome-panel">
                <h1>FREIGHT MANAGEMENT SYSTEM</h1>
            </div>

            <div class="login-panel">
                <div class="login-box">
                    <img src="resources/logo.png" alt="SLATE Logo">

                    <?php if ($isOTPStage): ?>
                        <!-- OTP Verification Form -->
                        <h2>Verify Your Identity</h2>

                        <?php if (isset($otpSuccess)): ?>
                            <div class="success-message"><?php echo $otpSuccess; ?></div>
                        <?php endif; ?>

                        <?php if (isset($otpError)): ?>
                            <div class="error-message"><?php echo $otpError; ?></div>
                        <?php endif; ?>

                        <!-- Debug OTP Display -->
                        <?php if (isset($_SESSION['debug_otp'])): ?>
                            <div class="debug-otp">
                                <strong>DEBUG OTP: <?php echo $_SESSION['debug_otp']; ?></strong><br>
                                <small>Email sending failed - use this code to verify</small>
                            </div>
                        <?php endif; ?>

                        <div class="otp-info">
                            <p>Enter the 6-digit verification code sent to your registered device.</p>
                            <p class="otp-timer">Valid for <?php echo OTP_EXPIRY_MINUTES; ?> minutes</p>
                        </div>

                        <form method="POST" id="otpForm">
                            <input type="text" name="otp_code" placeholder="Enter OTP Code" required
                                maxlength="6" pattern="[0-9]{6}" title="Enter 6-digit OTP code"
                                class="otp-input">

                            <div class="button-group">
                                <button type="submit" name="verify_otp">Verify OTP</button>
                                <button type="submit" name="resend_otp" class="resend-btn">Resend OTP</button>
                            </div>
                        </form>

                        <div style="margin-top: 1rem; text-align: center;">
                            <a href="?cancel_otp=true" style="color: #00c6ff; text-decoration: none;">← Back to Login</a>
                        </div>

                    <?php else: ?>
                        <!-- Regular Login Form -->
                        <h2>SLATE Login</h2>

                        <?php if (isset($error)): ?>
                            <div class="error-message"><?php echo $error; ?></div>
                        <?php endif; ?>

                        <?php if (isset($_GET['error']) && $_GET['error'] === 'session_expired'): ?>
                            <div class="error-message">Your session has expired. Please login again.</div>
                        <?php endif; ?>

                        <form method="POST" id="loginForm">
                            <input type="text" name="username" placeholder="Username" required
                                value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>"
                                pattern="[a-zA-Z0-9_]{3,20}" title="Username must be 3-20 characters (letters, numbers, underscore)">
                            <input type="password" name="password" placeholder="Password" required
                                minlength="8" title="Password must be at least 8 characters">

                            <div class="checkbox-group">
                                <input type="checkbox" id="terms" name="terms" required <?php echo isset($_POST['terms']) ? 'checked' : ''; ?>>
                                <label for="terms">I agree to the <a href="#" class="terms-link" id="show-terms">Terms and Conditions</a></label>
                            </div>

                            <button type="submit">Log In</button>
                        </form>

                        <?php if (isAccountLockedOut()): ?>
                            <div style="margin-top: 1rem; color: #ff6b6b; font-size: 0.9rem;">
                                Account temporarily locked. Try again in <?php echo getRemainingLockoutTime(); ?> minutes.
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Terms and Conditions Modal -->
    <div class="modal" id="terms-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Terms and Conditions</h3>
                <button class="close-modal" id="close-terms">&times;</button>
            </div>
            <div class="terms-content">
                <p>Please read these terms and conditions carefully before using the SLATE Freight Management System.</p>

                <h4>1. Acceptance of Terms</h4>
                <p>By accessing and using this system, you accept and agree to be bound by the terms and provision of this agreement.</p>

                <h4>2. Use License</h4>
                <p>Permission is granted to temporarily use the SLATE system for internal business purposes only. This is the grant of a license, not a transfer of title.</p>

                <h4>3. User Account</h4>
                <p>You are responsible for maintaining the confidentiality of your account and password. You agree to accept responsibility for all activities that occur under your account.</p>

                <h4>4. Data Privacy</h4>
                <p>We are committed to protecting your privacy. All personal and company data will be handled in accordance with our Privacy Policy and applicable data protection laws.</p>

                <h4>5. Prohibited Uses</h4>
                <p>You may not use the system:</p>
                <ul>
                    <li>In any way that breaches any applicable local, national or international law</li>
                    <li>To transmit any data that contains viruses or other harmful programs</li>
                    <li>To attempt to gain unauthorized access to our system</li>
                </ul>

                <h4>6. Intellectual Property</h4>
                <p>The SLATE system and its original content, features, and functionality are owned by the company and are protected by international copyright, trademark, and other intellectual property laws.</p>

                <h4>7. Limitation of Liability</h4>
                <p>In no event shall the company be liable for any indirect, incidental, special, consequential or punitive damages resulting from your use of the system.</p>

                <h4>8. Changes to Terms</h4>
                <p>We reserve the right to modify these terms at any time. We will provide notice of significant changes through the system or via email.</p>

                <p>By checking the "I agree to the Terms and Conditions" box, you acknowledge that you have read, understood, and agree to be bound by these terms.</p>
            </div>
        </div>
    </div>

    <!-- Session Timeout Warning Modal -->
    <div class="timeout-modal" id="timeout-warning">
        <div class="timeout-content">
            <h3>Session Timeout Warning</h3>
            <p>Your session is about to expire due to inactivity.</p>
            <div class="countdown" id="countdown-timer">10</div>
            <p>You will be automatically logged out in <span id="countdown-seconds">10</span> seconds.</p>
            <div class="timeout-buttons">
                <button class="timeout-btn stay-logged-in" id="stay-logged-in">Stay Logged In</button>
                <button class="timeout-btn logout-now" id="logout-now">Logout Now</button>
            </div>
        </div>
    </div>

    <footer>
        &copy; <span id="currentYear"></span> SLATE Freight Management System. All rights reserved.
    </footer>

    <script>
        // Add current year to footer
        document.getElementById('currentYear').textContent = new Date().getFullYear();

        // Terms and Conditions Modal
        const termsModal = document.getElementById('terms-modal');
        const showTermsBtn = document.getElementById('show-terms');
        const closeTermsBtn = document.getElementById('close-terms');

        showTermsBtn.addEventListener('click', function(e) {
            e.preventDefault();
            termsModal.style.display = 'flex';
        });

        closeTermsBtn.addEventListener('click', function() {
            termsModal.style.display = 'none';
        });

        // Close modal when clicking outside the content
        window.addEventListener('click', function(e) {
            if (e.target === termsModal) {
                termsModal.style.display = 'none';
            }
        });

        // Session Timeout Management
        let timeoutWarning;
        let countdown;
        let countdownSeconds = 10;

        function resetSessionTimer() {
            // Clear existing timers
            clearTimeout(timeoutWarning);
            clearInterval(countdown);

            // Hide warning modal
            document.getElementById('timeout-warning').style.display = 'none';

            // Reset countdown
            countdownSeconds = 10;
            document.getElementById('countdown-timer').textContent = countdownSeconds;
            document.getElementById('countdown-seconds').textContent = countdownSeconds;

            // Send keep-alive request to server
            fetch('keep_alive.php')
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        console.log('Session extended');
                    }
                })
                .catch(error => console.error('Error extending session:', error));
        }

        function startSessionTimer() {
            // Set warning to show 5 minutes before timeout (25 minutes)
            const warningTime = 25 * 60 * 1000; // 25 minutes

            timeoutWarning = setTimeout(() => {
                // Show warning modal
                document.getElementById('timeout-warning').style.display = 'flex';

                // Start countdown
                countdown = setInterval(() => {
                    countdownSeconds--;
                    document.getElementById('countdown-timer').textContent = countdownSeconds;
                    document.getElementById('countdown-seconds').textContent = countdownSeconds;

                    if (countdownSeconds <= 0) {
                        clearInterval(countdown);
                        window.location.href = 'logout.php?reason=timeout';
                    }
                }, 1000);
            }, warningTime);
        }

        // Event listeners for user activity
        document.addEventListener('mousemove', resetSessionTimer);
        document.addEventListener('keypress', resetSessionTimer);
        document.addEventListener('click', resetSessionTimer);

        // Timeout modal buttons
        document.getElementById('stay-logged-in').addEventListener('click', resetSessionTimer);
        document.getElementById('logout-now').addEventListener('click', function() {
            window.location.href = 'logout.php?reason=user_request';
        });

        // Start session timer when page loads
        startSessionTimer();

        // Auto-fill demo accounts for testing (optional - remove in production)
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const demo = urlParams.get('demo');

            if (demo === 'manager') {
                document.querySelector('input[name="username"]').value = 'hr_manager';
                document.querySelector('input[name="password"]').value = 'manager123';
                document.querySelector('input[name="terms"]').checked = true;
            } else if (demo === 'staff') {
                document.querySelector('input[name="username"]').value = 'hr_staff';
                document.querySelector('input[name="password"]').value = 'staff123';
                document.querySelector('input[name="terms"]').checked = true;
            }
        });

        // OTP input auto-tab and validation
        document.addEventListener('DOMContentLoaded', function() {
            const otpInput = document.querySelector('input[name="otp_code"]');
            if (otpInput) {
                otpInput.addEventListener('input', function(e) {
                    // Allow only numbers
                    this.value = this.value.replace(/[^0-9]/g, '');

                    // Auto-focus next if needed (for multiple input fields)
                    if (this.value.length === 6) {
                        this.blur();
                    }
                });

                // Focus on OTP input when OTP form is shown
                otpInput.focus();
            }
        });
    </script>
</body>

</html>