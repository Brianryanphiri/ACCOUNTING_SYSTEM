<?php
session_start();
require_once '../../includes/db_connect.php';
require_once 'includes/ComparativeEngine.php';

// Check authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'user';
$engine = new ComparativeEngine\ComparativeEngine($conn, $user_id);

// Get saved comparisons
$saved_stmt = $conn->prepare("
    SELECT sc.*, 
           COUNT(DISTINCT cv.id) as data_points,
           COUNT(DISTINCT cc.id) as comments_count
    FROM saved_comparisons sc
    LEFT JOIN comparison_values cv ON sc.id = cv.comparison_id
    LEFT JOIN comparison_comments cc ON sc.id = cc.comparison_id
    WHERE sc.user_id = ?
    GROUP BY sc.id
    ORDER BY sc.is_favorite DESC, sc.updated_at DESC
    LIMIT 10
");
$saved_stmt->bind_param("i", $user_id);
$saved_stmt->execute();
$saved_comparisons = $saved_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get templates
$template_stmt = $conn->prepare("
    SELECT * FROM comparison_templates 
    WHERE user_id = ? OR is_public = 1
    ORDER BY use_count DESC
    LIMIT 5
");
$template_stmt->bind_param("i", $user_id);
$template_stmt->execute();
$templates = $template_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comparative Statements - AccuFlow</title>
    
    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Date Range Picker -->
    <link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
    
    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --success-gradient: linear-gradient(135deg, #10b981 0%, #059669 100%);
            --warning-gradient: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            --danger-gradient: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
        }
        
        body {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            min-height: 100vh;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        
        .comparison-card {
            background: white;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            overflow: hidden;
        }
        
        .comparison-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            border-color: #cbd5e0;
        }
        
        .statement-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .badge-profit-loss { background: #dbeafe; color: #1d4ed8; }
        .badge-balance-sheet { background: #dcfce7; color: #166534; }
        .badge-cash-flow { background: #fef3c7; color: #92400e; }
        .badge-equity { background: #f3e8ff; color: #7c3aed; }
        
        .variance-indicator {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 6px;
        }
        
        .variance-positive { background: #10b981; }
        .variance-negative { background: #ef4444; }
        .variance-neutral { background: #94a3b8; }
        
        .period-selector {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 16px;
            background: white;
        }
        
        .period-card {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px;
        }
        
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            border: 1px solid #e2e8f0;
        }
        
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            margin-bottom: 12px;
        }
        
        .comparison-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        .comparison-table th {
            background: #f8fafc;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 12px;
            letter-spacing: 0.05em;
            padding: 12px 16px;
            border-bottom: 2px solid #e2e8f0;
        }
        
        .comparison-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
        }
        
        .comparison-table tr:hover {
            background: #f8fafc;
        }
        
        .amount-cell {
            font-family: 'SF Mono', Monaco, 'Courier New', monospace;
            font-weight: 500;
            text-align: right;
        }
        
        .indent-0 { padding-left: 16px; }
        .indent-1 { padding-left: 32px; }
        .indent-2 { padding-left: 48px; }
        .indent-3 { padding-left: 64px; }
        
        .subtotal-row {
            background: #f8fafc;
            font-weight: 600;
            border-top: 2px solid #e2e8f0;
        }
        
        .total-row {
            background: #1e293b;
            color: white;
            font-weight: 700;
        }
        
        .variance-cell {
            font-weight: 600;
            text-align: center;
            min-width: 100px;
        }
        
        .variance-positive { color: #10b981; }
        .variance-negative { color: #ef4444; }
        .variance-neutral { color: #64748b; }
        
        .trend-chart {
            height: 300px;
            background: white;
            border-radius: 12px;
            padding: 20px;
        }
        
        .action-btn {
            transition: all 0.2s ease;
        }
        
        .action-btn:hover {
            transform: translateY(-1px);
        }
        
        .glass-panel {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .fade-in {
            animation: fadeIn 0.3s ease-out;
        }
        
        .loading-shimmer {
            background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
            background-size: 200% 100%;
            animation: shimmer 1.5s infinite;
        }
        
        @keyframes shimmer {
            0% { background-position: -200% 0; }
            100% { background-position: 200% 0; }
        }
    </style>
</head>
<body class="flex">

    <!-- Sidebar -->
    <div class="w-64 bg-white border-r border-gray-200 h-screen flex flex-col sticky top-0">
        <div class="p-6 border-b border-gray-200">
            <h1 class="text-xl font-bold text-gray-800">AccuFlow</h1>
            <p class="text-sm text-gray-500">Comparative Analysis</p>
        </div>
        <nav class="flex-1 p-4 overflow-y-auto">
            <div class="mb-6">
                <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-2">Navigation</h3>
                <ul class="space-y-1">
                    <li>
                        <a href="index.php" class="flex items-center gap-3 px-3 py-2 rounded-lg bg-blue-50 text-blue-700">
                            <i class="fas fa-exchange-alt w-5 text-center"></i>
                            <span class="text-sm font-medium">Comparative Statements</span>
                        </a>
                    </li>
                    <li>
                        <a href="../financial_statements/financial_statements.php" class="flex items-center gap-3 px-3 py-2 rounded-lg text-gray-700 hover:bg-gray-100">
                            <i class="fas fa-file-invoice-dollar w-5 text-center"></i>
                            <span class="text-sm font-medium">Financial Statements</span>
                        </a>
                    </li>
                </ul>
            </div>
            
            <div class="mb-6">
                <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-2">Quick Actions</h3>
                <ul class="space-y-1">
                    <li>
                        <a href="generate.php?type=profit_loss" class="flex items-center gap-3 px-3 py-2 rounded-lg text-gray-700 hover:bg-gray-100">
                            <i class="fas fa-chart-line w-5 text-center text-green-600"></i>
                            <span class="text-sm font-medium">New P&L Comparison</span>
                        </a>
                    </li>
                    <li>
                        <a href="generate.php?type=balance_sheet" class="flex items-center gap-3 px-3 py-2 rounded-lg text-gray-700 hover:bg-gray-100">
                            <i class="fas fa-balance-scale w-5 text-center text-blue-600"></i>
                            <span class="text-sm font-medium">New Balance Sheet Comparison</span>
                        </a>
                    </li>
                    <li>
                        <a href="generate.php?type=cash_flow" class="flex items-center gap-3 px-3 py-2 rounded-lg text-gray-700 hover:bg-gray-100">
                            <i class="fas fa-money-bill-wave w-5 text-center text-purple-600"></i>
                            <span class="text-sm font-medium">New Cash Flow Comparison</span>
                        </a>
                    </li>
                </ul>
            </div>
            
            <div class="mb-6">
                <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-2">Saved Comparisons</h3>
                <ul class="space-y-1">
                    <?php foreach ($saved_comparisons as $comp): ?>
                            <li>
                                <a href="view.php?id=<?= $comp['id'] ?>" class="flex items-center gap-3 px-3 py-2 rounded-lg text-gray-700 hover:bg-gray-100 group">
                                    <i class="fas <?= $comp['statement_type'] == 'profit_loss' ? 'fa-chart-line text-green-600' :
                                        ($comp['statement_type'] == 'balance_sheet' ? 'fa-balance-scale text-blue-600' :
                                            'fa-money-bill-wave text-purple-600') ?> w-5 text-center"></i>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium truncate"><?= htmlspecialchars($comp['title']) ?></p>
                                        <p class="text-xs text-gray-500"><?= date('M d, Y', strtotime($comp['updated_at'])) ?></p>
                                    </div>
                                    <?php if ($comp['is_favorite']): ?>
                                            <i class="fas fa-star text-yellow-400"></i>
                                    <?php endif; ?>
                                </a>
                            </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col">
        <!-- Header -->
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <h1 class="text-lg font-semibold text-gray-800">Comparative Financial Statements</h1>
                <span class="px-3 py-1 bg-blue-100 text-blue-700 rounded-full text-xs font-medium">Beta</span>
            </div>
            <div class="flex items-center gap-4">
                <button onclick="showHelp()" class="p-2 text-gray-600 hover:text-blue-600">
                    <i class="fas fa-question-circle"></i>
                </button>
                <div class="relative">
                    <button onclick="toggleProfileMenu()" class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-full bg-gradient-to-r from-blue-500 to-purple-500 flex items-center justify-center">
                            <i class="fas fa-user text-white text-sm"></i>
                        </div>
                    </button>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <main class="flex-1 overflow-y-auto p-6">
            <!-- Hero Section -->
            <div class="glass-panel rounded-2xl p-8 mb-8">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-900 mb-2">Comparative Analysis Dashboard</h1>
                        <p class="text-gray-600">Compare financial performance across periods to identify trends and make informed decisions</p>
                    </div>
                    <div class="flex items-center gap-4">
                        <button onclick="window.location.href='generate.php'" 
                            class="px-6 py-3 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl hover:opacity-90 transition-all font-medium flex items-center gap-2">
                            <i class="fas fa-plus"></i>
                            <span>Create New Comparison</span>
                        </button>
                    </div>
                </div>
                
                <!-- Quick Stats -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mt-8">
                    <div class="stat-card">
                        <div class="stat-icon bg-blue-100 text-blue-600">
                            <i class="fas fa-exchange-alt"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800 mb-1">24</h3>
                        <p class="text-sm text-gray-600">Comparisons Created</p>
                        <div class="mt-2 text-xs text-blue-600">
                            <i class="fas fa-arrow-up"></i>
                            <span>12% from last month</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon bg-green-100 text-green-600">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800 mb-1">8</h3>
                        <p class="text-sm text-gray-600">P&L Comparisons</p>
                        <div class="mt-2 text-xs text-green-600">
                            <i class="fas fa-chart-bar"></i>
                            <span>Most active category</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon bg-purple-100 text-purple-600">
                            <i class="fas fa-balance-scale"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800 mb-1">6</h3>
                        <p class="text-sm text-gray-600">Balance Sheets</p>
                        <div class="mt-2 text-xs text-purple-600">
                            <i class="fas fa-clock"></i>
                            <span>Updated today</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon bg-orange-100 text-orange-600">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800 mb-1">10</h3>
                        <p class="text-sm text-gray-600">Cash Flow Analyses</p>
                        <div class="mt-2 text-xs text-orange-600">
                            <i class="fas fa-trending-up"></i>
                            <span>Growing usage</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Two Column Layout -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Left Column: Recent Comparisons -->
                <div class="lg:col-span-2">
                    <div class="comparison-card p-6">
                        <div class="flex items-center justify-between mb-6">
                            <h2 class="text-xl font-bold text-gray-800">Recent Comparisons</h2>
                            <a href="view.php?view=all" class="text-sm text-blue-600 hover:text-blue-800">View All</a>
                        </div>
                        
                        <div class="space-y-4">
                            <?php foreach ($saved_comparisons as $comp): ?>
                                    <div class="comparison-item p-4 border border-gray-200 rounded-lg hover:border-blue-300 transition-colors">
                                        <div class="flex items-center justify-between mb-2">
                                            <div class="flex items-center gap-3">
                                                <span class="statement-badge badge-<?= str_replace('_', '-', $comp['statement_type']) ?>">
                                                    <i class="fas <?= $comp['statement_type'] == 'profit_loss' ? 'fa-chart-line' :
                                                        ($comp['statement_type'] == 'balance_sheet' ? 'fa-balance-scale' : 'fa-money-bill-wave') ?>"></i>
                                                    <?= ucwords(str_replace('_', ' ', $comp['statement_type'])) ?>
                                                </span>
                                                <h3 class="font-medium text-gray-800"><?= htmlspecialchars($comp['title']) ?></h3>
                                                <?php if ($comp['is_favorite']): ?>
                                                        <i class="fas fa-star text-yellow-400"></i>
                                                <?php endif; ?>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <span class="text-sm text-gray-500"><?= date('M d', strtotime($comp['created_at'])) ?></span>
                                                <a href="view.php?id=<?= $comp['id'] ?>" class="text-blue-600 hover:text-blue-800">
                                                    <i class="fas fa-external-link-alt"></i>
                                                </a>
                                            </div>
                                        </div>
                                    
                                        <div class="grid grid-cols-2 gap-4 text-sm">
                                            <div>
                                                <p class="text-gray-500">Base Period</p>
                                                <p class="font-medium"><?= date('M d, Y', strtotime($comp['base_start_date'])) ?> - <?= date('M d, Y', strtotime($comp['base_end_date'])) ?></p>
                                            </div>
                                            <div>
                                                <p class="text-gray-500">Comparison Period</p>
                                                <p class="font-medium"><?= date('M d, Y', strtotime($comp['compare_start_date'])) ?> - <?= date('M d, Y', strtotime($comp['compare_end_date'])) ?></p>
                                            </div>
                                        </div>
                                    
                                        <div class="mt-3 flex items-center gap-4">
                                            <span class="text-xs text-gray-500">
                                                <i class="fas fa-database mr-1"></i>
                                                <?= $comp['data_points'] ?> data points
                                            </span>
                                            <span class="text-xs text-gray-500">
                                                <i class="fas fa-comment mr-1"></i>
                                                <?= $comp['comments_count'] ?> comments
                                            </span>
                                        </div>
                                    </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <!-- Quick Comparison Form -->
                    <div class="comparison-card mt-6 p-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Quick Comparison</h2>
                        
                        <form id="quickComparisonForm" class="space-y-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Base Period -->
                                <div class="period-selector">
                                    <h3 class="font-medium text-gray-800 mb-4">Base Period</h3>
                                    <div class="space-y-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Period Type</label>
                                            <select name="base_period_type" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                                <option value="current_month">Current Month</option>
                                                <option value="last_month">Last Month</option>
                                                <option value="current_quarter">Current Quarter</option>
                                                <option value="last_quarter">Last Quarter</option>
                                                <option value="year_to_date">Year to Date</option>
                                                <option value="custom">Custom Range</option>
                                            </select>
                                        </div>
                                        <div id="baseCustomDates" class="hidden">
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Date Range</label>
                                            <input type="text" name="base_date_range" class="w-full border border-gray-300 rounded-lg px-3 py-2" placeholder="Select dates...">
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Comparison Period -->
                                <div class="period-selector">
                                    <h3 class="font-medium text-gray-800 mb-4">Comparison Period</h3>
                                    <div class="space-y-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Compare With</label>
                                            <select name="compare_period_type" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                                <option value="previous_period">Previous Period</option>
                                                <option value="same_period_last_year">Same Period Last Year</option>
                                                <option value="budget">Budget</option>
                                                <option value="custom">Custom Range</option>
                                            </select>
                                        </div>
                                        <div id="compareCustomDates" class="hidden">
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Date Range</label>
                                            <input type="text" name="compare_date_range" class="w-full border border-gray-300 rounded-lg px-3 py-2" placeholder="Select dates...">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Statement Type</label>
                                    <select name="statement_type" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                        <option value="profit_loss">Profit & Loss</option>
                                        <option value="balance_sheet">Balance Sheet</option>
                                        <option value="cash_flow">Cash Flow</option>
                                    </select>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Currency</label>
                                    <select name="currency" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                        <option value="MWK">MWK</option>
                                        <option value="USD">USD</option>
                                        <option value="EUR">EUR</option>
                                    </select>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">View Format</label>
                                    <select name="display_format" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                        <option value="side_by_side">Side by Side</option>
                                        <option value="stacked">Stacked</option>
                                        <option value="detailed">Detailed Variance</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="flex justify-end">
                                <button type="submit" class="px-6 py-3 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl hover:opacity-90 transition-all font-medium flex items-center gap-2">
                                    <i class="fas fa-play"></i>
                                    <span>Generate Comparison</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Right Column: Templates & Trends -->
                <div class="space-y-6">
                    <!-- Templates -->
                    <div class="comparison-card p-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Saved Templates</h2>
                        <div class="space-y-4">
                            <?php foreach ($templates as $template): ?>
                                    <div class="template-item p-4 border border-gray-200 rounded-lg hover:border-blue-300 transition-colors cursor-pointer" onclick="loadTemplate(<?= $template['id'] ?>)">
                                        <div class="flex items-center justify-between mb-2">
                                            <h3 class="font-medium text-gray-800"><?= htmlspecialchars($template['template_name']) ?></h3>
                                            <?php if ($template['is_public']): ?>
                                                    <span class="text-xs bg-blue-100 text-blue-700 px-2 py-1 rounded">Public</span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="text-sm text-gray-600 mb-3"><?= htmlspecialchars($template['description']) ?></p>
                                        <div class="flex items-center justify-between text-xs text-gray-500">
                                            <span><?= ucwords(str_replace('_', ' ', $template['statement_type'])) ?></span>
                                            <span>Used <?= $template['use_count'] ?> times</span>
                                        </div>
                                    </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <!-- Trend Chart -->
                    <div class="comparison-card p-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Comparison Trends</h2>
                        <div class="trend-chart">
                            <canvas id="comparisonTrendChart"></canvas>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="comparison-card p-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Quick Actions</h2>
                        <div class="grid grid-cols-2 gap-4">
                            <a href="export.php?type=all" class="action-btn p-4 border border-gray-200 rounded-lg hover:border-blue-300 hover:bg-blue-50 transition-all text-center">
                                <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center mx-auto mb-2">
                                    <i class="fas fa-download text-blue-600"></i>
                                </div>
                                <span class="text-sm font-medium">Export All</span>
                            </a>
                            
                            <a href="analyze.php" class="action-btn p-4 border border-gray-200 rounded-lg hover:border-green-300 hover:bg-green-50 transition-all text-center">
                                <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mx-auto mb-2">
                                    <i class="fas fa-chart-pie text-green-600"></i>
                                </div>
                                <span class="text-sm font-medium">Analyze</span>
                            </a>
                            
                            <a href="templates.php" class="action-btn p-4 border border-gray-200 rounded-lg hover:border-purple-300 hover:bg-purple-50 transition-all text-center">
                                <div class="w-10 h-10 rounded-full bg-purple-100 flex items-center justify-center mx-auto mb-2">
                                    <i class="fas fa-copy text-purple-600"></i>
                                </div>
                                <span class="text-sm font-medium">Templates</span>
                            </a>
                            
                            <a href="settings.php" class="action-btn p-4 border border-gray-200 rounded-lg hover:border-orange-300 hover:bg-orange-50 transition-all text-center">
                                <div class="w-10 h-10 rounded-full bg-orange-100 flex items-center justify-center mx-auto mb-2">
                                    <i class="fas fa-cog text-orange-600"></i>
                                </div>
                                <span class="text-sm font-medium">Settings</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Sample Comparative Table -->
            <div class="comparison-card mt-6 p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-6">Sample Comparative P&L Statement</h2>
                <div class="overflow-x-auto">
                    <table class="comparison-table">
                        <thead>
                            <tr>
                                <th class="text-left">Account</th>
                                <th class="text-right">Current Period (<?= date('M Y') ?>)</th>
                                <th class="text-right">Prior Period (<?= date('M Y', strtotime('-1 month')) ?>)</th>
                                <th class="text-center">Change</th>
                                <th class="text-center">% Change</th>
                                <th class="text-center">Trend</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- Revenue Section -->
                            <tr class="subtotal-row">
                                <td colspan="6" class="font-bold">REVENUE</td>
                            </tr>
                            <tr>
                                <td class="indent-1">Sales Revenue</td>
                                <td class="amount-cell">MWK 1,250,000.00</td>
                                <td class="amount-cell">MWK 1,100,000.00</td>
                                <td class="variance-cell variance-positive">MWK 150,000.00</td>
                                <td class="variance-cell variance-positive">+13.6%</td>
                                <td class="text-center">
                                    <span class="variance-indicator variance-positive"></span>
                                </td>
                            </tr>
                            <tr>
                                <td class="indent-1">Service Revenue</td>
                                <td class="amount-cell">MWK 750,000.00</td>
                                <td class="amount-cell">MWK 800,000.00</td>
                                <td class="variance-cell variance-negative">(MWK 50,000.00)</td>
                                <td class="variance-cell variance-negative">-6.3%</td>
                                <td class="text-center">
                                    <span class="variance-indicator variance-negative"></span>
                                </td>
                            </tr>
                            <tr class="subtotal-row">
                                <td class="font-bold">Total Revenue</td>
                                <td class="amount-cell font-bold">MWK 2,000,000.00</td>
                                <td class="amount-cell">MWK 1,900,000.00</td>
                                <td class="variance-cell variance-positive">MWK 100,000.00</td>
                                <td class="variance-cell variance-positive">+5.3%</td>
                                <td></td>
                            </tr>
                            
                            <!-- Expenses Section -->
                            <tr class="subtotal-row">
                                <td colspan="6" class="font-bold">EXPENSES</td>
                            </tr>
                            <tr>
                                <td class="indent-1">Salaries & Wages</td>
                                <td class="amount-cell">MWK 450,000.00</td>
                                <td class="amount-cell">MWK 420,000.00</td>
                                <td class="variance-cell variance-negative">MWK 30,000.00</td>
                                <td class="variance-cell variance-negative">+7.1%</td>
                                <td class="text-center">
                                    <span class="variance-indicator variance-negative"></span>
                                </td>
                            </tr>
                            <tr>
                                <td class="indent-1">Rent</td>
                                <td class="amount-cell">MWK 120,000.00</td>
                                <td class="amount-cell">MWK 120,000.00</td>
                                <td class="variance-cell variance-neutral">MWK 0.00</td>
                                <td class="variance-cell variance-neutral">0.0%</td>
                                <td class="text-center">
                                    <span class="variance-indicator variance-neutral"></span>
                                </td>
                            </tr>
                            <tr>
                                <td class="indent-1">Utilities</td>
                                <td class="amount-cell">MWK 55,000.00</td>
                                <td class="amount-cell">MWK 60,000.00</td>
                                <td class="variance-cell variance-positive">(MWK 5,000.00)</td>
                                <td class="variance-cell variance-positive">-8.3%</td>
                                <td class="text-center">
                                    <span class="variance-indicator variance-positive"></span>
                                </td>
                            </tr>
                            <tr class="subtotal-row">
                                <td class="font-bold">Total Expenses</td>
                                <td class="amount-cell font-bold">MWK 625,000.00</td>
                                <td class="amount-cell">MWK 600,000.00</td>
                                <td class="variance-cell variance-negative">MWK 25,000.00</td>
                                <td class="variance-cell variance-negative">+4.2%</td>
                                <td></td>
                            </tr>
                            
                            <!-- Net Profit -->
                            <tr class="total-row">
                                <td class="font-bold">NET PROFIT</td>
                                <td class="amount-cell font-bold">MWK 1,375,000.00</td>
                                <td class="amount-cell font-bold">MWK 1,300,000.00</td>
                                <td class="variance-cell font-bold variance-positive">MWK 75,000.00</td>
                                <td class="variance-cell font-bold variance-positive">+5.8%</td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <div class="mt-6 p-4 bg-blue-50 rounded-lg border border-blue-200">
                    <div class="flex items-start">
                        <i class="fas fa-lightbulb text-blue-600 mt-1 mr-3"></i>
                        <div>
                            <h4 class="font-medium text-blue-800 mb-1">Analysis Insight</h4>
                            <p class="text-sm text-blue-700">Revenue increased by 5.3% while expenses rose by 4.2%, resulting in improved profitability. Focus on Service Revenue decline (-6.3%) while celebrating Sales Revenue growth (+13.6%).</p>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script type="text/javascript" src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
    <script type="text/javascript" src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>
    
    <script>
        // Initialize trend chart
        const trendCtx = document.getElementById('comparisonTrendChart').getContext('2d');
        new Chart(trendCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                datasets: [
                    {
                        label: 'P&L Comparisons',
                        data: [3, 5, 4, 6, 8, 7, 9, 8, 10, 12, 15, 18],
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        fill: true,
                        tension: 0.4
                    },
                    {
                        label: 'Balance Sheet Comparisons',
                        data: [2, 3, 2, 4, 5, 4, 6, 5, 7, 8, 10, 12],
                        borderColor: '#3b82f6',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        fill: true,
                        tension: 0.4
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
                        mode: 'index',
                        intersect: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Comparisons'
                        }
                    }
                }
            }
        });
        
        // Date range picker
        $(function() {
            $('input[name="base_date_range"]').daterangepicker({
                opens: 'left',
                locale: {
                    format: 'YYYY-MM-DD'
                }
            });
            
            $('input[name="compare_date_range"]').daterangepicker({
                opens: 'left',
                locale: {
                    format: 'YYYY-MM-DD'
                }
            });
        });
        
        // Show/hide custom date inputs
        document.querySelectorAll('select[name="base_period_type"], select[name="compare_period_type"]').forEach(select => {
            select.addEventListener('change', function() {
                const isCustom = this.value === 'custom';
                const targetId = this.name === 'base_period_type' ? 'baseCustomDates' : 'compareCustomDates';
                document.getElementById(targetId).classList.toggle('hidden', !isCustom);
            });
        });
        
        // Form submission
        document.getElementById('quickComparisonForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const params = new URLSearchParams();
            
            for (let [key, value] of formData) {
                params.append(key, value);
            }
            
            window.location.href = `generate.php?${params.toString()}`;
        });
        
        // Template loading
        function loadTemplate(templateId) {
            fetch(`api/load_template.php?id=${templateId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Populate form with template data
                        console.log('Template loaded:', data);
                        // In a real implementation, you would populate the form
                        window.location.href = `generate.php?template=${templateId}`;
                    }
                })
                .catch(error => console.error('Error loading template:', error));
        }
        
        // Help modal
        function showHelp() {
            const helpContent = `
                <div class="space-y-4">
                    <h3 class="text-lg font-bold text-gray-800">Comparative Statements Help</h3>
                    <p class="text-gray-600">Comparative statements allow you to analyze financial performance across different periods. Here's how to use this module:</p>
                    
                    <div class="space-y-2">
                        <h4 class="font-medium text-gray-800">Quick Start:</h4>
                        <ol class="list-decimal pl-5 text-sm text-gray-600 space-y-1">
                            <li>Select your base period (the period you want to analyze)</li>
                            <li>Choose a comparison period (previous period, same period last year, etc.)</li>
                            <li>Select the statement type (P&L, Balance Sheet, or Cash Flow)</li>
                            <li>Click "Generate Comparison"</li>
                        </ol>
                    </div>
                    
                    <div class="p-3 bg-yellow-50 border border-yellow-200 rounded">
                        <p class="text-sm text-yellow-800">
                            <i class="fas fa-exclamation-triangle mr-2"></i>
                            <strong>Note:</strong> Ensure periods are comparable (same length, same COA structure)
                        </p>
                    </div>
                </div>
            `;
            
            // In a real implementation, you would show a modal
            alert('Help information would appear here in a modal');
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Trigger change events to set initial state
            document.querySelectorAll('select[name="base_period_type"], select[name="compare_period_type"]').forEach(select => {
                const event = new Event('change');
                select.dispatchEvent(event);
            });
        });
    </script>
</body>
</html>