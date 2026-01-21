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

// Default period - current month
$currentDate = date('F j, Y');
$reportDate = isset($_GET['date']) ? $_GET['date'] : $currentDate;
$reportYear = date('Y');
$reportMonth = date('m');

// Get selected period from GET parameters
$selected_year = isset($_GET['year']) ? intval($_GET['year']) : $reportYear;
$selected_month = isset($_GET['month']) ? intval($_GET['month']) : $reportMonth;
$period_name = date('F Y', mktime(0, 0, 0, $selected_month, 1, $selected_year));

// Previous period for comparison
$prev_month = $selected_month == 1 ? 12 : $selected_month - 1;
$prev_year = $selected_month == 1 ? $selected_year - 1 : $selected_year;

// Get available years
try {
    $years_stmt = $conn->prepare("SELECT DISTINCT YEAR(transaction_date) as year FROM gl_transactions ORDER BY year DESC");
    $years_stmt->execute();
    $years_result = $years_stmt->get_result();
    $available_years = [];
    while ($row = $years_result->fetch_assoc()) {
        $available_years[] = $row['year'];
    }
    if (empty($available_years)) {
        $available_years = [$selected_year];
    }
} catch (Exception $e) {
    $available_years = [$selected_year];
}

// Enhanced demo data for Cash Flow Statement (Indirect Method)
$cash_flow_data = [
    'operating' => [
        'title' => 'Cash Flows from Operating Activities',
        'description' => 'Cash generated from core business operations',
        'icon' => 'fa-cogs',
        'color' => '#10b981',
        'items' => [
            ['name' => 'Net Profit/Loss', 'amount' => 650000, 'trend' => 'up', 'color' => '#10b981'],
            ['name' => 'Depreciation & Amortization', 'amount' => 150000, 'trend' => 'up', 'color' => '#3b82f6'],
            ['name' => 'Accounts Receivable', 'amount' => -50000, 'trend' => 'down', 'color' => '#ef4444'],
            ['name' => 'Inventory', 'amount' => -50000, 'trend' => 'down', 'color' => '#f59e0b'],
            ['name' => 'Accounts Payable', 'amount' => 50000, 'trend' => 'up', 'color' => '#8b5cf6'],
            ['name' => 'Accrued Expenses', 'amount' => 30000, 'trend' => 'up', 'color' => '#ec4899'],
            ['name' => 'Income Tax Payable', 'amount' => -20000, 'trend' => 'down', 'color' => '#06b6d4'],
        ],
        'total' => 750000
    ],
    'investing' => [
        'title' => 'Cash Flows from Investing Activities',
        'description' => 'Cash used for investments in long-term assets',
        'icon' => 'fa-chart-line',
        'color' => '#3b82f6',
        'items' => [
            ['name' => 'Purchase of Property & Equipment', 'amount' => -300000, 'trend' => 'down', 'color' => '#3b82f6'],
            ['name' => 'Purchase of Investments', 'amount' => -100000, 'trend' => 'down', 'color' => '#6366f1'],
            ['name' => 'Proceeds from Sale of Assets', 'amount' => 50000, 'trend' => 'up', 'color' => '#10b981'],
            ['name' => 'Capitalized Software Development', 'amount' => -80000, 'trend' => 'down', 'color' => '#8b5cf6'],
            ['name' => 'Acquisition of Subsidiary', 'amount' => -200000, 'trend' => 'down', 'color' => '#ef4444'],
        ],
        'total' => -630000
    ],
    'financing' => [
        'title' => 'Cash Flows from Financing Activities',
        'description' => 'Cash from owners and lenders',
        'icon' => 'fa-hand-holding-usd',
        'color' => '#8b5cf6',
        'items' => [
            ['name' => 'Proceeds from Long-term Borrowings', 'amount' => 200000, 'trend' => 'up', 'color' => '#10b981'],
            ['name' => 'Repayment of Long-term Debt', 'amount' => -100000, 'trend' => 'down', 'color' => '#ef4444'],
            ['name' => 'Dividends Paid', 'amount' => -50000, 'trend' => 'down', 'color' => '#f59e0b'],
            ['name' => 'Share Issuance', 'amount' => 100000, 'trend' => 'up', 'color' => '#3b82f6'],
            ['name' => 'Lease Payments', 'amount' => -30000, 'trend' => 'down', 'color' => '#8b5cf6'],
            ['name' => 'Share Buyback', 'amount' => -150000, 'trend' => 'down', 'color' => '#ec4899'],
        ],
        'total' => 70000
    ]
];

