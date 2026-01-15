<?php
session_start();
require_once '../../includes/db_connect.php';
require_once '../../includes/header.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../auth/login.php');
    exit;
}

// Fetch user data
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT username, email FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

// Set page variables
$page_title = "Change Password";
$page_section = "profile";
?>

<style>
    .password-container {
        max-width: 500px;
        margin: 0 auto;
    }

    .password-form {
        background: white;
        border-radius: 12px;
        border: 1px solid #e5e7eb;
        padding: 2rem;
    }

    .form-group {
        margin-bottom: 1.5rem;
    }

    .form-label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 500;
        color: #374151;
    }

    .form-input {
        width: 100%;
        padding: 0.75rem;
        border: 1px solid #d1d5db;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        transition: all 0.2s;
    }

    .form-input:focus {
        outline: none;
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }

    .password-requirements {
        background: #f9fafb;
        border: 1px solid #e5e7eb;
        border-radius: 0.5rem;
        padding: 1rem;
        margin-top: 1rem;
    }

    .requirement-item {
        display: flex;
        align-items: center;
        margin-bottom: 0.5rem;
        font-size: 0.875rem;
        color: #6b7280;
    }

    .requirement-icon {
        margin-right: 0.5rem;
    }

    .password-meter {
        height: 4px;
        background: #e5e7eb;
        border-radius: 2px;
        margin-top: 0.5rem;
        overflow: hidden;
    }

    .password-strength {
        height: 100%;
        width: 0%;
        transition: width 0.3s ease;
    }
</style>
</head>

