<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$created_by = $user_id;

// Validate and process form data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $period_name = trim($_POST['period_name'] ?? '');
    $period_code = trim($_POST['period_code'] ?? '');
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $year = intval($_POST['year'] ?? date('Y'));
    $quarter = trim($_POST['quarter'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $is_current = isset($_POST['is_current']) ? 1 : 0;

    // Auto-generate period code if not provided
    if (empty($period_code)) {
        $date = new DateTime($start_date);
        $period_code = 'PER-' . $date->format('Ym');
    }

    // Validate dates
    $start_datetime = new DateTime($start_date);
    $end_datetime = new DateTime($end_date);

    if ($end_datetime < $start_datetime) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'End date must be after start date'];
        header("Location: periods.php");
        exit;
    }

    // Check for overlapping periods
    $check_sql = "SELECT id FROM accounting_periods WHERE user_id = ? AND (
        (start_date <= ? AND end_date >= ?) OR 
        (start_date <= ? AND end_date >= ?) OR
        (? BETWEEN start_date AND end_date) OR
        (? BETWEEN start_date AND end_date)
    )";

    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("issssss", $user_id, $start_date, $start_date, $end_date, $end_date, $start_date, $end_date);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows > 0) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'This period overlaps with an existing period'];
        header("Location: periods.php");
        exit;
    }
    $check_stmt->close();

    // Reset current period if setting new one
    if ($is_current) {
        $reset_sql = "UPDATE accounting_periods SET is_current = 0 WHERE user_id = ?";
        $reset_stmt = $conn->prepare($reset_sql);
        $reset_stmt->bind_param("i", $user_id);
        $reset_stmt->execute();
        $reset_stmt->close();
    }

    // Insert new period
    $insert_sql = "INSERT INTO accounting_periods (
        user_id, period_name, period_code, start_date, end_date, 
        year, quarter, notes, is_current, created_by
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $insert_stmt = $conn->prepare($insert_sql);
    $insert_stmt->bind_param(
        "issssisssi",
        $user_id,
        $period_name,
        $period_code,
        $start_date,
        $end_date,
        $year,
        $quarter,
        $notes,
        $is_current,
        $created_by
    );

    if ($insert_stmt->execute()) {
        $_SESSION['message'] = ['type' => 'success', 'text' => 'Accounting period created successfully'];
    } else {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to create accounting period'];
    }

    $insert_stmt->close();
}

header("Location: periods.php");
exit;
?>