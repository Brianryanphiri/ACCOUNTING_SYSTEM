<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once 'includes/quotation_functions.php';

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate required fields
    $required = ['customer_id', 'quotation_date', 'expiry_date'];
    foreach ($required as $field) {
        if (empty($_POST[$field])) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Please fill in all required fields'];
            header("Location: create_quotation.php");
            exit;
        }
    }

    // Validate items
    if (empty($_POST['items']) || !is_array($_POST['items'])) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'At least one item is required'];
        header("Location: create_quotation.php");
        exit;
    }

    // Generate quotation number
    $quotation_number = generateQuotationNumber($conn, $user_id);

    // Calculate totals
    $items = $_POST['items'];
    $totals = calculateQuotationTotals($items);

    // Get status from form
    $status = $_POST['status'] ?? 'Draft';
    $action = $_POST['action'] ?? 'save_draft';

    if ($action === 'save_send') {
        $status = 'Sent';
    }

    // Get shipping amount
    $shipping_amount = $_POST['shipping_amount'] ?? 0;

    // Get notes and terms
    $notes = $_POST['notes'] ?? '';
    $terms = $_POST['terms'] ?? '';

    // Set sent_at timestamp
    $sent_at = ($status === 'Sent') ? date('Y-m-d H:i:s') : null;

    // Insert quotation
    $quotation_sql = "INSERT INTO quotations (
        quotation_number, customer_id, quotation_date, expiry_date,
        status, subtotal, tax_amount, discount_amount, shipping_amount,
        total_amount, notes, terms, created_by, sent_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $quotation_stmt = $conn->prepare($quotation_sql);

    if (!$quotation_stmt) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Prepare failed: ' . $conn->error];
        header("Location: create_quotation.php");
        exit;
    }

    // Bind parameters correctly
    $quotation_stmt->bind_param(
        "sisssddddsdsss",
        $quotation_number,
        $_POST['customer_id'],
        $_POST['quotation_date'],
        $_POST['expiry_date'],
        $status,
        $totals['subtotal'],
        $totals['tax_amount'],
        $totals['discount_amount'],
        $shipping_amount,
        $totals['total_amount'],
        $notes,
        $terms,
        $user_id,
        $sent_at
    );

    if ($quotation_stmt->execute()) {
        $quotation_id = $conn->insert_id;

        // Insert items
        $item_sql = "INSERT INTO quotation_items (
            quotation_id, description, quantity, unit_price,
            discount_rate, tax_rate, line_total
        ) VALUES (?, ?, ?, ?, ?, ?, ?)";

        $item_stmt = $conn->prepare($item_sql);

        if (!$item_stmt) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Prepare items failed: ' . $conn->error];
            header("Location: create_quotation.php");
            exit;
        }

        foreach ($items as $item) {
            // Ensure all required fields exist
            if (empty($item['description']) || !isset($item['quantity']) || !isset($item['unit_price'])) {
                continue; // Skip invalid items
            }

            // Calculate line total
            $quantity = (float) $item['quantity'];
            $unit_price = (float) $item['unit_price'];
            $discount_rate = isset($item['discount_rate']) ? (float) $item['discount_rate'] : 0;
            $tax_rate = isset($item['tax_rate']) ? (float) $item['tax_rate'] : 0;

            $line_total = $quantity * $unit_price;
            $line_discount = ($discount_rate / 100) * $line_total;
            $line_total_after_discount = $line_total - $line_discount;
            $line_tax = ($tax_rate / 100) * $line_total_after_discount;
            $final_line_total = $line_total_after_discount + $line_tax;

            $item_stmt->bind_param(
                "isddddd",
                $quotation_id,
                $item['description'],
                $quantity,
                $unit_price,
                $discount_rate,
                $tax_rate,
                $final_line_total
            );

            if (!$item_stmt->execute()) {
                error_log("Failed to insert item: " . $item_stmt->error);
            }
        }
        $item_stmt->close();

        $_SESSION['message'] = [
            'type' => 'success',
            'text' => "Quotation created successfully! Number: $quotation_number"
        ];

        // Redirect based on action
        if ($action === 'save_send') {
            header("Location: email_quotation.php?id=$quotation_id");
        } else {
            header("Location: view_quotation.php?id=$quotation_id");
        }
        exit;

    } else {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to create quotation: ' . $quotation_stmt->error];
        header("Location: create_quotation.php");
        exit;
    }

    $quotation_stmt->close();
    $conn->close();
} else {
    header("Location: create_quotation.php");
    exit;
}
?>