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

// Default period - current year
$currentDate = date('F j, Y');
$reportDate = isset($_GET['date']) ? $_GET['date'] : $currentDate;
$reportYear = date('Y');

// Get selected period from GET parameters
$selected_year = isset($_GET['year']) ? intval($_GET['year']) : $reportYear;
$selected_quarter = isset($_GET['quarter']) ? intval($_GET['quarter']) : 0; // 0 = Annual
$prev_year = $selected_year - 1;

// Get period name
if ($selected_quarter > 0) {
    $quarters = ['', 'First', 'Second', 'Third', 'Fourth'];
    $period_name = $quarters[$selected_quarter] . ' Quarter ' . $selected_year;
} else {
    $period_name = 'Year ' . $selected_year;
}

// Get available years
try {
    $years_stmt = $conn->prepare("SELECT DISTINCT YEAR(transaction_date) as year FROM gl_transactions ORDER BY year DESC");
    $years_stmt->execute();
    $years_result = $years_stmt->get_result();
    $available_years = [];
    if ($years_result) {
        while ($row = $years_result->fetch_assoc()) {
            $available_years[] = $row['year'];
        }
    }
    if (empty($available_years)) {
        $available_years = [$selected_year];
    }
} catch (Exception $e) {
    $available_years = [$selected_year];
}

// Enhanced demo data for Statement of Changes in Equity
$equity_components = [
    'share_capital' => [
        'name' => 'Share Capital',
        'description' => 'Ordinary shares at nominal value',
        'icon' => 'fa-certificate',
        'color' => '#10b981',
        'opening_balance' => 20000000,
        'movements' => [
            ['type' => 'new_shares', 'amount' => 500000, 'description' => 'Issue of new shares'],
            ['type' => 'bonus_issue', 'amount' => 0, 'description' => 'Bonus issue'],
            ['type' => 'conversion', 'amount' => 0, 'description' => 'Debt to equity conversion'],
        ],
        'closing_balance' => 20500000
    ],
    'share_premium' => [
        'name' => 'Share Premium',
        'description' => 'Amount paid above nominal value',
        'icon' => 'fa-star',
        'color' => '#3b82f6',
        'opening_balance' => 8500000,
        'movements' => [
            ['type' => 'premium', 'amount' => 750000, 'description' => 'Premium on new share issue'],
            ['type' => 'other', 'amount' => 0, 'description' => 'Other premium'],
        ],
        'closing_balance' => 9250000
    ],
    'retained_earnings' => [
        'name' => 'Retained Earnings',
        'description' => 'Accumulated profits/losses',
        'icon' => 'fa-chart-line',
        'color' => '#8b5cf6',
        'opening_balance' => 15200000,
        'movements' => [
            ['type' => 'profit', 'amount' => 6800000, 'description' => 'Profit for the period'],
            ['type' => 'dividends', 'amount' => -1200000, 'description' => 'Dividends declared'],
            ['type' => 'transfer', 'amount' => -500000, 'description' => 'Transfer to legal reserve'],
        ],
        'closing_balance' => 20300000
    ],
    'revaluation_reserve' => [
        'name' => 'Revaluation Reserve',
        'description' => 'Asset revaluation surplus',
        'icon' => 'fa-balance-scale',
        'color' => '#f59e0b',
        'opening_balance' => 3200000,
        'movements' => [
            ['type' => 'property', 'amount' => 800000, 'description' => 'Property revaluation'],
            ['type' => 'equipment', 'amount' => 200000, 'description' => 'Equipment revaluation'],
            ['type' => 'transfer', 'amount' => 0, 'description' => 'Transfer to retained earnings'],
        ],
        'closing_balance' => 4200000
    ],
    'legal_reserve' => [
        'name' => 'Legal Reserve',
        'description' => 'Statutory reserve as per Company Law',
        'icon' => 'fa-gavel',
        'color' => '#ef4444',
        'opening_balance' => 1800000,
        'movements' => [
            ['type' => 'transfer', 'amount' => 500000, 'description' => 'Transfer from retained earnings'],
            ['type' => 'other', 'amount' => 0, 'description' => 'Other additions'],
        ],
        'closing_balance' => 2300000
    ],
    'other_reserves' => [
        'name' => 'Other Reserves',
        'description' => 'Miscellaneous equity reserves',
        'icon' => 'fa-layer-group',
        'color' => '#06b6d4',
        'opening_balance' => 1500000,
        'movements' => [
            ['type' => 'fx', 'amount' => 300000, 'description' => 'Foreign currency translation'],
            ['type' => 'hedging', 'amount' => -100000, 'description' => 'Hedging reserve'],
            ['type' => 'other', 'amount' => 50000, 'description' => 'Other comprehensive income'],
        ],
        'closing_balance' => 1750000
    ]
];

// FIX: Ensure equity_components is always an array
if (!is_array($equity_components)) {
    $equity_components = [];
}

// Calculate totals - FIXED: Check if array exists before foreach
$total_opening_equity = 0;
$total_movements = 0;
$total_closing_equity = 0;

