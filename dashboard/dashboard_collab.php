<?php
// Collaboration Mode Dashboard

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

// Set page variables for header
$page_title = "Collaboration Dashboard - Mwambo Accounts";
$page_section = "dashboard";

// Include database connection
require_once '../includes/db_connect.php';

// Fetch user data from database
$user_id = $_SESSION['user_id'];

// Function to get profile picture URL for dashboard
function getDashboardProfilePictureUrl($profile_pic)
{
    if (empty($profile_pic)) {
        return '';
    }

    // Clean the filename - get only the filename part
    $profile_pic = basename($profile_pic);

    // Base path for profile pictures - adjust based on your folder structure
    $base_path = '/Mwambo_accounts/uploads/profile_pictures/';

    // Check if file exists on the server
    $full_path = $_SERVER['DOCUMENT_ROOT'] . $base_path . $profile_pic;

    if (file_exists($full_path)) {
        return $base_path . $profile_pic;
    }

    // Alternative check
    $alt_path = $_SERVER['DOCUMENT_ROOT'] . '/uploads/profile_pictures/' . $profile_pic;
    if (file_exists($alt_path)) {
        return '/uploads/profile_pictures/' . $profile_pic;
    }

    return '';
}

// Get user initials
function getDashboardUserInitials($user)
{
    if (!empty($user['first_name']) && !empty($user['last_name'])) {
        return strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1));
    } else {
        return strtoupper(substr($user['username'] ?? 'US', 0, 2));
    }
}

