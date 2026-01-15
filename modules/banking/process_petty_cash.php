<?php
// Start the session to access user information.
session_start();

// --- Configuration and Database Connection ---
function getDbConnection()
{
    // Define database credentials
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "accounting_system";

    // Attempt to establish a connection
    $conn = new mysqli($servername, $username, $password, $dbname);

    // Check for connection errors
    if ($conn->connect_error) {
        error_log("Database connection failed: " . $conn->connect_error);
        die("Connection failed. Please try again later.");
    }
    return $conn;
}

// Check if the user is authenticated; if not, redirect to the login page.
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

$user_id = $_SESSION['user_id'];
$message = "";
$message_type = "";

// Only process the form submission if it's a POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and validate incoming data from the form
    $transaction_date = trim($_POST['transaction_date']);
    $description = trim($_POST['description']);
    $amount = floatval($_POST['amount']);
    $category = trim($_POST['category']);
    $type = trim($_POST['type']);

    // Check if required fields are filled
    if (empty($transaction_date) || empty($description) || empty($type) || $amount <= 0) {
        $message = "Please fill in all required fields and ensure the amount is greater than zero.";
        $message_type = "error";
    } else {
        try {
            $conn = getDbConnection();

            // Prepare a SQL statement to insert the new petty cash transaction
            $stmt = $conn->prepare("
                INSERT INTO petty_cash_transactions (user_id, transaction_date, description, amount, category, type)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            // The bind_param order has been corrected to match the column order
            $stmt->bind_param("isdsss", $user_id, $transaction_date, $description, $amount, $category, $type);

            if ($stmt->execute()) {
                $message = "Petty cash transaction recorded successfully!";
                $message_type = "success";
            } else {
                $message = "Failed to record transaction: " . $stmt->error;
                $message_type = "error";
            }

            $stmt->close();
            $conn->close();

        } catch (mysqli_sql_exception $e) {
            error_log("Database error in process_petty_cash.php: " . $e->getMessage());
            $message = "Database Error: " . $e->getMessage();
            $message_type = "error";
        }
    }
} else {
    // If the request is not a POST, redirect to prevent direct access to this page
    $message = "Invalid request method.";
    $message_type = "error";
}

// Redirect back to the petty_cash.php page with the message as a query parameter
// This allows the main page to display the status message to the user
header("Location: petty_cash.php?message=" . urlencode($message) . "&type=" . urlencode($message_type));
exit;
