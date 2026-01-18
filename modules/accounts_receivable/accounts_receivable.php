<?php
// accounts_receivable.php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

$base_dir = dirname(dirname(dirname(__FILE__)));
require_once $base_dir . '/includes/db_connect.php';

$user_id = $_SESSION['user_id'];

// Get user info
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_result = $stmt->get_result();
$user = $user_result->fetch_assoc();

// Let's first check the actual structure of the invoices table
$table_check = $conn->query("DESCRIBE invoices");
$invoice_columns = [];
while ($row = $table_check->fetch_assoc()) {
    $invoice_columns[] = $row['Field'];
}

// Debug: Check if user_id exists in invoices table
$has_user_id = in_array('user_id', $invoice_columns);

// Get AR Dashboard Data
$current_date = date('Y-m-d');

// 1. Total AR Balance - Fix query based on actual table structure
if ($has_user_id) {
    // If invoices table has user_id column
    $stmt = $conn->prepare("SELECT COALESCE(SUM(balance_due), 0) as total_ar FROM invoices WHERE user_id = ? AND balance_due > 0");
    $stmt->bind_param("i", $user_id);
} else {
    // Alternative: Get invoices for customers belonging to this user
    $stmt = $conn->prepare("SELECT COALESCE(SUM(i.balance_due), 0) as total_ar 
                           FROM invoices i 
                           JOIN customers c ON i.customer_id = c.id 
                           WHERE c.user_id = ? AND i.balance_due > 0");
    $stmt->bind_param("i", $user_id);
}
$stmt->execute();
$ar_total_result = $stmt->get_result();
$ar_total = $ar_total_result->fetch_assoc()['total_ar'] ?? 0;

// 2. Overdue Invoices Count and Amount
if ($has_user_id) {
    $stmt = $conn->prepare("SELECT COUNT(*) as overdue_count, COALESCE(SUM(balance_due), 0) as overdue_amount 
                           FROM invoices 
                           WHERE user_id = ? AND balance_due > 0 AND due_date < ?");
} else {
    $stmt = $conn->prepare("SELECT COUNT(*) as overdue_count, COALESCE(SUM(i.balance_due), 0) as overdue_amount 
                           FROM invoices i 
                           JOIN customers c ON i.customer_id = c.id 
                           WHERE c.user_id = ? AND i.balance_due > 0 AND i.due_date < ?");
}
$stmt->bind_param("is", $user_id, $current_date);
$stmt->execute();
$overdue_result = $stmt->get_result();
$overdue_stats = $overdue_result->fetch_assoc();

// 3. This Month's Invoices
$current_month = date('Y-m');
if ($has_user_id) {
    $stmt = $conn->prepare("SELECT COUNT(*) as invoice_count, COALESCE(SUM(total_amount), 0) as invoice_total 
                           FROM invoices 
                           WHERE user_id = ? AND DATE_FORMAT(invoice_date, '%Y-%m') = ?");
} else {
    $stmt = $conn->prepare("SELECT COUNT(*) as invoice_count, COALESCE(SUM(i.total_amount), 0) as invoice_total 
                           FROM invoices i 
                           JOIN customers c ON i.customer_id = c.id 
                           WHERE c.user_id = ? AND DATE_FORMAT(i.invoice_date, '%Y-%m') = ?");
}
$stmt->bind_param("is", $user_id, $current_month);
$stmt->execute();
$monthly_result = $stmt->get_result();
$monthly_stats = $monthly_result->fetch_assoc();

// 4. This Month's Payments
$stmt = $conn->prepare("SELECT COUNT(*) as payment_count, COALESCE(SUM(amount), 0) as payment_total 
                       FROM payments p 
                       JOIN invoices i ON p.invoice_id = i.id 
                       JOIN customers c ON i.customer_id = c.id 
                       WHERE c.user_id = ? AND DATE_FORMAT(p.payment_date, '%Y-%m') = ?");
$stmt->bind_param("is", $user_id, $current_month);
$stmt->execute();
$payments_result = $stmt->get_result();
$payments_stats = $payments_result->fetch_assoc();

// 5. Customer Count
$stmt = $conn->prepare("SELECT COUNT(*) as customer_count FROM customers WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$customers_result = $stmt->get_result();
$customer_stats = $customers_result->fetch_assoc();

// 6. AR Aging Summary
if ($has_user_id) {
    $stmt = $conn->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN DATEDIFF(?, due_date) <= 0 THEN balance_due ELSE 0 END), 0) as current,
            COALESCE(SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 1 AND 30 THEN balance_due ELSE 0 END), 0) as days_1_30,
            COALESCE(SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 31 AND 60 THEN balance_due ELSE 0 END), 0) as days_31_60,
            COALESCE(SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 61 AND 90 THEN balance_due ELSE 0 END), 0) as days_61_90,
            COALESCE(SUM(CASE WHEN DATEDIFF(?, due_date) > 90 THEN balance_due ELSE 0 END), 0) as over_90
        FROM invoices 
        WHERE user_id = ? AND balance_due > 0
    ");
} else {
    $stmt = $conn->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN DATEDIFF(?, i.due_date) <= 0 THEN i.balance_due ELSE 0 END), 0) as current,
            COALESCE(SUM(CASE WHEN DATEDIFF(?, i.due_date) BETWEEN 1 AND 30 THEN i.balance_due ELSE 0 END), 0) as days_1_30,
            COALESCE(SUM(CASE WHEN DATEDIFF(?, i.due_date) BETWEEN 31 AND 60 THEN i.balance_due ELSE 0 END), 0) as days_31_60,
            COALESCE(SUM(CASE WHEN DATEDIFF(?, i.due_date) BETWEEN 61 AND 90 THEN i.balance_due ELSE 0 END), 0) as days_61_90,
            COALESCE(SUM(CASE WHEN DATEDIFF(?, i.due_date) > 90 THEN i.balance_due ELSE 0 END), 0) as over_90
        FROM invoices i 
        JOIN customers c ON i.customer_id = c.id 
        WHERE c.user_id = ? AND i.balance_due > 0
    ");
}
$stmt->bind_param("sssssi", $current_date, $current_date, $current_date, $current_date, $current_date, $user_id);
$stmt->execute();
$aging_result = $stmt->get_result();
$aging_stats = $aging_result->fetch_assoc();

