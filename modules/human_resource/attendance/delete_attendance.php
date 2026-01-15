<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$attendance_id = $_GET['id'] ?? null;
$redirect_date = $_GET['date'] ?? date('Y-m-d');

if (!$attendance_id) {
    header("Location: time_attendance.php");
    exit;
}

// Check if user has permission to delete
$check_stmt = $conn->prepare("
    SELECT ea.*, e.first_name, e.last_name 
    FROM employee_attendance ea
    JOIN employees e ON ea.employee_id = e.id
    WHERE ea.id = ?
");
$check_stmt->bind_param("i", $attendance_id);
$check_stmt->execute();
$result = $check_stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: edit_attendance.php?date=" . $redirect_date . "&error=Record not found");
    exit;
}

$attendance = $result->fetch_assoc();

// Delete the record
try {
    $delete_stmt = $conn->prepare("DELETE FROM employee_attendance WHERE id = ?");
    $delete_stmt->bind_param("i", $attendance_id);

    if ($delete_stmt->execute()) {
        header("Location: edit_attendance.php?date=" . $redirect_date . "&success=Record deleted successfully");
    } else {
        header("Location: edit_attendance.php?date=" . $redirect_date . "&error=Error deleting record");
    }
} catch (Exception $e) {
    header("Location: edit_attendance.php?date=" . $redirect_date . "&error=" . urlencode($e->getMessage()));
}
exit;
?>