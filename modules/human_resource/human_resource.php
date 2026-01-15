<?php
// Start the session to access session variables
session_start();

// Check if the user is not logged in
if (!isset($_SESSION['user_id'])) {
    // If not logged in, redirect them to the login page
    header("Location: ../../auth/login.php");
    exit;
}

// Get user information from the session
$user_id = $_SESSION['user_id'];
$user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : 'guest';

// Include database connection - FIXED PATH
require_once '../../includes/db_connect.php';

// Set the active section
$activeSection = 'human_resource';

// Get user data for profile
try {
    $user_stmt = $conn->prepare("SELECT username, email, first_name, last_name FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    $user_data = $user_result->fetch_assoc();
    
    if ($user_data) {
        $display_name = !empty($user_data['first_name']) ? $user_data['first_name'] . ' ' . $user_data['last_name'] : $user_data['username'];
        $user_email = $user_data['email'];
    } else {
        $display_name = "User";
        $user_email = "";
    }
} catch (Exception $e) {
    $display_name = "User";
    $user_email = "";
}

// HR Modules Data with actual links - UPDATED PATHS
$hrModules = [
    [
        "title" => "Employees",
        "description" => "Manage all core employee records and personal information",
        "link" => "employees/employees.php",
        "icon" => "fas fa-users",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => "42"
    ],
    [
        "title" => "Talent Acquisition",
        "description" => "Manage job postings and candidate pipelines",
        "link" => "recruitment/talent_acquisition.php",
        "icon" => "fas fa-user-plus",
        "color" => "linear-gradient(135deg, #f093fb 0%, #f5576c 100%)",
        "count" => "8"
    ],
    [
        "title" => "Onboarding & Offboarding",
        "description" => "Handle new hire and exit workflows",
        "link" => "onboarding/onboarding.php",
        "icon" => "fas fa-handshake",
        "color" => "linear-gradient(135deg, #4facfe 0%, #00f2fe 100%)",
        "count" => "3"
    ],
    [
        "title" => "Payroll",
        "description" => "Process pay runs and manage payroll data",
        "link" => "payroll/payroll.php",
        "icon" => "fas fa-money-check-alt",
        "color" => "linear-gradient(135deg, #43e97b 0%, #38f9d7 100%)",
        "count" => "Process"
    ],
    [
        "title" => "Loan Applications",
        "description" => "Manage employee loan requests and repayments",
        "link" => "loans/loan_applications.php",
        "icon" => "fas fa-hand-holding-usd",
        "color" => "linear-gradient(135deg, #fa709a 0%, #fee140 100%)",
        "count" => "5"
    ],
    [
        "title" => "Benefits & Rewards",
        "description" => "Administer benefits and compensation plans",
        "link" => "benefits/benefits.php",
        "icon" => "fas fa-gift",
        "color" => "linear-gradient(135deg, #30cfd0 0%, #330867 100%)",
        "count" => "12"
    ],
    [
        "title" => "Performance Management",
        "description" => "Track goals and conduct performance reviews",
        "link" => "performance/performance_management.php",
        "icon" => "fas fa-chart-line",
        "color" => "linear-gradient(135deg, #a8edea 0%, #fed6e3 100%)",
        "count" => "Q1 Review"
    ],
    [
        "title" => "Training & Development",
        "description" => "Manage employee training and skills",
        "link" => "training/training_development.php",
        "icon" => "fas fa-graduation-cap",
        "color" => "linear-gradient(135deg, #ff9a9e 0%, #fad0c4 100%)",
        "count" => "15"
    ],
    [
        "title" => "Time & Attendance",
        "description" => "Record work hours and manage leave",
        "link" => "attendance/time_attendance.php",
        "icon" => "fas fa-clock",
        "color" => "linear-gradient(135deg, #a1c4fd 0%, #c2e9fb 100%)",
        "count" => "Active"
    ],
    [
        "title" => "Disciplinary Actions",
        "description" => "Document and track disciplinary cases",
        "link" => "disciplinary/disciplinary_actions.php",
        "icon" => "fas fa-exclamation-triangle",
        "color" => "linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%)",
        "count" => "2"
    ],
    [
        "title" => "Health & Safety",
        "description" => "Manage health and safety protocols",
        "link" => "health_safety/health_safety.php",
        "icon" => "fas fa-shield-alt",
        "color" => "linear-gradient(135deg, #ff9a9e 0%, #fecfef 100%)",
        "count" => "Compliant"
    ]
];

// Try to get actual HR statistics from database
try {
    // Get total employees count
    $employee_stmt = $conn->prepare("SELECT COUNT(*) as total FROM employees WHERE status = 'Active'");
    $employee_stmt->execute();
    $employee_result = $employee_stmt->get_result();
    $employee_data = $employee_result->fetch_assoc();
    $total_employees = $employee_data['total'] ?? 142;

    // Get active employees today (simulated - you would track login/attendance)
    $active_today = $total_employees - 14; // For demo

    // Get employees on leave
    $leave_stmt = $conn->prepare("SELECT COUNT(*) as total FROM leave_requests WHERE status = 'Approved' AND CURDATE() BETWEEN start_date AND end_date");
    $leave_stmt->execute();
    $leave_result = $leave_stmt->get_result();
    $leave_data = $leave_result->fetch_assoc();
    $on_leave = $leave_data['total'] ?? 14;

    // Get open positions
    $position_stmt = $conn->prepare("SELECT COUNT(*) as total FROM job_postings WHERE status = 'Open'");
    $position_stmt->execute();
    $position_result = $position_stmt->get_result();
    $position_data = $position_result->fetch_assoc();
    $open_positions = $position_data['total'] ?? 8;

} catch (Exception $e) {
    error_log("HR Statistics error: " . $e->getMessage());
    $total_employees = 142;
    $active_today = 128;
    $on_leave = 14;
    $open_positions = 8;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Human Resources - AccuFlow</title>
    
    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }

        .hr-card {
            position: relative;
            overflow: hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border-left: 4px solid transparent;
        }

        .hr-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px -10px rgba(0, 0, 0, 0.1);
            border-left-color: var(--card-color);
        }

        .hr-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--card-gradient);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .hr-card:hover::before {
            opacity: 0.05;
        }

        .icon-container {
            width: 64px;
            height: 64px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            position: relative;
            z-index: 1;
        }

        .count-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(0, 0, 0, 0.1);
        }

        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            position: relative;
            overflow: hidden;
        }

        .stats-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 1%, transparent 1%);
            background-size: 10px 10px;
            transform: rotate(30deg);
            opacity: 0.2;
        }

        .quick-action-btn {
            transition: all 0.3s ease;
        }

        .quick-action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px -5px rgba(0, 0, 0, 0.1);
        }

        .sidebar-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .sidebar-link:hover:not(.active) {
            background-color: #f3f4f6;
        }
    </style>
