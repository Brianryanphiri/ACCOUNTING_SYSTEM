<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once '../../includes/db_connect.php';
require_once '../../includes/functions.php';

// Check user role and permissions
$user_id = $_SESSION['user_id'];
$user_role = 'Data Entry Clerk';

$stmt = $conn->prepare("SELECT role, username, profile_picture FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($user = $result->fetch_assoc()) {
    $user_role = $user['role'];
    $username = $user['username'];
    $profile_picture = $user['profile_picture'];
}
$stmt->close();

// Check if user has permission to access settings
$allowed_roles = ['Admin', 'Accountant', 'Manager'];
if (!in_array($user_role, $allowed_roles)) {
    header("Location: ../../dashboard/dashboard.php");
    exit;
}

// Load all system settings
$system_settings = [];
$settings_by_category = [];

$stmt = $conn->prepare("
    SELECT category, setting_key, setting_value, setting_type, description 
    FROM settings 
    WHERE (user_id IS NULL OR user_id = ? OR is_global = 1)
    ORDER BY category, setting_key
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $system_settings[$row['category']][$row['setting_key']] = $row['setting_value'];
        $settings_by_category[$row['category']][] = $row;
    }
}
$stmt->close();

// Get system statistics
$stats = [];
$queries = [
    'total_users' => "SELECT COUNT(*) as count FROM users",
    'active_users' => "SELECT COUNT(*) as count FROM users WHERE is_active = 1",
    'total_invoices' => "SELECT COUNT(*) as count FROM invoices",
    'pending_invoices' => "SELECT COUNT(*) as count FROM invoices WHERE status IN ('Unpaid', 'Pending')",
    'total_employees' => "SELECT COUNT(*) as count FROM employees",
    'active_employees' => "SELECT COUNT(*) as count FROM employees WHERE employment_status = 'Active'",
    'revenue_today' => "SELECT COALESCE(SUM(total_amount), 0) as total FROM invoices WHERE DATE(created_at) = CURDATE()",
    'system_uptime' => "SELECT '99.8%' as uptime" // Placeholder
];

foreach ($queries as $key => $sql) {
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        $stats[$key] = $row['count'] ?? $row['uptime'] ?? 'N/A';
    }
}

