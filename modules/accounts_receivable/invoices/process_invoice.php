<?php
// process_invoice.php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once '../includes/ar_functions.php';

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $conn->begin_transaction();

        // Get form data
        $customer_id = $_POST['customer_id'];
        $invoice_number = $_POST['invoice_number'];
        $invoice_date = $_POST['invoice_date'];
        $due_date = $_POST['due_date'];
        $reference = $_POST['reference'] ?? '';
        $currency = $_POST['currency'];
        $description = $_POST['description'] ?? '';
        $delivery_method = $_POST['delivery_method'] ?? 'email';
        $notes = $_POST['notes'] ?? '';
        $action = $_POST['action'] ?? 'save_approve';

        // Parse payment terms
        $payment_terms = json_decode($_POST['payment_terms'] ?? '{}', true);
        $payment_term_name = $payment_terms['term_name'] ?? 'Net 30 Days';
        $payment_term_days = $payment_terms['days'] ?? 30;
        $payment_term_code = $payment_terms['term_code'] ?? 'NET_30';

        // Parse totals
        $totals = json_decode($_POST['totals'] ?? '{}', true);
        $subtotal = floatval($totals['subtotal'] ?? 0);
        $discount = floatval($totals['discount'] ?? 0);
        $shipping = floatval($totals['shipping'] ?? 0);
        $tax = floatval($totals['taxTotal'] ?? 0);
        $grand_total = floatval($totals['grandTotal'] ?? 0);

        // Calculate invoice status
        if ($action === 'save_draft') {
            $status = 'Draft';
        } elseif ($action === 'save_send') {
            $status = 'Issued';
        } else {
            $status = 'Approved';
        }

        $payment_status = 'Unpaid';
        $balance_due = $grand_total;

        // Add shipping to notes if shipping > 0
        if ($shipping > 0) {
            $notes .= (empty($notes) ? '' : "\n") . "Shipping: " . number_format($shipping, 2);
        }

        // Check if invoices_ar table exists and use it, otherwise use invoices table
        $table_exists = false;
        $check_table = $conn->query("SHOW TABLES LIKE 'invoices_ar'");
        if ($check_table->num_rows > 0) {
            $table_exists = true;
        }

        if ($table_exists) {
            // 1. Insert into invoices_ar table - CORRECTED PARAMETER COUNT
            $stmt = $conn->prepare("INSERT INTO invoices_ar (
                user_id, customer_id, invoice_number, invoice_date, due_date, 
                reference, po_number, currency, subtotal, tax_amount, discount_amount,
                total_amount, amount_paid, balance_due, status, payment_status,
                payment_method, notes, terms, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?)");

            $payment_method = 'Bank Transfer'; // Default payment method
            $terms = $description ?: $notes; // Use description or notes as terms
            $po_number = ''; // Default empty PO number

            // CORRECTED: 19 parameters (type string has 19 characters)
            $stmt->bind_param(
                "iissssssdddddsssssi",  // 19 characters for 19 parameters
                $user_id,                // 1. i (user_id)
                $customer_id,            // 2. i (customer_id)
                $invoice_number,         // 3. s (invoice_number)
                $invoice_date,           // 4. s (invoice_date)
                $due_date,               // 5. s (due_date)
                $reference,              // 6. s (reference)
                $po_number,              // 7. s (po_number)
                $currency,               // 8. s (currency)
                $subtotal,               // 9. d (subtotal)
                $tax,                    // 10. d (tax_amount)
                $discount,               // 11. d (discount_amount)
                $grand_total,            // 12. d (total_amount)
                $balance_due,            // 13. d (balance_due) - Goes to 13th placeholder
                $status,                 // 14. s (status)
                $payment_status,         // 15. s (payment_status)
                $payment_method,         // 16. s (payment_method)
                $notes,                  // 17. s (notes)
                $terms,                  // 18. s (terms)
                $user_id                 // 19. i (created_by)
            );
        } else {
            // 1. Insert into invoices table (fallback)
            $stmt = $conn->prepare("INSERT INTO invoices (
                user_id, customer_id, invoice_number, invoice_date, due_date, 
                total_amount, balance_due, status, payment_status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");

            $stmt->bind_param(
                "iisssddss",
                $user_id,
                $customer_id,
                $invoice_number,
                $invoice_date,
                $due_date,
                $grand_total,
                $balance_due,
                $status,
                $payment_status
            );
        }

        if (!$stmt->execute()) {
            error_log("SQL Error: " . $stmt->error);
            error_log("Error No: " . $stmt->errno);
            throw new Exception("Failed to create invoice: " . $stmt->error);
        }

        $invoice_id = $conn->insert_id;
        $stmt->close();

        // 2. Insert invoice items
        if (isset($_POST['items']) && is_array($_POST['items'])) {
            // Check which items table exists
            $items_table_exists = false;
            $check_items_table = $conn->query("SHOW TABLES LIKE 'invoice_lines'");
            if ($check_items_table->num_rows > 0) {
                $items_table_exists = true;
            }

            if ($items_table_exists) {
                // Use invoice_lines table
                $item_stmt = $conn->prepare("INSERT INTO invoice_lines (
                    invoice_id, line_number, description, quantity, unit_price, 
                    tax_rate, tax_amount, line_total, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");

                $line_number = 1;
                foreach ($_POST['items'] as $index => $item) {
                    if (!empty($item['description']) && isset($item['unit_price']) && $item['unit_price'] > 0) {
                        $description = $item['description'];
                        $quantity = floatval($item['quantity'] ?? 1);
                        $unit_price = floatval($item['unit_price']);
                        $tax_rate = floatval($item['tax_rate'] ?? 0);

                        $line_total = $quantity * $unit_price;
                        $tax_amount = $line_total * ($tax_rate / 100);
                        $total_amount = $line_total + $tax_amount;

                        $item_stmt->bind_param(
                            "iisddddd",
                            $invoice_id,
                            $line_number,
                            $description,
                            $quantity,
                            $unit_price,
                            $tax_rate,
                            $tax_amount,
                            $total_amount
                        );

                        if (!$item_stmt->execute()) {
                            throw new Exception("Failed to add invoice item: " . $item_stmt->error);
                        }
                        $line_number++;
                    }
                }
                $item_stmt->close();
            } else {
                // Use invoice_items table (fallback)
                $item_stmt = $conn->prepare("INSERT INTO invoice_items (
                    invoice_id, description, quantity, unit_price, line_total
                ) VALUES (?, ?, ?, ?, ?)");

                foreach ($_POST['items'] as $index => $item) {
                    if (!empty($item['description']) && isset($item['unit_price']) && $item['unit_price'] > 0) {
                        $quantity = floatval($item['quantity'] ?? 1);
                        $unit_price = floatval($item['unit_price']);
                        $line_total = $quantity * $unit_price;

                        $item_stmt->bind_param(
                            "isddd",
                            $invoice_id,
                            $item['description'],
                            $quantity,
                            $unit_price,
                            $line_total
                        );

                        if (!$item_stmt->execute()) {
                            throw new Exception("Failed to add invoice item: " . $item_stmt->error);
                        }
                    }
                }
                $item_stmt->close();
            }
        }

        // 3. Update customer balance (if field exists)
        try {
            $check_balance_field = $conn->query("SHOW COLUMNS FROM customers LIKE 'balance'");
            if ($check_balance_field->num_rows > 0) {
                $balance_stmt = $conn->prepare("
                    UPDATE customers 
                    SET balance = COALESCE(balance, 0) + ?, 
                        total_outstanding = COALESCE(total_outstanding, 0) + ?,
                        updated_at = NOW()
                    WHERE id = ? AND user_id = ?
                ");
                $balance_stmt->bind_param("ddii", $grand_total, $grand_total, $customer_id, $user_id);
                $balance_stmt->execute();
                $balance_stmt->close();
            }
        } catch (Exception $e) {
            // Customer table might not have these fields, continue anyway
            error_log("Customer balance update failed: " . $e->getMessage());
        }

        // 4. Create AR transaction (if table exists)
        try {
            $check_ar_table = $conn->query("SHOW TABLES LIKE 'ar_transactions'");
            if ($check_ar_table->num_rows > 0) {
                $ar_stmt = $conn->prepare("
                    INSERT INTO ar_transactions (
                        user_id, customer_id, invoice_id, transaction_type, 
                        transaction_date, due_date, amount, balance, 
                        status, description, created_at
                    ) VALUES (?, ?, ?, 'Invoice', ?, ?, ?, ?, ?, ?, NOW())
                ");
                $ar_status = $status === 'Draft' ? 'Draft' : 'Open';
                $ar_desc = "Invoice #{$invoice_number}";

                $ar_stmt->bind_param(
                    "iiisssdss",
                    $user_id,
                    $customer_id,
                    $invoice_id,
                    $invoice_date,
                    $due_date,
                    $grand_total,
                    $grand_total,
                    $ar_status,
                    $ar_desc
                );
                $ar_stmt->execute();
                $ar_stmt->close();
            }
        } catch (Exception $e) {
            error_log("AR transaction creation failed: " . $e->getMessage());
        }

        // 5. Create general ledger entry if status is not Draft
        if ($status !== 'Draft') {
            try {
                // Get AR account for customer
                $ar_account_id = null;
                $account_stmt = $conn->prepare("SELECT ar_account_id FROM customers WHERE id = ? AND user_id = ?");
                $account_stmt->bind_param("ii", $customer_id, $user_id);
                $account_stmt->execute();
                $account_result = $account_stmt->get_result();
                if ($account_row = $account_result->fetch_assoc()) {
                    $ar_account_id = $account_row['ar_account_id'];
                }
                $account_stmt->close();

                // If no AR account specified, use default sales revenue account
                if (!$ar_account_id) {
                    $sales_account_stmt = $conn->prepare("
                        SELECT id FROM chart_of_accounts 
                        WHERE user_id = ? AND account_type = 'Income' 
                        ORDER BY id LIMIT 1
                    ");
                    $sales_account_stmt->bind_param("i", $user_id);
                    $sales_account_stmt->execute();
                    $sales_result = $sales_account_stmt->get_result();
                    if ($sales_row = $sales_result->fetch_assoc()) {
                        $ar_account_id = $sales_row['id'];
                    }
                    $sales_account_stmt->close();
                }

                if ($ar_account_id) {
                    // Create journal entry
                    $journal_stmt = $conn->prepare("
                        INSERT INTO journal_entries (date, description, reference_number, created_by_user_id, created_at)
                        VALUES (?, ?, ?, ?, NOW())
                    ");
                    $journal_desc = "Invoice #{$invoice_number} for Customer ID: {$customer_id}";
                    $journal_stmt->bind_param("sssi", $invoice_date, $journal_desc, $invoice_number, $user_id);
                    $journal_stmt->execute();
                    $journal_entry_id = $conn->insert_id;
                    $journal_stmt->close();

                    // Create journal entry lines
                    if ($journal_entry_id) {
                        // Debit: AR Account
                        $journal_line_stmt = $conn->prepare("
                            INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, created_at)
                            VALUES (?, ?, ?, 0, NOW())
                        ");
                        $journal_line_stmt->bind_param("iid", $journal_entry_id, $ar_account_id, $grand_total);
                        $journal_line_stmt->execute();
                        $journal_line_stmt->close();

                        // Credit: Sales Revenue
                        $sales_account_stmt = $conn->prepare("
                            SELECT id FROM chart_of_accounts 
                            WHERE user_id = ? AND (account_name LIKE '%Sales%' OR account_name LIKE '%Revenue%') AND account_type = 'Income'
                            ORDER BY id LIMIT 1
                        ");
                        $sales_account_stmt->bind_param("i", $user_id);
                        $sales_account_stmt->execute();
                        $sales_result = $sales_account_stmt->get_result();
                        if ($sales_row = $sales_result->fetch_assoc()) {
                            $sales_account_id = $sales_row['id'];

                            $journal_line_stmt = $conn->prepare("
                                INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, created_at)
                                VALUES (?, ?, 0, ?, NOW())
                            ");
                            $journal_line_stmt->bind_param("iid", $journal_entry_id, $sales_account_id, $grand_total);
                            $journal_line_stmt->execute();
                            $journal_line_stmt->close();
                        }
                        $sales_account_stmt->close();
                    }

                    // Update invoice with GL journal ID if using invoices_ar table
                    if ($table_exists) {
                        $update_invoice_stmt = $conn->prepare("
                            UPDATE invoices_ar SET gl_journal_id = ? WHERE id = ?
                        ");
                        $update_invoice_stmt->bind_param("ii", $journal_entry_id, $invoice_id);
                        $update_invoice_stmt->execute();
                        $update_invoice_stmt->close();
                    }
                }
            } catch (Exception $e) {
                error_log("GL entry creation failed: " . $e->getMessage());
            }
        }

        $conn->commit();

        // Send email if requested
        if ($action === 'save_send' && $delivery_method === 'email') {
            // Get customer email
            $email_stmt = $conn->prepare("SELECT email, customer_name FROM customers WHERE id = ?");
            $email_stmt->bind_param("i", $customer_id);
            $email_stmt->execute();
            $customer_result = $email_stmt->get_result();
            $customer = $customer_result->fetch_assoc();
            $email_stmt->close();

            if ($customer && !empty($customer['email'])) {
                // Log email sent (if table exists)
                try {
                    $check_email_table = $conn->query("SHOW TABLES LIKE 'invoice_emails'");
                    if ($check_email_table->num_rows > 0) {
                        $email_log = $conn->prepare("
                            INSERT INTO invoice_emails (invoice_id, recipient_email, sent_at, status)
                            VALUES (?, ?, NOW(), 'Sent')
                        ");
                        $email_log->bind_param("is", $invoice_id, $customer['email']);
                        $email_log->execute();
                        $email_log->close();
                    }
                } catch (Exception $e) {
                    error_log("Email logging failed: " . $e->getMessage());
                }
            }
        }

        // Clear saved draft
        if (isset($_SESSION['invoiceDraft'])) {
            unset($_SESSION['invoiceDraft']);
        }

        // Clear localStorage draft
        echo "<script>
            if (typeof localStorage !== 'undefined') {
                localStorage.removeItem('invoiceDraft');
            }
        </script>";

        // Redirect with success message
        $_SESSION['success_message'] = "Invoice #{$invoice_number} created successfully!";

        if ($action === 'save_draft') {
            header("Location: edit_invoice.php?id={$invoice_id}");
        } else {
            header("Location: view_invoice.php?id={$invoice_id}");
        }
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = "Error creating invoice: " . $e->getMessage();
        error_log("Invoice creation error: " . $e->getMessage());
        header("Location: create_invoice.php");
        exit;
    }
} else {
    header("Location: create_invoice.php");
    exit;
}
?>