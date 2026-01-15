<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'guest';

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$type_filter = $_GET['type'] ?? 'all';
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');
$employee_filter = $_GET['employee'] ?? '';

// Get leave types
$leave_types = ['Annual', 'Sick', 'Maternity', 'Paternity', 'Study', 'Unpaid', 'Other'];

// Get employees for filter
$employees = [];
$emp_query = "
    SELECT id, employee_code, CONCAT(first_name, ' ', last_name) as name 
    FROM employees 
    WHERE employment_status = 'Active' 
    ORDER BY first_name, last_name
";
$emp_result = $conn->query($emp_query);
while ($emp = $emp_result->fetch_assoc()) {
    $employees[] = $emp;
}

// Build query for leave requests
$query = "
    SELECT el.*, 
           e.first_name, e.last_name, e.employee_code,
           e.department_id, d.department_name,
           u.first_name as approved_by_first, u.last_name as approved_by_last
    FROM employee_leave el
    JOIN employees e ON el.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN users u ON el.approved_by = u.id
    WHERE 1=1
";

$params = [];
$types = "";

if ($status_filter !== 'all') {
    $query .= " AND el.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if ($type_filter !== 'all') {
    $query .= " AND el.leave_type = ?";
    $params[] = $type_filter;
    $types .= "s";
}

if ($employee_filter) {
    $query .= " AND el.employee_id = ?";
    $params[] = $employee_filter;
    $types .= "i";
}

$query .= " AND (
    (el.start_date BETWEEN ? AND ?) OR 
    (el.end_date BETWEEN ? AND ?) OR
    (? BETWEEN el.start_date AND el.end_date)
)";
array_push($params, $start_date, $end_date, $start_date, $end_date, $start_date);
$types .= "sssss";

$query .= " ORDER BY el.created_at DESC";

// Execute query
if (!empty($params)) {
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($query);
}

$leave_requests = [];
while ($row = $result->fetch_assoc()) {
    $leave_requests[] = $row;
}

// Get leave statistics
$stats_query = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled
    FROM employee_leave
    WHERE (start_date BETWEEN ? AND ?) OR (end_date BETWEEN ? AND ?)
";
$stats_stmt = $conn->prepare($stats_query);
$stats_stmt->bind_param("ssss", $start_date, $end_date, $start_date, $end_date);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();

// Get leave balance for current user if employee
$leave_balance = null;
if ($user_role === 'Employee') {
    $balance_query = "
        SELECT leave_type, entitled_days, used_days, remaining_days 
        FROM leave_balances 
        WHERE employee_id = ? AND year = YEAR(CURDATE())
    ";
    $balance_stmt = $conn->prepare($balance_query);
    $balance_stmt->bind_param("i", $user_id);
    $balance_stmt->execute();
    $balance_result = $balance_stmt->get_result();
    $leave_balance = $balance_result->fetch_all(MYSQLI_ASSOC);
}