try {
    // Using MySQLi instead of PDO
    $stmt = $conn->prepare("SELECT username, email, first_name, last_name, profile_picture FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    // If user not found, redirect to login
    if (!$user) {
        header('Location: ../auth/login.php');
        exit;
    }

    // Set user display name
    $display_name = !empty($user['first_name']) ? $user['first_name'] . ' ' . $user['last_name'] : $user['username'];

    // Get profile picture URL
    $profile_pic_url = getDashboardProfilePictureUrl($user['profile_picture'] ?? '');

    // Get user initials for fallback
    $user_initials = getDashboardUserInitials($user);

    // Get pending bills for alerts (shown in collaboration mode)
    $pending_bills_stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM bills b
        LEFT JOIN vendors v ON b.vendor_id = v.id
        WHERE v.user_id = ? AND b.status = 'Pending'
    ");
    $pending_bills_stmt->bind_param("i", $user_id);
    $pending_bills_stmt->execute();
    $pending_bills_result = $pending_bills_stmt->get_result();
    $pending_bills_data = $pending_bills_result->fetch_assoc();
    $pending_bills_count = $pending_bills_data['count'] ?? 0;

} catch (Exception $e) {
    error_log("Dashboard data error: " . $e->getMessage());
    $display_name = $_SESSION['username'] ?? 'User';
    $profile_pic_url = '';
    $user_initials = '??';
    $pending_bills_count = 0;
}

require_once '../includes/header.php';
?>

<!-- ADD COLLABORATION DASHBOARD SPECIFIC STYLES -->
<style>
    @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

    body {
        font-family: 'Poppins', sans-serif;
        margin: 0;
        padding: 0;
        min-height: 100vh;
        background: linear-gradient(135deg, #667eea15 0%, #764ba215 100%);
    }

    .user-avatar {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        font-size: 14px;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    }

    .user-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .avatar-initials {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        font-size: 12px;
    }

    /* Main content adjustments for sidebar */
    .main-content-wrapper {
        width: 100%;
        min-height: 100vh;
        transition: margin-left 0.3s ease;
    opacity: 1;
        transition: opacity 0.5s ease;
    }

    .main-content-wrapper.idle {
        opacity: 0;
        pointer-events: none;
    }

    @media (min-width: 768px) {
        .main-content-wrapper {
            margin-left: 16rem;
        }
    }

    /* Mobile header adjustments */
    @media (max-width: 767px) {
        .main-content-wrapper {
            margin-left: 0;
        }

        .mobile-header {
            padding-left: 4rem !important;
        }
    }

    /* Mobile menu button */
    .mobile-menu-btn {
        position: fixed;
        top: 1rem;
        left: 1rem;
        z-index: 100;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border: none;
        border-radius: 8px;
        width: 40px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
    }

    @media (min-width: 768px) {
        .mobile-menu-btn {
            display: none;
        }
    }

    /* Mode Toggle Styles */
    .mode-toggle {
        border: 1px solid #d1d5db;
        border-radius: 8px;
        overflow: hidden;
        background: white;
        display: flex;
        align-items: center;
    }

    .mode-toggle a {
        padding: 8px 16px;
        font-size: 14px;
        font-weight: 500;
        text-decoration: none;
        transition: all 0.2s ease;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: #4b5563;
    }

    .mode-toggle a:hover {
        background-color: #f3f4f6;
    }

    .mode-toggle a.active {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
    }

    .mode-toggle a.active:hover {
        opacity: 0.9;
    }

    /* Collaboration Dashboard Styles */
    .feature-card {
        background: white;
        border-radius: 16px;
        padding: 24px;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        border: 1px solid #e5e7eb;
        position: relative;
        overflow: hidden;
        height: 100%;
    }

    .feature-card:hover {
        transform: translateY(-8px);
        box-shadow: 0 20px 40px -10px rgba(0, 0, 0, 0.1);
        border-color: transparent;
    }

    .feature-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: var(--card-gradient);
    }

    .feature-icon {
        width: 56px;
        height: 56px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
        margin-bottom: 20px;
        background: var(--icon-gradient);
        color: white;
    }

    .feature-stats {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 16px;
        padding-top: 16px;
        border-top: 1px solid #f3f4f6;
    }

    .stat-badge {
        font-size: 11px;
        font-weight: 600;
        padding: 4px 10px;
        border-radius: 20px;
        background: #f3f4f6;
    }

    .quick-action-btn {
        width: 100%;
        padding: 14px;
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        text-align: center;
        transition: all 0.2s ease;
        cursor: pointer;
    }

    .quick-action-btn:hover {
        background: #f8fafc;
        border-color: #3b82f6;
        transform: translateY(-2px);
    }

    .action-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        margin: 0 auto 12px;
    }

    /* Activity Feed Styles */
    .activity-feed {
        max-height: 400px;
        overflow-y: auto;
        scrollbar-width: thin;
    }

    .activity-item {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 12px;
        border-radius: 10px;
        transition: all 0.2s ease;
        border-left: 3px solid transparent;
    }

    .activity-item:hover {
        background: #f8fafc;
        border-left-color: #3b82f6;
    }

    .activity-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        flex-shrink: 0;
    }

    .status-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        position: absolute;
        bottom: 0;
        right: 0;
        border: 2px solid white;
    }

    .status-dot.online {
        background: #10b981;
    }

    .status-dot.away {
        background: #f59e0b;
    }

    .status-dot.offline {
        background: #9ca3af;
    }

    /* Announcement Styles */
    .announcement-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-radius: 16px;
        padding: 24px;
        position: relative;
        overflow: hidden;
    }

    .announcement-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd' opacity='0.1'%3E%3Cg fill='%23ffffff' fill-opacity='0.4'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
    }

    /* Team Online Styles */
    .team-member {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 12px;
        border-radius: 10px;
        transition: all 0.2s ease;
    }

    .team-member:hover {
        background: #f8fafc;
    }

    /* Custom Scrollbar */
    .activity-feed::-webkit-scrollbar {
        width: 4px;
    }

    .activity-feed::-webkit-scrollbar-track {
        background: #f1f5f9;
        border-radius: 10px;
    }

    .activity-feed::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 10px;
    }

    .activity-feed::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
    }

    /* SCREENSAVER STYLES */
    #screensaver {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: linear-gradient(135deg, #1a1a2e 0%, #16213e 50%, #0f3460 100%);
        z-index: 9999;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        opacity: 0;
        visibility: hidden;
        transition: opacity 0.5s ease, visibility 0.5s ease;
    }

    #screensaver.active {
        opacity: 1;
        visibility: visible;
    }

    .screensaver-clock {
        font-size: 8rem;
        font-weight: 300;
        color: #ffffff;
        text-shadow: 0 0 30px rgba(0, 150, 255, 0.5);
        font-family: 'Poppins', monospace;
        margin-bottom: 1rem;
    }

    .screensaver-date {
        font-size: 1.5rem;
        color: #a0a0ff;
        margin-bottom: 3rem;
        font-weight: 300;
        letter-spacing: 2px;
    }

    .corporate-brand {
        position: absolute;
        bottom: 3rem;
        width: 100%;
        text-align: center;
    }

    .corporate-logo {
        font-size: 2.5rem;
        color: #ffffff;
        font-weight: 700;
        margin-bottom: 1rem;
        letter-spacing: 3px;
    }

    .corporate-tagline {
        font-size: 1rem;
        color: #88aaff;
        font-weight: 300;
        letter-spacing: 1px;
    }

    .server-stats {
        display: flex;
        gap: 3rem;
        margin-top: 2rem;
    }

    .server-stat-item {
        text-align: center;
    }

    .server-stat-value {
        font-size: 2rem;
        color: #4dff91;
        font-weight: 500;
        font-family: 'Poppins', monospace;
    }

    .server-stat-label {
        font-size: 0.9rem;
        color: #a0a0ff;
        margin-top: 0.5rem;
        font-weight: 300;
    }

    .floating-shapes {
        position: absolute;
        width: 100%;
        height: 100%;
        pointer-events: none;
    }

    .shape {
        position: absolute;
        background: rgba(255, 255, 255, 0.03);
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: 50%;
        animation: float 20s infinite linear;
    }

    .shape:nth-child(1) {
        width: 300px;
        height: 300px;
        top: 10%;
        left: 5%;
        animation-delay: 0s;
    }

    .shape:nth-child(2) {
        width: 200px;
        height: 200px;
        bottom: 15%;
        right: 10%;
        animation-delay: -5s;
    }

    .shape:nth-child(3) {
        width: 150px;
        height: 150px;
        top: 40%;
        right: 20%;
        animation-delay: -10s;
    }

    .shape:nth-child(4) {
        width: 100px;
        height: 100px;
        bottom: 30%;
        left: 15%;
        animation-delay: -15s;
    }

    @keyframes float {
        0% {
            transform: translate(0, 0) rotate(0deg);
        }
        25% {
            transform: translate(20px, -20px) rotate(90deg);
        }
        50% {
            transform: translate(0, -40px) rotate(180deg);
        }
        75% {
            transform: translate(-20px, -20px) rotate(270deg);
        }
        100% {
            transform: translate(0, 0) rotate(360deg);
        }
    }

    .network-lines {
        position: absolute;
        width: 100%;
        height: 100%;
        background-image: 
            linear-gradient(rgba(255, 255, 255, 0.03) 1px, transparent 1px),
            linear-gradient(90deg, rgba(255, 255, 255, 0.03) 1px, transparent 1px);
        background-size: 50px 50px;
    }

    .digital-particles {
        position: absolute;
        width: 100%;
        height: 100%;
    }

    .particle {
        position: absolute;
        width: 2px;
        height: 2px;
        background: #4dff91;
        border-radius: 50%;
        animation: fall 10s linear infinite;
        box-shadow: 0 0 10px #4dff91;
    }

    @keyframes fall {
        0% {
            transform: translateY(-100px);
            opacity: 0;
        }
        10% {
            opacity: 1;
        }
        90% {
            opacity: 1;
        }
        100% {
            transform: translateY(100vh);
            opacity: 0;
        }
    }
