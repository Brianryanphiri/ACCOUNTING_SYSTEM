<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$vendor_id = $_GET['id'] ?? 0;

if (!$vendor_id) {
    header("Location: vendors.php");
    exit;
}

// Fetch vendor details
$sql = "SELECT * FROM vendors_use WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $vendor_id);
$stmt->execute();
$result = $stmt->get_result();
$vendor = $result->fetch_assoc();

if (!$vendor) {
    $_SESSION['error_message'] = "Vendor not found";
    header("Location: vendors.php");
    exit;
}

// Fetch vendor bills
$sql = "SELECT * FROM bills WHERE vendor_id = ? ORDER BY bill_date DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $vendor_id);
$stmt->execute();
$result = $stmt->get_result();
$bills = [];
while ($row = $result->fetch_assoc()) {
    $bills[] = $row;
}

// Calculate vendor statistics
$total_billed = 0;
$total_paid = 0;
$outstanding = 0;
$bill_count = count($bills);

foreach ($bills as $bill) {
    $total_billed += $bill['total_amount'];
    $paid = $bill['total_amount'] - $bill['balance_due'];
    $total_paid += $paid;
    $outstanding += $bill['balance_due'];
}

$page_title = "Vendor Details - " . htmlspecialchars($vendor['vendor_name']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $page_title ?>
    </title>
    <!-- Add your CSS links here -->
</head>

<body>
    <!-- Add your view vendor template here -->
    <h1>Vendor Details</h1>
    <p>Name:
        <?= htmlspecialchars($vendor['vendor_name']) ?>
    </p>
    <p>Email:
        <?= htmlspecialchars($vendor['email']) ?>
    </p>
    <p>Phone:
        <?= htmlspecialchars($vendor['phone']) ?>
    </p>
    <!-- Add more details as needed -->

    <a href="vendors.php">Back to Vendors</a>
</body>

</html>