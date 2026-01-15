<?php
// Include database connection
require_once 'db_connect.php';

// Check if an ID was passed in the URL
if (!isset($_GET['id'])) {
    // Redirect back if no ID is provided
    header("Location: customers.php");
    exit;
}

$id = $_GET['id'];

// Prepare and execute the DELETE statement
$stmt = $conn->prepare("DELETE FROM customers WHERE id = ?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    header("Location: customers.php"); // Redirect back to customer list
    exit;
} else {
    echo "Error deleting record: " . $conn->error;
}

$stmt->close();
$conn->close();
?>