<?php
// bank_reports.php
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];

// Get user info
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_result = $stmt->get_result();
$user = $user_result->fetch_assoc();

// Get report parameters from URL or defaults
$report_type = $_GET['report'] ?? 'dashboard';
$start_date = $_GET['start_date'] ?? date('Y-m-01'); // First day of current month
$end_date = $_GET['end_date'] ?? date('Y-m-t'); // Last day of current month
$account_id = $_GET['account_id'] ?? 'all';
$category = $_GET['category'] ?? 'all';
$status = $_GET['status'] ?? 'all';

// Validate dates
if (!strtotime($start_date) || !strtotime($end_date)) {
    $start_date = date('Y-m-01');
    $end_date = date('Y-m-t');
}
if (strtotime($start_date) > strtotime($end_date)) {
    $start_date = date('Y-m-01');
    $end_date = date('Y-m-t');
}

// Get bank accounts for filtering (filter by user_id)
$stmt = $conn->prepare("SELECT id, account_name, account_number, balance, currency FROM bank_accounts WHERE user_id = ? AND status = 'Active' ORDER BY account_name");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$accounts_result = $stmt->get_result();

// Get unique categories for filtering (no direct user_id filter, but transactions are already filtered in functions)
$categories_result = $conn->query("SELECT DISTINCT category FROM bank_transactions WHERE category IS NOT NULL AND category != '' ORDER BY category");

$page_title = "Bank Reports - AccuFlow";

// Function to get financial summary
function getFinancialSummary($conn, $user_id, $start_date, $end_date, $account_id = 'all')
{
    $summary = [];

    // Base query - filter by user_id
    $query = "SELECT 
        SUM(CASE WHEN bt.transaction_type IN ('Deposit', 'Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund') THEN bt.amount ELSE 0 END) as total_income,
        SUM(CASE WHEN bt.transaction_type IN ('Withdrawal', 'Fee', 'Supplier Payment', 'Salary Payment', 'Loan Repayment', 'Bank Charges', 'Tax Payment') THEN bt.amount ELSE 0 END) as total_expenses,
        COUNT(DISTINCT CASE WHEN bt.transaction_type IN ('Deposit', 'Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund') THEN bt.id END) as income_count,
        COUNT(DISTINCT CASE WHEN bt.transaction_type IN ('Withdrawal', 'Fee', 'Supplier Payment', 'Salary Payment', 'Loan Repayment', 'Bank Charges', 'Tax Payment') THEN bt.id END) as expense_count,
        AVG(CASE WHEN bt.transaction_type IN ('Deposit', 'Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund') THEN bt.amount END) as avg_income,
        AVG(CASE WHEN bt.transaction_type IN ('Withdrawal', 'Fee', 'Supplier Payment', 'Salary Payment', 'Loan Repayment', 'Bank Charges', 'Tax Payment') THEN bt.amount END) as avg_expense
    FROM bank_transactions bt
    JOIN bank_accounts ba ON bt.bank_account_id = ba.id
    WHERE ba.user_id = ? 
    AND bt.transaction_date BETWEEN ? AND ?
    AND bt.status != 'Void'";

    $params = [$user_id, $start_date, $end_date];
    $types = "iss";

    if ($account_id != 'all') {
        $query .= " AND ba.id = ?";
        $params[] = $account_id;
        $types .= "i";
    }

    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $row = $result->fetch_assoc()) {
        $summary = [
            'total_income' => $row['total_income'] ?? 0,
            'total_expenses' => $row['total_expenses'] ?? 0,
            'income_count' => $row['income_count'] ?? 0,
            'expense_count' => $row['expense_count'] ?? 0,
            'avg_income' => $row['avg_income'] ?? 0,
            'avg_expense' => $row['avg_expense'] ?? 0,
            'net_flow' => ($row['total_income'] ?? 0) - ($row['total_expenses'] ?? 0)
        ];
    }

    return $summary;
}

// Function to get category breakdown
function getCategoryBreakdown($conn, $user_id, $start_date, $end_date, $account_id = 'all', $flow_type = 'all')
{
    $breakdown = [];

    $query = "SELECT 
        bt.category,
        COUNT(*) as transaction_count,
        SUM(bt.amount) as total_amount,
        CASE 
            WHEN bt.transaction_type IN ('Deposit', 'Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund') THEN 'IN'
            WHEN bt.transaction_type IN ('Withdrawal', 'Fee', 'Supplier Payment', 'Salary Payment', 'Loan Repayment', 'Bank Charges', 'Tax Payment') THEN 'OUT'
            ELSE 'OTHER'
        END as flow
    FROM bank_transactions bt
    JOIN bank_accounts ba ON bt.bank_account_id = ba.id
    WHERE ba.user_id = ? 
    AND bt.transaction_date BETWEEN ? AND ?
    AND bt.status != 'Void'
    AND bt.category IS NOT NULL";

    $params = [$user_id, $start_date, $end_date];
    $types = "iss";

    if ($account_id != 'all') {
        $query .= " AND ba.id = ?";
        $params[] = $account_id;
        $types .= "i";
    }

    if ($flow_type != 'all') {
        $query .= " AND CASE 
            WHEN bt.transaction_type IN ('Deposit', 'Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund') THEN 'IN'
            WHEN bt.transaction_type IN ('Withdrawal', 'Fee', 'Supplier Payment', 'Salary Payment', 'Loan Repayment', 'Bank Charges', 'Tax Payment') THEN 'OUT'
            ELSE 'OTHER'
        END = ?";
        $params[] = $flow_type;
        $types .= "s";
    }

    $query .= " GROUP BY bt.category, flow ORDER BY total_amount DESC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $breakdown[] = $row;
    }

    return $breakdown;
}

