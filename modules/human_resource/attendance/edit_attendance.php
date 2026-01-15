<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'guest';

// Get attendance record ID
$attendance_id = $_GET['id'] ?? null;
$date = $_GET['date'] ?? date('Y-m-d');

// Get attendance record
$attendance = null;
$employees = [];

if ($attendance_id) {
    // Get specific attendance record
    $stmt = $conn->prepare("
        SELECT ea.*, e.first_name, e.last_name, e.employee_code, 
               d.department_name, e.position_title
        FROM employee_attendance ea
        JOIN employees e ON ea.employee_id = e.id
        LEFT JOIN departments d ON e.department_id = d.id
        WHERE ea.id = ?
    ");
    $stmt->bind_param("i", $attendance_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $attendance = $result->fetch_assoc();
} else {
    // Get all attendance for the date
    $stmt = $conn->prepare("
        SELECT ea.*, e.first_name, e.last_name, e.employee_code, 
               d.department_name, e.position_title
        FROM employee_attendance ea
        JOIN employees e ON ea.employee_id = e.id
        LEFT JOIN departments d ON e.department_id = d.id
        WHERE DATE(ea.attendance_date) = ?
        ORDER BY e.first_name, e.last_name
    ");
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $attendance[] = $row;
    }
}

// Get all active employees for dropdown
$emp_stmt = $conn->prepare("
    SELECT id, employee_code, CONCAT(first_name, ' ', last_name) as name 
    FROM employees 
    WHERE employment_status = 'Active' 
    ORDER BY first_name, last_name
");
$emp_stmt->execute();
$emp_result = $emp_stmt->get_result();
while ($emp = $emp_result->fetch_assoc()) {
    $employees[] = $emp;
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update') {
        $record_id = $_POST['attendance_id'];
        $employee_id = $_POST['employee_id'];
        $attendance_date = $_POST['attendance_date'];
        $check_in_time = $_POST['check_in_time'];
        $check_out_time = $_POST['check_out_time'];
        $status = $_POST['status'];
        $notes = $_POST['notes'];
        $attendance_method = $_POST['attendance_method'];

        // Calculate total hours
        $total_hours = 0;
        $overtime_hours = 0;

        if ($check_in_time && $check_out_time) {
            $time_in = new DateTime($check_in_time);
            $time_out = new DateTime($check_out_time);
            $interval = $time_in->diff($time_out);
            $total_hours = $interval->h + ($interval->i / 60);

            // Calculate overtime (assuming 8-hour standard day)
            $overtime_hours = $total_hours > 8 ? $total_hours - 8 : 0;
        }

        try {
            $update_stmt = $conn->prepare("
                UPDATE employee_attendance 
                SET employee_id = ?, attendance_date = ?, check_in_time = ?, 
                    check_out_time = ?, total_hours = ?, overtime_hours = ?, 
                    status = ?, notes = ?, attendance_method = ?, 
                    recorded_by = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $update_stmt->bind_param(
                "isssddssssi",
                $employee_id,
                $attendance_date,
                $check_in_time,
                $check_out_time,
                $total_hours,
                $overtime_hours,
                $status,
                $notes,
                $attendance_method,
                $user_id,
                $record_id
            );

            if ($update_stmt->execute()) {
                $success_message = "Attendance record updated successfully!";

                // Refresh data
                if ($attendance_id) {
                    $stmt = $conn->prepare("
                        SELECT ea.*, e.first_name, e.last_name, e.employee_code, 
                               d.department_name, e.position_title
                        FROM employee_attendance ea
                        JOIN employees e ON ea.employee_id = e.id
                        LEFT JOIN departments d ON e.department_id = d.id
                        WHERE ea.id = ?
                    ");
                    $stmt->bind_param("i", $attendance_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $attendance = $result->fetch_assoc();
                }
            } else {
                $error_message = "Error updating record: " . $conn->error;
            }
        } catch (Exception $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    } elseif ($action === 'delete') {
        $record_id = $_POST['attendance_id'];

        try {
            $delete_stmt = $conn->prepare("DELETE FROM employee_attendance WHERE id = ?");
            $delete_stmt->bind_param("i", $record_id);

            if ($delete_stmt->execute()) {
                $success_message = "Attendance record deleted successfully!";
                header("Location: time_attendance.php");
                exit;
            } else {
                $error_message = "Error deleting record: " . $conn->error;
            }
        } catch (Exception $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    }
}

$page_title = $attendance_id ? "Edit Attendance Record" : "Edit Attendance for " . date('F j, Y', strtotime($date));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $page_title ?> - AccuFlow
    </title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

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

        .status-present {
            background: linear-gradient(135deg, #10b981, #34d399);
            color: white;
        }

        .status-late {
            background: linear-gradient(135deg, #f59e0b, #fbbf24);
            color: white;
        }

        .status-absent {
            background: linear-gradient(135deg, #ef4444, #f87171);
            color: white;
        }

        .status-leave {
            background: linear-gradient(135deg, #3b82f6, #60a5fa);
            color: white;
        }

        .status-halfday {
            background: linear-gradient(135deg, #8b5cf6, #a78bfa);
            color: white;
        }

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

        .action-btn-danger {
            background: linear-gradient(135deg, #ef4444 0%, #f87171 100%);
            color: white;
            box-shadow: 0 10px 30px rgba(239, 68, 68, 0.3);
        }

        .action-btn-danger:hover {
            transform: translateY(-3px);
            box-shadow: 0 20px 40px rgba(239, 68, 68, 0.4);
        }

        .attendance-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .attendance-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 500;
            padding: 16px;
            text-align: left;
        }

        .attendance-table td {
            padding: 16px;
            border-bottom: 1px solid #e5e7eb;
            background: white;
        }

        .attendance-table tr:hover td {
            background: #f9fafb;
        }

        .time-badge {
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
    </style>
</head>

<body class="py-8">

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-edit" style="top: 10%; left: 5%;"></i>
        <i class="floating-icon fas fa-clock" style="top: 20%; right: 15%;"></i>
        <i class="floating-icon fas fa-calendar-alt" style="bottom: 30%; left: 10%;"></i>
        <i class="floating-icon fas fa-user-check" style="bottom: 20%; right: 20%;"></i>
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
                    <div class="text-gray-600">
                        <?= htmlspecialchars($success_message) ?>
                    </div>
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
                    <div class="text-gray-600">
                        <?= htmlspecialchars($error_message) ?>
                    </div>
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
                        <i class="fas fa-edit text-xl"></i>
                    </div>
                    <?= $attendance_id ? 'Edit Attendance Record' : 'Edit Attendance for ' . date('F j, Y', strtotime($date)) ?>
                </h1>
                <p class="text-gray-600">
                    <?= $attendance_id ?
                        'Modify attendance details for individual record' :
                        'View and edit attendance records for ' . date('F j, Y', strtotime($date))
                        ?>
                </p>
            </div>
            <div class="flex items-center space-x-4 mt-4 md:mt-0">
                <a href="time_attendance.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Dashboard
                </a>
                <a href="add_attendance.php"
                    class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl hover:opacity-90 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-plus mr-2"></i> Add New
                </a>
            </div>
        </div>

        <?php if ($attendance_id && $attendance): ?>
            <!-- Edit Single Record -->
            <div class="form-section p-8 border-l-5 border-blue-500 mb-8">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                        <i class="fas fa-user-clock"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Edit Attendance Record</h2>
                        <p class="text-gray-600">Update attendance details for
                            <?= htmlspecialchars($attendance['first_name'] . ' ' . $attendance['last_name']) ?>
                        </p>
                    </div>
                </div>

                <form method="POST" id="editAttendanceForm">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                        <div class="input-container">
                            <label for="employee_id">Employee</label>
                            <select id="employee_id" name="employee_id" required>
                                <option value="">Select Employee</option>
                                <?php foreach ($employees as $emp): ?>
                                    <option value="<?= $emp['id'] ?>" <?= $emp['id'] == $attendance['employee_id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($emp['name'] . ' (' . $emp['employee_code'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="input-container">
                            <label for="attendance_date">Date</label>
                            <input type="date" id="attendance_date" name="attendance_date"
                                value="<?= htmlspecialchars($attendance['attendance_date']) ?>" required>
                        </div>

                        <div class="input-container">
                            <label for="check_in_time">Check-in Time</label>
                            <input type="time" id="check_in_time" name="check_in_time"
                                value="<?= htmlspecialchars($attendance['check_in_time'] ?? '') ?>" step="1">
                        </div>

                        <div class="input-container">
                            <label for="check_out_time">Check-out Time</label>
                            <input type="time" id="check_out_time" name="check_out_time"
                                value="<?= htmlspecialchars($attendance['check_out_time'] ?? '') ?>" step="1">
                        </div>

                        <div class="input-container">
                            <label for="status">Status</label>
                            <select id="status" name="status" required>
                                <option value="Present" <?= $attendance['status'] == 'Present' ? 'selected' : '' ?>>Present
                                </option>
                                <option value="Late" <?= $attendance['status'] == 'Late' ? 'selected' : '' ?>>Late</option>
                                <option value="Absent" <?= $attendance['status'] == 'Absent' ? 'selected' : '' ?>>Absent
                                </option>
                                <option value="On Leave" <?= $attendance['status'] == 'On Leave' ? 'selected' : '' ?>>On Leave
                                </option>
                                <option value="Half Day" <?= $attendance['status'] == 'Half Day' ? 'selected' : '' ?>>Half Day
                                </option>
                            </select>
                        </div>

                        <div class="input-container">
                            <label for="attendance_method">Method</label>
                            <select id="attendance_method" name="attendance_method">
                                <option value="Manual" <?= $attendance['attendance_method'] == 'Manual' ? 'selected' : '' ?>
                                    >Manual Entry</option>
                                <option value="Biometric" <?= $attendance['attendance_method'] == 'Biometric' ? 'selected' : '' ?>>Biometric</option>
                                <option value="ID Card" <?= $attendance['attendance_method'] == 'ID Card' ? 'selected' : '' ?>
                                    >ID Card Scan</option>
                                <option value="Mobile" <?= $attendance['attendance_method'] == 'Mobile' ? 'selected' : '' ?>
                                    >Mobile App</option>
                            </select>
                        </div>
                    </div>

                    <div class="input-container mb-8">
                        <label for="notes">Notes</label>
                        <textarea id="notes" name="notes" rows="3"
                            placeholder="Add any notes about this attendance record"><?= htmlspecialchars($attendance['notes'] ?? '') ?></textarea>
                    </div>

                    <!-- Hours Calculation -->
                    <div class="mb-8 p-6 bg-gradient-to-r from-blue-50 to-indigo-50 rounded-2xl border border-blue-200">
                        <h3 class="text-lg font-bold text-gray-800 mb-4">Hours Calculation</h3>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div class="text-center">
                                <div class="text-sm text-gray-600 mb-1">Total Hours</div>
                                <div class="text-2xl font-bold text-blue-600" id="totalHours">
                                    <?= $attendance['total_hours'] ?? '0.00' ?>
                                </div>
                            </div>
                            <div class="text-center">
                                <div class="text-sm text-gray-600 mb-1">Regular Hours</div>
                                <div class="text-2xl font-bold text-green-600" id="regularHours">
                                    <?= min($attendance['total_hours'] ?? 0, 8) ?>
                                </div>
                            </div>
                            <div class="text-center">
                                <div class="text-sm text-gray-600 mb-1">Overtime Hours</div>
                                <div class="text-2xl font-bold text-yellow-600" id="overtimeHours">
                                    <?= max(($attendance['total_hours'] ?? 0) - 8, 0) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-between items-center">
                        <div>
                            <span class="text-sm text-gray-500">
                                Last updated:
                                <?= date('M j, Y h:i A', strtotime($attendance['updated_at'] ?? $attendance['created_at'])) ?>
                            </span>
                        </div>

                        <div class="flex gap-4">
                            <button type="button" onclick="confirmDelete()" class="action-btn action-btn-danger">
                                <i class="fas fa-trash"></i>
                                Delete Record
                            </button>

                            <button type="submit" name="action" value="update" class="action-btn action-btn-primary">
                                <i class="fas fa-save"></i>
                                Save Changes
                            </button>
                        </div>
                    </div>

                    <input type="hidden" name="attendance_id" value="<?= $attendance_id ?>">
                </form>

                <!-- Delete Confirmation Form -->
                <form method="POST" id="deleteForm" class="hidden">
                    <input type="hidden" name="attendance_id" value="<?= $attendance_id ?>">
                    <input type="hidden" name="action" value="delete">
                </form>
            </div>

        <?php elseif (!$attendance_id && is_array($attendance)): ?>
            <!-- Edit Multiple Records for Date -->
            <div class="form-section p-8 border-l-5 border-purple-500">
                <div class="flex items-center justify-between mb-8">
                    <div class="flex items-center">
                        <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Attendance Records for
                                <?= date('F j, Y', strtotime($date)) ?>
                            </h2>
                            <p class="text-gray-600">Edit multiple attendance records for this date</p>
                        </div>
                    </div>
                    <span class="bg-purple-100 text-purple-600 text-sm font-medium px-3 py-1 rounded-full">
                        <?= count($attendance) ?> Records
                    </span>
                </div>

                <?php if (empty($attendance)): ?>
                    <div class="text-center py-12 text-gray-400">
                        <i class="fas fa-clipboard-list text-4xl mb-4"></i>
                        <p>No attendance records found for
                            <?= date('F j, Y', strtotime($date)) ?>
                        </p>
                        <a href="add_attendance.php"
                            class="mt-4 inline-block px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            <i class="fas fa-plus mr-2"></i> Add Attendance
                        </a>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="attendance-table">
                            <thead>
                                <tr>
                                    <th class="rounded-l-lg">Employee</th>
                                    <th>Check-in</th>
                                    <th>Check-out</th>
                                    <th>Hours</th>
                                    <th>Status</th>
                                    <th class="rounded-r-lg">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($attendance as $record): ?>
                                    <tr>
                                        <td>
                                            <div class="flex items-center gap-3">
                                                <div
                                                    class="w-10 h-10 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center font-bold">
                                                    <?= strtoupper(substr($record['first_name'], 0, 1) . substr($record['last_name'], 0, 1)) ?>
                                                </div>
                                                <div>
                                                    <div class="font-bold text-gray-800">
                                                        <?= htmlspecialchars($record['first_name'] . ' ' . $record['last_name']) ?>
                                                    </div>
                                                    <div class="text-sm text-gray-500">
                                                        <?= htmlspecialchars($record['employee_code']) ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="time-badge">
                                                <?= $record['check_in_time'] ? date('h:i A', strtotime($record['check_in_time'])) : '--:--' ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="time-badge">
                                                <?= $record['check_out_time'] ? date('h:i A', strtotime($record['check_out_time'])) : '--:--' ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="font-bold text-gray-800">
                                                <?= $record['total_hours'] ?? '0.00' ?> hrs
                                            </div>
                                            <?php if ($record['overtime_hours'] > 0): ?>
                                                <div class="text-xs text-yellow-600">+
                                                    <?= $record['overtime_hours'] ?> OT
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php $statusClass = strtolower(str_replace(' ', '', $record['status'])); ?>
                                            <span class="status-badge status-<?= $statusClass ?>">
                                                <?= $record['status'] ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="flex gap-2">
                                                <a href="edit_attendance.php?id=<?= $record['id'] ?>"
                                                    class="px-3 py-1 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200 text-sm font-medium">
                                                    <i class="fas fa-edit mr-1"></i> Edit
                                                </a>
                                                <button onclick="confirmDeleteSingle(<?= $record['id'] ?>)"
                                                    class="px-3 py-1 bg-red-100 text-red-600 rounded-lg hover:bg-red-200 text-sm font-medium">
                                                    <i class="fas fa-trash mr-1"></i> Delete
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-8 flex justify-between items-center">
                        <div class="text-sm text-gray-500">
                            Showing
                            <?= count($attendance) ?> attendance records
                        </div>
                        <div class="flex gap-4">
                            <a href="export_attendance.php?date=<?= $date ?>" class="action-btn action-btn-secondary">
                                <i class="fas fa-file-export"></i>
                                Export to Excel
                            </a>
                            <a href="time_attendance.php" class="action-btn">
                                <i class="fas fa-times"></i>
                                Close
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <!-- No Record Found -->
            <div class="form-section p-12 text-center">
                <div class="text-gray-400 mb-6">
                    <i class="fas fa-exclamation-circle text-6xl"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-800 mb-4">Attendance Record Not Found</h3>
                <p class="text-gray-600 mb-8">The attendance record you're looking for doesn't exist or has been deleted.
                </p>
                <div class="flex justify-center gap-4">
                    <a href="time_attendance.php" class="action-btn action-btn-primary">
                        <i class="fas fa-arrow-left"></i>
                        Back to Dashboard
                    </a>
                    <a href="add_attendance.php" class="action-btn action-btn-secondary">
                        <i class="fas fa-plus"></i>
                        Add New Attendance
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Auto-hide notification
        document.addEventListener('DOMContentLoaded', function () {
            const notification = document.getElementById('notification');
            if (notification) {
                setTimeout(() => {
                    notification.classList.remove('show');
                    setTimeout(() => notification.remove(), 500);
                }, 5000);
            }

            // Calculate hours when times change
            const checkInInput = document.getElementById('check_in_time');
            const checkOutInput = document.getElementById('check_out_time');

            if (checkInInput && checkOutInput) {
                checkInInput.addEventListener('change', calculateHours);
                checkOutInput.addEventListener('change', calculateHours);
            }
        });

        // Calculate hours function
        function calculateHours() {
            const checkIn = document.getElementById('check_in_time')?.value;
            const checkOut = document.getElementById('check_out_time')?.value;

            if (!checkIn || !checkOut) {
                document.getElementById('totalHours').textContent = '0.00';
                document.getElementById('regularHours').textContent = '0.00';
                document.getElementById('overtimeHours').textContent = '0.00';
                return;
            }

            const [inHour, inMinute] = checkIn.split(':').map(Number);
            const [outHour, outMinute] = checkOut.split(':').map(Number);

            let totalMinutes = (outHour * 60 + outMinute) - (inHour * 60 + inMinute);

            // Subtract break time (assuming 1 hour break)
            totalMinutes -= 60;

            if (totalMinutes < 0) totalMinutes = 0;

            const totalHours = totalMinutes / 60;
            const regularHours = Math.min(totalHours, 8);
            const overtimeHours = Math.max(totalHours - 8, 0);

            document.getElementById('totalHours').textContent = totalHours.toFixed(2);
            document.getElementById('regularHours').textContent = regularHours.toFixed(2);
            document.getElementById('overtimeHours').textContent = overtimeHours.toFixed(2);
        }

        // Confirm delete for single record
        function confirmDelete() {
            if (confirm('Are you sure you want to delete this attendance record? This action cannot be undone.')) {
                document.getElementById('deleteForm').submit();
            }
        }

        // Confirm delete for single record from table
        function confirmDeleteSingle(id) {
            if (confirm('Are you sure you want to delete this attendance record? This action cannot be undone.')) {
                window.location.href = 'delete_attendance.php?id=' + id + '&date=<?= $date ?>';
            }
        }

        // Form validation
        document.getElementById('editAttendanceForm')?.addEventListener('submit', function (e) {
            const employeeId = document.getElementById('employee_id').value;
            const date = document.getElementById('attendance_date').value;
            const status = document.getElementById('status').value;

            if (!employeeId || !date || !status) {
                e.preventDefault();
                alert('Please fill in all required fields');
                return false;
            }

            const checkIn = document.getElementById('check_in_time').value;
            const checkOut = document.getElementById('check_out_time').value;

            if (checkOut && !checkIn) {
                e.preventDefault();
                alert('Cannot have check-out time without check-in time');
                document.getElementById('check_in_time').focus();
                return false;
            }

            return true;
        });

        // Auto-calculate hours on load
        calculateHours();
    </script>
</body>

</html>