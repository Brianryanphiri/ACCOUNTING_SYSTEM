<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$journal_id = $_GET['id'] ?? 0;

// Check if journal exists and is draft
$sql = "SELECT id FROM journal_entries WHERE id = ? AND created_by = ? AND status = 'Draft'";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $journal_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    // Delete the journal
    $delete_sql = "DELETE FROM journal_entries WHERE id = ?";
    $delete_stmt = $conn->prepare($delete_sql);
    $delete_stmt->bind_param("i", $journal_id);

    if ($delete_stmt->execute()) {
        $_SESSION['message'] = ['type' => 'success', 'text' => 'Journal deleted successfully'];
    } else {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to delete journal'];
    }
    $delete_stmt->close();
} else {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Journal not found or cannot be deleted'];
}

$stmt->close();
header("Location: index.php");
exit;
?>