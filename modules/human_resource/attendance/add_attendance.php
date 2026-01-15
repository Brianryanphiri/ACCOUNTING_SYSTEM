<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'guest';
$current_time = date('H:i:s');
$current_date = date('Y-m-d');
$today = date('l, F j, Y');

// Check if user is an employee
$employee_id = null;
$employee_name = '';
$employee_code = '';

if ($user_role === 'Employee') {
    $stmt = $conn->prepare("SELECT id, CONCAT(first_name, ' ', last_name) as name, employee_code FROM employees WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($employee = $result->fetch_assoc()) {
        $employee_id = $employee['id'];
        $employee_name = $employee['name'];
        $employee_code = $employee['employee_code'];
    }
}

// Check if attendance already marked for today
$attendance_marked = false;
$check_in_time = null;
$check_out_time = null;
$today_status = null;

if ($employee_id) {
    $check_stmt = $conn->prepare("SELECT check_in_time, check_out_time, status FROM employee_attendance WHERE employee_id = ? AND attendance_date = ?");
    $check_stmt->bind_param("is", $employee_id, $current_date);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    if ($attendance = $check_result->fetch_assoc()) {
        $attendance_marked = true;
        $check_in_time = $attendance['check_in_time'];
        $check_out_time = $attendance['check_out_time'];
        $today_status = $attendance['status'];
    }
}

// Get recent check-ins for display
$recent_checkins = [];
$recent_query = "
    SELECT ea.*, e.first_name, e.last_name, e.employee_code, d.department_name 
    FROM employee_attendance ea
    JOIN employees e ON ea.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE DATE(ea.attendance_date) = ?
    ORDER BY ea.check_in_time DESC 
    LIMIT 10
";
$recent_stmt = $conn->prepare($recent_query);
$recent_stmt->bind_param("s", $current_date);
$recent_stmt->execute();
$recent_result = $recent_stmt->get_result();
while ($row = $recent_result->fetch_assoc()) {
    $recent_checkins[] = $row;
}

// Get employees for bulk attendance (admin/manager)
$employees = [];
if ($user_role === 'Admin' || $user_role === 'HR Manager' || $user_role === 'Manager') {
    $emp_query = "
        SELECT e.id, e.employee_code, e.first_name, e.last_name, 
               d.department_name, e.position_title,
               CASE 
                   WHEN EXISTS (
                       SELECT 1 FROM employee_attendance ea 
                       WHERE ea.employee_id = e.id AND ea.attendance_date = ?
                   ) THEN 1
                   ELSE 0
               END as attendance_marked
        FROM employees e
        LEFT JOIN departments d ON e.department_id = d.id
        WHERE e.employment_status = 'Active'
        ORDER BY e.first_name, e.last_name
    ";
    $emp_stmt = $conn->prepare($emp_query);
    $emp_stmt->bind_param("s", $current_date);
    $emp_stmt->execute();
    $emp_result = $emp_stmt->get_result();

    while ($emp = $emp_result->fetch_assoc()) {
        $employees[] = $emp;
    }
}