if (is_array($equity_components) && !empty($equity_components)) {
    foreach ($equity_components as $component) {
        if (is_array($component)) {
            $total_opening_equity += isset($component['opening_balance']) ? $component['opening_balance'] : 0;
            $total_closing_equity += isset($component['closing_balance']) ? $component['closing_balance'] : 0;

            if (isset($component['movements']) && is_array($component['movements'])) {
                foreach ($component['movements'] as $movement) {
                    if (is_array($movement)) {
                        $total_movements += isset($movement['amount']) ? $movement['amount'] : 0;
                    }
                }
            }
        }
    }
}

// Verify: Opening + Movements = Closing
$calculated_closing = $total_opening_equity + $total_movements;
$reconciliation_difference = $total_closing_equity - $calculated_closing;

// Format currency function
function formatCurrency($amount)
{
    if ($amount === null) {
        return 'MWK 0.00';
    }
    
    if ($amount < 0) {
        return '<span class="text-red-500">(MWK ' . number_format(abs($amount), 2) . ')</span>';
    }
    return 'MWK ' . number_format($amount, 2);
}

function getMovementIcon($type)
{
    $icons = [
        'new_shares' => 'fa-plus-circle',
        'bonus_issue' => 'fa-gift',
        'conversion' => 'fa-exchange-alt',
        'premium' => 'fa-star',
        'profit' => 'fa-chart-line',
        'dividends' => 'fa-hand-holding-usd',
        'transfer' => 'fa-arrow-right',
        'property' => 'fa-building',
        'equipment' => 'fa-tools',
        'fx' => 'fa-globe',
        'hedging' => 'fa-shield-alt',
        'other' => 'fa-circle'
    ];

    return $icons[$type] ?? 'fa-circle';
}

function getMovementColor($type)
{
    $colors = [
        'new_shares' => '#10b981',
        'bonus_issue' => '#3b82f6',
        'conversion' => '#8b5cf6',
        'premium' => '#f59e0b',
        'profit' => '#10b981',
        'dividends' => '#ef4444',
        'transfer' => '#06b6d4',
        'property' => '#ec4899',
        'equipment' => '#14b8a6',
        'fx' => '#3b82f6',
        'hedging' => '#f97316',
        'other' => '#6b7280'
    ];

    return $colors[$type] ?? '#6b7280';
}

// Calculate key metrics
$net_profit = 0;
$total_dividends = 0;
$total_new_capital = 0;

if (is_array($equity_components) && !empty($equity_components)) {
    foreach ($equity_components as $component) {
        if (isset($component['movements']) && is_array($component['movements'])) {
            foreach ($component['movements'] as $movement) {
                if (is_array($movement)) {
                    if (isset($movement['description']) && strpos($movement['description'], 'Profit for the period') !== false) {
                        $net_profit += isset($movement['amount']) ? $movement['amount'] : 0;
                    }
                    if (isset($movement['description']) && strpos($movement['description'], 'Dividend') !== false) {
                        $total_dividends += isset($movement['amount']) ? abs($movement['amount']) : 0;
                    }
                    if (isset($movement['description']) && strpos($movement['description'], 'new share') !== false) {
                        $total_new_capital += isset($movement['amount']) ? $movement['amount'] : 0;
                    }
                }
            }
        }
    }
}

$retention_rate = (($net_profit - $total_dividends) / max($net_profit, 1)) * 100;
$equity_growth_rate = (($total_closing_equity - $total_opening_equity) / max($total_opening_equity, 1)) * 100;

