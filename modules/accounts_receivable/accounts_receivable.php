<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once '../../includes/db_connect.php';

// Get AR Summary Statistics
$user_id = $_SESSION['user_id'];

// Check which table exists
$invoices_table_exists = false;
$check_table = $conn->query("SHOW TABLES LIKE 'invoices_ar'");
if ($check_table->num_rows > 0) {
    $invoices_table_exists = true;
    $table_name = 'invoices_ar';
} else {
    $table_name = 'invoices';
}

// Total Outstanding AR
$total_outstanding = 0;
$stmt = $conn->prepare("SELECT SUM(balance_due) as total FROM {$table_name} WHERE user_id = ? AND balance_due > 0");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $total_outstanding = $row['total'] ?? 0;
}

// Overdue Invoices Count
$overdue_count = 0;
$today = date('Y-m-d');
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM {$table_name} WHERE user_id = ? AND balance_due > 0 AND due_date < ?");
$stmt->bind_param("is", $user_id, $today);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $overdue_count = $row['count'] ?? 0;
}

// Total Customers
$customer_count = 0;
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM customers WHERE user_id = ? AND status = 'Active'");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $customer_count = $row['count'] ?? 0;
}

// Recent Invoices (last 10)
$recent_invoices = [];
if ($invoices_table_exists) {
    // Query invoices_ar table
    $stmt = $conn->prepare("
        SELECT i.*, c.customer_name, c.id as customer_id
        FROM invoices_ar i 
        LEFT JOIN customers c ON i.customer_id = c.id AND c.user_id = i.user_id
        WHERE i.user_id = ? 
        ORDER BY i.invoice_date DESC, i.created_at DESC
        LIMIT 10
    ");
} else {
    // Query invoices table
    $stmt = $conn->prepare("
        SELECT i.*, c.customer_name, c.id as customer_id
        FROM invoices i 
        LEFT JOIN customers c ON i.customer_id = c.id AND c.user_id = i.user_id
        WHERE i.user_id = ? 
        ORDER BY i.invoice_date DESC, i.created_at DESC
        LIMIT 10
    ");
}

$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_invoices[] = $row;
}

// AR Aging Summary
$aging_summary = [
    'current' => 0,
    'days_1_30' => 0,
    'days_31_60' => 0,
    'days_61_90' => 0,
    'over_90' => 0
];

if ($invoices_table_exists) {
    $stmt = $conn->prepare("
        SELECT 
            SUM(CASE WHEN DATEDIFF(?, due_date) <= 0 THEN balance_due ELSE 0 END) as current,
            SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 1 AND 30 THEN balance_due ELSE 0 END) as days_1_30,
            SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 31 AND 60 THEN balance_due ELSE 0 END) as days_31_60,
            SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 61 AND 90 THEN balance_due ELSE 0 END) as days_61_90,
            SUM(CASE WHEN DATEDIFF(?, due_date) > 90 THEN balance_due ELSE 0 END) as over_90
        FROM invoices_ar 
        WHERE user_id = ? AND balance_due > 0
    ");
} else {
    $stmt = $conn->prepare("
        SELECT 
            SUM(CASE WHEN DATEDIFF(?, due_date) <= 0 THEN balance_due ELSE 0 END) as current,
            SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 1 AND 30 THEN balance_due ELSE 0 END) as days_1_30,
            SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 31 AND 60 THEN balance_due ELSE 0 END) as days_31_60,
            SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 61 AND 90 THEN balance_due ELSE 0 END) as days_61_90,
            SUM(CASE WHEN DATEDIFF(?, due_date) > 90 THEN balance_due ELSE 0 END) as over_90
        FROM invoices 
        WHERE user_id = ? AND balance_due > 0
    ");
}

$stmt->bind_param("sssssi", $today, $today, $today, $today, $today, $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $aging_summary = [
        'current' => $row['current'] ?? 0,
        'days_1_30' => $row['days_1_30'] ?? 0,
        'days_31_60' => $row['days_31_60'] ?? 0,
        'days_61_90' => $row['days_61_90'] ?? 0,
        'over_90' => $row['over_90'] ?? 0
    ];
}

