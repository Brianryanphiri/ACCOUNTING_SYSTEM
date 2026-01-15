<?php
// Start the session to access session variables
session_start();

// Check if the user is not logged in
if (!isset($_SESSION['user_id'])) {
    // If not logged in, redirect them to the login page
    header("Location: ../../../auth/login.php");
    exit;
}

// Get user information from the session
$user_id = $_SESSION['user_id'];
$user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : 'guest';

// Include database connection - FIXED PATH
require_once '../../../includes/db_connect.php';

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

// Get loan statistics
try {
    // Get total loan applications
    $loan_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_loans,
            SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_loans,
            SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved_loans,
            SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) as active_loans,
            SUM(balance) as total_outstanding,
            AVG(loan_amount) as avg_loan_amount
        FROM employee_loans
    ");
    $loan_stmt->execute();
    $loan_result = $loan_stmt->get_result();
    $loan_stats = $loan_result->fetch_assoc();

    $total_loans = $loan_stats['total_loans'] ?? 0;
    $pending_loans = $loan_stats['pending_loans'] ?? 0;
    $approved_loans = $loan_stats['approved_loans'] ?? 0;
    $active_loans = $loan_stats['active_loans'] ?? 0;
    $total_outstanding = $loan_stats['total_outstanding'] ?? 0;
    $avg_loan_amount = $loan_stats['avg_loan_amount'] ?? 0;

    // Get recent loan applications
    $recent_stmt = $conn->prepare("
        SELECT el.*, e.first_name, e.last_name, e.employee_code 
        FROM employee_loans el 
        JOIN employees e ON el.employee_id = e.id 
        ORDER BY el.created_at DESC 
        LIMIT 10
    ");
    $recent_stmt->execute();
    $recent_loans = $recent_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Get loan types distribution
    $type_stmt = $conn->prepare("
        SELECT 
            loan_type,
            COUNT(*) as count,
            SUM(loan_amount) as total_amount
        FROM employee_loans 
        WHERE status IN ('Active', 'Approved')
        GROUP BY loan_type
    ");
    $type_stmt->execute();
    $loan_types = $type_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

} catch (Exception $e) {
    error_log("Loan Statistics error: " . $e->getMessage());
    $total_loans = 0;
    $pending_loans = 0;
    $approved_loans = 0;
    $active_loans = 0;
    $total_outstanding = 0;
    $avg_loan_amount = 0;
    $recent_loans = [];
    $loan_types = [];
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['approve_loan'])) {
        $loan_id = $_POST['loan_id'];
        $approver_id = $user_id;

        try {
            $approve_stmt = $conn->prepare("
                UPDATE employee_loans 
                SET status = 'Approved', 
                    approved_by = ?, 
                    approved_date = CURDATE() 
                WHERE id = ?
            ");
            $approve_stmt->bind_param("ii", $approver_id, $loan_id);
            $approve_stmt->execute();

            // Refresh page to show updated data
            header("Location: loan_applications.php?success=loan_approved");
            exit;

        } catch (Exception $e) {
            $error = "Failed to approve loan: " . $e->getMessage();
        }
    }

    if (isset($_POST['reject_loan'])) {
        $loan_id = $_POST['loan_id'];

        try {
            $reject_stmt = $conn->prepare("
                UPDATE employee_loans 
                SET status = 'Rejected' 
                WHERE id = ?
            ");
            $reject_stmt->bind_param("i", $loan_id);
            $reject_stmt->execute();

            header("Location: loan_applications.php?success=loan_rejected");
            exit;

        } catch (Exception $e) {
            $error = "Failed to reject loan: " . $e->getMessage();
        }
    }

    if (isset($_POST['disburse_loan'])) {
        $loan_id = $_POST['loan_id'];

        try {
            $disburse_stmt = $conn->prepare("
                UPDATE employee_loans 
                SET status = 'Active' 
                WHERE id = ? AND status = 'Approved'
            ");
            $disburse_stmt->bind_param("i", $loan_id);
            $disburse_stmt->execute();

            header("Location: loan_applications.php?success=loan_disbursed");
            exit;

        } catch (Exception $e) {
            $error = "Failed to disburse loan: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loan Applications - AccuFlow</title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* HR-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        .loan-card {
            position: relative;
            overflow: hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border-left: 4px solid transparent;
        }

        .loan-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px -10px rgba(0, 0, 0, 0.1);
        }

        .stats-card {
            position: relative;
            overflow: hidden;
            border-radius: 16px;
            padding: 24px;
            color: white;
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

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }

        .status-approved {
            background: #d1fae5;
            color: #065f46;
        }

        .status-active {
            background: #dbeafe;
            color: #1e40af;
        }

        .status-rejected {
            background: #fee2e2;
            color: #991b1b;
        }

        .status-paid {
            background: #f3e8ff;
            color: #5b21b6;
        }

        .input-container {
            position: relative;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            transition: all 0.3s ease;
            background: white;
        }

        .input-container:focus-within {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
            transform: translateY(-2px);
        }

        .tab-button {
            padding: 12px 24px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f9fafb;
            margin-bottom: 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
        }

        .tab-button.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            transform: translateX(8px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
        }

        .tab-button:hover:not(.active) {
            background: #e5e7eb;
            transform: translateX(5px);
        }

        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }

        .modal-content {
            background: white;
            border-radius: 20px;
            padding: 32px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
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
                    <a href="../../../dashboard.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'dashboard' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-chart-line w-5 text-center"></i>
                        <span class="text-sm font-medium">Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="../../human_resource.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link active">
                        <i class="fas fa-users w-5 text-center"></i>
                        <span class="text-sm font-medium">Human Resources</span>
                    </a>
                </li>
                <li>
                    <a href="../../../modules/accounting/chart_of_accounts.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'chart_of_accounts' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-book w-5 text-center"></i>
                        <span class="text-sm font-medium">Chart of Accounts</span>
                    </a>
                </li>
                <!-- Other sidebar links... -->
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
                    <input type="text" placeholder="Search loans, employees..."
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
                            <a href="../../../modules/profile/view_profile.php"
                                class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-user mr-3 text-gray-400"></i> My Profile
                            </a>
                            <a href="../../../modules/profile/edit_profile.php"
                                class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-edit mr-3 text-gray-400"></i> Edit Profile
                            </a>
                            <div class="border-t my-1"></div>
                            <a href="../../../auth/logout.php"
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Loan Applications Management</h1>
                        <p class="text-gray-600">Manage employee loan requests, approvals, and repayments</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <a href="New_Loan_Application.php"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-hand-holding-usd mr-2"></i> New Loan Application
                        </a>
                        <button onclick="openLoanTypeModal()"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-cog mr-2"></i> Loan Types Setup
                        </button>
                    </div>
                </div>

                <!-- Success/Error Messages -->
                <?php if (isset($_GET['success'])): ?>
                    <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                        <div class="flex items-center">
                            <i class="fas fa-check-circle text-green-600 mr-3"></i>
                            <p class="text-green-700 font-medium">
                                <?php
                                switch ($_GET['success']) {
                                    case 'loan_approved':
                                        echo 'Loan has been approved successfully!';
                                        break;
                                    case 'loan_rejected':
                                        echo 'Loan has been rejected.';
                                        break;
                                    case 'loan_disbursed':
                                        echo 'Loan has been disbursed successfully!';
                                        break;
                                    default:
                                        echo 'Action completed successfully!';
                                }
                                ?>
                            </p>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (isset($error)): ?>
                    <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                        <div class="flex items-center">
                            <i class="fas fa-exclamation-circle text-red-600 mr-3"></i>
                            <p class="text-red-700 font-medium"><?= htmlspecialchars($error) ?></p>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Loan Statistics -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="stats-card" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Loans</p>
                                <p class="text-2xl font-bold mt-1"><?= $total_loans ?></p>
                            </div>
                            <i class="fas fa-file-invoice-dollar text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="stats-card" style="background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Pending Approval</p>
                                <p class="text-2xl font-bold mt-1"><?= $pending_loans ?></p>
                            </div>
                            <i class="fas fa-clock text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="stats-card" style="background: linear-gradient(135deg, #f59e0b 0%, #ec4899 100%);">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Active Loans</p>
                                <p class="text-2xl font-bold mt-1"><?= $active_loans ?></p>
                            </div>
                            <i class="fas fa-chart-line text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="stats-card" style="background: linear-gradient(135deg, #8b5cf6 0%, #06b6d4 100%);">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Outstanding Balance</p>
                                <p class="text-2xl font-bold mt-1">MWK <?= number_format($total_outstanding, 2) ?></p>
                            </div>
                            <i class="fas fa-money-bill-wave text-xl opacity-80"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Content Tabs -->
            <div class="mb-6">
                <div class="flex space-x-4 mb-6">
                    <button class="tab-button active" onclick="switchTab('pending')">
                        <i class="fas fa-clock mr-2"></i> Pending Approval
                    </button>
                    <button class="tab-button" onclick="switchTab('approved')">
                        <i class="fas fa-check-circle mr-2"></i> Approved Loans
                    </button>
                    <button class="tab-button" onclick="switchTab('active')">
                        <i class="fas fa-chart-line mr-2"></i> Active Loans
                    </button>
                    <button class="tab-button" onclick="switchTab('all')">
                        <i class="fas fa-list mr-2"></i> All Applications
                    </button>
                </div>
            </div>

            <!-- Loan Applications Table -->
            <div class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-8">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="p-2 rounded-lg bg-blue-50">
                                <i class="fas fa-file-invoice-dollar text-blue-600"></i>
                            </div>
                            <div>
                                <h3 class="font-semibold text-gray-800">Loan Applications</h3>
                                <p class="text-sm text-gray-500">Manage and review loan requests</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <select class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option>Filter by status</option>
                                <option>Pending</option>
                                <option>Approved</option>
                                <option>Active</option>
                                <option>Rejected</option>
                            </select>
                            <select class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option>Filter by type</option>
                                <option>Emergency</option>
                                <option>Housing</option>
                                <option>Vehicle</option>
                                <option>Education</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Employee</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Loan Type</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Amount</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Repayment</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Status</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Applied Date</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if (empty($recent_loans)): ?>
                                <tr>
                                    <td colspan="7" class="px-6 py-8 text-center text-gray-500">
                                        <i class="fas fa-inbox text-3xl mb-2 block text-gray-300"></i>
                                        <p>No loan applications found</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recent_loans as $loan): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="flex items-center">
                                                <div
                                                    class="flex-shrink-0 h-10 w-10 bg-blue-100 rounded-full flex items-center justify-center">
                                                    <i class="fas fa-user text-blue-600"></i>
                                                </div>
                                                <div class="ml-4">
                                                    <div class="text-sm font-medium text-gray-900">
                                                        <?= htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name']) ?>
                                                    </div>
                                                    <div class="text-sm text-gray-500">
                                                        <?= htmlspecialchars($loan['employee_code']) ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm text-gray-900"><?= htmlspecialchars($loan['loan_type']) ?> Loan
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm font-semibold text-gray-900">MWK
                                                <?= number_format($loan['loan_amount'], 2) ?></div>
                                            <div class="text-xs text-gray-500">Balance: MWK
                                                <?= number_format($loan['balance'], 2) ?></div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm text-gray-900"><?= $loan['repayment_months'] ?> months</div>
                                            <div class="text-xs text-gray-500">MWK
                                                <?= number_format($loan['monthly_installment'], 2) ?>/month</div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <?php
                                            $status_class = '';
                                            switch ($loan['status']) {
                                                case 'Pending':
                                                    $status_class = 'status-pending';
                                                    break;
                                                case 'Approved':
                                                    $status_class = 'status-approved';
                                                    break;
                                                case 'Active':
                                                    $status_class = 'status-active';
                                                    break;
                                                case 'Rejected':
                                                    $status_class = 'status-rejected';
                                                    break;
                                                case 'Paid':
                                                    $status_class = 'status-paid';
                                                    break;
                                            }
                                            ?>
                                            <span class="status-badge <?= $status_class ?>">
                                                <i class="fas fa-circle mr-1" style="font-size: 6px;"></i>
                                                <?= htmlspecialchars($loan['status']) ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= date('M d, Y', strtotime($loan['created_at'])) ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            <div class="flex space-x-2">
                                                <?php if ($loan['status'] === 'Pending'): ?>
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="loan_id" value="<?= $loan['id'] ?>">
                                                        <button type="submit" name="approve_loan"
                                                            class="text-green-600 hover:text-green-900 bg-green-50 px-3 py-1 rounded-lg text-xs">
                                                            <i class="fas fa-check mr-1"></i> Approve
                                                        </button>
                                                    </form>
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="loan_id" value="<?= $loan['id'] ?>">
                                                        <button type="submit" name="reject_loan"
                                                            class="text-red-600 hover:text-red-900 bg-red-50 px-3 py-1 rounded-lg text-xs">
                                                            <i class="fas fa-times mr-1"></i> Reject
                                                        </button>
                                                    </form>
                                                <?php elseif ($loan['status'] === 'Approved'): ?>
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="loan_id" value="<?= $loan['id'] ?>">
                                                        <button type="submit" name="disburse_loan"
                                                            class="text-blue-600 hover:text-blue-900 bg-blue-50 px-3 py-1 rounded-lg text-xs">
                                                            <i class="fas fa-money-check-alt mr-1"></i> Disburse
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <a href="loan_details.php?id=<?= $loan['id'] ?>"
                                                    class="text-gray-600 hover:text-gray-900 bg-gray-50 px-3 py-1 rounded-lg text-xs inline-flex items-center">
                                                    <i class="fas fa-eye mr-1"></i> View
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Quick Actions & Reports Section -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Quick Actions -->
                <div class="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick Actions
                    </h3>
                    <div class="space-y-3">
                        <a href="loan_management.php"
                            class="quick-action-btn bg-white p-4 rounded-lg border border-gray-200 flex items-center hover:shadow-md transition-shadow">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-green-500 to-teal-500 flex items-center justify-center mr-3">
                                <i class="fas fa-calendar-alt text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Loan Repayment Schedule</p>
                                <p class="text-xs text-gray-500">View upcoming payments</p>
                            </div>
                        </a>
                        <a href="manual_payment.php"
                            class="quick-action-btn bg-white p-4 rounded-lg border border-gray-200 flex items-center hover:shadow-md transition-shadow w-full">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-purple-500 to-pink-500 flex items-center justify-center mr-3">
                                <i class="fas fa-money-check-alt text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Record Manual Payment</p>
                                <p class="text-xs text-gray-500">Enter loan repayment</p>
                            </div>
                        </a>
                        <a href="generate_loan_report.php"
                            class="quick-action-btn bg-white p-4 rounded-lg border border-gray-200 flex items-center hover:shadow-md transition-shadow">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-orange-500 to-red-500 flex items-center justify-center mr-3">
                                <i class="fas fa-chart-bar text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Generate Loan Report</p>
                                <p class="text-xs text-gray-500">Monthly loan analysis</p>
                            </div>
                        </a>
                    </div>
                </div>

                <!-- Loan Types Distribution -->
                <div class="bg-white rounded-xl border border-gray-200 p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-chart-pie text-purple-600 mr-2"></i> Loan Types Distribution
                    </h3>
                    <div class="space-y-4">
                        <?php if (empty($loan_types)): ?>
                            <p class="text-gray-500 text-center py-4">No loan data available</p>
                        <?php else: ?>
                            <?php foreach ($loan_types as $type): ?>
                                <div class="space-y-2">
                                    <div class="flex justify-between text-sm">
                                        <span
                                            class="font-medium text-gray-700"><?= htmlspecialchars($type['loan_type']) ?></span>
                                        <span class="text-gray-600"><?= $type['count'] ?> loans</span>
                                    </div>
                                    <div class="w-full bg-gray-200 rounded-full h-2">
                                        <?php
                                        $percentage = $total_loans > 0 ? ($type['count'] / $total_loans) * 100 : 0;
                                        $color = '';
                                        switch ($type['loan_type']) {
                                            case 'Emergency':
                                                $color = 'bg-red-500';
                                                break;
                                            case 'Housing':
                                                $color = 'bg-blue-500';
                                                break;
                                            case 'Vehicle':
                                                $color = 'bg-green-500';
                                                break;
                                            case 'Education':
                                                $color = 'bg-purple-500';
                                                break;
                                            default:
                                                $color = 'bg-gray-500';
                                        }
                                        ?>
                                        <div class="<?= $color ?> h-2 rounded-full" style="width: <?= $percentage ?>%"></div>
                                    </div>
                                    <div class="text-xs text-gray-500">
                                        Total amount: MWK <?= number_format($type['total_amount'], 2) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Recent Activity -->
                <div class="bg-white rounded-xl border border-gray-200 p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                            <i class="fas fa-history text-orange-600 mr-2"></i> Recent Activity
                        </h3>
                        <a href="loan_activity.php" class="text-sm text-blue-600 font-medium hover:text-blue-800">
                            View All
                        </a>
                    </div>
                    <div class="space-y-4">
                        <?php
                        $activities = [
                            ["action" => "New loan application submitted", "user_name" => "John Doe", "created_at" => "2 hours ago"],
                            ["action" => "Loan approved by supervisor", "user_name" => "Sarah Smith", "created_at" => "4 hours ago"],
                            ["action" => "Loan disbursed to employee", "user_name" => "Mike Chen", "created_at" => "1 day ago"],
                            ["action" => "Monthly repayment received", "user_name" => "Robert Kim", "created_at" => "2 days ago"]
                        ];
                        ?>
                        <?php foreach ($activities as $activity): ?>
                            <div class="flex items-start space-x-3 p-3 hover:bg-gray-50 rounded-lg">
                                <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center">
                                    <i class="fas fa-dollar-sign text-blue-600 text-sm"></i>
                                </div>
                                <div class="flex-1">
                                    <p class="text-sm text-gray-800"><?= htmlspecialchars($activity['action']) ?></p>
                                    <div class="flex items-center text-xs text-gray-500 mt-1">
                                        <i class="fas fa-user mr-1"></i>
                                        <?= htmlspecialchars($activity['user_name']) ?>
                                        <span class="mx-2">•</span>
                                        <i class="fas fa-clock mr-1"></i>
                                        <?= htmlspecialchars($activity['created_at']) ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Loan Type Setup Modal (Stays for quick setup) -->
    <div id="loanTypeModal" class="modal-overlay">
        <div class="modal-content">
            <div class="flex items-center justify-between mb-6">
                <h2 class="text-2xl font-bold text-gray-800 flex items-center">
                    <i class="fas fa-cog text-purple-600 mr-3"></i>Loan Types Configuration
                </h2>
                <button onclick="closeLoanTypeModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>

            <form id="loanTypeForm" action="process_loan_type.php" method="POST">
                <div class="space-y-6">
                    <!-- Loan Type Setup -->
                    <div class="input-container">
                        <label for="type_name">Loan Type Name *</label>
                        <input type="text" id="type_name" name="type_name" required placeholder="e.g., Emergency Loan">
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="input-container">
                            <label for="max_amount">Maximum Amount (MWK) *</label>
                            <input type="number" id="max_amount" name="max_amount" required step="0.01"
                                placeholder="Maximum loan amount">
                        </div>

                        <div class="input-container">
                            <label for="min_amount">Minimum Amount (MWK)</label>
                            <input type="number" id="min_amount" name="min_amount" step="0.01"
                                placeholder="Minimum loan amount">
                        </div>

                        <div class="input-container">
                            <label for="max_repayment_months">Maximum Repayment Period (Months) *</label>
                            <input type="number" id="max_repayment_months" name="max_repayment_months" required min="1"
                                max="60" placeholder="Maximum months">
                        </div>

                        <div class="input-container">
                            <label for="default_interest_rate">Default Interest Rate (%)</label>
                            <input type="number" id="default_interest_rate" name="default_interest_rate" step="0.01"
                                min="0" max="20" placeholder="Default interest rate">
                        </div>
                    </div>

                    <!-- Eligibility Criteria -->
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <h4 class="font-semibold text-gray-700 mb-3">Eligibility Criteria</h4>
                        <div class="space-y-3">
                            <label class="flex items-center">
                                <input type="checkbox" name="require_probation" value="1"
                                    class="mr-3 h-5 w-5 text-blue-600">
                                <span>Employee must have completed probation</span>
                            </label>
                            <label class="flex items-center">
                                <input type="checkbox" name="require_min_salary" value="1"
                                    class="mr-3 h-5 w-5 text-blue-600">
                                <span>Minimum salary requirement</span>
                            </label>
                            <label class="flex items-center">
                                <input type="checkbox" name="require_tenure" value="1"
                                    class="mr-3 h-5 w-5 text-blue-600">
                                <span>Minimum tenure requirement (6 months)</span>
                            </label>
                            <label class="flex items-center">
                                <input type="checkbox" name="allow_multiple" value="1"
                                    class="mr-3 h-5 w-5 text-blue-600">
                                <span>Allow multiple loans</span>
                            </label>
                        </div>
                    </div>

                    <!-- Form Actions -->
                    <div class="flex justify-end space-x-4 pt-6 border-t">
                        <button type="button" onclick="closeLoanTypeModal()"
                            class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-all">
                            Cancel
                        </button>
                        <button type="submit"
                            class="px-6 py-2.5 bg-gradient-to-r from-purple-600 to-purple-700 text-white rounded-lg hover:opacity-90 transition-all">
                            Save Loan Type
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Modal functions
        function openLoanTypeModal() {
            document.getElementById('loanTypeModal').style.display = 'flex';
        }

        function closeLoanTypeModal() {
            document.getElementById('loanTypeModal').style.display = 'none';
        }

        // Tab switching
        function switchTab(tabName) {
            // Remove active class from all tabs
            document.querySelectorAll('.tab-button').forEach(tab => {
                tab.classList.remove('active');
            });

            // Add active class to clicked tab
            event.target.classList.add('active');

            // Here you would typically make an AJAX call to load the relevant data
            console.log('Switching to tab:', tabName);
        }

        // Profile menu toggle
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

        // Close modal when clicking outside
        window.onclick = function (event) {
            const loanTypeModal = document.getElementById('loanTypeModal');

            if (event.target === loanTypeModal) {
                closeLoanTypeModal();
            }
        };
    </script>
</body>

</html>