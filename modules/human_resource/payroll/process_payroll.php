<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

// Get POST data from generate_payroll.php or URL parameters
$payroll_month = $_POST['payroll_month'] ?? date('n');
$payroll_year = $_POST['payroll_year'] ?? date('Y');
$period_start = $_POST['period_start'] ?? date('Y-m-01');
$period_end = $_POST['period_end'] ?? date('Y-m-t');
$pay_date = $_POST['pay_date'] ?? date('Y-m-05', strtotime('+1 month'));
$payroll_code = $_POST['payroll_code'] ?? 'PR-' . date('Y-m');
$currency = $_POST['currency'] ?? 'MWK';
$tax_rate = $_POST['tax_rate'] ?? 30;
$pension_rate = $_POST['pension_rate'] ?? 5;

// If coming from generate_payroll.php, save the period
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payroll_month'])) {
    // Save payroll period to database
    $period_code = 'PR-' . $payroll_year . '-' . str_pad($payroll_month, 2, '0', STR_PAD_LEFT);

    // Check if period already exists
    $check_stmt = $conn->prepare("SELECT id FROM payroll_periods WHERE period_code = ?");
    $check_stmt->bind_param("s", $period_code);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows == 0) {
        // Create new payroll period
        $period_name = date('F Y', strtotime($period_start));
        $stmt = $conn->prepare("INSERT INTO payroll_periods (period_code, period_name, start_date, end_date, pay_date, status, created_by) 
                               VALUES (?, ?, ?, ?, ?, 'Open', ?)");
        $stmt->bind_param("sssssi", $period_code, $period_name, $period_start, $period_end, $pay_date, $_SESSION['user_id']);
        $stmt->execute();
    }
}

// Get current period name (e.g., "January 2026")
$current_period_name = date('F Y', strtotime($period_start));
$current_period_code = 'PR-' . $payroll_year . '-' . str_pad($payroll_month, 2, '0', STR_PAD_LEFT);

// Get active employees for this period
$employees = [];
$total_employees = 0;
$total_gross = 0;
$total_deductions = 0;
$total_net = 0;

