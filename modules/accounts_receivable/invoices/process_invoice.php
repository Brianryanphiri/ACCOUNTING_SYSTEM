<?php
if (session_status() === PHP_SESSION_NONE)
    session_start();
require_once __DIR__ . '/../../../includes/db_connect.php';
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../../../includes/AccountingEngine.php';

// Check permission
requirePermission(['Super Admin', 'Admin', 'Accountant', 'Sales']);

$user_id = $_SESSION['user_id'];

// Check if this is an AJAX request
$is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// Validate CSRF token
if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
    if ($is_ajax) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
        exit;
    }
    setFlash('error', 'Invalid CSRF token');
    header("Location: " . BASE_URL . "modules/accounts_receivable/invoices/index.php");
    exit;
}

$action = $_POST['action'] ?? '';
$invoice_id = isset($_POST['invoice_id']) ? intval($_POST['invoice_id']) : null;

try {
    $conn->begin_transaction();

    // Calculate totals server-side
    $subtotal = 0;
    $total_discount = 0;
    $taxable_amount = 0;
    $vat_amount = 0;

    $items_data = [];
    if (isset($_POST['items']) && is_array($_POST['items'])) {
        foreach ($_POST['items'] as $index => $item) {
            $quantity = floatval($item['quantity'] ?? 1);
            $unit_price = floatval($item['unit_price'] ?? 0);
            $discount_percent = floatval($item['discount_percent'] ?? 0);
            $vat_rate = floatval($item['vat_rate'] ?? 0);

            $line_subtotal = $quantity * $unit_price;
            $line_discount = $line_subtotal * ($discount_percent / 100);
            $line_taxable = $line_subtotal - $line_discount;
            $line_vat = $line_taxable * ($vat_rate / 100);
            $line_total = $line_taxable + $line_vat;

            $subtotal += $line_subtotal;
            $total_discount += $line_discount;
            $taxable_amount += $line_taxable;
            $vat_amount += $line_vat;

            $items_data[] = [
                'description' => $item['description'],
                'account_id' => intval($item['account_id']),
                'quantity' => $quantity,
                'unit_price' => $unit_price,
                'discount_percent' => $discount_percent,
                'vat_rate' => $vat_rate,
                'line_subtotal' => $line_subtotal,
                'line_discount' => $line_discount,
                'line_taxable' => $line_taxable,
                'line_vat' => $line_vat,
                'line_total' => $line_total
            ];
        }
    }

    $total_amount = $taxable_amount + $vat_amount;

    // Determine status based on action
    $status = match ($action) {
        'save_draft' => 'Draft',
        'save_post' => 'Sent',
        'void' => 'Void',
        'mark_sent' => 'Sent',
        default => 'Draft'
    };

    if ($invoice_id) {
        // Update existing invoice
        $stmt = $conn->prepare("
            UPDATE invoices SET 
                customer_id = ?, invoice_date = ?, due_date = ?, reference = ?,
                subtotal = ?, discount_amount = ?, taxable_amount = ?, 
                vat_amount = ?, total_amount = ?, notes = ?, terms = ?,
                status = ?, updated_at = NOW()
            WHERE id = ? AND user_id = ?
        ");

        $stmt->bind_param(
            "isssdddddsssii",
            $_POST['customer_id'],
            $_POST['invoice_date'],
            $_POST['due_date'],
            $_POST['reference'] ?? '',
            $subtotal,
            $total_discount,
            $taxable_amount,
            $vat_amount,
            $total_amount,
            $_POST['notes'] ?? '',
            $_POST['terms'] ?? '',
            $status,
            $invoice_id,
            $user_id
        );

        $stmt->execute();
        $stmt->close();

        // Delete existing items
        $stmt = $conn->prepare("DELETE FROM invoice_items WHERE invoice_id = ?");
        $stmt->bind_param("i", $invoice_id);
        $stmt->execute();
        $stmt->close();

    } else {
        // Create new invoice
        $invoice_number = $_POST['invoice_number'] ?? generateDocumentNumber('invoice');

        $stmt = $conn->prepare("
            INSERT INTO invoices (
                user_id, customer_id, invoice_number, invoice_date, due_date,
                reference, subtotal, discount_amount, taxable_amount, vat_amount,
                total_amount, amount_paid, balance_due, status, payment_status,
                notes, terms, created_by, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, 'Unpaid', ?, ?, ?, NOW())
        ");

        $balance_due = $total_amount;

        $stmt->bind_param(
            "iisssddddddssssi",
            $user_id,
            $_POST['customer_id'],
            $invoice_number,
            $_POST['invoice_date'],
            $_POST['due_date'],
            $_POST['reference'] ?? '',
            $subtotal,
            $total_discount,
            $taxable_amount,
            $vat_amount,
            $total_amount,
            $balance_due,
            $status,
            $_POST['notes'] ?? '',
            $_POST['terms'] ?? '',
            $user_id
        );

        $stmt->execute();
        $invoice_id = $conn->insert_id;
        $stmt->close();
    }

    // Insert invoice items
    $stmt = $conn->prepare("
        INSERT INTO invoice_items (
            invoice_id, account_id, description, quantity, unit_price,
            discount_percent, vat_rate, line_subtotal, line_discount,
            line_taxable, line_vat, line_total, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");

    foreach ($items_data as $item) {
        $stmt->bind_param(
            "iisidddddddd",
            $invoice_id,
            $item['account_id'],
            $item['description'],
            $item['quantity'],
            $item['unit_price'],
            $item['discount_percent'],
            $item['vat_rate'],
            $item['line_subtotal'],
            $item['line_discount'],
            $item['line_taxable'],
            $item['line_vat'],
            $item['line_total']
        );
        $stmt->execute();
    }
    $stmt->close();

    // Handle specific actions
    switch ($action) {
        case 'save_post':
            $engine = new AccountingEngine($conn);
            $result = $engine->postInvoice($invoice_id, $user_id);
            if (!$result['success']) {
                throw new Exception("GL posting failed: " . $result['message']);
            }
            break;

        case 'void':
            // Check if invoice can be voided
            $check = $conn->prepare("SELECT status, amount_paid FROM invoices WHERE id = ?");
            $check->bind_param("i", $invoice_id);
            $check->execute();
            $invoice = $check->get_result()->fetch_assoc();
            $check->close();

            if ($invoice['amount_paid'] > 0) {
                throw new Exception("Cannot void an invoice with payments");
            }

            // If invoice was posted, reverse GL entries
            $engine = new AccountingEngine($conn);
            $result = $engine->reverseInvoice($invoice_id, $user_id);
            if (!$result['success']) {
                throw new Exception("GL reversal failed: " . $result['message']);
            }
            break;

        case 'send_email':
            require_once __DIR__ . '/../../../includes/PdfGenerator.php';
            require_once __DIR__ . '/../../../includes/Mailer.php';

            // Generate PDF
            $pdf = new MwamboPdf($conn);
            $pdf_path = $pdf->generateInvoice($invoice_id);

            // Get customer email
            $stmt = $conn->prepare("
                SELECT c.email, c.customer_name, i.invoice_number 
                FROM invoices i
                JOIN customers c ON i.customer_id = c.id
                WHERE i.id = ?
            ");
            $stmt->bind_param("i", $invoice_id);
            $stmt->execute();
            $invoice_data = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (empty($invoice_data['email'])) {
                throw new Exception("Customer has no email address");
            }

            // Send email
            $mailer = new MwamboMailer();
            $sent = $mailer->sendInvoice(
                $invoice_data['email'],
                $invoice_data['customer_name'],
                $invoice_data['invoice_number'],
                $pdf_path
            );

            if (!$sent) {
                throw new Exception("Failed to send email");
            }

            // Log email
            $stmt = $conn->prepare("
                INSERT INTO invoice_emails (invoice_id, recipient_email, sent_at, status)
                VALUES (?, ?, NOW(), 'Sent')
            ");
            $stmt->bind_param("is", $invoice_id, $invoice_data['email']);
            $stmt->execute();
            $stmt->close();

            // Clean up temp file
            if (file_exists($pdf_path)) {
                unlink($pdf_path);
            }
            break;

        case 'mark_sent':
            // Just update status (already done above)
            break;
    }

    // Log the action
    auditLog(
        $conn,
        $user_id,
        'Invoice',
        $action === 'void' ? 'DELETE' : 'UPDATE',
        "Invoice #" . ($invoice_number ?? $invoice_id) . " - Action: $action",
        $invoice_id
    );

    $conn->commit();

    // Return response
    if ($is_ajax) {
        echo json_encode([
            'success' => true,
            'invoice_id' => $invoice_id,
            'message' => 'Invoice processed successfully'
        ]);
        exit;
    }

    // Redirect for form submission
    $message = $action === 'save_draft' ? 'Invoice saved as draft' : 'Invoice posted successfully';
    setFlash('success', $message);

    if ($action === 'save_draft') {
        header("Location: " . BASE_URL . "modules/accounts_receivable/invoices/edit_invoice.php?id=" . $invoice_id);
    } else {
        header("Location: " . BASE_URL . "modules/accounts_receivable/invoices/view_invoice.php?id=" . $invoice_id);
    }
    exit;

} catch (Exception $e) {
    $conn->rollback();

    if ($is_ajax) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }

    setFlash('error', 'Error processing invoice: ' . $e->getMessage());
    header("Location: " . BASE_URL . "modules/accounts_receivable/invoices/" .
        ($invoice_id ? "edit_invoice.php?id=" . $invoice_id : "create_invoice.php"));
    exit;
}
?>