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

// Include database connection
require_once '../../includes/db_connect.php';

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

// Report Categories with actual links
$reportCategories = [
    [
        "title" => "Financial Statements",
        "description" => "Core financial reports including Balance Sheet, P&L, Cash Flow",
        "link" => "financial/financial_statements.php",
        "icon" => "fas fa-file-invoice-dollar",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => "4",
        "reports" => [
            ["name" => "Balance Sheet", "description" => "Statement of financial position"],
            ["name" => "Profit & Loss", "description" => "Income statement"],
            ["name" => "Cash Flow Statement", "description" => "Cash movement analysis"],
            ["name" => "Statement of Changes in Equity", "description" => "Equity movements"]
        ]
    ],
    [
        "title" => "General Ledger",
        "description" => "Account-level transparency and journal reports",
        "link" => "general_ledger/general_ledger_reports.php",
        "icon" => "fas fa-book",
        "color" => "linear-gradient(135deg, #f093fb 0%, #f5576c 100%)",
        "count" => "6",
        "reports" => [
            ["name" => "Trial Balance", "description" => "Debit/credit balances"],
            ["name" => "General Ledger Detail", "description" => "Transaction details"],
            ["name" => "General Journal Report", "description" => "Journal entries"],
            ["name" => "Account Summary", "description" => "Opening/closing balances"],
            ["name" => "Chart of Accounts", "description" => "Account hierarchy"],
            ["name" => "Journal Voucher", "description" => "Journal voucher details"]
        ]
    ],
    [
        "title" => "Accounts Receivable",
        "description" => "Customer invoices, aging, and collection reports",
        "link" => "ar_reports/ar_reports.php",
        "icon" => "fas fa-hand-holding-usd",
        "color" => "linear-gradient(135deg, #4facfe 0%, #00f2fe 100%)",
        "count" => "8",
        "reports" => [
            ["name" => "AR Aging Report", "description" => "Outstanding customer balances"],
            ["name" => "Customer Statement", "description" => "Customer account activity"],
            ["name" => "Invoice Register", "description" => "All issued invoices"],
            ["name" => "Collections Report", "description" => "Overdue invoices"],
            ["name" => "Credit Notes Report", "description" => "Issued credit notes"],
            ["name" => "Customer Balance Summary", "description" => "Customer balances"],
            ["name" => "Revenue by Customer", "description" => "Sales by customer"],
            ["name" => "Receipts Register", "description" => "All customer payments"]
        ]
    ],
    [
        "title" => "Accounts Payable",
        "description" => "Vendor bills, aging, and payment reports",
        "link" => "ap_reports/ap_reports.php",
        "icon" => "fas fa-file-invoice",
        "color" => "linear-gradient(135deg, #43e97b 0%, #38f9d7 100%)",
        "count" => "7",
        "reports" => [
            ["name" => "AP Aging Report", "description" => "Outstanding vendor balances"],
            ["name" => "Vendor Statement", "description" => "Vendor account activity"],
            ["name" => "Bills Register", "description" => "All received bills"],
            ["name" => "Payment History", "description" => "Vendor payments"],
            ["name" => "Vendor Credit Notes", "description" => "Received credit notes"],
            ["name" => "Outstanding Payments", "description" => "Pending payments"],
            ["name" => "Expense Analysis", "description" => "Expenses by vendor/category"]
        ]
    ],
    [
        "title" => "Banking & Cash",
        "description" => "Bank reconciliation and cash position reports",
        "link" => "banking_reports/banking_reports.php",
        "icon" => "fas fa-university",
        "color" => "linear-gradient(135deg, #fa709a 0%, #fee140 100%)",
        "count" => "6",
        "reports" => [
            ["name" => "Bank Ledger", "description" => "Bank account transactions"],
            ["name" => "Cash Book", "description" => "Cash receipts & payments"],
            ["name" => "Bank Reconciliation", "description" => "Reconciliation statement"],
            ["name" => "Outstanding Cheques", "description" => "Uncleared cheques"],
            ["name" => "Deposits in Transit", "description" => "Uncleared deposits"],
            ["name" => "Cash Position Summary", "description" => "Overall cash position"]
        ]
    ],
    [
        "title" => "Tax Reports",
        "description" => "VAT, GST, withholding tax and compliance reports",
        "link" => "tax_reports/tax_reports.php",
        "icon" => "fas fa-receipt",
        "color" => "linear-gradient(135deg, #30cfd0 0%, #330867 100%)",
        "count" => "5",
        "reports" => [
            ["name" => "VAT/GST Report", "description" => "Sales & purchase tax"],
            ["name" => "Tax Summary by Rate", "description" => "Tax by rate category"],
            ["name" => "Withholding Tax Report", "description" => "Withholding tax details"],
            ["name" => "Tax Liability Report", "description" => "Tax payable/receivable"],
            ["name" => "Tax Audit File", "description" => "Standard audit file"]
        ]
    ],
    [
        "title" => "Inventory & Cost",
        "description" => "Stock valuation and cost analysis reports",
        "link" => "inventory_reports/inventory_reports.php",
        "icon" => "fas fa-boxes",
        "color" => "linear-gradient(135deg, #a8edea 0%, #fed6e3 100%)",
        "count" => "5",
        "reports" => [
            ["name" => "Inventory Valuation", "description" => "Stock valuation methods"],
            ["name" => "Stock Movement Report", "description" => "Inventory movements"],
            ["name" => "Inventory Aging", "description" => "Stock aging analysis"],
            ["name" => "Cost of Goods Sold", "description" => "COGS analysis"],
            ["name" => "Stock Reorder Report", "description" => "Reorder levels"]
        ]
    ],
    [
        "title" => "Fixed Assets",
        "description" => "Asset register, depreciation, and capital expenditure",
        "link" => "assets_reports.php",
        "icon" => "fas fa-building",
        "color" => "linear-gradient(135deg, #ff9a9e 0%, #fad0c4 100%)",
        "count" => "5",
        "reports" => [
            ["name" => "Asset Register", "description" => "Complete asset listing"],
            ["name" => "Depreciation Schedule", "description" => "Depreciation details"],
            ["name" => "Asset Disposal Report", "description" => "Disposed assets"],
            ["name" => "Net Book Value Report", "description" => "Asset values"],
            ["name" => "Capital Expenditure", "description" => "Capex analysis"]
        ]
    ],
    [
        "title" => "Payroll Reports",
        "description" => "Employee earnings, deductions, and statutory reports",
        "link" => "payroll_reports.php",
        "icon" => "fas fa-users",
        "color" => "linear-gradient(135deg, #a1c4fd 0%, #c2e9fb 100%)",
        "count" => "6",
        "reports" => [
            ["name" => "Payroll Summary", "description" => "Payroll overview"],
            ["name" => "Payslip Register", "description" => "All payslips"],
            ["name" => "Employee Earnings", "description" => "Earnings by employee"],
            ["name" => "Payroll Deductions", "description" => "Deductions analysis"],
            ["name" => "Statutory Reports", "description" => "Tax, pension, social security"],
            ["name" => "Leave Accruals", "description" => "Leave balances"]
        ]
    ],
    [
        "title" => "Management Reports",
        "description" => "Analytical and decision-making reports",
        "link" => "management_reports.php",
        "icon" => "fas fa-chart-line",
        "color" => "linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%)",
        "count" => "8",
        "reports" => [
            ["name" => "Budget vs Actual", "description" => "Variance analysis"],
            ["name" => "Forecast vs Actual", "description" => "Forecast comparison"],
            ["name" => "Departmental P&L", "description" => "Profit by department"],
            ["name" => "Project Profitability", "description" => "Project performance"],
            ["name" => "Cost Center Performance", "description" => "Cost center analysis"],
            ["name" => "Revenue by Product", "description" => "Sales by product/service"],
            ["name" => "Expense Analysis", "description" => "Detailed expense review"],
            ["name" => "KPI Dashboard", "description" => "Key performance indicators"]
        ]
    ],
    [
        "title" => "Audit & Compliance",
        "description" => "Audit trail, change logs, and compliance reports",
        "link" => "audit_reports.php",
        "icon" => "fas fa-shield-alt",
        "color" => "linear-gradient(135deg, #ff9a9e 0%, #fecfef 100%)",
        "count" => "5",
        "reports" => [
            ["name" => "Audit Trail Report", "description" => "Complete audit trail"],
            ["name" => "Change Log Report", "description" => "System changes"],
            ["name" => "Deleted Transactions", "description" => "Deleted/reversed entries"],
            ["name" => "Period Close Report", "description" => "Period closing details"],
            ["name" => "User Activity Report", "description" => "User actions log"]
        ]
    ]
];