<body class="flex bg-gray-50">

    <?php require_once '../../includes/sidebar.php'; ?>

    <div class="flex-1 flex flex-col">

        <!-- Top Header -->
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <a href="view_profile.php" class="flex items-center text-gray-600 hover:text-gray-800">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Profile
                </a>
            </div>
            <div class="flex items-center gap-4">
                <?php
                // Include profile dropdown directly here
                if (isset($_SESSION['user_id'])) {
                    $user_id = $_SESSION['user_id'];
                    $stmt = $conn->prepare("SELECT username, email, first_name, last_name, profile_picture FROM users WHERE id = ?");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $user_data = $result->fetch_assoc();

                    if ($user_data) {
                        $display_name = !empty($user_data['first_name']) ? $user_data['first_name'] . ' ' . $user_data['last_name'] : $user_data['username'];
                        ?>
                        <div class="relative">
                            <button onclick="toggleProfileMenu()"
                                class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                                <div class="user-avatar">
                                    <?php if (!empty($user_data['profile_picture'])): ?>
                                        <img src="<?php echo htmlspecialchars($user_data['profile_picture']); ?>"
                                            alt="Profile Picture">
                                    <?php else: ?>
                                        <div class="avatar-initials">
                                            <?php
                                            $initials = '';
                                            if (!empty($user_data['first_name']) && !empty($user_data['last_name'])) {
                                                $initials = strtoupper(substr($user_data['first_name'], 0, 1) . substr($user_data['last_name'], 0, 1));
                                            } else {
                                                $initials = strtoupper(substr($user_data['username'], 0, 2));
                                            }
                                            echo $initials;
                                            ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <span class="text-sm font-medium"><?php echo htmlspecialchars($display_name); ?></span>
                                <i class="fas fa-chevron-down text-xs text-gray-500"></i>
                            </button>
                            <div id="profileMenu"
                                class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-10">
                                <div class="px-4 py-3 border-b">
                                    <p class="text-sm font-medium text-gray-800"><?php echo htmlspecialchars($display_name); ?>
                                    </p>
                                    <p class="text-xs text-gray-500 truncate">
                                        <?php echo htmlspecialchars($user_data['email'] ?? ''); ?></p>
                                </div>
                                <div class="py-1">
                                    <a href="view_profile.php"
                                        class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-user mr-3 text-gray-400"></i> My Profile
                                    </a>
                                    <a href="edit_profile.php"
                                        class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-edit mr-3 text-gray-400"></i> Edit Profile
                                    </a>
                                    <a href="change_password.php"
                                        class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-key mr-3 text-gray-400"></i> Change Password
                                    </a>
                                    <div class="border-t my-1"></div>
                                    <a href="../../auth/logout.php"
                                        class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-100">
                                        <i class="fas fa-sign-out-alt mr-3"></i> Log out
                                    </a>
                                </div>
                            </div>
                        </div>
                        <?php
                    }
                }
                ?>
            </div>
        </div>

        <!-- Main Content -->
        <main class="flex-1 overflow-y-auto p-6">
            <div class="password-container">

                <!-- Page Header -->
                <div class="mb-8 text-center">
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">Change Password</h1>
                    <p class="text-gray-600">Update your account password</p>
                </div>

                <!-- Success/Error Messages -->
                <?php if (isset($_SESSION['success_message'])): ?>
                    <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                        <div class="flex items-center">
                            <i class="fas fa-check-circle text-green-500 mr-3"></i>
                            <span class="text-green-800"><?php echo $_SESSION['success_message']; ?></span>
                        </div>
                    </div>
                    <?php unset($_SESSION['success_message']); ?>
                <?php endif; ?>

                <?php if (isset($_SESSION['error_message'])): ?>
                    <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                        <div class="flex items-center">
                            <i class="fas fa-exclamation-circle text-red-500 mr-3"></i>
                            <span class="text-red-800"><?php echo $_SESSION['error_message']; ?></span>
                        </div>
                    </div>
                    <?php unset($_SESSION['error_message']); ?>
                <?php endif; ?>

                <!-- Password Form -->
                <div class="password-form">
                    <form action="update_password.php" method="POST" id="passwordForm">

                        <!-- Current Password -->
                        <div class="form-group">
                            <label class="form-label">Current Password</label>
                            <input type="password" name="current_password" id="currentPassword" class="form-input"
                                required placeholder="Enter your current password">
                            <div class="text-xs text-gray-500 mt-1">Enter your current password to verify it's you.
                            </div>
                        </div>

                        <!-- New Password -->
                        <div class="form-group">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" id="newPassword" class="form-input" required
                                placeholder="Enter new password" oninput="checkPasswordStrength()">
                            <div class="password-meter">
                                <div id="passwordStrength" class="password-strength"></div>
                            </div>
                            <div id="passwordStrengthText" class="text-xs mt-1"></div>
                        </div>

                        <!-- Confirm Password -->
                        <div class="form-group">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" name="confirm_password" id="confirmPassword" class="form-input"
                                required placeholder="Confirm new password" oninput="checkPasswordMatch()">
                            <div id="passwordMatch" class="text-xs mt-1"></div>
                        </div>

                        <!-- Password Requirements -->
                        <div class="password-requirements">
                            <h4 class="font-medium text-gray-800 mb-2">Password Requirements:</h4>
                            <div class="requirement-item">
                                <i class="fas fa-circle requirement-icon" style="font-size: 6px;"></i>
                                At least 8 characters long
                            </div>
                            <div class="requirement-item">
                                <i class="fas fa-circle requirement-icon" style="font-size: 6px;"></i>
                                Contains at least one uppercase letter
                            </div>
                            <div class="requirement-item">
                                <i class="fas fa-circle requirement-icon" style="font-size: 6px;"></i>
                                Contains at least one lowercase letter
                            </div>
                            <div class="requirement-item">
                                <i class="fas fa-circle requirement-icon" style="font-size: 6px;"></i>
                                Contains at least one number
                            </div>
                            <div class="requirement-item">
                                <i class="fas fa-circle requirement-icon" style="font-size: 6px;"></i>
                                Contains at least one special character (!@#$%^&*)
                            </div>
                        </div>

                        <!-- Form Actions -->
                        <div class="flex justify-end gap-3 pt-6 mt-6 border-t">
                            <a href="view_profile.php"
                                class="px-6 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 font-medium">
                                Cancel
                            </a>
                            <button type="submit" id="submitBtn"
                                class="px-6 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 font-medium disabled:opacity-50 disabled:cursor-not-allowed">
                                Change Password
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <script>
        function checkPasswordStrength() {
            const password = document.getElementById('newPassword').value;
            const strengthBar = document.getElementById('passwordStrength');
            const strengthText = document.getElementById('passwordStrengthText');

            let strength = 0;

            // Length check
            if (password.length >= 8) strength += 20;

            // Lowercase check
            if (/[a-z]/.test(password)) strength += 20;

            // Uppercase check
            if (/[A-Z]/.test(password)) strength += 20;

            // Number check
            if (/[0-9]/.test(password)) strength += 20;

            // Special character check
            if (/[!@#$%^&*]/.test(password)) strength += 20;

            // Update strength bar
            strengthBar.style.width = strength + '%';

            // Update colors and text based on strength
            if (strength <= 20) {
                strengthBar.style.backgroundColor = '#ef4444'; // Red
                strengthText.textContent = 'Very weak';
                strengthText.style.color = '#ef4444';
            } else if (strength <= 40) {
                strengthBar.style.backgroundColor = '#f97316'; // Orange
                strengthText.textContent = 'Weak';
                strengthText.style.color = '#f97316';
            } else if (strength <= 60) {
                strengthBar.style.backgroundColor = '#eab308'; // Yellow
                strengthText.textContent = 'Fair';
                strengthText.style.color = '#eab308';
            } else if (strength <= 80) {
                strengthBar.style.backgroundColor = '#22c55e'; // Green
                strengthText.textContent = 'Good';
                strengthText.style.color = '#22c55e';
            } else {
                strengthBar.style.backgroundColor = '#16a34a'; // Dark Green
                strengthText.textContent = 'Strong';
                strengthText.style.color = '#16a34a';
            }
        }

        function checkPasswordMatch() {
            const password = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            const matchElement = document.getElementById('passwordMatch');
            const submitBtn = document.getElementById('submitBtn');

            if (!password) {
                matchElement.textContent = '';
                submitBtn.disabled = true;
                return;
            }

            if (confirmPassword) {
                if (password === confirmPassword) {
                    matchElement.textContent = 'Passwords match!';
                    matchElement.style.color = '#16a34a';
                    submitBtn.disabled = false;
                } else {
                    matchElement.textContent = 'Passwords do not match';
                    matchElement.style.color = '#ef4444';
                    submitBtn.disabled = true;
                }
            } else {
                matchElement.textContent = '';
                submitBtn.disabled = true;
            }
        }

        // Form validation
        document.getElementById('passwordForm').addEventListener('submit', function (e) {
            const password = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;

            // Check password requirements
            if (password.length < 8) {
                e.preventDefault();
                alert('Password must be at least 8 characters long');
                return;
            }

            if (!/[a-z]/.test(password)) {
                e.preventDefault();
                alert('Password must contain at least one lowercase letter');
                return;
            }

            if (!/[A-Z]/.test(password)) {
                e.preventDefault();
                alert('Password must contain at least one uppercase letter');
                return;
            }

            if (!/[0-9]/.test(password)) {
                e.preventDefault();
                alert('Password must contain at least one number');
                return;
            }

            if (!/[!@#$%^&*]/.test(password)) {
                e.preventDefault();
                alert('Password must contain at least one special character (!@#$%^&*)');
                return;
            }

            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match');
                return;
            }
        });
    </script>

    <?php require_once '../../includes/footer.php'; ?>