<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Job Postings - AccuFlow";
$activeSection = 'human_resource';

// Get user data
$user_id = $_SESSION['user_id'];
$user_stmt = $conn->prepare("SELECT username, email, first_name, last_name FROM users WHERE id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$user_data = $user_result->fetch_assoc();
$display_name = !empty($user_data['first_name']) ? $user_data['first_name'] . ' ' . $user_data['last_name'] : $user_data['username'];

// Check if job_postings table exists, if not create it
try {
    $check_table = $conn->query("SHOW TABLES LIKE 'job_postings'");
    if ($check_table->num_rows == 0) {
        // Create job_postings table if it doesn't exist
        $create_table_sql = "
        CREATE TABLE job_postings (
            id INT PRIMARY KEY AUTO_INCREMENT,
            job_code VARCHAR(20) UNIQUE,
            job_title VARCHAR(255) NOT NULL,
            department VARCHAR(100),
            employment_type ENUM('Full-time', 'Part-time', 'Contract', 'Internship') DEFAULT 'Full-time',
            location VARCHAR(255),
            salary_min DECIMAL(15,2),
            salary_max DECIMAL(15,2),
            currency VARCHAR(10) DEFAULT 'MWK',
            job_description TEXT,
            requirements TEXT,
            responsibilities TEXT,
            application_deadline DATE,
            status ENUM('Draft', 'Published', 'Closed', 'On Hold') DEFAULT 'Draft',
            posted_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )";
        $conn->query($create_table_sql);
        
        // Insert sample data
        $sample_jobs = [
            ["job_code" => "JP-2024-001", "job_title" => "Senior Software Engineer", "department" => "IT", "employment_type" => "Full-time", "location" => "Lilongwe, Hybrid", "salary_min" => 2500000, "salary_max" => 4000000, "status" => "Published"],
            ["job_code" => "JP-2024-002", "job_title" => "Marketing Manager", "department" => "Marketing", "employment_type" => "Full-time", "location" => "Blantyre", "salary_min" => 1800000, "salary_max" => 2800000, "status" => "Published"],
            ["job_code" => "JP-2024-003", "job_title" => "HR Specialist", "department" => "HR", "employment_type" => "Full-time", "location" => "Lilongwe", "salary_min" => 1200000, "salary_max" => 1800000, "status" => "Published"],
            ["job_code" => "JP-2024-004", "job_title" => "Sales Executive", "department" => "Sales", "employment_type" => "Full-time", "location" => "Remote", "salary_min" => 800000, "salary_max" => 1500000, "status" => "Closed"],
            ["job_code" => "JP-2024-005", "job_title" => "Finance Analyst", "department" => "Finance", "employment_type" => "Full-time", "location" => "Lilongwe", "salary_min" => 1500000, "salary_max" => 2200000, "status" => "Draft"],
        ];
        
        foreach ($sample_jobs as $job) {
            $stmt = $conn->prepare("INSERT INTO job_postings (job_code, job_title, department, employment_type, location, salary_min, salary_max, status, posted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssddss", $job['job_code'], $job['job_title'], $job['department'], $job['employment_type'], $job['location'], $job['salary_min'], $job['salary_max'], $job['status'], $user_id);
            $stmt->execute();
        }
    }
} catch (Exception $e) {
    error_log("Job postings table error: " . $e->getMessage());
}

// Handle actions
$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? '';

// Delete job posting
if ($action == 'delete' && $id) {
    $delete_stmt = $conn->prepare("DELETE FROM job_postings WHERE id = ?");
    $delete_stmt->bind_param("i", $id);
    if ($delete_stmt->execute()) {
        $success_message = "Job posting deleted successfully!";
    } else {
        $error_message = "Failed to delete job posting.";
    }
}

// Change status
if ($action == 'change_status' && $id) {
    $status = $_GET['status'] ?? '';
    if (in_array($status, ['Draft', 'Published', 'Closed', 'On Hold'])) {
        $status_stmt = $conn->prepare("UPDATE job_postings SET status = ? WHERE id = ?");
        $status_stmt->bind_param("si", $status, $id);
        if ($status_stmt->execute()) {
            $success_message = "Status updated successfully!";
        } else {
            $error_message = "Failed to update status.";
        }
    }
}

// Get filter parameters
$filter_status = $_GET['status'] ?? '';
$filter_department = $_GET['department'] ?? '';
$filter_search = $_GET['search'] ?? '';

// Build query with filters
$query = "SELECT * FROM job_postings WHERE 1=1";
$params = [];
$types = "";

if ($filter_status) {
    $query .= " AND status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if ($filter_department) {
    $query .= " AND department = ?";
    $params[] = $filter_department;
    $types .= "s";
}

if ($filter_search) {
    $query .= " AND (job_title LIKE ? OR job_code LIKE ? OR location LIKE ?)";
    $search_param = "%$filter_search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "sss";
}

$query .= " ORDER BY created_at DESC";

// Get job postings
$stmt = $conn->prepare($query);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$job_postings = $result->fetch_all(MYSQLI_ASSOC);

// Get statistics
$stats_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Published' THEN 1 ELSE 0 END) as published,
        SUM(CASE WHEN status = 'Draft' THEN 1 ELSE 0 END) as draft,
        SUM(CASE WHEN status = 'Closed' THEN 1 ELSE 0 END) as closed
    FROM job_postings
");
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();

// Get unique departments for filter
$dept_stmt = $conn->prepare("SELECT DISTINCT department FROM job_postings WHERE department IS NOT NULL ORDER BY department");
$dept_stmt->execute();
$dept_result = $dept_stmt->get_result();
$departments = $dept_result->fetch_all(MYSQLI_ASSOC);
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
    <!-- Flatpickr for date picker -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Job Postings themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.12'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Crect x='30' y='30' width='60' height='60' fill='none' stroke='%23f093fb' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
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
        .floating-icon:nth-child(6) { top: 55%; left: 15%; animation-delay: -11s; color: #8b5cf6; font-size: 2.7rem; }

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
            opacity: 0.06;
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
                opacity: 0.06;
                transform: scale(1) rotate(var(--rotation, 45deg));
            }
            50% {
                opacity: 0.1;
                transform: scale(1.05) rotate(var(--rotation, 45deg));
            }
            100% {
                opacity: 0.06;
                transform: scale(1) rotate(var(--rotation, 45deg));
            }
        }

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Card styling */
        .job-card {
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

        .job-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .job-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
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
        }

        .status-draft { background: #f3f4f6; color: #6b7280; }
        .status-published { background: #d1fae5; color: #065f46; }
        .status-closed { background: #fee2e2; color: #991b1b; }
        .status-onhold { background: #fef3c7; color: #92400e; }

        .form-input {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            width: 100%;
        }

        .form-input:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
            outline: none;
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
        }

        .action-btn:hover {
            transform: translateY(-2px);
        }

        .btn-view { background: #e0e7ff; color: #3730a3; }
        .btn-view:hover { background: #c7d2fe; }

        .btn-edit { background: #fef3c7; color: #92400e; }
        .btn-edit:hover { background: #fde68a; }

        .btn-delete { background: #fee2e2; color: #991b1b; }
        .btn-delete:hover { background: #fecaca; }

        .btn-preview { background: #d1fae5; color: #065f46; }
        .btn-preview:hover { background: #a7f3d0; }

        .filter-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        /* Salary badge */
        .salary-badge {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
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
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 10px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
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

        .notification {
            animation: slideIn 0.3s ease;
        }

        /* Modal styling */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
            display: none;
            z-index: 1000;
        }

        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 800px;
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

        /* Rich text editor simulation */
        .rich-text-area {
            min-height: 150px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 16px;
        }

        .rich-text-area:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
            outline: none;
        }

        .toolbar {
            background: #f9fafb;
            border: 2px solid #e5e7eb;
            border-bottom: none;
            border-radius: 12px 12px 0 0;
            padding: 12px;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .toolbar-btn {
            padding: 8px 12px;
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .toolbar-btn:hover {
            background: #f3f4f6;
            border-color: #d1d5db;
        }

        /* Loading spinner */
        .spinner {
            border: 3px solid #f3f3f3;
            border-top: 3px solid #667eea;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>

<body class="py-8">
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-briefcase" title="Jobs"></i>
        <i class="floating-icon fas fa-search" title="Search"></i>
        <i class="floating-icon fas fa-bullhorn" title="Postings"></i>
        <i class="floating-icon fas fa-file-contract" title="Contracts"></i>
        <i class="floating-icon fas fa-users" title="Candidates"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
    </div>
    
    <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
    <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>
    
    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-bullhorn text-blue-600 mr-3"></i>Job Postings
                </h1>
                <p class="text-gray-600">Create, manage, and publish job opportunities</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="talent_acquisition.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Talent
                </a>
                <button onclick="openCreateModal()"
                    class="px-6 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                    <i class="fas fa-plus mr-2"></i> New Job Posting
                </button>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="stats-card p-6" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm opacity-90">Total Job Postings</p>
                        <p class="text-2xl font-bold mt-1"><?= $stats['total'] ?? 0 ?></p>
                    </div>
                    <i class="fas fa-file-alt text-xl opacity-80"></i>
                </div>
                <div class="mt-4 text-sm opacity-90">
                    <i class="fas fa-chart-line mr-1"></i> All positions
                </div>
            </div>

            <div class="stats-card p-6 bg-white border border-gray-200">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Published</p>
                        <p class="text-2xl font-bold text-gray-800 mt-1"><?= $stats['published'] ?? 0 ?></p>
                    </div>
                    <i class="fas fa-bullhorn text-green-600 text-xl"></i>
                </div>
                <div class="mt-4 text-sm text-gray-500">
                    <i class="fas fa-eye mr-1"></i> Visible to candidates
                </div>
            </div>

            <div class="stats-card p-6 bg-white border border-gray-200">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Draft</p>
                        <p class="text-2xl font-bold text-gray-800 mt-1"><?= $stats['draft'] ?? 0 ?></p>
                    </div>
                    <i class="fas fa-edit text-blue-600 text-xl"></i>
                </div>
                <div class="mt-4 text-sm text-gray-500">
                    <i class="fas fa-clock mr-1"></i> Under review
                </div>
            </div>

            <div class="stats-card p-6 bg-white border border-gray-200">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Closed</p>
                        <p class="text-2xl font-bold text-gray-800 mt-1"><?= $stats['closed'] ?? 0 ?></p>
                    </div>
                    <i class="fas fa-archive text-red-600 text-xl"></i>
                </div>
                <div class="mt-4 text-sm text-gray-500">
                    <i class="fas fa-check-circle mr-1"></i> Filled or closed
                </div>
            </div>
        </div>

        <!-- Filters Card -->
        <div class="job-card p-6 mb-8">
            <div class="flex items-center mb-6">
                <div class="section-icon bg-gradient-to-br from-blue-100 to-indigo-300 text-blue-700">
                    <i class="fas fa-filter"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Filters & Search</h2>
                    <p class="text-gray-600">Refine job postings list</p>
                </div>
            </div>

            <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-4 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                    <select name="status" class="form-input">
                        <option value="">All Status</option>
                        <option value="Draft" <?= $filter_status == 'Draft' ? 'selected' : '' ?>>Draft</option>
                        <option value="Published" <?= $filter_status == 'Published' ? 'selected' : '' ?>>Published</option>
                        <option value="Closed" <?= $filter_status == 'Closed' ? 'selected' : '' ?>>Closed</option>
                        <option value="On Hold" <?= $filter_status == 'On Hold' ? 'selected' : '' ?>>On Hold</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Department</label>
                    <select name="department" class="form-input">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= htmlspecialchars($dept['department']) ?>" <?= $filter_department == $dept['department'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($dept['department']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Search</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($filter_search) ?>" 
                           class="form-input" placeholder="Job title, code, or location">
                </div>

                <div class="flex items-end">
                    <div class="flex gap-3 w-full">
                        <button type="submit" 
                                class="flex-1 px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center justify-center">
                            <i class="fas fa-search mr-2"></i> Apply Filters
                        </button>
                        <a href="job_postings.php" 
                           class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium flex items-center justify-center">
                            <i class="fas fa-redo mr-2"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Job Postings List -->
        <div class="job-card p-6">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center">
                    <div class="section-icon bg-gradient-to-br from-green-100 to-emerald-300 text-green-700">
                        <i class="fas fa-list"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">All Job Postings</h2>
                        <p class="text-gray-600">Showing <?= count($job_postings) ?> job<?= count($job_postings) != 1 ? 's' : '' ?></p>
                    </div>
                </div>
                <div class="flex items-center space-x-3">
                    <button onclick="exportJobPostings()" 
                            class="px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-lg text-gray-700 font-medium flex items-center">
                        <i class="fas fa-download mr-2"></i> Export
                    </button>
                    <div class="relative">
                        <button onclick="toggleViewOptions()" 
                                class="px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-lg text-gray-700 font-medium flex items-center">
                            <i class="fas fa-th-large mr-2"></i> View
                        </button>
                    </div>
                </div>
            </div>

            <?php if (isset($success_message)): ?>
                <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg notification">
                    <div class="flex items-center">
                        <i class="fas fa-check-circle text-green-600 mr-3"></i>
                        <span class="text-green-800"><?= $success_message ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (isset($error_message)): ?>
                <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg notification">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-circle text-red-600 mr-3"></i>
                        <span class="text-red-800"><?= $error_message ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (empty($job_postings)): ?>
                <div class="text-center py-12">
                    <i class="fas fa-file-alt text-gray-300 text-6xl mb-4"></i>
                    <h3 class="text-xl font-semibold text-gray-700 mb-2">No Job Postings Found</h3>
                    <p class="text-gray-500 mb-6"><?= $filter_search || $filter_status || $filter_department ? 'Try changing your filters.' : 'Create your first job posting to get started.' ?></p>
                    <?php if (!($filter_search || $filter_status || $filter_department)): ?>
                        <button onclick="openCreateModal()"
                                class="px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium inline-flex items-center">
                            <i class="fas fa-plus mr-2"></i> Create First Job
                        </button>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Job Title</th>
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Department</th>
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Location</th>
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Salary Range</th>
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Status</th>
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Applications</th>
                                <th class="text-left py-4 px-4 font-semibold text-gray-700">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($job_postings as $job): ?>
                                <tr class="border-b border-gray-100 hover:bg-gray-50 transition-colors">
                                    <td class="py-4 px-4">
                                        <div>
                                            <div class="font-semibold text-gray-800"><?= htmlspecialchars($job['job_title']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($job['job_code']) ?></div>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="flex items-center">
                                            <div class="w-8 h-8 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                                <i class="fas fa-building text-blue-600 text-sm"></i>
                                            </div>
                                            <span class="text-gray-700"><?= htmlspecialchars($job['department'] ?? 'N/A') ?></span>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="flex items-center">
                                            <i class="fas fa-map-marker-alt text-gray-400 mr-2"></i>
                                            <span class="text-gray-700"><?= htmlspecialchars($job['location'] ?? 'N/A') ?></span>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <?php if ($job['salary_min'] && $job['salary_max']): ?>
                                            <div class="salary-badge inline-flex items-center">
                                                <i class="fas fa-money-bill-wave mr-2"></i>
                                                MWK <?= number_format($job['salary_min']) ?> - <?= number_format($job['salary_max']) ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-gray-400">Not specified</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-4 px-4">
                                        <?php
                                        $status_class = 'status-' . strtolower(str_replace(' ', '', $job['status']));
                                        ?>
                                        <span class="status-badge <?= $status_class ?>">
                                            <i class="fas fa-circle mr-2" style="font-size: 8px;"></i>
                                            <?= htmlspecialchars($job['status']) ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="text-center">
                                            <div class="font-semibold text-gray-800">0</div>
                                            <div class="text-xs text-gray-500">applicants</div>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="flex items-center gap-2">
                                            <button onclick="viewJob(<?= $job['id'] ?>)"
                                                    class="action-btn btn-view">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button onclick="editJob(<?= $job['id'] ?>)"
                                                    class="action-btn btn-edit">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <?php if ($job['status'] == 'Published'): ?>
                                                <a href="?action=change_status&id=<?= $job['id'] ?>&status=Closed" 
                                                   onclick="return confirm('Close this job posting?')"
                                                   class="action-btn btn-delete">
                                                    <i class="fas fa-times"></i>
                                                </a>
                                            <?php elseif ($job['status'] == 'Draft'): ?>
                                                <a href="?action=change_status&id=<?= $job['id'] ?>&status=Published" 
                                                   onclick="return confirm('Publish this job posting?')"
                                                   class="action-btn btn-preview">
                                                    <i class="fas fa-paper-plane"></i>
                                                </a>
                                            <?php endif; ?>
                                            <a href="?action=delete&id=<?= $job['id'] ?>" 
                                               onclick="return confirm('Are you sure you want to delete this job posting?')"
                                               class="action-btn btn-delete">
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
                        Showing <?= count($job_postings) ?> of <?= $stats['total'] ?? 0 ?> jobs
                    </div>
                    <div class="flex gap-2">
                        <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <button class="px-4 py-2 bg-blue-600 text-white rounded-lg">1</button>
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

    <!-- Create/Edit Job Modal -->
    <div id="jobModal" class="modal-overlay">
        <div class="modal-content w-11/12 md:w-3/4 lg:w-2/3 xl:w-1/2 m-auto">
            <div class="sticky top-0 bg-white border-b border-gray-200 p-6 flex justify-between items-center z-10">
                <div>
                    <h3 class="text-xl font-bold text-gray-800" id="modalTitle">Create New Job Posting</h3>
                    <p class="text-gray-600" id="modalSubtitle">Fill in the job details below</p>
                </div>
                <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>

            <form id="jobForm" method="POST" action="process_job.php" class="p-6 space-y-6">
                <input type="hidden" id="jobId" name="id">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Job Title *</label>
                        <input type="text" name="job_title" required class="form-input" placeholder="e.g., Senior Software Engineer">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Department *</label>
                        <select name="department" required class="form-input">
                            <option value="">Select Department</option>
                            <option value="IT">Information Technology</option>
                            <option value="HR">Human Resources</option>
                            <option value="Finance">Finance</option>
                            <option value="Marketing">Marketing</option>
                            <option value="Sales">Sales</option>
                            <option value="Operations">Operations</option>
                            <option value="Production">Production</option>
                            <option value="Logistics">Logistics</option>
                            <option value="Customer Service">Customer Service</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Employment Type *</label>
                        <select name="employment_type" required class="form-input">
                            <option value="Full-time">Full-time</option>
                            <option value="Part-time">Part-time</option>
                            <option value="Contract">Contract</option>
                            <option value="Internship">Internship</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Location *</label>
                        <input type="text" name="location" required class="form-input" placeholder="e.g., Lilongwe, Hybrid">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Job Description *</label>
                    <div class="toolbar">
                        <button type="button" class="toolbar-btn" onclick="formatText('bold')"><i class="fas fa-bold"></i></button>
                        <button type="button" class="toolbar-btn" onclick="formatText('italic')"><i class="fas fa-italic"></i></button>
                        <button type="button" class="toolbar-btn" onclick="formatText('underline')"><i class="fas fa-underline"></i></button>
                        <button type="button" class="toolbar-btn" onclick="formatText('ul')"><i class="fas fa-list-ul"></i></button>
                        <button type="button" class="toolbar-btn" onclick="formatText('ol')"><i class="fas fa-list-ol"></i></button>
                    </div>
                    <textarea name="job_description" required rows="6" class="rich-text-area" 
                              placeholder="Detailed job description... Responsibilities, objectives, etc."></textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Requirements *</label>
                    <textarea name="requirements" required rows="4" class="form-input" 
                              placeholder="Required skills, qualifications, experience..."></textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Responsibilities</label>
                    <textarea name="responsibilities" rows="4" class="form-input" 
                              placeholder="Key responsibilities and duties..."></textarea>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Minimum Salary (MWK)</label>
                        <input type="number" name="salary_min" class="form-input" placeholder="e.g., 1500000">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Maximum Salary (MWK)</label>
                        <input type="number" name="salary_max" class="form-input" placeholder="e.g., 2500000">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Application Deadline</label>
                        <input type="text" name="application_deadline" class="form-input datepicker" placeholder="Select date">
                    </div>
                </div>

                <div class="flex justify-end gap-4 pt-6 border-t border-gray-200">
                    <button type="button" onclick="closeModal()"
                            class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="button" onclick="saveAsDraft()"
                            class="px-6 py-3 bg-gray-600 text-white rounded-xl hover:bg-gray-700">
                        Save as Draft
                    </button>
                    <button type="submit" name="action" value="publish"
                            class="px-8 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl hover:opacity-90">
                        <i class="fas fa-paper-plane mr-2"></i> Publish Job
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Job Modal -->
    <div id="viewModal" class="modal-overlay">
        <div class="modal-content w-11/12 md:w-3/4 lg:w-2/3 m-auto">
            <div class="sticky top-0 bg-white border-b border-gray-200 p-6 flex justify-between items-center z-10">
                <div>
                    <h3 class="text-xl font-bold text-gray-800" id="viewTitle">Job Details</h3>
                    <p class="text-gray-600" id="viewSubtitle"></p>
                </div>
                <div class="flex items-center gap-3">
                    <button onclick="printJob()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-lg">
                        <i class="fas fa-print"></i>
                    </button>
                    <button onclick="closeViewModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-2xl"></i>
                    </button>
                </div>
            </div>

            <div class="p-6 space-y-6" id="viewContent">
                <!-- Content loaded via JavaScript -->
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script>
        // Initialize date picker
        flatpickr('.datepicker', {
            dateFormat: "Y-m-d",
            minDate: "today"
        });

        // Modal functions
        function openCreateModal() {
            document.getElementById('modalTitle').textContent = 'Create New Job Posting';
            document.getElementById('modalSubtitle').textContent = 'Fill in the job details below';
            document.getElementById('jobForm').reset();
            document.getElementById('jobId').value = '';
            document.getElementById('jobModal').style.display = 'flex';
        }

        function editJob(id) {
            // In real app, fetch job data via AJAX
            document.getElementById('modalTitle').textContent = 'Edit Job Posting';
            document.getElementById('modalSubtitle').textContent = 'Update job details';
            document.getElementById('jobId').value = id;
            
            // Sample data - in real app, fetch from server
            const sampleData = {
                job_title: "Senior Software Engineer",
                department: "IT",
                employment_type: "Full-time",
                location: "Lilongwe, Hybrid",
                job_description: "We are looking for a skilled Senior Software Engineer...",
                requirements: "5+ years experience in software development...",
                responsibilities: "Lead development projects, mentor junior developers...",
                salary_min: 2500000,
                salary_max: 4000000,
                application_deadline: "2024-12-31"
            };
            
            // Populate form
            Object.keys(sampleData).forEach(key => {
                const element = document.querySelector(`[name="${key}"]`);
                if (element) {
                    element.value = sampleData[key];
                }
            });
            
            document.getElementById('jobModal').style.display = 'flex';
        }

        function viewJob(id) {
            // In real app, fetch job data via AJAX
            const jobData = {
                job_code: "JP-2024-001",
                job_title: "Senior Software Engineer",
                department: "Information Technology",
                employment_type: "Full-time",
                location: "Lilongwe, Hybrid",
                job_description: `<p>We are looking for a skilled Senior Software Engineer to join our growing team. You will be responsible for developing and maintaining high-quality software solutions.</p>
                                 <p><strong>Key Areas:</strong></p>
                                 <ul>
                                     <li>Design and implement scalable software solutions</li>
                                     <li>Collaborate with cross-functional teams</li>
                                     <li>Mentor junior developers</li>
                                     <li>Participate in code reviews</li>
                                 </ul>`,
                requirements: "5+ years experience in software development\nBachelor's degree in Computer Science or related field\nStrong knowledge of PHP, JavaScript, and MySQL\nExperience with modern frameworks",
                responsibilities: "Lead development projects from conception to deployment\nWrite clean, maintainable, and efficient code\nTroubleshoot and debug applications\nStay updated with emerging technologies",
                salary_min: 2500000,
                salary_max: 4000000,
                currency: "MWK",
                application_deadline: "2024-12-31",
                status: "Published",
                created_at: "2024-01-15",
                applicants: 24
            };
            
            document.getElementById('viewTitle').textContent = jobData.job_title;
            document.getElementById('viewSubtitle').textContent = `Job Code: ${jobData.job_code}`;
            
            const content = `
                <div class="space-y-6">
                    <!-- Header Info -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="bg-gray-50 p-4 rounded-lg">
                            <div class="text-sm text-gray-500">Department</div>
                            <div class="font-semibold">${jobData.department}</div>
                        </div>
                        <div class="bg-gray-50 p-4 rounded-lg">
                            <div class="text-sm text-gray-500">Employment Type</div>
                            <div class="font-semibold">${jobData.employment_type}</div>
                        </div>
                        <div class="bg-gray-50 p-4 rounded-lg">
                            <div class="text-sm text-gray-500">Location</div>
                            <div class="font-semibold">${jobData.location}</div>
                        </div>
                    </div>
                    
                    <!-- Salary & Deadline -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="bg-gradient-to-r from-blue-50 to-indigo-50 p-4 rounded-lg">
                            <div class="text-sm text-gray-500">Salary Range</div>
                            <div class="font-semibold text-lg">${jobData.currency} ${formatNumber(jobData.salary_min)} - ${formatNumber(jobData.salary_max)}</div>
                        </div>
                        <div class="bg-gradient-to-r from-green-50 to-emerald-50 p-4 rounded-lg">
                            <div class="text-sm text-gray-500">Application Deadline</div>
                            <div class="font-semibold text-lg">${formatDate(jobData.application_deadline)}</div>
                        </div>
                    </div>
                    
                    <!-- Status & Applicants -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="p-4 rounded-lg border border-gray-200">
                            <div class="text-sm text-gray-500">Status</div>
                            <div>
                                <span class="status-badge status-published inline-block mt-1">
                                    <i class="fas fa-circle mr-2" style="font-size: 8px;"></i>
                                    ${jobData.status}
                                </span>
                            </div>
                        </div>
                        <div class="p-4 rounded-lg border border-gray-200">
                            <div class="text-sm text-gray-500">Applications Received</div>
                            <div class="font-semibold text-2xl">${jobData.applicants}</div>
                        </div>
                    </div>
                    
                    <!-- Job Description -->
                    <div>
                        <h4 class="text-lg font-semibold text-gray-800 mb-3">Job Description</h4>
                        <div class="prose max-w-none bg-gray-50 p-4 rounded-lg">
                            ${jobData.job_description}
                        </div>
                    </div>
                    
                    <!-- Requirements -->
                    <div>
                        <h4 class="text-lg font-semibold text-gray-800 mb-3">Requirements</h4>
                        <div class="bg-gray-50 p-4 rounded-lg whitespace-pre-line">${jobData.requirements}</div>
                    </div>
                    
                    <!-- Responsibilities -->
                    <div>
                        <h4 class="text-lg font-semibold text-gray-800 mb-3">Responsibilities</h4>
                        <div class="bg-gray-50 p-4 rounded-lg whitespace-pre-line">${jobData.responsibilities}</div>
                    </div>
                    
                    <!-- Actions -->
                    <div class="flex justify-end gap-4 pt-6 border-t border-gray-200">
                        <button onclick="closeViewModal()" class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50">
                            Close
                        </button>
                        <button onclick="editJob(${id})" class="px-6 py-3 bg-blue-600 text-white rounded-xl hover:bg-blue-700">
                            <i class="fas fa-edit mr-2"></i> Edit Job
                        </button>
                    </div>
                </div>
            `;
            
            document.getElementById('viewContent').innerHTML = content;
            document.getElementById('viewModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('jobModal').style.display = 'none';
        }

        function closeViewModal() {
            document.getElementById('viewModal').style.display = 'none';
        }

        function formatNumber(num) {
            return new Intl.NumberFormat().format(num);
        }

        function formatDate(dateStr) {
            const date = new Date(dateStr);
            return date.toLocaleDateString('en-US', { 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric' 
            });
        }

        function saveAsDraft() {
            const form = document.getElementById('jobForm');
            const draftBtn = form.querySelector('button[name="action"][value="draft"]');
            if (!draftBtn) {
                const btn = document.createElement('button');
                btn.type = 'submit';
                btn.name = 'action';
                btn.value = 'draft';
                btn.style.display = 'none';
                form.appendChild(btn);
                btn.click();
            } else {
                draftBtn.click();
            }
        }

        function exportJobPostings() {
            // In real app, generate and download CSV/Excel
            alert('Export functionality would generate a CSV file of all job postings.');
        }

        function printJob() {
            window.print();
        }

        function toggleViewOptions() {
            // Toggle between table and card view
            alert('Toggle between table and card view (to be implemented)');
        }

        // Rich text formatting
        function formatText(command) {
            const textarea = document.querySelector('[name="job_description"]');
            const start = textarea.selectionStart;
            const end = textarea.selectionEnd;
            const selectedText = textarea.value.substring(start, end);
            
            let formattedText = '';
            switch(command) {
                case 'bold':
                    formattedText = `<strong>${selectedText}</strong>`;
                    break;
                case 'italic':
                    formattedText = `<em>${selectedText}</em>`;
                    break;
                case 'underline':
                    formattedText = `<u>${selectedText}</u>`;
                    break;
                case 'ul':
                    formattedText = `<ul><li>${selectedText}</li></ul>`;
                    break;
                case 'ol':
                    formattedText = `<ol><li>${selectedText}</li></ol>`;
                    break;
            }
            
            textarea.value = textarea.value.substring(0, start) + formattedText + textarea.value.substring(end);
        }

        // Close modals on ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
                closeViewModal();
            }
        });

        // Close modals when clicking outside
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal-overlay')) {
                closeModal();
                closeViewModal();
            }
        });

        // Auto-generate job code
        document.querySelector('[name="job_title"]')?.addEventListener('blur', function() {
            if (!document.getElementById('jobId').value) {
                const title = this.value;
                const code = 'JP-' + new Date().getFullYear() + '-' + 
                           Math.random().toString(36).substr(2, 4).toUpperCase();
                // You could set this in a hidden field
                console.log('Auto-generated job code:', code);
            }
        });
    </script>

</body>

</html>