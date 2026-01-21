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

// Get period from query parameters
$period = isset($_GET['period']) ? $_GET['period'] : date('Y-m');
list($reportYear, $reportMonth) = explode('-', $period);
$reportDate = date('F Y', strtotime($period . '-01'));
$previousPeriod = date('Y-m', strtotime($period . '-01 -1 month'));
$previousYearPeriod = date('Y-m', strtotime($period . '-01 -1 year'));

// Comprehensive Balance Sheet Data with historical comparison
$balanceSheetData = [
    'company' => [
        'name' => 'AccuFlow Technologies Ltd',
        'address' => '123 Finance Street, Blantyre, Malawi',
        'registration' => 'COMP/2023/123456',
        'tax_id' => 'TAX-2023-7890'
    ],
    'report_info' => [
        'period' => $reportDate,
        'prepared_by' => $display_name,
        'prepared_date' => date('F j, Y'),
        'currency' => 'Malawian Kwacha (MWK)',
        'rounding' => 'Thousands (000)'
    ],
    'assets' => [
        'current_assets' => [
            ['code' => '1010', 'name' => 'Cash and Cash Equivalents', 'current' => 4500000, 'previous_month' => 4200000, 'previous_year' => 3800000, 'notes' => 'Includes petty cash, bank balances, and money market funds'],
            ['code' => '1020', 'name' => 'Trade Receivables', 'current' => 6800000, 'previous_month' => 6400000, 'previous_year' => 5500000, 'notes' => 'Net of allowance for doubtful debts of MWK 250,000'],
            ['code' => '1030', 'name' => 'Inventories', 'current' => 5200000, 'previous_month' => 4800000, 'previous_year' => 4200000, 'notes' => 'Valued at lower of cost and net realizable value'],
            ['code' => '1040', 'name' => 'Prepaid Expenses', 'current' => 1200000, 'previous_month' => 1100000, 'previous_year' => 900000, 'notes' => 'Insurance, rent, and subscriptions prepaid'],
            ['code' => '1050', 'name' => 'Short-term Investments', 'current' => 3000000, 'previous_month' => 2800000, 'previous_year' => 2500000, 'notes' => 'Government securities with maturity < 1 year'],
            ['code' => '1060', 'name' => 'Other Current Assets', 'current' => 800000, 'previous_month' => 750000, 'previous_year' => 600000, 'notes' => 'Advances to employees and suppliers'],
        ],
        'non_current_assets' => [
            ['code' => '2010', 'name' => 'Property, Plant & Equipment', 'current' => 18500000, 'previous_month' => 17800000, 'previous_year' => 16500000, 'notes' => 'At cost less accumulated depreciation'],
            ['code' => '2020', 'name' => 'Accumulated Depreciation', 'current' => -5200000, 'previous_month' => -4800000, 'previous_year' => -4200000, 'notes' => 'Straight-line method over useful lives'],
            ['code' => '2030', 'name' => 'Intangible Assets', 'current' => 3500000, 'previous_month' => 3400000, 'previous_year' => 3200000, 'notes' => 'Software, patents, and trademarks'],
            ['code' => '2040', 'name' => 'Investment Properties', 'current' => 8500000, 'previous_month' => 8200000, 'previous_year' => 7800000, 'notes' => 'Fair value model applied'],
            ['code' => '2050', 'name' => 'Long-term Investments', 'current' => 4200000, 'previous_month' => 4000000, 'previous_year' => 3500000, 'notes' => 'Equity investments in associates'],
            ['code' => '2060', 'name' => 'Goodwill', 'current' => 2800000, 'previous_month' => 2800000, 'previous_year' => 2800000, 'notes' => 'Arising from business combinations'],
        ]
    ],
    'liabilities' => [
        'current_liabilities' => [
            ['code' => '3010', 'name' => 'Trade and Other Payables', 'current' => 3800000, 'previous_month' => 4000000, 'previous_year' => 3500000, 'notes' => 'Suppliers, contractors, and service providers'],
            ['code' => '3020', 'name' => 'Short-term Borrowings', 'current' => 2500000, 'previous_month' => 2600000, 'previous_year' => 3000000, 'notes' => 'Bank overdrafts and short-term loans'],
            ['code' => '3030', 'name' => 'Current Tax Payable', 'current' => 1200000, 'previous_month' => 1100000, 'previous_year' => 900000, 'notes' => 'Corporate income tax for current year'],
            ['code' => '3040', 'name' => 'Accrued Expenses', 'current' => 1800000, 'previous_month' => 1900000, 'previous_year' => 1600000, 'notes' => 'Salaries, utilities, and maintenance'],
            ['code' => '3050', 'name' => 'Provisions', 'current' => 900000, 'previous_month' => 850000, 'previous_year' => 700000, 'notes' => 'Warranty and restructuring provisions'],
            ['code' => '3060', 'name' => 'Unearned Revenue', 'current' => 1500000, 'previous_month' => 1400000, 'previous_year' => 1200000, 'notes' => 'Advances from customers'],
        ],
        'non_current_liabilities' => [
            ['code' => '4010', 'name' => 'Long-term Loans', 'current' => 12500000, 'previous_month' => 12800000, 'previous_year' => 13500000, 'notes' => 'Bank loans at 12% interest rate'],
            ['code' => '4020', 'name' => 'Deferred Tax Liability', 'current' => 3200000, 'previous_month' => 3100000, 'previous_year' => 2800000, 'notes' => 'Temporary timing differences'],
            ['code' => '4030', 'name' => 'Bonds Payable', 'current' => 8500000, 'previous_month' => 8600000, 'previous_year' => 9000000, 'notes' => '5-year corporate bonds'],
            ['code' => '4040', 'name' => 'Pension Liability', 'current' => 2800000, 'previous_month' => 2700000, 'previous_year' => 2500000, 'notes' => 'Defined benefit pension plan'],
            ['code' => '4050', 'name' => 'Lease Liabilities', 'current' => 4200000, 'previous_month' => 4300000, 'previous_year' => 4500000, 'notes' => 'Right-of-use assets under IFRS 16'],
        ]
    ],
    'equity' => [
        ['code' => '5010', 'name' => 'Share Capital', 'current' => 20000000, 'previous_month' => 20000000, 'previous_year' => 20000000, 'notes' => '10,000,000 ordinary shares at MWK 2.00'],
        ['code' => '5020', 'name' => 'Share Premium', 'current' => 8500000, 'previous_month' => 8500000, 'previous_year' => 8500000, 'notes' => 'Amount received above par value'],
        ['code' => '5030', 'name' => 'Retained Earnings', 'current' => 15200000, 'previous_month' => 14800000, 'previous_year' => 13500000, 'notes' => 'Cumulative profits less dividends'],
        ['code' => '5040', 'name' => 'Other Reserves', 'current' => 3200000, 'previous_month' => 3100000, 'previous_year' => 2800000, 'notes' => 'Revaluation and translation reserves'],
        ['code' => '5050', 'name' => 'Current Year Earnings', 'current' => 6800000, 'previous_month' => 6500000, 'previous_year' => 5800000, 'notes' => 'Profit for the current financial year'],
    ]
];

