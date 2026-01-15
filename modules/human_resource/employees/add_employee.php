<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Add New Employee - AccuFlow";
// Instead of require_once, let's embed the minimal header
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

        /* Floating HR/Icons - MORE VISIBLE */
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
        .floating-icon:nth-child(6) { top: 55%; left: 15%; animation-delay: -11s; color: #3b82f6; font-size: 2.7rem; }
        .floating-icon:nth-child(7) { bottom: 8%; right: 20%; animation-delay: -13s; color: #8b5cf6; font-size: 3.1rem; }
        .floating-icon:nth-child(8) { top: 10%; right: 25%; animation-delay: -15s; color: #06b6d4; font-size: 2.9rem; }
        .floating-icon:nth-child(9) { top: 70%; left: 5%; animation-delay: -17s; color: #ec4899; font-size: 3rem; }
        .floating-icon:nth-child(10) { bottom: 40%; right: 5%; animation-delay: -19s; color: #14b8a6; font-size: 2.8rem; }
        .floating-icon:nth-child(11) { top: 45%; left: 25%; animation-delay: -21s; color: #f97316; font-size: 3.2rem; }
        .floating-icon:nth-child(12) { bottom: 30%; left: 30%; animation-delay: -23s; color: #8b5cf6; font-size: 2.6rem; }
        .floating-icon:nth-child(13) { top: 25%; left: 70%; animation-delay: -25s; color: #3b82f6; font-size: 3rem; }
        .floating-icon:nth-child(14) { bottom: 60%; right: 30%; animation-delay: -27s; color: #10b981; font-size: 2.9rem; }
        .floating-icon:nth-child(15) { top: 80%; right: 10%; animation-delay: -29s; color: #ef4444; font-size: 3.1rem; }
        .floating-icon:nth-child(16) { bottom: 10%; left: 20%; animation-delay: -31s; color: #f59e0b; font-size: 2.7rem; }

        /* HR-themed SVG patterns - MORE VISIBLE */
        .hr-pattern {
            position: fixed;
            opacity: 0.12;
            z-index: -1;
            filter: drop-shadow(0 8px 16px rgba(0, 0, 0, 0.1));
        }

        .pattern-1 {
            top: 50px;
            right: 50px;
            width: 450px;
            height: 450px;
            background-image: url("data:image/svg+xml,%3Csvg width='250' height='250' viewBox='0 0 250 250' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M125 65 Q190 65 190 125 T125 185 Q60 185 60 125 T125 65' fill='none' stroke='%23667eea' stroke-width='3'/%3E%3Ccircle cx='125' cy='125' r='40' fill='none' stroke='%2310b981' stroke-width='3'/%3E%3Cpath d='M125 90 L165 125 L125 160 L85 125 Z' fill='none' stroke='%23f59e0b' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(20deg);
        }

        .pattern-2 {
            bottom: 50px;
            left: 50px;
            width: 350px;
            height: 350px;
            background-image: url("data:image/svg+xml,%3Csvg width='200' height='200' viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M40 40 H160 V160 H40 Z' fill='none' stroke='%233b82f6' stroke-width='3'/%3E%3Cline x1='40' y1='100' x2='160' y2='100' stroke='%238b5cf6' stroke-width='3' stroke-dasharray='8,8'/%3E%3Cline x1='100' y1='40' x2='100' y2='160' stroke='%23ef4444' stroke-width='3' stroke-dasharray='8,8'/%3E%3Ccircle cx='100' cy='100' r='25' fill='none' stroke='%2306b6d4' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(-15deg);
        }

        .pattern-3 {
            top: 150px;
            left: 100px;
            width: 300px;
            height: 300px;
            background-image: url("data:image/svg+xml,%3Csvg width='180' height='180' viewBox='0 0 180 180' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M90 30 Q150 30 150 90 T90 150 Q30 150 30 90 T90 30' fill='none' stroke='%23ec4899' stroke-width='3'/%3E%3Cpolygon points='90,50 130,90 90,130 50,90' fill='none' stroke='%2314b8a6' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(10deg);
            opacity: 0.1;
        }

        /* Subtle grid lines - MORE VISIBLE */
        .grid-lines {
            position: fixed;
            width: 100%;
            height: 100%;
            background-image: 
                linear-gradient(to right, rgba(102, 126, 234, 0.08) 1.5px, transparent 1.5px),
                linear-gradient(to bottom, rgba(102, 126, 234, 0.08) 1.5px, transparent 1.5px);
            background-size: 60px 60px;
            z-index: -1;
        }

        /* Floating dots pattern - MORE VISIBLE */
        .dots-pattern {
            position: fixed;
            width: 100%;
            height: 100%;
            background-image: 
                radial-gradient(rgba(102, 126, 234, 0.15) 2px, transparent 2px),
                radial-gradient(rgba(59, 130, 246, 0.1) 1.5px, transparent 1.5px);
            background-size: 40px 40px, 25px 25px;
            background-position: 0 0, 20px 20px;
            z-index: -1;
        }

        /* Geometric shapes - MORE VISIBLE */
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

        .shape-3 {
            width: 180px;
            height: 180px;
            background: linear-gradient(135deg, #f59e0b, #ec4899);
            top: 65%;
            right: 20%;
            transform: rotate(60deg);
            border-radius: 50%;
            animation: pulse 12s infinite alternate;
            opacity: 0.08;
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

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Form section enhancement - LESS TRANSPARENT */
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

        .form-input {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
        }

        .form-input:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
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

        .floating-label {
            position: absolute;
            top: -10px;
            left: 12px;
            background: white;
            padding: 0 8px;
            font-size: 12px;
            font-weight: 500;
            color: #667eea;
            z-index: 10;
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
        .input-container select {
            border: none;
            outline: none;
            width: 100%;
            background: transparent;
            font-size: 15px;
            color: #1f2937;
        }

        .avatar-upload {
            width: 130px;
            height: 130px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
        }

        .avatar-upload:hover {
            transform: scale(1.08);
            box-shadow: 0 20px 40px rgba(102, 126, 234, 0.4);
        }

        .avatar-upload i {
            font-size: 2.2rem;
            color: white;
        }

        .avatar-preview {
            width: 100%;
            height: 100%;
            object-fit: cover;
            position: absolute;
            top: 0;
            left: 0;
        }

        .skill-tag {
            display: inline-flex;
            align-items: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 6px 15px;
            border-radius: 25px;
            font-size: 13px;
            margin: 5px;
            box-shadow: 0 4px 10px rgba(102, 126, 234, 0.3);
        }

        .form-tab {
            padding: 16px 28px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f9fafb;
            margin-bottom: 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
        }

        .form-tab.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            transform: translateX(12px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
        }

        .form-tab:hover:not(.active) {
            background: #e5e7eb;
            transform: translateX(5px);
        }

        /* Additional decorative elements */
        .decorative-line {
            position: fixed;
            height: 2px;
            background: linear-gradient(90deg, transparent, #667eea, transparent);
            z-index: -1;
            opacity: 0.1;
        }

        .line-1 {
            top: 30%;
            left: 10%;
            right: 10%;
            width: 80%;
        }

        .line-2 {
            bottom: 40%;
            left: 5%;
            right: 5%;
            width: 90%;
            background: linear-gradient(90deg, transparent, #10b981, transparent);
        }
    </style>
</head>

<body class="py-8">
    
    <!-- Background Elements - ENHANCED VISIBILITY -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-users" title="Team"></i>
        <i class="floating-icon fas fa-briefcase" title="Business"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
        <i class="floating-icon fas fa-file-invoice-dollar" title="Finance"></i>
        <i class="floating-icon fas fa-calendar-check" title="Scheduling"></i>
        <i class="floating-icon fas fa-handshake" title="Partnership"></i>
        <i class="floating-icon fas fa-tasks" title="Tasks"></i>
        <i class="floating-icon fas fa-id-card" title="Identification"></i>
        <i class="floating-icon fas fa-building" title="Corporate"></i>
        <i class="floating-icon fas fa-chart-pie" title="Statistics"></i>
        <i class="floating-icon fas fa-clock" title="Time Management"></i>
        <i class="floating-icon fas fa-balance-scale" title="Legal"></i>
        <i class="floating-icon fas fa-industry" title="Industry"></i>
        <i class="floating-icon fas fa-calculator" title="Accounting"></i>
        <i class="floating-icon fas fa-user-tie" title="Management"></i>
        <i class="floating-icon fas fa-network-wired" title="Networking"></i>
    </div>
    
    <div class="hr-pattern pattern-1"></div>
    <div class="hr-pattern pattern-2"></div>
    <div class="hr-pattern pattern-3"></div>
    
    <div class="grid-lines"></div>
    <div class="dots-pattern"></div>
    
    <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
    <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>
    <div class="geometric-shape shape-3" style="--rotation: 60deg;"></div>
    
    <!-- Decorative lines -->
    <div class="decorative-line line-1"></div>
    <div class="decorative-line line-2"></div>
    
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
                <span class="text-blue-600">Personal Info</span>
                <span class="text-purple-600">Employment</span>
                <span class="text-green-600">Compensation</span>
                <span class="text-orange-600">Review</span>
            </div>
        </div>

        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-user-plus text-blue-600 mr-3"></i>Add New Employee
                </h1>
                <p class="text-gray-600">Complete all sections to onboard a new team member</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="../human_resource.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to HR
                </a>
                <div class="text-right">
                    <p class="text-sm text-gray-500">Auto-save enabled</p>
                    <p class="text-xs text-green-600"><i class="fas fa-save mr-1"></i> Last saved: Just now</p>
                </div>
            </div>
        </div>

        <!-- Main Form -->
        <form action="process_employee.php" method="POST" class="space-y-8" id="employeeForm">

            <!-- Section 1: Personal Information -->
            <div class="form-section p-8 border-l-5 border-blue-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                        <i class="fas fa-user-circle"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Personal Information</h2>
                        <p class="text-gray-600">Basic details and contact information</p>
                    </div>
                </div>

                <!-- Profile Picture -->
                <div class="mb-10 flex flex-col items-center">
                    <div class="avatar-upload mb-4" onclick="document.getElementById('profile_pic').click()">
                        <i class="fas fa-camera"></i>
                        <img id="avatarPreview" class="avatar-preview hidden" alt="Profile Preview">
                    </div>
                    <input type="file" id="profile_pic" name="profile_pic" accept="image/*" class="hidden"
                        onchange="previewImage(event)">
                    <p class="text-sm text-gray-500">Click to upload profile picture (Max 2MB)</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-6">
                    <div class="input-container">
                        <label for="first_name">First Name *</label>
                        <input type="text" id="first_name" name="first_name" required placeholder="Enter first name">
                    </div>

                    <div class="input-container">
                        <label for="last_name">Last Name *</label>
                        <input type="text" id="last_name" name="last_name" required placeholder="Enter last name">
                    </div>

                    <div class="input-container">
                        <label for="middle_name">Middle Name</label>
                        <input type="text" id="middle_name" name="middle_name" placeholder="Optional">
                    </div>

                    <div class="input-container">
                        <label for="email">Email Address *</label>
                        <input type="email" id="email" name="email" required placeholder="employee@company.com">
                    </div>

                    <div class="input-container">
                        <label for="phone">Phone Number *</label>
                        <input type="tel" id="phone" name="phone" required placeholder="+265 XXX XXX XXX">
                    </div>

                    <div class="input-container">
                        <label for="national_id">National ID</label>
                        <input type="text" id="national_id" name="national_id" placeholder="ID Number">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="input-container">
                        <label for="date_of_birth">Date of Birth</label>
                        <input type="date" id="date_of_birth" name="date_of_birth">
                    </div>

                    <div class="input-container">
                        <label for="gender">Gender</label>
                        <select id="gender" name="gender">
                            <option value="">Select Gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Section 2: Employment Details -->
            <div class="form-section p-8 border-l-5 border-purple-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                        <i class="fas fa-briefcase"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Employment Details</h2>
                        <p class="text-gray-600">Job information and reporting structure</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-6">
                    <div class="input-container">
                        <label for="employee_id">Employee ID *</label>
                        <input type="text" id="employee_id" name="employee_id" required placeholder="EMP-2024-001">
                    </div>

                    <div class="input-container">
                        <label for="department">Department *</label>
                        <select id="department" name="department" required>
                            <option value="">Select Department</option>
                            <option value="Finance">Finance</option>
                            <option value="HR">Human Resources</option>
                            <option value="IT">Information Technology</option>
                            <option value="Sales">Sales & Marketing</option>
                            <option value="Operations">Operations</option>
                            <option value="Production">Production</option>
                            <option value="Logistics">Logistics</option>
                            <option value="Customer Service">Customer Service</option>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="position">Position/Title *</label>
                        <input type="text" id="position" name="position" required placeholder="Software Developer">
                    </div>

                    <div class="input-container">
                        <label for="employment_type">Employment Type *</label>
                        <select id="employment_type" name="employment_type" required>
                            <option value="Full-time">Full-time</option>
                            <option value="Part-time">Part-time</option>
                            <option value="Contract">Contract</option>
                            <option value="Intern">Intern</option>
                            <option value="Probation">Probation</option>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="hire_date">Hire Date *</label>
                        <input type="date" id="hire_date" name="hire_date" required>
                    </div>

                    <div class="input-container">
                        <label for="manager_id">Reporting Manager</label>
                        <select id="manager_id" name="manager_id">
                            <option value="">Select Manager</option>
                            <option value="1">John Doe (Finance)</option>
                            <option value="2">Sarah Smith (HR)</option>
                            <option value="3">Mike Johnson (IT)</option>
                        </select>
                    </div>
                </div>

                <div class="mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Work Location</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div class="input-container">
                            <label for="work_location">Office Location</label>
                            <select id="work_location" name="work_location">
                                <option value="Main Office">Main Office</option>
                                <option value="Branch Office">Branch Office</option>
                                <option value="Remote">Remote</option>
                                <option value="Hybrid">Hybrid</option>
                            </select>
                        </div>

                        <div class="input-container">
                            <label for="work_schedule">Work Schedule</label>
                            <select id="work_schedule" name="work_schedule">
                                <option value="9-5">9:00 AM - 5:00 PM</option>
                                <option value="8-4">8:00 AM - 4:00 PM</option>
                                <option value="Flexible">Flexible Hours</option>
                                <option value="Shift">Shift Work</option>
                            </select>
                        </div>

                        <div class="input-container">
                            <label for="probation_period">Probation Period</label>
                            <select id="probation_period" name="probation_period">
                                <option value="3">3 Months</option>
                                <option value="6">6 Months</option>
                                <option value="None">No Probation</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 3: Compensation & Benefits -->
            <div class="form-section p-8 border-l-5 border-green-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Compensation & Benefits</h2>
                        <p class="text-gray-600">Salary structure and benefits package</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                    <div class="input-container">
                        <label for="basic_salary">Basic Salary (MWK) *</label>
                        <input type="number" id="basic_salary" name="basic_salary" required step="0.01"
                            placeholder="500,000.00">
                    </div>

                    <div class="input-container">
                        <label for="currency">Currency</label>
                        <select id="currency" name="currency">
                            <option value="MWK" selected>Malawian Kwacha (MWK)</option>
                            <option value="USD">US Dollar (USD)</option>
                            <option value="EUR">Euro (EUR)</option>
                            <option value="GBP">British Pound (GBP)</option>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="pay_frequency">Pay Frequency</label>
                        <select id="pay_frequency" name="pay_frequency">
                            <option value="Monthly">Monthly</option>
                            <option value="Bi-weekly">Bi-weekly</option>
                            <option value="Weekly">Weekly</option>
                            <option value="Daily">Daily</option>
                        </select>
                    </div>
                </div>

                <div class="mb-8">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Allowances</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                        <div class="input-container">
                            <label for="housing_allowance">Housing Allowance</label>
                            <input type="number" id="housing_allowance" name="housing_allowance" step="0.01"
                                placeholder="0.00">
                        </div>

                        <div class="input-container">
                            <label for="transport_allowance">Transport Allowance</label>
                            <input type="number" id="transport_allowance" name="transport_allowance" step="0.01"
                                placeholder="0.00">
                        </div>

                        <div class="input-container">
                            <label for="medical_allowance">Medical Allowance</label>
                            <input type="number" id="medical_allowance" name="medical_allowance" step="0.01"
                                placeholder="0.00">
                        </div>

                        <div class="input-container">
                            <label for="other_allowance">Other Allowance</label>
                            <input type="number" id="other_allowance" name="other_allowance" step="0.01"
                                placeholder="0.00">
                        </div>
                    </div>
                </div>

                <div class="mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Benefits Package</h3>
                    <div class="space-y-3">
                        <label class="flex items-center">
                            <input type="checkbox" name="benefits[]" value="health_insurance"
                                class="mr-3 h-5 w-5 text-blue-600">
                            <span>Health Insurance</span>
                        </label>
                        <label class="flex items-center">
                            <input type="checkbox" name="benefits[]" value="pension" class="mr-3 h-5 w-5 text-blue-600">
                            <span>Pension Plan</span>
                        </label>
                        <label class="flex items-center">
                            <input type="checkbox" name="benefits[]" value="life_insurance"
                                class="mr-3 h-5 w-5 text-blue-600">
                            <span>Life Insurance</span>
                        </label>
                        <label class="flex items-center">
                            <input type="checkbox" name="benefits[]" value="annual_bonus"
                                class="mr-3 h-5 w-5 text-blue-600">
                            <span>Annual Bonus</span>
                        </label>
                        <label class="flex items-center">
                            <input type="checkbox" name="benefits[]" value="stock_options"
                                class="mr-3 h-5 w-5 text-blue-600">
                            <span>Stock Options</span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Section 4: Skills & Qualifications -->
            <div class="form-section p-8 border-l-5 border-orange-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-orange-100 to-orange-300 text-orange-700">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Skills & Qualifications</h2>
                        <p class="text-gray-600">Education background and professional skills</p>
                    </div>
                </div>

                <div class="mb-8">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Education</h3>
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="input-container">
                                <label for="education_level">Highest Education</label>
                                <select id="education_level" name="education_level">
                                    <option value="">Select Level</option>
                                    <option value="PhD">PhD</option>
                                    <option value="Masters">Masters</option>
                                    <option value="Bachelor">Bachelor's Degree</option>
                                    <option value="Diploma">Diploma</option>
                                    <option value="Certificate">Certificate</option>
                                    <option value="High School">High School</option>
                                </select>
                            </div>

                            <div class="input-container">
                                <label for="institution">Institution</label>
                                <input type="text" id="institution" name="institution" placeholder="University Name">
                            </div>

                            <div class="input-container">
                                <label for="field_of_study">Field of Study</label>
                                <input type="text" id="field_of_study" name="field_of_study"
                                    placeholder="Computer Science">
                            </div>

                            <div class="input-container">
                                <label for="graduation_year">Graduation Year</label>
                                <input type="number" id="graduation_year" name="graduation_year" min="1970" max="2024"
                                    placeholder="2020">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-8">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Professional Skills</h3>
                    <div class="input-container mb-4">
                        <label for="skills_input">Add Skills (Press Enter after each skill)</label>
                        <input type="text" id="skills_input"
                            placeholder="e.g., JavaScript, Project Management, Communication">
                    </div>
                    <div id="skills_container"
                        class="flex flex-wrap gap-2 p-4 border border-dashed border-gray-300 rounded-lg">
                        <span class="skill-tag">Communication <i class="fas fa-times ml-2 cursor-pointer"></i></span>
                        <span class="skill-tag">Teamwork <i class="fas fa-times ml-2 cursor-pointer"></i></span>
                        <span class="skill-tag">Problem Solving <i class="fas fa-times ml-2 cursor-pointer"></i></span>
                    </div>
                    <input type="hidden" id="skills" name="skills">
                </div>

                <div class="mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Emergency Contact</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="input-container">
                            <label for="emergency_contact_name">Contact Name</label>
                            <input type="text" id="emergency_contact_name" name="emergency_contact_name"
                                placeholder="Full Name">
                        </div>

                        <div class="input-container">
                            <label for="emergency_contact_phone">Contact Phone</label>
                            <input type="tel" id="emergency_contact_phone" name="emergency_contact_phone"
                                placeholder="+265 XXX XXX XXX">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Summary & Actions -->
            <div class="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-2xl p-8 shadow-xl">
                <div class="flex items-center mb-6">
                    <div
                        class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-check-circle text-white text-xl"></i>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-gray-800">Ready to Submit</h3>
                        <p class="text-gray-600">Review information before saving</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                    <div>
                        <h4 class="font-semibold text-gray-700 mb-3">Summary</h4>
                        <div class="space-y-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Employee ID:</span>
                                <span id="summary_employee_id" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Full Name:</span>
                                <span id="summary_full_name" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Department:</span>
                                <span id="summary_department" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Position:</span>
                                <span id="summary_position" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Total Compensation:</span>
                                <span id="summary_salary" class="font-medium">-</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <h4 class="font-semibold text-gray-700 mb-3">Next Steps</h4>
                        <ul class="space-y-2 text-sm text-gray-600">
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i>
                                Employee profile created</li>
                            <li class="flex items-center"><i class="fas fa-clock text-blue-500 mr-2"></i> Onboarding
                                email sent</li>
                            <li class="fas fa-id-card text-purple-500 mr-2"></i> Access credentials generated</li>
                            <li class="flex items-center"><i class="fas fa-calendar-alt text-orange-500 mr-2"></i> First
                                day scheduled</li>
                        </ul>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="flex justify-between items-center pt-6 border-t border-gray-200">
                    <div class="text-sm text-gray-500">
                        <i class="fas fa-shield-alt mr-2"></i> All data is encrypted and secure
                    </div>

                    <div class="flex gap-4">
                        <button type="button" onclick="saveAsDraft()"
                            class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium flex items-center shadow-md hover:shadow-lg">
                            <i class="fas fa-save mr-2"></i> Save as Draft
                        </button>

                        <button type="submit"
                            class="px-8 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl transform hover:-translate-y-1">
                            <i class="fas fa-user-check mr-2"></i> Add Employee & Start Onboarding
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        // Image preview functionality
        function previewImage(event) {
            const reader = new FileReader();
            reader.onload = function () {
                const output = document.getElementById('avatarPreview');
                output.src = reader.result;
                output.classList.remove('hidden');
                document.querySelector('.avatar-upload i').style.display = 'none';
            };
            reader.readAsDataURL(event.target.files[0]);
        }

        // Skills management
        const skillsInput = document.getElementById('skills_input');
        const skillsContainer = document.getElementById('skills_container');
        const skillsHidden = document.getElementById('skills');

        let skills = ['Communication', 'Teamwork', 'Problem Solving'];

        function updateSkills() {
            skillsHidden.value = skills.join(',');
            skillsContainer.innerHTML = skills.map(skill =>
                `<span class="skill-tag">${skill} <i class="fas fa-times ml-2 cursor-pointer" onclick="removeSkill('${skill}')"></i></span>`
            ).join('');
        }

        function removeSkill(skill) {
            skills = skills.filter(s => s !== skill);
            updateSkills();
        }

        skillsInput.addEventListener('keypress', function (e) {
            if (e.key === 'Enter' && this.value.trim()) {
                e.preventDefault();
                if (!skills.includes(this.value.trim())) {
                    skills.push(this.value.trim());
                    updateSkills();
                }
                this.value = '';
            }
        });

        updateSkills();

        // Form validation and summary update
        const form = document.getElementById('employeeForm');
        const fields = ['first_name', 'last_name', 'employee_id', 'department', 'position', 'basic_salary'];

        fields.forEach(field => {
            const input = document.getElementById(field);
            if (input) {
                input.addEventListener('input', updateSummary);
            }
        });

        function updateSummary() {
            // Update employee ID
            const employeeId = document.getElementById('employee_id').value || '-';
            document.getElementById('summary_employee_id').textContent = employeeId;

            // Update full name
            const firstName = document.getElementById('first_name').value || '';
            const lastName = document.getElementById('last_name').value || '';
            document.getElementById('summary_full_name').textContent = `${firstName} ${lastName}`.trim() || '-';

            // Update department
            const department = document.getElementById('department').value || '-';
            document.getElementById('summary_department').textContent = department;

            // Update position
            const position = document.getElementById('position').value || '-';
            document.getElementById('summary_position').textContent = position;

            // Update salary
            const salary = document.getElementById('basic_salary').value;
            if (salary) {
                const formattedSalary = new Intl.NumberFormat('en-US', {
                    style: 'currency',
                    currency: 'MWK'
                }).format(salary);
                document.getElementById('summary_salary').textContent = formattedSalary;
            } else {
                document.getElementById('summary_salary').textContent = '-';
            }
        }

        // Auto-save functionality
        function saveAsDraft() {
            const formData = new FormData(form);
            // In a real app, you would send this to your server
            console.log('Saving draft:', Object.fromEntries(formData));

            // Show success message
            showNotification('Draft saved successfully!', 'success');
        }

        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium ${type === 'success' ? 'bg-green-500' : 'bg-red-500'
                }`;
            notification.textContent = message;
            notification.style.zIndex = '9999';
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.remove();
            }, 3000);
        }

        // Initialize summary on load
        updateSummary();

        // Set today's date as default for hire date
        document.getElementById('hire_date').valueAsDate = new Date();
    </script>

</body>

</html>