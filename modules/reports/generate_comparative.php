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

// Default periods - Current vs Previous Year
$current_year = date('Y');
$prev_year = $current_year - 1;
$period_type = isset($_GET['type']) ? $_GET['type'] : 'yearly';
$base_period = isset($_GET['base']) ? $_GET['base'] : $current_year;
$compare_period = isset($_GET['compare']) ? $_GET['compare'] : $prev_year;

// Get available years for comparison
try {
    $years_stmt = $conn->prepare("SELECT DISTINCT YEAR(transaction_date) as year FROM gl_transactions ORDER BY year DESC");
    $years_stmt->execute();
    $years_result = $years_stmt->get_result();
    $available_years = [];
    while ($row = $years_result->fetch_assoc()) {
        $available_years[] = $row['year'];
    }
    if (empty($available_years)) {
        $available_years = [$current_year, $prev_year];
    }
} catch (Exception $e) {
    $available_years = [$current_year, $prev_year];
}

// Get period names based on type
function getPeriodName($type, $value)
{
    if ($type == 'yearly') {
        return "Year " . $value;
    } elseif ($type == 'quarterly') {
        $quarters = ['', 'Q1', 'Q2', 'Q3', 'Q4'];
        return $quarters[$value] . " " . date('Y');
    } else { // monthly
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
        return $months[$value] . " " . date('Y');
    }
}

$base_period_name = getPeriodName($period_type, $base_period);
$compare_period_name = getPeriodName($period_type, $compare_period);

// Enhanced demo data for Comparative Statements
$comparative_data = [
    'profit_loss' => [
        'title' => 'Comparative Profit & Loss Statement',
        'icon' => 'fa-chart-line',
        'color' => '#10b981',
        'columns' => [
            'base' => $base_period_name,
            'compare' => $compare_period_name,
            'absolute' => 'Change',
            'percentage' => '% Change'
        ],
        'sections' => [
            [
                'name' => 'Revenue',
                'accounts' => [
                    ['name' => 'Sales Revenue', 'base' => 3200000, 'compare' => 2800000],
                    ['name' => 'Service Revenue', 'base' => 850000, 'compare' => 720000],
                    ['name' => 'Interest Income', 'base' => 50000, 'compare' => 45000],
                ],
                'total' => ['name' => 'Total Revenue', 'base' => 4100000, 'compare' => 3565000]
            ],
            [
                'name' => 'Cost of Sales',
                'accounts' => [
                    ['name' => 'Cost of Goods Sold', 'base' => 1950000, 'compare' => 1680000],
                    ['name' => 'Direct Labor', 'base' => 450000, 'compare' => 420000],
                    ['name' => 'Manufacturing Overhead', 'base' => 320000, 'compare' => 290000],
                ],
                'total' => ['name' => 'Total Cost of Sales', 'base' => 2720000, 'compare' => 2390000]
            ],
            [
                'name' => 'Operating Expenses',
                'accounts' => [
                    ['name' => 'Salaries & Wages', 'base' => 850000, 'compare' => 780000],
                    ['name' => 'Rent Expense', 'base' => 240000, 'compare' => 220000],
                    ['name' => 'Utilities', 'base' => 120000, 'compare' => 110000],
                    ['name' => 'Marketing Expense', 'base' => 180000, 'compare' => 150000],
                    ['name' => 'Depreciation', 'base' => 150000, 'compare' => 130000],
                ],
                'total' => ['name' => 'Total Operating Expenses', 'base' => 1540000, 'compare' => 1390000]
            ],
            [
                'name' => 'Other Items',
                'accounts' => [
                    ['name' => 'Other Income', 'base' => 80000, 'compare' => 60000],
                    ['name' => 'Interest Expense', 'base' => -120000, 'compare' => -100000],
                    ['name' => 'Tax Expense', 'base' => -340000, 'compare' => -290000],
                ]
            ]
        ]
    ],
    'balance_sheet' => [
        'title' => 'Comparative Balance Sheet',
        'icon' => 'fa-balance-scale',
        'color' => '#3b82f6',
        'columns' => [
            'base' => $base_period_name,
            'compare' => $compare_period_name,
            'absolute' => 'Change',
            'percentage' => '% Change'
        ],
        'sections' => [
            [
                'name' => 'Assets',
                'subsections' => [
                    [
                        'name' => 'Current Assets',
                        'accounts' => [
                            ['name' => 'Cash & Equivalents', 'base' => 4500000, 'compare' => 3800000],
                            ['name' => 'Accounts Receivable', 'base' => 6800000, 'compare' => 6200000],
                            ['name' => 'Inventory', 'base' => 5200000, 'compare' => 4800000],
                            ['name' => 'Prepaid Expenses', 'base' => 1200000, 'compare' => 1100000],
                        ]
                    ],
                    [
                        'name' => 'Fixed Assets',
                        'accounts' => [
                            ['name' => 'Property, Plant & Equipment', 'base' => 18500000, 'compare' => 17200000],
                            ['name' => 'Less: Accumulated Depreciation', 'base' => -5200000, 'compare' => -4500000],
                            ['name' => 'Intangible Assets', 'base' => 3500000, 'compare' => 3200000],
                        ]
                    ]
                ],
                'total' => ['name' => 'Total Assets', 'base' => 33700000, 'compare' => 31200000]
            ],
            [
                'name' => 'Liabilities & Equity',
                'subsections' => [
                    [
                        'name' => 'Current Liabilities',
                        'accounts' => [
                            ['name' => 'Accounts Payable', 'base' => 3800000, 'compare' => 3500000],
                            ['name' => 'Short-term Debt', 'base' => 2500000, 'compare' => 2200000],
                            ['name' => 'Accrued Expenses', 'base' => 1800000, 'compare' => 1600000],
                        ]
                    ],
                    [
                        'name' => 'Long-term Liabilities',
                        'accounts' => [
                            ['name' => 'Long-term Loans', 'base' => 12500000, 'compare' => 11800000],
                            ['name' => 'Bonds Payable', 'base' => 8500000, 'compare' => 8000000],
                        ]
                    ],
                    [
                        'name' => 'Equity',
                        'accounts' => [
                            ['name' => 'Share Capital', 'base' => 20500000, 'compare' => 20000000],
                            ['name' => 'Retained Earnings', 'base' => 20300000, 'compare' => 15200000],
                            ['name' => 'Other Reserves', 'base' => 4200000, 'compare' => 3200000],
                        ]
                    ]
                ],
                'total' => ['name' => 'Total Liabilities & Equity', 'base' => 33700000, 'compare' => 31200000]
            ]
        ]
    ],
    'cash_flow' => [
        'title' => 'Comparative Cash Flow Statement',
        'icon' => 'fa-money-bill-wave',
        'color' => '#8b5cf6',
        'columns' => [
            'base' => $base_period_name,
            'compare' => $compare_period_name,
            'absolute' => 'Change',
            'percentage' => '% Change'
        ],
        'sections' => [
            [
                'name' => 'Operating Activities',
                'accounts' => [
                    ['name' => 'Net Profit', 'base' => 650000, 'compare' => 580000],
                    ['name' => 'Depreciation & Amortization', 'base' => 150000, 'compare' => 130000],
                    ['name' => 'Changes in Working Capital', 'base' => -50000, 'compare' => -40000],
                ],
                'total' => ['name' => 'Net Cash from Operations', 'base' => 750000, 'compare' => 670000]
            ],
            [
                'name' => 'Investing Activities',
                'accounts' => [
                    ['name' => 'Capital Expenditures', 'base' => -300000, 'compare' => -250000],
                    ['name' => 'Asset Sales', 'base' => 50000, 'compare' => 30000],
                    ['name' => 'Investments', 'base' => -100000, 'compare' => -80000],
                ],
                'total' => ['name' => 'Net Cash from Investing', 'base' => -350000, 'compare' => -300000]
            ],
            [
                'name' => 'Financing Activities',
                'accounts' => [
                    ['name' => 'Loan Proceeds', 'base' => 200000, 'compare' => 150000],
                    ['name' => 'Loan Repayments', 'base' => -100000, 'compare' => -80000],
                    ['name' => 'Dividends Paid', 'base' => -120000, 'compare' => -100000],
                ],
                'total' => ['name' => 'Net Cash from Financing', 'base' => -20000, 'compare' => -30000]
            ],
            [
                'name' => 'Net Change',
                'accounts' => [
                    ['name' => 'Net Increase in Cash', 'base' => 380000, 'compare' => 340000],
                    ['name' => 'Opening Cash Balance', 'base' => 4120000, 'compare' => 3780000],
                ],
                'total' => ['name' => 'Closing Cash Balance', 'base' => 4500000, 'compare' => 4120000]
            ]
        ]
    ]
];

