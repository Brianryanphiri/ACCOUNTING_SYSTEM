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

// Include database connection
require_once '../../../includes/db_connect.php';

// Set the active section
$activeSection = 'reports';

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

// Get financial data from database
try {
    // Current period
    $currentYear = date('Y');
    $currentMonth = date('m');

    // Balance Sheet Data
    $bs_stmt = $conn->prepare("
        SELECT 
            SUM(CASE WHEN account_type IN ('Asset', 'Current Asset', 'Fixed Asset', 'Inventory') THEN balance ELSE 0 END) as total_assets,
            SUM(CASE WHEN account_type IN ('Liability', 'Current Liability', 'Long Term Liability') THEN balance ELSE 0 END) as total_liabilities,
            SUM(CASE WHEN account_type IN ('Equity', 'Retained Earnings', 'Capital') THEN balance ELSE 0 END) as total_equity
        FROM account_balances 
        WHERE period_year = ? AND period_month = ?
    ");
    $bs_stmt->bind_param("ii", $currentYear, $currentMonth);
    $bs_stmt->execute();
    $bs_result = $bs_stmt->get_result();
    $bs_data = $bs_result->fetch_assoc();

    $total_assets = $bs_data['total_assets'] ?? 12500000;
    $total_liabilities = $bs_data['total_liabilities'] ?? 7500000;
    $total_equity = $bs_data['total_equity'] ?? 5000000;

    // Profit & Loss Data
    $pl_stmt = $conn->prepare("
        SELECT 
            SUM(CASE WHEN account_type = 'Revenue' THEN amount ELSE 0 END) as revenue,
            SUM(CASE WHEN account_type = 'Cost of Sales' THEN amount ELSE 0 END) as cogs,
            SUM(CASE WHEN account_type IN ('Expense', 'Operating Expense') THEN amount ELSE 0 END) as expenses,
            SUM(CASE WHEN account_type = 'Other Income' THEN amount ELSE 0 END) as other_income
        FROM gl_transactions 
        WHERE YEAR(transaction_date) = ? AND MONTH(transaction_date) = ?
    ");
    $pl_stmt->bind_param("ii", $currentYear, $currentMonth);
    $pl_stmt->execute();
    $pl_result = $pl_stmt->get_result();
    $pl_data = $pl_result->fetch_assoc();

    $revenue = $pl_data['revenue'] ?? 3500000;
    $cogs = $pl_data['cogs'] ?? 2100000;
    $expenses = $pl_data['expenses'] ?? 800000;
    $other_income = $pl_data['other_income'] ?? 50000;

    $gross_profit = $revenue - $cogs;
    $operating_profit = $gross_profit - $expenses;
    $net_profit = $operating_profit + $other_income;

    // Cash Flow Data
    $cf_stmt = $conn->prepare("
        SELECT 
            SUM(CASE WHEN cash_flow_category = 'Operating' AND amount > 0 THEN amount ELSE 0 END) as operating_in,
            SUM(CASE WHEN cash_flow_category = 'Operating' AND amount < 0 THEN ABS(amount) ELSE 0 END) as operating_out
        FROM cash_flow_transactions 
        WHERE YEAR(transaction_date) = ? AND MONTH(transaction_date) = ?
    ");
    $cf_stmt->bind_param("ii", $currentYear, $currentMonth);
    $cf_stmt->execute();
    $cf_result = $cf_stmt->get_result();
    $cf_data = $cf_result->fetch_assoc();

    $operating_cash_in = $cf_data['operating_in'] ?? 3200000;
    $operating_cash_out = $cf_data['operating_out'] ?? 2800000;
    $net_operating_cash = $operating_cash_in - $operating_cash_out;

} catch (Exception $e) {
    error_log("Financial Statements error: " . $e->getMessage());

    // Default demo data
    $total_assets = 12500000;
    $total_liabilities = 7500000;
    $total_equity = 5000000;

    $revenue = 3500000;
    $cogs = 2100000;
    $expenses = 800000;
    $other_income = 50000;
    $gross_profit = 1400000;
    $operating_profit = 600000;
    $net_profit = 650000;

    $operating_cash_in = 3200000;
    $operating_cash_out = 2800000;
    $net_operating_cash = 400000;
}

// Format currency function
function formatCurrency($amount)
{
    return 'MWK ' . number_format($amount, 2);
}

// Financial Statement Boxes (like reports page)
$financialStatements = [
    [
        "id" => "balance_sheet",
        "title" => "Balance Sheet",
        "description" => "Statement of financial position showing assets, liabilities and equity",
        "link" => "generate_balance_sheet.php",
        "icon" => "fas fa-balance-scale",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => formatCurrency($total_assets),
        "metrics" => [
            ["label" => "Assets", "value" => formatCurrency($total_assets), "trend" => "up"],
            ["label" => "Liabilities", "value" => formatCurrency($total_liabilities), "trend" => "down"],
            ["label" => "Equity", "value" => formatCurrency($total_equity), "trend" => "up"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Compare", "icon" => "exchange-alt", "action" => "compare"]
        ]
    ],
    [
        "id" => "profit_loss",
        "title" => "Profit & Loss Statement",
        "description" => "Income statement showing revenue, expenses and net profit",
        "link" => "generate_profit_loss.php",
        "icon" => "fas fa-chart-line",
        "color" => "linear-gradient(135deg, #10b981 0%, #059669 100%)",
        "count" => formatCurrency($net_profit),
        "metrics" => [
            ["label" => "Revenue", "value" => formatCurrency($revenue), "trend" => "up"],
            ["label" => "Gross Profit", "value" => formatCurrency($gross_profit), "trend" => "up"],
            ["label" => "Net Profit", "value" => formatCurrency($net_profit), "trend" => "up"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"]
        ]
    ],
    [
        "id" => "cash_flow",
        "title" => "Cash Flow Statement",
        "description" => "Cash movement analysis from operating, investing and financing activities",
        "link" => "generate_cash_flow.php",
        "icon" => "fas fa-money-bill-wave",
        "color" => "linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)",
        "count" => formatCurrency($net_operating_cash),
        "metrics" => [
            ["label" => "Cash In", "value" => formatCurrency($operating_cash_in), "trend" => "up"],
            ["label" => "Cash Out", "value" => formatCurrency($operating_cash_out), "trend" => "down"],
            ["label" => "Net Flow", "value" => formatCurrency($net_operating_cash), "trend" => "up"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Forecast", "icon" => "chart-line", "action" => "forecast"]
        ]
    ],
    [
        "id" => "equity_statement",
        "title" => "Statement of Changes in Equity",
        "description" => "Equity movements including capital, retained earnings and dividends",
        "link" => "generate_equity_statement.php",
        "icon" => "fas fa-hand-holding-usd",
        "color" => "linear-gradient(135deg, #f59e0b 0%, #d97706 100%)",
        "count" => formatCurrency($total_equity),
        "metrics" => [
            ["label" => "Capital", "value" => formatCurrency(3000000), "trend" => "stable"],
            ["label" => "Retained Earnings", "value" => formatCurrency(1800000), "trend" => "up"],
            ["label" => "Total Equity", "value" => formatCurrency($total_equity), "trend" => "up"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "History", "icon" => "history", "action" => "history"]
        ]
    ],
    [
        "id" => "comparative_statements",
        "title" => "Comparative Statements",
        "description" => "Compare financial statements across periods and years",
        "link" => "generate_comparative.php",
        "icon" => "fas fa-exchange-alt",
        "color" => "linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)",
        "count" => "4 Periods",
        "metrics" => [
            ["label" => "Current Period", "value" => date('M Y'), "trend" => "current"],
            ["label" => "Previous Period", "value" => date('M Y', strtotime('-1 month')), "trend" => "previous"],
            ["label" => "YoY Comparison", "value" => date('Y') . " vs " . (date('Y') - 1), "trend" => "comparison"]
        ],
        "quick_actions" => [
            ["label" => "Compare", "icon" => "exchange-alt", "action" => "compare"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Chart", "icon" => "chart-bar", "action" => "chart"]
        ]
    ],
    [
        "id" => "consolidated",
        "title" => "Consolidated Statements",
        "description" => "Combined financial statements for group entities",
        "link" => "generate_consolidated.php",
        "icon" => "fas fa-layer-group",
        "color" => "linear-gradient(135deg, #ec4899 0%, #db2777 100%)",
        "count" => "3 Entities",
        "metrics" => [
            ["label" => "Main Company", "value" => "AccuFlow Ltd", "trend" => "parent"],
            ["label" => "Subsidiaries", "value" => "2 Companies", "trend" => "subsidiary"],
            ["label" => "Consolidated", "value" => "Group View", "trend" => "group"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Drill Down", "icon" => "search", "action" => "drilldown"]
        ]
    ],
    [
        "id" => "budget_vs_actual",
        "title" => "Budget vs Actual",
        "description" => "Comparison of budgeted figures against actual performance",
        "link" => "generate_budget_vs_actual.php",
        "icon" => "fas fa-chart-bar",
        "color" => "linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)",
        "count" => "12 Variances",
        "metrics" => [
            ["label" => "Budget", "value" => formatCurrency(3800000), "trend" => "budget"],
            ["label" => "Actual", "value" => formatCurrency($revenue), "trend" => "actual"],
            ["label" => "Variance", "value" => formatCurrency($revenue - 3800000), "trend" => ($revenue - 3800000) >= 0 ? "favorable" : "unfavorable"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Adjust", "icon" => "edit", "action" => "adjust"]
        ]
    ],
    [
        "id" => "financial_ratios",
        "title" => "Financial Ratios",
        "description" => "Key financial ratios and performance indicators",
        "link" => "generate_financial_ratios.php",
        "icon" => "fas fa-percentage",
        "color" => "linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)",
        "count" => "15 Ratios",
        "metrics" => [
            ["label" => "Current Ratio", "value" => "2.1", "trend" => "good"],
            ["label" => "Debt to Equity", "value" => "1.5", "trend" => "acceptable"],
            ["label" => "ROA", "value" => "5.2%", "trend" => "improving"]
        ],
        "quick_actions" => [
            ["label" => "Calculate", "icon" => "calculator", "action" => "calculate"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Benchmark", "icon" => "trophy", "action" => "benchmark"]
        ]
    ]
];

// Additional financial reports
$additionalReports = [
    [
        "title" => "Departmental P&L",
        "description" => "Profit and loss by department",
        "icon" => "fas fa-sitemap",
        "color" => "from-blue-500 to-blue-600"
    ],
    [
        "title" => "Segment Reporting",
        "description" => "Financial performance by business segment",
        "icon" => "fas fa-chart-pie",
        "color" => "from-purple-500 to-purple-600"
    ],
    [
        "title" => "Forecast Statements",
        "description" => "Projected financial statements",
        "icon" => "fas fa-crystal-ball",
        "color" => "from-green-500 to-green-600"
    ]
];

// Recent financial activities
$recentActivities = [
    ["action" => "Balance Sheet generated", "user_name" => "John Doe", "created_at" => "2 hours ago"],
    ["action" => "Monthly P&L finalized", "user_name" => "Sarah Smith", "created_at" => "4 hours ago"],
    ["action" => "Cash Flow analysis completed", "user_name" => "Mike Chen", "created_at" => "1 day ago"],
    ["action" => "Quarterly statements reviewed", "user_name" => "Lisa Wilson", "created_at" => "2 days ago"]
];

// Period options
$periods = [
    ["value" => "current_month", "label" => "Current Month", "selected" => true],
    ["value" => "last_month", "label" => "Last Month"],
    ["value" => "quarter", "label" => "This Quarter"],
    ["value" => "year", "label" => "This Year"],
    ["value" => "last_year", "label" => "Last Year"],
    ["value" => "custom", "label" => "Custom Range"]
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financial Statements - AccuFlow</title>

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
            background: linear-gradient(135deg, #f0f9ff 0%, #e6f7ff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Financial-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.08'%3E%3Cpath d='M20 20 L100 20 L100 100 L20 100 Z' fill='none' stroke='%23667eea' stroke-width='1'/%3E%3Ccircle cx='60' cy='60' r='25' fill='none' stroke='%2310b981' stroke-width='1'/%3E%3Cpath d='M30 30 L90 90 M90 30 L30 90' stroke='%23f59e0b' stroke-width='1'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Statement Box Styling (like reports page) */
        .statement-box {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .statement-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        .statement-box::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--box-gradient);
        }

        .statement-box:hover::before {
            height: 6px;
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
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(0, 0, 0, 0.1);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        /* Metrics Styling */
        .metric-item {
            padding: 8px 12px;
            background: rgba(249, 250, 251, 0.8);
            border-radius: 10px;
            transition: all 0.2s ease;
        }

        .metric-item:hover {
            background: rgba(243, 244, 246, 0.9);
            transform: translateX(4px);
        }

        .trend-up {
            color: #10b981;
        }

        .trend-down {
            color: #ef4444;
        }

        .trend-stable {
            color: #6b7280;
        }

        .trend-improving {
            color: #3b82f6;
        }

        .trend-good {
            color: #10b981;
        }

        .trend-acceptable {
            color: #f59e0b;
        }

        /* Quick Action Buttons */
        .quick-action-btn {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .quick-action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        /* Stats Cards */
        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            position: relative;
            overflow: hidden;
            border-radius: 16px;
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

        /* Parameter Form */
        .param-form {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.08);
            border-radius: 16px;
        }

        /* Sidebar */
        .sidebar-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .sidebar-link:hover:not(.active) {
            background-color: #f3f4f6;
        }

        /* Activity Items */
        .activity-item {
            padding: 16px;
            border-bottom: 1px solid #f3f4f6;
            transition: all 0.2s ease;
        }

        .activity-item:hover {
            background: #f9fafb;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        /* Status Indicators */
        .status-indicator {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 8px;
        }

        .status-completed {
            background: #10b981;
        }

        .status-pending {
            background: #f59e0b;
        }

        .status-processing {
            background: #3b82f6;
        }

        /* Export Options */
        .export-option {
            padding: 16px;
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            transition: all 0.2s ease;
            cursor: pointer;
        }

        .export-option:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.05);
            border-color: #667eea;
        }

        /* Loading Animation */
        @keyframes pulse {

            0%,
            100% {
                opacity: 1;
            }

            50% {
                opacity: 0.5;
            }
        }

        .loading {
            animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
        }

        /* Floating Elements */
        .floating-element {
            position: fixed;
            opacity: 0.1;
            z-index: -1;
            pointer-events: none;
        }

        .floating-1 {
            top: 10%;
            right: 5%;
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 30% 70% 70% 30% / 30% 30% 70% 70%;
            animation: float 20s infinite alternate;
        }

        .floating-2 {
            bottom: 15%;
            left: 5%;
            width: 150px;
            height: 150px;
            background: linear-gradient(135deg, #10b981, #059669);
            border-radius: 60% 40% 30% 70% / 60% 30% 70% 40%;
            animation: float 25s infinite alternate-reverse;
        }

        @keyframes float {
            0% {
                transform: translateY(0px) rotate(0deg);
            }

            100% {
                transform: translateY(-50px) rotate(180deg);
            }
        }
    </style>
</head>

<body class="flex bg-gray-50">

    <!-- Floating Background Elements -->
    <div class="floating-element floating-1"></div>
    <div class="floating-element floating-2"></div>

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
                    <a href="../reports/reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link active">
                        <i class="fas fa-chart-bar w-5 text-center"></i>
                        <span class="text-sm font-medium">Reports</span>
                    </a>
                </li>
                <li class="mt-6">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-3 mb-2">Financial
                        Statements</p>
                </li>
                <li>
                    <a href="financial_statements.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link bg-blue-50 text-blue-700">
                        <i class="fas fa-file-invoice-dollar w-5 text-center"></i>
                        <span class="text-sm font-medium">All Statements</span>
                    </a>
                </li>
                <li>
                    <a href="balance_sheet.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-balance-scale w-5 text-center"></i>
                        <span class="text-sm font-medium">Balance Sheet</span>
                    </a>
                </li>
                <li>
                    <a href="profit_loss.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-chart-line w-5 text-center"></i>
                        <span class="text-sm font-medium">Profit & Loss</span>
                    </a>
                </li>
                <li>
                    <a href="cash_flow.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-money-bill-wave w-5 text-center"></i>
                        <span class="text-sm font-medium">Cash Flow</span>
                    </a>
                </li>
                <li>
                    <a href="equity_statement.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-hand-holding-usd w-5 text-center"></i>
                        <span class="text-sm font-medium">Equity Statement</span>
                    </a>
                </li>
                <li>
                    <a href="comparative.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-exchange-alt w-5 text-center"></i>
                        <span class="text-sm font-medium">Comparative</span>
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
                    <input type="text" placeholder="Search financial statements..."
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Financial Statements Center</h1>
                        <p class="text-gray-600">Generate, analyze and export all financial statements</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button onclick="showReportWizard()"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-magic mr-2"></i> Statement Wizard
                        </button>
                        <a href="scheduled_statements.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-clock mr-2"></i> Scheduled
                        </a>
                        <a href="favorites.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-star mr-2"></i> Favorites
                        </a>
                    </div>
                </div>

                <!-- Financial Overview Stats -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="stats-card p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Assets</p>
                                <p class="text-2xl font-bold mt-1"><?= formatCurrency($total_assets) ?></p>
                            </div>
                            <i class="fas fa-landmark text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Net Profit</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= formatCurrency($net_profit) ?></p>
                            </div>
                            <i class="fas fa-chart-line text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Net Cash Flow</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= formatCurrency($net_operating_cash) ?></p>
                            </div>
                            <i class="fas fa-money-bill-wave text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Equity</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= formatCurrency($total_equity) ?>
                                </p>
                            </div>
                            <i class="fas fa-hand-holding-usd text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Statement Generator -->
            <div class="param-form p-6 mb-8">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick Statement Generator
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Statement Type</label>
                        <select id="statementType"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="">Select Statement</option>
                            <option value="balance_sheet">Balance Sheet</option>
                            <option value="profit_loss">Profit & Loss</option>
                            <option value="cash_flow">Cash Flow</option>
                            <option value="equity">Equity Statement</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Period</label>
                        <select id="period"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($periods as $period): ?>
                                <option value="<?= $period['value'] ?>" <?= isset($period['selected']) ? 'selected' : '' ?>>
                                    <?= $period['label'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Format</label>
                        <select id="format"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="detailed">Detailed</option>
                            <option value="summary">Summary</option>
                            <option value="comparative">Comparative</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Currency</label>
                        <select id="currency"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="MWK" selected>MWK</option>
                            <option value="USD">USD</option>
                            <option value="EUR">EUR</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button onclick="generateQuickStatement()"
                            class="w-full px-4 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center justify-center">
                            <i class="fas fa-play mr-2"></i> Generate
                        </button>
                    </div>
                </div>
            </div>

            <!-- Financial Statements Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-file-invoice-dollar mr-2 text-blue-600"></i> Core Financial Statements
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-12">
                <?php foreach ($financialStatements as $statement): ?>
                    <div class="statement-box p-6 group cursor-pointer"
                        style="--box-gradient: <?= htmlspecialchars($statement['color']) ?>"
                        onclick="window.location.href='<?= htmlspecialchars($statement['link']) ?>'">

                        <!-- Statement Header -->
                        <div class="flex items-start justify-between mb-4">
                            <div class="icon-container" style="background: <?= htmlspecialchars($statement['color']) ?>">
                                <i class="<?= htmlspecialchars($statement['icon']) ?> text-white"></i>
                            </div>
                            <div class="count-badge"
                                style="color: <?= htmlspecialchars(explode(' ', $statement['color'])[0]) ?>">
                                <?= htmlspecialchars($statement['count']) ?>
                            </div>
                        </div>

                        <!-- Statement Content -->
                        <h3 class="text-lg font-semibold text-gray-800 mb-2 group-hover:text-blue-700 transition-colors">
                            <?= htmlspecialchars($statement['title']) ?>
                        </h3>
                        <p class="text-sm text-gray-600 mb-4 leading-relaxed">
                            <?= htmlspecialchars($statement['description']) ?>
                        </p>

                        <!-- Key Metrics -->
                        <div class="space-y-2 mb-4">
                            <?php foreach ($statement['metrics'] as $metric): ?>
                                <div class="metric-item">
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-600"><?= $metric['label'] ?></span>
                                        <span class="text-sm font-medium"><?= $metric['value'] ?></span>
                                    </div>
                                    <div class="mt-1 text-xs <?= 'trend-' . $metric['trend'] ?>">
                                        <i
                                            class="fas fa-arrow-<?= in_array($metric['trend'], ['up', 'improving', 'good']) ? 'up' :
                                                (in_array($metric['trend'], ['down', 'unfavorable']) ? 'down' : 'right') ?> mr-1"></i>
                                        <?= ucfirst($metric['trend']) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Quick Actions -->
                        <div class="flex gap-2 mt-4">
                            <?php foreach ($statement['quick_actions'] as $action): ?>
                                <button
                                    onclick="event.stopPropagation(); handleAction('<?= $statement['id'] ?>', '<?= $action['action'] ?>')"
                                    class="quick-action-btn bg-gray-100 text-gray-700 hover:bg-gray-200">
                                    <i class="fas fa-<?= $action['icon'] ?>"></i>
                                    <?= $action['label'] ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Additional Reports & Tools -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Additional Reports -->
                <div class="col-span-2">
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                            <i class="fas fa-plus-circle text-green-600 mr-2"></i> Additional Financial Reports
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <?php foreach ($additionalReports as $report): ?>
                                <div class="export-option">
                                    <div class="flex items-center mb-3">
                                        <div
                                            class="w-10 h-10 rounded-lg bg-gradient-to-r <?= $report['color'] ?> flex items-center justify-center mr-3">
                                            <i class="<?= $report['icon'] ?> text-white"></i>
                                        </div>
                                        <div>
                                            <p class="font-medium text-gray-800"><?= $report['title'] ?></p>
                                            <p class="text-xs text-gray-500"><?= $report['description'] ?></p>
                                        </div>
                                    </div>
                                    <button
                                        onclick="generateAdditionalReport('<?= strtolower(str_replace(' ', '_', $report['title'])) ?>')"
                                        class="w-full mt-2 px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 text-sm font-medium">
                                        Generate
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick Tools -->
                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-tools text-blue-600 mr-2"></i> Quick Tools
                    </h3>
                    <div class="space-y-3">
                        <button onclick="runFinancialAnalysis()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-purple-500 to-pink-500 flex items-center justify-center mr-3">
                                <i class="fas fa-chart-pie text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Financial Analysis</p>
                                <p class="text-xs text-gray-500">Run comprehensive analysis</p>
                            </div>
                        </button>
                        <button onclick="openStatementBuilder()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-orange-500 to-red-500 flex items-center justify-center mr-3">
                                <i class="fas fa-cogs text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Statement Builder</p>
                                <p class="text-xs text-gray-500">Custom statement creation</p>
                            </div>
                        </button>
                        <button onclick="scheduleAutomaticReports()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-teal-500 to-cyan-500 flex items-center justify-center mr-3">
                                <i class="fas fa-robot text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Auto-Generation</p>
                                <p class="text-xs text-gray-500">Schedule automatic reports</p>
                            </div>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Recent Activity & Export Options -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Recent Activity -->
                <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                    <div class="flex items-center justify-between p-6 border-b">
                        <div class="flex items-center gap-3">
                            <div class="p-2 rounded-lg bg-blue-50">
                                <i class="fas fa-history text-blue-600"></i>
                            </div>
                            <div>
                                <h3 class="font-semibold text-gray-800">Recent Financial Activities</h3>
                                <p class="text-sm text-gray-500">Latest statement generations</p>
                            </div>
                        </div>
                        <a href="activity_log.php" class="text-sm text-blue-600 font-medium hover:text-blue-800">
                            View All <i class="fas fa-arrow-right ml-1"></i>
                        </a>
                    </div>
                    <div class="divide-y">
                        <?php foreach ($recentActivities as $activity): ?>
                            <div class="activity-item">
                                <div class="flex items-center">
                                    <span class="status-indicator status-completed"></span>
                                    <div class="flex-1">
                                        <p class="font-medium text-gray-800"><?= $activity['action'] ?></p>
                                        <p class="text-sm text-gray-500">By <?= $activity['user_name'] ?></p>
                                    </div>
                                    <span class="text-xs text-gray-400"><?= $activity['created_at'] ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Export Options -->
                <div class="bg-white rounded-xl border border-gray-200 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4">Export Options</h3>
                    <div class="grid grid-cols-2 gap-4">
                        <button onclick="exportAllStatements('pdf')"
                            class="p-4 bg-red-50 border border-red-100 rounded-lg hover:bg-red-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-pdf text-red-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">PDF Package</span>
                            <span class="text-xs text-gray-500">All statements</span>
                        </button>
                        <button onclick="exportAllStatements('excel')"
                            class="p-4 bg-green-50 border border-green-100 rounded-lg hover:bg-green-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-excel text-green-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Excel Data</span>
                            <span class="text-xs text-gray-500">Raw data</span>
                        </button>
                        <button onclick="exportAllStatements('print')"
                            class="p-4 bg-gray-50 border border-gray-100 rounded-lg hover:bg-gray-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-print text-gray-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Print Ready</span>
                            <span class="text-xs text-gray-500">Formatted</span>
                        </button>
                        <button onclick="shareAllStatements()"
                            class="p-4 bg-purple-50 border border-purple-100 rounded-lg hover:bg-purple-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-share-alt text-purple-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Share</span>
                            <span class="text-xs text-gray-500">With stakeholders</span>
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Statement Wizard Modal -->
    <div id="statementWizard" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-4xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Financial Statement Wizard</h3>
                <button onclick="hideStatementWizard()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-3 gap-6">
                    <div class="col-span-1">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 1: Select Statements</h4>
                        <div class="space-y-2">
                            <label
                                class="flex items-center p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50">
                                <input type="checkbox" class="mr-3 h-5 w-5 text-blue-600" checked>
                                <div>
                                    <p class="font-medium">Balance Sheet</p>
                                    <p class="text-xs text-gray-500">Assets, Liabilities, Equity</p>
                                </div>
                            </label>
                            <label
                                class="flex items-center p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50">
                                <input type="checkbox" class="mr-3 h-5 w-5 text-blue-600" checked>
                                <div>
                                    <p class="font-medium">Profit & Loss</p>
                                    <p class="text-xs text-gray-500">Revenue, Expenses, Profit</p>
                                </div>
                            </label>
                            <label
                                class="flex items-center p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50">
                                <input type="checkbox" class="mr-3 h-5 w-5 text-blue-600">
                                <div>
                                    <p class="font-medium">Cash Flow</p>
                                    <p class="text-xs text-gray-500">Cash movements</p>
                                </div>
                            </label>
                        </div>
                    </div>
                    <div class="col-span-2">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 2: Configure Options</h4>
                        <div class="space-y-4" id="wizardOptions">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Period</label>
                                    <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                        <option>Current Month</option>
                                        <option>Last Month</option>
                                        <option>This Quarter</option>
                                        <option>This Year</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Format</label>
                                    <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                        <option>Detailed</option>
                                        <option>Summary</option>
                                        <option>Comparative</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="flex items-center">
                                    <input type="checkbox" class="mr-2 h-5 w-5 text-blue-600" checked>
                                    <span class="text-sm text-gray-700">Include notes and disclosures</span>
                                </label>
                            </div>
                            <div>
                                <label class="flex items-center">
                                    <input type="checkbox" class="mr-2 h-5 w-5 text-blue-600">
                                    <span class="text-sm text-gray-700">Generate executive summary</span>
                                </label>
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <button onclick="hideStatementWizard()"
                                class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                Cancel
                            </button>
                            <button onclick="generateWizardStatements()"
                                class="px-6 py-2 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90">
                                Generate Statements
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Profile Menu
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

        // Statement Wizard
        function showStatementWizard() {
            document.getElementById('statementWizard').classList.remove('hidden');
        }

        function hideStatementWizard() {
            document.getElementById('statementWizard').classList.add('hidden');
        }

        function generateWizardStatements() {
            alert('Generating financial statements with selected options...');
            hideStatementWizard();
        }

        // Quick Statement Generator
        function generateQuickStatement() {
            const statementType = document.getElementById('statementType').value;
            const period = document.getElementById('period').value;
            const format = document.getElementById('format').value;
            const currency = document.getElementById('currency').value;

            if (!statementType) {
                alert('Please select a statement type');
                return;
            }

            const statementNames = {
                'balance_sheet': 'Balance Sheet',
                'profit_loss': 'Profit & Loss Statement',
                'cash_flow': 'Cash Flow Statement',
                'equity': 'Statement of Changes in Equity'
            };

            alert(`Generating ${statementNames[statementType]} for ${period} in ${format} format (${currency})...`);
        }

        // Handle Action Buttons
        function handleAction(statementId, action) {
            const statementNames = {
                'balance_sheet': 'Balance Sheet',
                'profit_loss': 'Profit & Loss Statement',
                'cash_flow': 'Cash Flow Statement',
                'equity_statement': 'Equity Statement',
                'comparative_statements': 'Comparative Statements',
                'consolidated': 'Consolidated Statements',
                'budget_vs_actual': 'Budget vs Actual',
                'financial_ratios': 'Financial Ratios'
            };

            switch (action) {
                case 'view':
                    window.location.href = `${statementId}.php`;
                    break;
                case 'export':
                    alert(`Exporting ${statementNames[statementId]}...`);
                    break;
                case 'compare':
                    alert(`Opening comparison for ${statementNames[statementId]}...`);
                    break;
                case 'analyze':
                    alert(`Analyzing ${statementNames[statementId]}...`);
                    break;
                case 'forecast':
                    alert(`Generating forecast for ${statementNames[statementId]}...`);
                    break;
                case 'history':
                    alert(`Showing history for ${statementNames[statementId]}...`);
                    break;
                case 'chart':
                    alert(`Generating chart for ${statementNames[statementId]}...`);
                    break;
                case 'drilldown':
                    alert(`Drilling down into ${statementNames[statementId]}...`);
                    break;
                case 'adjust':
                    alert(`Adjusting ${statementNames[statementId]}...`);
                    break;
                case 'calculate':
                    alert(`Calculating ratios for ${statementNames[statementId]}...`);
                    break;
                case 'benchmark':
                    alert(`Benchmarking ${statementNames[statementId]}...`);
                    break;
            }
        }

        // Additional Reports
        function generateAdditionalReport(reportType) {
            alert(`Generating ${reportType.replace('_', ' ')} report...`);
        }

        // Quick Tools
        function runFinancialAnalysis() {
            alert('Running comprehensive financial analysis...');
        }

        function openStatementBuilder() {
            alert('Opening custom statement builder...');
        }

        function scheduleAutomaticReports() {
            alert('Opening automatic report scheduling...');
        }

        // Export Functions
        function exportAllStatements(format) {
            alert(`Exporting all financial statements as ${format.toUpperCase()} package...`);
        }

        function shareAllStatements() {
            alert('Sharing all financial statements with stakeholders...');
        }

        // Set default dates
        document.addEventListener('DOMContentLoaded', function () {
            const today = new Date();
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);

            // Set default period to current month
            document.getElementById('period').value = 'current_month';
        });

        // Search functionality
        document.querySelector('input[type="text"]').addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                const searchTerm = this.value.trim();
                if (searchTerm) {
                    alert(`Searching financial statements for: ${searchTerm}`);
                    // In real app, filter the statement boxes
                }
            }
        });

        // Auto-refresh notification
        setTimeout(() => {
            if (Math.random() > 0.5) { // 50% chance to show notification
                const notification = document.createElement('div');
                notification.className = 'fixed bottom-4 right-4 bg-blue-500 text-white px-4 py-2 rounded-lg shadow-lg flex items-center animate-pulse';
                notification.innerHTML = `
                    <i class="fas fa-sync-alt mr-2"></i>
                    <span>Financial data updated - Refresh to see latest</span>
                `;
                document.body.appendChild(notification);

                setTimeout(() => {
                    notification.remove();
                }, 5000);
            }
        }, 10000);
    </script>
</body>

</html>