// Process attendance submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'check_in' || $action === 'check_out') {
        $employee_id = $_POST['employee_id'] ?? $user_id;
        $attendance_method = $_POST['attendance_method'] ?? 'Manual';
        $employee_code_input = $_POST['employee_code'] ?? '';
        $notes = $_POST['notes'] ?? '';

        // If employee code provided, look up employee
        if (!empty($employee_code_input)) {
            $lookup_stmt = $conn->prepare("SELECT id FROM employees WHERE employee_code = ? AND employment_status = 'Active'");
            $lookup_stmt->bind_param("s", $employee_code_input);
            $lookup_stmt->execute();
            $lookup_result = $lookup_stmt->get_result();
            if ($lookup = $lookup_result->fetch_assoc()) {
                $employee_id = $lookup['id'];
            }
        }

        try {
            // Check if attendance record exists for today
            $check_stmt = $conn->prepare("SELECT id, check_in_time, check_out_time FROM employee_attendance WHERE employee_id = ? AND attendance_date = ?");
            $check_stmt->bind_param("is", $employee_id, $current_date);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();

            if ($action === 'check_in') {
                // Check if already checked in
                if ($check_result->num_rows > 0) {
                    $attendance = $check_result->fetch_assoc();
                    if ($attendance['check_in_time']) {
                        $error_message = "Already checked in at " . date('h:i A', strtotime($attendance['check_in_time']));
                    } else {
                        // Update check-in time
                        $update_stmt = $conn->prepare("UPDATE employee_attendance SET check_in_time = ?, recorded_by = ?, attendance_method = ?, notes = ? WHERE id = ?");
                        $update_stmt->bind_param("sissi", $current_time, $user_id, $attendance_method, $notes, $attendance['id']);
                        if ($update_stmt->execute()) {
                            $success_message = "Check-in recorded successfully!";
                            $attendance_marked = true;
                            $check_in_time = $current_time;
                        }
                    }
                } else {
                    // Insert new attendance record
                    $insert_stmt = $conn->prepare("
                        INSERT INTO employee_attendance 
                        (employee_id, attendance_date, check_in_time, status, 
                         recorded_by, attendance_method, notes, created_at)
                        VALUES (?, ?, ?, 'Present', ?, ?, ?, NOW())
                    ");
                    $insert_stmt->bind_param("isssss", $employee_id, $current_date, $current_time, $user_id, $attendance_method, $notes);

                    if ($insert_stmt->execute()) {
                        $success_message = "Check-in recorded successfully! Welcome!";
                        $attendance_marked = true;
                        $check_in_time = $current_time;
                    }
                }
            } elseif ($action === 'check_out') {
                if ($check_result->num_rows > 0) {
                    $attendance = $check_result->fetch_assoc();
                    if ($attendance['check_out_time']) {
                        $error_message = "Already checked out at " . date('h:i A', strtotime($attendance['check_out_time']));
                    } elseif (!$attendance['check_in_time']) {
                        $error_message = "Cannot check out without checking in first!";
                    } else {
                        // Calculate total hours
                        $time_in = new DateTime($attendance['check_in_time']);
                        $time_out = new DateTime($current_time);
                        $interval = $time_in->diff($time_out);
                        $total_hours = $interval->h + ($interval->i / 60);

                        // Calculate overtime (assuming 8-hour standard day)
                        $overtime_hours = $total_hours > 8 ? $total_hours - 8 : 0;

                        $update_stmt = $conn->prepare("
                            UPDATE employee_attendance 
                            SET check_out_time = ?, total_hours = ?, overtime_hours = ?, 
                                recorded_by = ?, attendance_method = ?, notes = CONCAT(notes, ?)
                            WHERE id = ?
                        ");
                        $new_notes = "\nCheck-out: " . $notes;
                        $update_stmt->bind_param("sdsssi", $current_time, $total_hours, $overtime_hours, $user_id, $attendance_method, $new_notes, $attendance['id']);

                        if ($update_stmt->execute()) {
                            $success_message = "Check-out recorded successfully! Have a great day!";
                            $check_out_time = $current_time;
                        }
                    }
                } else {
                    $error_message = "Cannot check out without checking in first!";
                }
            }
        } catch (Exception $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    }
}

$page_title = "Mark Attendance - AccuFlow";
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

        /* HR-themed background pattern */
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

        /* Floating HR/Icons */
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

        .floating-icon:nth-child(1) { top: 5%; left: 8%; animation-delay: 0s; color: #667eea; font-size: 3rem; }
        .floating-icon:nth-child(2) { top: 15%; right: 12%; animation-delay: -3s; color: #764ba2; font-size: 2.8rem; }
        .floating-icon:nth-child(3) { bottom: 25%; left: 10%; animation-delay: -5s; color: #10b981; font-size: 3.2rem; }
        .floating-icon:nth-child(4) { top: 35%; right: 15%; animation-delay: -7s; color: #f59e0b; font-size: 2.6rem; }
        .floating-icon:nth-child(5) { bottom: 15%; right: 8%; animation-delay: -9s; color: #ef4444; font-size: 3rem; }
        .floating-icon:nth-child(6) { top: 55%; left: 15%; animation-delay: -11s; color: #3b82f6; font-size: 2.7rem; }
        .floating-icon:nth-child(7) { bottom: 8%; right: 20%; animation-delay: -13s; color: #8b5cf6; font-size: 3.1rem; }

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

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Form section styling */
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

        /* Status badges */
        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .status-present { background: linear-gradient(135deg, #10b981, #34d399); color: white; }
        .status-late { background: linear-gradient(135deg, #f59e0b, #fbbf24); color: white; }
        .status-absent { background: linear-gradient(135deg, #ef4444, #f87171); color: white; }
        .status-leave { background: linear-gradient(135deg, #3b82f6, #60a5fa); color: white; }

        /* Time display */
        .time-display {
            font-family: 'Courier New', monospace;
            font-size: 2.5rem;
            font-weight: 700;
            color: #1f2937;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
        }

        .date-display {
            font-size: 1.2rem;
            color: #6b7280;
            margin-top: -10px;
        }

        /* Action buttons */
        .action-btn {
            padding: 16px 32px;
            border-radius: 16px;
            font-size: 1.1rem;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            width: 100%;
        }

        .action-btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
        }

        .action-btn-primary:hover:not(:disabled) {
            transform: translateY(-3px);
            box-shadow: 0 20px 40px rgba(102, 126, 234, 0.4);
        }

        .action-btn-primary:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .action-btn-secondary {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
            box-shadow: 0 10px 30px rgba(16, 185, 129, 0.3);
        }

        .action-btn-secondary:hover:not(:disabled) {
            transform: translateY(-3px);
            box-shadow: 0 20px 40px rgba(16, 185, 129, 0.4);
        }

        /* Employee card */
        .employee-card {
            padding: 20px;
            border-radius: 16px;
            background: white;
            border: 2px solid #e5e7eb;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .employee-card:hover {
            border-color: #667eea;
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.1);
        }

        .employee-card.marked {
            border-color: #10b981;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.05), white);
        }

        .employee-card.marked::after {
            content: '✓';
            position: absolute;
            top: 10px;
            right: 10px;
            width: 25px;
            height: 25px;
            background: #10b981;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 12px;
            font-weight: bold;
        }

        /* Check-in status */
        .checkin-status {
            padding: 20px;
            border-radius: 16px;
            background: white;
            border: 2px solid #e5e7eb;
        }

        .checkin-status.present {
            border-color: #10b981;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.05), white);
        }

        /* Recent activity */
        .activity-item {
            padding: 16px;
            border-bottom: 1px solid #e5e7eb;
            transition: background 0.3s ease;
        }

        .activity-item:hover {
            background: #f9fafb;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        /* Notification */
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

        /* Scanner animation */
        .scanner-container {
            position: relative;
            width: 100%;
            height: 200px;
            overflow: hidden;
            border-radius: 16px;
            background: #1f2937;
        }

        .scanner-line {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, transparent, #667eea, transparent);
            animation: scan 2s infinite linear;
            box-shadow: 0 0 20px #667eea;
        }

        @keyframes scan {
            0% { top: 0; }
            100% { top: 200px; }
        }

        /* Time badges */
        .time-badge {
            padding: 8px 16px;
            background: #f3f4f6;
            border-radius: 12px;
            font-family: 'Courier New', monospace;
            font-weight: 600;
            color: #1f2937;
        }
    </style>
</head>

<body class="py-8">
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-clock" title="Time"></i>
        <i class="floating-icon fas fa-user-check" title="Attendance"></i>
        <i class="floating-icon fas fa-fingerprint" title="Biometric"></i>
        <i class="floating-icon fas fa-id-card" title="ID Card"></i>
        <i class="floating-icon fas fa-calendar-check" title="Schedule"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
        <i class="floating-icon fas fa-building" title="Office"></i>
    </div>
    
    <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
    <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>
    
    <!-- Notification -->
    <?php if (isset($success_message)): ?>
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
    
    <?php if (isset($error_message)): ?>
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
                        <i class="fas fa-clock text-xl"></i>
                    </div>
                    Mark Attendance
                </h1>
                <p class="text-gray-600">Record your daily check-in and check-out times</p>
            </div>
            <div class="flex items-center space-x-4 mt-4 md:mt-0">
                <a href="time_attendance.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Dashboard
                </a>
                <div class="text-right">
                    <div class="text-sm text-gray-500">Today is</div>
                    <div class="text-lg font-bold text-blue-600"><?= $today ?></div>
                </div>
            </div>
        </div>
        
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Left Column: Time & Quick Actions -->
            <div class="lg:col-span-2 space-y-8">
                <!-- Current Time & Date -->
                <div class="form-section p-8 border-l-5 border-blue-500">
                    <div class="flex items-center mb-8">
                        <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Current Time</h2>
                            <p class="text-gray-600">Real-time clock for accurate time recording</p>
                        </div>
                    </div>
                    
                    <div class="text-center py-6">
                        <div class="time-display" id="currentTime"><?= date('h:i:s A') ?></div>
                        <div class="date-display" id="currentDateDisplay"><?= $today ?></div>
                    </div>
                    
                    <!-- Your Status Today -->
                    <div class="mt-8 p-6 rounded-2xl bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-100">
                        <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                            <i class="fas fa-user-circle text-blue-600"></i>
                            Your Status Today
                        </h3>
                        
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Employee:</span>
                                <span class="font-bold text-gray-800"><?= htmlspecialchars($employee_name) ?> (<?= htmlspecialchars($employee_code) ?>)</span>
                            </div>
                            
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Check-in Time:</span>
                                <span class="font-bold <?= $check_in_time ? 'text-green-600' : 'text-gray-400' ?>">
                                    <?= $check_in_time ? date('h:i A', strtotime($check_in_time)) : 'Not checked in' ?>
                                </span>
                            </div>
                            
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Check-out Time:</span>
                                <span class="font-bold <?= $check_out_time ? 'text-blue-600' : 'text-gray-400' ?>">
                                    <?= $check_out_time ? date('h:i A', strtotime($check_out_time)) : 'Not checked out' ?>
                                </span>
                            </div>
                            
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Status:</span>
                                <?php if ($today_status): ?>
                                        <span class="status-badge status-<?= strtolower(str_replace(' ', '', $today_status)) ?>">
                                            <i class="fas fa-<?= $today_status === 'Present' ? 'check' : ($today_status === 'Late' ? 'clock' : 'times') ?>"></i>
                                            <?= $today_status ?>
                                        </span>
                                <?php else: ?>
                                        <span class="text-gray-400">Not recorded</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Quick Check-in/Check-out -->
                <div class="form-section p-8 border-l-5 border-green-500">
                    <div class="flex items-center mb-8">
                        <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                            <i class="fas fa-user-check"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Quick Actions</h2>
                            <p class="text-gray-600">Fast check-in/check-out with employee ID</p>
                        </div>
                    </div>
                    
                    <!-- ID Scanner Simulation -->
                    <div class="mb-8">
                        <div class="scanner-container mb-4">
                            <div class="scanner-line"></div>
                            <div class="absolute inset-0 flex items-center justify-center">
                                <div class="text-center">
                                    <i class="fas fa-id-card text-4xl text-white opacity-50 mb-4"></i>
                                    <div class="text-white font-medium">Scan Employee ID Card</div>
                                    <div class="text-gray-400 text-sm mt-2">or enter ID manually below</div>
                                </div>
                            </div>
                        </div>
                        
                        <form method="POST" id="quickAttendanceForm">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="input-container">
                                    <label for="employee_code">Employee ID</label>
                                    <input type="text" 
                                           id="employee_code" 
                                           name="employee_code" 
                                           placeholder="EMP-001 or scan card"
                                           value="<?= $employee_code ?>"
                                           class="text-center text-lg font-mono">
                                </div>
                                
                                <div class="input-container">
                                    <label for="attendance_method">Method</label>
                                    <select id="attendance_method" name="attendance_method" class="text-center">
                                        <option value="Manual">Manual Entry</option>
                                        <option value="Biometric">Biometric</option>
                                        <option value="ID Card">ID Card Scan</option>
                                        <option value="Mobile">Mobile App</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="input-container mt-6">
                                <label for="notes">Notes (Optional)</label>
                                <textarea id="notes" 
                                          name="notes" 
                                          rows="2"
                                          placeholder="Add any notes (e.g., working from home, meeting location, etc.)"></textarea>
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-8">
                                <button type="submit" 
                                        name="action" 
                                        value="check_in"
                                        class="action-btn action-btn-primary"
                                        <?= $check_in_time ? 'disabled' : '' ?>>
                                    <i class="fas fa-sign-in-alt"></i>
                                    <?= $check_in_time ? 'Already Checked In' : 'Check In Now' ?>
                                </button>
                                
                                <button type="submit" 
                                        name="action" 
                                        value="check_out"
                                        class="action-btn action-btn-secondary"
                                        <?= !$check_in_time || $check_out_time ? 'disabled' : '' ?>>
                                    <i class="fas fa-sign-out-alt"></i>
                                    <?= $check_out_time ? 'Already Checked Out' : 'Check Out Now' ?>
                                </button>
                            </div>
                            
                            <input type="hidden" name="employee_id" value="<?= $employee_id ?>">
                        </form>
                    </div>
                </div>
                
                <!-- Recent Check-ins Today -->
                <div class="form-section p-8 border-l-5 border-purple-500">
                    <div class="flex items-center justify-between mb-8">
                        <div class="flex items-center">
                            <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                                <i class="fas fa-history"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Recent Check-ins Today</h2>
                                <p class="text-gray-600">Latest attendance records for <?= date('F j, Y') ?></p>
                            </div>
                        </div>
                        <span class="bg-purple-100 text-purple-600 text-sm font-medium px-3 py-1 rounded-full">
                            <?= count($recent_checkins) ?> Records
                        </span>
                    </div>
                    
                    <div class="space-y-4 max-h-96 overflow-y-auto pr-2">
                        <?php if (empty($recent_checkins)): ?>
                                <div class="text-center py-12 text-gray-400">
                                    <i class="fas fa-clipboard-list text-4xl mb-4"></i>
                                    <p>No check-ins recorded yet today</p>
                                </div>
                        <?php else: ?>
                                <?php foreach ($recent_checkins as $record): ?>
                                        <div class="activity-item rounded-lg">
                                            <div class="flex items-center justify-between">
                                                <div class="flex items-center gap-3">
                                                    <div class="w-10 h-10 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center">
                                                        <i class="fas fa-user"></i>
                                                    </div>
                                                    <div>
                                                        <div class="font-bold text-gray-800"><?= htmlspecialchars($record['first_name'] . ' ' . $record['last_name']) ?></div>
                                                        <div class="text-sm text-gray-500"><?= htmlspecialchars($record['employee_code']) ?> • <?= htmlspecialchars($record['department_name']) ?></div>
                                                    </div>
                                                </div>
                                                <div class="text-right">
                                                    <div class="flex items-center gap-2">
                                                        <div class="time-badge">
                                                            <?= date('h:i A', strtotime($record['check_in_time'])) ?>
                                                        </div>
                                                        <?php if ($record['check_out_time']): ?>
                                                                <i class="fas fa-arrow-right text-gray-400"></i>
                                                                <div class="time-badge">
                                                                    <?= date('h:i A', strtotime($record['check_out_time'])) ?>
                                                                </div>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="text-xs text-gray-500 mt-1">
                                                        <?= $record['check_out_time'] ? 'Checked out' : 'Checked in' ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Right Column: Employee List (Admin/Manager) & Additional Options -->
            <div class="space-y-8">
                <!-- Your Check-in Status -->
                <div class="checkin-status <?= $attendance_marked ? 'present' : '' ?>">
                    <h3 class="text-xl font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <i class="fas fa-clipboard-check text-green-600"></i>
                        Your Attendance Status
                    </h3>
                    
                    <div class="space-y-3">
                        <div class="flex justify-between items-center py-2 border-b">
                            <span class="text-gray-600">Today's Date:</span>
                            <span class="font-bold"><?= date('M j, Y') ?></span>
                        </div>
                        
                        <div class="flex justify-between items-center py-2 border-b">
                            <span class="text-gray-600">Check-in:</span>
                            <span class="font-bold <?= $check_in_time ? 'text-green-600' : 'text-gray-400' ?>">
                                <?= $check_in_time ? date('h:i A', strtotime($check_in_time)) : 'Pending' ?>
                            </span>
                        </div>
                        
                        <div class="flex justify-between items-center py-2 border-b">
                            <span class="text-gray-600">Check-out:</span>
                            <span class="font-bold <?= $check_out_time ? 'text-blue-600' : 'text-gray-400' ?>">
                                <?= $check_out_time ? date('h:i A', strtotime($check_out_time)) : 'Pending' ?>
                            </span>
                        </div>
                        
                        <div class="flex justify-between items-center py-2">
                            <span class="text-gray-600">Status:</span>
                            <?php if ($attendance_marked): ?>
                                    <span class="status-badge status-present">
                                        <i class="fas fa-check"></i> Present
                                    </span>
                            <?php else: ?>
                                    <span class="text-gray-400">Not marked</span>
                            <?php endif; ?>
                        </div>
                        
                        <?php if ($check_in_time && !$check_out_time): ?>
                                <div class="mt-6 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                                    <div class="flex items-center gap-3">
                                        <i class="fas fa-clock text-yellow-600"></i>
                                        <div>
                                            <div class="font-bold text-yellow-800">Currently Working</div>
                                            <div class="text-sm text-yellow-600">You checked in at <?= date('h:i A', strtotime($check_in_time)) ?></div>
                                        </div>
                                    </div>
                                </div>
                        <?php elseif ($check_in_time && $check_out_time): ?>
                                <div class="mt-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                                    <div class="flex items-center gap-3">
                                        <i class="fas fa-check-circle text-green-600"></i>
                                        <div>
                                            <div class="font-bold text-green-800">Attendance Complete</div>
                                            <div class="text-sm text-green-600">Checked out at <?= date('h:i A', strtotime($check_out_time)) ?></div>
                                        </div>
                                    </div>
                                </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Bulk Attendance (Admin/Manager) -->
                <?php if ($user_role === 'Admin' || $user_role === 'HR Manager' || $user_role === 'Manager'): ?>
                    <div class="form-section p-8 border-l-5 border-orange-500">
                        <div class="flex items-center mb-8">
                            <div class="section-icon bg-gradient-to-br from-orange-100 to-orange-300 text-orange-700">
                                <i class="fas fa-users"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Bulk Attendance</h2>
                                <p class="text-gray-600">Mark attendance for multiple employees</p>
                            </div>
                        </div>
                    
                        <div class="space-y-4 max-h-96 overflow-y-auto pr-2">
                            <?php if (empty($employees)): ?>
                                    <div class="text-center py-8 text-gray-400">
                                        <i class="fas fa-users-slash text-3xl mb-3"></i>
                                        <p>No active employees found</p>
                                    </div>
                            <?php else: ?>
                                    <div class="mb-4">
                                        <div class="flex justify-between items-center mb-2">
                                            <span class="text-sm text-gray-600">Showing <?= count($employees) ?> employees</span>
                                            <div class="flex gap-2">
                                                <button onclick="markAllPresent()" class="text-sm px-3 py-1 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200">
                                                    Mark All Present
                                                </button>
                                                <button onclick="clearAll()" class="text-sm px-3 py-1 bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200">
                                                    Clear All
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                            
                                    <?php foreach ($employees as $employee): ?>
                                            <div class="employee-card <?= $employee['attendance_marked'] ? 'marked' : '' ?>" 
                                                 data-id="<?= $employee['id'] ?>">
                                                <div class="flex items-center justify-between">
                                                    <div class="flex items-center gap-3">
                                                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-blue-100 to-indigo-100 text-blue-600 flex items-center justify-center font-bold">
                                                            <?= strtoupper(substr($employee['first_name'], 0, 1) . substr($employee['last_name'], 0, 1)) ?>
                                                        </div>
                                                        <div>
                                                            <div class="font-bold text-gray-800"><?= htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']) ?></div>
                                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($employee['employee_code']) ?></div>
                                                        </div>
                                                    </div>
                                                    <div class="text-right">
                                                        <div class="text-sm text-gray-600"><?= htmlspecialchars($employee['department_name']) ?></div>
                                                        <div class="text-xs text-gray-400"><?= htmlspecialchars($employee['position_title']) ?></div>
                                                    </div>
                                                </div>
                                    
                                                <div class="mt-4 flex gap-2">
                                                    <button onclick="markEmployeePresent(<?= $employee['id'] ?>, 'Present')" 
                                                            class="flex-1 px-3 py-2 bg-green-100 text-green-600 rounded-lg hover:bg-green-200 text-sm font-medium <?= $employee['attendance_marked'] ? 'opacity-50 cursor-not-allowed' : '' ?>">
                                                        <i class="fas fa-check mr-1"></i> Present
                                                    </button>
                                                    <button onclick="markEmployeePresent(<?= $employee['id'] ?>, 'Late')" 
                                                            class="flex-1 px-3 py-2 bg-yellow-100 text-yellow-600 rounded-lg hover:bg-yellow-200 text-sm font-medium <?= $employee['attendance_marked'] ? 'opacity-50 cursor-not-allowed' : '' ?>">
                                                        <i class="fas fa-clock mr-1"></i> Late
                                                    </button>
                                                    <button onclick="markEmployeePresent(<?= $employee['id'] ?>, 'Absent')" 
                                                            class="flex-1 px-3 py-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200 text-sm font-medium <?= $employee['attendance_marked'] ? 'opacity-50 cursor-not-allowed' : '' ?>">
                                                        <i class="fas fa-times mr-1"></i> Absent
                                                    </button>
                                                </div>
                                            </div>
                                    <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Quick Stats -->
                <div class="form-section p-8 border-l-5 border-cyan-500">
                    <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center gap-2">
                        <i class="fas fa-chart-bar text-cyan-600"></i>
                        Today's Statistics
                    </h3>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div class="text-center p-4 bg-gradient-to-br from-blue-50 to-blue-100 rounded-2xl border border-blue-200">
                            <div class="text-2xl font-bold text-blue-600" id="presentCount"><?= count(array_filter($recent_checkins, fn($r) => $r['status'] === 'Present')) ?></div>
                            <div class="text-sm text-blue-800">Present</div>
                        </div>
                        
                        <div class="text-center p-4 bg-gradient-to-br from-yellow-50 to-yellow-100 rounded-2xl border border-yellow-200">
                            <div class="text-2xl font-bold text-yellow-600" id="lateCount"><?= count(array_filter($recent_checkins, fn($r) => $r['status'] === 'Late')) ?></div>
                            <div class="text-sm text-yellow-800">Late</div>
                        </div>
                        
                        <div class="text-center p-4 bg-gradient-to-br from-red-50 to-red-100 rounded-2xl border border-red-200">
                            <div class="text-2xl font-bold text-red-600" id="absentCount"><?= count($employees) - count($recent_checkins) ?></div>
                            <div class="text-sm text-red-800">Absent</div>
                        </div>
                        
                        <div class="text-center p-4 bg-gradient-to-br from-green-50 to-green-100 rounded-2xl border border-green-200">
                            <div class="text-2xl font-bold text-green-600" id="attendanceRate">
                                <?= count($employees) > 0 ? round((count($recent_checkins) / count($employees)) * 100) : 0 ?>%
                            </div>
                            <div class="text-sm text-green-800">Rate</div>
                        </div>
                    </div>
                </div>
                
                <!-- Additional Options -->
                <div class="form-section p-8 border-l-5 border-gray-500">
                    <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center gap-2">
                        <i class="fas fa-cog text-gray-600"></i>
                        Additional Options
                    </h3>
                    
                    <div class="space-y-3">
                        <a href="edit_attendance.php?date=<?= $current_date ?>"
                           class="flex items-center justify-between p-3 rounded-lg border border-gray-200 hover:bg-gray-50 transition-all">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center">
                                    <i class="fas fa-edit"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-gray-800">Edit Today's Attendance</div>
                                    <div class="text-xs text-gray-500">Modify existing records</div>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-gray-400"></i>
                        </a>
                        
                        <a href="attendance_report.php"
                           class="flex items-center justify-between p-3 rounded-lg border border-gray-200 hover:bg-gray-50 transition-all">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-lg bg-green-100 text-green-600 flex items-center justify-center">
                                    <i class="fas fa-file-pdf"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-gray-800">Generate Report</div>
                                    <div class="text-xs text-gray-500">Monthly attendance report</div>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-gray-400"></i>
                        </a>
                        
                        <a href="leave_management.php"
                           class="flex items-center justify-between p-3 rounded-lg border border-gray-200 hover:bg-gray-50 transition-all">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-lg bg-purple-100 text-purple-600 flex items-center justify-center">
                                    <i class="fas fa-calendar-alt"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-gray-800">Leave Management</div>
                                    <div class="text-xs text-gray-500">Apply for leave</div>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-gray-400"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Update current time
        function updateCurrentTime() {
            const now = new Date();
            const timeString = now.toLocaleTimeString('en-US', {
                hour12: true,
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            });
            document.getElementById('currentTime').textContent = timeString;
            
            const dateString = now.toLocaleDateString('en-US', {
                weekday: 'long',
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });
            document.getElementById('currentDateDisplay').textContent = dateString;
        }
        
        // Initialize clock
        updateCurrentTime();
        setInterval(updateCurrentTime, 1000);
        
        // Auto-focus on employee code input
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('employee_code')?.focus();
            
            // Auto-hide notification after 5 seconds
            const notification = document.getElementById('notification');
            if (notification) {
                setTimeout(() => {
                    notification.classList.remove('show');
                    setTimeout(() => notification.remove(), 500);
                }, 5000);
            }
            
            // Setup employee code scanner simulation
            const scannerInput = document.getElementById('employee_code');
            if (scannerInput) {
                // Simulate scanner input
                scannerInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        simulateScannerRead(this.value);
                    }
                });
                
                // Auto-scan simulation (for demo purposes)
                setTimeout(() => {
                    if (!scannerInput.value && Math.random() > 0.5) {
                        simulateScannerRead('EMP-' + Math.floor(Math.random() * 1000).toString().padStart(3, '0'));
                    }
                }, 2000);
            }
        });
        
        // Simulate scanner reading
        function simulateScannerRead(code) {
            const input = document.getElementById('employee_code');
            const methodSelect = document.getElementById('attendance_method');
            
            input.value = code;
            methodSelect.value = 'ID Card';
            
            // Show scanner feedback
            const scannerContainer = document.querySelector('.scanner-container');
            scannerContainer.style.boxShadow = '0 0 30px #667eea';
            scannerContainer.style.transition = 'box-shadow 0.3s ease';
            
            setTimeout(() => {
                scannerContainer.style.boxShadow = 'none';
                
                // Auto-check-in if not checked in
                if (!<?= $check_in_time ? 'true' : 'false' ?>) {
                    document.querySelector('[name="action"][value="check_in"]')?.click();
                }
            }, 1000);
        }
        
        // Bulk attendance functions (for admin/manager)
        function markEmployeePresent(employeeId, status) {
            const card = document.querySelector(`.employee-card[data-id="${employeeId}"]`);
            if (card.classList.contains('marked')) {
                alert('Attendance already marked for this employee');
                return;
            }
            
            if (confirm(`Mark this employee as ${status}?`)) {
                // In a real application, this would be an AJAX call
                fetch('mark_bulk_attendance.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        employee_id: employeeId,
                        status: status,
                        date: '<?= $current_date ?>',
                        check_in_time: '<?= $current_time ?>'
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        card.classList.add('marked');
                        card.querySelectorAll('button').forEach(btn => {
                            btn.classList.add('opacity-50', 'cursor-not-allowed');
                        });
                        updateStats();
                        showToast(`Marked as ${status} successfully!`);
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    alert('Error marking attendance');
                    console.error(error);
                });
            }
        }
        
        function markAllPresent() {
            if (confirm('Mark all employees as Present?')) {
                document.querySelectorAll('.employee-card:not(.marked)').forEach(card => {
                    markEmployeePresent(card.dataset.id, 'Present');
                });
            }
        }
        
        function clearAll() {
            if (confirm('Clear all attendance selections?')) {
                document.querySelectorAll('.employee-card').forEach(card => {
                    card.classList.remove('marked');
                    card.querySelectorAll('button').forEach(btn => {
                        btn.classList.remove('opacity-50', 'cursor-not-allowed');
                    });
                });
            }
        }
        
        function updateStats() {
            // Update statistics
            const presentCount = document.querySelectorAll('.employee-card.marked').length;
            const totalCount = document.querySelectorAll('.employee-card').length;
            
            document.getElementById('presentCount').textContent = presentCount;
            document.getElementById('absentCount').textContent = totalCount - presentCount;
            document.getElementById('attendanceRate').textContent = totalCount > 0 ? 
                Math.round((presentCount / totalCount) * 100) + '%' : '0%';
        }
        
        function showToast(message) {
            const toast = document.createElement('div');
            toast.className = 'fixed bottom-4 right-4 px-6 py-3 bg-green-600 text-white rounded-lg shadow-lg z-50';
            toast.textContent = message;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.remove();
            }, 3000);
        }
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl + I for check-in
            if (e.ctrlKey && e.key === 'i') {
                e.preventDefault();
                document.querySelector('[name="action"][value="check_in"]')?.click();
            }
            
            // Ctrl + O for check-out
            if (e.ctrlKey && e.key === 'o') {
                e.preventDefault();
                document.querySelector('[name="action"][value="check_out"]')?.click();
            }
            
            // F1 for focus on ID input
            if (e.key === 'F1') {
                e.preventDefault();
                document.getElementById('employee_code')?.focus();
            }
        });
        
        // Form validation
        document.getElementById('quickAttendanceForm')?.addEventListener('submit', function(e) {
            const employeeCode = document.getElementById('employee_code').value.trim();
            if (!employeeCode) {
                e.preventDefault();
                alert('Please enter employee ID or scan ID card');
                document.getElementById('employee_code').focus();
                return false;
            }
            return true;
        });
        
        // Auto-refresh recent check-ins every 30 seconds
        setInterval(() => {
            if (!document.hidden) {
                // In a real app, this would fetch new data via AJAX
                console.log('Auto-refreshing check-ins...');
            }
        }, 30000);
    </script>
</body>
</html>