<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Generate Payslips - AccuFlow";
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
        }
        
        .dashboard-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .payslip-preview {
            background: white;
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.1);
            padding: 30px;
            position: relative;
            overflow: hidden;
        }
        
        .payslip-preview::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, #22c55e, #0ea5e9, #8b5cf6);
        }
        
        .company-header {
            border-bottom: 3px double #e5e7eb;
            padding-bottom: 20px;
            margin-bottom: 20px;
        }
        
        .earnings-section {
            background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
            border-radius: 10px;
            padding: 20px;
        }
        
        .deductions-section {
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
            border-radius: 10px;
            padding: 20px;
        }
        
        .summary-section {
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
            border-radius: 10px;
            padding: 20px;
            border: 2px solid #3b82f6;
        }
        
        .watermark {
            position: absolute;
            opacity: 0.05;
            font-size: 15rem;
            transform: rotate(-45deg);
            z-index: 0;
        }
        
        .action-btn {
            transition: all 0.3s ease;
            border-radius: 12px;
            padding: 12px 24px;
            font-weight: 600;
        }
        
        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
        }
        
        .payslip-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #f3f4f6;
        }
        
        .payslip-row:last-child {
            border-bottom: none;
        }
        
        .payslip-row.total {
            border-top: 2px solid #e5e7eb;
            font-weight: 700;
            font-size: 1.1rem;
            color: #1f2937;
        }
    </style>
