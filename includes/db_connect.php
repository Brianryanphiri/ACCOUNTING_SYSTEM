<?php
// Load config first
require_once __DIR__ . '/config.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database credentials
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "accounting_system";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    error_log("DB Connection failed: " . $conn->connect_error);
    die("
        <div style='font-family:Poppins,sans-serif;padding:40px;max-width:600px;
        margin:60px auto;background:#fee2e2;border:2px solid #ef4444;
        border-radius:16px;text-align:center'>
        <h2 style='color:#dc2626;margin-bottom:12px'>
            <i>⚠</i> Database Connection Error
        </h2>
        <p style='color:#7f1d1d;margin-bottom:8px'>
            Could not connect to the <strong>accounting_system</strong> database.
        </p>
        <p style='color:#991b1b;font-size:14px'>
            Please make sure MySQL is running in XAMPP
            and the database exists.
        </p>
        </div>
    ");
}

// Set charset
$conn->set_charset("utf8mb4");

// Set timezone
date_default_timezone_set('Africa/Blantyre');

// Load helpers — must come after $conn is ready
require_once __DIR__ . '/helpers.php';