<?php
// Start the session to maintain user state
session_start();

// Check for authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

// Function to establish a database connection
function getDbConnection()
{
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "accounting_system";

    $conn = new mysqli($servername, $username, $password, $dbname);
    if ($conn->connect_error) {
        error_log("Database connection failed: " . $conn->connect_error);
        die("Connection failed. Please try again later.");
    }
    return $conn;
}

$user_id = $_SESSION['user_id'];
$message = "";
$message_type = "";

// Check if the request is a POST and contains the transaction ID
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['transaction_id'])) {
    $transaction_id = intval($_POST['transaction_id']);

    if ($transaction_id > 0) {
        try {
            $conn = getDbConnection();

            // Prepare a SQL statement to delete the transaction
            // The `WHERE user_id = ?` is crucial for security, preventing a user from deleting other users' data
            $stmt = $conn->prepare("DELETE FROM petty_cash_transactions WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $transaction_id, $user_id);

            if ($stmt->execute() && $stmt->affected_rows > 0) {
                $message = "Transaction deleted successfully!";
                $message_type = "success";
            } else {
                $message = "Failed to delete transaction. It may not exist or you do not have permission.";
                $message_type = "error";
            }

            $stmt->close();
            $conn->close();

        } catch (mysqli_sql_exception $e) {
            error_log("Database error in delete_petty_cash.php: " . $e->getMessage());
            $message = "Database Error: " . $e->getMessage();
            $message_type = "error";
        }
    } else {
        $message = "Invalid transaction ID provided.";
        $message_type = "error";
    }
} else {
    $message = "Invalid request.";
    $message_type = "error";
}

// Redirect back to the petty_cash.php page with a status message
header("Location: petty_cash.php?message=" . urlencode($message) . "&type=" . urlencode($message_type));
exit;
