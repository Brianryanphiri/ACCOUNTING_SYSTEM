<?php
// modules/collaboration/tasks/log_time.php
// Log time spent on task

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

require_once '../../../includes/db_connect.php';

$data = json_decode(file_get_contents('php://input'), true);
$user_id = $_SESSION['user_id'];

try {
    if (empty($data['task_id'])) {
        throw new Exception('Task ID is required');
    }

    $task_id = (int) $data['task_id'];
    $time_spent = (int) ($data['time_spent'] ?? 0);
    $description = $conn->real_escape_string($data['description'] ?? '');

    // Check if user is assigned to task
    $check_stmt = $conn->prepare("
        SELECT 1 FROM task_assignees 
        WHERE task_id = ? AND user_id = ?
    ");
    $check_stmt->bind_param("ii", $task_id, $user_id);
    $check_stmt->execute();

    if ($check_stmt->get_result()->num_rows === 0) {
        throw new Exception('You are not assigned to this task');
    }

    // Insert time log
    $stmt = $conn->prepare("
        INSERT INTO task_time_logs (task_id, user_id, time_spent, description, logged_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    $stmt->bind_param("iiis", $task_id, $user_id, $time_spent, $description);
    $stmt->execute();

    // Update task's total time
    $update_stmt = $conn->prepare("
        UPDATE tasks 
        SET total_time = COALESCE(total_time, 0) + ?,
            updated_at = NOW()
        WHERE id = ?
    ");
    $update_stmt->bind_param("ii", $time_spent, $task_id);
    $update_stmt->execute();

    // Log activity
    $hours = floor($time_spent / 3600);
    $minutes = floor(($time_spent % 3600) / 60);
    $activity_desc = "Logged {$hours}h {$minutes}m";
    if ($description) {
        $activity_desc .= ": {$description}";
    }

    $activity_stmt = $conn->prepare("
        INSERT INTO task_activities (task_id, user_id, action, description, created_at)
        VALUES (?, ?, 'time_logged', ?, NOW())
    ");
    $activity_stmt->bind_param("iis", $task_id, $user_id, $activity_desc);
    $activity_stmt->execute();

    echo json_encode([
        'success' => true,
        'message' => 'Time logged successfully'
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error logging time: ' . $e->getMessage()
    ]);
}