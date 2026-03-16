<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$page_title = "Fixed Assets Management - AccuFlow";
$page_section = 'fixed-assets';

// Get asset statistics
$stats = [
    'total_assets' => 0,
    'total_cost' => 0,
    'total_depreciation' => 0,
    'net_book_value' => 0,
    'active_assets' => 0,
    'pending_depreciation' => 0
];

$sql = "SELECT 
    COUNT(*) as total_assets,
    SUM(purchase_cost) as total_cost,
    SUM(accumulated_depreciation) as total_depreciation,
    SUM(purchase_cost - accumulated_depreciation) as net_book_value,
    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_assets
    FROM fixed_assets WHERE user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $stats = $row;
}

// Get depreciation due this month
$sql = "SELECT COUNT(*) as count FROM asset_depreciation_schedule 
        WHERE is_posted = 0 AND period_date <= LAST_DAY(CURDATE()) 
        AND asset_id IN (SELECT id FROM fixed_assets WHERE user_id = ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($pending_depreciation);
$stmt->fetch();
$stmt->close();

$stats['pending_depreciation'] = $pending_depreciation;

// Get recent assets
$recent_assets = [];
$sql = "SELECT a.*, c.category_name, d.department_name 
        FROM fixed_assets a
        LEFT JOIN asset_categories c ON a.category_id = c.id
        LEFT JOIN departments d ON a.department_id = d.id
        WHERE a.user_id = ?
        ORDER BY a.created_at DESC 
        LIMIT 5";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_assets[] = $row;
}
$stmt->close();

// Get assets by category
$assets_by_category = [];
$sql = "SELECT c.category_name, COUNT(a.id) as asset_count, 
        SUM(a.purchase_cost) as total_cost
        FROM asset_categories c
        LEFT JOIN fixed_assets a ON c.id = a.category_id AND a.user_id = ?
        WHERE c.user_id = ?
        GROUP BY c.id, c.category_name
        ORDER BY total_cost DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $user_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $assets_by_category[] = $row;
}
$stmt->close();

