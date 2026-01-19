<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once '../includes/ar_functions.php';

$user_id = $_SESSION['user_id'];

// Check if invoice ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['error_message'] = "Invalid invoice ID";
    header("Location: index.php");
    exit;
}

$invoice_id = intval($_GET['id']);
$print_mode = isset($_GET['print']);

// Check which table to use
$table_exists = false;
$check_table = $conn->query("SHOW TABLES LIKE 'invoices_ar'");
if ($check_table->num_rows > 0) {
    $table_exists = true;
}

// Fetch invoice details
if ($table_exists) {
    // Fetch from invoices_ar table
    $stmt = $conn->prepare("
        SELECT i.*, c.customer_name, c.email, c.phone, c.address, c.contact_person, 
               u.username as created_by_name
        FROM invoices_ar i
        LEFT JOIN customers c ON i.customer_id = c.id AND c.user_id = i.user_id
        LEFT JOIN users u ON i.created_by = u.id
        WHERE i.id = ? AND i.user_id = ?
    ");
} else {
    // Fetch from invoices table (fallback)
    $stmt = $conn->prepare("
        SELECT i.*, c.customer_name, c.email, c.phone, c.address, c.contact_person
        FROM invoices i
        LEFT JOIN customers c ON i.customer_id = c.id AND c.user_id = i.user_id
        WHERE i.id = ? AND i.user_id = ?
    ");
}

$stmt->bind_param("ii", $invoice_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "Invoice not found or you don't have permission to view it";
    header("Location: index.php");
    exit;
}

$invoice = $result->fetch_assoc();
$stmt->close();

// Fetch invoice items
$items = [];
$items_table_exists = false;
$check_items_table = $conn->query("SHOW TABLES LIKE 'invoice_lines'");
if ($check_items_table->num_rows > 0) {
    $items_table_exists = true;
}

if ($items_table_exists) {
    // Fetch from invoice_lines table
    $stmt = $conn->prepare("
        SELECT * FROM invoice_lines 
        WHERE invoice_id = ? 
        ORDER BY line_number
    ");
    $stmt->bind_param("i", $invoice_id);
    $stmt->execute();
    $items_result = $stmt->get_result();
    while ($row = $items_result->fetch_assoc()) {
        $items[] = $row;
    }
    $stmt->close();
} else {
    // Fetch from invoice_items table (fallback)
    $stmt = $conn->prepare("
        SELECT * FROM invoice_items 
        WHERE invoice_id = ?
    ");
    $stmt->bind_param("i", $invoice_id);
    $stmt->execute();
    $items_result = $stmt->get_result();
    while ($row = $items_result->fetch_assoc()) {
        $items[] = $row;
    }
    $stmt->close();
}

// Fetch payments if any
$payments = [];
$payments_table_exists = false;
$check_payments_table = $conn->query("SHOW TABLES LIKE 'ar_transactions'");
if ($check_payments_table->num_rows > 0) {
    $payments_table_exists = true;
}

if ($payments_table_exists) {
    // Try to fetch from ar_transactions for payments
    $stmt = $conn->prepare("
        SELECT * FROM ar_transactions 
        WHERE invoice_id = ? AND transaction_type IN ('Payment', 'Credit Note')
        ORDER BY transaction_date DESC
    ");
    $stmt->bind_param("i", $invoice_id);
    $stmt->execute();
    $payments_result = $stmt->get_result();
    while ($row = $payments_result->fetch_assoc()) {
        $payments[] = $row;
    }
    $stmt->close();
}

// Calculate totals
$subtotal = floatval($invoice['subtotal'] ?? 0);
$tax_amount = floatval($invoice['tax_amount'] ?? 0);
$discount_amount = floatval($invoice['discount_amount'] ?? 0);
$shipping_amount = floatval($invoice['shipping_amount'] ?? 0);
$total_amount = floatval($invoice['total_amount'] ?? 0);
$amount_paid = floatval($invoice['amount_paid'] ?? 0);
$balance_due = floatval($invoice['balance_due'] ?? 0);

// Get payment history
$payment_history = [];
try {
    $stmt = $conn->prepare("
        SELECT * FROM ar_transactions 
        WHERE invoice_id = ? AND transaction_type = 'Payment'
        ORDER BY transaction_date DESC
    ");
    $stmt->bind_param("i", $invoice_id);
    $stmt->execute();
    $history_result = $stmt->get_result();
    while ($row = $history_result->fetch_assoc()) {
        $payment_history[] = $row;
    }
    $stmt->close();
} catch (Exception $e) {
    // Table might not exist
}

// Get company info
$company_info = [];
try {
    $stmt = $conn->prepare("
        SELECT company_name, address, city, country, phone, email, website, tax_id, logo 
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
        'company_name' => 'Your Company',
        'address' => 'Your Address',
        'city' => 'City',
        'country' => 'Country',
        'phone' => '+265 XXX XXX XXX',
        'email' => 'billing@company.com',
        'website' => 'www.company.com',
        'tax_id' => 'TAX-001'
    ];
}

// Display messages
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

$page_title = "Invoice #" . $invoice['invoice_number'] . " - AccuFlow";

// If in print mode, use simplified layout
if ($print_mode): ?>
    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo htmlspecialchars($page_title); ?></title>
        <style>
            @media print {
                @page {
                    margin: 20px;
                    size: A4;
                }

                body {
                    font-family: Arial, sans-serif;
                    font-size: 12px;
                    line-height: 1.4;
                    color: #000;
                    background: white !important;
                    margin: 0;
                    padding: 0;
                }

                .print-container {
                    width: 100%;
                    max-width: 800px;
                    margin: 0 auto;
                    padding: 20px;
                }

                .print-header {
                    border-bottom: 3px solid #10b981;
                    padding-bottom: 20px;
                    margin-bottom: 30px;
                }

                .print-header h1 {
                    font-size: 28px;
                    font-weight: bold;
                    color: #10b981;
                    margin: 0 0 5px 0;
                }

                .print-header .invoice-number {
                    font-size: 18px;
                    color: #666;
                    margin: 0;
                }

                .company-info,
                .customer-info {
                    margin-bottom: 30px;
                }

                .company-info h3,
                .customer-info h3 {
                    font-size: 16px;
                    font-weight: bold;
                    color: #333;
                    margin: 0 0 10px 0;
                    border-bottom: 1px solid #ddd;
                    padding-bottom: 5px;
                }

                .invoice-details-grid {
                    display: grid;
                    grid-template-columns: repeat(4, 1fr);
                    gap: 15px;
                    margin: 20px 0;
                    padding: 15px;
                    background: #f9f9f9;
                    border-radius: 5px;
                }

                .invoice-details-grid div {
                    text-align: center;
                }

                .invoice-details-grid .label {
                    font-size: 11px;
                    color: #666;
                    display: block;
                    margin-bottom: 5px;
                    text-transform: uppercase;
                }

                .invoice-details-grid .value {
                    font-size: 13px;
                    font-weight: bold;
                    color: #333;
                }

                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin: 20px 0;
                }

                table th {
                    background: #f5f5f5;
                    font-weight: bold;
                    padding: 10px;
                    text-align: left;
                    border: 1px solid #ddd;
                    font-size: 11px;
                    text-transform: uppercase;
                }

                table td {
                    padding: 10px;
                    border: 1px solid #ddd;
                    font-size: 12px;
                }

                .totals-section {
                    width: 300px;
                    margin-left: auto;
                    margin-top: 30px;
                }

                .total-row {
                    display: flex;
                    justify-content: space-between;
                    padding: 8px 0;
                    border-bottom: 1px solid #eee;
                }

                .total-row.grand-total {
                    border-top: 2px solid #333;
                    border-bottom: none;
                    font-weight: bold;
                    font-size: 14px;
                    margin-top: 10px;
                    padding-top: 15px;
                }

                .balance-due {
                    background: #f0f9ff;
                    padding: 15px;
                    border-radius: 5px;
                    margin-top: 20px;
                    border: 1px solid #10b981;
                }

                .status-badge {
                    display: inline-block;
                    padding: 4px 10px;
                    border-radius: 20px;
                    font-size: 10px;
                    font-weight: bold;
                    text-transform: uppercase;
                }

                .status-draft {
                    background: #f3f4f6;
                    color: #6b7280;
                }

                .status-approved {
                    background: #dbeafe;
                    color: #1e40af;
                }

                .status-issued {
                    background: #fef3c7;
                    color: #92400e;
                }

                .status-paid {
                    background: #d1fae5;
                    color: #065f46;
                }

                .status-overdue {
                    background: #fee2e2;
                    color: #991b1b;
                }

                .status-partial {
                    background: #fef3c7;
                    color: #92400e;
                }

                .print-footer {
                    margin-top: 50px;
                    padding-top: 20px;
                    border-top: 1px solid #ddd;
                    font-size: 11px;
                    color: #666;
                    text-align: center;
                }

                .page-break {
                    page-break-before: always;
                }

                .no-print,
                button,
                a {
                    display: none !important;
                }
            }

            /* Screen styles for print preview */
            @media screen {
                body {
                    font-family: Arial, sans-serif;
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
        </style>
    </head>

    <body>
        <div class="print-actions no-print">
            <button onclick="window.print()">
                <i class="fas fa-print"></i> Print Now
            </button>
            <button onclick="window.close()">
                <i class="fas fa-times"></i> Close
            </button>
        </div>

        <div class="print-container">
            <!-- Header -->
            <div class="print-header">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <h1>INVOICE</h1>
                        <p class="invoice-number">#<?php echo htmlspecialchars($invoice['invoice_number']); ?></p>
                    </div>
                    <div>
                        <span class="status-badge status-<?php echo strtolower($invoice['status']); ?>">
                            <?php echo htmlspecialchars($invoice['status']); ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Company & Customer Info -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-bottom: 30px;">
                <!-- From -->
                <div class="company-info">
                    <h3>From</h3>
                    <p style="font-weight: bold; margin: 0 0 5px 0;">
                        <?php echo htmlspecialchars($company_info['company_name']); ?></p>
                    <p style="margin: 0 0 2px 0;"><?php echo htmlspecialchars($company_info['address']); ?></p>
                    <p style="margin: 0 0 2px 0;">
                        <?php echo htmlspecialchars($company_info['city'] . ', ' . $company_info['country']); ?></p>
                    <p style="margin: 0 0 2px 0;">Phone: <?php echo htmlspecialchars($company_info['phone']); ?></p>
                    <p style="margin: 0 0 2px 0;">Email: <?php echo htmlspecialchars($company_info['email']); ?></p>
                    <?php if ($company_info['tax_id']): ?>
                        <p style="margin: 0;">Tax ID: <?php echo htmlspecialchars($company_info['tax_id']); ?></p>
                    <?php endif; ?>
                </div>

                <!-- To -->
                <div class="customer-info">
                    <h3>To</h3>
                    <p style="font-weight: bold; margin: 0 0 5px 0;">
                        <?php echo htmlspecialchars($invoice['customer_name']); ?></p>
                    <?php if ($invoice['address']): ?>
                        <p style="margin: 0 0 2px 0;"><?php echo nl2br(htmlspecialchars($invoice['address'])); ?></p>
                    <?php endif; ?>
                    <?php if ($invoice['phone']): ?>
                        <p style="margin: 0 0 2px 0;">Phone: <?php echo htmlspecialchars($invoice['phone']); ?></p>
                    <?php endif; ?>
                    <?php if ($invoice['email']): ?>
                        <p style="margin: 0 0 2px 0;">Email: <?php echo htmlspecialchars($invoice['email']); ?></p>
                    <?php endif; ?>
                    <?php if ($invoice['contact_person']): ?>
                        <p style="margin: 0;">Contact: <?php echo htmlspecialchars($invoice['contact_person']); ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Invoice Details -->
            <div class="invoice-details-grid">
                <div>
                    <span class="label">Invoice Date</span>
                    <span class="value"><?php echo date('M d, Y', strtotime($invoice['invoice_date'])); ?></span>
                </div>
                <div>
                    <span class="label">Due Date</span>
                    <span class="value"
                        style="color: <?php echo (strtotime($invoice['due_date']) < time() && $balance_due > 0) ? '#ef4444' : '#333'; ?>">
                        <?php echo date('M d, Y', strtotime($invoice['due_date'])); ?>
                    </span>
                </div>
                <div>
                    <span class="label">Payment Terms</span>
                    <span class="value"><?php echo htmlspecialchars($invoice['terms'] ?? 'Net 30 Days'); ?></span>
                </div>
                <div>
                    <span class="label">Currency</span>
                    <span class="value"><?php echo htmlspecialchars($invoice['currency']); ?></span>
                </div>
            </div>

            <!-- Items Table -->
            <table>
                <thead>
                    <tr>
                        <th>Description</th>
                        <th style="text-align: center;">Qty</th>
                        <th style="text-align: right;">Unit Price</th>
                        <th style="text-align: right;">Tax Rate</th>
                        <th style="text-align: right;">Tax Amount</th>
                        <th style="text-align: right;">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 20px;">No items found for this invoice</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td>
                                    <div><?php echo htmlspecialchars($item['description']); ?></div>
                                    <?php if (isset($item['item_code'])): ?>
                                        <div style="font-size: 11px; color: #666;"><?php echo htmlspecialchars($item['item_code']); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;"><?php echo number_format($item['quantity'] ?? 1, 2); ?></td>
                                <td style="text-align: right;"><?php echo $invoice['currency']; ?>
                                    <?php echo number_format($item['unit_price'] ?? 0, 2); ?></td>
                                <td style="text-align: right;"><?php echo number_format($item['tax_rate'] ?? 0, 2); ?>%</td>
                                <td style="text-align: right;"><?php echo $invoice['currency']; ?>
                                    <?php echo number_format($item['tax_amount'] ?? 0, 2); ?></td>
                                <td style="text-align: right; font-weight: bold;">
                                    <?php echo $invoice['currency']; ?>             <?php echo number_format($item['line_total'] ?? 0, 2); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- Totals -->
            <div class="totals-section">
                <div class="total-row">
                    <span>Subtotal:</span>
                    <span><?php echo $invoice['currency']; ?>     <?php echo number_format($subtotal, 2); ?></span>
                </div>

                <?php if ($discount_amount > 0): ?>
                    <div class="total-row">
                        <span>Discount:</span>
                        <span style="color: #10b981;">- <?php echo $invoice['currency']; ?>
                            <?php echo number_format($discount_amount, 2); ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($shipping_amount > 0): ?>
                    <div class="total-row">
                        <span>Shipping:</span>
                        <span>+ <?php echo $invoice['currency']; ?>         <?php echo number_format($shipping_amount, 2); ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($tax_amount > 0): ?>
                    <div class="total-row">
                        <span>Tax:</span>
                        <span>+ <?php echo $invoice['currency']; ?>         <?php echo number_format($tax_amount, 2); ?></span>
                    </div>
                <?php endif; ?>

                <div class="total-row grand-total">
                    <span>TOTAL AMOUNT:</span>
                    <span><?php echo $invoice['currency']; ?>     <?php echo number_format($total_amount, 2); ?></span>
                </div>

                <div class="total-row">
                    <span>Amount Paid:</span>
                    <span style="color: #10b981;"><?php echo $invoice['currency']; ?>
                        <?php echo number_format($amount_paid, 2); ?></span>
                </div>

                <div class="balance-due">
                    <div style="display: flex; justify-content: space-between; font-weight: bold; font-size: 16px;">
                        <span>BALANCE DUE:</span>
                        <span style="color: <?php echo $balance_due > 0 ? '#ef4444' : '#10b981'; ?>">
                            <?php echo $invoice['currency']; ?>     <?php echo number_format($balance_due, 2); ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Notes and Terms -->
            <?php if ($invoice['notes'] || $invoice['terms']): ?>
                <div style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #eee;">
                    <?php if ($invoice['notes']): ?>
                        <div style="margin-bottom: 20px;">
                            <h4 style="font-size: 14px; font-weight: bold; margin: 0 0 10px 0; color: #333;">Notes</h4>
                            <p style="font-size: 12px; color: #666; margin: 0;">
                                <?php echo nl2br(htmlspecialchars($invoice['notes'])); ?></p>
                        </div>
                    <?php endif; ?>

                    <?php if ($invoice['terms']): ?>
                        <div>
                            <h4 style="font-size: 14px; font-weight: bold; margin: 0 0 10px 0; color: #333;">Terms & Conditions</h4>
                            <p style="font-size: 12px; color: #666; margin: 0;">
                                <?php echo nl2br(htmlspecialchars($invoice['terms'])); ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Payment Information -->
            <div style="margin-top: 40px; padding: 20px; background: #f9f9f9; border-radius: 5px;">
                <h4 style="font-size: 14px; font-weight: bold; margin: 0 0 15px 0; color: #333;">Payment Information</h4>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div>
                        <p style="font-size: 12px; margin: 0 0 5px 0; color: #666;">Payment Method:</p>
                        <p style="font-size: 13px; font-weight: bold; margin: 0;">
                            <?php echo htmlspecialchars($invoice['payment_method'] ?? 'Bank Transfer'); ?></p>
                    </div>
                    <div>
                        <p style="font-size: 12px; margin: 0 0 5px 0; color: #666;">Account Details:</p>
                        <p style="font-size: 13px; margin: 0 0 2px 0;">Bank: Your Bank Name</p>
                        <p style="font-size: 13px; margin: 0 0 2px 0;">Account: 1234567890</p>
                        <p style="font-size: 13px; margin: 0;">Branch: 12345</p>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="print-footer">
                <p>Invoice #<?php echo htmlspecialchars($invoice['invoice_number']); ?> - Generated on
                    <?php echo date('M d, Y H:i'); ?></p>
                <p>This is a computer-generated document. No signature is required.</p>
                <p style="margin-top: 10px; color: #999;">Page 1 of 1</p>
            </div>
        </div>

        <script>
            // Auto-print when in print mode
            window.addEventListener('load', function () {
                if (window.location.search.includes('print=true')) {
                    setTimeout(function () {
                        window.print();
                    }, 1000);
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

        /* Background Pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='150' height='150' viewBox='0 0 150 150' xmlns='http://www.w3.org/2000/svg' opacity='0.03'%3E%3Cpath d='M75 20 L130 75 L75 130 L20 75 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 150px;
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

        .invoice-container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-draft {
            background: linear-gradient(135deg, #f3f4f6, #e5e7eb);
            color: #6b7280;
            box-shadow: 0 4px 12px rgba(107, 114, 128, 0.1);
        }

        .status-approved {
            background: linear-gradient(135deg, #dbeafe, #93c5fd);
            color: #1e40af;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.2);
        }

        .status-issued {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: #92400e;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.2);
        }

        .status-paid {
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            color: #065f46;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.2);
        }

        .status-overdue {
            background: linear-gradient(135deg, #fee2e2, #fca5a5);
            color: #991b1b;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.2);
        }

        .status-partial {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: #92400e;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.2);
        }

        .invoice-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.3);
            overflow: hidden;
            position: relative;
        }

        .invoice-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 150px;
            height: 150px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.05), transparent);
            border-radius: 0 20px 0 0;
        }

        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border-top: 4px solid transparent;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
        }

        .payment-progress {
            height: 8px;
            background-color: #e5e7eb;
            border-radius: 4px;
            overflow: hidden;
        }

        .payment-progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #10b981, #3b82f6);
            border-radius: 4px;
            transition: width 0.3s ease;
        }

        .action-button {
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

        .action-button:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .table-row-hover:hover {
            background: linear-gradient(90deg, rgba(16, 185, 129, 0.05), transparent);
        }

        .invoice-header {
            background: linear-gradient(135deg, #10b981, #3b82f6);
            color: white;
            padding: 25px 30px;
            border-radius: 20px 20px 0 0;
        }

        .company-logo {
            width: 80px;
            height: 80px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            color: #10b981;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .timeline-item {
            position: relative;
            padding-left: 30px;
            padding-bottom: 25px;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 5px;
            width: 15px;
            height: 15px;
            border-radius: 50%;
            background: #10b981;
            border: 3px solid white;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
        }

        .timeline-item::after {
            content: '';
            position: absolute;
            left: 7px;
            top: 20px;
            bottom: 0;
            width: 1px;
            background: linear-gradient(to bottom, #10b981, transparent);
        }

        .timeline-item:last-child::after {
            display: none;
        }

        @media (max-width: 768px) {
            .invoice-header {
                padding: 20px;
                text-align: center;
            }

            .company-logo {
                margin: 0 auto 15px;
            }
        }

        @media print {
            .no-print {
                display: none !important;
            }

            body {
                background: white !important;
            }

            .invoice-card {
                box-shadow: none;
                border: none;
                border-radius: 0;
            }
        }
    </style>
</head>

<body class="py-8">

    <!-- Floating Background Icons -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-file-invoice-dollar" style="top: 10%; left: 5%;"></i>
        <i class="floating-icon fas fa-hand-holding-usd" style="top: 20%; right: 8%;"></i>
        <i class="floating-icon fas fa-receipt" style="bottom: 25%; left: 7%;"></i>
        <i class="floating-icon fas fa-chart-line" style="bottom: 15%; right: 10%;"></i>
    </div>

    <div class="container mx-auto px-4 invoice-container">

        <!-- Header with Actions -->
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-8 no-print">
            <div class="mb-4 md:mb-0">
                <div class="flex items-center space-x-4">
                    <a href="index.php" class="text-gray-600 hover:text-gray-800 transition-colors">
                        <i class="fas fa-arrow-left text-xl"></i>
                    </a>
                    <div>
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">
                            Invoice #<?php echo htmlspecialchars($invoice['invoice_number']); ?>
                        </h1>
                        <div class="flex items-center space-x-4 text-sm text-gray-600">
                            <span class="flex items-center">
                                <i class="far fa-calendar mr-2"></i>
                                <?php echo date('M d, Y', strtotime($invoice['invoice_date'])); ?>
                            </span>
                            <span class="text-gray-400">•</span>
                            <span class="flex items-center">
                                <i class="fas fa-user mr-2"></i>
                                <?php echo htmlspecialchars($invoice['customer_name']); ?>
                            </span>
                            <span class="text-gray-400">•</span>
                            <span class="status-badge status-<?php echo strtolower($invoice['status']); ?>">
                                <?php echo htmlspecialchars($invoice['status']); ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                <?php if ($invoice['status'] == 'Draft'): ?>
                    <a href="edit_invoice.php?id=<?php echo $invoice_id; ?>"
                        class="action-button bg-gradient-to-r from-blue-500 to-blue-600 text-white">
                        <i class="fas fa-edit"></i> Edit Invoice
                    </a>
                <?php endif; ?>

                <a href="?id=<?php echo $invoice_id; ?>&print=true" target="_blank"
                    class="action-button bg-gradient-to-r from-gray-600 to-gray-700 text-white">
                    <i class="fas fa-print"></i> Print
                </a>

                <button onclick="downloadPDF()"
                    class="action-button bg-gradient-to-r from-purple-500 to-purple-600 text-white">
                    <i class="fas fa-file-pdf"></i> Download PDF
                </button>

                <?php if ($invoice['status'] != 'Draft' && $balance_due > 0): ?>
                    <a href="../payments/record_payment.php?invoice_id=<?php echo $invoice_id; ?>"
                        class="action-button bg-gradient-to-r from-green-500 to-green-600 text-white">
                        <i class="fas fa-money-bill-wave"></i> Receive Payment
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

        <!-- Invoice Summary Cards -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8 no-print">
            <!-- Total Amount -->
            <div class="stat-card">
                <div class="text-center">
                    <p class="text-sm text-gray-500 mb-1 uppercase tracking-wider">Total Amount</p>
                    <h3 class="text-3xl font-bold text-gray-800 mt-2">
                        <?php echo $invoice['currency']; ?> <?php echo number_format($total_amount, 2); ?>
                    </h3>
                    <div class="mt-4">
                        <div class="text-xs text-gray-500">Invoice Value</div>
                    </div>
                </div>
            </div>

            <!-- Amount Paid -->
            <div class="stat-card">
                <div class="text-center">
                    <p class="text-sm text-gray-500 mb-1 uppercase tracking-wider">Amount Paid</p>
                    <h3 class="text-3xl font-bold text-green-600 mt-2">
                        <?php echo $invoice['currency']; ?> <?php echo number_format($amount_paid, 2); ?>
                    </h3>
                    <div class="mt-4">
                        <div class="text-xs text-green-500">Received</div>
                    </div>
                </div>
            </div>

            <!-- Balance Due -->
            <div class="stat-card">
                <div class="text-center">
                    <p class="text-sm text-gray-500 mb-1 uppercase tracking-wider">Balance Due</p>
                    <h3
                        class="text-3xl font-bold <?php echo $balance_due > 0 ? 'text-red-600' : 'text-green-600'; ?> mt-2">
                        <?php echo $invoice['currency']; ?> <?php echo number_format($balance_due, 2); ?>
                    </h3>
                    <div class="mt-4">
                        <div class="text-xs <?php echo $balance_due > 0 ? 'text-red-500' : 'text-green-500'; ?>">
                            <?php echo $balance_due > 0 ? 'Outstanding' : 'Fully Paid'; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment Progress -->
            <div class="stat-card">
                <div class="text-center">
                    <p class="text-sm text-gray-500 mb-1 uppercase tracking-wider">Payment Progress</p>
                    <div class="mt-6">
                        <?php
                        $progress = $total_amount > 0 ? ($amount_paid / $total_amount) * 100 : 0;
                        ?>
                        <div class="payment-progress">
                            <div class="payment-progress-bar" style="width: <?php echo min($progress, 100); ?>%"></div>
                        </div>
                        <div class="mt-3">
                            <span
                                class="text-2xl font-bold text-gray-800"><?php echo number_format($progress, 1); ?>%</span>
                            <div class="text-xs text-gray-500 mt-1">Collection Rate</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Invoice Preview -->
        <div class="invoice-card mb-8">
            <!-- Invoice Header -->
            <div class="invoice-header">
                <div class="flex flex-col md:flex-row md:items-center justify-between">
                    <div class="flex items-center space-x-6 mb-6 md:mb-0">
                        <div class="company-logo">
                            <i class="fas fa-building"></i>
                        </div>
                        <div>
                            <h1 class="text-3xl font-bold mb-1">INVOICE</h1>
                            <p class="text-white/80">#<?php echo htmlspecialchars($invoice['invoice_number']); ?></p>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="inline-flex items-center px-4 py-2 bg-white/10 backdrop-blur-sm rounded-lg">
                            <span class="font-bold text-lg"><?php echo htmlspecialchars($invoice['status']); ?></span>
                        </div>
                        <p class="text-white/80 mt-2">
                            Created: <?php echo date('M d, Y', strtotime($invoice['created_at'] ?? date('Y-m-d'))); ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- From/To -->
            <div class="p-8">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-10">
                    <!-- From -->
                    <div>
                        <div class="flex items-center mb-4">
                            <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                <i class="fas fa-building text-blue-600"></i>
                            </div>
                            <h3 class="text-lg font-bold text-gray-800">From</h3>
                        </div>
                        <div class="bg-gray-50 p-5 rounded-xl border border-gray-200">
                            <p class="font-semibold text-gray-800 text-lg mb-2">
                                <?php echo htmlspecialchars($company_info['company_name']); ?></p>
                            <p class="text-gray-600 mb-1"><?php echo htmlspecialchars($company_info['address']); ?></p>
                            <p class="text-gray-600 mb-1">
                                <?php echo htmlspecialchars($company_info['city'] . ', ' . $company_info['country']); ?>
                            </p>
                            <div class="flex items-center text-gray-600 mt-3">
                                <i class="fas fa-phone mr-2"></i>
                                <span><?php echo htmlspecialchars($company_info['phone']); ?></span>
                            </div>
                            <div class="flex items-center text-gray-600 mt-1">
                                <i class="fas fa-envelope mr-2"></i>
                                <span><?php echo htmlspecialchars($company_info['email']); ?></span>
                            </div>
                            <?php if ($company_info['tax_id']): ?>
                                <div class="flex items-center text-gray-600 mt-1">
                                    <i class="fas fa-id-card mr-2"></i>
                                    <span>Tax ID: <?php echo htmlspecialchars($company_info['tax_id']); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- To -->
                    <div>
                        <div class="flex items-center mb-4">
                            <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                                <i class="fas fa-user-tie text-green-600"></i>
                            </div>
                            <h3 class="text-lg font-bold text-gray-800">To</h3>
                        </div>
                        <div class="bg-gray-50 p-5 rounded-xl border border-gray-200">
                            <p class="font-semibold text-gray-800 text-lg mb-2">
                                <?php echo htmlspecialchars($invoice['customer_name']); ?></p>
                            <?php if ($invoice['address']): ?>
                                <p class="text-gray-600 mb-1"><?php echo nl2br(htmlspecialchars($invoice['address'])); ?>
                                </p>
                            <?php endif; ?>
                            <div class="flex items-center text-gray-600 mt-3">
                                <i class="fas fa-phone mr-2"></i>
                                <span><?php echo htmlspecialchars($invoice['phone'] ?? 'Not provided'); ?></span>
                            </div>
                            <div class="flex items-center text-gray-600 mt-1">
                                <i class="fas fa-envelope mr-2"></i>
                                <span><?php echo htmlspecialchars($invoice['email'] ?? 'Not provided'); ?></span>
                            </div>
                            <?php if ($invoice['contact_person']): ?>
                                <div class="flex items-center text-gray-600 mt-1">
                                    <i class="fas fa-user mr-2"></i>
                                    <span>Contact: <?php echo htmlspecialchars($invoice['contact_person']); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Invoice Details -->
                <div class="mb-10">
                    <h3 class="text-lg font-bold text-gray-800 mb-4">Invoice Details</h3>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div class="bg-gradient-to-r from-blue-50 to-blue-100 p-4 rounded-xl">
                            <p class="text-sm text-gray-600 mb-1">Invoice Date</p>
                            <p class="font-semibold text-gray-800">
                                <?php echo date('M d, Y', strtotime($invoice['invoice_date'])); ?></p>
                        </div>
                        <div
                            class="bg-gradient-to-r <?php echo (strtotime($invoice['due_date']) < time() && $balance_due > 0) ? 'from-red-50 to-red-100' : 'from-green-50 to-green-100'; ?> p-4 rounded-xl">
                            <p class="text-sm text-gray-600 mb-1">Due Date</p>
                            <p
                                class="font-semibold <?php echo (strtotime($invoice['due_date']) < time() && $balance_due > 0) ? 'text-red-600' : 'text-gray-800'; ?>">
                                <?php echo date('M d, Y', strtotime($invoice['due_date'])); ?>
                            </p>
                            <?php if (strtotime($invoice['due_date']) < time() && $balance_due > 0): ?>
                                <p class="text-xs text-red-500 mt-1">Overdue</p>
                            <?php endif; ?>
                        </div>
                        <div class="bg-gradient-to-r from-purple-50 to-purple-100 p-4 rounded-xl">
                            <p class="text-sm text-gray-600 mb-1">Payment Terms</p>
                            <p class="font-semibold text-gray-800">
                                <?php echo htmlspecialchars($invoice['terms'] ?? 'Net 30 Days'); ?></p>
                        </div>
                        <div class="bg-gradient-to-r from-yellow-50 to-yellow-100 p-4 rounded-xl">
                            <p class="text-sm text-gray-600 mb-1">Currency</p>
                            <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($invoice['currency']); ?>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Items Table -->
                <div class="mb-10">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-bold text-gray-800">Invoice Items</h3>
                        <span class="text-sm text-gray-500"><?php echo count($items); ?> items</span>
                    </div>
                    <div class="overflow-x-auto rounded-xl border border-gray-200">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th class="py-4 px-6 text-left text-gray-700 font-semibold">Description</th>
                                    <th class="py-4 px-6 text-center text-gray-700 font-semibold">Qty</th>
                                    <th class="py-4 px-6 text-right text-gray-700 font-semibold">Unit Price</th>
                                    <th class="py-4 px-6 text-right text-gray-700 font-semibold">Tax Rate</th>
                                    <th class="py-4 px-6 text-right text-gray-700 font-semibold">Tax Amount</th>
                                    <th class="py-4 px-6 text-right text-gray-700 font-semibold">Line Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($items)): ?>
                                    <tr>
                                        <td colspan="6" class="py-12 text-center text-gray-500">
                                            <i class="fas fa-receipt text-3xl mb-3 block"></i>
                                            No items found for this invoice
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($items as $index => $item): ?>
                                        <tr class="border-b border-gray-100 table-row-hover">
                                            <td class="py-4 px-6">
                                                <div class="font-medium text-gray-800">
                                                    <?php echo htmlspecialchars($item['description']); ?></div>
                                                <?php if (isset($item['item_code'])): ?>
                                                    <div class="text-sm text-gray-500 mt-1">
                                                        <?php echo htmlspecialchars($item['item_code']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-4 px-6 text-center">
                                                <?php echo number_format($item['quantity'] ?? 1, 2); ?></td>
                                            <td class="py-4 px-6 text-right font-medium"><?php echo $invoice['currency']; ?>
                                                <?php echo number_format($item['unit_price'] ?? 0, 2); ?></td>
                                            <td class="py-4 px-6 text-right">
                                                <?php echo number_format($item['tax_rate'] ?? 0, 2); ?>%</td>
                                            <td class="py-4 px-6 text-right"><?php echo $invoice['currency']; ?>
                                                <?php echo number_format($item['tax_amount'] ?? 0, 2); ?></td>
                                            <td class="py-4 px-6 text-right font-bold text-gray-800">
                                                <?php echo $invoice['currency']; ?>
                                                <?php echo number_format($item['line_total'] ?? 0, 2); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Totals -->
                <div class="border-t-2 pt-8">
                    <div class="max-w-md ml-auto">
                        <div class="space-y-4">
                            <div class="flex justify-between text-lg">
                                <span class="text-gray-600">Subtotal</span>
                                <span class="font-semibold"><?php echo $invoice['currency']; ?>
                                    <?php echo number_format($subtotal, 2); ?></span>
                            </div>

                            <?php if ($discount_amount > 0): ?>
                                <div class="flex justify-between text-lg">
                                    <span class="text-gray-600">Discount</span>
                                    <span class="font-semibold text-green-600">- <?php echo $invoice['currency']; ?>
                                        <?php echo number_format($discount_amount, 2); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($shipping_amount > 0): ?>
                                <div class="flex justify-between text-lg">
                                    <span class="text-gray-600">Shipping</span>
                                    <span class="font-semibold">+ <?php echo $invoice['currency']; ?>
                                        <?php echo number_format($shipping_amount, 2); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($tax_amount > 0): ?>
                                <div class="flex justify-between text-lg">
                                    <span class="text-gray-600">Tax Amount</span>
                                    <span class="font-semibold">+ <?php echo $invoice['currency']; ?>
                                        <?php echo number_format($tax_amount, 2); ?></span>
                                </div>
                            <?php endif; ?>

                            <div class="flex justify-between text-2xl font-bold pt-4 border-t-2">
                                <span class="text-gray-800">Total Amount</span>
                                <span class="text-gray-800"><?php echo $invoice['currency']; ?>
                                    <?php echo number_format($total_amount, 2); ?></span>
                            </div>

                            <div
                                class="flex justify-between text-xl font-semibold pt-2 <?php echo $amount_paid > 0 ? 'text-green-600' : 'text-gray-600'; ?>">
                                <span>Amount Paid</span>
                                <span><?php echo $invoice['currency']; ?>
                                    <?php echo number_format($amount_paid, 2); ?></span>
                            </div>

                            <div
                                class="flex justify-between text-2xl font-bold pt-2 border-t <?php echo $balance_due > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                                <span>Balance Due</span>
                                <span><?php echo $invoice['currency']; ?>
                                    <?php echo number_format($balance_due, 2); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Notes and Terms -->
                <?php if ($invoice['notes'] || $invoice['terms']): ?>
                    <div class="mt-12 pt-8 border-t">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                            <?php if ($invoice['notes']): ?>
                                <div>
                                    <div class="flex items-center mb-4">
                                        <div class="w-8 h-8 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                            <i class="fas fa-sticky-note text-blue-600"></i>
                                        </div>
                                        <h4 class="font-bold text-gray-800">Notes</h4>
                                    </div>
                                    <div class="text-gray-700 bg-blue-50 p-5 rounded-xl">
                                        <?php echo nl2br(htmlspecialchars($invoice['notes'])); ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if ($invoice['terms']): ?>
                                <div>
                                    <div class="flex items-center mb-4">
                                        <div class="w-8 h-8 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                                            <i class="fas fa-file-contract text-green-600"></i>
                                        </div>
                                        <h4 class="font-bold text-gray-800">Terms & Conditions</h4>
                                    </div>
                                    <div class="text-gray-700 bg-green-50 p-5 rounded-xl">
                                        <?php echo nl2br(htmlspecialchars($invoice['terms'])); ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Payment Information -->
                <div class="mt-12 pt-8 border-t">
                    <div class="flex items-center mb-6">
                        <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center mr-3">
                            <i class="fas fa-credit-card text-purple-600"></i>
                        </div>
                        <h4 class="text-lg font-bold text-gray-800">Payment Information</h4>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <div>
                            <h5 class="font-semibold text-gray-700 mb-3">Payment Method</h5>
                            <div class="bg-gradient-to-r from-purple-50 to-purple-100 p-5 rounded-xl">
                                <p class="font-medium text-gray-800 text-lg">
                                    <?php echo htmlspecialchars($invoice['payment_method'] ?? 'Bank Transfer'); ?></p>
                                <p class="text-sm text-gray-600 mt-2">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    Payments can be made via bank transfer or mobile money
                                </p>
                            </div>
                        </div>
                        <div>
                            <h5 class="font-semibold text-gray-700 mb-3">Account Details</h5>
                            <div class="bg-gradient-to-r from-gray-50 to-gray-100 p-5 rounded-xl">
                                <div class="space-y-2">
                                    <p class="text-sm text-gray-600">Bank: <span class="font-medium text-gray-800">Your
                                            Bank Name</span></p>
                                    <p class="text-sm text-gray-600">Account Name: <span
                                            class="font-medium text-gray-800"><?php echo htmlspecialchars($company_info['company_name']); ?></span>
                                    </p>
                                    <p class="text-sm text-gray-600">Account Number: <span
                                            class="font-medium text-gray-800">1234567890</span></p>
                                    <p class="text-sm text-gray-600">Branch Code: <span
                                            class="font-medium text-gray-800">12345</span></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Payment History -->
        <?php if (!empty($payment_history) && $invoice['status'] != 'Draft'): ?>
            <div class="invoice-card mb-8 no-print">
                <div class="p-8">
                    <h3 class="text-xl font-bold text-gray-800 mb-6">Payment History</h3>
                    <div class="overflow-x-auto rounded-xl border border-gray-200">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th class="py-3 px-6 text-gray-700 font-semibold">Date</th>
                                    <th class="py-3 px-6 text-gray-700 font-semibold">Payment Method</th>
                                    <th class="py-3 px-6 text-gray-700 font-semibold">Reference</th>
                                    <th class="py-3 px-6 text-gray-700 font-semibold text-right">Amount</th>
                                    <th class="py-3 px-6 text-gray-700 font-semibold">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payment_history as $payment): ?>
                                    <tr class="border-b border-gray-100 hover:bg-gray-50">
                                        <td class="py-3 px-6">
                                            <?php echo date('M d, Y', strtotime($payment['transaction_date'])); ?></td>
                                        <td class="py-3 px-6">
                                            <?php echo htmlspecialchars($payment['payment_method'] ?? 'N/A'); ?></td>
                                        <td class="py-3 px-6"><?php echo htmlspecialchars($payment['reference'] ?? 'N/A'); ?>
                                        </td>
                                        <td class="py-3 px-6 text-right font-semibold text-green-600">
                                            <?php echo $invoice['currency']; ?>
                                            <?php echo number_format($payment['amount'] ?? 0, 2); ?>
                                        </td>
                                        <td class="py-3 px-6">
                                            <span class="status-badge status-paid">Paid</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Timeline -->
        <?php if ($invoice['status'] != 'Draft'): ?>
            <div class="invoice-card no-print">
                <div class="p-8">
                    <h3 class="text-xl font-bold text-gray-800 mb-6">Invoice Timeline</h3>
                    <div class="space-y-4">
                        <?php
                        $timeline_events = [
                            [
                                'date' => $invoice['created_at'] ?? date('Y-m-d H:i:s'),
                                'title' => 'Invoice Created',
                                'description' => 'Invoice was created in the system',
                                'icon' => 'fa-file-invoice',
                                'color' => 'blue'
                            ]
                        ];

                        if ($invoice['status'] == 'Approved') {
                            $timeline_events[] = [
                                'date' => $invoice['approved_date'] ?? $invoice['created_at'],
                                'title' => 'Invoice Approved',
                                'description' => 'Invoice was approved for processing',
                                'icon' => 'fa-check-circle',
                                'color' => 'green'
                            ];
                        }

                        if ($invoice['status'] == 'Issued') {
                            $timeline_events[] = [
                                'date' => $invoice['issued_date'] ?? $invoice['created_at'],
                                'title' => 'Invoice Issued',
                                'description' => 'Invoice was sent to customer',
                                'icon' => 'fa-paper-plane',
                                'color' => 'purple'
                            ];
                        }

                        if ($amount_paid > 0) {
                            $timeline_events[] = [
                                'date' => $payment_history[0]['transaction_date'] ?? date('Y-m-d H:i:s'),
                                'title' => 'Payment Received',
                                'description' => 'Payment of ' . $invoice['currency'] . ' ' . number_format($amount_paid, 2) . ' received',
                                'icon' => 'fa-money-bill-wave',
                                'color' => 'green'
                            ];
                        }

                        // Sort by date
                        usort($timeline_events, function ($a, $b) {
                            return strtotime($a['date']) - strtotime($b['date']);
                        });

                        foreach ($timeline_events as $event):
                            ?>
                            <div class="timeline-item">
                                <div class="flex items-start">
                                    <div class="flex-shrink-0">
                                        <div
                                            class="w-10 h-10 rounded-full bg-<?php echo $event['color']; ?>-100 flex items-center justify-center">
                                            <i
                                                class="fas <?php echo $event['icon']; ?> text-<?php echo $event['color']; ?>-600"></i>
                                        </div>
                                    </div>
                                    <div class="ml-4 flex-1">
                                        <div class="flex justify-between items-center">
                                            <h4 class="font-semibold text-gray-800"><?php echo $event['title']; ?></h4>
                                            <span class="text-sm text-gray-500">
                                                <?php echo date('M d, Y H:i', strtotime($event['date'])); ?>
                                            </span>
                                        </div>
                                        <p class="text-gray-600 mt-1"><?php echo $event['description']; ?></p>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- JavaScript -->
    <script>
        function downloadPDF() {
            // Show loading
            const button = event.target;
            const originalHTML = button.innerHTML;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating PDF...';
            button.disabled = true;

            // Create a new window for PDF generation
            const printWindow = window.open('?id=<?php echo $invoice_id; ?>&print=true', '_blank');

            // Restore button after a delay
            setTimeout(() => {
                button.innerHTML = originalHTML;
                button.disabled = false;

                // Show success message
                const notification = document.createElement('div');
                notification.className = 'fixed top-4 right-4 px-6 py-3 bg-green-600 text-white rounded-lg shadow-lg font-medium z-50';
                notification.innerHTML = '<i class="fas fa-check-circle mr-2"></i> PDF ready for printing';
                document.body.appendChild(notification);

                setTimeout(() => {
                    notification.remove();
                }, 3000);
            }, 1000);
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function (e) {
            // Ctrl+P or Cmd+P for print
            if ((e.ctrlKey || e.metaKey) && e.key === 'p') {
                e.preventDefault();
                window.open('?id=<?php echo $invoice_id; ?>&print=true', '_blank');
            }

            // Escape to go back
            if (e.key === 'Escape') {
                window.history.back();
            }

            // Ctrl+D or Cmd+D for download PDF
            if ((e.ctrlKey || e.metaKey) && e.key === 'd') {
                e.preventDefault();
                downloadPDF();
            }
        });

        // Update page title with payment status
        document.title = "Invoice #<?php echo htmlspecialchars($invoice['invoice_number']); ?> - " +
            "<?php echo $balance_due > 0 ? 'Due: ' . $invoice['currency'] . ' ' . number_format($balance_due, 2) : 'Paid'; ?>";

        // Auto-refresh for payment status (every 30 seconds if balance due)
        if (<?php echo $balance_due > 0 ? 'true' : 'false'; ?>) {
            setInterval(function () {
                fetch(`check_invoice_status.php?id=<?php echo $invoice_id; ?>`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.updated) {
                            // Show refresh notification
                            const notification = document.createElement('div');
                            notification.className = 'fixed top-4 right-4 px-6 py-3 bg-blue-600 text-white rounded-lg shadow-lg font-medium z-50';
                            notification.innerHTML = '<i class="fas fa-sync-alt mr-2"></i> Invoice updated. <a href="javascript:location.reload()" class="underline ml-2">Refresh</a>';
                            document.body.appendChild(notification);

                            setTimeout(() => {
                                notification.remove();
                            }, 5000);
                        }
                    })
                    .catch(error => console.error('Error checking status:', error));
            }, 30000);
        }

        // Add animation on load
        document.addEventListener('DOMContentLoaded', function () {
            // Animate stat cards
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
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

            // Add hover effect to action buttons
            const actionButtons = document.querySelectorAll('.action-button');
            actionButtons.forEach(button => {
                button.addEventListener('mouseenter', function () {
                    this.style.transform = 'translateY(-3px) scale(1.02)';
                });

                button.addEventListener('mouseleave', function () {
                    this.style.transform = 'translateY(0) scale(1)';
                });
            });
        });
    </script>
</body>

</html>