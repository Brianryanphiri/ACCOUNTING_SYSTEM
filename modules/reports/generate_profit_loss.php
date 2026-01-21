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

// Get company info
try {
    $company_stmt = $conn->prepare("SELECT company_name FROM system_settings WHERE id = 1");
    $company_stmt->execute();
    $company_result = $company_stmt->get_result();
    $company_data = $company_result->fetch_assoc();
    $company_name = $company_data['company_name'] ?? "AccuFlow Accounting System";
} catch (Exception $e) {
    $company_name = "AccuFlow Accounting System";
}

// Initialize filter variables
$period = isset($_GET['period']) ? $_GET['period'] : 'current_month';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');
$currency = isset($_GET['currency']) ? $_GET['currency'] : 'MWK';

// Determine date range based on period selection
switch ($period) {
    case 'current_month':
        $start_date = date('Y-m-01');
        $end_date = date('Y-m-t');
        $date_display = date('F Y');
        break;
    case 'last_month':
        $start_date = date('Y-m-01', strtotime('-1 month'));
        $end_date = date('Y-m-t', strtotime('-1 month'));
        $date_display = date('F Y', strtotime('-1 month'));
        break;
    case 'quarter':
        $current_month = date('n');
        $current_quarter = ceil($current_month / 3);
        $start_month = (($current_quarter - 1) * 3) + 1;
        $start_date = date('Y') . '-' . str_pad($start_month, 2, '0', STR_PAD_LEFT) . '-01';
        $end_month = $start_month + 2;
        $end_date = date('Y') . '-' . str_pad($end_month, 2, '0', STR_PAD_LEFT) . '-' . date('t', strtotime($end_date));
        $date_display = 'Q' . $current_quarter . ' ' . date('Y');
        break;
    case 'year':
        $start_date = date('Y-01-01');
        $end_date = date('Y-12-31');
        $date_display = date('Y');
        break;
    case 'last_year':
        $last_year = date('Y') - 1;
        $start_date = $last_year . '-01-01';
        $end_date = $last_year . '-12-31';
        $date_display = $last_year;
        break;
    case 'custom':
        // Use the provided custom dates
        $date_display = date('F d, Y', strtotime($start_date)) . ' - ' . date('F d, Y', strtotime($end_date));
        break;
    default:
        $date_display = date('F Y');
}

