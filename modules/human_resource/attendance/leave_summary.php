<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode([]);
    exit;
}

require_once '../../../includes/db_connect.php';

$summary = [];

// Leave by type
$type_query = "
    SELECT 
        leave_type,
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending
    FROM employee_leave
    WHERE YEAR(created_at) = YEAR(CURDATE())
    GROUP BY leave_type
    ORDER BY total DESC
";

$result = $conn->query($type_query);
$summary['by_type'] = [];

while ($row = $result->fetch_assoc()) {
    $summary['by_type'][] = $row;
}

// Overall statistics
$overall_query = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending
    FROM employee_leave
    WHERE YEAR(created_at) = YEAR(CURDATE())
";

$overall_result = $conn->query($overall_query);
$summary['overall'] = $overall_result->fetch_assoc();

header('Content-Type: application/json');
echo json_encode($summary);
?>