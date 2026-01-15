<?php
session_start();
require_once '../../includes/db_connect.php';
require_once '../../includes/header.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../auth/login.php');
    exit;
}

// Fetch user data using MySQLi
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

if (!$user) {
    die("User not found");
}

// Function to get profile picture URL
function getProfilePictureUrl($profile_pic)
{
    if (empty($profile_pic)) {
        return '';
    }

    // Check if it's a full URL
    if (strpos($profile_pic, 'http://') === 0 || strpos($profile_pic, 'https://') === 0) {
        return $profile_pic;
    }

    // For XAMPP/localhost setup
    $base_url = 'http://' . $_SERVER['HTTP_HOST'] . '/Mwambo_accounts/';

    // Clean the filename
    $profile_pic = basename($profile_pic);

    // Check if file exists in uploads directory
    $uploads_path = $_SERVER['DOCUMENT_ROOT'] . '/Mwambo_accounts/uploads/profile_pictures/' . $profile_pic;

    if (file_exists($uploads_path)) {
        // Return relative URL from document root
        return '/Mwambo_accounts/uploads/profile_pictures/' . $profile_pic;
    }

    // Alternative check - try from current directory perspective
    $alt_path = __DIR__ . '/../../uploads/profile_pictures/' . $profile_pic;
    if (file_exists($alt_path)) {
        return '/Mwambo_accounts/uploads/profile_pictures/' . $profile_pic;
    }

    return '';
}

// Get profile picture URL
$profile_pic_url = getProfilePictureUrl($user['profile_picture'] ?? '');

// Set page variables
$page_title = "My Profile - " . ($user['first_name'] ?? '') . " " . ($user['last_name'] ?? '');
$page_section = "profile";
?>

