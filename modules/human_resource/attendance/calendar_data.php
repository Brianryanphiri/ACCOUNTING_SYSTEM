<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode([]);
    exit;
}

require_once '../../../includes/db_connect.php';

$start = $_GET['start'] ?? date('Y-m-01');
$end = $_GET['end'] ?? date('Y-m-t');

$query = "
    SELECT 
        CONCAT(e.first_name, ' ', e.last_name) as title,
        ea.attendance_date as start,
        DATE_ADD(ea.attendance_date, INTERVAL 1 DAY) as end,
        ea.status,
        e.employee_code as employee
    FROM employee_attendance ea
    JOIN employees e ON ea.employee_id = e.id
    WHERE ea.attendance_date BETWEEN ? AND ?
    AND ea.status IN ('Present', 'Absent', 'Late', 'On Leave', 'Half Day')
    ORDER BY ea.attendance_date
    LIMIT 100
";

$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $start, $end);
$stmt->execute();
$result = $stmt->get_result();

$events = [];
while ($row = $result->fetch_assoc()) {
    $events[] = $row;
}

header('Content-Type: application/json');
echo json_encode($events);
?>