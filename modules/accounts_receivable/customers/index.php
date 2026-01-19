<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php'; // FIXED PATH
$user_id = $_SESSION['user_id'];

$page_title = "Customers - Accounts Receivable";
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?></title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* AR-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%233b82f6' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating AR icons */
        .floating-icons {
            position: fixed;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.15;
            color: #10b981;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 8%;
            animation-delay: 0s;
            color: #10b981;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 12%;
            animation-delay: -3s;
            color: #3b82f6;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 10%;
            animation-delay: -5s;
            color: #8b5cf6;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 15%;
            animation-delay: -7s;
            color: #f59e0b;
            font-size: 2.6rem;
        }

        @keyframes float {
            0% {
                transform: translateY(0px) rotate(0deg) scale(1);
            }

            25% {
                transform: translateY(-25px) rotate(90deg) scale(1.05);
            }

            50% {
                transform: translateY(0px) rotate(180deg) scale(1);
            }

            75% {
                transform: translateY(25px) rotate(270deg) scale(1.05);
            }

            100% {
                transform: translateY(0px) rotate(360deg) scale(1);
            }
        }

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Card styling */
        .card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border-left: 6px solid transparent;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-active {
            background: linear-gradient(135deg, #10b98120 0%, #10b98140 100%);
            color: #065f46;
            border: 2px solid #10b981;
        }

        .status-inactive {
            background: linear-gradient(135deg, #ef444420 0%, #ef444440 100%);
            color: #7f1d1d;
            border: 2px solid #ef4444;
        }

        .status-onhold {
            background: linear-gradient(135deg, #f59e0b20 0%, #f59e0b40 100%);
            color: #92400e;
            border: 2px solid #f59e0b;
        }

        .action-btn {
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
        }

        .btn-view {
            background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            color: white;
        }

        .btn-edit {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
        }

        .btn-delete {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }

        .btn-add {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }

        .search-box {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 12px 20px;
            transition: all 0.3s ease;
        }

        .search-box:focus-within {
            border-color: #10b981;
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.15);
        }

        .filter-btn {
            padding: 10px 20px;
            border-radius: 10px;
            background: white;
            border: 2px solid #e5e7eb;
            color: #6b7280;
            transition: all 0.3s ease;
        }

        .filter-btn:hover {
            border-color: #10b981;
            color: #10b981;
            transform: translateY(-2px);
        }

        .filter-btn.active {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border-color: #10b981;
        }

        .table-header {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-radius: 12px 12px 0 0;
            padding: 20px;
            border-bottom: 2px solid #e5e7eb;
        }

        .table-row {
            transition: all 0.3s ease;
            border-bottom: 1px solid #f1f5f9;
        }

        .table-row:hover {
            background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
            transform: translateX(5px);
        }

        .pagination-btn {
            padding: 8px 16px;
            border-radius: 8px;
            background: white;
            border: 2px solid #e5e7eb;
            color: #6b7280;
            transition: all 0.3s ease;
        }

        .pagination-btn:hover:not(.disabled) {
            border-color: #10b981;
            color: #10b981;
            transform: translateY(-2px);
        }

        .pagination-btn.active {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border-color: #10b981;
        }

        .pagination-btn.disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .customer-card {
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }

        .customer-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
            border-color: #10b981;
        }

        .customer-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: white;
            font-weight: bold;
            margin-bottom: 16px;
            box-shadow: 0 10px 25px rgba(16, 185, 129, 0.3);
        }

        .metric-card {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.95) 0%, rgba(255, 255, 255, 0.98) 100%);
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            border: 2px solid rgba(16, 185, 129, 0.1);
            transition: all 0.3s ease;
        }

        .metric-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.15);
            border-color: rgba(16, 185, 129, 0.3);
        }

        .metric-icon {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 16px;
        }

        .metric-value {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .metric-label {
            font-size: 0.875rem;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        /* Custom notification styles */
        .custom-notification {
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }

        @keyframes slideOut {
            from { transform: translateX(0); opacity: 1; }
            to { transform: translateX(100%); opacity: 0; }
        }
    </style>
</head>

<body class="py-8">

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-user-tie" title="Customer"></i>
        <i class="floating-icon fas fa-hand-holding-usd" title="Receivables"></i>
        <i class="floating-icon fas fa-file-invoice-dollar" title="Invoices"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
    </div>

    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-10">
            <div>
                <h1 class="text-4xl font-bold text-gray-800 mb-3">
                    <i class="fas fa-user-tie text-green-600 mr-3"></i>Customer Management
                </h1>
                <p class="text-gray-600">Manage all customer accounts, track balances, and monitor credit limits</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="../accounts_receivable.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to AR
                </a>
                <a href="add_customer.php"
                    class="px-6 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                    <i class="fas fa-user-plus mr-2"></i> Add New Customer
                </a>
            </div>
        </div>

        <!-- Metrics Dashboard -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
            <div class="metric-card">
                <div class="metric-icon bg-gradient-to-br from-green-100 to-green-200 text-green-700">
                    <i class="fas fa-users"></i>
                </div>
                <div class="metric-value text-green-700">
                    <?php
                    $stmt = $conn->prepare("SELECT COUNT(*) FROM customers WHERE user_id = ?");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $stmt->bind_result($total_customers);
                    $stmt->fetch();
                    $stmt->close();
                    echo number_format($total_customers);
                    ?>
                </div>
                <div class="metric-label">Total Customers</div>
            </div>

            <div class="metric-card">
                <div class="metric-icon bg-gradient-to-br from-blue-100 to-blue-200 text-blue-700">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div class="metric-value text-blue-700">
                    <?php
                    $stmt = $conn->prepare("SELECT SUM(balance) FROM customers WHERE user_id = ?");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $stmt->bind_result($total_balance);
                    $stmt->fetch();
                    $stmt->close();
                    echo "MWK " . number_format($total_balance ?: 0, 2);
                    ?>
                </div>
                <div class="metric-label">Total Balance</div>
            </div>

            <div class="metric-card">
                <div class="metric-icon bg-gradient-to-br from-orange-100 to-orange-200 text-orange-700">
                    <i class="fas fa-exclamation-circle"></i>
                </div>
                <div class="metric-value text-orange-700">
                    <?php
                    $stmt = $conn->prepare("SELECT COUNT(*) FROM customers WHERE user_id = ? AND balance > credit_limit AND credit_limit > 0");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $stmt->bind_result($over_limit);
                    $stmt->fetch();
                    $stmt->close();
                    echo number_format($over_limit);
                    ?>
                </div>
                <div class="metric-label">Over Credit Limit</div>
            </div>

            <div class="metric-card">
                <div class="metric-icon bg-gradient-to-br from-purple-100 to-purple-200 text-purple-700">
                    <i class="fas fa-file-invoice"></i>
                </div>
                <div class="metric-value text-purple-700">
                    <?php
                    $stmt = $conn->prepare("SELECT COUNT(*) FROM invoices WHERE user_id = ? AND payment_status = 'Unpaid'");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $stmt->bind_result($pending_invoices);
                    $stmt->fetch();
                    $stmt->close();
                    echo number_format($pending_invoices);
                    ?>
                </div>
                <div class="metric-label">Pending Invoices</div>
            </div>
        </div>

        <!-- Search and Filter Section -->
        <div class="card mb-8 p-6">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
                <div class="flex-1">
                    <div class="search-box flex items-center">
                        <i class="fas fa-search text-gray-400 mr-3"></i>
                        <input type="text" id="searchInput"
                            placeholder="Search customers by name, email, phone, or ID..."
                            class="w-full focus:outline-none text-gray-700">
                    </div>
                </div>
                <div class="flex items-center space-x-3">
                    <button class="filter-btn" data-filter="all">
                        <i class="fas fa-filter mr-2"></i> All
                    </button>
                    <button class="filter-btn" data-filter="active">
                        <i class="fas fa-check-circle mr-2"></i> Active
                    </button>
                    <button class="filter-btn" data-filter="overdue">
                        <i class="fas fa-exclamation-triangle mr-2"></i> Overdue
                    </button>
                    <button class="filter-btn" data-filter="overlimit">
                        <i class="fas fa-ban mr-2"></i> Over Limit
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Sort By</label>
                    <select id="sortBy"
                        class="w-full p-3 border-2 border-gray-200 rounded-xl focus:border-green-500 focus:ring-2 focus:ring-green-200 transition-all duration-300">
                        <option value="name_asc">Name (A-Z)</option>
                        <option value="name_desc">Name (Z-A)</option>
                        <option value="balance_desc">Balance (High to Low)</option>
                        <option value="balance_asc">Balance (Low to High)</option>
                        <option value="recent">Most Recent</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Customer Type</label>
                    <select id="customerType"
                        class="w-full p-3 border-2 border-gray-200 rounded-xl focus:border-green-500 focus:ring-2 focus:ring-green-200 transition-all duration-300">
                        <option value="">All Types</option>
                        <option value="Individual">Individual</option>
                        <option value="Company">Company</option>
                        <option value="Government">Government</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                    <select id="statusFilter"
                        class="w-full p-3 border-2 border-gray-200 rounded-xl focus:border-green-500 focus:ring-2 focus:ring-green-200 transition-all duration-300">
                        <option value="">All Status</option>
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                        <option value="On Hold">On Hold</option>
                    </select>
                </div>
                <div class="flex items-end">
                    <button id="applyFilters"
                        class="w-full px-6 py-3.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center justify-center shadow-lg hover:shadow-xl">
                        <i class="fas fa-sync-alt mr-2"></i> Apply Filters
                    </button>
                </div>
            </div>
        </div>

        <!-- Customers Table -->
        <div class="card overflow-hidden">
            <div class="table-header">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-bold text-gray-800">
                        <i class="fas fa-list mr-2"></i> Customer List
                    </h3>
                    <div class="text-sm text-gray-600">
                        <span id="customerCount">Loading...</span> customers found
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="bg-gray-50">
                            <th
                                class="py-4 px-6 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center">
                                    <i class="fas fa-user mr-2"></i> Customer
                                </div>
                            </th>
                            <th
                                class="py-4 px-6 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center">
                                    <i class="fas fa-info-circle mr-2"></i> Details
                                </div>
                            </th>
                            <th
                                class="py-4 px-6 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center">
                                    <i class="fas fa-chart-bar mr-2"></i> Balance & Credit
                                </div>
                            </th>
                            <th
                                class="py-4 px-6 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                <div class="flex items-center">
                                    <i class="fas fa-cog mr-2"></i> Actions
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody id="customersTableBody" class="divide-y divide-gray-100">
                        <!-- Data will be loaded via AJAX -->
                    </tbody>
                </table>
            </div>

            <!-- Loading State -->
            <div id="loadingState" class="py-12 text-center">
                <div
                    class="inline-block animate-spin rounded-full h-12 w-12 border-t-2 border-b-2 border-green-500 mb-4">
                </div>
                <p class="text-gray-600">Loading customers...</p>
            </div>

            <!-- Empty State -->
            <div id="emptyState" class="hidden py-12 text-center">
                <i class="fas fa-users text-gray-300 text-6xl mb-4"></i>
                <h4 class="text-xl font-semibold text-gray-700 mb-2">No customers found</h4>
                <p class="text-gray-500 mb-6">Get started by adding your first customer</p>
                <a href="add_customer.php"
                    class="inline-flex items-center px-6 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium shadow-lg hover:shadow-xl">
                    <i class="fas fa-user-plus mr-2"></i> Add First Customer
                </a>
            </div>

            <!-- Pagination -->
            <div id="pagination" class="hidden px-6 py-4 border-t border-gray-100">
                <div class="flex items-center justify-between">
                    <div class="text-sm text-gray-600">
                        Showing <span id="startRow">1</span> to <span id="endRow">10</span> of <span
                            id="totalRows">0</span> results
                    </div>
                    <div class="flex items-center space-x-2">
                        <button id="prevPage" class="pagination-btn disabled">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <div class="flex items-center space-x-1" id="pageNumbers"></div>
                        <button id="nextPage" class="pagination-btn disabled">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="mt-8 grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-white rounded-2xl p-6 shadow-lg border-l-4 border-green-500">
                <h4 class="text-lg font-bold text-gray-800 mb-3">
                    <i class="fas fa-bolt text-green-500 mr-2"></i> Quick Actions
                </h4>
                <div class="space-y-3">
                    <a href="add_customer.php"
                        class="block w-full text-left px-4 py-3 bg-green-50 text-green-700 rounded-lg hover:bg-green-100 transition-all duration-300">
                        <i class="fas fa-user-plus mr-2"></i> Add Customer
                    </a>
                    <a href="../invoices/create_invoice.php"
                        class="block w-full text-left px-4 py-3 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100 transition-all duration-300">
                        <i class="fas fa-file-invoice mr-2"></i> Create Invoice
                    </a>
                    <a href="../payments/record_payment.php"
                        class="block w-full text-left px-4 py-3 bg-purple-50 text-purple-700 rounded-lg hover:bg-purple-100 transition-all duration-300">
                        <i class="fas fa-money-check-alt mr-2"></i> Record Payment
                    </a>
                </div>
            </div>

            <div class="bg-white rounded-2xl p-6 shadow-lg border-l-4 border-blue-500">
                <h4 class="text-lg font-bold text-gray-800 mb-3">
                    <i class="fas fa-chart-line text-blue-500 mr-2"></i> Reports
                </h4>
                <div class="space-y-3">
                    <a href="../reports/ar_aging.php"
                        class="block w-full text-left px-4 py-3 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100 transition-all duration-300">
                        <i class="fas fa-calendar-alt mr-2"></i> AR Aging Report
                    </a>
                    <a href="../reports/customer_statements.php"
                        class="block w-full text-left px-4 py-3 bg-indigo-50 text-indigo-700 rounded-lg hover:bg-indigo-100 transition-all duration-300">
                        <i class="fas fa-file-alt mr-2"></i> Customer Statements
                    </a>
                    <a href="../reports/collections_report.php"
                        class="block w-full text-left px-4 py-3 bg-teal-50 text-teal-700 rounded-lg hover:bg-teal-100 transition-all duration-300">
                        <i class="fas fa-hand-holding-usd mr-2"></i> Collections Report
                    </a>
                </div>
            </div>

            <div class="bg-white rounded-2xl p-6 shadow-lg border-l-4 border-orange-500">
                <h4 class="text-lg font-bold text-gray-800 mb-3">
                    <i class="fas fa-cog text-orange-500 mr-2"></i> Settings
                </h4>
                <div class="space-y-3">
                    <a href="../setup/ar_control_account.php"
                        class="block w-full text-left px-4 py-3 bg-orange-50 text-orange-700 rounded-lg hover:bg-orange-100 transition-all duration-300">
                        <i class="fas fa-university mr-2"></i> AR Control Account
                    </a>
                    <a href="../setup/payment_terms.php"
                        class="block w-full text-left px-4 py-3 bg-yellow-50 text-yellow-700 rounded-lg hover:bg-yellow-100 transition-all duration-300">
                        <i class="fas fa-calendar-check mr-2"></i> Payment Terms
                    </a>
                    <a href="../setup/tax_configuration.php"
                        class="block w-full text-left px-4 py-3 bg-red-50 text-red-700 rounded-lg hover:bg-red-100 transition-all duration-300">
                        <i class="fas fa-percentage mr-2"></i> Tax Configuration
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Customer Details Modal -->
    <div id="customerModal" class="fixed inset-0 z-50 hidden overflow-y-auto">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 transition-opacity bg-gray-500 bg-opacity-75" onclick="closeModal()"></div>
            <div
                class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-4xl sm:w-full">
                <div class="bg-white px-8 pt-8 pb-6" id="modalContent">
                    <!-- Modal content will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentPage = 1;
        let pageSize = 10;
        let totalPages = 1;
        let currentFilters = {
            search: '',
            filter: 'all',
            sortBy: 'name_asc',
            customerType: '',
            status: ''
        };

        // Load customers on page load
        document.addEventListener('DOMContentLoaded', function () {
            loadCustomers();

            // Setup event listeners
            document.getElementById('searchInput').addEventListener('input', function (e) {
                currentFilters.search = e.target.value;
                debounceSearch();
            });

            document.getElementById('applyFilters').addEventListener('click', function () {
                currentFilters.sortBy = document.getElementById('sortBy').value;
                currentFilters.customerType = document.getElementById('customerType').value;
                currentFilters.status = document.getElementById('statusFilter').value;
                loadCustomers();
            });

            document.querySelectorAll('.filter-btn').forEach(btn => {
                btn.addEventListener('click', function () {
                    document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
                    this.classList.add('active');
                    currentFilters.filter = this.dataset.filter;
                    loadCustomers();
                });
            });

            // Default filter button
            document.querySelector('.filter-btn[data-filter="all"]').classList.add('active');
        });

        // Debounce search input
        let searchTimeout;
        function debounceSearch() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                loadCustomers();
            }, 300);
        }

        // Load customers via AJAX
        function loadCustomers() {
            const loading = document.getElementById('loadingState');
            const empty = document.getElementById('emptyState');
            const table = document.getElementById('customersTableBody');
            const pagination = document.getElementById('pagination');

            loading.classList.remove('hidden');
            empty.classList.add('hidden');
            table.innerHTML = '';
            pagination.classList.add('hidden');

            const params = new URLSearchParams({
                page: currentPage,
                pageSize: pageSize,
                ...currentFilters
            });

            // Use try-catch to handle JSON parse errors
            fetch(`load_customers.php?${params}`)
                .then(response => {
                    // First check if response is ok
                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }
                    return response.text(); // Get response as text first
                })
                .then(text => {
                    try {
                        const data = JSON.parse(text);
                        loading.classList.add('hidden');

                        if (data.success) {
                            if (data.customers.length === 0) {
                                empty.classList.remove('hidden');
                                return;
                            }

                            // Update count
                            document.getElementById('customerCount').textContent = data.total;

                            // Render customers
                            data.customers.forEach(customer => {
                                const row = createCustomerRow(customer);
                                table.appendChild(row);
                            });

                            // Update pagination
                            updatePagination(data.total);
                        } else {
                            showNotification(data.message || 'Error loading customers', 'error');
                        }
                    } catch (e) {
                        loading.classList.add('hidden');
                        console.error('JSON Parse Error:', e);
                        console.error('Response Text:', text);
                        showNotification('Error parsing response data. Please check console.', 'error');
                    }
                })
                .catch(error => {
                    loading.classList.add('hidden');
                    console.error('Fetch Error:', error);
                    showNotification('Network error. Please try again.', 'error');
                });
        }

        // Create customer table row
        function createCustomerRow(customer) {
            const row = document.createElement('tr');
            row.className = 'table-row';

            // Determine status badge
            let statusClass, statusText;
            switch (customer.status) {
                case 'Active':
                    statusClass = 'status-active';
                    statusText = 'Active';
                    break;
                case 'Inactive':
                    statusClass = 'status-inactive';
                    statusText = 'Inactive';
                    break;
                case 'On Hold':
                    statusClass = 'status-onhold';
                    statusText = 'On Hold';
                    break;
                default:
                    statusClass = 'status-inactive';
                    statusText = 'Inactive';
            }

            // Determine credit limit status
            const creditUsage = customer.credit_limit > 0 ? (customer.balance / customer.credit_limit * 100).toFixed(1) : 0;
            const isOverLimit = customer.balance > customer.credit_limit && customer.credit_limit > 0;

            row.innerHTML = `
                <td class="py-5 px-6">
                    <div class="flex items-center">
                        <div class="customer-avatar mr-4">
                            ${customer.customer_name.charAt(0)}
                        </div>
                        <div>
                            <h4 class="font-bold text-gray-800 text-lg">${customer.customer_name}</h4>
                            <div class="flex items-center mt-1">
                                <span class="${statusClass} status-badge mr-2">${statusText}</span>
                                <span class="text-sm text-gray-500">${customer.customer_type}</span>
                            </div>
                            <p class="text-sm text-gray-600 mt-1">
                                <i class="fas fa-id-card mr-1"></i> ${customer.customer_code || 'N/A'}
                            </p>
                        </div>
                    </div>
                </td>
                <td class="py-5 px-6">
                    <div class="space-y-2">
                        <div class="flex items-center text-sm text-gray-600">
                            <i class="fas fa-envelope mr-2 w-5"></i>
                            <span class="truncate">${customer.email || 'No email'}</span>
                        </div>
                        <div class="flex items-center text-sm text-gray-600">
                            <i class="fas fa-phone mr-2 w-5"></i>
                            <span>${customer.phone || 'No phone'}</span>
                        </div>
                        <div class="flex items-center text-sm text-gray-600">
                            <i class="fas fa-map-marker-alt mr-2 w-5"></i>
                            <span class="truncate">${customer.address || 'No address'}</span>
                        </div>
                        <div class="flex items-center text-sm text-gray-600">
                            <i class="fas fa-calendar-alt mr-2 w-5"></i>
                            <span>Created: ${new Date(customer.created_at).toLocaleDateString()}</span>
                        </div>
                    </div>
                </td>
                <td class="py-5 px-6">
                    <div class="space-y-3">
                        <div>
                            <div class="flex justify-between items-center mb-1">
                                <span class="text-sm font-medium text-gray-700">Balance</span>
                                <span class="text-lg font-bold ${customer.balance > 0 ? 'text-red-600' : 'text-green-600'}">
                                    MWK ${parseFloat(customer.balance).toLocaleString('en-US', { minimumFractionDigits: 2 })}
                                </span>
                            </div>
                            <div class="h-2 bg-gray-200 rounded-full overflow-hidden">
                                <div class="h-full ${isOverLimit ? 'bg-red-500' : 'bg-blue-500'}" 
                                     style="width: ${Math.min(creditUsage, 100)}%"></div>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-sm">
                            <div class="bg-gray-50 p-2 rounded-lg">
                                <div class="text-gray-500">Credit Limit</div>
                                <div class="font-semibold">MWK ${parseFloat(customer.credit_limit).toLocaleString('en-US', { minimumFractionDigits: 2 })}</div>
                            </div>
                            <div class="bg-gray-50 p-2 rounded-lg">
                                <div class="text-gray-500">Payment Terms</div>
                                <div class="font-semibold">${customer.payment_terms || 'Net 30'}</div>
                            </div>
                        </div>
                        ${isOverLimit ? `
                        <div class="flex items-center text-red-600 text-sm">
                            <i class="fas fa-exclamation-triangle mr-2"></i>
                            <span>Exceeded credit limit by MWK ${(customer.balance - customer.credit_limit).toLocaleString('en-US', { minimumFractionDigits: 2 })}</span>
                        </div>
                        ` : ''}
                    </div>
                </td>
                <td class="py-5 px-6">
                    <div class="flex flex-col space-y-2">
                        <button onclick="viewCustomer(${customer.id})" class="action-btn btn-view">
                            <i class="fas fa-eye mr-2"></i> View
                        </button>
                        <a href="edit_customer.php?id=${customer.id}" class="action-btn btn-edit text-center">
                            <i class="fas fa-edit mr-2"></i> Edit
                        </a>
                        <button onclick="confirmDelete(${customer.id}, '${customer.customer_name}')" class="action-btn btn-delete">
                            <i class="fas fa-trash-alt mr-2"></i> Delete
                        </button>
                        <a href="../invoices/create_invoice.php?customer_id=${customer.id}" class="action-btn bg-gradient-to-r from-purple-500 to-indigo-600 text-white text-center">
                            <i class="fas fa-file-invoice mr-2"></i> Invoice
                        </a>
                    </div>
                </td>
            `;

            return row;
        }

        // Update pagination
        function updatePagination(total) {
            totalPages = Math.ceil(total / pageSize);
            const pagination = document.getElementById('pagination');
            const startRow = (currentPage - 1) * pageSize + 1;
            const endRow = Math.min(currentPage * pageSize, total);

            if (totalPages > 1) {
                pagination.classList.remove('hidden');
                document.getElementById('startRow').textContent = startRow;
                document.getElementById('endRow').textContent = endRow;
                document.getElementById('totalRows').textContent = total;

                // Update page numbers
                const pageNumbers = document.getElementById('pageNumbers');
                pageNumbers.innerHTML = '';

                for (let i = 1; i <= totalPages; i++) {
                    const btn = document.createElement('button');
                    btn.className = `pagination-btn ${i === currentPage ? 'active' : ''}`;
                    btn.textContent = i;
                    btn.addEventListener('click', () => {
                        currentPage = i;
                        loadCustomers();
                    });
                    pageNumbers.appendChild(btn);
                }

                // Update prev/next buttons
                const prevBtn = document.getElementById('prevPage');
                const nextBtn = document.getElementById('nextPage');

                prevBtn.disabled = currentPage === 1;
                prevBtn.className = `pagination-btn ${currentPage === 1 ? 'disabled' : ''}`;
                prevBtn.onclick = currentPage === 1 ? null : () => {
                    currentPage--;
                    loadCustomers();
                };

                nextBtn.disabled = currentPage === totalPages;
                nextBtn.className = `pagination-btn ${currentPage === totalPages ? 'disabled' : ''}`;
                nextBtn.onclick = currentPage === totalPages ? null : () => {
                    currentPage++;
                    loadCustomers();
                };
            } else {
                pagination.classList.add('hidden');
            }
        }

        // View customer details
        function viewCustomer(customerId) {
            fetch(`view_customer.php?id=${customerId}`)
                .then(response => response.text())
                .then(html => {
                    const modalContent = document.getElementById('modalContent');
                    modalContent.innerHTML = html;
                    document.getElementById('customerModal').classList.remove('hidden');
                })
                .catch(error => {
                    showNotification('Error loading customer details', 'error');
                    console.error('Error:', error);
                });
        }

        // Close modal
        function closeModal() {
            document.getElementById('customerModal').classList.add('hidden');
        }

        // Confirm delete
        function confirmDelete(customerId, customerName) {
            if (confirm(`Are you sure you want to delete customer "${customerName}"? This action cannot be undone.`)) {
                fetch(`delete_customer.php?id=${customerId}`, {
                    method: 'DELETE'
                })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error(`HTTP error! status: ${response.status}`);
                        }
                        return response.json();
                    })
                    .then(data => {
                        if (data.success) {
                            showNotification('Customer deleted successfully', 'success');
                            loadCustomers();
                        } else {
                            showNotification(data.message || 'Error deleting customer', 'error');
                        }
                    })
                    .catch(error => {
                        console.error('Delete Error:', error);
                        showNotification('Network error. Please try again.', 'error');
                    });
            }
        }

        // Show notification
        function showNotification(message, type) {
            // Remove existing notifications
            document.querySelectorAll('.custom-notification').forEach(el => el.remove());
            
            const notification = document.createElement('div');
            notification.className = `custom-notification fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium z-50 ${type === 'success' ? 'bg-green-500' : 'bg-red-500'}`;
            notification.textContent = message;
            
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.style.animation = 'slideOut 0.3s ease';
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        // Close modal when clicking outside
        document.getElementById('customerModal').addEventListener('click', function (e) {
            if (e.target === this) {
                closeModal();
            }
        });
    </script>

</body>

</html>