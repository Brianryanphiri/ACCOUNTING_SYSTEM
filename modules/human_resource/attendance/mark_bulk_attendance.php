<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'guest';

// Only admin/manager can use bulk attendance
if (!in_array($user_role, ['Admin', 'HR Manager', 'Manager'])) {
    echo json_encode(['success' => false, 'message' => 'Permission denied']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

$employee_id = $data['employee_id'] ?? null;
$status = $data['status'] ?? 'Present';
$date = $data['date'] ?? date('Y-m-d');
$check_in_time = $data['check_in_time'] ?? '09:00:00';
$check_out_time = $data['check_out_time'] ?? null;

if (!$employee_id) {
    echo json_encode(['success' => false, 'message' => 'Employee ID required']);
    exit;
}

try {
    // Check if attendance already exists
    $check_stmt = $conn->prepare("SELECT id FROM employee_attendance WHERE employee_id = ? AND attendance_date = ?");
    $check_stmt->bind_param("is", $employee_id, $date);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows > 0) {
        // Update existing record
        $update_stmt = $conn->prepare("
            UPDATE employee_attendance 
            SET status = ?, recorded_by = ?, updated_at = NOW()
            WHERE employee_id = ? AND attendance_date = ?
        ");
        $update_stmt->bind_param("siis", $status, $user_id, $employee_id, $date);

        if ($update_stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Attendance updated']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Update failed']);
        }
    } else {
        // Insert new record
        $insert_stmt = $conn->prepare("
            INSERT INTO employee_attendance 
            (employee_id, attendance_date, check_in_time, check_out_time, 
             status, recorded_by, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $insert_stmt->bind_param("issssi", $employee_id, $date, $check_in_time, $check_out_time, $status, $user_id);

        if ($insert_stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Attendance recorded']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Insert failed']);
        }
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>