</style>
</head>

<body class="bg-gray-50">

    <?php require_once '../includes/sidebar.php'; ?>

    <!-- SCREENSAVER -->
    <div id="screensaver">
        <div class="network-lines"></div>
        <div class="floating-shapes">
            <div class="shape"></div>
            <div class="shape"></div>
            <div class="shape"></div>
            <div class="shape"></div>
        </div>
        <div class="digital-particles" id="particlesContainer"></div>
        
        <div class="screensaver-clock" id="digitalClock"></div>
        <div class="screensaver-date" id="digitalDate"></div>
        
        <div class="server-stats">
            <div class="server-stat-item">
                <div class="server-stat-value" id="serverUptime">99.9%</div>
                <div class="server-stat-label">SYSTEM UPTIME</div>
            </div>
            <div class="server-stat-item">
                <div class="server-stat-value" id="activeUsers">247</div>
                <div class="server-stat-label">ACTIVE USERS</div>
            </div>
            <div class="server-stat-item">
                <div class="server-stat-value" id="dataProcessed">2.4TB</div>
                <div class="server-stat-label">DATA PROCESSED</div>
            </div>
        </div>
        
        <div class="corporate-brand">
            <div class="corporate-logo">MWAMBO ACCOUNTS</div>
            <div class="corporate-tagline">ENTERPRISE COLLABORATION PLATFORM | SECURE | RELIABLE | INNOVATIVE</div>
        </div>
    </div>

    <!-- Mobile Menu Toggle Button -->
    <button class="mobile-menu-btn md:hidden" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Main Content Wrapper -->
    <div class="main-content-wrapper">
        <!-- Top Header -->
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-4 md:px-6 mobile-header">
            <div class="flex items-center gap-4">
                <!-- Mode Toggle -->
                <div class="mode-toggle">
                    <a href="dashboard.php">
                        <i class="fas fa-chart-pie"></i>
                        <span class="hidden md:inline">Organization</span>
                        <span class="md:hidden">Org</span>
                    </a>
                    <a href="dashboard_collab.php" class="active">
                        <i class="fas fa-users"></i>
                        <span class="hidden md:inline">Collaboration</span>
                        <span class="md:hidden">Collab</span>
                    </a>
                </div>
                
                <div class="relative">
                    <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                    <input type="text" placeholder="Search messages, tasks, employees, projects..."
                        class="pl-10 w-full md:w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <!-- Accounting Alerts (shown in collaboration mode) -->
                <?php if ($pending_bills_count > 0): ?>
                            <a href="dashboard.php" class="relative border border-red-300 bg-red-50 rounded-lg p-2 hover:bg-red-100" title="Accounting Alerts">
                                <i class="fas fa-exclamation-triangle text-red-600"></i>
                                <span class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">
                                    <?= $pending_bills_count ?>
                                </span>
                            </a>
                <?php else: ?>
                            <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                                <i class="fas fa-bell text-gray-600"></i>
                                <span class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">3</span>
                            </button>
                <?php endif; ?>

                <!-- Profile Dropdown -->
                <div class="relative">
                    <button onclick="toggleProfileMenu()"
                        class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                        <div class="user-avatar">
                            <?php if (!empty($profile_pic_url)): ?>
                                        <img src="<?php echo htmlspecialchars($profile_pic_url); ?>" alt="Profile Picture"
                                            class="profile-avatar-img"
                                            onerror="this.style.display='none'; this.parentElement.innerHTML='<div class=\'avatar-initials\'><?php echo addslashes($user_initials); ?></div>';">
                            <?php else: ?>
                                        <div class="avatar-initials">
                                            <?php echo htmlspecialchars($user_initials); ?>
                                        </div>
                            <?php endif; ?>
                        </div>
                        <span class="text-sm font-medium hidden md:inline"><?php echo htmlspecialchars($display_name); ?></span>
                        <i class="fas fa-chevron-down text-xs text-gray-500"></i>
                    </button>
                    <div id="profileMenu" class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-50">
                        <div class="px-4 py-3 border-b">
                            <p class="text-sm font-medium text-gray-800"><?php echo htmlspecialchars($display_name); ?></p>
                            <p class="text-xs text-gray-500 truncate">
                                <?php echo htmlspecialchars($user['email'] ?? ''); ?>
                            </p>
                        </div>
                        <div class="py-1">
                            <a href="../modules/profile/view_profile.php" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-user mr-3 text-gray-400"></i> My Profile
                            </a>
                            <a href="../modules/profile/edit_profile.php" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-edit mr-3 text-gray-400"></i> Edit Profile
                            </a>
                            <a href="../modules/profile/change_password.php" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-key mr-3 text-gray-400"></i> Change Password
                            </a>
                            <div class="border-t my-1"></div>
                            <a href="../auth/logout.php" class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-100">
                                <i class="fas fa-sign-out-alt mr-3"></i> Log out
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <main class="flex-1 overflow-y-auto p-4 md:p-6 pt-20 md:pt-6">
            <!-- Welcome Header -->
            <div class="mb-8">
                <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                    <div>
                        <h1 class="text-2xl md:text-3xl font-bold text-gray-800 mb-2">Collaboration Hub</h1>
                        <p class="text-gray-600">Welcome to your team workspace, <?php echo htmlspecialchars($display_name); ?>! Connect, collaborate, and create.</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-plus mr-2"></i> Quick Post
                        </button>
                        <button class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-video mr-2"></i> Start Meeting
                        </button>
                    </div>
                </div>
            </div>

            <!-- Collaboration Features Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                <!-- Chat & Messaging -->
                <a href="../modules/collaboration/chat/" class="feature-card block hover:no-underline" 
                   style="--card-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%); --icon-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%)">
                    <div class="feature-icon">
                        <i class="fas fa-comments"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-800 mb-2">Chat & Messaging</h3>
                    <p class="text-gray-600 mb-4">Team chats, direct messages, and communication channels for seamless collaboration.</p>
                    <div class="feature-stats">
                        <div class="text-sm text-gray-500">
                            <i class="fas fa-user-friends mr-1"></i> 12 active conversations
                        </div>
                        <span class="stat-badge text-blue-600">3 unread</span>
                    </div>
                </a>

                <!-- Tasks & To-Do Lists -->
                <a href="../modules/collaboration/tasks/" class="feature-card block hover:no-underline"
                   style="--card-gradient: linear-gradient(135deg, #10b981 0%, #059669 100%); --icon-gradient: linear-gradient(135deg, #10b981 0%, #059669 100%)">
                    <div class="feature-icon">
                        <i class="fas fa-tasks"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-800 mb-2">Tasks & To-Do Lists</h3>
                    <p class="text-gray-600 mb-4">Manage personal and team tasks with deadlines, priorities, and progress tracking.</p>
                    <div class="feature-stats">
                        <div class="text-sm text-gray-500">
                            <i class="fas fa-clock mr-1"></i> 8 tasks pending
                        </div>
                        <span class="stat-badge text-green-600">2 due today</span>
                    </div>
                </a>

                <!-- Calendar & Meetings -->
                <a href="../modules/collaboration/calendar/" class="feature-card block hover:no-underline"
                   style="--card-gradient: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); --icon-gradient: linear-gradient(135deg, #f59e0b 0%, #d97706 100%)">
                    <div class="feature-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-800 mb-2">Calendar & Meetings</h3>
                    <p class="text-gray-600 mb-4">Schedule, organize, and join meetings with daily, weekly, and monthly views.</p>
                    <div class="feature-stats">
                        <div class="text-sm text-gray-500">
                            <i class="fas fa-calendar-day mr-1"></i> 4 meetings today
                        </div>
                        <span class="stat-badge text-yellow-600">Next: 11:00 AM</span>
                    </div>
                </a>

                <!-- Projects & Workspaces -->
                <a href="../modules/collaboration/projects/" class="feature-card block hover:no-underline"
                   style="--card-gradient: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%); --icon-gradient: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)">
                    <div class="feature-icon">
                        <i class="fas fa-project-diagram"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-800 mb-2">Projects & Workspaces</h3>
                    <p class="text-gray-600 mb-4">Kanban boards, file sharing, and collaborative project management tools.</p>
                    <div class="feature-stats">
                        <div class="text-sm text-gray-500">
                            <i class="fas fa-folder mr-1"></i> 6 active projects
                        </div>
                        <span class="stat-badge text-purple-600">2 updates</span>
                    </div>
                </a>

                <!-- Announcements & News -->
                <a href="../modules/collaboration/announcements/" class="feature-card block hover:no-underline"
                   style="--card-gradient: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); --icon-gradient: linear-gradient(135deg, #ef4444 0%, #dc2626 100%)">
                    <div class="feature-icon">
                        <i class="fas fa-bullhorn"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-800 mb-2">Announcements & News</h3>
                    <p class="text-gray-600 mb-4">Company updates, HR news, and pinned posts for organization-wide communication.</p>
                    <div class="feature-stats">
                        <div class="text-sm text-gray-500">
                            <i class="fas fa-newspaper mr-1"></i> 3 new announcements
                        </div>
                        <span class="stat-badge text-red-600">Important</span>
                    </div>
                </a>

                <!-- File Sharing & Storage -->
                <a href="../modules/collaboration/files/" class="feature-card block hover:no-underline"
                   style="--card-gradient: linear-gradient(135deg, #06b6d4 0%, #0891b2 100%); --icon-gradient: linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)">
                    <div class="feature-icon">
                        <i class="fas fa-cloud-upload-alt"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-800 mb-2">File Sharing & Storage</h3>
                    <p class="text-gray-600 mb-4">Secure file storage, sharing, and collaborative document editing.</p>
                    <div class="feature-stats">
                        <div class="text-sm text-gray-500">
                            <i class="fas fa-file mr-1"></i> 24 GB used
                        </div>
                        <span class="stat-badge text-cyan-600">Recent</span>
                    </div>
                </a>
            </div>

            <!-- Two Column Layout -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Left Column: Activity Feed & Quick Actions -->
                <div class="lg:col-span-2 space-y-6">
                    <!-- Activity Feed -->
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <div class="flex items-center justify-between mb-6">
                            <div class="flex items-center gap-3">
                                <div class="p-2 rounded-lg bg-blue-50">
                                    <i class="fas fa-rss text-blue-600"></i>
                                </div>
                                <div>
                                    <h3 class="text-lg font-semibold text-gray-800">Recent Activity</h3>
                                    <p class="text-sm text-gray-500">What's happening in your teams</p>
                                </div>
                            </div>
                            <div class="flex gap-2">
                                <button class="text-sm text-gray-500 hover:text-gray-700 px-3 py-1 rounded-lg bg-gray-100">All</button>
                                <button class="text-sm text-gray-500 hover:text-gray-700 px-3 py-1 rounded-lg hover:bg-gray-100">Following</button>
                                <button class="text-sm text-gray-500 hover:text-gray-700 px-3 py-1 rounded-lg hover:bg-gray-100">Unread</button>
                            </div>
                        </div>
                        
                        <div class="activity-feed space-y-2">
                            <!-- Activity Item 1 -->
                            <div class="activity-item">
                                <div class="relative">
                                    <div class="activity-avatar" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                                        JD
                                    </div>
                                    <span class="status-dot online"></span>
                                </div>
                                <div class="flex-1">
                                    <p class="text-sm">
                                        <span class="font-medium text-gray-800">John Doe</span> 
                                        <span class="text-gray-600">assigned you a new task</span>
                                        <span class="font-medium text-gray-800">"Review Q4 Financial Report"</span>
                                    </p>
                                    <div class="flex items-center gap-2 mt-1">
                                        <span class="text-xs text-gray-500">2 hours ago</span>
                                        <span class="text-xs px-2 py-0.5 bg-blue-100 text-blue-800 rounded-full">Task</span>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Activity Item 2 -->
                            <div class="activity-item">
                                <div class="activity-avatar" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white;">
                                    SS
                                </div>
                                <div class="flex-1">
                                    <p class="text-sm">
                                        <span class="font-medium text-gray-800">Sarah Smith</span> 
                                        <span class="text-gray-600">shared a file in</span>
                                        <span class="font-medium text-gray-800">Marketing Team</span>
                                    </p>
                                    <div class="flex items-center gap-2 mt-1">
                                        <span class="text-xs text-gray-500">4 hours ago</span>
                                        <span class="text-xs px-2 py-0.5 bg-green-100 text-green-800 rounded-full">File</span>
                                        <i class="fas fa-file-pdf text-red-500 text-xs"></i>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Activity Item 3 -->
                            <div class="activity-item">
                                <div class="activity-avatar" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: white;">
                                    MC
                                </div>
                                <div class="flex-1">
                                    <p class="text-sm">
                                        <span class="font-medium text-gray-800">Marketing Channel</span> 
                                        <span class="text-gray-600">announced: "New campaign launching next week"</span>
                                    </p>
                                    <div class="flex items-center gap-2 mt-1">
                                        <span class="text-xs text-gray-500">Yesterday</span>
                                        <span class="text-xs px-2 py-0.5 bg-yellow-100 text-yellow-800 rounded-full">Announcement</span>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Activity Item 4 -->
                            <div class="activity-item">
                                <div class="activity-avatar" style="background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%); color: white;">
                                    PR
                                </div>
                                <div class="flex-1">
                                    <p class="text-sm">
                                        <span class="font-medium text-gray-800">Project Redesign</span> 
                                        <span class="text-gray-600">milestone completed: "Phase 1 Delivery"</span>
                                    </p>
                                    <div class="flex items-center gap-2 mt-1">
                                        <span class="text-xs text-gray-500">2 days ago</span>
                                        <span class="text-xs px-2 py-0.5 bg-purple-100 text-purple-800 rounded-full">Project</span>
                                        <span class="text-xs text-green-600 font-medium">✓ Completed</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Quick Actions</h3>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <button class="quick-action-btn" onclick="window.location.href='../modules/collaboration/tasks/?action=new'">
                                <div class="action-icon" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white;">
                                    <i class="fas fa-plus"></i>
                                </div>
                                <span class="text-sm font-medium text-gray-700">Create Task</span>
                                <p class="text-xs text-gray-500 mt-1">Add new task</p>
                            </button>
                            
                            <button class="quick-action-btn" onclick="window.location.href='../modules/collaboration/calendar/?action=new'">
                                <div class="action-icon" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: white;">
                                    <i class="fas fa-calendar-plus"></i>
                                </div>
                                <span class="text-sm font-medium text-gray-700">Schedule Meeting</span>
                                <p class="text-xs text-gray-500 mt-1">Plan new meeting</p>
                            </button>
                            
                            <button class="quick-action-btn" onclick="window.location.href='../modules/collaboration/chat/?action=new'">
                                <div class="action-icon" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                                    <i class="fas fa-comment-medical"></i>
                                </div>
                                <span class="text-sm font-medium text-gray-700">Start Chat</span>
                                <p class="text-xs text-gray-500 mt-1">New conversation</p>
                            </button>
                            
                            <button class="quick-action-btn" onclick="window.location.href='../modules/collaboration/files/?action=upload'">
                                <div class="action-icon" style="background: linear-gradient(135deg, #06b6d4 0%, #0891b2 100%); color: white;">
                                    <i class="fas fa-upload"></i>
                                </div>
                                <span class="text-sm font-medium text-gray-700">Upload Files</span>
                                <p class="text-xs text-gray-500 mt-1">Share documents</p>
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Right Column: Announcements & Team -->
                <div class="space-y-6">
                    <!-- Announcement Card -->
                    <div class="announcement-card">
                        <div class="relative z-10">
                            <div class="flex items-center gap-3 mb-4">
                                <div class="p-2 rounded-lg bg-white/20">
                                    <i class="fas fa-bullhorn text-white"></i>
                                </div>
                                <div>
                                    <h3 class="text-lg font-semibold">Important Announcement</h3>
                                    <p class="text-sm opacity-90">From HR Department</p>
                                </div>
                            </div>
                            <p class="mb-4">Annual performance reviews start next week. Please submit your self-assessments by Friday.</p>
                            <div class="flex items-center justify-between">
                                <span class="text-sm opacity-90">Posted: Today, 9:00 AM</span>
                                <button class="text-sm bg-white/20 hover:bg-white/30 px-3 py-1 rounded-lg">
                                    View Details
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Team Online -->
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <div class="flex items-center justify-between mb-6">
                            <h3 class="text-lg font-semibold text-gray-800">Team Online</h3>
                            <span class="text-sm text-green-600 font-medium">8 online</span>
                        </div>
                        
                        <div class="space-y-3">
                            <div class="team-member">
                                <div class="flex items-center gap-3">
                                    <div class="relative">
                                        <div class="w-10 h-10 rounded-full bg-blue-300"></div>
                                        <span class="status-dot online"></span>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">John Doe</p>
                                        <p class="text-xs text-gray-500">Finance Manager</p>
                                    </div>
                                </div>
                                <span class="text-xs text-green-600">Active now</span>
                            </div>
                            
                            <div class="team-member">
                                <div class="flex items-center gap-3">
                                    <div class="relative">
                                        <div class="w-10 h-10 rounded-full bg-green-300"></div>
                                        <span class="status-dot online"></span>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">Sarah Smith</p>
                                        <p class="text-xs text-gray-500">Marketing Director</p>
                                    </div>
                                </div>
                                <span class="text-xs text-green-600">Active now</span>
                            </div>
                            
                            <div class="team-member">
                                <div class="flex items-center gap-3">
                                    <div class="relative">
                                        <div class="w-10 h-10 rounded-full bg-yellow-300"></div>
                                        <span class="status-dot away"></span>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">Michael Chen</p>
                                        <p class="text-xs text-gray-500">HR Manager</p>
                                    </div>
                                </div>
                                <span class="text-xs text-yellow-600">Away</span>
                            </div>
                            
                            <div class="team-member">
                                <div class="flex items-center gap-3">
                                    <div class="relative">
                                        <div class="w-10 h-10 rounded-full bg-purple-300"></div>
                                        <span class="status-dot online"></span>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">Lisa Wong</p>
                                        <p class="text-xs text-gray-500">IT Support</p>
                                    </div>
                                </div>
                                <span class="text-xs text-green-600">In meeting</span>
                            </div>
                        </div>
                        
                        <button class="w-full mt-4 p-2 border border-gray-300 rounded-lg hover:bg-gray-50 text-sm font-medium">
                            <i class="fas fa-user-plus mr-2"></i> Invite Team Members
                        </button>
                    </div>

                    <!-- Upcoming Deadlines -->
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <div class="flex items-center justify-between mb-6">
                            <h3 class="text-lg font-semibold text-gray-800">Upcoming Deadlines</h3>
                            <a href="#" class="text-sm text-blue-600 font-medium">View All</a>
                        </div>
                        
                        <div class="space-y-4">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="p-2 rounded-lg bg-red-50">
                                        <i class="fas fa-flag text-red-600"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">Q4 Report Submission</p>
                                        <p class="text-xs text-gray-500">Today, 5:00 PM</p>
                                    </div>
                                </div>
                                <span class="text-xs px-2 py-1 bg-red-100 text-red-800 rounded-full">High</span>
                            </div>
                            
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="p-2 rounded-lg bg-yellow-50">
                                        <i class="fas fa-calendar-check text-yellow-600"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">Team Meeting</p>
                                        <p class="text-xs text-gray-500">Tomorrow, 11:00 AM</p>
                                    </div>
                                </div>
                                <span class="text-xs px-2 py-1 bg-yellow-100 text-yellow-800 rounded-full">Medium</span>
                            </div>
                            
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="p-2 rounded-lg bg-blue-50">
                                        <i class="fas fa-file-invoice text-blue-600"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">Invoice Processing</p>
                                        <p class="text-xs text-gray-500">Friday, 3:00 PM</p>
                                    </div>
                                </div>
                                <span class="text-xs px-2 py-1 bg-blue-100 text-blue-800 rounded-full">Normal</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Idle Detection Variables
        let idleTimer;
        let isIdle = false;
        const idleTimeout = 120000; // 2 minutes in milliseconds
        let lastActivityTime = Date.now();
        
        // Screensaver elements
        const screensaver = document.getElementById('screensaver');
        const mainContent = document.querySelector('.main-content-wrapper');
        const digitalClock = document.getElementById('digitalClock');
        const digitalDate = document.getElementById('digitalDate');
        const particlesContainer = document.getElementById('particlesContainer');

        // Activity detection
        function resetIdleTimer() {
            lastActivityTime = Date.now();
            if (isIdle) {
                hideScreensaver();
            }
            clearTimeout(idleTimer);
            idleTimer = setTimeout(checkIdle, idleTimeout);
        }

        function checkIdle() {
            const currentTime = Date.now();
            const timeSinceLastActivity = currentTime - lastActivityTime;
            
            if (timeSinceLastActivity >= idleTimeout && !isIdle) {
                showScreensaver();
            }
        }

        function showScreensaver() {
            isIdle = true;
            screensaver.classList.add('active');
            mainContent.classList.add('idle');
            createParticles();
            updateStats();
        }

        function hideScreensaver() {
            isIdle = false;
            screensaver.classList.remove('active');
            mainContent.classList.remove('idle');
            clearParticles();
        }

        // Update digital clock
        function updateClock() {
            const now = new Date();
            
            // Update time
            const hours = String(now.getHours()).padStart(2, '0');
            const minutes = String(now.getMinutes()).padStart(2, '0');
            const seconds = String(now.getSeconds()).padStart(2, '0');
            digitalClock.textContent = `${hours}:${minutes}:${seconds}`;
            
            // Update date
            const options = { 
                weekday: 'long', 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric' 
            };
            digitalDate.textContent = now.toLocaleDateString('en-US', options);
        }

        // Create floating particles
        function createParticles() {
            const particleCount = 50;
            
            for (let i = 0; i < particleCount; i++) {
                const particle = document.createElement('div');
                particle.classList.add('particle');
                
                // Random position and animation delay
                particle.style.left = `${Math.random() * 100}%`;
                particle.style.animationDelay = `${Math.random() * 10}s`;
                particle.style.animationDuration = `${5 + Math.random() * 10}s`;
                
                particlesContainer.appendChild(particle);
            }
        }

        function clearParticles() {
            particlesContainer.innerHTML = '';
        }

        // Update server stats (fake data for demo)
        function updateStats() {
            const uptime = document.getElementById('serverUptime');
            const users = document.getElementById('activeUsers');
            const data = document.getElementById('dataProcessed');
            
            // Simulate changing stats
            const randomUsers = 240 + Math.floor(Math.random() * 20);
            users.textContent = randomUsers;
            
            const randomData = (2.3 + Math.random() * 0.2).toFixed(1) + 'TB';
            data.textContent = randomData;
            
            // Uptime stays at 99.9% but occasionally changes for effect
            if (Math.random() > 0.8) {
                uptime.textContent = '99.8%';
                setTimeout(() => uptime.textContent = '99.9%', 1000);
            }
        }

        // Profile menu function
        function toggleProfileMenu() {
            resetIdleTimer();
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }

        function toggleSidebar() {
            resetIdleTimer();
            const sidebar = document.querySelector('.sidebar-wrapper');
            const overlay = document.querySelector('.sidebar-overlay');
            sidebar.classList.toggle('mobile-open');
            overlay.classList.toggle('active');
        }

        function closeSidebar() {
            resetIdleTimer();
            const sidebar = document.querySelector('.sidebar-wrapper');
            const overlay = document.querySelector('.sidebar-overlay');
            sidebar.classList.remove('mobile-open');
            overlay.classList.remove('active');
        }

        // Event Listeners for user activity
        const activityEvents = ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll', 'click'];
        activityEvents.forEach(event => {
            document.addEventListener(event, resetIdleTimer, { passive: true });
        });

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Start idle detection
            resetIdleTimer();
            
            // Start clock
            updateClock();
            setInterval(updateClock, 1000);
            
            // Initialize other UI elements
            const navLinks = document.querySelectorAll('.sidebar-nav a');
            navLinks.forEach(link => {
                link.addEventListener('click', function() {
                    if (window.innerWidth < 768) {
                        closeSidebar();
                    }
                });
            });

            // Feature card hover effects
            const featureCards = document.querySelectorAll('.feature-card');
            featureCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    resetIdleTimer();
                    this.style.transform = 'translateY(-8px)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });

            // Quick action button click handlers
            const quickActionBtns = document.querySelectorAll('.quick-action-btn');
            quickActionBtns.forEach(btn => {
                btn.addEventListener('click', function() {
                    resetIdleTimer();
                    this.style.transform = 'translateY(-2px)';
                    setTimeout(() => {
                        this.style.transform = 'translateY(0)';
                    }, 150);
                });
            });
        });

        // Close profile menu when clicking outside
        document.addEventListener('click', function(event) {
            const profileMenu = document.getElementById('profileMenu');
            const profileButton = document.querySelector('[onclick="toggleProfileMenu()"]');

            if (profileMenu && profileButton) {
                if (!profileMenu.contains(event.target) && !profileButton.contains(event.target)) {
                    profileMenu.classList.add('hidden');
                }
            }

            // Close sidebar when clicking on overlay
            const overlay = document.querySelector('.sidebar-overlay');
            if (overlay && overlay.contains(event.target)) {
                closeSidebar();
            }
        });

        // Auto-close sidebar on window resize
        window.addEventListener('resize', function() {
            resetIdleTimer();
            if (window.innerWidth >= 768) {
                closeSidebar();
            }
        });
    </script>

    <?php require_once '../includes/footer.php'; ?>