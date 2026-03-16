<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once 'includes/quotation_functions.php';

$user_id = $_SESSION['user_id'];

if (!isset($_GET['id'])) {
    header("Location: index.php");
    exit;
}

$quotation_id = intval($_GET['id']);

// Get quotation details - FIXED SQL QUERY
$sql = "SELECT q.*, c.customer_name, c.customer_code, c.email, c.phone, c.address,
        CONCAT(u.first_name, ' ', u.last_name) as created_by_name,
        inv.invoice_number as converted_invoice_number,
        qc.converted_at
        FROM quotations q
        LEFT JOIN customers c ON q.customer_id = c.id
        LEFT JOIN users u ON q.created_by = u.id
        LEFT JOIN quotation_conversions qc ON q.id = qc.quotation_id
        LEFT JOIN invoices_ar inv ON qc.invoice_id = inv.id
        WHERE q.id = ? AND q.created_by = ?";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Prepare failed: " . $conn->error);
}
$stmt->bind_param("ii", $quotation_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Quotation not found'];
    header("Location: index.php");
    exit;
}

$quotation = $result->fetch_assoc();
$stmt->close();

// Get quotation items
$items_sql = "SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY id";
$items_stmt = $conn->prepare($items_sql);
$items_stmt->bind_param("i", $quotation_id);
$items_stmt->execute();
$items = $items_stmt->get_result();

// Get attachments
$attachments_sql = "SELECT * FROM quotation_attachments WHERE quotation_id = ?";
$attachments_stmt = $conn->prepare($attachments_sql);
$attachments_stmt->bind_param("i", $quotation_id);
$attachments_stmt->execute();
$attachments = $attachments_stmt->get_result();

$page_title = "Quotation #" . $quotation['quotation_number'] . " - AccuFlow";

