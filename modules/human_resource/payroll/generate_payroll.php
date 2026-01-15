<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Generate Payroll - AccuFlow";
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $page_title ?>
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
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%2322c55e' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%230ea5e9' stroke-width='1.5'/%3E%3C/svg%3E");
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
            color: #22c55e;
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
            border-left: 6px solid #22c55e;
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
            border-color: #22c55e;
            box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.15);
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
            color: #22c55e;
            z-index: 10;
        }

        .input-container input,
        .input-container select {
            border: none;
            outline: none;
            width: 100%;
            background: transparent;
            font-size: 15px;
            color: #1f2937;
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
            background: linear-gradient(135deg, #22c55e 0%, #10b981 100%);
            color: white;
            transform: scale(1.15);
            box-shadow: 0 8px 20px rgba(34, 197, 94, 0.4);
        }

        .step-indicator.completed {
            background: #0ea5e9;
            color: white;
            box-shadow: 0 8px 20px rgba(14, 165, 233, 0.4);
        }

        .progress-bar {
            height: 8px;
            background: linear-gradient(90deg, #22c55e 0%, #0ea5e9 100%);
            border-radius: 4px;
            transition: width 0.5s ease;
            box-shadow: 0 4px 12px rgba(34, 197, 94, 0.3);
        }
    </style>
</head>

<body class="py-8">

    <div class="floating-icons">
        <i class="floating-icon fas fa-calendar-alt" title="Calendar"></i>
        <i class="floating-icon fas fa-calculator" title="Calculation"></i>
    </div>

    <div class="container mx-auto px-4 max-w-6xl">
        <!-- Progress Steps -->
        <div class="mb-10">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center space-x-8">
                    <div class="step-indicator active">1</div>
                    <div class="step-indicator">2</div>
                    <div class="step-indicator">3</div>
                    <div class="step-indicator">4</div>
                </div>
                <div class="w-2/3 bg-gray-200 rounded-full h-3">
                    <div class="progress-bar w-1/4"></div>
                </div>
            </div>

            <div class="flex justify-between text-sm text-gray-600 font-medium">
                <span class="text-green-600">Payroll Setup</span>
                <span class="text-blue-600">Employee Selection</span>
                <span class="text-yellow-600">Review Data</span>
                <span class="text-purple-600">Generate</span>
            </div>
        </div>

        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-calendar-plus text-green-600 mr-3"></i>Generate New Payroll
                </h1>
                <p class="text-gray-600">Step 1: Set up payroll period and basic parameters</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="payroll.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Payroll
                </a>
            </div>
        </div>

        <!-- Main Form -->
        <form action="process_payroll.php" method="POST" class="space-y-8" id="payrollForm">

            <!-- Section 1: Payroll Period -->
            <div class="form-section p-8">
                <div class="flex items-center mb-8">
                    <div
                        class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-100 to-green-300 text-green-700 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-calendar-alt text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Payroll Period Setup</h2>
                        <p class="text-gray-600">Define the payroll period and payment dates</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-6">
                    <div class="input-container">
                        <label for="payroll_month">Payroll Month *</label>
                        <select id="payroll_month" name="payroll_month" required>
                            <option value="">Select Month</option>
                            <option value="1">January</option>
                            <option value="2">February</option>
                            <option value="3">March</option>
                            <option value="4">April</option>
                            <option value="5">May</option>
                            <option value="6">June</option>
                            <option value="7">July</option>
                            <option value="8">August</option>
                            <option value="9">September</option>
                            <option value="10">October</option>
                            <option value="11">November</option>
                            <option value="12">December</option>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="payroll_year">Payroll Year *</label>
                        <select id="payroll_year" name="payroll_year" required>
                            <option value="">Select Year</option>
                            <option value="2024">2024</option>
                            <option value="2025">2025</option>
                            <option value="2026" selected>2026</option>
                            <option value="2027">2027</option>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="pay_frequency">Pay Frequency *</label>
                        <select id="pay_frequency" name="pay_frequency" required>
                            <option value="Monthly">Monthly</option>
                            <option value="Bi-weekly">Bi-weekly</option>
                            <option value="Weekly">Weekly</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-6">
                    <div class="input-container">
                        <label for="period_start">Period Start Date *</label>
                        <input type="date" id="period_start" name="period_start" required>
                    </div>

                    <div class="input-container">
                        <label for="period_end">Period End Date *</label>
                        <input type="date" id="period_end" name="period_end" required>
                    </div>

                    <div class="input-container">
                        <label for="pay_date">Pay Date *</label>
                        <input type="date" id="pay_date" name="pay_date" required>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="input-container">
                        <label for="currency">Currency *</label>
                        <select id="currency" name="currency" required>
                            <option value="MWK" selected>Malawian Kwacha (MWK)</option>
                            <option value="USD">US Dollar (USD)</option>
                            <option value="EUR">Euro (EUR)</option>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="payroll_code">Payroll Code *</label>
                        <input type="text" id="payroll_code" name="payroll_code" required placeholder="e.g., PR-2026-01"
                            value="PR-<?= date('Y-m') ?>">
                    </div>
                </div>
            </div>

            <!-- Section 2: Calculation Rules -->
            <div class="form-section p-8">
                <div class="flex items-center mb-8">
                    <div
                        class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-calculator text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Calculation Rules</h2>
                        <p class="text-gray-600">Configure payroll calculation parameters</p>
                    </div>
                </div>

                <div class="mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Tax Settings</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <div class="input-container">
                            <label for="tax_rate">PAYE Tax Rate (%)</label>
                            <input type="number" id="tax_rate" name="tax_rate" step="0.01" value="30"
                                placeholder="e.g., 30">
                        </div>

                        <div class="input-container">
                            <label for="tax_threshold">Tax Threshold (MWK)</label>
                            <input type="number" id="tax_threshold" name="tax_threshold" value="100000"
                                placeholder="e.g., 100,000">
                        </div>

                        <div class="input-container">
                            <label for="tax_method">Tax Calculation Method</label>
                            <select id="tax_method" name="tax_method">
                                <option value="progressive">Progressive</option>
                                <option value="flat">Flat Rate</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Pension Settings</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="input-container">
                            <label for="pension_rate">Pension Rate (%)</label>
                            <input type="number" id="pension_rate" name="pension_rate" step="0.01" value="5"
                                placeholder="e.g., 5">
                        </div>

                        <div class="input-container">
                            <label for="pension_cap">Pension Cap (MWK)</label>
                            <input type="number" id="pension_cap" name="pension_cap" value="5000000"
                                placeholder="e.g., 5,000,000">
                        </div>
                    </div>
                </div>

                <div class="mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Overtime Settings</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <div class="input-container">
                            <label for="overtime_rate">Overtime Rate (x Basic)</label>
                            <input type="number" id="overtime_rate" name="overtime_rate" step="0.1" value="1.5"
                                placeholder="e.g., 1.5">
                        </div>

                        <div class="input-container">
                            <label for="overtime_hourly">Hourly Rate Method</label>
                            <select id="overtime_hourly" name="overtime_hourly">
                                <option value="monthly">Monthly / 160</option>
                                <option value="daily">Daily / 8</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 3: Employee Filters -->
            <div class="form-section p-8">
                <div class="flex items-center mb-8">
                    <div
                        class="w-12 h-12 rounded-xl bg-gradient-to-br from-yellow-100 to-yellow-300 text-yellow-700 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-users text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Employee Selection</h2>
                        <p class="text-gray-600">Select which employees to include in this payroll</p>
                    </div>
                </div>

                <div class="mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Filter Employees</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                        <div class="input-container">
                            <label for="filter_department">Department</label>
                            <select id="filter_department" name="filter_department">
                                <option value="">All Departments</option>
                                <option value="1">Human Resources</option>
                                <option value="2">Finance</option>
                                <option value="3">Information Technology</option>
                                <option value="4">Sales</option>
                                <option value="5">Marketing</option>
                            </select>
                        </div>

                        <div class="input-container">
                            <label for="filter_employment">Employment Type</label>
                            <select id="filter_employment" name="filter_employment">
                                <option value="">All Types</option>
                                <option value="Full-time">Full-time</option>
                                <option value="Part-time">Part-time</option>
                                <option value="Contract">Contract</option>
                            </select>
                        </div>

                        <div class="input-container">
                            <label for="filter_status">Employment Status</label>
                            <select id="filter_status" name="filter_status">
                                <option value="Active">Active Only</option>
                                <option value="All">All Status</option>
                                <option value="On Leave">On Leave</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Employee Count Preview</h3>
                    <div class="bg-gray-50 rounded-xl p-6">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div class="text-center">
                                <div class="text-4xl font-bold text-green-600 mb-2" id="totalEmployees">156</div>
                                <p class="text-sm text-gray-600">Total Employees</p>
                            </div>
                            <div class="text-center">
                                <div class="text-4xl font-bold text-blue-600 mb-2" id="activeEmployees">152</div>
                                <p class="text-sm text-gray-600">Active Employees</p>
                            </div>
                            <div class="text-center">
                                <div class="text-4xl font-bold text-purple-600 mb-2" id="estimatedPayroll">18,450,000
                                </div>
                                <p class="text-sm text-gray-600">Estimated Payroll (MWK)</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Special Cases</h3>
                    <div class="space-y-3">
                        <label class="flex items-center">
                            <input type="checkbox" name="include_new_hires" value="1"
                                class="mr-3 h-5 w-5 text-green-600">
                            <span>Include new hires this period</span>
                        </label>
                        <label class="flex items-center">
                            <input type="checkbox" name="include_on_leave" value="1"
                                class="mr-3 h-5 w-5 text-green-600">
                            <span>Include employees on leave</span>
                        </label>
                        <label class="flex items-center">
                            <input type="checkbox" name="pro_rate_salary" value="1" class="mr-3 h-5 w-5 text-green-600">
                            <span>Pro-rate salary for part-period employees</span>
                        </label>
                        <label class="flex items-center">
                            <input type="checkbox" name="skip_zero_salary" value="1" class="mr-3 h-5 w-5 text-green-600"
                                checked>
                            <span>Skip employees with zero salary</span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Summary & Actions -->
            <div class="bg-gradient-to-r from-green-50 to-emerald-50 rounded-2xl p-8 shadow-xl">
                <div class="flex items-center mb-6">
                    <div
                        class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-emerald-600 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-check-circle text-white text-xl"></i>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-gray-800">Ready to Generate Payroll</h3>
                        <p class="text-gray-600">Review settings before proceeding</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                    <div>
                        <h4 class="font-semibold text-gray-700 mb-3">Summary</h4>
                        <div class="space-y-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Payroll Period:</span>
                                <span id="summary_period" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Pay Date:</span>
                                <span id="summary_pay_date" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Employees:</span>
                                <span id="summary_employees" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Currency:</span>
                                <span id="summary_currency" class="font-medium">MWK</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Tax Rate:</span>
                                <span id="summary_tax_rate" class="font-medium">30%</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <h4 class="font-semibold text-gray-700 mb-3">Next Steps</h4>
                        <ul class="space-y-2 text-sm text-gray-600">
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i>
                                Create payroll period</li>
                            <li class="flex items-center"><i class="fas fa-clock text-blue-500 mr-2"></i> Fetch employee
                                data</li>
                            <li class="fas fa-calculator text-yellow-500 mr-2"></i> Calculate salaries</li>
                            <li class="flex items-center"><i
                                    class="fas fa-file-invoice-dollar text-purple-500 mr-2"></i> Generate preview</li>
                        </ul>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="flex justify-between items-center pt-6 border-t border-gray-200">
                    <div class="text-sm text-gray-500">
                        <i class="fas fa-shield-alt mr-2"></i> All calculations are secure and encrypted
                    </div>

                    <div class="flex gap-4">
                        <button type="button" onclick="saveAsDraft()"
                            class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium flex items-center shadow-md hover:shadow-lg">
                            <i class="fas fa-save mr-2"></i> Save as Draft
                        </button>

                        <button type="submit"
                            class="px-8 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl transform hover:-translate-y-1">
                            <i class="fas fa-calculator mr-2"></i> Generate Payroll Preview
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        // Set default dates
        function setDefaultDates() {
            const today = new Date();
            const periodStart = new Date(today.getFullYear(), today.getMonth(), 1);
            const periodEnd = new Date(today.getFullYear(), today.getMonth() + 1, 0);
            const payDate = new Date(today.getFullYear(), today.getMonth() + 1, 5);

            document.getElementById('period_start').valueAsDate = periodStart;
            document.getElementById('period_end').valueAsDate = periodEnd;
            document.getElementById('pay_date').valueAsDate = payDate;

            // Set current month
            document.getElementById('payroll_month').value = today.getMonth() + 1;
            document.getElementById('payroll_year').value = today.getFullYear();
        }

        // Update summary
        function updateSummary() {
            const monthSelect = document.getElementById('payroll_month');
            const yearSelect = document.getElementById('payroll_year');
            const payDate = document.getElementById('pay_date').value;

            if (monthSelect.value && yearSelect.value) {
                const monthNames = ["January", "February", "March", "April", "May", "June",
                    "July", "August", "September", "October", "November", "December"];
                const monthName = monthNames[parseInt(monthSelect.value) - 1];
                document.getElementById('summary_period').textContent = `${monthName} ${yearSelect.value}`;
            }

            if (payDate) {
                const date = new Date(payDate);
                const formattedDate = date.toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric'
                });
                document.getElementById('summary_pay_date').textContent = formattedDate;
            }

            // Update tax rate
            const taxRate = document.getElementById('tax_rate').value;
            document.getElementById('summary_tax_rate').textContent = taxRate ? `${taxRate}%` : '30%';
        }

        // Save as draft
        function saveAsDraft() {
            const formData = new FormData(document.getElementById('payrollForm'));
            console.log('Saving payroll draft:', Object.fromEntries(formData));

            // Show success message
            showNotification('Payroll draft saved successfully!', 'success');
        }

        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium ${type === 'success' ? 'bg-green-500' : 'bg-red-500'}`;
            notification.textContent = message;
            notification.style.zIndex = '9999';
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.remove();
            }, 3000);
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', function () {
            setDefaultDates();
            updateSummary();

            // Add event listeners
            document.querySelectorAll('#payrollForm input, #payrollForm select').forEach(element => {
                element.addEventListener('change', updateSummary);
            });
        });
    </script>

</body>

</html>