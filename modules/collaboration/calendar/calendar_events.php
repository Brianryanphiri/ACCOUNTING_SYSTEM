<?php
// modules/collaboration/calendar/calendar_events.php
// Get calendar events (AJAX endpoint)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode([]);
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$start_date = isset($_GET['start']) ? $conn->real_escape_string($_GET['start']) : date('Y-m-01');
$end_date = isset($_GET['end']) ? $conn->real_escape_string($_GET['end']) : date('Y-m-t');
$view_type = isset($_GET['type']) ? $_GET['type'] : 'month';

// Get meetings
$meeting_query = "
    SELECT m.*, 
           u.username as organizer_name,
           u.first_name as organizer_first,
           u.last_name as organizer_last,
           COUNT(DISTINCT p.user_id) as participant_count,
           r.response as user_response
    FROM meetings m
    LEFT JOIN users u ON m.organizer_id = u.id
    LEFT JOIN meeting_participants p ON m.id = p.meeting_id
    LEFT JOIN meeting_responses r ON m.id = r.meeting_id AND r.user_id = ?
    WHERE (m.organizer_id = ? OR p.user_id = ?) 
    AND m.status = 'scheduled'
    AND DATE(m.start_time) BETWEEN ? AND ?
    GROUP BY m.id
    ORDER BY m.start_time ASC
";

$stmt = $conn->prepare($meeting_query);
$stmt->bind_param("iiiss", $user_id, $user_id, $user_id, $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();

$events = [];
while ($row = $result->fetch_assoc()) {
    $events[] = [
        'id' => $row['id'],
        'title' => $row['title'],
        'start' => $row['start_time'],
        'end' => $row['end_time'],
        'description' => $row['description'],
        'location' => $row['location'],
        'type' => 'meeting',
        'meeting_type' => $row['meeting_type'],
        'organizer' => trim($row['organizer_first'] . ' ' . $row['organizer_last']) ?: $row['organizer_name'],
        'participant_count' => $row['participant_count'],
        'user_response' => $row['user_response'],
        'color' => getEventColor($row['meeting_type']),
        'textColor' => '#ffffff'
    ];
}

// Get tasks from other modules (example integration)
$task_query = "
    SELECT id, title, description, due_date as start_time, 
           NULL as end_time, 'task' as type, 'medium' as priority
    FROM tasks 
    WHERE assigned_to = ? 
    AND status IN ('pending', 'in_progress')
    AND due_date BETWEEN ? AND ?
    UNION
    SELECT id, project_name as title, description, deadline as start_time,
           NULL as end_time, 'project' as type, 'high' as priority
    FROM projects
    WHERE assigned_to = ?
    AND deadline BETWEEN ? AND ?
";

$task_stmt = $conn->prepare($task_query);
$task_stmt->bind_param("ississ", $user_id, $start_date, $end_date, $user_id, $start_date, $end_date);
$task_stmt->execute();
$task_result = $task_stmt->get_result();

while ($row = $task_result->fetch_assoc()) {
    $events[] = [
        'id' => 'task_' . $row['id'],
        'title' => $row['title'],
        'start' => $row['start_time'],
        'end' => $row['end_time'],
        'description' => $row['description'],
        'type' => $row['type'],
        'priority' => $row['priority'],
        'color' => $row['type'] === 'task' ? '#10b981' : '#8b5cf6',
        'textColor' => '#ffffff'
    ];
}

function getEventColor($meeting_type)
{
    $colors = [
        'team' => '#3b82f6',
        'one_on_one' => '#8b5cf6',
        'project' => '#10b981',
        'client' => '#f59e0b',
        'training' => '#06b6d4',
        'other' => '#6b7280'
    ];
    return $colors[$meeting_type] ?? '#6b7280';
}

header('Content-Type: application/json');
echo json_encode($events);