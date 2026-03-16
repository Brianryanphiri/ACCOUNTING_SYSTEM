<?php
// Dashboard data and logic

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
$page_title = "Dashboard - Mwambo Accounts";
$page_section = "dashboard";

// Include database connection - moved to top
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

    // Debug: Uncomment to see what's happening
    // error_log("Checking profile picture at: " . $full_path);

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

    // Get real data from database for dashboard
    // Get total revenue (from invoices)
    $revenue_stmt = $conn->prepare("
        SELECT COALESCE(SUM(total_amount), 0) as total_revenue 
        FROM invoices 
        WHERE user_id = ? AND status IN ('Paid', 'Partial')
    ");
    $revenue_stmt->bind_param("i", $user_id);
    $revenue_stmt->execute();
    $revenue_result = $revenue_stmt->get_result();
    $revenue_data = $revenue_result->fetch_assoc();
    $total_revenue = $revenue_data['total_revenue'] ?? 0;

    // Get total expenses (from bills)
    $expenses_stmt = $conn->prepare("
        SELECT COALESCE(SUM(total_amount), 0) as total_expenses 
        FROM bills 
        WHERE vendor_id IN (SELECT id FROM vendors WHERE user_id = ?) AND status = 'Paid'
    ");
    $expenses_stmt->bind_param("i", $user_id);
    $expenses_stmt->execute();
    $expenses_result = $expenses_stmt->get_result();
    $expenses_data = $expenses_result->fetch_assoc();
    $total_expenses = $expenses_data['total_expenses'] ?? 0;

    // Calculate net profit
    $net_profit = $total_revenue - $total_expenses;

    // Get bank balance
    $bank_stmt = $conn->prepare("
        SELECT COALESCE(SUM(balance), 0) as total_balance 
        FROM bank_accounts 
        WHERE user_id = ?
    ");
    $bank_stmt->bind_param("i", $user_id);
    $bank_stmt->execute();
    $bank_result = $bank_stmt->get_result();
    $bank_data = $bank_result->fetch_assoc();
    $bank_balance = $bank_data['total_balance'] ?? 0;

    // Get counts for quick stats
    $invoices_stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM invoices 
        WHERE user_id = ? AND status IN ('Pending', 'Partial')
    ");
    $invoices_stmt->bind_param("i", $user_id);
    $invoices_stmt->execute();
    $invoices_result = $invoices_stmt->get_result();
    $invoices_data = $invoices_result->fetch_assoc();
    $open_invoices = $invoices_data['count'] ?? 0;

    // Get recent invoices (transactions)
    $recent_invoices_stmt = $conn->prepare("
        SELECT i.*, c.customer_name as customer
        FROM invoices i
        LEFT JOIN customers c ON i.customer_id = c.id
        WHERE i.user_id = ?
        ORDER BY i.invoice_date DESC
        LIMIT 5
    ");
    $recent_invoices_stmt->bind_param("i", $user_id);
    $recent_invoices_stmt->execute();
    $recent_invoices_result = $recent_invoices_stmt->get_result();
    $recent_transactions = [];
    while ($row = $recent_invoices_result->fetch_assoc()) {
        $recent_transactions[] = $row;
    }

    // Get pending bills
    $pending_bills_stmt = $conn->prepare("
        SELECT b.*, v.name as vendor
        FROM bills b
        LEFT JOIN vendors v ON b.vendor_id = v.id
        WHERE v.user_id = ? AND b.status = 'Pending'
        ORDER BY b.due_date ASC
        LIMIT 3
    ");
    $pending_bills_stmt->bind_param("i", $user_id);
    $pending_bills_stmt->execute();
    $pending_bills_result = $pending_bills_stmt->get_result();
    $pending_approvals = [];
    while ($row = $pending_bills_result->fetch_assoc()) {
        $pending_approvals[] = $row;
    }

} catch (Exception $e) {
    // If there's an error, use default values
    error_log("Dashboard data error: " . $e->getMessage());
    $total_revenue = 0;
    $total_expenses = 0;
    $net_profit = 0;
    $bank_balance = 0;
    $open_invoices = 0;
    $recent_transactions = [];
    $pending_approvals = [];
    $display_name = $_SESSION['username'] ?? 'User';
    $profile_pic_url = '';
    $user_initials = '??';
}

// Format currency
function formatCurrency($amount)
{
    return 'MWK ' . number_format($amount, 2);
}

// Financial overview data for the dashboard content
$overviewData = [
    [
        "title" => "Total Revenue",
        "amount" => formatCurrency($total_revenue),
        "change" => ["value" => "+20.1%", "type" => "increase"],
        "icon" => "fas fa-money-bill-wave",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "trend" => "up"
    ],
    [
        "title" => "Total Expenses",
        "amount" => formatCurrency($total_expenses),
        "change" => ["value" => "+5.2%", "type" => "increase"],
        "icon" => "fas fa-file-invoice-dollar",
        "color" => "linear-gradient(135deg, #f093fb 0%, #f5576c 100%)",
        "trend" => "up"
    ],
    [
        "title" => "Net Profit",
        "amount" => formatCurrency($net_profit),
        "change" => ["value" => $net_profit >= 0 ? "+12.5%" : "-12.5%", "type" => $net_profit >= 0 ? "increase" : "decrease"],
        "icon" => "fas fa-chart-line",
        "color" => $net_profit >= 0 ? "linear-gradient(135deg, #4facfe 0%, #00f2fe 100%)" : "linear-gradient(135deg, #f093fb 0%, #f5576c 100%)",
        "trend" => $net_profit >= 0 ? "up" : "down"
    ],
    [
        "title" => "Bank Balance",
        "amount" => formatCurrency($bank_balance),
        "change" => ["value" => "-2.1%", "type" => "decrease"],
        "icon" => "fas fa-piggy-bank",
        "color" => "linear-gradient(135deg, #43e97b 0%, #38f9d7 100%)",
        "trend" => "down"
    ]
];

// Quick Stats
$quickStats = [
    ["label" => "Open Invoices", "value" => $open_invoices, "icon" => "fas fa-file-alt", "trend" => "+3"],
    ["label" => "Due Payments", "value" => "8", "icon" => "fas fa-clock", "trend" => "-2"],
    ["label" => "Active Projects", "value" => "12", "icon" => "fas fa-project-diagram", "trend" => "+1"],
    ["label" => "Pending Tasks", "value" => "6", "icon" => "fas fa-tasks", "trend" => "+2"]
];

require_once '../includes/header.php';
?>

<!-- ADD DASHBOARD SPECIFIC STYLES -->
<style>
    @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

    body {
        font-family: 'Poppins', sans-serif;
        margin: 0;
        padding: 0;
        min-height: 100vh;
        overflow-x: hidden;
    }

    /* Fix layout structure */
    .main-container {
        display: flex;
        min-height: 100vh;
        width: 100%;
        position: relative;
    }

    .sidebar-wrapper {
        position: fixed;
        left: 0;
        top: 0;
        bottom: 0;
        width: 16rem; /* 64 * 4 = 256px */
        z-index: 40;
        transition: transform 0.3s ease;
    }

    .main-content-wrapper {
        flex: 1;
        margin-left: 16rem; /* Same as sidebar width */
        min-height: 100vh;
        background: #f9fafb;
        transition: margin-left 0.3s ease;
        width: calc(100% - 16rem);
    }

    /* Mobile styles */
    @media (max-width: 767px) {
        .sidebar-wrapper {
            transform: translateX(-100%);
        }

        .sidebar-wrapper.mobile-open {
            transform: translateX(0);
        }

        .main-content-wrapper {
            margin-left: 0;
            width: 100%;
        }

        .mobile-header {
            padding-left: 1rem !important;
        }
    }

    /* Overlay for mobile */
    .sidebar-overlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 30;
        display: none;
    }

    .sidebar-overlay.active {
        display: block;
    }

    .stats-card {
        position: relative;
        overflow: hidden;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .stats-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 20px 40px -10px rgba(0, 0, 0, 0.1);
    }

    .stats-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: var(--card-gradient);
    }

    .icon-container {
        width: 56px;
        height: 56px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }

    .transaction-item {
        transition: all 0.2s ease;
        border-left: 4px solid transparent;
    }

    .transaction-item:hover {
        transform: translateX(4px);
        border-left-color: #3b82f6;
    }

    .status-badge {
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .gradient-text {
        background-clip: text;
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .quick-stat {
        background: white;
        border-radius: 10px;
        padding: 16px;
        transition: all 0.2s ease;
    }

    .quick-stat:hover {
        box-shadow: 0 10px 20px -5px rgba(0, 0, 0, 0.1);
    }

    .chart-container {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border-radius: 12px;
        position: relative;
        overflow: hidden;
    }

    .chart-container::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd' opacity='0.1'%3E%3Cg fill='%23ffffff' fill-opacity='0.4'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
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

    /* Mobile menu button */
    .mobile-menu-btn {
        position: fixed;
        top: 1rem;
        left: 1rem;
        z-index: 50;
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
</style>
</head>

<body class="bg-gray-50">
    <!-- Overlay for mobile sidebar -->
    <div class="sidebar-overlay" onclick="closeSidebar()"></div>

    <!-- Main Container -->
    <div class="main-container">
        <!-- Sidebar -->
        <?php require_once '../includes/sidebar.php'; ?>

        <!-- Mobile Menu Toggle Button -->
        <button class="mobile-menu-btn md:hidden" onclick="toggleSidebar()">
            <i class="fas fa-bars"></i>
        </button>

        <!-- Main Content Wrapper -->
        <div class="main-content-wrapper">
            <!-- Top Header -->
            <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-4 md:px-6 mobile-header sticky top-0 z-30">
                <div class="flex items-center gap-4">
                    <!-- Mode Toggle -->
                    <div class="mode-toggle">
                        <a href="dashboard.php" class="active">
                            <i class="fas fa-chart-pie"></i>
                            <span class="hidden md:inline">Organization</span>
                            <span class="md:hidden">Org</span>
                        </a>
                        <a href="dashboard_collab.php">
                            <i class="fas fa-users"></i>
                            <span class="hidden md:inline">Collaboration</span>
                            <span class="md:hidden">Collab</span>
                        </a>
                    </div>

                    <div class="relative hidden md:block">
                        <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                        <input type="text" placeholder="Search transactions, customers, vendors..."
                            class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                    </div>
                </div>
                <div class="flex items-center gap-4">
                    <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                        <i class="fas fa-bell text-gray-600"></i>
                        <span
                            class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">3</span>
                    </button>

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
                            <span
                                class="text-sm font-medium hidden md:inline"><?php echo htmlspecialchars($display_name); ?></span>
                            <i class="fas fa-chevron-down text-xs text-gray-500"></i>
                        </button>
                        <div id="profileMenu"
                            class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-50">
                            <div class="px-4 py-3 border-b">
                                <p class="text-sm font-medium text-gray-800"><?php echo htmlspecialchars($display_name); ?>
                                </p>
                                <p class="text-xs text-gray-500 truncate">
                                    <?php echo htmlspecialchars($user['email'] ?? ''); ?>
                                </p>
                            </div>
                            <div class="py-1">
                                <a href="../modules/profile/view_profile.php"
                                    class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                    <i class="fas fa-user mr-3 text-gray-400"></i> My Profile
                                </a>
                                <a href="../modules/profile/edit_profile.php"
                                    class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                    <i class="fas fa-edit mr-3 text-gray-400"></i> Edit Profile
                                </a>
                                <a href="../modules/profile/change_password.php"
                                    class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                    <i class="fas fa-key mr-3 text-gray-400"></i> Change Password
                                </a>
                                <div class="border-t my-1"></div>
                                <a href="../auth/logout.php"
                                    class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-100">
                                    <i class="fas fa-sign-out-alt mr-3"></i> Log out
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Content -->
            <main class="flex-1 overflow-y-auto p-4 md:p-6">
                <!-- Header Section -->
                <div class="mb-8">
                    <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                        <div>
                            <h1 class="text-2xl md:text-3xl font-bold text-gray-800 mb-2">Financial Dashboard</h1>
                            <p class="text-gray-600">Welcome back, <?php echo htmlspecialchars($display_name); ?>! Here's
                                your financial overview.</p>
                        </div>
                        <div class="flex gap-3 mt-4 md:mt-0">
                            <a href="../modules/accounting/general_ledger.php"
                                class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                                <i class="fas fa-plus mr-2"></i> New Transaction
                            </a>
                            <button
                                class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                                <i class="fas fa-download mr-2"></i> Export Report
                            </button>
                        </div>
                    </div>

                    <!-- Quick Stats -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                        <?php foreach ($quickStats as $stat): ?>
                                <div class="quick-stat">
                                    <div class="flex items-center justify-between mb-2">
                                        <div class="p-2 rounded-lg bg-blue-50">
                                            <i class="<?= $stat['icon'] ?> text-blue-600"></i>
                                        </div>
                                        <span class="text-xs font-medium px-2 py-1 rounded-full bg-gray-100 text-gray-600">
                                            <?= $stat['trend'] ?>
                                        </span>
                                    </div>
                                    <p class="text-sm text-gray-600 mb-1"><?= $stat['label'] ?></p>
                                    <p class="text-xl font-bold text-gray-800"><?= $stat['value'] ?></p>
                                </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Financial Overview Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <?php foreach ($overviewData as $index => $card): ?>
                            <div class="stats-card bg-white rounded-xl border border-gray-200 p-6"
                                style="--card-gradient: <?= $card['color'] ?>">
                                <div class="flex items-start justify-between mb-4">
                                    <div class="icon-container" style="background: <?= $card['color'] ?>">
                                        <i class="<?= $card['icon'] ?> text-white"></i>
                                    </div>
                                    <div class="text-right">
                                        <div class="flex items-center justify-end gap-1">
                                            <?php if ($card['trend'] === 'up'): ?>
                                                    <i class="fas fa-arrow-up text-green-500 text-sm"></i>
                                            <?php else: ?>
                                                    <i class="fas fa-arrow-down text-red-500 text-sm"></i>
                                            <?php endif; ?>
                                            <span
                                                class="text-xs font-medium <?= $card['trend'] === 'up' ? 'text-green-600' : 'text-red-600' ?>">
                                                <?= $card['change']['value'] ?>
                                            </span>
                                        </div>
                                        <p class="text-xs text-gray-500 mt-1">vs last month</p>
                                    </div>
                                </div>
                                <h3 class="text-sm font-medium text-gray-600 mb-2"><?= $card['title'] ?></h3>
                                <p class="text-2xl font-bold text-gray-800 mb-1"><?= $card['amount'] ?></p>
                                <div class="w-full bg-gray-200 rounded-full h-1 mt-3">
                                    <div class="h-1 rounded-full"
                                        style="width: <?= 60 + ($index * 10) ?>%; background: <?= $card['color'] ?>"></div>
                                </div>
                            </div>
                    <?php endforeach; ?>
                </div>

                <!-- Charts and Data Section -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                    <!-- Revenue Chart -->
                    <div class="chart-container p-6 text-white lg:col-span-2">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-6">
                            <div class="mb-4 sm:mb-0">
                                <h3 class="text-lg font-semibold mb-1">Revenue Overview</h3>
                                <p class="text-blue-100 text-sm">Last 30 days performance</p>
                            </div>
                            <select class="bg-white/20 text-white border-0 rounded-lg text-sm px-3 py-1 outline-none">
                                <option>Last 30 Days</option>
                                <option>Last Quarter</option>
                                <option>Year to Date</option>
                            </select>
                        </div>
                        <!-- Simple Chart Visualization -->
                        <div class="h-48 flex items-end gap-2 mt-6">
                            <?php
                            $chartData = [65, 59, 80, 81, 56, 55, 40, 70, 85, 90, 75, 82];
                            $maxHeight = max($chartData);
                            ?>
                            <?php foreach ($chartData as $value): ?>
                                    <div class="flex-1 flex flex-col items-center">
                                        <div class="w-full bg-white/30 rounded-t-lg transition-all hover:bg-white/40"
                                            style="height: <?= ($value / $maxHeight) * 100 ?>%"></div>
                                        <div class="text-xs text-blue-100 mt-2"><?= $value ?>%</div>
                                    </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Account Summary -->
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Account Summary</h3>
                        <div class="space-y-4">
                            <?php
                            try {
                                // Get actual bank accounts
                                $bank_accounts_stmt = $conn->prepare("
                                    SELECT account_name, balance 
                                    FROM bank_accounts 
                                    WHERE user_id = ?
                                    ORDER BY balance DESC
                                    LIMIT 4
                                ");
                                $bank_accounts_stmt->bind_param("i", $user_id);
                                $bank_accounts_stmt->execute();
                                $bank_accounts_result = $bank_accounts_stmt->get_result();
                                $accounts = [];
                                while ($row = $bank_accounts_result->fetch_assoc()) {
                                    $accounts[] = $row;
                                }

                                if (empty($accounts)) {
                                    $accounts = [
                                        ["account_name" => "Operating Account", "balance" => 0],
                                        ["account_name" => "Savings Account", "balance" => 0],
                                        ["account_name" => "Petty Cash", "balance" => 0]
                                    ];
                                }

                                // Calculate percentages for progress bars
                                $max_balance = 0;
                                foreach ($accounts as $account) {
                                    if ($account['balance'] > $max_balance) {
                                        $max_balance = $account['balance'];
                                    }
                                }
                            } catch (Exception $e) {
                                $accounts = [
                                    ["account_name" => "Operating Account", "balance" => 0],
                                    ["account_name" => "Savings Account", "balance" => 0],
                                    ["account_name" => "Petty Cash", "balance" => 0]
                                ];
                                $max_balance = 0;
                            }
                            ?>
                            <?php foreach ($accounts as $account): ?>
                                    <?php
                                    $percent = $max_balance > 0 ? ($account['balance'] / $max_balance) * 100 : 0;
                                    ?>
                                    <div class="space-y-2">
                                        <div class="flex justify-between items-center">
                                            <span
                                                class="text-sm font-medium text-gray-700"><?= htmlspecialchars($account['account_name']) ?></span>
                                            <span class="text-sm font-bold text-gray-800">MWK
                                                <?= number_format($account['balance'], 2) ?></span>
                                        </div>
                                        <div class="w-full bg-gray-200 rounded-full h-2">
                                            <div class="h-2 rounded-full bg-gradient-to-r from-blue-500 to-purple-600"
                                                style="width: <?= $percent ?>%"></div>
                                        </div>
                                    </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Transactions and Approvals Section -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Recent Transactions -->
                    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between p-4 md:p-6 border-b">
                            <div class="flex items-center gap-3 mb-3 sm:mb-0">
                                <div class="p-2 rounded-lg bg-blue-50">
                                    <i class="fas fa-exchange-alt text-blue-600"></i>
                                </div>
                                <div>
                                    <h3 class="font-semibold text-gray-800">Recent Transactions</h3>
                                    <p class="text-sm text-gray-500">Latest 5 invoices</p>
                                </div>
                            </div>
                            <a href="../modules/accounts_receivable/accounts_receivable.php"
                                class="text-sm text-blue-600 font-medium hover:text-blue-800 self-start sm:self-center">
                                View All <i class="fas fa-arrow-right ml-1"></i>
                            </a>
                        </div>
                        <div class="divide-y">
                            <?php if (!empty($recent_transactions)): ?>
                                    <?php foreach ($recent_transactions as $transaction): ?>
                                            <div class="transaction-item p-4 hover:bg-gray-50">
                                                <div class="flex flex-col sm:flex-row sm:items-center justify-between">
                                                    <div class="flex items-center gap-3 mb-3 sm:mb-0">
                                                        <div class="p-2 rounded-lg <?=
                                                            $transaction['status'] === 'Paid' ? 'bg-green-50 text-green-600' :
                                                            ($transaction['status'] === 'Overdue' ? 'bg-red-50 text-red-600' :
                                                                'bg-yellow-50 text-yellow-600') ?>">
                                                            <i class="fas fa-file-invoice"></i>
                                                        </div>
                                                        <div>
                                                            <p class="font-medium text-gray-800">Invoice
                                                                #<?= htmlspecialchars($transaction['invoice_number']) ?></p>
                                                            <p class="text-sm text-gray-500">
                                                                <?= htmlspecialchars($transaction['customer'] ?? 'Customer') ?>
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <div class="text-left sm:text-right">
                                                        <p class="font-bold text-gray-800">MWK
                                                            <?= number_format($transaction['total_amount'], 2) ?>
                                                        </p>
                                                        <div class="flex items-center gap-2 mt-1">
                                                            <span class="status-badge <?=
                                                                $transaction['status'] === 'Paid' ? 'bg-green-100 text-green-800' :
                                                                ($transaction['status'] === 'Overdue' ? 'bg-red-100 text-red-800' :
                                                                    'bg-yellow-100 text-yellow-800') ?>">
                                                                <?= htmlspecialchars($transaction['status']) ?>
                                                            </span>
                                                            <span
                                                                class="text-xs text-gray-500"><?= date('Y-m-d', strtotime($transaction['invoice_date'])) ?></span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                    <?php endforeach; ?>
                            <?php else: ?>
                                    <div class="p-8 text-center">
                                        <i class="fas fa-receipt text-4xl text-gray-300 mb-3"></i>
                                        <p class="text-gray-500">No recent transactions</p>
                                        <p class="text-sm text-gray-400 mt-1">Create your first invoice to see data here</p>
                                    </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Pending Approvals -->
                    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between p-4 md:p-6 border-b">
                            <div class="flex items-center gap-3 mb-3 sm:mb-0">
                                <div class="p-2 rounded-lg bg-yellow-50">
                                    <i class="fas fa-clock text-yellow-600"></i>
                                </div>
                                <div>
                                    <h3 class="font-semibold text-gray-800">Pending Bills</h3>
                                    <p class="text-sm text-gray-500">Requires your attention</p>
                                </div>
                            </div>
                            <span
                                class="bg-red-500 text-white px-3 py-1 rounded-full text-sm font-medium self-start sm:self-center">
                                <?= count($pending_approvals) ?>
                            </span>
                        </div>
                        <div class="divide-y">
                            <?php if (!empty($pending_approvals)): ?>
                                    <?php foreach ($pending_approvals as $approval): ?>
                                            <div class="p-4 hover:bg-gray-50">
                                                <div class="flex flex-col sm:flex-row sm:items-center justify-between">
                                                    <div class="flex items-center gap-3 mb-3 sm:mb-0">
                                                        <div class="p-2 rounded-lg bg-blue-50">
                                                            <i class="fas fa-file-invoice-dollar text-blue-600"></i>
                                                        </div>
                                                        <div>
                                                            <p class="font-medium text-gray-800">Bill
                                                                #<?= htmlspecialchars($approval['bill_number']) ?></p>
                                                            <p class="text-sm text-gray-500">From
                                                                <?= htmlspecialchars($approval['vendor']) ?>
                                                            </p>
                                                            <p class="text-xs text-gray-400">Due:
                                                                <?= date('Y-m-d', strtotime($approval['due_date'])) ?>
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <div class="text-left sm:text-right">
                                                        <p class="font-bold text-gray-800 mb-2">MWK
                                                            <?= number_format($approval['total_amount'], 2) ?>
                                                        </p>
                                                        <div class="flex gap-2">
                                                            <a href="../modules/accounts_payable/accounts_payable.php?action=pay&bill_id=<?= $approval['id'] ?>"
                                                                class="px-3 py-1 bg-green-500 text-white text-xs rounded-lg hover:bg-green-600 transition-colors inline-block">
                                                                <i class="fas fa-check mr-1"></i> Pay
                                                            </a>
                                                            <button
                                                                class="px-3 py-1 bg-gray-200 text-gray-700 text-xs rounded-lg hover:bg-gray-300 transition-colors">
                                                                <i class="fas fa-times mr-1"></i> Reject
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                    <?php endforeach; ?>
                            <?php else: ?>
                                    <div class="p-8 text-center">
                                        <i class="fas fa-check-circle text-4xl text-green-300 mb-3"></i>
                                        <p class="text-gray-500">No pending bills</p>
                                        <p class="text-sm text-gray-400 mt-1">All bills are up to date</p>
                                    </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }

        function toggleSidebar() {
            const sidebar = document.querySelector('.sidebar-wrapper');
            const overlay = document.querySelector('.sidebar-overlay');
            sidebar.classList.toggle('mobile-open');
            overlay.classList.toggle('active');
        }

        function closeSidebar() {
            const sidebar = document.querySelector('.sidebar-wrapper');
            const overlay = document.querySelector('.sidebar-overlay');
            sidebar.classList.remove('mobile-open');
            overlay.classList.remove('active');
        }

        // Close profile menu when clicking outside
        document.addEventListener('click', function (event) {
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

        // Close sidebar when clicking on a link (mobile)
        document.addEventListener('DOMContentLoaded', function () {
            const navLinks = document.querySelectorAll('.sidebar-nav a');
            navLinks.forEach(link => {
                link.addEventListener('click', function () {
                    if (window.innerWidth < 768) {
                        closeSidebar();
                    }
                });
            });

            // Auto-close sidebar on window resize (if resized to desktop)
            window.addEventListener('resize', function () {
                if (window.innerWidth >= 768) {
                    closeSidebar();
                }
            });
        });
    </script>

    <?php require_once '../includes/footer.php'; ?>