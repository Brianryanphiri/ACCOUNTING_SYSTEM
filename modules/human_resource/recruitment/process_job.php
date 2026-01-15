<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$action = $_POST['action'] ?? '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? '';
    $job_title = $_POST['job_title'] ?? '';
    $department = $_POST['department'] ?? '';
    $employment_type = $_POST['employment_type'] ?? '';
    $location = $_POST['location'] ?? '';
    $job_description = $_POST['job_description'] ?? '';
    $requirements = $_POST['requirements'] ?? '';
    $responsibilities = $_POST['responsibilities'] ?? '';
    $salary_min = !empty($_POST['salary_min']) ? $_POST['salary_min'] : NULL;
    $salary_max = !empty($_POST['salary_max']) ? $_POST['salary_max'] : NULL;
    $application_deadline = !empty($_POST['application_deadline']) ? $_POST['application_deadline'] : NULL;

    // Validate required fields
    if (empty($job_title) || empty($department) || empty($employment_type) || empty($location)) {
        $_SESSION['error_message'] = "Please fill in all required fields.";
        header("Location: job_postings.php");
        exit;
    }

    // Generate job code if new
    if (empty($id)) {
        $job_code = 'JP-' . date('Y') . '-' . strtoupper(uniqid());
    }

    if ($id) {
        // Update existing job
        $stmt = $conn->prepare("
            UPDATE job_postings 
            SET job_title = ?, department = ?, employment_type = ?, location = ?,
                job_description = ?, requirements = ?, responsibilities = ?,
                salary_min = ?, salary_max = ?, application_deadline = ?,
                status = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND posted_by = ?
        ");
        $stmt->bind_param(
            "sssssssddssii",
            $job_title,
            $department,
            $employment_type,
            $location,
            $job_description,
            $requirements,
            $responsibilities,
            $salary_min,
            $salary_max,
            $application_deadline,
            $action,
            $id,
            $user_id
        );
    } else {
        // Insert new job
        $stmt = $conn->prepare("
            INSERT INTO job_postings 
            (job_code, job_title, department, employment_type, location,
             job_description, requirements, responsibilities,
             salary_min, salary_max, application_deadline,
             status, posted_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            "ssssssssddssi",
            $job_code,
            $job_title,
            $department,
            $employment_type,
            $location,
            $job_description,
            $requirements,
            $responsibilities,
            $salary_min,
            $salary_max,
            $application_deadline,
            $action,
            $user_id
        );
    }

    if ($stmt->execute()) {
        $_SESSION['success_message'] = $id ? "Job posting updated successfully!" : "Job posting created successfully!";
    } else {
        $_SESSION['error_message'] = "Failed to save job posting: " . $conn->error;
    }

    header("Location: job_postings.php");
    exit;
}

// If not POST request, redirect
header("Location: job_postings.php");
exit;
?>