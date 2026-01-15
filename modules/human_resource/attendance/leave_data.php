<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode([]);
    exit;
}

require_once '../../../includes/db_connect.php';

$filter = $_GET['filter'] ?? 'all';

$query = "
    SELECT 
        el.*,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_code,
        e.department_id,
        d.department_name
    FROM employee_leave el
    JOIN employees e ON el.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE 1=1
";

if ($filter === 'pending') {
    $query .= " AND el.status = 'Pending'";
} elseif ($filter === 'approved') {
    $query .= " AND el.status = 'Approved'";
} elseif ($filter === 'rejected') {
    $query .= " AND el.status = 'Rejected'";
}

$query .= " ORDER BY el.created_at DESC LIMIT 50";

$result = $conn->query($query);
$leaves = [];

while ($row = $result->fetch_assoc()) {
    $leaves[] = $row;
}

header('Content-Type: application/json');
echo json_encode($leaves);
?>