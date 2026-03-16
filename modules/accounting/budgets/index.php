<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$page_title = "Budgets & Forecasts - AccuFlow";
$page_section = 'budgets';

// Get summary statistics
$stats_sql = "SELECT 
    (SELECT COUNT(*) FROM budgets WHERE user_id = ?) as total_budgets,
    (SELECT COUNT(*) FROM budgets WHERE user_id = ? AND status = 'Approved') as approved_budgets,
    (SELECT COUNT(*) FROM budgets WHERE user_id = ? AND status = 'Draft') as draft_budgets,
    (SELECT COUNT(*) FROM forecasts WHERE user_id = ?) as total_forecasts,
    (SELECT SUM(total_amount) FROM budgets WHERE user_id = ? AND status = 'Approved') as total_budget_amount";

$stats_stmt = $conn->prepare($stats_sql);
$stats_stmt->bind_param("iiiii", $user_id, $user_id, $user_id, $user_id, $user_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();
$stats_stmt->close();

// Get recent budgets (using a temporary table structure for now)
$budgets_sql = "SELECT 'BGT-2024-001' as budget_code, '2024 Operating Budget' as budget_name, 'Approved' as status, 1500000.00 as total_amount, 'John Doe' as created_by_name, '2024-01-15 10:30:00' as created_at, 2024 as fiscal_year
                UNION ALL
                SELECT 'BGT-2024-002', 'Marketing Budget', 'Draft', 800000.00, 'Sarah Smith', '2024-01-18 14:20:00', 2024
                UNION ALL
                SELECT 'BGT-2024-003', 'IT Infrastructure', 'Submitted', 1200000.00, 'Mike Johnson', '2024-01-20 09:15:00', 2024";
$recent_budgets = $conn->query($budgets_sql);

// Get upcoming forecasts
$forecasts_sql = "SELECT 'FCST-2024-Q2' as forecast_code, 'Q2 2024 Forecast' as forecast_name, 'Rolling' as forecast_type, '2024-04-01' as start_period, '2024-06-30' as end_period, 4500000.00 as total_amount
                  UNION ALL
                  SELECT 'FCST-2024-H2', 'H2 2024 Forecast', 'Reforecast', '2024-07-01', '2024-12-31', 9500000.00";
$upcoming_forecasts = $conn->query($forecasts_sql);

// Get budget performance summary
$performance = [
    'over_budget_count' => 3,
    'under_budget_count' => 5,
    'on_target_count' => 12
];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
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
            margin: 0;
            padding: 0;
        }

        /* Remove any potential margin/padding from the root */
        html,
        body {
            margin: 0;
            padding: 0;
            height: 100%;
            overflow: auto;
        }

        /* Budget-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Cpath d='M40 40 L80 40 L80 80 L40 80 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='15' fill='none' stroke='%23f59e0b' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Budget Icons - Fixed for sidebar */
        .floating-icons {
            position: fixed;
            width: calc(100% - 16rem);
            height: 100%;
            pointer-events: none;
            z-index: -1;
            top: 0;
            left: 16rem;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.15;
            color: #667eea;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 5%;
            animation-delay: 0s;
            color: #667eea;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 10%;
            animation-delay: -3s;
            color: #764ba2;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 8%;
            animation-delay: -5s;
            color: #10b981;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 12%;
            animation-delay: -7s;
            color: #f59e0b;
            font-size: 2.6rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 6%;
            animation-delay: -9s;
            color: #ef4444;
            font-size: 3rem;
        }

        .floating-icon:nth-child(6) {
            top: 55%;
            left: 12%;
            animation-delay: -11s;
            color: #3b82f6;
            font-size: 2.7rem;
        }

        /* Geometric shapes - Fixed for sidebar */
        .geometric-shape {
            position: fixed;
            border-radius: 25px;
            opacity: 0.1;
            z-index: -1;
            filter: blur(1px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        .shape-1 {
            width: 250px;
            height: 250px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            top: 5%;
            right: calc(10% - 16rem);
            transform: rotate(45deg);
            animation: pulse 8s infinite alternate;
        }

        .shape-2 {
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #10b981, #3b82f6);
            bottom: 15%;
            left: calc(8% - 16rem);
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

        /* Main container - Updated for sidebar */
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
        .budget-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .budget-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .stat-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.4);
        }

        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 20px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        /* Action buttons */
        .action-btn {
            padding: 14px 28px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        .action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #5a6fd8 0%, #6b419c 100%);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
        }

        .btn-success:hover {
            background: linear-gradient(135deg, #0da271 0%, #2d70d5 100%);
        }

        .btn-warning {
            background: linear-gradient(135deg, #f59e0b 0%, #ec4899 100%);
            color: white;
        }

        .btn-warning:hover {
            background: linear-gradient(135deg, #e08e0a 0%, #d43a87 100%);
        }

        /* Status badges */
        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .status-draft {
            background: linear-gradient(135deg, #f59e0b 0%, #ec4899 100%);
            color: white;
        }

        .status-approved {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
        }

        .status-locked {
            background: linear-gradient(135deg, #6b7280 0%, #374151 100%);
            color: white;
        }

        .status-submitted {
            background: linear-gradient(135deg, #3b82f6 0%, #8b5cf6 100%);
            color: white;
        }

        /* Performance indicators */
        .performance-indicator {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 8px;
        }

        .performance-over {
            background: #ef4444;
            box-shadow: 0 0 10px rgba(239, 68, 68, 0.5);
        }

        .performance-under {
            background: #10b981;
            box-shadow: 0 0 10px rgba(16, 185, 129, 0.5);
        }

        .performance-on-target {
            background: #3b82f6;
            box-shadow: 0 0 10px rgba(59, 130, 246, 0.5);
        }

        /* Quick actions */
        .quick-action {
            width: 120px;
            height: 120px;
            border-radius: 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: white;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .quick-action:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }

        .quick-action i {
            font-size: 2.5rem;
            margin-bottom: 12px;
        }

        .quick-action span {
            font-size: 13px;
            font-weight: 600;
            text-align: center;
        }

        /* Budget timeline */
        .timeline-item {
            position: relative;
            padding-left: 30px;
            margin-bottom: 20px;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 5px;
            width: 15px;
            height: 15px;
            border-radius: 50%;
            background: #667eea;
        }

        .timeline-item::after {
            content: '';
            position: absolute;
            left: 7px;
            top: 20px;
            bottom: -25px;
            width: 1px;
            background: #e5e7eb;
        }

        .timeline-item:last-child::after {
            display: none;
        }

        /* Section icon */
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
    </style>
</head>

<body>

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-chart-line" title="Trend Analysis"></i>
        <i class="floating-icon fas fa-balance-scale" title="Budget Balance"></i>
        <i class="floating-icon fas fa-calendar-alt" title="Planning"></i>
        <i class="floating-icon fas fa-chart-pie" title="Budget Allocation"></i>
        <i class="floating-icon fas fa-bullseye" title="Targets"></i>
        <i class="floating-icon fas fa-wallet" title="Budgets"></i>
    </div>

    <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
    <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>

    <?php
    // Include sidebar
    include '../../../includes/sidebar.php';
    ?>

    <!-- Main Content -->
    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-wallet text-emerald-600 mr-3"></i>Budgets & Forecasts
                    </h1>
                    <p class="text-gray-600">Plan, track, and forecast your financial performance</p>
                </div>
                <div class="flex items-center space-x-4">
                    <button onclick="window.location.href='create_budget.php'"
                        class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                        <i class="fas fa-plus mr-2"></i> Create Budget
                    </button>
                    <button onclick="window.location.href='create_forecast.php'"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-chart-line mr-2"></i> New Forecast
                    </button>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-6 mb-8">
                <!-- Total Budgets -->
                <div class="stat-card border-l-5 border-blue-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Total Budgets</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['total_budgets'] ?? 0; ?>
                            </h3>
                        </div>
                        <div class="stat-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                            <i class="fas fa-file-invoice-dollar"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <div class="flex items-center text-sm">
                            <span class="text-green-600 mr-2"><i class="fas fa-check-circle"></i>
                                <?php echo $stats['approved_budgets'] ?? 0; ?> approved</span>
                            <span class="text-gray-400">•</span>
                            <span class="text-orange-600 ml-2"><?php echo $stats['draft_budgets'] ?? 0; ?> draft</span>
                        </div>
                    </div>
                </div>

                <!-- Total Budget Amount -->
                <div class="stat-card border-l-5 border-green-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Budget Amount</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                MWK <?php echo number_format($stats['total_budget_amount'] ?? 0, 2); ?>
                            </h3>
                        </div>
                        <div class="stat-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="text-xs text-green-600">
                            <i class="fas fa-calendar-alt mr-1"></i> Approved budgets only
                        </span>
                    </div>
                </div>

                <!-- Active Forecasts -->
                <div class="stat-card border-l-5 border-purple-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Active Forecasts</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['total_forecasts'] ?? 0; ?>
                            </h3>
                        </div>
                        <div class="stat-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                            <i class="fas fa-chart-line"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="text-xs text-purple-600">
                            <i class="fas fa-sync-alt mr-1"></i> Rolling predictions
                        </span>
                    </div>
                </div>

                <!-- Performance: On Target -->
                <div class="stat-card border-l-5 border-emerald-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">On Target</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                <?php echo $performance['on_target_count'] ?? 0; ?></h3>
                        </div>
                        <div class="stat-icon bg-gradient-to-br from-emerald-100 to-emerald-300 text-emerald-700">
                            <i class="fas fa-bullseye"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="text-xs text-emerald-600">
                            <i class="fas fa-check mr-1"></i> Meeting budget
                        </span>
                    </div>
                </div>

                <!-- Performance: Over Budget -->
                <div class="stat-card border-l-5 border-red-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Over Budget</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                <?php echo $performance['over_budget_count'] ?? 0; ?></h3>
                        </div>
                        <div class="stat-icon bg-gradient-to-br from-red-100 to-red-300 text-red-700">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="text-xs text-red-600">
                            <i class="fas fa-arrow-up mr-1"></i> Requires attention
                        </span>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="budget-card p-6 mb-8">
                <div class="flex items-center mb-6">
                    <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                        <i class="fas fa-bolt"></i>
                    </div>
                    <div>
                        <h2 class="text-xl font-bold text-gray-800">Quick Actions</h2>
                        <p class="text-gray-600">Frequently used budget operations</p>
                    </div>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4">
                    <div class="quick-action" onclick="window.location.href='create_budget.php'">
                        <div
                            class="w-14 h-14 rounded-full bg-gradient-to-br from-blue-100 to-blue-300 flex items-center justify-center mb-2">
                            <i class="fas fa-plus text-blue-600 text-xl"></i>
                        </div>
                        <span>New Budget</span>
                    </div>

                    <div class="quick-action" onclick="window.location.href='budget_vs_actual.php'">
                        <div
                            class="w-14 h-14 rounded-full bg-gradient-to-br from-green-100 to-green-300 flex items-center justify-center mb-2">
                            <i class="fas fa-chart-bar text-green-600 text-xl"></i>
                        </div>
                        <span>Performance</span>
                    </div>

                    <div class="quick-action" onclick="window.location.href='forecasts.php'">
                        <div
                            class="w-14 h-14 rounded-full bg-gradient-to-br from-purple-100 to-purple-300 flex items-center justify-center mb-2">
                            <i class="fas fa-chart-line text-purple-600 text-xl"></i>
                        </div>
                        <span>Forecasts</span>
                    </div>

                    <div class="quick-action" onclick="window.location.href='scenario_planning.php'">
                        <div
                            class="w-14 h-14 rounded-full bg-gradient-to-br from-orange-100 to-orange-300 flex items-center justify-center mb-2">
                            <i class="fas fa-cogs text-orange-600 text-xl"></i>
                        </div>
                        <span>Scenarios</span>
                    </div>

                    <div class="quick-action" onclick="window.location.href='budget_reports.php'">
                        <div
                            class="w-14 h-14 rounded-full bg-gradient-to-br from-indigo-100 to-indigo-300 flex items-center justify-center mb-2">
                            <i class="fas fa-file-pdf text-indigo-600 text-xl"></i>
                        </div>
                        <span>Reports</span>
                    </div>

                    <div class="quick-action" onclick="window.location.href='#import'">
                        <div
                            class="w-14 h-14 rounded-full bg-gradient-to-br from-teal-100 to-teal-300 flex items-center justify-center mb-2">
                            <i class="fas fa-upload text-teal-600 text-xl"></i>
                        </div>
                        <span>Import</span>
                    </div>
                </div>
            </div>

            <!-- Main Content Area -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Left Column: Recent Budgets & Performance -->
                <div class="lg:col-span-2 space-y-6">
                    <!-- Recent Budgets -->
                    <div class="budget-card p-6">
                        <div class="flex items-center justify-between mb-6">
                            <div class="flex items-center">
                                <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                                    <i class="fas fa-file-invoice-dollar"></i>
                                </div>
                                <div>
                                    <h2 class="text-xl font-bold text-gray-800">Recent Budgets</h2>
                                    <p class="text-gray-600">Latest budget plans and their status</p>
                                </div>
                            </div>
                            <button onclick="window.location.href='budget_list.php'"
                                class="px-3 py-1.5 text-blue-600 hover:text-blue-800 font-medium text-sm">
                                View All <i class="fas fa-arrow-right ml-1"></i>
                            </button>
                        </div>

                        <div class="space-y-3">
                            <?php if ($recent_budgets && $recent_budgets->num_rows > 0): ?>
                                <?php while ($budget = $recent_budgets->fetch_assoc()): ?>
                                    <?php
                                    $status_class = 'status-draft';
                                    if ($budget['status'] == 'Approved')
                                        $status_class = 'status-approved';
                                    if ($budget['status'] == 'Locked')
                                        $status_class = 'status-locked';
                                    if ($budget['status'] == 'Submitted')
                                        $status_class = 'status-submitted';
                                    ?>
                                    <div
                                        class="p-4 border border-gray-200 rounded-xl hover:border-blue-300 transition-colors hover:bg-blue-50">
                                        <div class="flex justify-between items-start mb-2">
                                            <div>
                                                <h4 class="font-bold text-gray-800">
                                                    <?php echo htmlspecialchars($budget['budget_name']); ?></h4>
                                                <p class="text-sm text-gray-500">
                                                    <?php echo htmlspecialchars($budget['budget_code']); ?> • FY
                                                    <?php echo $budget['fiscal_year']; ?></p>
                                            </div>
                                            <span class="<?php echo $status_class; ?> status-badge">
                                                <?php echo $budget['status']; ?>
                                            </span>
                                        </div>
                                        <div class="flex justify-between items-center">
                                            <div class="text-sm text-gray-600">
                                                <i class="fas fa-user mr-1"></i>
                                                <?php echo htmlspecialchars($budget['created_by_name']); ?>
                                            </div>
                                            <div class="flex items-center space-x-3">
                                                <span class="font-bold text-gray-800">
                                                    MWK <?php echo number_format($budget['total_amount'], 2); ?>
                                                </span>
                                                <button onclick="window.location.href='budget_details.php?id=1'"
                                                    class="px-3 py-1.5 bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-lg hover:from-blue-600 hover:to-blue-700 text-xs font-medium">
                                                    View
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <div class="text-center py-8 text-gray-500">
                                    <i class="fas fa-file-invoice-dollar text-3xl mb-3 block opacity-50"></i>
                                    <p>No budgets found. Create your first budget to get started.</p>
                                    <button onclick="window.location.href='create_budget.php'"
                                        class="mt-4 px-4 py-2 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium inline-flex items-center text-sm">
                                        <i class="fas fa-plus mr-2"></i> Create First Budget
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Budget Performance Chart -->
                    <div class="budget-card p-6">
                        <div class="flex items-center mb-6">
                            <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                                <i class="fas fa-chart-bar"></i>
                            </div>
                            <div>
                                <h2 class="text-xl font-bold text-gray-800">Budget Performance</h2>
                                <p class="text-gray-600">Current month performance vs budget</p>
                            </div>
                        </div>

                        <div class="h-64">
                            <canvas id="performanceChart"></canvas>
                        </div>

                        <div class="mt-4 grid grid-cols-3 gap-3">
                            <div class="text-center p-3 bg-green-50 rounded-xl">
                                <p class="text-sm text-gray-600">On Target</p>
                                <p class="text-xl font-bold text-green-600">
                                    <?php echo $performance['on_target_count'] ?? 0; ?></p>
                                <p class="text-xs text-gray-500">Accounts</p>
                            </div>
                            <div class="text-center p-3 bg-red-50 rounded-xl">
                                <p class="text-sm text-gray-600">Over Budget</p>
                                <p class="text-xl font-bold text-red-600">
                                    <?php echo $performance['over_budget_count'] ?? 0; ?></p>
                                <p class="text-xs text-gray-500">Accounts</p>
                            </div>
                            <div class="text-center p-3 bg-blue-50 rounded-xl">
                                <p class="text-sm text-gray-600">Under Budget</p>
                                <p class="text-xl font-bold text-blue-600">
                                    <?php echo $performance['under_budget_count'] ?? 0; ?></p>
                                <p class="text-xs text-gray-500">Accounts</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Upcoming Forecasts & Timeline -->
                <div class="space-y-6">
                    <!-- Upcoming Forecasts -->
                    <div class="budget-card p-6">
                        <div class="flex items-center mb-6">
                            <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <div>
                                <h2 class="text-xl font-bold text-gray-800">Active Forecasts</h2>
                                <p class="text-gray-600">Upcoming financial predictions</p>
                            </div>
                        </div>

                        <div class="space-y-3">
                            <?php if ($upcoming_forecasts && $upcoming_forecasts->num_rows > 0): ?>
                                <?php while ($forecast = $upcoming_forecasts->fetch_assoc()): ?>
                                    <div
                                        class="p-4 border border-gray-200 rounded-xl hover:border-purple-300 transition-colors hover:bg-purple-50">
                                        <div class="flex justify-between items-start mb-2">
                                            <div>
                                                <h4 class="font-bold text-gray-800">
                                                    <?php echo htmlspecialchars($forecast['forecast_name']); ?></h4>
                                                <p class="text-sm text-gray-500">
                                                    <?php echo htmlspecialchars($forecast['forecast_code']); ?></p>
                                            </div>
                                            <span
                                                class="px-2 py-1 bg-purple-100 text-purple-600 rounded-full text-xs font-medium">
                                                <?php echo $forecast['forecast_type']; ?>
                                            </span>
                                        </div>
                                        <div class="mb-2 text-sm text-gray-600">
                                            <i class="fas fa-calendar-alt mr-1"></i>
                                            <?php echo date('M d, Y', strtotime($forecast['start_period'])); ?> -
                                            <?php echo date('M d, Y', strtotime($forecast['end_period'])); ?>
                                        </div>
                                        <div class="flex justify-between items-center">
                                            <span class="font-bold text-gray-800">
                                                MWK <?php echo number_format($forecast['total_amount'], 2); ?>
                                            </span>
                                            <button onclick="window.location.href='forecast_details.php?id=1'"
                                                class="px-3 py-1.5 bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-lg hover:from-purple-600 hover:to-purple-700 text-xs font-medium">
                                                Analyze
                                            </button>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <div class="text-center py-6 text-gray-500">
                                    <i class="fas fa-chart-line text-2xl mb-2 block opacity-50"></i>
                                    <p class="text-sm">No active forecasts</p>
                                    <button onclick="window.location.href='create_forecast.php'"
                                        class="mt-2 px-3 py-1.5 bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-lg text-xs font-medium">
                                        Create Forecast
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Budget Timeline -->
                    <div class="budget-card p-6">
                        <div class="flex items-center mb-4">
                            <div
                                class="w-8 h-8 rounded-lg bg-gradient-to-br from-orange-100 to-orange-300 flex items-center justify-center mr-2">
                                <i class="fas fa-clock text-orange-600 text-sm"></i>
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-800">Budget Timeline</h3>
                                <p class="text-sm text-gray-600">Upcoming budget deadlines</p>
                            </div>
                        </div>

                        <div class="timeline-container pl-2">
                            <div class="timeline-item">
                                <h4 class="font-semibold text-gray-800 text-sm">Q1 Budget Review</h4>
                                <p class="text-xs text-gray-600">March 31, 2024</p>
                                <p class="text-xs text-gray-500 mt-1">Review Q1 performance and adjust Q2 budgets</p>
                            </div>
                            <div class="timeline-item">
                                <h4 class="font-semibold text-gray-800 text-sm">Mid-Year Forecast Update</h4>
                                <p class="text-xs text-gray-600">June 30, 2024</p>
                                <p class="text-xs text-gray-500 mt-1">Update forecasts based on H1 actuals</p>
                            </div>
                            <div class="timeline-item">
                                <h4 class="font-semibold text-gray-800 text-sm">2025 Budget Planning</h4>
                                <p class="text-xs text-gray-600">September 30, 2024</p>
                                <p class="text-xs text-gray-500 mt-1">Start planning for next fiscal year</p>
                            </div>
                            <div class="timeline-item">
                                <h4 class="font-semibold text-gray-800 text-sm">2025 Budget Approval</h4>
                                <p class="text-xs text-gray-600">December 15, 2024</p>
                                <p class="text-xs text-gray-500 mt-1">Final approval of 2025 budgets</p>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Tips -->
                    <div class="budget-card p-6">
                        <div class="flex items-center mb-4">
                            <div
                                class="w-8 h-8 rounded-lg bg-gradient-to-br from-blue-100 to-blue-300 flex items-center justify-center mr-2">
                                <i class="fas fa-lightbulb text-blue-600 text-sm"></i>
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-800">Quick Tips</h3>
                            </div>
                        </div>

                        <div class="space-y-2 text-sm text-gray-600">
                            <div class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2 text-xs"></i>
                                <span>Review budgets monthly against actual performance</span>
                            </div>
                            <div class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2 text-xs"></i>
                                <span>Update forecasts quarterly with latest actuals</span>
                            </div>
                            <div class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2 text-xs"></i>
                                <span>Use scenarios for what-if analysis</span>
                            </div>
                            <div class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2 text-xs"></i>
                                <span>Involve department heads in budget creation</span>
                            </div>
                            <div class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2 text-xs"></i>
                                <span>Monitor variance alerts for overspending</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Budget Planning Process -->
            <div class="budget-card p-6">
                <div class="flex items-center mb-6">
                    <div class="section-icon bg-gradient-to-br from-teal-100 to-teal-300 text-teal-700">
                        <i class="fas fa-sitemap"></i>
                    </div>
                    <div>
                        <h2 class="text-xl font-bold text-gray-800">Budget Planning Process</h2>
                        <p class="text-gray-600">End-to-end budget management workflow</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <!-- Step 1: Preparation -->
                    <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-4 rounded-xl border border-blue-200">
                        <div
                            class="w-12 h-12 rounded-full bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center mb-3 mx-auto">
                            <span class="text-white text-lg font-bold">1</span>
                        </div>
                        <h3 class="text-base font-bold text-gray-800 mb-2 text-center">Preparation</h3>
                        <ul class="text-xs text-gray-600 space-y-1">
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Define budget
                                parameters</li>
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Set fiscal year dates
                            </li>
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Establish assumptions
                            </li>
                        </ul>
                    </div>

                    <!-- Step 2: Creation -->
                    <div class="bg-gradient-to-br from-purple-50 to-purple-100 p-4 rounded-xl border border-purple-200">
                        <div
                            class="w-12 h-12 rounded-full bg-gradient-to-br from-purple-500 to-purple-600 flex items-center justify-center mb-3 mx-auto">
                            <span class="text-white text-lg font-bold">2</span>
                        </div>
                        <h3 class="text-base font-bold text-gray-800 mb-2 text-center">Creation</h3>
                        <ul class="text-xs text-gray-600 space-y-1">
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Input budget figures
                            </li>
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Allocate by department
                            </li>
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Review for completeness
                            </li>
                        </ul>
                    </div>

                    <!-- Step 3: Approval -->
                    <div class="bg-gradient-to-br from-green-50 to-green-100 p-4 rounded-xl border border-green-200">
                        <div
                            class="w-12 h-12 rounded-full bg-gradient-to-br from-green-500 to-green-600 flex items-center justify-center mb-3 mx-auto">
                            <span class="text-white text-lg font-bold">3</span>
                        </div>
                        <h3 class="text-base font-bold text-gray-800 mb-2 text-center">Approval</h3>
                        <ul class="text-xs text-gray-600 space-y-1">
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Submit for review</li>
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Get approvals</li>
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Lock budget</li>
                        </ul>
                    </div>

                    <!-- Step 4: Monitoring -->
                    <div class="bg-gradient-to-br from-red-50 to-red-100 p-4 rounded-xl border border-red-200">
                        <div
                            class="w-12 h-12 rounded-full bg-gradient-to-br from-red-500 to-red-600 flex items-center justify-center mb-3 mx-auto">
                            <span class="text-white text-lg font-bold">4</span>
                        </div>
                        <h3 class="text-base font-bold text-gray-800 mb-2 text-center">Monitoring</h3>
                        <ul class="text-xs text-gray-600 space-y-1">
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Track vs actuals</li>
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Generate reports</li>
                            <li class="flex items-center"><i
                                    class="fas fa-check-circle text-green-500 mr-1 text-xs"></i> Adjust forecasts</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Performance Chart
        document.addEventListener('DOMContentLoaded', function () {
            const ctx = document.getElementById('performanceChart').getContext('2d');

            // Sample data - in real app, fetch via AJAX
            const performanceData = {
                labels: ['Sales', 'Marketing', 'Operations', 'R&D', 'Admin', 'IT'],
                datasets: [{
                    label: 'Budget',
                    data: [1200000, 800000, 1500000, 600000, 400000, 500000],
                    backgroundColor: 'rgba(59, 130, 246, 0.5)',
                    borderColor: '#3b82f6',
                    borderWidth: 2
                }, {
                    label: 'Actual',
                    data: [1150000, 850000, 1550000, 580000, 420000, 510000],
                    backgroundColor: 'rgba(16, 185, 129, 0.5)',
                    borderColor: '#10b981',
                    borderWidth: 2
                }]
            };

            new Chart(ctx, {
                type: 'bar',
                data: performanceData,
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: {
                                font: {
                                    size: 11
                                }
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    return `${context.dataset.label}: MWK ${context.parsed.y.toLocaleString()}`;
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function (value) {
                                    return 'MWK ' + (value / 1000000).toFixed(1) + 'M';
                                },
                                font: {
                                    size: 10
                                }
                            }
                        },
                        x: {
                            ticks: {
                                font: {
                                    size: 10
                                }
                            }
                        }
                    }
                }
            });
        });

        // Auto-refresh data
        setInterval(() => {
            console.log('Auto-refreshing budget data...');
            // In a real app, fetch updated data via AJAX
        }, 60000);

        // Keyboard shortcuts
        document.addEventListener('keydown', function (e) {
            if (e.ctrlKey || e.metaKey) {
                switch (e.key) {
                    case 'n':
                        e.preventDefault();
                        window.location.href = 'create_budget.php';
                        break;
                    case 'f':
                        e.preventDefault();
                        window.location.href = 'create_forecast.php';
                        break;
                    case 'r':
                        e.preventDefault();
                        window.location.href = 'budget_reports.php';
                        break;
                    case 's':
                        e.preventDefault();
                        window.location.href = 'scenario_planning.php';
                        break;
                }
            }
        });

        // Show notification
        function showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium z-50 ${type === 'success' ? 'bg-green-500' :
                    type === 'error' ? 'bg-red-500' :
                        'bg-blue-500'
                }`;
            notification.textContent = message;
            notification.style.zIndex = '9999';
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.remove();
            }, 3000);
        }
    </script>

</body>

</html>
<?php
if (isset($recent_budgets) && is_object($recent_budgets)) {
    $recent_budgets->close();
}
if (isset($upcoming_forecasts) && is_object($upcoming_forecasts)) {
    $upcoming_forecasts->close();
}
if (isset($conn)) {
    $conn->close();
}
?>