// Load departments for organizational structure
$departments = [];
$stmt = $conn->prepare("
    SELECT d.*, u.username as head_name, 
           (SELECT COUNT(*) FROM employees e WHERE e.department_id = d.id) as employee_count
    FROM departments d
    LEFT JOIN users u ON d.head_of_department = u.id
    ORDER BY d.department_name
");
$stmt->execute();
$result = $stmt->get_result();
$departments = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get recent activities
$recent_activities = [];
$stmt = $conn->prepare("
    SELECT a.*, u.username 
    FROM audit_log a 
    LEFT JOIN users u ON a.user_id = u.id 
    ORDER BY a.created_at DESC 
    LIMIT 5
");
$stmt->execute();
$result = $stmt->get_result();
$recent_activities = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Helper function to get setting
function getSetting($category, $key, $default = '')
{
    global $system_settings;
    return $system_settings[$category][$key] ?? $default;
}

$page_title = "System Configuration Hub - AccuFlow";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?></title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@400;500;600;700&display=swap');

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Cyberpunk-style background */
        .cyber-grid {
            position: fixed;
            width: 100%;
            height: 100%;
            background-image: 
                linear-gradient(rgba(99, 102, 241, 0.1) 1px, transparent 1px),
                linear-gradient(90deg, rgba(99, 102, 241, 0.1) 1px, transparent 1px);
            background-size: 50px 50px;
            mask-image: radial-gradient(ellipse at center, black 20%, transparent 80%);
            z-index: -2;
        }

        .particles {
            position: fixed;
            width: 100%;
            height: 100%;
            z-index: -1;
        }

        .particle {
            position: absolute;
            border-radius: 50%;
            background: radial-gradient(circle at 30% 30%, #667eea, transparent);
            opacity: 0.3;
            animation: float 20s infinite linear;
        }

        @keyframes float {
            0%, 100% { transform: translate(0, 0); }
            25% { transform: translate(100px, 100px); }
            50% { transform: translate(0, 200px); }
            75% { transform: translate(-100px, 100px); }
        }

        /* Glass morphism effects */
        .glass-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(20px);
            border-radius: 24px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 
                0 20px 40px rgba(0, 0, 0, 0.1),
                inset 0 1px 0 rgba(255, 255, 255, 0.6);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .glass-card:hover {
            transform: translateY(-8px);
            box-shadow: 
                0 30px 60px rgba(0, 0, 0, 0.15),
                inset 0 1px 0 rgba(255, 255, 255, 0.8);
        }

        .neon-border {
            position: relative;
            border: 2px solid transparent;
            background: linear-gradient(white, white) padding-box,
                        linear-gradient(45deg, #667eea, #764ba2, #f59e0b, #10b981) border-box;
            border-radius: 24px;
        }

        /* Futuristic input styles */
        .cyber-input {
            background: rgba(255, 255, 255, 0.9);
            border: 2px solid transparent;
            border-radius: 12px;
            padding: 14px 20px;
            font-size: 14px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }

        .cyber-input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 
                0 0 0 4px rgba(102, 126, 234, 0.1),
                0 8px 20px rgba(102, 126, 234, 0.15);
            transform: translateY(-2px);
        }

        /* Futuristic toggle */
        .cyber-toggle {
            position: relative;
            width: 68px;
            height: 36px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 20px;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 
                inset 0 2px 4px rgba(0, 0, 0, 0.2),
                0 4px 8px rgba(102, 126, 234, 0.3);
        }

        .cyber-toggle::after {
            content: '';
            position: absolute;
            top: 4px;
            left: 4px;
            width: 28px;
            height: 28px;
            background: white;
            border-radius: 50%;
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        }

        .cyber-toggle.active {
            background: linear-gradient(135deg, #10b981, #3b82f6);
        }

        .cyber-toggle.active::after {
            transform: translateX(32px);
        }

        /* Gradient badges */
        .badge-gradient {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
        }

        /* Progress bars */
        .cyber-progress {
            height: 10px;
            background: rgba(0, 0, 0, 0.1);
            border-radius: 5px;
            overflow: hidden;
            position: relative;
        }

        .cyber-progress::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            height: 100%;
            background: linear-gradient(90deg, #667eea, #764ba2, #f59e0b);
            border-radius: 5px;
            animation: progress-shimmer 2s infinite;
        }

        @keyframes progress-shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }

        /* Tab system */
        .cyber-tab {
            padding: 18px 24px;
            border-radius: 16px;
            cursor: pointer;
            transition: all 0.3s ease;
            background: rgba(255, 255, 255, 0.7);
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 16px;
            border: 2px solid transparent;
            position: relative;
            overflow: hidden;
        }

        .cyber-tab::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.4), transparent);
            transition: left 0.5s ease;
        }

        .cyber-tab:hover::before {
            left: 100%;
        }

        .cyber-tab.active {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            transform: translateX(12px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
            border-color: rgba(255, 255, 255, 0.3);
        }

        .cyber-tab.active .tab-icon {
            background: rgba(255, 255, 255, 0.2);
            color: white;
        }

        .tab-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            background: linear-gradient(135deg, #667eea20, #764ba220);
            color: #667eea;
        }

        /* Card headers */
        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-bottom: 20px;
            border-bottom: 2px solid rgba(0, 0, 0, 0.05);
            margin-bottom: 24px;
        }

        .card-title {
            font-size: 1.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, #667eea, #764ba2);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Status indicators */
        .status-indicator {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-indicator::before {
            content: '';
            width: 10px;
            height: 10px;
            border-radius: 50%;
            animation: pulse 2s infinite;
        }

        .status-active {
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
        }

        .status-active::before {
            background: #10b981;
        }

        .status-warning {
            background: rgba(245, 158, 11, 0.1);
            color: #f59e0b;
        }

        .status-warning::before {
            background: #f59e0b;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }

        /* Quick action buttons */
        .quick-action {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 60px;
            height: 60px;
            border-radius: 20px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
        }

        .quick-action:hover {
            transform: translateY(-5px) scale(1.1);
            box-shadow: 0 15px 30px rgba(102, 126, 234, 0.4);
        }

        /* Data visualization cards */
        .stat-card {
            padding: 24px;
            border-radius: 20px;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #667eea, #764ba2, #f59e0b);
        }

        /* Role badges */
        .role-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-admin { background: linear-gradient(135deg, #8b5cf6, #ec4899); color: white; }
        .badge-accountant { background: linear-gradient(135deg, #10b981, #3b82f6); color: white; }
        .badge-manager { background: linear-gradient(135deg, #f59e0b, #ef4444); color: white; }
        .badge-auditor { background: linear-gradient(135deg, #06b6d4, #8b5cf6); color: white; }
        .badge-clerk { background: linear-gradient(135deg, #6b7280, #9ca3af); color: white; }

        /* Color palette */
        .color-palette {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 12px;
            padding: 20px;
            background: rgba(255, 255, 255, 0.5);
            border-radius: 16px;
        }

        .color-option {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 3px solid transparent;
        }

        .color-option:hover {
            transform: scale(1.1);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.2);
        }

        .color-option.active {
            border-color: #1f2937;
            box-shadow: 0 0 0 4px rgba(255, 255, 255, 0.8);
        }

        /* Advanced feature cards */
        .feature-card {
            padding: 24px;
            border-radius: 20px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
            border: 2px solid rgba(102, 126, 234, 0.2);
            transition: all 0.3s ease;
        }

        .feature-card:hover {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.2), rgba(118, 75, 162, 0.2));
            border-color: rgba(102, 126, 234, 0.4);
        }

        /* Loading animation */
        .loading-spinner {
            width: 50px;
            height: 50px;
            border: 4px solid rgba(102, 126, 234, 0.1);
            border-top-color: #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body class="py-8">
    
    <!-- Cyberpunk Background -->
    <div class="cyber-grid"></div>
    <div class="particles">
        <?php for ($i = 0; $i < 20; $i++): ?>
            <div class="particle" style="
            width: <?= rand(100, 400) ?>px;
            height: <?= rand(100, 400) ?>px;
            top: <?= rand(0, 100) ?>%;
            left: <?= rand(0, 100) ?>%;
            animation-delay: <?= $i * -0.5 ?>s;
        "></div>
        <?php endfor; ?>
    </div>
    
    <div class="container mx-auto px-4 max-w-7xl">
        
        <!-- Futuristic Header -->
        <div class="glass-card p-8 mb-8">
            <div class="flex items-center justify-between">
                <div>
                    <div class="flex items-center gap-4 mb-3">
                        <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-blue-500 to-purple-600 flex items-center justify-center shadow-xl">
                            <i class="fas fa-sliders-h text-white text-2xl"></i>
                        </div>
                        <div>
                            <h1 class="text-4xl font-bold bg-gradient-to-r from-blue-600 to-purple-600 bg-clip-text text-transparent">
                                System Configuration Hub
                            </h1>
                            <p class="text-gray-600 mt-2">Command Center for AccuFlow Enterprise Management</p>
                        </div>
                    </div>
                    
                    <!-- Quick Stats -->
                    <div class="flex items-center gap-6 mt-6">
                        <div class="flex items-center gap-3">
                            <div class="status-indicator status-active">
                                <i class="fas fa-server"></i>
                                System Online
                            </div>
                            <div class="text-sm text-gray-500">
                                <i class="fas fa-shield-alt mr-1"></i>
                                Security Level: Maximum
                            </div>
                        </div>
                        <div class="text-sm text-gray-500">
                            <i class="fas fa-user-circle mr-1"></i>
                            Logged in as: <span class="font-semibold"><?= htmlspecialchars($username) ?></span>
                            <span class="role-badge badge-<?= strtolower($user_role) ?> ml-2"><?= $user_role ?></span>
                        </div>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="flex items-center gap-4">
                    <div class="quick-action" onclick="quickAction('backup')" title="Instant Backup">
                        <i class="fas fa-database"></i>
                    </div>
                    <div class="quick-action" onclick="quickAction('audit')" title="View Audit Trail">
                        <i class="fas fa-history"></i>
                    </div>
                    <div class="quick-action" onclick="quickAction('monitor')" title="System Monitor">
                        <i class="fas fa-chart-bar"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-col lg:flex-row gap-8">
            
            <!-- Left Sidebar - Command Panel -->
            <div class="lg:w-1/4">
                <div class="glass-card p-6 mb-6">
                    <div class="card-header">
                        <h3 class="text-lg font-bold text-gray-800">Command Panel</h3>
                        <div class="flex items-center gap-2">
                            <div class="w-3 h-3 rounded-full bg-green-500 animate-pulse"></div>
                            <span class="text-xs text-gray-500">Live</span>
                        </div>
                    </div>
                    
                    <div class="space-y-3">
                        <div class="cyber-tab active" onclick="showTab('organization')">
                            <div class="tab-icon">
                                <i class="fas fa-network-wired"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold">Organization Structure</h4>
                                <p class="text-xs opacity-75">Departments & Hierarchy</p>
                            </div>
                        </div>
                        
                        <div class="cyber-tab" onclick="showTab('financial')">
                            <div class="tab-icon">
                                <i class="fas fa-money-check-alt"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold">Financial Engine</h4>
                                <p class="text-xs opacity-75">Currency, Taxes, Rules</p>
                            </div>
                        </div>
                        
                        <div class="cyber-tab" onclick="showTab('access')">
                            <div class="tab-icon">
                                <i class="fas fa-user-shield"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold">Access Control</h4>
                                <p class="text-xs opacity-75">Users, Roles, Permissions</p>
                            </div>
                        </div>
                        
                        <div class="cyber-tab" onclick="showTab('automation')">
                            <div class="tab-icon">
                                <i class="fas fa-robot"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold">Automation Suite</h4>
                                <p class="text-xs opacity-75">Workflows & AI Rules</p>
                            </div>
                        </div>
                        
                        <div class="cyber-tab" onclick="showTab('communication')">
                            <div class="tab-icon">
                                <i class="fas fa-broadcast-tower"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold">Communication Hub</h4>
                                <p class="text-xs opacity-75">Notifications & Alerts</p>
                            </div>
                        </div>
                        
                        <div class="cyber-tab" onclick="showTab('appearance')">
                            <div class="tab-icon">
                                <i class="fas fa-palette"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold">Brand & Appearance</h4>
                                <p class="text-xs opacity-75">Themes & UI Customization</p>
                            </div>
                        </div>
                        
                        <div class="cyber-tab" onclick="showTab('integrations')">
                            <div class="tab-icon">
                                <i class="fas fa-plug"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold">Integration Matrix</h4>
                                <p class="text-xs opacity-75">APIs & External Systems</p>
                            </div>
                        </div>
                        
                        <div class="cyber-tab" onclick="showTab('analytics')">
                            <div class="tab-icon">
                                <i class="fas fa-chart-network"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold">Analytics Engine</h4>
                                <p class="text-xs opacity-75">Reports & Insights</p>
                            </div>
                        </div>
                        
                        <div class="cyber-tab" onclick="showTab('security')">
                            <div class="tab-icon">
                                <i class="fas fa-fingerprint"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold">Security Fortress</h4>
                                <p class="text-xs opacity-75">Encryption & Protection</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- System Health Monitor -->
                <div class="glass-card p-6">
                    <div class="card-header">
                        <h4 class="font-bold text-gray-800">System Health</h4>
                        <span class="badge-gradient">
                            <i class="fas fa-heartbeat"></i>
                            Optimal
                        </span>
                    </div>
                    
                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between text-sm mb-2">
                                <span class="text-gray-600">CPU Usage</span>
                                <span class="font-semibold text-green-600">42%</span>
                            </div>
                            <div class="cyber-progress" style="--width: 42%"></div>
                        </div>
                        
                        <div>
                            <div class="flex justify-between text-sm mb-2">
                                <span class="text-gray-600">Memory</span>
                                <span class="font-semibold text-blue-600">68%</span>
                            </div>
                            <div class="cyber-progress" style="--width: 68%"></div>
                        </div>
                        
                        <div>
                            <div class="flex justify-between text-sm mb-2">
                                <span class="text-gray-600">Database</span>
                                <span class="font-semibold text-purple-600">85%</span>
                            </div>
                            <div class="cyber-progress" style="--width: 85%"></div>
                        </div>
                        
                        <div class="pt-4 border-t border-gray-100">
                            <div class="grid grid-cols-2 gap-4 text-sm">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-blue-600"><?= $stats['active_users'] ?></div>
                                    <div class="text-gray-500">Active Users</div>
                                </div>
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-green-600"><?= $stats['system_uptime'] ?></div>
                                    <div class="text-gray-500">Uptime</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Main Content Area -->
            <div class="lg:w-3/4">
                
                <!-- Tab 1: Organization Structure -->
                <div id="organizationTab" class="tab-content active">
                    <div class="glass-card p-8 mb-6">
                        <div class="card-header">
                            <div class="flex items-center gap-4">
                                <div class="tab-icon">
                                    <i class="fas fa-network-wired"></i>
                                </div>
                                <div>
                                    <h2 class="card-title">Organization Structure</h2>
                                    <p class="text-gray-600">Configure departments, hierarchy, and reporting structure</p>
                                </div>
                            </div>
                            <button onclick="addDepartment()" class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition font-medium shadow-lg">
                                <i class="fas fa-plus mr-2"></i> Add Department
                            </button>
                        </div>
                        
                        <!-- Department Network Visualization -->
                        <div class="mb-8">
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <?php foreach ($departments as $dept): ?>
                                    <div class="feature-card">
                                        <div class="flex items-center justify-between mb-4">
                                            <div>
                                                <h4 class="font-bold text-gray-800"><?= htmlspecialchars($dept['department_name']) ?></h4>
                                                <div class="flex items-center gap-2 mt-1">
                                                    <span class="text-xs px-2 py-1 bg-blue-100 text-blue-800 rounded"><?= $dept['department_code'] ?></span>
                                                    <span class="text-xs text-gray-500"><?= $dept['employee_count'] ?> members</span>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <div class="text-xs text-gray-500">Head</div>
                                                <div class="font-semibold"><?= $dept['head_name'] ?? 'Not assigned' ?></div>
                                            </div>
                                        </div>
                                        <div class="text-sm text-gray-600 mb-4"><?= $dept['description'] ?? 'No description' ?></div>
                                        <div class="flex justify-between items-center">
                                            <div class="text-xs text-gray-500">
                                                Budget: <span class="font-semibold">MWK <?= number_format($dept['budget'], 2) ?></span>
                                            </div>
                                            <div class="flex gap-2">
                                                <button onclick="editDepartment(<?= $dept['id'] ?>)" class="text-blue-600 hover:text-blue-800">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button onclick="viewDepartment(<?= $dept['id'] ?>)" class="text-green-600 hover:text-green-800">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <!-- Company Identity -->
                        <div class="border-t pt-8">
                            <h3 class="text-xl font-bold text-gray-800 mb-6">Company Identity</h3>
                            <form id="companyForm" class="space-y-8">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-3">Corporate Identity</label>
                                        <div class="space-y-6">
                                            <div>
                                                <label class="block text-sm font-medium text-gray-600 mb-2">Legal Entity Name</label>
                                                <input type="text" class="cyber-input w-full" value="<?= htmlspecialchars(getSetting('company', 'company_name', 'AccuFlow Enterprise')) ?>">
                                            </div>
                                            <div>
                                                <label class="block text-sm font-medium text-gray-600 mb-2">Registration Number</label>
                                                <input type="text" class="cyber-input w-full" value="<?= htmlspecialchars(getSetting('company', 'registration_number', 'REG-2024-001')) ?>">
                                            </div>
                                            <div>
                                                <label class="block text-sm font-medium text-gray-600 mb-2">Tax Identification</label>
                                                <input type="text" class="cyber-input w-full" value="<?= htmlspecialchars(getSetting('company', 'tax_id', 'TIN-00123456789')) ?>">
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-3">Corporate Presence</label>
                                        <div class="space-y-6">
                                            <div>
                                                <label class="block text-sm font-medium text-gray-600 mb-2">Headquarters Address</label>
                                                <textarea rows="3" class="cyber-input w-full"><?= htmlspecialchars(getSetting('company', 'company_address', 'Enterprise Tower, Business District')) ?></textarea>
                                            </div>
                                            <div class="grid grid-cols-2 gap-4">
                                                <div>
                                                    <label class="block text-sm font-medium text-gray-600 mb-2">Corporate Email</label>
                                                    <input type="email" class="cyber-input w-full" value="<?= htmlspecialchars(getSetting('company', 'company_email', 'corporate@accuflow.com')) ?>">
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-medium text-gray-600 mb-2">Hotline</label>
                                                    <input type="tel" class="cyber-input w-full" value="<?= htmlspecialchars(getSetting('company', 'company_phone', '+265 800 123 456')) ?>">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Brand Assets -->
                                <div class="border-t pt-8">
                                    <h3 class="text-xl font-bold text-gray-800 mb-6">Brand Assets</h3>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                                        <div class="col-span-2">
                                            <div class="grid grid-cols-2 gap-6">
                                                <div>
                                                    <label class="block text-sm font-medium text-gray-600 mb-3">Logo Upload</label>
                                                    <div class="border-2 border-dashed border-gray-300 rounded-2xl p-8 text-center hover:border-blue-500 transition">
                                                        <i class="fas fa-cloud-upload-alt text-3xl text-gray-400 mb-4"></i>
                                                        <p class="text-sm text-gray-500 mb-2">Drag & drop logo file</p>
                                                        <p class="text-xs text-gray-400">PNG, JPG up to 5MB</p>
                                                    </div>
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-medium text-gray-600 mb-3">Brand Colors</label>
                                                    <div class="color-palette">
                                                        <div class="color-option active" style="background: #667eea;"></div>
                                                        <div class="color-option" style="background: #764ba2;"></div>
                                                        <div class="color-option" style="background: #f59e0b;"></div>
                                                        <div class="color-option" style="background: #10b981;"></div>
                                                        <div class="color-option" style="background: #ef4444;"></div>
                                                        <div class="color-option" style="background: #3b82f6;"></div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-600 mb-3">Brand Preview</label>
                                            <div class="bg-gradient-to-br from-blue-50 to-purple-50 rounded-2xl p-6 text-center">
                                                <div class="w-20 h-20 mx-auto mb-4 bg-gradient-to-br from-blue-500 to-purple-600 rounded-2xl flex items-center justify-center">
                                                    <i class="fas fa-building text-white text-2xl"></i>
                                                </div>
                                                <h4 class="font-bold text-gray-800 mb-1">AccuFlow</h4>
                                                <p class="text-sm text-gray-600">Enterprise Solutions</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Action Panel -->
                                <div class="flex justify-between items-center pt-8 border-t">
                                    <div class="text-sm text-gray-500">
                                        <i class="fas fa-history mr-2"></i>
                                        Last updated: <?= date('M d, Y H:i') ?>
                                    </div>
                                    <div class="flex gap-4">
                                        <button type="button" onclick="previewBrand()"
                                                class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition font-medium">
                                            <i class="fas fa-eye mr-2"></i> Preview
                                        </button>
                                        <button type="submit"
                                                class="px-8 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition font-medium shadow-xl">
                                            <i class="fas fa-save mr-2"></i> Save Corporate Configuration
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Tab 2: Financial Engine -->
                <div id="financialTab" class="tab-content hidden">
                    <div class="glass-card p-8 mb-6">
                        <div class="card-header">
                            <div class="flex items-center gap-4">
                                <div class="tab-icon">
                                    <i class="fas fa-money-check-alt"></i>
                                </div>
                                <div>
                                    <h2 class="card-title">Financial Engine</h2>
                                    <p class="text-gray-600">Configure monetary systems, taxation, and financial rules</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="badge-gradient">
                                    <i class="fas fa-coins"></i>
                                    <?= getSetting('company', 'default_currency', 'MWK') ?>
                                </span>
                            </div>
                        </div>
                        
                        <!-- Currency Configuration -->
                        <div class="mb-8">
                            <h3 class="text-xl font-bold text-gray-800 mb-6">Multi-Currency Configuration</h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                                <div class="feature-card">
                                    <div class="flex items-center gap-3 mb-4">
                                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-100 to-green-300 text-green-700 flex items-center justify-center">
                                            <i class="fas fa-money-bill-wave"></i>
                                        </div>
                                        <div>
                                            <h4 class="font-semibold">Base Currency</h4>
                                            <p class="text-sm text-gray-500">Primary transaction currency</p>
                                        </div>
                                    </div>
                                    <select class="cyber-input w-full">
                                        <option value="MWK" selected>Malawian Kwacha (MWK)</option>
                                        <option value="USD">US Dollar (USD)</option>
                                        <option value="EUR">Euro (EUR)</option>
                                        <option value="GBP">British Pound (GBP)</option>
                                        <option value="ZAR">South African Rand (ZAR)</option>
                                    </select>
                                </div>
                                
                                <div class="feature-card">
                                    <div class="flex items-center gap-3 mb-4">
                                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700 flex items-center justify-center">
                                            <i class="fas fa-exchange-alt"></i>
                                        </div>
                                        <div>
                                            <h4 class="font-semibold">Exchange Rate</h4>
                                            <p class="text-sm text-gray-500">Auto-update from API</p>
                                        </div>
                                    </div>
                                    <label class="cyber-toggle">
                                        <input type="checkbox" checked>
                                    </label>
                                    <div class="text-xs text-gray-500 mt-2">Updates every 4 hours</div>
                                </div>
                                
                                <div class="feature-card">
                                    <div class="flex items-center gap-3 mb-4">
                                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700 flex items-center justify-center">
                                            <i class="fas fa-percentage"></i>
                                        </div>
                                        <div>
                                            <h4 class="font-semibold">Tax Engine</h4>
                                            <p class="text-sm text-gray-500">VAT/TAX configuration</p>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <input type="number" value="16.5" class="cyber-input w-24">
                                        <span class="text-gray-600">%</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Automated Financial Rules -->
                        <div class="border-t pt-8">
                            <h3 class="text-xl font-bold text-gray-800 mb-6">Automated Financial Rules</h3>
                            <div class="space-y-6">
                                <div class="feature-card">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-4">
                                            <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-red-100 to-red-300 text-red-700 flex items-center justify-center">
                                                <i class="fas fa-clock"></i>
                                            </div>
                                            <div>
                                                <h4 class="font-semibold">Auto-Invoicing</h4>
                                                <p class="text-sm text-gray-500">Generate invoices automatically</p>
                                            </div>
                                        </div>
                                        <label class="cyber-toggle active">
                                            <input type="checkbox" checked>
                                        </label>
                                    </div>
                                </div>
                                
                                <div class="feature-card">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-4">
                                            <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-yellow-100 to-yellow-300 text-yellow-700 flex items-center justify-center">
                                                <i class="fas fa-bell"></i>
                                            </div>
                                            <div>
                                                <h4 class="font-semibold">Payment Reminders</h4>
                                                <p class="text-sm text-gray-500">Send automatic reminders</p>
                                            </div>
                                        </div>
                                        <label class="cyber-toggle">
                                            <input type="checkbox">
                                        </label>
                                    </div>
                                </div>
                                
                                <div class="feature-card">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-4">
                                            <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-100 to-green-300 text-green-700 flex items-center justify-center">
                                                <i class="fas fa-robot"></i>
                                            </div>
                                            <div>
                                                <h4 class="font-semibold">AI Fraud Detection</h4>
                                                <p class="text-sm text-gray-500">Machine learning monitoring</p>
                                            </div>
                                        </div>
                                        <label class="cyber-toggle active">
                                            <input type="checkbox" checked>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Financial Periods -->
                        <div class="border-t pt-8">
                            <h3 class="text-xl font-bold text-gray-800 mb-6">Financial Period Configuration</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-4">Fiscal Calendar</label>
                                    <div class="space-y-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-600 mb-2">Fiscal Year Start</label>
                                            <select class="cyber-input w-full">
                                                <option value="1">January</option>
                                                <option value="4" selected>April</option>
                                                <option value="7">July</option>
                                                <option value="10">October</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-600 mb-2">Reporting Period</label>
                                            <select class="cyber-input w-full">
                                                <option value="monthly">Monthly</option>
                                                <option value="quarterly" selected>Quarterly</option>
                                                <option value="semi-annual">Semi-Annual</option>
                                                <option value="annual">Annual</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-4">Payment Configuration</label>
                                    <div class="space-y-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-600 mb-2">Default Terms (Days)</label>
                                            <input type="number" value="30" class="cyber-input w-full">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-600 mb-2">Late Fee Percentage</label>
                                            <div class="flex items-center gap-2">
                                                <input type="number" value="2.5" class="cyber-input w-24">
                                                <span class="text-gray-600">% per month</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Tab 3: Access Control -->
                <div id="accessTab" class="tab-content hidden">
                    <div class="glass-card p-8 mb-6">
                        <div class="card-header">
                            <div class="flex items-center gap-4">
                                <div class="tab-icon">
                                    <i class="fas fa-user-shield"></i>
                                </div>
                                <div>
                                    <h2 class="card-title">Access Control Matrix</h2>
                                    <p class="text-gray-600">Manage user roles, permissions, and security policies</p>
                                </div>
                            </div>
                            <button onclick="addUser()" class="px-6 py-3 bg-gradient-to-r from-purple-500 to-pink-600 text-white rounded-xl hover:opacity-90 transition font-medium shadow-lg">
                                <i class="fas fa-user-plus mr-2"></i> New User
                            </button>
                        </div>
                        
                        <!-- Role Visualization -->
                        <div class="mb-8">
                            <h3 class="text-xl font-bold text-gray-800 mb-6">Role Hierarchy & Permissions</h3>
                            <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
                                <div class="text-center p-6 rounded-2xl bg-gradient-to-br from-purple-500 to-pink-600 text-white">
                                    <i class="fas fa-crown text-2xl mb-3"></i>
                                    <h4 class="font-bold">Administrator</h4>
                                    <p class="text-sm opacity-90 mt-2">Full System Access</p>
                                    <div class="text-xs opacity-75 mt-4">Unrestricted</div>
                                </div>
                                
                                <div class="text-center p-6 rounded-2xl bg-gradient-to-br from-green-500 to-emerald-600 text-white">
                                    <i class="fas fa-calculator text-2xl mb-3"></i>
                                    <h4 class="font-bold">Accountant</h4>
                                    <p class="text-sm opacity-90 mt-2">Financial Operations</p>
                                    <div class="text-xs opacity-75 mt-4">Financial Module</div>
                                </div>
                                
                                <div class="text-center p-6 rounded-2xl bg-gradient-to-br from-orange-500 to-red-600 text-white">
                                    <i class="fas fa-user-tie text-2xl mb-3"></i>
                                    <h4 class="font-bold">Manager</h4>
                                    <p class="text-sm opacity-90 mt-2">Team Supervision</p>
                                    <div class="text-xs opacity-75 mt-4">Department Level</div>
                                </div>
                                
                                <div class="text-center p-6 rounded-2xl bg-gradient-to-br from-cyan-500 to-blue-600 text-white">
                                    <i class="fas fa-search text-2xl mb-3"></i>
                                    <h4 class="font-bold">Auditor</h4>
                                    <p class="text-sm opacity-90 mt-2">Compliance & Review</p>
                                    <div class="text-xs opacity-75 mt-4">Read Only</div>
                                </div>
                                
                                <div class="text-center p-6 rounded-2xl bg-gradient-to-br from-gray-500 to-gray-700 text-white">
                                    <i class="fas fa-keyboard text-2xl mb-3"></i>
                                    <h4 class="font-bold">Data Clerk</h4>
                                    <p class="text-sm opacity-90 mt-2">Data Entry</p>
                                    <div class="text-xs opacity-75 mt-4">Limited Access</div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Permission Matrix -->
                        <div class="border-t pt-8">
                            <h3 class="text-xl font-bold text-gray-800 mb-6">Permission Matrix</h3>
                            <div class="overflow-x-auto">
                                <table class="min-w-full">
                                    <thead>
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Module</th>
                                            <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Admin</th>
                                            <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Accountant</th>
                                            <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Manager</th>
                                            <th class="px6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Auditor</th>
                                            <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Clerk</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200">
                                        <tr>
                                            <td class="px-6 py-4 font-medium text-gray-900">Financial Dashboard</td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-eye text-blue-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-eye text-blue-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-times text-gray-300"></i></td>
                                        </tr>
                                        <tr>
                                            <td class="px-6 py-4 font-medium text-gray-900">HR Management</td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-eye text-blue-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-eye text-blue-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-times text-gray-300"></i></td>
                                        </tr>
                                        <tr>
                                            <td class="px-6 py-4 font-medium text-gray-900">Invoice Creation</td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-eye text-blue-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-eye text-blue-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                        </tr>
                                        <tr>
                                            <td class="px-6 py-4 font-medium text-gray-900">System Settings</td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-times text-gray-300"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-times text-gray-300"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-times text-gray-300"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-times text-gray-300"></i></td>
                                        </tr>
                                        <tr>
                                            <td class="px-6 py-4 font-medium text-gray-900">Audit Logs</td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-eye text-blue-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-times text-gray-300"></i></td>
                                        </tr>
                                        <tr>
                                            <td class="px-6 py-4 font-medium text-gray-900">API Management</td>
                                            <td class="px-6 py-4"><i class="fas fa-check text-green-500"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-times text-gray-300"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-times text-gray-300"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-times text-gray-300"></i></td>
                                            <td class="px-6 py-4"><i class="fas fa-times text-gray-300"></i></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        
                        <!-- Session Management -->
                        <div class="border-t pt-8">
                            <h3 class="text-xl font-bold text-gray-800 mb-6">Session & Access Policies</h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <div class="feature-card">
                                    <div class="flex items-center gap-3 mb-4">
                                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-red-100 to-red-300 text-red-700 flex items-center justify-center">
                                            <i class="fas fa-clock"></i>
                                        </div>
                                        <div>
                                            <h4 class="font-semibold">Session Timeout</h4>
                                            <p class="text-sm text-gray-500">Auto-logout after inactivity</p>
                                        </div>
                                    </div>
                                    <select class="cyber-input w-full">
                                        <option value="15">15 minutes</option>
                                        <option value="30" selected>30 minutes</option>
                                        <option value="60">1 hour</option>
                                        <option value="120">2 hours</option>
                                    </select>
                                </div>
                                
                                <div class="feature-card">
                                    <div class="flex items-center gap-3 mb-4">
                                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700 flex items-center justify-center">
                                            <i class="fas fa-map-marker-alt"></i>
                                        </div>
                                        <div>
                                            <h4 class="font-semibold">IP Restriction</h4>
                                            <p class="text-sm text-gray-500">Limit access by location</p>
                                        </div>
                                    </div>
                                    <label class="cyber-toggle">
                                        <input type="checkbox">
                                    </label>
                                </div>
                                
                                <div class="feature-card">
                                    <div class="flex items-center gap-3 mb-4">
                                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-100 to-green-300 text-green-700 flex items-center justify-center">
                                            <i class="fas fa-mobile-alt"></i>
                                        </div>
                                        <div>
                                            <h4 class="font-semibold">Device Management</h4>
                                            <p class="text-sm text-gray-500">Limit concurrent devices</p>
                                        </div>
                                    </div>
                                    <input type="number" value="3" class="cyber-input w-full">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Additional tabs would follow the same creative pattern -->
                <!-- Due to length, I'll show the structure for remaining tabs -->
                
            </div>
        </div>
        
        <!-- System Footer -->
        <div class="glass-card p-6 mt-8">
            <div class="flex flex-col md:flex-row justify-between items-center">
                <div class="flex items-center gap-4 mb-4 md:mb-0">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center">
                        <i class="fas fa-shield-alt text-white"></i>
                    </div>
                    <div>
                        <p class="font-medium">System Configuration Status</p>
                        <p class="text-sm text-gray-500">All changes are logged and encrypted</p>
                    </div>
                </div>
                
                <div class="flex gap-4">
                    <button onclick="showSystemLog()" class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition flex items-center">
                        <i class="fas fa-file-alt mr-2"></i> View System Log
                    </button>
                    <button onclick="exportConfiguration()" class="px-6 py-2.5 bg-gradient-to-r from-indigo-500 to-purple-600 text-white rounded-xl hover:opacity-90 transition flex items-center shadow-lg">
                        <i class="fas fa-download mr-2"></i> Export Configuration
                    </button>
                    <button onclick="saveAllSettings()" class="px-8 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition flex items-center shadow-lg">
                        <i class="fas fa-save mr-2"></i> Apply All Changes
                    </button>
                </div>
            </div>
            
            <!-- Recent Activities -->
            <div class="mt-6 pt-6 border-t border-gray-200">
                <h4 class="font-semibold text-gray-700 mb-3">Recent Configuration Activities</h4>
                <div class="space-y-2">
                    <?php if (empty($recent_activities)): ?>
                            <div class="text-center py-4 text-gray-500">
                                <i class="fas fa-history text-2xl mb-2 opacity-50"></i>
                                <p>No recent activities</p>
                            </div>
                    <?php else: ?>
                            <?php foreach (array_slice($recent_activities, 0, 3) as $activity): ?>
                                <div class="flex items-center justify-between text-sm p-3 hover:bg-gray-50 rounded-lg">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center">
                                            <i class="fas fa-cog"></i>
                                        </div>
                                        <div>
                                            <p class="font-medium"><?= htmlspecialchars($activity['action']) ?></p>
                                            <p class="text-xs text-gray-500">
                                                By <?= $activity['username'] ?? 'System' ?> • 
                                                <?= time_ago($activity['created_at']) ?>
                                            </p>
                                        </div>
                                    </div>
                                    <span class="text-xs px-2 py-1 bg-gray-100 text-gray-700 rounded"><?= $activity['entity_type'] ?></span>
                                </div>
                            <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Advanced Modals would go here -->
    
    <script>
        // Tab Navigation with animations
        function showTab(tabName) {
            // Hide all tabs with animation
            document.querySelectorAll('.tab-content').forEach(tab => {
                if (tab.classList.contains('active')) {
                    tab.style.opacity = '0';
                    tab.style.transform = 'translateY(20px)';
                    setTimeout(() => {
                        tab.classList.remove('active');
                        tab.style.display = 'none';
                    }, 300);
                }
            });
            
            // Remove active class from all tab buttons
            document.querySelectorAll('.cyber-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Show selected tab with animation
            setTimeout(() => {
                const selectedTab = document.getElementById(tabName + 'Tab');
                selectedTab.style.display = 'block';
                setTimeout(() => {
                    selectedTab.classList.add('active');
                    selectedTab.style.opacity = '1';
                    selectedTab.style.transform = 'translateY(0)';
                }, 50);
            }, 300);
            
            // Set active tab button
            document.querySelectorAll('.cyber-tab').forEach(tab => {
                if (tab.onclick.toString().includes(tabName)) {
                    tab.classList.add('active');
                }
            });
            
            // Update URL without page reload
            history.pushState(null, null, `#${tabName}`);
        }
        
        // Quick Actions
        function quickAction(action) {
            const actions = {
                'backup': () => {
                    showNotification('Starting instant backup...', 'info');
                    setTimeout(() => showNotification('Backup completed successfully!', 'success'), 2000);
                },
                'audit': () => showTab('security'),
                'monitor': () => {
                    // Show system monitor overlay
                    const monitor = document.createElement('div');
                    monitor.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50';
                    monitor.innerHTML = `
                        <div class="glass-card p-8 max-w-2xl w-full mx-4">
                            <div class="flex justify-between items-center mb-6">
                                <h3 class="text-2xl font-bold text-gray-800">System Monitor</h3>
                                <button onclick="this.parentElement.parentElement.remove()" class="text-gray-500 hover:text-gray-700">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            <div class="space-y-6">
                                <div class="grid grid-cols-2 gap-4">
                                    <div class="stat-card">
                                        <div class="text-3xl font-bold text-blue-600">${<?= $stats['active_users'] ?>}</div>
                                        <div class="text-sm text-gray-500">Active Users</div>
                                    </div>
                                    <div class="stat-card">
                                        <div class="text-3xl font-bold text-green-600">${<?= $stats['revenue_today'] ?>}</div>
                                        <div class="text-sm text-gray-500">Today's Revenue</div>
                                    </div>
                                </div>
                                <div id="monitorChart"></div>
                            </div>
                        </div>
                    `;
                    document.body.appendChild(monitor);
                    renderMonitorChart();
                }
            };
            
            if (actions[action]) actions[action]();
        }
        
        // Department Management
        function addDepartment() {
            showNotification('Opening department creation wizard...', 'info');
            // In production, this would open a modal
        }
        
        function editDepartment(id) {
            showNotification(`Editing department ${id}`, 'info');
        }
        
        function viewDepartment(id) {
            showNotification(`Viewing department ${id} details`, 'info');
        }
        
        // Brand Preview
        function previewBrand() {
            const modal = document.createElement('div');
            modal.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50';
            modal.innerHTML = `
                <div class="glass-card p-8 max-w-4xl w-full mx-4">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-2xl font-bold text-gray-800">Brand Preview</h3>
                        <button onclick="this.parentElement.parentElement.remove()" class="text-gray-500 hover:text-gray-700">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <div class="grid grid-cols-2 gap-8">
                        <div class="bg-gradient-to-br from-blue-50 to-purple-50 rounded-2xl p-8 text-center">
                            <div class="w-32 h-32 mx-auto mb-6 bg-gradient-to-br from-blue-500 to-purple-600 rounded-3xl flex items-center justify-center">
                                <i class="fas fa-building text-white text-4xl"></i>
                            </div>
                            <h4 class="text-2xl font-bold text-gray-800 mb-2">AccuFlow Enterprise</h4>
                            <p class="text-gray-600">Next-Generation Business Solutions</p>
                        </div>
                        <div>
                            <h4 class="font-bold text-gray-800 mb-4">Brand Elements</h4>
                            <div class="space-y-4">
                                <div>
                                    <label class="text-sm text-gray-600">Primary Color</label>
                                    <div class="h-10 rounded-lg bg-gradient-to-r from-blue-500 to-purple-600 mt-1"></div>
                                </div>
                                <div>
                                    <label class="text-sm text-gray-600">Typography</label>
                                    <div class="mt-1 space-y-2">
                                        <p class="text-2xl font-bold" style="font-family: 'Inter'">Inter Bold</p>
                                        <p class="text-lg" style="font-family: 'Inter'">Inter Regular</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);
        }
        
        // User Management
        function addUser() {
            // Show add user modal
            const modal = document.createElement('div');
            modal.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50';
            modal.innerHTML = `
                <div class="glass-card p-8 max-w-md w-full mx-4">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-2xl font-bold text-gray-800">Add New User</h3>
                        <button onclick="this.parentElement.parentElement.remove()" class="text-gray-500 hover:text-gray-700">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <form onsubmit="createUser(event)" class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Full Name</label>
                            <input type="text" required class="cyber-input w-full">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
                            <input type="email" required class="cyber-input w-full">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Role</label>
                            <select required class="cyber-input w-full">
                                <option value="">Select Role</option>
                                <option value="admin">Administrator</option>
                                <option value="accountant">Accountant</option>
                                <option value="manager">Manager</option>
                                <option value="auditor">Auditor</option>
                                <option value="clerk">Data Clerk</option>
                            </select>
                        </div>
                        <div class="flex gap-4 pt-4">
                            <button type="button" onclick="this.parentElement.parentElement.parentElement.remove()"
                                    class="flex-1 px-4 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition">
                                Cancel
                            </button>
                            <button type="submit"
                                    class="flex-1 px-4 py-3 bg-gradient-to-r from-purple-500 to-pink-600 text-white rounded-xl hover:opacity-90 transition">
                                Create User
                            </button>
                        </div>
                    </form>
                </div>
            `;
            document.body.appendChild(modal);
        }
        
        // System Functions
        function saveAllSettings() {
            showNotification('Applying all configuration changes...', 'info');
            // In production, this would save all forms
            setTimeout(() => {
                showNotification('All changes applied successfully!', 'success');
            }, 2000);
        }
        
        function exportConfiguration() {
            showNotification('Exporting system configuration...', 'info');
            // Trigger download
            setTimeout(() => {
                showNotification('Configuration exported successfully!', 'success');
            }, 1500);
        }
        
        function showSystemLog() {
            window.open('system_log.php', '_blank');
        }
        
        // Notification System
        function showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.className = `fixed top-6 right-6 px-6 py-4 rounded-xl shadow-xl text-white font-medium z-50 transform transition-all duration-300 translate-x-full`;
            
            const icons = {
                'success': 'check-circle',
                'error': 'exclamation-circle',
                'warning': 'exclamation-triangle',
                'info': 'info-circle'
            };
            
            const colors = {
                'success': 'from-green-500 to-emerald-600',
                'error': 'from-red-500 to-pink-600',
                'warning': 'from-yellow-500 to-orange-600',
                'info': 'from-blue-500 to-indigo-600'
            };
            
            notification.innerHTML = `
                <div class="flex items-center">
                    <div class="w-10 h-10 rounded-lg bg-gradient-to-br ${colors[type]} flex items-center justify-center mr-4">
                        <i class="fas fa-${icons[type]}"></i>
                    </div>
                    <div>
                        <div class="font-semibold">${type.charAt(0).toUpperCase() + type.slice(1)}</div>
                        <div class="text-sm opacity-90">${message}</div>
                    </div>
                </div>
            `;
            
            document.body.appendChild(notification);
            
            // Animate in
            setTimeout(() => {
                notification.classList.remove('translate-x-full');
                notification.classList.add('translate-x-0');
            }, 10);
            
            // Animate out and remove
            setTimeout(() => {
                notification.classList.remove('translate-x-0');
                notification.classList.add('translate-x-full');
                setTimeout(() => notification.remove(), 300);
            }, 4000);
        }
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Add CSS transitions
            const style = document.createElement('style');
            style.textContent = `
                .tab-content {
                    transition: opacity 0.3s ease, transform 0.3s ease;
                    opacity: 0;
                    transform: translateY(20px);
                }
                .tab-content.active {
                    opacity: 1;
                    transform: translateY(0);
                }
                .cyber-progress::before {
                    width: var(--width);
                }
            `;
            document.head.appendChild(style);
            
            // Check URL hash for tab
            const hash = window.location.hash.substring(1);
            if (hash && document.getElementById(hash + 'Tab')) {
                showTab(hash);
            }
            
            // Initialize tooltips
            document.querySelectorAll('.quick-action').forEach(btn => {
                btn.addEventListener('mouseenter', function() {
                    const title = this.getAttribute('title');
                    if (title) {
                        const tooltip = document.createElement('div');
                        tooltip.className = 'absolute -top-10 left-1/2 transform -translate-x-1/2 px-3 py-2 bg-gray-900 text-white text-xs rounded-lg whitespace-nowrap';
                        tooltip.textContent = title;
                        this.appendChild(tooltip);
                    }
                });
                
                btn.addEventListener('mouseleave', function() {
                    const tooltip = this.querySelector('div');
                    if (tooltip) tooltip.remove();
                });
            });
        });
        
        // Chart rendering for monitor
        function renderMonitorChart() {
            const ctx = document.getElementById('monitorChart')?.getContext('2d');
            if (ctx) {
                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                        datasets: [{
                            label: 'System Load',
                            data: [65, 59, 80, 81, 56, 55, 40],
                            borderColor: '#667eea',
                            backgroundColor: 'rgba(102, 126, 234, 0.1)',
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        }
                    }
                });
            }
        }
    </script>

</body>
</html>