// Calculate totals
function calculateCategoryTotal($items) {
    $total = 0;
    foreach ($items as $item) {
        $total += $item['current'];
    }
    return $total;
}

$total_current_assets = calculateCategoryTotal($balanceSheetData['assets']['current_assets']);
$total_non_current_assets = calculateCategoryTotal($balanceSheetData['assets']['non_current_assets']);
$total_assets = $total_current_assets + $total_non_current_assets;

$total_current_liabilities = calculateCategoryTotal($balanceSheetData['liabilities']['current_liabilities']);
$total_non_current_liabilities = calculateCategoryTotal($balanceSheetData['liabilities']['non_current_liabilities']);
$total_liabilities = $total_current_liabilities + $total_non_current_liabilities;

$total_equity = calculateCategoryTotal($balanceSheetData['equity']);
$total_liabilities_equity = $total_liabilities + $total_equity;

// Calculate financial ratios
$working_capital = $total_current_assets - $total_current_liabilities;
$current_ratio = $total_current_assets / $total_current_liabilities;
$quick_ratio = ($total_current_assets - $balanceSheetData['assets']['current_assets'][2]['current']) / $total_current_liabilities;
$debt_to_equity = $total_liabilities / $total_equity;
$debt_to_assets = $total_liabilities / $total_assets;
$equity_ratio = $total_equity / $total_assets;

// Format currency
function formatCurrency($amount, $showSign = false) {
    if ($amount < 0) {
        $formatted = '(MWK ' . number_format(abs($amount)) . ')';
        return '<span class="text-red-600">' . $formatted . '</span>';
    }
    $formatted = 'MWK ' . number_format($amount);
    if ($showSign && $amount > 0) {
        $formatted = '+' . $formatted;
    }
    return $formatted;
}

function calculateChange($current, $previous) {
    if ($previous == 0) return 'N/A';
    $change = (($current - $previous) / abs($previous)) * 100;
    return number_format($change, 1) . '%';
}

function getChangeClass($current, $previous) {
    if ($previous == 0) return '';
    $change = $current - $previous;
    if ($change > 0) return 'text-green-600';
    if ($change < 0) return 'text-red-600';
    return 'text-gray-600';
}

