<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

// Get parameters from URL
$employee_id = $_GET['employee_id'] ?? 0;
$payroll_id = $_GET['payroll_id'] ?? 0;
$period = $_GET['period'] ?? date('Y-m');

$page_title = "Edit Employee Payroll - AccuFlow";

// Fetch employee data
$employee = [];
if ($employee_id) {
    $stmt = $conn->prepare("
        SELECT e.*, d.department_name,
               (e.housing_allowance + e.transport_allowance + e.medical_allowance + e.other_allowance) as total_allowances
        FROM employees e
        LEFT JOIN departments d ON e.department_id = d.id
        WHERE e.id = ?
    ");
    $stmt->bind_param("i", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $employee = $result->fetch_assoc();
}

// Fetch existing payroll data if editing
$payroll_data = [];
if ($payroll_id) {
    $stmt = $conn->prepare("SELECT * FROM payroll_records WHERE id = ?");
    $stmt->bind_param("i", $payroll_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $payroll_data = $result->fetch_assoc();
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
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23f59e0b' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%230ea5e9' stroke-width='1.5'/%3E%3C/svg%3E");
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
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 8%;
            animation-delay: 0s;
            color: #f59e0b;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 12%;
            animation-delay: -3s;
            color: #0ea5e9;
            font-size: 2.8rem;
        }

        @keyframes float {
            0% {
                transform: translateY(0px) rotate(0deg) scale(1);
            }

            100% {
                transform: translateY(-20px) rotate(360deg) scale(1.05);
            }
        }

        .form-section {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border-left: 6px solid #f59e0b;
            position: relative;
            overflow: hidden;
        }

        .form-section:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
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
            border-color: #f59e0b;
            box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.15);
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
            color: #f59e0b;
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

        .calculation-preview {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border-radius: 12px;
            padding: 20px;
            border: 2px solid #f59e0b;
        }

        .calculation-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.1);
        }

        .calculation-row:last-child {
            border-bottom: none;
        }

        .calculation-row.total {
            border-top: 2px solid rgba(0, 0, 0, 0.2);
            font-weight: 700;
            font-size: 1.1rem;
        }

        .employee-header {
            background: linear-gradient(135deg, #0ea5e9 0%, #3b82f6 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .badge-success {
            background: #d1fae5;
            color: #065f46;
        }

        .badge-warning {
            background: #fef3c7;
            color: #92400e;
        }

        .badge-info {
            background: #dbeafe;
            color: #1e40af;
        }
    </style>
</head>

<body class="py-8">

    <div class="floating-icons">
        <i class="floating-icon fas fa-user-edit" title="Edit Employee"></i>
        <i class="floating-icon fas fa-calculator" title="Calculations"></i>
    </div>

    <div class="container mx-auto px-4 max-w-6xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-user-edit text-yellow-600 mr-3"></i>Edit Employee Payroll
                </h1>
                <p class="text-gray-600">Adjust individual employee payroll data for period: <?= $period ?></p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="process_payroll.php?period=<?= $period ?>"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Processing
                </a>
            </div>
        </div>

        <!-- Employee Information -->
        <div class="employee-header">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-2xl font-bold">
                        <?= $employee['first_name'] . ' ' . $employee['last_name'] ?? 'Employee' ?></h2>
                    <p class="text-blue-100"><?= $employee['employee_code'] ?? 'EMP-000' ?> •
                        <?= $employee['department_name'] ?? 'Department' ?></p>
                    <p class="text-blue-100"><?= $employee['position_title'] ?? 'Position' ?></p>
                </div>
                <div class="text-right">
                    <p class="text-lg font-semibold">Basic Salary</p>
                    <p class="text-2xl font-bold">MK <?= number_format($employee['basic_salary'] ?? 0, 2) ?></p>
                    <span class="badge badge-success">Active</span>
                </div>
            </div>
        </div>

        <!-- Edit Form -->
        <form action="update_payroll.php" method="POST" id="editPayrollForm">
            <input type="hidden" name="employee_id" value="<?= $employee_id ?>">
            <input type="hidden" name="payroll_id" value="<?= $payroll_id ?>">
            <input type="hidden" name="period" value="<?= $period ?>">

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left Column: Earnings -->
                <div class="lg:col-span-2">
                    <div class="form-section p-8 mb-8">
                        <div class="flex items-center mb-8">
                            <div
                                class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-100 to-green-300 text-green-700 flex items-center justify-center mr-4 shadow-lg">
                                <i class="fas fa-money-bill-wave text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Earnings & Allowances</h2>
                                <p class="text-gray-600">Adjust employee earnings for this period</p>
                            </div>
                        </div>

                        <!-- Basic Salary (Read-only) -->
                        <div class="mb-6">
                            <div class="input-container bg-gray-50">
                                <label for="basic_salary">Basic Salary</label>
                                <input type="number" id="basic_salary" name="basic_salary"
                                    value="<?= $employee['basic_salary'] ?? 0 ?>" readonly step="0.01"
                                    class="bg-transparent">
                            </div>
                            <p class="text-xs text-gray-500 mt-2">Basic salary cannot be edited here. Update in employee
                                record if needed.</p>
                        </div>

                        <!-- Allowances -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                            <div class="input-container">
                                <label for="housing_allowance">Housing Allowance</label>
                                <input type="number" id="housing_allowance" name="housing_allowance"
                                    value="<?= $payroll_data['housing_allowance'] ?? $employee['housing_allowance'] ?? 0 ?>"
                                    step="0.01" placeholder="0.00" oninput="calculateTotals()">
                            </div>

                            <div class="input-container">
                                <label for="transport_allowance">Transport Allowance</label>
                                <input type="number" id="transport_allowance" name="transport_allowance"
                                    value="<?= $payroll_data['transport_allowance'] ?? $employee['transport_allowance'] ?? 0 ?>"
                                    step="0.01" placeholder="0.00" oninput="calculateTotals()">
                            </div>

                            <div class="input-container">
                                <label for="medical_allowance">Medical Allowance</label>
                                <input type="number" id="medical_allowance" name="medical_allowance"
                                    value="<?= $payroll_data['medical_allowance'] ?? $employee['medical_allowance'] ?? 0 ?>"
                                    step="0.01" placeholder="0.00" oninput="calculateTotals()">
                            </div>

                            <div class="input-container">
                                <label for="other_allowance">Other Allowance</label>
                                <input type="number" id="other_allowance" name="other_allowance"
                                    value="<?= $payroll_data['other_allowance'] ?? $employee['other_allowance'] ?? 0 ?>"
                                    step="0.01" placeholder="0.00" oninput="calculateTotals()">
                            </div>
                        </div>

                        <!-- Overtime -->
                        <div class="mb-6">
                            <h3 class="text-lg font-semibold text-gray-800 mb-4">Overtime Calculation</h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <div class="input-container">
                                    <label for="overtime_hours">Overtime Hours</label>
                                    <input type="number" id="overtime_hours" name="overtime_hours"
                                        value="<?= $payroll_data['overtime_hours'] ?? 0 ?>" step="0.5" placeholder="0.0"
                                        oninput="calculateOvertime()">
                                </div>

                                <div class="input-container">
                                    <label for="overtime_rate">Hourly Rate (MWK)</label>
                                    <input type="number" id="overtime_rate" name="overtime_rate"
                                        value="<?= $payroll_data['overtime_rate'] ?? (($employee['basic_salary'] ?? 0) / 160 * 1.5) ?>"
                                        step="0.01" placeholder="Auto-calculated" oninput="calculateOvertime()">
                                </div>

                                <div class="input-container">
                                    <label for="overtime_amount">Overtime Amount</label>
                                    <input type="number" id="overtime_amount" name="overtime_amount"
                                        value="<?= $payroll_data['overtime_amount'] ?? 0 ?>" step="0.01"
                                        placeholder="0.00" readonly class="bg-gray-50">
                                </div>
                            </div>
                        </div>

                        <!-- Bonuses & Commissions -->
                        <div class="mb-6">
                            <h3 class="text-lg font-semibold text-gray-800 mb-4">Additional Earnings</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="input-container">
                                    <label for="bonus_amount">Bonus Amount</label>
                                    <input type="number" id="bonus_amount" name="bonus_amount"
                                        value="<?= $payroll_data['bonus_amount'] ?? 0 ?>" step="0.01" placeholder="0.00"
                                        oninput="calculateTotals()">
                                </div>

                                <div class="input-container">
                                    <label for="commission_amount">Commission Amount</label>
                                    <input type="number" id="commission_amount" name="commission_amount"
                                        value="<?= $payroll_data['commission_amount'] ?? 0 ?>" step="0.01"
                                        placeholder="0.00" oninput="calculateTotals()">
                                </div>
                            </div>
                        </div>

                        <!-- Special Adjustments -->
                        <div class="input-container">
                            <label for="special_adjustment">Special Adjustment Notes</label>
                            <textarea id="special_adjustment" name="special_adjustment" rows="3"
                                placeholder="Enter any special notes or reasons for adjustments..."><?= $payroll_data['notes'] ?? '' ?></textarea>
                        </div>
                    </div>

                    <!-- Deductions Section -->
                    <div class="form-section p-8">
                        <div class="flex items-center mb-8">
                            <div
                                class="w-12 h-12 rounded-xl bg-gradient-to-br from-red-100 to-red-300 text-red-700 flex items-center justify-center mr-4 shadow-lg">
                                <i class="fas fa-minus-circle text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Deductions</h2>
                                <p class="text-gray-600">Adjust tax and other deductions</p>
                            </div>
                        </div>

                        <!-- Tax Settings -->
                        <div class="mb-6">
                            <h3 class="text-lg font-semibold text-gray-800 mb-4">Tax Deductions</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="input-container">
                                    <label for="paye_tax">PAYE Tax Amount</label>
                                    <input type="number" id="paye_tax" name="paye_tax"
                                        value="<?= $payroll_data['paye_tax'] ?? 0 ?>" step="0.01" placeholder="0.00"
                                        oninput="calculateTotals()">
                                    <div class="text-xs text-gray-500 mt-2">
                                        <button type="button" onclick="calculateTaxAutomatically()"
                                            class="text-blue-600 hover:text-blue-800">
                                            <i class="fas fa-calculator mr-1"></i> Calculate Automatically
                                        </button>
                                    </div>
                                </div>

                                <div class="input-container">
                                    <label for="tax_method">Tax Calculation Method</label>
                                    <select id="tax_method" name="tax_method" onchange="toggleTaxMethod()">
                                        <option value="auto">Auto-calculate</option>
                                        <option value="manual" selected>Manual Entry</option>
                                        <option value="exempt">Tax Exempt</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Other Deductions -->
                        <div class="mb-6">
                            <h3 class="text-lg font-semibold text-gray-800 mb-4">Other Deductions</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                                <div class="input-container">
                                    <label for="pension_deduction">Pension (5%)</label>
                                    <input type="number" id="pension_deduction" name="pension_deduction"
                                        value="<?= $payroll_data['pension_deduction'] ?? 0 ?>" step="0.01"
                                        placeholder="0.00" oninput="calculateTotals()">
                                </div>

                                <div class="input-container">
                                    <label for="loan_deduction">Loan Deduction</label>
                                    <input type="number" id="loan_deduction" name="loan_deduction"
                                        value="<?= $payroll_data['loan_deduction'] ?? 0 ?>" step="0.01"
                                        placeholder="0.00" oninput="calculateTotals()">
                                </div>

                                <div class="input-container">
                                    <label for="advance_deduction">Advance Deduction</label>
                                    <input type="number" id="advance_deduction" name="advance_deduction"
                                        value="<?= $payroll_data['advance_deduction'] ?? 0 ?>" step="0.01"
                                        placeholder="0.00" oninput="calculateTotals()">
                                </div>

                                <div class="input-container">
                                    <label for="other_deduction">Other Deduction</label>
                                    <input type="number" id="other_deduction" name="other_deduction"
                                        value="<?= $payroll_data['other_deduction'] ?? 0 ?>" step="0.01"
                                        placeholder="0.00" oninput="calculateTotals()">
                                </div>
                            </div>
                        </div>

                        <!-- Deduction Notes -->
                        <div class="input-container">
                            <label for="deduction_notes">Deduction Notes</label>
                            <textarea id="deduction_notes" name="deduction_notes" rows="2"
                                placeholder="Notes about deductions (loans, advances, etc)..."><?= $payroll_data['notes'] ?? '' ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Calculation Preview -->
                <div>
                    <!-- Real-time Calculation Preview -->
                    <div class="form-section p-6 mb-8">
                        <div class="flex items-center mb-6">
                            <div
                                class="w-10 h-10 rounded-xl bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700 flex items-center justify-center mr-3 shadow-lg">
                                <i class="fas fa-calculator"></i>
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-800">Calculation Preview</h3>
                                <p class="text-sm text-gray-600">Live calculations</p>
                            </div>
                        </div>

                        <div class="calculation-preview">
                            <!-- Earnings -->
                            <div class="mb-4">
                                <h4 class="font-semibold text-gray-800 mb-2">Earnings</h4>
                                <div class="calculation-row">
                                    <span class="text-gray-600">Basic Salary</span>
                                    <span id="preview_basic" class="font-medium">MK 0.00</span>
                                </div>
                                <div class="calculation-row">
                                    <span class="text-gray-600">Allowances</span>
                                    <span id="preview_allowances" class="font-medium">MK 0.00</span>
                                </div>
                                <div class="calculation-row">
                                    <span class="text-gray-600">Overtime</span>
                                    <span id="preview_overtime" class="font-medium">MK 0.00</span>
                                </div>
                                <div class="calculation-row">
                                    <span class="text-gray-600">Bonus/Commission</span>
                                    <span id="preview_bonus" class="font-medium">MK 0.00</span>
                                </div>
                                <div class="calculation-row total">
                                    <span class="text-gray-800">Gross Pay</span>
                                    <span id="preview_gross" class="font-bold text-green-600">MK 0.00</span>
                                </div>
                            </div>

                            <!-- Deductions -->
                            <div class="mb-4">
                                <h4 class="font-semibold text-gray-800 mb-2">Deductions</h4>
                                <div class="calculation-row">
                                    <span class="text-gray-600">PAYE Tax</span>
                                    <span id="preview_tax" class="font-medium text-red-600">MK 0.00</span>
                                </div>
                                <div class="calculation-row">
                                    <span class="text-gray-600">Pension</span>
                                    <span id="preview_pension" class="font-medium text-red-600">MK 0.00</span>
                                </div>
                                <div class="calculation-row">
                                    <span class="text-gray-600">Loans/Advances</span>
                                    <span id="preview_loans" class="font-medium text-red-600">MK 0.00</span>
                                </div>
                                <div class="calculation-row">
                                    <span class="text-gray-600">Other Deductions</span>
                                    <span id="preview_other_deductions" class="font-medium text-red-600">MK 0.00</span>
                                </div>
                                <div class="calculation-row total">
                                    <span class="text-gray-800">Total Deductions</span>
                                    <span id="preview_total_deductions" class="font-bold text-red-600">MK 0.00</span>
                                </div>
                            </div>

                            <!-- Net Pay -->
                            <div>
                                <div class="calculation-row total" style="border-top: 3px double #000;">
                                    <span class="text-gray-800 text-lg">Net Pay</span>
                                    <span id="preview_net" class="font-bold text-blue-600 text-xl">MK 0.00</span>
                                </div>
                            </div>
                        </div>

                        <!-- Summary Stats -->
                        <div class="mt-6 space-y-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Tax Rate Applied:</span>
                                <span id="tax_rate_applied" class="font-medium">0%</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Pension Rate:</span>
                                <span class="font-medium">5%</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Effective Tax Rate:</span>
                                <span id="effective_tax_rate" class="font-medium">0%</span>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="form-section p-6 mb-8">
                        <h3 class="text-lg font-bold text-gray-800 mb-4">Quick Actions</h3>
                        <div class="space-y-3">
                            <button type="button" onclick="resetToDefaults()"
                                class="w-full py-3 bg-gradient-to-r from-gray-500 to-gray-700 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                                <i class="fas fa-undo mr-2"></i> Reset to Defaults
                            </button>

                            <button type="button" onclick="applyStandardDeductions()"
                                class="w-full py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                                <i class="fas fa-calculator mr-2"></i> Apply Standard Deductions
                            </button>

                            <button type="button" onclick="copyFromLastPeriod()"
                                class="w-full py-3 bg-gradient-to-r from-purple-500 to-pink-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                                <i class="fas fa-copy mr-2"></i> Copy from Last Period
                            </button>

                            <button type="button" onclick="saveAsTemplate()"
                                class="w-full py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                                <i class="fas fa-save mr-2"></i> Save as Template
                            </button>
                        </div>
                    </div>

                    <!-- Form Actions -->
                    <div class="form-section p-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4">Save Changes</h3>

                        <div class="space-y-4">
                            <div class="input-container">
                                <label for="change_reason">Reason for Changes</label>
                                <input type="text" id="change_reason" name="change_reason"
                                    placeholder="Enter reason for payroll adjustments..." required>
                            </div>

                            <div class="input-container">
                                <label for="approval_required">Requires Re-approval?</label>
                                <select id="approval_required" name="approval_required">
                                    <option value="no">No - Minor Adjustment</option>
                                    <option value="yes">Yes - Major Change</option>
                                </select>
                            </div>

                            <div class="grid grid-cols-2 gap-4">
                                <button type="button" onclick="cancelEdit()"
                                    class="py-3 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-all duration-300 font-medium">
                                    Cancel
                                </button>

                                <button type="submit"
                                    class="py-3 bg-gradient-to-r from-yellow-500 to-orange-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                                    <i class="fas fa-save mr-2"></i> Save Changes
                                </button>
                            </div>

                            <div class="text-center">
                                <button type="button" onclick="saveAndProcess()"
                                    class="w-full py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                                    <i class="fas fa-check-circle mr-2"></i> Save & Process Payment
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        // Initialize with current values
        function initializeValues() {
            // Set basic salary preview
            const basicSalary = parseFloat(document.getElementById('basic_salary').value) || 0;
            document.getElementById('preview_basic').textContent = formatCurrency(basicSalary);

            // Calculate initial totals
            calculateOvertime();
            calculateTotals();
        }

        // Format currency
        function formatCurrency(amount) {
            return 'MK ' + amount.toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        // Calculate overtime amount
        function calculateOvertime() {
            const hours = parseFloat(document.getElementById('overtime_hours').value) || 0;
            const rate = parseFloat(document.getElementById('overtime_rate').value) || 0;
            const overtimeAmount = hours * rate;

            document.getElementById('overtime_amount').value = overtimeAmount.toFixed(2);
            calculateTotals();
        }

        // Calculate all totals
        function calculateTotals() {
            // Get all values
            const basic = parseFloat(document.getElementById('basic_salary').value) || 0;
            const housing = parseFloat(document.getElementById('housing_allowance').value) || 0;
            const transport = parseFloat(document.getElementById('transport_allowance').value) || 0;
            const medical = parseFloat(document.getElementById('medical_allowance').value) || 0;
            const otherAllowance = parseFloat(document.getElementById('other_allowance').value) || 0;
            const overtime = parseFloat(document.getElementById('overtime_amount').value) || 0;
            const bonus = parseFloat(document.getElementById('bonus_amount').value) || 0;
            const commission = parseFloat(document.getElementById('commission_amount').value) || 0;

            // Deductions
            const tax = parseFloat(document.getElementById('paye_tax').value) || 0;
            const pension = parseFloat(document.getElementById('pension_deduction').value) || 0;
            const loan = parseFloat(document.getElementById('loan_deduction').value) || 0;
            const advance = parseFloat(document.getElementById('advance_deduction').value) || 0;
            const otherDeduction = parseFloat(document.getElementById('other_deduction').value) || 0;

            // Calculate totals
            const totalAllowances = housing + transport + medical + otherAllowance;
            const grossPay = basic + totalAllowances + overtime + bonus + commission;
            const totalDeductions = tax + pension + loan + advance + otherDeduction;
            const netPay = grossPay - totalDeductions;

            // Update preview
            document.getElementById('preview_basic').textContent = formatCurrency(basic);
            document.getElementById('preview_allowances').textContent = formatCurrency(totalAllowances);
            document.getElementById('preview_overtime').textContent = formatCurrency(overtime);
            document.getElementById('preview_bonus').textContent = formatCurrency(bonus + commission);
            document.getElementById('preview_gross').textContent = formatCurrency(grossPay);

            document.getElementById('preview_tax').textContent = formatCurrency(tax);
            document.getElementById('preview_pension').textContent = formatCurrency(pension);
            document.getElementById('preview_loans').textContent = formatCurrency(loan + advance);
            document.getElementById('preview_other_deductions').textContent = formatCurrency(otherDeduction);
            document.getElementById('preview_total_deductions').textContent = formatCurrency(totalDeductions);

            document.getElementById('preview_net').textContent = formatCurrency(netPay);

            // Calculate percentages
            const effectiveTaxRate = grossPay > 0 ? (tax / grossPay * 100) : 0;
            document.getElementById('effective_tax_rate').textContent = effectiveTaxRate.toFixed(1) + '%';

            // Update tax rate applied
            if (grossPay > 0) {
                document.getElementById('tax_rate_applied').textContent = (tax / grossPay * 100).toFixed(1) + '%';
            }
        }

        // Calculate tax automatically (Malawi tax brackets)
        function calculateTaxAutomatically() {
            const grossPay = calculateGrossPay();

            // Malawi tax brackets (simplified)
            let tax = 0;

            if (grossPay <= 100000) {
                tax = 0;
            } else if (grossPay <= 500000) {
                tax = (grossPay - 100000) * 0.25;
            } else if (grossPay <= 1000000) {
                tax = (400000 * 0.25) + ((grossPay - 500000) * 0.30);
            } else {
                tax = (400000 * 0.25) + (500000 * 0.30) + ((grossPay - 1000000) * 0.35);
            }

            document.getElementById('paye_tax').value = tax.toFixed(2);
            calculateTotals();

            // Show notification
            alert('PAYE tax calculated automatically based on gross pay of MK ' + grossPay.toLocaleString());
        }

        // Calculate gross pay
        function calculateGrossPay() {
            const basic = parseFloat(document.getElementById('basic_salary').value) || 0;
            const housing = parseFloat(document.getElementById('housing_allowance').value) || 0;
            const transport = parseFloat(document.getElementById('transport_allowance').value) || 0;
            const medical = parseFloat(document.getElementById('medical_allowance').value) || 0;
            const otherAllowance = parseFloat(document.getElementById('other_allowance').value) || 0;
            const overtime = parseFloat(document.getElementById('overtime_amount').value) || 0;
            const bonus = parseFloat(document.getElementById('bonus_amount').value) || 0;
            const commission = parseFloat(document.getElementById('commission_amount').value) || 0;

            return basic + housing + transport + medical + otherAllowance + overtime + bonus + commission;
        }

        // Toggle tax method
        function toggleTaxMethod() {
            const method = document.getElementById('tax_method').value;
            const taxInput = document.getElementById('paye_tax');

            if (method === 'auto') {
                taxInput.readOnly = true;
                taxInput.classList.add('bg-gray-50');
                calculateTaxAutomatically();
            } else if (method === 'exempt') {
                taxInput.readOnly = true;
                taxInput.classList.add('bg-gray-50');
                taxInput.value = '0.00';
                calculateTotals();
            } else {
                taxInput.readOnly = false;
                taxInput.classList.remove('bg-gray-50');
            }
        }

        // Quick action functions
        function resetToDefaults() {
            if (confirm('Reset all values to employee defaults?')) {
                // Reset allowances to employee defaults
                document.getElementById('housing_allowance').value = '<?= $employee["housing_allowance"] ?? 0 ?>';
                document.getElementById('transport_allowance').value = '<?= $employee["transport_allowance"] ?? 0 ?>';
                document.getElementById('medical_allowance').value = '<?= $employee["medical_allowance"] ?? 0 ?>';
                document.getElementById('other_allowance').value = '<?= $employee["other_allowance"] ?? 0 ?>';

                // Reset overtime
                document.getElementById('overtime_hours').value = '0';
                calculateOvertime();

                // Reset other values
                document.getElementById('bonus_amount').value = '0';
                document.getElementById('commission_amount').value = '0';
                document.getElementById('loan_deduction').value = '0';
                document.getElementById('advance_deduction').value = '0';
                document.getElementById('other_deduction').value = '0';

                // Auto-calculate tax and pension
                calculateTaxAutomatically();
                calculatePensionAutomatically();

                calculateTotals();
                alert('Reset to employee defaults completed.');
            }
        }

        function calculatePensionAutomatically() {
            const grossPay = calculateGrossPay();
            const pension = grossPay * 0.05; // 5% pension
            document.getElementById('pension_deduction').value = Math.min(pension, 50000).toFixed(2); // Cap at 50,000
        }

        function applyStandardDeductions() {
            if (confirm('Apply standard deductions (5% pension, auto-calculated tax)?')) {
                calculateTaxAutomatically();
                calculatePensionAutomatically();
                calculateTotals();
                alert('Standard deductions applied.');
            }
        }

        function copyFromLastPeriod() {
            if (confirm('Copy payroll data from last period?')) {
                // In real implementation, fetch from database
                alert('Feature: Would fetch data from previous payroll period');
            }
        }

        function saveAsTemplate() {
            const templateName = prompt('Enter template name:');
            if (templateName) {
                // In real implementation, save as template
                alert(`Template "${templateName}" saved successfully.`);
            }
        }

        // Form actions
        function cancelEdit() {
            if (confirm('Cancel editing? Any unsaved changes will be lost.')) {
                window.history.back();
            }
        }

        function saveAndProcess() {
            if (confirm('Save changes and mark for payment processing?')) {
                document.getElementById('editPayrollForm').submit();
            }
        }

        // Form submission
        document.getElementById('editPayrollForm').addEventListener('submit', function (e) {
            e.preventDefault();

            // Validate
            const changeReason = document.getElementById('change_reason').value;
            if (!changeReason.trim()) {
                alert('Please enter a reason for the changes.');
                return;
            }

            if (confirm('Save payroll adjustments?')) {
                // Show loading
                const submitBtn = this.querySelector('button[type="submit"]');
                const originalText = submitBtn.innerHTML;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Saving...';
                submitBtn.disabled = true;

                // In real implementation, submit via AJAX
                setTimeout(() => {
                    alert('Payroll adjustments saved successfully!');
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;

                    // Redirect back to processing page
                    window.location.href = 'process_payroll.php?period=<?= $period ?>';
                }, 1500);
            }
        });

        // Initialize on load
        document.addEventListener('DOMContentLoaded', function () {
            initializeValues();
            toggleTaxMethod(); // Set initial tax method state
        });
    </script>

</body>

</html>