<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode([]);
    exit;
}

require_once '../../../includes/db_connect.php';

// Get filter parameters
$month = $_GET['month'] ?? date('m');
$year = $_GET['year'] ?? date('Y');
$employee_id = $_GET['employee'] ?? '';
$department_id = $_GET['department'] ?? '';
$status = $_GET['status'] ?? '';

// Build query
$query = "
    SELECT 
        ea.*,
        CONCAT(e.first_name, ' ', e.last_name) as name,
        e.employee_code,
        d.department_name
    FROM employee_attendance ea
    JOIN employees e ON ea.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE MONTH(ea.attendance_date) = ? 
    AND YEAR(ea.attendance_date) = ?
";

$params = [$month, $year];
$types = "ii";

if (!empty($employee_id)) {
    $query .= " AND ea.employee_id = ?";
    $params[] = $employee_id;
    $types .= "i";
}

if (!empty($department_id)) {
    $query .= " AND e.department_id = ?";
    $params[] = $department_id;
    $types .= "i";
}

if (!empty($status)) {
    $query .= " AND ea.status = ?";
    $params[] = $status;
    $types .= "s";
}

$query .= " ORDER BY ea.attendance_date DESC, e.first_name ASC";

// Execute query
$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$attendance = [];
while ($row = $result->fetch_assoc()) {
    $attendance[] = $row;
}

header('Content-Type: application/json');
echo json_encode($attendance);
?>