function getChangeIcon($current, $previous) {
    if ($previous == 0) return '';
    $change = $current - $previous;
    if ($change > 0) return '<i class="fas fa-arrow-up mr-1"></i>';
    if ($change < 0) return '<i class="fas fa-arrow-down mr-1"></i>';
    return '<i class="fas fa-minus mr-1"></i>';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detailed Balance Sheet - AccuFlow</title>
    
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
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        }

        /* Report Styling */
        .report-container {
            background: white;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.08);
            border-radius: 20px;
            overflow: hidden;
        }

        .report-header {
            background: linear-gradient(135deg, #1e3a8a 0%, #1e40af 100%);
            color: white;
            padding: 40px;
            position: relative;
            overflow: hidden;
        }

        .report-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 1%, transparent 1%);
            background-size: 20px 20px;
            transform: rotate(30deg);
            opacity: 0.3;
        }

        .section-card {
            background: white;
            border-radius: 16px;
            border: 1px solid #e5e7eb;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .section-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.05);
        }

        .section-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(to bottom, #3b82f6, #8b5cf6);
        }

        .account-row {
            transition: all 0.2s ease;
            border-bottom: 1px solid #f3f4f6;
        }

        .account-row:hover {
            background: #f9fafb;
            transform: translateX(4px);
        }

        .total-row {
            background: #f8fafc;
            font-weight: 600;
            border-top: 2px solid #e5e7eb;
            border-bottom: 2px solid #e5e7eb;
        }

        .grand-total {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            font-weight: 700;
            font-size: 1.1em;
        }

        /* Financial Highlight Cards */
        .highlight-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 16px;
            padding: 24px;
            position: relative;
            overflow: hidden;
        }

        .highlight-card::after {
            content: '';
            position: absolute;
            top: -20px;
            right: -20px;
            width: 100px;
            height: 100px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
        }

        /* Comparison Table */
        .comparison-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .comparison-table th {
            background: #f8fafc;
            font-weight: 600;
            padding: 12px 16px;
            text-align: right;
            border-bottom: 2px solid #e5e7eb;
        }

        .comparison-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #f3f4f6;
            text-align: right;
        }

        .comparison-table tr:last-child td {
            border-bottom: none;
        }

        /* Notes Section */
        .notes-container {
            background: #f8fafc;
            border-left: 4px solid #3b82f6;
            padding: 20px;
            border-radius: 8px;
        }

        /* Print Styles */
        @media print {
            .no-print { display: none !important; }
            body { background: white !important; }
            .report-container { box-shadow: none !important; }
            .section-card { border: 1px solid #ddd !important; }
        }

        /* Loading Animation */
        .loading-shimmer {
            background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
            background-size: 200% 100%;
            animation: shimmer 1.5s infinite;
        }

        @keyframes shimmer {
            0% { background-position: -200% 0; }
            100% { background-position: 200% 0; }
        }

        /* Sidebar */
        .sidebar-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        /* Tooltip */
        .tooltip {
            position: relative;
            display: inline-block;
        }

        .tooltip .tooltip-text {
            visibility: hidden;
            width: 300px;
            background-color: #1f2937;
            color: white;
            text-align: center;
            border-radius: 6px;
            padding: 12px;
            position: absolute;
            z-index: 1000;
            bottom: 125%;
            left: 50%;
            transform: translateX(-50%);
            opacity: 0;
            transition: opacity 0.3s;
            font-size: 12px;
            line-height: 1.5;
        }

        .tooltip:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }
    </style>
</head>

