<?php
// Start the session
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

// Include database connection
require_once '../../../includes/db_connect.php';

// Get employee ID from URL
$employee_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$employee_id) {
    header("Location: employees.php");
    exit;
}

// Fetch employee data with more details
$stmt = $conn->prepare("
    SELECT e.*, d.department_name, m.first_name as manager_first, m.last_name as manager_last
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN employees m ON e.reporting_to = m.id
    WHERE e.id = ?
");
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$result = $stmt->get_result();
$employee = $result->fetch_assoc();

if (!$employee) {
    header("Location: employees.php");
    exit;
}

// Initialize missing keys to prevent undefined array key errors
$defaults = [
    'work_location' => 'Main Office',
    'employment_status' => 'Active',
    'employment_type' => 'Full-time',
    'work_schedule' => '9-5',
    'skills' => '',
    'gender' => '',
    'national_id' => '',
    'emergency_contact_name' => '',
    'emergency_contact_phone' => '',
    'emergency_contact_relationship' => '',
    'blood_group' => '',
    'address' => '',
    'bank_name' => '',
    'bank_account_number' => '',
    'bank_account_name' => '',
    'tax_number' => '',
    'tax_status' => 'Single',
    'job_grade' => '',
    'housing_allowance' => 0,
    'transport_allowance' => 0,
    'medical_allowance' => 0,
    'other_allowance' => 0,
    'salary_currency' => 'MWK',
    'work_email' => '',
    'personal_phone' => '',
    'position_title' => '',
    'department_id' => null,
    'basic_salary' => 0,
    'employee_code' => '',
    'hire_date' => date('Y-m-d'),
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s')
];

foreach ($defaults as $key => $value) {
    if (!isset($employee[$key])) {
        $employee[$key] = $value;
    }
}

$full_name = $employee['first_name'] . ' ' . $employee['last_name'];
$initials = strtoupper(substr($employee['first_name'], 0, 1) . substr($employee['last_name'], 0, 1));
$years_of_service = date_diff(date_create($employee['hire_date']), date_create())->y;

// Calculate profile completeness
$total_fields = 20;
$filled_fields = 0;
$fields_to_check = [
    'first_name',
    'last_name',
    'work_email',
    'personal_phone',
    'address',
    'date_of_birth',
    'gender',
    'national_id',
    'emergency_contact_name',
    'emergency_contact_phone',
    'highest_education',
    'position_title',
    'department_id',
    'basic_salary',
    'bank_name',
    'bank_account_number',
    'tax_number',
    'work_location',
    'skills',
    'profile_picture'
];

foreach ($fields_to_check as $field) {
    if (!empty($employee[$field])) {
        $filled_fields++;
    }
}
$profile_completeness = round(($filled_fields / $total_fields) * 100);

// Get attendance summary
$attendance_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_days,
        SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present_days,
        SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late_days,
        SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent_days
    FROM employee_attendance 
    WHERE employee_id = ? AND attendance_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
");
$attendance_stmt->bind_param("i", $employee_id);
$attendance_stmt->execute();
$attendance_result = $attendance_stmt->get_result();
$attendance = $attendance_result->fetch_assoc() ?? ['present_days' => 0, 'late_days' => 0, 'absent_days' => 0];

// Get leave balance
$leave_stmt = $conn->prepare("
    SELECT 
        SUM(CASE WHEN leave_type = 'Annual' AND status = 'Approved' THEN total_days ELSE 0 END) as used_annual,
        SUM(CASE WHEN leave_type = 'Sick' AND status = 'Approved' THEN total_days ELSE 0 END) as used_sick
    FROM employee_leave 
    WHERE employee_id = ? AND YEAR(start_date) = YEAR(CURDATE())
");
$leave_stmt->bind_param("i", $employee_id);
$leave_stmt->execute();
$leave_result = $leave_stmt->get_result();
$leave_used = $leave_result->fetch_assoc() ?? ['used_annual' => 0, 'used_sick' => 0];
$annual_balance = max(0, 21 - $leave_used['used_annual']); // Assuming 21 days annual leave
$sick_balance = max(0, 10 - $leave_used['used_sick']); // Assuming 10 days sick leave

// Get next of kin with error handling
$next_of_kin = null;
try {
    // Check if employee_kin table exists
    $table_check = $conn->query("SHOW TABLES LIKE 'employee_kin'");
    if ($table_check && $table_check->num_rows > 0) {
        $kin_stmt = $conn->prepare("SELECT * FROM employee_kin WHERE employee_id = ?");
        if ($kin_stmt) {
            $kin_stmt->bind_param("i", $employee_id);
            $kin_stmt->execute();
            $kin_result = $kin_stmt->get_result();
            $next_of_kin = $kin_result->fetch_assoc();
        }
    }
} catch (Exception $e) {
    // Table doesn't exist or error, continue without next of kin
    $next_of_kin = null;
}

// Get documents count
$doc_stmt = $conn->prepare("SELECT COUNT(*) as doc_count FROM employee_documents WHERE employee_id = ? AND is_active = 1");
$doc_stmt->bind_param("i", $employee_id);
$doc_stmt->execute();
$doc_result = $doc_stmt->get_result();
$doc_count = $doc_result->fetch_assoc()['doc_count'] ?? 0;

// Get performance rating
$perf_stmt = $conn->prepare("SELECT AVG(rating) as avg_rating FROM employee_performance WHERE employee_id = ?");
$perf_stmt->bind_param("i", $employee_id);
$perf_stmt->execute();
$perf_result = $perf_stmt->get_result();
$performance = $perf_result->fetch_assoc();
$avg_rating = $performance['avg_rating'] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($full_name) ?> - Employee Profile</title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Chart.js for visualizations -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
        }

        .profile-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .info-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
        }

        .info-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.15);
        }

        .tab-button {
            padding: 12px 24px;
            font-weight: 500;
            color: #6b7280;
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
        }

        .tab-button.active {
            color: #667eea;
            border-bottom-color: #667eea;
            background-color: #f8fafc;
        }

        .tab-button:hover:not(.active) {
            color: #4b5563;
            background-color: #f3f4f6;
        }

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

        .detail-row {
            padding: 12px 0;
            border-bottom: 1px solid #e5e7eb;
        }

        .detail-row:last-child {
            border-bottom: none;
        }

        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-active {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
        }

        .status-inactive {
            background: linear-gradient(135deg, #f87171 0%, #fca5a5 100%);
            color: white;
        }

        .status-leave {
            background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
            color: white;
        }

        .status-suspended {
            background: linear-gradient(135deg, #6b7280 0%, #9ca3af 100%);
            color: white;
        }

        .salary-display {
            font-family: 'Courier New', monospace;
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 18px;
            color: #1f2937;
        }

        .contact-badge {
            display: inline-flex;
            align-items: center;
            background: #f3f4f6;
            padding: 8px 16px;
            border-radius: 25px;
            margin: 4px;
            font-size: 14px;
        }

        .document-card {
            border: 2px dashed #d1d5db;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .document-card:hover {
            border-color: #667eea;
            background-color: #f8fafc;
        }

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
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #667eea;
        }

        .timeline-item::after {
            content: '';
            position: absolute;
            left: 5px;
            top: 17px;
            bottom: -25px;
            width: 2px;
            background: #e5e7eb;
        }

        .timeline-item:last-child::after {
            display: none;
        }

        .progress-ring {
            transform: rotate(-90deg);
        }

        .progress-ring-circle {
            stroke-dasharray: 314;
            stroke-dashoffset: 314;
            transition: stroke-dashoffset 1s ease;
        }

        .profile-complete-ring {
            width: 120px;
            height: 120px;
        }

        .heatmap-day {
            width: 20px;
            height: 20px;
            border-radius: 3px;
            margin: 2px;
        }

        .heatmap-present {
            background-color: #10b981;
        }

        .heatmap-late {
            background-color: #f59e0b;
        }

        .heatmap-absent {
            background-color: #ef4444;
        }

        .heatmap-leave {
            background-color: #8b5cf6;
        }

        .heatmap-holiday {
            background-color: #6b7280;
        }

        .action-btn-floating {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
            cursor: pointer;
            transition: all 0.3s ease;
            z-index: 100;
        }

        .action-btn-floating:hover {
            transform: scale(1.1);
            box-shadow: 0 15px 35px rgba(102, 126, 234, 0.5);
        }

        .qr-code-container {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        .badge-award {
            background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
            color: white;
            padding: 4px 12px;
            border-radius: 15px;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            margin: 2px;
        }

        .skill-pill {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            margin: 2px;
            display: inline-block;
        }

        .audit-log {
            background: #f8fafc;
            border-left: 4px solid #667eea;
            padding: 12px;
            margin-bottom: 10px;
            border-radius: 0 8px 8px 0;
        }
    </style>
</head>

<body class="py-8">

    <!-- Floating Action Button -->
    <div class="action-btn-floating" onclick="showQuickActions()">
        <i class="fas fa-bolt"></i>
    </div>

    <!-- Quick Actions Modal -->
    <div id="quickActionsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen">
            <div class="bg-white rounded-2xl p-8 max-w-md w-full mx-4">
                <div class="flex justify-between items-center mb-6">
                    <h3 class="text-xl font-bold text-gray-800">Quick Actions</h3>
                    <button onclick="hideQuickActions()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-2xl"></i>
                    </button>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <a href="edit_employee.php?id=<?= $employee_id ?>"
                        class="p-4 bg-blue-50 rounded-xl hover:bg-blue-100 transition-colors text-center">
                        <i class="fas fa-edit text-blue-600 text-2xl mb-2"></i>
                        <p class="font-medium text-gray-800">Edit Profile</p>
                    </a>
                    <a href="generate_id.php?id=<?= $employee_id ?>"
                        class="p-4 bg-purple-50 rounded-xl hover:bg-purple-100 transition-colors text-center">
                        <i class="fas fa-id-card text-purple-600 text-2xl mb-2"></i>
                        <p class="font-medium text-gray-800">Print ID</p>
                    </a>
                    <a href="download_profile_pdf.php?id=<?= $employee_id ?>"
                        class="p-4 bg-green-50 rounded-xl hover:bg-green-100 transition-colors text-center">
                        <i class="fas fa-file-pdf text-green-600 text-2xl mb-2"></i>
                        <p class="font-medium text-gray-800">Download PDF</p>
                    </a>
                    <a href="transfer_employee.php?id=<?= $employee_id ?>"
                        class="p-4 bg-yellow-50 rounded-xl hover:bg-yellow-100 transition-colors text-center">
                        <i class="fas fa-exchange-alt text-yellow-600 text-2xl mb-2"></i>
                        <p class="font-medium text-gray-800">Transfer</p>
                    </a>
                    <a href="generate_portal_login.php?id=<?= $employee_id ?>"
                        class="p-4 bg-indigo-50 rounded-xl hover:bg-indigo-100 transition-colors text-center">
                        <i class="fas fa-user-lock text-indigo-600 text-2xl mb-2"></i>
                        <p class="font-medium text-gray-800">Portal Login</p>
                    </a>
                    <a href="reset_password.php?id=<?= $employee_id ?>"
                        class="p-4 bg-red-50 rounded-xl hover:bg-red-100 transition-colors text-center">
                        <i class="fas fa-key text-red-600 text-2xl mb-2"></i>
                        <p class="font-medium text-gray-800">Reset Password</p>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">Employee Profile</h1>
                <p class="text-gray-600">Professional HR Management Dashboard</p>
            </div>
            <div class="flex gap-3">
                <a href="send_welcome_message.php?id=<?= $employee_id ?>"
                    class="px-4 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all flex items-center">
                    <i class="fas fa-comment-alt mr-2"></i> Welcome Message
                </a>
                <a href="employees.php"
                    class="px-4 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors flex items-center">
                    <i class="fas fa-arrow-left mr-2"></i> Back
                </a>
            </div>
        </div>

        <!-- Smart Action Buttons -->
        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3 mb-6">
            <a href="edit_employee.php?id=<?= $employee_id ?>"
                class="bg-white p-4 rounded-xl border border-gray-200 hover:border-blue-500 transition-colors text-center group">
                <div class="text-blue-600 text-2xl mb-2 group-hover:scale-110 transition-transform">
                    <i class="fas fa-edit"></i>
                </div>
                <p class="text-sm font-medium text-gray-800">Edit Profile</p>
            </a>

            <a href="generate_id.php?id=<?= $employee_id ?>"
                class="bg-white p-4 rounded-xl border border-gray-200 hover:border-purple-500 transition-colors text-center group">
                <div class="text-purple-600 text-2xl mb-2 group-hover:scale-110 transition-transform">
                    <i class="fas fa-id-card"></i>
                </div>
                <p class="text-sm font-medium text-gray-800">Print ID</p>
            </a>

            <a href="download_profile_pdf.php?id=<?= $employee_id ?>"
                class="bg-white p-4 rounded-xl border border-gray-200 hover:border-green-500 transition-colors text-center group">
                <div class="text-green-600 text-2xl mb-2 group-hover:scale-110 transition-transform">
                    <i class="fas fa-file-pdf"></i>
                </div>
                <p class="text-sm font-medium text-gray-800">Download PDF</p>
            </a>

            <a href="transfer_employee.php?id=<?= $employee_id ?>"
                class="bg-white p-4 rounded-xl border border-gray-200 hover:border-yellow-500 transition-colors text-center group">
                <div class="text-yellow-600 text-2xl mb-2 group-hover:scale-110 transition-transform">
                    <i class="fas fa-exchange-alt"></i>
                </div>
                <p class="text-sm font-medium text-gray-800">Transfer</p>
            </a>

            <a href="suspend_employee.php?id=<?= $employee_id ?>"
                class="bg-white p-4 rounded-xl border border-gray-200 hover:border-red-500 transition-colors text-center group">
                <div class="text-red-600 text-2xl mb-2 group-hover:scale-110 transition-transform">
                    <i class="fas fa-user-lock"></i>
                </div>
                <p class="text-sm font-medium text-gray-800">Suspend</p>
            </a>

            <a href="terminate_employee.php?id=<?= $employee_id ?>"
                class="bg-white p-4 rounded-xl border border-gray-200 hover:border-gray-700 transition-colors text-center group">
                <div class="text-gray-700 text-2xl mb-2 group-hover:scale-110 transition-transform">
                    <i class="fas fa-user-slash"></i>
                </div>
                <p class="text-sm font-medium text-gray-800">Terminate</p>
            </a>
        </div>

        <!-- Employee Overview Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Profile Completeness Card -->
            <div class="info-card p-6">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <p class="text-sm font-medium text-gray-600">Profile Completeness</p>
                        <p class="text-2xl font-bold text-gray-800"><?= $profile_completeness ?>%</p>
                    </div>
                    <div class="relative profile-complete-ring">
                        <svg class="w-full h-full" viewBox="0 0 100 100">
                            <circle cx="50" cy="50" r="45" fill="none" stroke="#e5e7eb" stroke-width="8" />
                            <circle cx="50" cy="50" r="45" fill="none" stroke="#10b981" stroke-width="8"
                                stroke-dasharray="283"
                                stroke-dashoffset="<?= 283 - (283 * $profile_completeness / 100) ?>"
                                stroke-linecap="round" class="progress-ring-circle" />
                        </svg>
                        <div class="absolute inset-0 flex items-center justify-center">
                            <span class="text-xl font-bold text-gray-800"><?= $profile_completeness ?>%</span>
                        </div>
                    </div>
                </div>
                <?php if ($profile_completeness < 100): ?>
                    <p class="text-sm text-gray-600 mb-2">Complete profile to unlock:</p>
                    <ul class="text-xs text-gray-500 space-y-1">
                        <li><i class="fas fa-check-circle text-green-500 mr-1"></i> Emergency Contact
                            <?= !empty($employee['emergency_contact_name']) ? '✓' : '✗' ?>
                        </li>
                        <li><i class="fas fa-check-circle text-green-500 mr-1"></i> Banking Details
                            <?= !empty($employee['bank_account_number']) ? '✓' : '✗' ?>
                        </li>
                        <li><i class="fas fa-check-circle text-green-500 mr-1"></i> Tax Information
                            <?= !empty($employee['tax_number']) ? '✓' : '✗' ?>
                        </li>
                    </ul>
                <?php else: ?>
                    <div class="text-center text-green-600 font-medium">
                        <i class="fas fa-check-circle mr-1"></i> Profile Complete!
                    </div>
                <?php endif; ?>
            </div>

            <!-- Employment Status Card -->
            <div class="info-card p-6">
                <div class="flex items-center mb-4">
                    <div class="w-12 h-12 rounded-xl bg-blue-100 flex items-center justify-center mr-4">
                        <i class="fas fa-briefcase text-blue-600 text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-600">Employment Status</p>
                        <span
                            class="status-badge <?= 'status-' . strtolower(str_replace(' ', '-', $employee['employment_status'])) ?>">
                            <?= htmlspecialchars($employee['employment_status']) ?>
                        </span>
                    </div>
                </div>
                <div class="space-y-3">
                    <div class="flex justify-between">
                        <span class="text-sm text-gray-600">Years of Service</span>
                        <span class="font-bold text-gray-800"><?= $years_of_service ?> years</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-sm text-gray-600">Supervisor</span>
                        <span class="font-medium text-gray-800">
                            <?= $employee['manager_first'] ? htmlspecialchars($employee['manager_first'] . ' ' . $employee['manager_last']) : 'Not Assigned' ?>
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-sm text-gray-600">Work Location</span>
                        <span
                            class="font-medium text-gray-800"><?= htmlspecialchars($employee['work_location']) ?></span>
                    </div>
                </div>
            </div>

            <!-- Attendance & Leave Card -->
            <div class="info-card p-6">
                <div class="flex items-center mb-4">
                    <div class="w-12 h-12 rounded-xl bg-green-100 flex items-center justify-center mr-4">
                        <i class="fas fa-clock text-green-600 text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-600">Attendance & Leave</p>
                        <p class="text-lg font-bold text-gray-800">Last 30 Days</p>
                    </div>
                </div>
                <div class="space-y-3">
                    <div>
                        <div class="flex justify-between mb-1">
                            <span class="text-sm text-gray-600">Present</span>
                            <span class="text-sm font-medium"><?= $attendance['present_days'] ?> days</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-green-500 h-2 rounded-full"
                                style="width: <?= ($attendance['present_days'] / 30) * 100 ?>%"></div>
                        </div>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-sm text-gray-600">Late Arrivals</span>
                        <span
                            class="font-medium <?= $attendance['late_days'] > 5 ? 'text-red-600' : 'text-gray-800' ?>">
                            <?= $attendance['late_days'] ?> days
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-sm text-gray-600">Leave Balance</span>
                        <span class="font-medium text-gray-800"><?= $annual_balance ?>A / <?= $sick_balance ?>S</span>
                    </div>
                </div>
            </div>

            <!-- Performance Card -->
            <div class="info-card p-6">
                <div class="flex items-center mb-4">
                    <div class="w-12 h-12 rounded-xl bg-purple-100 flex items-center justify-center mr-4">
                        <i class="fas fa-chart-line text-purple-600 text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-600">Performance</p>
                        <div class="flex items-center">
                            <div class="text-lg font-bold text-gray-800 mr-2"><?= number_format($avg_rating, 1) ?>/5.0
                            </div>
                            <div class="flex">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i
                                        class="fas fa-star <?= $i <= $avg_rating ? 'text-yellow-400' : 'text-gray-300' ?>"></i>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php if ($avg_rating >= 4.5): ?>
                    <div class="badge-award">
                        <i class="fas fa-trophy mr-1"></i> Top Performer
                    </div>
                <?php elseif ($attendance['present_days'] >= 28): ?>
                    <div class="badge-award">
                        <i class="fas fa-calendar-check mr-1"></i> Perfect Attendance
                    </div>
                <?php endif; ?>
                <div class="mt-4">
                    <p class="text-sm font-medium text-gray-600 mb-2">Documents</p>
                    <div class="flex justify-between items-center">
                        <span class="text-gray-800"><?= $doc_count ?> files</span>
                        <?php if (isset($employee['contract_end_date']) && $employee['contract_end_date'] && strtotime($employee['contract_end_date']) < strtotime('+30 days')): ?>
                            <span class="text-xs bg-red-100 text-red-800 px-2 py-1 rounded">
                                <i class="fas fa-clock mr-1"></i> Contract expires soon
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Profile Card -->
        <div class="info-card overflow-hidden mb-6">
            <!-- Profile Header -->
            <div class="profile-header p-8 text-white">
                <div class="flex flex-col md:flex-row md:items-center">
                    <div class="flex items-center mb-6 md:mb-0 md:mr-8">
                        <div
                            class="w-28 h-28 rounded-full bg-white/20 flex items-center justify-center text-4xl font-bold text-white border-4 border-white/30 relative">
                            <?= $initials ?>
                            <!-- QR Code Badge -->
                            <div class="absolute -bottom-2 -right-2 bg-white rounded-lg p-2 shadow-lg">
                                <a href="generate_qr_code.php?id=<?= $employee_id ?>">
                                    <div id="qrCodePlaceholder"
                                        class="w-12 h-12 bg-white flex items-center justify-center">
                                        <i class="fas fa-qrcode text-purple-600"></i>
                                    </div>
                                </a>
                            </div>
                        </div>
                        <div class="ml-6">
                            <h2 class="text-3xl font-bold mb-2"><?= htmlspecialchars($full_name) ?></h2>
                            <p class="text-blue-100 text-lg mb-2"><?= htmlspecialchars($employee['position_title']) ?>
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <span class="bg-white/20 px-3 py-1 rounded-full text-sm">
                                    <i class="fas fa-id-card mr-1"></i>
                                    <?= htmlspecialchars($employee['employee_code']) ?>
                                </span>
                                <span class="bg-white/20 px-3 py-1 rounded-full text-sm">
                                    <i class="fas fa-building mr-1"></i>
                                    <?= htmlspecialchars($employee['department_name'] ?? 'No Department') ?>
                                </span>
                                <span
                                    class="status-badge <?= 'status-' . strtolower(str_replace(' ', '-', $employee['employment_status'])) ?>">
                                    <?= htmlspecialchars($employee['employment_status']) ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- AI Summary -->
                    <div class="md:ml-auto bg-white/10 p-6 rounded-xl max-w-md">
                        <h4 class="font-bold mb-2 text-lg">
                            <i class="fas fa-robot mr-2"></i>AI Summary
                        </h4>
                        <p class="text-blue-100 text-sm leading-relaxed">
                            <?php
                            $summary = "This employee has been active for $years_of_service year" . ($years_of_service != 1 ? 's' : '') . ", ";
                            if ($attendance['present_days'] >= 25) {
                                $summary .= "excellent attendance, ";
                            }
                            if ($avg_rating >= 4.0) {
                                $summary .= "top performance ratings, ";
                            }
                            if ($employee['employment_status'] == 'Active') {
                                $summary .= "and no disciplinary issues.";
                            }
                            echo $summary;
                            ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Tab Navigation -->
            <div class="border-b border-gray-200 bg-white">
                <nav class="flex overflow-x-auto">
                    <button onclick="showTab('personal')" class="tab-button flex-shrink-0 active">
                        <i class="fas fa-user-circle mr-2"></i> Profile
                    </button>
                    <button onclick="showTab('employment')" class="tab-button flex-shrink-0">
                        <i class="fas fa-briefcase mr-2"></i> Employment
                    </button>
                    <a href="../attendance/time_attendance.php?employee_id=<?= $employee_id ?>"
                        class="tab-button flex-shrink-0">
                        <i class="fas fa-clock mr-2"></i> Attendance
                    </a>
                    <a href="../leave/leave_management.php?employee_id=<?= $employee_id ?>"
                        class="tab-button flex-shrink-0">
                        <i class="fas fa-umbrella-beach mr-2"></i> Leave
                    </a>
                    <a href="../payroll/payroll.php?employee_id=<?= $employee_id ?>" class="tab-button flex-shrink-0">
                        <i class="fas fa-money-bill-wave mr-2"></i> Payroll
                    </a>
                    <a href="view_documents.php?id=<?= $employee_id ?>" class="tab-button flex-shrink-0">
                        <i class="fas fa-file-alt mr-2"></i> Documents
                    </a>
                    <a href="../performance/performance_management.php?employee_id=<?= $employee_id ?>"
                        class="tab-button flex-shrink-0">
                        <i class="fas fa-chart-line mr-2"></i> Performance
                    </a>
                    <a href="../disciplinary/disciplinary_actions.php?employee_id=<?= $employee_id ?>"
                        class="tab-button flex-shrink-0">
                        <i class="fas fa-exclamation-triangle mr-2"></i> Disciplinary
                    </a>
                    <a href="../activity/activity_log.php?employee_id=<?= $employee_id ?>"
                        class="tab-button flex-shrink-0">
                        <i class="fas fa-history mr-2"></i> Audit Log
                    </a>
                </nav>
            </div>

            <!-- Tab Content -->
            <div class="p-8">
                <!-- Profile Tab -->
                <div id="personal-tab" class="tab-content active">
                    <h3 class="text-xl font-semibold text-gray-800 mb-6">Personal Information</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <div class="space-y-6">
                            <div>
                                <h4 class="text-lg font-medium text-gray-700 mb-4">Basic Information</h4>
                                <div class="space-y-4">
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Full Name</label>
                                        <p class="text-gray-800 font-medium"><?= htmlspecialchars($full_name) ?></p>
                                    </div>
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Date of
                                            Birth</label>
                                        <p class="text-gray-800">
                                            <?= $employee['date_of_birth'] ? date('F d, Y', strtotime($employee['date_of_birth'])) : 'Not specified' ?>
                                        </p>
                                    </div>
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Gender</label>
                                        <p class="text-gray-800">
                                            <?= htmlspecialchars($employee['gender'] ?? 'Not specified') ?>
                                        </p>
                                    </div>
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">National ID</label>
                                        <p class="text-gray-800">
                                            <?= htmlspecialchars($employee['national_id'] ?? 'Not specified') ?>
                                        </p>
                                    </div>
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Blood Group</label>
                                        <p class="text-gray-800">
                                            <?= htmlspecialchars($employee['blood_group'] ?? 'Not specified') ?>
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <h4 class="text-lg font-medium text-gray-700 mb-4">Skills Matrix</h4>
                                <div class="flex flex-wrap gap-2">
                                    <?php if (!empty($employee['skills'])):
                                        $skills = explode(',', $employee['skills']);
                                        foreach ($skills as $skill):
                                            ?>
                                            <span class="skill-pill">
                                                <i class="fas fa-star mr-1"></i> <?= trim(htmlspecialchars($skill)) ?>
                                            </span>
                                        <?php endforeach; else: ?>
                                        <p class="text-gray-500">No skills specified</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-6">
                            <div>
                                <h4 class="text-lg font-medium text-gray-700 mb-4">Contact Information</h4>
                                <div class="space-y-4">
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Work Email</label>
                                        <p class="text-gray-800"><?= htmlspecialchars($employee['work_email']) ?></p>
                                    </div>
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Personal
                                            Phone</label>
                                        <p class="text-gray-800"><?= htmlspecialchars($employee['personal_phone']) ?>
                                        </p>
                                    </div>
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Address</label>
                                        <p class="text-gray-800">
                                            <?= htmlspecialchars($employee['address'] ?? 'Not specified') ?>
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <h4 class="text-lg font-medium text-gray-700 mb-4">Emergency Contact</h4>
                                <div class="bg-red-50 border border-red-200 rounded-xl p-6">
                                    <div class="space-y-4">
                                        <div>
                                            <label class="block text-sm font-medium text-red-700 mb-1">Contact
                                                Person</label>
                                            <p class="text-gray-800 font-medium">
                                                <?= htmlspecialchars($employee['emergency_contact_name'] ?? 'Not specified') ?>
                                            </p>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-red-700 mb-1">Phone
                                                Number</label>
                                            <p class="text-gray-800">
                                                <?= htmlspecialchars($employee['emergency_contact_phone'] ?? 'Not specified') ?>
                                            </p>
                                        </div>
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-red-700 mb-1">Relationship</label>
                                            <p class="text-gray-800">
                                                <?= htmlspecialchars($employee['emergency_contact_relationship'] ?? 'Not specified') ?>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <?php if ($next_of_kin): ?>
                                <div>
                                    <h4 class="text-lg font-medium text-gray-700 mb-4">Next of Kin</h4>
                                    <div class="space-y-4">
                                        <div class="detail-row">
                                            <label class="block text-sm font-medium text-gray-600 mb-1">Name</label>
                                            <p class="text-gray-800"><?= htmlspecialchars($next_of_kin['name']) ?></p>
                                        </div>
                                        <div class="detail-row">
                                            <label class="block text-sm font-medium text-gray-600 mb-1">Relationship</label>
                                            <p class="text-gray-800"><?= htmlspecialchars($next_of_kin['relationship']) ?>
                                            </p>
                                        </div>
                                        <div class="detail-row">
                                            <label class="block text-sm font-medium text-gray-600 mb-1">Contact</label>
                                            <p class="text-gray-800"><?= htmlspecialchars($next_of_kin['contact_number']) ?>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Employment Tab -->
                <div id="employment-tab" class="tab-content">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-xl font-semibold text-gray-800">Employment History</h3>
                        <a href="add_promotion.php?id=<?= $employee_id ?>"
                            class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            <i class="fas fa-plus mr-2"></i> Add Promotion
                        </a>
                    </div>

                    <!-- Career Timeline -->
                    <div class="mb-8">
                        <h4 class="text-lg font-medium text-gray-700 mb-4">Career Timeline</h4>
                        <div class="relative pl-8 border-l-2 border-blue-200">
                            <div class="timeline-item">
                                <div class="absolute -left-3 w-6 h-6 bg-blue-600 rounded-full border-4 border-white">
                                </div>
                                <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm ml-4">
                                    <div class="flex justify-between items-start mb-2">
                                        <h4 class="font-semibold text-gray-800">Current Position</h4>
                                        <span class="text-sm text-gray-500">Since
                                            <?= date('M Y', strtotime($employee['hire_date'])) ?></span>
                                    </div>
                                    <p class="text-gray-600"><?= htmlspecialchars($employee['position_title']) ?> -
                                        <?= htmlspecialchars($employee['department_name']) ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <div class="space-y-6">
                            <div>
                                <h4 class="text-lg font-medium text-gray-700 mb-4">Contract Details</h4>
                                <div class="space-y-4">
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Contract
                                            Type</label>
                                        <p class="text-gray-800"><?= htmlspecialchars($employee['employment_type']) ?>
                                        </p>
                                    </div>
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Start Date</label>
                                        <p class="text-gray-800 font-medium">
                                            <?= date('F d, Y', strtotime($employee['hire_date'])) ?>
                                        </p>
                                    </div>
                                    <?php if (isset($employee['contract_end_date']) && $employee['contract_end_date']): ?>
                                        <div class="detail-row">
                                            <label class="block text-sm font-medium text-gray-600 mb-1">End Date</label>
                                            <p
                                                class="text-gray-800 <?= strtotime($employee['contract_end_date']) < strtotime('+30 days') ? 'text-red-600 font-bold' : '' ?>">
                                                <?= date('F d, Y', strtotime($employee['contract_end_date'])) ?>
                                                <?php if (strtotime($employee['contract_end_date']) < strtotime('+30 days')): ?>
                                                    <span class="text-xs bg-red-100 text-red-800 px-2 py-1 rounded ml-2">
                                                        <i class="fas fa-exclamation-triangle mr-1"></i> Expiring soon
                                                    </span>
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-6">
                            <div>
                                <h4 class="text-lg font-medium text-gray-700 mb-4">Work Details</h4>
                                <div class="space-y-4">
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Job Grade</label>
                                        <p class="text-gray-800">
                                            <?= htmlspecialchars($employee['job_grade'] ?? 'Not specified') ?>
                                        </p>
                                    </div>
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Reporting To</label>
                                        <p class="text-gray-800">
                                            <?= $employee['manager_first'] ? htmlspecialchars($employee['manager_first'] . ' ' . $employee['manager_last']) : 'Not specified' ?>
                                        </p>
                                    </div>
                                    <div class="detail-row">
                                        <label class="block text-sm font-medium text-gray-600 mb-1">Work
                                            Schedule</label>
                                        <p class="text-gray-800"><?= htmlspecialchars($employee['work_schedule']) ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Attendance Tab (Now linked to time_attendance.php) -->
                <div id="attendance-tab" class="tab-content">
                    <div class="text-center py-8">
                        <i class="fas fa-clock text-4xl text-blue-500 mb-4"></i>
                        <h3 class="text-xl font-semibold text-gray-800 mb-4">Attendance & Time Tracking</h3>
                        <p class="text-gray-600 mb-6">Click the Attendance tab above to view detailed attendance
                            records.</p>
                        <a href="../attendance/time_attendance.php?employee_id=<?= $employee_id ?>"
                            class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            <i class="fas fa-external-link-alt mr-2"></i> Go to Attendance Management
                        </a>
                    </div>
                </div>

                <!-- Leave Tab (Now linked to leave_management.php) -->
                <div id="leave-tab" class="tab-content">
                    <div class="text-center py-8">
                        <i class="fas fa-umbrella-beach text-4xl text-green-500 mb-4"></i>
                        <h3 class="text-xl font-semibold text-gray-800 mb-4">Leave Management</h3>
                        <p class="text-gray-600 mb-6">Click the Leave tab above to manage leave requests and balances.
                        </p>
                        <a href="../leave/leave_management.php?employee_id=<?= $employee_id ?>"
                            class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                            <i class="fas fa-external-link-alt mr-2"></i> Go to Leave Management
                        </a>
                    </div>
                </div>

                <!-- Payroll Tab (Now linked to payroll.php) -->
                <div id="payroll-tab" class="tab-content">
                    <div class="text-center py-8">
                        <i class="fas fa-money-bill-wave text-4xl text-yellow-500 mb-4"></i>
                        <h3 class="text-xl font-semibold text-gray-800 mb-4">Payroll & Compensation</h3>
                        <p class="text-gray-600 mb-6">Click the Payroll tab above to view salary details and payslips.
                        </p>
                        <a href="../payroll/payroll.php?employee_id=<?= $employee_id ?>"
                            class="px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700">
                            <i class="fas fa-external-link-alt mr-2"></i> Go to Payroll
                        </a>
                    </div>
                </div>

                <!-- Documents Tab -->
                <div id="documents-tab" class="tab-content">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-xl font-semibold text-gray-800">Document Management</h3>
                        <a href="upload_document.php?id=<?= $employee_id ?>"
                            class="px-4 py-2 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90">
                            <i class="fas fa-upload mr-2"></i> Upload Document
                        </a>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <!-- Contract -->
                        <a href="view_document.php?employee_id=<?= $employee_id ?>&type=contract"
                            class="document-card group">
                            <div class="text-4xl text-gray-400 mb-4 group-hover:text-blue-600 transition-colors">
                                <i class="fas fa-file-contract"></i>
                            </div>
                            <h4 class="font-medium text-gray-700 mb-2 group-hover:text-blue-700">Employment Contract
                            </h4>
                            <p class="text-sm text-gray-500 mb-2">Signed agreement</p>
                            <div class="text-xs text-gray-400">
                                <?php if (isset($employee['contract_end_date']) && $employee['contract_end_date']): ?>
                                    Expires: <?= date('M d, Y', strtotime($employee['contract_end_date'])) ?>
                                <?php else: ?>
                                    Not uploaded
                                <?php endif; ?>
                            </div>
                        </a>

                        <!-- ID Copy -->
                        <a href="view_document.php?employee_id=<?= $employee_id ?>&type=id" class="document-card group">
                            <div class="text-4xl text-gray-400 mb-4 group-hover:text-purple-600 transition-colors">
                                <i class="fas fa-id-card"></i>
                            </div>
                            <h4 class="font-medium text-gray-700 mb-2 group-hover:text-purple-700">ID Copy</h4>
                            <p class="text-sm text-gray-500 mb-2">Government ID</p>
                            <div class="text-xs text-gray-400">Not uploaded</div>
                        </a>

                        <!-- Certificates -->
                        <a href="view_document.php?employee_id=<?= $employee_id ?>&type=certificates"
                            class="document-card group">
                            <div class="text-4xl text-gray-400 mb-4 group-hover:text-green-600 transition-colors">
                                <i class="fas fa-graduation-cap"></i>
                            </div>
                            <h4 class="font-medium text-gray-700 mb-2 group-hover:text-green-700">Certificates</h4>
                            <p class="text-sm text-gray-500 mb-2">Academic & Professional</p>
                            <div class="text-xs text-gray-400"><?= $doc_count ?> files</div>
                        </a>

                        <!-- CV/Resume -->
                        <a href="view_document.php?employee_id=<?= $employee_id ?>&type=cv" class="document-card group">
                            <div class="text-4xl text-gray-400 mb-4 group-hover:text-yellow-600 transition-colors">
                                <i class="fas fa-file-alt"></i>
                            </div>
                            <h4 class="font-medium text-gray-700 mb-2 group-hover:text-yellow-700">CV/Resume</h4>
                            <p class="text-sm text-gray-500 mb-2">Latest resume</p>
                            <div class="text-xs text-gray-400">Not uploaded</div>
                        </a>

                        <!-- Appointment Letter -->
                        <a href="view_document.php?employee_id=<?= $employee_id ?>&type=appointment"
                            class="document-card group">
                            <div class="text-4xl text-gray-400 mb-4 group-hover:text-red-600 transition-colors">
                                <i class="fas fa-envelope-open-text"></i>
                            </div>
                            <h4 class="font-medium text-gray-700 mb-2 group-hover:text-red-700">Appointment Letter</h4>
                            <p class="text-sm text-gray-500 mb-2">Official appointment</p>
                            <div class="text-xs text-gray-400">Not uploaded</div>
                        </a>

                        <!-- NOC -->
                        <a href="view_document.php?employee_id=<?= $employee_id ?>&type=noc"
                            class="document-card group">
                            <div class="text-4xl text-gray-400 mb-4 group-hover:text-indigo-600 transition-colors">
                                <i class="fas fa-file-signature"></i>
                            </div>
                            <h4 class="font-medium text-gray-700 mb-2 group-hover:text-indigo-700">NOC</h4>
                            <p class="text-sm text-gray-500 mb-2">No Objection Certificate</p>
                            <div class="text-xs text-gray-400">Not uploaded</div>
                        </a>
                    </div>

                    <!-- Document Expiry Alerts -->
                    <?php if (isset($employee['contract_end_date']) && $employee['contract_end_date'] && strtotime($employee['contract_end_date']) < strtotime('+30 days')): ?>
                        <div class="mt-8 bg-red-50 border border-red-200 rounded-xl p-6">
                            <div class="flex items-center">
                                <i class="fas fa-exclamation-triangle text-red-600 text-2xl mr-4"></i>
                                <div class="flex-1">
                                    <h4 class="font-bold text-red-800 mb-1">Document Expiry Alert</h4>
                                    <p class="text-red-700">Employment contract expires on
                                        <?= date('F d, Y', strtotime($employee['contract_end_date'])) ?>.
                                    </p>
                                </div>
                                <a href="renew_contract.php?id=<?= $employee_id ?>"
                                    class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700">
                                    Renew Contract
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Performance Tab (Now linked to performance_management.php) -->
                <div id="performance-tab" class="tab-content">
                    <div class="text-center py-8">
                        <i class="fas fa-chart-line text-4xl text-purple-500 mb-4"></i>
                        <h3 class="text-xl font-semibold text-gray-800 mb-4">Performance Management</h3>
                        <p class="text-gray-600 mb-6">Click the Performance tab above to view appraisal history and
                            KPIs.</p>
                        <a href="../performance/performance_management.php?employee_id=<?= $employee_id ?>"
                            class="px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700">
                            <i class="fas fa-external-link-alt mr-2"></i> Go to Performance Management
                        </a>
                    </div>
                </div>

                <!-- Disciplinary Tab (Now linked to disciplinary_actions.php) -->
                <div id="disciplinary-tab" class="tab-content">
                    <div class="text-center py-8">
                        <i class="fas fa-exclamation-triangle text-4xl text-red-500 mb-4"></i>
                        <h3 class="text-xl font-semibold text-gray-800 mb-4">Disciplinary Records</h3>
                        <p class="text-gray-600 mb-6">Click the Disciplinary tab above to view and manage disciplinary
                            actions.</p>
                        <a href="../disciplinary/disciplinary_actions.php?employee_id=<?= $employee_id ?>"
                            class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700">
                            <i class="fas fa-external-link-alt mr-2"></i> Go to Disciplinary Actions
                        </a>
                    </div>
                </div>

                <!-- Audit Log Tab (Now linked to activity_log.php) -->
                <div id="audit-tab" class="tab-content">
                    <div class="text-center py-8">
                        <i class="fas fa-history text-4xl text-gray-500 mb-4"></i>
                        <h3 class="text-xl font-semibold text-gray-800 mb-4">Activity & Audit Log</h3>
                        <p class="text-gray-600 mb-6">Click the Audit Log tab above to view activity history.</p>
                        <a href="../activity/activity_log.php?employee_id=<?= $employee_id ?>"
                            class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                            <i class="fas fa-external-link-alt mr-2"></i> Go to Activity Log
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Footer -->
        <div class="flex justify-between items-center mt-8 pt-6 border-t border-gray-200">
            <div class="text-sm text-gray-500">
                <i class="fas fa-shield-alt mr-2"></i> Last updated:
                <?= date('F d, Y H:i', strtotime($employee['updated_at'])) ?>
            </div>
            <div class="flex gap-3">
                <button onclick="printProfile()"
                    class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 flex items-center">
                    <i class="fas fa-print mr-2"></i> Print
                </button>
                <a href="mailto:<?= htmlspecialchars($employee['work_email']) ?>"
                    class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 flex items-center">
                    <i class="fas fa-envelope mr-2"></i> Email
                </a>
                <a href="advanced_actions.php?id=<?= $employee_id ?>"
                    class="px-4 py-2 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-lg hover:opacity-90 flex items-center">
                    <i class="fas fa-cog mr-2"></i> More Actions
                </a>
            </div>
        </div>
    </div>

    <script>
        // Tab switching functionality
        function showTab(tabName) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });

            // Remove active class from all tab buttons
            document.querySelectorAll('.tab-button').forEach(button => {
                button.classList.remove('active');
            });

            // Show selected tab content
            document.getElementById(tabName + '-tab').classList.add('active');

            // Add active class to clicked button
            event.target.classList.add('active');
        }

        // Quick Actions Modal
        function showQuickActions() {
            document.getElementById('quickActionsModal').classList.remove('hidden');
        }

        function hideQuickActions() {
            document.getElementById('quickActionsModal').classList.add('hidden');
        }

        // Action Functions
        function printProfile() {
            window.print();
        }

        // Initialize charts
        document.addEventListener('DOMContentLoaded', function () {
            // Attendance Chart
            const attendanceCtx = document.getElementById('attendanceChart')?.getContext('2d');
            if (attendanceCtx) {
                new Chart(attendanceCtx, {
                    type: 'bar',
                    data: {
                        labels: ['Present', 'Late', 'Absent', 'Leave'],
                        datasets: [{
                            label: 'Last 30 Days',
                            data: [<?= $attendance['present_days'] ?>, <?= $attendance['late_days'] ?>, <?= $attendance['absent_days'] ?>, 0],
                            backgroundColor: [
                                '#10b981',
                                '#f59e0b',
                                '#ef4444',
                                '#8b5cf6'
                            ]
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: {
                            legend: { display: false }
                        }
                    }
                });
            }

            // Salary Chart
            const salaryCtx = document.getElementById('salaryChart')?.getContext('2d');
            if (salaryCtx) {
                new Chart(salaryCtx, {
                    type: 'line',
                    data: {
                        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                        datasets: [{
                            label: 'Basic Salary (MWK)',
                            data: [1200000, 1200000, 1200000, 1200000, 1200000, 1200000],
                            borderColor: '#667eea',
                            backgroundColor: 'rgba(102, 126, 234, 0.1)',
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            y: {
                                beginAtZero: false
                            }
                        }
                    }
                });
            }

            // Performance Chart
            const performanceCtx = document.getElementById('performanceChart')?.getContext('2d');
            if (performanceCtx) {
                new Chart(performanceCtx, {
                    type: 'line',
                    data: {
                        labels: ['Q1', 'Q2', 'Q3', 'Q4'],
                        datasets: [{
                            label: 'Performance Rating',
                            data: [3.8, 3.9, 4.2, 4.5],
                            borderColor: '#f59e0b',
                            backgroundColor: 'rgba(245, 158, 11, 0.1)',
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            y: {
                                min: 3,
                                max: 5
                            }
                        }
                    }
                });
            }

            // Generate attendance heatmap
            generateAttendanceHeatmap();
        });

        function generateAttendanceHeatmap() {
            const heatmap = document.getElementById('attendanceHeatmap');
            if (!heatmap) return;

            const days = 30;

            for (let i = 0; i < days; i++) {
                const dayDiv = document.createElement('div');
                dayDiv.className = 'heatmap-day';

                // Random status for demo (in production, use actual data)
                const statuses = ['heatmap-present', 'heatmap-late', 'heatmap-absent', 'heatmap-leave'];
                const randomStatus = statuses[Math.floor(Math.random() * statuses.length)];
                dayDiv.classList.add(randomStatus);

                dayDiv.title = `Day ${i + 1}: ${randomStatus.replace('heatmap-', '')}`;
                heatmap.appendChild(dayDiv);
            }
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function (e) {
            // Ctrl + E to edit
            if (e.ctrlKey && e.key === 'e') {
                e.preventDefault();
                window.location.href = 'edit_employee.php?id=<?= $employee_id ?>';
            }
            // Ctrl + B to go back
            if (e.ctrlKey && e.key === 'b') {
                e.preventDefault();
                window.location.href = 'employees.php';
            }
            // Ctrl + P to print
            if (e.ctrlKey && e.key === 'p') {
                e.preventDefault();
                printProfile();
            }
            // Escape to close modal
            if (e.key === 'Escape') {
                hideQuickActions();
            }
        });

        // Close modal when clicking outside
        const modal = document.getElementById('quickActionsModal');
        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === this) {
                    hideQuickActions();
                }
            });
        }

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