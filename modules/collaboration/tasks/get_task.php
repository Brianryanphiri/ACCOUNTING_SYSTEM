<?php
// modules/collaboration/tasks/get_task.php
// Get task details

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(null);
    exit;
}

require_once '../../../includes/db_connect.php';

$task_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$details = isset($_GET['details']) ? (bool) $_GET['details'] : false;
$user_id = $_SESSION['user_id'];

// Check permissions
$check_stmt = $conn->prepare("
    SELECT 1 FROM tasks t
    LEFT JOIN task_assignees ta ON t.id = ta.task_id
    WHERE t.id = ? AND (t.created_by = ? OR ta.user_id = ?)
");
$check_stmt->bind_param("iii", $task_id, $user_id, $user_id);
$check_stmt->execute();

if ($check_stmt->get_result()->num_rows === 0) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Access denied']);
    exit;
}

if ($details) {
    // Get full task details
    $query = "
        SELECT t.*,
               u.username as creator_name,
               u.first_name as creator_first,
               u.last_name as creator_last,
               tl.total_time
        FROM tasks t
        LEFT JOIN users u ON t.created_by = u.id
        LEFT JOIN (
            SELECT task_id, SUM(time_spent) as total_time
            FROM task_time_logs
            GROUP BY task_id
        ) tl ON t.id = tl.task_id
        WHERE t.id = ?
    ";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $task_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $task = $result->fetch_assoc();

    // Get assignees
    $assignee_stmt = $conn->prepare("
        SELECT u.id, u.username, u.first_name, u.last_name
        FROM task_assignees ta
        JOIN users u ON ta.user_id = u.id
        WHERE ta.task_id = ?
    ");
    $assignee_stmt->bind_param("i", $task_id);
    $assignee_stmt->execute();
    $assignee_result = $assignee_stmt->get_result();

    $assignees = [];
    while ($assignee = $assignee_result->fetch_assoc()) {
        $assignees[] = [
            'id' => $assignee['id'],
            'name' => trim($assignee['first_name'] . ' ' . $assignee['last_name']) ?: $assignee['username'],
            'avatar' => strtoupper(substr($assignee['first_name'] ?? $assignee['username'], 0, 1))
        ];
    }

    $task['assignees'] = $assignees;

} else {
    // Get basic task info for editing
    $query = "
        SELECT t.*, 
               GROUP_CONCAT(DISTINCT ta.user_id) as assignee_ids
        FROM tasks t
        LEFT JOIN task_assignees ta ON t.id = ta.task_id
        WHERE t.id = ?
        GROUP BY t.id
    ";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $task_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $task = $result->fetch_assoc();

    if ($task['assignee_ids']) {
        $task['assignees'] = explode(',', $task['assignee_ids']);
    } else {
        $task['assignees'] = [];
    }
}

header('Content-Type: application/json');
echo json_encode($task);