<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Approve Payroll - AccuFlow";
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
        
        .approval-card {
            border-left: 5px solid #f59e0b;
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
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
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
        
        .validation-item {
            display: flex;
            align-items: center;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 8px;
            transition: all 0.3s ease;
        }
        
        .validation-item:hover {
            background: #f9fafb;
            transform: translateX(5px);
        }
        
        .validation-success {
            border-left: 4px solid #22c55e;
            background: #f0fdf4;
        }
        
        .validation-warning {
            border-left: 4px solid #f59e0b;
            background: #fffbeb;
        }
        
        .validation-error {
            border-left: 4px solid #ef4444;
            background: #fef2f2;
        }
        
        .approval-status {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-approved { background: #d1fae5; color: #065f46; }
        .status-rejected { background: #fee2e2; color: #991b1b; }
        
        .comment-box {
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            padding: 15px;
            transition: all 0.3s ease;
        }
        
        .comment-box:focus-within {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
    </style>
</head>
<body class="py-8">
    
    <div class="floating-icons">
        <i class="floating-icon fas fa-check-circle" style="top: 10%; left: 5%; color: #22c55e;"></i>
        <i class="floating-icon fas fa-clipboard-check" style="top: 20%; right: 10%; color: #f59e0b;"></i>
        <i class="floating-icon fas fa-user-shield" style="bottom: 30%; left: 15%; color: #3b82f6;"></i>
    </div>
    
    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Progress Steps -->
        <div class="mb-10">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center space-x-8">
                    <div class="step-indicator completed">1</div>
                    <div class="step-indicator completed">2</div>
                    <div class="step-indicator active">3</div>
                    <div class="step-indicator">4</div>
                </div>
                <div class="w-2/3 bg-gray-200 rounded-full h-3">
                    <div class="progress-bar w-3/4"></div>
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
                    <i class="fas fa-clipboard-check text-yellow-600 mr-3"></i>Approve Payroll
                </h1>
                <p class="text-gray-600">Step 3: Review, validate, and approve payroll for processing</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="process_payroll.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Processing
                </a>
                <div class="text-right">
                    <p class="text-sm text-gray-500">Payroll Period: <span class="font-semibold">January 2026</span></p>
                    <p class="text-xs text-yellow-600"><i class="fas fa-clock mr-1"></i> Awaiting Approval</p>
                </div>
            </div>
        </div>
        
        <!-- Validation Summary -->
        <div class="dashboard-card approval-card p-6 mb-8">
            <div class="flex items-center justify-between mb-6">
                <h2 class="text-xl font-bold text-gray-800">Payroll Validation Summary</h2>
                <button onclick="runValidation()" 
                        class="px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-all duration-300">
                    <i class="fas fa-sync-alt mr-2"></i> Re-run Validation
                </button>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                <div class="text-center">
                    <div class="text-4xl font-bold text-green-600 mb-2">12</div>
                    <p class="text-sm text-gray-600">Checks Passed</p>
                </div>
                <div class="text-center">
                    <div class="text-4xl font-bold text-yellow-600 mb-2">2</div>
                    <p class="text-sm text-gray-600">Warnings</p>
                </div>
                <div class="text-center">
                    <div class="text-4xl font-bold text-red-600 mb-2">0</div>
                    <p class="text-sm text-gray-600">Errors Found</p>
                </div>
            </div>
            
            <!-- Validation Details -->
            <div class="space-y-3">
                <div class="validation-item validation-success">
                    <i class="fas fa-check-circle text-green-500 mr-3 text-lg"></i>
                    <div class="flex-1">
                        <p class="font-medium text-gray-800">Total payroll amount matches employee data</p>
                        <p class="text-sm text-gray-600">MK 18,450,000 verified</p>
                    </div>
                </div>
                
                <div class="validation-item validation-success">
                    <i class="fas fa-check-circle text-green-500 mr-3 text-lg"></i>
                    <div class="flex-1">
                        <p class="font-medium text-gray-800">All employees have valid bank accounts</p>
                        <p class="text-sm text-gray-600">156/156 accounts verified</p>
                    </div>
                </div>
                
                <div class="validation-item validation-success">
                    <i class="fas fa-check-circle text-green-500 mr-3 text-lg"></i>
                    <div class="flex-1">
                        <p class="font-medium text-gray-800">Tax calculations verified</p>
                        <p class="text-sm text-gray-600">PAYE calculations accurate</p>
                    </div>
                </div>
                
                <div class="validation-item validation-warning">
                    <i class="fas fa-exclamation-triangle text-yellow-500 mr-3 text-lg"></i>
                    <div class="flex-1">
                        <p class="font-medium text-gray-800">3 employees have zero overtime</p>
                        <p class="text-sm text-gray-600">Check if this is expected</p>
                    </div>
                    <button class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                        Review
                    </button>
                </div>
                
                <div class="validation-item validation-warning">
                    <i class="fas fa-exclamation-triangle text-yellow-500 mr-3 text-lg"></i>
                    <div class="flex-1">
                        <p class="font-medium text-gray-800">Pay date is on a weekend</p>
                        <p class="text-sm text-gray-600">Consider moving to Friday</p>
                    </div>
                    <button class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                        Adjust
                    </button>
                </div>
                
                <div class="validation-item validation-success">
                    <i class="fas fa-check-circle text-green-500 mr-3 text-lg"></i>
                    <div class="flex-1">
                        <p class="font-medium text-gray-800">Sufficient funds available</p>
                        <p class="text-sm text-gray-600">Bank balance: MK 25,000,000</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Payroll Summary -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
            <!-- Financial Summary -->
            <div class="dashboard-card p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Financial Summary</h3>
                <div class="space-y-4">
                    <div class="flex justify-between items-center">
                        <span class="text-gray-600">Total Gross Pay</span>
                        <span class="font-bold text-green-600">MK 24,850,000</span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-gray-600">Total Deductions</span>
                        <span class="font-bold text-red-600">MK 6,400,000</span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-gray-600">Total Net Pay</span>
                        <span class="font-bold text-blue-600">MK 18,450,000</span>
                    </div>
                    <div class="border-t border-gray-200 pt-4">
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Average per Employee</span>
                            <span class="font-bold text-purple-600">MK 118,269</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Approval Workflow -->
            <div class="dashboard-card p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Approval Workflow</h3>
                <div class="space-y-4">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                <i class="fas fa-user text-green-600"></i>
                            </div>
                            <div>
                                <p class="font-medium text-gray-800">Finance Manager</p>
                                <p class="text-sm text-gray-600">John Doe</p>
                            </div>
                        </div>
                        <span class="approval-status status-approved">Approved</span>
                    </div>
                    
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <div class="w-10 h-10 rounded-full bg-yellow-100 flex items-center justify-center mr-3">
                                <i class="fas fa-user-tie text-yellow-600"></i>
                            </div>
                            <div>
                                <p class="font-medium text-gray-800">HR Director</p>
                                <p class="text-sm text-gray-600">Sarah Smith</p>
                            </div>
                        </div>
                        <span class="approval-status status-pending">Pending</span>
                    </div>
                    
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <div class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center mr-3">
                                <i class="fas fa-user-md text-gray-600"></i>
                            </div>
                            <div>
                                <p class="font-medium text-gray-800">Managing Director</p>
                                <p class="text-sm text-gray-600">Michael Johnson</p>
                            </div>
                        </div>
                        <span class="approval-status status-pending">Pending</span>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div class="dashboard-card p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Approval Actions</h3>
                <div class="space-y-3">
                    <button onclick="approvePayroll()" 
                            class="w-full py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                        <i class="fas fa-check-circle mr-2"></i> Approve Payroll
                    </button>
                    
                    <button onclick="requestChanges()" 
                            class="w-full py-3 bg-gradient-to-r from-yellow-500 to-orange-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                        <i class="fas fa-edit mr-2"></i> Request Changes
                    </button>
                    
                    <button onclick="rejectPayroll()" 
                            class="w-full py-3 bg-gradient-to-r from-red-500 to-pink-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                        <i class="fas fa-times-circle mr-2"></i> Reject Payroll
                    </button>
                    
                    <button onclick="delegateApproval()" 
                            class="w-full py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                        <i class="fas fa-user-friends mr-2"></i> Delegate Approval
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Comments Section -->
        <div class="dashboard-card p-6 mb-8">
            <h3 class="text-lg font-bold text-gray-800 mb-4">Approval Comments</h3>
            
            <!-- Add Comment -->
            <div class="mb-6">
                <div class="comment-box">
                    <textarea id="approvalComment" 
                              class="w-full border-0 focus:ring-0 resize-none"
                              rows="3"
                              placeholder="Add your comments or notes about this payroll..."></textarea>
                    <div class="flex justify-between items-center mt-3">
                        <div class="text-sm text-gray-500">
                            <i class="fas fa-info-circle mr-1"></i> Comments will be saved with approval
                        </div>
                        <button onclick="addComment()" 
                                class="px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-all duration-300">
                            Add Comment
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Previous Comments -->
            <div class="space-y-4">
                <div class="flex items-start">
                    <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mr-3 mt-1">
                        <i class="fas fa-user text-green-600"></i>
                    </div>
                    <div class="flex-1">
                        <div class="flex justify-between items-center mb-1">
                            <span class="font-medium text-gray-800">John Doe</span>
                            <span class="text-sm text-gray-500">2 hours ago</span>
                        </div>
                        <p class="text-gray-700 bg-gray-50 p-3 rounded-lg">
                            All calculations verified. Tax computations are accurate. Ready for final approval.
                        </p>
                    </div>
                </div>
                
                <div class="flex items-start">
                    <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center mr-3 mt-1">
                        <i class="fas fa-user-check text-blue-600"></i>
                    </div>
                    <div class="flex-1">
                        <div class="flex justify-between items-center mb-1">
                            <span class="font-medium text-gray-800">System Auto-check</span>
                            <span class="text-sm text-gray-500">4 hours ago</span>
                        </div>
                        <p class="text-gray-700 bg-blue-50 p-3 rounded-lg">
                            Payroll validation completed. 12 checks passed, 2 warnings, 0 errors.
                        </p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Final Action -->
        <div class="dashboard-card p-6">
            <div class="flex justify-between items-center">
                <div>
                    <h3 class="text-lg font-bold text-gray-800">Ready for Final Approval</h3>
                    <p class="text-sm text-gray-600">All validations passed. Proceed to finalize payroll.</p>
                </div>
                <div class="flex space-x-4">
                    <button onclick="saveAsDraft()"
                            class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium">
                        <i class="fas fa-save mr-2"></i> Save as Draft
                    </button>
                    <button onclick="finalizePayroll()"
                            class="px-8 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium shadow-lg hover:shadow-xl">
                        <i class="fas fa-check-double mr-2"></i> Finalize Approval
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Run validation checks
        function runValidation() {
            alert('Running payroll validation checks...');
            // In real implementation, call validation API
        }
        
        // Approval actions
        function approvePayroll() {
            if (confirm('Approve this payroll run? This will lock the payroll for processing.')) {
                const comment = document.getElementById('approvalComment').value;
                alert('Payroll approved successfully!');
                // In real implementation, submit approval to server
            }
        }
        
        function requestChanges() {
            const changes = prompt('What changes are required?');
            if (changes) {
                alert('Change request submitted: ' + changes);
                // In real implementation, submit change request
            }
        }
        
        function rejectPayroll() {
            const reason = prompt('Please provide reason for rejection:');
            if (reason) {
                if (confirm(`Reject payroll with reason: "${reason}"?`)) {
                    alert('Payroll rejected.');
                    // In real implementation, submit rejection
                }
            }
        }
        
        function delegateApproval() {
            const delegateTo = prompt('Delegate approval to (username):');
            if (delegateTo) {
                alert(`Approval delegated to ${delegateTo}`);
                // In real implementation, delegate approval
            }
        }
        
        // Add comment
        function addComment() {
            const comment = document.getElementById('approvalComment').value;
            if (comment.trim()) {
                alert('Comment added: ' + comment);
                document.getElementById('approvalComment').value = '';
                // In real implementation, save comment to server
            } else {
                alert('Please enter a comment.');
            }
        }
        
        // Save as draft
        function saveAsDraft() {
            if (confirm('Save payroll approval as draft?')) {
                alert('Payroll approval saved as draft.');
                // In real implementation, save draft state
            }
        }
        
        // Finalize payroll
        function finalizePayroll() {
            if (confirm('Finalize payroll approval? This will initiate payment processing.')) {
                const comment = document.getElementById('approvalComment').value;
                alert('Payroll finalized! Proceeding to payment processing.');
                // In real implementation, finalize approval
            }
        }
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-run validation on load
            runValidation();
        });
    </script>
    
</body>
</html>