<!-- Profile Styles -->
<style>
    .profile-container {
        max-width: 1200px;
        margin: 0 auto;
    }

    .profile-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border-radius: 12px;
        color: white;
        padding: 2rem;
        margin-bottom: 2rem;
        position: relative;
        overflow: hidden;
    }

    .profile-header::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd' opacity='0.1'%3E%3Cg fill='%23ffffff' fill-opacity='0.4'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
    }

    .profile-picture-container {
        position: relative;
        width: 150px;
        height: 150px;
        border-radius: 50%;
        overflow: hidden;
        border: 4px solid white;
        box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
    }

    .profile-picture {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .profile-info-card {
        background: white;
        border-radius: 12px;
        border: 1px solid #e5e7eb;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .info-item {
        display: flex;
        justify-content: space-between;
        padding: 0.75rem 0;
        border-bottom: 1px solid #f3f4f6;
    }

    .info-item:last-child {
        border-bottom: none;
    }

    .info-label {
        color: #6b7280;
        font-weight: 500;
    }

    .info-value {
        color: #111827;
        font-weight: 600;
    }

    .section-title {
        font-size: 1.25rem;
        font-weight: 600;
        color: #111827;
        margin-bottom: 1rem;
    }

    .btn-edit {
        position: absolute;
        top: 1rem;
        right: 1rem;
    }

    .user-avatar {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        overflow: hidden;
    }

    .user-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .avatar-initials {
        width: 100%;
        height: 100%;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: 600;
        font-size: 12px;
    }
</style>
</head>

<body class="flex bg-gray-50">

    <?php require_once '../../includes/sidebar.php'; ?>

    <div class="flex-1 flex flex-col">

        <!-- Top Header -->
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <a href="../dashboard/dashboard.php" class="flex items-center text-gray-600 hover:text-gray-800">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Dashboard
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

                        // Get dropdown profile picture URL
                        $dropdown_profile_pic_url = getProfilePictureUrl($user_data['profile_picture'] ?? '');
                        ?>
                        <div class="relative">
                            <button onclick="toggleProfileMenu()"
                                class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                                <div class="user-avatar">
                                    <?php if (!empty($dropdown_profile_pic_url)): ?>
                                        <img src="<?php echo htmlspecialchars($dropdown_profile_pic_url); ?>" alt="Profile Picture">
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
            <div class="profile-container">

                <!-- Profile Header -->
                <div class="profile-header">
                    <div class="relative z-10 flex flex-col md:flex-row items-center md:items-start gap-6">
                        <!-- Profile Picture -->
                        <div class="relative">
                            <div class="profile-picture-container">
                                <?php if (!empty($profile_pic_url)): ?>
                                    <img src="<?php echo htmlspecialchars($profile_pic_url); ?>" alt="Profile Picture"
                                        class="profile-picture">
                                <?php else: ?>
                                    <div
                                        class="w-full h-full bg-gradient-to-br from-blue-400 to-purple-600 flex items-center justify-center">
                                        <span class="text-white text-4xl font-bold">
                                            <?php
                                            $initials = '';
                                            if (!empty($user['first_name']) && !empty($user['last_name'])) {
                                                $initials = strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1));
                                            } elseif (!empty($user['username'])) {
                                                $initials = strtoupper(substr($user['username'], 0, 2));
                                            } else {
                                                $initials = '??';
                                            }
                                            echo $initials;
                                            ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <a href="profile_picture.php"
                                class="absolute bottom-2 right-2 bg-white p-2 rounded-full shadow-lg hover:bg-gray-100">
                                <i class="fas fa-camera text-gray-700"></i>
                            </a>
                        </div>

                        <!-- User Info -->
                        <div class="flex-1 text-center md:text-left">
                            <h1 class="text-3xl font-bold mb-2">
                                <?php
                                $full_name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
                                echo htmlspecialchars(!empty($full_name) ? $full_name : $user['username']);
                                ?>
                            </h1>
                            <p class="text-blue-100 mb-1">
                                <?php echo htmlspecialchars($user['position'] ?? 'Not set'); ?></p>
                            <p class="text-blue-100 mb-4">
                                <?php echo htmlspecialchars($user['department'] ?? 'Not set'); ?> Department</p>

                            <div class="flex flex-wrap gap-4 justify-center md:justify-start">
                                <div class="flex items-center gap-2">
                                    <i class="fas fa-envelope"></i>
                                    <span><?php echo htmlspecialchars($user['email']); ?></span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <i class="fas fa-phone"></i>
                                    <span><?php echo htmlspecialchars($user['phone'] ?? 'Not set'); ?></span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <i class="fas fa-calendar"></i>
                                    <span>Member since <?php echo date('F Y', strtotime($user['created_at'])); ?></span>
                                </div>
                            </div>
                        </div>

                        <!-- Edit Button -->
                        <a href="edit_profile.php"
                            class="btn-edit bg-white text-gray-800 px-4 py-2 rounded-lg hover:bg-gray-100 font-medium flex items-center gap-2">
                            <i class="fas fa-edit"></i> Edit Profile
                        </a>
                    </div>
                </div>

                <!-- Main Content Grid -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

                    <!-- Left Column: Personal Information -->
                    <div class="lg:col-span-2">
                        <!-- Personal Details -->
                        <div class="profile-info-card">
                            <h2 class="section-title flex items-center gap-2">
                                <i class="fas fa-user text-blue-600"></i>
                                Personal Information
                            </h2>

                            <div class="space-y-1">
                                <div class="info-item">
                                    <span class="info-label">Full Name</span>
                                    <span class="info-value">
                                        <?php
                                        $full_name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
                                        echo htmlspecialchars(!empty($full_name) ? $full_name : 'Not set');
                                        ?>
                                    </span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Email Address</span>
                                    <span class="info-value"><?php echo htmlspecialchars($user['email']); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Phone Number</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($user['phone'] ?? 'Not set'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Date of Birth</span>
                                    <span class="info-value">
                                        <?php echo !empty($user['date_of_birth']) ? date('F d, Y', strtotime($user['date_of_birth'])) : 'Not set'; ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Address Information -->
                        <div class="profile-info-card">
                            <h2 class="section-title flex items-center gap-2">
                                <i class="fas fa-home text-green-600"></i>
                                Address Information
                            </h2>

                            <div class="space-y-1">
                                <div class="info-item">
                                    <span class="info-label">Address</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($user['address'] ?? 'Not set'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">City</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($user['city'] ?? 'Not set'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">State/Province</span>
                                    <span class="info-label">Country</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($user['country'] ?? 'Not set'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Postal Code</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($user['postal_code'] ?? 'Not set'); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Professional Info & Settings -->
                    <div>
                        <!-- Professional Information -->
                        <div class="profile-info-card">
                            <h2 class="section-title flex items-center gap-2">
                                <i class="fas fa-briefcase text-purple-600"></i>
                                Professional Information
                            </h2>

                            <div class="space-y-1">
                                <div class="info-item">
                                    <span class="info-label">Company</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($user['company_name'] ?? 'Not set'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Department</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($user['department'] ?? 'Not set'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Position</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($user['position'] ?? 'Not set'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Hire Date</span>
                                    <span class="info-value">
                                        <?php echo !empty($user['hire_date']) ? date('F d, Y', strtotime($user['hire_date'])) : 'Not set'; ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Account Settings -->
                        <div class="profile-info-card">
                            <h2 class="section-title flex items-center gap-2">
                                <i class="fas fa-cog text-yellow-600"></i>
                                Account Settings
                            </h2>

                            <div class="space-y-3">
                                <a href="change_password.php"
                                    class="flex items-center justify-between p-3 bg-gray-50 rounded-lg hover:bg-gray-100">
                                    <div class="flex items-center gap-3">
                                        <div class="p-2 bg-blue-100 rounded-lg">
                                            <i class="fas fa-key text-blue-600"></i>
                                        </div>
                                        <div>
                                            <p class="font-medium">Change Password</p>
                                            <p class="text-sm text-gray-500">Update your password</p>
                                        </div>
                                    </div>
                                    <i class="fas fa-chevron-right text-gray-400"></i>
                                </a>

                                <div class="info-item">
                                    <span class="info-label">Theme</span>
                                    <span
                                        class="info-value capitalize"><?php echo htmlspecialchars($user['theme_preference'] ?? 'light'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Language</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($user['language'] ?? 'en'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Timezone</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($user['timezone'] ?? 'UTC'); ?></span>
                                </div>
                            </div>
                        </div>

                        <!-- Bio Section -->
                        <?php if (!empty($user['bio'])): ?>
                            <div class="profile-info-card">
                                <h2 class="section-title flex items-center gap-2">
                                    <i class="fas fa-edit text-indigo-600"></i>
                                    Bio
                                </h2>
                                <p class="text-gray-700 leading-relaxed">
                                    <?php echo nl2br(htmlspecialchars($user['bio'])); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Toggle profile menu
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }

        // Close menu when clicking outside
        document.addEventListener('click', function (event) {
            const profileMenu = document.getElementById('profileMenu');
            const profileButton = document.querySelector('[onclick="toggleProfileMenu()"]');

            if (!profileMenu.contains(event.target) && !profileButton.contains(event.target)) {
                profileMenu.classList.add('hidden');
            }
        });
    </script>

    <?php require_once '../../includes/footer.php'; ?>