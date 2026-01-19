<?php
session_start();
require_once '../../../includes/db_connect.php';

$invoice_id = $_GET['id'] ?? 0;
$user_id = $_SESSION['user_id'] ?? 0;

// Check for table
$table_exists = false;
$check_table = $conn->query("SHOW TABLES LIKE 'invoices_ar'");
if ($check_table->num_rows > 0) {
    $table_exists = true;
}

if ($table_exists) {
    $stmt = $conn->prepare("SELECT balance_due, status FROM invoices_ar WHERE id = ? AND user_id = ?");
} else {
    $stmt = $conn->prepare("SELECT balance_due, status FROM invoices WHERE id = ? AND user_id = ?");
}

$stmt->bind_param("ii", $invoice_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
$invoice = $result->fetch_assoc();

// Check if balance changed since page load
$original_balance = $_GET['balance'] ?? 0;
$updated = ($original_balance != $invoice['balance_due']);

echo json_encode(['updated' => $updated, 'balance_due' => $invoice['balance_due']]);
?>