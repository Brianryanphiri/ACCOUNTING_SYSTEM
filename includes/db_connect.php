<?php
// Start session for all pages that include this file
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database credentials
$servername = "localhost";
$username = "root";     // Your MySQL username
$password = "";         // Your MySQL password
$dbname = "accounting_system"; // The name of the database you created

// Create a new MySQLi connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check for connection errors
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Optional: Set character set to UTF-8 for proper character handling
$conn->set_charset("utf8mb4");
?>