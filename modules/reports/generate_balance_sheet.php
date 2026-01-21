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

// Get Balance Sheet data with enhanced demo data
$currentDate = date('F j, Y');
$reportDate = isset($_GET['date']) ? $_GET['date'] : $currentDate;
$reportYear = date('Y');
$reportMonth = date('m');

// Enhanced demo data with more accounts
$assets = [
    ['code' => '1010', 'name' => 'Cash & Cash Equivalents', 'type' => 'Current Asset', 'balance' => 4500000, 'trend' => 'up', 'color' => '#10b981'],
    ['code' => '1020', 'name' => 'Trade Receivables', 'type' => 'Current Asset', 'balance' => 6800000, 'trend' => 'up', 'color' => '#3b82f6'],
    ['code' => '1030', 'name' => 'Inventory', 'type' => 'Current Asset', 'balance' => 5200000, 'trend' => 'stable', 'color' => '#8b5cf6'],
    ['code' => '1040', 'name' => 'Prepaid Expenses', 'type' => 'Current Asset', 'balance' => 1200000, 'trend' => 'up', 'color' => '#f59e0b'],
    ['code' => '1050', 'name' => 'Marketable Securities', 'type' => 'Current Asset', 'balance' => 3000000, 'trend' => 'up', 'color' => '#ec4899'],
    ['code' => '2010', 'name' => 'Property, Plant & Equipment', 'type' => 'Fixed Asset', 'balance' => 18500000, 'trend' => 'up', 'color' => '#06b6d4'],
    ['code' => '2020', 'name' => 'Accumulated Depreciation', 'type' => 'Fixed Asset', 'balance' => -5200000, 'trend' => 'up', 'color' => '#ef4444'],
    ['code' => '2030', 'name' => 'Intangible Assets', 'type' => 'Fixed Asset', 'balance' => 3500000, 'trend' => 'stable', 'color' => '#14b8a6'],
    ['code' => '2040', 'name' => 'Investment Properties', 'type' => 'Fixed Asset', 'balance' => 8500000, 'trend' => 'up', 'color' => '#f97316'],
];

$liabilities = [
    ['code' => '3010', 'name' => 'Accounts Payable', 'type' => 'Current Liability', 'balance' => 3800000, 'trend' => 'down', 'color' => '#ef4444'],
    ['code' => '3020', 'name' => 'Short-term Borrowings', 'type' => 'Current Liability', 'balance' => 2500000, 'trend' => 'stable', 'color' => '#f59e0b'],
    ['code' => '3030', 'name' => 'Accrued Liabilities', 'type' => 'Current Liability', 'balance' => 1800000, 'trend' => 'down', 'color' => '#8b5cf6'],
    ['code' => '3040', 'name' => 'Current Tax Payable', 'type' => 'Current Liability', 'balance' => 1200000, 'trend' => 'up', 'color' => '#ec4899'],
    ['code' => '4010', 'name' => 'Long-term Loans', 'type' => 'Long-term Liability', 'balance' => 12500000, 'trend' => 'down', 'color' => '#6366f1'],
    ['code' => '4020', 'name' => 'Deferred Tax Liability', 'type' => 'Long-term Liability', 'balance' => 3200000, 'trend' => 'stable', 'color' => '#10b981'],
    ['code' => '4030', 'name' => 'Bonds Payable', 'type' => 'Long-term Liability', 'balance' => 8500000, 'trend' => 'down', 'color' => '#06b6d4'],
];

$equity = [
    ['code' => '5010', 'name' => 'Share Capital', 'type' => 'Equity', 'balance' => 20000000, 'trend' => 'stable', 'color' => '#10b981'],
    ['code' => '5020', 'name' => 'Share Premium', 'type' => 'Equity', 'balance' => 8500000, 'trend' => 'stable', 'color' => '#3b82f6'],
    ['code' => '5030', 'name' => 'Retained Earnings', 'type' => 'Equity', 'balance' => 15200000, 'trend' => 'up', 'color' => '#8b5cf6'],
    ['code' => '5040', 'name' => 'Other Reserves', 'type' => 'Equity', 'balance' => 3200000, 'trend' => 'up', 'color' => '#f59e0b'],
    ['code' => '5050', 'name' => 'Current Year Earnings', 'type' => 'Equity', 'balance' => 6800000, 'trend' => 'up', 'color' => '#ec4899'],
];

// Calculate totals
$total_current_assets = 0;
$total_fixed_assets = 0;
foreach ($assets as $asset) {
    if ($asset['type'] == 'Current Asset') {
        $total_current_assets += $asset['balance'];
    } else {
        $total_fixed_assets += $asset['balance'];
    }
}
$total_assets = $total_current_assets + $total_fixed_assets;