// Process leave application
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'apply_leave') {
        $employee_id = $_POST['employee_id'] ?? $user_id;
        $leave_type = $_POST['leave_type'];
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $reason = $_POST['reason'];
        $attachment = $_FILES['attachment'] ?? null;
        
        // Calculate total days
        $date1 = new DateTime($start_date);
        $date2 = new DateTime($end_date);
        $interval = $date1->diff($date2);
        $total_days = $interval->days + 1; // Inclusive
        
        try {
            // Handle file upload
            $attachment_path = null;
            if ($attachment && $attachment['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../../../uploads/leave_documents/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_name = time() . '_' . basename($attachment['name']);
                $target_file = $upload_dir . $file_name;
                
                if (move_uploaded_file($attachment['tmp_name'], $target_file)) {
                    $attachment_path = 'uploads/leave_documents/' . $file_name;
                }
            }
            
            $insert_stmt = $conn->prepare("
                INSERT INTO employee_leave 
                (employee_id, leave_type, start_date, end_date, total_days, 
                 reason, status, attachment_path, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 'Pending', ?, NOW())
            ");
            $insert_stmt->bind_param(
                "isssiss",
                $employee_id, $leave_type, $start_date, $end_date,
                $total_days, $reason, $attachment_path
            );
            
            if ($insert_stmt->execute()) {
                $success_message = "Leave application submitted successfully!";
            } else {
                $error_message = "Error submitting leave application: " . $conn->error;
            }
        } catch (Exception $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    } elseif (in_array($action, ['approve', 'reject', 'cancel'])) {
        $leave_id = $_POST['leave_id'];
        $new_status = ucfirst($action);
        
        $update_stmt = $conn->prepare("
            UPDATE employee_leave 
            SET status = ?, approved_by = ?, approved_date = CURDATE() 
            WHERE id = ?
        ");
        $update_stmt->bind_param("sii", $new_status, $user_id, $leave_id);
        
        if ($update_stmt->execute()) {
            $success_message = "Leave request " . strtolower($new_status) . "ed successfully!";
        } else {
            $error_message = "Error updating leave request: " . $conn->error;
        }
    }
}

$page_title = "Leave Management - AccuFlow";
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
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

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

        .geometric-shape {
            position: fixed;
            border-radius: 25px;
            opacity: 0.1;
            z-index: -1;
            filter: blur(1px);
        }

        .shape-1 {
            width: 250px;
            height: 250px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            top: 5%;
            right: 10%;
            transform: rotate(45deg);
            animation: pulse 8s infinite alternate;
        }

        .shape-2 {
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #10b981, #3b82f6);
            bottom: 15%;
            left: 8%;
            transform: rotate(30deg);
            border-radius: 40% 60% 60% 40% / 60% 30% 70% 40%;
            animation: pulse 10s infinite alternate-reverse;
        }

        @keyframes float {
            0% { transform: translateY(0px) rotate(0deg) scale(1); }
            25% { transform: translateY(-25px) rotate(90deg) scale(1.05); }
            50% { transform: translateY(0px) rotate(180deg) scale(1); }
            75% { transform: translateY(25px) rotate(270deg) scale(1.05); }
            100% { transform: translateY(0px) rotate(360deg) scale(1); }
        }

        @keyframes pulse {
            0% { opacity: 0.08; transform: scale(1) rotate(var(--rotation, 45deg)); }
            50% { opacity: 0.12; transform: scale(1.05) rotate(var(--rotation, 45deg)); }
            100% { opacity: 0.08; transform: scale(1) rotate(var(--rotation, 45deg)); }
        }

        .form-section {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border-left: 6px solid transparent;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .form-section::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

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

        .input-container {
            position: relative;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            transition: all 0.3s ease;
            background: white;
        }

        .input-container:focus-within {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
            transform: translateY(-2px);
        }

        .input-container label {
            position: absolute;
            top: -10px;
            left: 12px;
            background: white;
            padding: 0 8px;
            font-size: 13px;
            font-weight: 600;
            color: #667eea;
            z-index: 10;
        }

        .input-container input,
        .input-container select,
        .input-container textarea {
            border: none;
            outline: none;
            width: 100%;
            background: transparent;
            font-size: 15px;
            color: #1f2937;
        }

        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .status-pending { background: linear-gradient(135deg, #f59e0b, #fbbf24); color: white; }
        .status-approved { background: linear-gradient(135deg, #10b981, #34d399); color: white; }
        .status-rejected { background: linear-gradient(135deg, #ef4444, #f87171); color: white; }
        .status-cancelled { background: linear-gradient(135deg, #6b7280, #9ca3af); color: white; }

        .action-btn {
            padding: 12px 24px;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .action-btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
        }

        .action-btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 20px 40px rgba(102, 126, 234, 0.4);
        }

        .action-btn-secondary {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
            box-shadow: 0 10px 30px rgba(16, 185, 129, 0.3);
        }

        .action-btn-secondary:hover {
            transform: translateY(-3px);
            box-shadow: 0 20px 40px rgba(16, 185, 129, 0.4);
        }

        .action-btn-success {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
            box-shadow: 0 10px 30px rgba(16, 185, 129, 0.3);
        }

        .action-btn-success:hover {
            transform: translateY(-3px);
            box-shadow: 0 20px 40px rgba(16, 185, 129, 0.4);
        }

        .action-btn-danger {
            background: linear-gradient(135deg, #ef4444 0%, #f87171 100%);
            color: white;
            box-shadow: 0 10px 30px rgba(239, 68, 68, 0.3);
        }

        .action-btn-danger:hover {
            transform: translateY(-3px);
            box-shadow: 0 20px 40px rgba(239, 68, 68, 0.4);
        }

        .leave-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .leave-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 500;
            padding: 16px;
            text-align: left;
        }

        .leave-table td {
            padding: 16px;
            border-bottom: 1px solid #e5e7eb;
            background: white;
        }

        .leave-table tr:hover td {
            background: #f9fafb;
        }

        .date-badge {
            padding: 6px 12px;
            background: #f3f4f6;
            border-radius: 8px;
            font-family: 'Courier New', monospace;
            font-weight: 600;
            color: #1f2937;
            font-size: 14px;
        }

        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 20px 30px;
            border-radius: 16px;
            background: white;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.2);
            transform: translateX(400px);
            transition: transform 0.5s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            z-index: 1000;
            max-width: 400px;
            border-left: 6px solid #10b981;
        }

        .notification.show {
            transform: translateX(0);
        }

        .notification.error {
            border-left-color: #ef4444;
        }

        .tab-button {
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }

        .tab-button.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
            border-color: #667eea;
        }

        .stat-card {
            padding: 20px;
            border-radius: 16px;
            background: white;
            border: 2px solid #e5e7eb;
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .leave-balance-card {
            padding: 20px;
            border-radius: 16px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            position: relative;
            overflow: hidden;
        }

        .leave-balance-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 1%, transparent 1%);
            background-size: 10px 10px;
            transform: rotate(30deg);
            opacity: 0.3;
        }
    </style>
</head>

<body class="py-8">
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-umbrella-beach" style="top: 10%; left: 5%;"></i>
        <i class="floating-icon fas fa-calendar-alt" style="top: 20%; right: 15%;"></i>
        <i class="floating-icon fas fa-file-contract" style="bottom: 30%; left: 10%;"></i>
        <i class="floating-icon fas fa-user-clock" style="bottom: 20%; right: 20%;"></i>
    </div>
    
    <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
    <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>
    
    <!-- Notification -->
    <?php if(isset($success_message)): ?>
    <div class="notification show" id="notification">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center">
                <i class="fas fa-check-circle text-green-600 text-xl"></i>
            </div>
            <div>
                <div class="font-bold text-gray-800">Success!</div>
                <div class="text-gray-600"><?= htmlspecialchars($success_message) ?></div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <?php if(isset($error_message)): ?>
    <div class="notification show error" id="notification">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-full bg-red-100 flex items-center justify-center">
                <i class="fas fa-exclamation-circle text-red-600 text-xl"></i>
            </div>
            <div>
                <div class="font-bold text-gray-800">Error!</div>
                <div class="text-gray-600"><?= htmlspecialchars($error_message) ?></div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2 flex items-center gap-3">
                    <div class="p-3 rounded-xl bg-gradient-to-br from-blue-100 to-indigo-100 text-blue-600">
                        <i class="fas fa-umbrella-beach text-xl"></i>
                    </div>
                    Leave Management
                </h1>
                <p class="text-gray-600">Manage leave applications, approvals, and tracking</p>
            </div>
            <div class="flex items-center space-x-4 mt-4 md:mt-0">
                <a href="time_attendance.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Attendance
                </a>
                <button onclick="openApplyLeaveModal()"
                    class="px-5 py-2.5 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl hover:opacity-90 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-plus mr-2"></i> Apply for Leave
                </button>
            </div>
        </div>
        
        <!-- Tabs -->
        <div class="flex space-x-2 mb-6 p-2 bg-gray-100 rounded-2xl">
            <button onclick="switchTab('overview')" 
                    class="tab-button active" 
                    id="tab-overview">
                <i class="fas fa-tachometer-alt mr-2"></i> Overview
            </button>
            <button onclick="switchTab('requests')" 
                    class="tab-button" 
                    id="tab-requests">
                <i class="fas fa-list-alt mr-2"></i> Leave Requests
            </button>
            <button onclick="switchTab('calendar')" 
                    class="tab-button" 
                    id="tab-calendar">
                <i class="fas fa-calendar mr-2"></i> Calendar View
            </button>
            <?php if($user_role === 'Admin' || $user_role === 'HR Manager' || $user_role === 'Manager'): ?>
            <button onclick="switchTab('approvals')" 
                    class="tab-button" 
                    id="tab-approvals">
                <i class="fas fa-check-circle mr-2"></i> Approvals
            </button>
            <?php endif; ?>
        </div>
        
        <!-- Tab Content: Overview -->
        <div id="content-overview" class="tab-content">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left Column: Stats & Balance -->
                <div class="space-y-8">
                    <!-- Statistics -->
                    <div class="form-section p-8 border-l-5 border-blue-500">
                        <div class="flex items-center mb-8">
                            <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                                <i class="fas fa-chart-bar"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Leave Statistics</h2>
                                <p class="text-gray-600">Overview of leave requests</p>
                            </div>
                        </div>
                        
                        <div class="grid grid-cols-2 gap-4">
                            <div class="stat-card">
                                <div class="text-3xl font-bold text-blue-600"><?= $stats['total'] ?? 0 ?></div>
                                <div class="text-sm text-gray-600">Total Requests</div>
                            </div>
                            <div class="stat-card">
                                <div class="text-3xl font-bold text-yellow-600"><?= $stats['pending'] ?? 0 ?></div>
                                <div class="text-sm text-gray-600">Pending</div>
                            </div>
                            <div class="stat-card">
                                <div class="text-3xl font-bold text-green-600"><?= $stats['approved'] ?? 0 ?></div>
                                <div class="text-sm text-gray-600">Approved</div>
                            </div>
                            <div class="stat-card">
                                <div class="text-3xl font-bold text-red-600"><?= $stats['rejected'] ?? 0 ?></div>
                                <div class="text-sm text-gray-600">Rejected</div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Leave Balance -->
                    <?php if($leave_balance): ?>
                    <div class="leave-balance-card">
                        <h3 class="text-xl font-bold text-white mb-6">Your Leave Balance</h3>
                        <div class="space-y-4">
                            <?php foreach($leave_balance as $balance): ?>
                                <div class="flex justify-between items-center">
                                    <span class="text-white"><?= $balance['leave_type'] ?></span>
                                    <div class="text-right">
                                        <div class="text-2xl font-bold text-white"><?= $balance['remaining_days'] ?></div>
                                        <div class="text-sm text-blue-200">of <?= $balance['entitled_days'] ?> days</div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Quick Actions -->
                    <div class="form-section p-8 border-l-5 border-green-500">
                        <h3 class="text-xl font-bold text-gray-800 mb-6">Quick Actions</h3>
                        <div class="space-y-3">
                            <button onclick="openApplyLeaveModal()"
                                    class="w-full p-4 rounded-xl border border-gray-200 hover:bg-green-50 hover:border-green-200 transition-all flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-green-100 text-green-600 flex items-center justify-center">
                                        <i class="fas fa-plus"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium text-gray-800">Apply for Leave</div>
                                        <div class="text-xs text-gray-500">Submit new leave request</div>
                                    </div>
                                </div>
                                <i class="fas fa-chevron-right text-gray-400"></i>
                            </button>
                            
                            <a href="?status=Pending"
                               class="w-full p-4 rounded-xl border border-gray-200 hover:bg-yellow-50 hover:border-yellow-200 transition-all flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-yellow-100 text-yellow-600 flex items-center justify-center">
                                        <i class="fas fa-clock"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium text-gray-800">Pending Requests</div>
                                        <div class="text-xs text-gray-500">View pending applications</div>
                                    </div>
                                </div>
                                <i class="fas fa-chevron-right text-gray-400"></i>
                            </a>
                            
                            <a href="reports/leave_report.php"
                               class="w-full p-4 rounded-xl border border-gray-200 hover:bg-blue-50 hover:border-blue-200 transition-all flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center">
                                        <i class="fas fa-file-pdf"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium text-gray-800">Generate Report</div>
                                        <div class="text-xs text-gray-500">Download leave reports</div>
                                    </div>
                                </div>
                                <i class="fas fa-chevron-right text-gray-400"></i>
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Right Column: Recent Requests & Calendar -->
                <div class="lg:col-span-2 space-y-8">
                    <!-- Recent Leave Requests -->
                    <div class="form-section p-8 border-l-5 border-purple-500">
                        <div class="flex items-center justify-between mb-8">
                            <div class="flex items-center">
                                <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                                    <i class="fas fa-history"></i>
                                </div>
                                <div>
                                    <h2 class="text-2xl font-bold text-gray-800">Recent Leave Requests</h2>
                                    <p class="text-gray-600">Latest leave applications</p>
                                </div>
                            </div>
                            <a href="?status=all" class="text-sm text-purple-600 font-medium hover:text-purple-800">
                                View All <i class="fas fa-arrow-right ml-1"></i>
                            </a>
                        </div>
                        
                        <?php if(empty($leave_requests)): ?>
                            <div class="text-center py-12 text-gray-400">
                                <i class="fas fa-clipboard-list text-4xl mb-4"></i>
                                <p>No leave requests found</p>
                            </div>
                        <?php else: ?>
                            <div class="overflow-x-auto">
                                <table class="leave-table">
                                    <thead>
                                        <tr>
                                            <th class="rounded-l-lg">Employee</th>
                                            <th>Leave Type</th>
                                            <th>Date Range</th>
                                            <th>Days</th>
                                            <th>Status</th>
                                            <th class="rounded-r-lg">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach(array_slice($leave_requests, 0, 5) as $request): ?>
                                            <tr>
                                                <td>
                                                    <div class="flex items-center gap-3">
                                                        <div class="w-10 h-10 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center font-bold">
                                                            <?= strtoupper(substr($request['first_name'], 0, 1) . substr($request['last_name'], 0, 1)) ?>
                                                        </div>
                                                        <div>
                                                            <div class="font-bold text-gray-800"><?= htmlspecialchars($request['first_name'] . ' ' . $request['last_name']) ?></div>
                                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($request['employee_code']) ?></div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="font-medium text-gray-800"><?= $request['leave_type'] ?></div>
                                                </td>
                                                <td>
                                                    <div class="space-y-1">
                                                        <div class="date-badge"><?= date('M j, Y', strtotime($request['start_date'])) ?></div>
                                                        <div class="text-xs text-gray-500 text-center">to</div>
                                                        <div class="date-badge"><?= date('M j, Y', strtotime($request['end_date'])) ?></div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="font-bold text-gray-800"><?= $request['total_days'] ?> days</div>
                                                </td>
                                                <td>
                                                    <?php $statusClass = strtolower($request['status']); ?>
                                                    <span class="status-badge status-<?= $statusClass ?>">
                                                        <?= $request['status'] ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="flex gap-2">
                                                        <button onclick="viewLeaveDetails(<?= $request['id'] ?>)"
                                                                class="px-3 py-1 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200 text-sm font-medium">
                                                            <i class="fas fa-eye mr-1"></i> View
                                                        </button>
                                                        <?php if($request['status'] === 'Pending' && ($user_role === 'Admin' || $user_role === 'HR Manager' || $user_role === 'Manager')): ?>
                                                            <button onclick="approveLeave(<?= $request['id'] ?>)"
                                                                    class="px-3 py-1 bg-green-100 text-green-600 rounded-lg hover:bg-green-200 text-sm font-medium">
                                                                <i class="fas fa-check mr-1"></i> Approve
                                                            </button>
                                                            <button onclick="rejectLeave(<?= $request['id'] ?>)"
                                                                    class="px-3 py-1 bg-red-100 text-red-600 rounded-lg hover:bg-red-200 text-sm font-medium">
                                                                <i class="fas fa-times mr-1"></i> Reject
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Upcoming Leave Calendar -->
                    <div class="form-section p-8 border-l-5 border-orange-500">
                        <div class="flex items-center mb-8">
                            <div class="section-icon bg-gradient-to-br from-orange-100 to-orange-300 text-orange-700">
                                <i class="fas fa-calendar"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Upcoming Leave</h2>
                                <p class="text-gray-600">Leave schedule for next 30 days</p>
                            </div>
                        </div>
                        
                        <div id="upcomingLeaveCalendar">
                            <!-- Calendar will be loaded via JavaScript -->
                            <div class="text-center py-12">
                                <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-orange-600 mb-4"></div>
                                <p class="text-gray-500">Loading calendar...</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Tab Content: Leave Requests -->
        <div id="content-requests" class="tab-content hidden">
            <div class="form-section p-8 border-l-5 border-green-500">
                <div class="flex items-center justify-between mb-8">
                    <div class="flex items-center">
                        <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                            <i class="fas fa-list-alt"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Leave Requests</h2>
                            <p class="text-gray-600">View and manage all leave applications</p>
                        </div>
                    </div>
                    
                    <!-- Filters -->
                    <div class="flex gap-2">
                        <select id="statusFilter" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>All Status</option>
                            <option value="Pending" <?= $status_filter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="Approved" <?= $status_filter === 'Approved' ? 'selected' : '' ?>>Approved</option>
                            <option value="Rejected" <?= $status_filter === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                            <option value="Cancelled" <?= $status_filter === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                        
                        <select id="typeFilter" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="all" <?= $type_filter === 'all' ? 'selected' : '' ?>>All Types</option>
                            <?php foreach($leave_types as $type): ?>
                                <option value="<?= $type ?>" <?= $type_filter === $type ? 'selected' : '' ?>><?= $type ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <!-- Date Range Filter -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8 p-4 bg-gray-50 rounded-xl">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Start Date</label>
                        <input type="date" 
                               id="startDateFilter" 
                               value="<?= $start_date ?>"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">End Date</label>
                        <input type="date" 
                               id="endDateFilter" 
                               value="<?= $end_date ?>"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Employee</label>
                        <select id="employeeFilter" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            <option value="">All Employees</option>
                            <?php foreach($employees as $emp): ?>
                                <option value="<?= $emp['id'] ?>" <?= $employee_filter == $emp['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($emp['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button onclick="applyFilters()"
                                class="w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            <i class="fas fa-filter mr-2"></i> Apply Filters
                        </button>
                    </div>
                </div>
                
                <?php if(empty($leave_requests)): ?>
                    <div class="text-center py-12 text-gray-400">
                        <i class="fas fa-clipboard-list text-4xl mb-4"></i>
                        <p>No leave requests found with current filters</p>
                        <button onclick="clearFilters()"
                                class="mt-4 px-4 py-2 bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200">
                            Clear Filters
                        </button>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="leave-table">
                            <thead>
                                <tr>
                                    <th class="rounded-l-lg">Employee</th>
                                    <th>Leave Type</th>
                                    <th>Date Range</th>
                                    <th>Days</th>
                                    <th>Reason</th>
                                    <th>Status</th>
                                    <th>Applied On</th>
                                    <th class="rounded-r-lg">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($leave_requests as $request): ?>
                                    <tr>
                                        <td>
                                            <div class="flex items-center gap-3">
                                                <div class="w-10 h-10 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center font-bold">
                                                    <?= strtoupper(substr($request['first_name'], 0, 1) . substr($request['last_name'], 0, 1)) ?>
                                                </div>
                                                <div>
                                                    <div class="font-bold text-gray-800"><?= htmlspecialchars($request['first_name'] . ' ' . $request['last_name']) ?></div>
                                                    <div class="text-sm text-gray-500"><?= htmlspecialchars($request['employee_code']) ?></div>
                                                    <div class="text-xs text-gray-400"><?= htmlspecialchars($request['department_name']) ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="font-medium text-gray-800"><?= $request['leave_type'] ?></div>
                                        </td>
                                        <td>
                                            <div class="space-y-1">
                                                <div class="date-badge"><?= date('M j', strtotime($request['start_date'])) ?></div>
                                                <div class="text-xs text-gray-500 text-center">to</div>
                                                <div class="date-badge"><?= date('M j, Y', strtotime($request['end_date'])) ?></div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="font-bold text-gray-800"><?= $request['total_days'] ?></div>
                                            <div class="text-xs text-gray-500">day(s)</div>
                                        </td>
                                        <td>
                                            <div class="max-w-xs truncate text-gray-600" title="<?= htmlspecialchars($request['reason']) ?>">
                                                <?= htmlspecialchars($request['reason']) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php $statusClass = strtolower($request['status']); ?>
                                            <span class="status-badge status-<?= $statusClass ?>">
                                                <?= $request['status'] ?>
                                            </span>
                                            <?php if($request['approved_by_first']): ?>
                                                <div class="text-xs text-gray-500 mt-1">
                                                    By: <?= $request['approved_by_first'] . ' ' . $request['approved_by_last'] ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="text-sm text-gray-600">
                                                <?= date('M j, Y', strtotime($request['created_at'])) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="flex gap-2">
                                                <button onclick="viewLeaveDetails(<?= $request['id'] ?>)"
                                                        class="px-3 py-1 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200 text-sm font-medium">
                                                    <i class="fas fa-eye mr-1"></i> View
                                                </button>
                                                <?php if($request['status'] === 'Pending'): ?>
                                                    <?php if($user_role === 'Admin' || $user_role === 'HR Manager' || $user_role === 'Manager'): ?>
                                                        <button onclick="approveLeave(<?= $request['id'] ?>)"
                                                                class="px-3 py-1 bg-green-100 text-green-600 rounded-lg hover:bg-green-200 text-sm font-medium">
                                                            <i class="fas fa-check mr-1"></i> Approve
                                                        </button>
                                                        <button onclick="rejectLeave(<?= $request['id'] ?>)"
                                                                class="px-3 py-1 bg-red-100 text-red-600 rounded-lg hover:bg-red-200 text-sm font-medium">
                                                            <i class="fas fa-times mr-1"></i> Reject
                                                        </button>
                                                    <?php else: ?>
                                                        <button onclick="cancelLeave(<?= $request['id'] ?>)"
                                                                class="px-3 py-1 bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200 text-sm font-medium">
                                                            <i class="fas fa-times mr-1"></i> Cancel
                                                        </button>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <div class="mt-8 flex justify-between items-center">
                        <div class="text-sm text-gray-500">
                            Showing <?= count($leave_requests) ?> leave requests
                        </div>
                        <div class="flex gap-2">
                            <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                <i class="fas fa-chevron-left"></i> Previous
                            </button>
                            <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                Next <i class="fas fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Apply Leave Modal -->
        <div id="applyLeaveModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50 overflow-y-auto">
            <div class="min-h-screen px-4 text-center">
                <div class="inline-block w-full max-w-2xl my-8 text-left align-middle transition-all transform">
                    <div class="form-section p-8">
                        <div class="flex items-center justify-between mb-8">
                            <h3 class="text-2xl font-bold text-gray-800">Apply for Leave</h3>
                            <button onclick="closeApplyLeaveModal()"
                                    class="text-gray-400 hover:text-gray-600">
                                <i class="fas fa-times text-xl"></i>
                            </button>
                        </div>
                        
                        <form method="POST" enctype="multipart/form-data" id="applyLeaveForm">
                            <div class="space-y-6">
                                <?php if($user_role === 'Admin' || $user_role === 'HR Manager'): ?>
                                <div class="input-container">
                                    <label for="modal_employee_id">Employee</label>
                                    <select id="modal_employee_id" name="employee_id" required>
                                        <option value="">Select Employee</option>
                                        <?php foreach($employees as $emp): ?>
                                            <option value="<?= $emp['id'] ?>">
                                                <?= htmlspecialchars($emp['name'] . ' (' . $emp['employee_code'] . ')') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <?php endif; ?>
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div class="input-container">
                                        <label for="leave_type">Leave Type</label>
                                        <select id="leave_type" name="leave_type" required>
                                            <option value="">Select Leave Type</option>
                                            <?php foreach($leave_types as $type): ?>
                                                <option value="<?= $type ?>"><?= $type ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <div class="input-container">
                                        <label for="total_days">Duration (days)</label>
                                        <input type="number" 
                                               id="total_days" 
                                               name="total_days" 
                                               min="0.5" 
                                               step="0.5" 
                                               readonly
                                               class="bg-gray-50">
                                    </div>
                                </div>
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div class="input-container">
                                        <label for="start_date">Start Date</label>
                                        <input type="date" 
                                               id="start_date" 
                                               name="start_date" 
                                               required
                                               min="<?= date('Y-m-d') ?>">
                                    </div>
                                    
                                    <div class="input-container">
                                        <label for="end_date">End Date</label>
                                        <input type="date" 
                                               id="end_date" 
                                               name="end_date" 
                                               required
                                               min="<?= date('Y-m-d') ?>">
                                    </div>
                                </div>
                                
                                <div class="input-container">
                                    <label for="reason">Reason for Leave</label>
                                    <textarea id="reason" 
                                              name="reason" 
                                              rows="3"
                                              placeholder="Please provide details about your leave request"
                                              required></textarea>
                                </div>
                                
                                <div class="input-container">
                                    <label for="attachment">Attachment (Optional)</label>
                                    <input type="file" 
                                           id="attachment" 
                                           name="attachment"
                                           accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                                    <div class="text-xs text-gray-500 mt-2">
                                        Supported formats: PDF, DOC, DOCX, JPG, PNG (Max 5MB)
                                    </div>
                                </div>
                                
                                <!-- Leave Balance Preview -->
                                <div id="leaveBalancePreview" class="p-4 bg-blue-50 rounded-lg hidden">
                                    <h4 class="font-bold text-gray-800 mb-2">Leave Balance Preview</h4>
                                    <div class="text-sm text-gray-600">
                                        Available balance: <span id="availableBalance">0</span> days
                                    </div>
                                </div>
                            </div>
                            
                            <div class="flex justify-end gap-4 mt-8">
                                <button type="button"
                                        onclick="closeApplyLeaveModal()"
                                        class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50">
                                    Cancel
                                </button>
                                
                                <button type="submit"
                                        name="action"
                                        value="apply_leave"
                                        class="px-6 py-3 bg-gradient-to-r from-green-500 to-green-600 text-white rounded-xl hover:opacity-90">
                                    <i class="fas fa-paper-plane mr-2"></i> Submit Application
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Tab Switching
        function switchTab(tabName) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.add('hidden');
            });
            
            // Remove active class from all tabs
            document.querySelectorAll('.tab-button').forEach(button => {
                button.classList.remove('active');
            });
            
            // Show selected tab content
            document.getElementById(`content-${tabName}`).classList.remove('hidden');
            
            // Activate selected tab button
            document.getElementById(`tab-${tabName}`).classList.add('active');
            
            // Load content if needed
            if(tabName === 'calendar') {
                loadLeaveCalendar();
            }
        }
        
        // Modal Functions
        function openApplyLeaveModal() {
            document.getElementById('applyLeaveModal').classList.remove('hidden');
            document.body.style.overflow = 'hidden';
            
            // Set default dates
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('start_date').value = today;
            document.getElementById('end_date').value = today;
            calculateLeaveDays();
        }
        
        function closeApplyLeaveModal() {
            document.getElementById('applyLeaveModal').classList.add('hidden');
            document.body.style.overflow = 'auto';
        }
        
        // Calculate leave days
        function calculateLeaveDays() {
            const startDate = document.getElementById('start_date').value;
            const endDate = document.getElementById('end_date').value;
            
            if (startDate && endDate) {
                const date1 = new Date(startDate);
                const date2 = new Date(endDate);
                const timeDiff = date2.getTime() - date1.getTime();
                const dayDiff = timeDiff / (1000 * 3600 * 24) + 1; // Inclusive
                
                document.getElementById('total_days').value = dayDiff;
                
                // Check leave balance
                checkLeaveBalance(dayDiff);
            }
        }
        
        // Check leave balance
        function checkLeaveBalance(days) {
            // This would be an AJAX call to check balance
            // For now, we'll simulate it
            const balancePreview = document.getElementById('leaveBalancePreview');
            const availableBalance = document.getElementById('availableBalance');
            
            // Simulated balance - in real app, fetch from server
            const simulatedBalance = 15;
            availableBalance.textContent = simulatedBalance;
            
            if (days > simulatedBalance) {
                balancePreview.classList.remove('hidden');
                balancePreview.classList.remove('bg-blue-50');
                balancePreview.classList.add('bg-red-50');
                availableBalance.classList.add('text-red-600');
            } else if (days > 0) {
                balancePreview.classList.remove('hidden');
                balancePreview.classList.remove('bg-red-50');
                balancePreview.classList.add('bg-blue-50');
                availableBalance.classList.remove('text-red-600');
            } else {
                balancePreview.classList.add('hidden');
            }
        }
        
        // Load leave calendar
        function loadLeaveCalendar() {
            const calendarContainer = document.getElementById('upcomingLeaveCalendar');
            
            // Simulate loading data
            setTimeout(() => {
                const today = new Date();
                const next30Days = new Date(today);
                next30Days.setDate(today.getDate() + 30);
                
                // This would be an AJAX call to get leave data
                // For now, we'll show a simple calendar
                calendarContainer.innerHTML = `
                    <div class="text-center">
                        <div class="text-lg font-bold text-gray-800 mb-4">Leave Schedule: ${today.toLocaleDateString()} - ${next30Days.toLocaleDateString()}</div>
                        <div class="grid grid-cols-7 gap-2 mb-4">
                            <div class="text-center font-bold text-gray-600 p-2">Sun</div>
                            <div class="text-center font-bold text-gray-600 p-2">Mon</div>
                            <div class="text-center font-bold text-gray-600 p-2">Tue</div>
                            <div class="text-center font-bold text-gray-600 p-2">Wed</div>
                            <div class="text-center font-bold text-gray-600 p-2">Thu</div>
                            <div class="text-center font-bold text-gray-600 p-2">Fri</div>
                            <div class="text-center font-bold text-gray-600 p-2">Sat</div>
                        </div>
                        <div class="text-gray-500">
                            <i class="fas fa-info-circle mr-2"></i>
                            Calendar view coming soon. Currently showing upcoming leave in table format.
                        </div>
                    </div>
                `;
            }, 1000);
        }
        
        // Filter functions
        function applyFilters() {
            const status = document.getElementById('statusFilter').value;
            const type = document.getElementById('typeFilter').value;
            const startDate = document.getElementById('startDateFilter').value;
            const endDate = document.getElementById('endDateFilter').value;
            const employee = document.getElementById('employeeFilter').value;
            
            let url = 'leave_management.php?';
            if (status !== 'all') url += `status=${status}&`;
            if (type !== 'all') url += `type=${type}&`;
            if (startDate) url += `start_date=${startDate}&`;
            if (endDate) url += `end_date=${endDate}&`;
            if (employee) url += `employee=${employee}&`;
            
            window.location.href = url.slice(0, -1); // Remove trailing & or ?
        }
        
        function clearFilters() {
            window.location.href = 'leave_management.php';
        }
        
        // Leave action functions
        function viewLeaveDetails(leaveId) {
            window.location.href = `view_leave.php?id=${leaveId}`;
        }
        
        function approveLeave(leaveId) {
            if (confirm('Approve this leave request?')) {
                submitLeaveAction(leaveId, 'approve');
            }
        }
        
        function rejectLeave(leaveId) {
            if (confirm('Reject this leave request?')) {
                submitLeaveAction(leaveId, 'reject');
            }
        }
        
        function cancelLeave(leaveId) {
            if (confirm('Cancel this leave request?')) {
                submitLeaveAction(leaveId, 'cancel');
            }
        }
        
        function submitLeaveAction(leaveId, action) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'leave_management.php';
            
            const leaveIdInput = document.createElement('input');
            leaveIdInput.type = 'hidden';
            leaveIdInput.name = 'leave_id';
            leaveIdInput.value = leaveId;
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = action;
            
            form.appendChild(leaveIdInput);
            form.appendChild(actionInput);
            document.body.appendChild(form);
            form.submit();
        }
        
        // Event listeners
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-hide notification
            const notification = document.getElementById('notification');
            if (notification) {
                setTimeout(() => {
                    notification.classList.remove('show');
                    setTimeout(() => notification.remove(), 500);
                }, 5000);
            }
            
            // Setup date calculations
            const startDateInput = document.getElementById('start_date');
            const endDateInput = document.getElementById('end_date');
            
            if (startDateInput && endDateInput) {
                startDateInput.addEventListener('change', calculateLeaveDays);
                endDateInput.addEventListener('change', calculateLeaveDays);
            }
            
            // Setup modal start date minimum
            const modalStartDate = document.getElementById('start_date');
            if (modalStartDate) {
                const today = new Date().toISOString().split('T')[0];
                modalStartDate.min = today;
            }
            
            // Load calendar if on calendar tab
            if (window.location.hash === '#calendar') {
                switchTab('calendar');
            }
        });
        
        // Close modal on escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeApplyLeaveModal();
            }
        });
        
        // Form validation
        document.getElementById('applyLeaveForm')?.addEventListener('submit', function(e) {
            const startDate = document.getElementById('start_date').value;
            const endDate = document.getElementById('end_date').value;
            const reason = document.getElementById('reason').value;
            
            if (!startDate || !endDate || !reason) {
                e.preventDefault();
                alert('Please fill in all required fields');
                return false;
            }
            
            if (new Date(startDate) > new Date(endDate)) {
                e.preventDefault();
                alert('End date cannot be before start date');
                return false;
            }
            
            return true;
        });
    </script>
</body>
</html>