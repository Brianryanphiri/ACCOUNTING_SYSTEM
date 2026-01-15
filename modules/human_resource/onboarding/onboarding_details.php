<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

// Get onboarding ID from URL
$onboarding_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$page_title = "Onboarding Details - HR Workflow";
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
        /* Same styles as onboarding.php - include here or link to external CSS */
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }
        
        /* Include all the same styles from onboarding.php */
        .container {
            position: relative;
            z-index: 1;
        }
        
        .dashboard-card {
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
        
        .dashboard-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }
        
        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-in-progress { background: linear-gradient(135deg, #3b82f6 0%, #60a5fa 100%); color: white; }
        .status-completed { background: linear-gradient(135deg, #10b981 0%, #34d399 100%); color: white; }
        
        .progress-container {
            height: 12px;
            background: #e5e7eb;
            border-radius: 6px;
            overflow: hidden;
        }
        
        .progress-bar {
            height: 100%;
            border-radius: 6px;
            transition: width 0.5s ease;
        }
        
        .progress-success { background: linear-gradient(90deg, #10b981 0%, #34d399 100%); }
        .progress-info { background: linear-gradient(90deg, #3b82f6 0%, #60a5fa 100%); }
        
        .timeline {
            position: relative;
            padding-left: 30px;
        }
        
        .timeline::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 3px;
            background: linear-gradient(to bottom, #667eea, #764ba2);
            border-radius: 2px;
        }
        
        .timeline-item {
            position: relative;
            margin-bottom: 25px;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -33px;
            top: 5px;
            width: 15px;
            height: 15px;
            border-radius: 50%;
            background: #667eea;
            border: 3px solid white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.2);
        }
        
        .timeline-item.completed::before {
            background: #10b981;
        }
        
        .timeline-item.in-progress::before {
            background: #3b82f6;
        }
    </style>
</head>
<body class="py-8">
    
    <div class="floating-icons">
        <i class="floating-icon fas fa-user-clock"></i>
        <i class="floating-icon fas fa-tasks"></i>
        <i class="floating-icon fas fa-file-contract"></i>
    </div>
    
    <div class="container mx-auto px-4 max-w-6xl">
        
        <!-- Header with Breadcrumb -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <nav class="flex items-center text-sm text-gray-600 mb-2">
                    <a href="../human_resource.php" class="hover:text-blue-600">HR</a>
                    <i class="fas fa-chevron-right mx-2"></i>
                    <a href="onboarding.php" class="hover:text-blue-600">Onboarding</a>
                    <i class="fas fa-chevron-right mx-2"></i>
                    <span class="text-gray-800 font-medium">Onboarding Details</span>
                </nav>
                <h1 class="text-3xl font-bold text-gray-800">
                    <i class="fas fa-user-circle text-blue-600 mr-3"></i>John Doe - Onboarding Details
                </h1>
            </div>
            <div class="flex space-x-3">
                <a href="onboarding.php" 
                   class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 flex items-center">
                    <i class="fas fa-arrow-left mr-2"></i> Back
                </a>
                <button onclick="printOnboardingDetails()" 
                        class="px-5 py-2.5 bg-blue-50 text-blue-700 rounded-xl hover:bg-blue-100 flex items-center">
                    <i class="fas fa-print mr-2"></i> Print
                </button>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            
            <!-- Left Column: Employee Info & Progress -->
            <div class="lg:col-span-2 space-y-8">
                
                <!-- Employee Information Card -->
                <div class="dashboard-card p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div class="w-20 h-20 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white text-2xl font-bold mr-4">
                                JD
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">John Doe</h2>
                                <div class="flex items-center text-gray-600 mt-1">
                                    <i class="fas fa-briefcase mr-2"></i>
                                    <span>Software Developer</span>
                                    <i class="fas fa-building mx-2"></i>
                                    <span>IT Department</span>
                                </div>
                                <div class="flex items-center text-gray-600 mt-1">
                                    <i class="fas fa-calendar mr-2"></i>
                                    <span>Start Date: Jan 15, 2026</span>
                                </div>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="status-badge status-in-progress mb-2">In Progress</div>
                            <div class="text-sm text-gray-500">Employee ID: EMP-001</div>
                        </div>
                    </div>
                    
                    <!-- Progress Section -->
                    <div class="mt-6">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold text-gray-800">Onboarding Progress</h3>
                            <span class="text-xl font-bold text-blue-600">60%</span>
                        </div>
                        <div class="progress-container mb-2">
                            <div class="progress-bar progress-info" style="width: 60%"></div>
                        </div>
                        <div class="flex justify-between text-sm text-gray-600">
                            <span>6 of 10 tasks completed</span>
                            <span>Est. completion: Jan 22, 2026</span>
                        </div>
                    </div>
                </div>
                
                <!-- Tasks Timeline -->
                <div class="dashboard-card p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-100 to-green-300 text-green-700 flex items-center justify-center mr-3">
                                <i class="fas fa-tasks"></i>
                            </div>
                            <div>
                                <h2 class="text-xl font-bold text-gray-800">Onboarding Tasks</h2>
                                <p class="text-gray-600">Complete all tasks to finish onboarding</p>
                            </div>
                        </div>
                        <button onclick="manageAllTasks()" class="px-4 py-2 bg-green-50 text-green-700 rounded-lg hover:bg-green-100">
                            Manage Tasks
                        </button>
                    </div>
                    
                    <div class="timeline">
                        <!-- Completed Tasks -->
                        <div class="timeline-item completed">
                            <div class="bg-white border border-green-200 rounded-xl p-4">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center">
                                        <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                            <i class="fas fa-check text-green-600"></i>
                                        </div>
                                        <div>
                                            <h4 class="font-semibold text-gray-800">Employment Contract Signed</h4>
                                            <p class="text-sm text-gray-600 mt-1">Digital contract signed and archived</p>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <span class="text-sm text-green-600 font-medium">Completed</span>
                                        <div class="text-xs text-gray-500">Jan 15, 2026</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="timeline-item completed">
                            <div class="bg-white border border-green-200 rounded-xl p-4">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center">
                                        <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                            <i class="fas fa-check text-green-600"></i>
                                        </div>
                                        <div>
                                            <h4 class="font-semibold text-gray-800">Background Check Complete</h4>
                                            <p class="text-sm text-gray-600 mt-1">All verifications passed</p>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <span class="text-sm text-green-600 font-medium">Completed</span>
                                        <div class="text-xs text-gray-500">Jan 15, 2026</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- In Progress Tasks -->
                        <div class="timeline-item in-progress">
                            <div class="bg-white border border-blue-200 rounded-xl p-4">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center">
                                        <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                                            <i class="fas fa-sync-alt text-blue-600"></i>
                                        </div>
                                        <div>
                                            <h4 class="font-semibold text-gray-800">IT Setup & Equipment</h4>
                                            <p class="text-sm text-gray-600 mt-1">Computer, email, and access setup</p>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <span class="text-sm text-blue-600 font-medium">In Progress</span>
                                        <div class="text-xs text-gray-500">Due: Jan 17, 2026</div>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <div class="progress-container">
                                        <div class="progress-bar progress-info" style="width: 75%"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Pending Tasks -->
                        <div class="timeline-item">
                            <div class="bg-white border border-gray-200 rounded-xl p-4">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center">
                                        <div class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center mr-3">
                                            <i class="fas fa-clock text-gray-600"></i>
                                        </div>
                                        <div>
                                            <h4 class="font-semibold text-gray-800">Benefits Enrollment</h4>
                                            <p class="text-sm text-gray-600 mt-1">Health insurance and retirement plans</p>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <span class="text-sm text-gray-600 font-medium">Pending</span>
                                        <div class="text-xs text-gray-500">Due: Jan 18, 2026</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Right Column: Actions & Information -->
            <div class="space-y-8">
                
                <!-- Quick Actions -->
                <div class="dashboard-card p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4">Quick Actions</h3>
                    <div class="space-y-3">
                        <button onclick="sendWelcomeEmail()" 
                                class="w-full flex items-center p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition">
                            <i class="fas fa-envelope text-blue-600 mr-3"></i>
                            <span>Send Welcome Email</span>
                        </button>
                        
                        <button onclick="scheduleMeeting()" 
                                class="w-full flex items-center p-3 bg-green-50 hover:bg-green-100 rounded-lg transition">
                            <i class="fas fa-calendar-plus text-green-600 mr-3"></i>
                            <span>Schedule 1:1 Meeting</span>
                        </button>
                        
                        <button onclick="updateProgress()" 
                                class="w-full flex items-center p-3 bg-purple-50 hover:bg-purple-100 rounded-lg transition">
                            <i class="fas fa-chart-line text-purple-600 mr-3"></i>
                            <span>Update Progress</span>
                        </button>
                        
                        <button onclick="addNote()" 
                                class="w-full flex items-center p-3 bg-orange-50 hover:bg-orange-100 rounded-lg transition">
                            <i class="fas fa-sticky-note text-orange-600 mr-3"></i>
                            <span>Add Note</span>
                        </button>
                    </div>
                </div>
                
                <!-- Key Information -->
                <div class="dashboard-card p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4">Key Information</h3>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm text-gray-600">Onboarding Template</label>
                            <p class="font-medium">Full-time Employee</p>
                        </div>
                        
                        <div>
                            <label class="block text-sm text-gray-600">Assigned To</label>
                            <div class="flex items-center mt-1">
                                <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center mr-2">
                                    <i class="fas fa-user text-blue-600 text-sm"></i>
                                </div>
                                <span>Sarah Smith (HR Manager)</span>
                            </div>
                        </div>
                        
                        <div>
                            <label class="block text-sm text-gray-600">Created On</label>
                            <p class="font-medium">Jan 10, 2026</p>
                        </div>
                        
                        <div>
                            <label class="block text-sm text-gray-600">Last Updated</label>
                            <p class="font-medium">Jan 15, 2026 - 2:30 PM</p>
                        </div>
                    </div>
                </div>
                
                <!-- Documents -->
                <div class="dashboard-card p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-bold text-gray-800">Documents</h3>
                        <button onclick="uploadDocument()" class="text-sm text-blue-600 hover:text-blue-800">
                            <i class="fas fa-plus mr-1"></i> Add
                        </button>
                    </div>
                    <div class="space-y-3">
                        <div class="flex items-center p-3 bg-gray-50 rounded-lg">
                            <i class="fas fa-file-contract text-blue-600 mr-3"></i>
                            <div class="flex-1">
                                <p class="font-medium">Employment Contract</p>
                                <p class="text-sm text-gray-600">Signed: Jan 15, 2026</p>
                            </div>
                            <button class="text-gray-400 hover:text-gray-600">
                                <i class="fas fa-download"></i>
                            </button>
                        </div>
                        
                        <div class="flex items-center p-3 bg-gray-50 rounded-lg">
                            <i class="fas fa-id-card text-green-600 mr-3"></i>
                            <div class="flex-1">
                                <p class="font-medium">ID Verification</p>
                                <p class="text-sm text-gray-600">Verified: Jan 15, 2026</p>
                            </div>
                            <button class="text-gray-400 hover:text-gray-600">
                                <i class="fas fa-download"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function printOnboardingDetails() {
            window.print();
        }
        
        function manageAllTasks() {
            window.location.href = 'onboarding_tasks.php?id=<?= $onboarding_id ?>';
        }
        
        function sendWelcomeEmail() {
            alert('Welcome email sent successfully!');
        }
        
        function scheduleMeeting() {
            alert('Opening meeting scheduler...');
        }
        
        function updateProgress() {
            alert('Opening progress update form...');
        }
        
        function addNote() {
            const note = prompt('Enter your note:');
            if (note) {
                alert('Note added successfully!');
            }
        }
        
        function uploadDocument() {
            alert('Opening document upload form...');
        }
    </script>

</body>
</html>