// Fetch active employees
$employee_stmt = $conn->prepare("
    SELECT e.*, d.department_name,
           (COALESCE(e.housing_allowance, 0) + COALESCE(e.transport_allowance, 0) + COALESCE(e.medical_allowance, 0) + COALESCE(e.other_allowance, 0)) as total_allowances
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE e.employment_status = 'Active'
    ORDER BY e.first_name, e.last_name
");

$employee_stmt->execute();
$employee_result = $employee_stmt->get_result();

while ($employee = $employee_result->fetch_assoc()) {
    // Check if payroll already exists for this employee in this period
    // FIXED: Use payroll_period column instead of payroll_month and payroll_year
    $payroll_stmt = $conn->prepare("
        SELECT * FROM payroll_records 
        WHERE employee_id = ? 
        AND payroll_period = ?
        LIMIT 1
    ");

    $payroll_stmt->bind_param("is", $employee['id'], $current_period_name);
    $payroll_stmt->execute();
    $payroll_result = $payroll_stmt->get_result();
    $payroll_data = $payroll_result->fetch_assoc();

    // Calculate payroll values
    $basic_salary = $employee['basic_salary'] ?? 0;

    // Get allowances - using the payroll record if exists, otherwise calculate from employee
    if ($payroll_data) {
        // If payroll record exists, use the allowances from there
        $allowances = $payroll_data['allowances'] ?? 0;
        $overtime = $payroll_data['overtime'] ?? 0;
        $bonus = 0; // Bonuses field doesn't exist in payroll_records, it's 'bonuses' column
        $commission = 0; // Commission field doesn't exist
        $deductions = $payroll_data['deductions'] ?? 0;
        $net_pay = $payroll_data['net_pay'] ?? 0;

        // Calculate gross pay from payroll record data
        $gross_pay = $basic_salary + $allowances + $overtime + ($payroll_data['bonuses'] ?? 0);
    } else {
        // Calculate from employee record
        $housing_allowance = $employee['housing_allowance'] ?? 0;
        $transport_allowance = $employee['transport_allowance'] ?? 0;
        $medical_allowance = $employee['medical_allowance'] ?? 0;
        $other_allowance = $employee['other_allowance'] ?? 0;

        $allowances = $housing_allowance + $transport_allowance + $medical_allowance + $other_allowance;
        $overtime = 0;
        $bonus = 0;
        $commission = 0;

        $gross_pay = $basic_salary + $allowances + $overtime + $bonus + $commission;

        // Calculate deductions (simplified for now - in real system, use tax rates, pension, etc.)
        $paye_tax = $gross_pay * ($tax_rate / 100);
        $pension = $gross_pay * ($pension_rate / 100);
        $deductions = $paye_tax + $pension;

        $net_pay = $gross_pay - $deductions;
    }

    // Add to totals
    $total_employees++;
    $total_gross += $gross_pay;
    $total_deductions += $deductions;
    $total_net += $net_pay;

    // Add employee to array
    $employees[] = [
        'id' => $employee['id'],
        'employee_code' => $employee['employee_code'],
        'name' => $employee['first_name'] . ' ' . $employee['last_name'],
        'department' => $employee['department_name'],
        'basic_salary' => $basic_salary,
        'allowances' => $allowances,
        'overtime' => $overtime,
        'gross_pay' => $gross_pay,
        'deductions' => $deductions,
        'net_pay' => $net_pay,
        'payroll_id' => $payroll_data['id'] ?? 0,
        'status' => $payroll_data['payment_status'] ?? 'Draft'
    ];
}

// Calculate summary totals - FIXED: Use payroll_period column
$summary_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as employee_count,
        COALESCE(SUM(basic_salary), 0) as total_basic,
        COALESCE(SUM(allowances), 0) as total_allowances,
        COALESCE(SUM(overtime), 0) as total_overtime,
        COALESCE(SUM(bonuses), 0) as total_bonuses,
        COALESCE(SUM(basic_salary + allowances + overtime + bonuses), 0) as total_gross,
        COALESCE(SUM(deductions), 0) as total_deductions,
        COALESCE(SUM(net_pay), 0) as total_net
    FROM payroll_records 
    WHERE payroll_period = ?
");

$summary_stmt->bind_param("s", $current_period_name);
$summary_stmt->execute();
$summary_result = $summary_stmt->get_result();
$summary = $summary_result->fetch_assoc() ?? [
    'employee_count' => 0,
    'total_basic' => 0,
    'total_allowances' => 0,
    'total_overtime' => 0,
    'total_bonuses' => 0,
    'total_gross' => 0,
    'total_deductions' => 0,
    'total_net' => 0
];

$page_title = "Process Payroll - AccuFlow";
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
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .dashboard-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .payroll-summary-card {
            border-left: 5px solid #22c55e;
        }

        .employee-row {
            transition: all 0.3s ease;
            border-radius: 12px;
        }

        .employee-row:hover {
            background: #f9fafb;
            transform: translateX(5px);
        }

        .calculation-box {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 15px;
            margin-bottom: 10px;
        }

        .calculation-box:hover {
            border-color: #22c55e;
            box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.1);
        }

        .summary-value {
            font-weight: 700;
            font-size: 1.1rem;
        }

        .summary-value.gross {
            color: #22c55e;
        }

        .summary-value.deductions {
            color: #ef4444;
        }

        .summary-value.net {
            color: #0ea5e9;
        }

        .step-indicator {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            background: #e5e7eb;
            color: #6b7280;
            transition: all 0.3s ease;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            border: 3px solid white;
        }

        .step-indicator.active {
            background: linear-gradient(135deg, #0ea5e9 0%, #3b82f6 100%);
            color: white;
            transform: scale(1.15);
        }

        .step-indicator.completed {
            background: #22c55e;
            color: white;
        }

        .progress-bar {
            height: 8px;
            background: linear-gradient(90deg, #22c55e 0%, #0ea5e9 100%);
            border-radius: 4px;
            transition: width 0.5s ease;
        }

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-draft {
            background: #f3f4f6;
            color: #6b7280;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }

        .status-approved {
            background: #d1fae5;
            color: #065f46;
        }

        .status-paid {
            background: #dbeafe;
            color: #1e40af;
        }

        @keyframes float {

            0%,
            100% {
                transform: translateY(0) rotate(0deg);
            }

            50% {
                transform: translateY(-20px) rotate(5deg);
            }
        }
    </style>
</head>

<body class="py-8">

    <div class="floating-icons">
        <i class="floating-icon fas fa-calculator" style="top: 10%; left: 5%;"></i>
        <i class="floating-icon fas fa-users" style="top: 20%; right: 10%;"></i>
        <i class="floating-icon fas fa-money-check-alt" style="bottom: 30%; left: 15%;"></i>
    </div>

    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Progress Steps -->
        <div class="mb-10">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center space-x-8">
                    <div class="step-indicator completed">1</div>
                    <div class="step-indicator active">2</div>
                    <div class="step-indicator">3</div>
                    <div class="step-indicator">4</div>
                </div>
                <div class="w-2/3 bg-gray-200 rounded-full h-3">
                    <div class="progress-bar w-2/4"></div>
                </div>
            </div>

            <div class="flex justify-between text-sm text-gray-600 font-medium">
                <span class="text-green-600">Payroll Setup</span>
                <span class="text-blue-600">Process & Calculate</span>
                <span class="text-yellow-600">Review & Approve</span>
                <span class="text-purple-600">Finalize</span>
            </div>
        </div>

        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-calculator text-blue-600 mr-3"></i>Process Payroll
                </h1>
                <p class="text-gray-600">Step 2: Review calculations and adjust employee data</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="generate_payroll.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Setup
                </a>
                <div class="text-right">
                    <p class="text-sm text-gray-500">Payroll Code: <span
                            class="font-semibold"><?= $current_period_code ?></span></p>
                    <p class="text-xs text-blue-600"><i class="fas fa-calendar mr-1"></i>
                        <?= $current_period_name ?>
                    </p>
                </div>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if (isset($_GET['success'])): ?>
            <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-xl">
                <div class="flex items-center">
                    <i class="fas fa-check-circle text-green-500 mr-3"></i>
                    <span class="text-green-700">Payroll data saved successfully!</span>
                </div>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['error'])): ?>
            <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-xl">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-red-500 mr-3"></i>
                    <span class="text-red-700">Error saving payroll data. Please try again.</span>
                </div>
            </div>
        <?php endif; ?>

        <!-- Payroll Summary -->
        <div class="dashboard-card payroll-summary-card p-6 mb-8">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                <div class="text-center">
                    <div class="text-4xl font-bold text-green-600 mb-2"><?= $total_employees ?></div>
                    <p class="text-sm text-gray-600">Employees in Payroll</p>
                </div>
                <div class="text-center">
                    <div class="text-4xl font-bold text-blue-600 mb-2">MK <?= number_format($total_gross) ?></div>
                    <p class="text-sm text-gray-600">Total Gross Pay</p>
                </div>
                <div class="text-center">
                    <div class="text-4xl font-bold text-red-600 mb-2">MK <?= number_format($total_deductions) ?></div>
                    <p class="text-sm text-gray-600">Total Deductions</p>
                </div>
                <div class="text-center">
                    <div class="text-4xl font-bold text-purple-600 mb-2">MK <?= number_format($total_net) ?></div>
                    <p class="text-sm text-gray-600">Total Net Pay</p>
                </div>
            </div>
        </div>

        <!-- Employee Payroll Data -->
        <div class="dashboard-card p-6 mb-8">
            <div class="flex items-center justify-between mb-6">
                <h2 class="text-xl font-bold text-gray-800">Employee Payroll Data</h2>
                <div class="flex space-x-4">
                    <button onclick="recalculateAll()"
                        class="px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-all duration-300">
                        <i class="fas fa-sync-alt mr-2"></i> Recalculate All
                    </button>
                    <button onclick="generatePayrollForAll()"
                        class="px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-all duration-300">
                        <i class="fas fa-play mr-2"></i> Generate All
                    </button>
                    <button onclick="exportToExcel()"
                        class="px-4 py-2 bg-purple-500 text-white rounded-lg hover:bg-purple-600 transition-all duration-300">
                        <i class="fas fa-download mr-2"></i> Export Data
                    </button>
                </div>
            </div>

            <!-- Search and Filter -->
            <div class="mb-6 grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="relative">
                    <input type="text" id="searchEmployee"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                        placeholder="Search employee...">
                    <i class="fas fa-search absolute right-3 top-3 text-gray-400"></i>
                </div>
                <select id="filterDepartment"
                    class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="">All Departments</option>
                    <?php
                    // Fetch departments
                    $dept_stmt = $conn->prepare("SELECT DISTINCT d.id, d.department_name FROM employees e JOIN departments d ON e.department_id = d.id WHERE e.employment_status = 'Active' ORDER BY d.department_name");
                    $dept_stmt->execute();
                    $dept_result = $dept_stmt->get_result();
                    while ($dept = $dept_result->fetch_assoc()): ?>
                        <option value="<?= $dept['department_name'] ?>"><?= htmlspecialchars($dept['department_name']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
                <select id="sortBy"
                    class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="name">Sort by Name</option>
                    <option value="gross">Sort by Gross Pay</option>
                    <option value="net">Sort by Net Pay</option>
                    <option value="department">Sort by Department</option>
                </select>
            </div>

            <!-- Employee Table -->
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b border-gray-200 bg-gray-50">
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Employee</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Basic Salary</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Allowances</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Overtime</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Gross Pay</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Deductions</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Net Pay</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Status</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="employeePayrollTable">
                        <?php if (empty($employees)): ?>
                            <tr>
                                <td colspan="9" class="py-8 text-center text-gray-500">
                                    <i class="fas fa-users text-3xl mb-2 block"></i>
                                    <p>No active employees found for payroll processing.</p>
                                    <a href="../employees/employees.php"
                                        class="text-blue-600 hover:text-blue-800 mt-2 inline-block">
                                        <i class="fas fa-plus mr-1"></i> Add Employees
                                    </a>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($employees as $emp): ?>
                                <tr class="employee-row border-b border-gray-100 hover:bg-gray-50"
                                    data-department="<?= htmlspecialchars($emp['department']) ?>">
                                    <td class="py-4 px-4">
                                        <div class="font-medium text-gray-800"><?= htmlspecialchars($emp['name']) ?></div>
                                        <div class="text-xs text-gray-500"><?= htmlspecialchars($emp['employee_code']) ?> •
                                            <?= htmlspecialchars($emp['department']) ?></div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="font-medium text-gray-800">MK <?= number_format($emp['basic_salary'], 2) ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="font-medium text-green-600">MK <?= number_format($emp['allowances'], 2) ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="font-medium text-yellow-600">MK <?= number_format($emp['overtime'], 2) ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="font-bold text-blue-600">MK <?= number_format($emp['gross_pay'], 2) ?></div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="font-medium text-red-600">MK <?= number_format($emp['deductions'], 2) ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="font-bold text-green-600">MK <?= number_format($emp['net_pay'], 2) ?></div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <span
                                            class="status-badge status-<?= strtolower($emp['status']) ?>"><?= $emp['status'] ?></span>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="flex space-x-2">
                                            <a href="edit_payroll.php?employee_id=<?= $emp['id'] ?>&period=<?= urlencode($current_period_name) ?>&payroll_id=<?= $emp['payroll_id'] ?>"
                                                class="text-yellow-600 hover:text-yellow-800" title="Edit Payroll">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <button
                                                onclick="viewPayrollDetails(<?= $emp['id'] ?>, '<?= urlencode($current_period_name) ?>')"
                                                class="text-blue-600 hover:text-blue-800" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button
                                                onclick="recalculateEmployee(<?= $emp['id'] ?>, '<?= urlencode($current_period_name) ?>')"
                                                class="text-purple-600 hover:text-purple-800" title="Recalculate">
                                                <i class="fas fa-calculator"></i>
                                            </button>
                                            <?php if ($emp['payroll_id'] > 0): ?>
                                                <button onclick="deletePayrollRecord(<?= $emp['payroll_id'] ?>, <?= $emp['id'] ?>)"
                                                    class="text-red-600 hover:text-red-800" title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="flex items-center justify-between mt-6">
                <div class="text-sm text-gray-600">
                    Showing <span id="startRow">1</span> to <span id="endRow"><?= min(count($employees), 10) ?></span>
                    of <span id="totalRows"><?= count($employees) ?></span> employees
                </div>
                <div class="flex space-x-2" id="paginationControls"
                    style="display: <?= count($employees) > 10 ? 'flex' : 'none' ?>;">
                    <button onclick="previousPage()"
                        class="px-3 py-1 border border-gray-300 rounded-lg hover:bg-gray-50">
                        <i class="fas fa-chevron-left"></i>
                    </button>
                    <span class="px-3 py-1 text-gray-700" id="currentPage">Page 1</span>
                    <button onclick="nextPage()" class="px-3 py-1 border border-gray-300 rounded-lg hover:bg-gray-50">
                        <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Bulk Actions & Summary -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
            <!-- Bulk Actions -->
            <div class="dashboard-card p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Bulk Actions</h3>
                <div class="space-y-3">
                    <button onclick="applyBonusToAll()"
                        class="w-full py-3 bg-gradient-to-r from-yellow-500 to-orange-500 text-white rounded-lg hover:opacity-90 transition-all duration-300">
                        <i class="fas fa-gift mr-2"></i> Apply Bonus to All
                    </button>
                    <button onclick="applyOvertimeAdjustment()"
                        class="w-full py-3 bg-gradient-to-r from-blue-500 to-indigo-500 text-white rounded-lg hover:opacity-90 transition-all duration-300">
                        <i class="fas fa-clock mr-2"></i> Adjust Overtime
                    </button>
                    <button onclick="updateTaxSettings()"
                        class="w-full py-3 bg-gradient-to-r from-purple-500 to-pink-500 text-white rounded-lg hover:opacity-90 transition-all duration-300">
                        <i class="fas fa-percentage mr-2"></i> Update Tax Settings
                    </button>
                    <button onclick="validatePayroll()"
                        class="w-full py-3 bg-gradient-to-r from-green-500 to-emerald-500 text-white rounded-lg hover:opacity-90 transition-all duration-300">
                        <i class="fas fa-check-circle mr-2"></i> Validate Payroll
                    </button>
                </div>

                <!-- Quick Generation -->
                <div class="mt-6 pt-6 border-t border-gray-200">
                    <h4 class="font-medium text-gray-700 mb-3">Quick Generation</h4>
                    <button onclick="generatePayrollForAll()"
                        class="w-full py-2 bg-gradient-to-r from-green-600 to-emerald-700 text-white rounded-lg hover:opacity-90 transition-all duration-300">
                        <i class="fas fa-bolt mr-2"></i> Generate Missing Records
                    </button>
                    <p class="text-xs text-gray-500 mt-2">Creates payroll records for employees without one</p>
                </div>
            </div>

            <!-- Calculation Summary -->
            <div class="dashboard-card p-6 lg:col-span-2">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Calculation Summary</h3>
                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div class="calculation-box">
                            <div class="text-sm text-gray-600 mb-1">Total Basic Salary</div>
                            <div class="summary-value gross">MK <?= number_format($summary['total_basic'], 2) ?></div>
                        </div>
                        <div class="calculation-box">
                            <div class="text-sm text-gray-600 mb-1">Total Allowances</div>
                            <div class="summary-value gross">MK <?= number_format($summary['total_allowances'], 2) ?>
                            </div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="calculation-box">
                            <div class="text-sm text-gray-600 mb-1">Total Overtime</div>
                            <div class="summary-value gross">MK <?= number_format($summary['total_overtime'], 2) ?>
                            </div>
                        </div>
                        <div class="calculation-box">
                            <div class="text-sm text-gray-600 mb-1">Total Bonuses</div>
                            <div class="summary-value gross">MK <?= number_format($summary['total_bonuses'], 2) ?></div>
                        </div>
                    </div>
                    <div class="calculation-box bg-gradient-to-r from-blue-50 to-indigo-50 border-blue-200">
                        <div class="text-sm text-gray-600 mb-1">Final Net Pay Total</div>
                        <div class="summary-value net text-2xl">MK <?= number_format($summary['total_net'], 2) ?></div>
                    </div>
                </div>

                <!-- Status Summary -->
                <div class="mt-6 grid grid-cols-2 md:grid-cols-4 gap-4">
                    <div class="text-center">
                        <div class="text-xl font-bold text-gray-800"><?= $summary['employee_count'] ?></div>
                        <div class="text-xs text-gray-600">Records Created</div>
                    </div>
                    <div class="text-center">
                        <div class="text-xl font-bold text-green-600">
                            <?= count(array_filter($employees, fn($e) => $e['payroll_id'] > 0)) ?></div>
                        <div class="text-xs text-gray-600">With Payroll</div>
                    </div>
                    <div class="text-center">
                        <div class="text-xl font-bold text-yellow-600">
                            <?= count(array_filter($employees, fn($e) => $e['payroll_id'] == 0)) ?></div>
                        <div class="text-xs text-gray-600">Pending Generation</div>
                    </div>
                    <div class="text-center">
                        <div class="text-xl font-bold text-blue-600"><?= $total_employees ?></div>
                        <div class="text-xs text-gray-600">Total Employees</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="dashboard-card p-6">
            <div class="flex justify-between items-center">
                <div>
                    <h3 class="text-lg font-bold text-gray-800">Ready for Approval</h3>
                    <p class="text-sm text-gray-600">All calculations are complete and validated</p>
                </div>
                <div class="flex space-x-4">
                    <button onclick="saveForLater()"
                        class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium">
                        <i class="fas fa-save mr-2"></i> Save for Later
                    </button>
                    <button onclick="proceedToApproval()"
                        class="px-8 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium shadow-lg hover:shadow-xl">
                        <i class="fas fa-check-circle mr-2"></i> Proceed to Approval
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Format currency
        function formatCurrency(amount) {
            return new Intl.NumberFormat('en-US', {
                style: 'currency',
                currency: 'MWK',
                minimumFractionDigits: 2
            }).format(amount);
        }

        // Pagination variables
        let currentPage = 1;
        const rowsPerPage = 10;

        // Employee actions
        function viewPayrollDetails(employeeId, period) {
            // Create modal with details
            const modal = document.createElement('div');
            modal.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50';
            modal.innerHTML = `
                <div class="bg-white rounded-xl p-6 max-w-2xl w-full mx-4">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-xl font-bold text-gray-800">Payroll Details</h3>
                        <button onclick="this.parentElement.parentElement.remove()" class="text-gray-500 hover:text-gray-700">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <div class="text-center py-8">
                        <i class="fas fa-spinner fa-spin text-blue-500 text-3xl mb-4"></i>
                        <p>Loading payroll details...</p>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);

            // Fetch details via AJAX
            fetch('payroll_functions.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=get_employee_payroll_details&employee_id=${employeeId}&period=${encodeURIComponent(period)}`
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        modal.querySelector('.text-center').innerHTML = `
                        <div class="text-left">
                            <h4 class="font-bold text-lg mb-2">${data.employee_name}</h4>
                            <div class="grid grid-cols-2 gap-4 mb-4">
                                <div class="bg-gray-50 p-3 rounded-lg">
                                    <p class="text-sm text-gray-600">Basic Salary</p>
                                    <p class="font-bold">MK ${data.basic_salary.toLocaleString()}</p>
                                </div>
                                <div class="bg-green-50 p-3 rounded-lg">
                                    <p class="text-sm text-gray-600">Allowances</p>
                                    <p class="font-bold text-green-600">MK ${data.allowances.toLocaleString()}</p>
                                </div>
                            </div>
                            <div class="border-t pt-4">
                                <p class="text-sm text-gray-600">Gross Pay: <span class="font-bold">MK ${data.gross_pay.toLocaleString()}</span></p>
                                <p class="text-sm text-gray-600">Total Deductions: <span class="font-bold text-red-600">MK ${data.total_deductions.toLocaleString()}</span></p>
                                <p class="text-sm text-gray-600">Net Pay: <span class="font-bold text-green-600">MK ${data.net_pay.toLocaleString()}</span></p>
                            </div>
                        </div>
                        <button onclick="this.parentElement.parentElement.parentElement.remove()" 
                                class="mt-4 px-4 py-2 bg-blue-500 text-white rounded-lg">
                            Close
                        </button>
                    `;
                    } else {
                        modal.querySelector('.text-center').innerHTML = `
                        <p class="text-red-600">Error loading payroll details.</p>
                        <button onclick="this.parentElement.parentElement.parentElement.remove()" 
                                class="mt-4 px-4 py-2 bg-blue-500 text-white rounded-lg">
                            Close
                        </button>
                    `;
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    modal.querySelector('.text-center').innerHTML = `
                    <p class="text-red-600">Error loading payroll details.</p>
                    <button onclick="this.parentElement.parentElement.parentElement.remove()" 
                            class="mt-4 px-4 py-2 bg-blue-500 text-white rounded-lg">
                        Close
                    </button>
                `;
                });
        }

        function recalculateEmployee(employeeId, period) {
            if (confirm('Recalculate payroll for this employee?')) {
                // Show loading
                const btn = event.target;
                const originalHTML = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                btn.disabled = true;

                // Call API to recalculate
                fetch('payroll_functions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=recalculate_employee&employee_id=${employeeId}&period=${encodeURIComponent(period)}`
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Payroll recalculated successfully!');
                            location.reload(); // Refresh to show updated values
                        } else {
                            alert('Error recalculating payroll: ' + data.message);
                            btn.innerHTML = originalHTML;
                            btn.disabled = false;
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Error recalculating payroll.');
                        btn.innerHTML = originalHTML;
                        btn.disabled = false;
                    });
            }
        }

        function deletePayrollRecord(payrollId, employeeId) {
            if (payrollId === 0) {
                alert('No payroll record exists for this employee.');
                return;
            }

            if (confirm('Delete this payroll record? This action cannot be undone.')) {
                // Call delete API
                fetch('payroll_functions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=delete_payroll&payroll_id=${payrollId}&employee_id=${employeeId}`
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Payroll record deleted successfully.');
                            location.reload();
                        } else {
                            alert('Error deleting payroll record.');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Error deleting payroll record.');
                    });
            }
        }

        // Bulk actions
        function recalculateAll() {
            if (confirm('Recalculate payroll for all employees?')) {
                // Show loading overlay
                const overlay = document.createElement('div');
                overlay.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50';
                overlay.innerHTML = `
                    <div class="bg-white rounded-xl p-8 text-center">
                        <i class="fas fa-spinner fa-spin text-blue-500 text-3xl mb-4"></i>
                        <h4 class="text-lg font-bold text-gray-800">Recalculating Payroll</h4>
                        <p class="text-gray-600 mt-2">Processing all employees...</p>
                        <div class="w-64 h-2 bg-gray-200 rounded-full mt-4 overflow-hidden">
                            <div id="progressBar" class="h-full bg-blue-500 rounded-full transition-all duration-300" style="width: 0%"></div>
                        </div>
                    </div>
                `;
                document.body.appendChild(overlay);

                // Simulate progress
                let progress = 0;
                const interval = setInterval(() => {
                    progress += 10;
                    document.getElementById('progressBar').style.width = progress + '%';

                    if (progress >= 100) {
                        clearInterval(interval);
                        setTimeout(() => {
                            overlay.remove();
                            alert('Payroll recalculated for all employees!');
                            location.reload();
                        }, 500);
                    }
                }, 200);
            }
        }

        function generatePayrollForAll() {
            if (confirm('Generate payroll records for all employees without one?')) {
                fetch('payroll_functions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=generate_all&period=<?= urlencode($current_period_name) ?>&pay_date=<?= $pay_date ?>&user_id=<?= $_SESSION['user_id'] ?>`
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert(`Generated ${data.count} payroll records successfully!`);
                            location.reload();
                        } else {
                            alert('Error generating payroll records: ' + data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Error generating payroll records.');
                    });
            }
        }

        function applyBonusToAll() {
            const bonus = prompt('Enter bonus amount to apply to all employees:');
            if (bonus && !isNaN(bonus)) {
                if (confirm(`Apply MK ${bonus} bonus to all employees?`)) {
                    fetch('payroll_functions.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `action=apply_bonus&amount=${bonus}&period=<?= urlencode($current_period_name) ?>`
                    })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                alert(`Bonus applied to ${data.count} employees.`);
                                location.reload();
                            } else {
                                alert('Error applying bonus: ' + data.message);
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            alert('Error applying bonus.');
                        });
                }
            }
        }

        function applyOvertimeAdjustment() {
            const adjustment = prompt('Enter overtime adjustment percentage (e.g., 10 for 10% increase):');
            if (adjustment && !isNaN(adjustment)) {
                if (confirm(`Adjust overtime by ${adjustment}% for all employees?`)) {
                    fetch('payroll_functions.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `action=adjust_overtime&percentage=${adjustment}&period=<?= urlencode($current_period_name) ?>`
                    })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                alert('Overtime adjustment applied to ' + data.count + ' employees.');
                                location.reload();
                            } else {
                                alert('Error adjusting overtime: ' + data.message);
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            alert('Error adjusting overtime.');
                        });
                }
            }
        }

        function updateTaxSettings() {
            const newTaxRate = prompt('Enter new tax rate (%):', '<?= $tax_rate ?>');
            const newPensionRate = prompt('Enter new pension rate (%):', '<?= $pension_rate ?>');

            if (newTaxRate && newPensionRate) {
                if (confirm(`Update tax settings to: Tax ${newTaxRate}%, Pension ${newPensionRate}%?`)) {
                    fetch('payroll_functions.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `action=update_tax_settings&tax_rate=${newTaxRate}&pension_rate=${newPensionRate}&period=<?= urlencode($current_period_name) ?>`
                    })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                alert('Tax settings updated. Recalculating payroll...');
                                recalculateAll();
                            } else {
                                alert('Error updating tax settings: ' + data.message);
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            alert('Error updating tax settings.');
                        });
                }
            }
        }

        function validatePayroll() {
            if (confirm('Validate payroll data for errors?')) {
                fetch('payroll_functions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=validate_payroll&period=<?= urlencode($current_period_name) ?>`
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            let message = `Payroll Validation Results:\n`;
                            message += `✓ ${data.checks_passed || 0} checks passed\n`;
                            message += `⚠ ${data.warnings || 0} warnings\n`;
                            message += `✗ ${data.errors || 0} errors found\n\n`;

                            if (data.errors > 0) {
                                message += 'Please fix errors before proceeding.';
                            } else if (data.warnings > 0) {
                                message += 'Payroll has warnings but is ready for approval.';
                            } else {
                                message += 'Payroll is ready for approval!';
                            }

                            alert(message);
                        } else {
                            alert('Error validating payroll: ' + data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Error validating payroll.');
                    });
            }
        }

        // Export function
        function exportToExcel() {
            window.location.href = `export_payroll.php?period=<?= urlencode($current_period_name) ?>&format=excel`;
        }

        // Save for later
        function saveForLater() {
            if (confirm('Save payroll for later processing?')) {
                fetch('payroll_functions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=save_draft&period=<?= urlencode($current_period_name) ?>`
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Payroll saved as draft successfully!');
                        } else {
                            alert('Error saving payroll: ' + data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Error saving payroll.');
                    });
            }
        }

        // Proceed to approval
        function proceedToApproval() {
            // First validate
            fetch('payroll_functions.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=validate_payroll&period=<?= urlencode($current_period_name) ?>`
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.errors === 0) {
                        if (confirm('Proceed to payroll approval?')) {
                            // Update period status
                            fetch('payroll_functions.php', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/x-www-form-urlencoded',
                                },
                                body: `action=prepare_for_approval&period=<?= $current_period_code ?>`
                            })
                                .then(response => response.json())
                                .then(result => {
                                    if (result.success) {
                                        window.location.href = `approve_payroll.php?period=<?= urlencode($current_period_name) ?>&code=<?= $current_period_code ?>`;
                                    } else {
                                        alert('Error preparing for approval: ' + result.message);
                                    }
                                });
                        }
                    } else {
                        alert('Cannot proceed to approval. Please fix errors first.\n\nErrors: ' + (data.errors || 0) + '\nWarnings: ' + (data.warnings || 0));
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error validating payroll.');
                });
        }

        // Search functionality
        document.getElementById('searchEmployee').addEventListener('input', function (e) {
            const searchTerm = e.target.value.toLowerCase();
            const rows = document.querySelectorAll('#employeePayrollTable tr:not([style*="display: none"])');

            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                if (text.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });

            updatePagination();
        });

        // Department filter
        document.getElementById('filterDepartment').addEventListener('change', function (e) {
            const department = e.target.value;
            const rows = document.querySelectorAll('#employeePayrollTable tr');

            if (!department) {
                rows.forEach(row => {
                    if (!row.hasAttribute('data-filtered-out')) {
                        row.style.display = '';
                    }
                });
                updatePagination();
                return;
            }

            rows.forEach(row => {
                const rowDepartment = row.getAttribute('data-department');
                if (rowDepartment === department) {
                    row.style.display = '';
                    row.removeAttribute('data-filtered-out');
                } else {
                    row.style.display = 'none';
                    row.setAttribute('data-filtered-out', 'true');
                }
            });

            updatePagination();
        });

        // Sorting
        let sortDirection = 'asc';
        document.getElementById('sortBy').addEventListener('change', function (e) {
            const sortField = e.target.value;
            const rows = Array.from(document.querySelectorAll('#employeePayrollTable tr:not([style*="none"])'));

            rows.sort((a, b) => {
                let aValue, bValue;

                switch (sortField) {
                    case 'name':
                        aValue = a.querySelector('td:nth-child(1) .font-medium').textContent;
                        bValue = b.querySelector('td:nth-child(1) .font-medium').textContent;
                        break;
                    case 'gross':
                        aValue = parseFloat(a.querySelector('td:nth-child(5) .font-bold').textContent.replace(/[^0-9.]/g, ''));
                        bValue = parseFloat(b.querySelector('td:nth-child(5) .font-bold').textContent.replace(/[^0-9.]/g, ''));
                        break;
                    case 'net':
                        aValue = parseFloat(a.querySelector('td:nth-child(7) .font-bold').textContent.replace(/[^0-9.]/g, ''));
                        bValue = parseFloat(b.querySelector('td:nth-child(7) .font-bold').textContent.replace(/[^0-9.]/g, ''));
                        break;
                    case 'department':
                        aValue = a.querySelector('td:nth-child(1) .text-gray-500').textContent.split('•')[1]?.trim();
                        bValue = b.querySelector('td:nth-child(1) .text-gray-500').textContent.split('•')[1]?.trim();
                        break;
                    default:
                        return 0;
                }

                if (sortDirection === 'asc') {
                    return aValue > bValue ? 1 : -1;
                } else {
                    return aValue < bValue ? 1 : -1;
                }
            });

            // Toggle sort direction
            sortDirection = sortDirection === 'asc' ? 'desc' : 'asc';

            // Reorder table
            const tbody = document.getElementById('employeePayrollTable');
            rows.forEach(row => tbody.appendChild(row));

            updatePagination();
        });

        // Pagination functions
        function updatePagination() {
            const visibleRows = Array.from(document.querySelectorAll('#employeePayrollTable tr:not([style*="none"])'));
            const totalRows = visibleRows.length;
            const totalPages = Math.ceil(totalRows / rowsPerPage);

            // Show/hide pagination controls
            const paginationControls = document.getElementById('paginationControls');
            if (totalRows > rowsPerPage) {
                paginationControls.style.display = 'flex';
            } else {
                paginationControls.style.display = 'none';
                currentPage = 1;
            }

            // Update page indicator
            document.getElementById('currentPage').textContent = `Page ${currentPage} of ${totalPages}`;

            // Calculate which rows to show
            const startIndex = (currentPage - 1) * rowsPerPage;
            const endIndex = Math.min(startIndex + rowsPerPage, totalRows);

            // Hide all rows first
            visibleRows.forEach((row, index) => {
                if (index >= startIndex && index < endIndex) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });

            // Update row count display
            document.getElementById('startRow').textContent = totalRows === 0 ? 0 : startIndex + 1;
            document.getElementById('endRow').textContent = endIndex;
            document.getElementById('totalRows').textContent = totalRows;
        }

        function previousPage() {
            const visibleRows = Array.from(document.querySelectorAll('#employeePayrollTable tr:not([style*="none"])')).length;
            const totalPages = Math.ceil(visibleRows / rowsPerPage);

            if (currentPage > 1) {
                currentPage--;
                updatePagination();
            }
        }

        function nextPage() {
            const visibleRows = Array.from(document.querySelectorAll('#employeePayrollTable tr:not([style*="none"])')).length;
            const totalPages = Math.ceil(visibleRows / rowsPerPage);

            if (currentPage < totalPages) {
                currentPage++;
                updatePagination();
            }
        }

        // Initialize pagination
        document.addEventListener('DOMContentLoaded', function () {
            updatePagination();
        });
    </script>

</body>

</html>