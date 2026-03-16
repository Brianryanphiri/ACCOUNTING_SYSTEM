<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once 'includes/fixed_assets_functions.php';

$user_id = $_SESSION['user_id'];

// Get asset ID from URL
$asset_id = $_GET['id'] ?? 0;
if (!$asset_id) {
    header("Location: index.php");
    exit;
}

// Fetch asset details - FIXED SQL QUERY
$sql = "SELECT 
    a.*, 
    c.category_name, 
    c.category_code,
    c.depreciation_rate,
    d.department_name,
    v.vendor_name,
    v.contact_person,
    v.phone as vendor_phone,
    v.email as vendor_email,
    u.username as created_by_name  -- Changed from full_name to username
    FROM fixed_assets a
    LEFT JOIN asset_categories c ON a.category_id = c.id
    LEFT JOIN departments d ON a.department_id = d.id
    LEFT JOIN vendors_use v ON a.supplier_id = v.id
    LEFT JOIN users u ON a.created_by = u.id  -- Make sure users table has 'username' column
    WHERE a.id = ? AND a.user_id = ?";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("SQL Error: " . $conn->error);
}

$stmt->bind_param("ii", $asset_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error'] = "Asset not found or access denied";
    header("Location: index.php");
    exit;
}

$asset = $result->fetch_assoc();
$stmt->close();

// If users table doesn't have username or the join fails, provide a fallback
if (empty($asset['created_by_name'])) {
    $asset['created_by_name'] = "System";
}

$page_title = "View Asset - {$asset['asset_name']} - AccuFlow";

// Get depreciation schedule
$depreciation_schedule = FixedAssets::getDepreciationSchedule($asset_id);

// Calculate statistics
$net_book_value = $asset['purchase_cost'] - $asset['accumulated_depreciation'];
$depreciation_percentage = $asset['purchase_cost'] > 0 ?
    ($asset['accumulated_depreciation'] / $asset['purchase_cost']) * 100 : 0;

// Calculate remaining life
$purchase_date = new DateTime($asset['purchase_date']);
$today = new DateTime();
$years_used = $today->diff($purchase_date)->y;
$remaining_life_years = max(0, $asset['useful_life_years'] - $years_used);

// Get maintenance history
$maintenance_history = [];
$sql = "SELECT * FROM asset_maintenance 
        WHERE asset_id = ? 
        ORDER BY maintenance_date DESC 
        LIMIT 5";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $asset_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $maintenance_history[] = $row;
}
$stmt->close();

// Get transfer history
$transfer_history = [];
$sql = "SELECT * FROM asset_transfers 
        WHERE asset_id = ? 
        ORDER BY transfer_date DESC 
        LIMIT 5";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $asset_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $transfer_history[] = $row;
}
$stmt->close();

// Get audit log
$audit_log = [];
$sql = "SELECT l.*, u.username as user_name  -- Changed from full_name
        FROM asset_audit_log l
        LEFT JOIN users u ON l.user_id = u.id
        WHERE asset_id = ? 
        ORDER BY created_at DESC 
        LIMIT 10";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $asset_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $audit_log[] = $row;
}
$stmt->close();

// Get similar assets
$similar_assets = [];
$sql = "SELECT id, asset_name, asset_code, purchase_cost, accumulated_depreciation 
        FROM fixed_assets 
        WHERE category_id = ? AND id != ? AND user_id = ? 
        LIMIT 5";
$stmt = $conn->prepare($sql);
$stmt->bind_param("iii", $asset['category_id'], $asset_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $similar_assets[] = $row;
}
$stmt->close();

