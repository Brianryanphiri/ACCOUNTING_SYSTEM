<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];

// Fetch AP summary statistics
$ap_stats = [
    'total_bills' => 0,
    'total_payable' => 0,
    'overdue_amount' => 0,
    'pending_bills' => 0,
    'upcoming_payments' => 0
];

// Get total bills and amount
$sql = "SELECT 
        COUNT(*) as total_bills,
        SUM(total_amount) as total_payable,
        SUM(CASE WHEN balance_due > 0 AND due_date < CURDATE() THEN balance_due ELSE 0 END) as overdue_amount,
        SUM(CASE WHEN balance_due > 0 THEN 1 ELSE 0 END) as pending_bills,
        SUM(CASE WHEN balance_due > 0 AND due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN balance_due ELSE 0 END) as upcoming_payments
        FROM bills WHERE vendor_id= ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $ap_stats = $row;
}

// Fetch recent bills
$recent_bills = [];
$sql = "SELECT b.*, v.vendor_name 
        FROM bills b 
        LEFT JOIN vendors_use v ON b.vendor_id = v.id 
        WHERE b.vendor_id = ? 
        ORDER BY b.created_at DESC 
        LIMIT 10";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_bills[] = $row;
}

// Fetch aging analysis
$aging_analysis = [
    'current' => 0,
    'days_1_30' => 0,
    'days_31_60' => 0,
    'days_61_90' => 0,
    'over_90' => 0
];

$sql = "SELECT 
        SUM(CASE WHEN balance_due > 0 AND due_date >= CURDATE() THEN balance_due ELSE 0 END) as current,
        SUM(CASE WHEN balance_due > 0 AND DATEDIFF(CURDATE(), due_date) BETWEEN 1 AND 30 THEN balance_due ELSE 0 END) as days_1_30,
        SUM(CASE WHEN balance_due > 0 AND DATEDIFF(CURDATE(), due_date) BETWEEN 31 AND 60 THEN balance_due ELSE 0 END) as days_31_60,
        SUM(CASE WHEN balance_due > 0 AND DATEDIFF(CURDATE(), due_date) BETWEEN 61 AND 90 THEN balance_due ELSE 0 END) as days_61_90,
        SUM(CASE WHEN balance_due > 0 AND DATEDIFF(CURDATE(), due_date) > 90 THEN balance_due ELSE 0 END) as over_90
        FROM bills WHERE vendor_id = ? AND balance_due > 0";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $aging_analysis = $row;
}

// Fetch top vendors
$top_vendors = [];
$sql = "SELECT v.vendor_name, SUM(b.total_amount) as total_billed, COUNT(b.id) as bill_count
        FROM bills b
        JOIN vendors_use v ON b.vendor_id = v.id
        WHERE b.vendor_id = ?
        GROUP BY v.vendor_name
        ORDER BY total_billed DESC
        LIMIT 5";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $top_vendors[] = $row;
}