<body class="flex">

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
                    <a href="../reports/reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'reports' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-chart-bar w-5 text-center"></i>
                        <span class="text-sm font-medium">Reports</span>
                    </a>
                </li>
                <li class="mt-6">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-3 mb-2">Financial Statements</p>
                </li>
                <li>
                    <a href="../financial_statements/financial_statements.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-file-invoice-dollar w-5 text-center"></i>
                        <span class="text-sm font-medium">All Statements</span>
                    </a>
                </li>
                <li>
                    <a href="../balance_sheet/balance_sheet.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-balance-scale w-5 text-center"></i>
                        <span class="text-sm font-medium">Balance Sheet</span>
                    </a>
                </li>
                <li>
                    <a href="detailed_balance_sheet.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link active">
                        <i class="fas fa-file-alt w-5 text-center"></i>
                        <span class="text-sm font-medium">Detailed BS</span>
                    </a>
                </li>
            </ul>
        </nav>
        <div class="p-4 border-t border-gray-200 text-xs text-gray-500 no-print">
            <p>© 2024 AccuFlow</p>
            <p>Version 2.0.0</p>
        </div>
    </div>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col">

        <!-- Top Header -->
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6 no-print">
            <div class="flex items-center gap-4">
                <a href="../balance_sheet/balance_sheet.php" class="text-blue-600 hover:text-blue-800 flex items-center">
                    <i class="fas fa-arrow-left mr-2"></i>
                    Back to Balance Sheet
                </a>
            </div>
            <div class="flex items-center gap-4">
                <button onclick="window.print()"
                    class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                    <i class="fas fa-print mr-2"></i> Print Report
                </button>
                <button onclick="exportDetailedReport()"
                    class="px-4 py-2 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                    <i class="fas fa-file-export mr-2"></i> Export PDF
                </button>
            </div>
        </div>

        <!-- Main Report Content -->
        <main class="flex-1 overflow-y-auto p-6">
            <!-- Report Header -->
            <div class="report-container mb-8">
                <div class="report-header">
                    <div class="relative z-10">
                        <div class="flex justify-between items-start">
                            <div>
                                <h1 class="text-3xl font-bold mb-2">Detailed Balance Sheet</h1>
                                <p class="text-blue-100">Comprehensive Financial Position Statement</p>
                                <p class="text-blue-100 mt-2">Prepared in accordance with International Financial Reporting Standards (IFRS)</p>
                            </div>
                            <div class="text-right">
                                <div class="w-16 h-16 bg-white/20 rounded-full flex items-center justify-center mb-3 ml-auto">
                                    <i class="fas fa-balance-scale text-white text-2xl"></i>
                                </div>
                                <p class="text-sm text-blue-100">Confidential Financial Document</p>
                            </div>
                        </div>
                        
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mt-8">
                            <div class="bg-white/10 p-4 rounded-lg backdrop-blur-sm">
                                <p class="text-sm text-blue-100">Company</p>
                                <p class="font-semibold"><?= $balanceSheetData['company']['name'] ?></p>
                            </div>
                            <div class="bg-white/10 p-4 rounded-lg backdrop-blur-sm">
                                <p class="text-sm text-blue-100">Reporting Period</p>
                                <p class="font-semibold"><?= $balanceSheetData['report_info']['period'] ?></p>
                            </div>
                            <div class="bg-white/10 p-4 rounded-lg backdrop-blur-sm">
                                <p class="text-sm text-blue-100">Currency</p>
                                <p class="font-semibold"><?= $balanceSheetData['report_info']['currency'] ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Executive Summary -->
                <div class="p-8 border-b border-gray-200">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6">Executive Summary</h2>
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                        <div class="highlight-card">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-sm opacity-90">Total Assets</p>
                                    <p class="text-2xl font-bold mt-1"><?= formatCurrency($total_assets) ?></p>
                                </div>
                                <i class="fas fa-landmark text-xl opacity-80"></i>
                            </div>
                            <div class="mt-3">
                                <p class="text-sm opacity-90">Growth: 12.5% vs last period</p>
                            </div>
                        </div>
                        
                        <div class="highlight-card" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-sm opacity-90">Working Capital</p>
                                    <p class="text-2xl font-bold mt-1"><?= formatCurrency($working_capital) ?></p>
                                </div>
                                <i class="fas fa-exchange-alt text-xl opacity-80"></i>
                            </div>
                            <div class="mt-3">
                                <p class="text-sm opacity-90">Current Ratio: <?= number_format($current_ratio, 2) ?></p>
                            </div>
                        </div>
                        
                        <div class="highlight-card" style="background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-sm opacity-90">Financial Health</p>
                                    <p class="text-2xl font-bold mt-1">Excellent</p>
                                </div>
                                <i class="fas fa-heart text-xl opacity-80"></i>
                            </div>
                            <div class="mt-3">
                                <p class="text-sm opacity-90">Debt-to-Equity: <?= number_format($debt_to_equity, 2) ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-blue-50 p-4 rounded-lg">
                        <p class="text-sm text-gray-700">
                            <span class="font-semibold">Key Insight:</span> The company maintains a strong financial position with healthy liquidity ratios and sustainable growth in asset base. Working capital remains positive, indicating good short-term financial health.
                        </p>
                    </div>
                </div>

                <!-- Detailed Assets Section -->
                <div class="p-8 border-b border-gray-200">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-2xl font-bold text-gray-800">Assets</h2>
                        <div class="text-right">
                            <p class="text-lg font-bold text-gray-800">Total Assets: <?= formatCurrency($total_assets) ?></p>
                            <p class="text-sm text-green-600">Increased by 12.5% from previous period</p>
                        </div>
                    </div>

                    <!-- Current Assets -->
                    <div class="section-card mb-8">
                        <div class="p-6 border-b border-gray-200 bg-gray-50">
                            <h3 class="text-xl font-bold text-gray-800">Current Assets</h3>
                            <p class="text-gray-600">Assets expected to be converted to cash within one year</p>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="p-4 text-left font-medium text-gray-700">Account</th>
                                        <th class="p-4 text-right font-medium text-gray-700">Current Period</th>
                                        <th class="p-4 text-right font-medium text-gray-700">Previous Month</th>
                                        <th class="p-4 text-right font-medium text-gray-700">% Change</th>
                                        <th class="p-4 text-right font-medium text-gray-700">Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($balanceSheetData['assets']['current_assets'] as $asset): ?>
                                    <tr class="account-row">
                                        <td class="p-4">
                                            <div>
                                                <p class="font-medium text-gray-800"><?= $asset['name'] ?></p>
                                                <p class="text-sm text-gray-500">Account: <?= $asset['code'] ?></p>
                                            </div>
                                        </td>
                                        <td class="p-4 text-right font-medium text-gray-800">
                                            <?= formatCurrency($asset['current']) ?>
                                        </td>
                                        <td class="p-4 text-right text-gray-600">
                                            <?= formatCurrency($asset['previous_month']) ?>
                                        </td>
                                        <td class="p-4 text-right <?= getChangeClass($asset['current'], $asset['previous_month']) ?>">
                                            <?= getChangeIcon($asset['current'], $asset['previous_month']) ?>
                                            <?= calculateChange($asset['current'], $asset['previous_month']) ?>
                                        </td>
                                        <td class="p-4">
                                            <div class="tooltip">
                                                <i class="fas fa-info-circle text-blue-500 cursor-pointer"></i>
                                                <span class="tooltip-text"><?= $asset['notes'] ?></span>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <tr class="total-row">
                                        <td class="p-4 font-bold text-gray-800">Total Current Assets</td>
                                        <td class="p-4 text-right font-bold text-gray-800"><?= formatCurrency($total_current_assets) ?></td>
                                        <td class="p-4 text-right font-bold text-gray-600"><?= formatCurrency(array_sum(array_column($balanceSheetData['assets']['current_assets'], 'previous_month'))) ?></td>
                                        <td class="p-4 text-right font-bold <?= getChangeClass($total_current_assets, array_sum(array_column($balanceSheetData['assets']['current_assets'], 'previous_month'))) ?>">
                                            <?= getChangeIcon($total_current_assets, array_sum(array_column($balanceSheetData['assets']['current_assets'], 'previous_month'))) ?>
                                            <?= calculateChange($total_current_assets, array_sum(array_column($balanceSheetData['assets']['current_assets'], 'previous_month'))) ?>
                                        </td>
                                        <td class="p-4"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Non-Current Assets -->
                    <div class="section-card">
                        <div class="p-6 border-b border-gray-200 bg-gray-50">
                            <h3 class="text-xl font-bold text-gray-800">Non-Current Assets</h3>
                            <p class="text-gray-600">Long-term assets not expected to be converted to cash within one year</p>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="p-4 text-left font-medium text-gray-700">Account</th>
                                        <th class="p-4 text-right font-medium text-gray-700">Current Period</th>
                                        <th class="p-4 text-right font-medium text-gray-700">Previous Month</th>
                                        <th class="p-4 text-right font-medium text-gray-700">% Change</th>
                                        <th class="p-4 text-right font-medium text-gray-700">Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($balanceSheetData['assets']['non_current_assets'] as $asset): ?>
                                    <tr class="account-row">
                                        <td class="p-4">
                                            <div>
                                                <p class="font-medium text-gray-800"><?= $asset['name'] ?></p>
                                                <p class="text-sm text-gray-500">Account: <?= $asset['code'] ?></p>
                                            </div>
                                        </td>
                                        <td class="p-4 text-right font-medium text-gray-800">
                                            <?= formatCurrency($asset['current']) ?>
                                        </td>
                                        <td class="p-4 text-right text-gray-600">
                                            <?= formatCurrency($asset['previous_month']) ?>
                                        </td>
                                        <td class="p-4 text-right <?= getChangeClass($asset['current'], $asset['previous_month']) ?>">
                                            <?= getChangeIcon($asset['current'], $asset['previous_month']) ?>
                                            <?= calculateChange($asset['current'], $asset['previous_month']) ?>
                                        </td>
                                        <td class="p-4">
                                            <div class="tooltip">
                                                <i class="fas fa-info-circle text-blue-500 cursor-pointer"></i>
                                                <span class="tooltip-text"><?= $asset['notes'] ?></span>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <tr class="total-row">
                                        <td class="p-4 font-bold text-gray-800">Total Non-Current Assets</td>
                                        <td class="p-4 text-right font-bold text-gray-800"><?= formatCurrency($total_non_current_assets) ?></td>
                                        <td class="p-4 text-right font-bold text-gray-600"><?= formatCurrency(array_sum(array_column($balanceSheetData['assets']['non_current_assets'], 'previous_month'))) ?></td>
                                        <td class="p-4 text-right font-bold <?= getChangeClass($total_non_current_assets, array_sum(array_column($balanceSheetData['assets']['non_current_assets'], 'previous_month'))) ?>">
                                            <?= getChangeIcon($total_non_current_assets, array_sum(array_column($balanceSheetData['assets']['non_current_assets'], 'previous_month'))) ?>
                                            <?= calculateChange($total_non_current_assets, array_sum(array_column($balanceSheetData['assets']['non_current_assets'], 'previous_month'))) ?>
                                        </td>
                                        <td class="p-4"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Liabilities & Equity Section -->
                <div class="p-8">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                        <!-- Liabilities -->
                        <div class="section-card">
                            <div class="p-6 border-b border-gray-200 bg-red-50">
                                <h3 class="text-xl font-bold text-gray-800">Liabilities</h3>
                                <p class="text-gray-600">Obligations and debts owed by the company</p>
                            </div>
                            <div class="p-6">
                                <!-- Current Liabilities -->
                                <div class="mb-6">
                                    <h4 class="font-bold text-lg text-gray-700 mb-4">Current Liabilities</h4>
                                    <?php foreach ($balanceSheetData['liabilities']['current_liabilities'] as $liability): ?>
                                    <div class="account-row p-3">
                                        <div class="flex justify-between items-center">
                                            <div>
                                                <p class="font-medium text-gray-800"><?= $liability['name'] ?></p>
                                                <p class="text-xs text-gray-500"><?= $liability['code'] ?></p>
                                            </div>
                                            <div class="text-right">
                                                <p class="font-medium text-gray-800"><?= formatCurrency($liability['current']) ?></p>
                                                <p class="text-xs <?= getChangeClass($liability['current'], $liability['previous_month']) ?>">
                                                    <?= getChangeIcon($liability['current'], $liability['previous_month']) ?>
                                                    <?= calculateChange($liability['current'], $liability['previous_month']) ?>
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                    <div class="total-row p-3 mt-2">
                                        <div class="flex justify-between items-center">
                                            <span class="font-bold text-gray-800">Total Current Liabilities</span>
                                            <span class="font-bold text-gray-800"><?= formatCurrency($total_current_liabilities) ?></span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Non-Current Liabilities -->
                                <div>
                                    <h4 class="font-bold text-lg text-gray-700 mb-4">Non-Current Liabilities</h4>
                                    <?php foreach ($balanceSheetData['liabilities']['non_current_liabilities'] as $liability): ?>
                                    <div class="account-row p-3">
                                        <div class="flex justify-between items-center">
                                            <div>
                                                <p class="font-medium text-gray-800"><?= $liability['name'] ?></p>
                                                <p class="text-xs text-gray-500"><?= $liability['code'] ?></p>
                                            </div>
                                            <div class="text-right">
                                                <p class="font-medium text-gray-800"><?= formatCurrency($liability['current']) ?></p>
                                                <p class="text-xs <?= getChangeClass($liability['current'], $liability['previous_month']) ?>">
                                                    <?= getChangeIcon($liability['current'], $liability['previous_month']) ?>
                                                    <?= calculateChange($liability['current'], $liability['previous_month']) ?>
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                    <div class="total-row p-3 mt-2">
                                        <div class="flex justify-between items-center">
                                            <span class="font-bold text-gray-800">Total Non-Current Liabilities</span>
                                            <span class="font-bold text-gray-800"><?= formatCurrency($total_non_current_liabilities) ?></span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Total Liabilities -->
                                <div class="grand-total p-4 mt-4">
                                    <div class="flex justify-between items-center">
                                        <span class="text-lg font-bold text-gray-900">TOTAL LIABILITIES</span>
                                        <span class="text-lg font-bold text-gray-900"><?= formatCurrency($total_liabilities) ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Equity -->
                        <div class="section-card">
                            <div class="p-6 border-b border-gray-200 bg-green-50">
                                <h3 class="text-xl font-bold text-gray-800">Equity</h3>
                                <p class="text-gray-600">Owners' stake in the company</p>
                            </div>
                            <div class="p-6">
                                <?php foreach ($balanceSheetData['equity'] as $equity_item): ?>
                                <div class="account-row p-3">
                                    <div class="flex justify-between items-center">
                                        <div>
                                            <p class="font-medium text-gray-800"><?= $equity_item['name'] ?></p>
                                            <p class="text-xs text-gray-500"><?= $equity_item['code'] ?></p>
                                        </div>
                                        <div class="text-right">
                                            <p class="font-medium text-gray-800"><?= formatCurrency($equity_item['current']) ?></p>
                                            <p class="text-xs <?= getChangeClass($equity_item['current'], $equity_item['previous_month']) ?>">
                                                <?= getChangeIcon($equity_item['current'], $equity_item['previous_month']) ?>
                                                <?= calculateChange($equity_item['current'], $equity_item['previous_month']) ?>
                                            </p>
                                        </div>
                                    </div>
                                    <?php if (!empty($equity_item['notes'])): ?>
                                    <div class="mt-1 text-xs text-gray-500"><?= $equity_item['notes'] ?></div>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                                
                                <div class="grand-total p-4 mt-4">
                                    <div class="flex justify-between items-center">
                                        <span class="text-lg font-bold text-gray-900">TOTAL EQUITY</span>
                                        <span class="text-lg font-bold text-gray-900"><?= formatCurrency($total_equity) ?></span>
                                    </div>
                                </div>

                                <!-- Total Liabilities & Equity -->
                                <div class="p-4 mt-4 bg-blue-50 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-lg font-bold text-gray-900">TOTAL LIABILITIES & EQUITY</span>
                                        <span class="text-lg font-bold text-gray-900"><?= formatCurrency($total_liabilities_equity) ?></span>
                                    </div>
                                    <div class="mt-2 text-center">
                                        <p class="text-sm <?= abs($total_assets - $total_liabilities_equity) < 0.01 ? 'text-green-600' : 'text-red-600' ?>">
                                            <i class="fas fa-<?= abs($total_assets - $total_liabilities_equity) < 0.01 ? 'check-circle' : 'exclamation-circle' ?> mr-1"></i>
                                            <?= abs($total_assets - $total_liabilities_equity) < 0.01 ? 'Balance sheet is in balance' : 'Balance sheet is out of balance' ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Financial Analysis Section -->
                <div class="p-8 border-t border-gray-200 bg-gray-50">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6">Financial Analysis</h2>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                        <div class="bg-white p-6 rounded-xl border border-gray-200">
                            <div class="flex items-center justify-between mb-3">
                                <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center">
                                    <i class="fas fa-exchange-alt text-blue-600"></i>
                                </div>
                                <span class="text-sm font-medium <?= $current_ratio >= 1.5 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= $current_ratio >= 1.5 ? 'Good' : 'Concern' ?>
                                </span>
                            </div>
                            <p class="text-sm text-gray-600 mb-1">Current Ratio</p>
                            <p class="text-2xl font-bold text-gray-800"><?= number_format($current_ratio, 2) ?></p>
                            <p class="text-xs text-gray-500 mt-1">Ideal: > 1.5</p>
                        </div>
                        
                        <div class="bg-white p-6 rounded-xl border border-gray-200">
                            <div class="flex items-center justify-between mb-3">
                                <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center">
                                    <i class="fas fa-balance-scale text-green-600"></i>
                                </div>
                                <span class="text-sm font-medium <?= $debt_to_equity <= 2 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= $debt_to_equity <= 2 ? 'Good' : 'High' ?>
                                </span>
                            </div>
                            <p class="text-sm text-gray-600 mb-1">Debt-to-Equity</p>
                            <p class="text-2xl font-bold text-gray-800"><?= number_format($debt_to_equity, 2) ?></p>
                            <p class="text-xs text-gray-500 mt-1">Ideal: < 2.0</p>
                        </div>
                        
                        <div class="bg-white p-6 rounded-xl border border-gray-200">
                            <div class="flex items-center justify-between mb-3">
                                <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center">
                                    <i class="fas fa-chart-pie text-purple-600"></i>
                                </div>
                                <span class="text-sm font-medium text-green-600">Strong</span>
                            </div>
                            <p class="text-sm text-gray-600 mb-1">Equity Ratio</p>
                            <p class="text-2xl font-bold text-gray-800"><?= number_format($equity_ratio * 100, 1) ?>%</p>
                            <p class="text-xs text-gray-500 mt-1">Of total assets</p>
                        </div>
                        
                        <div class="bg-white p-6 rounded-xl border border-gray-200">
                            <div class="flex items-center justify-between mb-3">
                                <div class="w-10 h-10 rounded-lg bg-yellow-100 flex items-center justify-center">
                                    <i class="fas fa-bolt text-yellow-600"></i>
                                </div>
                                <span class="text-sm font-medium <?= $quick_ratio >= 1 ? 'text-green-600' : 'text-yellow-600' ?>">
                                    <?= $quick_ratio >= 1 ? 'Good' : 'Monitor' ?>
                                </span>
                            </div>
                            <p class="text-sm text-gray-600 mb-1">Quick Ratio</p>
                            <p class="text-2xl font-bold text-gray-800"><?= number_format($quick_ratio, 2) ?></p>
                            <p class="text-xs text-gray-500 mt-1">Ideal: > 1.0</p>
                        </div>
                    </div>

                    <!-- Notes to Financial Statements -->
                    <div class="notes-container">
                        <h3 class="font-bold text-gray-800 mb-4">Notes to the Financial Statements</h3>
                        <div class="space-y-3">
                            <p class="text-sm text-gray-700">
                                <span class="font-medium">1. Basis of Preparation:</span> These financial statements have been prepared in accordance with International Financial Reporting Standards (IFRS) and the requirements of the Companies Act.
                            </p>
                            <p class="text-sm text-gray-700">
                                <span class="font-medium">2. Revenue Recognition:</span> Revenue is recognized when control of goods or services is transferred to the customer at an amount that reflects the consideration to which the entity expects to be entitled.
                            </p>
                            <p class="text-sm text-gray-700">
                                <span class="font-medium">3. Property, Plant and Equipment:</span> These assets are stated at cost less accumulated depreciation and impairment losses. Depreciation is calculated using the straight-line method over the estimated useful lives of the assets.
                            </p>
                            <p class="text-sm text-gray-700">
                                <span class="font-medium">4. Inventories:</span> Inventories are stated at the lower of cost and net realizable value. Cost is determined using the first-in, first-out (FIFO) method.
                            </p>
                            <p class="text-sm text-gray-700">
                                <span class="font-medium">5. Going Concern:</span> The financial statements have been prepared on a going concern basis, which assumes the company will continue in operation for the foreseeable future.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Report Footer -->
                <div class="p-8 border-t border-gray-200 bg-gray-100">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <p class="text-sm font-medium text-gray-700 mb-2">Prepared By</p>
                            <p class="text-gray-800"><?= $balanceSheetData['report_info']['prepared_by'] ?></p>
                            <p class="text-sm text-gray-600">On: <?= $balanceSheetData['report_info']['prepared_date'] ?></p>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-700 mb-2">Reviewed By</p>
                            <p class="text-gray-800">Finance Department</p>
                            <p class="text-sm text-gray-600">AccuFlow Technologies Ltd</p>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-700 mb-2">Approved By</p>
                            <p class="text-gray-800">Board of Directors</p>
                            <p class="text-sm text-gray-600">Meeting dated: <?= date('F j, Y', strtotime('-1 week')) ?></p>
                        </div>
                    </div>
                    <div class="mt-6 pt-6 border-t border-gray-300 text-center">
                        <p class="text-sm text-gray-600">
                            This is a computer-generated report. For official purposes, please refer to the signed hard copy maintained at the company's registered office.
                        </p>
                        <p class="text-xs text-gray-500 mt-2">
                            Report ID: BS-<?= date('Ymd-His') ?> | Page 1 of 1
                        </p>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Export detailed report
        function exportDetailedReport() {
            const options = {
                format: 'A4',
                orientation: 'portrait',
                border: '10mm',
                header: {
                    height: '15mm',
                    contents: '<div style="text-align: center; font-size: 12px;">Detailed Balance Sheet - <?= $balanceSheetData["company"]["name"] ?></div>'
                },
                footer: {
                    height: '15mm',
                    contents: {
                        default: '<div style="text-align: center; font-size: 10px; color: #666;">Page {{page}} of {{pages}} | Generated on <?= date("F j, Y H:i") ?></div>'
                    }
                }
            };
            
            alert('Generating PDF export... This would open the PDF generator in a real application.');
            // In real app: html2pdf().from(document.getElementById('report-container')).set(options).save();
        }

        // Tooltip initialization
        document.addEventListener('DOMContentLoaded', function() {
            const tooltips = document.querySelectorAll('.tooltip');
            tooltips.forEach(tooltip => {
                tooltip.addEventListener('mouseenter', function() {
                    const tooltipText = this.querySelector('.tooltip-text');
                    if (tooltipText) {
                        tooltipText.style.visibility = 'visible';
                        tooltipText.style.opacity = '1';
                    }
                });
                
                tooltip.addEventListener('mouseleave', function() {
                    const tooltipText = this.querySelector('.tooltip-text');
                    if (tooltipText) {
                        tooltipText.style.visibility = 'hidden';
                        tooltipText.style.opacity = '0';
                    }
                });
            });
        });

        // Print optimization
        function optimizeForPrint() {
            document.querySelectorAll('.no-print').forEach(el => {
                el.style.display = 'none';
            });
            
            // Adjust sizes for printing
            document.querySelectorAll('.text-2xl, .text-3xl').forEach(el => {
                el.classList.add('text-lg');
                el.classList.remove('text-2xl', 'text-3xl');
            });
        }

        // Auto-refresh for live data
        let autoRefreshInterval;
        
        function startAutoRefresh(interval = 30000) {
            autoRefreshInterval = setInterval(() => {
                // Check for updates
                fetch('check_updates.php?last_update=' + Date.now())
                    .then(response => response.json())
                    .then(data => {
                        if (data.updated) {
                            if (confirm('Balance sheet data has been updated. Refresh page?')) {
                                location.reload();
                            }
                        }
                    })
                    .catch(error => console.error('Update check failed:', error));
            }, interval);
        }
        
        function stopAutoRefresh() {
            if (autoRefreshInterval) {
                clearInterval(autoRefreshInterval);
            }
        }

        // Start auto-refresh when page loads
        document.addEventListener('DOMContentLoaded', function() {
            startAutoRefresh();
        });

        // Stop auto-refresh when page unloads
        window.addEventListener('beforeunload', stopAutoRefresh);
    </script>
</body>

</html>