// Get report statistics from database
try {
    // Total reports count
    $total_reports = 67; // Sum of all reports in categories
    
    // Get recent report runs
    $recent_stmt = $conn->prepare("SELECT COUNT(*) as total FROM report_logs WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $recent_stmt->bind_param("i", $user_id);
    $recent_stmt->execute();
    $recent_result = $recent_stmt->get_result();
    $recent_data = $recent_result->fetch_assoc();
    $recent_runs = $recent_data['total'] ?? 12;
    
    // Get scheduled reports
    $scheduled_stmt = $conn->prepare("SELECT COUNT(*) as total FROM scheduled_reports WHERE status = 'Active'");
    $scheduled_stmt->execute();
    $scheduled_result = $scheduled_stmt->get_result();
    $scheduled_data = $scheduled_result->fetch_assoc();
    $scheduled_reports = $scheduled_data['total'] ?? 8;
    
    // Get favorite reports
    $fav_stmt = $conn->prepare("SELECT COUNT(*) as total FROM user_favorites WHERE user_id = ? AND favorite_type = 'report'");
    $fav_stmt->bind_param("i", $user_id);
    $fav_stmt->execute();
    $fav_result = $fav_stmt->get_result();
    $fav_data = $fav_result->fetch_assoc();
    $favorite_reports = $fav_data['total'] ?? 5;

} catch (Exception $e) {
    error_log("Report Statistics error: " . $e->getMessage());
    $total_reports = 67;
    $recent_runs = 12;
    $scheduled_reports = 8;
    $favorite_reports = 5;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accounting Reports - AccuFlow</title>
    
    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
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
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M20 20 L100 20 L100 100 L20 100 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='25' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Cpath d='M30 30 L90 90 M90 30 L30 90' stroke='%23f59e0b' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Financial Icons */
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
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) { top: 5%; left: 8%; animation-delay: 0s; color: #667eea; font-size: 3rem; }
        .floating-icon:nth-child(2) { top: 15%; right: 12%; animation-delay: -3s; color: #10b981; font-size: 2.8rem; }
        .floating-icon:nth-child(3) { bottom: 25%; left: 10%; animation-delay: -5s; color: #f59e0b; font-size: 3.2rem; }
        .floating-icon:nth-child(4) { top: 35%; right: 15%; animation-delay: -7s; color: #ef4444; font-size: 2.6rem; }
        .floating-icon:nth-child(5) { bottom: 15%; right: 8%; animation-delay: -9s; color: #8b5cf6; font-size: 3rem; }

        /* Financial-themed SVG patterns */
        .finance-pattern {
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
            background-image: url("data:image/svg+xml,%3Csvg width='250' height='250' viewBox='0 0 250 250' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M50 50 H200 V200 H50 Z' fill='none' stroke='%23667eea' stroke-width='3'/%3E%3Cline x1='50' y1='125' x2='200' y2='125' stroke='%2310b981' stroke-width='3'/%3E%3Cline x1='125' y1='50' x2='125' y2='200' stroke='%23f59e0b' stroke-width='3'/%3E%3Ccircle cx='125' cy='125' r='40' fill='none' stroke='%238b5cf6' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(20deg);
        }

        .pattern-2 {
            bottom: 50px;
            left: 50px;
            width: 350px;
            height: 350px;
            background-image: url("data:image/svg+xml,%3Csvg width='200' height='200' viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M30 100 Q100 30 170 100 T100 170 Q30 100 30 100' fill='none' stroke='%233b82f6' stroke-width='3'/%3E%3Ccircle cx='100' cy='100' r='30' fill='none' stroke='%2310b981' stroke-width='3'/%3E%3Cpath d='M70 100 L130 100 M100 70 L100 130' stroke='%23ef4444' stroke-width='3'/%3E%3C/svg%3E");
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

        /* Floating dots pattern */
        .dots-pattern {
            position: fixed;
            width: 100%;
            height: 100%;
            background-image: 
                radial-gradient(rgba(102, 126, 234, 0.15) 2px, transparent 2px),
                radial-gradient(rgba(16, 185, 129, 0.1) 1.5px, transparent 1.5px);
            background-size: 40px 40px, 25px 25px;
            background-position: 0 0, 20px 20px;
            z-index: -1;
        }

        /* Geometric shapes */
        .geometric-shape {
            position: fixed;
            border-radius: 25px;
            opacity: 0.1;
            z-index: -1;
            filter: blur(1px);
        }

        .shape-1 {
            width: 250px;
            height: 250px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            top: 5%;
            right: 10%;
            transform: rotate(45deg);
            animation: pulse 8s infinite alternate;
        }

        .shape-2 {
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #10b981, #3b82f6);
            bottom: 15%;
            left: 8%;
            transform: rotate(30deg);
            border-radius: 40% 60% 60% 40% / 60% 30% 70% 40%;
            animation: pulse 10s infinite alternate-reverse;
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

        @keyframes pulse {
            0% {
                opacity: 0.08;
                transform: scale(1) rotate(var(--rotation, 45deg));
            }
            50% {
                opacity: 0.12;
                transform: scale(1.05) rotate(var(--rotation, 45deg));
            }
            100% {
                opacity: 0.08;
                transform: scale(1) rotate(var(--rotation, 45deg));
            }
        }

        /* Report card styling */
        .report-card {
            position: relative;
            overflow: hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border-left: 4px solid transparent;
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
        }

        .report-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.15);
            border-left-color: var(--card-color);
        }

        .report-card::before {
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

        .report-card:hover::before {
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

        /* Report list styling */
        .report-item {
            transition: all 0.2s ease;
            border-left: 3px solid transparent;
        }

        .report-item:hover {
            background-color: #f8fafc;
            border-left-color: #667eea;
            transform: translateX(4px);
        }

        /* Parameter form styling */
        .param-form {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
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
                    <a href="../human_resource/human_resource.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'human_resource' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-users w-5 text-center"></i>
                        <span class="text-sm font-medium">Human Resources</span>
                    </a>
                </li>
                <li>
                    <a href="../accounting/chart_of_accounts.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'chart_of_accounts' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-book w-5 text-center"></i>
                        <span class="text-sm font-medium">Chart of Accounts</span>
                    </a>
                </li>
                <li>
                    <a href="../accounting/general_ledger.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'general-ledger' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-file-invoice-dollar w-5 text-center"></i>
                        <span class="text-sm font-medium">General Ledger</span>
                    </a>
                </li>
                <li>
                    <a href="../accounts_receivable/accounts_receivable.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'accounts-receivable' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-hand-holding-usd w-5 text-center"></i>
                        <span class="text-sm font-medium">Accounts Receivable</span>
                    </a>
                </li>
                <li>
                    <a href="../accounts_payable/accounts_payable.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'accounts-payable' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-file-invoice w-5 text-center"></i>
                        <span class="text-sm font-medium">Accounts Payable</span>
                    </a>
                </li>
                <li>
                    <a href="../banking/banking.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'banking' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-university w-5 text-center"></i>
                        <span class="text-sm font-medium">Banking</span>
                    </a>
                </li>
                <li>
                    <a href="../customers/customers.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'customers' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-user-tie w-5 text-center"></i>
                        <span class="text-sm font-medium">Customers</span>
                    </a>
                </li>
                <li>
                    <a href="../vendors/vendors.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'vendors' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-building w-5 text-center"></i>
                        <span class="text-sm font-medium">Vendors</span>
                    </a>
                </li>
                <li>
                    <a href="reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link active">
                        <i class="fas fa-chart-bar w-5 text-center"></i>
                        <span class="text-sm font-medium">Reports</span>
                    </a>
                </li>
                <li>
                    <a href="../settings/settings.php"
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
                    <input type="text" placeholder="Search reports..."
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
            <!-- Background Elements -->
            <div class="floating-icons">
                <i class="floating-icon fas fa-chart-bar" title="Analytics"></i>
                <i class="floating-icon fas fa-file-invoice-dollar" title="Finance"></i>
                <i class="floating-icon fas fa-balance-scale" title="Balance"></i>
                <i class="floating-icon fas fa-calculator" title="Calculation"></i>
                <i class="floating-icon fas fa-chart-line" title="Trends"></i>
            </div>
            
            <div class="finance-pattern pattern-1"></div>
            <div class="finance-pattern pattern-2"></div>
            
            <div class="grid-lines"></div>
            <div class="dots-pattern"></div>
            
            <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
            <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>

            <!-- Header Section -->
            <div class="mb-8">
                <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Accounting Reports Center</h1>
                        <p class="text-gray-600">Comprehensive financial reporting and analytics</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button onclick="showReportWizard()"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-magic mr-2"></i> Report Wizard
                        </button>
                        <a href="scheduled_reports.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-clock mr-2"></i> Scheduled Reports
                        </a>
                        <a href="favorites.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-star mr-2"></i> Favorites
                        </a>
                    </div>
                </div>

                <!-- Reports Statistics -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="stats-card p-6 rounded-xl">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Reports</p>
                                <p class="text-2xl font-bold mt-1"><?= $total_reports ?></p>
                            </div>
                            <i class="fas fa-chart-bar text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Recent Runs</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $recent_runs ?></p>
                            </div>
                            <i class="fas fa-history text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Scheduled</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $scheduled_reports ?></p>
                            </div>
                            <i class="fas fa-clock text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Favorites</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $favorite_reports ?></p>
                            </div>
                            <i class="fas fa-star text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Reports Form -->
            <div class="param-form rounded-2xl p-6 mb-8">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick Report Generator
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Report Type</label>
                        <select id="quickReportType" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="">Select Report</option>
                            <option value="trial_balance">Trial Balance</option>
                            <option value="balance_sheet">Balance Sheet</option>
                            <option value="profit_loss">Profit & Loss</option>
                            <option value="ar_aging">AR Aging</option>
                            <option value="ap_aging">AP Aging</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">From Date</label>
                        <input type="date" id="fromDate" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">To Date</label>
                        <input type="date" id="toDate" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div class="flex items-end">
                        <button onclick="generateQuickReport()"
                            class="w-full px-4 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center justify-center">
                            <i class="fas fa-play mr-2"></i> Generate
                        </button>
                    </div>
                </div>
            </div>

            <!-- Report Categories Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-folder-tree mr-2 text-blue-600"></i> Report Categories
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-12">
                <?php foreach ($reportCategories as $category): ?>
                    <div class="report-card rounded-xl border border-gray-200 p-6 group cursor-pointer"
                        style="--card-gradient: <?= htmlspecialchars($category['color']) ?>; --card-color: <?= htmlspecialchars(explode(' ', $category['color'])[0]) ?>"
                        onclick="window.location.href='<?= htmlspecialchars($category['link']) ?>'">

                        <!-- Category Header -->
                        <div class="flex items-start justify-between mb-4">
                            <div class="icon-container" style="background: <?= htmlspecialchars($category['color']) ?>">
                                <i class="<?= htmlspecialchars($category['icon']) ?> text-white"></i>
                            </div>
                            <div class="count-badge" style="color: <?= htmlspecialchars(explode(' ', $category['color'])[0]) ?>">
                                <?= htmlspecialchars($category['count']) ?> reports
                            </div>
                        </div>

                        <!-- Category Content -->
                        <h3 class="text-lg font-semibold text-gray-800 mb-2 group-hover:text-blue-700 transition-colors">
                            <?= htmlspecialchars($category['title']) ?>
                        </h3>
                        <p class="text-sm text-gray-600 mb-4 leading-relaxed">
                            <?= htmlspecialchars($category['description']) ?>
                        </p>

                        <!-- Report List Preview -->
                        <div class="space-y-2 mb-4">
                            <?php foreach (array_slice($category['reports'], 0, 3) as $report): ?>
                                <div class="flex items-center text-sm text-gray-600">
                                    <i class="fas fa-file-alt text-gray-400 mr-2 text-xs"></i>
                                    <span><?= htmlspecialchars($report['name']) ?></span>
                                </div>
                            <?php endforeach; ?>
                            <?php if (count($category['reports']) > 3): ?>
                                <div class="text-xs text-gray-500">
                                    +<?= count($category['reports']) - 3 ?> more reports...
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Action Button -->
                        <div class="flex items-center text-blue-600 font-medium text-sm group-hover:text-blue-700 mt-4">
                            <span>View Category</span>
                            <i class="fas fa-arrow-right ml-2 transform group-hover:translate-x-1 transition-transform"></i>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Popular Reports Section -->
            <div class="mb-8">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-fire mr-2 text-orange-600"></i> Most Popular Reports
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php 
                    $popularReports = [
                        ["name" => "Trial Balance", "category" => "General Ledger", "runs" => "1,245", "icon" => "fas fa-balance-scale", "color" => "from-blue-500 to-blue-600"],
                        ["name" => "Profit & Loss", "category" => "Financial Statements", "runs" => "987", "icon" => "fas fa-chart-line", "color" => "from-green-500 to-green-600"],
                        ["name" => "AR Aging Report", "category" => "Accounts Receivable", "runs" => "856", "icon" => "fas fa-hand-holding-usd", "color" => "from-purple-500 to-purple-600"],
                    ];
                    ?>
                    <?php foreach ($popularReports as $report): ?>
                        <div class="quick-action-btn bg-white p-6 rounded-lg border border-gray-200 flex items-center hover:shadow-md transition-shadow">
                            <div class="w-12 h-12 rounded-lg bg-gradient-to-r <?= $report['color'] ?> flex items-center justify-center mr-4">
                                <i class="<?= $report['icon'] ?> text-white text-lg"></i>
                            </div>
                            <div class="flex-1">
                                <p class="font-medium text-gray-800"><?= $report['name'] ?></p>
                                <p class="text-sm text-gray-500"><?= $report['category'] ?></p>
                            </div>
                            <div class="text-right">
                                <p class="text-sm font-medium text-gray-800"><?= $report['runs'] ?></p>
                                <p class="text-xs text-gray-500">runs</p>
                            </div>
                            <button onclick="runReport('<?= strtolower(str_replace(' ', '_', $report['name'])) ?>')" class="ml-4 p-2 text-blue-600 hover:bg-blue-50 rounded-lg">
                                <i class="fas fa-play"></i>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Recent Reports Section -->
            <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                <div class="flex items-center justify-between p-6 border-b">
                    <div class="flex items-center gap-3">
                        <div class="p-2 rounded-lg bg-blue-50">
                            <i class="fas fa-history text-blue-600"></i>
                        </div>
                        <div>
                            <h3 class="font-semibold text-gray-800">Recently Generated Reports</h3>
                            <p class="text-sm text-gray-500">Your recent report activities</p>
                        </div>
                    </div>
                    <a href="report_history.php" class="text-sm text-blue-600 font-medium hover:text-blue-800">
                        View All <i class="fas fa-arrow-right ml-1"></i>
                    </a>
                </div>
                <div class="divide-y">
                    <?php
                    $recentActivities = [
                        ["report" => "Trial Balance", "date" => "2024-01-15", "time" => "10:30 AM", "format" => "PDF", "size" => "2.4 MB"],
                        ["report" => "AR Aging Report", "date" => "2024-01-14", "time" => "3:45 PM", "format" => "Excel", "size" => "1.8 MB"],
                        ["report" => "Profit & Loss", "date" => "2024-01-14", "time" => "9:15 AM", "format" => "PDF", "size" => "1.2 MB"],
                        ["report" => "Bank Reconciliation", "date" => "2024-01-13", "time" => "4:20 PM", "format" => "Excel", "size" => "3.1 MB"]
                    ];
                    
                    $reportIcons = [
                        "Trial Balance" => ["icon" => "fas fa-balance-scale", "color" => "text-blue-600 bg-blue-50"],
                        "Profit & Loss" => ["icon" => "fas fa-chart-line", "color" => "text-green-600 bg-green-50"],
                        "AR Aging Report" => ["icon" => "fas fa-hand-holding-usd", "color" => "text-purple-600 bg-purple-50"],
                        "Bank Reconciliation" => ["icon" => "fas fa-university", "color" => "text-yellow-600 bg-yellow-50"],
                        "default" => ["icon" => "fas fa-file-alt", "color" => "text-gray-600 bg-gray-50"]
                    ];
                    ?>
                    <?php foreach ($recentActivities as $activity): 
                        $icon_data = $reportIcons[$activity['report']] ?? $reportIcons['default'];
                    ?>
                        <div class="p-4 hover:bg-gray-50">
                            <div class="flex items-center">
                                <div class="p-2 rounded-lg <?= $icon_data['color'] ?> mr-3">
                                    <i class="<?= $icon_data['icon'] ?>"></i>
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between items-center">
                                        <div>
                                            <p class="font-medium text-gray-800"><?= $activity['report'] ?></p>
                                            <p class="text-sm text-gray-500"><?= $activity['date'] ?> at <?= $activity['time'] ?></p>
                                        </div>
                                        <div class="flex items-center gap-4">
                                            <span class="text-sm text-gray-600"><?= $activity['format'] ?></span>
                                            <span class="text-sm text-gray-500"><?= $activity['size'] ?></span>
                                            <div class="flex gap-2">
                                                <button class="p-1.5 text-blue-600 hover:bg-blue-50 rounded">
                                                    <i class="fas fa-redo"></i>
                                                </button>
                                                <button class="p-1.5 text-green-600 hover:bg-green-50 rounded">
                                                    <i class="fas fa-download"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Export Options Footer -->
            <div class="mt-8 bg-gradient-to-r from-gray-50 to-gray-100 rounded-xl border border-gray-200 p-6">
                <h3 class="font-semibold text-gray-800 mb-4">Export & Share Options</h3>
                <div class="flex flex-wrap gap-4">
                    <button class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 flex items-center">
                        <i class="fas fa-file-pdf text-red-600 mr-2"></i> PDF
                    </button>
                    <button class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 flex items-center">
                        <i class="fas fa-file-excel text-green-600 mr-2"></i> Excel
                    </button>
                    <button class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 flex items-center">
                        <i class="fas fa-file-csv text-blue-600 mr-2"></i> CSV
                    </button>
                    <button class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 flex items-center">
                        <i class="fas fa-print text-gray-600 mr-2"></i> Print
                    </button>
                    <button class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 flex items-center">
                        <i class="fas fa-share-alt text-purple-600 mr-2"></i> Share
                    </button>
                    <button class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 flex items-center">
                        <i class="fas fa-envelope text-yellow-600 mr-2"></i> Email
                    </button>
                </div>
            </div>
        </main>
    </div>

    <!-- Report Wizard Modal -->
    <div id="reportWizard" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-4xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Report Wizard</h3>
                <button onclick="hideReportWizard()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-3 gap-6">
                    <div class="col-span-1">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 1: Select Report</h4>
                        <div class="space-y-2">
                            <div class="report-item p-3 rounded-lg cursor-pointer" onclick="selectWizardReport('balance_sheet')">
                                <p class="font-medium">Balance Sheet</p>
                                <p class="text-sm text-gray-500">Financial position</p>
                            </div>
                            <div class="report-item p-3 rounded-lg cursor-pointer" onclick="selectWizardReport('profit_loss')">
                                <p class="font-medium">Profit & Loss</p>
                                <p class="text-sm text-gray-500">Income statement</p>
                            </div>
                            <div class="report-item p-3 rounded-lg cursor-pointer" onclick="selectWizardReport('trial_balance')">
                                <p class="font-medium">Trial Balance</p>
                                <p class="text-sm text-gray-500">Account balances</p>
                            </div>
                            <div class="report-item p-3 rounded-lg cursor-pointer" onclick="selectWizardReport('cash_flow')">
                                <p class="font-medium">Cash Flow</p>
                                <p class="text-sm text-gray-500">Cash movements</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-span-2">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 2: Configure Parameters</h4>
                        <div id="wizardParams" class="space-y-4">
                            <!-- Parameters will be loaded here -->
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <button onclick="hideReportWizard()" class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                Cancel
                            </button>
                            <button onclick="generateWizardReport()" class="px-6 py-2 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90">
                                Generate Report
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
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

        // Report functionality
        function showReportWizard() {
            document.getElementById('reportWizard').classList.remove('hidden');
        }

        function hideReportWizard() {
            document.getElementById('reportWizard').classList.add('hidden');
        }

        function selectWizardReport(reportType) {
            const paramsDiv = document.getElementById('wizardParams');
            let html = '';
            
            switch(reportType) {
                case 'balance_sheet':
                    html = `
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">As of Date</label>
                                <input type="date" id="bsDate" class="w-full border border-gray-300 rounded-lg px-3 py-2" value="${new Date().toISOString().split('T')[0]}">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Format</label>
                                <select id="bsFormat" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option value="detailed">Detailed</option>
                                    <option value="summary">Summary</option>
                                    <option value="comparative">Comparative</option>
                                </select>
                            </div>
                            <div class="col-span-2">
                                <label class="flex items-center">
                                    <input type="checkbox" id="bsIncludeNotes" class="mr-2">
                                    <span class="text-sm text-gray-700">Include Notes to Financial Statements</span>
                                </label>
                            </div>
                        </div>
                    `;
                    break;
                case 'profit_loss':
                    html = `
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">From Date</label>
                                <input type="date" id="plFrom" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">To Date</label>
                                <input type="date" id="plTo" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            </div>
                            <div class="col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-2">Comparison</label>
                                <select id="plComparison" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option value="none">No Comparison</option>
                                    <option value="previous_period">Previous Period</option>
                                    <option value="previous_year">Previous Year</option>
                                    <option value="budget">Budget vs Actual</option>
                                </select>
                            </div>
                        </div>
                    `;
                    break;
            }
            
            paramsDiv.innerHTML = html;
            
            // Set default dates for P&L
            if (reportType === 'profit_loss') {
                const today = new Date();
                const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
                document.getElementById('plFrom').value = firstDay.toISOString().split('T')[0];
                document.getElementById('plTo').value = today.toISOString().split('T')[0];
            }
        }

        function generateWizardReport() {
            // In a real app, this would submit the form and generate the report
            alert('Report generation started. This would redirect to the report viewer.');
            hideReportWizard();
        }

        function generateQuickReport() {
            const reportType = document.getElementById('quickReportType').value;
            const fromDate = document.getElementById('fromDate').value;
            const toDate = document.getElementById('toDate').value;
            
            if (!reportType) {
                alert('Please select a report type');
                return;
            }
            
            if (!fromDate || !toDate) {
                alert('Please select date range');
                return;
            }
            
            // In a real app, this would submit the form
            console.log('Generating report:', { reportType, fromDate, toDate });
            alert(`Generating ${reportType} report for ${fromDate} to ${toDate}`);
        }

        function runReport(reportName) {
            alert(`Running ${reportName} report...`);
            // In a real app, this would navigate to the report generation page
        }

        // Set default dates for quick report
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date();
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
            
            document.getElementById('fromDate').value = firstDay.toISOString().split('T')[0];
            document.getElementById('toDate').value = today.toISOString().split('T')[0];
            
            // Set max date to today
            document.getElementById('toDate').max = today.toISOString().split('T')[0];
            document.getElementById('fromDate').max = today.toISOString().split('T')[0];
        });

        // Search functionality
        document.querySelector('input[type="text"]').addEventListener('keyup', function(e) {
            if (e.key === 'Enter') {
                const searchTerm = this.value.trim();
                if (searchTerm) {
                    // In a real app, this would filter reports
                    console.log('Searching for:', searchTerm);
                    alert(`Searching reports for: ${searchTerm}`);
                }
            }
        });
    </script>
</body>

</html>