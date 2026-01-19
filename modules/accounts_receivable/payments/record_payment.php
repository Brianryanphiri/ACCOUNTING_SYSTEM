<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once '../includes/ar_functions.php';

$user_id = $_SESSION['user_id'];
$invoice_id = isset($_GET['invoice_id']) ? intval($_GET['invoice_id']) : 0;

// Fetch invoice details if invoice_id is provided
$invoice = null;
$customer = null;
$balance_due = 0;

if ($invoice_id > 0) {
    // Check which table exists
    $table_exists = false;
    $check_table = $conn->query("SHOW TABLES LIKE 'invoices_ar'");
    if ($check_table->num_rows > 0) {
        $table_exists = true;
    }
    
    $table_name = $table_exists ? 'invoices_ar' : 'invoices';
    
    // Fetch invoice with customer details
    $stmt = $conn->prepare("
        SELECT i.*, c.customer_name, c.email as customer_email, c.phone as customer_phone,
               c.contact_person, c.address, c.credit_limit
        FROM {$table_name} i
        LEFT JOIN customers c ON i.customer_id = c.id AND c.user_id = i.user_id
        WHERE i.id = ? AND i.user_id = ?
    ");
    $stmt->bind_param("ii", $invoice_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $invoice = $result->fetch_assoc();
        $balance_due = floatval($invoice['balance_due'] ?? 0);
        
        // Prepare customer info
        $customer = [
            'name' => $invoice['customer_name'],
            'email' => $invoice['customer_email'],
            'phone' => $invoice['customer_phone'],
            'contact_person' => $invoice['contact_person'],
            'address' => $invoice['address'],
            'credit_limit' => $invoice['credit_limit']
        ];
    }
    $stmt->close();
}

// Get payment methods
$payment_methods = [];
try {
    $stmt = $conn->prepare("
        SELECT * FROM payment_methods 
        WHERE (user_id = ? OR user_id = 0 OR is_default = 1) 
        AND is_active = 1 
        ORDER BY is_default DESC, method_name
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows == 0) {
        $payment_methods = [
            ['id' => 1, 'method_name' => 'Cash', 'method_code' => 'CASH', 'is_default' => 1],
            ['id' => 2, 'method_name' => 'Bank Transfer', 'method_code' => 'BANK_TRANSFER', 'is_default' => 0],
            ['id' => 3, 'method_name' => 'Cheque', 'method_code' => 'CHEQUE', 'is_default' => 0],
            ['id' => 4, 'method_name' => 'Credit Card', 'method_code' => 'CREDIT_CARD', 'is_default' => 0],
            ['id' => 5, 'method_name' => 'Mobile Money', 'method_code' => 'MOBILE_MONEY', 'is_default' => 0],
            ['id' => 6, 'method_name' => 'Online Payment', 'method_code' => 'ONLINE', 'is_default' => 0]
        ];
    } else {
        while ($row = $result->fetch_assoc()) {
            $payment_methods[] = $row;
        }
    }
    $stmt->close();
} catch (Exception $e) {
    $payment_methods = [
        ['id' => 1, 'method_name' => 'Cash', 'method_code' => 'CASH', 'is_default' => 1],
        ['id' => 2, 'method_name' => 'Bank Transfer', 'method_code' => 'BANK_TRANSFER', 'is_default' => 0],
        ['id' => 3, 'method_name' => 'Cheque', 'method_code' => 'CHEQUE', 'is_default' => 0],
        ['id' => 4, 'method_name' => 'Credit Card', 'method_code' => 'CREDIT_CARD', 'is_default' => 0],
        ['id' => 5, 'method_name' => 'Mobile Money', 'method_code' => 'MOBILE_MONEY', 'is_default' => 0],
        ['id' => 6, 'method_name' => 'Online Payment', 'method_code' => 'ONLINE', 'is_default' => 0]
    ];
}

// Get bank accounts for transfer
$bank_accounts = [];
try {
    $stmt = $conn->prepare("
        SELECT * FROM bank_accounts 
        WHERE user_id = ? AND is_active = 1 
        ORDER BY account_name
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $bank_accounts[] = $row;
    }
    $stmt->close();
} catch (Exception $e) {
    // Table might not exist
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    $success = false;
    
    // Validate required fields
    $required_fields = [
        'payment_date' => 'Payment Date',
        'payment_amount' => 'Payment Amount',
        'payment_method' => 'Payment Method',
        'currency' => 'Currency'
    ];
    
    // Add customer_id to required fields if no invoice
    if (!$invoice_id) {
        $required_fields['customer_id'] = 'Customer';
    }
    
    foreach ($required_fields as $field => $label) {
        if (empty($_POST[$field])) {
            $errors[] = "$label is required";
        }
    }
    
    $payment_amount = floatval($_POST['payment_amount'] ?? 0);
    $invoice_id = intval($_POST['invoice_id'] ?? 0);
    
    if ($payment_amount <= 0) {
        $errors[] = "Payment amount must be greater than 0";
    }
    
    if ($invoice_id > 0 && $invoice) {
        if ($payment_amount > $balance_due) {
            $errors[] = "Payment amount cannot exceed the balance due (" . ($invoice['currency'] ?? 'MWK') . " " . number_format($balance_due, 2) . ")";
        }
    }
    
    if (empty($errors)) {
        $conn->begin_transaction();
        
        try {
            $payment_date = $_POST['payment_date'];
            $payment_method = $_POST['payment_method'];
            $reference = $_POST['reference'] ?? '';
            $notes = $_POST['notes'] ?? '';
            $currency = $_POST['currency'];
            $payment_status = $_POST['payment_status'] ?? 'Completed';
            $applied_amount = $_POST['applied_amount'] ?? $payment_amount;
            
            // Generate payment reference number
            $payment_reference = generatePaymentReference($user_id, $conn);
            
            // Check if ar_transactions table exists
            $table_exists = false;
            $check_table = $conn->query("SHOW TABLES LIKE 'ar_transactions'");
            if ($check_table->num_rows > 0) {
                $table_exists = true;
            }
            
            if ($table_exists) {
                // Insert into ar_transactions table
                $stmt = $conn->prepare("
                    INSERT INTO ar_transactions (
                        user_id, customer_id, invoice_id, transaction_type, 
                        transaction_date, payment_method, reference, 
                        payment_reference, amount, currency, applied_amount,
                        balance_before, balance_after, status, notes, 
                        created_by, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                
                $transaction_type = 'Payment';
                $customer_id = $invoice ? $invoice['customer_id'] : intval($_POST['customer_id'] ?? 0);
                $balance_before = $balance_due;
                $balance_after = $balance_before - $applied_amount;
                
                // CORRECTED BIND_PARAM - Fixed the duplicate $user_id issue
                $stmt->bind_param(
                    "iiisssssdsddsssi",  // 16 type specifiers
                    $user_id,             // user_id
                    $customer_id,         // customer_id
                    $invoice_id,          // invoice_id
                    $transaction_type,    // transaction_type
                    $payment_date,        // transaction_date
                    $payment_method,      // payment_method
                    $reference,           // reference
                    $payment_reference,   // payment_reference
                    $payment_amount,      // amount
                    $currency,            // currency
                    $applied_amount,      // applied_amount
                    $balance_before,      // balance_before
                    $balance_after,       // balance_after
                    $payment_status,      // status
                    $notes,               // notes
                    $user_id              // created_by (this is the second user_id parameter)
                );
                
                $stmt->execute();
                $transaction_id = $stmt->insert_id;
                $stmt->close();
                
                // Update invoice balance
                if ($invoice_id > 0) {
                    $new_balance_due = $balance_due - $applied_amount;
                    $new_amount_paid = floatval($invoice['amount_paid'] ?? 0) + $applied_amount;
                    
                    // Determine new status
                    $new_status = $invoice['status'];
                    if ($new_balance_due <= 0) {
                        $new_status = 'Paid';
                    } elseif ($new_balance_due < $invoice['total_amount']) {
                        $new_status = 'Partially Paid';
                    }
                    
                    // Check which invoice table to update
                    $invoice_table_exists = false;
                    $check_invoice_table = $conn->query("SHOW TABLES LIKE 'invoices_ar'");
                    if ($check_invoice_table->num_rows > 0) {
                        $invoice_table_exists = true;
                    }
                    
                    $table_name = $invoice_table_exists ? 'invoices_ar' : 'invoices';
                    
                    $stmt = $conn->prepare("
                        UPDATE {$table_name} 
                        SET balance_due = ?, 
                            amount_paid = ?, 
                            status = ?,
                            payment_date = ?,
                            updated_at = NOW()
                        WHERE id = ? AND user_id = ?
                    ");
                    $stmt->bind_param(
                        "ddssii",
                        $new_balance_due,
                        $new_amount_paid,
                        $new_status,
                        $payment_date,
                        $invoice_id,
                        $user_id
                    );
                    $stmt->execute();
                    $stmt->close();
                }
                
                // Insert into general ledger if table exists
                try {
                    $gl_exists = $conn->query("SHOW TABLES LIKE 'general_ledger'")->num_rows > 0;
                    
                    if ($gl_exists) {
                        // Get cash/bank account from chart of accounts
                        $account_code = '';
                        if (strpos($payment_method, 'Bank') !== false || strpos($payment_method, 'Transfer') !== false) {
                            $account_code = '1010'; // Bank account
                        } else if (strpos($payment_method, 'Cash') !== false) {
                            $account_code = '1000'; // Cash account
                        } else {
                            $account_code = '1020'; // Other receivables
                        }
                        
                        $stmt = $conn->prepare("
                            INSERT INTO general_ledger (
                                user_id, transaction_id, transaction_type,
                                transaction_date, account_code, account_name,
                                debit, credit, reference, description,
                                created_at
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                        ");
                        
                        $description = "Payment received" . ($invoice ? " for invoice #" . $invoice['invoice_number'] : "");
                        
                        // Debit cash/bank account
                        $stmt->bind_param(
                            "iisssddsss",
                            $user_id,
                            $transaction_id,
                            $transaction_type,
                            $payment_date,
                            $account_code,
                            $payment_method,
                            $payment_amount, // Debit
                            0.00, // Credit
                            $payment_reference,
                            $description
                        );
                        $stmt->execute();
                        
                        // Credit accounts receivable
                        $stmt->bind_param(
                            "iisssddsss",
                            $user_id,
                            $transaction_id,
                            $transaction_type,
                            $payment_date,
                            '1100', // Accounts Receivable
                            'Accounts Receivable',
                            0.00, // Debit
                            $payment_amount, // Credit
                            $payment_reference,
                            $description
                        );
                        $stmt->execute();
                        
                        $stmt->close();
                    }
                } catch (Exception $e) {
                    // General ledger might not exist, continue without it
                    error_log("General ledger error: " . $e->getMessage());
                }
                
                $conn->commit();
                $success = true;
                
                $_SESSION['success_message'] = "Payment recorded successfully! Payment Reference: " . $payment_reference;
                
                // Redirect to payment receipt or invoice view
                if ($invoice_id > 0) {
                    header("Location: ../invoices/view_invoice.php?id=" . $invoice_id . "&payment_success=1");
                } else {
                    header("Location: payment_receipt.php?payment_id=" . $transaction_id);
                }
                exit;
                
            } else {
                throw new Exception("AR transactions table not found");
            }
            
        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = "Error recording payment: " . $e->getMessage();
            error_log("Payment recording error: " . $e->getMessage());
        }
    }
    
    if (!empty($errors)) {
        $_SESSION['error_message'] = implode("<br>", $errors);
    }
}

// Get customers for standalone payment (without invoice)
$customers = [];
if (!$invoice_id) {
    $stmt = $conn->prepare("
        SELECT id, customer_name, email, phone 
        FROM customers 
        WHERE user_id = ? AND status = 'Active' 
        ORDER BY customer_name
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $customers[] = $row;
    }
    $stmt->close();
}

// Display messages
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

$page_title = $invoice ? "Record Payment - Invoice #" . $invoice['invoice_number'] : "Record Payment - AccuFlow";
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?></title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        :root {
            --primary-color: #10b981;
            --primary-dark: #059669;
            --secondary-color: #3b82f6;
            --accent-color: #8b5cf6;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --success-color: #10b981;
            --text-primary: #1f2937;
            --text-secondary: #6b7280;
            --bg-light: #f9fafb;
            --bg-white: #ffffff;
            --border-color: #e5e7eb;
            --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.12);
            --shadow-md: 0 4px 6px rgba(0, 0, 0, 0.05);
            --shadow-lg: 0 10px 25px rgba(0, 0, 0, 0.1);
            --shadow-xl: 0 20px 40px rgba(0, 0, 0, 0.15);
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f0f9ff 0%, #e6f7ff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Payment-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='150' height='150' viewBox='0 0 150 150' xmlns='http://www.w3.org/2000/svg' opacity='0.05'%3E%3Ccircle cx='75' cy='75' r='40' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Cpath d='M75 35 L115 75 L75 115 L35 75 Z' fill='none' stroke='%233b82f6' stroke-width='1.5'/%3E%3Cpath d='M75 55 L95 75 L75 95 L55 75 Z' fill='none' stroke='%23f59e0b' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 150px;
            z-index: -1;
        }

        /* Floating Payment Icons */
        .floating-icons {
            position: fixed;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.08;
            color: #10b981;
            font-size: 3rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 8%;
            animation-delay: 0s;
            color: #10b981;
            font-size: 3.5rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 12%;
            animation-delay: -3s;
            color: #3b82f6;
            font-size: 3rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 10%;
            animation-delay: -5s;
            color: #8b5cf6;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 15%;
            animation-delay: -7s;
            color: #f59e0b;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 8%;
            animation-delay: -9s;
            color: #ef4444;
            font-size: 3.3rem;
        }

        @keyframes float {
            0% {
                transform: translateY(0px) rotate(0deg) scale(1);
            }

            25% {
                transform: translateY(-25px) rotate(90deg) scale(1.05);
            }

            50% {
                transform: translateY(0px) rotate(180deg) scale(1);
            }

            75% {
                transform: translateY(25px) rotate(270deg) scale(1.05);
            }

            100% {
                transform: translateY(0px) rotate(360deg) scale(1);
            }
        }

        /* Payment Card */
        .payment-section {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border-left: 6px solid transparent;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
            margin-bottom: 25px;
        }

        .payment-section::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

        .payment-section:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .section-icon {
            width: 55px;
            height: 55px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-right: 15px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        /* Form Inputs */
        .form-input-container {
            position: relative;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            transition: all 0.3s ease;
            background: white;
            margin-bottom: 15px;
        }

        .form-input-container:focus-within {
            border-color: #10b981;
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.15);
            transform: translateY(-2px);
        }

        .form-input-container label {
            position: absolute;
            top: -10px;
            left: 12px;
            background: white;
            padding: 0 8px;
            font-size: 13px;
            font-weight: 600;
            color: #10b981;
            z-index: 10;
        }

        .form-input-container input,
        .form-input-container select,
        .form-input-container textarea {
            border: none;
            outline: none;
            width: 100%;
            background: transparent;
            font-size: 15px;
            color: #1f2937;
        }

        /* Enhanced Select */
        .form-select {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%236b7280'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 20px;
            padding-right: 40px;
        }

        /* Amount Input */
        .amount-input-container {
            position: relative;
        }

        .currency-prefix {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            font-weight: 600;
            color: #6b7280;
        }

        .amount-input {
            padding-left: 50px !important;
            font-size: 18px;
            font-weight: 600;
        }

        /* Payment Method Cards */
        .payment-method-card {
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 20px;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-bottom: 15px;
        }

        .payment-method-card:hover {
            border-color: #10b981;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
        }

        .payment-method-card.selected {
            border-color: #10b981;
            background: rgba(16, 185, 129, 0.05);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1);
        }

        /* Invoice Preview */
        .invoice-preview-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            border: 2px solid #e5e7eb;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .invoice-preview-card::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #10b981, #3b82f6);
        }

        /* Status Badges */
        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-completed {
            background-color: #d1fae5;
            color: #065f46;
        }

        .status-pending {
            background-color: #fef3c7;
            color: #92400e;
        }

        .status-failed {
            background-color: #fee2e2;
            color: #991b1b;
        }

        /* Action Buttons */
        .action-btn {
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        /* Loading Overlay */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.95);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }

        .loading-overlay.active {
            opacity: 1;
            visibility: visible;
        }

        .loading-spinner {
            width: 50px;
            height: 50px;
            border: 5px solid #f3f4f6;
            border-top-color: #10b981;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }

        /* Notification */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 16px 24px;
            border-radius: 12px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
            z-index: 10000;
            transform: translateX(100%);
            opacity: 0;
            transition: all 0.3s ease;
        }

        .notification.show {
            transform: translateX(0);
            opacity: 1;
        }

        .notification.success {
            background: linear-gradient(135deg, #10b981, #34d399);
            color: white;
        }

        .notification.error {
            background: linear-gradient(135deg, #ef4444, #f87171);
            color: white;
        }

        .notification.warning {
            background: linear-gradient(135deg, #f59e0b, #fbbf24);
            color: white;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .form-input-container {
                padding: 12px;
            }

            .section-icon {
                width: 45px;
                height: 45px;
                font-size: 1.5rem;
            }

            .payment-method-card {
                padding: 15px;
            }
        }

        /* Method-specific details */
        .method-details {
            display: none;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Validation Error */
        .validation-error {
            border-color: #ef4444 !important;
            box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.15) !important;
        }

        .error-message {
            color: #ef4444;
            font-size: 12px;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
    </style>
</head>

<body class="py-8">

    <!-- Floating Background Icons -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-money-bill-wave" title="Payment"></i>
        <i class="floating-icon fas fa-hand-holding-usd" title="Receive"></i>
        <i class="floating-icon fas fa-credit-card" title="Credit Card"></i>
        <i class="floating-icon fas fa-university" title="Bank"></i>
        <i class="floating-icon fas fa-mobile-alt" title="Mobile Money"></i>
    </div>

    <div class="container mx-auto px-4 max-w-5xl">

        <!-- Header Section -->
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-8">
            <div class="mb-4 md:mb-0">
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-money-bill-wave text-green-600 mr-3"></i>
                    <?php echo $invoice ? 'Record Payment' : 'Record Payment'; ?>
                </h1>
                <p class="text-gray-600">
                    <?php if ($invoice): ?>
                        Record payment for Invoice #<?php echo htmlspecialchars($invoice['invoice_number']); ?>
                    <?php else: ?>
                        Record a standalone payment
                    <?php endif; ?>
                </p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="<?php echo $invoice ? '../invoices/view_invoice.php?id=' . $invoice_id : '../accounts_receivable.php'; ?>"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back
                </a>
            </div>
        </div>

        <!-- Display Messages -->
        <?php if ($success_message): ?>
            <div class="notification success show mb-4">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <div class="notification error show mb-4">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <!-- Main Content -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            
            <!-- Left Column: Invoice Info (if applicable) -->
            <div class="lg:col-span-2">
                <form action="" method="POST" id="paymentForm">
                    <div class="payment-section p-8 border-l-5 border-green-500">
                        
                        <!-- Form Header -->
                        <div class="flex items-center mb-8">
                            <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Payment Details</h2>
                                <p class="text-gray-600">Enter payment information</p>
                            </div>
                        </div>

                        <!-- Hidden Fields -->
                        <input type="hidden" name="invoice_id" value="<?php echo $invoice_id; ?>">
                        <?php if ($invoice): ?>
                            <input type="hidden" name="customer_id" value="<?php echo $invoice['customer_id']; ?>">
                        <?php endif; ?>

                        <!-- Payment Amount -->
                        <div class="mb-8">
                            <h3 class="text-lg font-bold text-gray-800 mb-6">Payment Amount</h3>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Amount -->
                                <div class="form-input-container amount-input-container" id="paymentAmountContainer">
                                    <label for="payment_amount">Amount *</label>
                                    <span class="currency-prefix" id="currencyPrefix">MWK</span>
                                    <input type="number" id="payment_amount" name="payment_amount" 
                                           step="0.01" min="0.01" required 
                                           value="<?php echo $invoice ? number_format($balance_due, 2, '.', '') : ''; ?>"
                                           class="amount-input"
                                           oninput="updatePaymentSummary()">
                                    <div class="error-message" id="paymentAmountError" style="display: none;"></div>
                                </div>

                                <!-- Currency -->
                                <div class="form-input-container" id="currencyContainer">
                                    <label for="currency">Currency *</label>
                                    <select id="currency" name="currency" required class="form-select" onchange="updateCurrency()">
                                        <option value="MWK" selected>Malawian Kwacha (MWK)</option>
                                        <option value="USD">US Dollar (USD)</option>
                                        <option value="EUR">Euro (EUR)</option>
                                        <option value="GBP">British Pound (GBP)</option>
                                    </select>
                                    <div class="error-message" id="currencyError" style="display: none;"></div>
                                </div>

                                <!-- Payment Date -->
                                <div class="form-input-container" id="paymentDateContainer">
                                    <label for="payment_date">Payment Date *</label>
                                    <input type="date" id="payment_date" name="payment_date" 
                                           value="<?php echo date('Y-m-d'); ?>" required>
                                    <div class="error-message" id="paymentDateError" style="display: none;"></div>
                                </div>

                                <!-- Applied Amount (if invoice) -->
                                <?php if ($invoice): ?>
                                    <div class="form-input-container amount-input-container" id="appliedAmountContainer">
                                        <label for="applied_amount">Applied to Invoice *</label>
                                        <span class="currency-prefix">MWK</span>
                                        <input type="number" id="applied_amount" name="applied_amount" 
                                               step="0.01" min="0" 
                                               value="<?php echo number_format($balance_due, 2, '.', ''); ?>"
                                               class="amount-input"
                                               oninput="validateAppliedAmount()">
                                        <div class="text-xs text-gray-500 mt-1">
                                            Balance due: <span id="balanceDueDisplay">MWK <?php echo number_format($balance_due, 2); ?></span>
                                        </div>
                                        <div class="error-message" id="appliedAmountError" style="display: none;"></div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Standalone Customer Selection (if no invoice) -->
                            <?php if (!$invoice): ?>
                                <div class="mt-6">
                                    <div class="form-input-container" id="customerContainer">
                                        <label for="customer_id">Customer *</label>
                                        <select id="customer_id" name="customer_id" required class="form-select">
                                            <option value="">Select a customer...</option>
                                            <?php foreach ($customers as $customer): ?>
                                                <option value="<?php echo $customer['id']; ?>">
                                                    <?php echo htmlspecialchars($customer['customer_name']); ?>
                                                    (<?php echo htmlspecialchars($customer['email']); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="error-message" id="customerError" style="display: none;"></div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Payment Method -->
                        <div class="mb-8">
                            <h3 class="text-lg font-bold text-gray-800 mb-6">Payment Method</h3>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4" id="paymentMethodsContainer">
                                <?php foreach ($payment_methods as $method): ?>
                                    <div class="payment-method-card" data-method="<?php echo htmlspecialchars($method['method_code']); ?>">
                                        <div class="flex items-center">
                                            <input type="radio" name="payment_method" 
                                                   value="<?php echo htmlspecialchars($method['method_name']); ?>" 
                                                   id="method_<?php echo $method['id']; ?>"
                                                   class="h-5 w-5 text-green-600 focus:ring-green-500"
                                                   <?php echo $method['is_default'] ? 'checked' : ''; ?>
                                                   onchange="showMethodDetails('<?php echo $method['method_code']; ?>')">
                                            <label for="method_<?php echo $method['id']; ?>" class="ml-3 cursor-pointer flex-1">
                                                <div class="flex items-center">
                                                    <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                                        <?php
                                                        $icon = 'fa-money-bill-wave';
                                                        if (strpos($method['method_name'], 'Bank') !== false) $icon = 'fa-university';
                                                        if (strpos($method['method_name'], 'Cheque') !== false) $icon = 'fa-file-invoice-dollar';
                                                        if (strpos($method['method_name'], 'Credit') !== false) $icon = 'fa-credit-card';
                                                        if (strpos($method['method_name'], 'Mobile') !== false) $icon = 'fa-mobile-alt';
                                                        if (strpos($method['method_name'], 'Online') !== false) $icon = 'fa-globe';
                                                        ?>
                                                        <i class="fas <?php echo $icon; ?> text-blue-600"></i>
                                                    </div>
                                                    <div>
                                                        <span class="font-semibold text-gray-800"><?php echo htmlspecialchars($method['method_name']); ?></span>
                                                        <p class="text-sm text-gray-600"><?php echo htmlspecialchars($method['method_code']); ?></p>
                                                    </div>
                                                </div>
                                            </label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="error-message" id="paymentMethodError" style="display: none; margin-top: 10px;"></div>

                            <!-- Method-specific details -->
                            <div id="methodDetails" class="mt-6">
                                <!-- Bank Transfer Details -->
                                <div id="bankDetails" class="method-details">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div class="form-input-container">
                                            <label for="bank_name">Bank Name</label>
                                            <input type="text" id="bank_name" name="bank_name" 
                                                   placeholder="e.g., Standard Bank">
                                        </div>
                                        <div class="form-input-container">
                                            <label for="account_number">Account Number</label>
                                            <input type="text" id="account_number" name="account_number" 
                                                   placeholder="Account number">
                                        </div>
                                        <div class="form-input-container">
                                            <label for="transaction_id">Transaction ID</label>
                                            <input type="text" id="transaction_id" name="transaction_id" 
                                                   placeholder="Bank reference">
                                        </div>
                                        <div class="form-input-container">
                                            <label for="transaction_date">Transaction Date</label>
                                            <input type="date" id="transaction_date" name="transaction_date" 
                                                   value="<?php echo date('Y-m-d'); ?>">
                                        </div>
                                    </div>
                                    
                                    <?php if (!empty($bank_accounts)): ?>
                                        <div class="mt-4">
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Select Bank Account</label>
                                            <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                                <option value="">Choose bank account...</option>
                                                <?php foreach ($bank_accounts as $account): ?>
                                                    <option value="<?php echo $account['id']; ?>">
                                                        <?php echo htmlspecialchars($account['account_name']); ?> - 
                                                        <?php echo htmlspecialchars($account['account_number']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Cheque Details -->
                                <div id="chequeDetails" class="method-details">
                                    <div class="cheque-preview">
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <div class="form-input-container">
                                                <label for="cheque_number">Cheque Number</label>
                                                <input type="text" id="cheque_number" name="cheque_number" 
                                                       placeholder="Cheque number">
                                            </div>
                                            <div class="form-input-container">
                                                <label for="cheque_date">Cheque Date</label>
                                                <input type="date" id="cheque_date" name="cheque_date" 
                                                       value="<?php echo date('Y-m-d'); ?>">
                                            </div>
                                            <div class="form-input-container">
                                                <label for="drawer_name">Drawer Name</label>
                                                <input type="text" id="drawer_name" name="drawer_name" 
                                                       placeholder="Account holder name">
                                            </div>
                                            <div class="form-input-container">
                                                <label for="bank_name_cheque">Bank Name</label>
                                                <input type="text" id="bank_name_cheque" name="bank_name_cheque" 
                                                       placeholder="Bank name">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Credit Card Details -->
                                <div id="creditCardDetails" class="method-details">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div class="form-input-container">
                                            <label for="card_last_four">Card Last 4 Digits</label>
                                            <input type="text" id="card_last_four" name="card_last_four" 
                                                   placeholder="XXXX" maxlength="4">
                                        </div>
                                        <div class="form-input-container">
                                            <label for="card_type">Card Type</label>
                                            <select id="card_type" name="card_type" class="form-select">
                                                <option value="">Select type</option>
                                                <option value="Visa">Visa</option>
                                                <option value="Mastercard">Mastercard</option>
                                                <option value="American Express">American Express</option>
                                            </select>
                                        </div>
                                        <div class="form-input-container">
                                            <label for="authorization_code">Authorization Code</label>
                                            <input type="text" id="authorization_code" name="authorization_code" 
                                                   placeholder="Auth code">
                                        </div>
                                        <div class="form-input-container">
                                            <label for="transaction_id_cc">Transaction ID</label>
                                            <input type="text" id="transaction_id_cc" name="transaction_id_cc" 
                                                   placeholder="Payment gateway reference">
                                        </div>
                                    </div>
                                </div>

                                <!-- Mobile Money Details -->
                                <div id="mobileMoneyDetails" class="method-details">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div class="form-input-container">
                                            <label for="mobile_provider">Mobile Provider</label>
                                            <select id="mobile_provider" name="mobile_provider" class="form-select">
                                                <option value="">Select provider</option>
                                                <option value="Airtel Money">Airtel Money</option>
                                                <option value="TNMP">TNM Mpamba</option>
                                                <option value="MoMo">MoMo</option>
                                            </select>
                                        </div>
                                        <div class="form-input-container">
                                            <label for="mobile_number">Mobile Number</label>
                                            <input type="text" id="mobile_number" name="mobile_number" 
                                                   placeholder="Customer mobile number">
                                        </div>
                                        <div class="form-input-container">
                                            <label for="transaction_id_mobile">Transaction ID</label>
                                            <input type="text" id="transaction_id_mobile" name="transaction_id_mobile" 
                                                   placeholder="Mobile money reference">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Additional Information -->
                        <div class="mb-8">
                            <h3 class="text-lg font-bold text-gray-800 mb-6">Additional Information</h3>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Reference -->
                                <div class="form-input-container">
                                    <label for="reference">Reference Number</label>
                                    <input type="text" id="reference" name="reference" 
                                           placeholder="e.g., Customer reference, receipt number">
                                </div>

                                <!-- Payment Status -->
                                <div class="form-input-container">
                                    <label for="payment_status">Payment Status</label>
                                    <select id="payment_status" name="payment_status" class="form-select">
                                        <option value="Completed" selected>Completed</option>
                                        <option value="Pending">Pending</option>
                                        <option value="Failed">Failed</option>
                                        <option value="Refunded">Refunded</option>
                                    </select>
                                </div>

                                <!-- Notes -->
                                <div class="md:col-span-2">
                                    <div class="form-input-container">
                                        <label for="notes">Notes</label>
                                        <textarea id="notes" name="notes" rows="3" 
                                                  placeholder="Add any notes about this payment..."
                                                  class="resize-none"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Form Actions -->
                        <div class="flex justify-between pt-6 border-t border-gray-200">
                            <button type="button" onclick="window.history.back()"
                                class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium flex items-center shadow-md hover:shadow-lg">
                                <i class="fas fa-times mr-2"></i> Cancel
                            </button>
                            
                            <div class="flex space-x-4">
                                <button type="button" onclick="saveAsDraft()"
                                    class="px-6 py-3 bg-gradient-to-r from-gray-600 to-gray-800 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                                    <i class="fas fa-save mr-2"></i> Save as Draft
                                </button>
                                
                                <button type="submit" name="action" value="record_payment"
                                    class="px-8 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                                    <i class="fas fa-check-circle mr-2"></i> Record Payment
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Right Column: Invoice Preview & Summary -->
            <div>
                <?php if ($invoice): ?>
                    <!-- Invoice Preview -->
                    <div class="invoice-preview-card mb-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4">Invoice Details</h3>
                        
                        <div class="space-y-3">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Invoice #</span>
                                <span class="font-semibold"><?php echo htmlspecialchars($invoice['invoice_number']); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Customer</span>
                                <span class="font-semibold text-right"><?php echo htmlspecialchars($invoice['customer_name']); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Invoice Date</span>
                                <span class="font-semibold"><?php echo date('M d, Y', strtotime($invoice['invoice_date'])); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Due Date</span>
                                <span class="font-semibold <?php echo (strtotime($invoice['due_date']) < time() && $balance_due > 0) ? 'text-red-600' : ''; ?>">
                                    <?php echo date('M d, Y', strtotime($invoice['due_date'])); ?>
                                </span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Status</span>
                                <span class="status-badge status-<?php echo strtolower($invoice['status']); ?>">
                                    <?php echo htmlspecialchars($invoice['status']); ?>
                                </span>
                            </div>
                        </div>

                        <div class="mt-6 pt-4 border-t border-gray-200">
                            <div class="space-y-2">
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Total Amount</span>
                                    <span class="font-semibold">MWK <?php echo number_format($invoice['total_amount'], 2); ?></span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Amount Paid</span>
                                    <span class="font-semibold text-green-600">MWK <?php echo number_format($invoice['amount_paid'] ?? 0, 2); ?></span>
                                </div>
                                <div class="flex justify-between text-lg font-bold pt-2 border-t">
                                    <span class="text-gray-800">Balance Due</span>
                                    <span class="<?php echo $balance_due > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                                        MWK <?php echo number_format($balance_due, 2); ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Payment Progress -->
                            <div class="mt-4">
                                <?php
                                $total_amount_inv = floatval($invoice['total_amount']);
                                $amount_paid_inv = floatval($invoice['amount_paid'] ?? 0);
                                $progress = $total_amount_inv > 0 ? ($amount_paid_inv / $total_amount_inv) * 100 : 0;
                                ?>
                                <div class="flex justify-between text-sm text-gray-600 mb-1">
                                    <span>Payment Progress</span>
                                    <span><?php echo number_format($progress, 1); ?>%</span>
                                </div>
                                <div class="w-full bg-gray-200 rounded-full h-2">
                                    <div class="bg-gradient-to-r from-green-500 to-emerald-600 h-2 rounded-full" 
                                         style="width: <?php echo min($progress, 100); ?>%"></div>
                                </div>
                            </div>
                        </div>
                </div>
                <?php endif; ?>

                <!-- Payment Summary -->
                <div class="invoice-preview-card">
                    <h3 class="text-lg font-bold text-gray-800 mb-4">Payment Summary</h3>
                    
                    <div class="space-y-3" id="paymentSummary">
                        <div class="flex justify-between">
                            <span class="text-gray-600">Payment Date</span>
                            <span class="font-semibold" id="summaryDate"><?php echo date('M d, Y'); ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">Payment Method</span>
                            <span class="font-semibold" id="summaryMethod">Cash</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">Currency</span>
                            <span class="font-semibold" id="summaryCurrency">MWK</span>
                        </div>
                        <div class="pt-4 border-t">
                            <div class="flex justify-between text-lg font-bold">
                                <span class="text-gray-800">Amount</span>
                                <span class="text-green-600" id="summaryAmount">MWK 0.00</span>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Stats -->
                    <div class="mt-6 p-4 bg-gradient-to-r from-blue-50 to-indigo-50 rounded-lg">
                        <h4 class="font-semibold text-blue-800 mb-2 flex items-center">
                            <i class="fas fa-chart-line mr-2"></i> Quick Stats
                        </h4>
                        <div class="space-y-1 text-sm">
                            <div class="flex justify-between">
                                <span class="text-blue-700">Today's Payments</span>
                                <span class="font-semibold">MWK 0.00</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-blue-700">This Month</span>
                                <span class="font-semibold">MWK 0.00</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-blue-700">Collection Rate</span>
                                <span class="font-semibold text-green-600">0%</span>
                            </div>
                        </div>
                    </div>

                    <!-- Help Tips -->
                    <div class="mt-6 p-4 bg-gradient-to-r from-green-50 to-emerald-50 rounded-lg">
                        <h4 class="font-semibold text-green-800 mb-2 flex items-center">
                            <i class="fas fa-lightbulb mr-2"></i> Tips
                        </h4>
                        <ul class="space-y-2 text-sm text-green-700">
                            <li class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2 text-xs"></i>
                                <span>Payments automatically update invoice status</span>
                            </li>
                            <li class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2 text-xs"></i>
                                <span>Posted to General Ledger in real-time</span>
                            </li>
                            <li class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2 text-xs"></i>
                                <span>Email receipt can be sent to customer</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="text-center">
            <div class="loading-spinner mb-4"></div>
            <p class="text-gray-700 font-semibold">Processing payment...</p>
            <p class="text-sm text-gray-600 mt-2">Please wait a moment</p>
        </div>
    </div>

    <!-- JavaScript -->
    <script>
        // Global variables
        let balanceDue = <?php echo $balance_due; ?>;
        let invoiceCurrency = '<?php echo $invoice ? $invoice['currency'] : 'MWK'; ?>';

        // Initialize
        document.addEventListener('DOMContentLoaded', function () {
            // Set default payment method details
            const defaultMethod = document.querySelector('input[name="payment_method"]:checked');
            if (defaultMethod) {
                const methodCard = defaultMethod.closest('.payment-method-card');
                if (methodCard) {
                    const methodCode = methodCard.dataset.method;
                    showMethodDetails(methodCode);
                }
            }

            // Update payment summary
            updatePaymentSummary();

            // Payment method card selection
            document.querySelectorAll('.payment-method-card').forEach(card => {
                card.addEventListener('click', function (e) {
                    if (e.target.type === 'radio') return;
                    
                    const radio = this.querySelector('input[type="radio"]');
                    if (radio) {
                        radio.checked = true;
                        document.querySelectorAll('.payment-method-card').forEach(c => {
                            c.classList.remove('selected');
                        });
                        this.classList.add('selected');
                        
                        const methodCode = this.dataset.method;
                        showMethodDetails(methodCode);
                        updatePaymentSummary();
                    }
                });
            });

            // Date validation
            const paymentDate = document.getElementById('payment_date');
            const today = new Date().toISOString().split('T')[0];
            paymentDate.max = today;

            // Currency change handler
            document.getElementById('currency').addEventListener('change', function () {
                updateCurrency();
                updatePaymentSummary();
            });

            // Payment amount validation
            const paymentAmount = document.getElementById('payment_amount');
            if (paymentAmount) {
                paymentAmount.addEventListener('blur', function () {
                    if (this.value && parseFloat(this.value) <= 0) {
                        showNotification('Payment amount must be greater than 0', 'error');
                        this.value = '';
                    }
                });
            }

            // Auto-generate reference if empty
            const referenceInput = document.getElementById('reference');
            if (referenceInput) {
                referenceInput.addEventListener('focus', function () {
                    if (!this.value) {
                        const timestamp = new Date().getTime();
                        this.value = 'PAY-' + timestamp.toString().slice(-8);
                    }
                });
            }

            console.log('Payment recorder initialized');
        });

        // Show method-specific details
        function showMethodDetails(methodCode) {
            // Hide all method details
            document.querySelectorAll('.method-details').forEach(details => {
                details.style.display = 'none';
            });

            // Show selected method details
            const detailsId = methodCode.toLowerCase() + 'Details';
            const detailsElement = document.getElementById(detailsId);
            if (detailsElement) {
                detailsElement.style.display = 'block';
            }

            // Update summary
            updatePaymentSummary();
        }

        // Update currency display
        function updateCurrency() {
            const currency = document.getElementById('currency').value;
            document.getElementById('currencyPrefix').textContent = currency;
            
            // Update currency prefix for applied amount if exists
            const appliedAmountPrefix = document.querySelector('#applied_amount + .currency-prefix');
            if (appliedAmountPrefix) {
                appliedAmountPrefix.textContent = currency;
            }
            
            // Update balance display
            const balanceDisplay = document.getElementById('balanceDueDisplay');
            if (balanceDisplay) {
                balanceDisplay.textContent = currency + ' ' + balanceDue.toFixed(2);
            }
        }

        // Validate applied amount against balance due
        function validateAppliedAmount() {
            if (!document.getElementById('applied_amount')) return;
            
            const appliedAmount = parseFloat(document.getElementById('applied_amount').value) || 0;
            const paymentAmount = parseFloat(document.getElementById('payment_amount').value) || 0;
            
            if (appliedAmount > paymentAmount) {
                showNotification('Applied amount cannot exceed payment amount', 'warning');
                document.getElementById('applied_amount').value = paymentAmount.toFixed(2);
            }
            
            if (appliedAmount > balanceDue) {
                showNotification('Applied amount cannot exceed balance due', 'warning');
                document.getElementById('applied_amount').value = balanceDue.toFixed(2);
            }
            
            updatePaymentSummary();
        }

        // Update payment summary
        function updatePaymentSummary() {
            // Update date
            const paymentDate = document.getElementById('payment_date').value;
            if (paymentDate) {
                const date = new Date(paymentDate);
                document.getElementById('summaryDate').textContent = 
                    date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
            }

            // Update method
            const selectedMethod = document.querySelector('input[name="payment_method"]:checked');
            if (selectedMethod) {
                const methodCard = selectedMethod.closest('.payment-method-card');
                if (methodCard) {
                    const methodName = methodCard.querySelector('.font-semibold').textContent;
                    document.getElementById('summaryMethod').textContent = methodName;
                }
            }

            // Update currency
            const currency = document.getElementById('currency').value;
            document.getElementById('summaryCurrency').textContent = currency;

            // Update amount
            const amount = parseFloat(document.getElementById('payment_amount').value) || 0;
            document.getElementById('summaryAmount').textContent = currency + ' ' + amount.toFixed(2);
        }

        // Form submission
        document.getElementById('paymentForm').addEventListener('submit', function (e) {
            e.preventDefault();

            // Clear previous errors
            clearValidationErrors();

            // Validate required fields
            let isValid = true;
            let errorMessages = [];

            // Payment Date
            const paymentDate = document.getElementById('payment_date').value;
            if (!paymentDate) {
                isValid = false;
                showFieldError('paymentDateContainer', 'paymentDateError', 'Payment date is required');
                errorMessages.push('Payment date is required');
            }

            // Payment Amount
            const paymentAmount = parseFloat(document.getElementById('payment_amount').value) || 0;
            if (!paymentAmount || paymentAmount <= 0) {
                isValid = false;
                showFieldError('paymentAmountContainer', 'paymentAmountError', 'Payment amount must be greater than 0');
                errorMessages.push('Payment amount must be greater than 0');
            }

            // Currency
            const currency = document.getElementById('currency').value;
            if (!currency) {
                isValid = false;
                showFieldError('currencyContainer', 'currencyError', 'Currency is required');
                errorMessages.push('Currency is required');
            }

            // Payment Method
            const paymentMethod = document.querySelector('input[name="payment_method"]:checked');
            if (!paymentMethod) {
                isValid = false;
                showFieldError('paymentMethodsContainer', 'paymentMethodError', 'Please select a payment method');
                errorMessages.push('Payment method is required');
            }

            // Customer ID (if no invoice)
            <?php if (!$invoice): ?>
            const customerId = document.getElementById('customer_id').value;
            if (!customerId) {
                isValid = false;
                showFieldError('customerContainer', 'customerError', 'Please select a customer');
                errorMessages.push('Customer is required');
            }
            <?php endif; ?>

            // Applied Amount (if invoice exists)
            <?php if ($invoice): ?>
            const appliedAmount = parseFloat(document.getElementById('applied_amount').value) || 0;
            if (appliedAmount > balanceDue) {
                isValid = false;
                showFieldError('appliedAmountContainer', 'appliedAmountError', 'Applied amount cannot exceed balance due');
                errorMessages.push('Applied amount cannot exceed balance due');
            }
            <?php endif; ?>

            if (!isValid) {
                // Show error notification with specific messages
                showNotification('Please fix the following errors:<br>' + errorMessages.join('<br>'), 'error');
                return;
            }

            // Show loading
            document.getElementById('loadingOverlay').classList.add('active');

            // Submit form
            this.submit();
        });

        // Show field error
        function showFieldError(containerId, errorId, message) {
            const container = document.getElementById(containerId);
            const errorElement = document.getElementById(errorId);
            
            if (container) {
                container.classList.add('validation-error');
            }
            
            if (errorElement) {
                errorElement.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + message;
                errorElement.style.display = 'block';
            }
        }

        // Clear all validation errors
        function clearValidationErrors() {
            // Remove validation classes
            document.querySelectorAll('.validation-error').forEach(el => {
                el.classList.remove('validation-error');
            });
            
            // Hide error messages
            document.querySelectorAll('.error-message').forEach(el => {
                el.style.display = 'none';
            });
        }

        function saveAsDraft() {
            // Add a hidden field to indicate draft
            const draftInput = document.createElement('input');
            draftInput.type = 'hidden';
            draftInput.name = 'save_as_draft';
            draftInput.value = '1';
            document.getElementById('paymentForm').appendChild(draftInput);
            
            // Submit form
            document.getElementById('paymentForm').submit();
        }

        // Notification system
        function showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.className = `notification ${type} show`;
            notification.innerHTML = `
                <i class="fas fa-${getNotificationIcon(type)}"></i>
                <span>${message}</span>
            `;
            notification.style.zIndex = '10000';
            document.body.appendChild(notification);

            // Hide after 5 seconds
            setTimeout(() => {
                notification.classList.remove('show');
                setTimeout(() => notification.remove(), 300);
            }, 5000);
        }

        function getNotificationIcon(type) {
            switch (type) {
                case 'success': return 'check-circle';
                case 'error': return 'exclamation-triangle';
                case 'warning': return 'exclamation-circle';
                default: return 'info-circle';
            }
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function (e) {
            // Ctrl+S or Cmd+S to save as draft
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                saveAsDraft();
            }

            // Escape to cancel
            if (e.key === 'Escape') {
                window.history.back();
            }
        });

        // Debug function to check form values
        function debugForm() {
            console.log('Form Debug:');
            console.log('Payment Date:', document.getElementById('payment_date').value);
            console.log('Payment Amount:', document.getElementById('payment_amount').value);
            console.log('Currency:', document.getElementById('currency').value);
            console.log('Payment Method:', document.querySelector('input[name="payment_method"]:checked')?.value);
            console.log('Customer ID:', document.getElementById('customer_id')?.value);
            console.log('Applied Amount:', document.getElementById('applied_amount')?.value);
        }

        // Auto-calculate exchange rate if different currency
        async function calculateExchangeRate(fromCurrency, toCurrency, amount) {
            if (fromCurrency === toCurrency) return amount;
            
            // You can implement actual exchange rate API here
            // For now, return the same amount
            return amount;
        }

        // Print receipt function
        function printReceipt() {
            // This would generate a printable receipt
            // Implementation depends on your receipt template
            showNotification('Receipt printing feature coming soon!', 'info');
        }

        // Send email receipt
        function sendEmailReceipt() {
            // This would send an email receipt
            // Implementation depends on your email system
            showNotification('Email receipt feature coming soon!', 'info');
        }
    </script>
</body>

</html>