// Function to get daily cash flow
function getDailyCashFlow($conn, $user_id, $start_date, $end_date, $account_id = 'all')
{
    $cashflow = [];

    $query = "SELECT 
        DATE(bt.transaction_date) as date,
        SUM(CASE WHEN bt.transaction_type IN ('Deposit', 'Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund') THEN bt.amount ELSE 0 END) as income,
        SUM(CASE WHEN bt.transaction_type IN ('Withdrawal', 'Fee', 'Supplier Payment', 'Salary Payment', 'Loan Repayment', 'Bank Charges', 'Tax Payment') THEN bt.amount ELSE 0 END) as expenses
    FROM bank_transactions bt
    JOIN bank_accounts ba ON bt.bank_account_id = ba.id
    WHERE ba.user_id = ? 
    AND bt.transaction_date BETWEEN ? AND ?
    AND bt.status != 'Void'";

    $params = [$user_id, $start_date, $end_date];
    $types = "iss";

    if ($account_id != 'all') {
        $query .= " AND ba.id = ?";
        $params[] = $account_id;
        $types .= "i";
    }

    $query .= " GROUP BY DATE(bt.transaction_date) ORDER BY date";

    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $cashflow[] = $row;
    }

    return $cashflow;
}

// Function to get top transactions
function getTopTransactions($conn, $user_id, $start_date, $end_date, $account_id = 'all', $limit = 10)
{
    $transactions = [];

    $query = "SELECT 
        bt.*,
        ba.account_name,
        ba.account_number,
        ba.currency,
        CASE 
            WHEN bt.transaction_type IN ('Deposit', 'Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund') THEN 'IN'
            WHEN bt.transaction_type IN ('Withdrawal', 'Fee', 'Supplier Payment', 'Salary Payment', 'Loan Repayment', 'Bank Charges', 'Tax Payment') THEN 'OUT'
            ELSE 'OTHER'
        END as flow
    FROM bank_transactions bt
    JOIN bank_accounts ba ON bt.bank_account_id = ba.id
    WHERE ba.user_id = ? 
    AND bt.transaction_date BETWEEN ? AND ?
    AND bt.status != 'Void'";

    $params = [$user_id, $start_date, $end_date];
    $types = "iss";

    if ($account_id != 'all') {
        $query .= " AND ba.id = ?";
        $params[] = $account_id;
        $types .= "i";
    }

    $query .= " ORDER BY bt.amount DESC LIMIT ?";
    $params[] = $limit;
    $types .= "i";

    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }

    return $transactions;
}

// Function to get account performance
function getAccountPerformance($conn, $user_id, $start_date, $end_date)
{
    $performance = [];

    $query = "SELECT 
        ba.id,
        ba.account_name,
        ba.account_number,
        ba.currency,
        ba.balance as current_balance,
        COUNT(bt.id) as transaction_count,
        SUM(CASE WHEN bt.transaction_type IN ('Deposit', 'Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund') THEN bt.amount ELSE 0 END) as total_in,
        SUM(CASE WHEN bt.transaction_type IN ('Withdrawal', 'Fee', 'Supplier Payment', 'Salary Payment', 'Loan Repayment', 'Bank Charges', 'Tax Payment') THEN bt.amount ELSE 0 END) as total_out,
        MIN(bt.transaction_date) as first_transaction,
        MAX(bt.transaction_date) as last_transaction
    FROM bank_accounts ba
    LEFT JOIN bank_transactions bt ON ba.id = bt.bank_account_id 
        AND bt.transaction_date BETWEEN ? AND ?
        AND bt.status != 'Void'
    WHERE ba.user_id = ?
    GROUP BY ba.id, ba.account_name, ba.account_number, ba.currency, ba.balance
    ORDER BY ba.account_name";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("ssi", $start_date, $end_date, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $performance[] = $row;
    }

    return $performance;
}

// Get data based on report type
$financial_summary = getFinancialSummary($conn, $user_id, $start_date, $end_date, $account_id);
$category_breakdown = getCategoryBreakdown($conn, $user_id, $start_date, $end_date, $account_id);
$daily_cashflow = getDailyCashFlow($conn, $user_id, $start_date, $end_date, $account_id);
$top_transactions = getTopTransactions($conn, $user_id, $start_date, $end_date, $account_id, 10);
$account_performance = getAccountPerformance($conn, $user_id, $start_date, $end_date);

