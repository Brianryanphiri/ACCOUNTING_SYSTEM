<?php
session_start();
require_once '../../includes/db_connect.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../auth/login.php');
    exit;
}

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['profile_picture'])) {
    $user_id = $_SESSION['user_id'];

    // File upload configuration
    $upload_dir = __DIR__ . '/../../uploads/profile_pictures/';
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $max_size = 5 * 1024 * 1024; // 5MB

    // Create upload directory if it doesn't exist
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }

    // Get file info
    $file = $_FILES['profile_picture'];
    $file_name = $file['name'];
    $file_tmp = $file['tmp_name'];
    $file_size = $file['size'];
    $file_error = $file['error'];

    // Check for errors
    if ($file_error !== UPLOAD_ERR_OK) {
        $_SESSION['error_message'] = "File upload error: " . getUploadError($file_error);
        header('Location: profile_picture.php');
        exit;
    }

    // Check file size
    if ($file_size > $max_size) {
        $_SESSION['error_message'] = "File is too large. Maximum size is 5MB.";
        header('Location: profile_picture.php');
        exit;
    }

    // Check file type
    $file_info = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($file_info, $file_tmp);
    finfo_close($file_info);

    if (!in_array($mime_type, $allowed_types)) {
        $_SESSION['error_message'] = "Invalid file type. Only JPG, PNG, GIF, and WebP are allowed.";
        header('Location: profile_picture.php');
        exit;
    }

    // Generate unique filename
    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    $new_filename = 'profile_' . $user_id . '_' . time() . '.' . $file_ext;
    $upload_path = $upload_dir . $new_filename;

    // Move uploaded file
    if (move_uploaded_file($file_tmp, $upload_path)) {
        // Store just the filename in database
        $db_filename = $new_filename;

        try {
            // Get old picture to delete if exists
            $stmt = $conn->prepare("SELECT profile_picture FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $old_picture = $result->fetch_assoc()['profile_picture'] ?? null;

            // Update database with filename
            $update_stmt = $conn->prepare("UPDATE users SET profile_picture = ?, updated_at = NOW() WHERE id = ?");
            $update_stmt->bind_param("si", $db_filename, $user_id);

            if ($update_stmt->execute()) {
                // Delete old picture if exists and it's a different file
                if ($old_picture && $old_picture !== $db_filename) {
                    $old_file_path = $upload_dir . $old_picture;
                    if (file_exists($old_file_path)) {
                        unlink($old_file_path);
                    }
                }

                $_SESSION['success_message'] = "Profile picture updated successfully!";
                header('Location: view_profile.php');
                exit;
            } else {
                // Delete uploaded file if database update fails
                if (file_exists($upload_path)) {
                    unlink($upload_path);
                }
                $_SESSION['error_message'] = "Error updating profile picture in database.";
                header('Location: profile_picture.php');
                exit;
            }

        } catch (Exception $e) {
            // Delete uploaded file if database update fails
            if (file_exists($upload_path)) {
                unlink($upload_path);
            }

            $_SESSION['error_message'] = "Error updating profile picture: " . $e->getMessage();
            header('Location: profile_picture.php');
            exit;
        }
    } else {
        $_SESSION['error_message'] = "Failed to upload file. Please try again.";
        header('Location: profile_picture.php');
        exit;
    }
} else {
    header('Location: profile_picture.php');
    exit;
}

function getUploadError($error_code)
{
    $errors = [
        UPLOAD_ERR_INI_SIZE => 'The uploaded file exceeds the upload_max_filesize directive in php.ini.',
        UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the HTML form.',
        UPLOAD_ERR_PARTIAL => 'The uploaded file was only partially uploaded.',
        UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
        UPLOAD_ERR_NO_TMP_DIR => 'Missing a temporary folder.',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
        UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload.',
    ];

    return $errors[$error_code] ?? 'Unknown upload error';
}
?>