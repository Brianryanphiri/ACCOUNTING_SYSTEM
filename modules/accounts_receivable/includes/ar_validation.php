<?php
// Accounts Receivable Validation Functions

require_once __DIR__ . '/../../../includes/db_connect.php';

/**
 * Validate invoice data before saving
 */
function validateInvoiceData($data, $conn = null)
{
    if (!$conn) {
        global $conn;
    }

    $errors = [];

    // Required fields
    if (empty($data['customer_id'])) {
        $errors[] = "Customer is required";
    }

    if (empty($data['invoice_date'])) {
        $errors[] = "Invoice date is required";
    }

    if (empty($data['due_date'])) {
        $errors[] = "Due date is required";
    }

    if (empty($data['currency'])) {
        $errors[] = "Currency is required";
    }

    // Validate dates
    if (!empty($data['invoice_date']) && !empty($data['due_date'])) {
        if (strtotime($data['due_date']) < strtotime($data['invoice_date'])) {
            $errors[] = "Due date cannot be before invoice date";
        }
    }

    // Validate customer exists and belongs to user
    if (!empty($data['customer_id']) && isset($data['user_id'])) {
        $stmt = $conn->prepare("SELECT id FROM customers WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ii", $data['customer_id'], $data['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows == 0) {
            $errors[] = "Invalid customer selected";
        }
        $stmt->close();
    }

    return $errors;
}

/**
 * Validate invoice items
 */
function validateInvoiceItems($items)
{
    $errors = [];

    if (empty($items) || !is_array($items)) {
        $errors[] = "At least one item is required";
        return $errors;
    }

    $valid_items = 0;
    foreach ($items as $index => $item) {
        if (empty($item['description'])) {
            $errors[] = "Item #" . ($index + 1) . ": Description is required";
        }

        if (!isset($item['quantity']) || floatval($item['quantity']) <= 0) {
            $errors[] = "Item #" . ($index + 1) . ": Quantity must be greater than 0";
        }

        if (!isset($item['unit_price']) || floatval($item['unit_price']) < 0) {
            $errors[] = "Item #" . ($index + 1) . ": Unit price must be a positive number";
        }

        if (!empty($item['description']) && floatval($item['quantity'] ?? 0) > 0 && floatval($item['unit_price'] ?? 0) >= 0) {
            $valid_items++;
        }
    }

    if ($valid_items == 0) {
        $errors[] = "At least one valid item is required";
    }

    return $errors;
}

/**
 * Validate payment data
 */
function validatePaymentData($data, $conn = null)
{
    if (!$conn) {
        global $conn;
    }

    $errors = [];

    // Required fields
    if (empty($data['payment_date'])) {
        $errors[] = "Payment date is required";
    }

    if (!isset($data['payment_amount']) || floatval($data['payment_amount']) <= 0) {
        $errors[] = "Payment amount must be greater than 0";
    }

    if (empty($data['payment_method'])) {
        $errors[] = "Payment method is required";
    }

    if (empty($data['currency'])) {
        $errors[] = "Currency is required";
    }

    // Validate customer or invoice
    if (empty($data['customer_id']) && empty($data['invoice_id'])) {
        $errors[] = "Either customer or invoice must be specified";
    }

    // Validate invoice if provided
    if (!empty($data['invoice_id']) && isset($data['user_id'])) {
        $stmt = $conn->prepare("SELECT balance_due, total_amount, status FROM invoices WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ii", $data['invoice_id'], $data['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows == 0) {
            $errors[] = "Invalid invoice selected";
        } else {
            $invoice = $result->fetch_assoc();

            // Check if payment exceeds balance due
            if (floatval($data['payment_amount']) > $invoice['balance_due']) {
                $errors[] = "Payment amount cannot exceed balance due (MWK " . number_format($invoice['balance_due'], 2) . ")";
            }

            // Check if invoice is already paid
            if ($invoice['balance_due'] <= 0) {
                $errors[] = "Invoice is already fully paid";
            }

            // Check if invoice is not in a payable status
            if (in_array($invoice['status'], ['Draft', 'Cancelled', 'Void'])) {
                $errors[] = "Cannot record payment for invoice with status: " . $invoice['status'];
            }
        }
        $stmt->close();
    }

    return $errors;
}

/**
 * Validate customer data
 */
function validateCustomerData($data, $conn = null, $customer_id = null)
{
    if (!$conn) {
        global $conn;
    }

    $errors = [];

    // Required fields
    if (empty($data['customer_name'])) {
        $errors[] = "Customer name is required";
    }

    if (empty($data['email'])) {
        $errors[] = "Email is required";
    } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }

    if (empty($data['phone'])) {
        $errors[] = "Phone number is required";
    }

    // Check for duplicate email
    if (!empty($data['email']) && isset($data['user_id'])) {
        $sql = "SELECT id FROM customers WHERE email = ? AND user_id = ?";
        $params = [$data['email'], $data['user_id']];

        if ($customer_id) {
            $sql .= " AND id != ?";
            $params[] = $customer_id;
        }

        $stmt = $conn->prepare($sql);
        if ($customer_id) {
            $stmt->bind_param("sii", $data['email'], $data['user_id'], $customer_id);
        } else {
            $stmt->bind_param("si", $data['email'], $data['user_id']);
        }
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $errors[] = "Email already exists for another customer";
        }
        $stmt->close();
    }

    // Validate credit limit
    if (isset($data['credit_limit']) && floatval($data['credit_limit']) < 0) {
        $errors[] = "Credit limit cannot be negative";
    }

    return $errors;
}