require_once __DIR__ . '/../../includes/header.php';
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

        /* Reports-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M10 10 L110 10 L110 110 L10 110 Z' fill='none' stroke='%233b82f6' stroke-width='1.5'/%3E%3Cpath d='M20 20 L100 20 L100 100 L20 100 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Cpath d='M30 30 L90 30 L90 90 L30 90 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%23f59e0b' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Report Icons */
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

        .input-container {
            position: relative;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            transition: all 0.3s ease;
            background: white;
        }

        .input-container:focus-within {
            border-color: #3b82f6;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.15);
            transform: translateY(-2px);
        }

        .input-container label {
            position: absolute;
            top: -10px;
            left: 12px;
            background: white;
            padding: 0 8px;
            font-size: 13px;
            font-weight: 600;
            color: #3b82f6;
            z-index: 10;
        }

        .input-container input,
        .input-container select,
        .input-container textarea {
            border: none;
            outline: none;
            width: 100%;
            background: transparent;
            font-size: 15px;
            color: #1f2937;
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

        /* Report tabs */
        .report-tab {
            padding: 12px 24px;
            border-radius: 12px;
            background: #f9fafb;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-right: 8px;
            font-weight: 500;
            position: relative;
            z-index: 10;
        }

        .report-tab.active {
            background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.4);
        }

        .report-tab:hover:not(.active) {
            background: #e5e7eb;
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

        .stat-card.income {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            border: 1px solid #10b981;
        }

        .stat-card.expense {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            border: 1px solid #ef4444;
        }

        .stat-card.net {
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            border: 1px solid #3b82f6;
        }

        .stat-card.transactions {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border: 1px solid #f59e0b;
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
        .report-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .report-table th {
            background: #f9fafb;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: #374151;
            border-bottom: 2px solid #e5e7eb;
        }

        .report-table td {
            padding: 1rem;
            border-bottom: 1px solid #e5e7eb;
        }

        .report-table tr:hover {
            background: #f9fafb;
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

        /* KPI metrics */
        .kpi-metric {
            font-size: 2.5rem;
            font-weight: bold;
            line-height: 1;
            margin: 0.5rem 0;
        }

        /* Export buttons */
        .export-btn {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .export-btn:hover {
            border-color: #3b82f6;
            background: #f0f9ff;
        }

        /* Loading skeleton */
        .skeleton {
            background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
            background-size: 200% 100%;
            animation: loading 1.5s infinite;
        }

        @keyframes loading {
            0% {
                background-position: 200% 0;
            }

            100% {
                background-position: -200% 0;
            }
        }

        /* Print styles */
        @media print {
            .no-print {
                display: none !important;
            }

            .card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
            }

            body {
                background: white !important;
            }

            .content-wrapper {
                padding: 0 !important;
            }
        }

        /* Responsive adjustments */
        @media (max-width: 1024px) {
            .main-container {
                margin-left: 0;
                width: 100%;
            }

            .report-tabs-container {
                overflow-x: auto;
                flex-wrap: nowrap;
            }
        }
    </style>
</head>

<body>

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-chart-line" title="Chart"></i>
        <i class="floating-icon fas fa-chart-bar" title="Bar Chart"></i>
        <i class="floating-icon fas fa-chart-pie" title="Pie Chart"></i>
        <i class="floating-icon fas fa-file-invoice-dollar" title="Invoice"></i>
        <i class="floating-icon fas fa-calculator" title="Calculator"></i>
        <i class="floating-icon fas fa-chart-area" title="Area Chart"></i>
    </div>

    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-chart-bar text-blue-600 mr-3"></i>Bank Reports & Analytics
                    </h1>
                    <p class="text-gray-600">Comprehensive financial insights and analytics</p>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="text-right">
                        <p class="text-sm text-gray-500">Report period: <?= date('M d, Y', strtotime($start_date)) ?> -
                            <?= date('M d, Y', strtotime($end_date)) ?></p>
                        <p class="text-xs text-blue-600"><i class="fas fa-sync-alt mr-1"></i> Real-time data</p>
                    </div>
                </div>
            </div>

            <!-- Report Filters -->
            <div class="card p-6 mb-8 no-print">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-xl font-bold text-gray-800">Report Filters</h2>
                    <div class="flex space-x-2">
                        <button onclick="printReport()" class="export-btn">
                            <i class="fas fa-print"></i> Print
                        </button>
                        <button onclick="exportToPDF()" class="export-btn">
                            <i class="fas fa-file-pdf"></i> PDF
                        </button>
                        <button onclick="exportToExcel()" class="export-btn">
                            <i class="fas fa-file-excel"></i> Excel
                        </button>
                    </div>
                </div>

                <form method="GET" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="input-container">
                        <label for="report">Report Type</label>
                        <select id="report" name="report">
                            <option value="dashboard" <?= $report_type == 'dashboard' ? 'selected' : '' ?>>Dashboard
                                Overview</option>
                            <option value="cashflow" <?= $report_type == 'cashflow' ? 'selected' : '' ?>>Cash Flow Analysis
                            </option>
                            <option value="category" <?= $report_type == 'category' ? 'selected' : '' ?>>Category Breakdown
                            </option>
                            <option value="transactions" <?= $report_type == 'transactions' ? 'selected' : '' ?>>
                                Transaction Report</option>
                            <option value="performance" <?= $report_type == 'performance' ? 'selected' : '' ?>>Account
                                Performance</option>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="account_id">Bank Account</label>
                        <select id="account_id" name="account_id">
                            <option value="all" <?= $account_id == 'all' ? 'selected' : '' ?>>All Accounts</option>
                            <?php if ($accounts_result->num_rows > 0): ?>
                                <?php while ($account = $accounts_result->fetch_assoc()): ?>
                                    <option value="<?= $account['id'] ?>" <?= $account_id == $account['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($account['account_name']) ?>
                                        (<?= htmlspecialchars($account['currency']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="start_date">Start Date</label>
                        <input type="date" id="start_date" name="start_date"
                            value="<?= htmlspecialchars($start_date) ?>">
                    </div>

                    <div class="input-container">
                        <label for="end_date">End Date</label>
                        <input type="date" id="end_date" name="end_date" value="<?= htmlspecialchars($end_date) ?>">
                    </div>

                    <div class="md:col-span-2 lg:col-span-4 flex justify-end space-x-2 mt-2">
                        <button type="submit"
                            class="px-5 py-2.5 bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl btn">
                            <i class="fas fa-filter mr-2"></i> Apply Filters
                        </button>
                        <button type="button" onclick="resetFilters()"
                            class="px-5 py-2.5 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-all duration-300 font-medium flex items-center shadow-md hover:shadow-lg btn">
                            <i class="fas fa-redo mr-2"></i> Reset
                        </button>
                    </div>
                </form>
            </div>

            <!-- Report Tabs -->
            <div class="flex mb-6 overflow-x-auto report-tabs-container no-print">
                <div class="report-tab <?= $report_type == 'dashboard' ? 'active' : '' ?>"
                    onclick="changeReport('dashboard')">
                    <i class="fas fa-tachometer-alt mr-2"></i> Dashboard
                </div>
                <div class="report-tab <?= $report_type == 'cashflow' ? 'active' : '' ?>"
                    onclick="changeReport('cashflow')">
                    <i class="fas fa-exchange-alt mr-2"></i> Cash Flow
                </div>
                <div class="report-tab <?= $report_type == 'category' ? 'active' : '' ?>"
                    onclick="changeReport('category')">
                    <i class="fas fa-chart-pie mr-2"></i> Categories
                </div>
                <div class="report-tab <?= $report_type == 'transactions' ? 'active' : '' ?>"
                    onclick="changeReport('transactions')">
                    <i class="fas fa-list mr-2"></i> Transactions
                </div>
                <div class="report-tab <?= $report_type == 'performance' ? 'active' : '' ?>"
                    onclick="changeReport('performance')">
                    <i class="fas fa-chart-line mr-2"></i> Performance
                </div>
                <div class="report-tab" onclick="showReconciliationReport()">
                    <i class="fas fa-check-double mr-2"></i> Reconciliation
                </div>
                <div class="report-tab" onclick="showTaxReport()">
                    <i class="fas fa-receipt mr-2"></i> Tax Report
                </div>
            </div>

            <!-- Main Report Content -->
            <div id="reportContent">

                <!-- Dashboard Overview -->
                <?php if ($report_type == 'dashboard'): ?>
                    <div class="space-y-8">
                        <!-- KPI Cards -->
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                            <div class="stat-card income">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-gray-600 text-sm mb-1">Total Income</p>
                                        <h3 class="kpi-metric text-green-600">
                                            MWK <?= number_format($financial_summary['total_income'], 2) ?>
                                        </h3>
                                    </div>
                                    <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center">
                                        <i class="fas fa-arrow-down text-green-600 text-xl"></i>
                                    </div>
                                </div>
                                <div class="mt-4">
                                    <p class="text-sm text-gray-600"><?= $financial_summary['income_count'] ?> transactions
                                        • Avg: MWK <?= number_format($financial_summary['avg_income'], 2) ?></p>
                                </div>
                            </div>

                            <div class="stat-card expense">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-gray-600 text-sm mb-1">Total Expenses</p>
                                        <h3 class="kpi-metric text-red-600">
                                            MWK <?= number_format($financial_summary['total_expenses'], 2) ?>
                                        </h3>
                                    </div>
                                    <div class="w-12 h-12 rounded-full bg-red-100 flex items-center justify-center">
                                        <i class="fas fa-arrow-up text-red-600 text-xl"></i>
                                    </div>
                                </div>
                                <div class="mt-4">
                                    <p class="text-sm text-gray-600"><?= $financial_summary['expense_count'] ?> transactions
                                        • Avg: MWK <?= number_format($financial_summary['avg_expense'], 2) ?></p>
                                </div>
                            </div>

                            <div class="stat-card net">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-gray-600 text-sm mb-1">Net Cash Flow</p>
                                        <h3
                                            class="kpi-metric <?= $financial_summary['net_flow'] >= 0 ? 'text-blue-600' : 'text-red-600' ?>">
                                            MWK <?= number_format($financial_summary['net_flow'], 2) ?>
                                        </h3>
                                    </div>
                                    <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center">
                                        <i class="fas fa-exchange-alt text-blue-600 text-xl"></i>
                                    </div>
                                </div>
                                <div class="mt-4">
                                    <p class="text-sm text-gray-600">Income - Expenses = Net</p>
                                </div>
                            </div>

                            <div class="stat-card transactions">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-gray-600 text-sm mb-1">Total Transactions</p>
                                        <h3 class="kpi-metric text-yellow-600">
                                            <?= $financial_summary['income_count'] + $financial_summary['expense_count'] ?>
                                        </h3>
                                    </div>
                                    <div class="w-12 h-12 rounded-full bg-yellow-100 flex items-center justify-center">
                                        <i class="fas fa-list text-yellow-600 text-xl"></i>
                                    </div>
                                </div>
                                <div class="mt-4">
                                    <p class="text-sm text-gray-600">In: <?= $financial_summary['income_count'] ?> • Out:
                                        <?= $financial_summary['expense_count'] ?></p>
                                </div>
                            </div>
                        </div>

                        <!-- Charts -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                            <div class="chart-container">
                                <h3 class="text-lg font-bold text-gray-800 mb-4">Income vs Expenses</h3>
                                <div style="height: 300px;">
                                    <canvas id="incomeExpenseChart"></canvas>
                                </div>
                            </div>

                            <div class="chart-container">
                                <h3 class="text-lg font-bold text-gray-800 mb-4">Top Categories</h3>
                                <div style="height: 300px;">
                                    <canvas id="categoryChart"></canvas>
                                </div>
                            </div>

                            <div class="chart-container lg:col-span-2">
                                <h3 class="text-lg font-bold text-gray-800 mb-4">Daily Cash Flow</h3>
                                <div style="height: 300px;">
                                    <canvas id="cashFlowChart"></canvas>
                                </div>
                            </div>
                        </div>

                        <!-- Recent Top Transactions -->
                        <div class="card p-6">
                            <div class="flex items-center justify-between mb-6">
                                <h2 class="text-xl font-bold text-gray-800">Top Transactions</h2>
                                <a href="?report=transactions&start_date=<?= $start_date ?>&end_date=<?= $end_date ?>&account_id=<?= $account_id ?>"
                                    class="text-blue-600 hover:text-blue-800 font-medium">
                                    View All <i class="fas fa-arrow-right ml-1"></i>
                                </a>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="report-table">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Description</th>
                                            <th>Account</th>
                                            <th>Category</th>
                                            <th>Amount</th>
                                            <th>Type</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($top_transactions as $transaction): ?>
                                            <tr>
                                                <td><?= date('M d, Y', strtotime($transaction['transaction_date'])) ?></td>
                                                <td class="font-medium"><?= htmlspecialchars($transaction['description']) ?>
                                                </td>
                                                <td><?= htmlspecialchars($transaction['account_name']) ?></td>
                                                <td>
                                                    <span
                                                        class="badge badge-info"><?= htmlspecialchars($transaction['category']) ?></span>
                                                </td>
                                                <td
                                                    class="font-bold <?= $transaction['flow'] == 'IN' ? 'text-green-600' : 'text-red-600' ?>">
                                                    <?= $transaction['flow'] == 'IN' ? '+' : '-' ?>        <?= $transaction['currency'] ?>
                                                    <?= number_format($transaction['amount'], 2) ?>
                                                </td>
                                                <td>
                                                    <span
                                                        class="badge <?= $transaction['flow'] == 'IN' ? 'badge-success' : 'badge-danger' ?>">
                                                        <?= $transaction['flow'] ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Cash Flow Report -->
                <?php if ($report_type == 'cashflow'): ?>
                    <div class="space-y-8">
                        <div class="card p-6">
                            <h2 class="text-xl font-bold text-gray-800 mb-6">Cash Flow Analysis</h2>
                            <div class="chart-container">
                                <div style="height: 400px;">
                                    <canvas id="detailedCashFlowChart"></canvas>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                            <div class="card p-6">
                                <h3 class="text-lg font-bold text-gray-800 mb-4">Daily Cash Flow Summary</h3>
                                <div class="overflow-x-auto">
                                    <table class="report-table">
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Income</th>
                                                <th>Expenses</th>
                                                <th>Net Flow</th>
                                                <th>Balance</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $running_balance = 0;
                                            foreach ($daily_cashflow as $day):
                                                $running_balance += ($day['income'] - $day['expenses']);
                                                ?>
                                                <tr>
                                                    <td><?= date('M d, Y', strtotime($day['date'])) ?></td>
                                                    <td class="text-green-600 font-medium">
                                                        +<?= number_format($day['income'], 2) ?></td>
                                                    <td class="text-red-600 font-medium">
                                                        -<?= number_format($day['expenses'], 2) ?></td>
                                                    <td
                                                        class="font-bold <?= ($day['income'] - $day['expenses']) >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                                        <?= ($day['income'] - $day['expenses']) >= 0 ? '+' : '' ?>        <?= number_format($day['income'] - $day['expenses'], 2) ?>
                                                    </td>
                                                    <td class="font-bold"><?= number_format($running_balance, 2) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="card p-6">
                                <h3 class="text-lg font-bold text-gray-800 mb-4">Cash Flow Metrics</h3>
                                <div class="space-y-4">
                                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                                        <div>
                                            <p class="text-gray-600 text-sm">Average Daily Income</p>
                                            <p class="text-xl font-bold text-green-600">
                                                MWK <?= number_format($financial_summary['avg_income'], 2) ?>
                                            </p>
                                        </div>
                                        <i class="fas fa-chart-line text-green-500 text-2xl"></i>
                                    </div>

                                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                                        <div>
                                            <p class="text-gray-600 text-sm">Average Daily Expense</p>
                                            <p class="text-xl font-bold text-red-600">
                                                MWK <?= number_format($financial_summary['avg_expense'], 2) ?>
                                            </p>
                                        </div>
                                        <i class="fas fa-chart-line text-red-500 text-2xl"></i>
                                    </div>

                                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                                        <div>
                                            <p class="text-gray-600 text-sm">Largest Income Day</p>
                                            <p class="text-xl font-bold text-green-600">
                                                MWK <?php
                                                $max_income = max(array_column($daily_cashflow, 'income'));
                                                echo number_format($max_income, 2);
                                                ?>
                                            </p>
                                        </div>
                                        <i class="fas fa-arrow-up text-green-500 text-2xl"></i>
                                    </div>

                                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                                        <div>
                                            <p class="text-gray-600 text-sm">Largest Expense Day</p>
                                            <p class="text-xl font-bold text-red-600">
                                                MWK <?php
                                                $max_expense = max(array_column($daily_cashflow, 'expenses'));
                                                echo number_format($max_expense, 2);
                                                ?>
                                            </p>
                                        </div>
                                        <i class="fas fa-arrow-down text-red-500 text-2xl"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Category Breakdown -->
                <?php if ($report_type == 'category'): ?>
                    <div class="space-y-8">
                        <div class="card p-6">
                            <h2 class="text-xl font-bold text-gray-800 mb-6">Category Breakdown</h2>
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                                <div>
                                    <h3 class="text-lg font-bold text-gray-800 mb-4">Income Categories</h3>
                                    <div style="height: 300px;">
                                        <canvas id="incomeCategoryChart"></canvas>
                                    </div>
                                </div>
                                <div>
                                    <h3 class="text-lg font-bold text-gray-800 mb-4">Expense Categories</h3>
                                    <div style="height: 300px;">
                                        <canvas id="expenseCategoryChart"></canvas>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card p-6">
                            <h3 class="text-lg font-bold text-gray-800 mb-4">Category Details</h3>
                            <div class="overflow-x-auto">
                                <table class="report-table">
                                    <thead>
                                        <tr>
                                            <th>Category</th>
                                            <th>Flow</th>
                                            <th>Transaction Count</th>
                                            <th>Total Amount</th>
                                            <th>Average Amount</th>
                                            <th>Percentage</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $total_amount = array_sum(array_column($category_breakdown, 'total_amount'));
                                        foreach ($category_breakdown as $category):
                                            $percentage = $total_amount > 0 ? ($category['total_amount'] / $total_amount) * 100 : 0;
                                            ?>
                                            <tr>
                                                <td class="font-medium"><?= htmlspecialchars($category['category']) ?></td>
                                                <td>
                                                    <span
                                                        class="badge <?= $category['flow'] == 'IN' ? 'badge-success' : 'badge-danger' ?>">
                                                        <?= $category['flow'] ?>
                                                    </span>
                                                </td>
                                                <td><?= $category['transaction_count'] ?></td>
                                                <td
                                                    class="font-bold <?= $category['flow'] == 'IN' ? 'text-green-600' : 'text-red-600' ?>">
                                                    <?= $category['flow'] == 'IN' ? '+' : '-' ?>MWK
                                                    <?= number_format($category['total_amount'], 2) ?>
                                                </td>
                                                <td>MWK
                                                    <?= number_format($category['total_amount'] / $category['transaction_count'], 2) ?>
                                                </td>
                                                <td>
                                                    <div class="flex items-center">
                                                        <div class="w-full bg-gray-200 rounded-full h-2 mr-2">
                                                            <div class="bg-blue-600 h-2 rounded-full"
                                                                style="width: <?= $percentage ?>%"></div>
                                                        </div>
                                                        <span class="text-sm"><?= number_format($percentage, 1) ?>%</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Transaction Report -->
                <?php if ($report_type == 'transactions'): ?>
                    <div class="space-y-8">
                        <div class="card p-6">
                            <div class="flex items-center justify-between mb-6">
                                <h2 class="text-xl font-bold text-gray-800">Transaction Report</h2>
                                <div class="flex space-x-2">
                                    <button onclick="exportTransactionsCSV()" class="export-btn">
                                        <i class="fas fa-download mr-1"></i> CSV
                                    </button>
                                    <button onclick="printTransactionReport()" class="export-btn">
                                        <i class="fas fa-print mr-1"></i> Print
                                    </button>
                                </div>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="report-table">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Type</th>
                                            <th>Description</th>
                                            <th>Account</th>
                                            <th>Category</th>
                                            <th>Reference</th>
                                            <th>Payee/Payer</th>
                                            <th>Status</th>
                                            <th>Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($top_transactions as $transaction): ?>
                                            <tr>
                                                <td><?= date('M d, Y', strtotime($transaction['transaction_date'])) ?></td>
                                                <td>
                                                    <span class="badge badge-info">
                                                        <?= $transaction['transaction_type'] ?>
                                                    </span>
                                                </td>
                                                <td class="font-medium"><?= htmlspecialchars($transaction['description']) ?>
                                                </td>
                                                <td><?= htmlspecialchars($transaction['account_name']) ?></td>
                                                <td><?= htmlspecialchars($transaction['category']) ?></td>
                                                <td class="text-sm text-gray-500">
                                                    <?= htmlspecialchars($transaction['reference']) ?></td>
                                                <td><?= htmlspecialchars($transaction['payee_payer']) ?></td>
                                                <td>
                                                    <span
                                                        class="badge <?= $transaction['status'] == 'Cleared' ? 'badge-success' : ($transaction['status'] == 'Pending' ? 'badge-warning' : 'badge-info') ?>">
                                                        <?= $transaction['status'] ?>
                                                    </span>
                                                </td>
                                                <td
                                                    class="font-bold <?= $transaction['flow'] == 'IN' ? 'text-green-600' : 'text-red-600' ?>">
                                                    <?= $transaction['flow'] == 'IN' ? '+' : '-' ?>        <?= $transaction['currency'] ?>
                                                    <?= number_format($transaction['amount'], 2) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                            <div class="card p-6">
                                <h3 class="text-lg font-bold text-gray-800 mb-4">Transaction Statistics</h3>
                                <div class="space-y-4">
                                    <div class="grid grid-cols-2 gap-4">
                                        <div class="p-4 bg-gray-50 rounded-lg">
                                            <p class="text-gray-600 text-sm">Total Transactions</p>
                                            <p class="text-2xl font-bold">
                                                <?= $financial_summary['income_count'] + $financial_summary['expense_count'] ?>
                                            </p>
                                        </div>
                                        <div class="p-4 bg-gray-50 rounded-lg">
                                            <p class="text-gray-600 text-sm">Total Amount</p>
                                            <p class="text-2xl font-bold">
                                                MWK
                                                <?= number_format($financial_summary['total_income'] + $financial_summary['total_expenses'], 2) ?>
                                            </p>
                                        </div>
                                        <div class="p-4 bg-gray-50 rounded-lg">
                                            <p class="text-gray-600 text-sm">Income Count</p>
                                            <p class="text-2xl font-bold text-green-600">
                                                <?= $financial_summary['income_count'] ?></p>
                                        </div>
                                        <div class="p-4 bg-gray-50 rounded-lg">
                                            <p class="text-gray-600 text-sm">Expense Count</p>
                                            <p class="text-2xl font-bold text-red-600">
                                                <?= $financial_summary['expense_count'] ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card p-6">
                                <h3 class="text-lg font-bold text-gray-800 mb-4">Status Distribution</h3>
                                <div style="height: 200px;">
                                    <canvas id="statusChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Account Performance -->
                <?php if ($report_type == 'performance'): ?>
                    <div class="space-y-8">
                        <div class="card p-6">
                            <h2 class="text-xl font-bold text-gray-800 mb-6">Account Performance</h2>
                            <div class="overflow-x-auto">
                                <table class="report-table">
                                    <thead>
                                        <tr>
                                            <th>Account</th>
                                            <th>Currency</th>
                                            <th>Current Balance</th>
                                            <th>Total In</th>
                                            <th>Total Out</th>
                                            <th>Net Flow</th>
                                            <th>Transactions</th>
                                            <th>Activity</th>
                                            <th>Growth</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($account_performance as $account):
                                            $net_flow = $account['total_in'] - $account['total_out'];
                                            $growth_percentage = $account['current_balance'] > 0 ? (($account['total_in'] - $account['total_out']) / $account['current_balance']) * 100 : 0;
                                            ?>
                                            <tr>
                                                <td class="font-medium"><?= htmlspecialchars($account['account_name']) ?></td>
                                                <td><?= $account['currency'] ?></td>
                                                <td class="font-bold">
                                                    <?= $account['currency'] ?>
                                                    <?= number_format($account['current_balance'], 2) ?>
                                                </td>
                                                <td class="text-green-600 font-medium">
                                                    +<?= number_format($account['total_in'], 2) ?>
                                                </td>
                                                <td class="text-red-600 font-medium">
                                                    -<?= number_format($account['total_out'], 2) ?>
                                                </td>
                                                <td class="font-bold <?= $net_flow >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                                    <?= $net_flow >= 0 ? '+' : '' ?>        <?= number_format($net_flow, 2) ?>
                                                </td>
                                                <td><?= $account['transaction_count'] ?></td>
                                                <td>
                                                    <?php if ($account['first_transaction']): ?>
                                                        <span class="text-sm text-gray-500">
                                                            <?= date('M d', strtotime($account['first_transaction'])) ?> -
                                                            <?= date('M d', strtotime($account['last_transaction'])) ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-sm text-gray-400">No activity</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span
                                                        class="badge <?= $growth_percentage >= 0 ? 'badge-success' : 'badge-danger' ?>">
                                                        <?= $growth_percentage >= 0 ? '+' : '' ?>        <?= number_format($growth_percentage, 1) ?>%
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="card p-6">
                            <h3 class="text-lg font-bold text-gray-800 mb-4">Account Performance Chart</h3>
                            <div style="height: 300px;">
                                <canvas id="accountPerformanceChart"></canvas>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Export Options (Hidden until needed) -->
            <div id="exportOptions" class="hidden">
                <!-- Export templates will be generated here -->
            </div>
        </div>
    </div>

    <script>
        // Change report type
        function changeReport(reportType) {
            const url = new URL(window.location);
            url.searchParams.set('report', reportType);
            window.location.href = url.toString();
        }

        // Reset filters
        function resetFilters() {
            window.location.href = 'bank_reports.php';
        }

        // Print report
        function printReport() {
            window.print();
        }

        // Export functions
        function exportToPDF() {
            alert('PDF export functionality would be implemented here. This could use a library like jsPDF or a server-side PDF generator.');
            // In a real implementation, this would generate a PDF report
        }

        function exportToExcel() {
            alert('Excel export functionality would be implemented here. This could use a library like SheetJS or a server-side Excel generator.');
            // In a real implementation, this would generate an Excel file
        }

        function exportTransactionsCSV() {
            const csv = generateCSV();
            const blob = new Blob([csv], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `transactions_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        }

        function generateCSV() {
            // This would generate CSV from the current table data
            let csv = 'Date,Type,Description,Account,Category,Reference,Amount,Status\n';
            // Add actual data from the table
            return csv;
        }

        // Initialize charts
        document.addEventListener('DOMContentLoaded', function () {
            <?php if ($report_type == 'dashboard'): ?>
                // Income vs Expense Chart
                const incomeExpenseCtx = document.getElementById('incomeExpenseChart').getContext('2d');
                new Chart(incomeExpenseCtx, {
                    type: 'bar',
                    data: {
                        labels: ['Income', 'Expenses'],
                        datasets: [{
                            label: 'Amount',
                            data: [
                                <?= $financial_summary['total_income'] ?>,
                                <?= $financial_summary['total_expenses'] ?>
                            ],
                            backgroundColor: [
                                '#10b981',
                                '#ef4444'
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

                // Category Chart
                const categoryCtx = document.getElementById('categoryChart').getContext('2d');
                <?php
                $top_categories = array_slice($category_breakdown, 0, 5);
                $category_labels = array_column($top_categories, 'category');
                $category_data = array_column($top_categories, 'total_amount');
                ?>
                new Chart(categoryCtx, {
                    type: 'doughnut',
                    data: {
                        labels: <?= json_encode($category_labels) ?>,
                        datasets: [{
                            data: <?= json_encode($category_data) ?>,
                            backgroundColor: [
                                '#3b82f6',
                                '#10b981',
                                '#f59e0b',
                                '#ef4444',
                                '#8b5cf6'
                            ],
                            borderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'right'
                            },
                            tooltip: {
                                callbacks: {
                                    label: function (context) {
                                        const value = context.parsed;
                                        const total = <?= array_sum($category_data) ?>;
                                        const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                                        return `MWK ${value.toLocaleString('en-US', { minimumFractionDigits: 2 })} (${percentage}%)`;
                                    }
                                }
                            }
                        }
                    }
                });

                // Cash Flow Chart
                const cashFlowCtx = document.getElementById('cashFlowChart').getContext('2d');
                <?php
                $dates = array_column($daily_cashflow, 'date');
                $incomes = array_column($daily_cashflow, 'income');
                $expenses = array_column($daily_cashflow, 'expenses');
                $formatted_dates = array_map(function ($date) {
                    return date('M d', strtotime($date));
                }, $dates);
                ?>
                new Chart(cashFlowCtx, {
                    type: 'line',
                    data: {
                        labels: <?= json_encode($formatted_dates) ?>,
                        datasets: [{
                            label: 'Income',
                            data: <?= json_encode($incomes) ?>,
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16, 185, 129, 0.1)',
                            fill: true,
                            tension: 0.4
                        }, {
                            label: 'Expenses',
                            data: <?= json_encode($expenses) ?>,
                            borderColor: '#ef4444',
                            backgroundColor: 'rgba(239, 68, 68, 0.1)',
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top'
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
            <?php endif; ?>

            <?php if ($report_type == 'cashflow'): ?>
                // Detailed Cash Flow Chart
                const detailedCashFlowCtx = document.getElementById('detailedCashFlowChart').getContext('2d');
                <?php
                $net_flows = array_map(function ($day) {
                    return $day['income'] - $day['expenses'];
                }, $daily_cashflow);
                ?>
                new Chart(detailedCashFlowCtx, {
                    type: 'bar',
                    data: {
                        labels: <?= json_encode($formatted_dates) ?>,
                        datasets: [{
                            label: 'Net Flow',
                            data: <?= json_encode($net_flows) ?>,
                            backgroundColor: function (context) {
                                const value = context.parsed.y;
                                return value >= 0 ? '#10b981' : '#ef4444';
                            },
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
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
            <?php endif; ?>

            <?php if ($report_type == 'category'): ?>
                // Income Category Chart
                const incomeCategoryCtx = document.getElementById('incomeCategoryChart').getContext('2d');
                <?php
                $income_categories = array_filter($category_breakdown, function ($cat) {
                    return $cat['flow'] == 'IN';
                });
                $income_cat_labels = array_column($income_categories, 'category');
                $income_cat_data = array_column($income_categories, 'total_amount');
                ?>
                new Chart(incomeCategoryCtx, {
                    type: 'pie',
                    data: {
                        labels: <?= json_encode($income_cat_labels) ?>,
                        datasets: [{
                            data: <?= json_encode($income_cat_data) ?>,
                            backgroundColor: [
                                '#10b981',
                                '#3b82f6',
                                '#8b5cf6',
                                '#06b6d4',
                                '#14b8a6'
                            ],
                            borderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false
                    }
                });

                // Expense Category Chart
                const expenseCategoryCtx = document.getElementById('expenseCategoryChart').getContext('2d');
                <?php
                $expense_categories = array_filter($category_breakdown, function ($cat) {
                    return $cat['flow'] == 'OUT';
                });
                $expense_cat_labels = array_column($expense_categories, 'category');
                $expense_cat_data = array_column($expense_categories, 'total_amount');
                ?>
                new Chart(expenseCategoryCtx, {
                    type: 'pie',
                    data: {
                        labels: <?= json_encode($expense_cat_labels) ?>,
                        datasets: [{
                            data: <?= json_encode($expense_cat_data) ?>,
                            backgroundColor: [
                                '#ef4444',
                                '#f59e0b',
                                '#ec4899',
                                '#f97316',
                                '#dc2626'
                            ],
                            borderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false
                    }
                });
            <?php endif; ?>

            <?php if ($report_type == 'transactions'): ?>
                // Status Distribution Chart
                const statusCtx = document.getElementById('statusChart').getContext('2d');
                new Chart(statusCtx, {
                    type: 'doughnut',
                    data: {
                        labels: ['Cleared', 'Pending', 'Reconciled'],
                        datasets: [{
                            data: [70, 20, 10], // These would be actual counts from your data
                            backgroundColor: [
                                '#10b981',
                                '#f59e0b',
                                '#3b82f6'
                            ],
                            borderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false
                    }
                });
            <?php endif; ?>

            <?php if ($report_type == 'performance'): ?>
                // Account Performance Chart
                const accountPerformanceCtx = document.getElementById('accountPerformanceChart').getContext('2d');
                <?php
                $account_names = array_column($account_performance, 'account_name');
                $account_balances = array_column($account_performance, 'current_balance');
                ?>
                new Chart(accountPerformanceCtx, {
                    type: 'bar',
                    data: {
                        labels: <?= json_encode($account_names) ?>,
                        datasets: [{
                            label: 'Current Balance',
                            data: <?= json_encode($account_balances) ?>,
                            backgroundColor: '#3b82f6',
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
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
            <?php endif; ?>
        });

        // Additional report functions
        function showReconciliationReport() {
            alert('Reconciliation report would show unreconciled transactions and reconciliation status.');
            // Implement reconciliation report logic
        }

        function showTaxReport() {
            alert('Tax report would show tax-related transactions and summaries.');
            // Implement tax report logic
        }

        function printTransactionReport() {
            const printContent = document.getElementById('reportContent').innerHTML;
            const originalContent = document.body.innerHTML;

            document.body.innerHTML = `
                <html>
                    <head>
                        <title>Transaction Report - <?= date('Y-m-d') ?></title>
                        <style>
                            body { font-family: Arial, sans-serif; }
                            table { width: 100%; border-collapse: collapse; }
                            th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                            th { background-color: #f2f2f2; }
                        </style>
                    </head>
                    <body>
                        <h1>Transaction Report</h1>
                        <p>Period: <?= date('M d, Y', strtotime($start_date)) ?> - <?= date('M d, Y', strtotime($end_date)) ?></p>
                        ${printContent}
                    </body>
                </html>
            `;

            window.print();
            document.body.innerHTML = originalContent;
            window.location.reload();
        }

        // Auto-refresh data every 5 minutes
        setInterval(function () {
            // You could implement auto-refresh here
            // location.reload(); // Simple refresh
            // Or use AJAX to update charts
        }, 300000); // 5 minutes
    </script>

</body>

</html>

<?php
// Close database connections
if (isset($stmt))
    $stmt->close();
if (isset($conn))
    $conn->close();

require_once __DIR__ . '/../../includes/footer.php';
?>