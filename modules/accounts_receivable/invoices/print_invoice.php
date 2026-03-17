<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../../includes/db_connect.php';
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../../../includes/PdfGenerator.php';

// Check permission
requirePermission(['Super Admin', 'Admin', 'Accountant', 'Sales', 'Manager']);

$user_id = $_SESSION['user_id'];

// Check if invoice ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die('Invalid invoice ID');
}

$invoice_id = intval($_GET['id']);
$download = isset($_GET['download']) && $_GET['download'] == 1;

// Fetch invoice details with customer info
$stmt = $conn->prepare("
    SELECT i.*, c.customer_name, c.email, c.phone, c.address, c.contact_person
    FROM invoices i
    LEFT JOIN customers c ON i.customer_id = c.id
    WHERE i.id = ? AND i.user_id = ?
");
$stmt->bind_param("ii", $invoice_id, $user_id);
$stmt->execute();
$invoice = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$invoice) {
    die('Invoice not found');
}

// Fetch invoice items
$items = [];
$stmt = $conn->prepare("
    SELECT ii.*, coa.account_code, coa.account_name
    FROM invoice_items ii
    LEFT JOIN chart_of_accounts coa ON ii.account_id = coa.id
    WHERE ii.invoice_id = ?
    ORDER BY ii.id
");
$stmt->bind_param("i", $invoice_id);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get company info
$company = getCompanyInfo($user_id);

// If download requested, generate PDF
if ($download) {
    $pdf = new MwamboPdf($conn);
    $pdf_path = $pdf->generateInvoice($invoice_id);
    
    if ($pdf_path && file_exists($pdf_path)) {
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="Invoice_' . $invoice['invoice_number'] . '.pdf"');
        header('Content-Length: ' . filesize($pdf_path));
        readfile($pdf_path);
        unlink($pdf_path); // Clean up temp file
        exit;
    } else {
        die('Error generating PDF');
    }
}

// Otherwise show printable HTML
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice #<?php echo e($invoice['invoice_number']); ?> - Mwambo Accounts</title>
    <style>
        /* Print styles */
        @media print {
            @page {
                size: A4;
                margin: 1.5cm;
            }
            
            body {
                font-family: 'Helvetica', 'Arial', sans-serif;
                line-height: 1.4;
                color: #333;
                background: white;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            
            .no-print {
                display: none !important;
            }
            
            .status-stamp {
                position: absolute;
                top: 100px;
                right: 50px;
                font-size: 48px;
                font-weight: bold;
                opacity: 0.1;
                transform: rotate(-30deg);
                z-index: 1000;
            }
            
            .status-stamp.paid {
                color: #10b981;
                border: 5px solid #10b981;
                padding: 20px 40px;
            }
            
            .status-stamp.overdue {
                color: #ef4444;
                border: 5px solid #ef4444;
                padding: 20px 40px;
            }
            
            table {
                width: 100%;
                border-collapse: collapse;
                margin: 20px 0;
            }
            
            th {
                background-color: #0f1c32 !important;
                color: white !important;
                padding: 12px;
                text-align: left;
                font-size: 12px;
            }
            
            td {
                padding: 10px 12px;
                border-bottom: 1px solid #e5e7eb;
            }
            
            tr:nth-child(even) {
                background-color: #f9fafb;
            }
            
            .totals {
                margin-top: 30px;
                width: 100%;
            }
            
            .totals td {
                border: none;
                padding: 5px 0;
            }
            
            .totals .grand-total {
                font-size: 18px;
                font-weight: bold;
                border-top: 2px solid #333;
                padding-top: 10px;
            }
            
            .footer {
                margin-top: 50px;
                padding-top: 20px;
                border-top: 1px solid #e5e7eb;
                text-align: center;
                font-size: 11px;
                color: #666;
            }
        }
        
        /* Screen styles */
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            line-height: 1.4;
            color: #333;
            background: #f3f4f6;
            margin: 0;
            padding: 20px;
        }
        
        .invoice-container {
            max-width: 900px;
            margin: 0 auto;
            background: white;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            padding: 40px;
            position: relative;
        }
        
        .no-print {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .no-print button {
            padding: 10px 20px;
            margin: 0 5px;
            background: #0f1c32;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
        }
        
        .no-print button:hover {
            background: #1e3a8a;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 3px solid #0f1c32;
        }
        
        .company-info {
            max-width: 50%;
        }
        
        .company-name {
            font-size: 24px;
            font-weight: bold;
            color: #0f1c32;
            margin-bottom: 5px;
        }
        
        .invoice-title {
            text-align: right;
        }
        
        .invoice-title h1 {
            font-size: 36px;
            color: #0f1c32;
            margin: 0;
        }
        
        .invoice-title .number {
            font-size: 20px;
            color: #666;
        }
        
        .details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }
        
        .section-title {
            font-size: 16px;
            font-weight: bold;
            color: #0f1c32;
            margin-bottom: 10px;
            border-bottom: 2px solid #0f1c32;
            padding-bottom: 5px;
        }
        
        .status-stamp {
            position: absolute;
            top: 100px;
            right: 50px;
            font-size: 48px;
            font-weight: bold;
            opacity: 0.1;
            transform: rotate(-30deg);
            z-index: 1000;
        }
        
        .status-stamp.paid {
            color: #10b981;
            border: 5px solid #10b981;
            padding: 20px 40px;
        }
        
        .status-stamp.overdue {
            color: #ef4444;
            border: 5px solid #ef4444;
            padding: 20px 40px;
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.print()"><i class="fas fa-print"></i> Print Invoice</button>
        <button onclick="window.close()">Close</button>
        <button onclick="downloadPDF()">Download PDF</button>
    </div>
    
    <div class="invoice-container">
        <!-- Status Stamp for Print -->
        <?php if ($invoice['status'] === 'Paid'): ?>
            <div class="status-stamp paid">PAID</div>
        <?php elseif ($invoice['status'] === 'Overdue'): ?>
            <div class="status-stamp overdue">OVERDUE</div>
        <?php endif; ?>
        
        <!-- Header -->
        <div class="header">
            <div class="company-info">
                <?php if (!empty($company['logo'])): ?>
                    <img src="<?php echo BASE_URL . $company['logo']; ?>" alt="Logo" style="max-height: 60px; margin-bottom: 10px;">
                <?php endif; ?>
                <div class="company-name"><?php echo e($company['company_name'] ?? 'Mwambo Accounts'); ?></div>
                <div><?php echo e($company['address'] ?? 'Lilongwe City Centre, Malawi'); ?></div>
                <div>Tel: <?php echo e($company['phone'] ?? '+265 XXX XXX XXX'); ?></div>
                <div>Email: <?php echo e($company['email'] ?? 'info@mwamboaccounts.com'); ?></div>
            </div>
            
            <div class="invoice-title">
                <h1>INVOICE</h1>
                <div class="number">#<?php echo e($invoice['invoice_number']); ?></div>
            </div>
        </div>
        
        <!-- Bill To & Invoice Details -->
        <div class="details-grid">
            <div>
                <div class="section-title">Bill To:</div>
                <div style="font-weight: bold;"><?php echo e($invoice['customer_name']); ?></div>
                <?php if (!empty($invoice['address'])): ?>
                    <div><?php echo nl2br(e($invoice['address'])); ?></div>
                <?php endif; ?>
                <?php if (!empty($invoice['phone'])): ?>
                    <div>Tel: <?php echo e($invoice['phone']); ?></div>
                <?php endif; ?>
                <?php if (!empty($invoice['email'])): ?>
                    <div>Email: <?php echo e($invoice['email']); ?></div>
                <?php endif; ?>
                <?php if (!empty($invoice['contact_person'])): ?>
                    <div>Attn: <?php echo e($invoice['contact_person']); ?></div>
                <?php endif; ?>
            </div>
            
            <div>
                <div class="section-title">Invoice Details:</div>
                <table style="width: 100%; border: none;">
                    <tr>
                        <td>Invoice Date:</td>
                        <td style="font-weight: bold;"><?php echo formatDate($invoice['invoice_date']); ?></td>
                    </tr>
                    <tr>
                        <td>Due Date:</td>
                        <td style="font-weight: bold;"><?php echo formatDate($invoice['due_date']); ?></td>
                    </tr>
                    <tr>
                        <td>Payment Terms:</td>
                        <td><?php echo e($invoice['payment_term_id'] ?? 30); ?> days</td>
                    </tr>
                    <?php if (!empty($invoice['reference'])): ?>
                        <tr>
                            <td>Reference:</td>
                            <td><?php echo e($invoice['reference']); ?></td>
                        </tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
        
        <!-- Items Table -->
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Description</th>
                    <th>Qty</th>
                    <th>Unit Price (MK)</th>
                    <th>Disc %</th>
                    <th>VAT %</th>
                    <th>VAT Amt (MK)</th>
                    <th>Line Total (MK)</th>
                </tr>
            </thead>
            <tbody>
                <?php $counter = 1; ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td><?php echo $counter++; ?></td>
                        <td>
                            <?php echo e($item['description']); ?>
                            <div style="font-size: 11px; color: #666;"><?php echo e($item['account_code']); ?></div>
                        </td>
                        <td><?php echo number_format($item['quantity'], 2); ?></td>
                        <td style="text-align: right;"><?php echo formatCurrency($item['unit_price']); ?></td>
                        <td style="text-align: right;"><?php echo number_format($item['discount_percent'], 1); ?>%</td>
                        <td style="text-align: right;"><?php echo number_format($item['vat_rate'], 1); ?>%</td>
                        <td style="text-align: right;"><?php echo formatCurrency($item['line_vat']); ?></td>
                        <td style="text-align: right; font-weight: bold;"><?php echo formatCurrency($item['line_total']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <!-- Totals -->
        <div style="display: flex; justify-content: flex-end;">
            <table class="totals" style="width: 350px;">
                <tr>
                    <td>Subtotal:</td>
                    <td style="text-align: right;"><?php echo formatCurrency($invoice['subtotal']); ?></td>
                </tr>
                <?php if ($invoice['discount_amount'] > 0): ?>
                    <tr>
                        <td>Total Discount:</td>
                        <td style="text-align: right;">- <?php echo formatCurrency($invoice['discount_amount']); ?></td>
                    </tr>
                <?php endif; ?>
                <tr>
                    <td>Taxable Amount:</td>
                    <td style="text-align: right;"><?php echo formatCurrency($invoice['taxable_amount']); ?></td>
                </tr>
                <tr>
                    <td>VAT Amount:</td>
                    <td style="text-align: right;"><?php echo formatCurrency($invoice['vat_amount']); ?></td>
                </tr>
                <tr class="grand-total">
                    <td>TOTAL AMOUNT:</td>
                    <td style="text-align: right;"><?php echo formatCurrency($invoice['total_amount']); ?></td>
                </tr>
                <tr>
                    <td>Amount Paid:</td>
                    <td style="text-align: right; color: #10b981;"><?php echo formatCurrency($invoice['amount_paid']); ?></td>
                </tr>
                <tr style="font-weight: bold; font-size: 16px;">
                    <td>BALANCE DUE:</td>
                    <td style="text-align: right; <?php echo $invoice['balance_due'] > 0 ? 'color: #ef4444;' : 'color: #10b981;'; ?>">
                        <?php echo formatCurrency($invoice['balance_due']); ?>
                    </td>
                </tr>
            </table>
        </div>
        
        <!-- Notes -->
        <?php if (!empty($invoice['notes'])): ?>
            <div style="margin-top: 30px;">
                <div class="section-title">Notes:</div>
                <p style="margin: 0;"><?php echo nl2br(e($invoice['notes'])); ?></p>
            </div>
        <?php endif; ?>
        
        <!-- Payment Information -->
        <div style="margin-top: 30px;">
            <div class="section-title">Payment Information:</div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                <div>
                    <div style="font-weight: bold; margin-bottom: 5px;">Bank Transfer Details:</div>
                    <div>Bank: National Bank of Malawi</div>
                    <div>Account Name: <?php echo e($company['company_name'] ?? 'Mwambo Accounts'); ?></div>
                    <div>Account Number: 1234567890</div>
                    <div>Branch: Lilongwe</div>
                </div>
                <div>
                    <div style="font-weight: bold; margin-bottom: 5px;">Mobile Money:</div>
                    <div>Airtel Money: *212#</div>
                    <div>TNM Mpamba: *444#</div>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="footer">
            <p>Thank you for your business!</p>
            <p>This is a computer-generated document. No signature is required.</p>
            <p>Generated on <?php echo date('Y-m-d H:i:s'); ?></p>
        </div>
    </div>
    
    <script>
        function downloadPDF() {
            window.location.href = '<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/print_invoice.php?id=<?php echo $invoice_id; ?>&download=1';
        }
        
        // Auto-print if requested
        <?php if (isset($_GET['print']) && $_GET['print'] == 1): ?>
        window.addEventListener('load', function() {
            setTimeout(function() {
                window.print();
            }, 500);
        });
        <?php endif; ?>
    </script>
</body>
</html>