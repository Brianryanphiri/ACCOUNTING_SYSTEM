<?php
// Include database connection
require_once '../includes/db_connect.php';

// Initialize message variables
$message = '';
$message_type = 'error';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get form data
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');
    $role = trim($_POST['role'] ?? '');

    // Validate required fields
    if (empty($first_name) || empty($last_name) || empty($username) || empty($email) || empty($password) || empty($confirm_password) || empty($role)) {
        $message = "All fields are required.";
    } elseif ($password !== $confirm_password) {
        $message = "Passwords do not match.";
    } elseif (strlen($password) < 8) {
        $message = "Password must be at least 8 characters long.";
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username)) {
        $message = "Username must be 3-50 characters and can only contain letters, numbers, and underscores.";
    } else {
        try {
            // Check if email already exists
            $check_email_stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $check_email_stmt->bind_param("s", $email);
            $check_email_stmt->execute();
            $check_email_result = $check_email_stmt->get_result();

            // Check if username already exists
            $check_username_stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
            $check_username_stmt->bind_param("s", $username);
            $check_username_stmt->execute();
            $check_username_result = $check_username_stmt->get_result();

            if ($check_email_result->num_rows > 0) {
                $message = "Email already registered. Please use a different email or login.";
            } elseif ($check_username_result->num_rows > 0) {
                $message = "Username already taken. Please choose a different username.";
            } else {
                // Hash the password
                $password_hash = password_hash($password, PASSWORD_DEFAULT);

                // Insert new user with username
                $insert_stmt = $conn->prepare("INSERT INTO users (first_name, last_name, username, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                $insert_stmt->bind_param("ssssss", $first_name, $last_name, $username, $email, $password_hash, $role);

                if ($insert_stmt->execute()) {
                    $message = "Registration successful! You can now login.";
                    $message_type = 'success';

                    // Clear form data
                    $first_name = $last_name = $username = $email = $role = '';
                } else {
                    $message = "Registration failed. Please try again.";
                }

                $insert_stmt->close();
            }

            $check_email_stmt->close();
            $check_username_stmt->close();
        } catch (mysqli_sql_exception $e) {
            $message = "Database Error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Your Account - Mwambo Accounts</title>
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

        .register-form-box {
            width: 100%;
            max-width: 480px;
            background: white;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .register-form-box:hover {
            transform: translateY(-5px);
        }

        .register-form-box h2 {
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

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            box-sizing: border-box;
            font-size: 16px;
            transition: all 0.3s ease;
            background: #f8fafc;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #4dabf7;
            background: white;
            box-shadow: 0 0 0 3px rgba(77, 171, 247, 0.1);
        }

        .form-group input.error,
        .form-group select.error {
            border-color: #f56565;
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

        .login-link {
            margin-top: 25px;
            font-size: 15px;
            text-align: center;
            color: #64748b;
        }

        .login-link a {
            color: #4dabf7;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s ease;
        }

        .login-link a:hover {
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

            .register-form-box {
                padding: 25px;
                margin: 0 15px;
            }

            .register-form-box h2 {
                font-size: 2em;
            }
        }

        /* Password toggle icon */
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 38px;
            cursor: pointer;
            color: #94a3b8;
            transition: color 0.2s ease;
        }

        .password-toggle:hover {
            color: #4dabf7;
        }

        .password-wrapper {
            position: relative;
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body>
    <div class="container">
        <div class="left-panel">
            <div class="left-panel-content">
                <h1>Welcome to</h1>
                <div class="system-name">Mwambo Accounts</div>
                <p>Professional accounting solution designed for modern businesses in Malawi. Streamline your financial
                    management with our comprehensive platform.</p>

                <div class="features-grid">
                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <h3>Bank-Level Security</h3>
                        <p>Military-grade encryption protects your financial data with 256-bit security protocols</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h3>Real-Time Insights</h3>
                        <p>Instant financial reports and analytics to drive your business decisions</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <h3>Role-Based Access</h3>
                        <p>Granular permissions control for team members based on their responsibilities</p>
                    </div>

                    <div class="feature-box">
                        <div class="feature-icon">
                            <i class="fas fa-sync-alt"></i>
                        </div>
                        <h3>Auto Backup & Sync</h3>
                        <p>Automatic data backup and real-time synchronization across all devices</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="right-panel">
            <div class="register-form-box">
                <h2>Create Account</h2>
                <p class="form-subtitle">Join thousands of businesses using Mwambo Accounts</p>

                <?php if ($message): ?>
                    <div class="message-container <?= $message_type === 'success' ? 'message-success' : 'message-error' ?>">
                        <i
                            class="fas <?= $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> mr-2"></i>
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <form action="register.php" method="post" id="registrationForm">
                    <div class="form-group">
                        <label for="first_name">First Name</label>
                        <input type="text" id="first_name" name="first_name" required
                            placeholder="Enter your first name" value="<?= htmlspecialchars($first_name ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="last_name">Last Name</label>
                        <input type="text" id="last_name" name="last_name" required placeholder="Enter your last name"
                            value="<?= htmlspecialchars($last_name ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" required
                            placeholder="Choose a username (letters, numbers, underscores)"
                            value="<?= htmlspecialchars($username ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" required placeholder="you@example.com"
                            value="<?= htmlspecialchars($email ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="password-wrapper">
                            <input type="password" id="password" name="password" required
                                placeholder="Create a strong password">
                            <span class="password-toggle" onclick="togglePassword('password')">
                                <i class="fas fa-eye"></i>
                            </span>
                        </div>
                        <div class="password-strength">
                            <div class="strength-bar" id="passwordStrength"></div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password</label>
                        <div class="password-wrapper">
                            <input type="password" id="confirm_password" name="confirm_password" required
                                placeholder="Re-enter your password">
                            <span class="password-toggle" onclick="togglePassword('confirm_password')">
                                <i class="fas fa-eye"></i>
                            </span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="role">Account Type</label>
                        <select id="role" name="role" required>
                            <option value="">Select your role</option>
                            <option value="Admin" <?= ($role ?? '') === 'Admin' ? 'selected' : '' ?>>Administrator (Full
                                Access)</option>
                            <option value="Accountant" <?= ($role ?? '') === 'Accountant' ? 'selected' : '' ?>>Accountant
                                (Financial Management)</option>
                            <option value="Data Entry Clerk" <?= ($role ?? '') === 'Data Entry Clerk' ? 'selected' : '' ?>>
                                Data Entry Clerk (Limited Access)</option>
                            <option value="Manager" <?= ($role ?? '') === 'Manager' ? 'selected' : '' ?>>Manager (Reporting
                                & Analysis)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-user-plus mr-2"></i> Create Account
                        </button>
                    </div>
                </form>
                <div class="login-link">
                    Already have an account? <a href="login.php">Sign in to Mwambo Accounts</a>
                </div>
                <div class="security-note">
                    <i class="fas fa-lock mr-1"></i> Your data is encrypted and securely stored. We never share your
                    personal information.
                </div>
            </div>
        </div>
    </div>

    <script>
        // Password strength indicator
        document.getElementById('password').addEventListener('input', function (e) {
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
            const icon = field.nextElementSibling.querySelector('i');

            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                field.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        // Form validation
        document.getElementById('registrationForm').addEventListener('submit', function (e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const email = document.getElementById('email').value;
            const username = document.getElementById('username').value;

            // Username validation
            const usernameRegex = /^[a-zA-Z0-9_]{3,50}$/;
            if (!usernameRegex.test(username)) {
                e.preventDefault();
                alert('Username must be 3-50 characters and can only contain letters, numbers, and underscores.');
                return;
            }

            // Password validation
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

            // Email validation
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                e.preventDefault();
                alert('Please enter a valid email address.');
                return;
            }

            // Role validation
            const role = document.getElementById('role').value;
            if (!role) {
                e.preventDefault();
                alert('Please select an account type.');
                return;
            }
        });

        // Auto-format first and last name
        document.getElementById('first_name').addEventListener('input', function (e) {
            if (this.value.length === 1) {
                this.value = this.value.toUpperCase();
            }
        });

        document.getElementById('last_name').addEventListener('input', function (e) {
            if (this.value.length === 1) {
                this.value = this.value.toUpperCase();
            }
        });

        // Add focus effects
        const inputs = document.querySelectorAll('input, select');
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