<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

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

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$customer_filter = $_GET['customer'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$search = $_GET['search'] ?? '';

// Build query with filters
$where_conditions = ["i.user_id = ?"];
$params = [$user_id];
$param_types = "i";

// Status filter
if ($status_filter !== 'all') {
    $where_conditions[] = "i.status = ?";
    $params[] = $status_filter;
    $param_types .= "s";
}

// Customer filter
if (!empty($customer_filter)) {
    $where_conditions[] = "i.customer_id = ?";
    $params[] = $customer_filter;
    $param_types .= "i";
}

// Date range filter
if (!empty($date_from) && !empty($date_to)) {
    $where_conditions[] = "i.invoice_date BETWEEN ? AND ?";
    $params[] = $date_from;
    $params[] = $date_to;
    $param_types .= "ss";
}

// Search filter
if (!empty($search)) {
    $where_conditions[] = "(i.invoice_number LIKE ? OR c.customer_name LIKE ? OR i.reference LIKE ?)";
    $search_term = "%{$search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $param_types .= "sss";
}

$where_clause = implode(" AND ", $where_conditions);

// Get total count for pagination
$count_query = "
    SELECT COUNT(*) as total 
    FROM {$table_name} i
    LEFT JOIN customers c ON i.customer_id = c.id AND c.user_id = i.user_id
    WHERE {$where_clause}
";

$stmt = $conn->prepare($count_query);
if (count($params) > 1) {
    $stmt->bind_param($param_types, ...$params);
} else {
    $stmt->bind_param("i", $user_id);
}
$stmt->execute();
$count_result = $stmt->get_result();
$total_rows = $count_result->fetch_assoc()['total'];
$stmt->close();

// Pagination
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$per_page = 20;
$total_pages = ceil($total_rows / $per_page);
$offset = ($page - 1) * $per_page;

// Get invoices with filters and pagination
$query = "
    SELECT i.*, c.customer_name, c.email as customer_email, c.phone as customer_phone
    FROM {$table_name} i
    LEFT JOIN customers c ON i.customer_id = c.id AND c.user_id = i.user_id
    WHERE {$where_clause}
    ORDER BY i.invoice_date DESC, i.created_at DESC
    LIMIT ? OFFSET ?
";

// Add pagination parameters
$params[] = $per_page;
$params[] = $offset;
$param_types .= "ii";

$stmt = $conn->prepare($query);
$stmt->bind_param($param_types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$invoices = [];
while ($row = $result->fetch_assoc()) {
    $invoices[] = $row;
}
$stmt->close();

// Get customers for filter dropdown
$customers = [];
$stmt = $conn->prepare("SELECT id, customer_name FROM customers WHERE user_id = ? ORDER BY customer_name");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$customer_result = $stmt->get_result();
while ($row = $customer_result->fetch_assoc()) {
    $customers[] = $row;
}
$stmt->close();

// Get status counts for filter tabs
$status_counts = [];
$statuses = ['Draft', 'Approved', 'Issued', 'Partially Paid', 'Paid', 'Overdue', 'Cancelled'];
foreach ($statuses as $status) {
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM {$table_name} WHERE user_id = ? AND status = ?");
    $stmt->bind_param("is", $user_id, $status);
    $stmt->execute();
    $status_result = $stmt->get_result();
    $count = $status_result->fetch_assoc()['count'];
    $status_counts[$status] = $count;
    $stmt->close();
}

// Get summary statistics
$summary_stats = [];
$stats_query = "
    SELECT 
        COUNT(*) as total_invoices,
        SUM(total_amount) as total_amount,
        SUM(balance_due) as total_outstanding,
        SUM(CASE WHEN balance_due = 0 THEN 1 ELSE 0 END) as paid_invoices,
        SUM(CASE WHEN balance_due > 0 AND due_date < CURDATE() THEN 1 ELSE 0 END) as overdue_invoices
    FROM {$table_name}
    WHERE user_id = ?
";
$stmt = $conn->prepare($stats_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stats_result = $stmt->get_result();
$summary_stats = $stats_result->fetch_assoc();
$stmt->close();

$page_title = "Invoices - AccuFlow";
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
    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        :root {
            --primary-color: #10b981;
            --primary-dark: #059669;
            --secondary-color: #3b82f6;
            --accent-color: #8b5cf6;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --success-color: #10b981;
            --text-primary: #1f2937;
            --text-secondary: #6b7280;
            --bg-light: #f9fafb;
            --bg-white: #ffffff;
            --border-color: #e5e7eb;
            --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.12);
            --shadow-md: 0 4px 6px rgba(0, 0, 0, 0.05);
            --shadow-lg: 0 10px 25px rgba(0, 0, 0, 0.1);
            --shadow-xl: 0 20px 40px rgba(0, 0, 0, 0.15);
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f0f9ff 0%, #e6f7ff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Invoice-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='150' height='150' viewBox='0 0 150 150' xmlns='http://www.w3.org/2000/svg' opacity='0.05'%3E%3Cpath d='M75 20 L130 75 L75 130 L20 75 Z' fill='none' stroke='%2310b981' stroke-width='2'/%3E%3Cpath d='M75 50 L100 75 L75 100 L50 75 Z' fill='none' stroke='%233b82f6' stroke-width='1.5'/%3E%3Ccircle cx='75' cy='75' r='15' fill='none' stroke='%23f59e0b' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 150px;
            z-index: -1;
        }

        /* Floating Invoice Icons */
        .floating-icons {
            position: fixed;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.08;
            color: #10b981;
            font-size: 3rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 8%;
            animation-delay: 0s;
            color: #10b981;
            font-size: 3.5rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 12%;
            animation-delay: -3s;
            color: #3b82f6;
            font-size: 3rem;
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
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 8%;
            animation-delay: -9s;
            color: #ef4444;
            font-size: 3.3rem;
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

        /* Invoice Cards */
        .invoice-section {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border-left: 6px solid transparent;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
            margin-bottom: 25px;
        }

        .invoice-section::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

        .invoice-section:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .section-icon {
            width: 55px;
            height: 55px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-right: 15px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        /* Status Badges */
        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-draft {
            background-color: #f3f4f6;
            color: #6b7280;
        }

        .status-approved {
            background-color: #dbeafe;
            color: #1e40af;
        }

        .status-issued {
            background-color: #fef3c7;
            color: #92400e;
        }

        .status-paid {
            background-color: #d1fae5;
            color: #065f46;
        }

        .status-overdue {
            background-color: #fee2e2;
            color: #991b1b;
        }

        .status-partial {
            background-color: #fef3c7;
            color: #92400e;
        }

        .status-cancelled {
            background-color: #f3f4f6;
            color: #6b7280;
        }

        /* Filter Tabs */
        .filter-tab {
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            background: white;
            border: 2px solid transparent;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            box-shadow: var(--shadow-sm);
        }

        .filter-tab:hover {
            border-color: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .filter-tab.active {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            border-color: var(--primary-color);
            box-shadow: var(--shadow-lg);
        }

        /* Stats Cards */
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: var(--shadow-md);
            transition: all 0.3s ease;
            border-top: 4px solid transparent;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-xl);
        }

        .stat-card.revenue {
            border-top-color: #10b981;
        }

        .stat-card.outstanding {
            border-top-color: #3b82f6;
        }

        .stat-card.paid {
            border-top-color: #8b5cf6;
        }

        .stat-card.overdue {
            border-top-color: #ef4444;
        }

        /* Table Styling */
        .invoice-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .invoice-table th {
            background: linear-gradient(135deg, #f8fafc, #f1f5f9);
            padding: 16px;
            text-align: left;
            font-weight: 600;
            color: #4b5563;
            border-bottom: 2px solid #e5e7eb;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .invoice-table td {
            padding: 16px;
            border-bottom: 1px solid #f3f4f6;
            transition: all 0.2s ease;
        }

        .invoice-table tr:hover td {
            background: #f9fafb;
            transform: scale(1.01);
        }

        /* Action Buttons */
        .action-btn {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            background: transparent;
            color: #6b7280;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .action-btn:hover {
            background: #f3f4f6;
            color: #1f2937;
        }

        .action-btn.view:hover {
            color: #3b82f6;
            background: rgba(59, 130, 246, 0.1);
        }

        .action-btn.edit:hover {
            color: #f59e0b;
            background: rgba(245, 158, 11, 0.1);
        }

        .action-btn.delete:hover {
            color: #ef4444;
            background: rgba(239, 68, 68, 0.1);
        }

        .action-btn.print:hover {
            color: #10b981;
            background: rgba(16, 185, 129, 0.1);
        }

        /* Pagination */
        .pagination {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 30px;
        }

        .page-link {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: white;
            border: 2px solid #e5e7eb;
            color: #4b5563;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .page-link:hover {
            border-color: #10b981;
            color: #10b981;
            transform: translateY(-2px);
        }

        .page-link.active {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border-color: #10b981;
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.3);
        }

        /* Search Bar */
        .search-container {
            position: relative;
            max-width: 400px;
        }

        .search-input {
            width: 100%;
            padding: 12px 20px 12px 45px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 14px;
            background: white;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-sm);
        }

        .search-input:focus {
            outline: none;
            border-color: #10b981;
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.15);
            transform: translateY(-2px);
        }

        .search-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
        }

        /* Filter Panel */
        .filter-panel {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: var(--shadow-md);
            margin-bottom: 20px;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
        }

        .empty-state-icon {
            font-size: 4rem;
            color: #d1d5db;
            margin-bottom: 20px;
        }

        /* Loading Animation */
        .loading-shimmer {
            background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
            background-size: 200% 100%;
            animation: shimmer 1.5s infinite;
        }

        @keyframes shimmer {
            0% {
                background-position: -200% 0;
            }

            100% {
                background-position: 200% 0;
            }
        }

        /* Responsive */
        @media (max-width: 768px) {
            .invoice-table {
                display: block;
                overflow-x: auto;
            }

            .invoice-table th,
            .invoice-table td {
                min-width: 150px;
            }

            .stat-card {
                margin-bottom: 15px;
            }

            .filter-tab {
                padding: 8px 12px;
                font-size: 14px;
            }
        }
    </style>
