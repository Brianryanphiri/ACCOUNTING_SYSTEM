<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Talent Acquisition - AccuFlow";
$activeSection = 'human_resource';

// Get user data
$user_id = $_SESSION['user_id'];
$user_stmt = $conn->prepare("SELECT username, email, first_name, last_name FROM users WHERE id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$user_data = $user_result->fetch_assoc();
$display_name = !empty($user_data['first_name']) ? $user_data['first_name'] . ' ' . $user_data['last_name'] : $user_data['username'];

// Get recruitment statistics
try {
    // Total job postings
    $job_stmt = $conn->prepare("SELECT COUNT(*) as total FROM job_postings");
    $job_stmt->execute();
    $job_result = $job_stmt->get_result();
    $job_data = $job_result->fetch_assoc();
    $total_jobs = $job_data['total'] ?? 15;

    // Active candidates
    $candidate_stmt = $conn->prepare("SELECT COUNT(*) as total FROM candidates WHERE status NOT IN ('Hired', 'Rejected')");
    $candidate_stmt->execute();
    $candidate_result = $candidate_stmt->get_result();
    $candidate_data = $candidate_result->fetch_assoc();
    $active_candidates = $candidate_data['total'] ?? 48;

    // Interviews this week
    $interview_stmt = $conn->prepare("SELECT COUNT(*) as total FROM interviews WHERE interview_date >= CURDATE() AND interview_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)");
    $interview_stmt->execute();
    $interview_result = $interview_stmt->get_result();
    $interview_data = $interview_result->fetch_assoc();
    $upcoming_interviews = $interview_data['total'] ?? 12;

    // Offers pending
    $offer_stmt = $conn->prepare("SELECT COUNT(*) as total FROM job_offers WHERE status = 'Pending'");
    $offer_stmt->execute();
    $offer_result = $offer_stmt->get_result();
    $offer_data = $offer_result->fetch_assoc();
    $pending_offers = $offer_data['total'] ?? 5;

} catch (Exception $e) {
    $total_jobs = 15;
    $active_candidates = 48;
    $upcoming_interviews = 12;
    $pending_offers = 5;
}

// Get recent activities
$activities = [];
try {
    $activity_stmt = $conn->prepare("
        SELECT 'New candidate applied' as action, c.name, ca.created_at 
        FROM candidate_applications ca 
        JOIN candidates c ON ca.candidate_id = c.id 
        ORDER BY ca.created_at DESC LIMIT 5
    ");
    $activity_stmt->execute();
    $activity_result = $activity_stmt->get_result();
    while ($row = $activity_result->fetch_assoc()) {
        $activities[] = $row;
    }
} catch (Exception $e) {
    // Fallback data
    $activities = [
        ["action" => "New candidate applied", "name" => "John Smith", "created_at" => "2 hours ago"],
        ["action" => "Interview scheduled", "name" => "Sarah Johnson", "created_at" => "4 hours ago"],
        ["action" => "Job posting published", "name" => "Software Engineer", "created_at" => "1 day ago"],
        ["action" => "Offer sent", "name" => "Michael Brown", "created_at" => "2 days ago"],
        ["action" => "Candidate hired", "name" => "Emily Davis", "created_at" => "3 days ago"]
    ];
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

        /* Recruitment-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23f093fb' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%23f5576c' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Recruitment Icons */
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
            color: #f093fb;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        /* Different colors for each icon */
        .floating-icon:nth-child(1) {
            top: 5%;
            left: 8%;
            animation-delay: 0s;
            color: #f093fb;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 12%;
            animation-delay: -3s;
            color: #f5576c;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 10%;
            animation-delay: -5s;
            color: #667eea;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 15%;
            animation-delay: -7s;
            color: #10b981;
            font-size: 2.6rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 8%;
            animation-delay: -9s;
            color: #f59e0b;
            font-size: 3rem;
        }

        .floating-icon:nth-child(6) {
            top: 55%;
            left: 15%;
            animation-delay: -11s;
            color: #ec4899;
            font-size: 2.7rem;
        }

        .floating-icon:nth-child(7) {
            bottom: 8%;
            right: 20%;
            animation-delay: -13s;
            color: #8b5cf6;
            font-size: 3.1rem;
        }

        /* Geometric shapes */
        .geometric-shape {
            position: fixed;
            border-radius: 25px;
            opacity: 0.08;
            z-index: -1;
            filter: blur(1px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        .shape-1 {
            width: 250px;
            height: 250px;
            background: linear-gradient(135deg, #f093fb, #f5576c);
            top: 5%;
            right: 10%;
            transform: rotate(45deg);
            animation: pulse 8s infinite alternate;
        }

        .shape-2 {
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #667eea, #8b5cf6);
            bottom: 15%;
            left: 8%;
            transform: rotate(30deg);
            border-radius: 40% 60% 60% 40% / 60% 30% 70% 40%;
            animation: pulse 10s infinite alternate-reverse;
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

        /* Card styling */
        .recruitment-card {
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

        .recruitment-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .recruitment-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(240, 147, 251, 0.1), transparent);
            border-radius: 0 20px 0 0;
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

        .stats-card {
            position: relative;
            overflow: hidden;
            border-radius: 16px;
            transition: all 0.3s ease;
        }

        .stats-card:hover {
            transform: translateY(-5px);
        }

        .stats-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 1%, transparent 1%);
            background-size: 10px 10px;
            transform: rotate(30deg);
            opacity: 0.2;
        }

        .pipeline-stage {
            min-height: 400px;
            border-radius: 16px;
            padding: 20px;
            transition: all 0.3s ease;
        }

        .pipeline-stage:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.15);
        }

        .candidate-card {
            background: white;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border-left: 4px solid #f093fb;
            cursor: move;
        }

        .candidate-card:hover {
            transform: translateX(5px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
        }

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .quick-action-btn {
            transition: all 0.3s ease;
            border-radius: 12px;
            padding: 16px;
            background: white;
            border: 2px solid #e5e7eb;
        }

        .quick-action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            border-color: #f093fb;
        }

        .form-input {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
        }

        .form-input:focus {
            border-color: #f093fb;
            box-shadow: 0 0 0 4px rgba(240, 147, 251, 0.15);
        }

        .avatar-container {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.2rem;
        }

        /* Kanban board styles */
        .kanban-board {
            display: flex;
            gap: 20px;
            overflow-x: auto;
            padding: 20px 0;
        }

        .kanban-column {
            min-width: 300px;
            background: rgba(255, 255, 255, 0.9);
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.08);
        }

        .kanban-column-header {
            padding-bottom: 15px;
            margin-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .kanban-column-count {
            background: #f093fb;
            color: white;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: bold;
        }

        /* Activity timeline */
        .activity-timeline {
            position: relative;
        }

        .activity-timeline::before {
            content: '';
            position: absolute;
            left: 24px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, #f093fb, #f5576c);
            opacity: 0.3;
        }

        .activity-item {
            position: relative;
            padding-left: 50px;
            margin-bottom: 20px;
        }

        .activity-dot {
            position: absolute;
            left: 18px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            border: 3px solid white;
            box-shadow: 0 0 0 3px #f093fb;
        }

        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }

        ::-webkit-scrollbar-thumb {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            border-radius: 10px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(135deg, #f5576c 0%, #f093fb 100%);
        }
    </style>
</head>

<body class="py-8">

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-user-plus" title="Recruitment"></i>
        <i class="floating-icon fas fa-search" title="Search"></i>
        <i class="floating-icon fas fa-comments" title="Interview"></i>
        <i class="floating-icon fas fa-handshake" title="Offer"></i>
        <i class="floating-icon fas fa-file-contract" title="Contract"></i>
        <i class="floating-icon fas fa-bullhorn" title="Job Posting"></i>
        <i class="floating-icon fas fa-filter" title="Screening"></i>
    </div>

    <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
    <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>

    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-user-plus text-purple-600 mr-3"></i>Talent Acquisition
                </h1>
                <p class="text-gray-600">Manage job postings, candidates, interviews, and hiring pipelines</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="../human_resource.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to HR
                </a>
                <button onclick="openNewJobModal()"
                    class="px-6 py-2.5 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                    <i class="fas fa-plus mr-2"></i> New Job Posting
                </button>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="stats-card p-6"
                style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm opacity-90">Active Job Postings</p>
                        <p class="text-2xl font-bold mt-1"><?= $total_jobs ?></p>
                    </div>
                    <i class="fas fa-briefcase text-xl opacity-80"></i>
                </div>
                <div class="mt-4 text-sm opacity-90">
                    <i class="fas fa-arrow-up mr-1"></i> 3 new this week
                </div>
            </div>

            <div class="stats-card p-6 bg-white border border-gray-200">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Active Candidates</p>
                        <p class="text-2xl font-bold text-gray-800 mt-1"><?= $active_candidates ?></p>
                    </div>
                    <i class="fas fa-users text-purple-600 text-xl"></i>
                </div>
                <div class="mt-4 text-sm text-gray-500">
                    <i class="fas fa-clock mr-1"></i> 12 require follow-up
                </div>
            </div>

            <div class="stats-card p-6 bg-white border border-gray-200">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Upcoming Interviews</p>
                        <p class="text-2xl font-bold text-gray-800 mt-1"><?= $upcoming_interviews ?></p>
                    </div>
                    <i class="fas fa-calendar-alt text-blue-600 text-xl"></i>
                </div>
                <div class="mt-4 text-sm text-gray-500">
                    <i class="fas fa-exclamation-circle mr-1"></i> 3 tomorrow
                </div>
            </div>

            <div class="stats-card p-6 bg-white border border-gray-200">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Pending Offers</p>
                        <p class="text-2xl font-bold text-gray-800 mt-1"><?= $pending_offers ?></p>
                    </div>
                    <i class="fas fa-file-signature text-green-600 text-xl"></i>
                </div>
                <div class="mt-4 text-sm text-gray-500">
                    <i class="fas fa-hourglass-half mr-1"></i> 2 expire soon
                </div>
            </div>
        </div>

        <!-- Main Content Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Left Column: Quick Actions & Pipeline -->
            <div class="lg:col-span-2 space-y-8">
                <!-- Quick Actions -->
                <div class="recruitment-card p-6">
                    <div class="flex items-center mb-6">
                        <div class="section-icon bg-gradient-to-br from-purple-100 to-pink-300 text-purple-700">
                            <i class="fas fa-bolt"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Quick Actions</h2>
                            <p class="text-gray-600">Frequently used recruitment tasks</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                        <a href="job_postings.php?action=create"
                            class="quick-action-btn flex flex-col items-center justify-center text-center">
                            <div
                                class="w-12 h-12 rounded-full bg-gradient-to-br from-purple-500 to-pink-500 flex items-center justify-center mb-3">
                                <i class="fas fa-bullhorn text-white"></i>
                            </div>
                            <span class="font-medium text-gray-800">Post Job</span>
                            <span class="text-xs text-gray-500">Create new job</span>
                        </a>

                        <a href="candidates.php?action=add"
                            class="quick-action-btn flex flex-col items-center justify-center text-center">
                            <div
                                class="w-12 h-12 rounded-full bg-gradient-to-br from-blue-500 to-cyan-500 flex items-center justify-center mb-3">
                                <i class="fas fa-user-plus text-white"></i>
                            </div>
                            <span class="font-medium text-gray-800">Add Candidate</span>
                            <span class="text-xs text-gray-500">Manual entry</span>
                        </a>

                        <a href="#" onclick="openScheduleInterviewModal()"
                            class="quick-action-btn flex flex-col items-center justify-center text-center">
                            <div
                                class="w-12 h-12 rounded-full bg-gradient-to-br from-green-500 to-emerald-500 flex items-center justify-center mb-3">
                                <i class="fas fa-calendar-plus text-white"></i>
                            </div>
                            <span class="font-medium text-gray-800">Schedule Interview</span>
                            <span class="text-xs text-gray-500">Book meeting</span>
                        </a>

                        <a href="#" onclick="openSendOfferModal()"
                            class="quick-action-btn flex flex-col items-center justify-center text-center">
                            <div
                                class="w-12 h-12 rounded-full bg-gradient-to-br from-yellow-500 to-orange-500 flex items-center justify-center mb-3">
                                <i class="fas fa-file-signature text-white"></i>
                            </div>
                            <span class="font-medium text-gray-800">Send Offer</span>
                            <span class="text-xs text-gray-500">Prepare offer letter</span>
                        </a>

                        <a href="reports/recruitment_reports.php"
                            class="quick-action-btn flex flex-col items-center justify-center text-center">
                            <div
                                class="w-12 h-12 rounded-full bg-gradient-to-br from-red-500 to-pink-500 flex items-center justify-center mb-3">
                                <i class="fas fa-chart-bar text-white"></i>
                            </div>
                            <span class="font-medium text-gray-800">Reports</span>
                            <span class="text-xs text-gray-500">Analytics & metrics</span>
                        </a>

                        <a href="settings/recruitment_settings.php"
                            class="quick-action-btn flex flex-col items-center justify-center text-center">
                            <div
                                class="w-12 h-12 rounded-full bg-gradient-to-br from-gray-500 to-gray-700 flex items-center justify-center mb-3">
                                <i class="fas fa-cog text-white"></i>
                            </div>
                            <span class="font-medium text-gray-800">Settings</span>
                            <span class="text-xs text-gray-500">Configure pipeline</span>
                        </a>
                    </div>
                </div>

                <!-- Recruitment Pipeline (Kanban Board) -->
                <div class="recruitment-card p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div class="section-icon bg-gradient-to-br from-blue-100 to-cyan-300 text-blue-700">
                                <i class="fas fa-project-diagram"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Recruitment Pipeline</h2>
                                <p class="text-gray-600">Drag and drop candidates between stages</p>
                            </div>
                        </div>
                        <button onclick="refreshPipeline()"
                            class="px-4 py-2 text-sm bg-gray-100 hover:bg-gray-200 rounded-lg">
                            <i class="fas fa-redo mr-2"></i>Refresh
                        </button>
                    </div>

                    <div class="kanban-board">
                        <!-- Applied Stage -->
                        <div class="kanban-column">
                            <div class="kanban-column-header">
                                <div>
                                    <h3 class="font-bold text-gray-800">Applied</h3>
                                    <p class="text-xs text-gray-500">New applications</p>
                                </div>
                                <div class="kanban-column-count">8</div>
                            </div>
                            <div id="applied-column" class="min-h-96">
                                <!-- Candidate cards will be loaded here -->
                                <div class="candidate-card">
                                    <div class="flex items-center justify-between mb-2">
                                        <div class="flex items-center">
                                            <div class="avatar-container mr-3">
                                                JS
                                            </div>
                                            <div>
                                                <h4 class="font-semibold text-gray-800">John Smith</h4>
                                                <p class="text-xs text-gray-500">Software Engineer</p>
                                            </div>
                                        </div>
                                        <span class="status-badge bg-blue-100 text-blue-800">New</span>
                                    </div>
                                    <div class="text-xs text-gray-500 mb-2">
                                        <i class="fas fa-calendar mr-1"></i> Applied: 2 days ago
                                    </div>
                                    <div class="flex justify-between text-xs">
                                        <span class="text-gray-600">Source: LinkedIn</span>
                                        <button class="text-purple-600 hover:text-purple-800">
                                            <i class="fas fa-ellipsis-h"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Screening Stage -->
                        <div class="kanban-column">
                            <div class="kanban-column-header">
                                <div>
                                    <h3 class="font-bold text-gray-800">Screening</h3>
                                    <p class="text-xs text-gray-500">Review & assessment</p>
                                </div>
                                <div class="kanban-column-count">12</div>
                            </div>
                            <div id="screening-column" class="min-h-96">
                                <!-- Candidate cards -->
                            </div>
                        </div>

                        <!-- Interview Stage -->
                        <div class="kanban-column">
                            <div class="kanban-column-header">
                                <div>
                                    <h3 class="font-bold text-gray-800">Interview</h3>
                                    <p class="text-xs text-gray-500">Schedule & conduct</p>
                                </div>
                                <div class="kanban-column-count">6</div>
                            </div>
                            <div id="interview-column" class="min-h-96">
                                <!-- Candidate cards -->
                            </div>
                        </div>

                        <!-- Offer Stage -->
                        <div class="kanban-column">
                            <div class="kanban-column-header">
                                <div>
                                    <h3 class="font-bold text-gray-800">Offer</h3>
                                    <p class="text-xs text-gray-500">Negotiation & approval</p>
                                </div>
                                <div class="kanban-column-count">4</div>
                            </div>
                            <div id="offer-column" class="min-h-96">
                                <!-- Candidate cards -->
                            </div>
                        </div>

                        <!-- Hired Stage -->
                        <div class="kanban-column">
                            <div class="kanban-column-header">
                                <div>
                                    <h3 class="font-bold text-gray-800">Hired</h3>
                                    <p class="text-xs text-gray-500">Ready for onboarding</p>
                                </div>
                                <div class="kanban-column-count">3</div>
                            </div>
                            <div id="hired-column" class="min-h-96">
                                <!-- Candidate cards -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Recent Activity & Job Postings -->
            <div class="space-y-8">
                <!-- Recent Activity -->
                <div class="recruitment-card p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div class="section-icon bg-gradient-to-br from-green-100 to-emerald-300 text-green-700">
                                <i class="fas fa-history"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Recent Activity</h2>
                                <p class="text-gray-600">Latest recruitment actions</p>
                            </div>
                        </div>
                        <a href="activity/recruitment_activity.php"
                            class="text-sm text-purple-600 hover:text-purple-800">
                            View All <i class="fas fa-arrow-right ml-1"></i>
                        </a>
                    </div>

                    <div class="activity-timeline">
                        <?php foreach ($activities as $index => $activity): ?>
                            <div class="activity-item">
                                <div class="activity-dot" style="background: <?=
                                    strpos($activity['action'], 'applied') ? '#f093fb' :
                                    (strpos($activity['action'], 'interview') ? '#667eea' :
                                        (strpos($activity['action'], 'offer') ? '#10b981' :
                                            (strpos($activity['action'], 'hired') ? '#f59e0b' : '#8b5cf6')))
                                    ?>;"></div>
                                <div class="bg-gray-50 rounded-lg p-3">
                                    <p class="font-medium text-gray-800 text-sm">
                                        <?= htmlspecialchars($activity['action']) ?></p>
                                    <p class="text-xs text-gray-600"><?= htmlspecialchars($activity['name']) ?></p>
                                    <p class="text-xs text-gray-400 mt-1"><?= htmlspecialchars($activity['created_at']) ?>
                                    </p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Active Job Postings -->
                <div class="recruitment-card p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div class="section-icon bg-gradient-to-br from-orange-100 to-red-300 text-orange-700">
                                <i class="fas fa-bullhorn"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Active Jobs</h2>
                                <p class="text-gray-600">Currently hiring positions</p>
                            </div>
                        </div>
                        <a href="job_postings.php" class="text-sm text-purple-600 hover:text-purple-800">
                            View All <i class="fas fa-arrow-right ml-1"></i>
                        </a>
                    </div>

                    <div class="space-y-4">
                        <?php
                        // Sample job postings - in real app, fetch from database
                        $job_postings = [
                            ["title" => "Senior Software Engineer", "department" => "IT", "applicants" => 24, "status" => "active"],
                            ["title" => "Marketing Manager", "department" => "Marketing", "applicants" => 18, "status" => "active"],
                            ["title" => "HR Specialist", "department" => "HR", "applicants" => 15, "status" => "active"],
                            ["title" => "Sales Executive", "department" => "Sales", "applicants" => 32, "status" => "active"],
                        ];
                        ?>
                        <?php foreach ($job_postings as $job): ?>
                            <div class="border border-gray-200 rounded-lg p-4 hover:border-purple-300 transition-colors">
                                <div class="flex justify-between items-start mb-2">
                                    <h4 class="font-semibold text-gray-800"><?= $job['title'] ?></h4>
                                    <span class="text-xs px-2 py-1 rounded-full bg-green-100 text-green-800">
                                        <?= $job['status'] ?>
                                    </span>
                                </div>
                                <p class="text-sm text-gray-600 mb-3"><?= $job['department'] ?> Department</p>
                                <div class="flex justify-between items-center text-xs text-gray-500">
                                    <span><i class="fas fa-users mr-1"></i> <?= $job['applicants'] ?> applicants</span>
                                    <a href="job_postings.php?view=<?= urlencode($job['title']) ?>"
                                        class="text-purple-600 hover:text-purple-800">
                                        View details <i class="fas fa-chevron-right ml-1"></i>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Recruitment Metrics -->
                <div class="recruitment-card p-6">
                    <div class="flex items-center mb-6">
                        <div class="section-icon bg-gradient-to-br from-purple-100 to-pink-300 text-purple-700">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Recruitment Metrics</h2>
                            <p class="text-gray-600">This month's performance</p>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between text-sm mb-1">
                                <span class="text-gray-600">Time to Hire</span>
                                <span class="font-semibold">32 days</span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2">
                                <div class="bg-blue-600 h-2 rounded-full" style="width: 65%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between text-sm mb-1">
                                <span class="text-gray-600">Offer Acceptance Rate</span>
                                <span class="font-semibold">85%</span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2">
                                <div class="bg-green-600 h-2 rounded-full" style="width: 85%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between text-sm mb-1">
                                <span class="text-gray-600">Candidate Satisfaction</span>
                                <span class="font-semibold">4.2/5</span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2">
                                <div class="bg-yellow-600 h-2 rounded-full" style="width: 84%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between text-sm mb-1">
                                <span class="text-gray-600">Cost per Hire</span>
                                <span class="font-semibold">MWK 450,000</span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2">
                                <div class="bg-purple-600 h-2 rounded-full" style="width: 72%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- New Job Posting Modal -->
    <div id="newJobModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
            <div class="sticky top-0 bg-white border-b border-gray-200 p-6 flex justify-between items-center">
                <div>
                    <h3 class="text-xl font-bold text-gray-800">Create New Job Posting</h3>
                    <p class="text-gray-600">Fill in the job details below</p>
                </div>
                <button onclick="closeModal('newJobModal')" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>

            <form id="jobPostingForm" class="p-6 space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Job Title *</label>
                        <input type="text" required class="form-input w-full"
                            placeholder="e.g., Senior Software Engineer">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Department *</label>
                        <select required class="form-input w-full">
                            <option value="">Select Department</option>
                            <option value="IT">Information Technology</option>
                            <option value="HR">Human Resources</option>
                            <option value="Finance">Finance</option>
                            <option value="Marketing">Marketing</option>
                            <option value="Sales">Sales</option>
                            <option value="Operations">Operations</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Employment Type</label>
                        <select class="form-input w-full">
                            <option value="Full-time">Full-time</option>
                            <option value="Part-time">Part-time</option>
                            <option value="Contract">Contract</option>
                            <option value="Internship">Internship</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Location</label>
                        <input type="text" class="form-input w-full" placeholder="e.g., Lilongwe, Hybrid">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Job Description *</label>
                    <textarea required rows="4" class="form-input w-full"
                        placeholder="Detailed job description..."></textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Requirements *</label>
                    <textarea required rows="3" class="form-input w-full"
                        placeholder="Required skills and qualifications..."></textarea>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Salary Range</label>
                        <div class="flex gap-2">
                            <input type="number" class="form-input flex-1" placeholder="Min">
                            <input type="number" class="form-input flex-1" placeholder="Max">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Application Deadline</label>
                        <input type="date" class="form-input w-full">
                    </div>
                </div>

                <div class="flex justify-end gap-4 pt-6 border-t border-gray-200">
                    <button type="button" onclick="closeModal('newJobModal')"
                        class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-8 py-3 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-xl hover:opacity-90">
                        <i class="fas fa-paper-plane mr-2"></i> Publish Job
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Modal functions
        function openNewJobModal() {
            document.getElementById('newJobModal').classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function openScheduleInterviewModal() {
            alert('Schedule Interview modal would open here');
            // Implement similar modal for scheduling interviews
        }

        function openSendOfferModal() {
            alert('Send Offer modal would open here');
            // Implement similar modal for sending offers
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        // Form submission
        document.getElementById('jobPostingForm').addEventListener('submit', function (e) {
            e.preventDefault();
            // Submit form via AJAX or regular form submission
            alert('Job posting created successfully!');
            closeModal('newJobModal');
        });

        // Drag and drop for kanban board
        let draggedCard = null;

        function setupDragAndDrop() {
            const cards = document.querySelectorAll('.candidate-card');
            const columns = document.querySelectorAll('.kanban-column > div:last-child');

            cards.forEach(card => {
                card.setAttribute('draggable', 'true');

                card.addEventListener('dragstart', function () {
                    draggedCard = this;
                    setTimeout(() => {
                        this.style.opacity = '0.4';
                    }, 0);
                });

                card.addEventListener('dragend', function () {
                    setTimeout(() => {
                        draggedCard.style.opacity = '1';
                        draggedCard = null;
                    }, 0);
                });
            });

            columns.forEach(column => {
                column.addEventListener('dragover', function (e) {
                    e.preventDefault();
                    this.style.backgroundColor = 'rgba(240, 147, 251, 0.1)';
                });

                column.addEventListener('dragleave', function () {
                    this.style.backgroundColor = '';
                });

                column.addEventListener('drop', function (e) {
                    e.preventDefault();
                    this.style.backgroundColor = '';
                    if (draggedCard && draggedCard.parentNode !== this) {
                        this.appendChild(draggedCard);
                        // In real app, update candidate status via AJAX
                        console.log('Moved candidate to:', this.parentNode.querySelector('h3').textContent);
                    }
                });
            });
        }

        // Initialize on load
        document.addEventListener('DOMContentLoaded', function () {
            setupDragAndDrop();
            // Load candidate data via AJAX in real app
            loadPipelineData();
        });

        function loadPipelineData() {
            // In real app, fetch candidates for each pipeline stage via AJAX
            console.log('Loading pipeline data...');
        }

        function refreshPipeline() {
            // In real app, refresh pipeline data
            console.log('Refreshing pipeline...');
            location.reload(); // Simple refresh for demo
        }

        // Close modal on ESC key
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeModal('newJobModal');
            }
        });

        // Close modal when clicking outside
        document.addEventListener('click', function (e) {
            if (e.target.id === 'newJobModal') {
                closeModal('newJobModal');
            }
        });
    </script>

</body>

</html>