// 7. Recent Invoices
if ($has_user_id) {
    $stmt = $conn->prepare("
        SELECT i.*, c.customer_name 
        FROM invoices i 
        JOIN customers c ON i.customer_id = c.id 
        WHERE i.user_id = ? 
        ORDER BY i.invoice_date DESC, i.created_at DESC 
        LIMIT 5
    ");
} else {
    $stmt = $conn->prepare("
        SELECT i.*, c.customer_name 
        FROM invoices i 
        JOIN customers c ON i.customer_id = c.id 
        WHERE c.user_id = ? 
        ORDER BY i.invoice_date DESC, i.created_at DESC 
        LIMIT 5
    ");
}
$stmt->bind_param("i", $user_id);
$stmt->execute();
$recent_invoices_result = $stmt->get_result();

// 8. Recent Payments
$stmt = $conn->prepare("
    SELECT p.*, c.customer_name, i.invoice_number 
    FROM payments p 
    JOIN invoices i ON p.invoice_id = i.id 
    JOIN customers c ON i.customer_id = c.id 
    WHERE c.user_id = ? 
    ORDER BY p.payment_date DESC, p.created_at DESC 
    LIMIT 5
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$recent_payments_result = $stmt->get_result();

// 9. Top Customers
$stmt = $conn->prepare("
    SELECT c.id, c.customer_name, COALESCE(SUM(i.balance_due), 0) as total_outstanding
    FROM customers c 
    LEFT JOIN invoices i ON c.id = i.customer_id AND i.balance_due > 0
    WHERE c.user_id = ?
    GROUP BY c.id, c.customer_name
    ORDER BY total_outstanding DESC 
    LIMIT 5
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$top_customers_result = $stmt->get_result();

$page_title = "Accounts Receivable - AccuFlow";

// Function to generate AR Dashboard
function generateARDashboard($conn, $user_id, $has_user_id_in_invoices)
{
    $dashboard = [];

    // Get AR control account from chart_of_accounts
    $stmt = $conn->prepare("SELECT account_number, account_name FROM chart_of_accounts 
                           WHERE user_id = ? AND account_name LIKE '%Receivable%' 
                           ORDER BY account_number LIMIT 1");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $ar_account_result = $stmt->get_result();
    $ar_account = $ar_account_result->fetch_assoc();

    $dashboard['ar_account'] = $ar_account ? $ar_account['account_name'] . ' (' . $ar_account['account_number'] . ')' : 'Accounts Receivable (Not Set)';

    // Get AR reconciliation status
    if ($has_user_id_in_invoices) {
        $subledger_query = "(SELECT COALESCE(SUM(balance_due), 0) FROM invoices WHERE user_id = ? AND balance_due > 0)";
    } else {
        $subledger_query = "(SELECT COALESCE(SUM(i.balance_due), 0) FROM invoices i 
                            JOIN customers c ON i.customer_id = c.id 
                            WHERE c.user_id = ? AND i.balance_due > 0)";
    }

    $query = "SELECT $subledger_query as subledger_total";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $reconciliation_result = $stmt->get_result();
    $reconciliation = $reconciliation_result->fetch_assoc();

    // For GL total, we need to check if there's a GL entry
    // This is simplified - in production, you'd join with chart_of_accounts
    $dashboard['subledger_total'] = $reconciliation['subledger_total'] ?? 0;
    $dashboard['gl_total'] = 0; // This would come from actual GL query
    $dashboard['reconciliation_status'] = 'Check Required'; // Simplified
    $dashboard['reconciliation_difference'] = $dashboard['subledger_total'];

    return $dashboard;
}

// Get dashboard data
$dashboard_data = generateARDashboard($conn, $user_id, $has_user_id);

// Debug information
$debug_mode = false; // Set to true to see debug info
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
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Cpath d='M30 30 L90 30 L90 90 L30 90 Z' fill='none' stroke='%233b82f6' stroke-width='1.5'/%3E%3Cpath d='M45 45 L75 45 L75 75 L45 75 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3C/svg%3E");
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
            opacity: 0.15;
            color: #3b82f6;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        /* Main container */
        .main-container {
            margin-left: 16rem;
            width: calc(100% - 16rem);
            min-height: 100vh;
            padding: 0;
            position: relative;
            z-index: 1;
        }

        .content-wrapper {
            padding: 1.5rem 2rem;
            position: relative;
            z-index: 10;
        }

        /* Card styling */
        .card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
            position: relative;
            z-index: 10;
        }

        .card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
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

        .btn {
            transition: all 0.3s ease;
            position: relative;
            z-index: 20;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
        }

        /* Stats cards */
        .stat-card {
            padding: 1.5rem;
            border-radius: 16px;
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        .stat-card.ar-total {
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            border: 1px solid #3b82f6;
        }

        .stat-card.overdue {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            border: 1px solid #ef4444;
        }

        .stat-card.invoices {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            border: 1px solid #10b981;
        }

        .stat-card.payments {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border: 1px solid #f59e0b;
        }

        .stat-card.customers {
            background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
            border: 1px solid #6366f1;
        }

        .stat-card.reconciliation {
            background: linear-gradient(135deg, #fce7f3 0%, #fbcfe8 100%);
            border: 1px solid #ec4899;
        }

        /* Aging colors */
        .aging-current {
            background: #10b981;
        }

        .aging-1-30 {
            background: #3b82f6;
        }

        .aging-31-60 {
            background: #f59e0b;
        }

        .aging-61-90 {
            background: #ef4444;
        }

        .aging-over-90 {
            background: #7c3aed;
        }

        /* KPI metrics */
        .kpi-metric {
            font-size: 2.5rem;
            font-weight: bold;
            line-height: 1;
            margin: 0.5rem 0;
        }

        /* Badge styles */
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-success {
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }

        .badge-warning {
            background: rgba(245, 158, 11, 0.1);
            color: #f59e0b;
            border: 1px solid rgba(245, 158, 11, 0.3);
        }

        .badge-danger {
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }

        .badge-info {
            background: rgba(59, 130, 246, 0.1);
            color: #3b82f6;
            border: 1px solid rgba(59, 130, 246, 0.3);
        }

        .badge-purple {
            background: rgba(139, 92, 246, 0.1);
            color: #8b5cf6;
            border: 1px solid rgba(139, 92, 246, 0.3);
        }

        /* Chart containers */
        .chart-container {
            background: white;
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            height: 100%;
            min-height: 300px;
        }

        /* Table styles */
        .ar-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .ar-table th {
            background: #f9fafb;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: #374151;
            border-bottom: 2px solid #e5e7eb;
        }

        .ar-table td {
            padding: 1rem;
            border-bottom: 1px solid #e5e7eb;
        }

        .ar-table tr:hover {
            background: #f9fafb;
        }

        /* Aging bar */
        .aging-bar {
            height: 8px;
            border-radius: 4px;
            overflow: hidden;
            display: flex;
            margin: 0.5rem 0;
        }

        .aging-segment {
            height: 100%;
        }
    </style>
</head>

<body>

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-file-invoice-dollar" title="Invoice"></i>
        <i class="floating-icon fas fa-money-check-alt" title="Payment"></i>
        <i class="floating-icon fas fa-users" title="Customers"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
        <i class="floating-icon fas fa-balance-scale" title="Balance"></i>
        <i class="floating-icon fas fa-clock" title="Aging"></i>
    </div>

    <?php include $base_dir . '/includes/sidebar.php'; ?>

    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-file-invoice-dollar text-blue-600 mr-3"></i>Accounts Receivable
                    </h1>
                    <p class="text-gray-600">Manage customer invoices, payments, and collections</p>
                    <?php if ($debug_mode): ?>
                        <div class="mt-2 p-2 bg-yellow-100 rounded text-sm">
                            <p><strong>Debug Info:</strong> Invoices table has user_id: <?= $has_user_id ? 'YES' : 'NO' ?>
                            </p>
                            <p>Total AR: MWK <?= number_format($ar_total, 2) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="text-right">
                        <p class="text-sm text-gray-500">AR Control Account:
                            <?= htmlspecialchars($dashboard_data['ar_account']) ?></p>
                        <p class="text-xs text-yellow-600">
                            <i class="fas fa-info-circle mr-1"></i>
                            <?= $dashboard_data['reconciliation_status'] ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- AR Dashboard Stats -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-6 mb-8">
                <div class="stat-card ar-total">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm mb-1">Total AR Balance</p>
                            <h3 class="kpi-metric text-blue-600">
                                MWK <?= number_format($ar_total, 2) ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center">
                            <i class="fas fa-balance-scale text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <p class="text-sm text-gray-600">Total outstanding receivables</p>
                    </div>
                </div>

                <div class="stat-card overdue">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm mb-1">Overdue Invoices</p>
                            <h3 class="kpi-metric text-red-600">
                                <?= $overdue_stats['overdue_count'] ?? 0 ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-red-100 flex items-center justify-center">
                            <i class="fas fa-exclamation-triangle text-red-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <p class="text-sm text-gray-600">MWK
                            <?= number_format($overdue_stats['overdue_amount'] ?? 0, 2) ?> overdue</p>
                    </div>
                </div>

                <div class="stat-card invoices">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm mb-1">This Month's Invoices</p>
                            <h3 class="kpi-metric text-green-600">
                                <?= $monthly_stats['invoice_count'] ?? 0 ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center">
                            <i class="fas fa-file-invoice text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <p class="text-sm text-gray-600">MWK
                            <?= number_format($monthly_stats['invoice_total'] ?? 0, 2) ?> total</p>
                    </div>
                </div>

                <div class="stat-card payments">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm mb-1">This Month's Payments</p>
                            <h3 class="kpi-metric text-yellow-600">
                                <?= $payments_stats['payment_count'] ?? 0 ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-yellow-100 flex items-center justify-center">
                            <i class="fas fa-money-bill-wave text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <p class="text-sm text-gray-600">MWK
                            <?= number_format($payments_stats['payment_total'] ?? 0, 2) ?> collected</p>
                    </div>
                </div>

                <div class="stat-card customers">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm mb-1">Total Customers</p>
                            <h3 class="kpi-metric text-purple-600">
                                <?= $customer_stats['customer_count'] ?? 0 ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-purple-100 flex items-center justify-center">
                            <i class="fas fa-users text-purple-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <p class="text-sm text-gray-600">Active customer accounts</p>
                    </div>
                </div>

                <div class="stat-card reconciliation">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm mb-1">Reconciliation</p>
                            <h3 class="kpi-metric text-yellow-600">
                                <?= $dashboard_data['reconciliation_status'] ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-yellow-100 flex items-center justify-center">
                            <i class="fas fa-sync-alt text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <p class="text-sm text-gray-600">
                            Subledger: MWK <?= number_format($dashboard_data['subledger_total'], 2) ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Main Content -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left Column: Charts & Aging -->
                <div class="lg:col-span-2">
                    <!-- AR Aging Analysis -->
                    <div class="card p-6 mb-6">
                        <div class="flex items-center justify-between mb-6">
                            <h2 class="text-xl font-bold text-gray-800">AR Aging Analysis</h2>
                            <a href="ar_aging_report.php"
                                class="px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-all flex items-center btn">
                                <i class="fas fa-chart-bar mr-2"></i> Detailed Report
                            </a>
                        </div>

                        <!-- Aging Summary -->
                        <div class="mb-6">
                            <div class="aging-bar mb-4">
                                <?php
                                $aging_total = array_sum([
                                    $aging_stats['current'] ?? 0,
                                    $aging_stats['days_1_30'] ?? 0,
                                    $aging_stats['days_31_60'] ?? 0,
                                    $aging_stats['days_61_90'] ?? 0,
                                    $aging_stats['over_90'] ?? 0
                                ]);
                                $aging_percentages = $aging_total > 0 ? [
                                    ($aging_stats['current'] ?? 0) / $aging_total * 100,
                                    ($aging_stats['days_1_30'] ?? 0) / $aging_total * 100,
                                    ($aging_stats['days_31_60'] ?? 0) / $aging_total * 100,
                                    ($aging_stats['days_61_90'] ?? 0) / $aging_total * 100,
                                    ($aging_stats['over_90'] ?? 0) / $aging_total * 100
                                ] : [0, 0, 0, 0, 0];
                                ?>
                                <div class="aging-segment aging-current" style="width: <?= $aging_percentages[0] ?>%">
                                </div>
                                <div class="aging-segment aging-1-30" style="width: <?= $aging_percentages[1] ?>%">
                                </div>
                                <div class="aging-segment aging-31-60" style="width: <?= $aging_percentages[2] ?>%">
                                </div>
                                <div class="aging-segment aging-61-90" style="width: <?= $aging_percentages[3] ?>%">
                                </div>
                                <div class="aging-segment aging-over-90" style="width: <?= $aging_percentages[4] ?>%">
                                </div>
                            </div>

                            <div class="grid grid-cols-5 gap-2">
                                <div class="text-center">
                                    <p class="text-sm font-semibold text-green-600">Current</p>
                                    <p class="text-lg font-bold">MWK
                                        <?= number_format($aging_stats['current'] ?? 0, 2) ?></p>
                                    <p class="text-xs text-gray-500">
                                        <?= $aging_total > 0 ? number_format($aging_percentages[0], 1) : 0 ?>%
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm font-semibold text-blue-600">1-30 Days</p>
                                    <p class="text-lg font-bold">MWK
                                        <?= number_format($aging_stats['days_1_30'] ?? 0, 2) ?></p>
                                    <p class="text-xs text-gray-500">
                                        <?= $aging_total > 0 ? number_format($aging_percentages[1], 1) : 0 ?>%
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm font-semibold text-yellow-600">31-60 Days</p>
                                    <p class="text-lg font-bold">MWK
                                        <?= number_format($aging_stats['days_31_60'] ?? 0, 2) ?></p>
                                    <p class="text-xs text-gray-500">
                                        <?= $aging_total > 0 ? number_format($aging_percentages[2], 1) : 0 ?>%
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm font-semibold text-red-600">61-90 Days</p>
                                    <p class="text-lg font-bold">MWK
                                        <?= number_format($aging_stats['days_61_90'] ?? 0, 2) ?></p>
                                    <p class="text-xs text-gray-500">
                                        <?= $aging_total > 0 ? number_format($aging_percentages[3], 1) : 0 ?>%
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm font-semibold text-purple-600">Over 90 Days</p>
                                    <p class="text-lg font-bold">MWK
                                        <?= number_format($aging_stats['over_90'] ?? 0, 2) ?></p>
                                    <p class="text-xs text-gray-500">
                                        <?= $aging_total > 0 ? number_format($aging_percentages[4], 1) : 0 ?>%
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Aging Chart -->
                        <div class="chart-container">
                            <canvas id="agingChart"></canvas>
                        </div>
                    </div>

                    <!-- Recent Invoices & Payments -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Recent Invoices -->
                        <div class="card p-6">
                            <div class="flex items-center justify-between mb-6">
                                <h2 class="text-xl font-bold text-gray-800">Recent Invoices</h2>
                                <a href="invoices.php"
                                    class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-all flex items-center btn">
                                    <i class="fas fa-list mr-2"></i> View All
                                </a>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="ar-table">
                                    <thead>
                                        <tr>
                                            <th>Invoice #</th>
                                            <th>Customer</th>
                                            <th>Date</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($recent_invoices_result->num_rows > 0): ?>
                                            <?php while ($invoice = $recent_invoices_result->fetch_assoc()): ?>
                                                <tr>
                                                    <td class="font-medium"><?= htmlspecialchars($invoice['invoice_number']) ?>
                                                    </td>
                                                    <td><?= htmlspecialchars($invoice['customer_name']) ?></td>
                                                    <td><?= date('M d, Y', strtotime($invoice['invoice_date'])) ?></td>
                                                    <td class="font-bold">MWK <?= number_format($invoice['total_amount'], 2) ?>
                                                    </td>
                                                    <td>
                                                        <span
                                                            class="badge <?= $invoice['balance_due'] == 0 ? 'badge-success' : ($invoice['due_date'] < $current_date ? 'badge-danger' : 'badge-info') ?>">
                                                            <?= $invoice['balance_due'] == 0 ? 'Paid' : ($invoice['due_date'] < $current_date ? 'Overdue' : 'Open') ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="5" class="text-center py-4 text-gray-500">
                                                    No invoices found
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Recent Payments -->
                        <div class="card p-6">
                            <div class="flex items-center justify-between mb-6">
                                <h2 class="text-xl font-bold text-gray-800">Recent Payments</h2>
                                <a href="payments.php"
                                    class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-all flex items-center btn">
                                    <i class="fas fa-list mr-2"></i> View All
                                </a>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="ar-table">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Customer</th>
                                            <th>Invoice</th>
                                            <th>Amount</th>
                                            <th>Method</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($recent_payments_result->num_rows > 0): ?>
                                            <?php while ($payment = $recent_payments_result->fetch_assoc()): ?>
                                                <tr>
                                                    <td><?= date('M d, Y', strtotime($payment['payment_date'])) ?></td>
                                                    <td><?= htmlspecialchars($payment['customer_name']) ?></td>
                                                    <td class="font-medium"><?= htmlspecialchars($payment['invoice_number']) ?>
                                                    </td>
                                                    <td class="font-bold text-green-600">MWK
                                                        <?= number_format($payment['amount'], 2) ?></td>
                                                    <td>
                                                        <span class="badge badge-success">
                                                            <?= htmlspecialchars($payment['payment_method']) ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="5" class="text-center py-4 text-gray-500">
                                                    No payments found
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Navigation & Top Customers -->
                <div class="lg:col-span-1">
                    <!-- AR Module Navigation -->
                    <div class="card p-6 mb-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">AR Module Navigation</h2>
                        <div class="grid grid-cols-1 gap-4">
                            <a href="customers.php"
                                class="flex items-center p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all">
                                <div class="w-12 h-12 rounded-lg bg-green-100 flex items-center justify-center mr-4">
                                    <i class="fas fa-users text-green-600"></i>
                                </div>
                                <div>
                                    <h3 class="font-semibold text-gray-800">Customers</h3>
                                    <p class="text-sm text-gray-600">Manage customer records</p>
                                </div>
                            </a>

                            <a href="create_invoice.php"
                                class="flex items-center p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all">
                                <div class="w-12 h-12 rounded-lg bg-blue-100 flex items-center justify-center mr-4">
                                    <i class="fas fa-file-invoice text-blue-600"></i>
                                </div>
                                <div>
                                    <h3 class="font-semibold text-gray-800">Create Invoice</h3>
                                    <p class="text-sm text-gray-600">Generate new invoices</p>
                                </div>
                            </a>

                            <a href="record_payment.php"
                                class="flex items-center p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all">
                                <div class="w-12 h-12 rounded-lg bg-yellow-100 flex items-center justify-center mr-4">
                                    <i class="fas fa-money-bill-wave text-yellow-600"></i>
                                </div>
                                <div>
                                    <h3 class="font-semibold text-gray-800">Record Payment</h3>
                                    <p class="text-sm text-gray-600">Receive customer payments</p>
                                </div>
                            </a>

                            <a href="invoices.php"
                                class="flex items-center p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all">
                                <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center mr-4">
                                    <i class="fas fa-list text-purple-600"></i>
                                </div>
                                <div>
                                    <h3 class="font-semibold text-gray-800">View Invoices</h3>
                                    <p class="text-sm text-gray-600">Browse all invoices</p>
                                </div>
                            </a>

                            <a href="payments.php"
                                class="flex items-center p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all">
                                <div class="w-12 h-12 rounded-lg bg-indigo-100 flex items-center justify-center mr-4">
                                    <i class="fas fa-history text-indigo-600"></i>
                                </div>
                                <div>
                                    <h3 class="font-semibold text-gray-800">Payment History</h3>
                                    <p class="text-sm text-gray-600">View all payments</p>
                                </div>
                            </a>
                        </div>
                    </div>

                    <!-- Top Customers by Outstanding -->
                    <div class="card p-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Top Customers by Outstanding</h2>
                        <div class="space-y-4">
                            <?php if ($top_customers_result->num_rows > 0): ?>
                                <?php while ($customer = $top_customers_result->fetch_assoc()): ?>
                                    <div
                                        class="flex items-center justify-between p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all">
                                        <div class="flex items-center">
                                            <div
                                                class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                                                <i class="fas fa-user text-blue-600"></i>
                                            </div>
                                            <div>
                                                <h4 class="font-semibold text-gray-800">
                                                    <?= htmlspecialchars($customer['customer_name']) ?></h4>
                                                <p class="text-sm text-gray-600">Outstanding</p>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <p
                                                class="font-bold <?= $customer['total_outstanding'] > 0 ? 'text-red-600' : 'text-green-600' ?>">
                                                MWK <?= number_format($customer['total_outstanding'], 2) ?>
                                            </p>
                                            <a href="customer_statement.php?customer_id=<?= $customer['id'] ?>"
                                                class="text-xs text-blue-600 hover:text-blue-800">
                                                View
                                            </a>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <div class="text-center py-4 text-gray-500">
                                    No customer data available
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="mt-4 pt-4 border-t border-gray-200">
                            <a href="customers.php"
                                class="w-full px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded-lg transition-all flex items-center justify-center btn">
                                <i class="fas fa-users mr-2"></i> View All Customers
                            </a>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="card p-6 mt-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Quick Actions</h2>
                        <div class="space-y-3">
                            <a href="create_invoice.php"
                                class="w-full px-4 py-3 bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-lg hover:opacity-90 transition-all flex items-center justify-center btn">
                                <i class="fas fa-plus-circle mr-2"></i> Create New Invoice
                            </a>
                            <a href="record_payment.php"
                                class="w-full px-4 py-3 bg-gradient-to-r from-green-500 to-green-600 text-white rounded-lg hover:opacity-90 transition-all flex items-center justify-center btn">
                                <i class="fas fa-money-bill-wave mr-2"></i> Record Payment
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- AR Summary -->
            <div class="card p-6 mt-8">
                <div class="flex items-center justify-between mb-6">
                    <div class="flex items-center">
                        <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700 mr-4">
                            <i class="fas fa-chart-pie"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">AR Summary</h2>
                            <p class="text-gray-600">Accounts Receivable overview</p>
                        </div>
                    </div>
                    <div class="text-right">
                        <p class="text-sm text-gray-500">As of <?= date('F j, Y') ?></p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                    <div class="p-4 bg-blue-50 rounded-lg">
                        <h3 class="font-semibold text-gray-800 mb-2">Total Invoices</h3>
                        <p class="text-2xl font-bold text-blue-600"><?= $monthly_stats['invoice_count'] ?? 0 ?></p>
                        <p class="text-sm text-gray-600 mt-1">This month</p>
                    </div>

                    <div class="p-4 bg-green-50 rounded-lg">
                        <h3 class="font-semibold text-gray-800 mb-2">Total Collected</h3>
                        <p class="text-2xl font-bold text-green-600">MWK
                            <?= number_format($payments_stats['payment_total'] ?? 0, 2) ?></p>
                        <p class="text-sm text-gray-600 mt-1">This month</p>
                    </div>

                    <div class="p-4 bg-yellow-50 rounded-lg">
                        <h3 class="font-semibold text-gray-800 mb-2">Overdue Invoices</h3>
                        <p class="text-2xl font-bold text-yellow-600"><?= $overdue_stats['overdue_count'] ?? 0 ?></p>
                        <p class="text-sm text-gray-600 mt-1">Require follow-up</p>
                    </div>

                    <div class="p-4 bg-purple-50 rounded-lg">
                        <h3 class="font-semibold text-gray-800 mb-2">Active Customers</h3>
                        <p class="text-2xl font-bold text-purple-600"><?= $customer_stats['customer_count'] ?? 0 ?></p>
                        <p class="text-sm text-gray-600 mt-1">With outstanding balances</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Initialize charts
        document.addEventListener('DOMContentLoaded', function () {
            // AR Aging Chart
            const agingCtx = document.getElementById('agingChart').getContext('2d');
            new Chart(agingCtx, {
                type: 'bar',
                data: {
                    labels: ['Current', '1-30 Days', '31-60 Days', '61-90 Days', 'Over 90 Days'],
                    datasets: [{
                        label: 'Amount (MWK)',
                        data: [
                            <?= $aging_stats['current'] ?? 0 ?>,
                            <?= $aging_stats['days_1_30'] ?? 0 ?>,
                            <?= $aging_stats['days_31_60'] ?? 0 ?>,
                            <?= $aging_stats['days_61_90'] ?? 0 ?>,
                            <?= $aging_stats['over_90'] ?? 0 ?>
                        ],
                        backgroundColor: [
                            '#10b981',
                            '#3b82f6',
                            '#f59e0b',
                            '#ef4444',
                            '#8b5cf6'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    return 'MWK ' + context.parsed.y.toLocaleString('en-US', { minimumFractionDigits: 2 });
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function (value) {
                                    return 'MWK ' + value.toLocaleString('en-US');
                                }
                            }
                        }
                    }
                }
            });

            // Setup navigation cards
            document.querySelectorAll('.nav-card').forEach(card => {
                card.addEventListener('click', function (e) {
                    if (this.href) {
                        // Add animation effect
                        this.style.transform = 'scale(0.95)';
                        setTimeout(() => {
                            this.style.transform = '';
                        }, 200);
                    }
                });
            });

            // Auto-refresh every 5 minutes
            setInterval(() => {
                // You could implement AJAX refresh here
                console.log('AR Dashboard - Auto-refresh check');
            }, 300000);
        });

        // Print AR dashboard
        function printARDashboard() {
            window.print();
        }

        // Quick view functions
        function viewCustomer(customerId) {
            window.location.href = 'view_customer.php?id=' + customerId;
        }

        function viewInvoice(invoiceId) {
            window.location.href = 'view_invoice.php?id=' + invoiceId;
        }
    </script>

</body>

</html>

<?php
// Close database connections
if (isset($stmt))
    $stmt->close();
if (isset($conn))
    $conn->close();
?>