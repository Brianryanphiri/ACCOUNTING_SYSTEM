<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$page_title = "Accounting Periods - AccuFlow";
$page_section = 'accounting-periods';

// Handle actions
if (isset($_GET['action'])) {
    $action = $_GET['action'];
    $period_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

    switch ($action) {
        case 'close':
            if ($period_id > 0) {
                $stmt = $conn->prepare("UPDATE accounting_periods SET status = 'Closed', closed_by = ?, closed_at = NOW() WHERE id = ? AND user_id = ?");
                $stmt->bind_param("iii", $user_id, $period_id, $user_id);
                if ($stmt->execute()) {
                    $_SESSION['message'] = ['type' => 'success', 'text' => 'Period closed successfully'];
                }
                $stmt->close();
            }
            break;

        case 'reopen':
            if ($period_id > 0) {
                $stmt = $conn->prepare("UPDATE accounting_periods SET status = 'Open', reopened_by = ?, reopened_at = NOW() WHERE id = ? AND user_id = ?");
                $stmt->bind_param("iii", $user_id, $period_id, $user_id);
                if ($stmt->execute()) {
                    $_SESSION['message'] = ['type' => 'success', 'text' => 'Period reopened successfully'];
                }
                $stmt->close();
            }
            break;

        case 'lock':
            if ($period_id > 0) {
                $stmt = $conn->prepare("UPDATE accounting_periods SET status = 'Locked' WHERE id = ? AND user_id = ?");
                $stmt->bind_param("ii", $period_id, $user_id);
                if ($stmt->execute()) {
                    $_SESSION['message'] = ['type' => 'success', 'text' => 'Period locked successfully'];
                }
                $stmt->close();
            }
            break;

        case 'set_current':
            if ($period_id > 0) {
                // Reset all other periods
                $reset_stmt = $conn->prepare("UPDATE accounting_periods SET is_current = 0 WHERE user_id = ?");
                $reset_stmt->bind_param("i", $user_id);
                $reset_stmt->execute();
                $reset_stmt->close();

                // Set new current period
                $stmt = $conn->prepare("UPDATE accounting_periods SET is_current = 1 WHERE id = ? AND user_id = ?");
                $stmt->bind_param("ii", $period_id, $user_id);
                if ($stmt->execute()) {
                    $_SESSION['message'] = ['type' => 'success', 'text' => 'Current period updated successfully'];
                }
                $stmt->close();
            }
            break;
    }

    header("Location: periods.php");
    exit;
}

// Get filter parameters
$filter_year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
$filter_quarter = isset($_GET['quarter']) ? $_GET['quarter'] : '';

// Build query with filters
$query = "SELECT * FROM accounting_periods WHERE user_id = ?";
$params = [$user_id];
$types = "i";

if ($filter_year > 0) {
    $query .= " AND year = ?";
    $params[] = $filter_year;
    $types .= "i";
}

if (!empty($filter_status)) {
    $query .= " AND status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if (!empty($filter_quarter)) {
    $query .= " AND quarter = ?";
    $params[] = $filter_quarter;
    $types .= "s";
}

$query .= " ORDER BY start_date DESC";

$stmt = $conn->prepare($query);

if (strlen($types) > 1) {
    $stmt->bind_param($types, ...$params);
} else {
    $stmt->bind_param($types, $user_id);
}

$stmt->execute();
$result = $stmt->get_result();

// Get statistics
$stats_sql = "SELECT 
    COUNT(*) as total_periods,
    SUM(CASE WHEN status = 'Open' THEN 1 ELSE 0 END) as open_periods,
    SUM(CASE WHEN status = 'Closed' THEN 1 ELSE 0 END) as closed_periods,
    SUM(CASE WHEN status = 'Locked' THEN 1 ELSE 0 END) as locked_periods,
    SUM(CASE WHEN is_current = 1 THEN 1 ELSE 0 END) as current_periods
    FROM accounting_periods WHERE user_id = ?";
