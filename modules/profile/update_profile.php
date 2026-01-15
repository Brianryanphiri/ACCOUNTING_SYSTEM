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

    // Collect and sanitize form data
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $date_of_birth = !empty($_POST['date_of_birth']) ? $_POST['date_of_birth'] : null;
    $bio = trim($_POST['bio'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $postal_code = trim($_POST['postal_code'] ?? '');
    $company_name = trim($_POST['company_name'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $position = trim($_POST['position'] ?? '');
    $hire_date = !empty($_POST['hire_date']) ? $_POST['hire_date'] : null;
    $theme_preference = trim($_POST['theme_preference'] ?? 'light');
    $language = trim($_POST['language'] ?? 'en');
    $timezone = trim($_POST['timezone'] ?? 'UTC');
    $email_notifications = isset($_POST['email_notifications']) ? 1 : 0;
    $sms_notifications = isset($_POST['sms_notifications']) ? 1 : 0;

    try {
        // Check if email already exists for another user
        $check_stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $check_stmt->bind_param("si", $email, $user_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();

        if ($check_result->num_rows > 0) {
            $_SESSION['error_message'] = "Email address is already in use by another account.";
            header('Location: edit_profile.php');
            exit;
        }

        // DEBUG: Count parameters before binding
        $sql = "UPDATE users SET 
                first_name = ?,
                last_name = ?,
                email = ?,
                phone = ?,
                date_of_birth = ?,
                bio = ?,
                address = ?,
                city = ?,
                state = ?,
                country = ?,
                postal_code = ?,
                company_name = ?,
                department = ?,
                position = ?,
                hire_date = ?,
                theme_preference = ?,
                language = ?,
                timezone = ?,
                email_notifications = ?,
                sms_notifications = ?,
                updated_at = NOW()
                WHERE id = ?";

        $stmt = $conn->prepare($sql);

        // Check if prepare failed
        if ($stmt === false) {
            $_SESSION['error_message'] = "Prepare failed: " . htmlspecialchars($conn->error);
            header('Location: edit_profile.php');
            exit;
        }

        // DEBUG: Count placeholders and variables
        $placeholders_count = substr_count($sql, '?');
        $variables = [
            $first_name,
            $last_name,
            $email,
            $phone,
            $date_of_birth,
            $bio,
            $address,
            $city,
            $state,
            $country,
            $postal_code,
            $company_name,
            $department,
            $position,
            $hire_date,
            $theme_preference,
            $language,
            $timezone,
            $email_notifications,
            $sms_notifications,
            $user_id
        ];

        if ($placeholders_count !== count($variables)) {
            $_SESSION['error_message'] = "Parameter mismatch: SQL has {$placeholders_count} placeholders but " . count($variables) . " variables provided.";
            header('Location: edit_profile.php');
            exit;
        }

        // Bind parameters - CORRECT VERSION with proper type string
        // 20 string parameters + 1 integer = "sssssssssssssssssssi" (21 characters total)
        $success = $stmt->bind_param(
            "ssssssssssssssssssssi", // Note: 20 's' + 1 'i' = 21 characters
            $first_name,
            $last_name,
            $email,
            $phone,
            $date_of_birth,
            $bio,
            $address,
            $city,
            $state,
            $country,
            $postal_code,
            $company_name,
            $department,
            $position,
            $hire_date,
            $theme_preference,
            $language,
            $timezone,
            $email_notifications,
            $sms_notifications,
            $user_id  // This is the integer parameter
        );

        if (!$success) {
            $_SESSION['error_message'] = "Bind param failed: " . htmlspecialchars($stmt->error);
            header('Location: edit_profile.php');
            exit;
        }

        if ($stmt->execute()) {
            // Update username to match first and last name if both are provided
            if (!empty($first_name) && !empty($last_name)) {
                $username = $first_name . ' ' . $last_name;
                $update_username_stmt = $conn->prepare("UPDATE users SET username = ? WHERE id = ?");
                $update_username_stmt->bind_param("si", $username, $user_id);
                $update_username_stmt->execute();
                $update_username_stmt->close();

                // Update session username if needed
                $_SESSION['username'] = $username;
            }

            $stmt->close();
            $_SESSION['success_message'] = "Profile updated successfully!";
            header('Location: view_profile.php');
            exit;
        } else {
            $_SESSION['error_message'] = "Error executing update: " . htmlspecialchars($stmt->error);
            $stmt->close();
            header('Location: edit_profile.php');
            exit;
        }

    } catch (Exception $e) {
        $_SESSION['error_message'] = "Error updating profile: " . htmlspecialchars($e->getMessage());
        header('Location: edit_profile.php');
        exit;
    }
} else {
    header('Location: edit_profile.php');
    exit;
}
?>