// Calculate variances for all data
function calculateVariances($data)
{
    foreach ($data['sections'] as &$section) {
        foreach ($section['accounts'] as &$account) {
            $account['absolute'] = $account['base'] - $account['compare'];
            if ($account['compare'] != 0) {
                $account['percentage'] = ($account['absolute'] / abs($account['compare'])) * 100;
            } else {
                $account['percentage'] = $account['base'] != 0 ? 100 : 0;
            }
        }

        if (isset($section['total'])) {
            $section['total']['absolute'] = $section['total']['base'] - $section['total']['compare'];
            if ($section['total']['compare'] != 0) {
                $section['total']['percentage'] = ($section['total']['absolute'] / abs($section['total']['compare'])) * 100;
            } else {
                $section['total']['percentage'] = $section['total']['base'] != 0 ? 100 : 0;
            }
        }

        // Calculate for subsections if they exist
        if (isset($section['subsections'])) {
            foreach ($section['subsections'] as &$subsection) {
                foreach ($subsection['accounts'] as &$account) {
                    $account['absolute'] = $account['base'] - $account['compare'];
                    if ($account['compare'] != 0) {
                        $account['percentage'] = ($account['absolute'] / abs($account['compare'])) * 100;
                    } else {
                        $account['percentage'] = $account['base'] != 0 ? 100 : 0;
                    }
                }
            }
        }
    }
    return $data;
}

// Apply variance calculations
foreach ($comparative_data as &$statement) {
    $statement = calculateVariances($statement);
}

// Calculate overall KPIs for dashboard
$kpis = [
    'revenue_growth' => ($comparative_data['profit_loss']['sections'][0]['total']['percentage']),
    'profit_growth' => (($comparative_data['profit_loss']['sections'][0]['total']['base'] -
        $comparative_data['profit_loss']['sections'][1]['total']['base'] -
        $comparative_data['profit_loss']['sections'][2]['total']['base']) -
        ($comparative_data['profit_loss']['sections'][0]['total']['compare'] -
            $comparative_data['profit_loss']['sections'][1]['total']['compare'] -
            $comparative_data['profit_loss']['sections'][2]['total']['compare'])) /
        ($comparative_data['profit_loss']['sections'][0]['total']['compare'] -
            $comparative_data['profit_loss']['sections'][1]['total']['compare'] -
            $comparative_data['profit_loss']['sections'][2]['total']['compare']) * 100,
    'asset_growth' => $comparative_data['balance_sheet']['sections'][0]['total']['percentage'],
    'cash_growth' => ($comparative_data['cash_flow']['sections'][3]['total']['absolute'] /
        $comparative_data['cash_flow']['sections'][3]['total']['compare']) * 100
];

// Format currency function
function formatCurrency($amount)
{
    if ($amount < 0) {
        return '<span class="text-red-500">(MWK ' . number_format(abs($amount), 2) . ')</span>';
    }
    return 'MWK ' . number_format($amount, 2);
}

function formatPercentage($value)
{
    if ($value > 0) {
        return '<span class="text-green-600">+' . number_format($value, 1) . '%</span>';
    } elseif ($value < 0) {
        return '<span class="text-red-600">' . number_format($value, 1) . '%</span>';
    } else {
        return '<span class="text-gray-600">0.0%</span>';
    }
}

function getVarianceIcon($value)
{
    if ($value > 5) {
        return '<i class="fas fa-arrow-up text-green-500"></i>';
    } elseif ($value < -5) {
        return '<i class="fas fa-arrow-down text-red-500"></i>';
    } else {
        return '<i class="fas fa-minus text-gray-400"></i>';
    }
}

function getVarianceClass($value)
{
    if ($value > 10) {
        return 'bg-green-50 text-green-700 border-green-200';
    } elseif ($value > 0) {
        return 'bg-green-50 text-green-600 border-green-100';
    } elseif ($value < -10) {
        return 'bg-red-50 text-red-700 border-red-200';
    } elseif ($value < 0) {
        return 'bg-red-50 text-red-600 border-red-100';
    } else {
        return 'bg-gray-50 text-gray-600 border-gray-100';
    }
}