// Calculate days until expiry using function from quotation_functions.php
$days_until_expiry = daysUntilExpiry($quotation['expiry_date']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>
    
    <!-- Include all CSS from index.php -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        /* Keep all your CSS styles here */
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
        }
        
        .main-container {
            margin-left: 16rem;
            width: calc(100% - 16rem);
            min-height: 100vh;
            padding: 0;
            position: relative;
            z-index: 1;
        }
        
        .content-wrapper {
            padding: 1.5rem 2rem;
            position: relative;
            z-index: 10;
        }
        
        .card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.3);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
        }
        
        .quotation-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 2.5rem;
            border-radius: 20px 20px 0 0;
            position: relative;
            overflow: hidden;
        }
        
        .quotation-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent 30%, rgba(255,255,255,0.1) 50%, transparent 70%);
            animation: shimmer 3s infinite;
        }
        
        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }
        
        .items-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        .items-table th {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            border-bottom: 2px solid #cbd5e1;
            color: #374151;
        }
        
        .items-table td {
            padding: 1rem;
            border-bottom: 1px solid #e5e7eb;
            transition: background 0.3s ease;
        }
        
        .items-table tr:hover td {
            background: #f1f5f9;
        }
        
        .totals-box {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            border-radius: 12px;
            padding: 1.75rem;
            border: 2px solid #e5e7eb;
        }
        
        .total-row {
            display: flex;
            justify-content: space-between;
            padding: 0.875rem 0;
            border-bottom: 1px solid #e5e7eb;
            transition: all 0.3s ease;
        }
        
        .total-row:hover {
            background: rgba(255, 255, 255, 0.5);
            padding-left: 1rem;
            padding-right: 1rem;
            margin-left: -1rem;
            margin-right: -1rem;
            border-radius: 8px;
        }
        
        .total-row:last-child {
            border-bottom: none;
            font-weight: 700;
            font-size: 1.375rem;
            color: #1f2937;
            padding-top: 1.5rem;
            margin-top: 0.5rem;
            border-top: 2px solid #cbd5e1;
        }
        
        .timeline {
            position: relative;
            padding-left: 2rem;
        }
        
        .timeline::before {
            content: '';
            position: absolute;
            left: 7px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: linear-gradient(180deg, #667eea 0%, transparent 100%);
        }
        
        .timeline-item {
            position: relative;
            margin-bottom: 1.75rem;
            padding: 0.5rem;
            border-radius: 8px;
            transition: background 0.3s ease;
        }
        
        .timeline-item:hover {
            background: #f8fafc;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -1.6rem;
            top: 12px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #667eea;
            border: 3px solid white;
            box-shadow: 0 0 0 3px #667eea, 0 0 15px rgba(102, 126, 234, 0.5);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 0.875rem 1.75rem;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
        }
        
        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
            opacity: 0.95;
        }
        
        .btn-secondary {
            background: white;
            color: #374151;
            padding: 0.875rem 1.75rem;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
            cursor: pointer;
        }
        
        .btn-secondary:hover {
            border-color: #667eea;
            color: #667eea;
            transform: translateY(-3px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        
        .animate-pulse {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }
        
        .print-only {
            display: none;
        }
        
        @media print {
            .no-print {
                display: none;
            }
            .print-only {
                display: block;
            }
            .card {
                box-shadow: none;
                border: 1px solid #ddd;
            }
            body {
                background: white;
            }
        }
        
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .animate-fadeIn {
            animation: fadeIn 0.6s ease-out forwards;
        }
    </style>
</head>

<body>
    
    <?php include '../../../includes/sidebar.php'; ?>
    
    <div class="main-container">
        <div class="content-wrapper">
            
            <!-- Header -->
            <div class="flex items-center justify-between mb-8 no-print">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-file-signature text-indigo-600 mr-3 animate-pulse"></i>
                        Quotation #<?php echo htmlspecialchars($quotation['quotation_number']); ?>
                    </h1>
                    <div class="flex items-center space-x-4">
                        <span class="<?php echo getStatusColor($quotation['status']); ?> px-4 py-1.5 rounded-full text-sm font-medium shadow-sm">
                            <i class="fas <?php echo getStatusIcon($quotation['status']); ?> mr-2"></i>
                            <?php echo $quotation['status']; ?>
                        </span>
                        
                        <?php if (!empty($quotation['converted_invoice_number'])): ?>
                        <span class="bg-gradient-to-r from-purple-100 to-pink-100 text-purple-800 px-4 py-1.5 rounded-full text-sm font-medium shadow-sm">
                            <i class="fas fa-exchange-alt mr-2"></i>
                            Converted to Invoice #<?php echo htmlspecialchars($quotation['converted_invoice_number']); ?>
                        </span>
                        <?php endif; ?>
                        
                        <?php if ($days_until_expiry < 0): ?>
                        <span class="bg-gradient-to-r from-red-100 to-orange-100 text-red-800 px-4 py-1.5 rounded-full text-sm font-medium shadow-sm">
                            <i class="fas fa-exclamation-triangle mr-2"></i>
                            Expired <?php echo abs($days_until_expiry); ?> days ago
                        </span>
                        <?php elseif ($days_until_expiry <= 7): ?>
                        <span class="bg-gradient-to-r from-yellow-100 to-orange-100 text-yellow-800 px-4 py-1.5 rounded-full text-sm font-medium shadow-sm">
                            <i class="fas fa-clock mr-2"></i>
                            Expires in <?php echo $days_until_expiry; ?> days
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="flex items-center space-x-4">
                    <div class="flex space-x-2">
                        <button onclick="window.print()"
                           class="px-4 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                            <i class="fas fa-print mr-2"></i> Print
                        </button>
                        
                        <a href="download_quotation.php?id=<?php echo $quotation_id; ?>"
                           class="px-4 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                            <i class="fas fa-download mr-2"></i> PDF
                        </a>
                        
                        <?php if ($quotation['status'] === 'Draft'): ?>
                        <a href="edit_quotation.php?id=<?php echo $quotation_id; ?>"
                           class="px-4 py-2.5 border-2 border-yellow-300 rounded-xl text-yellow-700 hover:bg-yellow-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                            <i class="fas fa-edit mr-2"></i> Edit
                        </a>
                        <?php endif; ?>
                        
                        <?php if (canConvertToInvoice($quotation['status'])): ?>
                        <a href="convert_to_invoice.php?id=<?php echo $quotation_id; ?>"
                           class="px-4 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 flex items-center shadow-lg hover:shadow-xl">
                            <i class="fas fa-exchange-alt mr-2"></i> Convert
                        </a>
                        <?php endif; ?>
                        
                        <a href="email_quotation.php?id=<?php echo $quotation_id; ?>"
                           class="px-4 py-2.5 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 flex items-center shadow-lg hover:shadow-xl">
                            <i class="fas fa-envelope mr-2"></i> Email
                        </a>
                    </div>
                    
                    <a href="index.php"
                       class="px-4 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-arrow-left mr-2"></i> Back
                    </a>
                </div>
            </div>
            
            <!-- Print Header -->
            <div class="print-only mb-8">
                <div class="text-center">
                    <h1 class="text-3xl font-bold text-gray-800">QUOTATION</h1>
                    <p class="text-gray-600">#<?php echo htmlspecialchars($quotation['quotation_number']); ?></p>
                    <p class="text-gray-500 text-sm">Date: <?php echo date('M d, Y', strtotime($quotation['quotation_date'])); ?></p>
                </div>
            </div>
            
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Main Content -->
                <div class="lg:col-span-2 space-y-8">
                    
                    <!-- Quotation Details -->
                    <div class="card overflow-hidden">
                        <div class="quotation-header">
                            <div class="flex justify-between items-start relative z-10">
                                <div>
                                    <h2 class="text-3xl font-bold mb-2">QUOTATION</h2>
                                    <p class="text-blue-100 opacity-90">#<?php echo htmlspecialchars($quotation['quotation_number']); ?></p>
                                    <div class="flex items-center mt-4 space-x-4">
                                        <div class="bg-white bg-opacity-20 px-3 py-1 rounded-full">
                                            <i class="fas fa-calendar-alt mr-2"></i>
                                            <?php echo date('M d, Y', strtotime($quotation['quotation_date'])); ?>
                                        </div>
                                        <div class="bg-white bg-opacity-20 px-3 py-1 rounded-full">
                                            <i class="fas fa-clock mr-2"></i>
                                            <?php echo date('M d, Y', strtotime($quotation['expiry_date'])); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="text-4xl font-bold">MWK <?php echo number_format($quotation['total_amount'], 2); ?></p>
                                    <p class="text-blue-100 opacity-90">Total Amount</p>
                                    <p class="text-blue-100 text-sm mt-2">Status: <?php echo $quotation['status']; ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="p-8">
                            <!-- Customer & Dates -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-10">
                                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 p-6 rounded-2xl">
                                    <div class="flex items-center mb-4">
                                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-100 to-indigo-100 flex items-center justify-center mr-4">
                                            <i class="fas fa-user-tie text-blue-600 text-xl"></i>
                                        </div>
                                        <h3 class="text-xl font-bold text-gray-800">Bill To:</h3>
                                    </div>
                                    <p class="font-bold text-lg text-gray-800 mb-1"><?php echo htmlspecialchars($quotation['customer_name']); ?></p>
                                    <p class="text-gray-600"><?php echo htmlspecialchars($quotation['customer_code']); ?></p>
                                    <?php if ($quotation['email']): ?>
                                    <p class="text-gray-600 mt-1">
                                        <i class="fas fa-envelope text-blue-500 mr-2"></i><?php echo htmlspecialchars($quotation['email']); ?>
                                    </p>
                                    <?php endif; ?>
                                    <?php if ($quotation['phone']): ?>
                                    <p class="text-gray-600 mt-1">
                                        <i class="fas fa-phone text-blue-500 mr-2"></i><?php echo htmlspecialchars($quotation['phone']); ?>
                                    </p>
                                    <?php endif; ?>
                                    <?php if ($quotation['address']): ?>
                                    <p class="text-gray-600 mt-1">
                                        <i class="fas fa-map-marker-alt text-blue-500 mr-2"></i><?php echo htmlspecialchars($quotation['address']); ?>
                                    </p>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="bg-gradient-to-br from-gray-50 to-blue-50 p-6 rounded-2xl">
                                    <div class="flex items-center mb-4">
                                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-gray-100 to-blue-100 flex items-center justify-center mr-4">
                                            <i class="fas fa-info-circle text-gray-600 text-xl"></i>
                                        </div>
                                        <h3 class="text-xl font-bold text-gray-800">Details:</h3>
                                    </div>
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <p class="text-gray-600 text-sm">Quotation Date:</p>
                                            <p class="font-medium"><?php echo date('M d, Y', strtotime($quotation['quotation_date'])); ?></p>
                                        </div>
                                        <div>
                                            <p class="text-gray-600 text-sm">Expiry Date:</p>
                                            <p class="font-medium"><?php echo date('M d, Y', strtotime($quotation['expiry_date'])); ?></p>
                                        </div>
                                        <div>
                                            <p class="text-gray-600 text-sm">Created By:</p>
                                            <p class="font-medium"><?php echo htmlspecialchars($quotation['created_by_name']); ?></p>
                                        </div>
                                        <div>
                                            <p class="text-gray-600 text-sm">Status:</p>
                                            <p class="font-medium"><?php echo $quotation['status']; ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Items Table -->
                            <div class="mb-10">
                                <div class="flex items-center justify-between mb-6">
                                    <h3 class="text-xl font-bold text-gray-800 flex items-center">
                                        <i class="fas fa-list-alt text-indigo-600 mr-3"></i>
                                        Quotation Items
                                    </h3>
                                    <span class="bg-gray-100 text-gray-700 px-3 py-1 rounded-full text-sm">
                                        <?php echo $items->num_rows; ?> item<?php echo $items->num_rows !== 1 ? 's' : ''; ?>
                                    </span>
                                </div>
                                
                                <div class="overflow-x-auto rounded-2xl border border-gray-200">
                                    <table class="items-table min-w-full">
                                        <thead>
                                            <tr>
                                                <th class="pl-6">Description</th>
                                                <th>Quantity</th>
                                                <th>Unit Price</th>
                                                <th>Discount</th>
                                                <th>Tax</th>
                                                <th class="pr-6">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php 
                                            $item_total = 0;
                                            while ($item = $items->fetch_assoc()): 
                                                $line_total = $item['quantity'] * $item['unit_price'];
                                                $discount_amount = ($item['discount_rate'] / 100) * $line_total;
                                                $line_after_discount = $line_total - $discount_amount;
                                                $tax_amount = ($item['tax_rate'] / 100) * $line_after_discount;
                                                $final_total = $line_after_discount + $tax_amount;
                                                $item_total += $final_total;
                                            ?>
                                            <tr>
                                                <td class="pl-6">
                                                    <div class="font-medium"><?php echo htmlspecialchars($item['description']); ?></div>
                                                </td>
                                                <td><?php echo number_format($item['quantity'], 2); ?></td>
                                                <td>MWK <?php echo number_format($item['unit_price'], 2); ?></td>
                                                <td>
                                                    <?php if ($item['discount_rate'] > 0): ?>
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                        <i class="fas fa-percentage mr-1"></i>
                                                        <?php echo number_format($item['discount_rate'], 2); ?>%
                                                    </span>
                                                    <?php else: ?>
                                                    <span class="text-gray-400">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($item['tax_rate'] > 0): ?>
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                                        <i class="fas fa-balance-scale mr-1"></i>
                                                        <?php echo number_format($item['tax_rate'], 2); ?>%
                                                    </span>
                                                    <?php else: ?>
                                                    <span class="text-gray-400">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="font-medium pr-6">MWK <?php echo number_format($final_total, 2); ?></td>
                                            </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            
                            <!-- Totals -->
                            <div class="flex justify-end">
                                <div class="totals-box w-96">
                                    <div class="total-row">
                                        <span class="flex items-center">
                                            <i class="fas fa-receipt mr-3 text-gray-400"></i>Subtotal
                                        </span>
                                        <span class="font-medium">MWK <?php echo number_format($quotation['subtotal'], 2); ?></span>
                                    </div>
                                    
                                    <?php if ($quotation['discount_amount'] > 0): ?>
                                    <div class="total-row">
                                        <span class="flex items-center">
                                            <i class="fas fa-percentage mr-3 text-green-400"></i>Discount
                                        </span>
                                        <span class="font-medium text-green-600">-MWK <?php echo number_format($quotation['discount_amount'], 2); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($quotation['tax_amount'] > 0): ?>
                                    <div class="total-row">
                                        <span class="flex items-center">
                                            <i class="fas fa-balance-scale mr-3 text-blue-400"></i>Tax
                                        </span>
                                        <span class="font-medium text-blue-600">MWK <?php echo number_format($quotation['tax_amount'], 2); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($quotation['shipping_amount'] > 0): ?>
                                    <div class="total-row">
                                        <span class="flex items-center">
                                            <i class="fas fa-shipping-fast mr-3 text-purple-400"></i>Shipping
                                        </span>
                                        <span class="font-medium text-purple-600">MWK <?php echo number_format($quotation['shipping_amount'], 2); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="total-row">
                                        <span class="flex items-center">
                                            <i class="fas fa-file-invoice-dollar mr-3 text-indigo-600"></i>Total Amount
                                        </span>
                                        <span class="font-bold text-xl text-indigo-700">MWK <?php echo number_format($quotation['total_amount'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Terms & Notes -->
                            <?php if ($quotation['terms'] || $quotation['notes']): ?>
                            <div class="mt-12 pt-10 border-t border-gray-200">
                                <?php if ($quotation['terms']): ?>
                                <div class="mb-8">
                                    <div class="flex items-center mb-4">
                                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-purple-100 to-pink-100 flex items-center justify-center mr-3">
                                            <i class="fas fa-gavel text-purple-600"></i>
                                        </div>
                                        <h3 class="text-xl font-bold text-gray-800">Terms & Conditions</h3>
                                    </div>
                                    <div class="bg-gradient-to-br from-purple-50 to-pink-50 p-6 rounded-2xl">
                                        <p class="text-gray-700 whitespace-pre-line leading-relaxed"><?php echo nl2br(htmlspecialchars($quotation['terms'])); ?></p>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($quotation['notes']): ?>
                                <div>
                                    <div class="flex items-center mb-4">
                                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-yellow-100 to-orange-100 flex items-center justify-center mr-3">
                                            <i class="fas fa-sticky-note text-yellow-600"></i>
                                        </div>
                                        <h3 class="text-xl font-bold text-gray-800">Notes</h3>
                                    </div>
                                    <div class="bg-gradient-to-br from-yellow-50 to-orange-50 p-6 rounded-2xl">
                                        <p class="text-gray-700 whitespace-pre-line leading-relaxed"><?php echo nl2br(htmlspecialchars($quotation['notes'])); ?></p>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Attachments -->
                    <?php if ($attachments->num_rows > 0): ?>
                    <div class="card p-8">
                        <div class="flex items-center justify-between mb-6">
                            <h2 class="text-2xl font-bold text-gray-800 flex items-center">
                                <i class="fas fa-paperclip text-blue-600 mr-3"></i>Attachments
                            </h2>
                            <span class="bg-blue-100 text-blue-800 px-3 py-1 rounded-full text-sm">
                                <?php echo $attachments->num_rows; ?> file<?php echo $attachments->num_rows !== 1 ? 's' : ''; ?>
                            </span>
                        </div>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <?php while ($attachment = $attachments->fetch_assoc()): 
                                $file_ext = strtolower(pathinfo($attachment['file_name'], PATHINFO_EXTENSION));
                                $icon = 'fa-file';
                                $color = 'blue';
                                if (in_array($file_ext, ['pdf'])) { $icon = 'fa-file-pdf'; $color = 'red'; }
                                elseif (in_array($file_ext, ['doc', 'docx'])) { $icon = 'fa-file-word'; $color = 'blue'; }
                                elseif (in_array($file_ext, ['xls', 'xlsx'])) { $icon = 'fa-file-excel'; $color = 'green'; }
                                elseif (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp'])) { $icon = 'fa-file-image'; $color = 'purple'; }
                                elseif (in_array($file_ext, ['zip', 'rar', '7z'])) { $icon = 'fa-file-archive'; $color = 'yellow'; }
                            ?>
                            <div class="border-2 border-gray-200 rounded-2xl p-5 hover:border-blue-300 transition-all duration-300 hover:shadow-lg group">
                                <div class="flex items-center">
                                    <div class="w-14 h-14 rounded-xl bg-gradient-to-br from-<?php echo $color; ?>-100 to-<?php echo $color; ?>-50 flex items-center justify-center mr-4 group-hover:scale-110 transition-transform duration-300">
                                        <i class="fas <?php echo $icon; ?> text-<?php echo $color; ?>-600 text-2xl"></i>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold text-gray-800 truncate mb-1">
                                            <?php echo htmlspecialchars($attachment['file_name']); ?>
                                        </p>
                                        <p class="text-sm text-gray-500">
                                            <?php echo formatFileSize($attachment['file_size']); ?>
                                            • <?php echo date('M d, Y', strtotime($attachment['uploaded_at'] ?? 'now')); ?>
                                        </p>
                                    </div>
                                    <a href="<?php echo htmlspecialchars($attachment['file_path']); ?>" target="_blank" 
                                       class="ml-3 w-10 h-10 rounded-lg bg-gray-100 hover:bg-blue-100 text-gray-600 hover:text-blue-600 flex items-center justify-center transition-colors duration-300"
                                       title="Download">
                                        <i class="fas fa-download"></i>
                                    </a>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Sidebar -->
                <div class="space-y-8 no-print">
                    
                    <!-- Actions Card -->
                    <div class="card p-8">
                        <div class="flex items-center mb-6">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-red-100 to-pink-100 flex items-center justify-center mr-4">
                                <i class="fas fa-bolt text-red-600 text-xl"></i>
                            </div>
                            <h2 class="text-2xl font-bold text-gray-800">Quick Actions</h2>
                        </div>
                        
                        <div class="space-y-4">
                            <button onclick="window.print()"
                               class="block w-full py-4 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 text-center font-medium hover:border-blue-300 hover:shadow-lg">
                                <i class="fas fa-print mr-3"></i> Print Quotation
                            </button>
                            
                            <a href="download_quotation.php?id=<?php echo $quotation_id; ?>"
                               class="block w-full py-4 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 text-center font-medium hover:border-blue-300 hover:shadow-lg">
                                <i class="fas fa-download mr-3"></i> Download PDF
                            </a>
                            
                            <a href="email_quotation.php?id=<?php echo $quotation_id; ?>"
                               class="block w-full py-4 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 text-center font-medium shadow-lg hover:shadow-xl">
                                <i class="fas fa-envelope mr-3"></i> Email to Client
                            </a>
                            
                            <?php if (canConvertToInvoice($quotation['status'])): ?>
                            <a href="convert_to_invoice.php?id=<?php echo $quotation_id; ?>"
                               class="block w-full py-4 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 text-center font-medium shadow-lg hover:shadow-xl">
                                <i class="fas fa-exchange-alt mr-3"></i> Convert to Invoice
                            </a>
                            <?php endif; ?>
                            
                            <?php if ($quotation['status'] === 'Draft'): ?>
                            <a href="edit_quotation.php?id=<?php echo $quotation_id; ?>"
                               class="block w-full py-4 bg-gradient-to-r from-yellow-500 to-orange-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 text-center font-medium shadow-lg hover:shadow-xl">
                                <i class="fas fa-edit mr-3"></i> Edit Quotation
                            </a>
                            
                            <button onclick="confirmDelete(<?php echo $quotation_id; ?>, '<?php echo htmlspecialchars(addslashes($quotation['quotation_number'])); ?>')"
                                    class="block w-full py-4 bg-gradient-to-r from-red-500 to-pink-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 text-center font-medium shadow-lg hover:shadow-xl">
                                <i class="fas fa-trash mr-3"></i> Delete Quotation
                            </button>
                            <?php endif; ?>
                            
                            <a href="create_quotation.php?duplicate=<?php echo $quotation_id; ?>"
                               class="block w-full py-4 border-2 border-purple-300 text-purple-700 rounded-xl hover:bg-purple-50 transition-all duration-300 text-center font-medium hover:border-purple-400 hover:shadow-lg">
                                <i class="fas fa-copy mr-3"></i> Duplicate Quotation
                            </a>
                        </div>
                    </div>
                    
                    <!-- Timeline -->
                    <div class="card p-8">
                        <div class="flex items-center mb-6">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-100 to-blue-100 flex items-center justify-center mr-4">
                                <i class="fas fa-history text-purple-600 text-xl"></i>
                            </div>
                            <h2 class="text-2xl font-bold text-gray-800">Timeline</h2>
                        </div>
                        
                        <div class="timeline">
                            <div class="timeline-item">
                                <p class="font-bold text-gray-800">Created</p>
                                <p class="text-sm text-gray-600">
                                    <i class="far fa-calendar-alt mr-2"></i>
                                    <?php echo date('M d, Y', strtotime($quotation['created_at'])); ?>
                                    at <?php echo date('h:i A', strtotime($quotation['created_at'])); ?>
                                </p>
                                <p class="text-xs text-gray-500">
                                    <i class="far fa-user mr-1"></i>
                                    <?php echo htmlspecialchars($quotation['created_by_name']); ?>
                                </p>
                            </div>
                            
                            <?php if ($quotation['sent_at']): ?>
                            <div class="timeline-item">
                                <p class="font-bold text-gray-800">Sent to Client</p>
                                <p class="text-sm text-gray-600">
                                    <i class="far fa-calendar-alt mr-2"></i>
                                    <?php echo date('M d, Y', strtotime($quotation['sent_at'])); ?>
                                    at <?php echo date('h:i A', strtotime($quotation['sent_at'])); ?>
                                </p>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($quotation['approved_at']): ?>
                            <div class="timeline-item">
                                <p class="font-bold text-gray-800">Approved</p>
                                <p class="text-sm text-gray-600">
                                    <i class="far fa-calendar-alt mr-2"></i>
                                    <?php echo date('M d, Y', strtotime($quotation['approved_at'])); ?>
                                </p>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($quotation['converted_invoice_number'])): ?>
                            <div class="timeline-item">
                                <p class="font-bold text-gray-800">Converted to Invoice</p>
                                <p class="text-sm text-gray-600">
                                    <i class="fas fa-exchange-alt mr-2"></i>
                                    Invoice #<?php echo htmlspecialchars($quotation['converted_invoice_number']); ?>
                                </p>
                                <?php if (isset($quotation['converted_at'])): ?>
                                <p class="text-xs text-gray-500">
                                    <?php echo date('M d, Y', strtotime($quotation['converted_at'])); ?>
                                </p>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Customer Info -->
                    <div class="card p-8">
                        <div class="flex items-center mb-6">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-teal-100 to-cyan-100 flex items-center justify-center mr-4">
                                <i class="fas fa-user-tie text-teal-600 text-xl"></i>
                            </div>
                            <h2 class="text-2xl font-bold text-gray-800">Customer Information</h2>
                        </div>
                        
                        <div class="space-y-5">
                            <div class="bg-gradient-to-br from-gray-50 to-blue-50 p-4 rounded-xl">
                                <p class="text-sm text-gray-600 mb-1">Customer Code</p>
                                <p class="font-bold text-lg"><?php echo htmlspecialchars($quotation['customer_code']); ?></p>
                            </div>
                            
                            <?php if ($quotation['email']): ?>
                            <div class="bg-gradient-to-br from-gray-50 to-blue-50 p-4 rounded-xl">
                                <p class="text-sm text-gray-600 mb-1">Email</p>
                                <p class="font-medium"><?php echo htmlspecialchars($quotation['email']); ?></p>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($quotation['phone']): ?>
                            <div class="bg-gradient-to-br from-gray-50 to-blue-50 p-4 rounded-xl">
                                <p class="text-sm text-gray-600 mb-1">Phone</p>
                                <p class="font-medium"><?php echo htmlspecialchars($quotation['phone']); ?></p>
                            </div>
                            <?php endif; ?>
                            
                            <a href="../customers/view_customer.php?id=<?php echo $quotation['customer_id']; ?>"
                               class="inline-flex items-center mt-4 px-5 py-2.5 bg-gradient-to-r from-blue-100 to-indigo-100 text-blue-700 rounded-xl hover:from-blue-200 hover:to-indigo-200 transition-all duration-300 font-medium">
                                <i class="fas fa-external-link-alt mr-3"></i> View Customer Profile
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Share Section -->
            <div class="mt-8 card p-8 no-print">
                <h2 class="text-2xl font-bold text-gray-800 mb-6 flex items-center">
                    <i class="fas fa-share-alt text-green-600 mr-3"></i>
                    Share Quotation
                </h2>
                
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="bg-gradient-to-br from-green-50 to-emerald-50 p-6 rounded-2xl">
                        <h3 class="font-bold text-gray-800 mb-3 flex items-center">
                            <i class="fas fa-link text-green-600 mr-2"></i> Shareable Link
                        </h3>
                        <div class="flex">
                            <input type="text" readonly 
                                   value="<?php echo 'https://' . $_SERVER['HTTP_HOST'] . '/quotations/view_quotation.php?id=' . $quotation_id; ?>" 
                                   class="flex-1 px-4 py-2 border border-gray-300 rounded-l-lg text-sm">
                            <button onclick="copyShareLink()" 
                                    class="px-4 py-2 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-r-lg hover:opacity-90 transition-all duration-300">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                        <p class="text-xs text-gray-500 mt-2">Copy this link to share with clients</p>
                    </div>
                    
                    <div class="bg-gradient-to-br from-blue-50 to-cyan-50 p-6 rounded-2xl">
                        <h3 class="font-bold text-gray-800 mb-3 flex items-center">
                            <i class="fas fa-qrcode text-blue-600 mr-2"></i> QR Code
                        </h3>
                        <div class="text-center">
                            <div class="w-32 h-32 bg-gray-200 flex items-center justify-center mx-auto rounded-lg mb-3">
                                <i class="fas fa-qrcode text-4xl text-gray-400"></i>
                            </div>
                            <button onclick="generateQRCode()" 
                                    class="px-4 py-2 bg-gradient-to-r from-blue-500 to-cyan-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 text-sm">
                                Generate QR Code
                            </button>
                        </div>
                    </div>
                    
                    <div class="bg-gradient-to-br from-purple-50 to-pink-50 p-6 rounded-2xl">
                        <h3 class="font-bold text-gray-800 mb-3 flex items-center">
                            <i class="fas fa-lock text-purple-600 mr-2"></i> Security
                        </h3>
                        <div class="space-y-3">
                            <div class="flex items-center">
                                <i class="fas fa-lock text-green-500 mr-3"></i>
                                <div>
                                    <p class="font-medium">Access Controlled</p>
                                    <p class="text-xs text-gray-500">Only authorized users can view</p>
                                </div>
                            </div>
                            <div class="flex items-center">
                                <i class="fas fa-history text-blue-500 mr-3"></i>
                                <div>
                                    <p class="font-medium">Activity Logged</p>
                                    <p class="text-xs text-gray-500">All views are tracked</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden backdrop-blur-sm">
        <div class="bg-white rounded-2xl p-8 max-w-md w-full mx-4 transform transition-all duration-300 scale-95 opacity-0" id="modalContent">
            <div class="flex items-center mb-6">
                <div class="w-16 h-16 rounded-full bg-gradient-to-br from-red-100 to-pink-100 flex items-center justify-center mr-5">
                    <i class="fas fa-exclamation-triangle text-red-600 text-2xl"></i>
                </div>
                <div>
                    <h3 class="text-xl font-bold text-gray-800">Confirm Deletion</h3>
                    <p class="text-gray-600">Are you sure you want to delete this quotation?</p>
                </div>
            </div>
            
            <div class="mb-8">
                <div class="bg-gradient-to-br from-red-50 to-pink-50 p-5 rounded-xl">
                    <p class="font-medium text-gray-800 mb-1">Quotation #<span id="deleteQuotationNumber" class="font-bold"></span></p>
                    <p class="text-sm text-gray-600">Customer: <?php echo htmlspecialchars($quotation['customer_name']); ?></p>
                    <p class="text-xs text-red-500 mt-3">
                        <i class="fas fa-exclamation-circle mr-2"></i>
                        This action cannot be undone. All related items will be permanently deleted.
                    </p>
                </div>
            </div>
            
            <div class="flex justify-end space-x-4">
                <button onclick="closeDeleteModal()"
                        class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium hover:border-gray-400">
                    Cancel
                </button>
                <a href="#" id="deleteConfirmLink"
                   class="px-7 py-3 bg-gradient-to-r from-red-500 to-pink-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium shadow-lg hover:shadow-xl">
                    <i class="fas fa-trash mr-2"></i> Delete Quotation
                </a>
            </div>
        </div>
    </div>
    
    <!-- Success Toast -->
    <div id="successToast" class="fixed top-4 right-4 bg-green-500 text-white px-6 py-4 rounded-xl shadow-lg z-50 transform translate-x-full transition-transform duration-300">
        <div class="flex items-center">
            <i class="fas fa-check-circle mr-3 text-xl"></i>
            <span>Link copied to clipboard!</span>
        </div>
    </div>
    
    <script>
        // Initialize modal animations
        document.addEventListener('DOMContentLoaded', function() {
            // Show any success messages
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('success')) {
                showToast('Operation completed successfully!', 'success');
            }
        });
        
        // Delete confirmation
        function confirmDelete(quotationId, quotationNumber) {
            document.getElementById('deleteQuotationNumber').textContent = quotationNumber;
            document.getElementById('deleteConfirmLink').href = 'delete_quotation.php?id=' + quotationId;
            
            const modal = document.getElementById('deleteModal');
            const modalContent = document.getElementById('modalContent');
            
            modal.classList.remove('hidden');
            setTimeout(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            }, 10);
        }
        
        function closeDeleteModal() {
            const modal = document.getElementById('deleteModal');
            const modalContent = document.getElementById('modalContent');
            
            modalContent.classList.remove('scale-100', 'opacity-100');
            modalContent.classList.add('scale-95', 'opacity-0');
            
            setTimeout(() => {
                modal.classList.add('hidden');
            }, 300);
        }
        
        // Copy share link
        function copyShareLink() {
            const link = '<?php echo 'https://' . $_SERVER['HTTP_HOST'] . '/quotations/view_quotation.php?id=' . $quotation_id; ?>';
            navigator.clipboard.writeText(link).then(() => {
                showToast('Link copied to clipboard!', 'success');
            }).catch(err => {
                console.error('Failed to copy: ', err);
                showToast('Failed to copy link', 'error');
            });
        }
        
        // Generate QR Code
        function generateQRCode() {
            const link = '<?php echo 'https://' . $_SERVER['HTTP_HOST'] . '/quotations/view_quotation.php?id=' . $quotation_id; ?>';
            // In a real implementation, you would generate a QR code here
            // For now, we'll show a message
            showToast('QR Code generation would open a modal with the QR code', 'info');
            
            // Example of what would happen:
            // window.open('https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=' + encodeURIComponent(link), '_blank');
        }
        
        // Show toast notification
        function showToast(message, type = 'success') {
            const toast = document.getElementById('successToast');
            const colors = {
                success: 'bg-green-500',
                error: 'bg-red-500',
                info: 'bg-blue-500'
            };
            
            // Update toast content and color
            toast.innerHTML = `
                <div class="flex items-center">
                    <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-circle' : 'info-circle'} mr-3 text-xl"></i>
                    <span>${message}</span>
                </div>
            `;
            toast.className = toast.className.replace(/bg-\w+-\d+/, colors[type]);
            
            // Show toast
            toast.classList.remove('translate-x-full');
            setTimeout(() => {
                toast.classList.add('translate-x-full');
            }, 3000);
        }
        
        // Print functionality
        function printQuotation() {
            window.print();
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('deleteModal');
            if (event.target === modal) {
                closeDeleteModal();
            }
        };
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl+P for print
            if (e.ctrlKey && e.key === 'p') {
                e.preventDefault();
                printQuotation();
            }
            
            // Escape to close modal
            if (e.key === 'Escape') {
                closeDeleteModal();
            }
        });
        
        // Add animation to elements on scroll
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };
        
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('animate-fadeIn');
                }
            });
        }, observerOptions);
        
        // Observe all cards
        document.querySelectorAll('.card').forEach(card => {
            observer.observe(card);
        });
    </script>
