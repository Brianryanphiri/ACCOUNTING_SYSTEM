<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once 'includes/quotation_functions.php';

$user_id = $_SESSION['user_id'];
$page_title = "Create Quotation - AccuFlow";

// Get customers
$customers_sql = "SELECT id, customer_name, customer_code FROM customers 
                  WHERE user_id = ? AND status = 'Active' 
                  ORDER BY customer_name";
$customers_stmt = $conn->prepare($customers_sql);
$customers_stmt->bind_param("i", $user_id);
$customers_stmt->execute();
$customers = $customers_stmt->get_result();

// Get inventory items
$inventory_sql = "SELECT id, item_code, item_name, unit_price FROM inventory_items 
                  WHERE user_id = ? AND is_active = 1 
                  ORDER BY item_name";
$inventory_stmt = $conn->prepare($inventory_sql);
$inventory_stmt->bind_param("i", $user_id);
$inventory_stmt->execute();
$inventory_items = $inventory_stmt->get_result();

// Get tax rates
$tax_sql = "SELECT id, rate_name, rate FROM tax_rates WHERE is_active = 1";
$tax_stmt = $conn->prepare($tax_sql);
$tax_stmt->execute();
$tax_rates = $tax_stmt->get_result();

// Store tax rates in array for JavaScript
$tax_rates_array = [];
while ($tax = $tax_rates->fetch_assoc()) {
    $tax_rates_array[] = $tax;
}
$tax_rates_json = json_encode($tax_rates_array);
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
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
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

        .form-section {
            margin-bottom: 2rem;
        }

        .section-header {
            padding: 1.5rem;
            border-bottom: 2px solid #e5e7eb;
            margin-bottom: 1.5rem;
            background: linear-gradient(90deg, #f8fafc 0%, #f1f5f9 100%);
            border-radius: 10px 10px 0 0;
        }

        .input-group {
            margin-bottom: 1.5rem;
        }

        .input-label {
            display: block;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #374151;
            font-size: 0.95rem;
        }

        .input-field {
            width: 100%;
            padding: 0.875rem 1rem;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: white;
        }

        .input-field:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
            transform: translateY(-2px);
        }

        .item-row {
            background: linear-gradient(135deg, #f9fafb 0%, #f3f4f6 100%);
            border-radius: 12px;
            padding: 1.25rem;
            margin-bottom: 1rem;
            border: 2px solid #e5e7eb;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .item-row::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
            background: linear-gradient(180deg, #667eea 0%, #764ba2 100%);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .item-row:hover {
            border-color: #667eea;
            transform: translateX(5px);
        }

        .item-row:hover::before {
            opacity: 1;
        }

        .remove-item {
            color: #ef4444;
            cursor: pointer;
            transition: all 0.3s ease;
            padding: 0.75rem;
            border-radius: 8px;
            background: white;
            border: 2px solid #fee2e2;
        }

        .remove-item:hover {
            color: #dc2626;
            background: #fee2e2;
            transform: scale(1.1);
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
            padding: 1rem 0;
            border-bottom: 1px solid #e5e7eb;
            transition: background 0.3s ease;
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

        .quick-item-btn {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 0.75rem;
            transition: all 0.3s ease;
            text-align: left;
            width: 100%;
            cursor: pointer;
        }

        .quick-item-btn:hover {
            border-color: #667eea;
            transform: translateX(10px);
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .animate-pulse {
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% {
                transform: scale(1);
            }

            50% {
                transform: scale(1.05);
            }

            100% {
                transform: scale(1);
            }
        }

        .floating-action {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            z-index: 1000;
        }
    </style>
</head>

<body>

    <?php include '../../../includes/sidebar.php'; ?>

    <div class="main-container">
        <div class="content-wrapper">

            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-file-invoice-dollar text-blue-600 mr-3 animate-pulse"></i>Create New Quotation
                    </h1>
                    <p class="text-gray-600">Craft a professional quotation with our intuitive builder</p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="index.php" class="btn-secondary flex items-center">
                        <i class="fas fa-arrow-left mr-2"></i> Back to List
                    </a>
                </div>
            </div>

            <form action="process_quotation.php" method="POST" id="quotationForm" class="space-y-8">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Left Column: Customer & Details -->
                    <div class="lg:col-span-2 space-y-8">

                        <!-- Customer & Basic Info -->
                        <div class="card overflow-hidden">
                            <div class="section-header">
                                <div class="flex items-center">
                                    <div class="p-3 rounded-lg bg-gradient-to-br from-blue-100 to-indigo-100 mr-4">
                                        <i class="fas fa-user-tie text-blue-600 text-xl"></i>
                                    </div>
                                    <h2 class="text-xl font-bold text-gray-800">
                                        Customer Information
                                    </h2>
                                </div>
                            </div>

                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div class="input-group">
                                        <label class="input-label">
                                            <i class="fas fa-user-circle mr-2 text-blue-500"></i>Customer *
                                        </label>
                                        <select name="customer_id" required class="input-field">
                                            <option value="">Select Customer</option>
                                            <?php while ($customer = $customers->fetch_assoc()): ?>
                                                <option value="<?php echo $customer['id']; ?>">
                                                    <?php echo htmlspecialchars($customer['customer_name']); ?>
                                                    (<?php echo htmlspecialchars($customer['customer_code']); ?>)
                                                </option>
                                            <?php endwhile; ?>
                                        </select>
                                    </div>

                                    <div class="input-group">
                                        <label class="input-label">
                                            <i class="fas fa-calendar-alt mr-2 text-blue-500"></i>Quotation Date *
                                        </label>
                                        <input type="date" name="quotation_date" required
                                            value="<?php echo date('Y-m-d'); ?>" class="input-field">
                                    </div>

                                    <div class="input-group">
                                        <label class="input-label">
                                            <i class="fas fa-clock mr-2 text-blue-500"></i>Expiry Date *
                                        </label>
                                        <input type="date" name="expiry_date" required
                                            value="<?php echo date('Y-m-d', strtotime('+30 days')); ?>"
                                            class="input-field">
                                    </div>

                                    <div class="input-group">
                                        <label class="input-label">
                                            <i class="fas fa-hashtag mr-2 text-blue-500"></i>Reference Number
                                        </label>
                                        <input type="text" name="reference" placeholder="e.g., QTN-2024-001"
                                            class="input-field">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Items Section -->
                        <div class="card overflow-hidden">
                            <div class="section-header">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center">
                                        <div
                                            class="p-3 rounded-lg bg-gradient-to-br from-green-100 to-emerald-100 mr-4">
                                            <i class="fas fa-boxes text-green-600 text-xl"></i>
                                        </div>
                                        <h2 class="text-xl font-bold text-gray-800">
                                            Quotation Items
                                            <span id="itemCount" class="text-sm font-normal text-gray-500 ml-2">(1
                                                item)</span>
                                        </h2>
                                    </div>
                                    <button type="button" onclick="addItem()" id="addItemBtn"
                                        class="btn-primary flex items-center">
                                        <i class="fas fa-plus-circle mr-2"></i> Add Item
                                    </button>
                                </div>
                            </div>

                            <div class="p-6">
                                <div id="itemsContainer" class="space-y-4">
                                    <!-- First item row -->
                                    <div class="item-row" id="item-row-0">
                                        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                                            <div class="md:col-span-4">
                                                <label class="input-label">Description *</label>
                                                <input type="text" name="items[0][description]" required
                                                    placeholder="Enter item description"
                                                    class="input-field item-description" onchange="calculateTotals()">
                                            </div>
                                            <div class="md:col-span-2">
                                                <label class="input-label">Quantity *</label>
                                                <input type="number" name="items[0][quantity]" required min="0.01"
                                                    step="0.01" value="1" class="input-field item-quantity"
                                                    onchange="calculateTotals()">
                                            </div>
                                            <div class="md:col-span-2">
                                                <label class="input-label">Unit Price (MWK) *</label>
                                                <input type="number" name="items[0][unit_price]" required min="0"
                                                    step="0.01" value="0" class="input-field item-price"
                                                    onchange="calculateTotals()">
                                            </div>
                                            <div class="md:col-span-2">
                                                <label class="input-label">Tax Rate (%)</label>
                                                <select name="items[0][tax_rate]" class="input-field item-tax"
                                                    onchange="calculateTotals()">
                                                    <option value="0">0% (No Tax)</option>
                                                    <?php foreach ($tax_rates_array as $tax): ?>
                                                        <option value="<?php echo $tax['rate']; ?>">
                                                            <?php echo $tax['rate']; ?>% -
                                                            <?php echo htmlspecialchars($tax['rate_name']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="md:col-span-1">
                                                <label class="input-label">Discount %</label>
                                                <input type="number" name="items[0][discount_rate]" min="0" max="100"
                                                    step="0.01" value="0" class="input-field item-discount"
                                                    onchange="calculateTotals()">
                                            </div>
                                            <div class="md:col-span-1">
                                                <button type="button" onclick="removeItem(0)" class="remove-item w-full"
                                                    title="Remove item">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <div class="mt-3 text-sm text-gray-500">
                                            <span class="line-total-display">Line Total: MWK 0.00</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Terms & Notes -->
                        <div class="card overflow-hidden">
                            <div class="section-header">
                                <div class="flex items-center">
                                    <div class="p-3 rounded-lg bg-gradient-to-br from-purple-100 to-pink-100 mr-4">
                                        <i class="fas fa-file-contract text-purple-600 text-xl"></i>
                                    </div>
                                    <h2 class="text-xl font-bold text-gray-800">
                                        Terms & Notes
                                    </h2>
                                </div>
                            </div>

                            <div class="p-6">
                                <div class="space-y-6">
                                    <div class="input-group">
                                        <label class="input-label">
                                            <i class="fas fa-gavel mr-2 text-purple-500"></i>Terms & Conditions
                                        </label>
                                        <textarea name="terms" rows="4"
                                            placeholder="E.g., Payment due in 30 days, Delivery included, etc."
                                            class="input-field"></textarea>
                                    </div>

                                    <div class="input-group">
                                        <label class="input-label">
                                            <i class="fas fa-sticky-note mr-2 text-purple-500"></i>Notes
                                        </label>
                                        <textarea name="notes" rows="3"
                                            placeholder="Any additional information or special instructions"
                                            class="input-field"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Totals & Actions -->
                    <div class="space-y-8">

                        <!-- Totals Summary -->
                        <div class="card overflow-hidden">
                            <div class="section-header">
                                <div class="flex items-center">
                                    <div class="p-3 rounded-lg bg-gradient-to-br from-yellow-100 to-orange-100 mr-4">
                                        <i class="fas fa-calculator text-yellow-600 text-xl"></i>
                                    </div>
                                    <h2 class="text-xl font-bold text-gray-800">
                                        Quotation Summary
                                    </h2>
                                </div>
                            </div>

                            <div class="p-6">
                                <div class="totals-box">
                                    <div class="total-row">
                                        <span class="flex items-center">
                                            <i class="fas fa-receipt mr-2 text-gray-400"></i>Subtotal
                                        </span>
                                        <span id="subtotal" class="font-medium">MWK 0.00</span>
                                    </div>

                                    <div class="total-row">
                                        <span class="flex items-center">
                                            <i class="fas fa-percentage mr-2 text-red-400"></i>Discount
                                        </span>
                                        <span id="discount" class="font-medium text-red-600">MWK 0.00</span>
                                    </div>

                                    <div class="total-row">
                                        <span class="flex items-center">
                                            <i class="fas fa-balance-scale mr-2 text-green-400"></i>Tax
                                        </span>
                                        <span id="tax" class="font-medium text-green-600">MWK 0.00</span>
                                    </div>

                                    <div class="total-row">
                                        <span class="flex items-center">
                                            <i class="fas fa-shipping-fast mr-2 text-blue-400"></i>Shipping
                                        </span>
                                        <span>
                                            <input type="number" name="shipping_amount" id="shipping" min="0"
                                                step="0.01" value="0"
                                                class="w-32 text-right border-none bg-transparent font-medium"
                                                onchange="calculateTotals()">
                                        </span>
                                    </div>

                                    <div class="total-row">
                                        <span class="flex items-center">
                                            <i class="fas fa-file-invoice-dollar mr-2 text-indigo-600"></i>Total Amount
                                        </span>
                                        <span id="total" class="font-bold text-xl text-indigo-700">MWK 0.00</span>
                                    </div>
                                </div>

                                <!-- Hidden fields for calculated totals -->
                                <input type="hidden" name="subtotal" id="subtotal_hidden" value="0">
                                <input type="hidden" name="tax_amount" id="tax_hidden" value="0">
                                <input type="hidden" name="discount_amount" id="discount_hidden" value="0">
                                <input type="hidden" name="total_amount" id="total_hidden" value="0">
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="card overflow-hidden">
                            <div class="section-header">
                                <div class="flex items-center">
                                    <div class="p-3 rounded-lg bg-gradient-to-br from-red-100 to-pink-100 mr-4">
                                        <i class="fas fa-bolt text-red-600 text-xl"></i>
                                    </div>
                                    <h2 class="text-xl font-bold text-gray-800">
                                        Actions
                                    </h2>
                                </div>
                            </div>

                            <div class="p-6">
                                <div class="space-y-6">
                                    <div class="input-group">
                                        <label class="input-label">
                                            <i class="fas fa-flag mr-2 text-red-500"></i>Initial Status
                                        </label>
                                        <select name="status" class="input-field">
                                            <option value="Draft" selected>📝 Save as Draft</option>
                                            <option value="Sent">🚀 Send Immediately</option>
                                        </select>
                                    </div>

                                    <div class="grid grid-cols-1 gap-4">
                                        <button type="submit" name="action" value="save_draft" class="btn-secondary">
                                            <i class="fas fa-save mr-2"></i> Save Draft
                                        </button>

                                        <button type="submit" name="action" value="save_send" class="btn-primary">
                                            <i class="fas fa-paper-plane mr-2"></i> Save & Send Quotation
                                        </button>
                                    </div>

                                    <div class="text-center pt-4 border-t border-gray-200">
                                        <button type="button" onclick="previewQuotation()"
                                            class="text-blue-600 hover:text-blue-800 text-sm font-medium flex items-center justify-center">
                                            <i class="fas fa-eye mr-2"></i> Preview Quotation
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Items -->
                        <div class="card overflow-hidden">
                            <div class="section-header">
                                <div class="flex items-center">
                                    <div class="p-3 rounded-lg bg-gradient-to-br from-cyan-100 to-teal-100 mr-4">
                                        <i class="fas fa-bolt text-cyan-600 text-xl"></i>
                                    </div>
                                    <h2 class="text-xl font-bold text-gray-800">
                                        Quick Add Items
                                        <span class="text-sm font-normal text-gray-500 ml-2">(Click to add)</span>
                                    </h2>
                                </div>
                            </div>

                            <div class="p-6">
                                <div class="space-y-3 max-h-80 overflow-y-auto pr-2" id="quickItemsContainer">
                                    <?php
                                    $inventory_items->data_seek(0);
                                    $quickItemCount = 0;
                                    while ($item = $inventory_items->fetch_assoc()):
                                        $quickItemCount++;
                                        ?>
                                        <button type="button"
                                            onclick="addQuickItem(<?php echo htmlspecialchars(json_encode($item)); ?>)"
                                            class="quick-item-btn flex items-center justify-between group">
                                            <div class="flex items-center">
                                                <div
                                                    class="w-10 h-10 rounded-lg bg-gradient-to-br from-blue-50 to-indigo-50 flex items-center justify-center mr-3 group-hover:from-blue-100 group-hover:to-indigo-100">
                                                    <i class="fas fa-box text-blue-500"></i>
                                                </div>
                                                <div class="text-left">
                                                    <div class="font-semibold text-gray-800 group-hover:text-blue-600">
                                                        <?php echo htmlspecialchars($item['item_name']); ?></div>
                                                    <div class="text-xs text-gray-500">
                                                        <?php echo htmlspecialchars($item['item_code']); ?></div>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <div class="font-bold text-indigo-600">MWK
                                                    <?php echo number_format($item['unit_price'], 2); ?></div>
                                                <div class="text-xs text-gray-400">Click to add</div>
                                            </div>
                                        </button>
                                    <?php endwhile; ?>

                                    <?php if ($quickItemCount == 0): ?>
                                        <div class="text-center py-8 text-gray-500">
                                            <i class="fas fa-box-open text-4xl mb-4 opacity-50"></i>
                                            <p>No inventory items found</p>
                                            <p class="text-sm">Add items to inventory first</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>

            <!-- Floating Action Button -->
            <div class="floating-action">
                <button onclick="scrollToTop()" class="btn-primary p-4 rounded-full shadow-lg">
                    <i class="fas fa-arrow-up"></i>
                </button>
            </div>
        </div>
    </div>

    <script>
        // Store tax rates from PHP
        const taxRates = <?php echo $tax_rates_json; ?>;
        let itemCount = 1;

        // Format currency function
        function formatCurrency(amount) {
            return 'MWK ' + parseFloat(amount).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
        }

        // Calculate line total for an item
        function calculateLineTotal(row) {
            const quantity = parseFloat(row.querySelector('.item-quantity').value) || 0;
            const price = parseFloat(row.querySelector('.item-price').value) || 0;
            const discountRate = parseFloat(row.querySelector('.item-discount').value) || 0;
            const taxRate = parseFloat(row.querySelector('.item-tax').value) || 0;

            const lineTotal = quantity * price;
            const lineDiscount = (discountRate / 100) * lineTotal;
            const lineTotalAfterDiscount = lineTotal - lineDiscount;
            const lineTax = (taxRate / 100) * lineTotalAfterDiscount;
            const lineTotalWithTax = lineTotalAfterDiscount + lineTax;

            // Update line total display
            const lineTotalDisplay = row.querySelector('.line-total-display');
            if (lineTotalDisplay) {
                lineTotalDisplay.textContent = `Line Total: ${formatCurrency(lineTotalWithTax)}`;
            }

            return {
                lineTotal,
                lineDiscount,
                lineTax
            };
        }

        // Calculate all totals
        function calculateTotals() {
            let subtotal = 0;
            let totalDiscount = 0;
            let totalTax = 0;

            document.querySelectorAll('.item-row').forEach((row) => {
                const line = calculateLineTotal(row);
                subtotal += line.lineTotal;
                totalDiscount += line.lineDiscount;
                totalTax += line.lineTax;
            });

            const shipping = parseFloat(document.getElementById('shipping').value) || 0;
            const total = subtotal - totalDiscount + totalTax + shipping;

            // Update display
            document.getElementById('subtotal').textContent = formatCurrency(subtotal);
            document.getElementById('discount').textContent = formatCurrency(totalDiscount);
            document.getElementById('tax').textContent = formatCurrency(totalTax);
            document.getElementById('total').textContent = formatCurrency(total);

            // Update hidden fields
            document.getElementById('subtotal_hidden').value = subtotal.toFixed(2);
            document.getElementById('discount_hidden').value = totalDiscount.toFixed(2);
            document.getElementById('tax_hidden').value = totalTax.toFixed(2);
            document.getElementById('total_hidden').value = total.toFixed(2);

            // Update item count
            updateItemCount();
        }

        // Update item count display
        function updateItemCount() {
            const count = document.querySelectorAll('.item-row').length;
            document.getElementById('itemCount').textContent = `(${count} item${count !== 1 ? 's' : ''})`;
        }

        // Add new item row
        function addItem() {
            const container = document.getElementById('itemsContainer');
            const newRowId = `item-row-${itemCount}`;

            const newRow = document.createElement('div');
            newRow.className = 'item-row';
            newRow.id = newRowId;
            newRow.innerHTML = `
                <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                    <div class="md:col-span-4">
                        <label class="input-label">Description *</label>
                        <input type="text" name="items[${itemCount}][description]" required 
                               placeholder="Enter item description" 
                               class="input-field item-description" onchange="calculateTotals()">
                    </div>
                    <div class="md:col-span-2">
                        <label class="input-label">Quantity *</label>
                        <input type="number" name="items[${itemCount}][quantity]" required 
                               min="0.01" step="0.01" value="1" 
                               class="input-field item-quantity" onchange="calculateTotals()">
                    </div>
                    <div class="md:col-span-2">
                        <label class="input-label">Unit Price (MWK) *</label>
                        <input type="number" name="items[${itemCount}][unit_price]" required 
                               min="0" step="0.01" value="0" 
                               class="input-field item-price" onchange="calculateTotals()">
                    </div>
                    <div class="md:col-span-2">
                        <label class="input-label">Tax Rate (%)</label>
                        <select name="items[${itemCount}][tax_rate]" class="input-field item-tax" onchange="calculateTotals()">
                            <option value="0">0% (No Tax)</option>
                            ${taxRates.map(tax => `
                                <option value="${tax.rate}">${tax.rate}% - ${tax.rate_name}</option>
                            `).join('')}
                        </select>
                    </div>
                    <div class="md:col-span-1">
                        <label class="input-label">Discount %</label>
                        <input type="number" name="items[${itemCount}][discount_rate]" 
                               min="0" max="100" step="0.01" value="0" 
                               class="input-field item-discount" onchange="calculateTotals()">
                    </div>
                    <div class="md:col-span-1">
                        <button type="button" onclick="removeItem(${itemCount})" 
                                class="remove-item w-full" title="Remove item">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
                <div class="mt-3 text-sm text-gray-500">
                    <span class="line-total-display">Line Total: MWK 0.00</span>
                </div>
            `;

            container.appendChild(newRow);

            // Add animation
            newRow.style.opacity = '0';
            newRow.style.transform = 'translateY(20px)';
            setTimeout(() => {
                newRow.style.transition = 'all 0.5s ease';
                newRow.style.opacity = '1';
                newRow.style.transform = 'translateY(0)';
            }, 10);

            itemCount++;
            calculateTotals();

            // Scroll to new item
            newRow.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        // Add quick item from inventory
        function addQuickItem(item) {
            addItem();

            const lastRow = document.querySelector('.item-row:last-child');
            lastRow.querySelector('.item-description').value = item.item_name;
            lastRow.querySelector('.item-price').value = item.unit_price;

            // Add success animation
            lastRow.style.backgroundColor = '#f0fdf4';
            setTimeout(() => {
                lastRow.style.backgroundColor = '';
            }, 1000);

            calculateTotals();
        }

        // Remove item row
        function removeItem(rowId) {
            const row = document.getElementById(`item-row-${rowId}`);
            if (row) {
                // Check if this is the only row
                if (document.querySelectorAll('.item-row').length <= 1) {
                    alert('Cannot remove the last item. Add another item first or reset the form.');
                    return;
                }

                // Add removal animation
                row.style.transform = 'translateX(100px)';
                row.style.opacity = '0';

                setTimeout(() => {
                    row.remove();
                    calculateTotals();
                }, 300);
            }
        }

        // Preview quotation
        function previewQuotation() {
            const form = document.getElementById('quotationForm');
            const formData = new FormData(form);

            // Validate form
            const customerId = formData.get('customer_id');
            if (!customerId) {
                alert('Please select a customer first');
                form.querySelector('[name="customer_id"]').focus();
                return;
            }

            // Simple preview with current data
            const previewContent = `
                <html>
                <head>
                    <title>Quotation Preview</title>
                    <style>
                        body { font-family: 'Poppins', Arial, sans-serif; padding: 40px; background: #f8fafc; }
                        .preview-container { max-width: 800px; margin: 0 auto; background: white; padding: 50px; border-radius: 20px; box-shadow: 0 20px 60px rgba(0,0,0,0.1); }
                        .header { text-align: center; margin-bottom: 40px; padding-bottom: 30px; border-bottom: 3px solid #667eea; }
                        .company-name { font-size: 32px; font-weight: bold; color: #1f2937; margin-bottom: 10px; }
                        .title { font-size: 28px; color: #667eea; font-weight: 600; margin-bottom: 20px; }
                        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin: 30px 0; }
                        .info-item { margin-bottom: 15px; }
                        .label { font-weight: 600; color: #4b5563; }
                        .value { color: #1f2937; }
                        .items-table { width: 100%; border-collapse: collapse; margin: 30px 0; }
                        .items-table th { background: #667eea; color: white; padding: 15px; text-align: right; }
                        .items-table th:first-child { text-align: left; }
                        .items-table td { padding: 15px; border-bottom: 1px solid #e5e7eb; text-align: right; }
                        .items-table td:first-child { text-align: left; }
                        .totals { margin-top: 30px; padding-top: 20px; border-top: 2px solid #cbd5e1; }
                        .total-row { display: flex; justify-content: space-between; padding: 10px 0; }
                        .grand-total { font-size: 24px; font-weight: bold; color: #1f2937; }
                        .terms { margin-top: 40px; padding-top: 20px; border-top: 1px solid #e5e7eb; color: #6b7280; }
                        .watermark { opacity: 0.1; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); font-size: 100px; font-weight: bold; color: #667eea; }
                    </style>
                </head>
                <body>
                    <div class="watermark">PREVIEW</div>
                    <div class="preview-container">
                        <div class="header">
                            <div class="company-name">AccuFlow</div>
                            <div class="title">QUOTATION</div>
                            <div style="color: #6b7280; font-size: 14px;">This is a preview only. Submit to generate actual quotation.</div>
                        </div>
                        
                        <div class="info-grid">
                            <div>
                                <div class="info-item">
                                    <div class="label">Quotation Date:</div>
                                    <div class="value">${formData.get('quotation_date')}</div>
                                </div>
                                <div class="info-item">
                                    <div class="label">Expiry Date:</div>
                                    <div class="value">${formData.get('expiry_date')}</div>
                                </div>
                            </div>
                            <div>
                                <div class="info-item">
                                    <div class="label">Reference:</div>
                                    <div class="value">${formData.get('reference') || 'N/A'}</div>
                                </div>
                            </div>
                        </div>
                        
                        <table class="items-table">
                            <thead>
                                <tr>
                                    <th>Description</th>
                                    <th>Quantity</th>
                                    <th>Unit Price</th>
                                    <th>Discount</th>
                                    <th>Tax</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody id="preview-items">
                            </tbody>
                        </table>
                        
                        <div class="totals">
                            <div class="total-row">
                                <span>Subtotal:</span>
                                <span>${document.getElementById('subtotal').textContent}</span>
                            </div>
                            <div class="total-row">
                                <span>Discount:</span>
                                <span>${document.getElementById('discount').textContent}</span>
                            </div>
                            <div class="total-row">
                                <span>Tax:</span>
                                <span>${document.getElementById('tax').textContent}</span>
                            </div>
                            <div class="total-row">
                                <span>Shipping:</span>
                                <span>MWK ${parseFloat(document.getElementById('shipping').value || 0).toFixed(2)}</span>
                            </div>
                            <div class="total-row grand-total">
                                <span>Total Amount:</span>
                                <span>${document.getElementById('total').textContent}</span>
                            </div>
                        </div>
                        
                        ${formData.get('terms') ? `
                        <div class="terms">
                            <div style="font-weight: 600; margin-bottom: 10px; color: #374151;">Terms & Conditions:</div>
                            <div>${formData.get('terms')}</div>
                        </div>
                        ` : ''}
                    </div>
                    <script>
                        // Add items to preview
                        const itemsContainer = document.getElementById('preview-items');
                        document.querySelectorAll('.item-row').forEach((row, index) => {
                            const description = row.querySelector('.item-description').value;
                            const quantity = parseFloat(row.querySelector('.item-quantity').value) || 0;
                            const price = parseFloat(row.querySelector('.item-price').value) || 0;
                            const discount = parseFloat(row.querySelector('.item-discount').value) || 0;
                            const tax = parseFloat(row.querySelector('.item-tax').value) || 0;
                            
                            const lineTotal = quantity * price;
                            const lineDiscount = (discount / 100) * lineTotal;
                            const lineTotalAfterDiscount = lineTotal - lineDiscount;
                            const lineTax = (tax / 100) * lineTotalAfterDiscount;
                            const lineTotalWithTax = lineTotalAfterDiscount + lineTax;
                            
                            const tr = document.createElement('tr');
                            tr.innerHTML = \`
                                <td>\${description}</td>
                                <td>\${quantity}</td>
                                <td>MWK \${price.toFixed(2)}</td>
                                <td>\${discount}%</td>
                                <td>\${tax}%</td>
                                <td>MWK \${lineTotalWithTax.toFixed(2)}</td>
                            \`;
                            itemsContainer.appendChild(tr);
                        });
                    <\/script>
                </body>
                </html>
            `;

            const previewWindow = window.open('', 'quotation_preview', 'width=1000,height=800');
            previewWindow.document.write(previewContent);
            previewWindow.document.close();
        }

        // Scroll to top function
        function scrollToTop() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        // Initialize when page loads
        document.addEventListener('DOMContentLoaded', function () {
            // Calculate initial totals
            calculateTotals();

            // Add event listeners for input changes
            document.addEventListener('input', function (e) {
                if (e.target.classList.contains('item-quantity') ||
                    e.target.classList.contains('item-price') ||
                    e.target.classList.contains('item-discount') ||
                    e.target.classList.contains('item-tax')) {
                    calculateTotals();
                }
            });

            // Add Enter key support for adding items
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' && e.target.classList.contains('item-description')) {
                    e.preventDefault();
                    addItem();
                    const newRow = document.querySelector('.item-row:last-child');
                    newRow.querySelector('.item-quantity').focus();
                }
            });

            // Initialize tooltips
            const tooltips = document.querySelectorAll('[title]');
            tooltips.forEach(tooltip => {
                tooltip.addEventListener('mouseenter', function () {
                    const title = this.getAttribute('title');
                    if (title) {
                        // Create and show tooltip
                        const tooltipEl = document.createElement('div');
                        tooltipEl.className = 'fixed bg-gray-900 text-white px-3 py-2 rounded-lg text-sm z-50';
                        tooltipEl.textContent = title;
                        document.body.appendChild(tooltipEl);

                        const rect = this.getBoundingClientRect();
                        tooltipEl.style.left = (rect.left + rect.width / 2 - tooltipEl.offsetWidth / 2) + 'px';
                        tooltipEl.style.top = (rect.top - tooltipEl.offsetHeight - 5) + 'px';

                        this.setAttribute('data-tooltip-id', Date.now());
                        this.dataset.tooltipElement = tooltipEl;
                    }
                });

                tooltip.addEventListener('mouseleave', function () {
                    const tooltipEl = this.dataset.tooltipElement;
                    if (tooltipEl && tooltipEl.parentNode) {
                        tooltipEl.parentNode.removeChild(tooltipEl);
                    }
                });
            });

            console.log('Quotation form initialized successfully!');
        });

        // Form submission validation
        document.getElementById('quotationForm').addEventListener('submit', function (e) {
            const itemRows = document.querySelectorAll('.item-row');
            let hasValidItems = false;

            itemRows.forEach(row => {
                const description = row.querySelector('.item-description').value.trim();
                const quantity = parseFloat(row.querySelector('.item-quantity').value);
                const price = parseFloat(row.querySelector('.item-price').value);

                if (description && quantity > 0 && price >= 0) {
                    hasValidItems = true;
                }
            });

            if (!hasValidItems) {
                e.preventDefault();
                alert('Please add at least one valid item with description, quantity, and price.');
                return false;
            }

            const customerId = document.querySelector('[name="customer_id"]').value;
            if (!customerId) {
                e.preventDefault();
                alert('Please select a customer.');
                document.querySelector('[name="customer_id"]').focus();
                return false;
            }

            // Show loading state
            const submitButtons = document.querySelectorAll('button[type="submit"]');
            submitButtons.forEach(btn => {
                btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Processing...';
                btn.disabled = true;
            });

            return true;
        });
    </script>
</body>

</html>

<?php
$customers_stmt->close();
$inventory_stmt->close();
$tax_stmt->close();
$conn->close();
?>