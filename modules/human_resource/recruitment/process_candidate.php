<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? '';
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $source = $_POST['source'] ?? 'Website';
    $job_posting_id = !empty($_POST['job_posting_id']) ? (int) $_POST['job_posting_id'] : NULL;
    $cover_letter = trim($_POST['cover_letter'] ?? '');
    $status = $_POST['status'] ?? 'Applied';

    // Validate required fields
    if (empty($first_name) || empty($last_name) || empty($email)) {
        $_SESSION['error_message'] = "First name, last name, and email are required.";
        header("Location: candidates.php");
        exit;
    }

    // Handle file upload
    $resume_path = '';
    if (isset($_FILES['resume']) && $_FILES['resume']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = '../../../uploads/resumes/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        $file_name = time() . '_' . basename($_FILES['resume']['name']);
        $target_file = $upload_dir . $file_name;

        // Check file type
        $file_type = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
        $allowed_types = ['pdf', 'doc', 'docx'];

        if (in_array($file_type, $allowed_types)) {
            // Check file size (5MB max)
            if ($_FILES['resume']['size'] <= 5 * 1024 * 1024) {
                if (move_uploaded_file($_FILES['resume']['tmp_name'], $target_file)) {
                    $resume_path = $file_name;
                } else {
                    $_SESSION['error_message'] = "Failed to upload resume file.";
                }
            } else {
                $_SESSION['error_message'] = "File size exceeds 5MB limit.";
            }
        } else {
            $_SESSION['error_message'] = "Only PDF, DOC, and DOCX files are allowed.";
        }
    }

    // Generate candidate code if new
    if (empty($id)) {
        $candidate_code = 'CAN-' . date('Y') . '-' . strtoupper(uniqid());
    }

    try {
        if ($id) {
            // Update existing candidate
            if ($resume_path) {
                $stmt = $conn->prepare("
                    UPDATE candidates 
                    SET first_name = ?, last_name = ?, email = ?, phone = ?, location = ?,
                        source = ?, job_posting_id = ?, cover_letter = ?, status = ?,
                        resume_path = ?, updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $stmt->bind_param(
                    "ssssssissi",
                    $first_name,
                    $last_name,
                    $email,
                    $phone,
                    $location,
                    $source,
                    $job_posting_id,
                    $cover_letter,
                    $status,
                    $resume_path,
                    $id
                );
            } else {
                $stmt = $conn->prepare("
                    UPDATE candidates 
                    SET first_name = ?, last_name = ?, email = ?, phone = ?, location = ?,
                        source = ?, job_posting_id = ?, cover_letter = ?, status = ?,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $stmt->bind_param(
                    "ssssssisi",
                    $first_name,
                    $last_name,
                    $email,
                    $phone,
                    $location,
                    $source,
                    $job_posting_id,
                    $cover_letter,
                    $status,
                    $id
                );
            }
        } else {
            // Insert new candidate
            $stmt = $conn->prepare("
                INSERT INTO candidates 
                (candidate_code, first_name, last_name, email, phone, location,
                 source, job_posting_id, cover_letter, status, resume_path) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param(
                "sssssssssss",
                $candidate_code,
                $first_name,
                $last_name,
                $email,
                $phone,
                $location,
                $source,
                $job_posting_id,
                $cover_letter,
                $status,
                $resume_path
            );
        }

        if ($stmt->execute()) {
            $_SESSION['success_message'] = $id ? "Candidate updated successfully!" : "Candidate added successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to save candidate: " . $stmt->error;
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = "Database error: " . $e->getMessage();
    }

    header("Location: candidates.php");
    exit;
}

// If not POST request, redirect
header("Location: candidates.php");
exit;
?>