</body>
</html>

<?php
$items_stmt->close();
$attachments_stmt->close();
$conn->close();
?><?php
// quotation_functions.php

function generateQuotationNumber($conn, $user_id)
{
    $year = date('Y');
    $month = date('m');

    $sql = "SELECT COUNT(*) as count FROM quotations 
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ? 
            AND created_by = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $year, $month, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $count = $row['count'] + 1;
    $number = sprintf('QTN-%s%s-%04d', $year, $month, $count);

    $stmt->close();
    return $number;
}

function calculateQuotationTotals($items)
{
    $subtotal = 0;
    $discount_amount = 0;
    $tax_amount = 0;

    foreach ($items as $item) {
        $quantity = (float) ($item['quantity'] ?? 0);
        $unit_price = (float) ($item['unit_price'] ?? 0);
        $discount_rate = (float) ($item['discount_rate'] ?? 0);
        $tax_rate = (float) ($item['tax_rate'] ?? 0);

        $line_total = $quantity * $unit_price;
        $line_discount = ($discount_rate / 100) * $line_total;
        $line_total_after_discount = $line_total - $line_discount;
        $line_tax = ($tax_rate / 100) * $line_total_after_discount;

        $subtotal += $line_total;
        $discount_amount += $line_discount;
        $tax_amount += $line_tax;
    }

    $total_amount = $subtotal - $discount_amount + $tax_amount;

    return [
        'subtotal' => $subtotal,
        'discount_amount' => $discount_amount,
        'tax_amount' => $tax_amount,
        'total_amount' => $total_amount
    ];
}

