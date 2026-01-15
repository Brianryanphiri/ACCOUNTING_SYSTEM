<?php
session_start();
require_once '../../includes/db_connect.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../auth/login.php');
    exit;
}

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = $_SESSION['user_id'];

    // Get form data
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Validate inputs
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $_SESSION['error_message'] = "All fields are required.";
        header('Location: change_password.php');
        exit;
    }

    if ($new_password !== $confirm_password) {
        $_SESSION['error_message'] = "New passwords do not match.";
        header('Location: change_password.php');
        exit;
    }

    // Check password requirements
    if (strlen($new_password) < 8) {
        $_SESSION['error_message'] = "Password must be at least 8 characters long.";
        header('Location: change_password.php');
        exit;
    }

    if (!preg_match('/[a-z]/', $new_password)) {
        $_SESSION['error_message'] = "Password must contain at least one lowercase letter.";
        header('Location: change_password.php');
        exit;
    }

    if (!preg_match('/[A-Z]/', $new_password)) {
        $_SESSION['error_message'] = "Password must contain at least one uppercase letter.";
        header('Location: change_password.php');
        exit;
    }

    if (!preg_match('/[0-9]/', $new_password)) {
        $_SESSION['error_message'] = "Password must contain at least one number.";
        header('Location: change_password.php');
        exit;
    }

    try {
        // Get current password hash from database
        $stmt = $conn->prepare("SELECT password_hash FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();

        if (!$user) {
            $_SESSION['error_message'] = "User not found.";
            header('Location: change_password.php');
            exit;
        }

        // Verify current password
        if (!password_verify($current_password, $user['password_hash'])) {
            $_SESSION['error_message'] = "Current password is incorrect.";
            header('Location: change_password.php');
            exit;
        }

        // Check if new password is same as old password
        if (password_verify($new_password, $user['password_hash'])) {
            $_SESSION['error_message'] = "New password cannot be the same as the current password.";
            header('Location: change_password.php');
            exit;
        }

        // Hash new password
        $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);

        // Update password in database
        $stmt = $conn->prepare("UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param("si", $new_password_hash, $user_id);

        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Password changed successfully!";
            header('Location: change_password.php');
            exit;
        } else {
            $_SESSION['error_message'] = "Error changing password. Please try again.";
            header('Location: change_password.php');
            exit;
        }

    } catch (Exception $e) {
        $_SESSION['error_message'] = "Error changing password: " . $e->getMessage();
        header('Location: change_password.php');
        exit;
    }
} else {
    header('Location: change_password.php');
    exit;
}
?>