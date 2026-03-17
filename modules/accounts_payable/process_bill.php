<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../includes/db_connect.php';
require_once __DIR__ . '/../../includes/functions.php';

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Start transaction
        $conn->begin_transaction();

        // Get form data
        $vendor_id = $_POST['vendor_id'] ?? '';
        $bill_number = $_POST['bill_number'] ?? '';
        $reference = $_POST['reference'] ?? '';
        $bill_date = $_POST['bill_date'] ?? '';
        $due_date = $_POST['due_date'] ?? '';
        $description = $_POST['description'] ?? '';
        $currency = $_POST['currency'] ?? 'MWK';
        $subtotal = $_POST['subtotal'] ?? 0;
        $tax_amount = $_POST['tax_amount'] ?? 0;
        $total_amount = $_POST['total_amount'] ?? 0;
        $balance_due = $_POST['balance_due'] ?? $total_amount;
        $payment_terms = $_POST['payment_terms'] ?? 'Net 30';
        $status = $_POST['status'] ?? 'Draft';
        $payment_notes = $_POST['payment_notes'] ?? '';

        // Validate required fields
        if (empty($vendor_id) || empty($bill_number) || empty($bill_date) || empty($due_date)) {
            throw new Exception('Required fields are missing');
        }

        // Insert bill - FIXED: Added user_id to the INSERT
        $sql = "INSERT INTO bills (vendor_id, user_id, bill_number, bill_date, due_date, total_amount, 
                balance_due, status, description, receipt_path) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($sql);

        // Handle file upload
        $receipt_path = null;
        if (isset($_FILES['bill_attachment']) && $_FILES['bill_attachment']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = __DIR__ . '/../../uploads/bills/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }

            $file_name = time() . '_' . basename($_FILES['bill_attachment']['name']);
            $target_file = $upload_dir . $file_name;

            if (move_uploaded_file($_FILES['bill_attachment']['tmp_name'], $target_file)) {
                $receipt_path = 'uploads/bills/' . $file_name;
            }
        }

        $stmt->bind_param(
            "iissssdsss",
            $vendor_id,
            $user_id,
            $bill_number,
            $bill_date,
            $due_date,
            $total_amount,
            $balance_due,
            $status,
            $description,
            $receipt_path
        );

        if (!$stmt->execute()) {
            throw new Exception('Failed to save bill: ' . $stmt->error);
        }

        $bill_id = $stmt->insert_id;

        // Insert bill items
        if (isset($_POST['items']) && is_array($_POST['items'])) {
            $items = $_POST['items'];
            foreach ($items as $item) {
                if (!empty($item['description'])) {
                    $item_desc = $item['description'];
                    $quantity = $item['quantity'] ?? 1;
                    $unit_price = $item['unit_price'] ?? 0;
                    $tax_rate = $item['tax_rate'] ?? 0;
                    $line_total = $quantity * $unit_price;

                    $sql_item = "INSERT INTO bill_items (bill_id, description, quantity, unit_price, line_total) 
                                VALUES (?, ?, ?, ?, ?)";
                    $stmt_item = $conn->prepare($sql_item);
                    $stmt_item->bind_param(
                        "isddd",
                        $bill_id,
                        $item_desc,
                        $quantity,
                        $unit_price,
                        $line_total
                    );

                    if (!$stmt_item->execute()) {
                        throw new Exception('Failed to save bill item: ' . $stmt_item->error);
                    }

                    $stmt_item->close();
                }
            }
        }

        // Commit transaction
        $conn->commit();

        // Success - redirect to bill view or AP dashboard
        $_SESSION['success_message'] = 'Bill added successfully!';
        header("Location: view_bill.php?id=" . $bill_id);
        exit;

    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();

        $_SESSION['error_message'] = 'Error: ' . $e->getMessage();
        header("Location: add_bill.php");
        exit;
    }
} else {
    // Not a POST request
    header("Location: add_bill.php");
    exit;
}
?>