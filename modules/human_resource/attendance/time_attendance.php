<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Time & Attendance - AccuFlow";
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'guest';

// Get current date range
$current_month = date('m');
$current_year = date('Y');
$today = date('Y-m-d');
$first_day = date('Y-m-01');
$last_day = date('Y-m-t');

// Get filter parameters
$filter_month = $_GET['month'] ?? $current_month;
$filter_year = $_GET['year'] ?? $current_year;
$filter_employee = $_GET['employee'] ?? '';
$filter_department = $_GET['department'] ?? '';
$filter_status = $_GET['status'] ?? '';

// Get departments for filter
$departments = [];
$dept_query = $conn->query("SELECT id, department_name FROM departments WHERE status='Active' ORDER BY department_name");
while ($dept = $dept_query->fetch_assoc()) {
    $departments[] = $dept;
}

// Get employees for filter
$employees = [];
$emp_condition = $user_role === 'Admin' || $user_role === 'HR Manager' ? "" : "AND id IN (SELECT employee_id FROM employee_attendance WHERE recorded_by = $user_id)";
$emp_query = $conn->query("SELECT id, CONCAT(first_name, ' ', last_name) as name, employee_code FROM employees WHERE employment_status='Active' $emp_condition ORDER BY first_name");
while ($emp = $emp_query->fetch_assoc()) {
    $employees[] = $emp;
}

// Get attendance statistics
$stats = [];
try {
    // Total active employees
    $total_employees = $conn->query("SELECT COUNT(*) as total FROM employees WHERE employment_status='Active'")->fetch_assoc()['total'] ?? 0;

    // Present today
    $present_today = $conn->query("SELECT COUNT(DISTINCT employee_id) as total FROM employee_attendance WHERE attendance_date='$today' AND status IN ('Present', 'Late', 'Half Day')")->fetch_assoc()['total'] ?? 0;

    // On leave today
    $on_leave = $conn->query("SELECT COUNT(DISTINCT employee_id) as total FROM employee_leave WHERE status='Approved' AND '$today' BETWEEN start_date AND end_date")->fetch_assoc()['total'] ?? 0;

    // Late arrivals today
    $late_today = $conn->query("SELECT COUNT(*) as total FROM employee_attendance WHERE attendance_date='$today' AND status='Late'")->fetch_assoc()['total'] ?? 0;

    // Absent today
    $absent_today = $total_employees - $present_today - $on_leave;

    // This month's attendance rate
    $month_days = cal_days_in_month(CAL_GREGORIAN, $filter_month, $filter_year);
    $working_days = $conn->query("SELECT COUNT(DISTINCT attendance_date) as days FROM employee_attendance WHERE MONTH(attendance_date)=$filter_month AND YEAR(attendance_date)=$filter_year")->fetch_assoc()['days'] ?? 0;
    $total_presents = $conn->query("SELECT COUNT(*) as total FROM employee_attendance WHERE MONTH(attendance_date)=$filter_month AND YEAR(attendance_date)=$filter_year AND status IN ('Present', 'Late', 'Half Day')")->fetch_assoc()['total'] ?? 0;
    $attendance_rate = $working_days > 0 ? round(($total_presents / ($working_days * $total_employees)) * 100, 1) : 0;

    $stats = [
        'total_employees' => $total_employees,
        'present_today' => $present_today,
        'absent_today' => $absent_today > 0 ? $absent_today : 0,
        'on_leave' => $on_leave,
        'late_today' => $late_today,
        'attendance_rate' => $attendance_rate,
        'working_days' => $working_days
    ];
} catch (Exception $e) {
    error_log("Stats error: " . $e->getMessage());
    $stats = [
        'total_employees' => 0,
        'present_today' => 0,
        'absent_today' => 0,
        'on_leave' => 0,
        'late_today' => 0,
        'attendance_rate' => 0,
        'working_days' => 0
    ];
}

// Get recent attendance records
$recent_query = "
    SELECT ea.*, e.first_name, e.last_name, e.employee_code, d.department_name 
    FROM employee_attendance ea
    JOIN employees e ON ea.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    ORDER BY ea.attendance_date DESC, ea.check_in_time DESC 
    LIMIT 20
";
$recent_records = [];
if ($result = $conn->query($recent_query)) {
    while ($row = $result->fetch_assoc()) {
        $recent_records[] = $row;
    }
}

// Get pending leave requests
$pending_leave = [];
$leave_query = "
    SELECT el.*, e.first_name, e.last_name, e.employee_code 
    FROM employee_leave el
    JOIN employees e ON el.employee_id = e.id
    WHERE el.status = 'Pending'
    ORDER BY el.created_at DESC 
    LIMIT 10
