<?php
// Accounts Receivable Helper Functions

// FIXED: Using __DIR__ based path
require_once __DIR__ . '/../../../includes/db_connect.php';

/**
 * Generate next invoice number
 */
function generateInvoiceNumber($user_id, $conn = null)
{
    if (!$conn) {
        global $conn;
    }

    $year = date('Y');
    $month = date('m');

    $stmt = $conn->prepare("
        SELECT MAX(CAST(SUBSTRING(invoice_number, 5) AS UNSIGNED)) as last_num 
        FROM invoices 
        WHERE user_id = ? AND invoice_number LIKE 'INV-%'
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $next_num = ($row['last_num'] ?? 0) + 1;
    $stmt->close();
    return sprintf("INV-%06d", $next_num);
}

/**
 * Generate a unique payment reference number
 */
function generatePaymentReference($user_id, $conn = null)
{
    if (!$conn) {
        global $conn;
    }

    $prefix = "PAY";
    $year = date('Y');
    $month = date('m');

    // Check if ar_transactions table exists
    $table_exists = false;
    $check_table = $conn->query("SHOW TABLES LIKE 'ar_transactions'");
    if ($check_table && $check_table->num_rows > 0) {
        $table_exists = true;
    }

    if ($table_exists) {
        // Get the last payment reference for this user
        $stmt = $conn->prepare("
            SELECT payment_reference 
            FROM ar_transactions 
            WHERE user_id = ? 
            AND payment_reference LIKE ?
            ORDER BY id DESC 
            LIMIT 1
        ");
        $search_pattern = $prefix . "-" . $year . $month . "%";
        $stmt->bind_param("is", $user_id, $search_pattern);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $last_ref = $result->fetch_assoc()['payment_reference'];
            // Extract the sequential number
            $parts = explode('-', $last_ref);
            $last_number = intval(end($parts));
            $next_number = $last_number + 1;
        } else {
            $next_number = 1;
        }
        if (isset($stmt))
            $stmt->close();
    } else {
        // Check if payments_ar table exists
        $check_table2 = $conn->query("SHOW TABLES LIKE 'payments_ar'");
        if ($check_table2 && $check_table2->num_rows > 0) {
            // Get count of payments for this month
            $stmt = $conn->prepare("
                SELECT COUNT(*) as payment_count 
                FROM payments_ar 
                WHERE user_id = ? 
                AND MONTH(payment_date) = MONTH(CURDATE())
                AND YEAR(payment_date) = YEAR(CURDATE())
            ");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $next_number = ($row['payment_count'] ?? 0) + 1;
            $stmt->close();
        } else {
            // If no payment table exists, generate timestamp-based
            $next_number = intval(date('His')) + rand(100, 999);
        }
    }

    // Format the number with leading zeros
    $formatted_number = str_pad($next_number, 4, '0', STR_PAD_LEFT);

    // Create the reference
    $reference = $prefix . "-" . $year . $month . "-" . $formatted_number;

    return $reference;
}

/**
 * Alternative: Generate invoice number function for AR module - FIXED: Using invoices table only
 */
function generateInvoiceNumberAR($user_id, $conn = null)
{
    if (!$conn) {
        global $conn;
    }

    $prefix = "INV";
    $year = date('Y');
    $month = date('m');

    // FIXED: Using invoices table only
    $stmt = $conn->prepare("
        SELECT invoice_number 
        FROM invoices 
        WHERE user_id = ? 
        AND invoice_number LIKE ?
        ORDER BY id DESC 
        LIMIT 1
    ");
    $search_pattern = $prefix . "-" . $year . $month . "%";
    $stmt->bind_param("is", $user_id, $search_pattern);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows > 0) {
        $last_inv = $result->fetch_assoc()['invoice_number'];
        // Extract the sequential number
        $parts = explode('-', $last_inv);
        $last_number = intval(end($parts));
        $next_number = $last_number + 1;
    } else {
        $next_number = 1;
    }
    $stmt->close();

    // Format the number with leading zeros
    $formatted_number = str_pad($next_number, 4, '0', STR_PAD_LEFT);

    // Create the invoice number
    $invoice_number = $prefix . "-" . $year . $month . "-" . $formatted_number;

    return $invoice_number;
}

/**
 * Calculate invoice due date based on payment terms
 */
function calculateDueDate($invoice_date, $payment_terms)
{
    $due_date = new DateTime($invoice_date);

    switch ($payment_terms) {
        case 'NET_7':
            $due_date->modify('+7 days');
            break;
        case 'NET_14':
            $due_date->modify('+14 days');
            break;
        case 'NET_30':
            $due_date->modify('+30 days');
            break;
        case 'NET_60':
            $due_date->modify('+60 days');
            break;
        case 'EOM':
            $due_date->modify('last day of this month');
            break;
        default:
            $due_date->modify('+30 days'); // Default to NET 30
    }

    return $due_date->format('Y-m-d');
}

/**
 * Post invoice to General Ledger
 */
function postInvoiceToGL($invoice_id, $user_id, $customer_id, $total_amount, $tax_amount = 0)
{
    global $conn;

    // Get AR control account
    $stmt = $conn->prepare("
        SELECT account_number 
        FROM ar_control_accounts 
        WHERE user_id = ? AND is_active = 1 
        LIMIT 1
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $ar_account = $result->fetch_assoc();
    $stmt->close();

    if (!$ar_account) {
        return false; // No AR control account configured
    }

    // Get revenue account
    $revenue_account = '4010'; // Default sales revenue account

    // Create GL entry
    $journal_date = date('Y-m-d');
    $reference = "INV-" . str_pad($invoice_id, 6, '0', STR_PAD_LEFT);

    // Debit: Accounts Receivable
    $stmt = $conn->prepare("
        INSERT INTO general_ledger (user_id, transaction_date, account_id, description, debit, credit)
        VALUES (?, ?, ?, ?, ?, 0)
    ");
    $stmt->bind_param("isisd", $user_id, $journal_date, $ar_account['account_number'], $reference, $total_amount);
    $stmt->execute();
    $stmt->close();

    // Credit: Revenue
    $revenue_amount = $total_amount - $tax_amount;
    $stmt = $conn->prepare("
        INSERT INTO general_ledger (user_id, transaction_date, account_id, description, debit, credit)
        VALUES (?, ?, ?, ?, 0, ?)
    ");
    $stmt->bind_param("isisd", $user_id, $journal_date, $revenue_account, $reference, $revenue_amount);
    $stmt->execute();
    $stmt->close();

    // Credit: Tax Payable (if any)
    if ($tax_amount > 0) {
        $tax_account = '2200'; // Default tax payable account
        $stmt = $conn->prepare("
            INSERT INTO general_ledger (user_id, transaction_date, account_id, description, debit, credit)
            VALUES (?, ?, ?, ?, 0, ?)
        ");
        $stmt->bind_param("isisd", $user_id, $journal_date, $tax_account, $reference, $tax_amount);
        $stmt->execute();
        $stmt->close();
    }

    return true;
}

/**
 * Post payment to General Ledger
 */
function postPaymentToGL($payment_id, $user_id, $customer_id, $payment_amount, $payment_method = 'Cash')
{
    global $conn;

    // Get AR control account
    $stmt = $conn->prepare("
        SELECT account_number 
        FROM ar_control_accounts 
        WHERE user_id = ? AND is_active = 1 
        LIMIT 1
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $ar_account = $result->fetch_assoc();
    $stmt->close();

    if (!$ar_account) {
        return false; // No AR control account configured
    }

    // Get cash/bank account based on payment method
    switch ($payment_method) {
        case 'Cash':
            $cash_account = '1010'; // Default cash account
            break;
        case 'Bank Transfer':
        case 'Cheque':
            $cash_account = '1020'; // Default bank account
            break;
        case 'Credit Card':
            $cash_account = '1030'; // Default credit card clearing account
            break;
        default:
            $cash_account = '1010'; // Default to cash
    }

    // Create GL entry
    $journal_date = date('Y-m-d');
    $reference = "PAY-" . str_pad($payment_id, 6, '0', STR_PAD_LEFT);

    // Debit: Cash/Bank Account
    $stmt = $conn->prepare("
        INSERT INTO general_ledger (user_id, transaction_date, account_id, description, debit, credit)
        VALUES (?, ?, ?, ?, ?, 0)
    ");
    $stmt->bind_param("isisd", $user_id, $journal_date, $cash_account, $reference, $payment_amount);
    $stmt->execute();
    $stmt->close();

    // Credit: Accounts Receivable
    $stmt = $conn->prepare("
        INSERT INTO general_ledger (user_id, transaction_date, account_id, description, debit, credit)
        VALUES (?, ?, ?, ?, 0, ?)
    ");
    $stmt->bind_param("isisd", $user_id, $journal_date, $ar_account['account_number'], $reference, $payment_amount);
    $stmt->execute();
    $stmt->close();

    return true;
}

/**
 * Calculate AR aging - FIXED: Using invoices table only
 */
function calculateARAging($user_id, $as_of_date = null)
{
    global $conn;

    if (!$as_of_date) {
        $as_of_date = date('Y-m-d');
    }

    // Update AR aging table - FIXED: Using invoices table only
    $stmt = $conn->prepare("
        INSERT INTO ar_aging (user_id, customer_id, as_of_date, current, days_1_30, days_31_60, days_61_90, days_91_180, over_180, total_outstanding)
        SELECT 
            i.user_id,
            i.customer_id,
            ? as as_of_date,
            SUM(CASE WHEN DATEDIFF(?, i.due_date) <= 0 THEN i.balance_due ELSE 0 END) as current,
            SUM(CASE WHEN DATEDIFF(?, i.due_date) BETWEEN 1 AND 30 THEN i.balance_due ELSE 0 END) as days_1_30,
            SUM(CASE WHEN DATEDIFF(?, i.due_date) BETWEEN 31 AND 60 THEN i.balance_due ELSE 0 END) as days_31_60,
            SUM(CASE WHEN DATEDIFF(?, i.due_date) BETWEEN 61 AND 90 THEN i.balance_due ELSE 0 END) as days_61_90,
            SUM(CASE WHEN DATEDIFF(?, i.due_date) BETWEEN 91 AND 180 THEN i.balance_due ELSE 0 END) as days_91_180,
            SUM(CASE WHEN DATEDIFF(?, i.due_date) > 180 THEN i.balance_due ELSE 0 END) as over_180,
            SUM(i.balance_due) as total_outstanding
        FROM invoices i
        WHERE i.user_id = ? AND i.balance_due > 0
        GROUP BY i.user_id, i.customer_id
        ON DUPLICATE KEY UPDATE
            current = VALUES(current),
            days_1_30 = VALUES(days_1_30),
            days_31_60 = VALUES(days_31_60),
            days_61_90 = VALUES(days_61_90),
            days_91_180 = VALUES(days_91_180),
            over_180 = VALUES(over_180),
            total_outstanding = VALUES(total_outstanding),
            last_updated = CURRENT_TIMESTAMP
    ");

    $stmt->bind_param(
        "ssssssssi",
        $as_of_date,
        $as_of_date,
        $as_of_date,
        $as_of_date,
        $as_of_date,
        $as_of_date,
        $as_of_date,
        $as_of_date,
        $user_id
    );

    return $stmt->execute();
}

/**
 * Validate customer credit limit
 */
function validateCreditLimit($customer_id, $invoice_amount)
{
    global $conn;

    $stmt = $conn->prepare("
        SELECT c.credit_limit, COALESCE(SUM(i.balance_due), 0) as current_balance
        FROM customers c
        LEFT JOIN invoices i ON c.id = i.customer_id AND i.balance_due > 0
        WHERE c.id = ?
        GROUP BY c.id
    ");
    $stmt->bind_param("i", $customer_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $customer = $result->fetch_assoc();
    $stmt->close();

    if (!$customer) {
        return false;
    }

    $new_balance = ($customer['current_balance'] ?? 0) + $invoice_amount;
    $credit_limit = $customer['credit_limit'] ?? 0;

    // If credit limit is 0, no limit (unlimited credit)
    if ($credit_limit == 0) {
        return true;
    }

    return $new_balance <= $credit_limit;
}

/**
 * Generate customer statement - FIXED: Using invoices table only
 */
function generateCustomerStatement($customer_id, $start_date = null, $end_date = null)
{
    global $conn;

    if (!$end_date) {
        $end_date = date('Y-m-d');
    }
    if (!$start_date) {
        $start_date = date('Y-m-d', strtotime('-30 days'));
    }

    $stmt = $conn->prepare("
        SELECT 
            'Invoice' as type,
            invoice_number as reference,
            invoice_date as date,
            total_amount as amount,
            0 as payment,
            balance_due as balance,
            due_date
        FROM invoices 
        WHERE customer_id = ? AND invoice_date BETWEEN ? AND ?
        
        UNION ALL
        
        SELECT 
            'Payment' as type,
            payment_number as reference,
            payment_date as date,
            0 as amount,
            total_amount as payment,
            0 as balance,
            NULL as due_date
        FROM payments_ar 
        WHERE customer_id = ? AND payment_date BETWEEN ? AND ?
        
        ORDER BY date DESC, reference
    ");

    $stmt->bind_param("isssis", $customer_id, $start_date, $end_date, $customer_id, $start_date, $end_date);
    $stmt->execute();
    $result = $stmt->get_result();

    $transactions = [];
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
    $stmt->close();

    return $transactions;
}

/**
 * Send invoice email
 */
function sendInvoiceEmail($invoice_id, $customer_email, $invoice_pdf_path = null)
{
    // This is a placeholder for email functionality
    // In a real system, you would use PHPMailer or similar

    $subject = "Invoice from Your Company";
    $message = "Dear Customer,\n\n";
    $message .= "Please find attached your invoice.\n\n";
    $message .= "Thank you for your business!\n\n";
    $message .= "Best regards,\n";
    $message .= "Accounts Department";

    // Log the email attempt
    error_log("Invoice email sent to: $customer_email, Invoice ID: $invoice_id");

    return true; // Return true for demo purposes
}

/**
 * Calculate invoice statistics for dashboard - FIXED: Using invoices table only
 */
function getInvoiceStats($user_id, $period = 'current_month')
{
    global $conn;

    switch ($period) {
        case 'current_month':
            $date_condition = "AND MONTH(invoice_date) = MONTH(CURDATE()) AND YEAR(invoice_date) = YEAR(CURDATE())";
            break;
        case 'last_month':
            $date_condition = "AND MONTH(invoice_date) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND YEAR(invoice_date) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))";
            break;
        case 'current_year':
            $date_condition = "AND YEAR(invoice_date) = YEAR(CURDATE())";
            break;
        default:
            $date_condition = "";
    }

    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_invoices,
            SUM(total_amount) as total_amount,
            SUM(balance_due) as total_outstanding,
            SUM(CASE WHEN balance_due = 0 THEN 1 ELSE 0 END) as paid_invoices,
            SUM(CASE WHEN balance_due > 0 AND due_date < CURDATE() THEN 1 ELSE 0 END) as overdue_invoices
        FROM invoices 
        WHERE user_id = ? {$date_condition}
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats = $result->fetch_assoc();
    $stmt->close();

    return $stats;
}

/**
 * Apply payment to invoice - FIXED: Using invoices table only
 */
function applyPaymentToInvoice($invoice_id, $payment_amount, $payment_id, $conn = null)
{
    if (!$conn) {
        global $conn;
    }

    // Get current invoice balance
    $stmt = $conn->prepare("SELECT balance_due, total_amount FROM invoices WHERE id = ?");
    $stmt->bind_param("i", $invoice_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $invoice = $result->fetch_assoc();
    $stmt->close();

    if (!$invoice) {
        return false;
    }

    $new_balance = $invoice['balance_due'] - $payment_amount;
    if ($new_balance < 0) {
        $new_balance = 0; // Don't allow negative balance
    }

    // Update invoice balance
    $stmt = $conn->prepare("UPDATE invoices SET balance_due = ? WHERE id = ?");
    $stmt->bind_param("di", $new_balance, $invoice_id);
    $stmt->execute();
    $stmt->close();

    // Record payment application
    $stmt = $conn->prepare("
        INSERT INTO payment_applications (payment_id, invoice_id, amount_applied, application_date)
        VALUES (?, ?, ?, NOW())
    ");
    $stmt->bind_param("iid", $payment_id, $invoice_id, $payment_amount);
    $stmt->execute();
    $stmt->close();

    // Update invoice status if fully paid
    if ($new_balance == 0) {
        $stmt = $conn->prepare("UPDATE invoices SET status = 'Paid', payment_date = NOW() WHERE id = ?");
        $stmt->bind_param("i", $invoice_id);
        $stmt->execute();
        $stmt->close();
    }

    return true;
}
?>