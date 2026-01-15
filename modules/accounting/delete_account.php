<?php
// Start the session and check for login
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

// Include database connection
require_once 'db_connect.php';

$message = '';

// Check if an ID is provided in the URL
if (!isset($_GET['id']) || empty($_GET['id'])) {
    $message = "Error: No account ID provided.";
} else {
    $account_id = $_GET['id'];
    $user_id = $_SESSION['user_id'];

    // Prepare SQL statement to delete the account
    $stmt = $conn->prepare("DELETE FROM chart_of_accounts WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $account_id, $user_id);

    if ($stmt->execute()) {
        $message = "Account deleted successfully.";
    } else {
        $message = "Error deleting account: " . $stmt->error;
    }
    $stmt->close();
}

$conn->close();

// Redirect back to the chart of accounts page after a short delay
header("Location: chart_of_accounts.php?message=" . urlencode($message));
exit;
?>