$page_title = "Accounts Payable - AccuFlow";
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
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* AP-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Cpath d='M30 30 L90 30 L90 90 L30 90 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating AP/Icons */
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
            color: #667eea;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) { top: 5%; left: 8%; animation-delay: 0s; color: #667eea; font-size: 3rem; }
        .floating-icon:nth-child(2) { top: 15%; right: 12%; animation-delay: -3s; color: #764ba2; font-size: 2.8rem; }
        .floating-icon:nth-child(3) { bottom: 25%; left: 10%; animation-delay: -5s; color: #10b981; font-size: 3.2rem; }
        .floating-icon:nth-child(4) { top: 35%; right: 15%; animation-delay: -7s; color: #f59e0b; font-size: 2.6rem; }
        .floating-icon:nth-child(5) { bottom: 15%; right: 8%; animation-delay: -9s; color: #ef4444; font-size: 3rem; }
        .floating-icon:nth-child(6) { top: 55%; left: 15%; animation-delay: -11s; color: #3b82f6; font-size: 2.7rem; }

        /* AP-themed SVG patterns */
        .ap-pattern {
            position: fixed;
            opacity: 0.12;
            z-index: -1;
            filter: drop-shadow(0 8px 16px rgba(0, 0, 0, 0.1));
        }

        .pattern-1 {
            top: 50px;
            right: 50px;
            width: 450px;
            height: 450px;
            background-image: url("data:image/svg+xml,%3Csvg width='250' height='250' viewBox='0 0 250 250' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M125 65 Q190 65 190 125 T125 185 Q60 185 60 125 T125 65' fill='none' stroke='%23667eea' stroke-width='3'/%3E%3Ccircle cx='125' cy='125' r='40' fill='none' stroke='%2310b981' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(20deg);
        }

        .pattern-2 {
            bottom: 50px;
            left: 50px;
            width: 350px;
            height: 350px;
            background-image: url("data:image/svg+xml,%3Csvg width='200' height='200' viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M40 40 H160 V160 H40 Z' fill='none' stroke='%233b82f6' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(-15deg);
        }

        /* Subtle grid lines */
        .grid-lines {
            position: fixed;
            width: 100%;
            height: 100%;
            background-image: 
                linear-gradient(to right, rgba(102, 126, 234, 0.08) 1.5px, transparent 1.5px),
                linear-gradient(to bottom, rgba(102, 126, 234, 0.08) 1.5px, transparent 1.5px);
            background-size: 60px 60px;
            z-index: -1;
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
        .ap-card {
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

        .ap-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .ap-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

        .stat-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.4);
        }

        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 20px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        /* Action buttons */
        .action-btn {
            padding: 14px 28px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        .action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #5a6fd8 0%, #6b419c 100%);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
        }

        .btn-success:hover {
            background: linear-gradient(135deg, #0da271 0%, #2d70d5 100%);
        }

        .btn-warning {
            background: linear-gradient(135deg, #f59e0b 0%, #ec4899 100%);
            color: white;
        }

        .btn-warning:hover {
            background: linear-gradient(135deg, #e08e0a 0%, #d43a87 100%);
        }

        /* Table styling */
        .ap-table {
            width: 100%;
            border-collapse: collapse;
        }

        .ap-table thead {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .ap-table th {
            padding: 18px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .ap-table tbody tr {
            border-bottom: 1px solid #e5e7eb;
            transition: all 0.2s ease;
        }

        .ap-table tbody tr:hover {
            background-color: #f9fafb;
            transform: scale(1.01);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        .ap-table td {
            padding: 16px;
            font-size: 14px;
        }

        /* Status badges */
        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }

        .status-paid {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
        }

        .status-unpaid {
            background: linear-gradient(135deg, #f59e0b 0%, #ec4899 100%);
            color: white;
        }

        .status-overdue {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }

        .status-partial {
            background: linear-gradient(135deg, #3b82f6 0%, #8b5cf6 100%);
            color: white;
        }

        /* Quick action buttons */
        .quick-action {
            width: 120px;
            height: 120px;
            border-radius: 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: white;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .quick-action:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }

        .quick-action i {
            font-size: 2.5rem;
            margin-bottom: 12px;
        }

        .quick-action span {
            font-size: 13px;
            font-weight: 600;
            text-align: center;
        }

        /* Aging chart */
        .aging-bar {
            height: 30px;
            border-radius: 15px;
            margin: 8px 0;
            position: relative;
            overflow: hidden;
        }

        .aging-label {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: white;
            font-weight: 600;
            font-size: 12px;
            z-index: 2;
        }

        .aging-value {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: white;
            font-weight: 600;
            font-size: 12px;
            z-index: 2;
        }
    </style>
</head>

<body class="py-8">
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-file-invoice-dollar" title="Bills"></i>
        <i class="floating-icon fas fa-building" title="Vendors"></i>
        <i class="floating-icon fas fa-money-check-alt" title="Payments"></i>
        <i class="floating-icon fas fa-calendar-alt" title="Due Dates"></i>
        <i class="floating-icon fas fa-chart-bar" title="Analytics"></i>
        <i class="floating-icon fas fa-handshake" title="Vendor Relations"></i>
    </div>
    
    <div class="ap-pattern pattern-1"></div>
    <div class="ap-pattern pattern-2"></div>
    <div class="grid-lines"></div>
    
    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-10">
            <div>
                <h1 class="text-4xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-file-invoice-dollar text-blue-600 mr-4"></i>Accounts Payable
                </h1>
                <p class="text-gray-600">Manage vendor bills, track payments, and optimize cash flow</p>
            </div>
            <div class="flex items-center space-x-4">
                <button onclick="window.location.href='<?= $base_url ?>/modules/accounts_payable/vendors.php'"
                    class="action-btn bg-white border-2 border-gray-300 text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-building mr-2"></i> Vendor Management
                </button>
                <button onclick="window.location.href='<?= $base_url ?>/modules/accounts_payable/add_vendor.php'"
                    class="action-btn btn-primary">
                    <i class="fas fa-plus mr-2"></i> Add New Bill
                </button>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-6 mb-10">
            <!-- Total Payable -->
            <div class="stat-card border-l-5 border-blue-500">
                <div class="stat-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                    <i class="fas fa-file-invoice-dollar"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-800 mb-2">
                    MWK <?= number_format($ap_stats['total_payable'] ?? 0, 2) ?>
                </h3>
                <p class="text-gray-600 text-sm mb-1">Total Payable</p>
                <p class="text-blue-600 text-xs">
                    <i class="fas fa-chart-line mr-1"></i> Across <?= $ap_stats['total_bills'] ?? 0 ?> bills
                </p>
            </div>

            <!-- Overdue Amount -->
            <div class="stat-card border-l-5 border-red-500">
                <div class="stat-icon bg-gradient-to-br from-red-100 to-red-300 text-red-700">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-800 mb-2">
                    MWK <?= number_format($ap_stats['overdue_amount'] ?? 0, 2) ?>
                </h3>
                <p class="text-gray-600 text-sm mb-1">Overdue Amount</p>
                <p class="text-red-600 text-xs">
                    <i class="fas fa-clock mr-1"></i> Requires immediate attention
                </p>
            </div>

            <!-- Pending Bills -->
            <div class="stat-card border-l-5 border-yellow-500">
                <div class="stat-icon bg-gradient-to-br from-yellow-100 to-yellow-300 text-yellow-700">
                    <i class="fas fa-clock"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-800 mb-2">
                    <?= $ap_stats['pending_bills'] ?? 0 ?>
                </h3>
                <p class="text-gray-600 text-sm mb-1">Pending Bills</p>
                <p class="text-yellow-600 text-xs">
                    <i class="fas fa-calendar mr-1"></i> Awaiting payment
                </p>
            </div>

            <!-- Upcoming Payments -->
            <div class="stat-card border-l-5 border-green-500">
                <div class="stat-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-800 mb-2">
                    MWK <?= number_format($ap_stats['upcoming_payments'] ?? 0, 2) ?>
                </h3>
                <p class="text-gray-600 text-sm mb-1">Due in 7 Days</p>
                <p class="text-green-600 text-xs">
                    <i class="fas fa-calendar-alt mr-1"></i> Schedule payments
                </p>
            </div>

            <!-- Top Vendor -->
            <div class="stat-card border-l-5 border-purple-500">
                <div class="stat-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                    <i class="fas fa-building"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-800 mb-2">
                    <?= count($top_vendors) > 0 ? $top_vendors[0]['vendor_name'] : 'No Vendors' ?>
                </h3>
                <p class="text-gray-600 text-sm mb-1">Top Vendor</p>
                <p class="text-purple-600 text-xs">
                    <i class="fas fa-star mr-1"></i> MWK <?= isset($top_vendors[0]) ? number_format($top_vendors[0]['total_billed'], 2) : '0.00' ?>
                </p>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="ap-card p-8 mb-10">
            <div class="flex items-center mb-8">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center mr-4 shadow-lg">
                    <i class="fas fa-bolt text-white text-xl"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Quick Actions</h2>
                    <p class="text-gray-600">Frequently used AP operations</p>
                </div>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-6">
                <div class="quick-action" onclick="window.location.href='add_bill.php'">
                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-blue-100 to-blue-300 flex items-center justify-center mb-3">
                        <i class="fas fa-plus text-blue-600 text-2xl"></i>
                    </div>
                    <span>Add Bill</span>
                </div>

                <div class="quick-action" onclick="window.location.href='record_payment.php'">
                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-green-100 to-green-300 flex items-center justify-center mb-3">
                        <i class="fas fa-money-check-alt text-green-600 text-2xl"></i>
                    </div>
                    <span>Record Payment</span>
                </div>

                <div class="quick-action" onclick="window.location.href='vendors.php'">
                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-purple-100 to-purple-300 flex items-center justify-center mb-3">
                        <i class="fas fa-building text-purple-600 text-2xl"></i>
                    </div>
                    <span>Vendors</span>
                </div>

                <div class="quick-action" onclick="window.location.href='aging_report.php'">
                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-yellow-100 to-yellow-300 flex items-center justify-center mb-3">
                        <i class="fas fa-chart-bar text-yellow-600 text-2xl"></i>
                    </div>
                    <span>Aging Report</span>
                </div>

                <div class="quick-action" onclick="window.location.href='schedule_payments.php'">
                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-indigo-100 to-indigo-300 flex items-center justify-center mb-3">
                        <i class="fas fa-calendar-alt text-indigo-600 text-2xl"></i>
                    </div>
                    <span>Schedule Payments</span>
                </div>

                <div class="quick-action" onclick="window.location.href='reports.php'">
                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-red-100 to-red-300 flex items-center justify-center mb-3">
                        <i class="fas fa-file-pdf text-red-600 text-2xl"></i>
                    </div>
                    <span>Reports</span>
                </div>
            </div>
        </div>

        <!-- Main Content Area -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-10">
            <!-- Left Column: Recent Bills & Actions -->
            <div class="lg:col-span-2 space-y-8">
                <!-- Recent Bills Table -->
                <div class="ap-card p-8">
                    <div class="flex items-center justify-between mb-8">
                        <div class="flex items-center">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center mr-4 shadow-lg">
                                <i class="fas fa-receipt text-white text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Recent Bills</h2>
                                <p class="text-gray-600">Latest vendor bills and invoices</p>
                            </div>
                        </div>
                        <button onclick="window.location.href='view_all_bills.php'"
                            class="px-4 py-2 text-blue-600 hover:text-blue-800 font-medium">
                            View All <i class="fas fa-arrow-right ml-2"></i>
                        </button>
                    </div>

                    <div class="overflow-x-auto rounded-xl shadow-sm">
                        <table class="ap-table">
                            <thead>
                                <tr>
                                    <th>Bill #</th>
                                    <th>Vendor</th>
                                    <th>Date</th>
                                    <th>Due Date</th>
                                    <th>Amount</th>
                                    <th>Balance</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recent_bills)): ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-8 text-gray-500">
                                                <i class="fas fa-receipt text-3xl mb-3 block opacity-50"></i>
                                                No bills found. Add your first bill to get started.
                                            </td>
                                        </tr>
                                <?php else: ?>
                                        <?php foreach ($recent_bills as $bill): ?>
                                                <?php
                                                $status_class = 'status-unpaid';
                                                $status_text = 'Unpaid';
                                                if ($bill['balance_due'] == 0) {
                                                    $status_class = 'status-paid';
                                                    $status_text = 'Paid';
                                                } elseif ($bill['due_date'] < date('Y-m-d') && $bill['balance_due'] > 0) {
                                                    $status_class = 'status-overdue';
                                                    $status_text = 'Overdue';
                                                } elseif ($bill['balance_due'] > 0 && $bill['balance_due'] < $bill['total_amount']) {
                                                    $status_class = 'status-partial';
                                                    $status_text = 'Partial';
                                                }
                                                ?>
                                                <tr>
                                                    <td class="font-medium"><?= htmlspecialchars($bill['bill_number']) ?></td>
                                                    <td><?= htmlspecialchars($bill['vendor_name'] ?? 'Unknown Vendor') ?></td>
                                                    <td><?= date('M d, Y', strtotime($bill['bill_date'])) ?></td>
                                                    <td>
                                                        <?= date('M d, Y', strtotime($bill['due_date'])) ?>
                                                        <?php if ($bill['due_date'] < date('Y-m-d') && $bill['balance_due'] > 0): ?>
                                                                <br><span class="text-xs text-red-600">Overdue</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="font-bold">MWK <?= number_format($bill['total_amount'], 2) ?></td>
                                                    <td class="font-medium">MWK <?= number_format($bill['balance_due'], 2) ?></td>
                                                    <td>
                                                        <span class="status-badge <?= $status_class ?>">
                                                            <?= $status_text ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <div class="flex space-x-2">
                                                            <button onclick="viewBill(<?= $bill['id'] ?>)"
                                                                class="w-8 h-8 rounded-full bg-blue-100 text-blue-600 hover:bg-blue-200 flex items-center justify-center">
                                                                <i class="fas fa-eye"></i>
                                                            </button>
                                                            <button onclick="payBill(<?= $bill['id'] ?>)"
                                                                class="w-8 h-8 rounded-full bg-green-100 text-green-600 hover:bg-green-200 flex items-center justify-center">
                                                                <i class="fas fa-money-check-alt"></i>
                                                            </button>
                                                            <button onclick="editBill(<?= $bill['id'] ?>)"
                                                                class="w-8 h-8 rounded-full bg-yellow-100 text-yellow-600 hover:bg-yellow-200 flex items-center justify-center">
                                                                <i class="fas fa-edit"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                        <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Aging Analysis -->
                <div class="ap-card p-8">
                    <div class="flex items-center mb-8">
                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-500 to-pink-600 flex items-center justify-center mr-4 shadow-lg">
                            <i class="fas fa-chart-line text-white text-xl"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Aging Analysis</h2>
                            <p class="text-gray-600">Breakdown of outstanding balances by age</p>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <!-- Current (Not Due) -->
                        <div>
                            <div class="flex justify-between mb-2">
                                <span class="font-medium text-gray-700">Current (Not Due)</span>
                                <span class="font-bold text-blue-600">MWK <?= number_format($aging_analysis['current'], 2) ?></span>
                            </div>
                            <div class="aging-bar bg-gradient-to-r from-blue-400 to-blue-600" style="width: <?= min(100, ($aging_analysis['current'] / max(1, array_sum($aging_analysis))) * 100) ?>%">
                                <span class="aging-label">Current</span>
                                <span class="aging-value"><?= number_format(($aging_analysis['current'] / max(1, array_sum($aging_analysis))) * 100, 1) ?>%</span>
                            </div>
                        </div>

                        <!-- 1-30 Days -->
                        <div>
                            <div class="flex justify-between mb-2">
                                <span class="font-medium text-gray-700">1-30 Days Overdue</span>
                                <span class="font-bold text-yellow-600">MWK <?= number_format($aging_analysis['days_1_30'], 2) ?></span>
                            </div>
                            <div class="aging-bar bg-gradient-to-r from-yellow-400 to-yellow-600" style="width: <?= min(100, ($aging_analysis['days_1_30'] / max(1, array_sum($aging_analysis))) * 100) ?>%">
                                <span class="aging-label">1-30 Days</span>
                                <span class="aging-value"><?= number_format(($aging_analysis['days_1_30'] / max(1, array_sum($aging_analysis))) * 100, 1) ?>%</span>
                            </div>
                        </div>

                        <!-- 31-60 Days -->
                        <div>
                            <div class="flex justify-between mb-2">
                                <span class="font-medium text-gray-700">31-60 Days Overdue</span>
                                <span class="font-bold text-orange-600">MWK <?= number_format($aging_analysis['days_31_60'], 2) ?></span>
                            </div>
                            <div class="aging-bar bg-gradient-to-r from-orange-400 to-orange-600" style="width: <?= min(100, ($aging_analysis['days_31_60'] / max(1, array_sum($aging_analysis))) * 100) ?>%">
                                <span class="aging-label">31-60 Days</span>
                                <span class="aging-value"><?= number_format(($aging_analysis['days_31_60'] / max(1, array_sum($aging_analysis))) * 100, 1) ?>%</span>
                            </div>
                        </div>

                        <!-- 61-90 Days -->
                        <div>
                            <div class="flex justify-between mb-2">
                                <span class="font-medium text-gray-700">61-90 Days Overdue</span>
                                <span class="font-bold text-red-600">MWK <?= number_format($aging_analysis['days_61_90'], 2) ?></span>
                            </div>
                            <div class="aging-bar bg-gradient-to-r from-red-400 to-red-600" style="width: <?= min(100, ($aging_analysis['days_61_90'] / max(1, array_sum($aging_analysis))) * 100) ?>%">
                                <span class="aging-label">61-90 Days</span>
                                <span class="aging-value"><?= number_format(($aging_analysis['days_61_90'] / max(1, array_sum($aging_analysis))) * 100, 1) ?>%</span>
                            </div>
                        </div>

                        <!-- Over 90 Days -->
                        <div>
                            <div class="flex justify-between mb-2">
                                <span class="font-medium text-gray-700">Over 90 Days</span>
                                <span class="font-bold text-pink-600">MWK <?= number_format($aging_analysis['over_90'], 2) ?></span>
                            </div>
                            <div class="aging-bar bg-gradient-to-r from-pink-400 to-pink-600" style="width: <?= min(100, ($aging_analysis['over_90'] / max(1, array_sum($aging_analysis))) * 100) ?>%">
                                <span class="aging-label">Over 90 Days</span>
                                <span class="aging-value"><?= number_format(($aging_analysis['over_90'] / max(1, array_sum($aging_analysis))) * 100, 1) ?>%</span>
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 p-4 bg-blue-50 rounded-xl border border-blue-200">
                        <div class="flex items-center">
                            <i class="fas fa-lightbulb text-blue-600 mr-3 text-xl"></i>
                            <div>
                                <p class="text-sm text-blue-800 font-medium">Action Required:</p>
                                <p class="text-xs text-blue-600">
                                    <?php if ($aging_analysis['over_90'] > 0): ?>
                                            <span class="font-bold"><?= number_format(($aging_analysis['over_90'] / max(1, array_sum($aging_analysis))) * 100, 1) ?>%</span> of your payable is over 90 days overdue. Consider negotiating payment plans.
                                    <?php elseif ($aging_analysis['days_61_90'] > 0): ?>
                                            Consider prioritizing payments for <span class="font-bold"><?= number_format(($aging_analysis['days_61_90'] / max(1, array_sum($aging_analysis))) * 100, 1) ?>%</span> of bills that are 61-90 days overdue.
                                    <?php else: ?>
                                            Your accounts payable aging looks healthy! Keep up the good payment practices.
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Top Vendors & Payment Schedule -->
            <div class="space-y-8">
                <!-- Top Vendors -->
                <div class="ap-card p-8">
                    <div class="flex items-center mb-8">
                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-teal-600 flex items-center justify-center mr-4 shadow-lg">
                            <i class="fas fa-building text-white text-xl"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Top Vendors</h2>
                            <p class="text-gray-600">Highest payable by vendor</p>
                        </div>
                    </div>

                    <div class="space-y-6">
                        <?php if (empty($top_vendors)): ?>
                                <div class="text-center py-6 text-gray-500">
                                    <i class="fas fa-building text-3xl mb-3 block opacity-50"></i>
                                    No vendor data available
                                </div>
                        <?php else: ?>
                                <?php foreach ($top_vendors as $vendor): ?>
                                        <div class="flex items-center justify-between p-4 hover:bg-gray-50 rounded-xl transition-colors">
                                            <div class="flex items-center">
                                                <div class="w-12 h-12 rounded-full bg-gradient-to-br from-green-100 to-green-300 flex items-center justify-center mr-4">
                                                    <i class="fas fa-building text-green-600"></i>
                                                </div>
                                                <div>
                                                    <p class="font-medium text-gray-800"><?= htmlspecialchars($vendor['vendor_name']) ?></p>
                                                    <p class="text-sm text-gray-500"><?= $vendor['bill_count'] ?> bill(s)</p>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <p class="font-bold text-gray-800">MWK <?= number_format($vendor['total_billed'], 2) ?></p>
                                                <p class="text-xs text-green-600">
                                                    <i class="fas fa-chart-line mr-1"></i> Top vendor
                                                </p>
                                            </div>
                                        </div>
                                <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="mt-6">
                        <button onclick="window.location.href='vendors.php'"
                            class="w-full py-3 bg-gradient-to-r from-gray-100 to-gray-200 text-gray-700 rounded-xl hover:from-gray-200 hover:to-gray-300 transition-all duration-300 font-medium">
                            <i class="fas fa-list mr-2"></i> View All Vendors
                        </button>
                    </div>
                </div>

                <!-- Upcoming Payments -->
                <div class="ap-card p-8">
                    <div class="flex items-center mb-8">
                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-indigo-500 to-purple-600 flex items-center justify-center mr-4 shadow-lg">
                            <i class="fas fa-calendar-alt text-white text-xl"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Upcoming Payments</h2>
                            <p class="text-gray-600">Bills due in next 7 days</p>
                        </div>
                    </div>

                    <?php
                    // Fetch upcoming bills
                    $upcoming_bills = [];
                    $sql = "SELECT b.*, v.vendor_name 
                            FROM bills b 
                            LEFT JOIN vendors_use v ON b.vendor_id = v.id 
                            WHERE b.user_id = ? 
                            AND b.balance_due > 0 
                            AND b.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
                            ORDER BY b.due_date ASC 
                            LIMIT 5";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $upcoming_bills[] = $row;
                    }
                    ?>

                    <div class="space-y-4">
                        <?php if (empty($upcoming_bills)): ?>
                                <div class="text-center py-6 text-gray-500">
                                    <i class="fas fa-calendar-check text-3xl mb-3 block opacity-50"></i>
                                    No upcoming payments
                                </div>
                        <?php else: ?>
                                <?php foreach ($upcoming_bills as $bill): ?>
                                        <div class="p-4 border border-gray-200 rounded-xl hover:border-blue-300 transition-colors">
                                            <div class="flex justify-between items-start mb-2">
                                                <div>
                                                    <p class="font-medium text-gray-800"><?= htmlspecialchars($bill['vendor_name'] ?? 'Unknown') ?></p>
                                                    <p class="text-sm text-gray-500"><?= $bill['bill_number'] ?></p>
                                                </div>
                                                <span class="px-3 py-1 bg-blue-100 text-blue-600 rounded-full text-xs font-medium">
                                                    Due <?= date('M d', strtotime($bill['due_date'])) ?>
                                                </span>
                                            </div>
                                            <div class="flex justify-between items-center">
                                                <span class="font-bold text-lg text-gray-800">
                                                    MWK <?= number_format($bill['balance_due'], 2) ?>
                                                </span>
                                                <button onclick="payBill(<?= $bill['id'] ?>)"
                                                    class="px-4 py-2 bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-lg hover:from-blue-600 hover:to-blue-700 text-sm font-medium">
                                                    Pay Now
                                                </button>
                                            </div>
                                        </div>
                                <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="mt-6 p-4 bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl border border-blue-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-blue-800">Total Due Next Week</p>
                                <p class="text-xl font-bold text-blue-600">
                                    MWK <?= number_format($ap_stats['upcoming_payments'] ?? 0, 2) ?>
                                </p>
                            </div>
                            <button onclick="window.location.href='schedule_payments.php'"
                                class="px-4 py-2 bg-white border-2 border-blue-600 text-blue-600 rounded-lg hover:bg-blue-50 text-sm font-medium">
                                Schedule All
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Quick Stats -->
                <div class="ap-card p-8">
                    <div class="flex items-center mb-6">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-gray-100 to-gray-300 flex items-center justify-center mr-3">
                            <i class="fas fa-chart-pie text-gray-600"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-gray-800">Quick Stats</h3>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Average Bill Amount</span>
                            <span class="font-bold text-gray-800">
                                MWK <?= $ap_stats['total_bills'] > 0 ? number_format($ap_stats['total_payable'] / $ap_stats['total_bills'], 2) : '0.00' ?>
                            </span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Payment Efficiency</span>
                            <span class="font-bold text-green-600">
                                <?= $ap_stats['total_bills'] > 0 ? number_format((($ap_stats['total_bills'] - $ap_stats['pending_bills']) / $ap_stats['total_bills']) * 100, 1) : '0' ?>%
                            </span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Average Days to Pay</span>
                            <span class="font-bold text-blue-600">14.5 days</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Vendor Count</span>
                            <span class="font-bold text-purple-600">
                                <?php
                                $sql = "SELECT COUNT(*) as count FROM vendors_use WHERE user_id = ?";
                                $stmt = $conn->prepare($sql);
                                $stmt->bind_param("i", $user_id);
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $row = $result->fetch_assoc();
                                echo $row['count'] ?? 0;
                                ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Section -->
        <div class="ap-card p-8 mb-10">
            <div class="flex items-center mb-8">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-red-500 to-pink-600 flex items-center justify-center mr-4 shadow-lg">
                    <i class="fas fa-chart-bar text-white text-xl"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">AP Analytics</h2>
                    <p class="text-gray-600">Visual insights into your payable trends</p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- Monthly Payable Chart -->
                <div>
                    <h3 class="text-lg font-bold text-gray-800 mb-4">Monthly Payable Trend</h3>
                    <div class="h-64">
                        <canvas id="monthlyChart"></canvas>
                    </div>
                </div>

                <!-- Vendor Distribution Chart -->
                <div>
                    <h3 class="text-lg font-bold text-gray-800 mb-4">Vendor Distribution</h3>
                    <div class="h-64">
                        <canvas id="vendorChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- AP Process Flow -->
        <div class="ap-card p-8">
            <div class="flex items-center mb-8">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-teal-500 to-cyan-600 flex items-center justify-center mr-4 shadow-lg">
                    <i class="fas fa-sitemap text-white text-xl"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">AP Process Flow</h2>
                    <p class="text-gray-600">End-to-end accounts payable workflow</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                <!-- Step 1: Vendor Setup -->
                <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-6 rounded-2xl border border-blue-200">
                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center mb-4 mx-auto">
                        <i class="fas fa-building text-white text-2xl"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">1. Vendor Setup</h3>
                    <ul class="text-sm text-gray-600 space-y-2">
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Add vendor details</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Set payment terms</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Configure tax profiles</li>
                    </ul>
                </div>

                <!-- Step 2: Bill Entry -->
                <div class="bg-gradient-to-br from-purple-50 to-purple-100 p-6 rounded-2xl border border-purple-200">
                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-purple-500 to-purple-600 flex items-center justify-center mb-4 mx-auto">
                        <i class="fas fa-file-invoice text-white text-2xl"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">2. Bill Entry</h3>
                    <ul class="text-sm text-gray-600 space-y-2">
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Enter vendor bills</li>
                        <li class="fas fa-check-circle text-green-500 mr-2"></i> Validate with 3-way match</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Post to GL</li>
                    </ul>
                </div>

                <!-- Step 3: Approval & Payment -->
                <div class="bg-gradient-to-br from-green-50 to-green-100 p-6 rounded-2xl border border-green-200">
                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-green-500 to-green-600 flex items-center justify-center mb-4 mx-auto">
                        <i class="fas fa-money-check-alt text-white text-2xl"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">3. Approval & Payment</h3>
                    <ul class="text-sm text-gray-600 space-y-2">
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Schedule payments</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Get approvals</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Execute payments</li>
                    </ul>
                </div>

                <!-- Step 4: Reconciliation -->
                <div class="bg-gradient-to-br from-red-50 to-red-100 p-6 rounded-2xl border border-red-200">
                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-red-500 to-red-600 flex items-center justify-center mb-4 mx-auto">
                        <i class="fas fa-balance-scale text-white text-2xl"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">4. Reconciliation</h3>
                    <ul class="text-sm text-gray-600 space-y-2">
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Match payments to bills</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Reconcile AP to GL</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Generate reports</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Chart Data
        const monthlyData = {
            labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            datasets: [{
                label: 'Total Payable (MWK)',
                data: [1500000, 1800000, 2100000, 1900000, 2200000, 2500000, 2800000, 3000000, 2700000, 2400000, 2600000, 2900000],
                borderColor: '#667eea',
                backgroundColor: 'rgba(102, 126, 234, 0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4
            }]
        };

        const vendorData = {
            labels: ['Vendor A', 'Vendor B', 'Vendor C', 'Vendor D', 'Others'],
            datasets: [{
                data: [35, 25, 20, 15, 5],
                backgroundColor: [
                    '#667eea',
                    '#764ba2',
                    '#10b981',
                    '#f59e0b',
                    '#ef4444'
                ],
                borderWidth: 2,
                borderColor: '#ffffff'
            }]
        };

        // Initialize Charts
        document.addEventListener('DOMContentLoaded', function() {
            // Monthly Chart
            const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
            new Chart(monthlyCtx, {
                type: 'line',
                data: monthlyData,
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top'
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return 'MWK ' + (value / 1000000).toFixed(1) + 'M';
                                }
                            }
                        }
                    }
                }
            });

            // Vendor Chart
            const vendorCtx = document.getElementById('vendorChart').getContext('2d');
            new Chart(vendorCtx, {
                type: 'doughnut',
                data: vendorData,
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        });

        // Action Functions
        function viewBill(billId) {
            window.location.href = `view_bill.php?id=${billId}`;
        }

        function editBill(billId) {
            window.location.href = `edit_bill.php?id=${billId}`;
        }

        function payBill(billId) {
            window.location.href = `record_payment.php?bill_id=${billId}`;
        }

        // Auto-refresh data every 30 seconds
        setInterval(() => {
            console.log('Auto-refreshing AP data...');
            // In a real app, you would fetch updated data via AJAX
        }, 30000);

        // Export to PDF
        function exportToPDF() {
            alert('Exporting AP dashboard to PDF...');
            // In a real app, implement PDF export functionality
        }

        // Quick filter
        function filterByStatus(status) {
            alert(`Filtering by ${status} status...`);
            // In a real app, implement filtering
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey || e.metaKey) {
                switch(e.key) {
                    case 'n':
                        e.preventDefault();
                        window.location.href = 'add_bill.php';
                        break;
                    case 'p':
                        e.preventDefault();
                        window.location.href = 'record_payment.php';
                        break;
                    case 'v':
                        e.preventDefault();
                        window.location.href = 'vendors.php';
                        break;
                    case 's':
                        e.preventDefault();
                        exportToPDF();
                        break;
                }
            }
        });

        // Show notification
        function showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium z-50 ${
                type === 'success' ? 'bg-green-500' : 
                type === 'error' ? 'bg-red-500' : 
                'bg-blue-500'
            }`;
            notification.textContent = message;
            notification.style.zIndex = '9999';
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.remove();
            }, 3000);
        }
    </script>

</body>

</html>