</head>

<body class="py-8">

    <!-- Floating Background Icons -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-file-invoice-dollar" title="Invoice"></i>
        <i class="floating-icon fas fa-hand-holding-usd" title="Payment"></i>
        <i class="floating-icon fas fa-calculator" title="Calculation"></i>
        <i class="floating-icon fas fa-receipt" title="Receipt"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
    </div>

    <div class="container mx-auto px-4 max-w-7xl">

        <!-- Header Section -->
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-8">
            <div class="mb-4 md:mb-0">
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-file-invoice-dollar text-green-600 mr-3"></i>Invoices
                </h1>
                <p class="text-gray-600">Manage and track all your customer invoices</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="../accounts_receivable.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to AR
                </a>
                <a href="create_invoice.php"
                    class="px-5 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                    <i class="fas fa-plus-circle mr-2"></i> Create Invoice
                </a>
            </div>
        </div>

        <!-- Summary Stats -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Total Invoices -->
            <div class="stat-card revenue">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 mb-1">Total Invoices</p>
                        <h3 class="text-2xl font-bold text-gray-800">
                            <?= number_format($summary_stats['total_invoices'] ?? 0) ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-green-100 flex items-center justify-center">
                        <i class="fas fa-receipt text-green-600 text-xl"></i>
                    </div>
                </div>
                <p class="text-sm text-green-600 mt-2">
                    <i class="fas fa-arrow-up mr-1"></i> All time
                </p>
            </div>

            <!-- Total Amount -->
            <div class="stat-card outstanding">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 mb-1">Total Amount</p>
                        <h3 class="text-2xl font-bold text-gray-800">MWK
                            <?= number_format($summary_stats['total_amount'] ?? 0, 2) ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-blue-100 flex items-center justify-center">
                        <i class="fas fa-money-bill-wave text-blue-600 text-xl"></i>
                    </div>
                </div>
                <p class="text-sm text-blue-600 mt-2">
                    <i class="fas fa-chart-line mr-1"></i> Total value
                </p>
            </div>

            <!-- Outstanding -->
            <div class="stat-card paid">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 mb-1">Outstanding</p>
                        <h3 class="text-2xl font-bold text-gray-800">MWK
                            <?= number_format($summary_stats['total_outstanding'] ?? 0, 2) ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-purple-100 flex items-center justify-center">
                        <i class="fas fa-clock text-purple-600 text-xl"></i>
                    </div>
                </div>
                <p class="text-sm text-purple-600 mt-2">
                    <i class="fas fa-exclamation-circle mr-1"></i> To be collected
                </p>
            </div>

            <!-- Overdue -->
            <div class="stat-card overdue">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500 mb-1">Overdue</p>
                        <h3 class="text-2xl font-bold text-gray-800">
                            <?= number_format($summary_stats['overdue_invoices'] ?? 0) ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-red-100 flex items-center justify-center">
                        <i class="fas fa-exclamation-triangle text-red-600 text-xl"></i>
                    </div>
                </div>
                <p class="text-sm text-red-600 mt-2">
                    <i class="fas fa-calendar-times mr-1"></i> Past due date
                </p>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-panel">
            <form method="GET" action="" id="filterForm">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
                    <!-- Status Filter Tabs -->
                    <div class="flex flex-wrap gap-2">
                        <input type="hidden" name="status" id="statusInput" value="<?= $status_filter ?>">
                        <div class="filter-tab <?= $status_filter === 'all' ? 'active' : '' ?>"
                            onclick="setStatusFilter('all')">
                            <span>All</span>
                            <span
                                class="bg-gray-200 text-gray-800 text-xs px-2 py-1 rounded-full"><?= array_sum($status_counts) ?></span>
                        </div>
                        <?php foreach ($status_counts as $status => $count): ?>
                            <?php if ($count > 0): ?>
                                <?php
                                $status_class = strtolower(str_replace(' ', '-', $status));
                                $is_active = $status_filter === $status;
                                ?>
                                <div class="filter-tab <?= $is_active ? 'active' : '' ?>"
                                    onclick="setStatusFilter('<?= $status ?>')">
                                    <span><?= $status ?></span>
                                    <span
                                        class="bg-<?= $status_class ?>-100 text-<?= $status_class ?>-800 text-xs px-2 py-1 rounded-full"><?= $count ?></span>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>

                    <!-- Search Bar -->
                    <div class="search-container">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                            placeholder="Search invoices..." class="search-input"
                            onkeypress="if(event.key === 'Enter') document.getElementById('filterForm').submit()">
                    </div>
                </div>

                <!-- Advanced Filters -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <!-- Customer Filter -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Customer</label>
                        <select name="customer"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-500">
                            <option value="">All Customers</option>
                            <?php foreach ($customers as $customer): ?>
                                <option value="<?= $customer['id'] ?>" <?= $customer_filter == $customer['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($customer['customer_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Date Range -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Date From</label>
                        <input type="date" name="date_from" value="<?= $date_from ?>"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-500">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Date To</label>
                        <input type="date" name="date_to" value="<?= $date_to ?>"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-500">
                    </div>
                </div>

                <!-- Filter Actions -->
                <div class="flex justify-between items-center mt-6 pt-6 border-t border-gray-200">
                    <?php if ($status_filter !== 'all' || !empty($customer_filter) || !empty($date_from) || !empty($date_to) || !empty($search)): ?>
                        <a href="index.php" class="text-sm text-gray-600 hover:text-gray-800">
                            <i class="fas fa-times mr-1"></i> Clear all filters
                        </a>
                    <?php else: ?>
                        <div></div>
                    <?php endif; ?>

                    <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                        <i class="fas fa-filter mr-2"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- Invoices Table -->
        <div class="invoice-section p-6">
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h2 class="text-xl font-bold text-gray-800">All Invoices</h2>
                    <p class="text-gray-600">Showing <?= count($invoices) ?> of <?= $total_rows ?> invoices</p>
                </div>
                <div class="flex items-center space-x-2">
                    <button onclick="exportInvoices()"
                        class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-download mr-2"></i> Export
                    </button>
                    <button onclick="printInvoices()"
                        class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-print mr-2"></i> Print
                    </button>
                </div>
            </div>

            <?php if (empty($invoices)): ?>
                <div class="empty-state">
                    <div class="empty-state-icon">
                        <i class="fas fa-receipt"></i>
                    </div>
                    <h3 class="text-lg font-medium text-gray-700 mb-2">No invoices found</h3>
                    <p class="text-gray-500 mb-6">
                        <?php if ($status_filter !== 'all' || !empty($customer_filter) || !empty($search)): ?>
                            Try adjusting your filters or search terms
                        <?php else: ?>
                            Create your first invoice to get started
                        <?php endif; ?>
                    </p>
                    <?php if ($status_filter === 'all' && empty($customer_filter) && empty($search)): ?>
                        <a href="create_invoice.php"
                            class="inline-flex items-center px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                            <i class="fas fa-plus mr-2"></i> Create First Invoice
                        </a>
                    <?php else: ?>
                        <a href="index.php"
                            class="inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50">
                            <i class="fas fa-filter mr-2"></i> Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="invoice-table">
                        <thead>
                            <tr>
                                <th>Invoice #</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th>Due Date</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Balance Due</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($invoices as $invoice): ?>
                                <?php
                                // Determine status class
                                $status_class = 'status-' . strtolower(str_replace(' ', '-', $invoice['status']));
                                $balance_due = floatval($invoice['balance_due']);
                                $total_amount = floatval($invoice['total_amount']);

                                // Check if overdue
                                $is_overdue = $balance_due > 0 && strtotime($invoice['due_date']) < time();
                                ?>
                                <tr>
                                    <td>
                                        <div class="font-medium text-gray-900">
                                            <?= htmlspecialchars($invoice['invoice_number']) ?></div>
                                        <?php if (!empty($invoice['reference'])): ?>
                                            <div class="text-xs text-gray-500">Ref: <?= htmlspecialchars($invoice['reference']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="font-medium"><?= htmlspecialchars($invoice['customer_name']) ?></div>
                                        <?php if (!empty($invoice['customer_email'])): ?>
                                            <div class="text-xs text-gray-500"><?= htmlspecialchars($invoice['customer_email']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= date('M d, Y', strtotime($invoice['invoice_date'])) ?>
                                    </td>
                                    <td>
                                        <div class="<?= $is_overdue ? 'text-red-600 font-medium' : 'text-gray-700' ?>">
                                            <?= date('M d, Y', strtotime($invoice['due_date'])) ?>
                                        </div>
                                        <?php if ($is_overdue): ?>
                                            <div class="text-xs text-red-500">Overdue</div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="font-bold text-gray-900">
                                            <?= $invoice['currency'] ?>         <?= number_format($total_amount, 2) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge <?= $status_class ?>">
                                            <?= $invoice['status'] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div
                                            class="<?= $balance_due > 0 ? 'text-red-600 font-bold' : 'text-green-600 font-bold' ?>">
                                            <?= $invoice['currency'] ?>         <?= number_format($balance_due, 2) ?>
                                        </div>
                                        <?php if ($total_amount > 0): ?>
                                            <div class="text-xs text-gray-500">
                                                <?= number_format(($balance_due / $total_amount) * 100, 1) ?>% due
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="flex space-x-1">
                                            <a href="view_invoice.php?id=<?= $invoice['id'] ?>" class="action-btn view"
                                                title="View Invoice">
                                                <i class="fas fa-eye"></i>
                                            </a>

                                            <?php if ($invoice['status'] === 'Draft'): ?>
                                                <a href="edit_invoice.php?id=<?= $invoice['id'] ?>" class="action-btn edit"
                                                    title="Edit Invoice">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                            <?php endif; ?>

                                            <?php if ($balance_due > 0 && $invoice['status'] !== 'Draft'): ?>
                                                <a href="../payments/record_payment.php?invoice_id=<?= $invoice['id'] ?>"
                                                    class="action-btn" title="Record Payment" style="color: #10b981;">
                                                    <i class="fas fa-money-bill-wave"></i>
                                                </a>
                                            <?php endif; ?>

                                            <a href="view_invoice.php?id=<?= $invoice['id'] ?>&print=true" target="_blank"
                                                class="action-btn print" title="Print Invoice">
                                                <i class="fas fa-print"></i>
                                            </a>

                                            <?php if ($invoice['status'] === 'Draft'): ?>
                                                <button type="button" onclick="confirmDelete(<?= $invoice['id'] ?>)"
                                                    class="action-btn delete" title="Delete Invoice">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="page-link">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <?php if ($i == 1 || $i == $total_pages || ($i >= $page - 2 && $i <= $page + 2)): ?>
                                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"
                                    class="page-link <?= $i == $page ? 'active' : '' ?>">
                                    <?= $i ?>
                                </a>
                            <?php elseif ($i == $page - 3 || $i == $page + 3): ?>
                                <span class="page-link">...</span>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($page < $total_pages): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="page-link">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Quick Stats -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mt-8">
            <!-- Export Options -->
            <div class="invoice-section p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Export Options</h3>
                <div class="space-y-3">
                    <button onclick="exportToCSV()"
                        class="w-full text-left p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                        <i class="fas fa-file-csv text-green-600 mr-2"></i> Export to CSV
                    </button>
                    <button onclick="exportToPDF()"
                        class="w-full text-left p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                        <i class="fas fa-file-pdf text-red-600 mr-2"></i> Export to PDF
                    </button>
                    <button onclick="exportToExcel()"
                        class="w-full text-left p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                        <i class="fas fa-file-excel text-green-600 mr-2"></i> Export to Excel
                    </button>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="invoice-section p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Quick Actions</h3>
                <div class="space-y-3">
                    <a href="create_invoice.php"
                        class="flex items-center p-3 bg-green-50 text-green-700 rounded-lg hover:bg-green-100">
                        <i class="fas fa-plus-circle mr-3"></i>
                        <span>Create New Invoice</span>
                    </a>
                    <a href="../payments/record_payment.php"
                        class="flex items-center p-3 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100">
                        <i class="fas fa-money-bill-wave mr-3"></i>
                        <span>Record Payment</span>
                    </a>
                    <a href="../reports/ar_aging.php"
                        class="flex items-center p-3 bg-purple-50 text-purple-700 rounded-lg hover:bg-purple-100">
                        <i class="fas fa-chart-bar mr-3"></i>
                        <span>View Aging Report</span>
                    </a>
                </div>
            </div>

            <!-- Invoice Stats -->
            <div class="invoice-section p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Invoice Statistics</h3>
                <div class="space-y-3">
                    <div class="flex justify-between">
                        <span class="text-gray-600">Paid Invoices</span>
                        <span class="font-bold"><?= number_format($summary_stats['paid_invoices'] ?? 0) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Unpaid Invoices</span>
                        <span
                            class="font-bold"><?= number_format(($summary_stats['total_invoices'] ?? 0) - ($summary_stats['paid_invoices'] ?? 0)) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Collection Rate</span>
                        <span class="font-bold text-green-600">
                            <?= ($summary_stats['total_amount'] ?? 0) > 0 ?
                                number_format((1 - ($summary_stats['total_outstanding'] ?? 0) / ($summary_stats['total_amount'] ?? 0)) * 100, 1) : '0' ?>%
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script>
        // Filter functions
        function setStatusFilter(status) {
            document.getElementById('statusInput').value = status;
            document.getElementById('filterForm').submit();
        }

        // Export functions
        function exportInvoices() {
            // Get current filter parameters
            const params = new URLSearchParams(window.location.search);
            params.set('export', 'true');

            // Open export in new window
            window.open(`export_invoices.php?${params.toString()}`, '_blank');
        }

        function exportToCSV() {
            const params = new URLSearchParams(window.location.search);
            params.set('export', 'csv');
            window.open(`export_invoices.php?${params.toString()}`, '_blank');
        }

        function exportToPDF() {
            const params = new URLSearchParams(window.location.search);
            params.set('export', 'pdf');
            window.open(`export_invoices.php?${params.toString()}`, '_blank');
        }

        function exportToExcel() {
            const params = new URLSearchParams(window.location.search);
            params.set('export', 'excel');
            window.open(`export_invoices.php?${params.toString()}`, '_blank');
        }

        function printInvoices() {
            const params = new URLSearchParams(window.location.search);
            params.set('print', 'true');
            window.open(`view_invoices.php?${params.toString()}`, '_blank');
        }

        // Delete confirmation
        function confirmDelete(invoiceId) {
            if (confirm('Are you sure you want to delete this invoice? This action cannot be undone.')) {
                fetch(`delete_invoice.php?id=${invoiceId}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    }
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            location.reload();
                        } else {
                            alert('Error deleting invoice: ' + data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Error deleting invoice');
                    });
            }
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function (e) {
            // Ctrl/Cmd + N for new invoice
            if ((e.ctrlKey || e.metaKey) && e.key === 'n') {
                e.preventDefault();
                window.location.href = 'create_invoice.php';
            }

            // Esc to clear filters
            if (e.key === 'Escape') {
                const hasFilters = <?= ($status_filter !== 'all' || !empty($customer_filter) || !empty($date_from) || !empty($date_to) || !empty($search)) ? 'true' : 'false' ?>;
                if (hasFilters) {
                    window.location.href = 'index.php';
                }
            }
        });

        // Initialize tooltips
        document.querySelectorAll('[title]').forEach(el => {
            el.addEventListener('mouseenter', function () {
                // You could implement a custom tooltip here
            });
        });

        // Auto-refresh every 30 seconds if there are unpaid invoices
        const hasUnpaid = <?= ($summary_stats['total_outstanding'] ?? 0) > 0 ? 'true' : 'false' ?>;
        if (hasUnpaid) {
            setInterval(() => {
                // Check for updates (you can implement this with AJAX)
                console.log('Checking for invoice updates...');
            }, 30000);
        }

        // Update filter tab states
        document.querySelectorAll('.filter-tab').forEach(tab => {
            tab.addEventListener('click', function () {
                document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
                this.classList.add('active');
            });
        });

        // Form auto-submit on some filter changes
        document.querySelectorAll('select[name="customer"], input[name="date_from"], input[name="date_to"]').forEach(element => {
            element.addEventListener('change', function () {
                setTimeout(() => {
                    document.getElementById('filterForm').submit();
                }, 300);
            });
        });
    </script>
</body>

</html>