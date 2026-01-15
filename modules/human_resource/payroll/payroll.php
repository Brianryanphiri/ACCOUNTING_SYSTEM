<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Payroll Management - AccuFlow";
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
        
        /* Payroll-themed background pattern */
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
        
        /* Floating icons */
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
        
        .floating-icon:nth-child(1) { top: 5%; left: 8%; animation-delay: 0s; color: #22c55e; font-size: 3rem; }
        .floating-icon:nth-child(2) { top: 15%; right: 12%; animation-delay: -3s; color: #0ea5e9; font-size: 2.8rem; }
        .floating-icon:nth-child(3) { bottom: 25%; left: 10%; animation-delay: -5s; color: #f59e0b; font-size: 3.2rem; }
        .floating-icon:nth-child(4) { top: 35%; right: 15%; animation-delay: -7s; color: #ef4444; font-size: 2.6rem; }
        .floating-icon:nth-child(5) { bottom: 15%; right: 8%; animation-delay: -9s; color: #8b5cf6; font-size: 3rem; }
        .floating-icon:nth-child(6) { top: 55%; left: 15%; animation-delay: -11s; color: #ec4899; font-size: 2.7rem; }
        
        @keyframes float {
            0% { transform: translateY(0px) rotate(0deg) scale(1); }
            25% { transform: translateY(-25px) rotate(90deg) scale(1.05); }
            50% { transform: translateY(0px) rotate(180deg) scale(1); }
            75% { transform: translateY(25px) rotate(270deg) scale(1.05); }
            100% { transform: translateY(0px) rotate(360deg) scale(1); }
        }
        
        /* Card styling */
        .dashboard-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
        }
        
        .stat-card {
            border-left: 5px solid transparent;
            padding: 25px;
        }
        
        .stat-card.green { border-left-color: #22c55e; }
        .stat-card.blue { border-left-color: #0ea5e9; }
        .stat-card.orange { border-left-color: #f59e0b; }
        .stat-card.purple { border-left-color: #8b5cf6; }
        
        /* Process steps */
        .process-step {
            width: 50px;
            height: 50px;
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
        
        .process-step.active {
            background: linear-gradient(135deg, #22c55e 0%, #10b981 100%);
            color: white;
            transform: scale(1.15);
            box-shadow: 0 8px 20px rgba(34, 197, 94, 0.4);
        }
        
        /* Action buttons */
        .action-btn {
            transition: all 0.3s ease;
            border-radius: 12px;
            padding: 15px 25px;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .action-btn:hover {
            transform: translateY(-3px);
        }
        
        /* Status badges */
        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-draft { background: #f3f4f6; color: #6b7280; }
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-approved { background: #d1fae5; color: #065f46; }
        .status-paid { background: #dbeafe; color: #1e40af; }
        .status-failed { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body class="py-8">
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-money-check-alt" title="Payroll"></i>
        <i class="floating-icon fas fa-calculator" title="Calculation"></i>
        <i class="floating-icon fas fa-file-invoice-dollar" title="Payslip"></i>
        <i class="floating-icon fas fa-bank" title="Bank"></i>
        <i class="floating-icon fas fa-users" title="Employees"></i>
        <i class="floating-icon fas fa-chart-bar" title="Reports"></i>
    </div>
    
    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-money-check-alt text-green-600 mr-3"></i>Payroll Management
                </h1>
                <p class="text-gray-600">Process employee salaries, generate payslips, and manage payments</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="../human_resource.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to HR
                </a>
                <div class="text-right">
                    <p class="text-sm text-gray-500">Payroll Period: <span class="font-semibold">Jan 2026</span></p>
                    <p class="text-xs text-green-600"><i class="fas fa-clock mr-1"></i> Next payroll: Jan 31, 2026</p>
                </div>
            </div>
        </div>
        
        <!-- Payroll Process Steps -->
        <div class="dashboard-card p-6 mb-8">
            <h2 class="text-xl font-bold text-gray-800 mb-6">Payroll Process Flow</h2>
            <div class="flex items-center justify-between">
                <div class="text-center">
                    <div class="process-step active mx-auto mb-3">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <p class="font-medium text-green-600">Period Setup</p>
                    <p class="text-xs text-gray-500">Select dates</p>
                </div>
                <div class="h-1 w-20 bg-green-200 rounded-full"></div>
                <div class="text-center">
                    <div class="process-step mx-auto mb-3">
                        <i class="fas fa-users"></i>
                    </div>
                    <p class="font-medium text-gray-600">Employees</p>
                    <p class="text-xs text-gray-500">Add/Review</p>
                </div>
                <div class="h-1 w-20 bg-gray-200 rounded-full"></div>
                <div class="text-center">
                    <div class="process-step mx-auto mb-3">
                        <i class="fas fa-calculator"></i>
                    </div>
                    <p class="font-medium text-gray-600">Calculate</p>
                    <p class="text-xs text-gray-500">Compute salaries</p>
                </div>
                <div class="h-1 w-20 bg-gray-200 rounded-full"></div>
                <div class="text-center">
                    <div class="process-step mx-auto mb-3">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <p class="font-medium text-gray-600">Approve</p>
                    <p class="text-xs text-gray-500">Review & Approve</p>
                </div>
                <div class="h-1 w-20 bg-gray-200 rounded-full"></div>
                <div class="text-center">
                    <div class="process-step mx-auto mb-3">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <p class="font-medium text-gray-600">Pay</p>
                    <p class="text-xs text-gray-500">Process payments</p>
                </div>
            </div>
        </div>
        
        <!-- Quick Stats -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="dashboard-card stat-card green">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Total Payroll</p>
                        <p class="text-2xl font-bold text-gray-800">MK 18,450,000</p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center">
                        <i class="fas fa-money-bill-wave text-green-600 text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-green-600 mt-2"><i class="fas fa-arrow-up mr-1"></i> 12.5% from last month</p>
            </div>
            
            <div class="dashboard-card stat-card blue">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Employees</p>
                        <p class="text-2xl font-bold text-gray-800">156</p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center">
                        <i class="fas fa-users text-blue-600 text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-blue-600 mt-2"><i class="fas fa-plus mr-1"></i> 5 new employees</p>
            </div>
            
            <div class="dashboard-card stat-card orange">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Pending Approval</p>
                        <p class="text-2xl font-bold text-gray-800">23</p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-orange-100 flex items-center justify-center">
                        <i class="fas fa-clock text-orange-600 text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-orange-600 mt-2"><i class="fas fa-exclamation-circle mr-1"></i> Requires attention</p>
            </div>
            
            <div class="dashboard-card stat-card purple">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Avg. Net Pay</p>
                        <p class="text-2xl font-bold text-gray-800">MK 118,269</p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-purple-100 flex items-center justify-center">
                        <i class="fas fa-chart-line text-purple-600 text-xl"></i>
                    </div>
                </div>
                <p class="text-xs text-purple-600 mt-2"><i class="fas fa-chart-bar mr-1"></i> Per employee</p>
            </div>
        </div>
        
        <!-- Action Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
            <!-- Start New Payroll -->
            <div class="dashboard-card p-6">
                <div class="flex items-center mb-6">
                    <div class="w-14 h-14 rounded-xl bg-gradient-to-br from-green-100 to-green-300 text-green-700 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-calendar-plus text-2xl"></i>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-gray-800">Start New Payroll</h3>
                        <p class="text-sm text-gray-600">Create payroll for new period</p>
                    </div>
                </div>
                <a href="generate_payroll.php"
                    class="block w-full py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium text-center shadow-lg hover:shadow-xl">
                    <i class="fas fa-plus mr-2"></i> Generate Payroll
                </a>
            </div>
            
            <!-- Manage Employees -->
            <div class="dashboard-card p-6">
                <div class="flex items-center mb-6">
                    <div class="w-14 h-14 rounded-xl bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-users-cog text-2xl"></i>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-gray-800">Employee Management</h3>
                        <p class="text-sm text-gray-600">Add/Edit employee payroll info</p>
                    </div>
                </div>
                <a href="../employees/employees.php"
                    class="block w-full py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium text-center shadow-lg hover:shadow-xl">
                    <i class="fas fa-user-edit mr-2"></i> Manage Employees
                </a>
            </div>
            
            <!-- View Reports -->
            <div class="dashboard-card p-6">
                <div class="flex items-center mb-6">
                    <div class="w-14 h-14 rounded-xl bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-chart-pie text-2xl"></i>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-gray-800">Payroll Reports</h3>
                        <p class="text-sm text-gray-600">Generate detailed reports</p>
                    </div>
                </div>
                <a href="payroll_history.php"
                    class="block w-full py-3 bg-gradient-to-r from-purple-500 to-pink-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium text-center shadow-lg hover:shadow-xl">
                    <i class="fas fa-file-alt mr-2"></i> View Reports
                </a>
            </div>
        </div>
        
        <!-- Recent Payroll Runs -->
        <div class="dashboard-card p-6 mb-8">
            <div class="flex items-center justify-between mb-6">
                <h2 class="text-xl font-bold text-gray-800">Recent Payroll Runs</h2>
                <a href="payroll_history.php" class="text-green-600 hover:text-green-800 font-medium text-sm">
                    View All <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b border-gray-200">
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Payroll Period</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Employees</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Total Amount</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Status</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Pay Date</th>
                            <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="border-b border-gray-100 hover:bg-gray-50">
                            <td class="py-4 px-4">
                                <div class="font-medium text-gray-800">January 2026</div>
                                <div class="text-xs text-gray-500">Jan 1 - Jan 31, 2026</div>
                            </td>
                            <td class="py-4 px-4">
                                <div class="font-medium text-gray-800">156</div>
                            </td>
                            <td class="py-4 px-4">
                                <div class="font-bold text-green-600">MK 18,450,000</div>
                            </td>
                            <td class="py-4 px-4">
                                <span class="status-badge status-paid">Paid</span>
                            </td>
                            <td class="py-4 px-4">
                                <div class="text-gray-800">Jan 31, 2026</div>
                            </td>
                            <td class="py-4 px-4">
                                <div class="flex space-x-2">
                                    <a href="payroll_details.php?id=1" class="text-blue-600 hover:text-blue-800" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="payroll_slip.php?period=2026-01" class="text-green-600 hover:text-green-800" title="Payslips">
                                        <i class="fas fa-file-invoice"></i>
                                    </a>
                                    <a href="#" class="text-purple-600 hover:text-purple-800" title="Export">
                                        <i class="fas fa-download"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        
                        <tr class="border-b border-gray-100 hover:bg-gray-50">
                            <td class="py-4 px-4">
                                <div class="font-medium text-gray-800">December 2025</div>
                                <div class="text-xs text-gray-500">Dec 1 - Dec 31, 2025</div>
                            </td>
                            <td class="py-4 px-4">
                                <div class="font-medium text-gray-800">152</div>
                            </td>
                            <td class="py-4 px-4">
                                <div class="font-bold text-green-600">MK 16,850,000</div>
                            </td>
                            <td class="py-4 px-4">
                                <span class="status-badge status-paid">Paid</span>
                            </td>
                            <td class="py-4 px-4">
                                <div class="text-gray-800">Dec 31, 2025</div>
                            </td>
                            <td class="py-4 px-4">
                                <div class="flex space-x-2">
                                    <a href="payroll_details.php?id=2" class="text-blue-600 hover:text-blue-800" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="payroll_slip.php?period=2025-12" class="text-green-600 hover:text-green-800" title="Payslips">
                                        <i class="fas fa-file-invoice"></i>
                                    </a>
                                    <a href="#" class="text-purple-600 hover:text-purple-800" title="Export">
                                        <i class="fas fa-download"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        
                        <tr class="border-b border-gray-100 hover:bg-gray-50">
                            <td class="py-4 px-4">
                                <div class="font-medium text-gray-800">November 2025</div>
                                <div class="text-xs text-gray-500">Nov 1 - Nov 30, 2025</div>
                            </td>
                            <td class="py-4 px-4">
                                <div class="font-medium text-gray-800">150</div>
                            </td>
                            <td class="py-4 px-4">
                                <div class="font-bold text-green-600">MK 16,250,000</div>
                            </td>
                            <td class="py-4 px-4">
                                <span class="status-badge status-paid">Paid</span>
                            </td>
                            <td class="py-4 px-4">
                                <div class="text-gray-800">Nov 30, 2025</div>
                            </td>
                            <td class="py-4 px-4">
                                <div class="flex space-x-2">
                                    <a href="payroll_details.php?id=3" class="text-blue-600 hover:text-blue-800" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="payroll_slip.php?period=2025-11" class="text-green-600 hover:text-green-800" title="Payslips">
                                        <i class="fas fa-file-invoice"></i>
                                    </a>
                                    <a href="#" class="text-purple-600 hover:text-purple-800" title="Export">
                                        <i class="fas fa-download"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="dashboard-card p-6">
            <h2 class="text-xl font-bold text-gray-800 mb-6">Quick Actions</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <a href="process_payroll.php" class="action-btn bg-gradient-to-r from-green-500 to-emerald-600 text-white shadow-lg hover:shadow-xl">
                    <i class="fas fa-calculator mr-3"></i> Process Payroll
                </a>
                <a href="approve_payroll.php" class="action-btn bg-gradient-to-r from-yellow-500 to-orange-600 text-white shadow-lg hover:shadow-xl">
                    <i class="fas fa-check-circle mr-3"></i> Approve Payroll
                </a>
                <a href="payroll_slip.php" class="action-btn bg-gradient-to-r from-blue-500 to-indigo-600 text-white shadow-lg hover:shadow-xl">
                    <i class="fas fa-file-invoice mr-3"></i> Generate Payslips
                </a>
                <a href="#" class="action-btn bg-gradient-to-r from-purple-500 to-pink-600 text-white shadow-lg hover:shadow-xl">
                    <i class="fas fa-download mr-3"></i> Export Reports
                </a>
            </div>
        </div>
    </div>
    
    <script>
        // Update live clock
        function updateClock() {
            const now = new Date();
            const options = { 
                weekday: 'long', 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            };
            document.getElementById('currentDateTime').textContent = now.toLocaleDateString('en-US', options);
        }
        
        // Update clock every second
        setInterval(updateClock, 1000);
        updateClock();
        
        // Auto-refresh payroll data (simulated)
        function refreshPayrollData() {
            fetch('../../../includes/functions.php?action=refresh_payroll_stats')
                .then(response => response.json())
                .then(data => {
                    if(data.success) {
                        console.log('Payroll data refreshed');
                    }
                })
                .catch(error => console.error('Error:', error));
        }
        
        // Refresh every 5 minutes
        setInterval(refreshPayrollData, 300000);
    </script>
    
</body>
</html>