function getStatusColor($status)
{
    $colors = [
        'Draft' => 'bg-gray-100 text-gray-800',
        'Sent' => 'bg-blue-100 text-blue-800',
        'Viewed' => 'bg-purple-100 text-purple-800',
        'Accepted' => 'bg-green-100 text-green-800',
        'Rejected' => 'bg-red-100 text-red-800',
        'Expired' => 'bg-orange-100 text-orange-800'
    ];
    return $colors[$status] ?? 'bg-gray-100 text-gray-800';
}

function getStatusIcon($status)
{
    $icons = [
        'Draft' => 'fa-edit',
        'Sent' => 'fa-paper-plane',
        'Viewed' => 'fa-eye',
        'Accepted' => 'fa-check-circle',
        'Rejected' => 'fa-times-circle',
        'Expired' => 'fa-calendar-times'
    ];
    return $icons[$status] ?? 'fa-file';
}

function daysUntilExpiry($expiry_date)
{
    $expiry = new DateTime($expiry_date);
    $today = new DateTime();
    return (int) $today->diff($expiry)->format('%r%a');
}

function canConvertToInvoice($status)
{
    return in_array($status, ['Accepted', 'Sent', 'Viewed']);
}

function formatFileSize($bytes)
{
    if ($bytes == 0)
        return "0 Bytes";
    $k = 1024;
    $sizes = ["Bytes", "KB", "MB", "GB"];
    $i = floor(log($bytes) / log($k));
    return number_format($bytes / pow($k, $i), 2) . " " . $sizes[$i];
}

function getUserQuotations($conn, $user_id, $status = null, $limit = 50)
{
    $sql = "SELECT q.*, c.customer_name, c.customer_code 
            FROM quotations q 
            LEFT JOIN customers c ON q.customer_id = c.id 
            WHERE q.created_by = ?";

    if ($status) {
        $sql .= " AND q.status = ?";
    }

    $sql .= " ORDER BY q.created_at DESC LIMIT ?";

    $stmt = $conn->prepare($sql);

    if ($status) {
        $stmt->bind_param("ssi", $user_id, $status, $limit);
    } else {
        $stmt->bind_param("si", $user_id, $limit);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $quotations = [];

    while ($row = $result->fetch_assoc()) {
        $quotations[] = $row;
    }

    $stmt->close();
    return $quotations;
}
?>