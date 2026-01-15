<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Onboarding - HR Workflow";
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

        /* HR-themed background pattern */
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
            color: #667eea;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) { top: 5%; left: 8%; animation-delay: 0s; color: #667eea; font-size: 3rem; }
        .floating-icon:nth-child(2) { top: 15%; right: 12%; animation-delay: -3s; color: #764ba2; font-size: 2.8rem; }
        .floating-icon:nth-child(3) { bottom: 25%; left: 10%; animation-delay: -5s; color: #10b981; font-size: 3.2rem; }
        .floating-icon:nth-child(4) { top: 35%; right: 15%; animation-delay: -7s; color: #f59e0b; font-size: 2.6rem; }
        .floating-icon:nth-child(5) { bottom: 15%; right: 8%; animation-delay: -9s; color: #ef4444; font-size: 3rem; }

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Card styling */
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

        .dashboard-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .card-icon {
            width: 70px;
            height: 70px;
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.2rem;
            margin-right: 15px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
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

        .status-pending { background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%); color: white; }
        .status-in-progress { background: linear-gradient(135deg, #3b82f6 0%, #60a5fa 100%); color: white; }
        .status-completed { background: linear-gradient(135deg, #10b981 0%, #34d399 100%); color: white; }
        .status-on-hold { background: linear-gradient(135deg, #6b7280 0%, #9ca3af 100%); color: white; }
        .status-overdue { background: linear-gradient(135deg, #ef4444 0%, #f87171 100%); color: white; }

        /* Progress bars */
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
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .progress-success { background: linear-gradient(90deg, #10b981 0%, #34d399 100%); }
        .progress-warning { background: linear-gradient(90deg, #f59e0b 0%, #fbbf24 100%); }
        .progress-danger { background: linear-gradient(90deg, #ef4444 0%, #f87171 100%); }
        .progress-info { background: linear-gradient(90deg, #3b82f6 0%, #60a5fa 100%); }

        /* Timeline */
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
            animation: pulse 1.5s infinite;
        }

        .timeline-item.pending::before {
            background: #f59e0b;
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

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(59, 130, 246, 0); }
            100% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0); }
        }

        /* Task cards */
        .task-card {
            border-left: 4px solid;
            transition: all 0.3s ease;
        }

        .task-card:hover {
            transform: translateX(5px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
        }

        .task-card-border-pending { border-color: #f59e0b; }
        .task-card-border-in-progress { border-color: #3b82f6; }
        .task-card-border-completed { border-color: #10b981; }

        /* Action buttons */
        .action-btn {
            padding: 10px 20px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(102, 126, 234, 0.4);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.3);
        }

        .btn-success:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(16, 185, 129, 0.4);
        }

        .btn-warning {
            background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(245, 158, 11, 0.3);
        }

        .btn-warning:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(245, 158, 11, 0.4);
        }

        /* Stat cards */
        .stat-card {
            padding: 25px;
            border-radius: 15px;
            color: white;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 1px, transparent 1px);
            background-size: 20px 20px;
            opacity: 0.3;
            z-index: 0;
        }

        .stat-card-content {
            position: relative;
            z-index: 1;
        }

        .stat-card-blue { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .stat-card-green { background: linear-gradient(135deg, #10b981 0%, #34d399 100%); }
        .stat-card-orange { background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%); }
        .stat-card-purple { background: linear-gradient(135deg, #8b5cf6 0%, #a78bfa 100%); }
    </style>
</head>

<body class="py-8">
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-users" title="Team"></i>
        <i class="floating-icon fas fa-user-plus" title="Onboarding"></i>
        <i class="floating-icon fas fa-tasks" title="Tasks"></i>
        <i class="floating-icon fas fa-calendar-check" title="Schedule"></i>
        <i class="floating-icon fas fa-file-contract" title="Contracts"></i>
    </div>
    
    <div class="container mx-auto px-4 max-w-7xl">
        
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-user-plus text-blue-600 mr-3"></i>Onboarding Workflow
                </h1>
                <p class="text-gray-600">Manage new hire workflows, checklists, and onboarding processes</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="../human_resource.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to HR
                </a>
                <button onclick="startNewOnboarding()" 
                    class="action-btn btn-primary px-6 py-3">
                    <i class="fas fa-plus mr-2"></i> Start New Onboarding
                </button>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="stat-card stat-card-blue">
                <div class="stat-card-content">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm opacity-90">Active Onboardings</p>
                            <h3 class="text-3xl font-bold mt-2">12</h3>
                        </div>
                        <i class="fas fa-user-clock text-3xl opacity-80"></i>
                    </div>
                    <div class="mt-4">
                        <div class="flex items-center text-sm">
                            <i class="fas fa-arrow-up mr-2"></i>
                            <span>+2 from last week</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="stat-card stat-card-green">
                <div class="stat-card-content">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm opacity-90">Completed This Month</p>
                            <h3 class="text-3xl font-bold mt-2">8</h3>
                        </div>
                        <i class="fas fa-user-check text-3xl opacity-80"></i>
                    </div>
                    <div class="mt-4">
                        <div class="flex items-center text-sm">
                            <i class="fas fa-calendar mr-2"></i>
                            <span>On track for target</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="stat-card stat-card-orange">
                <div class="stat-card-content">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm opacity-90">Pending Tasks</p>
                            <h3 class="text-3xl font-bold mt-2">24</h3>
                        </div>
                        <i class="fas fa-tasks text-3xl opacity-80"></i>
                    </div>
                    <div class="mt-4">
                        <div class="flex items-center text-sm">
                            <i class="fas fa-clock mr-2"></i>
                            <span>3 overdue</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="stat-card stat-card-purple">
                <div class="stat-card-content">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm opacity-90">Avg. Time to Complete</p>
                            <h3 class="text-3xl font-bold mt-2">5.2</h3>
                            <p class="text-sm mt-1">days</p>
                        </div>
                        <i class="fas fa-chart-line text-3xl opacity-80"></i>
                    </div>
                    <div class="mt-4">
                        <div class="flex items-center text-sm">
                            <i class="fas fa-trending-down mr-2"></i>
                            <span>-0.8 days improvement</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            
            <!-- Left Column: Active Onboardings -->
            <div class="lg:col-span-2">
                <div class="dashboard-card p-6 mb-8">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div class="card-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                                <i class="fas fa-user-clock"></i>
                            </div>
                            <div>
                                <h2 class="text-xl font-bold text-gray-800">Active Onboardings</h2>
                                <p class="text-gray-600">New hires currently in process</p>
                            </div>
                        </div>
                        <div class="flex space-x-2">
                            <button onclick="filterOnboardings('all')" class="px-4 py-2 rounded-lg bg-blue-100 text-blue-700 font-medium">All</button>
                            <button onclick="filterOnboardings('overdue')" class="px-4 py-2 rounded-lg bg-red-100 text-red-700 font-medium">Overdue</button>
                            <button onclick="filterOnboardings('this-week')" class="px-4 py-2 rounded-lg bg-green-100 text-green-700 font-medium">This Week</button>
                        </div>
                    </div>

                    <!-- Onboarding List -->
                    <div class="space-y-4" id="onboardingList">
                        <!-- Onboarding Item 1 -->
                        <div class="task-card task-card-border-in-progress bg-white rounded-xl p-5 shadow-md">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white font-bold mr-4">
                                        JD
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">John Doe</h4>
                                        <div class="flex items-center text-sm text-gray-600 mt-1">
                                            <i class="fas fa-briefcase mr-2"></i>
                                            <span>Software Developer</span>
                                            <i class="fas fa-building mx-2"></i>
                                            <span>IT Department</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="status-badge status-in-progress mb-2">In Progress</div>
                                    <div class="text-sm text-gray-500">
                                        <i class="fas fa-calendar mr-1"></i>
                                        Start: Jan 15, 2026
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mt-4">
                                <div class="flex justify-between text-sm text-gray-600 mb-2">
                                    <span>Progress</span>
                                    <span>60%</span>
                                </div>
                                <div class="progress-container">
                                    <div class="progress-bar progress-info" style="width: 60%"></div>
                                </div>
                            </div>

                            <div class="mt-4 flex justify-between items-center">
                                <div class="text-sm text-gray-600">
                                    <i class="fas fa-tasks mr-2"></i>
                                    <span>6/10 tasks completed</span>
                                </div>
                                <div class="flex space-x-2">
                                    <button onclick="viewOnboardingDetails(1)" 
                                        class="px-4 py-2 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100 transition">
                                        <i class="fas fa-eye mr-2"></i>View
                                    </button>
                                    <button onclick="manageTasks(1)" 
                                        class="px-4 py-2 bg-green-50 text-green-700 rounded-lg hover:bg-green-100 transition">
                                        <i class="fas fa-tasks mr-2"></i>Tasks
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Onboarding Item 2 -->
                        <div class="task-card task-card-border-pending bg-white rounded-xl p-5 shadow-md">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-green-500 to-emerald-600 flex items-center justify-center text-white font-bold mr-4">
                                        SW
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">Sarah Wilson</h4>
                                        <div class="flex items-center text-sm text-gray-600 mt-1">
                                            <i class="fas fa-chart-line mr-2"></i>
                                            <span>Marketing Analyst</span>
                                            <i class="fas fa-building mx-2"></i>
                                            <span>Marketing</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="status-badge status-pending mb-2">Pending Start</div>
                                    <div class="text-sm text-gray-500">
                                        <i class="fas fa-calendar mr-1"></i>
                                        Start: Jan 18, 2026
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mt-4">
                                <div class="flex justify-between text-sm text-gray-600 mb-2">
                                    <span>Pre-employment Tasks</span>
                                    <span>3 pending</span>
                                </div>
                                <div class="space-y-2">
                                    <div class="flex items-center text-sm">
                                        <i class="fas fa-file-contract text-blue-500 mr-2"></i>
                                        <span>Contract signing</span>
                                        <span class="status-badge status-pending ml-2">Pending</span>
                                    </div>
                                    <div class="flex items-center text-sm">
                                        <i class="fas fa-id-card text-purple-500 mr-2"></i>
                                        <span>Background check</span>
                                        <span class="status-badge status-in-progress ml-2">In Progress</span>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-4 flex justify-between items-center">
                                <div class="text-sm text-gray-600">
                                    <i class="fas fa-clock mr-2"></i>
                                    <span>Starts in 3 days</span>
                                </div>
                                <div class="flex space-x-2">
                                    <button onclick="sendReminder(2)" 
                                        class="px-4 py-2 bg-orange-50 text-orange-700 rounded-lg hover:bg-orange-100 transition">
                                        <i class="fas fa-bell mr-2"></i>Remind
                                    </button>
                                    <button onclick="viewOnboardingDetails(2)" 
                                        class="px-4 py-2 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100 transition">
                                        <i class="fas fa-eye mr-2"></i>View
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Onboarding Item 3 -->
                        <div class="task-card task-card-border-completed bg-white rounded-xl p-5 shadow-md">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-purple-500 to-pink-600 flex items-center justify-center text-white font-bold mr-4">
                                        RJ
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">Robert Johnson</h4>
                                        <div class="flex items-center text-sm text-gray-600 mt-1">
                                            <i class="fas fa-calculator mr-2"></i>
                                            <span>Finance Manager</span>
                                            <i class="fas fa-building mx-2"></i>
                                            <span>Finance</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="status-badge status-completed mb-2">Completed</div>
                                    <div class="text-sm text-gray-500">
                                        <i class="fas fa-calendar-check mr-1"></i>
                                        Completed: Jan 12, 2026
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mt-4">
                                <div class="flex justify-between text-sm text-gray-600 mb-2">
                                    <span>All tasks completed</span>
                                    <span class="text-green-600">
                                        <i class="fas fa-check-circle mr-1"></i>
                                        100%
                                    </span>
                                </div>
                                <div class="progress-container">
                                    <div class="progress-bar progress-success" style="width: 100%"></div>
                                </div>
                            </div>

                            <div class="mt-4 flex justify-between items-center">
                                <div class="text-sm text-green-600">
                                    <i class="fas fa-check-circle mr-2"></i>
                                    <span>Successfully onboarded</span>
                                </div>
                                <div class="flex space-x-2">
                                    <button onclick="generateReport(3)" 
                                        class="px-4 py-2 bg-purple-50 text-purple-700 rounded-lg hover:bg-purple-100 transition">
                                        <i class="fas fa-file-pdf mr-2"></i>Report
                                    </button>
                                    <button onclick="viewOnboardingDetails(3)" 
                                        class="px-4 py-2 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100 transition">
                                        <i class="fas fa-eye mr-2"></i>View
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Activity -->
                <div class="dashboard-card p-6">
                    <div class="flex items-center mb-6">
                        <div class="card-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                            <i class="fas fa-history"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">Recent Activity</h2>
                            <p class="text-gray-600">Latest onboarding updates</p>
                        </div>
                    </div>

                    <div class="timeline">
                        <div class="timeline-item completed">
                            <div class="bg-green-50 border border-green-200 rounded-xl p-4">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-check text-green-600"></i>
                                    </div>
                                    <div class="flex-1">
                                        <h4 class="font-semibold text-gray-800">Robert Johnson completed onboarding</h4>
                                        <p class="text-sm text-gray-600 mt-1">All tasks completed and employee activated in system</p>
                                    </div>
                                    <span class="text-sm text-gray-500">2 hours ago</span>
                                </div>
                            </div>
                        </div>

                        <div class="timeline-item in-progress">
                            <div class="bg-blue-50 border border-blue-200 rounded-xl p-4">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-tasks text-blue-600"></i>
                                    </div>
                                    <div class="flex-1">
                                        <h4 class="font-semibold text-gray-800">IT tasks assigned for John Doe</h4>
                                        <p class="text-sm text-gray-600 mt-1">Equipment setup and system access granted</p>
                                    </div>
                                    <span class="text-sm text-gray-500">5 hours ago</span>
                                </div>
                            </div>
                        </div>

                        <div class="timeline-item pending">
                            <div class="bg-orange-50 border border-orange-200 rounded-xl p-4">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-full bg-orange-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-clock text-orange-600"></i>
                                    </div>
                                    <div class="flex-1">
                                        <h4 class="font-semibold text-gray-800">Background check pending for Sarah Wilson</h4>
                                        <p class="text-sm text-gray-600 mt-1">Awaiting verification from external agency</p>
                                    </div>
                                    <span class="text-sm text-gray-500">1 day ago</span>
                                </div>
                            </div>
                        </div>

                        <div class="timeline-item completed">
                            <div class="bg-green-50 border border-green-200 rounded-xl p-4">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-file-contract text-green-600"></i>
                                    </div>
                                    <div class="flex-1">
                                        <h4 class="font-semibold text-gray-800">Contract signed by Michael Chen</h4>
                                        <p class="text-sm text-gray-600 mt-1">Employment contract digitally signed and archived</p>
                                    </div>
                                    <span class="text-sm text-gray-500">2 days ago</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Quick Actions & Templates -->
            <div class="space-y-8">
                <!-- Quick Actions -->
                <div class="dashboard-card p-6">
                    <div class="flex items-center mb-6">
                        <div class="card-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                            <i class="fas fa-bolt"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">Quick Actions</h2>
                            <p class="text-gray-600">Common onboarding tasks</p>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <button onclick="createOnboardingTemplate()" 
                            class="w-full flex items-center justify-between p-4 bg-purple-50 hover:bg-purple-100 rounded-xl transition">
                            <div class="flex items-center">
                                <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center mr-3">
                                    <i class="fas fa-layer-group text-purple-600"></i>
                                </div>
                                <div class="text-left">
                                    <h4 class="font-semibold text-gray-800">Create Template</h4>
                                    <p class="text-sm text-gray-600">Standardize onboarding processes</p>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-purple-400"></i>
                        </button>

                        <button onclick="assignOnboardingTasks()" 
                            class="w-full flex items-center justify-between p-4 bg-blue-50 hover:bg-blue-100 rounded-xl transition">
                            <div class="flex items-center">
                                <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                    <i class="fas fa-tasks text-blue-600"></i>
                                </div>
                                <div class="text-left">
                                    <h4 class="font-semibold text-gray-800">Assign Tasks</h4>
                                    <p class="text-sm text-gray-600">Delegate to departments</p>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-blue-400"></i>
                        </button>

                        <button onclick="scheduleOrientation()" 
                            class="w-full flex items-center justify-between p-4 bg-green-50 hover:bg-green-100 rounded-xl transition">
                            <div class="flex items-center">
                                <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                                    <i class="fas fa-calendar-alt text-green-600"></i>
                                </div>
                                <div class="text-left">
                                    <h4 class="font-semibold text-gray-800">Schedule Orientation</h4>
                                    <p class="text-sm text-gray-600">Plan welcome sessions</p>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-green-400"></i>
                        </button>

                        <button onclick="generateReports()" 
                            class="w-full flex items-center justify-between p-4 bg-orange-50 hover:bg-orange-100 rounded-xl transition">
                            <div class="flex items-center">
                                <div class="w-10 h-10 rounded-lg bg-orange-100 flex items-center justify-center mr-3">
                                    <i class="fas fa-chart-bar text-orange-600"></i>
                                </div>
                                <div class="text-left">
                                    <h4 class="font-semibold text-gray-800">Generate Reports</h4>
                                    <p class="text-sm text-gray-600">Onboarding analytics</p>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-orange-400"></i>
                        </button>
                    </div>
                </div>

                <!-- Onboarding Templates -->
                <div class="dashboard-card p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div class="card-icon bg-gradient-to-br from-indigo-100 to-indigo-300 text-indigo-700">
                                <i class="fas fa-clipboard-list"></i>
                            </div>
                            <div>
                                <h2 class="text-xl font-bold text-gray-800">Templates</h2>
                                <p class="text-gray-600">Standard onboarding workflows</p>
                            </div>
                        </div>
                        <button onclick="viewAllTemplates()" class="text-sm text-indigo-600 hover:text-indigo-800">
                            View All
                        </button>
                    </div>

                    <div class="space-y-4">
                        <div class="p-4 border border-indigo-100 rounded-xl hover:border-indigo-300 transition">
                            <div class="flex items-center justify-between mb-2">
                                <h4 class="font-semibold text-gray-800">Full-time Employee</h4>
                                <span class="text-xs bg-indigo-100 text-indigo-800 px-2 py-1 rounded">12 tasks</span>
                            </div>
                            <p class="text-sm text-gray-600 mb-3">Standard onboarding for permanent staff</p>
                            <div class="flex items-center text-sm text-gray-500">
                                <i class="fas fa-clock mr-2"></i>
                                <span>Avg: 7 days to complete</span>
                            </div>
                        </div>

                        <div class="p-4 border border-green-100 rounded-xl hover:border-green-300 transition">
                            <div class="flex items-center justify-between mb-2">
                                <h4 class="font-semibold text-gray-800">Contractor</h4>
                                <span class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded">8 tasks</span>
                            </div>
                            <p class="text-sm text-gray-600 mb-3">Streamlined for contract workers</p>
                            <div class="flex items-center text-sm text-gray-500">
                                <i class="fas fa-clock mr-2"></i>
                                <span>Avg: 3 days to complete</span>
                            </div>
                        </div>

                        <div class="p-4 border border-purple-100 rounded-xl hover:border-purple-300 transition">
                            <div class="flex items-center justify-between mb-2">
                                <h4 class="font-semibold text-gray-800">Executive Level</h4>
                                <span class="text-xs bg-purple-100 text-purple-800 px-2 py-1 rounded">18 tasks</span>
                            </div>
                            <p class="text-sm text-gray-600 mb-3">Comprehensive executive onboarding</p>
                            <div class="flex items-center text-sm text-gray-500">
                                <i class="fas fa-clock mr-2"></i>
                                <span>Avg: 14 days to complete</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Upcoming Start Dates -->
                <div class="dashboard-card p-6">
                    <div class="flex items-center mb-6">
                        <div class="card-icon bg-gradient-to-br from-pink-100 to-pink-300 text-pink-700">
                            <i class="fas fa-calendar-day"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">Upcoming Starts</h2>
                            <p class="text-gray-600">Next 7 days</p>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div class="flex items-center p-3 bg-pink-50 rounded-lg">
                            <div class="w-10 h-10 rounded-full bg-pink-100 flex items-center justify-center mr-3">
                                <span class="font-bold text-pink-700">18</span>
                            </div>
                            <div class="flex-1">
                                <h4 class="font-semibold text-gray-800">Sarah Wilson</h4>
                                <p class="text-sm text-gray-600">Marketing Analyst</p>
                            </div>
                            <span class="text-sm font-medium text-pink-700">Mon</span>
                        </div>

                        <div class="flex items-center p-3 bg-blue-50 rounded-lg">
                            <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                                <span class="font-bold text-blue-700">20</span>
                            </div>
                            <div class="flex-1">
                                <h4 class="font-semibold text-gray-800">David Miller</h4>
                                <p class="text-sm text-gray-600">Sales Representative</p>
                            </div>
                            <span class="text-sm font-medium text-blue-700">Wed</span>
                        </div>

                        <div class="flex items-center p-3 bg-green-50 rounded-lg">
                            <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                <span class="font-bold text-green-700">22</span>
                            </div>
                            <div class="flex-1">
                                <h4 class="font-semibold text-gray-800">Lisa Wang</h4>
                                <p class="text-sm text-gray-600">UX Designer</p>
                            </div>
                            <span class="text-sm font-medium text-green-700">Fri</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modals -->
    <div id="newOnboardingModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl">
            <div class="p-6 border-b">
                <div class="flex items-center justify-between">
                    <div class="flex items-center">
                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center mr-3">
                            <i class="fas fa-user-plus text-white text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-gray-800">Start New Onboarding</h3>
                            <p class="text-gray-600">Begin workflow for a new hire</p>
                        </div>
                    </div>
                    <button onclick="closeModal('newOnboardingModal')" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-6">
                <form id="newOnboardingForm">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Select Employee</label>
                            <select class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Choose an employee...</option>
                                <option value="1">John Doe - Software Developer</option>
                                <option value="2">Sarah Wilson - Marketing Analyst</option>
                                <option value="3">David Miller - Sales Representative</option>
                            </select>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Select Template</label>
                            <select class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Choose a template...</option>
                                <option value="full-time">Full-time Employee (12 tasks)</option>
                                <option value="contractor">Contractor (8 tasks)</option>
                                <option value="executive">Executive Level (18 tasks)</option>
                            </select>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Start Date</label>
                            <input type="date" class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-blue-500 focus:ring-blue-500">
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Notes</label>
                            <textarea rows="3" class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-blue-500 focus:ring-blue-500" 
                                      placeholder="Any special instructions or notes..."></textarea>
                        </div>
                    </div>
                </form>
            </div>
            
            <div class="p-6 border-t flex justify-end space-x-3">
                <button onclick="closeModal('newOnboardingModal')" 
                        class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button onclick="submitNewOnboarding()" 
                        class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90">
                    Start Onboarding
                </button>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        function startNewOnboarding() {
            document.getElementById('newOnboardingModal').classList.remove('hidden');
            document.getElementById('newOnboardingModal').classList.add('flex');
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
            document.getElementById(modalId).classList.remove('flex');
        }

        function submitNewOnboarding() {
            // In a real app, you would submit the form data
            alert('Onboarding workflow started successfully!');
            closeModal('newOnboardingModal');
        }

        // View functions
        function viewOnboardingDetails(id) {
            window.location.href = `onboarding_details.php?id=${id}`;
        }

        function manageTasks(id) {
            window.location.href = `onboarding_tasks.php?id=${id}`;
        }

        function sendReminder(id) {
            alert(`Reminder sent for onboarding #${id}`);
        }

        function generateReport(id) {
            alert(`Report generated for onboarding #${id}`);
        }

        // Quick action functions
        function createOnboardingTemplate() {
            window.location.href = 'onboarding_templates.php';
        }

        function assignOnboardingTasks() {
            window.location.href = 'assign_tasks.php';
        }

        function scheduleOrientation() {
            alert('Opening orientation scheduler...');
        }

        function generateReports() {
            window.location.href = 'onboarding_reports.php';
        }

        function viewAllTemplates() {
            window.location.href = 'onboarding_templates.php';
        }

        // Filter functions
        function filterOnboardings(filter) {
            const items = document.querySelectorAll('#onboardingList > div');
            items.forEach(item => {
                switch(filter) {
                    case 'all':
                        item.style.display = 'block';
                        break;
                    case 'overdue':
                        if (item.querySelector('.status-overdue')) {
                            item.style.display = 'block';
                        } else {
                            item.style.display = 'none';
                        }
                        break;
                    case 'this-week':
                        // Filter logic for this week
                        item.style.display = 'block';
                        break;
                }
            });
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Set today's date in the form
            const today = new Date().toISOString().split('T')[0];
            document.querySelector('input[type="date"]').value = today;
        });
    </script>

</body>

</html>