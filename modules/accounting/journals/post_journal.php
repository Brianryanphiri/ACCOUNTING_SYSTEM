<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once 'includes/journal_functions.php';

$user_id = $_SESSION['user_id'];
$journal_id = $_GET['id'] ?? 0;

// Get journal details
$sql = "SELECT * FROM journal_entries WHERE id = ? AND created_by = ? AND status = 'Draft'";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $journal_id, $user_id);
$stmt->execute();
$journal = $stmt->get_result()->fetch_assoc();

if (!$journal) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Journal not found or cannot be posted'];
    header("Location: index.php");
    exit;
}

// Post journal to GL
if (postJournalToGL($conn, $journal_id, $user_id)) {
    $_SESSION['message'] = ['type' => 'success', 'text' => 'Journal posted successfully'];
} else {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to post journal'];
}

header("Location: view_journal.php?id=" . $journal_id);
exit;
?>