/**
 * Check if customer has exceeded credit limit
 */
function checkCreditLimit($customer_id, $conn = null)
{
    if (!$conn) {
        global $conn;
    }

    $stmt = $conn->prepare("
        SELECT 
            c.customer_name,
            c.credit_limit,
            COALESCE(SUM(i.balance_due), 0) as current_balance
        FROM customers c
        LEFT JOIN invoices i ON c.id = i.customer_id AND i.balance_due > 0
        WHERE c.id = ?
        GROUP BY c.id, c.customer_name, c.credit_limit
    ");
    $stmt->bind_param("i", $customer_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();

    if (!$data) {
        return ['error' => 'Customer not found'];
    }

    $credit_limit = floatval($data['credit_limit'] ?? 0);
    $current_balance = floatval($data['current_balance'] ?? 0);

    // If credit limit is 0, treat as unlimited
    if ($credit_limit == 0) {
        return [
            'customer_name' => $data['customer_name'],
            'credit_limit' => 'Unlimited',
            'current_balance' => $current_balance,
            'available_credit' => 'Unlimited',
            'status' => 'ok'
        ];
    }

    $available_credit = $credit_limit - $current_balance;

    return [
        'customer_name' => $data['customer_name'],
        'credit_limit' => $credit_limit,
        'current_balance' => $current_balance,
        'available_credit' => $available_credit,
        'status' => $available_credit >= 0 ? 'ok' : 'exceeded',
        'exceeded_by' => $available_credit < 0 ? abs($available_credit) : 0
    ];
}

/**
 * Validate date range
 */
function validateDateRange($start_date, $end_date)
{
    $errors = [];

    if (empty($start_date)) {
        $errors[] = "Start date is required";
    }

    if (empty($end_date)) {
        $errors[] = "End date is required";
    }

    if (!empty($start_date) && !empty($end_date)) {
        if (strtotime($end_date) < strtotime($start_date)) {
            $errors[] = "End date cannot be before start date";
        }

        // Optional: Limit date range to 1 year
        $year_in_seconds = 365 * 24 * 60 * 60;
        if (strtotime($end_date) - strtotime($start_date) > $year_in_seconds) {
            $errors[] = "Date range cannot exceed 1 year";
        }
    }

    return $errors;
}

/**
 * Validate tax rate
 */
function validateTaxRate($tax_rate)
{
    $errors = [];

    $rate = floatval($tax_rate);

    if ($rate < 0) {
        $errors[] = "Tax rate cannot be negative";
    }

    if ($rate > 100) {
        $errors[] = "Tax rate cannot exceed 100%";
    }

    return $errors;
}

/**
 * Validate discount
 */
function validateDiscount($discount, $subtotal)
{
    $errors = [];

    $discount_value = floatval($discount);
    $subtotal_value = floatval($subtotal);

    if ($discount_value < 0) {
        $errors[] = "Discount cannot be negative";
    }

    if ($discount_value > $subtotal_value) {
        $errors[] = "Discount cannot exceed subtotal";
    }

    return $errors;
}

/**
 * Check if invoice can be edited
 */
function canEditInvoice($invoice_id, $user_id, $conn = null)
{
    if (!$conn) {
        global $conn;
    }

    $stmt = $conn->prepare("
        SELECT status, balance_due, total_amount 
        FROM invoices 
        WHERE id = ? AND user_id = ?
    ");
    $stmt->bind_param("ii", $invoice_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $invoice = $result->fetch_assoc();
    $stmt->close();

    if (!$invoice) {
        return ['can_edit' => false, 'reason' => 'Invoice not found'];
    }

    // Check if invoice is in editable state
    if (!in_array($invoice['status'], ['Draft', 'Approved'])) {
        return ['can_edit' => false, 'reason' => 'Invoice cannot be edited in its current state'];
    }

    // Check if any payments have been made
    if ($invoice['balance_due'] < $invoice['total_amount']) {
        return ['can_edit' => false, 'reason' => 'Payments have already been recorded against this invoice'];
    }

    return ['can_edit' => true, 'invoice' => $invoice];
}

/**
 * Validate currency code
 */
function validateCurrency($currency)
{
    $valid_currencies = ['MWK', 'USD', 'EUR', 'GBP', 'ZAR'];

    if (!in_array($currency, $valid_currencies)) {
        return ['valid' => false, 'message' => 'Invalid currency code'];
    }

    return ['valid' => true, 'message' => ''];
}

/**
 * Format validation errors for display
 */
function formatValidationErrors($errors)
{
    if (empty($errors)) {
        return '';
    }

    $html = '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4">';
    $html .= '<strong class="font-bold">Please fix the following errors:</strong>';
    $html .= '<ul class="list-disc list-inside mt-2">';

    foreach ($errors as $error) {
        $html .= '<li>' . htmlspecialchars($error) . '</li>';
    }

    $html .= '</ul></div>';

    return $html;
}
?>