$stats_stmt = $conn->prepare($stats_sql);
$stats_stmt->bind_param("i", $user_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();
$stats_stmt->close();

// Get current period
$current_sql = "SELECT * FROM accounting_periods WHERE user_id = ? AND is_current = 1 LIMIT 1";
$current_stmt = $conn->prepare($current_sql);
$current_stmt->bind_param("i", $user_id);
$current_stmt->execute();
$current_result = $current_stmt->get_result();
$current_period = $current_result->fetch_assoc();
$current_stmt->close();

// Get unique years for filter dropdown
$years_sql = "SELECT DISTINCT year FROM accounting_periods WHERE user_id = ? ORDER BY year DESC";
$years_stmt = $conn->prepare($years_sql);
$years_stmt->bind_param("i", $user_id);
$years_stmt->execute();
$years_result = $years_stmt->get_result();
$years = [];
while ($row = $years_result->fetch_assoc()) {
    $years[] = $row['year'];
}
$years_stmt->close();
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

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
            margin: 0;
            padding: 0;
        }

        /* Period-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23f59e0b' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%23f59e0b' stroke-width='1.5'/%3E%3Cline x1='20' y1='40' x2='100' y2='80' stroke='%23f59e0b' stroke-width='1.5' stroke-dasharray='4'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Calendar Icons */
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
            color: #f59e0b;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 5%;
            animation-delay: 0s;
            color: #f59e0b;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 10%;
            animation-delay: -3s;
            color: #d97706;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 8%;
            animation-delay: -5s;
            color: #fbbf24;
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
            color: #d97706;
            font-size: 3rem;
        }

        /* Geometric shapes */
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
            background: linear-gradient(135deg, #f59e0b, #d97706);
            top: 5%;
            right: calc(10% - 16rem);
            transform: rotate(45deg);
            animation: pulse 8s infinite alternate;
        }

        .shape-2 {
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #fbbf24, #f59e0b);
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

        /* Main container */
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
        .card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .status-open {
            background: linear-gradient(135deg, #10b981, #3b82f6);
            color: white;
        }

        .status-closed {
            background: linear-gradient(135deg, #6b7280, #4b5563);
            color: white;
        }

        .status-locked {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
        }

        .status-current {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
            animation: pulse 2s infinite;
        }

        .quarter-badge {
            padding: 4px 12px;
            border-radius: 15px;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .quarter-q1 {
            background: rgba(59, 130, 246, 0.15);
            color: #1d4ed8;
        }

        .quarter-q2 {
            background: rgba(16, 185, 129, 0.15);
            color: #047857;
        }

        .quarter-q3 {
            background: rgba(245, 158, 11, 0.15);
            color: #d97706;
        }

        .quarter-q4 {
            background: rgba(139, 92, 246, 0.15);
            color: #7c3aed;
        }

        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
        }

        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
        }

        .stat-card {
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: #f59e0b;
            box-shadow: 0 20px 40px rgba(245, 158, 11, 0.2);
        }

        .period-row {
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }

        .period-row:hover {
            transform: translateX(5px);
            background: rgba(245, 158, 11, 0.05);
            border-left-color: #f59e0b;
        }

        .period-row.current {
            border-left-color: #f59e0b;
            background: linear-gradient(90deg, rgba(245, 158, 11, 0.1) 0%, rgba(245, 158, 11, 0.05) 100%);
        }

        .tooltip {
            position: relative;
            cursor: help;
        }

        .tooltip-text {
            visibility: hidden;
            width: 200px;
            background: #1f2937;
            color: white;
            text-align: center;
            border-radius: 6px;
            padding: 8px;
            position: absolute;
            z-index: 1000;
            bottom: 125%;
            left: 50%;
            transform: translateX(-50%);
            opacity: 0;
            transition: opacity 0.3s;
            font-size: 12px;
        }

        .tooltip:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }

        .progress-bar {
            height: 8px;
            background: #e5e7eb;
            border-radius: 4px;
            overflow: hidden;
            margin: 8px 0;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #f59e0b, #d97706);
            border-radius: 4px;
            transition: width 0.3s ease;
        }
    </style>
</head>

<body>

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-calendar-lock" title="Period Lock"></i>
        <i class="floating-icon fas fa-calendar-alt" title="Calendar"></i>
        <i class="floating-icon fas fa-calendar-check" title="Period Close"></i>
        <i class="floating-icon fas fa-calendar-times" title="Period End"></i>
        <i class="floating-icon fas fa-calendar-day" title="Accounting Period"></i>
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
            <!-- Header Section -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-calendar-lock text-amber-600 mr-3"></i>Accounting Periods
                    </h1>
                    <p class="text-gray-600">Manage fiscal periods, control posting, and ensure accurate period-end
                        closing</p>
                </div>
                <div class="flex items-center space-x-4">
                    <button onclick="openAddPeriodModal()"
                        class="px-6 py-3 bg-gradient-to-r from-amber-500 to-orange-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                        <i class="fas fa-plus mr-2"></i> Add New Period
                    </button>
                    <?php if ($current_period): ?>
                        <a href="../reports/financial_statements.php?period_id=<?php echo $current_period['id']; ?>"
                            class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                            <i class="fas fa-file-alt mr-2"></i> Generate Reports
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Current Period Banner -->
            <?php if ($current_period): ?>
                <div class="card p-6 mb-8 border-2 border-amber-500">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center space-x-4">
                            <div
                                class="w-12 h-12 rounded-xl bg-gradient-to-br from-amber-100 to-amber-300 flex items-center justify-center">
                                <i class="fas fa-star text-amber-600 text-xl"></i>
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-800">Current Accounting Period</h3>
                                <div class="flex items-center space-x-4 mt-1">
                                    <span
                                        class="text-xl font-bold text-gray-800"><?php echo htmlspecialchars($current_period['period_name']); ?></span>
                                    <span class="status-badge status-current">
                                        <i class="fas fa-star"></i> Active Period
                                    </span>
                                    <?php if ($current_period['quarter']): ?>
                                        <span
                                            class="quarter-badge quarter-<?php echo strtolower($current_period['quarter']); ?>">
                                            <i class="fas fa-chart-pie"></i> <?php echo $current_period['quarter']; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <p class="text-sm text-gray-600 mt-1">
                                    <i class="fas fa-calendar-alt mr-1"></i>
                                    <?php echo date('M d, Y', strtotime($current_period['start_date'])); ?>
                                    to
                                    <?php echo date('M d, Y', strtotime($current_period['end_date'])); ?>
                                </p>
                            </div>
                        </div>
                        <div class="text-right">
                            <p class="text-sm text-gray-500">Days remaining:</p>
                            <?php
                            $end_date = new DateTime($current_period['end_date']);
                            $today = new DateTime();
                            $interval = $today->diff($end_date);
                            $days_remaining = $interval->days;
                            $total_days = (new DateTime($current_period['start_date']))->diff($end_date)->days;
                            $progress_percentage = min(100, max(0, (($total_days - $days_remaining) / $total_days) * 100));
                            ?>
                            <p
                                class="text-2xl font-bold <?php echo $days_remaining < 7 ? 'text-red-600' : 'text-green-600'; ?>">
                                <?php echo $days_remaining; ?> days
                            </p>
                            <div class="w-32 mt-2">
                                <div class="progress-bar">
                                    <div class="progress-fill" style="width: <?php echo $progress_percentage; ?>%"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Statistics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-6 mb-8">
                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Total Periods</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['total_periods'] ?? 0; ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-gray-100 flex items-center justify-center">
                            <i class="fas fa-layer-group text-gray-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <div class="flex items-center text-sm">
                            <span class="text-blue-600 mr-2"><i class="fas fa-circle"></i>
                                <?php echo $stats['open_periods'] ?? 0; ?> open</span>
                            <span class="text-gray-400">•</span>
                            <span class="text-gray-600 ml-2"><?php echo $stats['closed_periods'] ?? 0; ?> closed</span>
                        </div>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Open Periods</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['open_periods'] ?? 0; ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-green-100 flex items-center justify-center">
                            <i class="fas fa-unlock text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="status-badge status-open">
                            <i class="fas fa-check-circle"></i> Posting Allowed
                        </span>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Closed Periods</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['closed_periods'] ?? 0; ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-gray-100 flex items-center justify-center">
                            <i class="fas fa-lock text-gray-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="status-badge status-closed">
                            <i class="fas fa-lock"></i> No Posting
                        </span>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Locked Periods</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['locked_periods'] ?? 0; ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-red-100 flex items-center justify-center">
                            <i class="fas fa-lock text-red-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="status-badge status-locked">
                            <i class="fas fa-ban"></i> Read Only
                        </span>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Current Year</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo date('Y'); ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-amber-100 flex items-center justify-center">
                            <i class="fas fa-calendar-star text-amber-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="quarter-badge quarter-q1">
                            <i class="fas fa-chart-line"></i> Fiscal Year <?php echo date('Y'); ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Filters Section -->
            <div class="card p-6 mb-8">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center space-x-4">
                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">Year:</span>
                            <select id="yearFilter"
                                class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-amber-500">
                                <option value="0">All Years</option>
                                <?php foreach ($years as $year): ?>
                                    <option value="<?php echo $year; ?>" <?php echo $filter_year == $year ? 'selected' : ''; ?>><?php echo $year; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">Status:</span>
                            <select id="statusFilter"
                                class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-amber-500">
                                <option value="">All Status</option>
                                <option value="Open" <?php echo $filter_status === 'Open' ? 'selected' : ''; ?>>Open
                                </option>
                                <option value="Closed" <?php echo $filter_status === 'Closed' ? 'selected' : ''; ?>>Closed
                                </option>
                                <option value="Locked" <?php echo $filter_status === 'Locked' ? 'selected' : ''; ?>>Locked
                                </option>
                            </select>
                        </div>

                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">Quarter:</span>
                            <select id="quarterFilter"
                                class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-amber-500">
                                <option value="">All Quarters</option>
                                <option value="Q1" <?php echo $filter_quarter === 'Q1' ? 'selected' : ''; ?>>Q1</option>
                                <option value="Q2" <?php echo $filter_quarter === 'Q2' ? 'selected' : ''; ?>>Q2</option>
                                <option value="Q3" <?php echo $filter_quarter === 'Q3' ? 'selected' : ''; ?>>Q3</option>
                                <option value="Q4" <?php echo $filter_quarter === 'Q4' ? 'selected' : ''; ?>>Q4</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex items-center space-x-2">
                        <button onclick="applyFilters()"
                            class="px-4 py-2.5 bg-amber-600 text-white rounded-lg hover:bg-amber-700 transition-all duration-300 flex items-center">
                            <i class="fas fa-filter mr-2"></i> Apply Filters
                        </button>
                        <?php if ($filter_year || $filter_status || $filter_quarter): ?>
                            <a href="periods.php"
                                class="px-4 py-2.5 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-all duration-300 flex items-center">
                                <i class="fas fa-times mr-2"></i> Clear
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Periods Table -->
            <div class="card overflow-hidden">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xl font-bold text-gray-800">Accounting Periods List</h2>
                        <div class="text-sm text-gray-500">
                            Showing <span class="font-semibold"><?php echo $result->num_rows; ?></span> periods
                        </div>
                    </div>
                </div>

                <?php if ($result->num_rows > 0): ?>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Period Name</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Date Range</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Year/Quarter</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Status</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php while ($period = $result->fetch_assoc()):
                                    $is_current = $period['is_current'] == 1;
                                    ?>
                                    <tr class="period-row hover:bg-gray-50 <?php echo $is_current ? 'current' : ''; ?>">
                                        <td class="px-6 py-4">
                                            <div class="font-medium text-gray-900">
                                                <?php echo htmlspecialchars($period['period_name']); ?>
                                                <?php if ($is_current): ?>
                                                    <span class="ml-2 status-badge status-current">
                                                        <i class="fas fa-star"></i> Current
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-xs text-gray-500 font-mono">
                                                <?php echo htmlspecialchars($period['period_code']); ?></div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="font-medium text-gray-900">
                                                <?php echo date('M d, Y', strtotime($period['start_date'])); ?>
                                                <i class="fas fa-arrow-right mx-2 text-gray-400"></i>
                                                <?php echo date('M d, Y', strtotime($period['end_date'])); ?>
                                            </div>
                                            <div class="text-xs text-gray-500">
                                                <?php
                                                $start = new DateTime($period['start_date']);
                                                $end = new DateTime($period['end_date']);
                                                echo $end->diff($start)->days + 1; ?> days
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex items-center space-x-2">
                                                <span
                                                    class="px-3 py-1 bg-blue-100 text-blue-800 rounded-full text-sm font-medium">
                                                    <?php echo $period['year']; ?>
                                                </span>
                                                <?php if ($period['quarter']): ?>
                                                    <span
                                                        class="quarter-badge quarter-<?php echo strtolower($period['quarter']); ?>">
                                                        <i class="fas fa-chart-pie"></i> <?php echo $period['quarter']; ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php
                                            $status_classes = [
                                                'Open' => 'status-open',
                                                'Closed' => 'status-closed',
                                                'Locked' => 'status-locked'
                                            ];
                                            $status_icons = [
                                                'Open' => 'fa-unlock',
                                                'Closed' => 'fa-lock',
                                                'Locked' => 'fa-ban'
                                            ];
                                            $status = $period['status'];
                                            ?>
                                            <span class="<?php echo $status_classes[$status]; ?> status-badge">
                                                <i class="fas <?php echo $status_icons[$status]; ?>"></i>
                                                <?php echo $status; ?>
                                            </span>
                                            <?php if ($period['closed_at']): ?>
                                                <div class="text-xs text-gray-500 mt-1">
                                                    Closed: <?php echo date('M d, Y', strtotime($period['closed_at'])); ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex items-center space-x-2">
                                                <?php if ($period['status'] === 'Open'): ?>
                                                    <button
                                                        onclick="closePeriod(<?php echo $period['id']; ?>, '<?php echo htmlspecialchars(addslashes($period['period_name'])); ?>')"
                                                        class="px-3 py-1.5 bg-red-100 text-red-600 rounded-lg hover:bg-red-200 transition-colors duration-200 text-sm font-medium tooltip"
                                                        title="Close Period">
                                                        <i class="fas fa-lock mr-1"></i> Close
                                                    </button>
                                                <?php elseif ($period['status'] === 'Closed'): ?>
                                                    <button
                                                        onclick="reopenPeriod(<?php echo $period['id']; ?>, '<?php echo htmlspecialchars(addslashes($period['period_name'])); ?>')"
                                                        class="px-3 py-1.5 bg-green-100 text-green-600 rounded-lg hover:bg-green-200 transition-colors duration-200 text-sm font-medium tooltip"
                                                        title="Reopen Period">
                                                        <i class="fas fa-unlock mr-1"></i> Reopen
                                                    </button>
                                                <?php endif; ?>

                                                <?php if (!$is_current && $period['status'] !== 'Locked'): ?>
                                                    <button
                                                        onclick="setCurrentPeriod(<?php echo $period['id']; ?>, '<?php echo htmlspecialchars(addslashes($period['period_name'])); ?>')"
                                                        class="px-3 py-1.5 bg-amber-100 text-amber-600 rounded-lg hover:bg-amber-200 transition-colors duration-200 text-sm font-medium tooltip"
                                                        title="Set as Current Period">
                                                        <i class="fas fa-star mr-1"></i> Set Current
                                                    </button>
                                                <?php endif; ?>

                                                <?php if ($period['status'] === 'Closed'): ?>
                                                    <button
                                                        onclick="lockPeriod(<?php echo $period['id']; ?>, '<?php echo htmlspecialchars(addslashes($period['period_name'])); ?>')"
                                                        class="px-3 py-1.5 bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200 transition-colors duration-200 text-sm font-medium tooltip"
                                                        title="Lock Period (Prevents Reopening)">
                                                        <i class="fas fa-ban mr-1"></i> Lock
                                                    </button>
                                                <?php endif; ?>

                                                <a href="../reports/financial_statements.php?period_id=<?php echo $period['id']; ?>"
                                                    class="px-3 py-1.5 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200 transition-colors duration-200 text-sm font-medium tooltip"
                                                    title="View Reports">
                                                    <i class="fas fa-chart-bar mr-1"></i> Reports
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-12">
                        <i class="fas fa-calendar-times text-4xl text-gray-300 mb-4"></i>
                        <h3 class="text-lg font-medium text-gray-700 mb-2">No accounting periods found</h3>
                        <p class="text-gray-500 mb-6">Create your first accounting period to get started</p>
                        <button onclick="openAddPeriodModal()"
                            class="px-6 py-3 bg-gradient-to-r from-amber-500 to-orange-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium inline-flex items-center">
                            <i class="fas fa-plus mr-2"></i> Create First Period
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Help Section -->
            <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-8">
                <div class="card p-6">
                    <div class="flex items-center mb-4">
                        <div class="w-10 h-10 rounded-lg bg-amber-100 flex items-center justify-center mr-3">
                            <i class="fas fa-question-circle text-amber-600"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800">Period Status Guide</h3>
                    </div>
                    <div class="space-y-3 text-sm text-gray-600">
                        <div class="flex items-center">
                            <span class="status-badge status-open mr-3">Open</span>
                            <span>Journal entries and transactions can be posted</span>
                        </div>
                        <div class="flex items-center">
                            <span class="status-badge status-closed mr-3">Closed</span>
                            <span>No new postings allowed, but can be reopened</span>
                        </div>
                        <div class="flex items-center">
                            <span class="status-badge status-locked mr-3">Locked</span>
                            <span>Permanent closure, cannot be reopened</span>
                        </div>
                        <div class="flex items-center">
                            <span class="status-badge status-current mr-3">Current</span>
                            <span>Active period for daily transactions</span>
                        </div>
                    </div>
                </div>

                <div class="card p-6">
                    <div class="flex items-center mb-4">
                        <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                            <i class="fas fa-lightbulb text-green-600"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800">Best Practices</h3>
                    </div>
                    <ul class="space-y-2 text-sm text-gray-600">
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Close periods monthly for accurate reporting</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Lock periods after financial statements are finalized</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Ensure all transactions are posted before closing</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Run period-end closing procedures consistently</span>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Closing Procedures Section -->
            <div class="card p-6 mt-8">
                <div class="flex items-center mb-6">
                    <div
                        class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-100 to-purple-300 flex items-center justify-center mr-4">
                        <i class="fas fa-tasks text-purple-600 text-xl"></i>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-gray-800">Period-End Closing Checklist</h3>
                        <p class="text-gray-600">Essential steps to ensure accurate period closing</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                    <div class="p-4 border border-gray-200 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                                <i class="fas fa-check-double text-blue-600 text-sm"></i>
                            </div>
                            <h4 class="font-semibold text-gray-800">Reconcile Accounts</h4>
                        </div>
                        <ul class="text-sm text-gray-600 space-y-1">
                            <li>• Bank reconciliation</li>
                            <li>• AR/AP reconciliation</li>
                            <li>• GL account review</li>
                        </ul>
                    </div>

                    <div class="p-4 border border-gray-200 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-8 h-8 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                <i class="fas fa-file-invoice-dollar text-green-600 text-sm"></i>
                            </div>
                            <h4 class="font-semibold text-gray-800">Accrue Expenses</h4>
                        </div>
                        <ul class="text-sm text-gray-600 space-y-1">
                            <li>• Prepaid expenses</li>
                            <li>• Accrued liabilities</li>
                            <li>• Depreciation</li>
                        </ul>
                    </div>

                    <div class="p-4 border border-gray-200 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-8 h-8 rounded-full bg-amber-100 flex items-center justify-center mr-3">
                                <i class="fas fa-chart-bar text-amber-600 text-sm"></i>
                            </div>
                            <h4 class="font-semibold text-gray-800">Generate Reports</h4>
                        </div>
                        <ul class="text-sm text-gray-600 space-y-1">
                            <li>• Trial balance</li>
                            <li>• Income statement</li>
                            <li>• Balance sheet</li>
                        </ul>
                    </div>

                    <div class="p-4 border border-gray-200 rounded-xl">
                        <div class="flex items-center mb-3">
                            <div class="w-8 h-8 rounded-full bg-red-100 flex items-center justify-center mr-3">
                                <i class="fas fa-lock text-red-600 text-sm"></i>
                            </div>
                            <h4 class="font-semibold text-gray-800">Finalize & Lock</h4>
                        </div>
                        <ul class="text-sm text-gray-600 space-y-1">
                            <li>• Review adjustments</li>
                            <li>• Backup data</li>
                            <li>• Lock period</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Period Modal -->
    <div id="addPeriodModal" class="modal-overlay">
        <div class="modal-content">
            <div class="p-6 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-bold text-gray-800">
                        <i class="fas fa-plus-circle text-amber-600 mr-2"></i> Create New Accounting Period
                    </h3>
                    <button onclick="closeAddPeriodModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>

            <form id="addPeriodForm" action="process_period.php" method="POST" class="p-6">
                <div class="space-y-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Period Name *</label>
                        <input type="text" name="period_name" required
                            class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-amber-500"
                            placeholder="e.g., January 2026">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Start Date *</label>
                            <input type="date" name="start_date" required
                                class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-amber-500"
                                id="startDate" onchange="updateEndDate()">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">End Date *</label>
                            <input type="date" name="end_date" required
                                class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-amber-500"
                                id="endDate">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Year *</label>
                            <select name="year" required
                                class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-amber-500"
                                id="yearSelect">
                                <?php for ($y = date('Y') - 5; $y <= date('Y') + 5; $y++): ?>
                                    <option value="<?php echo $y; ?>" <?php echo $y == date('Y') ? 'selected' : ''; ?>>
                                        <?php echo $y; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Quarter</label>
                            <select name="quarter"
                                class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-amber-500">
                                <option value="">Select Quarter</option>
                                <option value="Q1">Q1 (Jan - Mar)</option>
                                <option value="Q2">Q2 (Apr - Jun)</option>
                                <option value="Q3">Q3 (Jul - Sep)</option>
                                <option value="Q4">Q4 (Oct - Dec)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Notes</label>
                        <textarea name="notes" rows="3"
                            class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-amber-500"
                            placeholder="Optional notes about this period"></textarea>
                    </div>

                    <div class="flex items-center space-x-4">
                        <label class="flex items-center">
                            <input type="checkbox" name="is_current" value="1" class="mr-3 h-5 w-5 text-amber-600">
                            <span class="text-sm text-gray-700">Set as current period</span>
                        </label>
                        <label class="flex items-center">
                            <input type="checkbox" name="auto_generate" value="1" checked
                                class="mr-3 h-5 w-5 text-amber-600">
                            <span class="text-sm text-gray-700">Auto-generate period code</span>
                        </label>
                    </div>
                </div>

                <div class="mt-8 flex justify-end space-x-4">
                    <button type="button" onclick="closeAddPeriodModal()"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-all duration-300">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-6 py-2.5 bg-gradient-to-r from-amber-500 to-orange-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                        Create Period
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <div id="confirmationModal" class="modal-overlay">
        <div class="modal-content">
            <div class="p-6 border-b border-gray-200">
                <h3 class="text-xl font-bold text-gray-800" id="confirmationTitle">
                    <i class="fas fa-exclamation-triangle text-amber-600 mr-2"></i> Confirm Action
                </h3>
            </div>
            <div class="p-6">
                <p class="text-gray-700 mb-4" id="confirmationMessage"></p>
                <p class="text-sm text-gray-500 mb-6" id="confirmationDetails"></p>
                <div class="flex justify-end space-x-4">
                    <button onclick="closeConfirmationModal()"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-all duration-300">
                        Cancel
                    </button>
                    <a href="#" id="confirmationActionLink"
                        class="px-6 py-2.5 bg-gradient-to-r from-amber-500 to-orange-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                        Confirm
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        function openAddPeriodModal() {
            document.getElementById('addPeriodModal').style.display = 'flex';
            // Set default start date to 1st of current month
            const today = new Date();
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
            const lastDay = new Date(today.getFullYear(), today.getMonth() + 1, 0);

            document.getElementById('startDate').valueAsDate = firstDay;
            document.getElementById('endDate').valueAsDate = lastDay;
            document.getElementById('yearSelect').value = today.getFullYear();
        }

        function closeAddPeriodModal() {
            document.getElementById('addPeriodModal').style.display = 'none';
        }

        function openConfirmationModal() {
            document.getElementById('confirmationModal').style.display = 'flex';
        }

        function closeConfirmationModal() {
            document.getElementById('confirmationModal').style.display = 'none';
        }

        // Update end date based on start date (default to end of month)
        function updateEndDate() {
            const startDate = new Date(document.getElementById('startDate').value);
            if (startDate) {
                const endDate = new Date(startDate.getFullYear(), startDate.getMonth() + 1, 0);
                document.getElementById('endDate').valueAsDate = endDate;
            }
        }

        // Period management functions
        function closePeriod(periodId, periodName) {
            document.getElementById('confirmationTitle').innerHTML = '<i class="fas fa-lock text-red-600 mr-2"></i> Close Period';
            document.getElementById('confirmationMessage').textContent = `Are you sure you want to close period "${periodName}"?`;
            document.getElementById('confirmationDetails').textContent = 'No new journal entries or transactions will be allowed in this period. You can reopen it later if needed.';
            const actionLink = document.getElementById('confirmationActionLink');
            actionLink.href = `periods.php?action=close&id=${periodId}`;
            actionLink.innerHTML = '<i class="fas fa-lock mr-2"></i> Close Period';
            openConfirmationModal();
        }

        function reopenPeriod(periodId, periodName) {
            document.getElementById('confirmationTitle').innerHTML = '<i class="fas fa-unlock text-green-600 mr-2"></i> Reopen Period';
            document.getElementById('confirmationMessage').textContent = `Are you sure you want to reopen period "${periodName}"?`;
            document.getElementById('confirmationDetails').textContent = 'Journal entries and transactions will be allowed again in this period.';
            const actionLink = document.getElementById('confirmationActionLink');
            actionLink.href = `periods.php?action=reopen&id=${periodId}`;
            actionLink.innerHTML = '<i class="fas fa-unlock mr-2"></i> Reopen Period';
            openConfirmationModal();
        }

        function lockPeriod(periodId, periodName) {
            document.getElementById('confirmationTitle').innerHTML = '<i class="fas fa-ban text-red-600 mr-2"></i> Lock Period';
            document.getElementById('confirmationMessage').textContent = `Are you sure you want to lock period "${periodName}"?`;
            document.getElementById('confirmationDetails').textContent = 'This action is permanent. The period cannot be reopened after locking.';
            const actionLink = document.getElementById('confirmationActionLink');
            actionLink.href = `periods.php?action=lock&id=${periodId}`;
            actionLink.innerHTML = '<i class="fas fa-ban mr-2"></i> Lock Period';
            openConfirmationModal();
        }

        function setCurrentPeriod(periodId, periodName) {
            document.getElementById('confirmationTitle').innerHTML = '<i class="fas fa-star text-amber-600 mr-2"></i> Set Current Period';
            document.getElementById('confirmationMessage').textContent = `Are you sure you want to set "${periodName}" as the current period?`;
            document.getElementById('confirmationDetails').textContent = 'This will update the current period for all new transactions.';
            const actionLink = document.getElementById('confirmationActionLink');
            actionLink.href = `periods.php?action=set_current&id=${periodId}`;
            actionLink.innerHTML = '<i class="fas fa-star mr-2"></i> Set as Current';
            openConfirmationModal();
        }

        // Filter functions
        function applyFilters() {
            const year = document.getElementById('yearFilter').value;
            const status = document.getElementById('statusFilter').value;
            const quarter = document.getElementById('quarterFilter').value;

            const params = new URLSearchParams();
            if (year) params.set('year', year);
            if (status) params.set('status', status);
            if (quarter) params.set('quarter', quarter);

            window.location.href = 'periods.php?' + params.toString();
        }

        // Initialize date inputs
        document.addEventListener('DOMContentLoaded', function () {
            // Set default dates for modal
            const today = new Date();
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
            const lastDay = new Date(today.getFullYear(), today.getMonth() + 1, 0);

            if (document.getElementById('startDate')) {
                document.getElementById('startDate').valueAsDate = firstDay;
            }
            if (document.getElementById('endDate')) {
                document.getElementById('endDate').valueAsDate = lastDay;
            }

            // Show success/error message if any
            <?php if (isset($_SESSION['message'])): ?>
                const message = <?php echo json_encode($_SESSION['message']); ?>;
                showNotification(message.text, message.type);
                <?php unset($_SESSION['message']); ?>
            <?php endif; ?>
        });

        // Notification system
        function showNotification(message, type = 'success') {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium ${type === 'success' ? 'bg-green-500' : 'bg-red-500'}`;
            notification.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'} mr-2"></i>
                ${message}
            `;
            notification.style.zIndex = '9999';
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.style.opacity = '0';
                notification.style.transform = 'translateX(100%)';
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        // Close modals when clicking outside
        window.onclick = function (event) {
            const addModal = document.getElementById('addPeriodModal');
            const confirmModal = document.getElementById('confirmationModal');

            if (event.target === addModal) {
                closeAddPeriodModal();
            }
            if (event.target === confirmModal) {
                closeConfirmationModal();
            }
        }

        // Auto-generate period code in form
        document.getElementById('addPeriodForm')?.addEventListener('submit', function (e) {
            const autoGenerate = document.querySelector('input[name="auto_generate"]');
            if (autoGenerate && autoGenerate.checked) {
                const periodName = document.querySelector('input[name="period_name"]').value;
                const startDate = document.querySelector('input[name="start_date"]').value;

                if (periodName && startDate) {
                    const date = new Date(startDate);
                    const year = date.getFullYear();
                    const month = (date.getMonth() + 1).toString().padStart(2, '0');
                    const code = `PER-${year}${month}`;

                    // Add hidden input for period code
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'period_code';
                    hiddenInput.value = code;
                    this.appendChild(hiddenInput);
                }
            }
        });
    </script>

</body>

</html>
<?php
$stmt->close();
$conn->close();
?>