// Top Customers by Outstanding
$top_customers = [];
if ($invoices_table_exists) {
    $stmt = $conn->prepare("
        SELECT c.id, c.customer_name, SUM(i.balance_due) as outstanding
        FROM invoices_ar i
        JOIN customers c ON i.customer_id = c.id
        WHERE i.user_id = ? AND i.balance_due > 0
        GROUP BY c.id, c.customer_name
        ORDER BY outstanding DESC
        LIMIT 5
    ");
} else {
    $stmt = $conn->prepare("
        SELECT c.id, c.customer_name, SUM(i.balance_due) as outstanding
        FROM invoices i
        JOIN customers c ON i.customer_id = c.id
        WHERE i.user_id = ? AND i.balance_due > 0
        GROUP BY c.id, c.customer_name
        ORDER BY outstanding DESC
        LIMIT 5
    ");
}

$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $top_customers[] = $row;
}

$page_title = "Accounts Receivable - AccuFlow";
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
            background: linear-gradient(135deg, #f8f9ff 0%, #eef2ff 100%);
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
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.08'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Cpath d='M30 30 L90 90 M90 30 L30 90' fill='none' stroke='%233b82f6' stroke-width='1.2'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating AR Icons */
        .floating-icons {
            position: fixed;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.1;
            color: #10b981;
            font-size: 2.5rem;
            animation: float 20s infinite linear;
        }

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 8%;
            animation-delay: 0s;
            color: #10b981;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 12%;
            animation-delay: -2s;
            color: #3b82f6;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 10%;
            animation-delay: -4s;
            color: #8b5cf6;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 15%;
            animation-delay: -6s;
            color: #f59e0b;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 8%;
            animation-delay: -8s;
            color: #ef4444;
        }

        @keyframes float {
            0% {
                transform: translateY(0px) rotate(0deg);
            }

            50% {
                transform: translateY(-20px) rotate(180deg);
            }

            100% {
                transform: translateY(0px) rotate(360deg);
            }
        }

        /* AR Stats Cards */
        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border-top: 4px solid transparent;
            overflow: hidden;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.12);
        }

        .stat-card.revenue {
            border-top-color: #10b981;
        }

        .stat-card.overdue {
            border-top-color: #ef4444;
        }

        .stat-card.customers {
            border-top-color: #3b82f6;
        }

        .stat-card.collections {
            border-top-color: #f59e0b;
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
        }

        /* Aging Bar Chart */
        .aging-bar {
            height: 8px;
            border-radius: 4px;
            margin-top: 8px;
        }

        .aging-bar.current {
            background: linear-gradient(90deg, #10b981, #34d399);
        }

        .aging-bar.days_1_30 {
            background: linear-gradient(90deg, #3b82f6, #60a5fa);
        }

        .aging-bar.days_31_60 {
            background: linear-gradient(90deg, #f59e0b, #fbbf24);
        }

        .aging-bar.days_61_90 {
            background: linear-gradient(90deg, #f97316, #fb923c);
        }

        .aging-bar.over_90 {
            background: linear-gradient(90deg, #ef4444, #f87171);
        }

        /* Quick Actions */
        .quick-action {
            background: white;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
        }

        .quick-action:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            border-color: #10b981;
        }

        .quick-action-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 1.5rem;
        }

        /* Invoice Status Badges */
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }

        .status-paid {
            background-color: #d1fae5;
            color: #065f46;
        }

        .status-unpaid {
            background-color: #fee2e2;
            color: #991b1b;
        }

        .status-partial {
            background-color: #fef3c7;
            color: #92400e;
        }

        .status-overdue {
            background-color: #fecaca;
            color: #dc2626;
        }

        .status-draft {
            background-color: #e5e7eb;
            color: #4b5563;
        }

        .status-approved {
            background-color: #dbeafe;
            color: #1e40af;
        }

        .status-issued {
            background-color: #fef3c7;
            color: #92400e;
        }

        /* AR Workflow Steps */
        .workflow-step {
            position: relative;
            padding: 15px;
            border-radius: 10px;
            background: white;
            margin-bottom: 10px;
            border-left: 4px solid #e5e7eb;
            transition: all 0.3s ease;
        }

        .workflow-step.active {
            border-left-color: #10b981;
            background: linear-gradient(90deg, rgba(16, 185, 129, 0.05), transparent);
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.1);
        }

        .workflow-step.completed {
            border-left-color: #3b82f6;
            opacity: 0.8;
        }

        .step-number {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 10px;
            background: #e5e7eb;
            color: #6b7280;
        }

        .workflow-step.active .step-number {
            background: #10b981;
            color: white;
        }

        .workflow-step.completed .step-number {
            background: #3b82f6;
            color: white;
        }
    </style>
</head>

<body class="py-8">

    <!-- Floating Background Icons -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-hand-holding-usd" title="Collections"></i>
        <i class="floating-icon fas fa-file-invoice-dollar" title="Invoices"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
        <i class="floating-icon fas fa-users" title="Customers"></i>
        <i class="floating-icon fas fa-calculator" title="Accounting"></i>
    </div>

    <div class="container mx-auto px-4 max-w-7xl">

        <!-- Header Section -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-hand-holding-usd text-green-600 mr-3"></i>Accounts Receivable
                </h1>
                <p class="text-gray-600">Manage customer invoices, payments, and collections</p>
            </div>
            <div class="flex items-center space-x-4">
                <div class="relative">
                    <input type="text" placeholder="Search invoices or customers..."
                        class="pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-transparent">
                    <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                </div>
                <button onclick="location.href='invoices/create_invoice.php'"
                    class="px-5 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                    <i class="fas fa-plus-circle mr-2"></i> Create Invoice
                </button>
            </div>
        </div>

        <!-- Stats Overview -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Total Outstanding -->
            <div class="stat-card revenue p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 mb-1">Total Outstanding</p>
                        <h3 class="text-2xl font-bold text-gray-800" data-stat="total_outstanding">MWK
                            <?= number_format($total_outstanding, 2) ?></h3>
                        <p class="text-sm text-green-600 mt-1">
                            <i class="fas fa-arrow-up mr-1"></i> From last month
                        </p>
                    </div>
                    <div class="stat-icon bg-green-100 text-green-600">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <div class="flex justify-between text-sm text-gray-600 mb-1">
                        <span>Current</span>
                        <span>MWK <?= number_format($aging_summary['current'], 2) ?></span>
                    </div>
                    <div class="aging-bar current"
                        style="width: <?= $total_outstanding > 0 ? ($aging_summary['current'] / $total_outstanding * 100) : 0 ?>%">
                    </div>
                </div>
            </div>

            <!-- Overdue Invoices -->
            <div class="stat-card overdue p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 mb-1">Overdue Invoices</p>
                        <h3 class="text-2xl font-bold text-gray-800" data-stat="overdue_count"><?= $overdue_count ?>
                        </h3>
                        <p class="text-sm text-red-600 mt-1">
                            <i class="fas fa-exclamation-triangle mr-1"></i> Requires Attention
                        </p>
                    </div>
                    <div class="stat-icon bg-red-100 text-red-600">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <div class="flex justify-between text-sm text-gray-600 mb-1">
                        <span>90+ Days</span>
                        <span><?= $aging_summary['over_90'] > 0 ? 'Yes' : 'No' ?></span>
                    </div>
                    <div class="aging-bar over_90"
                        style="width: <?= $total_outstanding > 0 ? ($aging_summary['over_90'] / $total_outstanding * 100) : 0 ?>%">
                    </div>
                </div>
            </div>

            <!-- Active Customers -->
            <div class="stat-card customers p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 mb-1">Active Customers</p>
                        <h3 class="text-2xl font-bold text-gray-800"><?= $customer_count ?></h3>
                        <p class="text-sm text-blue-600 mt-1">
                            <i class="fas fa-user-plus mr-1"></i> +5 this month
                        </p>
                    </div>
                    <div class="stat-icon bg-blue-100 text-blue-600">
                        <i class="fas fa-user-tie"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <div class="flex justify-between text-sm text-gray-600 mb-1">
                        <span>Top 5 Customers</span>
                        <span>MWK <?= number_format(array_sum(array_column($top_customers, 'outstanding')), 2) ?></span>
                    </div>
                    <div class="aging-bar days_1_30" style="width: 70%"></div>
                </div>
            </div>

            <!-- Collection Efficiency -->
            <div class="stat-card collections p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 mb-1">Collection Rate</p>
                        <h3 class="text-2xl font-bold text-gray-800">94.5%</h3>
                        <p class="text-sm text-yellow-600 mt-1">
                            <i class="fas fa-chart-line mr-1"></i> +2.3% improvement
                        </p>
                    </div>
                    <div class="stat-icon bg-yellow-100 text-yellow-600">
                        <i class="fas fa-chart-pie"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <div class="flex justify-between text-sm text-gray-600 mb-1">
                        <span>Avg. Days to Pay</span>
                        <span>32 days</span>
                    </div>
                    <div class="aging-bar days_31_60" style="width: 60%"></div>
                </div>
            </div>
        </div>

        <!-- Main Content Area -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

            <!-- Left Column: Quick Actions & AR Workflow -->
            <div class="lg:col-span-2">

                <!-- Quick Actions -->
                <div class="bg-white rounded-2xl shadow-lg p-6 mb-8">
                    <h2 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-bolt text-yellow-500 mr-2"></i> Quick Actions
                    </h2>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <a href="invoices/create_invoice.php" class="quick-action">
                            <div class="quick-action-icon bg-green-100 text-green-600">
                                <i class="fas fa-file-invoice"></i>
                            </div>
                            <h4 class="font-semibold text-gray-800">Create Invoice</h4>
                            <p class="text-sm text-gray-500 mt-1">New customer invoice</p>
                        </a>

                        <a href="payments/record_payment.php" class="quick-action">
                            <div class="quick-action-icon bg-blue-100 text-blue-600">
                                <i class="fas fa-money-check-alt"></i>
                            </div>
                            <h4 class="font-semibold text-gray-800">Record Payment</h4>
                            <p class="text-sm text-gray-500 mt-1">Receive customer payment</p>
                        </a>

                        <a href="customers/add_customer.php" class="quick-action">
                            <div class="quick-action-icon bg-purple-100 text-purple-600">
                                <i class="fas fa-user-plus"></i>
                            </div>
                            <h4 class="font-semibold text-gray-800">Add Customer</h4>
                            <p class="text-sm text-gray-500 mt-1">New customer setup</p>
                        </a>

                        <a href="reports/ar_aging.php" class="quick-action">
                            <div class="quick-action-icon bg-orange-100 text-orange-600">
                                <i class="fas fa-chart-bar"></i>
                            </div>
                            <h4 class="font-semibold text-gray-800">Aging Report</h4>
                            <p class="text-sm text-gray-500 mt-1">View outstanding invoices</p>
                        </a>
                    </div>
                </div>

                <!-- Recent Invoices -->
                <div class="bg-white rounded-2xl shadow-lg p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-xl font-bold text-gray-800 flex items-center">
                            <i class="fas fa-receipt text-blue-500 mr-2"></i> Recent Invoices
                        </h2>
                        <a href="invoices/index.php" class="text-sm text-blue-600 hover:text-blue-800 font-medium">
                            View All <i class="fas fa-arrow-right ml-1"></i>
                        </a>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="text-left text-sm text-gray-500 border-b">
                                    <th class="pb-3">Invoice #</th>
                                    <th class="pb-3">Customer</th>
                                    <th class="pb-3">Date</th>
                                    <th class="pb-3">Due Date</th>
                                    <th class="pb-3">Amount</th>
                                    <th class="pb-3">Status</th>
                                    <th class="pb-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recent_invoices)): ?>
                                    <tr>
                                        <td colspan="7" class="py-8 text-center text-gray-500">
                                            <i class="fas fa-receipt text-gray-300 text-3xl mb-3 block"></i>
                                            No invoices found
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recent_invoices as $invoice): ?>
                                        <?php
                                        // Determine status
                                        $status_class = '';
                                        $status_text = '';
                                        $status = $invoice['status'] ?? '';
                                        $balance_due = floatval($invoice['balance_due'] ?? 0);
                                        $total_amount = floatval($invoice['total_amount'] ?? 0);

                                        if ($status == 'Draft') {
                                            $status_class = 'status-draft';
                                            $status_text = 'Draft';
                                        } elseif ($status == 'Approved') {
                                            $status_class = 'status-approved';
                                            $status_text = 'Approved';
                                        } elseif ($status == 'Issued') {
                                            $status_class = 'status-issued';
                                            $status_text = 'Issued';
                                        } elseif ($balance_due == 0) {
                                            $status_class = 'status-paid';
                                            $status_text = 'Paid';
                                        } elseif ($balance_due < $total_amount) {
                                            $status_class = 'status-partial';
                                            $status_text = 'Partial';
                                        } elseif (strtotime($invoice['due_date']) < strtotime($today)) {
                                            $status_class = 'status-overdue';
                                            $status_text = 'Overdue';
                                        } else {
                                            $status_class = 'status-unpaid';
                                            $status_text = 'Unpaid';
                                        }
                                        ?>
                                        <tr class="border-b hover:bg-gray-50">
                                            <td class="py-4">
                                                <a href="invoices/view_invoice.php?id=<?= $invoice['id'] ?>"
                                                    class="font-medium text-blue-600 hover:text-blue-800">
                                                    <?= htmlspecialchars($invoice['invoice_number']) ?>
                                                </a>
                                            </td>
                                            <td class="py-4"><?= htmlspecialchars($invoice['customer_name'] ?? 'N/A') ?></td>
                                            <td class="py-4"><?= date('M d, Y', strtotime($invoice['invoice_date'])) ?></td>
                                            <td class="py-4"><?= date('M d, Y', strtotime($invoice['due_date'])) ?></td>
                                            <td class="py-4 font-medium">
                                                MWK <?= number_format($total_amount, 2) ?>
                                                <br>
                                                <span class="text-sm text-gray-500">
                                                    Due: MWK <?= number_format($balance_due, 2) ?>
                                                </span>
                                            </td>
                                            <td class="py-4">
                                                <span class="status-badge <?= $status_class ?>">
                                                    <?= $status_text ?>
                                                </span>
                                            </td>
                                            <td class="py-4">
                                                <div class="flex space-x-2">
                                                    <?php if ($balance_due > 0 && $status != 'Draft'): ?>
                                                        <a href="payments/record_payment.php?invoice_id=<?= $invoice['id'] ?>"
                                                            class="p-2 text-green-600 hover:bg-green-50 rounded-lg"
                                                            title="Record Payment">
                                                            <i class="fas fa-money-bill-wave"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                    <a href="invoices/view_invoice.php?id=<?= $invoice['id'] ?>"
                                                        class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg"
                                                        title="View Details">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <?php if ($status == 'Draft'): ?>
                                                        <a href="invoices/edit_invoice.php?id=<?= $invoice['id'] ?>"
                                                            class="p-2 text-yellow-600 hover:bg-yellow-50 rounded-lg"
                                                            title="Edit Invoice">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (empty($recent_invoices)): ?>
                        <div class="text-center py-8">
                            <i class="fas fa-receipt text-gray-300 text-4xl mb-4"></i>
                            <h3 class="text-lg font-medium text-gray-700 mb-2">No Invoices Yet</h3>
                            <p class="text-gray-500 mb-4">Create your first invoice to get started</p>
                            <a href="invoices/create_invoice.php"
                                class="inline-flex items-center px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                                <i class="fas fa-plus mr-2"></i> Create First Invoice
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Column: AR Workflow & Top Customers -->
            <div>

                <!-- AR Workflow -->
                <div class="bg-white rounded-2xl shadow-lg p-6 mb-8">
                    <h2 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-sitemap text-purple-500 mr-2"></i> AR Workflow
                    </h2>

                    <div class="space-y-3">
                        <div class="workflow-step active">
                            <div class="flex items-center">
                                <div class="step-number">1</div>
                                <div>
                                    <h4 class="font-semibold text-gray-800">Customer Setup</h4>
                                    <p class="text-sm text-gray-500">Create customer master record</p>
                                </div>
                            </div>
                        </div>

                        <div class="workflow-step active">
                            <div class="flex items-center">
                                <div class="step-number">2</div>
                                <div>
                                    <h4 class="font-semibold text-gray-800">Invoice Creation</h4>
                                    <p class="text-sm text-gray-500">Generate and approve invoice</p>
                                </div>
                            </div>
                        </div>

                        <div class="workflow-step">
                            <div class="flex items-center">
                                <div class="step-number">3</div>
                                <div>
                                    <h4 class="font-semibold text-gray-800">Invoice Posting</h4>
                                    <p class="text-sm text-gray-500">Post to General Ledger</p>
                                </div>
                            </div>
                        </div>

                        <div class="workflow-step">
                            <div class="flex items-center">
                                <div class="step-number">4</div>
                                <div>
                                    <h4 class="font-semibold text-gray-800">Payment Collection</h4>
                                    <p class="text-sm text-gray-500">Receive and allocate payments</p>
                                </div>
                            </div>
                        </div>

                        <div class="workflow-step">
                            <div class="flex items-center">
                                <div class="step-number">5</div>
                                <div>
                                    <h4 class="font-semibold text-gray-800">Reconciliation</h4>
                                    <p class="text-sm text-gray-500">AR sub-ledger vs GL balance</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 p-4 bg-blue-50 rounded-lg">
                        <h4 class="font-semibold text-blue-800 mb-2">
                            <i class="fas fa-lightbulb mr-2"></i> Golden Rule
                        </h4>
                        <p class="text-sm text-blue-700">
                            "No invoice → no AR. Always reconcile AR sub-ledger with GL control account."
                        </p>
                    </div>
                </div>

                <!-- Top Customers -->
                <div class="bg-white rounded-2xl shadow-lg p-6">
                    <h2 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-crown text-yellow-500 mr-2"></i> Top Customers by Outstanding
                    </h2>

                    <div class="space-y-4">
                        <?php if (empty($top_customers)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-users text-gray-300 text-3xl mb-2"></i>
                                <p class="text-gray-500">No outstanding customer balances</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($top_customers as $index => $customer): ?>
                                <div class="flex items-center justify-between p-3 hover:bg-gray-50 rounded-lg">
                                    <div class="flex items-center">
                                        <div
                                            class="w-8 h-8 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center mr-3">
                                            <?= $index + 1 ?>
                                        </div>
                                        <div>
                                            <h4 class="font-medium text-gray-800">
                                                <?= htmlspecialchars($customer['customer_name']) ?></h4>
                                            <p class="text-sm text-gray-500">Outstanding balance</p>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <p class="font-bold text-gray-800">
                                            MWK <?= number_format($customer['outstanding'], 2) ?>
                                        </p>
                                        <a href="customers/edit_customer.php?id=<?= $customer['id'] ?? '#' ?>"
                                            class="text-sm text-blue-600 hover:text-blue-800">
                                            View <i class="fas fa-external-link-alt ml-1"></i>
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="mt-6 pt-4 border-t">
                        <a href="customers/index.php"
                            class="flex items-center justify-center px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                            <i class="fas fa-list mr-2"></i> View All Customers
                        </a>
                    </div>
                </div>

                <!-- AR Aging Summary -->
                <div class="bg-white rounded-2xl shadow-lg p-6 mt-8">
                    <h2 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-chart-bar text-green-500 mr-2"></i> AR Aging Summary
                    </h2>

                    <div class="space-y-4">
                        <?php
                        $aging_buckets = [
                            ['label' => 'Current', 'amount' => $aging_summary['current'], 'class' => 'current'],
                            ['label' => '1-30 Days', 'amount' => $aging_summary['days_1_30'], 'class' => 'days_1_30'],
                            ['label' => '31-60 Days', 'amount' => $aging_summary['days_31_60'], 'class' => 'days_31_60'],
                            ['label' => '61-90 Days', 'amount' => $aging_summary['days_61_90'], 'class' => 'days_61_90'],
                            ['label' => 'Over 90 Days', 'amount' => $aging_summary['over_90'], 'class' => 'over_90']
                        ];

                        foreach ($aging_buckets as $bucket):
                            $percentage = $total_outstanding > 0 ? ($bucket['amount'] / $total_outstanding * 100) : 0;
                            ?>
                            <div>
                                <div class="flex justify-between text-sm mb-1">
                                    <span class="font-medium text-gray-700"><?= $bucket['label'] ?></span>
                                    <span class="text-gray-800">MWK <?= number_format($bucket['amount'], 2) ?></span>
                                </div>
                                <div class="w-full bg-gray-200 rounded-full h-2">
                                    <div class="aging-bar <?= $bucket['class'] ?> h-2 rounded-full"
                                        style="width: <?= $percentage ?>%"></div>
                                </div>
                                <div class="text-right text-xs text-gray-500 mt-1">
                                    <?= number_format($percentage, 1) ?>%
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="mt-6">
                        <a href="reports/ar_aging.php"
                            class="flex items-center justify-center px-4 py-2 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90">
                            <i class="fas fa-chart-line mr-2"></i> View Detailed Aging Report
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bottom Section: Key Metrics -->
        <div class="mt-8 grid grid-cols-1 md:grid-cols-3 gap-6">
            <!-- Collection Efficiency -->
            <div class="bg-white rounded-2xl shadow p-6">
                <h3 class="font-bold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-bullseye text-blue-500 mr-2"></i> Collection Efficiency
                </h3>
                <div class="space-y-3">
                    <div class="flex justify-between">
                        <span class="text-gray-600">Average Days to Pay</span>
                        <span class="font-semibold">32 days</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Collection Success Rate</span>
                        <span class="font-semibold text-green-600">94.5%</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Disputed Invoices</span>
                        <span class="font-semibold text-red-600">3</span>
                    </div>
                </div>
            </div>

            <!-- Credit Management -->
            <div class="bg-white rounded-2xl shadow p-6">
                <h3 class="font-bold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-credit-card text-purple-500 mr-2"></i> Credit Management
                </h3>
                <div class="space-y-3">
                    <div class="flex justify-between">
                        <span class="text-gray-600">Total Credit Limit</span>
                        <span class="font-semibold">MWK 5,000,000</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Credit Utilized</span>
                        <span class="font-semibold text-yellow-600">68%</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Customers Over Limit</span>
                        <span class="font-semibold">2</span>
                    </div>
                </div>
            </div>

            <!-- Month-to-Date -->
            <div class="bg-white rounded-2xl shadow p-6">
                <h3 class="font-bold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-calendar-alt text-green-500 mr-2"></i> Month to Date
                </h3>
                <div class="space-y-3">
                    <div class="flex justify-between">
                        <span class="text-gray-600">Invoices Created</span>
                        <span class="font-semibold"><?= count($recent_invoices) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Payments Received</span>
                        <span class="font-semibold text-green-600">MWK
                            <?= number_format($total_outstanding, 2) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">New Customers</span>
                        <span class="font-semibold">5</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- System Alerts -->
        <?php if ($overdue_count > 0): ?>
            <div class="mt-8 bg-gradient-to-r from-red-50 to-orange-50 border border-red-200 rounded-2xl p-6">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <i class="fas fa-exclamation-triangle text-red-500 text-2xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-red-800">Attention Required</h3>
                        <div class="mt-1 text-red-700">
                            <p>You have <strong><?= $overdue_count ?></strong> overdue invoices totaling
                                <strong>MWK <?= number_format($aging_summary['over_90'], 2) ?></strong> over 90 days.
                            </p>
                        </div>
                    </div>
                    <div class="ml-auto">
                        <a href="collections/index.php" class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700">
                            <i class="fas fa-phone mr-2"></i> Start Collections
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- JavaScript for Interactive Elements -->
    <script>
        // Auto-refresh stats every 60 seconds
        function refreshStats() {
            fetch('includes/refresh_ar_stats.php')
                .then(response => response.json())
                .then(data => {
                    // Update stats dynamically
                    document.querySelector('[data-stat="total_outstanding"]').textContent =
                        'MWK ' + new Intl.NumberFormat('en-US', { minimumFractionDigits: 2 }).format(data.total_outstanding);
                    document.querySelector('[data-stat="overdue_count"]').textContent = data.overdue_count;
                })
                .catch(error => console.error('Error refreshing stats:', error));
        }

        // Set up auto-refresh
        setInterval(refreshStats, 60000);

        // Quick search functionality
        document.querySelector('input[placeholder*="Search"]').addEventListener('input', function (e) {
            const searchTerm = e.target.value.toLowerCase();
            // Implement search logic here
            console.log('Searching for:', searchTerm);
        });

        // Tooltip initialization
        document.querySelectorAll('[title]').forEach(el => {
            el.addEventListener('mouseenter', function (e) {
                // Add custom tooltip logic if needed
            });
        });

        // Export functionality
        function exportARData(format) {
            const url = `reports/export_ar.php?format=${format}`;
            window.open(url, '_blank');
        }

        // Print aging report
        function printAgingReport() {
            window.open('reports/ar_aging.php?print=true', '_blank');
        }

        // Initialize dashboard
        document.addEventListener('DOMContentLoaded', function () {
            console.log('AR Dashboard initialized');

            // Debug: Log recent invoices count
            console.log('Recent invoices found:', <?= count($recent_invoices) ?>);
            <?php if (!empty($recent_invoices)): ?>
                console.log('Sample invoice:', <?= json_encode($recent_invoices[0] ?? []) ?>);
            <?php endif; ?>
        });
    </script>

</body>

</html>