// Get upcoming disposals
$upcoming_disposals = [];
$sql = "SELECT a.asset_name, a.asset_code, a.purchase_date, 
        a.useful_life_years, YEAR(a.purchase_date) + a.useful_life_years as disposal_year,
        c.category_name
        FROM fixed_assets a
        LEFT JOIN asset_categories c ON a.category_id = c.id
        WHERE a.user_id = ? 
        AND a.status = 'active'
        AND YEAR(CURDATE()) >= YEAR(a.purchase_date) + a.useful_life_years - 1
        ORDER BY a.purchase_date ASC
        LIMIT 5";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $upcoming_disposals[] = $row;
}
$stmt->close();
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
        }

        /* Main content area with sidebar offset */
        .main-content-area {
            margin-left: 16rem;
            /* Same as sidebar width (w-64 = 16rem) */
            width: calc(100% - 16rem);
            transition: margin-left 0.3s ease;
        }

        /* When sidebar is collapsed */
        .sidebar-wrapper.collapsed~.main-content-area {
            margin-left: 4rem;
            width: calc(100% - 4rem);
        }

        /* Asset-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Crect x='10' y='10' width='100' height='100' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='30' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Cline x1='60' y1='10' x2='60' y2='110' stroke='%23f59e0b' stroke-width='1.5'/%3E%3Cline x1='10' y1='60' x2='110' y2='60' stroke='%238b5cf6' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Icons */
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
            color: #667eea;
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
            color: #764ba2;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 10%;
            animation-delay: -5s;
            color: #10b981;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 15%;
            animation-delay: -7s;
            color: #f59e0b;
            font-size: 2.6rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 8%;
            animation-delay: -9s;
            color: #ef4444;
            font-size: 3rem;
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

        .stat-card {
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: #667eea;
            box-shadow: 0 20px 40px rgba(102, 126, 234, 0.2);
        }

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .status-active {
            background: linear-gradient(135deg, #10b981, #3b82f6);
            color: white;
        }

        .status-disposed {
            background: linear-gradient(135deg, #f59e0b, #ef4444);
            color: white;
        }

        .status-impaired {
            background: linear-gradient(135deg, #8b5cf6, #ec4899);
            color: white;
        }

        .category-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .category-vehicles {
            background: rgba(16, 185, 129, 0.15);
            color: #047857;
        }

        .category-equipment {
            background: rgba(59, 130, 246, 0.15);
            color: #1d4ed8;
        }

        .category-buildings {
            background: rgba(168, 85, 247, 0.15);
            color: #7c3aed;
        }

        .category-machinery {
            background: rgba(245, 158, 11, 0.15);
            color: #d97706;
        }

        .category-computers {
            background: rgba(239, 68, 68, 0.15);
            color: #dc2626;
        }

        .progress-bar {
            height: 10px;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
            border-radius: 5px;
            transition: width 0.5s ease;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
        }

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

        .asset-row {
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }

        .asset-row:hover {
            transform: translateX(5px);
            background: rgba(102, 126, 234, 0.05);
            border-left-color: #667eea;
        }
    </style>
</head>

<body>

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-building" title="Buildings"></i>
        <i class="floating-icon fas fa-car" title="Vehicles"></i>
        <i class="floating-icon fas fa-laptop" title="Equipment"></i>
        <i class="floating-icon fas fa-chart-line" title="Depreciation"></i>
        <i class="floating-icon fas fa-qrcode" title="Asset Tracking"></i>
    </div>

    <?php include '../../../includes/sidebar.php'; ?>

    <!-- Main Content Area with sidebar offset -->
    <div class="main-content-area p-8">
        <!-- Header Section -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-building text-purple-600 mr-3"></i>Fixed Assets Management
                </h1>
                <p class="text-gray-600">Track, depreciate, and manage your company's fixed assets</p>
            </div>
            <div class="flex items-center space-x-4">
                <button onclick="window.location.href='add_asset.php'"
                    class="px-6 py-3 bg-gradient-to-r from-purple-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                    <i class="fas fa-plus mr-2"></i> Add New Asset
                </button>
                <button onclick="window.location.href='depreciation.php'"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-chart-line mr-2"></i> Run Depreciation
                </button>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Total Assets -->
            <div class="stat-card card p-6 border-l-5 border-purple-500">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Total Assets</p>
                        <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['total_assets']; ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center">
                        <i class="fas fa-building text-purple-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <div class="flex items-center text-sm">
                        <span class="text-green-600 mr-2">
                            <i class="fas fa-check-circle"></i> <?php echo $stats['active_assets']; ?> active
                        </span>
                    </div>
                </div>
            </div>

            <!-- Total Cost -->
            <div class="stat-card card p-6 border-l-5 border-blue-500">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Total Cost</p>
                        <h3 class="text-2xl font-bold text-gray-800">
                            MWK <?php echo number_format($stats['total_cost'], 2); ?>
                        </h3>
                    </div>
                    <div class="w-12 h-12 rounded-lg bg-blue-100 flex items-center justify-center">
                        <i class="fas fa-money-bill-wave text-blue-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-sm text-blue-600">
                        <i class="fas fa-chart-line mr-1"></i> Original purchase value
                    </p>
                </div>
            </div>

            <!-- Accumulated Depreciation -->
            <div class="stat-card card p-6 border-l-5 border-yellow-500">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Accumulated Depreciation</p>
                        <h3 class="text-2xl font-bold text-gray-800">
                            MWK <?php echo number_format($stats['total_depreciation'], 2); ?>
                        </h3>
                    </div>
                    <div class="w-12 h-12 rounded-lg bg-yellow-100 flex items-center justify-center">
                        <i class="fas fa-chart-line text-yellow-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-sm text-yellow-600">
                        <i class="fas fa-clock mr-1"></i> <?php echo $stats['pending_depreciation']; ?> pending
                    </p>
                </div>
            </div>

            <!-- Net Book Value -->
            <div class="stat-card card p-6 border-l-5 border-green-500">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Net Book Value</p>
                        <h3 class="text-2xl font-bold text-gray-800">
                            MWK <?php echo number_format($stats['net_book_value'], 2); ?>
                        </h3>
                    </div>
                    <div class="w-12 h-12 rounded-lg bg-green-100 flex items-center justify-center">
                        <i class="fas fa-balance-scale text-green-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-sm text-green-600">
                        <i class="fas fa-percentage mr-1"></i>
                        <?php echo $stats['total_cost'] > 0 ? number_format(($stats['total_depreciation'] / $stats['total_cost']) * 100, 1) : '0'; ?>%
                        depreciated
                    </p>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card p-8 mb-8">
            <div class="flex items-center mb-8">
                <div
                    class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-500 to-indigo-600 flex items-center justify-center mr-4 shadow-lg">
                    <i class="fas fa-bolt text-white text-xl"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Quick Actions</h2>
                    <p class="text-gray-600">Common fixed asset operations</p>
                </div>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-6">
                <div class="quick-action" onclick="window.location.href='add_asset.php'">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-purple-100 to-purple-300 flex items-center justify-center mb-3">
                        <i class="fas fa-plus text-purple-600 text-2xl"></i>
                    </div>
                    <span>Add Asset</span>
                </div>

                <div class="quick-action" onclick="window.location.href='depreciation.php'">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-blue-100 to-blue-300 flex items-center justify-center mb-3">
                        <i class="fas fa-chart-line text-blue-600 text-2xl"></i>
                    </div>
                    <span>Depreciation</span>
                </div>

                <div class="quick-action" onclick="window.location.href='disposals.php'">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-red-100 to-red-300 flex items-center justify-center mb-3">
                        <i class="fas fa-trash-alt text-red-600 text-2xl"></i>
                    </div>
                    <span>Disposals</span>
                </div>

                <div class="quick-action" onclick="window.location.href='transfers.php'">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-green-100 to-green-300 flex items-center justify-center mb-3">
                        <i class="fas fa-exchange-alt text-green-600 text-2xl"></i>
                    </div>
                    <span>Transfers</span>
                </div>

                <div class="quick-action" onclick="window.location.href='maintenance.php'">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-yellow-100 to-yellow-300 flex items-center justify-center mb-3">
                        <i class="fas fa-tools text-yellow-600 text-2xl"></i>
                    </div>
                    <span>Maintenance</span>
                </div>

                <div class="quick-action" onclick="window.location.href='reports/asset_register_report.php'">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-indigo-100 to-indigo-300 flex items-center justify-center mb-3">
                        <i class="fas fa-file-pdf text-indigo-600 text-2xl"></i>
                    </div>
                    <span>Reports</span>
                </div>
            </div>
        </div>

        <!-- Main Content Area -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
            <!-- Left Column: Recent Assets & Actions -->
            <div class="lg:col-span-2 space-y-8">
                <!-- Recent Assets -->
                <div class="card p-8">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div
                                class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-500 to-indigo-600 flex items-center justify-center mr-4 shadow-lg">
                                <i class="fas fa-list text-white text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Recent Assets</h2>
                                <p class="text-gray-600">Recently added fixed assets</p>
                            </div>
                        </div>
                        <button onclick="window.location.href='asset_register.php'"
                            class="px-4 py-2 text-purple-600 hover:text-purple-800 font-medium">
                            View All <i class="fas fa-arrow-right ml-2"></i>
                        </button>
                    </div>

                    <div class="overflow-x-auto rounded-xl shadow-sm">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Asset Code</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Asset Name</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Category</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Cost</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        NBV</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Status</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php if (empty($recent_assets)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-8 text-gray-500">
                                            <i class="fas fa-building text-3xl mb-3 block opacity-50"></i>
                                            No assets found. Add your first asset to get started.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recent_assets as $asset): ?>
                                        <tr class="asset-row">
                                            <td class="px-6 py-4">
                                                <div class="font-mono font-semibold text-purple-700">
                                                    <?php echo htmlspecialchars($asset['asset_code']); ?>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="font-medium text-gray-900">
                                                    <?php echo htmlspecialchars($asset['asset_name']); ?>
                                                </div>
                                                <div class="text-xs text-gray-500">
                                                    Purchased: <?php echo date('M d, Y', strtotime($asset['purchase_date'])); ?>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <?php
                                                $category_classes = [
                                                    'Motor Vehicles' => 'category-vehicles',
                                                    'Office Equipment' => 'category-equipment',
                                                    'Buildings' => 'category-buildings',
                                                    'Machinery' => 'category-machinery',
                                                    'Computers & IT' => 'category-computers'
                                                ];
                                                $category_class = $category_classes[$asset['category_name']] ?? 'category-equipment';
                                                ?>
                                                <span class="category-badge <?php echo $category_class; ?>">
                                                    <i class="fas fa-tag"></i>
                                                    <?php echo htmlspecialchars($asset['category_name']); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="font-bold text-gray-800">
                                                    MWK <?php echo number_format($asset['purchase_cost'], 2); ?>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="font-bold text-gray-800">
                                                    MWK
                                                    <?php echo number_format($asset['purchase_cost'] - $asset['accumulated_depreciation'], 2); ?>
                                                </div>
                                                <div class="text-xs text-gray-500">
                                                    <?php echo number_format(($asset['accumulated_depreciation'] / $asset['purchase_cost']) * 100, 1); ?>%
                                                    depreciated
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <?php
                                                $status_classes = [
                                                    'active' => 'status-active',
                                                    'disposed' => 'status-disposed',
                                                    'impaired' => 'status-impaired'
                                                ];
                                                $status_class = $status_classes[$asset['status']] ?? 'status-active';
                                                ?>
                                                <span class="status-badge <?php echo $status_class; ?>">
                                                    <?php echo ucfirst($asset['status']); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="flex space-x-2">
                                                    <button onclick="viewAsset(<?php echo $asset['id']; ?>)"
                                                        class="w-8 h-8 rounded-full bg-blue-100 text-blue-600 hover:bg-blue-200 flex items-center justify-center">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button onclick="editAsset(<?php echo $asset['id']; ?>)"
                                                        class="w-8 h-8 rounded-full bg-yellow-100 text-yellow-600 hover:bg-yellow-200 flex items-center justify-center">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button onclick="printQR(<?php echo $asset['id']; ?>)"
                                                        class="w-8 h-8 rounded-full bg-green-100 text-green-600 hover:bg-green-200 flex items-center justify-center">
                                                        <i class="fas fa-qrcode"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Depreciation Overview -->
                <div class="card p-8">
                    <div class="flex items-center mb-6">
                        <div
                            class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center mr-4 shadow-lg">
                            <i class="fas fa-chart-line text-white text-xl"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Depreciation Overview</h2>
                            <p class="text-gray-600">Monthly depreciation schedule</p>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <?php
                        // Get current month depreciation
                        $current_month = date('Y-m');
                        $sql = "SELECT 
                            SUM(depreciation_amount) as total_depreciation,
                            COUNT(*) as asset_count
                            FROM asset_depreciation_schedule 
                            WHERE DATE_FORMAT(period_date, '%Y-%m') = ?
                            AND asset_id IN (SELECT id FROM fixed_assets WHERE user_id = ?)";
                        $stmt = $conn->prepare($sql);
                        $stmt->bind_param("si", $current_month, $user_id);
                        $stmt->execute();
                        $stmt->bind_result($month_depreciation, $asset_count);
                        $stmt->fetch();
                        $stmt->close();
                        ?>

                        <div class="p-6 bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl border border-blue-200">
                            <div class="flex items-center justify-between mb-4">
                                <div>
                                    <p class="text-sm font-medium text-blue-800">Current Month
                                        (<?php echo date('F Y'); ?>)</p>
                                    <p class="text-2xl font-bold text-blue-600">
                                        MWK <?php echo number_format($month_depreciation ?? 0, 2); ?>
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm text-blue-600">Assets to depreciate</p>
                                    <p class="text-lg font-bold text-blue-800"><?php echo $asset_count ?? 0; ?></p>
                                </div>
                            </div>

                            <?php if ($stats['pending_depreciation'] > 0): ?>
                                <div class="mt-4">
                                    <div class="flex justify-between text-sm text-gray-600 mb-2">
                                        <span>Pending depreciation entries</span>
                                        <span><?php echo $stats['pending_depreciation']; ?> items</span>
                                    </div>
                                    <button onclick="window.location.href='run_depreciation.php'"
                                        class="w-full py-3 bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-lg hover:from-blue-600 hover:to-blue-700 transition-all duration-300 font-medium">
                                        <i class="fas fa-play mr-2"></i> Run Depreciation Now
                                    </button>
                                </div>
                            <?php else: ?>
                                <div class="mt-4 p-4 bg-green-50 border border-green-200 rounded-lg">
                                    <div class="flex items-center">
                                        <i class="fas fa-check-circle text-green-600 mr-3"></i>
                                        <p class="text-sm text-green-700">All depreciation entries are up to date for this
                                            month.</p>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Annual Depreciation Chart -->
                        <div class="mt-6">
                            <h3 class="text-lg font-semibold text-gray-800 mb-4">Annual Depreciation Forecast</h3>
                            <div class="h-48">
                                <canvas id="depreciationChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Categories & Upcoming -->
            <div class="space-y-8">
                <!-- Asset Categories -->
                <div class="card p-8">
                    <div class="flex items-center mb-6">
                        <div
                            class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-teal-600 flex items-center justify-center mr-4 shadow-lg">
                            <i class="fas fa-tags text-white text-xl"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Asset Categories</h2>
                            <p class="text-gray-600">Breakdown by category</p>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <?php foreach ($assets_by_category as $category): ?>
                            <div class="p-4 bg-gray-50 rounded-xl hover:bg-gray-100 transition-colors">
                                <div class="flex justify-between items-center mb-2">
                                    <span
                                        class="font-medium text-gray-800"><?php echo htmlspecialchars($category['category_name']); ?></span>
                                    <span class="font-bold text-gray-800"><?php echo $category['asset_count'] ?? 0; ?>
                                        assets</span>
                                </div>
                                <div class="flex justify-between text-sm text-gray-600 mb-2">
                                    <span>Total Cost:</span>
                                    <span class="font-medium">MWK
                                        <?php echo number_format($category['total_cost'] ?? 0, 2); ?></span>
                                </div>
                                <div class="progress-bar"
                                    style="width: <?php echo min(100, ($category['total_cost'] / max(1, $stats['total_cost'])) * 100); ?>%">
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="mt-6">
                        <button onclick="window.location.href='categories.php'"
                            class="w-full py-3 bg-gradient-to-r from-gray-100 to-gray-200 text-gray-700 rounded-xl hover:from-gray-200 hover:to-gray-300 transition-all duration-300 font-medium">
                            <i class="fas fa-cog mr-2"></i> Manage Categories
                        </button>
                    </div>
                </div>

                <!-- Upcoming Disposals -->
                <div class="card p-8">
                    <div class="flex items-center mb-6">
                        <div
                            class="w-12 h-12 rounded-xl bg-gradient-to-br from-red-500 to-pink-600 flex items-center justify-center mr-4 shadow-lg">
                            <i class="fas fa-exclamation-triangle text-white text-xl"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Upcoming Disposals</h2>
                            <p class="text-gray-600">Assets nearing end of useful life</p>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <?php if (empty($upcoming_disposals)): ?>
                            <div class="text-center py-6 text-gray-500">
                                <i class="fas fa-check-circle text-3xl mb-3 block opacity-50"></i>
                                No assets nearing disposal
                            </div>
                        <?php else: ?>
                            <?php foreach ($upcoming_disposals as $asset): ?>
                                <div class="p-4 border border-yellow-200 rounded-xl bg-yellow-50">
                                    <div class="flex justify-between items-start mb-2">
                                        <div>
                                            <p class="font-medium text-gray-800">
                                                <?php echo htmlspecialchars($asset['asset_name']); ?></p>
                                            <p class="text-sm text-gray-500"><?php echo $asset['asset_code']; ?></p>
                                        </div>
                                        <span class="px-3 py-1 bg-yellow-100 text-yellow-600 rounded-full text-xs font-medium">
                                            Year <?php echo $asset['disposal_year']; ?>
                                        </span>
                                    </div>
                                    <div class="text-sm text-gray-600">
                                        <div class="flex justify-between">
                                            <span>Category:</span>
                                            <span class="font-medium"><?php echo $asset['category_name']; ?></span>
                                        </div>
                                        <div class="flex justify-between mt-1">
                                            <span>Useful Life:</span>
                                            <span class="font-medium"><?php echo $asset['useful_life_years']; ?> years</span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="mt-6">
                        <button onclick="window.location.href='disposals.php'"
                            class="w-full py-3 bg-gradient-to-r from-yellow-500 to-orange-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium">
                            <i class="fas fa-trash-alt mr-2"></i> Manage Disposals
                        </button>
                    </div>
                </div>

                <!-- Asset Lifecycle -->
                <div class="card p-8">
                    <div class="flex items-center mb-6">
                        <div
                            class="w-10 h-10 rounded-lg bg-gradient-to-br from-indigo-100 to-indigo-300 flex items-center justify-center mr-3">
                            <i class="fas fa-sync-alt text-indigo-600"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-gray-800">Asset Lifecycle</h3>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-gray-600">Acquisition</span>
                            <span class="font-bold text-purple-600"><?php echo $stats['total_assets']; ?></span>
                        </div>
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-gray-600">Active Assets</span>
                            <span class="font-bold text-green-600"><?php echo $stats['active_assets']; ?></span>
                        </div>
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-gray-600">Under Depreciation</span>
                            <span class="font-bold text-blue-600">
                                <?php echo $stats['total_assets'] - ($stats['total_assets'] * 0.1); ?>
                                <!-- Example calculation -->
                            </span>
                        </div>
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-gray-600">Fully Depreciated</span>
                            <span class="font-bold text-yellow-600">
                                <?php echo $stats['total_assets'] * 0.1; ?> <!-- Example calculation -->
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Fixed Assets Process -->
        <div class="card p-8">
            <div class="flex items-center mb-8">
                <div
                    class="w-12 h-12 rounded-xl bg-gradient-to-br from-teal-500 to-cyan-600 flex items-center justify-center mr-4 shadow-lg">
                    <i class="fas fa-sitemap text-white text-xl"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Fixed Assets Process Flow</h2>
                    <p class="text-gray-600">End-to-end asset management workflow</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                <!-- Step 1: Acquisition -->
                <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-6 rounded-2xl border border-blue-200">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center mb-4 mx-auto">
                        <i class="fas fa-shopping-cart text-white text-2xl"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">1. Acquisition</h3>
                    <ul class="text-sm text-gray-600 space-y-2">
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Purchase
                            asset</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Capitalize
                            cost</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Generate
                            QR tag</li>
                    </ul>
                </div>

                <!-- Step 2: Depreciation -->
                <div class="bg-gradient-to-br from-purple-50 to-purple-100 p-6 rounded-2xl border border-purple-200">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-purple-500 to-purple-600 flex items-center justify-center mb-4 mx-auto">
                        <i class="fas fa-chart-line text-white text-2xl"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">2. Depreciation</h3>
                    <ul class="text-sm text-gray-600 space-y-2">
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Calculate
                            depreciation</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Post to GL
                        </li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Track NBV
                        </li>
                    </ul>
                </div>

                <!-- Step 3: Maintenance -->
                <div class="bg-gradient-to-br from-green-50 to-green-100 p-6 rounded-2xl border border-green-200">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-green-500 to-green-600 flex items-center justify-center mb-4 mx-auto">
                        <i class="fas fa-tools text-white text-2xl"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">3. Maintenance</h3>
                    <ul class="text-sm text-gray-600 space-y-2">
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Schedule
                            maintenance</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Record
                            repairs</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Track
                            costs</li>
                    </ul>
                </div>

                <!-- Step 4: Disposal -->
                <div class="bg-gradient-to-br from-red-50 to-red-100 p-6 rounded-2xl border border-red-200">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-red-500 to-red-600 flex items-center justify-center mb-4 mx-auto">
                        <i class="fas fa-trash-alt text-white text-2xl"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">4. Disposal</h3>
                    <ul class="text-sm text-gray-600 space-y-2">
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Calculate
                            gain/loss</li>
                        <li class="fas fa-check-circle text-green-500 mr-2"></i> Post disposal journal</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Update
                            register</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Chart Data for Depreciation
        const depreciationData = {
            labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            datasets: [{
                label: 'Monthly Depreciation (MWK)',
                data: [150000, 145000, 160000, 155000, 170000, 165000, 180000, 175000, 190000, 185000, 200000, 195000],
                borderColor: '#667eea',
                backgroundColor: 'rgba(102, 126, 234, 0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4
            }]
        };

        // Initialize Charts
        document.addEventListener('DOMContentLoaded', function () {
            // Depreciation Chart
            const depreciationCtx = document.getElementById('depreciationChart').getContext('2d');
            new Chart(depreciationCtx, {
                type: 'line',
                data: depreciationData,
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function (value) {
                                    return 'MWK ' + (value / 1000).toFixed(0) + 'K';
                                }
                            }
                        }
                    }
                }
            });
        });

        // Action Functions
        function viewAsset(assetId) {
            window.location.href = `view_asset.php?id=${assetId}`;
        }

        function editAsset(assetId) {
            window.location.href = `edit_asset.php?id=${assetId}`;
        }

        function printQR(assetId) {
            window.open(`generate_qr.php?id=${assetId}`, '_blank');
        }

        // Auto-refresh every 60 seconds
        setInterval(() => {
            console.log('Auto-refreshing asset data...');
            // In a real app, you would fetch updated data via AJAX
        }, 60000);

        // Keyboard shortcuts
        document.addEventListener('keydown', function (e) {
            if (e.ctrlKey || e.metaKey) {
                switch (e.key) {
                    case 'n':
                        e.preventDefault();
                        window.location.href = 'add_asset.php';
                        break;
                    case 'd':
                        e.preventDefault();
                        window.location.href = 'depreciation.php';
                        break;
                    case 'r':
                        e.preventDefault();
                        window.location.href = 'reports/asset_register_report.php';
                        break;
                    case 'q':
                        e.preventDefault();
                        window.location.href = 'categories.php';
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
$conn->close();
?>