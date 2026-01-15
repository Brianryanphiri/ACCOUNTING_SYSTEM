<?php
session_start();
require_once '../../includes/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('HTTP/1.1 403 Forbidden');
    exit;
}

$current_user_id = $_SESSION['user_id'];
$action = $_POST['action'] ?? '';

// Check if current user is admin
$roleCheck = $conn->prepare("SELECT role FROM users WHERE id = ?");
$roleCheck->bind_param("i", $current_user_id);
$roleCheck->execute();
$roleResult = $roleCheck->get_result();
$currentUser = $roleResult->fetch_assoc();
$roleCheck->close();

if ($currentUser['role'] !== 'Admin') {
    echo json_encode(['success' => false, 'message' => 'Permission denied']);
    exit;
}

$response = ['success' => false, 'message' => ''];

try {
    switch ($action) {
        case 'add_user':
            $username = $_POST['username'] ?? '';
            $email = $_POST['email'] ?? '';
            $role = $_POST['role'] ?? '';
            $department = $_POST['department'] ?? null;

            // Generate random password
            $temp_password = bin2hex(random_bytes(8));
            $hashed_password = password_hash($temp_password, PASSWORD_DEFAULT);

            $stmt = $conn->prepare("
                INSERT INTO users (username, email, password_hash, role, department, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->bind_param("sssss", $username, $email, $hashed_password, $role, $department);

            if ($stmt->execute()) {
                $new_user_id = $stmt->insert_id;
                logAudit($conn, $current_user_id, 'create_user', 'user', $new_user_id, "Created user: $username");

                // Send welcome email with temp password (in production)
                $response['success'] = true;
                $response['message'] = "User added successfully. Temporary password: $temp_password";
            } else {
                $response['message'] = 'Error adding user: ' . $conn->error;
            }
            $stmt->close();
            break;

        case 'toggle_user_status':
            $user_id = $_POST['user_id'] ?? 0;
            $new_status = $_POST['new_status'] ?? 0;

            $stmt = $conn->prepare("UPDATE users SET is_active = ? WHERE id = ?");
            $stmt->bind_param("ii", $new_status, $user_id);

            if ($stmt->execute()) {
                $status_text = $new_status ? 'activated' : 'deactivated';
                logAudit($conn, $current_user_id, 'toggle_user_status', 'user', $user_id, "User $status_text");
                $response['success'] = true;
                $response['message'] = "User $status_text successfully";
            } else {
                $response['message'] = 'Error updating user status';
            }
            $stmt->close();
            break;

        case 'reset_password':
            $user_id = $_POST['user_id'] ?? 0;
            $new_password = $_POST['new_password'] ?? '';

            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $stmt->bind_param("si", $hashed_password, $user_id);

            if ($stmt->execute()) {
                logAudit($conn, $current_user_id, 'reset_password', 'user', $user_id, 'Password reset');
                $response['success'] = true;
                $response['message'] = 'Password reset successfully';
            } else {
                $response['message'] = 'Error resetting password';
            }
            $stmt->close();
            break;

        default:
            $response['message'] = 'Invalid action';
    }
} catch (Exception $e) {
    $response['message'] = 'Error: ' . $e->getMessage();
}

header('Content-Type: application/json');
echo json_encode($response);

function logAudit($conn, $user_id, $action, $entity_type, $entity_id, $details)
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

    $stmt = $conn->prepare("
        INSERT INTO audit_log (user_id, action, entity_type, entity_id, new_values, ip_address, user_agent)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("issssss", $user_id, $action, $entity_type, $entity_id, $details, $ip, $user_agent);
    $stmt->execute();
    $stmt->close();
}
?>