// Equity health assessment
if ($equity_growth_rate > 15) {
    $equity_health = 'Excellent';
    $equity_color = 'text-green-600';
} elseif ($equity_growth_rate > 5) {
    $equity_health = 'Good';
    $equity_color = 'text-blue-600';
} elseif ($equity_growth_rate > 0) {
    $equity_health = 'Stable';
    $equity_color = 'text-yellow-600';
} else {
    $equity_health = 'Concerning';
    $equity_color = 'text-red-600';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statement of Changes in Equity - AccuFlow</title>
    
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

        /* Equity-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.03'%3E%3Cpath d='M20 20 L100 20 L100 100 L20 100 Z' fill='none' stroke='%23f59e0b' stroke-width='0.5'/%3E%3Cpath d='M60 20 L60 100' stroke='%2310b981' stroke-width='0.5'/%3E%3Cpath d='M20 60 L100 60' stroke='%238b5cf6' stroke-width='0.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%233b82f6' stroke-width='0.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating equity elements */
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
            background: linear-gradient(135deg, #f59e0b, #d97706);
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
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(16, 185, 129, 0.1));
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        }

        /* Equity component sections */
        .equity-section {
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 20px;
            transition: all 0.3s ease;
            border-left: 6px solid;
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
            background: linear-gradient(135deg, #f59e0b 0%, #10b981 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Equity items */
        .equity-item {
            padding: 12px 16px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.8);
            margin-bottom: 8px;
            transition: all 0.2s ease;
            border: 1px solid rgba(0, 0, 0, 0.05);
        }

        .equity-item:hover {
            background: rgba(255, 255, 255, 1);
            transform: translateX(5px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.05);
        }

        /* Movement indicators */
        .movement-increase {
            color: #10b981;
            font-weight: 600;
        }

        .movement-decrease {
            color: #ef4444;
            font-weight: 600;
        }

        .movement-neutral {
            color: #6b7280;
            font-weight: 600;
        }

        /* Total Box */
        .total-box {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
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
            background: linear-gradient(135deg, #f59e0b 0%, #10b981 100%);
            color: white;
            box-shadow: 0 10px 20px rgba(245, 158, 11, 0.2);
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

        /* Movement timeline */
        .movement-timeline {
            position: relative;
            padding-left: 30px;
        }

        .movement-timeline::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, #e5e7eb, transparent);
        }

        .timeline-item {
            position: relative;
            margin-bottom: 15px;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -26px;
            top: 6px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            border: 2px solid white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        /* Table styling */
        .equity-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .equity-table th {
            background: linear-gradient(135deg, #f9fafb, #f3f4f6);
            padding: 12px 16px;
            text-align: left;
            font-weight: 600;
            color: #4b5563;
            border-bottom: 2px solid #e5e7eb;
        }

        .equity-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #f3f4f6;
        }

        .equity-table tr:hover td {
            background-color: #f9fafb;
        }

        /* Reconciliation box */
        .reconciliation-box {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.05) 0%, rgba(59, 130, 246, 0.1) 100%);
            border-left: 6px solid #3b82f6;
            border-radius: 12px;
            padding: 20px;
        }

        /* Status indicators */
        .status-indicator {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 8px;
        }

        .status-excellent {
            background: #10b981;
            box-shadow: 0 0 10px #10b981;
        }

        .status-good {
            background: #3b82f6;
            box-shadow: 0 0 10px #3b82f6;
        }

        .status-stable {
            background: #f59e0b;
            box-shadow: 0 0 10px #f59e0b;
        }

        .status-concerning {
            background: #ef4444;
            box-shadow: 0 0 10px #ef4444;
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
                    <a href="../cash_flow/cash_flow.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-money-bill-wave w-5 text-center"></i>
                        <span class="text-sm font-medium">Cash Flow</span>
                    </a>
                </li>
                <li>
                    <a href="equity_statement.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link active">
                        <i class="fas fa-hand-holding-usd w-5 text-center"></i>
                        <span class="text-sm font-medium">Equity Statement</span>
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
                    <input type="text" placeholder="Search equity components..."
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
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-yellow-500 to-green-600 flex items-center justify-center shadow-lg">
                                <i class="fas fa-hand-holding-usd text-white text-xl"></i>
                            </div>
                            <div>
                                <h1 class="text-3xl font-bold gradient-text">Statement of Changes in Equity</h1>
                                <p class="text-gray-600">Changes in owners' equity for <?= htmlspecialchars($period_name) ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <!-- Period Selector -->
                        <div class="flex space-x-2">
                            <select id="selectYear" class="border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
                                <?php if (is_array($available_years) && !empty($available_years)): ?>
                                    <?php foreach ($available_years as $year): ?>
                                        <option value="<?= htmlspecialchars($year) ?>" <?= $selected_year == $year ? 'selected' : '' ?>>
                                            Year <?= htmlspecialchars($year) ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <option value="<?= htmlspecialchars($selected_year) ?>" selected>
                                        Year <?= htmlspecialchars($selected_year) ?>
                                    </option>
                                <?php endif; ?>
                            </select>
                            <select id="selectQuarter" class="border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
                                <option value="0" <?= $selected_quarter == 0 ? 'selected' : '' ?>>Annual</option>
                                <option value="1" <?= $selected_quarter == 1 ? 'selected' : '' ?>>Q1</option>
                                <option value="2" <?= $selected_quarter == 2 ? 'selected' : '' ?>>Q2</option>
                                <option value="3" <?= $selected_quarter == 3 ? 'selected' : '' ?>>Q3</option>
                                <option value="4" <?= $selected_quarter == 4 ? 'selected' : '' ?>>Q4</option>
                            </select>
                            <button onclick="loadEquityStatement()" 
                                class="px-4 py-2.5 bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition-all shadow-sm hover:shadow-md flex items-center gap-2">
                                <i class="fas fa-sync-alt"></i>
                                <span>Load</span>
                            </button>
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
                                    <a href="export_equity.php?format=pdf" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-file-pdf text-red-500 mr-3"></i>
                                        <div>
                                            <p class="font-medium">Export as PDF</p>
                                            <p class="text-xs text-gray-500">High quality print</p>
                                        </div>
                                    </a>
                                    <a href="export_equity.php?format=excel" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-file-excel text-green-500 mr-3"></i>
                                        <div>
                                            <p class="font-medium">Export as Excel</p>
                                            <p class="text-xs text-gray-500">Editable data</p>
                                        </div>
                                    </a>
                                    <a href="export_equity.php?format=csv" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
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

                <!-- Key Equity Metrics -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Opening Equity</p>
                                <p class="text-2xl font-bold text-gray-800">
                                    <?= formatCurrency($total_opening_equity) ?>
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-yellow-100 to-yellow-200 flex items-center justify-center">
                                <i class="fas fa-door-open text-yellow-600"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <p class="text-sm text-gray-600">As of <?= htmlspecialchars($prev_year) ?>-12-31</p>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Net Movements</p>
                                <p class="text-2xl font-bold <?= $total_movements >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= formatCurrency($total_movements) ?>
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-green-100 to-green-200 flex items-center justify-center">
                                <i class="fas fa-exchange-alt text-green-600"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <div class="flex items-center text-sm <?= $total_movements >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                <i class="fas <?= $total_movements >= 0 ? 'fa-arrow-up' : 'fa-arrow-down' ?> mr-1"></i>
                                <span>Total equity changes</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Closing Equity</p>
                                <p class="text-2xl font-bold text-gray-800">
                                    <?= formatCurrency($total_closing_equity) ?>
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-purple-100 to-purple-200 flex items-center justify-center">
                                <i class="fas fa-door-closed text-purple-600"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <p class="text-sm text-gray-600">As of <?= htmlspecialchars($selected_year) ?>-12-31</p>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Equity Health</p>
                                <p class="text-2xl font-bold <?= $equity_color ?>"><?= htmlspecialchars($equity_health) ?></p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-blue-100 to-blue-200 flex items-center justify-center">
                                <i class="fas fa-heartbeat <?= $equity_color ?>"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <div class="progress-bar">
                                <div class="progress-fill <?= $equity_health == 'Excellent' ? 'bg-gradient-to-r from-green-400 to-emerald-500' :
                                    ($equity_health == 'Good' ? 'bg-gradient-to-r from-blue-400 to-blue-500' :
                                        ($equity_health == 'Stable' ? 'bg-gradient-to-r from-yellow-400 to-yellow-500' :
                                            'bg-gradient-to-r from-red-400 to-red-500')) ?>" 
                                     style="width: <?= $equity_health == 'Excellent' ? '90' :
                                         ($equity_health == 'Good' ? '75' :
                                             ($equity_health == 'Stable' ? '60' : '40')) ?>%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Equity Statement -->
            <div class="glass-card hover-lift mb-8 overflow-hidden">
                <div class="glass-card-header p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-xl font-bold text-gray-800">Statement of Changes in Equity</h3>
                            <p class="text-gray-600">For the period <?= htmlspecialchars($period_name) ?></p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm text-gray-600">Generated: <?= date('F j, Y H:i') ?></p>
                            <p class="text-sm text-gray-600">Prepared by: <?= htmlspecialchars($display_name) ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="p-6">
                    <!-- Equity Table -->
                    <?php if (is_array($equity_components) && !empty($equity_components)): ?>
                    <div class="overflow-x-auto mb-8">
                        <table class="equity-table">
                            <thead>
                                <tr>
                                    <th class="rounded-tl-lg">Equity Component</th>
                                    <th>Opening Balance<br><span class="text-xs font-normal"><?= htmlspecialchars($prev_year) ?>-12-31</span></th>
                                    <th>Capital Movements</th>
                                    <th>Profit/Loss</th>
                                    <th>Dividends</th>
                                    <th>Reserves & OCI</th>
                                    <th>Other Movements</th>
                                    <th class="rounded-tr-lg">Closing Balance<br><span class="text-xs font-normal"><?= htmlspecialchars($selected_year) ?>-12-31</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $total_capital = 0;
                                $total_profit = 0;
                                $total_dividends_table = 0;
                                $total_reserves = 0;
                                $total_other = 0;

                                // FIXED: Check if equity_components is array before foreach
                                if (is_array($equity_components)) {
                                    foreach ($equity_components as $key => $component):
                                        if (!is_array($component)) continue;
                                        
                                        // Calculate movement totals by category for this component
                                        $capital_movements = 0;
                                        $profit_movements = 0;
                                        $dividend_movements = 0;
                                        $reserve_movements = 0;
                                        $other_movements = 0;

                                        if (isset($component['movements']) && is_array($component['movements'])) {
                                            foreach ($component['movements'] as $movement) {
                                                if (!is_array($movement)) continue;
                                                
                                                $amount = isset($movement['amount']) ? $movement['amount'] : 0;
                                                $type = isset($movement['type']) ? $movement['type'] : '';
                                                
                                                if (strpos($type, 'share') !== false || $type == 'premium' || $type == 'conversion') {
                                                    $capital_movements += $amount;
                                                    $total_capital += $amount;
                                                } elseif ($type == 'profit') {
                                                    $profit_movements += $amount;
                                                    $total_profit += $amount;
                                                } elseif ($type == 'dividends') {
                                                    $dividend_movements += $amount;
                                                    $total_dividends_table += $amount;
                                                } elseif (strpos($type, 'transfer') !== false || $type == 'property' || $type == 'equipment') {
                                                    $reserve_movements += $amount;
                                                    $total_reserves += $amount;
                                                } else {
                                                    $other_movements += $amount;
                                                    $total_other += $amount;
                                                }
                                            }
                                        }
                                        ?>
                                        <tr>
                                            <td class="font-medium text-gray-800">
                                                <div class="flex items-center">
                                                    <div class="w-8 h-8 rounded-lg mr-3 flex items-center justify-center" style="background: <?= isset($component['color']) ? $component['color'] . '20' : '#f0f0f020' ?>">
                                                        <i class="fas <?= isset($component['icon']) ? $component['icon'] : 'fa-circle' ?>" style="color: <?= isset($component['color']) ? $component['color'] : '#6b7280' ?>"></i>
                                                    </div>
                                                    <div>
                                                        <p><?= isset($component['name']) ? htmlspecialchars($component['name']) : 'Unknown' ?></p>
                                                        <p class="text-xs text-gray-500"><?= isset($component['description']) ? htmlspecialchars($component['description']) : '' ?></p>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="font-medium"><?= formatCurrency(isset($component['opening_balance']) ? $component['opening_balance'] : 0) ?></td>
                                            <td class="<?= $capital_movements >= 0 ? 'movement-increase' : 'movement-decrease' ?>">
                                                <?= $capital_movements != 0 ? formatCurrency($capital_movements) : '-' ?>
                                            </td>
                                            <td class="<?= $profit_movements >= 0 ? 'movement-increase' : 'movement-decrease' ?>">
                                                <?= $profit_movements != 0 ? formatCurrency($profit_movements) : '-' ?>
                                            </td>
                                            <td class="<?= $dividend_movements >= 0 ? 'movement-increase' : 'movement-decrease' ?>">
                                                <?= $dividend_movements != 0 ? formatCurrency($dividend_movements) : '-' ?>
                                            </td>
                                            <td class="<?= $reserve_movements >= 0 ? 'movement-increase' : 'movement-decrease' ?>">
                                                <?= $reserve_movements != 0 ? formatCurrency($reserve_movements) : '-' ?>
                                            </td>
                                            <td class="<?= $other_movements >= 0 ? 'movement-increase' : 'movement-decrease' ?>">
                                                <?= $other_movements != 0 ? formatCurrency($other_movements) : '-' ?>
                                            </td>
                                            <td class="font-bold"><?= formatCurrency(isset($component['closing_balance']) ? $component['closing_balance'] : 0) ?></td>
                                        </tr>
                                    <?php endforeach; 
                                } else {
                                    echo '<tr><td colspan="8" class="text-center py-4 text-gray-500">No equity data available</td></tr>';
                                }
                                ?>
                                
                                <!-- Total Row -->
                                <tr class="border-t-2 border-gray-200">
                                    <td class="font-bold text-gray-800 pt-4">Total Equity</td>
                                    <td class="font-bold pt-4"><?= formatCurrency($total_opening_equity) ?></td>
                                    <td class="font-bold <?= $total_capital >= 0 ? 'movement-increase' : 'movement-decrease' ?> pt-4">
                                        <?= formatCurrency($total_capital) ?>
                                    </td>
                                    <td class="font-bold <?= $total_profit >= 0 ? 'movement-increase' : 'movement-decrease' ?> pt-4">
                                        <?= formatCurrency($total_profit) ?>
                                    </td>
                                    <td class="font-bold <?= $total_dividends_table >= 0 ? 'movement-increase' : 'movement-decrease' ?> pt-4">
                                        <?= formatCurrency($total_dividends_table) ?>
                                    </td>
                                    <td class="font-bold <?= $total_reserves >= 0 ? 'movement-increase' : 'movement-decrease' ?> pt-4">
                                        <?= formatCurrency($total_reserves) ?>
                                    </td>
                                    <td class="font-bold <?= $total_other >= 0 ? 'movement-increase' : 'movement-decrease' ?> pt-4">
                                        <?= formatCurrency($total_other) ?>
                                    </td>
                                    <td class="font-bold text-gray-800 pt-4"><?= formatCurrency($total_closing_equity) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                        <div class="text-center py-8">
                            <i class="fas fa-exclamation-triangle text-yellow-500 text-4xl mb-4"></i>
                            <h3 class="text-xl font-bold text-gray-700 mb-2">No Equity Data Available</h3>
                            <p class="text-gray-600">The equity statement data could not be loaded.</p>
                        </div>
                    <?php endif; ?>

                    <!-- Movement Details -->
                    <?php if (is_array($equity_components) && !empty($equity_components)): ?>
                    <div class="mb-8">
                        <h4 class="text-lg font-bold text-gray-800 mb-6">Movement Details</h4>
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <?php 
                            // FIXED: Check if equity_components is array before foreach
                            if (is_array($equity_components)) {
                                foreach ($equity_components as $key => $component): 
                                    if (!is_array($component)) continue;
                                ?>
                                    <div class="equity-section" style="border-left-color: <?= isset($component['color']) ? $component['color'] : '#6b7280' ?>">
                                        <div class="flex items-center justify-between mb-4">
                                            <div class="flex items-center">
                                                <div class="w-10 h-10 rounded-lg mr-3 flex items-center justify-center" style="background: <?= isset($component['color']) ? $component['color'] . '20' : '#f0f0f020' ?>">
                                                    <i class="fas <?= isset($component['icon']) ? $component['icon'] : 'fa-circle' ?>" style="color: <?= isset($component['color']) ? $component['color'] : '#6b7280' ?>"></i>
                                                </div>
                                                <div>
                                                    <h5 class="font-bold text-gray-800"><?= isset($component['name']) ? htmlspecialchars($component['name']) : 'Unknown' ?></h5>
                                                    <p class="text-sm text-gray-600"><?= isset($component['description']) ? htmlspecialchars($component['description']) : '' ?></p>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-sm text-gray-600">Net Change</p>
                                                <?php
                                                $opening = isset($component['opening_balance']) ? $component['opening_balance'] : 0;
                                                $closing = isset($component['closing_balance']) ? $component['closing_balance'] : 0;
                                                $net_change = $closing - $opening;
                                                ?>
                                                <p class="text-lg font-bold <?= $net_change >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                                    <?= formatCurrency($net_change) ?>
                                                </p>
                                            </div>
                                        </div>
                                    
                                        <?php if (isset($component['movements']) && is_array($component['movements']) && !empty($component['movements'])): ?>
                                        <div class="movement-timeline">
                                            <?php 
                                            foreach ($component['movements'] as $movement):
                                                if (!is_array($movement)) continue;
                                                
                                                $amount = isset($movement['amount']) ? $movement['amount'] : 0;
                                                if ($amount != 0): 
                                                    $type = isset($movement['type']) ? $movement['type'] : '';
                                                    $description = isset($movement['description']) ? $movement['description'] : '';
                                            ?>
                                                    <div class="timeline-item">
                                                        <div class="flex justify-between items-start">
                                                            <div class="flex-1">
                                                                <div class="flex items-center mb-1">
                                                                    <div class="w-6 h-6 rounded-full mr-2 flex items-center justify-center" 
                                                                         style="background: <?= getMovementColor($type) ?>20">
                                                                        <i class="fas <?= getMovementIcon($type) ?> text-xs" 
                                                                           style="color: <?= getMovementColor($type) ?>"></i>
                                                                    </div>
                                                                    <span class="text-sm font-medium text-gray-700"><?= htmlspecialchars($description) ?></span>
                                                                </div>
                                                            </div>
                                                            <span class="text-sm font-medium ml-4 <?= $amount >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                                                <?= formatCurrency($amount) ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                <?php endif; 
                                            endforeach; ?>
                                        </div>
                                        <?php else: ?>
                                            <p class="text-gray-500 text-sm italic">No movements recorded for this period.</p>
                                        <?php endif; ?>
                                    
                                        <div class="mt-4 pt-4 border-t border-gray-100">
                                            <div class="flex justify-between text-sm">
                                                <span class="text-gray-600">Opening: <?= formatCurrency($opening) ?></span>
                                                <span class="text-gray-600">Closing: <?= formatCurrency($closing) ?></span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; 
                            } else {
                                echo '<div class="col-span-2 text-center py-8 text-gray-500">No movement details available</div>';
                            }
                            ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Reconciliation -->
                    <div class="reconciliation-box mb-8">
                        <h4 class="text-lg font-semibold text-gray-800 mb-4">Equity Reconciliation</h4>
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <span class="text-gray-700">Total Opening Equity</span>
                                <span class="font-medium"><?= formatCurrency($total_opening_equity) ?></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-gray-700">Add: Total Movements</span>
                                <span class="font-medium"><?= formatCurrency($total_movements) ?></span>
                            </div>
                            <div class="border-t pt-4">
                                <div class="flex justify-between items-center">
                                    <span class="text-gray-700 font-medium">Calculated Closing Equity</span>
                                    <span class="font-bold"><?= formatCurrency($calculated_closing) ?></span>
                                </div>
                            </div>
                            <div class="border-t pt-4">
                                <div class="flex justify-between items-center">
                                    <span class="text-gray-700 font-medium">Actual Closing Equity</span>
                                    <span class="font-bold"><?= formatCurrency($total_closing_equity) ?></span>
                                </div>
                                <div class="mt-2 text-sm <?= $reconciliation_difference == 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    <i class="fas fa-<?= $reconciliation_difference == 0 ? 'check-circle' : 'exclamation-circle' ?> mr-1"></i>
                                    <?= $reconciliation_difference == 0 ? 'Perfect reconciliation!' : 'Reconciliation difference: ' . formatCurrency($reconciliation_difference) ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Analysis & Charts -->
            <?php if (is_array($equity_components) && !empty($equity_components)): ?>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <!-- Equity Composition Chart -->
                <div class="glass-card hover-lift p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-bold text-gray-800">Equity Composition</h3>
                        <button onclick="viewEquityAnalysis()" class="text-sm text-blue-600 hover:text-blue-800 flex items-center">
                            <span>View Analysis</span>
                            <i class="fas fa-arrow-right ml-1"></i>
                        </button>
                    </div>
                    <div class="chart-container">
                        <canvas id="equityChart"></canvas>
                    </div>
                </div>

                <!-- Equity Health Dashboard -->
                <div class="glass-card hover-lift p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-bold text-gray-800">Equity Health Dashboard</h3>
                        <div class="flex gap-2">
                            <button onclick="generateEquityReport()" class="text-sm bg-blue-50 text-blue-600 px-3 py-1 rounded-lg hover:bg-blue-100">
                                Generate Report
                            </button>
                            <button onclick="shareEquityMetrics()" class="text-sm bg-green-50 text-green-600 px-3 py-1 rounded-lg hover:bg-green-100">
                                Share
                            </button>
                        </div>
                    </div>
                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Profit Retention Rate</span>
                                <span class="text-sm font-bold <?= $retention_rate >= 60 ? 'text-green-600' : 'text-yellow-600' ?>">
                                    <?= number_format($retention_rate, 1) ?>%
                                </span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill <?= $retention_rate >= 60 ? 'bg-gradient-to-r from-green-500 to-green-600' : 'bg-gradient-to-r from-yellow-500 to-yellow-600' ?>" 
                                     style="width: <?= min(100, $retention_rate) ?>%"></div>
                            </div>
                        </div>
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Equity Growth Rate</span>
                                <span class="text-sm font-bold <?= $equity_growth_rate >= 10 ? 'text-green-600' : ($equity_growth_rate >= 0 ? 'text-blue-600' : 'text-red-600') ?>">
                                    <?= number_format($equity_growth_rate, 1) ?>%
                                </span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill <?= $equity_growth_rate >= 10 ? 'bg-gradient-to-r from-green-500 to-green-600' :
                                    ($equity_growth_rate >= 0 ? 'bg-gradient-to-r from-blue-500 to-blue-600' :
                                        'bg-gradient-to-r from-red-500 to-red-600') ?>" 
                                     style="width: <?= min(100, abs($equity_growth_rate) * 2) ?>%"></div>
                            </div>
                        </div>
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Dividend Payout Ratio</span>
                                <span class="text-sm font-bold <?= ($total_dividends / max($net_profit, 1) * 100) <= 40 ? 'text-green-600' : 'text-yellow-600' ?>">
                                    <?= number_format($total_dividends / max($net_profit, 1) * 100, 1) ?>%
                                </span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill <?= ($total_dividends / max($net_profit, 1) * 100) <= 40 ? 'bg-gradient-to-r from-green-500 to-green-600' : 'bg-gradient-to-r from-yellow-500 to-yellow-600' ?>" 
                                     style="width: <?= min(100, $total_dividends / max($net_profit, 1) * 100) ?>%"></div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-6">
                        <h4 class="font-semibold text-gray-700 mb-3">Key Insights</h4>
                        <div class="space-y-3">
                            <div class="flex items-start">
                                <span class="status-indicator <?= $retention_rate >= 60 ? 'status-excellent' : 'status-stable' ?> mt-1"></span>
                                <div>
                                    <p class="text-sm font-medium">Profit Retention</p>
                                    <p class="text-xs text-gray-600">
                                        <?= $retention_rate >= 60 ? 'Strong profit retention supports future growth.' : 'Moderate retention rate; consider reinvestment strategy.' ?>
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-start">
                                <span class="status-indicator <?= $equity_growth_rate >= 10 ? 'status-excellent' : ($equity_growth_rate >= 0 ? 'status-good' : 'status-concerning') ?> mt-1"></span>
                                <div>
                                    <p class="text-sm font-medium">Equity Growth</p>
                                    <p class="text-xs text-gray-600">
                                        <?= $equity_growth_rate >= 10 ? 'Excellent equity growth indicating strong financial health.' :
                                            ($equity_growth_rate >= 0 ? 'Steady equity growth maintained.' :
                                                'Equity decline requires attention.') ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Action Panel -->
            <div class="glass-card p-6 mb-8">
                <h3 class="text-lg font-bold text-gray-800 mb-6">Equity Statement Actions</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <a href="print_equity.php" target="_blank"
                        class="action-btn group bg-gradient-to-r from-blue-50 to-blue-100 p-5 rounded-xl hover:from-blue-100 hover:to-blue-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-blue-500 to-blue-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-print text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Print Report</h4>
                        <p class="text-sm text-gray-600">High quality print version</p>
                    </a>
                    
                    <a href="send_equity.php"
                        class="action-btn group bg-gradient-to-r from-green-50 to-green-100 p-5 rounded-xl hover:from-green-100 hover:to-green-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-green-500 to-green-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-paper-plane text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Send Report</h4>
                        <p class="text-sm text-gray-600">Email to shareholders</p>
                    </a>
                    
                    <a href="compare_equity.php"
                        class="action-btn group bg-gradient-to-r from-purple-50 to-purple-100 p-5 rounded-xl hover:from-purple-100 hover:to-purple-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-purple-500 to-purple-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-exchange-alt text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Compare Periods</h4>
                        <p class="text-sm text-gray-600">Historical analysis</p>
                    </a>
                    
                    <a href="forecast_equity.php"
                        class="action-btn group bg-gradient-to-r from-yellow-50 to-yellow-100 p-5 rounded-xl hover:from-yellow-100 hover:to-yellow-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-yellow-500 to-yellow-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-crystal-ball text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Equity Forecast</h4>
                        <p class="text-sm text-gray-600">Future projections</p>
                    </a>
                </div>
            </div>

            <!-- Quick Insights -->
            <div class="glass-card p-6">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-bold text-gray-800">Equity Insights</h3>
                    <button onclick="generateEquityInsights()" class="text-sm bg-gradient-to-r from-yellow-500 to-yellow-600 text-white px-4 py-2 rounded-lg hover:opacity-90">
                        Generate Full Insights
                    </button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="bg-gradient-to-br from-yellow-50 to-yellow-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-yellow-100 flex items-center justify-center mr-3">
                                <i class="fas fa-chart-line text-yellow-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Capital Growth</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">Strong capital injection through new share issuance</p>
                        <div class="flex items-center text-sm text-green-600">
                            <i class="fas fa-arrow-up mr-1"></i>
                            <span>MWK <?= number_format($total_new_capital, 2) ?> new capital</span>
                        </div>
                    </div>
                    
                    <div class="bg-gradient-to-br from-green-50 to-green-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                                <i class="fas fa-hand-holding-usd text-green-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Dividend Policy</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">Sustainable dividend payout with adequate retention</p>
                        <div class="flex items-center text-sm text-blue-600">
                            <i class="fas fa-check-circle mr-1"></i>
                            <span><?= number_format($retention_rate, 1) ?>% profit retained</span>
                        </div>
                    </div>
                    
                    <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                <i class="fas fa-lightbulb text-blue-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Recommendations</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">Consider bonus issue to reward shareholders</p>
                        <a href="equity_recommendations.php" class="text-sm text-blue-600 hover:text-blue-800 flex items-center">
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
                class="w-14 h-14 rounded-full bg-gradient-to-r from-yellow-600 to-green-600 text-white shadow-xl hover:shadow-2xl transition-all flex items-center justify-center">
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
            // Equity Chart - Only if we have data
            <?php if (is_array($equity_components) && !empty($equity_components)): ?>
            const equityCtx = document.getElementById('equityChart').getContext('2d');
            new Chart(equityCtx, {
                type: 'pie',
                data: {
                    labels: [
                        'Share Capital',
                        'Share Premium', 
                        'Retained Earnings',
                        'Revaluation Reserve',
                        'Legal Reserve',
                        'Other Reserves'
                    ],
                    datasets: [{
                        data: [
                            <?= isset($equity_components['share_capital']['closing_balance']) ? $equity_components['share_capital']['closing_balance'] : 0 ?>,
                            <?= isset($equity_components['share_premium']['closing_balance']) ? $equity_components['share_premium']['closing_balance'] : 0 ?>,
                            <?= isset($equity_components['retained_earnings']['closing_balance']) ? $equity_components['retained_earnings']['closing_balance'] : 0 ?>,
                            <?= isset($equity_components['revaluation_reserve']['closing_balance']) ? $equity_components['revaluation_reserve']['closing_balance'] : 0 ?>,
                            <?= isset($equity_components['legal_reserve']['closing_balance']) ? $equity_components['legal_reserve']['closing_balance'] : 0 ?>,
                            <?= isset($equity_components['other_reserves']['closing_balance']) ? $equity_components['other_reserves']['closing_balance'] : 0 ?>
                        ],
                        backgroundColor: [
                            '#10b981',
                            '#3b82f6',
                            '#8b5cf6',
                            '#f59e0b',
                            '#ef4444',
                            '#06b6d4'
                        ],
                        borderWidth: 0,
                        hoverOffset: 15
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: {
                                padding: 15,
                                usePointStyle: true,
                                pointStyle: 'circle'
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const value = context.raw;
                                    const total = <?= $total_closing_equity ?>;
                                    const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                                    return `${context.label}: MWK ${value.toLocaleString()} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });
            <?php endif; ?>

            // Animate progress bars
            setTimeout(() => {
                document.querySelectorAll('.progress-fill').forEach(bar => {
                    bar.classList.add('timeline-animation');
                });
                
                // Animate timeline items
                document.querySelectorAll('.timeline-item').forEach((item, index) => {
                    setTimeout(() => {
                        item.style.opacity = '1';
                        item.style.transform = 'translateX(0)';
                    }, index * 100);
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
                    showNotification('Refreshing equity statement...', 'info');
                    setTimeout(() => location.reload(), 1000);
                    break;
                case 'bookmark':
                    showNotification('Bookmark added to Equity Statement', 'success');
                    break;
                case 'share':
                    showNotification('Sharing options opened', 'info');
                    break;
            }
        }

        function quickSave() {
            showNotification('Equity Statement saved successfully', 'success');
        }

        function quickBookmark() {
            showNotification('Added to bookmarks', 'success');
        }

        function quickShare() {
            showNotification('Share dialog opened', 'info');
        }

        // Load equity statement for selected period
        function loadEquityStatement() {
            const year = document.getElementById('selectYear').value;
            const quarter = document.getElementById('selectQuarter').value;
            window.location.href = `equity_statement.php?year=${year}&quarter=${quarter}`;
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
            alert(`Loading equity statement from ${fromDate} to ${toDate}`);
            hideCustomRange();
        }

        // Print statement
        function printStatement() {
            window.print();
        }

        // Main Action Functions
        function viewEquityAnalysis() {
            window.open('equity_analysis.php?period=<?= $selected_year ?>', '_blank');
        }

        function generateEquityReport() {
            window.open('equity_report.php', '_blank');
        }

        function shareEquityMetrics() {
            showNotification('Sharing equity metrics...', 'info');
        }

        function generateEquityInsights() {
            window.open('equity_insights.php', '_blank');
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
            const items = document.querySelectorAll('.equity-item, .timeline-item');
            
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
                showNotification('Equity data updated in real-time', 'info');
            }
        }, 10000);

        // Initialize date inputs for custom range
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date();
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
            
            document.getElementById('fromDate').valueAsDate = firstDay;
            document.getElementById('toDate').valueAsDate = today;
            
            // Style timeline items initially
            document.querySelectorAll('.timeline-item').forEach(item => {
                item.style.opacity = '0';
                item.style.transform = 'translateX(-20px)';
                item.style.transition = 'all 0.3s ease';
            });
        });
    </script>
</body>

</html>