// Determine trend direction
function getTrendDirection($value)
{
    if ($value > 15) {
        return ['Excellent', 'text-green-600', 'Excellent growth trend'];
    } elseif ($value > 5) {
        return ['Good', 'text-blue-600', 'Positive growth trend'];
    } elseif ($value > 0) {
        return ['Stable', 'text-yellow-600', 'Modest growth trend'];
    } elseif ($value > -5) {
        return ['Declining', 'text-orange-600', 'Slight decline trend'];
    } else {
        return ['Concerning', 'text-red-600', 'Significant decline trend'];
    }
}

$trend_info = getTrendDirection($kpis['revenue_growth']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comparative Financial Statements - AccuFlow</title>
    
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

        /* Comparative-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.03'%3E%3Cpath d='M20 20 L100 20 L100 100 L20 100 Z' fill='none' stroke='%233b82f6' stroke-width='0.5'/%3E%3Cpath d='M40 40 L80 80' stroke='%2310b981' stroke-width='0.5'/%3E%3Cpath d='M80 40 L40 80' stroke='%238b5cf6' stroke-width='0.5'/%3E%3Ccircle cx='60' cy='60' r='15' fill='none' stroke='%23f59e0b' stroke-width='0.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating comparative elements */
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
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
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
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.1), rgba(16, 185, 129, 0.1));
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
            background: linear-gradient(135deg, #3b82f6 0%, #10b981 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Comparative table styling */
        .comparative-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .comparative-table th {
            background: linear-gradient(135deg, #f9fafb, #f3f4f6);
            padding: 16px;
            text-align: right;
            font-weight: 600;
            color: #4b5563;
            border-bottom: 2px solid #e5e7eb;
            white-space: nowrap;
        }

        .comparative-table th:first-child {
            text-align: left;
            border-right: 1px solid #e5e7eb;
        }

        .comparative-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #f3f4f6;
            text-align: right;
        }

        .comparative-table td:first-child {
            text-align: left;
            border-right: 1px solid #f3f4f6;
            font-weight: 500;
        }

        .comparative-table tr:hover td {
            background-color: #f9fafb;
        }

        /* Account grouping */
        .account-group {
            background: linear-gradient(135deg, #f8fafc, #f1f5f9);
            font-weight: 600;
            color: #1e293b;
        }

        .account-subgroup {
            background: #f8fafc;
            font-weight: 500;
            color: #334155;
            padding-left: 32px !important;
        }

        .account-item {
            padding-left: 48px !important;
        }

        .account-total {
            background: linear-gradient(135deg, #e0f2fe, #dbeafe);
            font-weight: 700;
            color: #1e40af;
            border-top: 2px solid #dbeafe;
            border-bottom: 2px solid #dbeafe;
        }

        /* Variance indicators */
        .variance-cell {
            padding: 8px 12px;
            border-radius: 8px;
            font-weight: 600;
            min-width: 120px;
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
            background: linear-gradient(135deg, #3b82f6 0%, #10b981 100%);
            color: white;
            box-shadow: 0 10px 20px rgba(59, 130, 246, 0.2);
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

        /* Trend indicators */
        .trend-indicator {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .trend-excellent {
            background: linear-gradient(135deg, #10b981, #34d399);
            color: white;
        }

        .trend-good {
            background: linear-gradient(135deg, #3b82f6, #60a5fa);
            color: white;
        }

        .trend-stable {
            background: linear-gradient(135deg, #f59e0b, #fbbf24);
            color: white;
        }

        .trend-declining {
            background: linear-gradient(135deg, #f97316, #fb923c);
            color: white;
        }

        .trend-concerning {
            background: linear-gradient(135deg, #ef4444, #f87171);
            color: white;
        }

        /* Period comparison boxes */
        .period-box {
            border-radius: 12px;
            padding: 20px;
            position: relative;
            overflow: hidden;
        }

        .period-base {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.1), rgba(59, 130, 246, 0.05));
            border: 1px solid rgba(59, 130, 246, 0.2);
        }

        .period-compare {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), rgba(16, 185, 129, 0.05));
            border: 1px solid rgba(16, 185, 129, 0.2);
        }

        /* Tooltip styling */
        .tooltip-container {
            position: relative;
        }

        .tooltip-container:hover .tooltip {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .tooltip {
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%) translateY(10px);
            background: #1f2937;
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 12px;
            white-space: nowrap;
            opacity: 0;
            visibility: hidden;
            transition: all 0.2s ease;
            z-index: 1000;
            pointer-events: none;
        }

        .tooltip::after {
            content: '';
            position: absolute;
            top: 100%;
            left: 50%;
            transform: translateX(-50%);
            border: 6px solid transparent;
            border-top-color: #1f2937;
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
                    <a href="../cash_flow/cash_flow.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-money-bill-wave w-5 text-center"></i>
                        <span class="text-sm font-medium">Cash Flow</span>
                    </a>
                </li>
                <li>
                    <a href="../equity_statement/equity_statement.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-hand-holding-usd w-5 text-center"></i>
                        <span class="text-sm font-medium">Equity Statement</span>
                    </a>
                </li>
                <li>
                    <a href="comparative.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link active">
                        <i class="fas fa-exchange-alt w-5 text-center"></i>
                        <span class="text-sm font-medium">Comparative</span>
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
                    <input type="text" placeholder="Search comparative accounts..."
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
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-green-600 flex items-center justify-center shadow-lg">
                                <i class="fas fa-exchange-alt text-white text-xl"></i>
                            </div>
                            <div>
                                <h1 class="text-3xl font-bold gradient-text">Comparative Financial Statements</h1>
                                <p class="text-gray-600">Side-by-side financial analysis</p>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <!-- Period Selection -->
                        <div class="flex flex-wrap gap-3">
                            <div class="flex items-center space-x-2">
                                <span class="text-sm font-medium text-gray-700">Compare:</span>
                                <select id="periodType" class="border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
                                    <option value="yearly" <?= $period_type == 'yearly' ? 'selected' : '' ?>>Yearly</option>
                                    <option value="quarterly" <?= $period_type == 'quarterly' ? 'selected' : '' ?>>Quarterly</option>
                                    <option value="monthly" <?= $period_type == 'monthly' ? 'selected' : '' ?>>Monthly</option>
                                </select>
                            </div>
                            <div class="flex items-center space-x-2">
                                <span class="text-sm font-medium text-gray-700">Base:</span>
                                <select id="basePeriod" class="border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
                                    <?php if ($period_type == 'yearly'): ?>
                                            <?php foreach ($available_years as $year): ?>
                                                    <option value="<?= $year ?>" <?= $base_period == $year ? 'selected' : '' ?>>Year <?= $year ?></option>
                                            <?php endforeach; ?>
                                    <?php elseif ($period_type == 'quarterly'): ?>
                                            <option value="1" <?= $base_period == 1 ? 'selected' : '' ?>>Q1</option>
                                            <option value="2" <?= $base_period == 2 ? 'selected' : '' ?>>Q2</option>
                                            <option value="3" <?= $base_period == 3 ? 'selected' : '' ?>>Q3</option>
                                            <option value="4" <?= $base_period == 4 ? 'selected' : '' ?>>Q4</option>
                                    <?php else: ?>
                                            <?php for ($i = 1; $i <= 12; $i++): ?>
                                                    <option value="<?= $i ?>" <?= $base_period == $i ? 'selected' : '' ?>>
                                                        <?= date('F', mktime(0, 0, 0, $i, 1)) ?>
                                                    </option>
                                            <?php endfor; ?>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="flex items-center space-x-2">
                                <span class="text-sm font-medium text-gray-700">vs:</span>
                                <select id="comparePeriod" class="border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
                                    <?php if ($period_type == 'yearly'): ?>
                                            <?php foreach ($available_years as $year): ?>
                                                    <option value="<?= $year ?>" <?= $compare_period == $year ? 'selected' : '' ?>>Year <?= $year ?></option>
                                            <?php endforeach; ?>
                                    <?php elseif ($period_type == 'quarterly'): ?>
                                            <option value="1" <?= $compare_period == 1 ? 'selected' : '' ?>>Q1</option>
                                            <option value="2" <?= $compare_period == 2 ? 'selected' : '' ?>>Q2</option>
                                            <option value="3" <?= $compare_period == 3 ? 'selected' : '' ?>>Q3</option>
                                            <option value="4" <?= $compare_period == 4 ? 'selected' : '' ?>>Q4</option>
                                    <?php else: ?>
                                            <?php for ($i = 1; $i <= 12; $i++): ?>
                                                    <option value="<?= $i ?>" <?= $compare_period == $i ? 'selected' : '' ?>>
                                                        <?= date('F', mktime(0, 0, 0, $i, 1)) ?>
                                                    </option>
                                            <?php endfor; ?>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <button onclick="loadComparative()" 
                                class="px-4 py-2.5 bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition-all shadow-sm hover:shadow-md flex items-center gap-2">
                                <i class="fas fa-sync-alt"></i>
                                <span>Compare</span>
                            </button>
                        </div>
                        
                        <!-- Main Action Buttons -->
                        <button onclick="printComparative()" 
                            class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl hover:opacity-90 transition-all shadow-lg hover:shadow-xl flex items-center gap-2">
                            <i class="fas fa-print"></i>
                            <span>Print Comparison</span>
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
                                    <a href="export_comparative.php?format=pdf" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-file-pdf text-red-500 mr-3"></i>
                                        <div>
                                            <p class="font-medium">Export as PDF</p>
                                            <p class="text-xs text-gray-500">High quality print</p>
                                        </div>
                                    </a>
                                    <a href="export_comparative.php?format=excel" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-file-excel text-green-500 mr-3"></i>
                                        <div>
                                            <p class="font-medium">Export as Excel</p>
                                            <p class="text-xs text-gray-500">Editable data</p>
                                        </div>
                                    </a>
                                    <a href="export_comparative.php?format=csv" class="flex items-center px-4 py-3 text-sm text-gray-700 hover:bg-gray-100">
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

                <!-- Comparison Overview -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Revenue Growth</p>
                                <p class="text-2xl font-bold <?= $kpis['revenue_growth'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= number_format($kpis['revenue_growth'], 1) ?>%
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-green-100 to-green-200 flex items-center justify-center">
                                <i class="fas fa-chart-line <?= $kpis['revenue_growth'] >= 0 ? 'text-green-600' : 'text-red-600' ?>"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <span class="trend-indicator <?= $trend_info[0] == 'Excellent' ? 'trend-excellent' :
                                ($trend_info[0] == 'Good' ? 'trend-good' :
                                    ($trend_info[0] == 'Stable' ? 'trend-stable' :
                                        ($trend_info[0] == 'Declining' ? 'trend-declining' : 'trend-concerning'))) ?>">
                                <?= $trend_info[0] ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Profit Growth</p>
                                <p class="text-2xl font-bold <?= $kpis['profit_growth'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= number_format($kpis['profit_growth'], 1) ?>%
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-blue-100 to-blue-200 flex items-center justify-center">
                                <i class="fas fa-money-bill-wave <?= $kpis['profit_growth'] >= 0 ? 'text-green-600' : 'text-red-600' ?>"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <div class="progress-bar">
                                <div class="progress-fill <?= $kpis['profit_growth'] >= 15 ? 'bg-gradient-to-r from-green-400 to-emerald-500' :
                                    ($kpis['profit_growth'] >= 0 ? 'bg-gradient-to-r from-blue-400 to-blue-500' :
                                        'bg-gradient-to-r from-red-400 to-red-500') ?>" 
                                     style="width: <?= min(100, abs($kpis['profit_growth'])) ?>%"></div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Asset Growth</p>
                                <p class="text-2xl font-bold <?= $kpis['asset_growth'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= number_format($kpis['asset_growth'], 1) ?>%
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-purple-100 to-purple-200 flex items-center justify-center">
                                <i class="fas fa-landmark <?= $kpis['asset_growth'] >= 0 ? 'text-green-600' : 'text-red-600' ?>"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <p class="text-sm text-gray-600">Total assets increased</p>
                        </div>
                    </div>
                    
                    <div class="glass-card hover-lift p-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600 mb-1">Cash Growth</p>
                                <p class="text-2xl font-bold <?= $kpis['cash_growth'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= number_format($kpis['cash_growth'], 1) ?>%
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-gradient-to-r from-yellow-100 to-yellow-200 flex items-center justify-center">
                                <i class="fas fa-piggy-bank <?= $kpis['cash_growth'] >= 0 ? 'text-green-600' : 'text-red-600' ?>"></i>
                            </div>
                        </div>
                        <div class="mt-3">
                            <p class="text-sm text-gray-600">Cash position improved</p>
                        </div>
                    </div>
                </div>

                <!-- Period Comparison Header -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                    <div class="period-box period-base">
                        <div class="flex items-center justify-between mb-4">
                            <div>
                                <p class="text-sm font-medium text-blue-600">Base Period</p>
                                <p class="text-xl font-bold text-gray-800"><?= $base_period_name ?></p>
                            </div>
                            <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center">
                                <i class="fas fa-calendar-alt text-blue-600"></i>
                            </div>
                        </div>
                        <div class="space-y-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Revenue:</span>
                                <span class="font-medium"><?= formatCurrency($comparative_data['profit_loss']['sections'][0]['total']['base']) ?></span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Net Profit:</span>
                                <span class="font-medium"><?= formatCurrency($comparative_data['profit_loss']['sections'][0]['total']['base'] -
                                    $comparative_data['profit_loss']['sections'][1]['total']['base'] -
                                    $comparative_data['profit_loss']['sections'][2]['total']['base']) ?></span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Total Assets:</span>
                                <span class="font-medium"><?= formatCurrency($comparative_data['balance_sheet']['sections'][0]['total']['base']) ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="period-box period-compare">
                        <div class="flex items-center justify-between mb-4">
                            <div>
                                <p class="text-sm font-medium text-green-600">Comparison Period</p>
                                <p class="text-xl font-bold text-gray-800"><?= $compare_period_name ?></p>
                            </div>
                            <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center">
                                <i class="fas fa-calendar-check text-green-600"></i>
                            </div>
                        </div>
                        <div class="space-y-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Revenue:</span>
                                <span class="font-medium"><?= formatCurrency($comparative_data['profit_loss']['sections'][0]['total']['compare']) ?></span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Net Profit:</span>
                                <span class="font-medium"><?= formatCurrency($comparative_data['profit_loss']['sections'][0]['total']['compare'] -
                                    $comparative_data['profit_loss']['sections'][1]['total']['compare'] -
                                    $comparative_data['profit_loss']['sections'][2]['total']['compare']) ?></span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Total Assets:</span>
                                <span class="font-medium"><?= formatCurrency($comparative_data['balance_sheet']['sections'][0]['total']['compare']) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Statement Tabs -->
            <div class="mb-6">
                <div class="flex space-x-4 border-b border-gray-200">
                    <button id="tabPnl" onclick="showStatement('profit_loss')" 
                            class="px-4 py-3 font-medium border-b-2 border-blue-600 text-blue-600">
                        <i class="fas fa-chart-line mr-2"></i>Profit & Loss
                    </button>
                    <button id="tabBalance" onclick="showStatement('balance_sheet')" 
                            class="px-4 py-3 font-medium text-gray-600 hover:text-blue-600">
                        <i class="fas fa-balance-scale mr-2"></i>Balance Sheet
                    </button>
                    <button id="tabCashflow" onclick="showStatement('cash_flow')" 
                            class="px-4 py-3 font-medium text-gray-600 hover:text-blue-600">
                        <i class="fas fa-money-bill-wave mr-2"></i>Cash Flow
                    </button>
                </div>
            </div>

            <!-- Comparative Statements -->
            <div id="statementContent">
                <!-- Profit & Loss Statement -->
                <div id="profit_loss" class="statement-section">
                    <div class="glass-card hover-lift mb-8 overflow-hidden">
                        <div class="glass-card-header p-6">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                                        <i class="fas <?= $comparative_data['profit_loss']['icon'] ?>" style="color: <?= $comparative_data['profit_loss']['color'] ?>"></i>
                                    </div>
                                    <div>
                                        <h3 class="text-xl font-bold text-gray-800"><?= $comparative_data['profit_loss']['title'] ?></h3>
                                        <p class="text-gray-600"><?= $base_period_name ?> vs <?= $compare_period_name ?></p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm text-gray-600">Analysis generated: <?= date('F j, Y H:i') ?></p>
                                    <p class="text-sm text-gray-600">Prepared by: <?= htmlspecialchars($display_name) ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="p-6">
                            <div class="overflow-x-auto">
                                <table class="comparative-table">
                                    <thead>
                                        <tr>
                                            <th>Account</th>
                                            <th><?= $comparative_data['profit_loss']['columns']['base'] ?></th>
                                            <th><?= $comparative_data['profit_loss']['columns']['compare'] ?></th>
                                            <th><?= $comparative_data['profit_loss']['columns']['absolute'] ?></th>
                                            <th><?= $comparative_data['profit_loss']['columns']['percentage'] ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($comparative_data['profit_loss']['sections'] as $section): ?>
                                                <!-- Section Header -->
                                                <tr class="account-group">
                                                    <td colspan="5" class="text-lg font-bold py-4"><?= $section['name'] ?></td>
                                                </tr>
                                            
                                                <!-- Accounts -->
                                                <?php foreach ($section['accounts'] as $account): ?>
                                                    <tr class="account-item">
                                                        <td><?= $account['name'] ?></td>
                                                        <td class="font-medium"><?= formatCurrency($account['base']) ?></td>
                                                        <td class="font-medium"><?= formatCurrency($account['compare']) ?></td>
                                                        <td>
                                                            <div class="variance-cell <?= getVarianceClass($account['absolute']) ?>">
                                                                <?= formatCurrency($account['absolute']) ?>
                                                            </div>
                                                        </td>
                                                        <td class="font-bold"><?= formatPercentage($account['percentage']) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            
                                                <!-- Section Total -->
                                                <?php if (isset($section['total'])): ?>
                                                    <tr class="account-total">
                                                        <td class="font-bold"><?= $section['total']['name'] ?></td>
                                                        <td class="font-bold"><?= formatCurrency($section['total']['base']) ?></td>
                                                        <td class="font-bold"><?= formatCurrency($section['total']['compare']) ?></td>
                                                        <td>
                                                            <div class="variance-cell <?= getVarianceClass($section['total']['absolute']) ?>">
                                                                <?= formatCurrency($section['total']['absolute']) ?>
                                                            </div>
                                                        </td>
                                                        <td class="font-bold"><?= formatPercentage($section['total']['percentage']) ?></td>
                                                    </tr>
                                                <?php endif; ?>
                                        <?php endforeach; ?>
                                        
                                        <!-- Net Profit Calculation -->
                                        <tr class="account-total" style="background: linear-gradient(135deg, #dcfce7, #bbf7d0);">
                                            <td class="font-bold text-green-800">Net Profit for the Period</td>
                                            <td class="font-bold text-green-800">
                                                <?= formatCurrency($comparative_data['profit_loss']['sections'][0]['total']['base'] -
                                                    $comparative_data['profit_loss']['sections'][1]['total']['base'] -
                                                    $comparative_data['profit_loss']['sections'][2]['total']['base']) ?>
                                            </td>
                                            <td class="font-bold text-green-800">
                                                <?= formatCurrency($comparative_data['profit_loss']['sections'][0]['total']['compare'] -
                                                    $comparative_data['profit_loss']['sections'][1]['total']['compare'] -
                                                    $comparative_data['profit_loss']['sections'][2]['total']['compare']) ?>
                                            </td>
                                            <td colspan="2" class="font-bold text-center text-green-800">
                                                <?= formatPercentage($kpis['profit_growth']) ?>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Balance Sheet Statement (Hidden by default) -->
                <div id="balance_sheet" class="statement-section hidden">
                    <div class="glass-card hover-lift mb-8 overflow-hidden">
                        <div class="glass-card-header p-6">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                        <i class="fas <?= $comparative_data['balance_sheet']['icon'] ?>" style="color: <?= $comparative_data['balance_sheet']['color'] ?>"></i>
                                    </div>
                                    <div>
                                        <h3 class="text-xl font-bold text-gray-800"><?= $comparative_data['balance_sheet']['title'] ?></h3>
                                        <p class="text-gray-600"><?= $base_period_name ?> vs <?= $compare_period_name ?></p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm text-gray-600">Analysis generated: <?= date('F j, Y H:i') ?></p>
                                    <p class="text-sm text-gray-600">Prepared by: <?= htmlspecialchars($display_name) ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="p-6">
                            <div class="overflow-x-auto">
                                <table class="comparative-table">
                                    <thead>
                                        <tr>
                                            <th>Account</th>
                                            <th><?= $comparative_data['balance_sheet']['columns']['base'] ?></th>
                                            <th><?= $comparative_data['balance_sheet']['columns']['compare'] ?></th>
                                            <th><?= $comparative_data['balance_sheet']['columns']['absolute'] ?></th>
                                            <th><?= $comparative_data['balance_sheet']['columns']['percentage'] ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($comparative_data['balance_sheet']['sections'] as $section): ?>
                                                <!-- Section Header -->
                                                <tr class="account-group">
                                                    <td colspan="5" class="text-lg font-bold py-4"><?= $section['name'] ?></td>
                                                </tr>
                                            
                                                <!-- Subsections -->
                                                <?php foreach ($section['subsections'] as $subsection): ?>
                                                        <tr class="account-subgroup">
                                                            <td colspan="5" class="font-semibold py-3"><?= $subsection['name'] ?></td>
                                                        </tr>
                                                
                                                        <!-- Accounts -->
                                                        <?php foreach ($subsection['accounts'] as $account): ?>
                                                            <tr class="account-item">
                                                                <td><?= $account['name'] ?></td>
                                                                <td class="font-medium"><?= formatCurrency($account['base']) ?></td>
                                                                <td class="font-medium"><?= formatCurrency($account['compare']) ?></td>
                                                                <td>
                                                                    <div class="variance-cell <?= getVarianceClass($account['absolute']) ?>">
                                                                        <?= formatCurrency($account['absolute']) ?>
                                                                    </div>
                                                                </td>
                                                                <td class="font-bold"><?= formatPercentage($account['percentage']) ?></td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                <?php endforeach; ?>
                                            
                                                <!-- Section Total -->
                                                <?php if (isset($section['total'])): ?>
                                                    <tr class="account-total">
                                                        <td class="font-bold"><?= $section['total']['name'] ?></td>
                                                        <td class="font-bold"><?= formatCurrency($section['total']['base']) ?></td>
                                                        <td class="font-bold"><?= formatCurrency($section['total']['compare']) ?></td>
                                                        <td>
                                                            <div class="variance-cell <?= getVarianceClass($section['total']['absolute']) ?>">
                                                                <?= formatCurrency($section['total']['absolute']) ?>
                                                            </div>
                                                        </td>
                                                        <td class="font-bold"><?= formatPercentage($section['total']['percentage']) ?></td>
                                                    </tr>
                                                <?php endif; ?>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Cash Flow Statement (Hidden by default) -->
                <div id="cash_flow" class="statement-section hidden">
                    <div class="glass-card hover-lift mb-8 overflow-hidden">
                        <div class="glass-card-header p-6">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center mr-3">
                                        <i class="fas <?= $comparative_data['cash_flow']['icon'] ?>" style="color: <?= $comparative_data['cash_flow']['color'] ?>"></i>
                                    </div>
                                    <div>
                                        <h3 class="text-xl font-bold text-gray-800"><?= $comparative_data['cash_flow']['title'] ?></h3>
                                        <p class="text-gray-600"><?= $base_period_name ?> vs <?= $compare_period_name ?></p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm text-gray-600">Analysis generated: <?= date('F j, Y H:i') ?></p>
                                    <p class="text-sm text-gray-600">Prepared by: <?= htmlspecialchars($display_name) ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="p-6">
                            <div class="overflow-x-auto">
                                <table class="comparative-table">
                                    <thead>
                                        <tr>
                                            <th>Account</th>
                                            <th><?= $comparative_data['cash_flow']['columns']['base'] ?></th>
                                            <th><?= $comparative_data['cash_flow']['columns']['compare'] ?></th>
                                            <th><?= $comparative_data['cash_flow']['columns']['absolute'] ?></th>
                                            <th><?= $comparative_data['cash_flow']['columns']['percentage'] ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($comparative_data['cash_flow']['sections'] as $section): ?>
                                                <!-- Section Header -->
                                                <tr class="account-group">
                                                    <td colspan="5" class="text-lg font-bold py-4"><?= $section['name'] ?></td>
                                                </tr>
                                            
                                                <!-- Accounts -->
                                                <?php foreach ($section['accounts'] as $account): ?>
                                                    <tr class="account-item">
                                                        <td><?= $account['name'] ?></td>
                                                        <td class="font-medium"><?= formatCurrency($account['base']) ?></td>
                                                        <td class="font-medium"><?= formatCurrency($account['compare']) ?></td>
                                                        <td>
                                                            <div class="variance-cell <?= getVarianceClass($account['absolute']) ?>">
                                                                <?= formatCurrency($account['absolute']) ?>
                                                            </div>
                                                        </td>
                                                        <td class="font-bold"><?= formatPercentage($account['percentage']) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            
                                                <!-- Section Total -->
                                                <?php if (isset($section['total'])): ?>
                                                    <tr class="account-total">
                                                        <td class="font-bold"><?= $section['total']['name'] ?></td>
                                                        <td class="font-bold"><?= formatCurrency($section['total']['base']) ?></td>
                                                        <td class="font-bold"><?= formatCurrency($section['total']['compare']) ?></td>
                                                        <td>
                                                            <div class="variance-cell <?= getVarianceClass($section['total']['absolute']) ?>">
                                                                <?= formatCurrency($section['total']['absolute']) ?>
                                                            </div>
                                                        </td>
                                                        <td class="font-bold"><?= formatPercentage($section['total']['percentage']) ?></td>
                                                    </tr>
                                                <?php endif; ?>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Trend Analysis -->
            <div class="glass-card p-6 mb-8">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-bold text-gray-800">Trend Analysis & Insights</h3>
                    <button onclick="generateTrendReport()" class="text-sm bg-gradient-to-r from-blue-500 to-blue-600 text-white px-4 py-2 rounded-lg hover:opacity-90">
                        Generate Trend Report
                    </button>
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Revenue Trend Chart -->
                    <div class="chart-container">
                        <canvas id="revenueTrendChart"></canvas>
                    </div>
                    
                    <!-- Key Insights -->
                    <div>
                        <h4 class="font-semibold text-gray-700 mb-4">Key Comparative Insights</h4>
                        <div class="space-y-4">
                            <div class="p-4 bg-gradient-to-r from-green-50 to-green-100 rounded-lg">
                                <div class="flex items-center mb-2">
                                    <div class="w-8 h-8 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-arrow-up text-green-600"></i>
                                    </div>
                                    <h5 class="font-bold text-gray-800">Strong Revenue Growth</h5>
                                </div>
                                <p class="text-sm text-gray-600">Revenue increased by <?= number_format($kpis['revenue_growth'], 1) ?>% year-over-year, indicating strong market position and effective sales strategies.</p>
                            </div>
                            
                            <div class="p-4 bg-gradient-to-r from-blue-50 to-blue-100 rounded-lg">
                                <div class="flex items-center mb-2">
                                    <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-chart-line text-blue-600"></i>
                                    </div>
                                    <h5 class="font-bold text-gray-800">Improving Profitability</h5>
                                </div>
                                <p class="text-sm text-gray-600">Profit margins improved by <?= number_format($kpis['profit_growth'] - $kpis['revenue_growth'], 1) ?>%, suggesting better cost control and operational efficiency.</p>
                            </div>
                            
                            <div class="p-4 bg-gradient-to-r from-yellow-50 to-yellow-100 rounded-lg">
                                <div class="flex items-center mb-2">
                                    <div class="w-8 h-8 rounded-full bg-yellow-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-exclamation-triangle text-yellow-600"></i>
                                    </div>
                                    <h5 class="font-bold text-gray-800">Watch: Expense Growth</h5>
                                </div>
                                <p class="text-sm text-gray-600">Operating expenses grew slightly faster than revenue. Consider reviewing discretionary spending and efficiency improvements.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Panel -->
            <div class="glass-card p-6 mb-8">
                <h3 class="text-lg font-bold text-gray-800 mb-6">Comparative Analysis Actions</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <a href="print_comparative.php" target="_blank"
                        class="action-btn group bg-gradient-to-r from-blue-50 to-blue-100 p-5 rounded-xl hover:from-blue-100 hover:to-blue-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-blue-500 to-blue-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-print text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Print Analysis</h4>
                        <p class="text-sm text-gray-600">Complete comparative report</p>
                    </a>
                    
                    <a href="email_comparative.php"
                        class="action-btn group bg-gradient-to-r from-green-50 to-green-100 p-5 rounded-xl hover:from-green-100 hover:to-green-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-green-500 to-green-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-paper-plane text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Share with Team</h4>
                        <p class="text-sm text-gray-600">Email to management team</p>
                    </a>
                    
                    <a href="multi_year_comparison.php"
                        class="action-btn group bg-gradient-to-r from-purple-50 to-purple-100 p-5 rounded-xl hover:from-purple-100 hover:to-purple-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-purple-500 to-purple-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-chart-bar text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Multi-Year View</h4>
                        <p class="text-sm text-gray-600">3-5 year trend analysis</p>
                    </a>
                    
                    <a href="budget_vs_actual.php"
                        class="action-btn group bg-gradient-to-r from-yellow-50 to-yellow-100 p-5 rounded-xl hover:from-yellow-100 hover:to-yellow-200 transition-all flex flex-col items-center text-center">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-r from-yellow-500 to-yellow-600 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                            <i class="fas fa-bullseye text-white text-xl"></i>
                        </div>
                        <h4 class="font-bold text-gray-800 mb-1">Budget vs Actual</h4>
                        <p class="text-sm text-gray-600">Performance vs forecast</p>
                    </a>
                </div>
            </div>

            <!-- Quick Insights -->
            <div class="glass-card p-6">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-bold text-gray-800">Comparative Quick Insights</h3>
                    <button onclick="toggleAllInsights()" class="text-sm bg-gradient-to-r from-gray-500 to-gray-600 text-white px-4 py-2 rounded-lg hover:opacity-90">
                        Toggle All Insights
                    </button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="bg-gradient-to-br from-green-50 to-green-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                                <i class="fas fa-chart-line text-green-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Growth Leader</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">Revenue showed strongest growth at <?= number_format($kpis['revenue_growth'], 1) ?>% increase</p>
                        <div class="flex items-center text-sm text-green-600">
                            <i class="fas fa-trophy mr-1"></i>
                            <span>Top performing category</span>
                        </div>
                    </div>
                    
                    <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                <i class="fas fa-balance-scale text-blue-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Financial Health</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">Assets grew faster than liabilities, improving balance sheet strength</p>
                        <div class="flex items-center text-sm text-blue-600">
                            <i class="fas fa-shield-alt mr-1"></i>
                            <span>Strong financial position</span>
                        </div>
                    </div>
                    
                    <div class="bg-gradient-to-br from-purple-50 to-purple-100 p-5 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center mr-3">
                                <i class="fas fa-lightbulb text-purple-600"></i>
                            </div>
                            <h4 class="font-bold text-gray-800">Recommendations</h4>
                        </div>
                        <p class="text-sm text-gray-600 mb-2">Consider investing in areas showing strongest growth momentum</p>
                        <a href="comparative_recommendations.php" class="text-sm text-purple-600 hover:text-purple-800 flex items-center">
                            <span>View detailed recommendations</span>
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
                class="w-14 h-14 rounded-full bg-gradient-to-r from-blue-600 to-green-600 text-white shadow-xl hover:shadow-2xl transition-all flex items-center justify-center">
                <i class="fas fa-plus text-xl"></i>
            </button>
        </div>
    </div>

    <!-- Custom Range Modal -->
    <div id="customRangeModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-lg mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-lg font-bold text-gray-800">Custom Comparative Analysis</h3>
                <button onclick="hideCustomRange()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="p-6">
                <div class="space-y-6">
                    <div>
                        <h4 class="font-medium text-gray-700 mb-3">Select Base Period</h4>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm text-gray-600 mb-2">Start Date</label>
                                <input type="date" id="baseStart" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            </div>
                            <div>
                                <label class="block text-sm text-gray-600 mb-2">End Date</label>
                                <input type="date" id="baseEnd" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            </div>
                        </div>
                    </div>
                    <div>
                        <h4 class="font-medium text-gray-700 mb-3">Select Comparison Period</h4>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm text-gray-600 mb-2">Start Date</label>
                                <input type="date" id="compareStart" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            </div>
                            <div>
                                <label class="block text-sm text-gray-600 mb-2">End Date</label>
                                <input type="date" id="compareEnd" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <button onclick="hideCustomRange()"
                        class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                        Cancel
                    </button>
                    <button onclick="loadCustomComparative()"
                        class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                        Generate Comparative
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Initialize Charts
        document.addEventListener('DOMContentLoaded', function() {
            // Revenue Trend Chart
            const revenueCtx = document.getElementById('revenueTrendChart').getContext('2d');
            new Chart(revenueCtx, {
                type: 'line',
                data: {
                    labels: ['Q1', 'Q2', 'Q3', 'Q4'],
                    datasets: [
                        {
                            label: '<?= $compare_period_name ?>',
                            data: [650000, 700000, 750000, 820000],
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16, 185, 129, 0.1)',
                            tension: 0.4,
                            fill: true
                        },
                        {
                            label: '<?= $base_period_name ?>',
                            data: [750000, 820000, 880000, 950000],
                            borderColor: '#3b82f6',
                            backgroundColor: 'rgba(59, 130, 246, 0.1)',
                            tension: 0.4,
                            fill: true
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.dataset.label + ': MWK ' + context.raw.toLocaleString();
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
                    showNotification('Refreshing comparative analysis...', 'info');
                    setTimeout(() => location.reload(), 1000);
                    break;
                case 'bookmark':
                    showNotification('Bookmark added to Comparative Analysis', 'success');
                    break;
                case 'share':
                    showNotification('Sharing options opened', 'info');
                    break;
            }
        }

        function quickSave() {
            showNotification('Comparative analysis saved successfully', 'success');
        }

        function quickBookmark() {
            showNotification('Added to bookmarks', 'success');
        }

        function quickShare() {
            showNotification('Share dialog opened', 'info');
        }

        // Load comparative for selected periods
        function loadComparative() {
            const type = document.getElementById('periodType').value;
            const base = document.getElementById('basePeriod').value;
            const compare = document.getElementById('comparePeriod').value;
            window.location.href = `comparative.php?type=${type}&base=${base}&compare=${compare}`;
        }

        // Show statement
        function showStatement(statementId) {
            // Hide all statements
            document.querySelectorAll('.statement-section').forEach(section => {
                section.classList.add('hidden');
            });
            
            // Show selected statement
            document.getElementById(statementId).classList.remove('hidden');
            
            // Update active tab
            document.querySelectorAll('button[id^="tab"]').forEach(tab => {
                tab.classList.remove('border-blue-600', 'text-blue-600');
                tab.classList.add('text-gray-600');
            });
            
            document.getElementById('tab' + statementId.charAt(0).toUpperCase() + statementId.slice(1))
                .classList.add('border-blue-600', 'text-blue-600');
        }

        // Show custom range modal
        function showCustomRange() {
            document.getElementById('customRangeModal').classList.remove('hidden');
        }

        // Hide custom range modal
        function hideCustomRange() {
            document.getElementById('customRangeModal').classList.add('hidden');
        }

        // Load custom comparative
        function loadCustomComparative() {
            const baseStart = document.getElementById('baseStart').value;
            const baseEnd = document.getElementById('baseEnd').value;
            const compareStart = document.getElementById('compareStart').value;
            const compareEnd = document.getElementById('compareEnd').value;
            
            if (!baseStart || !baseEnd || !compareStart || !compareEnd) {
                alert('Please select all date ranges');
                return;
            }
            
            // In a real app, you would redirect to a custom comparative endpoint
            alert(`Generating comparative from ${baseStart} to ${baseEnd} vs ${compareStart} to ${compareEnd}`);
            hideCustomRange();
        }

        // Print comparative
        function printComparative() {
            window.print();
        }

        // Main Action Functions
        function generateTrendReport() {
            window.open('trend_report.php?type=<?= $period_type ?>&base=<?= $base_period ?>&compare=<?= $compare_period ?>', '_blank');
        }

        function toggleAllInsights() {
            const insights = document.querySelectorAll('.bg-gradient-to-br');
            insights.forEach(insight => {
                insight.classList.toggle('hidden');
            });
            showNotification('Toggled all insights', 'info');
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
            const rows = document.querySelectorAll('.comparative-table tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                if (text.includes(searchTerm)) {
                    row.style.opacity = '1';
                    row.style.backgroundColor = '';
                    row.classList.add('ring-1', 'ring-blue-300');
                } else {
                    row.style.opacity = '0.5';
                    row.style.backgroundColor = '#f9fafb';
                    row.classList.remove('ring-1', 'ring-blue-300');
                }
            });
        });

        // Auto-refresh notification
        setTimeout(() => {
            if (Math.random() > 0.7) { // 30% chance
                showNotification('Comparative data updated with latest figures', 'info');
            }
        }, 10000);

        // Initialize date inputs for custom range
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date();
            const lastYear = new Date(today.getFullYear() - 1, today.getMonth(), today.getDate());
            
            // Set base period to current year
            document.getElementById('baseStart').valueAsDate = new Date(today.getFullYear(), 0, 1);
            document.getElementById('baseEnd').valueAsDate = today;
            
            // Set comparison period to previous year
            document.getElementById('compareStart').valueAsDate = new Date(lastYear.getFullYear(), 0, 1);
            document.getElementById('compareEnd').valueAsDate = lastYear;
            
            // Highlight significant variances
            document.querySelectorAll('.variance-cell').forEach(cell => {
                const value = parseFloat(cell.textContent.replace(/[^\d.-]/g, ''));
                if (Math.abs(value) > 1000000) { // More than 1 million variance
                    cell.classList.add('ring-2', 'ring-yellow-300');
                    cell.innerHTML += ' <i class="fas fa-exclamation-circle text-yellow-500 ml-1"></i>';
                }
            });
        });
    </script>
</body>

</html>