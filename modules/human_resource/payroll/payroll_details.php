<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

// Get payroll ID from URL
$payroll_id = $_GET['id'] ?? 1;
$page_title = "Payroll Details - AccuFlow";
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
        
        .dashboard-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .detail-header {
            border-left: 5px solid #0ea5e9;
            padding-left: 20px;
            margin-bottom: 30px;
        }
        
        .summary-box {
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            border: 2px solid #3b82f6;
        }
        
        .calculation-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .calculation-row.total {
            border-top: 2px solid #e5e7eb;
            border-bottom: none;
            font-weight: 700;
            font-size: 1.1rem;
            color: #1f2937;
        }
        
        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-completed { background: #d1fae5; color: #065f46; }
        .status-processing { background: #fef3c7; color: #92400e; }
        .status-pending { background: #f3f4f6; color: #6b7280; }
        
        .action-button {
            transition: all 0.3s ease;
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
        }
        
        .action-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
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
            background: #0ea5e9;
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
    </style>
</head>
<body class="py-8">
    
    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-file-invoice text-blue-600 mr-3"></i>Payroll Details
                </h1>
                <p class="text-gray-600">Detailed view of payroll run #<?= $payroll_id ?></p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="payroll_history.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to History
                </a>
                <div class="text-right">
                    <p class="text-sm text-gray-500">Period: <span class="font-semibold">January 2026</span></p>
                    <span class="status-badge status-completed">Completed</span>
                </div>
            </div>
        </div>
        
        <!-- Payroll Summary -->
        <div class="dashboard-card p-8 mb-8">
            <div class="detail-header">
                <h2 class="text-2xl font-bold text-gray-800">Payroll Summary</h2>
                <p class="text-gray-600">Payroll run completed on January 31, 2026</p>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <div class="text-center">
                    <div class="text-3xl font-bold text-blue-600 mb-2">156</div>
                    <p class="text-sm text-gray-600">Employees Paid</p>
                </div>
                
                <div class="text-center">
                    <div class="text-3xl font-bold text-green-600 mb-2">MK 24.85M</div>
                    <p class="text-sm text-gray-600">Total Gross Pay</p>
                </div>
                
                <div class="text-center">
                    <div class="text-3xl font-bold text-red-600 mb-2">MK 6.40M</div>
                    <p class="text-sm text-gray-600">Total Deductions</p>
                </div>
                
                <div class="text-center">
                    <div class="text-3xl font-bold text-purple-600 mb-2">MK 18.45M</div>
                    <p class="text-sm text-gray-600">Total Net Pay</p>
                </div>
            </div>
            
            <!-- Calculation Breakdown -->
            <div class="summary-box">
                <h3 class="font-bold text-gray-800 mb-4">Calculation Breakdown</h3>
                <div class="space-y-2">
                    <div class="calculation-row">
                        <span class="text-gray-600">Total Basic Salary</span>
                        <span class="font-medium text-green-600">MK 18,000,000.00</span>
                    </div>
                    <div class="calculation-row">
                        <span class="text-gray-600">Total Allowances</span>
                        <span class="font-medium text-green-600">MK 4,250,000.00</span>
                    </div>
                    <div class="calculation-row">
                        <span class="text-gray-600">Total Overtime</span>
                        <span class="font-medium text-green-600">MK 2,600,000.00</span>
                    </div>
                    <div class="calculation-row">
                        <span class="text-gray-600">Total Bonuses</span>
                        <span class="font-medium text-green-600">MK 1,250,000.00</span>
                    </div>
                    <div class="calculation-row">
                        <div class="text-gray-600">Subtotal</div>
                        <div class="font-bold text-blue-600">MK 26,100,000.00</div>
                    </div>
                    <div class="calculation-row">
                        <span class="text-gray-600">Less: PAYE Tax</span>
                        <span class="font-medium text-red-600">MK 5,250,000.00</span>
                    </div>
                    <div class="calculation-row">
                        <span class="text-gray-600">Less: Pension</span>
                        <span class="font-medium text-red-600">MK 950,000.00</span>
                    </div>
                    <div class="calculation-row">
                        <span class="text-gray-600">Less: Other Deductions</span>
                        <span class="font-medium text-red-600">MK 200,000.00</span>
                    </div>
                    <div class="calculation-row total">
                        <span class="text-gray-800">Net Pay Total</span>
                        <span class="font-bold text-purple-600 text-xl">MK 18,450,000.00</span>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Details Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
            <!-- Payment Information -->
            <div class="dashboard-card p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Payment Information</h3>
                <div class="space-y-3">
                    <div class="flex justify-between">
                        <span class="text-gray-600">Payment Method</span>
                        <span class="font-medium">Bank Transfer</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Bank Name</span>
                        <span class="font-medium">National Bank</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Account Used</span>
                        <span class="font-medium">Payroll Account (****1234)</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Payment Date</span>
                        <span class="font-medium">January 31, 2026</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Payment Reference</span>
                        <span class="font-medium">PR-2026-01-001</span>
                    </div>
                    <div class="pt-4 border-t border-gray-200">
                        <button onclick="viewBankStatement()" 
                                class="action-button bg-gradient-to-r from-blue-500 to-indigo-600 text-white w-full justify-center">
                            <i class="fas fa-university mr-2"></i> View Bank Statement
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Approval Timeline -->
            <div class="dashboard-card p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Approval Timeline</h3>
                <div class="space-y-4">
                    <div class="timeline-item">
                        <div class="font-medium text-gray-800">Payroll Generated</div>
                        <div class="text-sm text-gray-600">By John Doe on Jan 25, 2026 10:30 AM</div>
                    </div>
                    
                    <div class="timeline-item">
                        <div class="font-medium text-gray-800">Finance Review</div>
                        <div class="text-sm text-gray-600">Approved by Sarah Smith on Jan 27, 2026 2:15 PM</div>
                    </div>
                    
                    <div class="timeline-item">
                        <div class="font-medium text-gray-800">HR Approval</div>
                        <div class="text-sm text-gray-600">Approved by Michael Johnson on Jan 28, 2026 11:00 AM</div>
                    </div>
                    
                    <div class="timeline-item">
                        <div class="font-medium text-gray-800">Payment Processed</div>
                        <div class="text-sm text-gray-600">Completed on Jan 31, 2026 9:00 AM</div>
                    </div>
                    
                    <div class="timeline-item">
                        <div class="font-medium text-gray-800">Payslips Distributed</div>
                        <div class="text-sm text-gray-600">Emails sent on Jan 31, 2026 10:30 AM</div>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div class="dashboard-card p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Actions</h3>
                <div class="space-y-3">
                    <button onclick="downloadPayrollReport()" 
                            class="action-button bg-gradient-to-r from-green-500 to-emerald-600 text-white w-full justify-center">
                        <i class="fas fa-download mr-2"></i> Download Full Report
                    </button>
                    
                    <button onclick="reconcileThisPayroll()" 
                            class="action-button bg-gradient-to-r from-purple-500 to-pink-600 text-white w-full justify-center">
                        <i class="fas fa-balance-scale mr-2"></i> Reconcile Payroll
                    </button>
                    
                    <button onclick="generateAuditTrail()" 
                            class="action-button bg-gradient-to-r from-yellow-500 to-orange-600 text-white w-full justify-center">
                        <i class="fas fa-file-alt mr-2"></i> Generate Audit Trail
                    </button>
                    
                    <button onclick="cloneForNextPeriod()" 
                            class="action-button bg-gradient-to-r from-blue-500 to-indigo-600 text-white w-full justify-center">
                        <i class="fas fa-copy mr-2"></i> Clone for Next Period
                    </button>
                    
                    <button onclick="correctErrors()" 
                            class="action-button bg-gradient-to-r from-red-500 to-pink-600 text-white w-full justify-center">
                        <i class="fas fa-exclamation-triangle mr-2"></i> Correct Errors
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Employee List -->
        <div class="dashboard-card p-6 mb-8">
            <div class="flex justify-between items-center mb-6">
                <h3 class="text-lg font-bold text-gray-800">Employee Payments (156 Employees)</h3>
                <div class="flex space-x-4">
                    <button onclick="exportEmployeeList()" 
                            class="px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-all duration-300">
                        <i class="fas fa-file-export mr-2"></i> Export List
                    </button>
                    <button onclick="printEmployeeReport()" 
                            class="px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-all duration-300">
                        <i class="fas fa-print mr-2"></i> Print Report
                    </button>
                </div>
            </div>
            
            <!-- Employee Table -->
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b border-gray-200">
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Employee</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Department</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Basic Salary</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Gross Pay</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Deductions</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Net Pay</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Status</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Sample data - in real implementation, this would come from database -->
                        <?php
                        $sampleEmployees = [
                            ['name' => 'John Doe', 'dept' => 'Finance', 'basic' => 1500000, 'gross' => 2025000, 'deductions' => 525000, 'net' => 1500000],
                            ['name' => 'Sarah Smith', 'dept' => 'HR', 'basic' => 1200000, 'gross' => 1630000, 'deductions' => 425000, 'net' => 1205000],
                            ['name' => 'Michael Johnson', 'dept' => 'IT', 'basic' => 1300000, 'gross' => 1770000, 'deductions' => 470000, 'net' => 1300000],
                            ['name' => 'Emily Williams', 'dept' => 'Sales', 'basic' => 800000, 'gross' => 1100000, 'deductions' => 300000, 'net' => 800000],
                            ['name' => 'David Brown', 'dept' => 'Marketing', 'basic' => 700000, 'gross' => 950000, 'deductions' => 250000, 'net' => 700000],
                        ];

                        foreach ($sampleEmployees as $emp):
                            ?>
                            <tr class="border-b border-gray-100 hover:bg-gray-50">
                                <td class="py-4 px-4">
                                    <div class="font-medium text-gray-800"><?= $emp['name'] ?></div>
                                    <div class="text-xs text-gray-500">EMP-00<?= array_search($emp, $sampleEmployees) + 1 ?></div>
                                </td>
                                <td class="py-4 px-4">
                                    <div class="font-medium text-gray-800"><?= $emp['dept'] ?></div>
                                </td>
                                <td class="py-4 px-4">
                                    <div class="font-medium">MK <?= number_format($emp['basic']) ?></div>
                                </td>
                                <td class="py-4 px-4">
                                    <div class="font-bold text-green-600">MK <?= number_format($emp['gross']) ?></div>
                                </td>
                                <td class="py-4 px-4">
                                    <div class="font-medium text-red-600">MK <?= number_format($emp['deductions']) ?></div>
                                </td>
                                <td class="py-4 px-4">
                                    <div class="font-bold text-blue-600">MK <?= number_format($emp['net']) ?></div>
                                </td>
                                <td class="py-4 px-4">
                                    <span class="status-badge status-completed">Paid</span>
                                </td>
                                <td class="py-4 px-4">
                                    <div class="flex space-x-2">
                                        <button onclick="viewEmployeePayslip('<?= $emp['name'] ?>')" 
                                                class="text-green-600 hover:text-green-800" title="View Payslip">
                                            <i class="fas fa-file-invoice"></i>
                                        </button>
                                        <button onclick="editEmployeePayment('<?= $emp['name'] ?>')" 
                                                class="text-blue-600 hover:text-blue-800" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button onclick="viewPaymentDetails('<?= $emp['name'] ?>')" 
                                                class="text-purple-600 hover:text-purple-800" title="Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="flex justify-center mt-6">
                <button onclick="viewAllEmployees()" 
                        class="px-4 py-2 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300">
                    <i class="fas fa-users mr-2"></i> View All 156 Employees
                </button>
            </div>
        </div>
        
        <!-- Audit Information -->
        <div class="dashboard-card p-6">
            <h3 class="text-lg font-bold text-gray-800 mb-4">Audit Information</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <h4 class="font-medium text-gray-700 mb-2">Created By</h4>
                    <div class="flex items-center">
                        <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                            <i class="fas fa-user text-blue-600"></i>
                        </div>
                        <div>
                            <p class="font-medium text-gray-800">John Doe</p>
                            <p class="text-sm text-gray-600">Finance Manager</p>
                            <p class="text-xs text-gray-500">Created on Jan 25, 2026 10:30 AM</p>
                        </div>
                    </div>
                </div>
                
                <div>
                    <h4 class="font-medium text-gray-700 mb-2">Last Modified</h4>
                    <div class="flex items-center">
                        <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mr-3">
                            <i class="fas fa-user-edit text-green-600"></i>
                        </div>
                        <div>
                            <p class="font-medium text-gray-800">Sarah Smith</p>
                            <p class="text-sm text-gray-600">HR Director</p>
                            <p class="text-xs text-gray-500">Modified on Jan 28, 2026 11:00 AM</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="mt-6 pt-6 border-t border-gray-200">
                <div class="flex justify-between items-center">
                    <div class="text-sm text-gray-600">
                        <i class="fas fa-database mr-1"></i> Database ID: PR<?= str_pad($payroll_id, 6, '0', STR_PAD_LEFT) ?>
                    </div>
                    <div class="text-sm text-gray-600">
                        <i class="fas fa-hashtag mr-1"></i> Transaction Count: 312 transactions
                    </div>
                    <div class="text-sm text-gray-600">
                        <i class="fas fa-clock mr-1"></i> Processing Time: 2 hours 15 minutes
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Action functions
        function viewBankStatement() {
            alert('Opening bank statement...');
            // In real implementation, show bank statement
        }
        
        function downloadPayrollReport() {
            alert('Downloading full payroll report...');
            // In real implementation, download report
        }
        
        function reconcileThisPayroll() {
            if (confirm('Start reconciliation process for this payroll?')) {
                alert('Starting reconciliation...');
                // In real implementation, start reconciliation
            }
        }
        
        function generateAuditTrail() {
            alert('Generating audit trail report...');
            // In real implementation, generate audit trail
        }
        
        function cloneForNextPeriod() {
            if (confirm('Clone this payroll for next period?')) {
                alert('Cloning payroll...');
                // In real implementation, clone payroll
            }
        }
        
        function correctErrors() {
            alert('Opening error correction interface...');
            // In real implementation, show error correction
        }
        
        function exportEmployeeList() {
            alert('Exporting employee payment list...');
            // In real implementation, export list
        }
        
        function printEmployeeReport() {
            alert('Printing employee report...');
            // In real implementation, print report
        }
        
        function viewEmployeePayslip(employeeName) {
            alert(`Viewing payslip for ${employeeName}`);
            // In real implementation, show payslip
        }
        
        function editEmployeePayment(employeeName) {
            alert(`Editing payment for ${employeeName}`);
            // In real implementation, open edit modal
        }
        
        function viewPaymentDetails(employeeName) {
            alert(`Viewing payment details for ${employeeName}`);
            // In real implementation, show payment details
        }
        
        function viewAllEmployees() {
            alert('Showing all 156 employees...');
            // In real implementation, show all employees
        }
    </script>
    
</body>
</html>