";
if ($result = $conn->query($leave_query)) {
    while ($row = $result->fetch_assoc()) {
        $pending_leave[] = $row;
    }
}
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
    <!-- FullCalendar -->
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css" rel="stylesheet">
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        }
        
        .attendance-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }
        
        .attendance-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }
        
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 16px;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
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
        
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .status-present { background: linear-gradient(135deg, #10b981, #34d399); color: white; }
        .status-absent { background: linear-gradient(135deg, #ef4444, #f87171); color: white; }
        .status-late { background: linear-gradient(135deg, #f59e0b, #fbbf24); color: white; }
        .status-leave { background: linear-gradient(135deg, #3b82f6, #60a5fa); color: white; }
        .status-halfday { background: linear-gradient(135deg, #8b5cf6, #a78bfa); color: white; }
        
        .time-chip {
            background: #f3f4f6;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 500;
        }
        
        .action-btn {
            padding: 8px 16px;
            border-radius: 12px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .tab-button {
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .tab-button.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
        }
        
        .filter-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            border: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .calendar-event-present { background-color: #10b981 !important; border-color: #10b981 !important; }
        .calendar-event-absent { background-color: #ef4444 !important; border-color: #ef4444 !important; }
        .calendar-event-late { background-color: #f59e0b !important; border-color: #f59e0b !important; }
        .calendar-event-leave { background-color: #3b82f6 !important; border-color: #3b82f6 !important; }
        .calendar-event-halfday { background-color: #8b5cf6 !important; border-color: #8b5cf6 !important; }
        
        .attendance-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 500;
        }
        
        .progress-bar {
            height: 8px;
            background: #e5e7eb;
            border-radius: 4px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #10b981, #34d399);
            border-radius: 4px;
            transition: width 0.5s ease;
        }
    </style>
</head>
<body class="min-h-screen">

<!-- Main Container -->
<div class="container mx-auto px-4 py-8 max-w-7xl">
    
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800 mb-2 flex items-center gap-3">
                <div class="p-3 rounded-xl bg-gradient-to-br from-blue-100 to-indigo-100 text-blue-600">
                    <i class="fas fa-clock text-xl"></i>
                </div>
                Time & Attendance Management
            </h1>
            <p class="text-gray-600">Track employee attendance, manage leaves, and monitor working hours</p>
        </div>
        <div class="flex gap-3 mt-4 md:mt-0">
            <!-- NEW: Apply for Leave Button -->
            <a href="leave_management.php" class="action-btn bg-gradient-to-r from-green-600 to-green-700 text-white hover:opacity-90">
                <i class="fas fa-paper-plane"></i> Apply for Leave
            </a>
            <a href="add_attendance.php" class="action-btn bg-gradient-to-r from-blue-600 to-blue-700 text-white hover:opacity-90">
                <i class="fas fa-plus"></i> Add Record
            </a>
            <a href="import_attendance.php" class="action-btn border border-gray-300 text-gray-700 hover:bg-gray-50">
                <i class="fas fa-file-import"></i> Import
            </a>
            <a href="reports/attendance_report.php" class="action-btn border border-gray-300 text-gray-700 hover:bg-gray-50">
                <i class="fas fa-chart-bar"></i> Reports
            </a>
        </div>
    </div>
    
    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="stat-card p-6">
            <div class="flex justify-between items-center">
                <div>
                    <p class="text-sm opacity-90">Total Employees</p>
                    <p class="text-2xl font-bold mt-1"><?= $stats['total_employees'] ?></p>
                </div>
                <i class="fas fa-users text-2xl opacity-80"></i>
            </div>
            <div class="mt-4">
                <div class="flex justify-between text-xs opacity-90">
                    <span>Active Today</span>
                    <span><?= $stats['present_today'] ?> / <?= $stats['total_employees'] ?></span>
                </div>
                <div class="progress-bar mt-1">
                    <div class="progress-fill" style="width: <?= $stats['total_employees'] > 0 ? ($stats['present_today'] / $stats['total_employees']) * 100 : 0 ?>%"></div>
                </div>
            </div>
        </div>
        
        <div class="attendance-card p-6">
            <div class="flex justify-between items-center">
                <div>
                    <p class="text-sm text-gray-600">Present Today</p>
                    <p class="text-2xl font-bold text-green-600 mt-1"><?= $stats['present_today'] ?></p>
                </div>
                <div class="p-3 rounded-xl bg-green-100 text-green-600">
                    <i class="fas fa-user-check text-xl"></i>
                </div>
            </div>
            <div class="mt-4 flex items-center text-sm text-gray-500">
                <i class="fas fa-clock mr-2"></i>
                <span>As of <?= date('h:i A') ?></span>
            </div>
        </div>
        
        <div class="attendance-card p-6">
            <div class="flex justify-between items-center">
                <div>
                    <p class="text-sm text-gray-600">Absent Today</p>
                    <p class="text-2xl font-bold text-red-600 mt-1"><?= $stats['absent_today'] ?></p>
                </div>
                <div class="p-3 rounded-xl bg-red-100 text-red-600">
                    <i class="fas fa-user-times text-xl"></i>
                </div>
            </div>
            <div class="mt-4">
                <span class="status-badge status-late"><?= $stats['late_today'] ?> Late</span>
            </div>
        </div>
        
        <div class="attendance-card p-6">
            <div class="flex justify-between items-center">
                <div>
                    <p class="text-sm text-gray-600">On Leave</p>
                    <p class="text-2xl font-bold text-blue-600 mt-1"><?= $stats['on_leave'] ?></p>
                </div>
                <div class="p-3 rounded-xl bg-blue-100 text-blue-600">
                    <i class="fas fa-umbrella-beach text-xl"></i>
                </div>
            </div>
            <div class="mt-4">
                <p class="text-sm text-gray-500">Attendance Rate: <span class="font-semibold text-green-600"><?= $stats['attendance_rate'] ?>%</span></p>
            </div>
        </div>
    </div>
    
    <!-- Tabs Navigation -->
    <div class="flex space-x-2 mb-6 p-2 bg-gray-100 rounded-2xl">
        <button onclick="switchTab('dashboard')" class="tab-button active" id="tab-dashboard">
            <i class="fas fa-tachometer-alt mr-2"></i> Dashboard
        </button>
        <button onclick="switchTab('attendance')" class="tab-button" id="tab-attendance">
            <i class="fas fa-calendar-check mr-2"></i> Attendance Register
        </button>
        <button onclick="switchTab('leave')" class="tab-button" id="tab-leave">
            <i class="fas fa-calendar-alt mr-2"></i> Leave Management
        </button>
        <button onclick="switchTab('calendar')" class="tab-button" id="tab-calendar">
            <i class="fas fa-calendar mr-2"></i> Calendar View
        </button>
    </div>
    
    <!-- Filter Section -->
    <div class="filter-card p-6 mb-8">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Month & Year</label>
                <div class="flex gap-2">
                    <select name="month" class="w-full border border-gray-300 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?= $m ?>" <?= $m == $filter_month ? 'selected' : '' ?>>
                                    <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                                </option>
                        <?php endfor; ?>
                    </select>
                    <select name="year" class="w-full border border-gray-300 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <?php for ($y = 2022; $y <= date('Y') + 1; $y++): ?>
                                <option value="<?= $y ?>" <?= $y == $filter_year ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Employee</label>
                <select name="employee" class="w-full border border-gray-300 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="">All Employees</option>
                    <?php foreach ($employees as $emp): ?>
                            <option value="<?= $emp['id'] ?>" <?= $emp['id'] == $filter_employee ? 'selected' : '' ?>>
                                <?= htmlspecialchars($emp['employee_code'] . ' - ' . $emp['name']) ?>
                            </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Department</label>
                <select name="department" class="w-full border border-gray-300 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $dept): ?>
                            <option value="<?= $dept['id'] ?>" <?= $dept['id'] == $filter_department ? 'selected' : '' ?>>
                                <?= htmlspecialchars($dept['department_name']) ?>
                            </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                <select name="status" class="w-full border border-gray-300 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="">All Status</option>
                    <option value="Present" <?= $filter_status == 'Present' ? 'selected' : '' ?>>Present</option>
                    <option value="Absent" <?= $filter_status == 'Absent' ? 'selected' : '' ?>>Absent</option>
                    <option value="Late" <?= $filter_status == 'Late' ? 'selected' : '' ?>>Late</option>
                    <option value="On Leave" <?= $filter_status == 'On Leave' ? 'selected' : '' ?>>On Leave</option>
                    <option value="Half Day" <?= $filter_status == 'Half Day' ? 'selected' : '' ?>>Half Day</option>
                </select>
            </div>
            
            <div class="md:col-span-4 flex justify-end gap-2">
                <button type="submit" class="action-btn bg-gradient-to-r from-blue-600 to-blue-700 text-white hover:opacity-90">
                    <i class="fas fa-filter"></i> Apply Filters
                </button>
                <a href="time_attendance.php" class="action-btn border border-gray-300 text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-redo"></i> Reset
                </a>
            </div>
        </form>
    </div>
    
    <!-- Tab Content: Dashboard -->
    <div id="content-dashboard" class="tab-content">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Left Column: Recent Attendance -->
            <div class="lg:col-span-2">
                <div class="attendance-card p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-xl font-bold text-gray-800">
                            <i class="fas fa-history text-blue-600 mr-2"></i> Recent Attendance
                        </h3>
                        <a href="attendance_register.php" class="text-sm text-blue-600 font-medium hover:text-blue-800">
                            View All <i class="fas fa-arrow-right ml-1"></i>
                        </a>
                    </div>
                    
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th class="py-3 px-4 text-left text-sm font-medium text-gray-700 rounded-l-lg">Employee</th>
                                    <th class="py-3 px-4 text-left text-sm font-medium text-gray-700">Date</th>
                                    <th class="py-3 px-4 text-left text-sm font-medium text-gray-700">Time In/Out</th>
                                    <th class="py-3 px-4 text-left text-sm font-medium text-gray-700">Hours</th>
                                    <th class="py-3 px-4 text-left text-sm font-medium text-gray-700 rounded-r-lg">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php if (empty($recent_records)): ?>
                                        <tr>
                                            <td colspan="5" class="py-8 text-center text-gray-500">
                                                <i class="fas fa-clipboard-list text-3xl mb-3"></i>
                                                <p>No attendance records found</p>
                                            </td>
                                        </tr>
                                <?php else: ?>
                                        <?php foreach ($recent_records as $record): ?>
                                                <tr class="hover:bg-gray-50">
                                                    <td class="py-3 px-4">
                                                        <div class="flex items-center">
                                                            <div class="w-8 h-8 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center mr-3">
                                                                <i class="fas fa-user"></i>
                                                            </div>
                                                            <div>
                                                                <p class="font-medium text-gray-800"><?= htmlspecialchars($record['first_name'] . ' ' . $record['last_name']) ?></p>
                                                                <p class="text-xs text-gray-500"><?= htmlspecialchars($record['employee_code']) ?></p>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="py-3 px-4">
                                                        <div class="time-chip">
                                                            <?= date('d M Y', strtotime($record['attendance_date'])) ?>
                                                        </div>
                                                    </td>
                                                    <td class="py-3 px-4">
                                                        <div class="space-y-1">
                                                            <div class="text-sm">
                                                                <span class="text-gray-600">In:</span>
                                                                <span class="font-medium"><?= $record['check_in_time'] ? date('h:i A', strtotime($record['check_in_time'])) : '--:--' ?></span>
                                                            </div>
                                                            <div class="text-sm">
                                                                <span class="text-gray-600">Out:</span>
                                                                <span class="font-medium"><?= $record['check_out_time'] ? date('h:i A', strtotime($record['check_out_time'])) : '--:--' ?></span>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="py-3 px-4">
                                                        <span class="font-medium"><?= $record['total_hours'] ?: '0.00' ?> hrs</span>
                                                    </td>
                                                    <td class="py-3 px-4">
                                                        <?php $status_class = strtolower(str_replace(' ', '', $record['status'])); ?>
                                                        <span class="status-badge status-<?= $status_class ?>">
                                                            <?= $record['status'] ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                        <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Right Column: Quick Actions & Pending Leave -->
            <div class="space-y-6">
                <!-- Quick Actions -->
                <div class="attendance-card p-6">
                    <h3 class="text-xl font-bold text-gray-800 mb-6">
                        <i class="fas fa-bolt text-yellow-600 mr-2"></i> Quick Actions
                    </h3>
                    <div class="space-y-3">
                        <!-- NEW: Apply for Leave Button in Quick Actions -->
                        <a href="leave_management.php" class="flex items-center p-4 rounded-xl border border-gray-200 hover:bg-green-50 hover:border-green-200 transition-all">
                            <div class="w-10 h-10 rounded-lg bg-gradient-to-r from-green-500 to-green-600 flex items-center justify-center mr-3">
                                <i class="fas fa-paper-plane text-white"></i>
                            </div>
                            <div class="flex-1">
                                <p class="font-medium text-gray-800">Apply for Leave</p>
                                <p class="text-xs text-gray-500">Submit new leave request</p>
                            </div>
                            <i class="fas fa-chevron-right text-gray-400"></i>
                        </a>
                        
                        <a href="mark_attendance.php" class="flex items-center p-4 rounded-xl border border-gray-200 hover:bg-blue-50 hover:border-blue-200 transition-all">
                            <div class="w-10 h-10 rounded-lg bg-gradient-to-r from-blue-500 to-blue-600 flex items-center justify-center mr-3">
                                <i class="fas fa-user-check text-white"></i>
                            </div>
                            <div class="flex-1">
                                <p class="font-medium text-gray-800">Mark Attendance</p>
                                <p class="text-xs text-gray-500">Record daily attendance</p>
                            </div>
                            <i class="fas fa-chevron-right text-gray-400"></i>
                        </a>
                        
                        <a href="approve_leave.php" class="flex items-center p-4 rounded-xl border border-gray-200 hover:bg-green-50 hover:border-green-200 transition-all">
                            <div class="w-10 h-10 rounded-lg bg-gradient-to-r from-green-500 to-green-600 flex items-center justify-center mr-3">
                                <i class="fas fa-calendar-check text-white"></i>
                            </div>
                            <div class="flex-1">
                                <p class="font-medium text-gray-800">Approve Leave</p>
                                <p class="text-xs text-gray-500">Pending: <?= count($pending_leave) ?> requests</p>
                            </div>
                            <i class="fas fa-chevron-right text-gray-400"></i>
                        </a>
                        
                        <a href="generate_report.php" class="flex items-center p-4 rounded-xl border border-gray-200 hover:bg-purple-50 hover:border-purple-200 transition-all">
                            <div class="w-10 h-10 rounded-lg bg-gradient-to-r from-purple-500 to-purple-600 flex items-center justify-center mr-3">
                                <i class="fas fa-file-pdf text-white"></i>
                            </div>
                            <div class="flex-1">
                                <p class="font-medium text-gray-800">Generate Report</p>
                                <p class="text-xs text-gray-500">Monthly attendance report</p>
                            </div>
                            <i class="fas fa-chevron-right text-gray-400"></i>
                        </a>
                    </div>
                </div>
                
                <!-- Pending Leave Requests -->
                <div class="attendance-card p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-xl font-bold text-gray-800">
                            <i class="fas fa-clock text-orange-600 mr-2"></i> Pending Leave
                        </h3>
                        <span class="bg-red-100 text-red-600 text-xs font-medium px-3 py-1 rounded-full">
                            <?= count($pending_leave) ?> Pending
                        </span>
                    </div>
                    
                    <div class="space-y-4">
                        <?php if (empty($pending_leave)): ?>
                                <div class="text-center py-6 text-gray-500">
                                    <i class="fas fa-check-circle text-3xl mb-2 text-green-500"></i>
                                    <p>No pending leave requests</p>
                                </div>
                        <?php else: ?>
                                <?php foreach (array_slice($pending_leave, 0, 5) as $leave): ?>
                                        <div class="p-4 border border-gray-200 rounded-xl hover:bg-gray-50">
                                            <div class="flex justify-between items-start mb-2">
                                                <div>
                                                    <p class="font-medium text-gray-800"><?= htmlspecialchars($leave['first_name'] . ' ' . $leave['last_name']) ?></p>
                                                    <p class="text-xs text-gray-500"><?= htmlspecialchars($leave['employee_code']) ?></p>
                                                </div>
                                                <span class="bg-yellow-100 text-yellow-600 text-xs font-medium px-2 py-1 rounded">
                                                    Pending
                                                </span>
                                            </div>
                                            <div class="flex items-center text-sm text-gray-600">
                                                <i class="fas fa-calendar-alt mr-2"></i>
                                                <span><?= date('d M Y', strtotime($leave['start_date'])) ?> - <?= date('d M Y', strtotime($leave['end_date'])) ?></span>
                                            </div>
                                            <div class="mt-2 flex justify-between">
                                                <span class="text-sm text-gray-500"><?= $leave['leave_type'] ?></span>
                                                <a href="view_leave.php?id=<?= $leave['id'] ?>" class="text-xs text-blue-600 hover:text-blue-800">
                                                    Review <i class="fas fa-arrow-right ml-1"></i>
                                                </a>
                                            </div>
                                        </div>
                                <?php endforeach; ?>
                                <?php if (count($pending_leave) > 5): ?>
                                        <div class="text-center pt-4">
                                            <a href="leave_management.php?status=Pending" class="text-sm text-blue-600 font-medium hover:text-blue-800">
                                                View All <?= count($pending_leave) ?> Requests <i class="fas fa-arrow-right ml-1"></i>
                                            </a>
                                        </div>
                                <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Tab Content: Attendance Register -->
    <div id="content-attendance" class="tab-content hidden">
        <div class="attendance-card p-6">
            <div class="flex justify-between items-center mb-6">
                <h3 class="text-xl font-bold text-gray-800">
                    <i class="fas fa-calendar-check text-green-600 mr-2"></i> Attendance Register
                </h3>
                <div class="flex gap-2">
                    <!-- NEW: Quick Leave Request Button -->
                    <a href="leave_management.php" class="action-btn bg-gradient-to-r from-green-600 to-green-700 text-white hover:opacity-90">
                        <i class="fas fa-paper-plane"></i> Request Leave
                    </a>
                    <button onclick="printAttendance()" class="action-btn border border-gray-300 text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-print"></i> Print
                    </button>
                    <a href="export_attendance.php" class="action-btn border border-gray-300 text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-file-export"></i> Export
                    </a>
                </div>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full attendance-table">
                    <thead>
                        <tr>
                            <th class="py-3 px-4 text-left rounded-l-lg">Employee</th>
                            <th class="py-3 px-4 text-left">Department</th>
                            <th class="py-3 px-4 text-left">Date</th>
                            <th class="py-3 px-4 text-left">In Time</th>
                            <th class="py-3 px-4 text-left">Out Time</th>
                            <th class="py-3 px-4 text-left">Total Hours</th>
                            <th class="py-3 px-4 text-left">Status</th>
                            <th class="py-3 px-4 text-left rounded-r-lg">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Attendance data will be loaded via AJAX -->
                    </tbody>
                </table>
            </div>
            
            <div id="attendance-loading" class="text-center py-8">
                <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600 mb-4"></div>
                <p>Loading attendance data...</p>
            </div>
        </div>
    </div>
    
    <!-- Tab Content: Leave Management -->
    <div id="content-leave" class="tab-content hidden">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <div class="lg:col-span-2">
                <div class="attendance-card p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-xl font-bold text-gray-800">
                            <i class="fas fa-calendar-alt text-blue-600 mr-2"></i> Leave Requests
                        </h3>
                        <div class="flex gap-2">
                            <select id="leave-filter" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="all">All Leave</option>
                                <option value="pending">Pending</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                            </select>
                            <!-- Updated: Link to leave_management.php with modal trigger -->
                            <a href="leave_management.php" onclick="openApplyLeaveModal(event)" class="action-btn bg-gradient-to-r from-green-600 to-green-700 text-white hover:opacity-90">
                                <i class="fas fa-plus"></i> Apply for Leave
                            </a>
                        </div>
                    </div>
                    
                    <div id="leave-content">
                        <!-- Leave content loaded via AJAX -->
                    </div>
                </div>
            </div>
            
            <div>
                <div class="attendance-card p-6">
                    <h3 class="text-xl font-bold text-gray-800 mb-6">
                        <i class="fas fa-chart-pie text-purple-600 mr-2"></i> Leave Summary
                    </h3>
                    <div id="leave-summary">
                        <!-- Leave summary loaded via AJAX -->
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Tab Content: Calendar View -->
    <div id="content-calendar" class="tab-content hidden">
        <div class="attendance-card p-6">
            <div class="flex justify-between items-center mb-6">
                <h3 class="text-xl font-bold text-gray-800">
                    <i class="fas fa-calendar text-red-600 mr-2"></i> Attendance Calendar
                </h3>
                <div class="flex gap-2">
                    <!-- NEW: Quick Leave Request Button in Calendar View -->
                    <a href="leave_management.php" class="action-btn bg-gradient-to-r from-green-600 to-green-700 text-white hover:opacity-90">
                        <i class="fas fa-paper-plane"></i> Request Leave
                    </a>
                    <button id="prev-month" class="action-btn border border-gray-300 text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-chevron-left"></i> Prev
                    </button>
                    <button id="next-month" class="action-btn border border-gray-300 text-gray-700 hover:bg-gray-50">
                        Next <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            </div>
            
            <div id="calendar" class="h-[600px]"></div>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js"></script>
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
        if(tabName === 'attendance') {
            loadAttendanceData();
        } else if(tabName === 'leave') {
            loadLeaveData();
            loadLeaveSummary();
        } else if(tabName === 'calendar') {
            initCalendar();
        }
    }
    
    // Load Attendance Data
    function loadAttendanceData() {
        const loading = document.getElementById('attendance-loading');
        const tbody = document.querySelector('#content-attendance tbody');
        
        // Show loading
        loading.classList.remove('hidden');
        tbody.innerHTML = '';
        
        // Build query parameters
        const params = new URLSearchParams({
            month: '<?= $filter_month ?>',
            year: '<?= $filter_year ?>',
            employee: '<?= $filter_employee ?>',
            department: '<?= $filter_department ?>',
            status: '<?= $filter_status ?>',
            ajax: '1'
        });
        
        fetch(`attendance_data.php?${params}`)
            .then(response => response.json())
            .then(data => {
                loading.classList.add('hidden');
                
                if(data.length === 0) {
                    tbody.innerHTML = `
                        <tr>
                            <td colspan="8" class="py-8 text-center text-gray-500">
                                <i class="fas fa-clipboard-list text-3xl mb-3"></i>
                                <p>No attendance records found</p>
                            </td>
                        </tr>
                    `;
                    return;
                }
                
                data.forEach(record => {
                    const statusClass = record.status.toLowerCase().replace(' ', '');
                    const row = `
                        <tr class="hover:bg-gray-50">
                            <td class="py-3 px-4 border-b">
                                <div class="flex items-center">
                                    <div class="w-8 h-8 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center mr-3">
                                        <i class="fas fa-user"></i>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-800">${record.name}</p>
                                        <p class="text-xs text-gray-500">${record.employee_code}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 px-4 border-b">${record.department || '-'}</td>
                            <td class="py-3 px-4 border-b">
                                <div class="time-chip">
                                    ${new Date(record.attendance_date).toLocaleDateString('en-US', { day: '2-digit', month: 'short', year: 'numeric' })}
                                </div>
                            </td>
                            <td class="py-3 px-4 border-b">
                                ${record.check_in_time ? new Date('1970-01-01T' + record.check_in_time).toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' }) : '--:--'}
                            </td>
                            <td class="py-3 px-4 border-b">
                                ${record.check_out_time ? new Date('1970-01-01T' + record.check_out_time).toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' }) : '--:--'}
                            </td>
                            <td class="py-3 px-4 border-b">
                                <span class="font-medium">${record.total_hours || '0.00'} hrs</span>
                            </td>
                            <td class="py-3 px-4 border-b">
                                <span class="status-badge status-${statusClass}">${record.status}</span>
                            </td>
                            <td class="py-3 px-4 border-b">
                                <div class="flex gap-2">
                                    <button onclick="editAttendance(${record.id})" class="text-blue-600 hover:text-blue-800" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button onclick="deleteAttendance(${record.id})" class="text-red-600 hover:text-red-800" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    `;
                    tbody.innerHTML += row;
                });
            })
            .catch(error => {
                console.error('Error loading attendance data:', error);
                loading.classList.add('hidden');
                tbody.innerHTML = `
                    <tr>
                        <td colspan="8" class="py-8 text-center text-red-500">
                            <i class="fas fa-exclamation-triangle text-3xl mb-3"></i>
                            <p>Error loading data. Please try again.</p>
                        </td>
                    </tr>
                `;
            });
    }
    
    // Load Leave Data
    function loadLeaveData(filter = 'all') {
        const leaveContent = document.getElementById('leave-content');
        leaveContent.innerHTML = `
            <div class="text-center py-8">
                <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600 mb-4"></div>
                <p>Loading leave data...</p>
            </div>
        `;
        
        fetch(`leave_data.php?filter=${filter}`)
            .then(response => response.json())
            .then(data => {
                if(data.length === 0) {
                    leaveContent.innerHTML = `
                        <div class="text-center py-8 text-gray-500">
                            <i class="fas fa-check-circle text-3xl mb-3 text-green-500"></i>
                            <p>No leave requests found</p>
                        </div>
                    `;
                    return;
                }
                
                let html = '<div class="space-y-4">';
                data.forEach(leave => {
                    const statusColor = leave.status === 'Approved' ? 'green' : 
                                      leave.status === 'Rejected' ? 'red' : 'yellow';
                    const statusIcon = leave.status === 'Approved' ? 'fa-check-circle' :
                                     leave.status === 'Rejected' ? 'fa-times-circle' : 'fa-clock';
                    
                    html += `
                        <div class="p-4 border border-gray-200 rounded-xl hover:bg-gray-50">
                            <div class="flex justify-between items-start mb-3">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center mr-3">
                                        <i class="fas fa-user"></i>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-800">${leave.employee_name}</p>
                                        <p class="text-xs text-gray-500">${leave.employee_code} • ${leave.leave_type}</p>
                                    </div>
                                </div>
                                <span class="bg-${statusColor}-100 text-${statusColor}-600 text-xs font-medium px-2 py-1 rounded flex items-center">
                                    <i class="fas ${statusIcon} mr-1"></i> ${leave.status}
                                </span>
                            </div>
                            
                            <div class="grid grid-cols-2 gap-4 mb-3">
                                <div class="flex items-center text-sm text-gray-600">
                                    <i class="fas fa-calendar-alt mr-2"></i>
                                    <span>${new Date(leave.start_date).toLocaleDateString('en-US', { day: '2-digit', month: 'short', year: 'numeric' })}</span>
                                </div>
                                <div class="flex items-center text-sm text-gray-600">
                                    <i class="fas fa-calendar-alt mr-2"></i>
                                    <span>${new Date(leave.end_date).toLocaleDateString('en-US', { day: '2-digit', month: 'short', year: 'numeric' })}</span>
                                </div>
                            </div>
                            
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-500">${leave.total_days} day(s)</span>
                                <div class="flex gap-2">
                                    <button onclick="viewLeave(${leave.id})" class="text-xs text-blue-600 hover:text-blue-800 px-3 py-1 border border-blue-200 rounded-lg">
                                        <i class="fas fa-eye mr-1"></i> View
                                    </button>
                                    ${leave.status === 'Pending' ? `
                                        <button onclick="approveLeave(${leave.id})" class="text-xs text-green-600 hover:text-green-800 px-3 py-1 border border-green-200 rounded-lg">
                                            <i class="fas fa-check mr-1"></i> Approve
                                        </button>
                                        <button onclick="rejectLeave(${leave.id})" class="text-xs text-red-600 hover:text-red-800 px-3 py-1 border border-red-200 rounded-lg">
                                            <i class="fas fa-times mr-1"></i> Reject
                                        </button>
                                    ` : ''}
                                </div>
                            </div>
                        </div>
                    `;
                });
                html += '</div>';
                leaveContent.innerHTML = html;
            })
            .catch(error => {
                console.error('Error loading leave data:', error);
                leaveContent.innerHTML = `
                    <div class="text-center py-8 text-red-500">
                        <i class="fas fa-exclamation-triangle text-3xl mb-3"></i>
                        <p>Error loading leave data. Please try again.</p>
                    </div>
                `;
            });
    }
    
    // Load Leave Summary
    function loadLeaveSummary() {
        const leaveSummary = document.getElementById('leave-summary');
        leaveSummary.innerHTML = `
            <div class="text-center py-8">
                <div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-blue-600"></div>
            </div>
        `;
        
        fetch('leave_summary.php')
            .then(response => response.json())
            .then(data => {
                let html = '';
                
                // Leave types summary
                if(data.by_type && data.by_type.length > 0) {
                    html += '<div class="space-y-4">';
                    data.by_type.forEach(type => {
                        const percentage = type.total > 0 ? Math.round((type.approved / type.total) * 100) : 0;
                        html += `
                            <div>
                                <div class="flex justify-between text-sm mb-1">
                                    <span class="font-medium">${type.leave_type}</span>
                                    <span>${type.approved}/${type.total}</span>
                                </div>
                                <div class="progress-bar">
                                    <div class="progress-fill" style="width: ${percentage}%"></div>
                                </div>
                            </div>
                        `;
                    });
                    html += '</div>';
                }
                
                // Overall stats
                if(data.overall) {
                    html += `
                        <div class="mt-6 pt-6 border-t border-gray-200">
                            <div class="grid grid-cols-2 gap-4">
                                <div class="text-center">
                                    <p class="text-2xl font-bold text-green-600">${data.overall.approved || 0}</p>
                                    <p class="text-xs text-gray-500">Approved</p>
                                </div>
                                <div class="text-center">
                                    <p class="text-2xl font-bold text-red-600">${data.overall.rejected || 0}</p>
                                    <p class="text-xs text-gray-500">Rejected</p>
                                </div>
                                <div class="text-center">
                                    <p class="text-2xl font-bold text-yellow-600">${data.overall.pending || 0}</p>
                                    <p class="text-xs text-gray-500">Pending</p>
                                </div>
                                <div class="text-center">
                                    <p class="text-2xl font-bold text-blue-600">${data.overall.total || 0}</p>
                                    <p class="text-xs text-gray-500">Total</p>
                                </div>
                            </div>
                        </div>
                    `;
                }
                
                leaveSummary.innerHTML = html || '<p class="text-gray-500 text-center py-4">No data available</p>';
            })
            .catch(error => {
                console.error('Error loading leave summary:', error);
                leaveSummary.innerHTML = '<p class="text-red-500 text-center py-4">Error loading summary</p>';
            });
    }
    
    // Initialize Calendar
    function initCalendar() {
        const calendarEl = document.getElementById('calendar');
        const calendar = new FullCalendar.Calendar(calendarEl, {
            initialView: 'dayGridMonth',
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,timeGridDay'
            },
            events: function(fetchInfo, successCallback, failureCallback) {
                fetch(`calendar_data.php?start=${fetchInfo.startStr}&end=${fetchInfo.endStr}`)
                    .then(response => response.json())
                    .then(data => {
                        const events = data.map(event => ({
                            title: event.title,
                            start: event.start,
                            end: event.end,
                            backgroundColor: getStatusColor(event.status),
                            borderColor: getStatusColor(event.status),
                            textColor: 'white',
                            extendedProps: {
                                status: event.status,
                                employee: event.employee
                            }
                        }));
                        successCallback(events);
                    })
                    .catch(failureCallback);
            },
            eventClick: function(info) {
                alert(`Attendance: ${info.event.title}\nStatus: ${info.event.extendedProps.status}\nDate: ${info.event.start.toLocaleDateString()}`);
            },
            eventDidMount: function(info) {
                info.el.title = `${info.event.title} - ${info.event.extendedProps.status}`;
            }
        });
        
        calendar.render();
        
        // Navigation buttons
        document.getElementById('prev-month').addEventListener('click', () => {
            calendar.prev();
        });
        
        document.getElementById('next-month').addEventListener('click', () => {
            calendar.next();
        });
    }
    
    function getStatusColor(status) {
        const colors = {
            'Present': '#10b981',
            'Absent': '#ef4444',
            'Late': '#f59e0b',
            'On Leave': '#3b82f6',
            'Half Day': '#8b5cf6'
        };
        return colors[status] || '#6b7280';
    }
    
    // Event Listeners
    document.addEventListener('DOMContentLoaded', function() {
        // Leave filter change
        document.getElementById('leave-filter')?.addEventListener('change', function(e) {
            loadLeaveData(e.target.value);
        });
        
        // Print attendance
        window.printAttendance = function() {
            window.print();
        };
        
        // Function to open leave management modal (if your leave_management.php has one)
        window.openApplyLeaveModal = function(event) {
            if (event) {
                event.preventDefault();
            }
            // Redirect to leave_management.php - it has its own modal
            window.location.href = 'leave_management.php';
        };
    });
    
    // Action Functions
    function editAttendance(id) {
        window.location.href = `edit_attendance.php?id=${id}`;
    }
    
    function deleteAttendance(id) {
        if(confirm('Are you sure you want to delete this attendance record?')) {
            fetch(`delete_attendance.php?id=${id}`, { method: 'POST' })
                .then(response => response.json())
                .then(data => {
                    if(data.success) {
                        alert('Attendance record deleted successfully');
                        loadAttendanceData();
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    alert('Error deleting attendance record');
                    console.error(error);
                });
        }
    }
    
    function viewLeave(id) {
        window.location.href = `view_leave.php?id=${id}`;
    }
    
    function approveLeave(id) {
        if(confirm('Approve this leave request?')) {
            updateLeaveStatus(id, 'Approved');
        }
    }
    
    function rejectLeave(id) {
        if(confirm('Reject this leave request?')) {
            updateLeaveStatus(id, 'Rejected');
        }
    }
    
    function updateLeaveStatus(id, status) {
        fetch(`update_leave.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                id: id,
                status: status,
                approved_by: <?= $user_id ?>
            })
        })
        .then(response => response.json())
        .then(data => {
            if(data.success) {
                alert(`Leave request ${status.toLowerCase()} successfully`);
                loadLeaveData();
                loadLeaveSummary();
            } else {
                alert('Error: ' + data.message);
            }
        })
        .catch(error => {
            alert('Error updating leave request');
            console.error(error);
        });
    }
</script>
</body>
</html>