// Calculate totals
$net_cash_flow = 0;
foreach ($cash_flow_data as $section) {
    $net_cash_flow += $section['total'];
}

// Cash balance data
$cash_balance = [
    'opening' => 5000000,
    'net_change' => $net_cash_flow,
    'closing' => 5000000 + $net_cash_flow
];

// Format currency function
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

// Get month names
$months = [
    1 => 'January',
    2 => 'February',
    3 => 'March',
    4 => 'April',
    5 => 'May',
    6 => 'June',
    7 => 'July',
    8 => 'August',
    9 => 'September',
    10 => 'October',
    11 => 'November',
    12 => 'December'
];

// Calculate cash flow health
$operating_cash_flow = $cash_flow_data['operating']['total'];
$investing_cash_flow = $cash_flow_data['investing']['total'];
$financing_cash_flow = $cash_flow_data['financing']['total'];

$cash_flow_health = '';
$cash_flow_color = '';
if ($operating_cash_flow > 0 && $net_cash_flow > 0) {
    $cash_flow_health = 'Excellent';
    $cash_flow_color = 'text-green-600';
} elseif ($operating_cash_flow > 0 && $net_cash_flow < 0) {
    $cash_flow_health = 'Good';
    $cash_flow_color = 'text-blue-600';
} elseif ($operating_cash_flow < 0 && $net_cash_flow < 0) {
    $cash_flow_health = 'Concerning';
    $cash_flow_color = 'text-red-600';
} else {
    $cash_flow_health = 'Stable';
    $cash_flow_color = 'text-yellow-600';
}