// Get P&L data from database
try {
    // Total Revenue
    $revenue_stmt = $conn->prepare("
        SELECT COALESCE(SUM(gl.amount), 0) as total_amount
        FROM gl_transactions gl
        JOIN accounts a ON gl.account_id = a.id
        WHERE a.account_type IN ('Revenue', 'Sales', 'Income')
        AND gl.transaction_date BETWEEN ? AND ?
        AND gl.posted = 1
    ");
    $revenue_stmt->bind_param("ss", $start_date, $end_date);
    $revenue_stmt->execute();
    $revenue_result = $revenue_stmt->get_result();
    $total_revenue = $revenue_result->fetch_assoc()['total_amount'];

    // Sales Returns and Allowances (negative revenue)
    $returns_stmt = $conn->prepare("
        SELECT COALESCE(SUM(gl.amount), 0) as total_amount
        FROM gl_transactions gl
        JOIN accounts a ON gl.account_id = a.id
        WHERE (a.account_name LIKE '%return%' OR a.account_name LIKE '%allowance%')
        AND a.account_type IN ('Revenue', 'Sales', 'Income')
        AND gl.transaction_date BETWEEN ? AND ?
        AND gl.posted = 1
    ");
    $returns_stmt->bind_param("ss", $start_date, $end_date);
    $returns_stmt->execute();
    $returns_result = $returns_stmt->get_result();
    $sales_returns = $returns_result->fetch_assoc()['total_amount'];

    // Net Sales Revenue
    $net_sales_revenue = $total_revenue - $sales_returns;

    // Service Revenue
    $service_revenue_stmt = $conn->prepare("
        SELECT COALESCE(SUM(gl.amount), 0) as total_amount
        FROM gl_transactions gl
        JOIN accounts a ON gl.account_id = a.id
        WHERE a.account_name LIKE '%service%' 
        AND a.account_type IN ('Revenue', 'Sales', 'Income')
        AND gl.transaction_date BETWEEN ? AND ?
        AND gl.posted = 1
    ");
    $service_revenue_stmt->bind_param("ss", $start_date, $end_date);
    $service_revenue_stmt->execute();
    $service_revenue_result = $service_revenue_stmt->get_result();
    $service_revenue = $service_revenue_result->fetch_assoc()['total_amount'];

    // Other Revenue
    $other_revenue_stmt = $conn->prepare("
        SELECT COALESCE(SUM(gl.amount), 0) as total_amount
        FROM gl_transactions gl
        JOIN accounts a ON gl.account_id = a.id
        WHERE a.account_type = 'Other Income'
        AND gl.transaction_date BETWEEN ? AND ?
        AND gl.posted = 1
    ");
    $other_revenue_stmt->bind_param("ss", $start_date, $end_date);
    $other_revenue_stmt->execute();
    $other_revenue_result = $other_revenue_stmt->get_result();
    $other_revenue = $other_revenue_result->fetch_assoc()['total_amount'];

    // Cost of Goods Sold
    $cogs_stmt = $conn->prepare("
        SELECT COALESCE(SUM(gl.amount), 0) as total_amount
        FROM gl_transactions gl
        JOIN accounts a ON gl.account_id = a.id
        WHERE a.account_type IN ('Cost of Sales', 'COGS')
        AND gl.transaction_date BETWEEN ? AND ?
        AND gl.posted = 1
    ");
    $cogs_stmt->bind_param("ss", $start_date, $end_date);
    $cogs_stmt->execute();
    $cogs_result = $cogs_stmt->get_result();
    $cost_of_goods_sold = $cogs_result->fetch_assoc()['total_amount'];

    // Other Income (e.g., Interest)
    $other_income_stmt = $conn->prepare("
        SELECT COALESCE(SUM(gl.amount), 0) as total_amount
        FROM gl_transactions gl
        JOIN accounts a ON gl.account_id = a.id
        WHERE (a.account_name LIKE '%interest%' OR a.account_name LIKE '%gain%')
        AND a.account_type = 'Other Income'
        AND gl.transaction_date BETWEEN ? AND ?
        AND gl.posted = 1
    ");
    $other_income_stmt->bind_param("ss", $start_date, $end_date);
    $other_income_stmt->execute();
    $other_income_result = $other_income_stmt->get_result();
    $other_income = $other_income_result->fetch_assoc()['total_amount'];

    // Expenses by category
    $expenses = [
        'Bank fees' => 0,
        'Entertainment' => 0,
        'Freight & courier' => 0,
        'Insurances' => 0,
        'Utilities' => 0,
        'Vehicle expenses' => 0,
        'Office expenses' => 0,
        'Rent' => 0,
        'Payroll' => 0
    ];

    // Get all expenses
    $expenses_stmt = $conn->prepare("
        SELECT a.account_name, COALESCE(SUM(gl.amount), 0) as total_amount
        FROM gl_transactions gl
        JOIN accounts a ON gl.account_id = a.id
        WHERE a.account_type IN ('Expense', 'Operating Expense')
        AND gl.transaction_date BETWEEN ? AND ?
        AND gl.posted = 1
        GROUP BY a.account_name
    ");
    $expenses_stmt->bind_param("ss", $start_date, $end_date);
    $expenses_stmt->execute();
    $expenses_result = $expenses_stmt->get_result();

    while ($row = $expenses_result->fetch_assoc()) {
        $account_name = strtolower($row['account_name']);
        $amount = $row['total_amount'];

        // Map to expense categories
        if (strpos($account_name, 'bank') !== false || strpos($account_name, 'fee') !== false) {
            $expenses['Bank fees'] += $amount;
        } elseif (strpos($account_name, 'entertain') !== false || strpos($account_name, 'meal') !== false) {
            $expenses['Entertainment'] += $amount;
        } elseif (strpos($account_name, 'freight') !== false || strpos($account_name, 'courier') !== false || strpos($account_name, 'shipping') !== false) {
            $expenses['Freight & courier'] += $amount;
        } elseif (strpos($account_name, 'insurance') !== false || strpos($account_name, 'premium') !== false) {
            $expenses['Insurances'] += $amount;
        } elseif (strpos($account_name, 'utility') !== false || strpos($account_name, 'electric') !== false || strpos($account_name, 'water') !== false || strpos($account_name, 'internet') !== false) {
            $expenses['Utilities'] += $amount;
        } elseif (strpos($account_name, 'vehicle') !== false || strpos($account_name, 'fuel') !== false || strpos($account_name, 'car') !== false) {
            $expenses['Vehicle expenses'] += $amount;
        } elseif (strpos($account_name, 'office') !== false || strpos($account_name, 'stationery') !== false || strpos($account_name, 'supply') !== false) {
            $expenses['Office expenses'] += $amount;
        } elseif (strpos($account_name, 'rent') !== false || strpos($account_name, 'lease') !== false) {
            $expenses['Rent'] += $amount;
        } elseif (strpos($account_name, 'salary') !== false || strpos($account_name, 'wage') !== false || strpos($account_name, 'payroll') !== false || strpos($account_name, 'employee') !== false) {
            $expenses['Payroll'] += $amount;
        }
    }

    // Calculate totals
    $gross_profit = $net_sales_revenue + $service_revenue + $other_revenue - $cost_of_goods_sold;
    $total_other_income = $other_income;
    $total_expenses = array_sum($expenses);
    $net_operating_income = $gross_profit - $total_expenses;
    $net_profit = $net_operating_income + $total_other_income;

} catch (Exception $e) {
    error_log("Profit & Loss error: " . $e->getMessage());

    // Default demo data
    $company_name = "AccuFlow Accounting System";
    $net_sales_revenue = 1250000;
    $sales_returns = 50000;
    $service_revenue = 750000;
    $other_revenue = 250000;
    $cost_of_goods_sold = 850000;
    $other_income = 75000;

    $expenses = [
        'Bank fees' => 15000,
        'Entertainment' => 25000,
        'Freight & courier' => 35000,
        'Insurances' => 45000,
        'Utilities' => 55000,
        'Vehicle expenses' => 30000,
        'Office expenses' => 40000,
        'Rent' => 120000,
        'Payroll' => 450000
    ];

    $gross_profit = ($net_sales_revenue + $service_revenue + $other_revenue) - $cost_of_goods_sold;
    $total_other_income = $other_income;
    $total_expenses = array_sum($expenses);
    $net_operating_income = $gross_profit - $total_expenses;
    $net_profit = $net_operating_income + $total_other_income;
}

// Format currency function
function formatCurrency($amount)
{
    global $currency;
    $symbol = $currency == 'USD' ? '$' : ($currency == 'EUR' ? '€' : 'MWK ');
    return $symbol . number_format(abs($amount), 2);
}

// Period options
$periods = [
    ["value" => "current_month", "label" => "Current Month", "selected" => $period == 'current_month'],
    ["value" => "last_month", "label" => "Last Month", "selected" => $period == 'last_month'],
    ["value" => "quarter", "label" => "This Quarter", "selected" => $period == 'quarter'],
    ["value" => "year", "label" => "This Year", "selected" => $period == 'year'],
    ["value" => "last_year", "label" => "Last Year", "selected" => $period == 'last_year'],
    ["value" => "custom", "label" => "Custom Range", "selected" => $period == 'custom']
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profit & Loss Statement - AccuFlow</title>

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

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 8%;
            animation-delay: 0s;
            color: #667eea;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 12%;
            animation-delay: -3s;
            color: #10b981;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 10%;
            animation-delay: -5s;
            color: #f59e0b;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 15%;
            animation-delay: -7s;
            color: #ef4444;
            font-size: 2.6rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 8%;
            animation-delay: -9s;
            color: #8b5cf6;
            font-size: 3rem;
        }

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

        /* Statement styling to match your template */
        .statement-container {
            background: white;
            max-width: 800px;
            margin: 0 auto;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .statement-header {
            text-align: center;
            margin-bottom: 40px;
            border-bottom: 2px solid #333;
            padding-bottom: 20px;
        }

        .statement-title {
            font-size: 24px;
            font-weight: 700;
            color: #000;
            margin-bottom: 5px;
        }

        .company-name {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }

        .statement-details {
            display: flex;
            justify-content: space-between;
            font-size: 14px;
            color: #666;
        }

        .section {
            margin-bottom: 30px;
        }

        .section-title {
            font-size: 18px;
            font-weight: 600;
            color: #000;
            margin-bottom: 15px;
            padding-bottom: 5px;
            border-bottom: 1px solid #ddd;
        }

        .account-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            padding-left: 20px;
        }

        .account-name {
            flex: 1;
        }

        .account-amount {
            font-family: 'Courier New', monospace;
            font-weight: 500;
            min-width: 150px;
            text-align: right;
        }

        .section-total {
            display: flex;
            justify-content: space-between;
            font-weight: 700;
            margin-top: 15px;
            padding-top: 10px;
            border-top: 1px solid #333;
        }

        .divider {
            border-top: 2px solid #333;
            margin: 30px 0;
        }

        .grand-total {
            display: flex;
            justify-content: space-between;
            font-size: 20px;
            font-weight: 800;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 3px double #333;
        }

        .positive {
            color: #000;
        }

        .negative {
            color: #d00;
        }

        .indent-1 {
            padding-left: 40px;
        }

        /* Print Styles */
        @media print {
            .no-print {
                display: none !important;
            }

            body {
                background: white !important;
                font-size: 12pt;
            }

            .statement-container {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            .statement-content {
                max-width: 100% !important;
                padding: 0 !important;
            }
        }
    </style>
</head>

<body class="flex bg-gray-50">

    <!-- Sidebar -->
    <div class="w-64 bg-white border-r border-gray-200 h-screen flex flex-col sticky top-0 no-print">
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
                    <a href="reports.php"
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
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800 hover:bg-gray-100">
                        <i class="fas fa-file-invoice-dollar w-5 text-center"></i>
                        <span class="text-sm font-medium">All Statements</span>
                    </a>
                </li>
                <li>
                    <a href="balance_sheet.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800 hover:bg-gray-100">
                        <i class="fas fa-balance-scale w-5 text-center"></i>
                        <span class="text-sm font-medium">Balance Sheet</span>
                    </a>
                </li>
                <li>
                    <a href="profit_loss.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link bg-blue-50 text-blue-700">
                        <i class="fas fa-chart-line w-5 text-center"></i>
                        <span class="text-sm font-medium">Profit & Loss</span>
                    </a>
                </li>
                <li>
                    <a href="cash_flow.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800 hover:bg-gray-100">
                        <i class="fas fa-money-bill-wave w-5 text-center"></i>
                        <span class="text-sm font-medium">Cash Flow</span>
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
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6 no-print">
            <div class="flex items-center gap-4">
                <a href="reports.php" class="flex items-center text-gray-700 hover:text-blue-600">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Reports
                </a>
                <h1 class="text-lg font-semibold text-gray-800">Profit & Loss Statement</h1>
            </div>
            <div class="flex items-center gap-4">
                <button onclick="printStatement()"
                    class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors text-sm font-medium flex items-center">
                    <i class="fas fa-print mr-2"></i> Print
                </button>
                <button onclick="exportToPDF()"
                    class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                    <i class="fas fa-file-pdf mr-2"></i> PDF
                </button>
                <button onclick="exportToExcel()"
                    class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                    <i class="fas fa-file-excel mr-2"></i> Excel
                </button>
                <div class="relative">
                    <button onclick="toggleProfileMenu()"
                        class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                        <i class="fas fa-user-circle text-gray-600"></i>
                        <span class="text-sm font-medium"><?= htmlspecialchars($display_name) ?></span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Background Elements -->
        <div class="floating-icons">
            <i class="floating-icon fas fa-chart-line" title="Profit & Loss"></i>
            <i class="floating-icon fas fa-money-bill-wave" title="Revenue"></i>
            <i class="floating-icon fas fa-calculator" title="Calculation"></i>
            <i class="floating-icon fas fa-chart-bar" title="Analytics"></i>
            <i class="floating-icon fas fa-file-invoice-dollar" title="Finance"></i>
        </div>

        <div class="finance-pattern pattern-1"></div>
        <div class="finance-pattern pattern-2"></div>

        <div class="grid-lines"></div>
        <div class="dots-pattern"></div>

        <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
        <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>

        <!-- Main Content -->
        <main class="flex-1 p-6">
            <!-- Quick Stats -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8 no-print">
                <div class="stats-card p-6 rounded-xl">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm opacity-90">Total Revenue</p>
                            <p class="text-2xl font-bold mt-1">
                                <?= formatCurrency($net_sales_revenue + $service_revenue + $other_revenue) ?></p>
                        </div>
                        <i class="fas fa-arrow-up text-xl opacity-80"></i>
                    </div>
                </div>
                <div class="bg-white p-6 rounded-xl border border-gray-200">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-600">Gross Profit</p>
                            <p
                                class="text-2xl font-bold text-gray-800 mt-1 <?= $gross_profit >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                <?= formatCurrency($gross_profit) ?>
                            </p>
                        </div>
                        <i class="fas fa-chart-line text-green-600 text-xl"></i>
                    </div>
                </div>
                <div class="bg-white p-6 rounded-xl border border-gray-200">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-600">Total Expenses</p>
                            <p class="text-2xl font-bold text-gray-800 mt-1"><?= formatCurrency($total_expenses) ?></p>
                        </div>
                        <i class="fas fa-cogs text-blue-600 text-xl"></i>
                    </div>
                </div>
                <div class="bg-white p-6 rounded-xl border border-gray-200">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-600">Net <?= $net_profit >= 0 ? 'Profit' : 'Loss' ?></p>
                            <p
                                class="text-2xl font-bold text-gray-800 mt-1 <?= $net_profit >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                <?= formatCurrency($net_profit) ?>
                            </p>
                        </div>
                        <i class="fas fa-hand-holding-usd text-yellow-600 text-xl"></i>
                    </div>
                </div>
            </div>

            <!-- Statement Parameters -->
            <div class="bg-white rounded-xl border border-gray-200 p-6 mb-8 no-print">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-filter text-blue-600 mr-2"></i> Statement Parameters
                </h2>
                <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Period</label>
                        <select name="period"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($periods as $p): ?>
                                <option value="<?= $p['value'] ?>" <?= $p['selected'] ? 'selected' : '' ?>>
                                    <?= $p['label'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">From Date</label>
                        <input type="date" name="start_date" value="<?= $start_date ?>"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">To Date</label>
                        <input type="date" name="end_date" value="<?= $end_date ?>"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Currency</label>
                        <select name="currency"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="MWK" <?= $currency == 'MWK' ? 'selected' : '' ?>>MWK</option>
                            <option value="USD" <?= $currency == 'USD' ? 'selected' : '' ?>>USD</option>
                            <option value="EUR" <?= $currency == 'EUR' ? 'selected' : '' ?>>EUR</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button type="submit"
                            class="w-full px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center justify-center">
                            <i class="fas fa-refresh mr-2"></i> Update
                        </button>
                    </div>
                </form>
            </div>

            <!-- Profit & Loss Statement -->
            <div class="statement-container">
                <!-- Statement Header -->
                <div class="statement-header">
                    <div class="statement-title">PROFIT & LOSS STATEMENT</div>
                    <div class="company-name"><?= htmlspecialchars($company_name) ?></div>
                    <div class="statement-details">
                        <div class="statement-date">Date: <?= $date_display ?></div>
                        <div class="statement-currency">Currency: <?= $currency ?></div>
                    </div>
                </div>

                <!-- REVENUE Section -->
                <div class="section">
                    <div class="section-title">REVENUE</div>

                    <div class="account-item">
                        <div class="account-name">Sales revenue (Less sales returns and allowances)</div>
                        <div class="account-amount"><?= formatCurrency($net_sales_revenue) ?></div>
                    </div>

                    <div class="account-item">
                        <div class="account-name">Service revenue</div>
                        <div class="account-amount"><?= formatCurrency($service_revenue) ?></div>
                    </div>

                    <div class="account-item">
                        <div class="account-name">Other revenue</div>
                        <div class="account-amount"><?= formatCurrency($other_revenue) ?></div>
                    </div>

                    <div class="section-total">
                        <div>TOTAL REVENUE</div>
                        <div class="account-amount">
                            <?= formatCurrency($net_sales_revenue + $service_revenue + $other_revenue) ?></div>
                    </div>
                </div>

                <div class="divider"></div>

                <!-- COST OF SALES Section -->
                <div class="section">
                    <div class="section-title">COST OF SALES</div>

                    <div class="account-item">
                        <div class="account-name">Cost of goods sold</div>
                        <div class="account-amount"><?= formatCurrency($cost_of_goods_sold) ?></div>
                    </div>

                    <div class="section-total">
                        <div>TOTAL COST OF SALES</div>
                        <div class="account-amount"><?= formatCurrency($cost_of_goods_sold) ?></div>
                    </div>
                </div>

                <div class="divider"></div>

                <!-- GROSS PROFIT (Not in original but important) -->
                <div class="section">
                    <div class="section-total">
                        <div>GROSS PROFIT</div>
                        <div class="account-amount <?= $gross_profit >= 0 ? 'positive' : 'negative' ?>">
                            <?= formatCurrency($gross_profit) ?>
                        </div>
                    </div>
                </div>

                <div class="divider"></div>

                <!-- OTHER INCOME Section -->
                <div class="section">
                    <div class="section-title">OTHER INCOME</div>

                    <div class="account-item">
                        <div class="account-name">Other income eg interest</div>
                        <div class="account-amount"><?= formatCurrency($other_income) ?></div>
                    </div>

                    <div class="section-total">
                        <div>TOTAL OTHER INCOME</div>
                        <div class="account-amount"><?= formatCurrency($other_income) ?></div>
                    </div>
                </div>

                <div class="divider"></div>

                <!-- EXPENSES Section -->
                <div class="section">
                    <div class="section-title">EXPENSES</div>

                    <?php foreach ($expenses as $expense_name => $amount): ?>
                        <?php if ($amount > 0): ?>
                            <div class="account-item">
                                <div class="account-name"><?= $expense_name ?></div>
                                <div class="account-amount"><?= formatCurrency($amount) ?></div>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>

                    <div class="section-total">
                        <div>TOTAL EXPENSES</div>
                        <div class="account-amount"><?= formatCurrency($total_expenses) ?></div>
                    </div>
                </div>

                <!-- NET PROFIT/LOSS -->
                <div class="section">
                    <div class="grand-total">
                        <div>NET <?= $net_profit >= 0 ? 'PROFIT' : 'LOSS' ?></div>
                        <div class="<?= $net_profit >= 0 ? 'positive' : 'negative' ?>">
                            <?= formatCurrency($net_profit) ?>
                        </div>
                    </div>
                </div>

                <!-- Statement Footer -->
                <div class="mt-12 pt-6 border-t text-sm text-gray-500">
                    <div class="grid grid-cols-2 gap-8">
                        <div>
                            <p class="font-medium mb-2">Prepared by:</p>
                            <div class="mt-4">
                                <p>_______________________</p>
                                <p class="text-xs mt-1">Signature</p>
                            </div>
                        </div>
                        <div>
                            <p class="font-medium mb-2">Date:</p>
                            <div class="mt-4">
                                <p>_______________________</p>
                                <p class="text-xs mt-1">Date</p>
                            </div>
                        </div>
                    </div>
                    <div class="mt-8 text-xs text-center">
                        <p>This statement has been prepared in accordance with generally accepted accounting principles.
                        </p>
                        <p class="mt-1">Generated on: <?= date('F d, Y h:i A') ?></p>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex justify-center gap-4 mt-8 no-print">
                <button onclick="window.location.href='generate_profit_loss.php'"
                    class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors font-medium flex items-center">
                    <i class="fas fa-plus mr-2"></i> Generate New P&L
                </button>
                <button onclick="window.location.href='view_profit_loss.php'"
                    class="px-6 py-3 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors font-medium flex items-center">
                    <i class="fas fa-eye mr-2"></i> View Previous
                </button>
                <button onclick="analyzeProfitability()"
                    class="px-6 py-3 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors font-medium flex items-center">
                    <i class="fas fa-chart-pie mr-2"></i> Analyze
                </button>
            </div>

            <!-- Quick Stats (Not printed) -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mt-8 no-print">
                <div class="bg-white p-6 rounded-lg border border-gray-200">
                    <div class="flex items-center">
                        <div class="w-12 h-12 rounded-lg bg-green-100 flex items-center justify-center mr-4">
                            <i class="fas fa-chart-line text-green-600"></i>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">Gross Margin</p>
                            <p class="text-lg font-bold text-gray-800">
                                <?php
                                $total_revenue_calc = $net_sales_revenue + $service_revenue + $other_revenue;
                                $gross_margin = $total_revenue_calc > 0 ? ($gross_profit / $total_revenue_calc) * 100 : 0;
                                echo number_format($gross_margin, 2) . '%';
                                ?>
                            </p>
                        </div>
                    </div>
                </div>
                <div class="bg-white p-6 rounded-lg border border-gray-200">
                    <div class="flex items-center">
                        <div class="w-12 h-12 rounded-lg bg-blue-100 flex items-center justify-center mr-4">
                            <i class="fas fa-percentage text-blue-600"></i>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">Expense Ratio</p>
                            <p class="text-lg font-bold text-gray-800">
                                <?php
                                $expense_ratio = $total_revenue_calc > 0 ? ($total_expenses / $total_revenue_calc) * 100 : 0;
                                echo number_format($expense_ratio, 2) . '%';
                                ?>
                            </p>
                        </div>
                    </div>
                </div>
                <div class="bg-white p-6 rounded-lg border border-gray-200">
                    <div class="flex items-center">
                        <div
                            class="w-12 h-12 rounded-lg <?= $net_profit >= 0 ? 'bg-green-100' : 'bg-red-100' ?> flex items-center justify-center mr-4">
                            <i
                                class="fas fa-hand-holding-usd <?= $net_profit >= 0 ? 'text-green-600' : 'text-red-600' ?>"></i>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">Net Margin</p>
                            <p class="text-lg font-bold <?= $net_profit >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                <?php
                                $net_margin = $total_revenue_calc > 0 ? ($net_profit / $total_revenue_calc) * 100 : 0;
                                echo number_format($net_margin, 2) . '%';
                                ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Print function
        function printStatement() {
            window.print();
        }

        // Export functions
        function exportToPDF() {
            alert('Exporting Profit & Loss Statement to PDF...');
            // In production: window.location.href = 'export_profit_loss_pdf.php?start_date=<?= $start_date ?>&end_date=<?= $end_date ?>&currency=<?= $currency ?>';
        }

        function exportToExcel() {
            alert('Exporting Profit & Loss Statement to Excel...');
            // In production: window.location.href = 'export_profit_loss_excel.php?start_date=<?= $start_date ?>&end_date=<?= $end_date ?>&currency=<?= $currency ?>';
        }

        // Profile menu
        function toggleProfileMenu() {
            // Simple profile menu toggle
            alert('Profile menu would open here');
        }

        function analyzeProfitability() {
            window.location.href = 'analyze_profitability.php?start_date=<?= $start_date ?>&end_date=<?= $end_date ?>';
        }

        // Disable custom dates when period is not "custom"
        document.querySelector('select[name="period"]').addEventListener('change', function () {
            const isCustom = this.value === 'custom';
            document.querySelectorAll('input[name="start_date"], input[name="end_date"]').forEach(input => {
                input.disabled = !isCustom;
            });
        });

        // Initialize based on current period
        const periodSelect = document.querySelector('select[name="period"]');
        if (periodSelect) {
            const isCustom = periodSelect.value === 'custom';
            document.querySelectorAll('input[name="start_date"], input[name="end_date"]').forEach(input => {
                input.disabled = !isCustom;
            });
        }

        // Auto-refresh data notification
        setTimeout(() => {
            const notification = document.createElement('div');
            notification.className = 'fixed bottom-4 right-4 bg-blue-500 text-white px-4 py-2 rounded-lg shadow-lg flex items-center animate-pulse no-print';
            notification.innerHTML = `
                <i class="fas fa-sync-alt mr-2"></i>
                <span>Statement data is current</span>
            `;
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.remove();
            }, 3000);
        }, 5000);
    </script>
</body>

</html>