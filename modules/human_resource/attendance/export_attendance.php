<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$date = $_GET['date'] ?? date('Y-m-d');
$format = $_GET['format'] ?? 'excel';

// Get attendance data
$query = "
    SELECT 
        e.employee_code,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        d.department_name,
        ea.attendance_date,
        TIME(ea.check_in_time) as check_in,
        TIME(ea.check_out_time) as check_out,
        ea.total_hours,
        ea.overtime_hours,
        ea.status,
        ea.notes,
        u.username as recorded_by,
        DATE(ea.created_at) as recorded_date
    FROM employee_attendance ea
    JOIN employees e ON ea.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN users u ON ea.recorded_by = u.id
    WHERE DATE(ea.attendance_date) = ?
    ORDER BY e.first_name, e.last_name
";

$stmt = $conn->prepare($query);
$stmt->bind_param("s", $date);
$stmt->execute();
$result = $stmt->get_result();

$attendance_data = [];
while ($row = $result->fetch_assoc()) {
    $attendance_data[] = $row;
}

if ($format === 'excel') {
    // Set headers for Excel download
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="attendance_' . $date . '.xls"');

    echo "Employee Code\tEmployee Name\tDepartment\tDate\tCheck In\tCheck Out\tTotal Hours\tOvertime Hours\tStatus\tNotes\tRecorded By\tRecorded Date\n";

    foreach ($attendance_data as $row) {
        echo $row['employee_code'] . "\t";
        echo $row['employee_name'] . "\t";
        echo $row['department_name'] . "\t";
        echo $row['attendance_date'] . "\t";
        echo $row['check_in'] . "\t";
        echo $row['check_out'] . "\t";
        echo $row['total_hours'] . "\t";
        echo $row['overtime_hours'] . "\t";
        echo $row['status'] . "\t";
        echo str_replace(["\t", "\n", "\r"], ' ', $row['notes']) . "\t";
        echo $row['recorded_by'] . "\t";
        echo $row['recorded_date'] . "\n";
    }

    exit;
} elseif ($format === 'pdf') {
    // For PDF, you would use a library like TCPDF or FPDF
    // This is a simplified version
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="attendance_' . $date . '.pdf"');

    // In a real implementation, you would generate PDF here
    echo "PDF export feature coming soon. Please use Excel format for now.";
    exit;
}
?>