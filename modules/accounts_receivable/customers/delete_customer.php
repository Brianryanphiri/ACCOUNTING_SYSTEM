<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once '../../../includes/db_connect.php';
$user_id = $_SESSION['user_id'];

// Check if it's a DELETE request
if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get customer ID from URL or query string
parse_str(file_get_contents("php://input"), $delete_vars);
$customer_id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($delete_vars['id']) ? (int) $delete_vars['id'] : 0);

if ($customer_id <= 0) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid customer ID']);
    exit;
}

try {
    // Check if customer exists and belongs to user
    $checkStmt = $conn->prepare("SELECT id, customer_name FROM customers WHERE id = ? AND user_id = ?");
    $checkStmt->bind_param("ii", $customer_id, $user_id);
    $checkStmt->execute();
    $result = $checkStmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Customer not found or you do not have permission to delete it');
    }

    $customer = $result->fetch_assoc();
    $checkStmt->close();

    // Check if customer has any invoices
    $invoiceStmt = $conn->prepare("SELECT COUNT(*) as invoice_count FROM invoices WHERE customer_id = ? AND user_id = ?");
    $invoiceStmt->bind_param("ii", $customer_id, $user_id);
    $invoiceStmt->execute();
    $invoiceResult = $invoiceStmt->get_result()->fetch_assoc();
    $invoiceStmt->close();

    if ($invoiceResult['invoice_count'] > 0) {
        throw new Exception('Cannot delete customer with existing invoices. Please delete or reassign invoices first.');
    }

    // Delete customer payments
    $paymentStmt = $conn->prepare("DELETE FROM payments WHERE customer_id = ? AND user_id = ?");
    $paymentStmt->bind_param("ii", $customer_id, $user_id);
    $paymentStmt->execute();
    $paymentStmt->close();

    // Delete customer
    $deleteStmt = $conn->prepare("DELETE FROM customers WHERE id = ? AND user_id = ?");
    $deleteStmt->bind_param("ii", $customer_id, $user_id);
    $deleteStmt->execute();

    if ($deleteStmt->affected_rows === 0) {
        throw new Exception('Failed to delete customer');
    }

    $deleteStmt->close();

    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'message' => 'Customer deleted successfully',
        'customer_name' => $customer['customer_name']
    ]);

} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>