</head>

<body class="flex bg-gray-50">

    <!-- Sidebar -->
    <div class="w-64 bg-white border-r border-gray-200 h-screen flex flex-col sticky top-0">
        <div class="p-6 border-b border-gray-200">
            <h1 class="text-xl font-bold text-gray-800">AccuFlow</h1>
            <p class="text-sm text-gray-500">Accounting System</p>
        </div>
        <nav class="flex-1 p-4 overflow-y-auto">
            <ul class="space-y-2">
                <li>
                    <a href="../../dashboard.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'dashboard' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-chart-line w-5 text-center"></i>
                        <span class="text-sm font-medium">Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="human_resource.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link active">
                        <i class="fas fa-users w-5 text-center"></i>
                        <span class="text-sm font-medium">Human Resources</span>
                    </a>
                </li>
                <li>
                    <a href="../../modules/accounting/chart_of_accounts.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'chart_of_accounts' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-book w-5 text-center"></i>
                        <span class="text-sm font-medium">Chart of Accounts</span>
                    </a>
                </li>
                <li>
                    <a href="../../modules/accounting/general_ledger.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'general-ledger' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-file-invoice-dollar w-5 text-center"></i>
                        <span class="text-sm font-medium">General Ledger</span>
                    </a>
                </li>
                <li>
                    <a href="../../modules/accounts_receivable/accounts_receivable.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'accounts-receivable' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-hand-holding-usd w-5 text-center"></i>
                        <span class="text-sm font-medium">Accounts Receivable</span>
                    </a>
                </li>
                <li>
                    <a href="../../modules/accounts_payable/accounts_payable.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'accounts-payable' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-file-invoice w-5 text-center"></i>
                        <span class="text-sm font-medium">Accounts Payable</span>
                    </a>
                </li>
                <li>
                    <a href="../../modules/banking/banking.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'banking' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-university w-5 text-center"></i>
                        <span class="text-sm font-medium">Banking</span>
                    </a>
                </li>
                <li>
                    <a href="../../modules/customers/customers.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'customers' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-user-tie w-5 text-center"></i>
                        <span class="text-sm font-medium">Customers</span>
                    </a>
                </li>
                <li>
                    <a href="../../modules/vendors/vendors.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'vendors' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-building w-5 text-center"></i>
                        <span class="text-sm font-medium">Vendors</span>
                    </a>
                </li>
                <li>
                    <a href="../../modules/reports/reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'reports' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-chart-bar w-5 text-center"></i>
                        <span class="text-sm font-medium">Reports</span>
                    </a>
                </li>
                <li>
                    <a href="../../modules/settings/settings.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'settings' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-cog w-5 text-center"></i>
                        <span class="text-sm font-medium">Settings</span>
                    </a>
                </li>
            </ul>
        </nav>
        <div class="p-4 border-t border-gray-200 text-xs text-gray-500">
            <p>© 2024 AccuFlow</p>
            <p>Version 1.0.0</p>
        </div>
    </div>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col">

        <!-- Top Header -->
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <div class="relative">
                    <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                    <input type="text" placeholder="Search employees, modules..."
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
                        <i class="fas fa-user-circle text-gray-600"></i>
                        <span class="text-sm font-medium"><?= htmlspecialchars($display_name) ?></span>
                        <i class="fas fa-chevron-down text-xs text-gray-500"></i>
                    </button>
                    <div id="profileMenu"
                        class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-10">
                        <div class="px-4 py-3 border-b">
                            <p class="text-sm font-medium text-gray-800"><?= htmlspecialchars($display_name) ?></p>
                            <p class="text-xs text-gray-500 truncate"><?= htmlspecialchars($user_email) ?></p>
                        </div>
                        <div class="py-1">
                            <a href="../../modules/profile/view_profile.php"
                                class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-user mr-3 text-gray-400"></i> My Profile
                            </a>
                            <a href="../../modules/profile/edit_profile.php"
                                class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-edit mr-3 text-gray-400"></i> Edit Profile
                            </a>
                            <div class="border-t my-1"></div>
                            <a href="../../auth/logout.php"
                                class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-100">
                                <i class="fas fa-sign-out-alt mr-3"></i> Log out
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <main class="flex-1 overflow-y-auto p-6">
            <!-- Header Section -->
            <div class="mb-8">
                <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Human Resources Management</h1>
                        <p class="text-gray-600">Comprehensive HR management system for your organization</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <a href="employees/add_employee.php"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-user-plus mr-2"></i> Add Employee
                        </a>
                        <a href="settings/hr_settings.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-cog mr-2"></i> HR Settings
                        </a>
                    </div>
                </div>

                <!-- HR Statistics -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="stats-card p-6 rounded-xl">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Employees</p>
                                <p class="text-2xl font-bold mt-1"><?= $total_employees ?></p>
                            </div>
                            <i class="fas fa-users text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Active Today</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $active_today ?></p>
                            </div>
                            <i class="fas fa-user-check text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">On Leave</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $on_leave ?></p>
                            </div>
                            <i class="fas fa-calendar-alt text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Open Positions</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $open_positions ?></p>
                            </div>
                            <i class="fas fa-briefcase text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- HR Modules Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-th-large mr-2 text-blue-600"></i> HR Management Modules
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                <?php foreach ($hrModules as $module): ?>
                    <a href="<?= htmlspecialchars($module['link']) ?>"
                        class="hr-card bg-white rounded-xl border border-gray-200 p-6 group cursor-pointer block"
                        style="--card-gradient: <?= htmlspecialchars($module['color']) ?>; --card-color: <?= htmlspecialchars(explode(' ', $module['color'])[0]) ?>">

                        <!-- Module Header -->
                        <div class="flex items-start justify-between mb-4">
                            <div class="icon-container" style="background: <?= htmlspecialchars($module['color']) ?>">
                                <i class="<?= htmlspecialchars($module['icon']) ?> text-white"></i>
                            </div>
                            <div class="count-badge" style="color: <?= htmlspecialchars(explode(' ', $module['color'])[0]) ?>">
                                <?= htmlspecialchars($module['count']) ?>
                            </div>
                        </div>

                        <!-- Module Content -->
                        <h3 class="text-lg font-semibold text-gray-800 mb-2 group-hover:text-blue-700 transition-colors">
                            <?= htmlspecialchars($module['title']) ?>
                        </h3>
                        <p class="text-sm text-gray-600 mb-4 leading-relaxed">
                            <?= htmlspecialchars($module['description']) ?>
                        </p>

                        <!-- Action Button -->
                        <div class="flex items-center text-blue-600 font-medium text-sm group-hover:text-blue-700 mt-4">
                            <span>Access Module</span>
                            <i class="fas fa-arrow-right ml-2 transform group-hover:translate-x-1 transition-transform"></i>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Quick Actions Section -->
            <div class="mt-10 bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-lg font-semibold text-gray-800">
                        <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick Actions
                    </h2>
                    <a href="quick_actions.php" class="text-sm text-blue-600 font-medium hover:text-blue-800">
                        View All <i class="fas fa-arrow-right ml-1"></i>
                    </a>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <a href="payroll/generate_payroll.php"
                        class="quick-action-btn bg-white p-4 rounded-lg border border-gray-200 flex items-center hover:shadow-md transition-shadow">
                        <div
                            class="w-10 h-10 rounded-lg bg-gradient-to-r from-green-500 to-teal-500 flex items-center justify-center mr-3">
                            <i class="fas fa-file-alt text-white"></i>
                        </div>
                        <div class="text-left">
                            <p class="font-medium text-gray-800">Generate Payroll</p>
                            <p class="text-xs text-gray-500">Process monthly payroll</p>
                        </div>
                        <i class="fas fa-chevron-right text-gray-400 ml-auto"></i>
                    </a>
                    <a href="leave/approve_leave.php"
                        class="quick-action-btn bg-white p-4 rounded-lg border border-gray-200 flex items-center hover:shadow-md transition-shadow">
                        <div
                            class="w-10 h-10 rounded-lg bg-gradient-to-r from-purple-500 to-pink-500 flex items-center justify-center mr-3">
                            <i class="fas fa-user-clock text-white"></i>
                        </div>
                        <div class="text-left">
                            <p class="font-medium text-gray-800">Approve Leave</p>
                            <p class="text-xs text-gray-500">Pending: 7 requests</p>
                        </div>
                        <i class="fas fa-chevron-right text-gray-400 ml-auto"></i>
                    </a>
                    <a href="analytics/hr_analytics.php"
                        class="quick-action-btn bg-white p-4 rounded-lg border border-gray-200 flex items-center hover:shadow-md transition-shadow">
                        <div
                            class="w-10 h-10 rounded-lg bg-gradient-to-r from-orange-500 to-red-500 flex items-center justify-center mr-3">
                            <i class="fas fa-chart-bar text-white"></i>
                        </div>
                        <div class="text-left">
                            <p class="font-medium text-gray-800">HR Analytics</p>
                            <p class="text-xs text-gray-500">View department metrics</p>
                        </div>
                        <i class="fas fa-chevron-right text-gray-400 ml-auto"></i>
                    </a>
                </div>
            </div>

            <!-- Recent Activity -->
            <div class="mt-8 bg-white rounded-xl border border-gray-200 overflow-hidden">
                <div class="flex items-center justify-between p-6 border-b">
                    <div class="flex items-center gap-3">
                        <div class="p-2 rounded-lg bg-blue-50">
                            <i class="fas fa-history text-blue-600"></i>
                        </div>
                        <div>
                            <h3 class="font-semibold text-gray-800">Recent HR Activity</h3>
                            <p class="text-sm text-gray-500">Latest updates and actions</p>
                        </div>
                    </div>
                    <a href="activity/activity_log.php" class="text-sm text-blue-600 font-medium hover:text-blue-800">
                        View All <i class="fas fa-arrow-right ml-1"></i>
                    </a>
                </div>
                <div class="divide-y">
                    <?php
                    $activities = [
                        ["action" => "New employee onboarded", "user_name" => "Sarah Johnson", "created_at" => "2 hours ago"],
                        ["action" => "Payroll processed", "user_name" => "Mike Chen", "created_at" => "4 hours ago"],
                        ["action" => "Performance review scheduled", "user_name" => "Lisa Wilson", "created_at" => "1 day ago"],
                        ["action" => "Leave request approved", "user_name" => "Robert Kim", "created_at" => "2 days ago"]
                    ];
                    
                    $activity_icons = [
                        "New employee onboarded" => ["icon" => "fas fa-user-plus", "color" => "text-green-600 bg-green-50"],
                        "Payroll processed" => ["icon" => "fas fa-money-check-alt", "color" => "text-blue-600 bg-blue-50"],
                        "Performance review scheduled" => ["icon" => "fas fa-chart-line", "color" => "text-purple-600 bg-purple-50"],
                        "Leave request approved" => ["icon" => "fas fa-calendar-check", "color" => "text-yellow-600 bg-yellow-50"],
                        "default" => ["icon" => "fas fa-history", "color" => "text-gray-600 bg-gray-50"]
                    ];
                    ?>
                    <?php foreach ($activities as $activity): 
                        $icon_data = $activity_icons[$activity['action']] ?? $activity_icons['default'];
                    ?>
                        <div class="p-4 hover:bg-gray-50">
                            <div class="flex items-center">
                                <div class="p-2 rounded-lg <?= $icon_data['color'] ?> mr-3">
                                    <i class="<?= $icon_data['icon'] ?>"></i>
                                </div>
                                <div class="flex-1">
                                    <p class="font-medium text-gray-800"><?= htmlspecialchars($activity['action']) ?></p>
                                    <p class="text-sm text-gray-500">By <?= htmlspecialchars($activity['user_name']) ?></p>
                                </div>
                                <span class="text-xs text-gray-400"><?= htmlspecialchars($activity['created_at']) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </main>
    </div>

    <script>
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

        // Search functionality
        document.querySelector('input[type="text"]').addEventListener('keyup', function(e) {
            if (e.key === 'Enter') {
                const searchTerm = this.value.trim();
                if (searchTerm) {
                    window.location.href = `search.php?q=${encodeURIComponent(searchTerm)}`;
                }
            }
        });
    </script>
</body>

</html>