</head>
<body class="py-8">
    
    <div class="floating-icons">
        <i class="floating-icon fas fa-file-invoice-dollar" style="top: 10%; left: 5%; color: #22c55e;"></i>
        <i class="floating-icon fas fa-print" style="top: 25%; right: 10%; color: #0ea5e9;"></i>
        <i class="floating-icon fas fa-envelope" style="bottom: 30%; left: 20%; color: #8b5cf6;"></i>
    </div>
    
    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-file-invoice-dollar text-green-600 mr-3"></i>Generate Payslips
                </h1>
                <p class="text-gray-600">Generate, print, and distribute employee payslips</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="payroll.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Payroll
                </a>
            </div>
        </div>
        
        <!-- Payslip Generation Options -->
        <div class="dashboard-card p-6 mb-8">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                <div class="input-container">
                    <label for="payrollPeriod">Payroll Period</label>
                    <select id="payrollPeriod" class="w-full">
                        <option value="2026-01">January 2026</option>
                        <option value="2025-12">December 2025</option>
                        <option value="2025-11">November 2025</option>
                    </select>
                </div>
                
                <div class="input-container">
                    <label for="employeeFilter">Employee Filter</label>
                    <select id="employeeFilter" class="w-full">
                        <option value="all">All Employees</option>
                        <option value="department">By Department</option>
                        <option value="individual">Individual Employee</option>
                    </select>
                </div>
                
                <div class="input-container">
                    <label for="format">Payslip Format</label>
                    <select id="format" class="w-full">
                        <option value="pdf">PDF Format</option>
                        <option value="html">HTML Format</option>
                        <option value="excel">Excel Format</option>
                    </select>
                </div>
                
                <div class="input-container">
                    <label for="action">Action</label>
                    <select id="action" class="w-full">
                        <option value="preview">Preview Only</option>
                        <option value="print">Print Now</option>
                        <option value="email">Email to Employees</option>
                        <option value="download">Download All</option>
                    </select>
                </div>
            </div>
            
            <div class="flex justify-end space-x-4">
                <button onclick="previewPayslip()" 
                        class="action-btn bg-gradient-to-r from-blue-500 to-indigo-600 text-white">
                    <i class="fas fa-eye mr-2"></i> Preview Payslip
                </button>
                <button onclick="generateAll()" 
                        class="action-btn bg-gradient-to-r from-green-500 to-emerald-600 text-white">
                    <i class="fas fa-play mr-2"></i> Generate All
                </button>
            </div>
        </div>
        
        <!-- Payslip Preview -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
            <!-- Preview -->
            <div class="lg:col-span-2">
                <div class="dashboard-card p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-xl font-bold text-gray-800">Payslip Preview</h2>
                        <div class="flex space-x-2">
                            <button onclick="printPayslip()" class="text-blue-600 hover:text-blue-800">
                                <i class="fas fa-print mr-1"></i> Print
                            </button>
                            <button onclick="downloadPayslip()" class="text-green-600 hover:text-green-800">
                                <i class="fas fa-download mr-1"></i> Download
                            </button>
                            <button onclick="emailPayslip()" class="text-purple-600 hover:text-purple-800">
                                <i class="fas fa-envelope mr-1"></i> Email
                            </button>
                        </div>
                    </div>
                    
                    <!-- Payslip Content -->
                    <div class="payslip-preview" id="payslipContent">
                        <div class="watermark">PAYSLIP</div>
                        
                        <!-- Company Header -->
                        <div class="company-header text-center mb-6">
                            <h1 class="text-2xl font-bold text-gray-800">MWAMBO YOUTH ORGANISATION</h1>
                            <p class="text-gray-600">123 Business Street, Lilongwe, Malawi</p>
                            <p class="text-gray-600">Tel: +265 1 234 567 | Email: payroll@mwambo.org</p>
                        </div>
                        
                        <!-- Employee Info -->
                        <div class="grid grid-cols-2 gap-6 mb-6">
                            <div>
                                <h3 class="font-bold text-gray-800 mb-2">Employee Information</h3>
                                <p><strong>Name:</strong> John Doe</p>
                                <p><strong>Employee ID:</strong> EMP-001</p>
                                <p><strong>Department:</strong> Finance</p>
                                <p><strong>Position:</strong> Finance Manager</p>
                            </div>
                            <div>
                                <h3 class="font-bold text-gray-800 mb-2">Payroll Information</h3>
                                <p><strong>Pay Period:</strong> January 1 - 31, 2026</p>
                                <p><strong>Pay Date:</strong> January 31, 2026</p>
                                <p><strong>Payroll ID:</strong> PR-2026-01-001</p>
                                <p><strong>Payment Method:</strong> Bank Transfer</p>
                            </div>
                        </div>
                        
                        <!-- Earnings & Deductions -->
                        <div class="grid grid-cols-2 gap-6 mb-6">
                            <!-- Earnings -->
                            <div class="earnings-section">
                                <h3 class="font-bold text-green-700 mb-3">Earnings</h3>
                                <div class="space-y-2">
                                    <div class="payslip-row">
                                        <span>Basic Salary</span>
                                        <span class="font-medium">MK 1,500,000.00</span>
                                    </div>
                                    <div class="payslip-row">
                                        <span>Housing Allowance</span>
                                        <span class="font-medium">MK 200,000.00</span>
                                    </div>
                                    <div class="payslip-row">
                                        <span>Transport Allowance</span>
                                        <span class="font-medium">MK 150,000.00</span>
                                    </div>
                                    <div class="payslip-row">
                                        <span>Medical Allowance</span>
                                        <span class="font-medium">MK 50,000.00</span>
                                    </div>
                                    <div class="payslip-row">
                                        <span>Overtime</span>
                                        <span class="font-medium">MK 125,000.00</span>
                                    </div>
                                    <div class="payslip-row total">
                                        <span>Total Earnings</span>
                                        <span class="font-bold text-green-700">MK 2,025,000.00</span>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Deductions -->
                            <div class="deductions-section">
                                <h3 class="font-bold text-red-700 mb-3">Deductions</h3>
                                <div class="space-y-2">
                                    <div class="payslip-row">
                                        <span>PAYE Tax</span>
                                        <span class="font-medium">MK 425,000.00</span>
                                    </div>
                                    <div class="payslip-row">
                                        <span>Pension (5%)</span>
                                        <span class="font-medium">MK 100,000.00</span>
                                    </div>
                                    <div class="payslip-row">
                                        <span>Loan Deduction</span>
                                        <span class="font-medium">MK 0.00</span>
                                    </div>
                                    <div class="payslip-row">
                                        <span>Other Deductions</span>
                                        <span class="font-medium">MK 0.00</span>
                                    </div>
                                    <div class="payslip-row total">
                                        <span>Total Deductions</span>
                                        <span class="font-bold text-red-700">MK 525,000.00</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Net Pay Summary -->
                        <div class="summary-section">
                            <div class="flex justify-between items-center">
                                <div>
                                    <h3 class="font-bold text-blue-700 mb-1">Net Pay Summary</h3>
                                    <p class="text-sm text-gray-600">Amount payable to employee</p>
                                </div>
                                <div class="text-right">
                                    <div class="text-2xl font-bold text-blue-700">MK 1,500,000.00</div>
                                    <p class="text-sm text-gray-600">In words: One Million Five Hundred Thousand Kwacha Only</p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Footer -->
                        <div class="mt-8 pt-6 border-t border-gray-200 text-center text-sm text-gray-500">
                            <p>This is a computer-generated payslip. No signature required.</p>
                            <p>For inquiries, contact the HR Department at hr@mwambo.org</p>
                            <p class="mt-2 text-xs">Generated on: <?= date('F j, Y H:i:s') ?></p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Batch Actions -->
            <div>
                <div class="dashboard-card p-6 mb-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4">Batch Actions</h3>
                    <div class="space-y-3">
                        <button onclick="generateAllPDFs()" 
                                class="w-full py-3 bg-gradient-to-r from-red-500 to-pink-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                            <i class="fas fa-file-pdf mr-2"></i> Generate All PDFs
                        </button>
                        
                        <button onclick="emailAllEmployees()" 
                                class="w-full py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                            <i class="fas fa-paper-plane mr-2"></i> Email All Employees
                        </button>
                        
                        <button onclick="printAllPayslips()" 
                                class="w-full py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                            <i class="fas fa-print mr-2"></i> Print All Payslips
                        </button>
                        
                        <button onclick="exportToExcel()" 
                                class="w-full py-3 bg-gradient-to-r from-purple-500 to-pink-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                            <i class="fas fa-file-excel mr-2"></i> Export to Excel
                        </button>
                    </div>
                </div>
                
                <!-- Status Summary -->
                <div class="dashboard-card p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4">Distribution Status</h3>
                    <div class="space-y-3">
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Total Employees</span>
                            <span class="font-medium">156</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">PDFs Generated</span>
                            <span class="font-medium text-green-600">156</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Emails Sent</span>
                            <span class="font-medium text-blue-600">152</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Pending</span>
                            <span class="font-medium text-yellow-600">4</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Failed</span>
                            <span class="font-medium text-red-600">0</span>
                        </div>
                        
                        <div class="pt-4 border-t border-gray-200">
                            <button onclick="viewDistributionReport()" 
                                    class="w-full py-2 text-center text-blue-600 hover:text-blue-800 font-medium">
                                <i class="fas fa-chart-bar mr-2"></i> View Distribution Report
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Quick Templates -->
        <div class="dashboard-card p-6">
            <h3 class="text-lg font-bold text-gray-800 mb-4">Payslip Templates</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="border border-gray-200 rounded-lg p-4 text-center hover:border-blue-500 hover:bg-blue-50 cursor-pointer transition-all duration-300"
                     onclick="selectTemplate('standard')">
                    <i class="fas fa-file-alt text-3xl text-blue-500 mb-2"></i>
                    <h4 class="font-medium text-gray-800">Standard Template</h4>
                    <p class="text-sm text-gray-600">Professional layout</p>
                </div>
                
                <div class="border border-gray-200 rounded-lg p-4 text-center hover:border-green-500 hover:bg-green-50 cursor-pointer transition-all duration-300"
                     onclick="selectTemplate('detailed')">
                    <i class="fas fa-file-invoice text-3xl text-green-500 mb-2"></i>
                    <h4 class="font-medium text-gray-800">Detailed Template</h4>
                    <p class="text-sm text-gray-600">With breakdown</p>
                </div>
                
                <div class="border border-gray-200 rounded-lg p-4 text-center hover:border-purple-500 hover:bg-purple-50 cursor-pointer transition-all duration-300"
                     onclick="selectTemplate('compact')">
                    <i class="fas fa-receipt text-3xl text-purple-500 mb-2"></i>
                    <h4 class="font-medium text-gray-800">Compact Template</h4>
                    <p class="text-sm text-gray-600">For printing</p>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Preview payslip
        function previewPayslip() {
            const period = document.getElementById('payrollPeriod').value;
            alert(`Previewing payslip for period: ${period}`);
            // In real implementation, fetch and display payslip
        }
        
        // Generate all payslips
        function generateAll() {
            const format = document.getElementById('format').value;
            const action = document.getElementById('action').value;
            
            if (confirm(`Generate all payslips in ${format.toUpperCase()} format and ${action}?`)) {
                alert(`Generating all payslips...`);
                // In real implementation, generate payslips
            }
        }
        
        // Individual actions
        function printPayslip() {
            const printContent = document.getElementById('payslipContent').innerHTML;
            const originalContent = document.body.innerHTML;
            
            document.body.innerHTML = printContent;
            window.print();
            document.body.innerHTML = originalContent;
            location.reload();
        }
        
        function downloadPayslip() {
            alert('Downloading payslip as PDF...');
            // In real implementation, generate and download PDF
        }
        
        function emailPayslip() {
            const email = prompt('Enter employee email address:');
            if (email) {
                alert(`Sending payslip to ${email}...`);
                // In real implementation, send email with payslip
            }
        }
        
        // Batch actions
        function generateAllPDFs() {
            if (confirm('Generate PDF payslips for all 156 employees?')) {
                alert('Generating all PDF payslips... This may take a few minutes.');
                // In real implementation, generate batch PDFs
            }
        }
        
        function emailAllEmployees() {
            if (confirm('Email payslips to all 156 employees?')) {
                alert('Sending emails to all employees...');
                // In real implementation, send batch emails
            }
        }
        
        function printAllPayslips() {
            if (confirm('Print payslips for all employees?')) {
                alert('Preparing print job for all payslips...');
                // In real implementation, prepare batch print
            }
        }
        
        function exportToExcel() {
            alert('Exporting payroll data to Excel...');
            // In real implementation, export to Excel
        }
        
        function viewDistributionReport() {
            alert('Opening distribution report...');
            // In real implementation, show distribution report
        }
        
        // Template selection
        function selectTemplate(template) {
            alert(`Selected ${template} template`);
            // In real implementation, apply template styling
        }
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-generate preview
            previewPayslip();
        });
    </script>
    
</body>
</html>