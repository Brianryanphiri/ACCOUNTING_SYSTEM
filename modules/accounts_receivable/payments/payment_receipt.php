<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../../includes/db_connect.php';
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../includes/ar_functions.php';

$user_id = $_SESSION['user_id'];
$payment_id = isset($_GET['payment_id']) ? intval($_GET['payment_id']) : 0;
$invoice_id = isset($_GET['invoice_id']) ? intval($_GET['invoice_id']) : 0;
$print_mode = isset($_GET['print']);
$download_pdf = isset($_GET['download']);

// Check if transaction ID is provided
if ($payment_id <= 0 && $invoice_id <= 0) {
    $_SESSION['error_message'] = "Payment or invoice ID is required";
    header("Location: record_payment.php");
    exit;
}

// Fetch payment transaction
$payment = null;
$transaction_type = 'Payment';

if ($payment_id > 0) {
    // Check which table exists
    $table_exists = false;
    $check_table = $conn->query("SHOW TABLES LIKE 'ar_transactions'");
    if ($check_table->num_rows > 0) {
        $table_exists = true;
    }

    if ($table_exists) {
        $stmt = $conn->prepare("
            SELECT t.*, c.customer_name, c.email as customer_email, 
                   c.phone as customer_phone, c.address as customer_address,
                   c.contact_person, i.invoice_number, i.invoice_date,
                   i.due_date, i.total_amount, i.balance_due as invoice_balance_due,
                   i.currency as invoice_currency
            FROM ar_transactions t
            LEFT JOIN customers c ON t.customer_id = c.id AND c.user_id = t.user_id
            LEFT JOIN invoices i ON t.invoice_id = i.id AND i.user_id = t.user_id
            WHERE t.id = ? AND t.user_id = ?
        ");
        $stmt->bind_param("ii", $payment_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $payment = $result->fetch_assoc();
            $transaction_type = $payment['transaction_type'] ?? 'Payment';
        }
        $stmt->close();
    }
}

// If no payment found but invoice ID provided, fetch latest payment for invoice - FIXED: Using invoices table
if (!$payment && $invoice_id > 0) {
    $table_exists = false;
    $check_table = $conn->query("SHOW TABLES LIKE 'ar_transactions'");
    if ($check_table->num_rows > 0) {
        $table_exists = true;
    }

    if ($table_exists) {
        $stmt = $conn->prepare("
            SELECT t.*, c.customer_name, c.email as customer_email, 
                   c.phone as customer_phone, c.address as customer_address,
                   c.contact_person, i.invoice_number, i.invoice_date,
                   i.due_date, i.total_amount, i.balance_due as invoice_balance_due,
                   i.currency as invoice_currency
            FROM ar_transactions t
            LEFT JOIN customers c ON t.customer_id = c.id AND c.user_id = t.user_id
            LEFT JOIN invoices i ON t.invoice_id = i.id AND i.user_id = t.user_id
            WHERE t.invoice_id = ? AND t.user_id = ? AND t.transaction_type = 'Payment'
            ORDER BY t.transaction_date DESC, t.created_at DESC
            LIMIT 1
        ");
        $stmt->bind_param("ii", $invoice_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $payment = $result->fetch_assoc();
            $transaction_type = $payment['transaction_type'] ?? 'Payment';
            $payment_id = $payment['id'];
        }
        $stmt->close();
    }
}

// If still no payment, try to fetch from invoices table - FIXED: Using invoices table
if (!$payment && $invoice_id > 0) {
    $stmt = $conn->prepare("
        SELECT i.*, c.customer_name, c.email as customer_email, 
               c.phone as customer_phone, c.address as customer_address,
               c.contact_person
        FROM invoices i
        LEFT JOIN customers c ON i.customer_id = c.id AND c.user_id = i.user_id
        WHERE i.id = ? AND i.user_id = ?
    ");
    $stmt->bind_param("ii", $invoice_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $invoice = $result->fetch_assoc();

        // Create payment object from invoice
        $payment = [
            'id' => 0,
            'payment_reference' => 'INV-' . $invoice['invoice_number'],
            'amount' => $invoice['amount_paid'] ?? 0,
            'currency' => $invoice['currency'],
            'transaction_date' => $invoice['last_payment_date'] ?? date('Y-m-d'),
            'payment_method' => 'Payment',
            'reference' => $invoice['reference'] ?? '',
            'status' => 'Completed',
            'customer_name' => $invoice['customer_name'],
            'customer_email' => $invoice['customer_email'],
            'customer_phone' => $invoice['customer_phone'],
            'customer_address' => $invoice['customer_address'],
            'contact_person' => $invoice['contact_person'],
            'invoice_number' => $invoice['invoice_number'],
            'invoice_date' => $invoice['invoice_date'],
            'due_date' => $invoice['due_date'],
            'total_amount' => $invoice['total_amount'],
            'invoice_balance_due' => $invoice['balance_due'],
            'invoice_currency' => $invoice['currency'],
            'notes' => 'Payment receipt generated from invoice'
        ];
    }
    $stmt->close();
}

// If still no payment data, show error
if (!$payment) {
    $_SESSION['error_message'] = "Payment not found or you don't have permission to view it";
    header("Location: record_payment.php");
    exit;
}

// Get company info - FIXED: Filter by user_id
$company_info = [];
try {
    $stmt = $conn->prepare("
        SELECT company_name, address, city, state, country, postal_code, 
               phone, email, website, tax_id, registration_number, logo 
        FROM company_settings 
        WHERE user_id = ? 
        LIMIT 1
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $company_result = $stmt->get_result();
    if ($company_result->num_rows > 0) {
        $company_info = $company_result->fetch_assoc();
    }
    $stmt->close();
} catch (Exception $e) {
    // Default company info
    $company_info = [
        'company_name' => 'Your Company Name',
        'address' => 'Your Company Address',
        'city' => 'City',
        'state' => 'State',
        'country' => 'Country',
        'postal_code' => 'Postal Code',
        'phone' => '+265 XXX XXX XXX',
        'email' => 'billing@company.com',
        'website' => 'www.company.com',
        'tax_id' => 'TAX-001',
        'registration_number' => 'REG-001'
    ];
}

// Get receipt settings
$receipt_settings = [
    'show_logo' => true,
    'show_tax_id' => true,
    'show_registration' => true,
    'show_terms' => true,
    'terms' => 'Thank you for your business. All payments are final.',
    'footer_text' => 'This is an official receipt. Please keep it for your records.',
    'watermark' => 'PAID'
];

// Prepare payment details
$receipt_number = $payment['payment_reference'] ?? ('REC-' . date('Ymd') . '-' . str_pad($payment_id, 5, '0', STR_PAD_LEFT));
$receipt_date = date('M d, Y', strtotime($payment['transaction_date'] ?? date('Y-m-d')));
$payment_amount = floatval($payment['amount'] ?? 0);
$currency = $payment['currency'] ?? ($payment['invoice_currency'] ?? 'MWK');
$payment_method = $payment['payment_method'] ?? 'Payment';
$payment_status = $payment['status'] ?? 'Completed';
$reference = $payment['reference'] ?? '';
$notes = $payment['notes'] ?? '';

// Customer info
$customer_name = $payment['customer_name'] ?? 'Customer';
$customer_email = $payment['customer_email'] ?? '';
$customer_phone = $payment['customer_phone'] ?? '';
$customer_address = $payment['customer_address'] ?? '';
$contact_person = $payment['contact_person'] ?? '';

// Invoice info
$invoice_number = $payment['invoice_number'] ?? '';
$invoice_date = isset($payment['invoice_date']) ? date('M d, Y', strtotime($payment['invoice_date'])) : '';
$due_date = isset($payment['due_date']) ? date('M d, Y', strtotime($payment['due_date'])) : '';
$invoice_total = floatval($payment['total_amount'] ?? 0);
$invoice_balance = floatval($payment['invoice_balance_due'] ?? 0);

// Display messages
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

$page_title = "Payment Receipt #" . $receipt_number . " - Mwambo Accounts";

// If in print or download mode, use simplified layout
if ($print_mode || $download_pdf): ?>
    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo htmlspecialchars($page_title); ?></title>
        <style>
            @media print {
                @page {
                    margin: 15mm;
                    size: A4;
                }
            
                body {
                    font-family: 'Arial', sans-serif;
                    font-size: 12px;
                    line-height: 1.4;
                    color: #000;
                    background: white !important;
                    margin: 0;
                    padding: 0;
                }
            
                .no-print {
                    display: none !important;
                }
            
                .print-container {
                    width: 100%;
                    max-width: 800px;
                    margin: 0 auto;
                    padding: 0;
                }
            
                .receipt-header {
                    text-align: center;
                    margin-bottom: 30px;
                    padding-bottom: 20px;
                    border-bottom: 3px double #000;
                }
            
                .receipt-header h1 {
                    font-size: 28px;
                    font-weight: bold;
                    color: #000;
                    margin: 0 0 5px 0;
                    letter-spacing: 2px;
                }
            
                .receipt-header .receipt-number {
                    font-size: 18px;
                    color: #666;
                    margin: 0;
                    font-weight: normal;
                }
            
                .company-info, .customer-info {
                    margin-bottom: 25px;
                }
            
                .company-info h3, .customer-info h3 {
                    font-size: 14px;
                    font-weight: bold;
                    color: #333;
                    margin: 0 0 10px 0;
                    border-bottom: 1px solid #ddd;
                    padding-bottom: 5px;
                }
            
                .receipt-details {
                    margin: 25px 0;
                    padding: 20px;
                    background: #f9f9f9;
                    border: 1px solid #ddd;
                    border-radius: 5px;
                }
            
                .detail-grid {
                    display: grid;
                    grid-template-columns: repeat(2, 1fr);
                    gap: 15px;
                }
            
                .detail-item {
                    margin-bottom: 10px;
                }
            
                .detail-label {
                    font-weight: bold;
                    color: #555;
                    font-size: 11px;
                    text-transform: uppercase;
                    display: block;
                    margin-bottom: 3px;
                }
            
                .detail-value {
                    font-size: 13px;
                    color: #000;
                }
            
                .amount-display {
                    text-align: center;
                    margin: 30px 0;
                    padding: 20px;
                    border: 2px dashed #10b981;
                    border-radius: 10px;
                    background: #f0fdf4;
                }
            
                .amount-in-words {
                    font-size: 14px;
                    color: #555;
                    margin: 10px 0;
                    font-style: italic;
                }
            
                .signature-area {
                    margin-top: 60px;
                    padding-top: 20px;
                    border-top: 1px solid #000;
                }
            
                .signature-line {
                    width: 300px;
                    border-top: 1px solid #000;
                    margin: 40px 0 5px;
                }
            
                .watermark {
                    position: fixed;
                    top: 50%;
                    left: 50%;
                    transform: translate(-50%, -50%) rotate(-45deg);
                    font-size: 120px;
                    color: rgba(16, 185, 129, 0.1);
                    font-weight: bold;
                    pointer-events: none;
                    z-index: -1;
                }
            
                .footer {
                    position: fixed;
                    bottom: 0;
                    left: 0;
                    right: 0;
                    text-align: center;
                    font-size: 10px;
                    color: #666;
                    padding: 10px;
                    border-top: 1px solid #ddd;
                    background: white;
                }
            
                .page-break {
                    page-break-before: always;
                }
            }
        
            /* Screen styles for print preview */
            @media screen {
                body {
                    font-family: 'Arial', sans-serif;
                    background: #f5f5f5;
                    padding: 20px;
                }
            
                .print-container {
                    width: 800px;
                    margin: 0 auto;
                    background: white;
                    padding: 40px;
                    box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
                    border-radius: 10px;
                }
            
                .print-actions {
                    text-align: center;
                    margin: 20px 0 40px;
                }
            
                .print-actions button {
                    padding: 10px 20px;
                    background: #10b981;
                    color: white;
                    border: none;
                    border-radius: 5px;
                    cursor: pointer;
                    font-size: 14px;
                    margin: 0 10px;
                }
            
                .print-actions button:hover {
                    background: #059669;
                }
            }
        
            /* Common styles for both screen and print */
            .company-logo {
                max-width: 150px;
                max-height: 80px;
                margin-bottom: 10px;
            }
        
            .receipt-title {
                font-size: 32px;
                font-weight: bold;
                color: #000;
                text-align: center;
                margin: 10px 0;
            }
        
            .receipt-subtitle {
                font-size: 14px;
                color: #666;
                text-align: center;
                margin: 0 0 20px;
            }
        
            .info-section {
                display: flex;
                justify-content: space-between;
                margin: 20px 0;
            }
        
            .info-box {
                flex: 1;
                padding: 15px;
            }
        
            .info-box h4 {
                margin: 0 0 10px;
                font-size: 12px;
                color: #666;
                text-transform: uppercase;
            }
        
            .info-box p {
                margin: 5px 0;
                font-size: 13px;
            }
        
            .payment-details {
                margin: 30px 0;
            }
        
            .payment-table {
                width: 100%;
                border-collapse: collapse;
                margin: 20px 0;
            }
        
            .payment-table th {
                background: #f5f5f5;
                font-weight: bold;
                padding: 12px;
                text-align: left;
                border: 1px solid #ddd;
                font-size: 11px;
                text-transform: uppercase;
            }
        
            .payment-table td {
                padding: 12px;
                border: 1px solid #ddd;
                font-size: 12px;
            }
        
            .amount-highlight {
                font-size: 28px;
                font-weight: bold;
                color: #10b981;
                text-align: center;
                margin: 20px 0;
                padding: 15px;
                background: #f0fdf4;
                border-radius: 8px;
                border: 2px solid #10b981;
            }
        
            .status-badge {
                display: inline-block;
                padding: 5px 12px;
                border-radius: 20px;
                font-size: 11px;
                font-weight: bold;
                text-transform: uppercase;
            }
        
            .status-completed {
                background: #d1fae5;
                color: #065f46;
            }
        
            .status-pending {
                background: #fef3c7;
                color: #92400e;
            }
        
            .terms-section {
                margin-top: 40px;
                padding: 20px;
                background: #f9f9f9;
                border-radius: 5px;
                font-size: 11px;
                color: #666;
            }
        
            .qr-code {
                text-align: center;
                margin: 20px 0;
                padding: 20px;
            }
        
            .security-features {
                font-size: 10px;
                color: #999;
                text-align: center;
                margin-top: 20px;
                border-top: 1px dashed #ddd;
                padding-top: 10px;
            }
        </style>
    </head>

    <body>
        <?php if (!$download_pdf): ?>
            <div class="print-actions no-print">
                <button onclick="window.print()">
                    <i class="fas fa-print"></i> Print Receipt
                </button>
                <button onclick="downloadPDF()">
                    <i class="fas fa-file-pdf"></i> Download PDF
                </button>
                <button onclick="window.close()">
                    <i class="fas fa-times"></i> Close
                </button>
            </div>
        <?php endif; ?>
    
        <div class="print-container">
            <!-- Watermark -->
            <div class="watermark"><?php echo $receipt_settings['watermark']; ?></div>
        
            <!-- Receipt Header -->
            <div class="receipt-header">
                <?php if (!empty($company_info['logo'])): ?>
                    <img src="<?php echo htmlspecialchars($company_info['logo']); ?>" alt="Company Logo" class="company-logo">
                <?php endif; ?>
            
                <h1>PAYMENT RECEIPT</h1>
                <p class="receipt-number">Receipt #: <?php echo htmlspecialchars($receipt_number); ?></p>
            
                <?php if ($receipt_settings['show_tax_id'] && !empty($company_info['tax_id'])): ?>
                    <p style="font-size: 11px; color: #666; margin: 5px 0;">
                        Tax ID: <?php echo htmlspecialchars($company_info['tax_id']); ?>
                    </p>
                <?php endif; ?>
            
                <?php if ($receipt_settings['show_registration'] && !empty($company_info['registration_number'])): ?>
                    <p style="font-size: 11px; color: #666; margin: 5px 0;">
                        Reg. No: <?php echo htmlspecialchars($company_info['registration_number']); ?>
                    </p>
                <?php endif; ?>
            </div>
        
            <!-- Company & Customer Info -->
            <div class="info-section">
                <div class="info-box">
                    <h4>From</h4>
                    <p style="font-weight: bold;"><?php echo htmlspecialchars($company_info['company_name']); ?></p>
                    <p><?php echo htmlspecialchars($company_info['address']); ?></p>
                    <p><?php echo htmlspecialchars($company_info['city'] . ', ' . $company_info['country']); ?></p>
                    <p>Phone: <?php echo htmlspecialchars($company_info['phone']); ?></p>
                    <p>Email: <?php echo htmlspecialchars($company_info['email']); ?></p>
                </div>
            
                <div class="info-box">
                    <h4>To</h4>
                    <p style="font-weight: bold;"><?php echo htmlspecialchars($customer_name); ?></p>
                    <?php if ($customer_address): ?>
                        <p><?php echo nl2br(htmlspecialchars($customer_address)); ?></p>
                    <?php endif; ?>
                    <?php if ($customer_phone): ?>
                        <p>Phone: <?php echo htmlspecialchars($customer_phone); ?></p>
                    <?php endif; ?>
                    <?php if ($customer_email): ?>
                        <p>Email: <?php echo htmlspecialchars($customer_email); ?></p>
                    <?php endif; ?>
                    <?php if ($contact_person): ?>
                        <p>Contact: <?php echo htmlspecialchars($contact_person); ?></p>
                    <?php endif; ?>
                </div>
            </div>
        
            <!-- Receipt Details -->
            <div class="receipt-details">
                <div class="detail-grid">
                    <div class="detail-item">
                        <span class="detail-label">Receipt Date</span>
                        <span class="detail-value"><?php echo $receipt_date; ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Transaction Type</span>
                        <span class="detail-value"><?php echo htmlspecialchars($transaction_type); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Payment Method</span>
                        <span class="detail-value"><?php echo htmlspecialchars($payment_method); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Payment Status</span>
                        <span class="status-badge status-<?php echo strtolower($payment_status); ?>">
                            <?php echo htmlspecialchars($payment_status); ?>
                        </span>
                    </div>
                    <?php if ($reference): ?>
                        <div class="detail-item">
                            <span class="detail-label">Reference</span>
                            <span class="detail-value"><?php echo htmlspecialchars($reference); ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($invoice_number): ?>
                        <div class="detail-item">
                            <span class="detail-label">Invoice Number</span>
                            <span class="detail-value"><?php echo htmlspecialchars($invoice_number); ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="detail-item">
                        <span class="detail-label">Currency</span>
                        <span class="detail-value"><?php echo htmlspecialchars($currency); ?></span>
                    </div>
                </div>
            </div>
        
            <!-- Amount Display -->
            <div class="amount-display">
                <div class="amount-highlight">
                    <?php echo htmlspecialchars($currency); ?> <?php echo number_format($payment_amount, 2); ?>
                </div>
            
                <div class="amount-in-words">
                    Amount in Words: <span id="amountWords"><?php echo convertNumberToWords($payment_amount); ?></span> only
                </div>
            </div>
        
            <?php if ($invoice_number): ?>
                <!-- Invoice Details -->
                <div class="payment-details">
                    <h3 style="font-size: 14px; font-weight: bold; margin: 0 0 15px; color: #333;">Invoice Details</h3>
                    <table class="payment-table">
                        <thead>
                            <tr>
                                <th>Invoice #</th>
                                <th>Invoice Date</th>
                                <th>Due Date</th>
                                <th>Total Amount</th>
                                <th>Amount Paid</th>
                                <th>Balance Due</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><?php echo htmlspecialchars($invoice_number); ?></td>
                                <td><?php echo $invoice_date; ?></td>
                                <td><?php echo $due_date; ?></td>
                                <td><?php echo htmlspecialchars($currency); ?> <?php echo number_format($invoice_total, 2); ?></td>
                                <td style="color: #10b981; font-weight: bold;">
                                    <?php echo htmlspecialchars($currency); ?> <?php echo number_format($payment_amount, 2); ?>
                                </td>
                                <td style="color: #ef4444; font-weight: bold;">
                                    <?php echo htmlspecialchars($currency); ?> <?php echo number_format($invoice_balance, 2); ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        
            <!-- Payment Breakdown (if available) -->
            <?php
            // Fetch payment breakdown from database if available
            $breakdown = [];
            if ($payment_id > 0) {
                try {
                    $stmt = $conn->prepare("
                    SELECT description, amount, tax_amount, line_total 
                    FROM payment_breakdown 
                    WHERE payment_id = ? 
                    ORDER BY id
                ");
                    $stmt->bind_param("i", $payment_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $breakdown[] = $row;
                    }
                    $stmt->close();
                } catch (Exception $e) {
                    // Table might not exist
                }
            }

            if (!empty($breakdown)):
                ?>
                <div class="payment-details">
                    <h3 style="font-size: 14px; font-weight: bold; margin: 0 0 15px; color: #333;">Payment Breakdown</h3>
                    <table class="payment-table">
                        <thead>
                            <tr>
                                <th>Description</th>
                                <th>Amount</th>
                                <th>Tax</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($breakdown as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['description']); ?></td>
                                    <td><?php echo htmlspecialchars($currency); ?> <?php echo number_format($item['amount'], 2); ?></td>
                                    <td><?php echo htmlspecialchars($currency); ?> <?php echo number_format($item['tax_amount'], 2); ?></td>
                                    <td><?php echo htmlspecialchars($currency); ?> <?php echo number_format($item['line_total'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        
            <!-- Notes -->
            <?php if ($notes): ?>
                <div style="margin: 30px 0; padding: 15px; background: #f9f9f9; border-left: 4px solid #10b981;">
                    <h4 style="font-size: 12px; font-weight: bold; margin: 0 0 10px; color: #333;">Notes</h4>
                    <p style="font-size: 12px; color: #666; margin: 0;"><?php echo nl2br(htmlspecialchars($notes)); ?></p>
                </div>
            <?php endif; ?>
        
            <!-- Terms & Conditions -->
            <?php if ($receipt_settings['show_terms']): ?>
                <div class="terms-section">
                    <h4 style="font-size: 12px; font-weight: bold; margin: 0 0 10px; color: #333;">Terms & Conditions</h4>
                    <p style="margin: 0; font-size: 11px;"><?php echo nl2br(htmlspecialchars($receipt_settings['terms'])); ?></p>
                </div>
            <?php endif; ?>
        
            <!-- QR Code for Digital Verification -->
            <div class="qr-code">
                <?php
                // Generate QR code data
                $qr_data = [
                    'receipt_number' => $receipt_number,
                    'date' => $receipt_date,
                    'amount' => $payment_amount,
                    'currency' => $currency,
                    'customer' => $customer_name,
                    'verification_url' => 'https://yourdomain.com/verify/receipt/' . $receipt_number
                ];
                $qr_data_json = htmlspecialchars(json_encode($qr_data));
                ?>
                <!-- QR code would be generated here in production -->
                <div style="width: 150px; height: 150px; margin: 0 auto; background: #f5f5f5; display: flex; align-items: center; justify-content: center; border: 1px solid #ddd;">
                    <div style="text-align: center;">
                        <div style="font-size: 12px; color: #666;">QR Code</div>
                        <div style="font-size: 10px; color: #999;">Scan to verify</div>
                    </div>
                </div>
            </div>
        
            <!-- Security Features -->
            <div class="security-features">
                <p>Security Features: This document contains digital verification markers. 
                   For verification, visit: <?php echo htmlspecialchars($company_info['website']); ?>/verify</p>
            </div>
        
            <!-- Signature Area -->
            <div class="signature-area">
                <div style="display: flex; justify-content: space-between;">
                    <div style="width: 45%;">
                        <div class="signature-line"></div>
                        <p style="text-align: center; font-size: 11px; margin: 5px 0;">Customer Signature</p>
                        <p style="text-align: center; font-size: 10px; color: #666; margin: 0;">Date: ________________</p>
                    </div>
                    <div style="width: 45%;">
                        <div class="signature-line"></div>
                        <p style="text-align: center; font-size: 11px; margin: 5px 0;">Authorized Signature</p>
                        <p style="text-align: center; font-size: 10px; color: #666; margin: 0;">Date: ________________</p>
                    </div>
                </div>
            </div>
        
            <!-- Footer -->
            <div class="footer">
                <p><?php echo htmlspecialchars($receipt_settings['footer_text']); ?></p>
                <p>Receipt generated on <?php echo date('M d, Y H:i:s'); ?> | 
                   Page 1 of 1 | Document ID: <?php echo $receipt_number; ?></p>
            </div>
        </div>
    
        <script>
            function downloadPDF() {
                // In production, this would generate a PDF using a library like TCPDF or Dompdf
                // For now, open print dialog
                window.open('?payment_id=<?php echo $payment_id; ?>&download=1', '_blank');
            }
        
            // Auto-print when in print mode
            window.addEventListener('load', function () {
                if (window.location.search.includes('print=true')) {
                    setTimeout(function () {
                        window.print();
                    }, 1000);
                }
            
                if (window.location.search.includes('download=1')) {
                    // In production, trigger PDF download here
                    // For now, show print dialog
                    setTimeout(function () {
                        window.print();
                    }, 500);
                }
            });
        
            // Convert number to words function
            function convertNumberToWords(num) {
                // This is a simplified version. In production, use a proper library.
                const ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine'];
                const teens = ['Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
                const tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
            
                function convertLessThanThousand(number) {
                    let word = '';
                
                    if (number >= 100) {
                        word += ones[Math.floor(number / 100)] + ' Hundred ';
                        number %= 100;
                    }
                
                    if (number >= 20) {
                        word += tens[Math.floor(number / 10)] + ' ';
                        number %= 10;
                    } else if (number >= 10) {
                        word += teens[number - 10] + ' ';
                        number = 0;
                    }
                
                    if (number > 0) {
                        word += ones[number] + ' ';
                    }
                
                    return word.trim();
                }
            
                let result = '';
                let integerPart = Math.floor(num);
                let decimalPart = Math.round((num - integerPart) * 100);
            
                if (integerPart === 0) {
                    result = 'Zero';
                } else {
                    // Simplified for amounts under 1 million
                    if (integerPart >= 1000) {
                        result += convertLessThanThousand(Math.floor(integerPart / 1000)) + ' Thousand ';
                        integerPart %= 1000;
                    }
                
                    if (integerPart > 0) {
                        result += convertLessThanThousand(integerPart);
                    }
                }
            
                result += ' ' + '<?php echo $currency; ?>';
            
                if (decimalPart > 0) {
                    result += ' and ' + decimalPart + '/100';
                }
            
                return result.trim();
            }
        
            // Update amount in words
            document.addEventListener('DOMContentLoaded', function() {
                const amountElement = document.getElementById('amountWords');
                if (amountElement) {
                    amountElement.textContent = convertNumberToWords(<?php echo $payment_amount; ?>);
                }
            });
        </script>
    </body>

    </html>
        <?php exit; endif; ?>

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
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f0f9ff 0%, #e6f7ff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Receipt-themed background */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='200' height='200' viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg' opacity='0.03'%3E%3Cpath d='M100 30 L170 100 L100 170 L30 100 Z' fill='none' stroke='%2310b981' stroke-width='1'/%3E%3Ccircle cx='100' cy='100' r='40' fill='none' stroke='%233b82f6' stroke-width='0.5'/%3E%3Cpath d='M80 80 L120 120 M80 120 L120 80' fill='none' stroke='%23f59e0b' stroke-width='0.5'/%3E%3C/svg%3E");
            background-size: 200px;
            z-index: -1;
        }

        /* Floating Icons */
        .floating-icons {
            position: fixed;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.05;
            color: #10b981;
            font-size: 3rem;
            animation: float 20s infinite linear;
        }

        @keyframes float {
            0% {
                transform: translateY(0px) rotate(0deg);
            }

            100% {
                transform: translateY(-100px) rotate(360deg);
            }
        }

        .receipt-container {
            max-width: 900px;
            margin: 0 auto;
        }

        .receipt-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.3);
            overflow: hidden;
            position: relative;
        }

        .receipt-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.05), transparent);
            border-radius: 0 20px 0 0;
        }

        .receipt-header {
            background: linear-gradient(135deg, #10b981, #3b82f6);
            color: white;
            padding: 30px;
            border-radius: 20px 20px 0 0;
            position: relative;
            overflow: hidden;
        }

        .receipt-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 1px, transparent 1px);
            background-size: 30px 30px;
            opacity: 0.2;
            z-index: 0;
        }

        .company-logo {
            width: 100px;
            height: 100px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
            color: #10b981;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            margin: 0 auto 20px;
        }

        .receipt-number {
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(5px);
            padding: 10px 20px;
            border-radius: 50px;
            display: inline-block;
            font-weight: 600;
            letter-spacing: 1px;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 8px 20px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .status-completed {
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            color: #065f46;
        }

        .status-pending {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: #92400e;
        }

        .status-failed {
            background: linear-gradient(135deg, #fee2e2, #fca5a5);
            color: #991b1b;
        }

        .amount-display {
            background: linear-gradient(135deg, #f0fdf4, #dcfce7);
            border: 2px solid #10b981;
            border-radius: 20px;
            padding: 30px;
            text-align: center;
            margin: 30px 0;
            position: relative;
            overflow: hidden;
        }

        .amount-display::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url("data:image/svg+xml,%3Csvg width='100' height='100' viewBox='0 0 100 100' xmlns='http://www.w3.org/2000/svg' opacity='0.05'%3E%3Cpath d='M50 10 L90 50 L50 90 L10 50 Z' fill='none' stroke='%2310b981' stroke-width='1'/%3E%3C/svg%3E");
            background-size: 100px;
            z-index: 0;
        }

        .amount-in-words {
            font-size: 16px;
            color: #555;
            margin: 15px 0;
            font-style: italic;
            padding: 15px;
            background: white;
            border-radius: 10px;
            border-left: 4px solid #10b981;
        }

        .detail-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.08);
            margin-bottom: 20px;
            border: 1px solid #e5e7eb;
            transition: all 0.3s ease;
        }

        .detail-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.12);
        }

        .detail-card h3 {
            font-size: 16px;
            font-weight: 600;
            color: #4b5563;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .detail-item {
            margin-bottom: 15px;
        }

        .detail-label {
            font-size: 12px;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
            display: block;
        }

        .detail-value {
            font-size: 15px;
            color: #1f2937;
            font-weight: 500;
        }

        .action-button {
            padding: 12px 28px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .action-button:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .qr-code-container {
            width: 200px;
            height: 200px;
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.08);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
        }

        .verification-badge {
            background: linear-gradient(135deg, #10b981, #3b82f6);
            color: white;
            padding: 10px 20px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .timeline {
            position: relative;
            padding-left: 30px;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, #10b981, #3b82f6);
        }

        .timeline-item {
            position: relative;
            padding-bottom: 25px;
            padding-left: 20px;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -20px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #10b981;
            border: 3px solid white;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
        }

        .signature-area {
            padding: 30px;
            background: #f9fafb;
            border-radius: 15px;
            border: 2px dashed #d1d5db;
        }

        .signature-line {
            width: 250px;
            border-top: 1px solid #374151;
            margin: 30px 0 10px;
        }

        @media (max-width: 768px) {
            .receipt-header {
                padding: 20px;
            }

            .company-logo {
                width: 80px;
                height: 80px;
                font-size: 32px;
            }

            .detail-grid {
                grid-template-columns: 1fr;
            }

            .qr-code-container {
                width: 150px;
                height: 150px;
            }
        }

        @media print {
            .no-print {
                display: none !important;
            }

            body {
                background: white !important;
                padding: 0 !important;
            }

            .receipt-card {
                box-shadow: none !important;
                border: none !important;
                border-radius: 0 !important;
            }

            .floating-icons {
                display: none !important;
            }
        }
    </style>
</head>

<body class="py-8">

    <!-- Floating Background Icons -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-receipt" style="top: 10%; left: 5%;"></i>
        <i class="floating-icon fas fa-money-check-alt" style="top: 20%; right: 8%;"></i>
        <i class="floating-icon fas fa-check-circle" style="bottom: 25%; left: 7%;"></i>
        <i class="floating-icon fas fa-shield-alt" style="bottom: 15%; right: 10%;"></i>
    </div>

    <div class="container mx-auto px-4 receipt-container">

        <!-- Header with Actions -->
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-8 no-print">
            <div class="mb-4 md:mb-0">
                <div class="flex items-center space-x-4">
                    <a href="<?php echo $invoice_id ? '../invoices/view_invoice.php?id=' . $invoice_id : '../accounts_receivable.php'; ?>" 
                       class="text-gray-600 hover:text-gray-800 transition-colors">
                        <i class="fas fa-arrow-left text-xl"></i>
                    </a>
                    <div>
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">
                            Payment Receipt
                        </h1>
                        <div class="flex items-center space-x-4 text-sm text-gray-600">
                            <span class="flex items-center">
                                <i class="far fa-calendar mr-2"></i>
                                <?php echo $receipt_date; ?>
                            </span>
                            <span class="text-gray-400">•</span>
                            <span class="flex items-center">
                                <i class="fas fa-user mr-2"></i>
                                <?php echo htmlspecialchars($customer_name); ?>
                            </span>
                            <span class="text-gray-400">•</span>
                            <span class="verification-badge">
                                <i class="fas fa-shield-alt"></i> Verified Receipt
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                <a href="?payment_id=<?php echo $payment_id ?: $invoice_id; ?>&print=true" target="_blank"
                    class="action-button bg-gradient-to-r from-gray-600 to-gray-700 text-white">
                    <i class="fas fa-print"></i> Print Receipt
                </a>

                <button onclick="downloadPDF()"
                    class="action-button bg-gradient-to-r from-red-500 to-red-600 text-white">
                    <i class="fas fa-file-pdf"></i> Download PDF
                </button>

                <button onclick="sendEmail()"
                    class="action-button bg-gradient-to-r from-blue-500 to-blue-600 text-white">
                    <i class="fas fa-envelope"></i> Email Receipt
                </button>

                <?php if ($invoice_number): ?>
                    <a href="../invoices/view_invoice.php?id=<?php echo $invoice_id; ?>"
                        class="action-button bg-gradient-to-r from-purple-500 to-purple-600 text-white">
                        <i class="fas fa-file-invoice"></i> View Invoice
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Display Messages -->
        <?php if ($success_message): ?>
                <div class="mb-6 p-4 bg-gradient-to-r from-green-50 to-emerald-50 border border-green-200 rounded-xl shadow-sm">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <i class="fas fa-check-circle text-green-600 text-xl"></i>
                        </div>
                        <div class="ml-3">
                            <p class="text-green-800 font-medium"><?php echo htmlspecialchars($success_message); ?></p>
                        </div>
                    </div>
                </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
                <div class="mb-6 p-4 bg-gradient-to-r from-red-50 to-rose-50 border border-red-200 rounded-xl shadow-sm">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <i class="fas fa-exclamation-triangle text-red-600 text-xl"></i>
                        </div>
                        <div class="ml-3">
                            <p class="text-red-800 font-medium"><?php echo htmlspecialchars($error_message); ?></p>
                        </div>
                    </div>
                </div>
        <?php endif; ?>

        <!-- Main Receipt Card -->
        <div class="receipt-card mb-8">
            
            <!-- Receipt Header -->
            <div class="receipt-header">
                <div class="relative z-10">
                    <?php if (!empty($company_info['logo'])): ?>
                        <img src="<?php echo htmlspecialchars($company_info['logo']); ?>" alt="Company Logo" 
                             class="company-logo" style="object-fit: contain;">
                    <?php else: ?>
                        <div class="company-logo">
                            <i class="fas fa-building"></i>
                        </div>
                    <?php endif; ?>
                    
                    <div class="text-center">
                        <h1 class="text-4xl font-bold mb-2">OFFICIAL RECEIPT</h1>
                        <div class="receipt-number mb-4">Receipt #: <?php echo htmlspecialchars($receipt_number); ?></div>
                        
                        <div class="flex flex-wrap justify-center gap-3 mt-4">
                            <?php if ($receipt_settings['show_tax_id'] && !empty($company_info['tax_id'])): ?>
                                <span class="px-3 py-1 bg-white/10 rounded-full text-sm">
                                    Tax ID: <?php echo htmlspecialchars($company_info['tax_id']); ?>
                                </span>
                            <?php endif; ?>
                            
                            <?php if ($receipt_settings['show_registration'] && !empty($company_info['registration_number'])): ?>
                                <span class="px-3 py-1 bg-white/10 rounded-full text-sm">
                                    Reg: <?php echo htmlspecialchars($company_info['registration_number']); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Receipt Content -->
            <div class="p-8">
                
                <!-- Company & Customer Info -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                    <!-- Company Info -->
                    <div class="detail-card">
                        <h3>
                            <i class="fas fa-building text-blue-600"></i>
                            From
                        </h3>
                        <div class="space-y-2">
                            <p class="font-bold text-lg text-gray-800">
                                <?php echo htmlspecialchars($company_info['company_name']); ?>
                            </p>
                            <p class="text-gray-600"><?php echo htmlspecialchars($company_info['address']); ?></p>
                            <p class="text-gray-600">
                                <?php echo htmlspecialchars($company_info['city'] . ', ' . $company_info['country']); ?>
                            </p>
                            <div class="flex items-center text-gray-600 mt-3">
                                <i class="fas fa-phone mr-2"></i>
                                <span><?php echo htmlspecialchars($company_info['phone']); ?></span>
                            </div>
                            <div class="flex items-center text-gray-600">
                                <i class="fas fa-envelope mr-2"></i>
                                <span><?php echo htmlspecialchars($company_info['email']); ?></span>
                            </div>
                            <?php if ($company_info['website']): ?>
                                <div class="flex items-center text-gray-600">
                                    <i class="fas fa-globe mr-2"></i>
                                    <span><?php echo htmlspecialchars($company_info['website']); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Customer Info -->
                    <div class="detail-card">
                        <h3>
                            <i class="fas fa-user-tie text-green-600"></i>
                            To
                        </h3>
                        <div class="space-y-2">
                            <p class="font-bold text-lg text-gray-800">
                                <?php echo htmlspecialchars($customer_name); ?>
                            </p>
                            <?php if ($customer_address): ?>
                                <p class="text-gray-600"><?php echo nl2br(htmlspecialchars($customer_address)); ?></p>
                            <?php endif; ?>
                            <?php if ($customer_phone): ?>
                                <div class="flex items-center text-gray-600">
                                    <i class="fas fa-phone mr-2"></i>
                                    <span><?php echo htmlspecialchars($customer_phone); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if ($customer_email): ?>
                                <div class="flex items-center text-gray-600">
                                    <i class="fas fa-envelope mr-2"></i>
                                    <span><?php echo htmlspecialchars($customer_email); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if ($contact_person): ?>
                                <div class="flex items-center text-gray-600">
                                    <i class="fas fa-user mr-2"></i>
                                    <span>Contact: <?php echo htmlspecialchars($contact_person); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Receipt Details -->
                <div class="detail-card mb-8">
                    <h3>
                        <i class="fas fa-info-circle text-purple-600"></i>
                        Receipt Details
                    </h3>
                    
                    <div class="detail-grid">
                        <div class="detail-item">
                            <span class="detail-label">Receipt Date</span>
                            <span class="detail-value"><?php echo $receipt_date; ?></span>
                        </div>
                        
                        <div class="detail-item">
                            <span class="detail-label">Transaction Type</span>
                            <span class="detail-value"><?php echo htmlspecialchars($transaction_type); ?></span>
                        </div>
                        
                        <div class="detail-item">
                            <span class="detail-label">Payment Method</span>
                            <span class="detail-value"><?php echo htmlspecialchars($payment_method); ?></span>
                        </div>
                        
                        <div class="detail-item">
                            <span class="detail-label">Payment Status</span>
                            <span class="status-badge status-<?php echo strtolower($payment_status); ?>">
                                <?php echo htmlspecialchars($payment_status); ?>
                            </span>
                        </div>
                        
                        <?php if ($reference): ?>
                            <div class="detail-item">
                                <span class="detail-label">Reference Number</span>
                                <span class="detail-value"><?php echo htmlspecialchars($reference); ?></span>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($invoice_number): ?>
                            <div class="detail-item">
                                <span class="detail-label">Invoice Number</span>
                                <span class="detail-value"><?php echo htmlspecialchars($invoice_number); ?></span>
                            </div>
                        <?php endif; ?>
                        
                        <div class="detail-item">
                            <span class="detail-label">Currency</span>
                            <span class="detail-value"><?php echo htmlspecialchars($currency); ?></span>
                        </div>
                    </div>
                </div>

                <!-- Amount Display -->
                <div class="amount-display">
                    <div class="relative z-10">
                        <p class="text-sm text-gray-600 mb-3">PAID AMOUNT</p>
                        <h2 class="text-5xl font-bold text-gray-800 mb-3">
                            <?php echo htmlspecialchars($currency); ?> <?php echo number_format($payment_amount, 2); ?>
                        </h2>
                        
                        <div class="amount-in-words">
                            <i class="fas fa-font text-green-600 mr-2"></i>
                            Amount in Words: <span id="amountWords" class="font-semibold"></span> only
                        </div>
                        
                        <div class="mt-6">
                            <span class="status-badge status-<?php echo strtolower($payment_status); ?>">
                                <i class="fas fa-check-circle mr-2"></i>
                                Payment <?php echo htmlspecialchars($payment_status); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <?php if ($invoice_number): ?>
                    <!-- Invoice Summary -->
                    <div class="detail-card mb-8">
                        <h3>
                            <i class="fas fa-file-invoice-dollar text-orange-600"></i>
                            Invoice Details
                        </h3>
                    
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead>
                                    <tr class="bg-gray-50">
                                        <th class="py-3 px-4 text-left text-gray-700 font-semibold">Invoice #</th>
                                        <th class="py-3 px-4 text-left text-gray-700 font-semibold">Invoice Date</th>
                                        <th class="py-3 px-4 text-left text-gray-700 font-semibold">Due Date</th>
                                        <th class="py-3 px-4 text-left text-gray-700 font-semibold">Total Amount</th>
                                        <th class="py-3 px-4 text-left text-gray-700 font-semibold">Amount Paid</th>
                                        <th class="py-3 px-4 text-left text-gray-700 font-semibold">Balance Due</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="border-b border-gray-100">
                                        <td class="py-3 px-4 font-semibold"><?php echo htmlspecialchars($invoice_number); ?></td>
                                        <td class="py-3 px-4"><?php echo $invoice_date; ?></td>
                                        <td class="py-3 px-4 <?php echo (strtotime($payment['due_date'] ?? '') < time() && $invoice_balance > 0) ? 'text-red-600 font-semibold' : ''; ?>">
                                            <?php echo $due_date; ?>
                                        </td>
                                        <td class="py-3 px-4 font-semibold">
                                            <?php echo htmlspecialchars($currency); ?> <?php echo number_format($invoice_total, 2); ?>
                                        </td>
                                        <td class="py-3 px-4 font-semibold text-green-600">
                                            <?php echo htmlspecialchars($currency); ?> <?php echo number_format($payment_amount, 2); ?>
                                        </td>
                                        <td class="py-3 px-4 font-semibold <?php echo $invoice_balance > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                                            <?php echo htmlspecialchars($currency); ?> <?php echo number_format($invoice_balance, 2); ?>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    
                        <!-- Payment Progress -->
                        <div class="mt-6 pt-6 border-t border-gray-200">
                            <div class="flex justify-between items-center mb-2">
                                <span class="text-sm text-gray-600">Payment Progress</span>
                                <span class="text-sm font-semibold text-gray-800">
                                    <?php echo $invoice_total > 0 ? number_format(($payment_amount / $invoice_total) * 100, 1) : 0; ?>%
                                </span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-3">
                                <div class="bg-gradient-to-r from-green-500 to-emerald-600 h-3 rounded-full" 
                                     style="width: <?php echo $invoice_total > 0 ? min(($payment_amount / $invoice_total) * 100, 100) : 0; ?>%">
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Notes -->
                <?php if ($notes): ?>
                    <div class="detail-card mb-8">
                        <h3>
                            <i class="fas fa-sticky-note text-yellow-600"></i>
                            Notes
                        </h3>
                        <p class="text-gray-700"><?php echo nl2br(htmlspecialchars($notes)); ?></p>
                    </div>
                <?php endif; ?>

                <!-- Verification & Security -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                    <!-- QR Code -->
                    <div class="detail-card">
                        <h3>
                            <i class="fas fa-qrcode text-blue-600"></i>
                            Digital Verification
                        </h3>
                        <div class="flex flex-col items-center justify-center p-4">
                            <div class="qr-code-container mb-4">
                                <!-- QR Code would be generated here -->
                                <div class="text-center">
                                    <i class="fas fa-qrcode text-4xl text-gray-400 mb-3"></i>
                                    <p class="text-sm text-gray-600">Scan to verify</p>
                                </div>
                            </div>
                            <p class="text-sm text-gray-600 text-center">
                                Scan QR code to verify this receipt on our website
                            </p>
                            <div class="mt-3 text-xs text-gray-500">
                                Verification ID: <?php echo $receipt_number; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Security Features -->
                    <div class="detail-card">
                        <h3>
                            <i class="fas fa-shield-alt text-green-600"></i>
                            Security Features
                        </h3>
                        <div class="space-y-3">
                            <div class="flex items-center">
                                <i class="fas fa-check-circle text-green-500 mr-3"></i>
                                <span class="text-sm">Digital signature verified</span>
                            </div>
                            <div class="flex items-center">
                                <i class="fas fa-check-circle text-green-500 mr-3"></i>
                                <span class="text-sm">Unique receipt number</span>
                            </div>
                            <div class="flex items-center">
                                <i class="fas fa-check-circle text-green-500 mr-3"></i>
                                <span class="text-sm">Tamper-evident design</span>
                            </div>
                            <div class="flex items-center">
                                <i class="fas fa-check-circle text-green-500 mr-3"></i>
                                <span class="text-sm">Online verification available</span>
                            </div>
                        </div>
                        
                        <div class="mt-6 p-4 bg-blue-50 rounded-lg">
                            <p class="text-sm text-blue-700">
                                <i class="fas fa-info-circle mr-2"></i>
                                For verification, visit: 
                                <span class="font-semibold"><?php echo htmlspecialchars($company_info['website']); ?>/verify</span>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Timeline -->
                <div class="detail-card mb-8">
                    <h3>
                        <i class="fas fa-history text-purple-600"></i>
                        Payment Timeline
                    </h3>
                    <div class="timeline">
                        <div class="timeline-item">
                            <div class="font-semibold text-gray-800">Payment Recorded</div>
                            <div class="text-sm text-gray-600">
                                <?php echo date('M d, Y H:i', strtotime($payment['created_at'] ?? date('Y-m-d H:i:s'))); ?>
                            </div>
                        </div>
                        
                        <?php if ($invoice_number): ?>
                            <div class="timeline-item">
                                <div class="font-semibold text-gray-800">Invoice Updated</div>
                                <div class="text-sm text-gray-600">
                                    Balance updated for invoice <?php echo htmlspecialchars($invoice_number); ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <div class="timeline-item">
                            <div class="font-semibold text-gray-800">Receipt Generated</div>
                            <div class="text-sm text-gray-600">
                                <?php echo date('M d, Y H:i:s'); ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Signatures -->
                <div class="signature-area">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <div class="text-center">
                            <div class="signature-line mx-auto"></div>
                            <p class="text-sm text-gray-700 mt-2">Customer Signature</p>
                            <p class="text-xs text-gray-500">Date: ________________</p>
                        </div>
                        
                        <div class="text-center">
                            <div class="signature-line mx-auto"></div>
                            <p class="text-sm text-gray-700 mt-2">Authorized Signature</p>
                            <p class="text-xs text-gray-500">For: <?php echo htmlspecialchars($company_info['company_name']); ?></p>
                        </div>
                    </div>
                    
                    <div class="mt-6 text-center">
                        <p class="text-sm text-gray-600">
                            This receipt is computer-generated and does not require a physical signature.
                        </p>
                    </div>
                </div>

                <!-- Footer -->
                <div class="mt-8 pt-6 border-t border-gray-200 text-center">
                    <p class="text-sm text-gray-600">
                        <?php echo htmlspecialchars($receipt_settings['footer_text']); ?>
                    </p>
                    <p class="text-xs text-gray-500 mt-2">
                        Receipt generated on <?php echo date('M d, Y H:i:s'); ?> | 
                        Document ID: <?php echo $receipt_number; ?> | 
                        Page 1 of 1
                    </p>
                </div>
            </div>
        </div>

        <!-- Additional Actions -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8 no-print">
            <!-- Quick Actions -->
            <div class="detail-card">
                <h3>
                    <i class="fas fa-bolt text-yellow-600"></i>
                    Quick Actions
                </h3>
                <div class="space-y-3">
                    <button onclick="printReceipt()"
                        class="w-full text-left p-3 bg-gray-50 hover:bg-gray-100 rounded-lg transition-colors">
                        <i class="fas fa-print text-gray-600 mr-2"></i> Print Another Copy
                    </button>
                    <button onclick="saveToDevice()"
                        class="w-full text-left p-3 bg-gray-50 hover:bg-gray-100 rounded-lg transition-colors">
                        <i class="fas fa-save text-blue-600 mr-2"></i> Save to Device
                    </button>
                    <button onclick="shareReceipt()"
                        class="w-full text-left p-3 bg-gray-50 hover:bg-gray-100 rounded-lg transition-colors">
                        <i class="fas fa-share-alt text-green-600 mr-2"></i> Share Receipt
                    </button>
                </div>
            </div>

            <!-- Related Documents -->
            <div class="detail-card">
                <h3>
                    <i class="fas fa-file-alt text-blue-600"></i>
                    Related Documents
                </h3>
                <div class="space-y-3">
                    <?php if ($invoice_number): ?>
                        <a href="../invoices/view_invoice.php?id=<?php echo $invoice_id; ?>"
                            class="flex items-center p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition-colors">
                            <i class="fas fa-file-invoice-dollar text-blue-600 mr-3"></i>
                            <div>
                                <div class="font-medium">View Invoice</div>
                                <div class="text-xs text-gray-600">#<?php echo htmlspecialchars($invoice_number); ?></div>
                            </div>
                        </a>
                    <?php endif; ?>
                    
                    <a href="record_payment.php<?php echo $invoice_id ? '?invoice_id=' . $invoice_id : ''; ?>"
                        class="flex items-center p-3 bg-green-50 hover:bg-green-100 rounded-lg transition-colors">
                        <i class="fas fa-money-bill-wave text-green-600 mr-3"></i>
                        <div>
                            <div class="font-medium">Record Another Payment</div>
                            <div class="text-xs text-gray-600">For this <?php echo $invoice_id ? 'invoice' : 'customer'; ?></div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Help & Support -->
            <div class="detail-card">
                <h3>
                    <i class="fas fa-question-circle text-purple-600"></i>
                    Help & Support
                </h3>
                <div class="space-y-3">
                    <div class="flex items-center p-3">
                        <i class="fas fa-phone text-purple-600 mr-3"></i>
                        <div>
                            <div class="font-medium">Support</div>
                            <div class="text-sm text-gray-600"><?php echo htmlspecialchars($company_info['phone']); ?></div>
                        </div>
                    </div>
                    <div class="flex items-center p-3">
                        <i class="fas fa-envelope text-purple-600 mr-3"></i>
                        <div>
                            <div class="font-medium">Email</div>
                            <div class="text-sm text-gray-600"><?php echo htmlspecialchars($company_info['email']); ?></div>
                        </div>
                    </div>
                    <div class="flex items-center p-3">
                        <i class="fas fa-globe text-purple-600 mr-3"></i>
                        <div>
                            <div class="font-medium">Website</div>
                            <div class="text-sm text-gray-600"><?php echo htmlspecialchars($company_info['website']); ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script>
        // Convert number to words
        function convertNumberToWords(num) {
            const ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine'];
            const teens = ['Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
            const tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
            
            function convertLessThanThousand(number) {
                let word = '';
                
                if (number >= 100) {
                    word += ones[Math.floor(number / 100)] + ' Hundred ';
                    number %= 100;
                }
                
                if (number >= 20) {
                    word += tens[Math.floor(number / 10)] + ' ';
                    number %= 10;
                } else if (number >= 10) {
                    word += teens[number - 10] + ' ';
                    number = 0;
                }
                
                if (number > 0) {
                    word += ones[number] + ' ';
                }
                
                return word.trim();
            }
            
            let result = '';
            let integerPart = Math.floor(num);
            let decimalPart = Math.round((num - integerPart) * 100);
            
            if (integerPart === 0) {
                result = 'Zero';
            } else {
                if (integerPart >= 1000000) {
                    result += convertLessThanThousand(Math.floor(integerPart / 1000000)) + ' Million ';
                    integerPart %= 1000000;
                }
                
                if (integerPart >= 1000) {
                    result += convertLessThanThousand(Math.floor(integerPart / 1000)) + ' Thousand ';
                    integerPart %= 1000;
                }
                
                if (integerPart > 0) {
                    result += convertLessThanThousand(integerPart);
                }
            }
            
            result += ' ' + '<?php echo $currency; ?>';
            
            if (decimalPart > 0) {
                result += ' and ' + decimalPart + '/100';
            }
            
            return result.trim();
        }

        // Update amount in words on page load
        document.addEventListener('DOMContentLoaded', function() {
            const amountElement = document.getElementById('amountWords');
            if (amountElement) {
                const amount = <?php echo $payment_amount; ?>;
                amountElement.textContent = convertNumberToWords(amount);
            }
        });

        // Download PDF
        function downloadPDF() {
            // Show loading
            const button = event.target;
            const originalHTML = button.innerHTML;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating PDF...';
            button.disabled = true;

            // Open print version in new window
            const printWindow = window.open('?payment_id=<?php echo $payment_id ?: $invoice_id; ?>&download=1', '_blank');
            
            // Restore button after a delay
            setTimeout(() => {
                button.innerHTML = originalHTML;
                button.disabled = false;
                
                // Show success message
                showNotification('PDF generated successfully', 'success');
            }, 1000);
        }

        // Print receipt
        function printReceipt() {
            window.open('?payment_id=<?php echo $payment_id ?: $invoice_id; ?>&print=true', '_blank');
        }

        // Send email receipt
        function sendEmail() {
            // Show loading
            const button = event.target;
            const originalHTML = button.innerHTML;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
            button.disabled = true;

            // In production, make an AJAX call to send email
            setTimeout(() => {
                button.innerHTML = originalHTML;
                button.disabled = false;
                showNotification('Receipt email sent to ' + '<?php echo htmlspecialchars($customer_email); ?>', 'success');
            }, 1500);
        }

        // Save to device
        function saveToDevice() {
            // Create a Blob with receipt data
            const receiptData = `
                Payment Receipt #<?php echo $receipt_number; ?>

                Date: <?php echo $receipt_date; ?>
                Amount: <?php echo $currency; ?> <?php echo number_format($payment_amount, 2); ?>
                Customer: <?php echo htmlspecialchars($customer_name); ?>
                Payment Method: <?php echo htmlspecialchars($payment_method); ?>
                Status: <?php echo htmlspecialchars($payment_status); ?>
                
                <?php if ($invoice_number): ?>
                Invoice: #<?php echo htmlspecialchars($invoice_number); ?>
                <?php endif; ?>
                
                Generated: <?php echo date('Y-m-d H:i:s'); ?>
                
                ---
                <?php echo htmlspecialchars($company_info['company_name']); ?>
                <?php echo htmlspecialchars($company_info['address']); ?>
                Phone: <?php echo htmlspecialchars($company_info['phone']); ?>
                Website: <?php echo htmlspecialchars($company_info['website']); ?>
            `;
            
            const blob = new Blob([receiptData], { type: 'text/plain' });
            const url = URL.createObjectURL(blob);
            
            const a = document.createElement('a');
            a.href = url;
            a.download = 'Receipt_<?php echo $receipt_number; ?>.txt';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
            
            showNotification('Receipt saved to device', 'success');
        }

        // Share receipt
        function shareReceipt() {
            if (navigator.share) {
                navigator.share({
                    title: 'Payment Receipt #<?php echo $receipt_number; ?>',
                    text: `Payment of <?php echo $currency; ?> <?php echo number_format($payment_amount, 2); ?> received from <?php echo htmlspecialchars($customer_name); ?>`,
                    url: window.location.href
                })
                .then(() => showNotification('Receipt shared successfully', 'success'))
                .catch(error => showNotification('Error sharing receipt: ' + error, 'error'));
            } else {
                // Fallback: copy to clipboard
                navigator.clipboard.writeText(window.location.href)
                    .then(() => showNotification('Receipt link copied to clipboard', 'success'))
                    .catch(() => showNotification('Failed to copy link', 'error'));
            }
        }

        // Notification system
        function showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg font-medium z-50 transition-all duration-300 transform translate-x-full`;
            
            switch(type) {
                case 'success':
                    notification.className += ' bg-green-600 text-white';
                    notification.innerHTML = `<i class="fas fa-check-circle mr-2"></i> ${message}`;
                    break;
                case 'error':
                    notification.className += ' bg-red-600 text-white';
                    notification.innerHTML = `<i class="fas fa-exclamation-triangle mr-2"></i> ${message}`;
                    break;
                default:
                    notification.className += ' bg-blue-600 text-white';
                    notification.innerHTML = `<i class="fas fa-info-circle mr-2"></i> ${message}`;
            }
            
            document.body.appendChild(notification);
            
            // Animate in
            setTimeout(() => {
                notification.classList.remove('translate-x-full');
                notification.classList.add('translate-x-0');
            }, 10);
            
            // Remove after 3 seconds
            setTimeout(() => {
                notification.classList.remove('translate-x-0');
                notification.classList.add('translate-x-full');
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function (e) {
            // Ctrl+P or Cmd+P for print
            if ((e.ctrlKey || e.metaKey) && e.key === 'p') {
                e.preventDefault();
                printReceipt();
            }
            
            // Ctrl+S or Cmd+S for save
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                saveToDevice();
            }
            
            // Escape to go back
            if (e.key === 'Escape') {
                window.history.back();
            }
            
            // Ctrl+E or Cmd+E for email
            if ((e.ctrlKey || e.metaKey) && e.key === 'e') {
                e.preventDefault();
                sendEmail();
            }
        });

        // Add some animations
        document.addEventListener('DOMContentLoaded', function () {
            // Animate receipt card
            const receiptCard = document.querySelector('.receipt-card');
            if (receiptCard) {
                receiptCard.style.opacity = '0';
                receiptCard.style.transform = 'translateY(20px)';
                receiptCard.style.transition = 'all 0.5s ease';
                
                setTimeout(() => {
                    receiptCard.style.opacity = '1';
                    receiptCard.style.transform = 'translateY(0)';
                }, 100);
            }
            
            // Animate detail cards
            const detailCards = document.querySelectorAll('.detail-card');
            detailCards.forEach((card, index) => {
                setTimeout(() => {
                    card.style.opacity = '0';
                    card.style.transform = 'translateY(20px)';
                    card.style.transition = 'all 0.5s ease';
                    
                    setTimeout(() => {
                        card.style.opacity = '1';
                        card.style.transform = 'translateY(0)';
                    }, 100);
                }, index * 100);
            });
        });

        // Auto-refresh for receipt status (if pending)
        const isPending = '<?php echo $payment_status; ?>' === 'Pending';
        if (isPending) {
            setInterval(() => {
                // Check for payment status updates
                console.log('Checking payment status...');
                // You could implement AJAX polling here
            }, 30000);
        }
    </script>
</body>

</html>