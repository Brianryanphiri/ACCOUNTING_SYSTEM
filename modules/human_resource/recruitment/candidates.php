<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Candidates - AccuFlow";
$activeSection = 'human_resource';

// Get user data
$user_id = $_SESSION['user_id'];
$user_stmt = $conn->prepare("SELECT username, email, first_name, last_name FROM users WHERE id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$user_data = $user_result->fetch_assoc();
$display_name = !empty($user_data['first_name']) ? $user_data['first_name'] . ' ' . $user_data['last_name'] : $user_data['username'];

// FIRST: Remove foreign key constraint if it exists
try {
    // Get foreign key constraint name
    $fk_query = $conn->query("
        SELECT CONSTRAINT_NAME 
        FROM information_schema.KEY_COLUMN_USAGE 
        WHERE TABLE_NAME = 'candidates' 
        AND TABLE_SCHEMA = DATABASE()
        AND REFERENCED_TABLE_NAME IS NOT NULL
    ");
    
    if ($fk_query && $fk_query->num_rows > 0) {
        $fk_row = $fk_query->fetch_assoc();
        $fk_name = $fk_row['CONSTRAINT_NAME'];
        // Drop the foreign key constraint
        $conn->query("ALTER TABLE candidates DROP FOREIGN KEY IF EXISTS $fk_name");
    }
    
    // Also make sure job_posting_id can be NULL
    $conn->query("ALTER TABLE candidates MODIFY COLUMN job_posting_id INT NULL");
    
} catch (Exception $e) {
    error_log("Foreign key removal error: " . $e->getMessage());
}

// Check if candidates table exists, if not create it WITHOUT foreign key
try {
    $check_table = $conn->query("SHOW TABLES LIKE 'candidates'");
    if ($check_table->num_rows == 0) {
        // Create candidates table WITHOUT foreign key constraint
        $create_table_sql = "
        CREATE TABLE candidates (
            id INT PRIMARY KEY AUTO_INCREMENT,
            candidate_code VARCHAR(20) UNIQUE,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            email VARCHAR(255) UNIQUE NOT NULL,
            phone VARCHAR(20),
            location VARCHAR(255),
            resume_path VARCHAR(500),
            cover_letter TEXT,
            source ENUM('LinkedIn', 'Website', 'Referral', 'Job Board', 'Direct Application', 'Other') DEFAULT 'Website',
            status ENUM('Applied', 'Screening', 'Interview', 'Offer', 'Hired', 'Rejected', 'Withdrawn') DEFAULT 'Applied',
            current_stage VARCHAR(50),
            job_posting_id INT NULL,
            applied_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )";
        $conn->query($create_table_sql);

        // Insert sample data
        $sample_candidates = [
            ["candidate_code" => "CAN-2024-001", "first_name" => "John", "last_name" => "Smith", "email" => "john.smith@email.com", "phone" => "+265 888 123456", "location" => "Lilongwe", "status" => "Applied", "source" => "LinkedIn"],
            ["candidate_code" => "CAN-2024-002", "first_name" => "Sarah", "last_name" => "Johnson", "email" => "sarah.j@email.com", "phone" => "+265 887 654321", "location" => "Blantyre", "status" => "Screening", "source" => "Website"],
            ["candidate_code" => "CAN-2024-003", "first_name" => "Michael", "last_name" => "Brown", "email" => "michael.b@email.com", "phone" => "+265 886 789012", "location" => "Mzuzu", "status" => "Interview", "source" => "Referral"],
            ["candidate_code" => "CAN-2024-004", "first_name" => "Emily", "last_name" => "Davis", "email" => "emily.d@email.com", "phone" => "+265 885 345678", "location" => "Lilongwe", "status" => "Offer", "source" => "Job Board"],
            ["candidate_code" => "CAN-2024-005", "first_name" => "David", "last_name" => "Wilson", "email" => "david.w@email.com", "phone" => "+265 884 901234", "location" => "Blantyre", "status" => "Hired", "source" => "Direct Application"],
        ];

        foreach ($sample_candidates as $candidate) {
            $stmt = $conn->prepare("INSERT INTO candidates (candidate_code, first_name, last_name, email, phone, location, status, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssss", $candidate['candidate_code'], $candidate['first_name'], $candidate['last_name'], $candidate['email'], $candidate['phone'], $candidate['location'], $candidate['status'], $candidate['source']);
            $stmt->execute();
        }
    }
} catch (Exception $e) {
    error_log("Candidates table error: " . $e->getMessage());
}

// Handle actions
$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? '';

// Delete candidate
if ($action == 'delete' && $id) {
    $delete_stmt = $conn->prepare("DELETE FROM candidates WHERE id = ?");
    $delete_stmt->bind_param("i", $id);
    if ($delete_stmt->execute()) {
        $_SESSION['success_message'] = "Candidate deleted successfully!";
    } else {
        $_SESSION['error_message'] = "Failed to delete candidate.";
    }
    header("Location: candidates.php");
    exit;
}

// Change candidate status
if ($action == 'change_status' && $id) {
    $status = $_GET['status'] ?? '';
    if (in_array($status, ['Applied', 'Screening', 'Interview', 'Offer', 'Hired', 'Rejected', 'Withdrawn'])) {
        $status_stmt = $conn->prepare("UPDATE candidates SET status = ? WHERE id = ?");
        $status_stmt->bind_param("si", $status, $id);
        if ($status_stmt->execute()) {
            $_SESSION['success_message'] = "Candidate status updated successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to update status.";
        }
        header("Location: candidates.php");
        exit;
    }
}

// Get filter parameters
$filter_status = $_GET['status'] ?? '';
$filter_source = $_GET['source'] ?? '';
$filter_search = $_GET['search'] ?? '';

// Build query with filters
$query = "SELECT * FROM candidates WHERE 1=1";
$params = [];
$types = "";

if ($filter_status) {
    $query .= " AND status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if ($filter_source) {
    $query .= " AND source = ?";
    $params[] = $filter_source;
    $types .= "s";
}

if ($filter_search) {
    $query .= " AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR candidate_code LIKE ?)";
    $search_param = "%$filter_search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "ssss";
}

$query .= " ORDER BY applied_date DESC";

// Get candidates
$stmt = $conn->prepare($query);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$candidates = $result->fetch_all(MYSQLI_ASSOC);

// Get statistics
$stats_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Applied' THEN 1 ELSE 0 END) as applied,
        SUM(CASE WHEN status = 'Screening' THEN 1 ELSE 0 END) as screening,
        SUM(CASE WHEN status = 'Interview' THEN 1 ELSE 0 END) as interview,
        SUM(CASE WHEN status = 'Offer' THEN 1 ELSE 0 END) as offer,
        SUM(CASE WHEN status = 'Hired' THEN 1 ELSE 0 END) as hired,
        SUM(CASE WHEN status IN ('Applied', 'Screening', 'Interview', 'Offer') THEN 1 ELSE 0 END) as active
    FROM candidates
");
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();

// Get unique sources for filter
$source_stmt = $conn->prepare("SELECT DISTINCT source FROM candidates WHERE source IS NOT NULL ORDER BY source");
$source_stmt->execute();
$source_result = $source_stmt->get_result();
$sources = $source_result->fetch_all(MYSQLI_ASSOC);

// Get job postings for linking
try {
    $jobs_stmt = $conn->prepare("SELECT id, job_title FROM job_postings WHERE status = 'Published' ORDER BY job_title");
    $jobs_stmt->execute();
    $jobs_result = $jobs_stmt->get_result();
    $job_postings = $jobs_result->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    $job_postings = [];
    error_log("Job postings fetch error: " . $e->getMessage());
}

// Check for messages from session
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);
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

        /* Candidates themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.12'%3E%3Cpath d='M60 20 L100 60 L60 100 L20 60 Z' fill='none' stroke='%23f093fb' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='25' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Cpath d='M40 40 L80 80 M80 40 L40 80' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Icons */
        .floating-icons {
            position: fixed;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.12;
            color: #f093fb;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) { top: 5%; left: 8%; animation-delay: 0s; color: #f093fb; font-size: 3rem; }
        .floating-icon:nth-child(2) { top: 15%; right: 12%; animation-delay: -3s; color: #f5576c; font-size: 2.8rem; }
        .floating-icon:nth-child(3) { bottom: 25%; left: 10%; animation-delay: -5s; color: #667eea; font-size: 3.2rem; }
        .floating-icon:nth-child(4) { top: 35%; right: 15%; animation-delay: -7s; color: #10b981; font-size: 2.6rem; }
        .floating-icon:nth-child(5) { bottom: 15%; right: 8%; animation-delay: -9s; color: #f59e0b; font-size: 3rem; }

        @keyframes float {
            0% { transform: translateY(0px) rotate(0deg) scale(1); }
            25% { transform: translateY(-25px) rotate(90deg) scale(1.05); }
            50% { transform: translateY(0px) rotate(180deg) scale(1); }
            75% { transform: translateY(25px) rotate(270deg) scale(1.05); }
            100% { transform: translateY(0px) rotate(360deg) scale(1); }
        }

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Card styling */
        .candidate-card {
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

        .candidate-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .candidate-card::before {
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

        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .status-applied { background: #dbeafe; color: #1e40af; }
        .status-screening { background: #fef3c7; color: #92400e; }
        .status-interview { background: #e0e7ff; color: #3730a3; }
        .status-offer { background: #d1fae5; color: #065f46; }
        .status-hired { background: #dcfce7; color: #166534; }
        .status-rejected { background: #fee2e2; color: #991b1b; }
        .status-withdrawn { background: #f3f4f6; color: #4b5563; }

        .source-badge {
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 500;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #475569;
        }

        .avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.2rem;
        }

        .action-btn {
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1px solid #e5e7eb;
            background: white;
        }

        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .btn-view { color: #3b82f6; border-color: #bfdbfe; }
        .btn-view:hover { background: #eff6ff; }

        .btn-edit { color: #f59e0b; border-color: #fde68a; }
        .btn-edit:hover { background: #fffbeb; }

        .btn-delete { color: #ef4444; border-color: #fecaca; }
        .btn-delete:hover { background: #fef2f2; }

        .btn-contact { color: #10b981; border-color: #a7f3d0; }
        .btn-contact:hover { background: #ecfdf5; }

        .btn-schedule { color: #8b5cf6; border-color: #ddd6fe; }
        .btn-schedule:hover { background: #f5f3ff; }

        /* Pipeline visualization */
        .pipeline-container {
            display: flex;
            justify-content: space-between;
            background: white;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 30px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.08);
        }

        .pipeline-stage {
            flex: 1;
            text-align: center;
            padding: 15px;
            position: relative;
        }

        .pipeline-stage:not(:last-child)::after {
            content: '';
            position: absolute;
            right: -10px;
            top: 50%;
            width: 20px;
            height: 2px;
            background: #e5e7eb;
            transform: translateY(-50%);
        }

        .stage-count {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 10px;
            font-weight: bold;
            font-size: 16px;
            color: white;
        }

        .stage-label {
            font-size: 12px;
            color: #6b7280;
            margin-top: 5px;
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

        /* Modal styling */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
            display: none;
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 800px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            animation: modalSlideIn 0.3s ease;
        }

        @keyframes modalSlideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        /* Timeline for candidate activities */
        .timeline {
            position: relative;
            padding-left: 30px;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 15px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, #f093fb, #f5576c);
            opacity: 0.3;
        }

        .timeline-item {
            position: relative;
            margin-bottom: 20px;
        }

        .timeline-dot {
            position: absolute;
            left: -30px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            border: 3px solid white;
            box-shadow: 0 0 0 3px #f093fb;
        }

        /* File upload styling */
        .file-upload {
            border: 2px dashed #d1d5db;
            border-radius: 12px;
            padding: 30px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .file-upload:hover {
            border-color: #f093fb;
            background: #fdf4ff;
        }

        .file-upload i {
            font-size: 3rem;
            color: #f093fb;
            margin-bottom: 15px;
        }

        /* Form input styling */
        .form-input {
            width: 100%;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            transition: all 0.3s ease;
        }

        .form-input:focus {
            border-color: #f093fb;
            box-shadow: 0 0 0 4px rgba(240, 147, 251, 0.15);
            outline: none;
        }

        /* Animation for notifications */
        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        .animate-slideIn {
            animation: slideIn 0.3s ease;
        }
    </style>
</head>

<body class="py-8">
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-user-tie" title="Candidate"></i>
        <i class="floating-icon fas fa-search" title="Search"></i>
        <i class="floating-icon fas fa-comments" title="Interview"></i>
        <i class="floating-icon fas fa-file-alt" title="Resume"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
    </div>

    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-users text-purple-600 mr-3"></i>Candidates Management
                </h1>
                <p class="text-gray-600">Manage job applicants and track candidate pipelines</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="talent_acquisition.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Talent
                </a>
                <button onclick="openAddCandidateModal()"
                    class="px-6 py-2.5 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                    <i class="fas fa-user-plus mr-2"></i> Add Candidate
                </button>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="stats-card p-6" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm opacity-90">Total Candidates</p>
                        <p class="text-2xl font-bold mt-1"><?= $stats['total'] ?? 0 ?></p>
                    </div>
                    <i class="fas fa-users text-xl opacity-80"></i>
                </div>
                <div class="mt-4 text-sm opacity-90">
                    <i class="fas fa-chart-line mr-1"></i> All candidates
                </div>
            </div>

            <div class="stats-card p-6 bg-white border border-gray-200">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Active Candidates</p>
                        <p class="text-2xl font-bold text-gray-800 mt-1"><?= $stats['active'] ?? 0 ?></p>
                    </div>
                    <i class="fas fa-user-clock text-blue-600 text-xl"></i>
                </div>
                <div class="mt-4 text-sm text-gray-500">
                    <i class="fas fa-running mr-1"></i> In recruitment process
                </div>
            </div>

            <div class="stats-card p-6 bg-white border border-gray-200">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">In Interview</p>
                        <p class="text-2xl font-bold text-gray-800 mt-1"><?= $stats['interview'] ?? 0 ?></p>
                    </div>
                    <i class="fas fa-comments text-green-600 text-xl"></i>
                </div>
                <div class="mt-4 text-sm text-gray-500">
                    <i class="fas fa-calendar-check mr-1"></i> Scheduled interviews
                </div>
            </div>

            <div class="stats-card p-6 bg-white border border-gray-200">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Hired</p>
                        <p class="text-2xl font-bold text-gray-800 mt-1"><?= $stats['hired'] ?? 0 ?></p>
                    </div>
                    <i class="fas fa-user-check text-purple-600 text-xl"></i>
                </div>
                <div class="mt-4 text-sm text-gray-500">
                    <i class="fas fa-trophy mr-1"></i> Successful hires
                </div>
            </div>
        </div>

        <!-- Recruitment Pipeline Visualization -->
        <div class="candidate-card p-6 mb-8">
            <div class="flex items-center mb-6">
                <div class="section-icon bg-gradient-to-br from-purple-100 to-pink-300 text-purple-700">
                    <i class="fas fa-project-diagram"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Recruitment Pipeline</h2>
                    <p class="text-gray-600">Candidate distribution across stages</p>
                </div>
            </div>

            <div class="pipeline-container">
                <div class="pipeline-stage">
                    <div class="stage-count" style="background: #3b82f6;"><?= $stats['applied'] ?? 0 ?></div>
                    <div class="font-semibold text-gray-800">Applied</div>
                    <div class="stage-label">New Applications</div>
                </div>
                <div class="pipeline-stage">
                    <div class="stage-count" style="background: #f59e0b;"><?= $stats['screening'] ?? 0 ?></div>
                    <div class="font-semibold text-gray-800">Screening</div>
                    <div class="stage-label">Resume Review</div>
                </div>
                <div class="pipeline-stage">
                    <div class="stage-count" style="background: #10b981;"><?= $stats['interview'] ?? 0 ?></div>
                    <div class="font-semibold text-gray-800">Interview</div>
                    <div class="stage-label">Meetings Scheduled</div>
                </div>
                <div class="pipeline-stage">
                    <div class="stage-count" style="background: #8b5cf6;"><?= $stats['offer'] ?? 0 ?></div>
                    <div class="font-semibold text-gray-800">Offer</div>
                    <div class="stage-label">Negotiation Phase</div>
                </div>
                <div class="pipeline-stage">
                    <div class="stage-count" style="background: #059669;"><?= $stats['hired'] ?? 0 ?></div>
                    <div class="font-semibold text-gray-800">Hired</div>
                    <div class="stage-label">Onboarding Ready</div>
                </div>
            </div>
        </div>

        <!-- Filters Card -->
        <div class="candidate-card p-6 mb-8">
            <div class="flex items-center mb-6">
                <div class="section-icon bg-gradient-to-br from-blue-100 to-indigo-300 text-blue-700">
                    <i class="fas fa-filter"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Filters & Search</h2>
                    <p class="text-gray-600">Refine candidates list</p>
                </div>
            </div>

            <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                    <select name="status" class="form-input">
                        <option value="">All Status</option>
                        <option value="Applied" <?= $filter_status == 'Applied' ? 'selected' : '' ?>>Applied</option>
                        <option value="Screening" <?= $filter_status == 'Screening' ? 'selected' : '' ?>>Screening</option>
                        <option value="Interview" <?= $filter_status == 'Interview' ? 'selected' : '' ?>>Interview</option>
                        <option value="Offer" <?= $filter_status == 'Offer' ? 'selected' : '' ?>>Offer</option>
                        <option value="Hired" <?= $filter_status == 'Hired' ? 'selected' : '' ?>>Hired</option>
                        <option value="Rejected" <?= $filter_status == 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                        <option value="Withdrawn" <?= $filter_status == 'Withdrawn' ? 'selected' : '' ?>>Withdrawn</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Source</label>
                    <select name="source" class="form-input">
                        <option value="">All Sources</option>
                        <?php foreach ($sources as $source): ?>
                            <option value="<?= htmlspecialchars($source['source']) ?>" <?= $filter_source == $source['source'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($source['source']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Search</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($filter_search) ?>" 
                           class="form-input" placeholder="Name, email, or candidate code">
                </div>

                <div class="md:col-span-3 flex gap-3">
                    <button type="submit" 
                            class="flex-1 px-6 py-3 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center justify-center">
                        <i class="fas fa-search mr-2"></i> Apply Filters
                    </button>
                    <a href="candidates.php" 
                       class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium flex items-center justify-center">
                        <i class="fas fa-redo mr-2"></i> Reset
                    </a>
                </div>
            </form>
        </div>

        <!-- Candidates List -->
        <div class="candidate-card p-6">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center">
                    <div class="section-icon bg-gradient-to-br from-green-100 to-emerald-300 text-green-700">
                        <i class="fas fa-list"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">All Candidates</h2>
                        <p class="text-gray-600">Showing <?= count($candidates) ?> candidate<?= count($candidates) != 1 ? 's' : '' ?></p>
                    </div>
                </div>
                <div class="flex items-center space-x-3">
                    <button onclick="exportCandidates()" 
                            class="px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-lg text-gray-700 font-medium flex items-center">
                        <i class="fas fa-download mr-2"></i> Export
                    </button>
                    <button onclick="bulkActions()" 
                            class="px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-lg text-gray-700 font-medium flex items-center">
                        <i class="fas fa-tasks mr-2"></i> Bulk Actions
                    </button>
                </div>
            </div>

            <?php if ($success_message): ?>
                <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg animate-slideIn">
                    <div class="flex items-center">
                        <i class="fas fa-check-circle text-green-600 mr-3"></i>
                        <span class="text-green-800"><?= $success_message ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($error_message): ?>
                <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg animate-slideIn">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-circle text-red-600 mr-3"></i>
                        <span class="text-red-800"><?= $error_message ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (empty($candidates)): ?>
                <div class="text-center py-12">
                    <i class="fas fa-user-slash text-gray-300 text-6xl mb-4"></i>
                    <h3 class="text-xl font-semibold text-gray-700 mb-2">No Candidates Found</h3>
                    <p class="text-gray-500 mb-6"><?= $filter_search || $filter_status || $filter_source ? 'Try changing your filters.' : 'Add your first candidate to get started.' ?></p>
                    <?php if (!($filter_search || $filter_status || $filter_source)): ?>
                        <button onclick="openAddCandidateModal()"
                                class="px-6 py-3 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium inline-flex items-center">
                            <i class="fas fa-user-plus mr-2"></i> Add First Candidate
                        </button>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Candidate</th>
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Contact</th>
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Status</th>
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Source</th>
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Applied Date</th>
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($candidates as $candidate): ?>
                                <tr class="border-b border-gray-100 hover:bg-gray-50 transition-colors">
                                    <td class="py-4 px-4">
                                        <div class="flex items-center">
                                            <div class="avatar mr-3">
                                                <?= strtoupper(substr($candidate['first_name'], 0, 1) . substr($candidate['last_name'], 0, 1)) ?>
                                            </div>
                                            <div>
                                                <div class="font-semibold text-gray-800">
                                                    <?= htmlspecialchars($candidate['first_name'] . ' ' . $candidate['last_name']) ?>
                                                </div>
                                                <div class="text-sm text-gray-500"><?= htmlspecialchars($candidate['candidate_code']) ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="space-y-1">
                                            <div class="flex items-center text-sm">
                                                <i class="fas fa-envelope text-gray-400 mr-2"></i>
                                                <?= htmlspecialchars($candidate['email']) ?>
                                            </div>
                                            <?php if ($candidate['phone']): ?>
                                                <div class="flex items-center text-sm">
                                                    <i class="fas fa-phone text-gray-400 mr-2"></i>
                                                    <?= htmlspecialchars($candidate['phone']) ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($candidate['location']): ?>
                                                <div class="flex items-center text-sm">
                                                    <i class="fas fa-map-marker-alt text-gray-400 mr-2"></i>
                                                    <?= htmlspecialchars($candidate['location']) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <?php
                                        $status_class = 'status-' . strtolower($candidate['status']);
                                        ?>
                                        <span class="status-badge <?= $status_class ?>">
                                            <i class="fas fa-circle" style="font-size: 8px;"></i>
                                            <?= htmlspecialchars($candidate['status']) ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-4">
                                        <span class="source-badge">
                                            <?= htmlspecialchars($candidate['source']) ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="text-gray-700">
                                            <?= date('M d, Y', strtotime($candidate['applied_date'])) ?>
                                        </div>
                                        <div class="text-xs text-gray-500">
                                            <?= date('h:i A', strtotime($candidate['applied_date'])) ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="flex items-center gap-2">
                                            <button onclick="viewCandidate(<?= $candidate['id'] ?>)" class="action-btn btn-view" title="View">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button onclick="editCandidate(<?= $candidate['id'] ?>)" class="action-btn btn-edit" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button onclick="scheduleInterview(<?= $candidate['id'] ?>)" class="action-btn btn-schedule" title="Schedule Interview">
                                                <i class="fas fa-calendar-plus"></i>
                                            </button>
                                            <a href="?action=delete&id=<?= $candidate['id'] ?>" 
                                               onclick="return confirm('Are you sure you want to delete this candidate?')"
                                               class="action-btn btn-delete" title="Delete">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="flex justify-between items-center mt-8 pt-6 border-t border-gray-200">
                    <div class="text-sm text-gray-600">
                        Showing <?= count($candidates) ?> of <?= $stats['total'] ?? 0 ?> candidates
                    </div>
                    <div class="flex gap-2">
                        <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <button class="px-4 py-2 bg-purple-600 text-white rounded-lg">1</button>
                        <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">2</button>
                        <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">3</button>
                        <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Add/Edit Candidate Modal -->
    <div id="candidateModal" class="modal-overlay">
        <div class="modal-content w-11/12 md:w-3/4 lg:w-2/3 xl:w-1/2">
            <div class="sticky top-0 bg-white border-b border-gray-200 p-6 flex justify-between items-center z-10">
                <div>
                    <h3 class="text-xl font-bold text-gray-800" id="modalTitle">Add New Candidate</h3>
                    <p class="text-gray-600" id="modalSubtitle">Enter candidate information</p>
                </div>
                <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>

            <form id="candidateForm" method="POST" action="process_candidate.php" enctype="multipart/form-data" class="p-6 space-y-6">
                <input type="hidden" id="candidateId" name="id">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">First Name *</label>
                        <input type="text" name="first_name" required class="form-input" placeholder="John">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Last Name *</label>
                        <input type="text" name="last_name" required class="form-input" placeholder="Smith">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Email Address *</label>
                        <input type="email" name="email" required class="form-input" placeholder="john.smith@email.com">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Phone Number</label>
                        <input type="tel" name="phone" class="form-input" placeholder="+265 XXX XXX XXX">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Location</label>
                        <input type="text" name="location" class="form-input" placeholder="City, Country">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Source *</label>
                        <select name="source" required class="form-input">
                            <option value="">Select Source</option>
                            <option value="LinkedIn">LinkedIn</option>
                            <option value="Website">Company Website</option>
                            <option value="Referral">Employee Referral</option>
                            <option value="Job Board">Job Board</option>
                            <option value="Direct Application">Direct Application</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Linked Job Posting</label>
                    <select name="job_posting_id" class="form-input">
                        <option value="">Select Job (Optional)</option>
                        <?php foreach ($job_postings as $job): ?>
                            <option value="<?= $job['id'] ?>"><?= htmlspecialchars($job['job_title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Resume/CV</label>
                    <div class="file-upload" onclick="document.getElementById('resume').click()">
                        <i class="fas fa-file-pdf"></i>
                        <p class="text-gray-600 mb-2">Click to upload resume</p>
                        <p class="text-xs text-gray-500">Supports PDF, DOC, DOCX (Max 5MB)</p>
                        <input type="file" id="resume" name="resume" accept=".pdf,.doc,.docx" class="hidden">
                    </div>
                    <div id="resumePreview" class="mt-2 hidden"></div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Cover Letter</label>
                    <textarea name="cover_letter" rows="4" class="form-input" placeholder="Optional cover letter..."></textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Initial Status *</label>
                    <select name="status" required class="form-input">
                        <option value="Applied">Applied</option>
                        <option value="Screening">Screening</option>
                        <option value="Interview">Interview</option>
                        <option value="Offer">Offer</option>
                        <option value="Hired">Hired</option>
                        <option value="Rejected">Rejected</option>
                        <option value="Withdrawn">Withdrawn</option>
                    </select>
                </div>

                <div class="flex justify-end gap-4 pt-6 border-t border-gray-200">
                    <button type="button" onclick="closeModal()"
                            class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="submit"
                            class="px-8 py-3 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-xl hover:opacity-90">
                        <i class="fas fa-save mr-2"></i> Save Candidate
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Candidate Modal -->
    <div id="viewCandidateModal" class="modal-overlay">
        <div class="modal-content w-11/12 md:w-3/4 lg:w-2/3">
            <div class="sticky top-0 bg-white border-b border-gray-200 p-6 flex justify-between items-center z-10">
                <div>
                    <h3 class="text-xl font-bold text-gray-800" id="viewCandidateTitle">Candidate Profile</h3>
                    <p class="text-gray-600" id="viewCandidateSubtitle"></p>
                </div>
                <div class="flex items-center gap-3">
                    <button onclick="printCandidate()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-lg">
                        <i class="fas fa-print"></i>
                    </button>
                    <button onclick="closeViewCandidateModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-2xl"></i>
                    </button>
                </div>
            </div>

            <div class="p-6 space-y-6" id="viewCandidateContent">
                <!-- Content loaded via JavaScript -->
            </div>
        </div>
    </div>

    <!-- Schedule Interview Modal -->
    <div id="scheduleModal" class="modal-overlay">
        <div class="modal-content w-11/12 md:w-2/3 lg:w-1/2">
            <div class="sticky top-0 bg-white border-b border-gray-200 p-6 flex justify-between items-center z-10">
                <div>
                    <h3 class="text-xl font-bold text-gray-800">Schedule Interview</h3>
                    <p class="text-gray-600">Set up interview details</p>
                </div>
                <button onclick="closeScheduleModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>

            <form id="scheduleForm" class="p-6 space-y-6">
                <input type="hidden" id="interviewCandidateId">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Interview Date *</label>
                        <input type="date" required class="form-input">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Time *</label>
                        <input type="time" required class="form-input">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Interview Type *</label>
                    <select required class="form-input">
                        <option value="">Select Type</option>
                        <option value="Phone">Phone Screen</option>
                        <option value="Video">Video Conference</option>
                        <option value="In-person">In-person</option>
                        <option value="Panel">Panel Interview</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Interviewers</label>
                    <input type="text" class="form-input" placeholder="Enter interviewer names (comma separated)">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Location / Meeting Link</label>
                    <input type="text" class="form-input" placeholder="Physical address or video call link">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Notes / Agenda</label>
                    <textarea rows="4" class="form-input" placeholder="Interview agenda or special notes..."></textarea>
                </div>

                <div class="flex justify-end gap-4 pt-6 border-t border-gray-200">
                    <button type="button" onclick="closeScheduleModal()"
                            class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="submit"
                            class="px-8 py-3 bg-gradient-to-r from-green-600 to-emerald-600 text-white rounded-xl hover:opacity-90">
                        <i class="fas fa-calendar-check mr-2"></i> Schedule Interview
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Scripts -->
    <script>
        // Modal functions
        function openAddCandidateModal() {
            document.getElementById('modalTitle').textContent = 'Add New Candidate';
            document.getElementById('modalSubtitle').textContent = 'Enter candidate information';
            document.getElementById('candidateForm').reset();
            document.getElementById('candidateId').value = '';
            document.getElementById('resumePreview').classList.add('hidden');
            document.getElementById('candidateModal').style.display = 'flex';
        }

        function editCandidate(id) {
            // In real app, fetch candidate data via AJAX
            document.getElementById('modalTitle').textContent = 'Edit Candidate';
            document.getElementById('modalSubtitle').textContent = 'Update candidate information';
            document.getElementById('candidateId').value = id;
            
            // Sample data - in real app, fetch from server
            const sampleData = {
                first_name: "John",
                last_name: "Smith",
                email: "john.smith@email.com",
                phone: "+265 888 123456",
                location: "Lilongwe",
                source: "LinkedIn",
                status: "Applied",
                cover_letter: "I am excited to apply for this position..."
            };
            
            // Populate form
            Object.keys(sampleData).forEach(key => {
                const element = document.querySelector(`[name="${key}"]`);
                if (element) {
                    element.value = sampleData[key];
                }
            });
            
            document.getElementById('candidateModal').style.display = 'flex';
        }

        function viewCandidate(id) {
            // In real app, fetch candidate data via AJAX
            const candidateData = {
                candidate_code: "CAN-2024-001",
                first_name: "John",
                last_name: "Smith",
                full_name: "John Smith",
                email: "john.smith@email.com",
                phone: "+265 888 123456",
                location: "Lilongwe, Malawi",
                source: "LinkedIn",
                status: "Applied",
                cover_letter: "Dear Hiring Manager,\n\nI am writing to express my interest in the Senior Software Engineer position...",
                applied_date: "2024-01-15 14:30:00",
                job_posting: "Senior Software Engineer",
                notes: [
                    { date: "2024-01-16", note: "Initial screening completed", author: "HR Team" },
                    { date: "2024-01-18", note: "Technical assessment scheduled", author: "IT Department" }
                ]
            };
            
            document.getElementById('viewCandidateTitle').textContent = candidateData.full_name;
            document.getElementById('viewCandidateSubtitle').textContent = `Candidate Code: ${candidateData.candidate_code}`;
            
            const content = `
                <div class="space-y-6">
                    <!-- Header Info -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="bg-gradient-to-r from-purple-50 to-pink-50 p-4 rounded-lg">
                            <div class="text-sm text-gray-500">Contact Email</div>
                            <div class="font-semibold truncate">${candidateData.email}</div>
                        </div>
                        <div class="bg-gradient-to-r from-blue-50 to-indigo-50 p-4 rounded-lg">
                            <div class="text-sm text-gray-500">Phone</div>
                            <div class="font-semibold">${candidateData.phone}</div>
                        </div>
                        <div class="bg-gradient-to-r from-green-50 to-emerald-50 p-4 rounded-lg">
                            <div class="text-sm text-gray-500">Location</div>
                            <div class="font-semibold">${candidateData.location}</div>
                        </div>
                    </div>
                    
                    <!-- Status & Source -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="p-4 rounded-lg border border-gray-200">
                            <div class="text-sm text-gray-500">Status</div>
                            <div class="mt-2">
                                <span class="status-badge status-applied">
                                    <i class="fas fa-circle" style="font-size: 8px;"></i>
                                    ${candidateData.status}
                                </span>
                            </div>
                        </div>
                        <div class="p-4 rounded-lg border border-gray-200">
                            <div class="text-sm text-gray-500">Source</div>
                            <div class="mt-2">
                                <span class="source-badge">${candidateData.source}</span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Applied Date & Linked Job -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="p-4 rounded-lg border border-gray-200">
                            <div class="text-sm text-gray-500">Applied Date</div>
                            <div class="font-semibold">${formatDateTime(candidateData.applied_date)}</div>
                        </div>
                        <div class="p-4 rounded-lg border border-gray-200">
                            <div class="text-sm text-gray-500">Linked Job</div>
                            <div class="font-semibold">${candidateData.job_posting || 'Not linked'}</div>
                        </div>
                    </div>
                    
                    <!-- Cover Letter -->
                    <div>
                        <h4 class="text-lg font-semibold text-gray-800 mb-3">Cover Letter</h4>
                        <div class="bg-gray-50 p-4 rounded-lg whitespace-pre-line">${candidateData.cover_letter || 'No cover letter provided.'}</div>
                    </div>
                    
                    <!-- Activity Timeline -->
                    <div>
                        <h4 class="text-lg font-semibold text-gray-800 mb-3">Activity Timeline</h4>
                        <div class="timeline">
                            ${candidateData.notes.map(note => `
                                <div class="timeline-item">
                                    <div class="timeline-dot"></div>
                                    <div class="bg-gray-50 rounded-lg p-3">
                                        <p class="font-medium text-gray-800">${note.note}</p>
                                        <div class="flex justify-between text-xs text-gray-500 mt-1">
                                            <span>${note.author}</span>
                                            <span>${note.date}</span>
                                        </div>
                                    </div>
                                </div>
                            `).join('')}
                        </div>
                    </div>
                    
                    <!-- Actions -->
                    <div class="flex justify-end gap-4 pt-6 border-t border-gray-200">
                        <button onclick="closeViewCandidateModal()" 
                                class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50">
                            Close
                        </button>
                        <button onclick="editCandidate(${id})" 
                                class="px-6 py-3 bg-purple-600 text-white rounded-xl hover:bg-purple-700">
                            <i class="fas fa-edit mr-2"></i> Edit Profile
                        </button>
                        <button onclick="changeStatus(${id}, 'Screening')" 
                                class="px-6 py-3 bg-blue-600 text-white rounded-xl hover:bg-blue-700">
                            <i class="fas fa-arrow-right mr-2"></i> Move to Screening
                        </button>
                    </div>
                </div>
            `;
            
            document.getElementById('viewCandidateContent').innerHTML = content;
            document.getElementById('viewCandidateModal').style.display = 'flex';
        }

        function scheduleInterview(id) {
            document.getElementById('interviewCandidateId').value = id;
            document.getElementById('scheduleModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('candidateModal').style.display = 'none';
        }

        function closeViewCandidateModal() {
            document.getElementById('viewCandidateModal').style.display = 'none';
        }

        function closeScheduleModal() {
            document.getElementById('scheduleModal').style.display = 'none';
        }

        function formatDateTime(dateTimeStr) {
            const date = new Date(dateTimeStr);
            return date.toLocaleDateString('en-US', { 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        }

        function exportCandidates() {
            alert('Export functionality would generate a CSV file of all candidates.');
        }

        function bulkActions() {
            alert('Bulk actions: Select multiple candidates to update status, export, or delete.');
        }

        function printCandidate() {
            window.print();
        }

        function changeStatus(id, status) {
            if (confirm(`Change candidate status to ${status}?`)) {
                window.location.href = `candidates.php?action=change_status&id=${id}&status=${status}`;
            }
        }

        // File upload preview
        document.getElementById('resume')?.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const preview = document.getElementById('resumePreview');
                preview.innerHTML = `
                    <div class="flex items-center justify-between p-3 bg-green-50 border border-green-200 rounded-lg">
                        <div class="flex items-center">
                            <i class="fas fa-file-pdf text-green-600 text-xl mr-3"></i>
                            <div>
                                <div class="font-medium text-green-800">${file.name}</div>
                                <div class="text-sm text-green-600">${(file.size / 1024 / 1024).toFixed(2)} MB</div>
                            </div>
                        </div>
                        <button type="button" onclick="removeResume()" class="text-red-500 hover:text-red-700">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                `;
                preview.classList.remove('hidden');
            }
        });

        function removeResume() {
            document.getElementById('resume').value = '';
            document.getElementById('resumePreview').classList.add('hidden');
        }

        // Form submission
        document.getElementById('scheduleForm')?.addEventListener('submit', function(e) {
            e.preventDefault();
            alert('Interview scheduled successfully!');
            closeScheduleModal();
        });

        // Close modals on ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
                closeViewCandidateModal();
                closeScheduleModal();
            }
        });

        // Close modals when clicking outside
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal-overlay')) {
                closeModal();
                closeViewCandidateModal();
                closeScheduleModal();
            }
        });
    </script>

</body>
</html>