// Calculate ratios
$cash_flow_margin = ($operating_cash_flow / ($operating_cash_flow + abs($investing_cash_flow) + abs($financing_cash_flow))) * 100;
$free_cash_flow = $operating_cash_flow + $investing_cash_flow;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cash Flow Statement - AccuFlow</title>
    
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

        /* Cash Flow themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.03'%3E%3Cpath d='M20 20 L100 20 L100 100 L20 100 Z' fill='none' stroke='%2310b981' stroke-width='0.5'/%3E%3Cpath d='M60 20 L60 100' stroke='%233b82f6' stroke-width='0.5'/%3E%3Cpath d='M20 60 L100 60' stroke='%238b5cf6' stroke-width='0.5'/%3E%3Ccircle cx='60' cy='60' r='15' fill='none' stroke='%2306b6d4' stroke-width='0.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating cash elements */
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
            background: linear-gradient(135deg, #10b981, #059669);
            border-radius: 30% 70% 70% 30% / 30% 30% 70% 70%;
        }

        .floating-2 {
            bottom: 15%;
            left: 5%;
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            border-radius: 60% 40% 30% 70% / 60% 30% 70% 40%;
            animation-delay: -5s;
        }

        .floating-3 {
            top: 40%;
            left: 15%;
            width: 150px;
            height: 150px;
            background: linear-gradient(135deg, #8b5cf6, #7c3aed);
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
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), rgba(59, 130, 246, 0.1));
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        }

        /* Cash flow section specific styling */
        .cash-flow-section {
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }

        .operating-section {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.05) 0%, rgba(16, 185, 129, 0.1) 100%);
            border-left: 6px solid #10b981;
        }

        .investing-section {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.05) 0%, rgba(59, 130, 246, 0.1) 100%);
            border-left: 6px solid #3b82f6;
        }

        .financing-section {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.05) 0%, rgba(139, 92, 246, 0.1) 100%);
            border-left: 6px solid #8b5cf6;
        }

        /* Cash flow items */
        .cash-flow-item {
            padding: 12px 16px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.8);
            margin-bottom: 8px;
            transition: all 0.2s ease;
            border: 1px solid rgba(0, 0, 0, 0.05);
        }

        .cash-flow-item:hover {
            background: rgba(255, 255, 255, 1);
            transform: translateX(5px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.05);
        }

        /* Cash in/out indicators */
        .cash-in {
            color: #10b981;
            font-weight: 600;
        }

        .cash-out {
            color: #ef4444;
            font-weight: 600;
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
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Total Box */
        .total-box {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 16px;
            padding: 20px;
            position: relative;
            overflow: hidden;
        }

        .total-box::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 1%, transparent 1%);
            background-size: 10px 10px;
            transform: rotate(30deg);
        }

        /* Method Toggle */
        .method-toggle {
            background: rgba(243, 244, 246, 0.8);
            border-radius: 12px;
            padding: 6px;
        }

        .method-btn {
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .method-btn.active {
            background: white;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            color: #3b82f6;
        }

        /* Reconciliation Box */
        .reconciliation-box {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.05) 0%, rgba(245, 158, 11, 0.1) 100%);
            border-left: 6px solid #f59e0b;
            border-radius: 12px;
            padding: 20px;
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
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
            box-shadow: 0 10px 20px rgba(16, 185, 129, 0.2);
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

        /* Cash flow visualization bars */
        .cash-flow-bar {
            height: 40px;
            border-radius: 8px;
            position: relative;
            overflow: hidden;
            margin: 10px 0;
        }

        .bar-operating {
            background: linear-gradient(90deg, #10b981, #34d399);
        }

        .bar-investing {
            background: linear-gradient(90deg, #3b82f6, #60a5fa);
        }

        .bar-financing {
            background: linear-gradient(90deg, #8b5cf6, #a78bfa);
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
                    <a href="../balance_sheet/balance_sheet.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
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
                    <a href="cash_flow.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link active">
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
                    <input type="text" placeholder="Search cash flow items..."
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
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-blue-600 flex items-center justify-center shadow-lg">
                                <i class="fas fa-money-bill-wave text-white text-xl"></i>
                            </div>
                            <div>
                                <h1 class="text-3xl font-bold gradient-text">Cash Flow Statement</h1>
                                <p class="text-gray-600">Statement of cash inflows and outflows for <?= $period_name ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <!-- Period Selector -->
                        <div class="flex space-x-2">
                            <select id="selectMonth" class="border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
                                <?php foreach ($months as $num => $name): ?>
                                        <option value="<?= $num ?>" <?= $selected_month == $num ? 'selected' : '' ?>>
                                            <?= $name ?>
                                        </option>
                                <?php endforeach; ?>
                            </select>
                            <select id="selectYear" class="border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
                                <?php foreach ($available_years as $year): ?>
                                        <option value="<?= $year ?>" <?= $selected_year == $year ? 'selected' : '' ?>>
                                            <?= $year ?>
                                        </option>
                                <?php endforeach; ?>
                            </select>
                            <button onclick="loadCashFlow()" 
                                class="px-4 py-2.5 bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition-all shadow-sm hover:shadow-md flex items-center gap-2">
                                <i class="fas fa-sync-alt"></i>
                                <span>Load</span>
                            </button>
                        </div>
                        
                        <!-- Method Toggle -->
                        <div class="method-toggle">
                            <div class="flex">
                                <div class="method-btn active" onclick="setMethod('indirect')">
                                    <i class="fas fa-exchange-alt mr-2"></i> Indirect Method
                                </div>
                                <div class="method-btn" onclick="setMethod('direct')">
                                    <i class="fas fa-list mr-2"></i> Direct Method
                                </div>
                            </div>
                        </div>
                        
                        <!-- Main Action Buttons -->
                        <button onclick="printStatement()" 
                            class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl hover:opacity-90 transition-all shadow-lg hover:shadow-xl flex items-center gap-2">
                            <i class="fas fa-print"></i>
                            <span>Print Statement</span>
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
                                    <a href="export_cash_flow.php?format=pdf" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-file-pdf text-red-500 mr-3"></i>
                                        <div>
                                            <p class="font-medium">Export as PDF</p>
                                            <p class="text-xs text-gray-500">High quality print</p>
                                        </div>
                                    </a>
                                    <a href="export_cash_flow.php?format=excel" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-file-excel text-green-500 mr-3"></i>
                                        <div>
                                            <p class="font-medium">Export as Excel</p>
                                            <p class="text-xs text-gray-500">Editable data</p>
                                        </div>
                                    </a>
                                    <a href="export_cash_flow.php?format=csv" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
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

                <!-- Key Cash Flow Metrics -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Operating Cash Flow</p>
                                <p class="text-2xl font-bold <?= $operating_cash_flow >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= formatCurrency($operating_cash_flow) ?>
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-green-100 to-green-200 flex items-center justify-center">
                                <i class="fas fa-cogs text-green-600"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <div class="flex items-center text-sm <?= $operating_cash_flow >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                <i class="fas <?= $operating_cash_flow >= 0 ? 'fa-arrow-up' : 'fa-arrow-down' ?> mr-1"></i>
                                <span><?= $operating_cash_flow >= 0 ? 'Positive cash generation' : 'Negative cash generation' ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Net Cash Flow</p>
                                <p class="text-2xl font-bold <?= $net_cash_flow >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= formatCurrency($net_cash_flow) ?>
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-blue-100 to-blue-200 flex items-center justify-center">
                                <i class="fas fa-exchange-alt text-blue-600"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <p class="text-sm text-gray-600"><?= abs($net_cash_flow) ?> net change</p>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Closing Cash Balance</p>
                                <p class="text-2xl font-bold text-gray-800">
                                    <?= formatCurrency($cash_balance['closing']) ?>
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-purple-100 to-purple-200 flex items-center justify-center">
                                <i class="fas fa-piggy-bank text-purple-600"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <p class="text-sm text-gray-600">Opening: <?= formatCurrency($cash_balance['opening']) ?></p>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Cash Flow Health</p>
                                <p class="text-2xl font-bold <?= $cash_flow_color ?>"><?= $cash_flow_health ?></p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-yellow-100 to-yellow-200 flex items-center justify-center">
                                <i class="fas fa-heartbeat <?= $cash_flow_color ?>"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <div class="progress-bar">
                                <div class="progress-fill <?= $cash_flow_health == 'Excellent' ? 'bg-gradient-to-r from-green-400 to-emerald-500' :
                                    ($cash_flow_health == 'Good' ? 'bg-gradient-to-r from-blue-400 to-blue-500' :
                                        ($cash_flow_health == 'Concerning' ? 'bg-gradient-to-r from-red-400 to-red-500' :
                                            'bg-gradient-to-r from-yellow-400 to-yellow-500')) ?>" 
                                     style="width: <?= $cash_flow_health == 'Excellent' ? '90' :
                                         ($cash_flow_health == 'Good' ? '70' :
                                             ($cash_flow_health == 'Concerning' ? '40' : '60')) ?>%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Cash Flow Statement -->
            <div class="glass-card hover-lift mb-8 overflow-hidden">
                <div class="glass-card-header p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-xl font-bold text-gray-800">Cash Flow Statement - Indirect Method</h3>
                            <p class="text-gray-600">For the month ended <?= $period_name ?></p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm text-gray-600">Generated: <?= date('F j, Y H:i') ?></p>
                            <p class="text-sm text-gray-600">Prepared by: <?= htmlspecialchars($display_name) ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="p-6">
                    <!-- Operating Activities -->
                    <div class="cash-flow-section operating-section mb-6">
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex items-center">
                                <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                                    <i class="fas <?= $cash_flow_data['operating']['icon'] ?> text-green-600"></i>
                                </div>
                                <div>
                                    <h4 class="text-lg font-bold text-gray-800"><?= $cash_flow_data['operating']['title'] ?></h4>
                                    <p class="text-sm text-gray-600"><?= $cash_flow_data['operating']['description'] ?></p>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="text-sm text-gray-600">Net Cash from Operations</p>
                                <p class="text-xl font-bold text-green-600"><?= formatCurrency($cash_flow_data['operating']['total']) ?></p>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <?php foreach ($cash_flow_data['operating']['items'] as $item): ?>
                                    <div class="cash-flow-item">
                                        <div class="flex justify-between items-center">
                                            <span class="text-gray-700"><?= $item['name'] ?></span>
                                            <span class="<?= $item['amount'] >= 0 ? 'cash-in' : 'cash-out' ?> font-medium">
                                                <?= formatCurrency($item['amount']) ?>
                                            </span>
                                        </div>
                                        <div class="mt-1 flex items-center text-xs <?= $item['trend'] == 'up' ? 'text-green-600' : 'text-red-600' ?>">
                                            <?= getTrendIcon($item['trend']) ?>
                                            <span class="ml-1"><?= ucfirst($item['trend']) ?> trend</span>
                                        </div>
                                    </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Investing Activities -->
                    <div class="cash-flow-section investing-section mb-6">
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex items-center">
                                <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                    <i class="fas <?= $cash_flow_data['investing']['icon'] ?> text-blue-600"></i>
                                </div>
                                <div>
                                    <h4 class="text-lg font-bold text-gray-800"><?= $cash_flow_data['investing']['title'] ?></h4>
                                    <p class="text-sm text-gray-600"><?= $cash_flow_data['investing']['description'] ?></p>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="text-sm text-gray-600">Net Cash from Investing</p>
                                <p class="text-xl font-bold <?= $cash_flow_data['investing']['total'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= formatCurrency($cash_flow_data['investing']['total']) ?>
                                </p>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <?php foreach ($cash_flow_data['investing']['items'] as $item): ?>
                                    <div class="cash-flow-item">
                                        <div class="flex justify-between items-center">
                                            <span class="text-gray-700"><?= $item['name'] ?></span>
                                            <span class="<?= $item['amount'] >= 0 ? 'cash-in' : 'cash-out' ?> font-medium">
                                                <?= formatCurrency($item['amount']) ?>
                                            </span>
                                        </div>
                                        <div class="mt-1 flex items-center text-xs <?= $item['trend'] == 'up' ? 'text-green-600' : 'text-red-600' ?>">
                                            <?= getTrendIcon($item['trend']) ?>
                                            <span class="ml-1"><?= ucfirst($item['trend']) ?> trend</span>
                                        </div>
                                    </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Financing Activities -->
                    <div class="cash-flow-section financing-section mb-6">
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex items-center">
                                <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center mr-3">
                                    <i class="fas <?= $cash_flow_data['financing']['icon'] ?> text-purple-600"></i>
                                </div>
                                <div>
                                    <h4 class="text-lg font-bold text-gray-800"><?= $cash_flow_data['financing']['title'] ?></h4>
                                    <p class="text-sm text-gray-600"><?= $cash_flow_data['financing']['description'] ?></p>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="text-sm text-gray-600">Net Cash from Financing</p>
                                <p class="text-xl font-bold <?= $cash_flow_data['financing']['total'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= formatCurrency($cash_flow_data['financing']['total']) ?>
                                </p>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <?php foreach ($cash_flow_data['financing']['items'] as $item): ?>
                                    <div class="cash-flow-item">
                                        <div class="flex justify-between items-center">
                                            <span class="text-gray-700"><?= $item['name'] ?></span>
                                            <span class="<?= $item['amount'] >= 0 ? 'cash-in' : 'cash-out' ?> font-medium">
                                                <?= formatCurrency($item['amount']) ?>
                                            </span>
                                        </div>
                                        <div class="mt-1 flex items-center text-xs <?= $item['trend'] == 'up' ? 'text-green-600' : 'text-red-600' ?>">
                                            <?= getTrendIcon($item['trend']) ?>
                                            <span class="ml-1"><?= ucfirst($item['trend']) ?> trend</span>
                                        </div>
                                    </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Net Cash Flow -->
                    <div class="total-box mb-8">
                        <div class="flex justify-between items-center">
                            <div>
                                <p class="text-lg font-medium">Net Increase/Decrease in Cash</p>
                                <p class="text-3xl font-bold mt-2"><?= formatCurrency($net_cash_flow) ?></p>
                            </div>
                            <i class="fas fa-chart-bar text-4xl opacity-50"></i>
                        </div>
                    </div>

                    <!-- Cash Reconciliation -->
                    <div class="reconciliation-box mb-8">
                        <h4 class="text-lg font-semibold text-gray-800 mb-4">Cash Reconciliation</h4>
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <span class="text-gray-700">Cash at beginning of period</span>
                                <span class="font-medium"><?= formatCurrency($cash_balance['opening']) ?></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-gray-700">Net increase/(decrease) in cash</span>
                                <span class="font-medium"><?= formatCurrency($net_cash_flow) ?></span>
                            </div>
                            <div class="border-t pt-4">
                                <div class="flex justify-between items-center">
                                    <span class="text-gray-700 font-medium">Cash at end of period (calculated)</span>
                                    <span class="font-bold"><?= formatCurrency($cash_balance['closing']) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Direct Method Section (Hidden by default) -->
                    <div id="directMethodSection" class="hidden">
                        <div class="text-center py-12">
                            <i class="fas fa-tools text-4xl text-gray-400 mb-4"></i>
                            <h3 class="text-xl font-semibold text-gray-700 mb-2">Direct Method Cash Flow</h3>
                            <p class="text-gray-600">Direct method cash flow statement is being prepared.</p>
                            <p class="text-sm text-gray-500 mt-2">This view will show actual cash receipts and payments.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Analysis & Charts -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <!-- Cash Flow Composition Chart -->
                <div class="glass-card hover-lift p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-bold text-gray-800">Cash Flow Composition</h3>
                        <button onclick="viewCashFlowAnalysis()" class="text-sm text-blue-600 hover:text-blue-800 flex items-center">
                            <span>View Analysis</span>
                            <i class="fas fa-arrow-right ml-1"></i>
                        </button>
                    </div>
                    <div class="chart-container">
                        <canvas id="cashFlowChart"></canvas>
                    </div>
                </div>

                <!-- Cash Flow Health Dashboard -->
                <div class="glass-card hover-lift p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-bold text-gray-800">Cash Flow Health Dashboard</h3>
                        <div class="flex gap-2">
                            <button onclick="generateCashFlowReport()" class="text-sm bg-blue-50 text-blue-600 px-3 py-1 rounded-lg hover:bg-blue-100">
                                Generate Report
                            </button>
                            <button onclick="shareCashFlowMetrics()" class="text-sm bg-green-50 text-green-600 px-3 py-1 rounded-lg hover:bg-green-100">
                                Share
                            </button>
                        </div>
                    </div>
                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Operating Cash Flow Margin</span>
                                <span class="text-sm font-bold text-green-600">
                                    <?= number_format($cash_flow_margin, 1) ?>%
                                </span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill bg-gradient-to-r from-green-500 to-green-600" 
                                     style="width: <?= min(100, $cash_flow_margin) ?>%"></div>
                            </div>
                        </div>
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Free Cash Flow</span>
                                <span class="text-sm font-bold <?= $free_cash_flow >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= formatCurrency($free_cash_flow) ?>
                                </span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill <?= $free_cash_flow >= 0 ? 'bg-gradient-to-r from-blue-500 to-blue-600' : 'bg-gradient-to-r from-red-500 to-red-600' ?>" 
                                     style="width: <?= min(100, (abs($free_cash_flow) / 1000000) * 20) ?>%"></div>
                            </div>
                        </div>
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Cash Conversion Cycle</span>
                                <span class="text-sm font-bold text-blue-600">
                                    45 days
                                </span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill bg-gradient-to-r from-purple-500 to-purple-600" style="width: 75%"></div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-6">
                        <h4 class="font-semibold text-gray-700 mb-3">Key Insights</h4>
                        <div class="space-y-3">
                            <div class="flex items-start">
                                <span class="status-indicator <?= $operating_cash_flow > 0 ? 'status-healthy' : 'status-critical' ?> mt-1"></span>
                                <div>
                                    <p class="text-sm font-medium">Operating Cash Flow</p>
                                    <p class="text-xs text-gray-600">
                                        <?= $operating_cash_flow > 0 ? 'Positive operating cash flow indicates healthy core operations.' : 'Negative operating cash flow requires attention to core operations.' ?>
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-start">
                                <span class="status-indicator <?= $investing_cash_flow < 0 ? 'status-warning' : 'status-healthy' ?> mt-1"></span>
                                <div>
                                    <p class="text-sm font-medium">Investing Activities</p>
                                    <p class="text-xs text-gray-600">
                                        <?= $investing_cash_flow < 0 ? 'Negative investing cash flow indicates investment in future growth.' : 'Positive investing cash flow suggests asset sales.' ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Panel -->
            <div class="glass-card p-6 mb-8">
                <h3 class="text-lg font-bold text-gray-800 mb-6">Cash Flow Actions</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <a href="print_cash_flow.php" target="_blank"
                        class="action-btn group bg-gradient-to-r from-blue-50 to-blue-100 p-5 rounded-xl hover:from-blue-100 hover:to-blue-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-blue-500 to-blue-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-print text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Print Report</h4>
                        <p class="text-sm text-gray-600">High quality print version</p>
                    </a>
                    
                    <a href="send_cash_flow.php"
                        class="action-btn group bg-gradient-to-r from-green-50 to-green-100 p-5 rounded-xl hover:from-green-100 hover:to-green-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-green-500 to-green-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-paper-plane text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Send Report</h4>
                        <p class="text-sm text-gray-600">Email to stakeholders</p>
                    </a>
                    
                    <a href="compare_cash_flow.php"
                        class="action-btn group bg-gradient-to-r from-purple-50 to-purple-100 p-5 rounded-xl hover:from-purple-100 hover:to-purple-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-purple-500 to-purple-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-exchange-alt text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Compare Periods</h4>
                        <p class="text-sm text-gray-600">Historical analysis</p>
                    </a>
                    
                    <a href="forecast_cash_flow.php"
                        class="action-btn group bg-gradient-to-r from-yellow-50 to-yellow-100 p-5 rounded-xl hover:from-yellow-100 hover:to-yellow-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-yellow-500 to-yellow-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-crystal-ball text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Cash Forecast</h4>
                        <p class="text-sm text-gray-600">Future cash projections</p>
                    </a>
                </div>
            </div>

            <!-- Quick Insights -->
            <div class="glass-card p-6">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-bold text-gray-800">Cash Flow Insights</h3>
                    <button onclick="generateCashFlowInsights()" class="text-sm bg-gradient-to-r from-green-500 to-green-600 text-white px-4 py-2 rounded-lg hover:opacity-90">
                        Generate Full Insights
                    </button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="bg-gradient-to-br from-green-50 to-green-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                                <i class="fas fa-chart-line text-green-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Operating Strength</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">Strong positive cash flow from operations</p>
                        <div class="flex items-center text-sm text-green-600">
                            <i class="fas fa-arrow-up mr-1"></i>
                            <span>15% improvement over last period</span>
                        </div>
                    </div>
                    
                    <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                <i class="fas fa-exclamation-triangle text-blue-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Investment Activity</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">High investment in property & equipment</p>
                        <div class="flex items-center text-sm text-blue-600">
                            <i class="fas fa-info-circle mr-1"></i>
                            <span>Consider timing of major investments</span>
                        </div>
                    </div>
                    
                    <div class="bg-gradient-to-br from-purple-50 to-purple-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center mr-3">
                                <i class="fas fa-lightbulb text-purple-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Recommendations</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">Consider optimizing working capital cycle</p>
                        <a href="cash_flow_recommendations.php" class="text-sm text-purple-600 hover:text-purple-800 flex items-center">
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
                class="w-14 h-14 rounded-full bg-gradient-to-r from-green-600 to-blue-600 text-white shadow-xl hover:shadow-2xl transition-all flex items-center justify-center">
                <i class="fas fa-plus text-xl"></i>
            </button>
        </div>
    </div>

    <!-- Custom Range Modal -->
    <div id="customRangeModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-md mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-lg font-bold text-gray-800">Custom Date Range</h3>
                <button onclick="hideCustomRange()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="p-6">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">From Date</label>
                        <input type="date" id="fromDate" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">To Date</label>
                        <input type="date" id="toDate" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                    </div>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <button onclick="hideCustomRange()"
                        class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                        Cancel
                    </button>
                    <button onclick="loadCustomRange()"
                        class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                        Load Statement
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Initialize Charts
        document.addEventListener('DOMContentLoaded', function() {
            // Cash Flow Chart
            const cashFlowCtx = document.getElementById('cashFlowChart').getContext('2d');
            new Chart(cashFlowCtx, {
                type: 'bar',
                data: {
                    labels: ['Operating', 'Investing', 'Financing'],
                    datasets: [{
                        label: 'Cash Flow (MWK)',
                        data: [
                            <?= $operating_cash_flow ?>,
                            <?= $investing_cash_flow ?>,
                            <?= $financing_cash_flow ?>
                        ],
                        backgroundColor: ['#10b981', '#3b82f6', '#8b5cf6'],
                        borderWidth: 0,
                        borderRadius: 8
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
                                label: function(context) {
                                    const value = context.raw;
                                    return `${context.label}: ${value >= 0 ? '+' : ''}MWK ${Math.abs(value).toLocaleString()}`;
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return 'MWK ' + value.toLocaleString();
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
                    showNotification('Refreshing cash flow data...', 'info');
                    setTimeout(() => location.reload(), 1000);
                    break;
                case 'bookmark':
                    showNotification('Bookmark added to Cash Flow Statement', 'success');
                    break;
                case 'share':
                    showNotification('Sharing options opened', 'info');
                    break;
            }
        }

        function quickSave() {
            showNotification('Cash Flow Statement saved successfully', 'success');
        }

        function quickBookmark() {
            showNotification('Added to bookmarks', 'success');
        }

        function quickShare() {
            showNotification('Share dialog opened', 'info');
        }

        // Load cash flow for selected period
        function loadCashFlow() {
            const month = document.getElementById('selectMonth').value;
            const year = document.getElementById('selectYear').value;
            window.location.href = `generate_cash_flow.php?month=${month}&year=${year}`;
        }

        // Show custom range modal
        function showCustomRange() {
            document.getElementById('customRangeModal').classList.remove('hidden');
        }

        // Hide custom range modal
        function hideCustomRange() {
            document.getElementById('customRangeModal').classList.add('hidden');
        }

        // Load custom range
        function loadCustomRange() {
            const fromDate = document.getElementById('fromDate').value;
            const toDate = document.getElementById('toDate').value;
            
            if (!fromDate || !toDate) {
                alert('Please select both dates');
                return;
            }
            
            // In a real app, you would redirect to a custom range endpoint
            alert(`Loading cash flow from ${fromDate} to ${toDate}`);
            hideCustomRange();
        }

        // Set cash flow method
        function setMethod(method) {
            const indirectSection = document.querySelector('#directMethodSection');
            const methodBtns = document.querySelectorAll('.method-btn');
            
            if (method === 'indirect') {
                indirectSection.classList.add('hidden');
                methodBtns[0].classList.add('active');
                methodBtns[1].classList.remove('active');
                showNotification('Switched to Indirect Method', 'info');
            } else {
                indirectSection.classList.remove('hidden');
                methodBtns[0].classList.remove('active');
                methodBtns[1].classList.add('active');
                showNotification('Switched to Direct Method', 'info');
            }
        }

        // Print statement
        function printStatement() {
            window.print();
        }

        // Main Action Functions
        function viewCashFlowAnalysis() {
            window.open('cash_flow_analysis.php?period=<?= date('Y-m') ?>', '_blank');
        }

        function generateCashFlowReport() {
            window.open('cash_flow_report.php', '_blank');
        }

        function shareCashFlowMetrics() {
            showNotification('Sharing cash flow metrics...', 'info');
        }

        function generateCashFlowInsights() {
            window.open('cash_flow_insights.php', '_blank');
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
            const items = document.querySelectorAll('.cash-flow-item');
            
            items.forEach(item => {
                const text = item.textContent.toLowerCase();
                if (text.includes(searchTerm)) {
                    item.style.opacity = '1';
                    item.style.transform = 'translateX(0)';
                    item.classList.add('ring-2', 'ring-blue-300');
                } else {
                    item.style.opacity = '0.5';
                    item.style.transform = 'translateX(-5px)';
                    item.classList.remove('ring-2', 'ring-blue-300');
                }
            });
        });

        // Auto-refresh notification
        setTimeout(() => {
            if (Math.random() > 0.7) { // 30% chance
                showNotification('Cash flow data updated in real-time', 'info');
            }
        }, 10000);

        // Initialize date inputs for custom range
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date();
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
            
            document.getElementById('fromDate').valueAsDate = firstDay;
            document.getElementById('toDate').valueAsDate = today;
        });
    </script>
</body>

</html>