<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

// Get user information
$user_id = $_SESSION['user_id'];

// Get eligible employees (active employees with no active loans)
try {
    $eligible_stmt = $conn->prepare("
        SELECT e.id, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as full_name, 
               e.basic_salary, d.department_name
        FROM employees e
        LEFT JOIN departments d ON e.department_id = d.id
        WHERE e.employment_status = 'Active'
        AND e.id NOT IN (
            SELECT employee_id 
            FROM employee_loans 
            WHERE status IN ('Active', 'Approved', 'Pending')
        )
        ORDER BY e.first_name
    ");
    $eligible_stmt->execute();
    $eligible_employees = $eligible_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    $eligible_employees = [];
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employee_id = $_POST['employee_id'];
    $loan_type = $_POST['loan_type'];
    $loan_amount = $_POST['loan_amount'];
    $interest_rate = $_POST['interest_rate'] ?? 0;
    $repayment_months = $_POST['repayment_months'];
    $loan_purpose = $_POST['loan_purpose'];
    $collateral = $_POST['collateral'] ?? '';
    $start_date = $_POST['start_date'];

    // Calculate loan details
    $interest = ($loan_amount * $interest_rate * $repayment_months) / 1200; // Annual rate calculation
    $total_amount = $loan_amount + $interest;
    $monthly_installment = $total_amount / $repayment_months;

    // Combine purpose and collateral in notes
    $notes = "Purpose: " . $loan_purpose;
    if (!empty($collateral)) {
        $notes .= "\nCollateral: " . $collateral;
    }

    try {
        $stmt = $conn->prepare("
            INSERT INTO employee_loans (
                employee_id, loan_type, loan_amount, interest_rate, total_amount,
                loan_date, repayment_months, monthly_installment, balance,
                status, notes, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?, NOW())
        ");

        // CORRECTED: Match the number of placeholders (11) with number of parameters
        // Parameters: employee_id, loan_type, loan_amount, interest_rate, total_amount, 
        // loan_date, repayment_months, monthly_installment, balance, notes
        $stmt->bind_param(
            "isdddsidds", // 11 placeholders: i s d d d s i d d s
            $employee_id,        // i (integer)
            $loan_type,          // s (string)
            $loan_amount,        // d (decimal/double)
            $interest_rate,      // d (decimal/double)
            $total_amount,       // d (decimal/double)
            $start_date,         // s (string - date)
            $repayment_months,   // i (integer)
            $monthly_installment,// d (decimal/double)
            $total_amount,       // d (decimal/double) - initial balance = total amount
            $notes               // s (string)
        );

        if ($stmt->execute()) {
            $success = "Loan application submitted successfully!";
            // Redirect back to loan applications page
            header("Location: loan_applications.php?success=application_submitted");
            exit;
        } else {
            $error = "Failed to submit loan application. MySQL Error: " . $stmt->error;
            error_log("MySQL Error: " . $stmt->error);
        }
    } catch (Exception $e) {
        $error = "Error: " . $e->getMessage();
        error_log("Exception: " . $e->getMessage());
    }
}

$page_title = "New Loan Application - AccuFlow";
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

        /* HR-themed background pattern - MORE VISIBLE */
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

        /* Floating icons for loans theme */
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

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 8%;
            animation-delay: 0s;
            color: #667eea;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 12%;
            animation-delay: -3s;
            color: #764ba2;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 10%;
            animation-delay: -5s;
            color: #10b981;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 15%;
            animation-delay: -7s;
            color: #f59e0b;
            font-size: 2.6rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 8%;
            animation-delay: -9s;
            color: #ef4444;
            font-size: 3rem;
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

        /* Form styling */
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

        .form-section:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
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

        .input-container textarea {
            resize: vertical;
            min-height: 80px;
        }

        .progress-bar {
            height: 8px;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
            border-radius: 4px;
            transition: width 0.5s ease;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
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
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            transform: scale(1.15);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
        }

        .step-indicator.completed {
            background: #10b981;
            color: white;
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
        }

        .calculation-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 20px 40px rgba(102, 126, 234, 0.3);
        }

        .calculation-card h3 {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }

        .calculation-card h3 i {
            margin-right: 10px;
            font-size: 20px;
        }

        .calculation-item {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        }

        .calculation-item:last-child {
            border-bottom: none;
            font-weight: 700;
            font-size: 18px;
        }
    </style>
</head>

<body class="py-8">

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-hand-holding-usd" title="Loan"></i>
        <i class="floating-icon fas fa-money-check-alt" title="Payment"></i>
        <i class="floating-icon fas fa-calculator" title="Calculation"></i>
        <i class="floating-icon fas fa-file-contract" title="Contract"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
    </div>

    <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
    <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>

    <div class="container mx-auto px-4 max-w-6xl">
        <!-- Progress Steps -->
        <div class="mb-10">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center space-x-8">
                    <div class="step-indicator active">1</div>
                    <div class="step-indicator">2</div>
                    <div class="step-indicator">3</div>
                </div>
                <div class="w-2/3 bg-gray-200 rounded-full h-3">
                    <div class="progress-bar w-1/3"></div>
                </div>
            </div>

            <div class="flex justify-between text-sm text-gray-600 font-medium">
                <span class="text-blue-600">Loan Details</span>
                <span class="text-purple-600">Calculation & Review</span>
                <span class="text-green-600">Submit Application</span>
            </div>
        </div>

        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-hand-holding-usd text-blue-600 mr-3"></i>New Loan Application
                </h1>
                <p class="text-gray-600">Submit a new loan request for an employee</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="loan_applications.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Loans
                </a>
                <div class="text-right">
                    <p class="text-sm text-gray-500">Application ID</p>
                    <p class="text-xs text-blue-600 font-mono">LOAN-<?= date('Ymd') ?>-<?= rand(100, 999) ?></p>
                </div>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if (isset($success)): ?>
            <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-check-circle text-green-600 mr-3"></i>
                    <p class="text-green-700 font-medium"><?= htmlspecialchars($success) ?></p>
                </div>
            </div>
        <?php endif; ?>

        <?php if (isset($error)): ?>
            <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-red-600 mr-3"></i>
                    <p class="text-red-700 font-medium"><?= htmlspecialchars($error) ?></p>
                </div>
            </div>
        <?php endif; ?>

        <!-- Main Form -->
        <form action="New_Loan_Application.php" method="POST" class="space-y-8" id="loanApplicationForm">
            <!-- Section 1: Employee & Loan Details -->
            <div class="form-section p-8 border-l-5 border-blue-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Employee & Loan Details</h2>
                        <p class="text-gray-600">Select employee and specify loan requirements</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                    <div class="input-container">
                        <label for="employee_id">Select Employee *</label>
                        <select id="employee_id" name="employee_id" required onchange="updateEmployeeDetails()">
                            <option value="">Select Employee</option>
                            <?php if (empty($eligible_employees)): ?>
                                <option value="" disabled>No eligible employees found</option>
                            <?php else: ?>
                                <?php foreach ($eligible_employees as $employee): ?>
                                    <option value="<?= $employee['id'] ?>" data-salary="<?= $employee['basic_salary'] ?>"
                                        data-dept="<?= htmlspecialchars($employee['department_name'] ?? 'N/A') ?>">
                                        <?= htmlspecialchars($employee['employee_code'] . ' - ' . $employee['full_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="loan_type">Loan Type *</label>
                        <select id="loan_type" name="loan_type" required>
                            <option value="">Select Loan Type</option>
                            <option value="Emergency">Emergency Loan</option>
                            <option value="Housing">Housing Loan</option>
                            <option value="Vehicle">Vehicle Loan</option>
                            <option value="Education">Education Loan</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="loan_amount">Loan Amount (MWK) *</label>
                        <input type="number" id="loan_amount" name="loan_amount" required step="0.01" min="1000"
                            placeholder="Enter amount" oninput="calculateLoan()">
                    </div>

                    <div class="input-container">
                        <label for="start_date">Start Date *</label>
                        <input type="date" id="start_date" name="start_date" required value="<?= date('Y-m-d') ?>">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="input-container">
                        <label for="repayment_months">Repayment Period (Months) *</label>
                        <select id="repayment_months" name="repayment_months" required onchange="calculateLoan()">
                            <option value="">Select Months</option>
                            <?php for ($i = 1; $i <= 36; $i++): ?>
                                <option value="<?= $i ?>"><?= $i ?> months</option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="interest_rate">Interest Rate (%)</label>
                        <input type="number" id="interest_rate" name="interest_rate" step="0.01" min="0" max="20"
                            value="0" placeholder="Enter interest rate" oninput="calculateLoan()">
                    </div>
                </div>

                <!-- Employee Details Preview -->
                <div id="employeeDetails" class="hidden mt-6 p-4 bg-blue-50 rounded-lg">
                    <h4 class="font-semibold text-gray-700 mb-3">Selected Employee Details</h4>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div>
                            <p class="text-sm text-gray-600">Basic Salary</p>
                            <p id="empSalary" class="font-semibold text-gray-800">-</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">Department</p>
                            <p id="empDept" class="font-semibold text-gray-800">-</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">Max Recommended Loan</p>
                            <p id="maxLoan" class="font-semibold text-green-600">-</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">Eligibility Status</p>
                            <p id="eligibility" class="font-semibold text-green-600">Eligible</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 2: Loan Purpose & Calculation -->
            <div class="form-section p-8 border-l-5 border-purple-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                        <i class="fas fa-calculator"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Loan Purpose & Calculation</h2>
                        <p class="text-gray-600">Describe purpose and review calculations</p>
                    </div>
                </div>

                <div class="mb-8">
                    <div class="input-container">
                        <label for="loan_purpose">Loan Purpose / Reason *</label>
                        <textarea id="loan_purpose" name="loan_purpose" rows="3" required
                            placeholder="Describe the purpose of this loan. Be specific about how the funds will be used."></textarea>
                    </div>
                </div>

                <div class="mb-6">
                    <div class="input-container">
                        <label for="collateral">Collateral/Security (if any)</label>
                        <textarea id="collateral" name="collateral" rows="2"
                            placeholder="Describe any collateral provided for this loan (e.g., property, vehicle, guarantor)"></textarea>
                    </div>
                </div>

                <!-- Calculation Preview -->
                <div class="calculation-card mt-8">
                    <h3><i class="fas fa-calculator"></i> Loan Calculation Preview</h3>

                    <div class="calculation-item">
                        <span>Principal Amount:</span>
                        <span id="calcPrincipal">MWK 0.00</span>
                    </div>

                    <div class="calculation-item">
                        <span>Interest Rate:</span>
                        <span id="calcInterestRate">0%</span>
                    </div>

                    <div class="calculation-item">
                        <span>Total Interest:</span>
                        <span id="calcTotalInterest">MWK 0.00</span>
                    </div>

                    <div class="calculation-item">
                        <span>Total Repayment Amount:</span>
                        <span id="calcTotalRepayment">MWK 0.00</span>
                    </div>

                    <div class="calculation-item">
                        <span>Monthly Installment:</span>
                        <span id="calcMonthlyInstallment">MWK 0.00</span>
                    </div>

                    <div class="calculation-item">
                        <span>Total Repayment Period:</span>
                        <span id="calcRepaymentPeriod">0 months</span>
                    </div>
                </div>
            </div>

            <!-- Section 3: Review & Submit -->
            <div class="form-section p-8 border-l-5 border-green-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Review & Submit Application</h2>
                        <p class="text-gray-600">Verify all details before submission</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                    <div>
                        <h4 class="font-semibold text-gray-700 mb-3">Application Summary</h4>
                        <div class="space-y-3 bg-gray-50 p-4 rounded-lg">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Employee:</span>
                                <span id="summaryEmployee" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Loan Type:</span>
                                <span id="summaryLoanType" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Amount Requested:</span>
                                <span id="summaryAmount" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Repayment Period:</span>
                                <span id="summaryPeriod" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Monthly Payment:</span>
                                <span id="summaryMonthly" class="font-medium">-</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <h4 class="font-semibold text-gray-700 mb-3">Next Steps</h4>
                        <ul class="space-y-2 text-sm text-gray-600">
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i>
                                Application submitted to HR</li>
                            <li class="flex items-center"><i class="fas fa-clock text-blue-500 mr-2"></i>
                                Supervisor approval required</li>
                            <li class="flex items-center"><i class="fas fa-file-contract text-purple-500 mr-2"></i>
                                Loan agreement generation</li>
                            <li class="flex items-center"><i class="fas fa-money-check-alt text-orange-500 mr-2"></i>
                                Funds disbursement</li>
                        </ul>
                    </div>
                </div>

                <!-- Terms & Conditions -->
                <div class="mb-8 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                    <div class="flex items-start">
                        <i class="fas fa-exclamation-triangle text-yellow-600 mr-3 mt-1"></i>
                        <div>
                            <h4 class="font-semibold text-gray-700 mb-2">Terms & Conditions</h4>
                            <p class="text-sm text-gray-600 mb-3">
                                By submitting this application, you acknowledge that:
                            </p>
                            <ul class="text-sm text-gray-600 space-y-1">
                                <li>• Loan approval is subject to company policies</li>
                                <li>• Repayments will be deducted from salary</li>
                                <li>• Late payments may incur additional charges</li>
                                <li>• All information provided is accurate</li>
                            </ul>
                            <div class="mt-3">
                                <label class="flex items-center">
                                    <input type="checkbox" id="agree_terms" name="agree_terms" required
                                        class="mr-3 h-5 w-5 text-blue-600">
                                    <span class="text-sm text-gray-700">I agree to the terms and conditions</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="flex justify-between items-center pt-6 border-t border-gray-200">
                    <div class="text-sm text-gray-500">
                        <i class="fas fa-shield-alt mr-2"></i> All data is encrypted and secure
                    </div>

                    <div class="flex gap-4">
                        <a href="loan_applications.php"
                            class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium flex items-center shadow-md hover:shadow-lg">
                            <i class="fas fa-times mr-2"></i> Cancel
                        </a>

                        <button type="submit"
                            class="px-8 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl transform hover:-translate-y-1">
                            <i class="fas fa-paper-plane mr-2"></i> Submit Loan Application
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        // Update employee details when selected
        function updateEmployeeDetails() {
            const select = document.getElementById('employee_id');
            const selectedOption = select.options[select.selectedIndex];
            const detailsDiv = document.getElementById('employeeDetails');

            if (selectedOption.value) {
                const salary = selectedOption.getAttribute('data-salary');
                const dept = selectedOption.getAttribute('data-dept');

                // Show details
                detailsDiv.classList.remove('hidden');

                // Update details
                document.getElementById('empSalary').textContent = 'MWK ' + formatCurrency(salary);
                document.getElementById('empDept').textContent = dept;

                // Calculate max recommended loan (typically 3x monthly salary)
                const maxLoan = salary * 3;
                document.getElementById('maxLoan').textContent = 'MWK ' + formatCurrency(maxLoan);

                // Update summary
                document.getElementById('summaryEmployee').textContent = selectedOption.text;

                // Update loan amount placeholder with recommended amount
                const loanAmountInput = document.getElementById('loan_amount');
                loanAmountInput.placeholder = 'Recommended: MWK ' + formatCurrency(maxLoan);
            } else {
                detailsDiv.classList.add('hidden');
                document.getElementById('summaryEmployee').textContent = '-';
            }
        }

        // Calculate loan details
        function calculateLoan() {
            const amount = parseFloat(document.getElementById('loan_amount').value) || 0;
            const months = parseInt(document.getElementById('repayment_months').value) || 1;
            const interestRate = parseFloat(document.getElementById('interest_rate').value) || 0;

            // Calculate interest (simple interest for now)
            const interest = (amount * interestRate * months) / 1200; // Annual rate
            const totalRepayment = amount + interest;
            const monthlyInstallment = totalRepayment / months;

            // Update calculation preview
            document.getElementById('calcPrincipal').textContent = 'MWK ' + formatCurrency(amount);
            document.getElementById('calcInterestRate').textContent = interestRate + '%';
            document.getElementById('calcTotalInterest').textContent = 'MWK ' + formatCurrency(interest);
            document.getElementById('calcTotalRepayment').textContent = 'MWK ' + formatCurrency(totalRepayment);
            document.getElementById('calcMonthlyInstallment').textContent = 'MWK ' + formatCurrency(monthlyInstallment);
            document.getElementById('calcRepaymentPeriod').textContent = months + ' months';

            // Update summary
            document.getElementById('summaryLoanType').textContent =
                document.getElementById('loan_type').value || '-';
            document.getElementById('summaryAmount').textContent =
                amount ? 'MWK ' + formatCurrency(amount) : '-';
            document.getElementById('summaryPeriod').textContent =
                months ? months + ' months' : '-';
            document.getElementById('summaryMonthly').textContent =
                monthlyInstallment ? 'MWK ' + formatCurrency(monthlyInstallment) : '-';
        }

        // Format currency
        function formatCurrency(value) {
            return parseFloat(value).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
        }

        // Form validation
        document.getElementById('loanApplicationForm').addEventListener('submit', function (e) {
            const agreeTerms = document.getElementById('agree_terms');
            if (!agreeTerms.checked) {
                e.preventDefault();
                alert('Please agree to the terms and conditions before submitting.');
                agreeTerms.focus();
                return false;
            }

            // Additional validation could go here
            return true;
        });

        // Initialize calculations on page load
        document.addEventListener('DOMContentLoaded', function () {
            calculateLoan();

            // Set min date for start date
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('start_date').min = today;
        });
    </script>
</body>

</html>