$total_current_liabilities = 0;
$total_long_term_liabilities = 0;
foreach ($liabilities as $liability) {
    if ($liability['type'] == 'Current Liability') {
        $total_current_liabilities += $liability['balance'];
    } else {
        $total_long_term_liabilities += $liability['balance'];
    }
}
$total_liabilities = $total_current_liabilities + $total_long_term_liabilities;

$total_equity = 0;
foreach ($equity as $equity_item) {
    $total_equity += $equity_item['balance'];
}

$working_capital = $total_current_assets - $total_current_liabilities;
$total_liabilities_equity = $total_liabilities + $total_equity;

// Calculate ratios
$current_ratio = $total_current_assets / $total_current_liabilities;
$debt_to_equity = $total_liabilities / $total_equity;
$equity_ratio = ($total_equity / $total_assets) * 100;

// Format currency
function formatCurrency($amount)
{
    if ($amount < 0) {
        return '<span class="text-red-500">(MWK ' . number_format(abs($amount), 2) . ')</span>';
    }
    return 'MWK ' . number_format($amount, 2);
}

function getTrendIcon($trend)
{
    switch ($trend) {
        case 'up':
            return '<i class="fas fa-arrow-up text-green-500"></i>';
        case 'down':
            return '<i class="fas fa-arrow-down text-red-500"></i>';
        default:
            return '<i class="fas fa-minus text-gray-400"></i>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Balance Sheet - AccuFlow</title>
    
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

        /* Beautiful background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='100' height='100' viewBox='0 0 100 100' xmlns='http://www.w3.org/2000/svg' opacity='0.03'%3E%3Cpath d='M50 10 L90 50 L50 90 L10 50 Z' fill='none' stroke='%23667eea' stroke-width='0.5'/%3E%3Ccircle cx='50' cy='50' r='20' fill='none' stroke='%2310b981' stroke-width='0.5'/%3E%3C/svg%3E");
            background-size: 100px;
            z-index: -1;
        }

        /* Floating financial elements */
        .floating-element {
            position: fixed;
            z-index: -1;
            opacity: 0.1;
            animation: float 20s infinite ease-in-out;
        }

        .floating-1 {
            top: 10%;
            right: 5%;
            width: 300px;
            height: 300px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 30% 70% 70% 30% / 30% 30% 70% 70%;
        }

        .floating-2 {
            bottom: 15%;
            left: 5%;
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #10b981, #059669);
            border-radius: 60% 40% 30% 70% / 60% 30% 70% 40%;
            animation-delay: -5s;
        }

        .floating-3 {
            top: 40%;
            left: 15%;
            width: 150px;
            height: 150px;
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            border-radius: 50%;
            animation-delay: -10s;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0) rotate(0deg); }
            33% { transform: translateY(-20px) rotate(120deg); }
            66% { transform: translateY(20px) rotate(240deg); }
        }

        /* Glass morphism cards */
        .glass-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.1);
            border-radius: 20px;
        }

        .glass-card-header {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        }

        /* Elegant hover effects */
        .hover-lift {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .hover-lift:hover {
            transform: translateY(-5px);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.15);
        }

        /* Gradient text */
        .gradient-text {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Account cards */
        .account-card {
            background: white;
            border-radius: 12px;
            border-left: 4px solid;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .account-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.4), transparent);
            transform: translateX(-100%);
            transition: transform 0.6s;
        }

        .account-card:hover::before {
            transform: translateX(100%);
        }

        /* Progress bars */
        .progress-bar {
            height: 6px;
            background: rgba(0, 0, 0, 0.1);
            border-radius: 3px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            border-radius: 3px;
            transition: width 1s ease-out;
        }

        /* Action buttons */
        .action-btn {
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .action-btn::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 5px;
            height: 5px;
            background: rgba(255, 255, 255, 0.5);
            opacity: 0;
            border-radius: 100%;
            transform: scale(1, 1) translate(-50%);
            transform-origin: 50% 50%;
        }

        .action-btn:focus:not(:active)::after {
            animation: ripple 1s ease-out;
        }

        @keyframes ripple {
            0% {
                transform: scale(0, 0);
                opacity: 0.5;
            }
            100% {
                transform: scale(20, 20);
                opacity: 0;
            }
        }

        /* Sidebar */
        .sidebar-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.2);
        }

        /* Chart containers */
        .chart-container {
            position: relative;
            height: 300px;
            background: rgba(255, 255, 255, 0.5);
            border-radius: 12px;
            padding: 20px;
        }

        /* Print styles */
        @media print {
            .no-print { display: none !important; }
            body { background: white !important; }
            .glass-card { box-shadow: none !important; border: 1px solid #ddd !important; }
        }

        /* Loading animation */
        .loading-shimmer {
            background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
            background-size: 200% 100%;
            animation: shimmer 1.5s infinite;
        }

        @keyframes shimmer {
            0% { background-position: -200% 0; }
            100% { background-position: 200% 0; }
        }

        /* Timeline animation */
        .timeline-animation {
            animation: timeline 2s ease-out forwards;
            transform-origin: left;
        }

        @keyframes timeline {
            0% { transform: scaleX(0); }
            100% { transform: scaleX(1); }
        }
    </style>
</head>

<body class="flex">

    <!-- Floating Background Elements -->
    <div class="floating-element floating-1"></div>
    <div class="floating-element floating-2"></div>
    <div class="floating-element floating-3"></div>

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
                    <a href="../financial_statements/financial_statements.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'financial_statements' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-file-invoice-dollar w-5 text-center"></i>
                        <span class="text-sm font-medium">Financial Statements</span>
                    </a>
                </li>
                <li>
                    <a href="balance_sheet.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link active">
                        <i class="fas fa-balance-scale w-5 text-center"></i>
                        <span class="text-sm font-medium">Balance Sheet</span>
                    </a>
                </li>
                <li>
                    <a href="../profit_loss/profit_loss.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-chart-line w-5 text-center"></i>
                        <span class="text-sm font-medium">Profit & Loss</span>
                    </a>
                </li>
                <li>
                    <a href="../cash_flow/cash_flow.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-money-bill-wave w-5 text-center"></i>
                        <span class="text-sm font-medium">Cash Flow</span>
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
                <div class="relative">
                    <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                    <input type="text" placeholder="Search accounts or amounts..."
                        class="pl-10 w-96 border border-gray-300 rounded-xl text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-300 focus:shadow-lg" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <!-- Quick Actions -->
                <div class="flex gap-2">
                    <button onclick="quickAction('refresh')" class="p-2 text-gray-600 hover:text-blue-600 transition-colors">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                    <button onclick="quickAction('bookmark')" class="p-2 text-gray-600 hover:text-yellow-600 transition-colors">
                        <i class="far fa-bookmark"></i>
                    </button>
                    <button onclick="quickAction('share')" class="p-2 text-gray-600 hover:text-green-600 transition-colors">
                        <i class="fas fa-share-alt"></i>
                    </button>
                </div>
                
                <!-- Profile -->
                <div class="relative">
                    <button onclick="toggleProfileMenu()"
                        class="flex items-center gap-2 px-4 py-2 bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl hover:shadow-md transition-all">
                        <div class="w-8 h-8 rounded-full bg-gradient-to-r from-blue-500 to-purple-500 flex items-center justify-center">
                            <i class="fas fa-user text-white text-sm"></i>
                        </div>
                        <span class="text-sm font-medium"><?= htmlspecialchars($display_name) ?></span>
                    </button>
                    <div id="profileMenu" class="hidden absolute right-0 mt-2 w-48 glass-card shadow-xl z-50">
                        <div class="p-4 border-b border-gray-100">
                            <p class="font-medium text-gray-800"><?= htmlspecialchars($display_name) ?></p>
                            <p class="text-xs text-gray-500 truncate"><?= htmlspecialchars($user_email) ?></p>
                        </div>
                        <div class="p-2">
                            <a href="../../modules/profile/view_profile.php" class="flex items-center px-3 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-lg">
                                <i class="fas fa-user mr-3 text-gray-400"></i> Profile
                            </a>
                            <a href="../../modules/settings/settings.php" class="flex items-center px-3 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-lg">
                                <i class="fas fa-cog mr-3 text-gray-400"></i> Settings
                            </a>
                            <div class="border-t my-1"></div>
                            <a href="../../auth/logout.php" class="flex items-center px-3 py-2 text-sm text-red-600 hover:bg-red-50 rounded-lg">
                                <i class="fas fa-sign-out-alt mr-3"></i> Logout
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content Area -->
        <main class="flex-1 overflow-y-auto p-6">
            <!-- Hero Header -->
            <div class="mb-8">
                <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                    <div class="mb-4 md:mb-0">
                        <div class="flex items-center gap-3 mb-2">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-purple-600 flex items-center justify-center shadow-lg">
                                <i class="fas fa-balance-scale text-white text-xl"></i>
                            </div>
                            <div>
                                <h1 class="text-3xl font-bold gradient-text">Balance Sheet Statement</h1>
                                <p class="text-gray-600">Financial position as of <?= $currentDate ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <!-- Period Selector -->
                        <div class="relative">
                            <select id="periodSelect" 
                                class="appearance-none bg-white border border-gray-300 rounded-xl px-4 py-2.5 pr-10 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none shadow-sm hover:shadow-md transition-shadow">
                                <option>This Month</option>
                                <option>Last Month</option>
                                <option>This Quarter</option>
                                <option>This Year</option>
                                <option>Custom Range</option>
                            </select>
                            <i class="fas fa-chevron-down absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-400 pointer-events-none"></i>
                        </div>
                        
                        <!-- Main Action Buttons -->
                        <button onclick="viewDetailedReport()" 
                            class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl hover:opacity-90 transition-all shadow-lg hover:shadow-xl flex items-center gap-2">
                            <i class="fas fa-chart-bar"></i>
                            <span>View Detailed Report</span>
                        </button>
                        
                        <div class="relative group">
                            <button 
                                class="px-5 py-2.5 bg-gradient-to-r from-purple-600 to-purple-700 text-white rounded-xl hover:opacity-90 transition-all shadow-lg hover:shadow-xl flex items-center gap-2">
                                <i class="fas fa-download"></i>
                                <span>Export Options</span>
                                <i class="fas fa-chevron-down text-xs"></i>
                            </button>
                            <div class="absolute right-0 mt-2 w-56 glass-card opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-300 transform translate-y-2 group-hover:translate-y-0 z-50">
                                <div class="py-2">
                                    <a href="export_balance_sheet.php?format=pdf" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-file-pdf text-red-500 mr-3"></i>
                                        <div>
                                            <p class="font-medium">Export as PDF</p>
                                            <p class="text-xs text-gray-500">High quality print</p>
                                        </div>
                                    </a>
                                    <a href="export_balance_sheet.php?format=excel" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-file-excel text-green-500 mr-3"></i>
                                        <div>
                                            <p class="font-medium">Export as Excel</p>
                                            <p class="text-xs text-gray-500">Editable data</p>
                                        </div>
                                    </a>
                                    <a href="export_balance_sheet.php?format=csv" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-file-csv text-blue-500 mr-3"></i>
                                        <div>
                                            <p class="font-medium">Export as CSV</p>
                                            <p class="text-xs text-gray-500">Raw data export</p>
                                        </div>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Key Financial Metrics -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Total Assets</p>
                                <p class="text-2xl font-bold text-gray-800">MWK <?= number_format($total_assets, 2) ?></p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-blue-100 to-blue-200 flex items-center justify-center">
                                <i class="fas fa-landmark text-blue-600"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <div class="flex items-center text-sm text-green-600">
                                <i class="fas fa-arrow-up mr-1"></i>
                                <span>12.5% increase</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Working Capital</p>
                                <p class="text-2xl font-bold <?= $working_capital >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    MWK <?= number_format($working_capital, 2) ?>
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-green-100 to-green-200 flex items-center justify-center">
                                <i class="fas fa-exchange-alt text-green-600"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <p class="text-sm text-gray-600">Current Ratio: <?= number_format($current_ratio, 2) ?></p>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Total Equity</p>
                                <p class="text-2xl font-bold text-gray-800">MWK <?= number_format($total_equity, 2) ?></p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-purple-100 to-purple-200 flex items-center justify-center">
                                <i class="fas fa-hand-holding-usd text-purple-600"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <p class="text-sm text-gray-600"><?= number_format($equity_ratio, 1) ?>% of total assets</p>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Financial Health</p>
                                <p class="text-2xl font-bold text-green-600">Excellent</p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-yellow-100 to-yellow-200 flex items-center justify-center">
                                <i class="fas fa-heart text-yellow-600"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <div class="progress-bar">
                                <div class="progress-fill bg-gradient-to-r from-green-400 to-emerald-500" style="width: 85%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Balance Sheet Display -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Assets Column -->
                <div class="lg:col-span-2">
                    <div class="glass-card hover-lift overflow-hidden">
                        <div class="glass-card-header p-6">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="text-xl font-bold text-gray-800">Assets</h3>
                                    <p class="text-gray-600">What the company owns</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-lg font-bold text-gray-800">Total: MWK <?= number_format($total_assets, 2) ?></p>
                                    <p class="text-sm text-green-600 flex items-center justify-end">
                                        <i class="fas fa-arrow-up mr-1"></i>
                                        12.5% increase
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="p-6">
                            <!-- Current Assets -->
                            <div class="mb-8">
                                <h4 class="font-bold text-lg text-gray-800 mb-4 flex items-center">
                                    <div class="w-8 h-8 rounded-lg bg-gradient-to-r from-blue-100 to-blue-200 flex items-center justify-center mr-3">
                                        <i class="fas fa-bolt text-blue-600"></i>
                                    </div>
                                    Current Assets
                                    <span class="ml-auto font-medium">MWK <?= number_format($total_current_assets, 2) ?></span>
                                </h4>
                                <div class="space-y-3">
                                    <?php foreach ($assets as $asset):
                                        if ($asset['type'] == 'Current Asset'): ?>
                                            <div class="account-card hover-lift p-4" style="border-left-color: <?= $asset['color'] ?>">
                                                <div class="flex items-center justify-between">
                                                    <div class="flex-1">
                                                        <div class="flex items-center">
                                                            <div class="w-8 h-8 rounded-lg" style="background: <?= $asset['color'] ?>20">
                                                                <i class="fas fa-circle text-xs" style="color: <?= $asset['color'] ?>"></i>
                                                            </div>
                                                            <div class="ml-3">
                                                                <p class="font-medium text-gray-800"><?= $asset['name'] ?></p>
                                                                <p class="text-xs text-gray-500">Code: <?= $asset['code'] ?></p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="text-right">
                                                        <p class="font-bold text-gray-800"><?= formatCurrency($asset['balance']) ?></p>
                                                        <p class="text-xs <?= $asset['trend'] == 'up' ? 'text-green-600' : ($asset['trend'] == 'down' ? 'text-red-600' : 'text-gray-500') ?>">
                                                            <?= getTrendIcon($asset['trend']) ?>         <?= ucfirst($asset['trend']) ?>
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; endforeach; ?>
                                </div>
                            </div>
                            
                            <!-- Fixed Assets -->
                            <div>
                                <h4 class="font-bold text-lg text-gray-800 mb-4 flex items-center">
                                    <div class="w-8 h-8 rounded-lg bg-gradient-to-r from-green-100 to-green-200 flex items-center justify-center mr-3">
                                        <i class="fas fa-building text-green-600"></i>
                                    </div>
                                    Fixed Assets
                                    <span class="ml-auto font-medium">MWK <?= number_format($total_fixed_assets, 2) ?></span>
                                </h4>
                                <div class="space-y-3">
                                    <?php foreach ($assets as $asset):
                                        if ($asset['type'] == 'Fixed Asset'): ?>
                                            <div class="account-card hover-lift p-4" style="border-left-color: <?= $asset['color'] ?>">
                                                <div class="flex items-center justify-between">
                                                    <div class="flex-1">
                                                        <div class="flex items-center">
                                                            <div class="w-8 h-8 rounded-lg" style="background: <?= $asset['color'] ?>20">
                                                                <i class="fas fa-square text-xs" style="color: <?= $asset['color'] ?>"></i>
                                                            </div>
                                                            <div class="ml-3">
                                                                <p class="font-medium text-gray-800"><?= $asset['name'] ?></p>
                                                                <p class="text-xs text-gray-500">Code: <?= $asset['code'] ?></p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="text-right">
                                                        <p class="font-bold text-gray-800"><?= formatCurrency($asset['balance']) ?></p>
                                                        <p class="text-xs <?= $asset['trend'] == 'up' ? 'text-green-600' : ($asset['trend'] == 'down' ? 'text-red-600' : 'text-gray-500') ?>">
                                                            <?= getTrendIcon($asset['trend']) ?>         <?= ucfirst($asset['trend']) ?>
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Liabilities & Equity Column -->
                <div class="lg:col-span-1">
                    <div class="glass-card hover-lift overflow-hidden h-full">
                        <div class="glass-card-header p-6">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="text-xl font-bold text-gray-800">Liabilities & Equity</h3>
                                    <p class="text-gray-600">What the company owes</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-lg font-bold text-gray-800">Total: MWK <?= number_format($total_liabilities_equity, 2) ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="p-6">
                            <!-- Liabilities -->
                            <div class="mb-8">
                                <h4 class="font-bold text-lg text-gray-800 mb-4 flex items-center">
                                    <div class="w-8 h-8 rounded-lg bg-gradient-to-r from-red-100 to-red-200 flex items-center justify-center mr-3">
                                        <i class="fas fa-scale-balanced text-red-600"></i>
                                    </div>
                                    Liabilities
                                    <span class="ml-auto font-medium">MWK <?= number_format($total_liabilities, 2) ?></span>
                                </h4>
                                <div class="space-y-3">
                                    <?php foreach ($liabilities as $liability): ?>
                                        <div class="account-card hover-lift p-4" style="border-left-color: <?= $liability['color'] ?>">
                                            <div class="flex items-center justify-between">
                                                <div>
                                                    <p class="font-medium text-gray-800"><?= $liability['name'] ?></p>
                                                    <p class="text-xs text-gray-500"><?= $liability['type'] ?></p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="font-bold text-gray-800"><?= formatCurrency($liability['balance']) ?></p>
                                                    <p class="text-xs <?= $liability['trend'] == 'down' ? 'text-green-600' : 'text-gray-500' ?>">
                                                        <?= getTrendIcon($liability['trend']) ?>
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            
                            <!-- Equity -->
                            <div>
                                <h4 class="font-bold text-lg text-gray-800 mb-4 flex items-center">
                                    <div class="w-8 h-8 rounded-lg bg-gradient-to-r from-purple-100 to-purple-200 flex items-center justify-center mr-3">
                                        <i class="fas fa-hand-holding-usd text-purple-600"></i>
                                    </div>
                                    Equity
                                    <span class="ml-auto font-medium">MWK <?= number_format($total_equity, 2) ?></span>
                                </h4>
                                <div class="space-y-3">
                                    <?php foreach ($equity as $equity_item): ?>
                                        <div class="account-card hover-lift p-4" style="border-left-color: <?= $equity_item['color'] ?>">
                                            <div class="flex items-center justify-between">
                                                <div>
                                                    <p class="font-medium text-gray-800"><?= $equity_item['name'] ?></p>
                                                    <p class="text-xs text-gray-500"><?= $equity_item['type'] ?></p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="font-bold text-gray-800"><?= formatCurrency($equity_item['balance']) ?></p>
                                                    <p class="text-xs <?= $equity_item['trend'] == 'up' ? 'text-green-600' : 'text-gray-500' ?>">
                                                        <?= getTrendIcon($equity_item['trend']) ?>
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Charts & Additional Features -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <!-- Assets Composition Chart -->
                <div class="glass-card hover-lift p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-bold text-gray-800">Assets Composition</h3>
                        <button onclick="viewAssetsAnalysis()" class="text-sm text-blue-600 hover:text-blue-800 flex items-center">
                            <span>View Analysis</span>
                            <i class="fas fa-arrow-right ml-1"></i>
                        </button>
                    </div>
                    <div class="chart-container">
                        <canvas id="assetsChart"></canvas>
                    </div>
                </div>

                <!-- Financial Health Dashboard -->
                <div class="glass-card hover-lift p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-bold text-gray-800">Financial Health Dashboard</h3>
                        <div class="flex gap-2">
                            <button onclick="generateHealthReport()" class="text-sm bg-blue-50 text-blue-600 px-3 py-1 rounded-lg hover:bg-blue-100">
                                Generate Report
                            </button>
                            <button onclick="shareHealthMetrics()" class="text-sm bg-green-50 text-green-600 px-3 py-1 rounded-lg hover:bg-green-100">
                                Share
                            </button>
                        </div>
                    </div>
                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Current Ratio</span>
                                <span class="text-sm font-bold <?= $current_ratio >= 1.5 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= number_format($current_ratio, 2) ?>
                                </span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill bg-gradient-to-r from-blue-500 to-blue-600" style="width: <?= min(100, ($current_ratio / 3) * 100) ?>%"></div>
                            </div>
                        </div>
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Debt to Equity</span>
                                <span class="text-sm font-bold <?= $debt_to_equity <= 2 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= number_format($debt_to_equity, 2) ?>
                                </span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill bg-gradient-to-r from-purple-500 to-purple-600" style="width: <?= min(100, ($debt_to_equity / 4) * 100) ?>%"></div>
                            </div>
                        </div>
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Equity Ratio</span>
                                <span class="text-sm font-bold text-green-600">
                                    <?= number_format($equity_ratio, 1) ?>%
                                </span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill bg-gradient-to-r from-green-500 to-green-600" style="width: <?= $equity_ratio ?>%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Panel -->
            <div class="glass-card p-6 mb-8">
                <h3 class="text-lg font-bold text-gray-800 mb-6">Balance Sheet Actions</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <a href="print_balance_sheet.php" target="_blank"
                        class="action-btn group bg-gradient-to-r from-blue-50 to-blue-100 p-5 rounded-xl hover:from-blue-100 hover:to-blue-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-blue-500 to-blue-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-print text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Print Report</h4>
                        <p class="text-sm text-gray-600">High quality print version</p>
                    </a>
                    
                    <a href="send_balance_sheet.php"
                        class="action-btn group bg-gradient-to-r from-green-50 to-green-100 p-5 rounded-xl hover:from-green-100 hover:to-green-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-green-500 to-green-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-paper-plane text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Send Report</h4>
                        <p class="text-sm text-gray-600">Email to stakeholders</p>
                    </a>
                    
                    <a href="compare_balance_sheet.php"
                        class="action-btn group bg-gradient-to-r from-purple-50 to-purple-100 p-5 rounded-xl hover:from-purple-100 hover:to-purple-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-purple-500 to-purple-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-exchange-alt text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Compare Periods</h4>
                        <p class="text-sm text-gray-600">Historical analysis</p>
                    </a>
                    
                    <a href="schedule_balance_sheet.php"
                        class="action-btn group bg-gradient-to-r from-yellow-50 to-yellow-100 p-5 rounded-xl hover:from-yellow-100 hover:to-yellow-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-yellow-500 to-yellow-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-clock text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Schedule Reports</h4>
                        <p class="text-sm text-gray-600">Auto-generate & send</p>
                    </a>
                </div>
            </div>

            <!-- Quick Insights -->
            <div class="glass-card p-6">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-bold text-gray-800">Quick Insights</h3>
                    <button onclick="generateInsightsReport()" class="text-sm bg-gradient-to-r from-blue-500 to-blue-600 text-white px-4 py-2 rounded-lg hover:opacity-90">
                        Generate Full Insights
                    </button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                <i class="fas fa-chart-line text-blue-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Growth Trend</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">Assets increased by 12.5% this period</p>
                        <div class="flex items-center text-sm text-green-600">
                            <i class="fas fa-arrow-up mr-1"></i>
                            <span>Positive growth trajectory</span>
                        </div>
                    </div>
                    
                    <div class="bg-gradient-to-br from-green-50 to-green-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                                <i class="fas fa-shield-alt text-green-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Financial Stability</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">Strong equity base with healthy ratios</p>
                        <div class="flex items-center text-sm text-green-600">
                            <i class="fas fa-check-circle mr-1"></i>
                            <span>Excellent financial health</span>
                        </div>
                    </div>
                    
                    <div class="bg-gradient-to-br from-purple-50 to-purple-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center mr-3">
                                <i class="fas fa-lightbulb text-purple-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Recommendations</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">Consider reducing short-term liabilities</p>
                        <a href="recommendations.php" class="text-sm text-purple-600 hover:text-purple-800 flex items-center">
                            <span>View all recommendations</span>
                            <i class="fas fa-arrow-right ml-1"></i>
                        </a>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Floating Action Button -->
    <div class="fixed bottom-6 right-6 flex flex-col items-end gap-3 no-print">
        <div class="flex items-center gap-3">
            <div class="bg-white rounded-full shadow-xl p-3 opacity-0 transform translate-x-4 transition-all duration-300" id="quickActions">
                <div class="flex gap-2">
                    <button onclick="quickSave()" class="w-10 h-10 rounded-full bg-blue-100 text-blue-600 hover:bg-blue-200 transition-colors flex items-center justify-center">
                        <i class="fas fa-save"></i>
                    </button>
                    <button onclick="quickBookmark()" class="w-10 h-10 rounded-full bg-yellow-100 text-yellow-600 hover:bg-yellow-200 transition-colors flex items-center justify-center">
                        <i class="far fa-bookmark"></i>
                    </button>
                    <button onclick="quickShare()" class="w-10 h-10 rounded-full bg-green-100 text-green-600 hover:bg-green-200 transition-colors flex items-center justify-center">
                        <i class="fas fa-share-alt"></i>
                    </button>
                </div>
            </div>
            <button onclick="toggleQuickActions()"
                class="w-14 h-14 rounded-full bg-gradient-to-r from-blue-600 to-purple-600 text-white shadow-xl hover:shadow-2xl transition-all flex items-center justify-center">
                <i class="fas fa-plus text-xl"></i>
            </button>
        </div>
    </div>

    <script>
        // Initialize Charts
        document.addEventListener('DOMContentLoaded', function() {
            // Assets Chart
            const assetsCtx = document.getElementById('assetsChart').getContext('2d');
            new Chart(assetsCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Current Assets', 'Fixed Assets'],
                    datasets: [{
                        data: [<?= $total_current_assets ?>, <?= $total_fixed_assets ?>],
                        backgroundColor: ['#3b82f6', '#10b981'],
                        borderWidth: 0,
                        hoverOffset: 15
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '70%',
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 20,
                                usePointStyle: true
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const value = context.raw;
                                    const total = <?= $total_assets ?>;
                                    const percentage = ((value / total) * 100).toFixed(1);
                                    return `${context.label}: MWK ${value.toLocaleString()} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });

            // Animate progress bars
            setTimeout(() => {
                document.querySelectorAll('.progress-fill').forEach(bar => {
                    bar.classList.add('timeline-animation');
                });
            }, 500);
        });

        // Toggle Profile Menu
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }

        // Toggle Quick Actions
        function toggleQuickActions() {
            const actions = document.getElementById('quickActions');
            actions.classList.toggle('opacity-0');
            actions.classList.toggle('translate-x-4');
            actions.classList.toggle('opacity-100');
            actions.classList.toggle('translate-x-0');
        }

        // Quick Actions
        function quickAction(action) {
            switch(action) {
                case 'refresh':
                    showNotification('Refreshing balance sheet data...', 'info');
                    setTimeout(() => location.reload(), 1000);
                    break;
                case 'bookmark':
                    showNotification('Bookmark added to Balance Sheet', 'success');
                    break;
                case 'share':
                    showNotification('Sharing options opened', 'info');
                    break;
            }
        }

        function quickSave() {
            showNotification('Balance Sheet saved successfully', 'success');
        }

        function quickBookmark() {
            showNotification('Added to bookmarks', 'success');
        }

        function quickShare() {
            showNotification('Share dialog opened', 'info');
        }

        // Main Action Functions
        function viewDetailedReport() {
            window.open('detailed_balance_sheet.php?period=<?= date('Y-m') ?>', '_blank');
        }

        function viewAssetsAnalysis() {
            window.open('assets_analysis.php', '_blank');
        }

        function generateHealthReport() {
            window.open('financial_health_report.php', '_blank');
        }

        function shareHealthMetrics() {
            showNotification('Sharing financial health metrics...', 'info');
        }

        function generateInsightsReport() {
            window.open('insights_report.php', '_blank');
        }

        // Show notification
        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-xl text-white font-medium z-50 transform transition-all duration-300 translate-x-full`;
            
            switch(type) {
                case 'success':
                    notification.className += ' bg-gradient-to-r from-green-500 to-green-600';
                    break;
                case 'info':
                    notification.className += ' bg-gradient-to-r from-blue-500 to-blue-600';
                    break;
                case 'warning':
                    notification.className += ' bg-gradient-to-r from-yellow-500 to-yellow-600';
                    break;
                case 'error':
                    notification.className += ' bg-gradient-to-r from-red-500 to-red-600';
                    break;
            }
            
            notification.innerHTML = `
                <div class="flex items-center">
                    <i class="fas fa-${type === 'success' ? 'check-circle' : 'info-circle'} mr-3"></i>
                    <span>${message}</span>
                </div>
            `;
            
            document.body.appendChild(notification);
            
            // Animate in
            setTimeout(() => {
                notification.classList.remove('translate-x-full');
                notification.classList.add('translate-x-0');
            }, 10);
            
            // Remove after 3 seconds
            setTimeout(() => {
                notification.classList.remove('translate-x-0');
                notification.classList.add('translate-x-full');
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        // Search functionality
        document.querySelector('input[type="text"]').addEventListener('input', function(e) {
            const searchTerm = this.value.toLowerCase();
            const accounts = document.querySelectorAll('.account-card');
            
            accounts.forEach(account => {
                const text = account.textContent.toLowerCase();
                if (text.includes(searchTerm)) {
                    account.style.opacity = '1';
                    account.style.transform = 'scale(1)';
                    account.classList.add('ring-2', 'ring-blue-300');
                } else {
                    account.style.opacity = '0.5';
                    account.style.transform = 'scale(0.98)';
                    account.classList.remove('ring-2', 'ring-blue-300');
                }
            });
        });

        // Auto-refresh notification
        setTimeout(() => {
            if (Math.random() > 0.7) { // 30% chance
                showNotification('Balance sheet data updated in real-time', 'info');
            }
        }, 10000);

        // Balance validation
        function validateBalance() {
            const assets = <?= $total_assets ?>;
            const liabilitiesEquity = <?= $total_liabilities_equity ?>;
            const difference = Math.abs(assets - liabilitiesEquity);
            
            if (difference > 0.01) {
                showNotification(`Balance sheet out of balance by MWK ${difference.toFixed(2)}`, 'warning');
            }
        }

        // Initial validation
        validateBalance();
    </script>
</body>

</html>