// Calculate next maintenance date (if maintenance history exists)
$next_maintenance_date = null;
if (!empty($maintenance_history)) {
    $last_maintenance = new DateTime($maintenance_history[0]['maintenance_date']);
    $next_maintenance_date = $last_maintenance->modify('+6 months')->format('Y-m-d');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?></title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- AOS Animation -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        :root {
            --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --secondary-gradient: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            --success-gradient: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            --warning-gradient: linear-gradient(135deg, #f59e0b 0%, #ef4444 100%);
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            /* Lighter background */
            color: #1f2937;
            /* Darker text for better contrast */
            min-height: 100vh;
            overflow-x: hidden;
        }

        .main-content-area {
            margin-left: 16rem;
            width: calc(100% - 16rem);
            transition: margin-left 0.3s ease;
        }

        .sidebar-wrapper.collapsed~.main-content-area {
            margin-left: 4rem;
            width: calc(100% - 4rem);
        }

        /* Glassmorphism Cards - Adjusted for light theme */
        .glass-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .glass-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 48px rgba(0, 0, 0, 0.15);
            border-color: rgba(102, 126, 234, 0.3);
        }

        /* Asset Status Indicators */
        .status-indicator {
            position: relative;
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 8px;
        }

        .status-indicator::before {
            content: '';
            position: absolute;
            width: 100%;
            height: 100%;
            border-radius: 50%;
            animation: pulse 2s infinite;
        }

        .status-active .status-indicator {
            background: #10b981;
        }

        .status-active .status-indicator::before {
            background: rgba(16, 185, 129, 0.5);
        }

        .status-disposed .status-indicator {
            background: #ef4444;
        }

        .status-disposed .status-indicator::before {
            background: rgba(239, 68, 68, 0.5);
        }

        .status-impaired .status-indicator {
            background: #f59e0b;
        }

        .status-impaired .status-indicator::before {
            background: rgba(245, 158, 11, 0.5);
        }

        @keyframes pulse {
            0% {
                transform: scale(1);
                opacity: 1;
            }

            100% {
                transform: scale(2);
                opacity: 0;
            }
        }

        /* Asset Timeline */
        .timeline {
            position: relative;
            padding: 20px 0;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 20px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, #667eea, #764ba2);
        }

        .timeline-item {
            position: relative;
            padding-left: 60px;
            margin-bottom: 30px;
        }

        .timeline-dot {
            position: absolute;
            left: 12px;
            top: 0;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: var(--primary-gradient);
            border: 3px solid #ffffff;
        }

        /* Value Meter */
        .value-meter {
            position: relative;
            height: 20px;
            background: rgba(0, 0, 0, 0.05);
            border-radius: 10px;
            overflow: hidden;
        }

        .value-meter-fill {
            position: absolute;
            height: 100%;
            border-radius: 10px;
            background: var(--primary-gradient);
            transition: width 1.5s ease-in-out;
        }

        /* Floating Elements */
        .floating-element {
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {

            0%,
            100% {
                transform: translateY(0px);
            }

            50% {
                transform: translateY(-10px);
            }
        }

        /* Tab Navigation */
        .tab-content {
            display: none;
            animation: fadeIn 0.5s ease;
        }

        .tab-content.active {
            display: block;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.05);
            border-radius: 10px;
        }

        ::-webkit-scrollbar-thumb {
            background: var(--primary-gradient);
            border-radius: 10px;
        }

        /* Action Buttons */
        .action-btn {
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .action-btn::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(102, 126, 234, 0.1);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }

        .action-btn:hover::before {
            width: 300px;
            height: 300px;
        }

        /* Asset Health Meter */
        .health-meter {
            position: relative;
            width: 150px;
            height: 150px;
        }

        .health-circle {
            transform: rotate(-90deg);
            transform-origin: 50% 50%;
        }

        /* View Mode Toggle */
        .view-mode-toggle {
            display: flex;
            background: rgba(0, 0, 0, 0.05);
            border-radius: 15px;
            padding: 5px;
        }

        .view-mode-btn {
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            color: #4b5563;
        }

        .view-mode-btn.active {
            background: var(--primary-gradient);
            color: white;
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }

        /* Asset Comparison Cards */
        .comparison-card {
            position: relative;
            background: white;
            border-radius: 15px;
            padding: 20px;
            transition: all 0.3s ease;
            border: 1px solid #e5e7eb;
            text-decoration: none;
            display: block;
        }

        .comparison-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            border-color: #667eea;
        }

        /* Status Badges */
        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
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

        /* Text Colors for Light Theme */
        .text-primary {
            color: #1f2937;
        }

        .text-secondary {
            color: #4b5563;
        }

        .text-muted {
            color: #6b7280;
        }

        .text-gradient {
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
    </style>
</head>

<body onload="AOS.init()">
    <?php include '../../../includes/sidebar.php'; ?>

    <!-- Main Content Area -->
    <div class="main-content-area p-6">
        <!-- Header Section -->
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-6">
            <div class="flex-1" data-aos="fade-right">
                <div class="flex items-center mb-4">
                    <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-purple-500 to-indigo-600 
                                flex items-center justify-center mr-4 shadow-2xl floating-element">
                        <i class="fas fa-cube text-white text-2xl"></i>
                    </div>
                    <div>
                        <h1 class="text-4xl font-bold text-gradient">
                            <?php echo htmlspecialchars($asset['asset_name']); ?>
                        </h1>
                        <div class="flex items-center space-x-4 mt-2">
                            <span class="status-badge <?php echo "status-{$asset['status']}"; ?>">
                                <span class="status-indicator"></span>
                                <?php echo ucfirst($asset['status']); ?>
                            </span>
                            <span class="text-sm text-gray-600">
                                <i class="fas fa-qrcode mr-1"></i>
                                <?php echo htmlspecialchars($asset['asset_code']); ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex space-x-3" data-aos="fade-left">
                <button onclick="printAssetReport()" class="action-btn px-4 py-2 rounded-xl bg-gradient-to-r from-blue-500 to-indigo-600 
                               text-white hover:opacity-90 transition-all duration-300">
                    <i class="fas fa-print mr-2"></i> Print
                </button>
                <button onclick="editAsset(<?php echo $asset_id; ?>)" class="action-btn px-4 py-2 rounded-xl bg-gradient-to-r from-yellow-500 to-orange-600 
                               text-white hover:opacity-90 transition-all duration-300">
                    <i class="fas fa-edit mr-2"></i> Edit
                </button>
                <a href="index.php" class="action-btn px-4 py-2 rounded-xl border-2 border-gray-300 text-gray-700 
                          hover:bg-gray-50 transition-all duration-300 flex items-center">
                    <i class="fas fa-arrow-left mr-2"></i> Back
                </a>
            </div>
        </div>

        <!-- View Mode Toggle -->
        <div class="mb-8" data-aos="fade-up">
            <div class="view-mode-toggle inline-flex">
                <button onclick="switchView('overview')" class="view-mode-btn active" id="view-overview">
                    <i class="fas fa-eye mr-2"></i> Overview
                </button>
                <button onclick="switchView('financial')" class="view-mode-btn" id="view-financial">
                    <i class="fas fa-chart-line mr-2"></i> Financial
                </button>
                <button onclick="switchView('timeline')" class="view-mode-btn" id="view-timeline">
                    <i class="fas fa-history mr-2"></i> Timeline
                </button>
                <button onclick="switchView('documents')" class="view-mode-btn" id="view-documents">
                    <i class="fas fa-file-alt mr-2"></i> Documents
                </button>
            </div>
        </div>

        <!-- Overview View -->
        <div id="overview-view" class="tab-content active">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Asset Information Card -->
                <div class="lg:col-span-2">
                    <div class="glass-card p-8" data-aos="zoom-in">
                        <div class="flex items-center mb-6">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 
                                        flex items-center justify-center mr-4">
                                <i class="fas fa-info-circle text-white text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-primary">Asset Information</h2>
                                <p class="text-secondary">Complete asset specifications and details</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="space-y-4">
                                <div class="flex justify-between items-center p-4 rounded-xl bg-gray-50">
                                    <span class="text-secondary">Asset Code</span>
                                    <span class="font-mono font-bold text-blue-600">
                                        <?php echo htmlspecialchars($asset['asset_code']); ?>
                                    </span>
                                </div>
                                <div class="flex justify-between items-center p-4 rounded-xl bg-gray-50">
                                    <span class="text-secondary">Category</span>
                                    <span class="font-semibold text-purple-600">
                                        <?php echo htmlspecialchars($asset['category_name']); ?>
                                    </span>
                                </div>
                                <div class="flex justify-between items-center p-4 rounded-xl bg-gray-50">
                                    <span class="text-secondary">Serial Number</span>
                                    <span class="font-mono text-green-600">
                                        <?php echo htmlspecialchars($asset['serial_number'] ?: 'N/A'); ?>
                                    </span>
                                </div>
                                <div class="flex justify-between items-center p-4 rounded-xl bg-gray-50">
                                    <span class="text-secondary">Purchase Date</span>
                                    <span class="font-semibold text-indigo-600">
                                        <?php echo date('M d, Y', strtotime($asset['purchase_date'])); ?>
                                    </span>
                                </div>
                            </div>

                            <div class="space-y-4">
                                <div class="flex justify-between items-center p-4 rounded-xl bg-gray-50">
                                    <span class="text-secondary">Location</span>
                                    <span class="font-semibold text-yellow-600">
                                        <?php echo htmlspecialchars($asset['location'] ?: 'Not specified'); ?>
                                    </span>
                                </div>
                                <div class="flex justify-between items-center p-4 rounded-xl bg-gray-50">
                                    <span class="text-secondary">Department</span>
                                    <span class="font-semibold text-pink-600">
                                        <?php echo htmlspecialchars($asset['department_name'] ?: 'Not assigned'); ?>
                                    </span>
                                </div>
                                <div class="flex justify-between items-center p-4 rounded-xl bg-gray-50">
                                    <span class="text-secondary">Custodian</span>
                                    <span class="font-semibold text-cyan-600">
                                        <?php echo htmlspecialchars($asset['custodian'] ?: 'Not assigned'); ?>
                                    </span>
                                </div>
                                <div class="flex justify-between items-center p-4 rounded-xl bg-gray-50">
                                    <span class="text-secondary">Supplier</span>
                                    <span class="font-semibold text-teal-600">
                                        <?php echo htmlspecialchars($asset['vendor_name'] ?: 'Not specified'); ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Notes Section -->
                        <?php if (!empty($asset['notes'])): ?>
                            <div class="mt-6 p-4 bg-blue-50 border border-blue-200 rounded-xl">
                                <h4 class="font-bold text-primary mb-2">Notes</h4>
                                <p class="text-secondary"><?php echo nl2br(htmlspecialchars($asset['notes'])); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- QR Code & Quick Stats -->
                <div>
                    <div class="glass-card p-8 mb-6" data-aos="zoom-in" data-aos-delay="100">
                        <div class="text-center">
                            <div
                                class="w-48 h-48 bg-gray-100 rounded-xl flex items-center justify-center mx-auto mb-4 border-2 border-gray-300">
                                <div class="text-center">
                                    <i class="fas fa-qrcode text-gray-600 text-8xl"></i>
                                    <div class="mt-2 text-sm text-gray-600 font-mono">
                                        <?php echo $asset['asset_code']; ?>
                                    </div>
                                </div>
                            </div>
                            <button onclick="downloadQR()" class="w-full py-3 bg-gradient-to-r from-purple-500 to-indigo-600 
                                           text-white rounded-xl mb-3 hover:opacity-90 transition-all duration-300">
                                <i class="fas fa-download mr-2"></i> Download QR
                            </button>
                            <button onclick="printQR()" class="w-full py-3 bg-gradient-to-r from-blue-500 to-cyan-600 
                                           text-white rounded-xl hover:opacity-90 transition-all duration-300">
                                <i class="fas fa-print mr-2"></i> Print QR Label
                            </button>
                        </div>
                    </div>

                    <!-- Quick Stats -->
                    <div class="glass-card p-6" data-aos="zoom-in" data-aos-delay="200">
                        <h3 class="font-bold text-primary mb-4">Quick Stats</h3>
                        <div class="space-y-3">
                            <div class="flex justify-between items-center">
                                <span class="text-secondary">Useful Life</span>
                                <span class="font-bold text-primary"><?php echo $asset['useful_life_years']; ?>
                                    years</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-secondary">Depreciation Method</span>
                                <span class="font-bold text-primary">
                                    <?php echo ucwords(str_replace('_', ' ', $asset['depreciation_method'])); ?>
                                </span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-secondary">Created By</span>
                                <span class="font-bold text-primary"><?php echo $asset['created_by_name']; ?></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-secondary">Created On</span>
                                <span class="font-bold text-primary">
                                    <?php echo date('M d, Y', strtotime($asset['created_at'])); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Asset Health & Value Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <!-- Asset Health Meter -->
                <div class="glass-card p-8" data-aos="fade-up" data-aos-delay="200">
                    <div class="flex items-center mb-6">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-500 to-teal-600 
                                    flex items-center justify-center mr-3">
                            <i class="fas fa-heartbeat text-white"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-primary">Asset Health</h3>
                            <p class="text-sm text-secondary">Current condition status</p>
                        </div>
                    </div>

                    <div class="text-center">
                        <div class="health-meter mx-auto mb-4">
                            <svg width="150" height="150" viewBox="0 0 150 150">
                                <circle cx="75" cy="75" r="65" fill="none" stroke="#e5e7eb" stroke-width="15" />
                                <circle cx="75" cy="75" r="65" fill="none" stroke="url(#health-gradient)"
                                    stroke-width="15" stroke-linecap="round" stroke-dasharray="408"
                                    stroke-dashoffset="<?php echo 408 * (1 - ($remaining_life_years / $asset['useful_life_years'])); ?>"
                                    class="health-circle" />
                                <defs>
                                    <linearGradient id="health-gradient" x1="0%" y1="0%" x2="100%" y2="100%">
                                        <stop offset="0%" stop-color="#10b981" />
                                        <stop offset="100%" stop-color="#ef4444" />
                                    </linearGradient>
                                </defs>
                            </svg>
                            <div class="absolute top-1/2 left-1/2 transform -translate-x-1/2 -translate-y-1/2">
                                <div class="text-3xl font-bold text-primary">
                                    <?php echo number_format(($remaining_life_years / $asset['useful_life_years']) * 100, 0); ?>%
                                </div>
                                <div class="text-sm text-secondary">Health Score</div>
                            </div>
                        </div>
                        <p class="text-secondary text-sm">
                            Remaining life: <?php echo $remaining_life_years; ?> years
                        </p>
                    </div>
                </div>

                <!-- Value Progression -->
                <div class="glass-card p-8" data-aos="fade-up" data-aos-delay="300">
                    <div class="flex items-center mb-6">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-blue-500 to-indigo-600 
                                    flex items-center justify-center mr-3">
                            <i class="fas fa-chart-line text-white"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-primary">Value Progression</h3>
                            <p class="text-sm text-secondary">Cost to NBV over time</p>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between text-sm text-secondary mb-1">
                                <span>Original Cost</span>
                                <span class="font-bold">MWK
                                    <?php echo number_format($asset['purchase_cost'], 2); ?></span>
                            </div>
                            <div class="value-meter">
                                <div class="value-meter-fill" style="width: 100%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between text-sm text-secondary mb-1">
                                <span>Accumulated Depreciation</span>
                                <span class="font-bold">MWK
                                    <?php echo number_format($asset['accumulated_depreciation'], 2); ?></span>
                            </div>
                            <div class="value-meter">
                                <div class="value-meter-fill"
                                    style="width: <?php echo min(100, $depreciation_percentage); ?>%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between text-sm text-secondary mb-1">
                                <span>Net Book Value</span>
                                <span class="font-bold text-green-600">
                                    MWK <?php echo number_format($net_book_value, 2); ?>
                                </span>
                            </div>
                            <div class="value-meter">
                                <div class="value-meter-fill"
                                    style="width: <?php echo ($asset['purchase_cost'] - $asset['salvage_value']) > 0 ?
                                        (($net_book_value - $asset['salvage_value']) / ($asset['purchase_cost'] - $asset['salvage_value'])) * 100 : 0; ?>%">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Warranty & Insurance -->
                <div class="glass-card p-8" data-aos="fade-up" data-aos-delay="400">
                    <div class="flex items-center mb-6">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-yellow-500 to-orange-600 
                                    flex items-center justify-center mr-3">
                            <i class="fas fa-shield-alt text-white"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-primary">Protection Status</h3>
                            <p class="text-sm text-secondary">Warranty & insurance details</p>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <?php if ($asset['warranty_end_date'] && $asset['warranty_end_date'] != '0000-00-00'): ?>
                            <?php
                            $warranty_end = new DateTime($asset['warranty_end_date']);
                            $today = new DateTime();
                            $warranty_days = $today->diff($warranty_end)->days;
                            $warranty_status = $warranty_end > $today ? 'active' : 'expired';
                            ?>
                            <div class="p-4 rounded-xl bg-blue-50 border border-blue-200">
                                <div class="flex items-center justify-between mb-2">
                                    <span class="text-primary">Warranty</span>
                                    <span
                                        class="px-2 py-1 rounded text-xs font-medium 
                                           <?php echo $warranty_status == 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                        <?php echo ucfirst($warranty_status); ?>
                                    </span>
                                </div>
                                <div class="text-sm text-secondary">
                                    Expires: <?php echo date('M d, Y', strtotime($asset['warranty_end_date'])); ?>
                                </div>
                                <?php if ($warranty_status == 'active'): ?>
                                    <div class="text-xs text-green-600 mt-1">
                                        <i class="fas fa-clock mr-1"></i>
                                        <?php echo $warranty_days; ?> days remaining
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($asset['insurance_policy'])): ?>
                            <div class="p-4 rounded-xl bg-blue-50 border border-blue-200">
                                <div class="mb-2">
                                    <div class="text-primary text-sm">Insurance Policy</div>
                                    <div class="font-mono text-blue-600">
                                        <?php echo htmlspecialchars($asset['insurance_policy']); ?></div>
                                </div>
                                <?php if ($asset['insurance_expiry'] && $asset['insurance_expiry'] != '0000-00-00'): ?>
                                    <div class="text-sm text-secondary">
                                        Expires: <?php echo date('M d, Y', strtotime($asset['insurance_expiry'])); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($next_maintenance_date): ?>
                            <div class="p-4 rounded-xl bg-yellow-50 border border-yellow-200">
                                <div class="flex items-center justify-between mb-2">
                                    <span class="text-primary">Next Maintenance</span>
                                    <span class="px-2 py-1 rounded text-xs font-medium bg-yellow-100 text-yellow-800">
                                        Due Soon
                                    </span>
                                </div>
                                <div class="text-sm text-secondary">
                                    Scheduled: <?php echo date('M d, Y', strtotime($next_maintenance_date)); ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Financial View -->
        <div id="financial-view" class="tab-content">
            <div class="glass-card p-8 mb-8" data-aos="fade-up">
                <div class="flex items-center mb-6">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-teal-600 
                                flex items-center justify-center mr-4">
                        <i class="fas fa-money-bill-wave text-white text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-primary">Financial Details</h2>
                        <p class="text-secondary">Complete financial information and depreciation</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="p-6 rounded-xl bg-gradient-to-br from-purple-50 to-purple-100 border border-purple-200">
                        <p class="text-sm text-secondary mb-2">Purchase Cost</p>
                        <p class="text-2xl font-bold text-primary">
                            MWK <?php echo number_format($asset['purchase_cost'], 2); ?>
                        </p>
                    </div>
                    <div class="p-6 rounded-xl bg-gradient-to-br from-blue-50 to-blue-100 border border-blue-200">
                        <p class="text-sm text-secondary mb-2">Salvage Value</p>
                        <p class="text-2xl font-bold text-primary">
                            MWK <?php echo number_format($asset['salvage_value'], 2); ?>
                        </p>
                    </div>
                    <div class="p-6 rounded-xl bg-gradient-to-br from-yellow-50 to-yellow-100 border border-yellow-200">
                        <p class="text-sm text-secondary mb-2">Accumulated Depreciation</p>
                        <p class="text-2xl font-bold text-primary">
                            MWK <?php echo number_format($asset['accumulated_depreciation'], 2); ?>
                        </p>
                    </div>
                    <div class="p-6 rounded-xl bg-gradient-to-br from-green-50 to-green-100 border border-green-200">
                        <p class="text-sm text-secondary mb-2">Net Book Value</p>
                        <p class="text-2xl font-bold text-primary">
                            MWK <?php echo number_format($net_book_value, 2); ?>
                        </p>
                    </div>
                </div>

                <!-- Depreciation Schedule -->
                <div class="mb-8">
                    <h3 class="text-xl font-bold text-primary mb-4">Depreciation Schedule</h3>
                    <?php if (!empty($depreciation_schedule)): ?>
                        <div class="overflow-x-auto rounded-xl border border-gray-200">
                            <table class="w-full">
                                <thead>
                                    <tr class="bg-gray-50">
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-secondary uppercase">
                                            Period</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-secondary uppercase">
                                            Depreciation</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-secondary uppercase">
                                            Accumulated</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-secondary uppercase">Book
                                            Value</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-secondary uppercase">
                                            Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    <?php foreach ($depreciation_schedule as $entry): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 text-primary">
                                                <?php echo date('M Y', strtotime($entry['period_date'])); ?>
                                            </td>
                                            <td class="px-6 py-4 text-blue-600 font-medium">
                                                MWK <?php echo number_format($entry['depreciation_amount'], 2); ?>
                                            </td>
                                            <td class="px-6 py-4 text-yellow-600 font-medium">
                                                MWK <?php echo number_format($entry['accumulated_depreciation'], 2); ?>
                                            </td>
                                            <td class="px-6 py-4 text-green-600 font-medium">
                                                MWK <?php echo number_format($entry['book_value_after'], 2); ?>
                                            </td>
                                            <td class="px-6 py-4">
                                                <span
                                                    class="px-2 py-1 rounded text-xs font-medium 
                                                       <?php echo $entry['is_posted'] ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'; ?>">
                                                    <?php echo $entry['is_posted'] ? 'Posted' : 'Pending'; ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-8 text-gray-500">
                            <i class="fas fa-chart-line text-4xl mb-3 block opacity-50"></i>
                            <p>No depreciation schedule available.</p>
                            <p class="text-sm">Schedule will be generated automatically.</p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Depreciation Chart -->
                <div class="h-64">
                    <canvas id="depreciationChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Timeline View -->
        <div id="timeline-view" class="tab-content">
            <div class="glass-card p-8" data-aos="fade-up">
                <div class="flex items-center mb-6">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-orange-500 to-red-600 
                                flex items-center justify-center mr-4">
                        <i class="fas fa-history text-white text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-primary">Asset Timeline</h2>
                        <p class="text-secondary">Complete history and activity log</p>
                    </div>
                </div>

                <div class="timeline">
                    <!-- Purchase Event -->
                    <div class="timeline-item">
                        <div class="timeline-dot"></div>
                        <div class="glass-card p-6">
                            <div class="flex items-center justify-between mb-2">
                                <h4 class="font-bold text-primary">Asset Acquired</h4>
                                <span class="text-sm text-gray-500">
                                    <?php echo date('M d, Y', strtotime($asset['purchase_date'])); ?>
                                </span>
                            </div>
                            <p class="text-secondary">
                                Asset purchased from <?php echo htmlspecialchars($asset['vendor_name'] ?: 'Unknown'); ?>
                                for MWK <?php echo number_format($asset['purchase_cost'], 2); ?>
                            </p>
                            <div class="mt-2 text-sm text-gray-500">
                                <i class="fas fa-user mr-1"></i>
                                <?php echo htmlspecialchars($asset['created_by_name']); ?>
                            </div>
                        </div>
                    </div>

                    <!-- Depreciation Events -->
                    <?php if (!empty($depreciation_schedule)): ?>
                        <?php
                        $posted_entries = array_filter($depreciation_schedule, function ($entry) {
                            return $entry['is_posted'];
                        });
                        $recent_entries = array_slice($posted_entries, 0, 3);
                        ?>
                        <?php foreach ($recent_entries as $entry): ?>
                            <div class="timeline-item">
                                <div class="timeline-dot"></div>
                                <div class="glass-card p-6">
                                    <div class="flex items-center justify-between mb-2">
                                        <h4 class="font-bold text-primary">Depreciation Posted</h4>
                                        <span class="text-sm text-gray-500">
                                            <?php echo date('M Y', strtotime($entry['period_date'])); ?>
                                        </span>
                                    </div>
                                    <p class="text-secondary">
                                        Monthly depreciation of MWK
                                        <?php echo number_format($entry['depreciation_amount'], 2); ?>
                                        posted to general ledger
                                    </p>
                                    <div class="mt-2 text-sm text-gray-500">
                                        Book Value: MWK <?php echo number_format($entry['book_value_after'], 2); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <!-- Maintenance Events -->
                    <?php if (!empty($maintenance_history)): ?>
                        <?php foreach ($maintenance_history as $maintenance): ?>
                            <div class="timeline-item">
                                <div class="timeline-dot"></div>
                                <div class="glass-card p-6">
                                    <div class="flex items-center justify-between mb-2">
                                        <h4 class="font-bold text-primary">Maintenance Performed</h4>
                                        <span class="text-sm text-gray-500">
                                            <?php echo date('M d, Y', strtotime($maintenance['maintenance_date'])); ?>
                                        </span>
                                    </div>
                                    <p class="text-secondary">
                                        <?php echo htmlspecialchars($maintenance['description']); ?>
                                    </p>
                                    <div class="mt-2 text-sm text-gray-500">
                                        <i class="fas fa-dollar-sign mr-1"></i>
                                        Cost: MWK <?php echo number_format($maintenance['cost'], 2); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="timeline-item">
                            <div class="timeline-dot"></div>
                            <div class="glass-card p-6">
                                <div class="text-center text-gray-500 py-4">
                                    <i class="fas fa-tools text-2xl mb-2 block opacity-50"></i>
                                    <p>No maintenance records yet</p>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Documents View -->
        <div id="documents-view" class="tab-content">
            <div class="glass-card p-8" data-aos="fade-up">
                <div class="flex items-center mb-6">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-teal-500 to-cyan-600 
                                flex items-center justify-center mr-4">
                        <i class="fas fa-file-alt text-white text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-primary">Asset Documents</h2>
                        <p class="text-secondary">Uploaded documents and related files</p>
                    </div>
                </div>

                <div class="text-center py-12 text-gray-500">
                    <i class="fas fa-folder-open text-6xl mb-4 block opacity-50"></i>
                    <h3 class="text-xl font-medium mb-2">No documents uploaded yet</h3>
                    <p class="mb-6">Upload invoices, manuals, or other asset-related documents</p>
                    <button onclick="uploadDocument()" class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 
                                   text-white rounded-xl hover:opacity-90 transition-all duration-300">
                        <i class="fas fa-upload mr-2"></i> Upload Document
                    </button>
                </div>
            </div>
        </div>

        <!-- Similar Assets -->
        <?php if (!empty($similar_assets)): ?>
            <div class="mb-8" data-aos="fade-up">
                <h2 class="text-2xl font-bold text-primary mb-6">Similar Assets</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                    <?php foreach ($similar_assets as $similar): ?>
                        <a href="view_asset.php?id=<?php echo $similar['id']; ?>" class="comparison-card">
                            <div class="text-center mb-4">
                                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-100 to-purple-100 
                                            flex items-center justify-center mx-auto mb-3 border border-blue-200">
                                    <i class="fas fa-cube text-blue-500"></i>
                                </div>
                                <h4 class="font-bold text-primary text-sm truncate">
                                    <?php echo htmlspecialchars($similar['asset_name']); ?>
                                </h4>
                                <p class="text-xs text-gray-500"><?php echo $similar['asset_code']; ?></p>
                            </div>
                            <div class="text-center">
                                <div class="text-green-600 text-sm font-bold">
                                    MWK
                                    <?php echo number_format($similar['purchase_cost'] - $similar['accumulated_depreciation'], 2); ?>
                                </div>
                                <div class="text-xs text-gray-500">Current NBV</div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Quick Actions Footer -->
        <div class="glass-card p-6" data-aos="fade-up">
            <div class="flex flex-wrap gap-4 justify-center">
                <button onclick="runMaintenance(<?php echo $asset_id; ?>)" class="px-6 py-3 bg-gradient-to-r from-yellow-500 to-orange-600 
                               text-white rounded-xl hover:opacity-90 transition-all duration-300">
                    <i class="fas fa-tools mr-2"></i> Record Maintenance
                </button>
                <button onclick="transferAsset(<?php echo $asset_id; ?>)" class="px-6 py-3 bg-gradient-to-r from-green-500 to-teal-600 
                               text-white rounded-xl hover:opacity-90 transition-all duration-300">
                    <i class="fas fa-exchange-alt mr-2"></i> Transfer Asset
                </button>
                <button onclick="disposeAsset(<?php echo $asset_id; ?>)" class="px-6 py-3 bg-gradient-to-r from-red-500 to-pink-600 
                               text-white rounded-xl hover:opacity-90 transition-all duration-300">
                    <i class="fas fa-trash-alt mr-2"></i> Dispose Asset
                </button>
                <button onclick="downloadAssetReport(<?php echo $asset_id; ?>)" class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 
                               text-white rounded-xl hover:opacity-90 transition-all duration-300">
                    <i class="fas fa-file-pdf mr-2"></i> Download Report
                </button>
                <a href="edit_asset.php?id=<?php echo $asset_id; ?>" class="px-6 py-3 border-2 border-purple-500 text-purple-600 
                          hover:bg-purple-50 rounded-xl transition-all duration-300">
                    <i class="fas fa-edit mr-2"></i> Edit Asset
                </a>
            </div>
        </div>
    </div>

    <script>
        // Initialize AOS
        AOS.init({
            duration: 1000,
            once: true,
            offset: 100
        });

        // View Mode Switching
        function switchView(viewMode) {
            // Hide all views
            document.querySelectorAll('.tab-content').forEach(el => {
                el.classList.remove('active');
            });

            // Remove active from all buttons
            document.querySelectorAll('.view-mode-btn').forEach(btn => {
                btn.classList.remove('active');
            });

            // Show selected view
            document.getElementById(`${viewMode}-view`).classList.add('active');
            document.getElementById(`view-${viewMode}`).classList.add('active');

            // Initialize specific view components
            if (viewMode === 'financial') {
                initDepreciationChart();
            }
        }

        // Depreciation Chart
        function initDepreciationChart() {
            const ctx = document.getElementById('depreciationChart');
            if (!ctx) return;

            // Sample data - in production, fetch from PHP
            const labels = <?php echo json_encode(array_map(function ($entry) {
                return date('M Y', strtotime($entry['period_date']));
            }, $depreciation_schedule)); ?>;

            const depreciation = <?php echo json_encode(array_column($depreciation_schedule, 'depreciation_amount')); ?>;
            const bookValues = <?php echo json_encode(array_column($depreciation_schedule, 'book_value_after')); ?>;

            new Chart(ctx.getContext('2d'), {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Depreciation Amount',
                            data: depreciation,
                            borderColor: '#667eea',
                            backgroundColor: 'rgba(102, 126, 234, 0.1)',
                            fill: true,
                            tension: 0.4,
                            borderWidth: 3
                        },
                        {
                            label: 'Book Value',
                            data: bookValues,
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16, 185, 129, 0.1)',
                            fill: true,
                            tension: 0.4,
                            borderWidth: 3
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            labels: {
                                color: '#4b5563',
                                font: {
                                    family: "'Poppins', sans-serif"
                                }
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(255, 255, 255, 0.95)',
                            titleColor: '#1f2937',
                            bodyColor: '#4b5563',
                            borderColor: '#e5e7eb',
                            borderWidth: 1,
                            callbacks: {
                                label: function (context) {
                                    return context.dataset.label + ': MWK ' + context.parsed.y.toFixed(2);
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { color: 'rgba(0, 0, 0, 0.05)' },
                            ticks: {
                                color: '#6b7280',
                                font: {
                                    family: "'Poppins', sans-serif"
                                }
                            }
                        },
                        y: {
                            grid: { color: 'rgba(0, 0, 0, 0.05)' },
                            ticks: {
                                color: '#6b7280',
                                callback: function (value) {
                                    return 'MWK ' + (value / 1000).toFixed(0) + 'K';
                                },
                                font: {
                                    family: "'Poppins', sans-serif"
                                }
                            }
                        }
                    }
                }
            });
        }

        // Action Functions
        function editAsset(assetId) {
            window.location.href = `edit_asset.php?id=${assetId}`;
        }

        function downloadQR() {
            // Implement QR download logic
            alert('QR code download functionality would be implemented here');
        }

        function printQR() {
            window.open(`print_qr.php?id=<?php echo $asset_id; ?>`, '_blank');
        }

        function uploadDocument() {
            alert('Document upload functionality would be implemented here');
        }

        function runMaintenance(assetId) {
            window.location.href = `maintenance.php?asset_id=${assetId}`;
        }

        function transferAsset(assetId) {
            window.location.href = `transfer.php?asset_id=${assetId}`;
        }

        function disposeAsset(assetId) {
            if (confirm('Are you sure you want to dispose this asset?')) {
                window.location.href = `dispose.php?id=${assetId}`;
            }
        }

        function downloadAssetReport(assetId) {
            window.open(`reports/asset_report.php?id=${assetId}`, '_blank');
        }

        function printAssetReport() {
            window.print();
        }

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function () {
            // Add hover effects to action buttons
            const actionBtns = document.querySelectorAll('.action-btn');
            actionBtns.forEach(btn => {
                btn.addEventListener('mouseenter', function () {
                    this.style.transform = 'translateY(-2px)';
                });
                btn.addEventListener('mouseleave', function () {
                    this.style.transform = 'translateY(0)';
                });
            });

            // Animate value meters
            const meters = document.querySelectorAll('.value-meter-fill');
            meters.forEach(meter => {
                const width = meter.style.width;
                meter.style.width = '0';
                setTimeout(() => {
                    meter.style.width = width;
                }, 300);
            });
        });

        // Keyboard shortcuts
        document.addEventListener('keydown', function (e) {
            if (e.ctrlKey || e.metaKey) {
                switch (e.key) {
                    case 'e':
                        e.preventDefault();
                        editAsset(<?php echo $asset_id; ?>);
                        break;
                    case 'p':
                        e.preventDefault();
                        printAssetReport();
                        break;
                    case 'd':
                        e.preventDefault();
                        downloadAssetReport(<?php echo $asset_id; ?>);
                        break;
                    case '1':
                        e.preventDefault();
                        switchView('overview');
                        break;
                    case '2':
                        e.preventDefault();
                        switchView('financial');
                        break;
                    case '3':
                        e.preventDefault();
                        switchView('timeline');
                        break;
                    case '4':
                        e.preventDefault();
                        switchView('documents');
                        break;
                }
            }
        });
    </script>

</body>

</html>
<?php
$conn->close();
?>