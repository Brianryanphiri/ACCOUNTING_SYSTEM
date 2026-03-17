<?php
// Include database connection
require_once '../includes/db_connect.php';

// Initialize message variables
$message = '';
$message_type = 'error';

// Create password_resets table if it doesn't exist
$create_table_sql = "CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    token VARCHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_token (token),
    INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

$conn->query($create_table_sql);

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = trim($_POST['email'] ?? '');

    if (empty($email)) {
        $message = "Please enter your email address.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
    } else {
        try {
            // Check if email exists in users table
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                // Generate secure token
                $token = bin2hex(random_bytes(32));
                $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));

                // Delete any existing tokens for this email
                $delete_stmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
                $delete_stmt->bind_param("s", $email);
                $delete_stmt->execute();
                $delete_stmt->close();

                // Insert new token
                $insert_stmt = $conn->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
                $insert_stmt->bind_param("sss", $email, $token, $expires_at);
                $insert_stmt->execute();
                $insert_stmt->close();

                // Build reset link
                $reset_link = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") .
                    "://" . $_SERVER['HTTP_HOST'] .
                    rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') .
                    "/reset-password.php?token=" . $token;

                // Email subject and message
                $subject = "Password Reset Request - Mwambo Accounts";
                $message_body = "Hello,\n\n";
                $message_body .= "You have requested to reset your password for Mwambo Accounts.\n\n";
                $message_body .= "Please click the link below to reset your password:\n";
                $message_body .= $reset_link . "\n\n";
                $message_body .= "This link will expire in 1 hour.\n\n";
                $message_body .= "If you did not request this password reset, please ignore this email.\n\n";
                $message_body .= "Best regards,\n";
                $message_body .= "Mwambo Accounts Team";

                $headers = "From: noreply@" . $_SERVER['HTTP_HOST'] . "\r\n" .
                    "Reply-To: support@" . $_SERVER['HTTP_HOST'] . "\r\n" .
                    "X-Mailer: PHP/" . phpversion();

                // Send email
                if (mail($email, $subject, $message_body, $headers)) {
                    $message = "If that email exists in our system, a password reset link has been sent.";
                    $message_type = 'success';
                } else {
                    $message = "Failed to send email. Please try again later.";
                    $message_type = 'error';
                }
            } else {
                // Don't reveal if email exists or not - show same message
                $message = "If that email exists in our system, a password reset link has been sent.";
                $message_type = 'success';
            }

            $stmt->close();
        } catch (mysqli_sql_exception $e) {
            $message = "Database Error: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Mwambo Accounts</title>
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

        .forgot-form-box {
            width: 100%;
            max-width: 480px;
            background: white;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .forgot-form-box:hover {
            transform: translateY(-5px);
        }

        .forgot-form-box h2 {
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

        .form-group input.error {
            border-color: #f56565;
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

        .message-success {
            background: linear-gradient(135deg, #d4f8d4 0%, #b8e6b8 100%);
            color: #2b8a3e;
            border: 1px solid #c3e6cb;
        }

        .message-error {
            background: linear-gradient(135deg, #ffeaea 0%, #ffd6d6 100%);
            color: #c92a2a;
            border: 1px solid #f5c6cb;
        }

        .back-to-login {
            margin-top: 25px;
            font-size: 15px;
            text-align: center;
            color: #64748b;
        }

        .back-to-login a {
            color: #4dabf7;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s ease;
        }

        .back-to-login a:hover {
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

            .forgot-form-box {
                padding: 25px;
                margin: 0 15px;
            }

            .forgot-form-box h2 {
                font-size: 2em;
            }
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <div class="left-panel">
            <div class="left-panel-content">
                <h1>Reset Your Password</h1>
                <div class="system-name">Mwambo Accounts</div>
                <p>Don't worry, it happens to the best of us. We'll help you get back into your account securely.</p>

                <div class="features-grid">
                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <h3>Secure Reset</h3>
                        <p>We use encrypted tokens to ensure your account remains protected</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <h3>Limited Time</h3>
                        <p>Reset links expire after 1 hour for your security</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-envelope"></i>
                        </div>
                        <h3>Email Verified</h3>
                        <p>Reset instructions sent to your registered email address</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-lock"></i>
                        </div>
                        <h3>Stay Protected</h3>
                        <p>We never reveal if an email exists in our system</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="right-panel">
            <div class="forgot-form-box">
                <h2>Forgot Password</h2>
                <p class="form-subtitle">Enter your email to reset your password</p>

                <?php if ($message): ?>
                        <div class="message-container <?= $message_type === 'success' ? 'message-success' : 'message-error' ?>">
                            <i class="fas <?= $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> mr-2"></i>
                            <?= htmlspecialchars($message) ?>
                        </div>
                <?php endif; ?>

                <form action="forgot-password.php" method="post" id="forgotForm">
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" required placeholder="you@example.com" autocomplete="email">
                    </div>

                    <div class="form-group">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-paper-plane mr-2"></i> Send Reset Link
                        </button>
                    </div>
                </form>

                <div class="back-to-login">
                    <a href="login.php"><i class="fas fa-arrow-left mr-2"></i> Back to Login</a>
                </div>

                <div class="security-note">
                    <i class="fas fa-lock mr-1"></i> For security reasons, we don't reveal if an email exists in our system
                </div>
            </div>
        </div>
    </div>

    <script>
        // Form validation
        document.getElementById('forgotForm').addEventListener('submit', function(e) {
            const email = document.getElementById('email').value.trim();
            
            // Email validation
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!email) {
                e.preventDefault();
                alert('Please enter your email address.');
            } else if (!emailRegex.test(email)) {
                e.preventDefault();
                alert('Please enter a valid email address.');
            }
        });

        // Auto-focus on email field
        document.addEventListener('DOMContentLoaded', function() {
            const emailField = document.getElementById('email');
            if (emailField) {
                emailField.focus();
            }
        });

        // Add focus effects
        const inputs = document.querySelectorAll('input');
        inputs.forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.classList.add('focused');
            });
            
            input.addEventListener('blur', function() {
                this.parentElement.classList.remove('focused');
            });
        });
    </script>
</body>
</html>