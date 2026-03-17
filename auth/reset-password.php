<?php
session_start();

// Include database connection
require_once '../includes/db_connect.php';

// Initialize variables
$token = $_GET['token'] ?? '';
$email = '';
$message = '';
$message_type = 'error';
$show_form = false;

// Validate token on GET request
if ($_SERVER["REQUEST_METHOD"] == "GET") {
    if (empty($token)) {
        $message = "Invalid or missing reset token.";
    } else {
        try {
            // Check if token exists and hasn't expired
            $stmt = $conn->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > NOW()");
            $stmt->bind_param("s", $token);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $email = $row['email'];
                $show_form = true;
            } else {
                $message = "Invalid or expired reset token. Please request a new password reset link.";
            }

            $stmt->close();
        } catch (mysqli_sql_exception $e) {
            error_log("Token validation error: " . $e->getMessage());
            $message = "An error occurred. Please try again.";
        }
    }
}

// Handle POST request (password reset)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $token = $_POST['token'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($token)) {
        $message = "Invalid reset token.";
    } elseif (empty($password) || empty($confirm_password)) {
        $message = "Please enter both password fields.";
    } elseif ($password !== $confirm_password) {
        $message = "Passwords do not match.";
    } elseif (strlen($password) < 8) {
        $message = "Password must be at least 8 characters long.";
    } else {
        try {
            // Verify token again
            $verify_stmt = $conn->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > NOW()");
            $verify_stmt->bind_param("s", $token);
            $verify_stmt->execute();
            $verify_result = $verify_stmt->get_result();

            if ($verify_result->num_rows > 0) {
                $row = $verify_result->fetch_assoc();
                $email = $row['email'];

                // Hash new password
                $password_hash = password_hash($password, PASSWORD_DEFAULT);

                // Update user's password
                $update_stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
                $update_stmt->bind_param("ss", $password_hash, $email);

                if ($update_stmt->execute()) {
                    // Delete used token
                    $delete_stmt = $conn->prepare("DELETE FROM password_resets WHERE token = ?");
                    $delete_stmt->bind_param("s", $token);
                    $delete_stmt->execute();
                    $delete_stmt->close();

                    // Redirect to login with success message
                    header("Location: login.php?success=password_reset");
                    exit;
                } else {
                    $message = "Failed to update password. Please try again.";
                }

                $update_stmt->close();
            } else {
                $message = "Invalid or expired reset token. Please request a new password reset link.";
            }

            $verify_stmt->close();
        } catch (mysqli_sql_exception $e) {
            error_log("Password reset error: " . $e->getMessage());
            $message = "An error occurred. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Mwambo Accounts</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body,
        html {
            margin: 0;
            padding: 0;
            font-family: 'Poppins', sans-serif;
            height: 100%;
            overflow: hidden;
        }

        .container {
            display: flex;
            height: 100%;
        }

        .left-panel {
            flex: 1;
            background: linear-gradient(135deg, #0f1c32 0%, #153259 100%);
            color: white;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 40px;
            box-sizing: border-box;
            position: relative;
            overflow: hidden;
        }

        .left-panel::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-image: url('https://images.unsplash.com/photo-1554224155-6726b3ff858f?ixlib=rb-4.0.3&auto=format&fit=crop&w=1600&q=80');
            background-size: cover;
            background-position: center;
            opacity: 0.15;
            filter: brightness(0.8);
        }

        .left-panel-content {
            max-width: 500px;
            text-align: center;
            position: relative;
            z-index: 1;
        }

        .left-panel h1 {
            font-size: 3.2em;
            font-weight: 700;
            margin-bottom: 15px;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        }

        .left-panel .system-name {
            font-size: 2.8em;
            color: #4dabf7;
            font-weight: 700;
            margin-bottom: 20px;
            letter-spacing: 1px;
        }

        .left-panel p {
            font-size: 1.2em;
            font-weight: 400;
            color: #e2e8f0;
            line-height: 1.6;
            margin-bottom: 40px;
        }

        .features-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-top: 30px;
        }

        .feature-box {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            padding: 25px 20px;
            text-align: center;
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .feature-box:hover {
            background: rgba(255, 255, 255, 0.15);
            transform: translateY(-5px);
            border-color: rgba(77, 171, 247, 0.4);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.2);
        }

        .feature-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            background: rgba(77, 171, 247, 0.1);
            border: 2px solid rgba(77, 171, 247, 0.3);
        }

        .feature-icon i {
            font-size: 1.8em;
            color: #4dabf7;
        }

        .feature-box h3 {
            font-size: 1.1em;
            font-weight: 600;
            margin: 0 0 8px 0;
            color: white;
        }

        .feature-box p {
            font-size: 0.9em;
            color: #cbd5e0;
            margin: 0;
            line-height: 1.4;
        }

        .right-panel {
            flex: 1;
            background-color: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 40px;
            box-sizing: border-box;
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
        }

        .reset-form-box {
            width: 100%;
            max-width: 480px;
            background: white;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .reset-form-box:hover {
            transform: translateY(-5px);
        }

        .reset-form-box h2 {
            font-size: 2.5em;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 10px;
            text-align: center;
        }

        .form-subtitle {
            text-align: center;
            color: #64748b;
            margin-bottom: 30px;
            font-size: 1.1em;
        }

        .form-group {
            margin-bottom: 24px;
            text-align: left;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #334155;
            font-size: 0.95em;
        }

        .form-group input {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            box-sizing: border-box;
            font-size: 16px;
            transition: all 0.3s ease;
            background: #f8fafc;
        }

        .form-group input:focus {
            outline: none;
            border-color: #4dabf7;
            background: white;
            box-shadow: 0 0 0 3px rgba(77, 171, 247, 0.1);
        }

        .password-wrapper {
            position: relative;
        }

        .password-toggle {
            position: absolute;
            right: 15px;
            top: 14px;
            cursor: pointer;
            color: #94a3b8;
            transition: color 0.2s ease;
            background: none;
            border: none;
            padding: 0;
        }

        .password-toggle:hover {
            color: #4dabf7;
        }

        .btn-primary {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, #4dabf7 0%, #339af0 100%);
            border: none;
            color: white;
            font-size: 18px;
            font-weight: 600;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #339af0 0%, #228be6 100%);
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(77, 171, 247, 0.3);
        }

        .btn-primary:active {
            transform: translateY(0);
        }

        .message-container {
            padding: 16px;
            margin-bottom: 25px;
            border-radius: 10px;
            text-align: center;
            font-weight: 600;
            animation: slideDown 0.3s ease-out;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .message-error {
            background: linear-gradient(135deg, #ffeaea 0%, #ffd6d6 100%);
            color: #c92a2a;
            border: 1px solid #f5c6cb;
        }

        .message-success {
            background: linear-gradient(135deg, #d4f8d4 0%, #b8e6b8 100%);
            color: #2b8a3e;
            border: 1px solid #c3e6cb;
        }

        .back-link {
            margin-top: 25px;
            font-size: 15px;
            text-align: center;
            color: #64748b;
        }

        .back-link a {
            color: #4dabf7;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s ease;
        }

        .back-link a:hover {
            color: #228be6;
            text-decoration: underline;
        }

        .security-note {
            font-size: 12px;
            color: #94a3b8;
            text-align: center;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #e2e8f0;
        }

        @media (max-width: 768px) {
            .container {
                flex-direction: column;
            }

            .left-panel,
            .right-panel {
                min-height: 50vh;
                padding: 20px;
            }

            .left-panel {
                text-align: center;
            }

            .left-panel h1 {
                font-size: 2.2em;
            }

            .left-panel .system-name {
                font-size: 2em;
            }

            .left-panel p {
                font-size: 1em;
            }

            .features-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }

            .reset-form-box {
                padding: 25px;
                margin: 0 15px;
            }

            .reset-form-box h2 {
                font-size: 2em;
            }
        }

        .password-strength {
            height: 4px;
            background: #e2e8f0;
            border-radius: 2px;
            margin-top: 5px;
            overflow: hidden;
        }

        .strength-bar {
            height: 100%;
            width: 0%;
            transition: width 0.3s ease;
            border-radius: 2px;
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body>
    <div class="container">
        <div class="left-panel">
            <div class="left-panel-content">
                <h1>Create New Password</h1>
                <div class="system-name">Mwambo Accounts</div>
                <p>Your security is our priority. Create a strong password that you haven't used before.</p>

                <div class="features-grid">
                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-key"></i>
                        </div>
                        <h3>Strong Passwords</h3>
                        <p>Use a mix of letters, numbers, and special characters for maximum security</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <h3>One-Time Link</h3>
                        <p>This reset link can only be used once and expires after 1 hour</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <h3>Encrypted</h3>
                        <p>All passwords are hashed and encrypted before storage</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <h3>Instant Update</h3>
                        <p>Your new password will be active immediately after reset</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="right-panel">
            <div class="reset-form-box">
                <h2>Reset Password</h2>
                <p class="form-subtitle">
                    <?= $show_form ? 'Create your new password' : 'Invalid or expired token' ?>
                </p>

                <?php if ($message): ?>
                    <div class="message-container <?= $message_type === 'error' ? 'message-error' : 'message-success' ?>">
                        <i
                            class="fas <?= $message_type === 'error' ? 'fa-exclamation-circle' : 'fa-check-circle' ?> mr-2"></i>
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <?php if ($show_form): ?>
                    <form action="reset-password.php" method="post" id="resetPasswordForm">
                        <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                        <div class="form-group">
                            <label for="password">New Password</label>
                            <div class="password-wrapper">
                                <input type="password" id="password" name="password" required
                                    placeholder="Enter new password" minlength="8">
                                <button type="button" class="password-toggle" onclick="togglePassword('password')">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="password-strength">
                                <div class="strength-bar" id="passwordStrength"></div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="confirm_password">Confirm Password</label>
                            <div class="password-wrapper">
                                <input type="password" id="confirm_password" name="confirm_password" required
                                    placeholder="Confirm new password" minlength="8">
                                <button type="button" class="password-toggle" onclick="togglePassword('confirm_password')">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-group">
                            <button type="submit" class="btn-primary">
                                <i class="fas fa-sync-alt mr-2"></i> Reset Password
                            </button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="back-link">
                        <a href="forgot-password.php">Request a new reset link</a>
                    </div>
                <?php endif; ?>

                <div class="back-link">
                    <i class="fas fa-arrow-left mr-1"></i> <a href="login.php">Back to Login</a>
                </div>

                <div class="security-note">
                    <i class="fas fa-lock mr-1"></i> Your new password will be encrypted immediately.
                </div>
            </div>
        </div>
    </div>

    <script>
        // Password strength indicator
        document.getElementById('password')?.addEventListener('input', function (e) {
            const password = e.target.value;
            const strengthBar = document.getElementById('passwordStrength');
            let strength = 0;

            if (password.length >= 8) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;

            let width = (strength / 5) * 100;
            let color = '#f56565'; // Red

            if (strength >= 3) color = '#f6ad55'; // Orange
            if (strength >= 4) color = '#68d391'; // Green

            strengthBar.style.width = width + '%';
            strengthBar.style.backgroundColor = color;
        });

        // Toggle password visibility
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const button = field.nextElementSibling;
            const icon = button.querySelector('i');

            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
                button.setAttribute('aria-label', 'Hide password');
            } else {
                field.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
                button.setAttribute('aria-label', 'Show password');
            }
        }

        // Form validation
        document.getElementById('resetPasswordForm')?.addEventListener('submit', function (e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;

            if (password.length < 8) {
                e.preventDefault();
                alert('Password must be at least 8 characters long.');
                return;
            }

            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match. Please check and try again.');
                return;
            }
        });

        // Add focus effects
        const inputs = document.querySelectorAll('input');
        inputs.forEach(input => {
            input.addEventListener('focus', function () {
                this.parentElement.classList.add('focused');
            });

            input.addEventListener('blur', function () {
                this.parentElement.classList.remove('focused');
            });
        });
    </script>
</body>

</html>