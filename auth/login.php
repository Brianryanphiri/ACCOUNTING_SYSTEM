<?php
session_start();

// Include database connection - UPDATED PATH
require_once '../includes/db_connect.php';

// Initialize message variables
$message = '';
$message_type = 'error';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Check if the email and password keys exist in the POST data
    if (isset($_POST['email']) && isset($_POST['password'])) {
        // Sanitize and validate user input
        $email = trim($_POST['email']);
        $password = trim($_POST['password']);

        // Check if the email and password fields are not empty
        if (!empty($email) && !empty($password)) {
            try {
                // Corrected SQL query to select 'id', 'password_hash', AND 'role'
                $stmt = $conn->prepare("SELECT id, password_hash, role FROM users WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows > 0) {
                    $user = $result->fetch_assoc();
                    // Corrected password verification to use 'password_hash' from the database
                    if (password_verify($password, $user['password_hash'])) {
                        // Set session variables with the correct 'id' and 'role'
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['user_role'] = $user['role'];

                        // Redirect to the loading animation page - UPDATED PATH
                        header("Location: ../includes/loading.php");
                        exit;
                    } else {
                        $message = "Invalid email or password.";
                    }
                } else {
                    $message = "Invalid email or password.";
                }

                $stmt->close();
            } catch (mysqli_sql_exception $e) {
                $message = "Database Error: " . $e->getMessage();
            }
        } else {
            $message = "Please enter both email and password.";
        }
    } else {
        $message = "Please enter both email and password.";
    }

    if (isset($conn)) {
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login to Mwambo Accounts</title>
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

        .login-form-box {
            width: 100%;
            max-width: 480px;
            background: white;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .login-form-box:hover {
            transform: translateY(-5px);
        }

        .login-form-box h2 {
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

        .register-link {
            margin-top: 25px;
            font-size: 15px;
            text-align: center;
            color: #64748b;
        }

        .register-link a {
            color: #4dabf7;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s ease;
        }

        .register-link a:hover {
            color: #228be6;
            text-decoration: underline;
        }

        .forgot-password {
            margin-top: 10px;
            text-align: right;
            font-size: 14px;
        }

        .forgot-password a {
            color: #64748b;
            text-decoration: none;
            transition: color 0.2s ease;
        }

        .forgot-password a:hover {
            color: #4dabf7;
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

            .login-form-box {
                padding: 25px;
                margin: 0 15px;
            }

            .login-form-box h2 {
                font-size: 2em;
            }
        }

        .welcome-user {
            font-size: 1.1em;
            color: #68d391;
            font-weight: 600;
            margin-bottom: 5px;
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body>
    <div class="container">
        <div class="left-panel">
            <div class="left-panel-content">
                <h1>Welcome Back to</h1>
                <div class="system-name">Mwambo Accounts</div>
                <p>Access your professional accounting dashboard and continue managing your financial operations
                    efficiently.</p>

                <div class="features-grid">
                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <h3>Secure Access</h3>
                        <p>Your data is protected with enterprise-grade encryption and secure authentication</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h3>Dashboard Analytics</h3>
                        <p>Access real-time financial insights and performance metrics for informed decisions</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-file-invoice-dollar"></i>
                        </div>
                        <h3>Financial Management</h3>
                        <p>Manage accounts, transactions, and reports from a centralized dashboard</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-users-cog"></i>
                        </div>
                        <h3>Team Collaboration</h3>
                        <p>Work seamlessly with your accounting team using role-based access controls</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="right-panel">
            <div class="login-form-box">
                <h2>Sign In</h2>
                <p class="form-subtitle">Access your Mwambo Accounts dashboard</p>

                <?php if ($message): ?>
                    <div class="message-container <?= $message_type === 'error' ? 'message-error' : 'message-success' ?>">
                        <i class="fas fa-exclamation-circle mr-2"></i>
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <!-- UPDATED FORM ACTION to point to current location -->
                <form action="login.php" method="post" id="loginForm">
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" required placeholder="you@example.com"
                            autocomplete="email">
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="password-wrapper">
                            <input type="password" id="password" name="password" required
                                placeholder="Enter your password" autocomplete="current-password">
                            <button type="button" class="password-toggle" onclick="togglePassword('password')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="forgot-password">
                            <!-- UPDATED LINK -->
                            <a href="../auth/forgot-password.php">Forgot password?</a>
                        </div>
                    </div>

                    <div class="form-group">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-sign-in-alt mr-2"></i> Sign In
                        </button>
                    </div>
                </form>

                <div class="register-link">
                    <!-- UPDATED LINK -->
                    Don't have an account? <a href="register.php">Create one now</a>
                </div>

                <div class="security-note">
                    <i class="fas fa-lock mr-1"></i> Secure login with encrypted connection
                </div>
            </div>
        </div>
    </div>

    <script>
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
        document.getElementById('loginForm').addEventListener('submit', function (e) {
            const email = document.getElementById('email').value.trim();
            const password = document.getElementById('password').value.trim();

            let isValid = true;
            let errorMessage = '';

            // Email validation
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!email) {
                isValid = false;
                errorMessage = 'Please enter your email address.';
            } else if (!emailRegex.test(email)) {
                isValid = false;
                errorMessage = 'Please enter a valid email address.';
            }

            // Password validation
            if (!password) {
                isValid = false;
                errorMessage = 'Please enter your password.';
            }

            if (!isValid) {
                e.preventDefault();
                alert(errorMessage);
            }
        });

        // Auto-focus on email field
        document.addEventListener('DOMContentLoaded', function () {
            const emailField = document.getElementById('email');
            if (emailField) {
                emailField.focus();
            }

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
        });

        // Enter key submits form
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                const activeElement = document.activeElement;
                if (activeElement.tagName === 'INPUT') {
                    document.getElementById('loginForm').submit();
                }
            }
        });

        // Remember email functionality
        document.addEventListener('DOMContentLoaded', function () {
            const emailField = document.getElementById('email');
            const rememberedEmail = localStorage.getItem('mwambo_email');

            if (rememberedEmail && emailField) {
                emailField.value = rememberedEmail;
            }

            // Save email when form is submitted
            document.getElementById('loginForm').addEventListener('submit', function () {
                if (emailField && emailField.value) {
                    localStorage.setItem('mwambo_email', emailField.value);
                }
            });
        });
    </script>
</body>

</html>