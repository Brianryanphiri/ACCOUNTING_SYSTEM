<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../includes/db_connect.php';
require_once __DIR__ . '/../../includes/functions.php';

$user_id = $_SESSION['user_id'];

// Fetch vendors for dropdown - FIXED: Changed vendors_use to vendors and filter by user_id
$vendors = [];
$sql = "SELECT id, vendor_name FROM vendors WHERE user_id = ? ORDER BY vendor_name";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $vendors[] = $row;
}

// Fetch tax rates
$tax_rates = [];
$sql = "SELECT id, rate_name, rate FROM tax_rates WHERE is_active = 1 ORDER BY rate";
$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $tax_rates[] = $row;
}

// Default tax rate (16.5% VAT)
$default_tax_rate = 16.5;
foreach ($tax_rates as $rate) {
    if ($rate['rate_name'] === 'Standard VAT') {
        $default_tax_rate = $rate['rate'];
        break;
    }
}

$page_title = "Add New Bill - Accounts Payable";
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?></title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Flatpickr for datepicker -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* AP-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Cpath d='M30 30 L90 30 L90 90 L30 90 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating AP/Icons */
        .floating-icons {
            position: fixed;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.15;
            color: #667eea;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) { top: 5%; left: 8%; animation-delay: 0s; color: #667eea; font-size: 3rem; }
        .floating-icon:nth-child(2) { top: 15%; right: 12%; animation-delay: -3s; color: #764ba2; font-size: 2.8rem; }
        .floating-icon:nth-child(3) { bottom: 25%; left: 10%; animation-delay: -5s; color: #10b981; font-size: 3.2rem; }
        .floating-icon:nth-child(4) { top: 35%; right: 15%; animation-delay: -7s; color: #f59e0b; font-size: 2.6rem; }
        .floating-icon:nth-child(5) { bottom: 15%; right: 8%; animation-delay: -9s; color: #ef4444; font-size: 3rem; }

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

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Card styling */
        .ap-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border-left: 6px solid transparent;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .ap-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .ap-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
            border-radius: 0 20px 0 0;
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

        .form-input {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            width: 100%;
            font-size: 15px;
            background: white;
        }

        .form-input:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
            outline: none;
        }

        .input-container {
            position: relative;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            transition: all 0.3s ease;
            background: white;
        }

        .input-container:focus-within {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
            transform: translateY(-2px);
        }

        .input-container label {
            position: absolute;
            top: -10px;
            left: 12px;
            background: white;
            padding: 0 8px;
            font-size: 13px;
            font-weight: 600;
            color: #667eea;
            z-index: 10;
        }

        .input-container input,
        .input-container select,
        .input-container textarea {
            border: none;
            outline: none;
            width: 100%;
            background: transparent;
            font-size: 15px;
            color: #1f2937;
        }

        /* Table styling */
        .items-table {
            width: 100%;
            border-collapse: collapse;
        }

        .items-table thead {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .items-table th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .items-table tbody tr {
            border-bottom: 1px solid #e5e7eb;
            transition: all 0.2s ease;
        }

        .items-table tbody tr:hover {
            background-color: #f9fafb;
        }

        .items-table td {
            padding: 12px;
            font-size: 14px;
        }

        /* Button styling */
        .btn {
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
            border: none;
            cursor: pointer;
        }

        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #5a6fd8 0%, #6b419c 100%);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
        }

        .btn-success:hover {
            background: linear-gradient(135deg, #0da271 0%, #2d70d5 100%);
        }

        .btn-secondary {
            background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
            color: white;
        }

        .btn-secondary:hover {
            background: linear-gradient(135deg, #5a6270 0%, #3a4453 100%);
        }

        /* Amount display */
        .amount-display {
            font-size: 1.5rem;
            font-weight: bold;
            color: #1f2937;
        }

        .amount-label {
            font-size: 0.875rem;
            color: #6b7280;
            margin-bottom: 0.25rem;
        }

        /* Auto-save indicator */
        .auto-save {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: #10b981;
            color: white;
            padding: 10px 20px;
            border-radius: 25px;
            font-size: 14px;
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.3);
            z-index: 100;
            display: none;
        }

        /* Loading overlay */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.9);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            display: none;
        }

        .spinner {
            width: 50px;
            height: 50px;
            border: 5px solid #f3f3f3;
            border-top: 5px solid #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>

<body class="py-8">
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-file-invoice-dollar" title="Bills"></i>
        <i class="floating-icon fas fa-building" title="Vendors"></i>
        <i class="floating-icon fas fa-calculator" title="Calculations"></i>
        <i class="floating-icon fas fa-calendar-alt" title="Due Dates"></i>
        <i class="floating-icon fas fa-receipt" title="Receipts"></i>
    </div>
    
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="spinner"></div>
    </div>
    
    <!-- Auto-save Indicator -->
    <div class="auto-save" id="autoSaveIndicator">
        <i class="fas fa-save mr-2"></i> Draft saved successfully
    </div>
    
    <div class="container mx-auto px-4 max-w-6xl">
        <!-- Progress Steps -->
        <div class="mb-10">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center space-x-8">
                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center text-white font-bold shadow-lg">
                        1
                    </div>
                    <div class="w-12 h-12 rounded-full bg-gray-200 flex items-center justify-center text-gray-600 font-bold">
                        2
                    </div>
                    <div class="w-12 h-12 rounded-full bg-gray-200 flex items-center justify-center text-gray-600 font-bold">
                        3
                    </div>
                    <div class="w-12 h-12 rounded-full bg-gray-200 flex items-center justify-center text-gray-600 font-bold">
                        4
                    </div>
                </div>
                <div class="w-2/3 bg-gray-200 rounded-full h-3">
                    <div class="h-3 bg-gradient-to-r from-blue-500 to-blue-600 rounded-full w-1/4"></div>
                </div>
            </div>

            <div class="flex justify-between text-sm text-gray-600 font-medium">
                <span class="text-blue-600">Basic Info</span>
                <span class="text-purple-600">Bill Items</span>
                <span class="text-green-600">Tax & Total</span>
                <span class="text-orange-600">Review</span>
            </div>
        </div>

        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-file-invoice-dollar text-blue-600 mr-3"></i>Add New Bill
                </h1>
                <p class="text-gray-600">Enter vendor bill details and items</p>
            </div>
            <div class="flex items-center space-x-4">
                <button onclick="window.location.href='accounts_payable.php'"
                    class="btn bg-white border-2 border-gray-300 text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-arrow-left mr-2"></i> Back to AP
                </button>
                <div class="text-right">
                    <p class="text-sm text-gray-500">Auto-save enabled</p>
                    <p class="text-xs text-green-600"><i class="fas fa-save mr-1"></i> Draft saved</p>
                </div>
            </div>
        </div>

        <!-- Main Form -->
        <form action="process_bill.php" method="POST" class="space-y-8" id="billForm" enctype="multipart/form-data">
            <!-- Section 1: Basic Information -->
            <div class="ap-card p-8 border-l-5 border-blue-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                        <i class="fas fa-info-circle"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Basic Information</h2>
                        <p class="text-gray-600">Vendor and bill details</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-6">
                    <!-- Vendor Selection -->
                    <div class="input-container">
                        <label for="vendor_id">Vendor *</label>
                        <select id="vendor_id" name="vendor_id" required onchange="fetchVendorDetails(this.value)">
                            <option value="">Select Vendor</option>
                            <?php foreach ($vendors as $vendor): ?>
                                <option value="<?= $vendor['id'] ?>"><?= htmlspecialchars($vendor['vendor_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Bill Number -->
                    <div class="input-container">
                        <label for="bill_number">Bill Number *</label>
                        <input type="text" id="bill_number" name="bill_number" required 
                               placeholder="e.g., INV-2024-001" value="BILL-<?= date('Ymd-His') ?>">
                    </div>

                    <!-- Reference Number -->
                    <div class="input-container">
                        <label for="reference">Reference No.</label>
                        <input type="text" id="reference" name="reference" placeholder="Vendor reference number">
                    </div>

                    <!-- Bill Date -->
                    <div class="input-container">
                        <label for="bill_date">Bill Date *</label>
                        <input type="text" id="bill_date" name="bill_date" required class="datepicker"
                               value="<?= date('Y-m-d') ?>">
                    </div>

                    <!-- Due Date -->
                    <div class="input-container">
                        <label for="due_date">Due Date *</label>
                        <input type="text" id="due_date" name="due_date" required class="datepicker"
                               value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
                    </div>

                    <!-- Currency -->
                    <div class="input-container">
                        <label for="currency">Currency</label>
                        <select id="currency" name="currency">
                            <option value="MWK" selected>Malawian Kwacha (MWK)</option>
                            <option value="USD">US Dollar (USD)</option>
                            <option value="EUR">Euro (EUR)</option>
                            <option value="GBP">British Pound (GBP)</option>
                        </select>
                    </div>
                </div>

                <!-- Description -->
                <div class="mb-6">
                    <div class="input-container">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" rows="3" 
                                  placeholder="Enter bill description or notes"></textarea>
                    </div>
                </div>

                <!-- Vendor Info Display -->
                <div id="vendorInfo" class="hidden p-4 bg-blue-50 rounded-xl border border-blue-200 mb-6">
                    <div class="flex items-center mb-3">
                        <i class="fas fa-building text-blue-600 mr-3"></i>
                        <h3 class="text-lg font-semibold text-gray-800">Vendor Information</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4" id="vendorDetails">
                        <!-- Vendor details will be loaded here -->
                    </div>
                </div>

                <!-- Bill Attachment -->
                <div class="mb-6">
                    <div class="input-container">
                        <label for="bill_attachment">Bill Attachment</label>
                        <input type="file" id="bill_attachment" name="bill_attachment" accept=".pdf,.jpg,.jpeg,.png">
                        <p class="text-xs text-gray-500 mt-2">Upload scanned bill (PDF, JPG, PNG - Max 5MB)</p>
                    </div>
                </div>
            </div>

            <!-- Section 2: Bill Items -->
            <div class="ap-card p-8 border-l-5 border-purple-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                        <i class="fas fa-list-alt"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Bill Items</h2>
                        <p class="text-gray-600">Add line items to the bill</p>
                    </div>
                </div>

                <!-- Items Table -->
                <div class="overflow-x-auto rounded-xl shadow-sm mb-6">
                    <table class="items-table" id="itemsTable">
                        <thead>
                            <tr>
                                <th>Description *</th>
                                <th>Quantity</th>
                                <th>Unit Price (MWK)</th>
                                <th>Tax Rate</th>
                                <th>Line Total</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody">
                            <!-- Initial row -->
                            <tr class="item-row">
                                <td>
                                    <input type="text" class="form-input item-description" 
                                           placeholder="Item or service description" required>
                                </td>
                                <td>
                                    <input type="number" class="form-input item-quantity" 
                                           value="1" min="0" step="0.01" onchange="calculateRowTotal(this)">
                                </td>
                                <td>
                                    <input type="number" class="form-input item-price" 
                                           value="0" min="0" step="0.01" onchange="calculateRowTotal(this)">
                                </td>
                                <td>
                                    <select class="form-input item-tax" onchange="calculateRowTotal(this)">
                                        <option value="0">No Tax (0%)</option>
                                        <?php foreach ($tax_rates as $rate): ?>
                                            <option value="<?= $rate['rate'] ?>" 
                                                    <?= $rate['rate'] == $default_tax_rate ? 'selected' : '' ?>>
                                                <?= $rate['rate_name'] ?> (<?= $rate['rate'] ?>%)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input type="text" class="form-input item-total" 
                                           value="0.00" readonly>
                                    <input type="hidden" class="item-tax-amount" value="0">
                                </td>
                                <td>
                                    <button type="button" class="text-red-600 hover:text-red-800" 
                                            onclick="removeItemRow(this)" title="Remove item">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Add Item Button -->
                <div class="flex justify-center mb-6">
                    <button type="button" onclick="addItemRow()" 
                            class="btn bg-gradient-to-r from-purple-500 to-purple-600 text-white">
                        <i class="fas fa-plus mr-2"></i> Add Another Item
                    </button>
                </div>

                <!-- Quick Items -->
                <div class="mb-6 p-4 bg-purple-50 rounded-xl border border-purple-200">
                    <h3 class="text-lg font-semibold text-gray-800 mb-3">Quick Items</h3>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" onclick="addQuickItem('Consulting Services', 1, 15000)" 
                                class="px-4 py-2 bg-white border border-purple-300 text-purple-600 rounded-lg hover:bg-purple-50 text-sm">
                            Consulting (MWK 15,000/hr)
                        </button>
                        <button type="button" onclick="addQuickItem('Office Supplies', 1, 5000)" 
                                class="px-4 py-2 bg-white border border-purple-300 text-purple-600 rounded-lg hover:bg-purple-50 text-sm">
                            Office Supplies (MWK 5,000)
                        </button>
                        <button type="button" onclick="addQuickItem('Software License', 1, 120000)" 
                                class="px-4 py-2 bg-white border border-purple-300 text-purple-600 rounded-lg hover:bg-purple-50 text-sm">
                            Software License (MWK 120,000)
                        </button>
                        <button type="button" onclick="addQuickItem('Training Services', 1, 50000)" 
                                class="px-4 py-2 bg-white border border-purple-300 text-purple-600 rounded-lg hover:bg-purple-50 text-sm">
                            Training (MWK 50,000/day)
                        </button>
                    </div>
                </div>
            </div>

            <!-- Section 3: Totals & Tax -->
            <div class="ap-card p-8 border-l-5 border-green-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                        <i class="fas fa-calculator"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Totals & Tax</h2>
                        <p class="text-gray-600">Review bill amounts and taxes</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                    <!-- Amount Summary -->
                    <div>
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Amount Summary</h3>
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <span class="amount-label">Subtotal</span>
                                <span class="amount-display" id="subtotalDisplay">MWK 0.00</span>
                                <input type="hidden" id="subtotal" name="subtotal" value="0">
                            </div>
                            
                            <div class="flex justify-between items-center">
                                <span class="amount-label">Tax Amount</span>
                                <span class="amount-display text-green-600" id="taxDisplay">MWK 0.00</span>
                                <input type="hidden" id="tax_amount" name="tax_amount" value="0">
                            </div>
                            
                            <div class="pt-4 border-t border-gray-200">
                                <div class="flex justify-between items-center">
                                    <span class="amount-label font-bold text-lg">Total Amount</span>
                                    <span class="text-2xl font-bold text-blue-600" id="totalDisplay">MWK 0.00</span>
                                    <input type="hidden" id="total_amount" name="total_amount" value="0">
                                </div>
                            </div>
                        </div>

                        <!-- Tax Breakdown -->
                        <div class="mt-8">
                            <h3 class="text-lg font-semibold text-gray-800 mb-3">Tax Breakdown</h3>
                            <div id="taxBreakdown" class="space-y-2">
                                <!-- Tax breakdown will be populated here -->
                                <div class="text-gray-500 text-sm">No tax items added yet</div>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Information -->
                    <div>
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Payment Information</h3>
                        
                        <!-- Balance Due (auto-calculated) -->
                        <div class="mb-6">
                            <div class="input-container">
                                <label for="balance_due">Balance Due</label>
                                <input type="number" id="balance_due" name="balance_due" 
                                       value="0" step="0.01" readonly class="bg-gray-100">
                            </div>
                        </div>

                        <!-- Payment Terms -->
                        <div class="mb-6">
                            <div class="input-container">
                                <label for="payment_terms">Payment Terms</label>
                                <select id="payment_terms" name="payment_terms">
                                    <option value="Due on Receipt">Due on Receipt</option>
                                    <option value="Net 7" selected>Net 7 Days</option>
                                    <option value="Net 14">Net 14 Days</option>
                                    <option value="Net 30">Net 30 Days</option>
                                    <option value="Net 60">Net 60 Days</option>
                                    <option value="EOM">End of Month</option>
                                </select>
                            </div>
                        </div>

                        <!-- Status -->
                        <div class="mb-6">
                            <div class="input-container">
                                <label for="status">Status</label>
                                <select id="status" name="status">
                                    <option value="Draft" selected>Draft</option>
                                    <option value="Pending">Pending</option>
                                    <option value="Approved">Approved</option>
                                    <option value="Partially Paid">Partially Paid</option>
                                    <option value="Paid">Paid</option>
                                </select>
                            </div>
                        </div>

                        <!-- Notes -->
                        <div>
                            <div class="input-container">
                                <label for="payment_notes">Payment Notes</label>
                                <textarea id="payment_notes" name="payment_notes" rows="3" 
                                          placeholder="Any special payment instructions"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 4: Review & Submit -->
            <div class="ap-card p-8 border-l-5 border-orange-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-orange-100 to-orange-300 text-orange-700">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Review & Submit</h2>
                        <p class="text-gray-600">Final review before saving the bill</p>
                    </div>
                </div>

                <!-- Bill Summary -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Bill Summary</h3>
                        <div class="space-y-3 bg-gray-50 p-4 rounded-xl">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Bill Number:</span>
                                <span class="font-medium" id="summaryBillNumber">-</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Vendor:</span>
                                <span class="font-medium" id="summaryVendor">-</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Bill Date:</span>
                                <span class="font-medium" id="summaryBillDate">-</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Due Date:</span>
                                <span class="font-medium" id="summaryDueDate">-</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Items Count:</span>
                                <span class="font-medium" id="summaryItemsCount">0</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Amount Summary</h3>
                        <div class="space-y-3 bg-blue-50 p-4 rounded-xl">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Subtotal:</span>
                                <span class="font-medium" id="summarySubtotal">MWK 0.00</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Tax:</span>
                                <span class="font-medium text-green-600" id="summaryTax">MWK 0.00</span>
                            </div>
                            <div class="pt-3 border-t border-blue-200">
                                <div class="flex justify-between">
                                    <span class="text-gray-800 font-bold">Total:</span>
                                    <span class="text-xl font-bold text-blue-600" id="summaryTotal">MWK 0.00</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="flex justify-between items-center pt-6 border-t border-gray-200">
                    <div class="text-sm text-gray-500">
                        <i class="fas fa-shield-alt mr-2"></i> All bill data is encrypted and secure
                    </div>

                    <div class="flex gap-4">
                        <button type="button" onclick="saveAsDraft()"
                                class="btn bg-gradient-to-r from-gray-500 to-gray-600 text-white">
                            <i class="fas fa-save mr-2"></i> Save as Draft
                        </button>

                        <button type="submit"
                                class="btn btn-success">
                            <i class="fas fa-check-circle mr-2"></i> Save Bill & Continue
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Hidden fields for items data -->
    <div id="itemsData" style="display: none;"></div>

    <!-- JavaScript Libraries -->
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    
    <script>
        // Initialize date pickers
        flatpickr('.datepicker', {
            dateFormat: 'Y-m-d',
            allowInput: true
        });

        // Item counter
        let itemCounter = 1;

        // Format currency
        function formatCurrency(amount) {
            return 'MWK ' + parseFloat(amount).toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        // Calculate row total
        function calculateRowTotal(input) {
            const row = input.closest('.item-row');
            const quantity = parseFloat(row.querySelector('.item-quantity').value) || 0;
            const price = parseFloat(row.querySelector('.item-price').value) || 0;
            const taxRate = parseFloat(row.querySelector('.item-tax').value) || 0;
            
            const subtotal = quantity * price;
            const taxAmount = subtotal * (taxRate / 100);
            const total = subtotal + taxAmount;
            
            row.querySelector('.item-total').value = formatCurrency(total);
            row.querySelector('.item-tax-amount').value = taxAmount.toFixed(2);
            
            updateTotals();
        }

        // Add new item row
        function addItemRow() {
            const tbody = document.getElementById('itemsBody');
            const newRow = document.createElement('tr');
            newRow.className = 'item-row';
            newRow.innerHTML = `
                <td>
                    <input type="text" class="form-input item-description" 
                           placeholder="Item or service description" required>
                </td>
                <td>
                    <input type="number" class="form-input item-quantity" 
                           value="1" min="0" step="0.01" onchange="calculateRowTotal(this)">
                </td>
                <td>
                    <input type="number" class="form-input item-price" 
                           value="0" min="0" step="0.01" onchange="calculateRowTotal(this)">
                </td>
                <td>
                    <select class="form-input item-tax" onchange="calculateRowTotal(this)">
                        <option value="0">No Tax (0%)</option>
                        <?php foreach ($tax_rates as $rate): ?>
                            <option value="<?= $rate['rate'] ?>" 
                                    <?= $rate['rate'] == $default_tax_rate ? 'selected' : '' ?>>
                                <?= $rate['rate_name'] ?> (<?= $rate['rate'] ?>%)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td>
                    <input type="text" class="form-input item-total" 
                           value="MWK 0.00" readonly>
                    <input type="hidden" class="item-tax-amount" value="0">
                </td>
                <td>
                    <button type="button" class="text-red-600 hover:text-red-800" 
                            onclick="removeItemRow(this)" title="Remove item">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            `;
            tbody.appendChild(newRow);
            itemCounter++;
            updateSummary();
        }

        // Add quick item
        function addQuickItem(description, quantity, price) {
            const tbody = document.getElementById('itemsBody');
            const newRow = document.createElement('tr');
            newRow.className = 'item-row';
            newRow.innerHTML = `
                <td>
                    <input type="text" class="form-input item-description" 
                           value="${description}" required>
                </td>
                <td>
                    <input type="number" class="form-input item-quantity" 
                           value="${quantity}" min="0" step="0.01" onchange="calculateRowTotal(this)">
                </td>
                <td>
                    <input type="number" class="form-input item-price" 
                           value="${price}" min="0" step="0.01" onchange="calculateRowTotal(this)">
                </td>
                <td>
                    <select class="form-input item-tax" onchange="calculateRowTotal(this)">
                        <option value="0">No Tax (0%)</option>
                        <?php foreach ($tax_rates as $rate): ?>
                            <option value="<?= $rate['rate'] ?>" 
                                    <?= $rate['rate'] == $default_tax_rate ? 'selected' : '' ?>>
                                <?= $rate['rate_name'] ?> (<?= $rate['rate'] ?>%)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td>
                    <input type="text" class="form-input item-total" 
                           value="MWK 0.00" readonly>
                    <input type="hidden" class="item-tax-amount" value="0">
                </td>
                <td>
                    <button type="button" class="text-red-600 hover:text-red-800" 
                            onclick="removeItemRow(this)" title="Remove item">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            `;
            tbody.appendChild(newRow);
            itemCounter++;
            
            // Trigger calculation for the new row
            const priceInput = newRow.querySelector('.item-price');
            calculateRowTotal(priceInput);
            updateSummary();
        }

        // Remove item row
        function removeItemRow(button) {
            const row = button.closest('.item-row');
            if (document.querySelectorAll('.item-row').length > 1) {
                row.remove();
                updateTotals();
                updateSummary();
            } else {
                alert('At least one item is required');
            }
        }

        // Update all totals
        function updateTotals() {
            let subtotal = 0;
            let totalTax = 0;
            let totalAmount = 0;
            
            const taxBreakdown = {};
            
            // Calculate totals from all rows
            document.querySelectorAll('.item-row').forEach(row => {
                const quantity = parseFloat(row.querySelector('.item-quantity').value) || 0;
                const price = parseFloat(row.querySelector('.item-price').value) || 0;
                const taxRate = parseFloat(row.querySelector('.item-tax').value) || 0;
                const taxAmount = parseFloat(row.querySelector('.item-tax-amount').value) || 0;
                
                const rowSubtotal = quantity * price;
                subtotal += rowSubtotal;
                totalTax += taxAmount;
                
                // Add to tax breakdown
                if (taxRate > 0) {
                    if (!taxBreakdown[taxRate]) {
                        taxBreakdown[taxRate] = 0;
                    }
                    taxBreakdown[taxRate] += taxAmount;
                }
            });
            
            totalAmount = subtotal + totalTax;
            
            // Update display
            document.getElementById('subtotalDisplay').textContent = formatCurrency(subtotal);
            document.getElementById('subtotal').value = subtotal.toFixed(2);
            
            document.getElementById('taxDisplay').textContent = formatCurrency(totalTax);
            document.getElementById('tax_amount').value = totalTax.toFixed(2);
            
            document.getElementById('totalDisplay').textContent = formatCurrency(totalAmount);
            document.getElementById('total_amount').value = totalAmount.toFixed(2);
            
            // Update balance due
            document.getElementById('balance_due').value = totalAmount.toFixed(2);
            
            // Update tax breakdown
            updateTaxBreakdown(taxBreakdown);
            
            // Update summary
            updateSummary();
        }

        // Update tax breakdown display
        function updateTaxBreakdown(taxBreakdown) {
            const container = document.getElementById('taxBreakdown');
            container.innerHTML = '';
            
            if (Object.keys(taxBreakdown).length === 0) {
                container.innerHTML = '<div class="text-gray-500 text-sm">No tax items added yet</div>';
                return;
            }
            
            for (const [rate, amount] of Object.entries(taxBreakdown)) {
                const div = document.createElement('div');
                div.className = 'flex justify-between text-sm';
                div.innerHTML = `
                    <span class="text-gray-600">${rate}% Tax:</span>
                    <span class="font-medium">${formatCurrency(amount)}</span>
                `;
                container.appendChild(div);
            }
        }

        // Update summary section
        function updateSummary() {
            // Bill number
            const billNumber = document.getElementById('bill_number').value;
            document.getElementById('summaryBillNumber').textContent = billNumber || '-';
            
            // Vendor
            const vendorSelect = document.getElementById('vendor_id');
            const vendorName = vendorSelect.options[vendorSelect.selectedIndex]?.text || '-';
            document.getElementById('summaryVendor').textContent = vendorName;
            
            // Dates
            document.getElementById('summaryBillDate').textContent = 
                document.getElementById('bill_date').value || '-';
            document.getElementById('summaryDueDate').textContent = 
                document.getElementById('due_date').value || '-';
            
            // Items count
            const itemCount = document.querySelectorAll('.item-row').length;
            document.getElementById('summaryItemsCount').textContent = itemCount;
            
            // Amounts
            document.getElementById('summarySubtotal').textContent = 
                document.getElementById('subtotalDisplay').textContent;
            document.getElementById('summaryTax').textContent = 
                document.getElementById('taxDisplay').textContent;
            document.getElementById('summaryTotal').textContent = 
                document.getElementById('totalDisplay').textContent;
        }

        // Fetch vendor details
        function fetchVendorDetails(vendorId) {
            if (!vendorId) {
                document.getElementById('vendorInfo').classList.add('hidden');
                updateSummary();
                return;
            }
            
            // In a real app, you would fetch this via AJAX
            // For now, we'll simulate with the vendors data
            const vendors = <?= json_encode($vendors) ?>;
            const vendor = vendors.find(v => v.id == vendorId);
            
            if (vendor) {
                document.getElementById('vendorInfo').classList.remove('hidden');
                
                // Fetch additional vendor details (in real app, this would be an AJAX call)
                // For demonstration, we'll use placeholder data
                const vendorDetails = `
                    <div>
                        <p class="text-xs text-gray-500">Contact</p>
                        <p class="font-medium">${vendor.vendor_name}</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500">Payment Terms</p>
                        <p class="font-medium">Net 30 Days</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500">Last Bill</p>
                        <p class="font-medium">MWK 150,000.00</p>
                    </div>
                `;
                
                document.getElementById('vendorDetails').innerHTML = vendorDetails;
            }
            
            updateSummary();
        }

        // Save as draft
        function saveAsDraft() {
            showLoading();
            
            // Collect form data
            const formData = new FormData(document.getElementById('billForm'));
            
            // Add items data
            const items = [];
            document.querySelectorAll('.item-row').forEach((row, index) => {
                items.push({
                    description: row.querySelector('.item-description').value,
                    quantity: row.querySelector('.item-quantity').value,
                    unit_price: row.querySelector('.item-price').value,
                    tax_rate: row.querySelector('.item-tax').value,
                    line_total: row.querySelector('.item-total').value.replace('MWK ', '').replace(/,/g, ''),
                    tax_amount: row.querySelector('.item-tax-amount').value
                });
            });
            
            formData.append('items', JSON.stringify(items));
            formData.append('save_as_draft', '1');
            
            // In a real app, you would send this to your server
            console.log('Saving draft:', Object.fromEntries(formData));
            
            // Simulate API call
            setTimeout(() => {
                hideLoading();
                showAutoSave();
                alert('Draft saved successfully!');
            }, 1000);
        }

        // Form submission
        document.getElementById('billForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            // Validate form
            if (!validateForm()) {
                return;
            }
            
            showLoading();
            
            // Prepare items data for submission
            const itemsData = [];
            document.querySelectorAll('.item-row').forEach((row, index) => {
                itemsData.push({
                    description: row.querySelector('.item-description').value,
                    quantity: row.querySelector('.item-quantity').value,
                    unit_price: row.querySelector('.item-price').value,
                    tax_rate: row.querySelector('.item-tax').value
                });
            });
            
            // Store items in hidden div for form submission
            document.getElementById('itemsData').innerHTML = '';
            itemsData.forEach((item, index) => {
                const div = document.createElement('div');
                div.innerHTML = `
                    <input type="hidden" name="items[${index}][description]" value="${item.description}">
                    <input type="hidden" name="items[${index}][quantity]" value="${item.quantity}">
                    <input type="hidden" name="items[${index}][unit_price]" value="${item.unit_price}">
                    <input type="hidden" name="items[${index}][tax_rate]" value="${item.tax_rate}">
                `;
                document.getElementById('itemsData').appendChild(div);
            });
            
            // Submit form
            this.submit();
        });

        // Form validation
        function validateForm() {
            // Check vendor
            const vendorId = document.getElementById('vendor_id').value;
            if (!vendorId) {
                alert('Please select a vendor');
                document.getElementById('vendor_id').focus();
                return false;
            }
            
            // Check bill number
            const billNumber = document.getElementById('bill_number').value;
            if (!billNumber.trim()) {
                alert('Please enter a bill number');
                document.getElementById('bill_number').focus();
                return false;
            }
            
            // Check dates
            const billDate = document.getElementById('bill_date').value;
            const dueDate = document.getElementById('due_date').value;
            if (!billDate || !dueDate) {
                alert('Please select both bill date and due date');
                return false;
            }
            
            // Check items
            const items = document.querySelectorAll('.item-row');
            let hasValidItems = false;
            items.forEach(row => {
                const description = row.querySelector('.item-description').value;
                const quantity = parseFloat(row.querySelector('.item-quantity').value);
                const price = parseFloat(row.querySelector('.item-price').value);
                
                if (description.trim() && quantity > 0 && price > 0) {
                    hasValidItems = true;
                }
            });
            
            if (!hasValidItems) {
                alert('Please add at least one valid item with description, quantity, and price');
                return false;
            }
            
            return true;
        }

        // Show/hide loading
        function showLoading() {
            document.getElementById('loadingOverlay').style.display = 'flex';
        }

        function hideLoading() {
            document.getElementById('loadingOverlay').style.display = 'none';
        }

        // Show auto-save indicator
        function showAutoSave() {
            const indicator = document.getElementById('autoSaveIndicator');
            indicator.style.display = 'block';
            setTimeout(() => {
                indicator.style.display = 'none';
            }, 3000);
        }

        // Initialize totals
        document.addEventListener('DOMContentLoaded', function() {
            updateTotals();
            updateSummary();
            
            // Auto-save every 30 seconds
            setInterval(() => {
                if (document.getElementById('vendor_id').value) {
                    saveAsDraft();
                }
            }, 30000);
            
            // Update summary when inputs change
            const inputs = ['bill_number', 'vendor_id', 'bill_date', 'due_date'];
            inputs.forEach(id => {
                document.getElementById(id).addEventListener('change', updateSummary);
            });
        });

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey || e.metaKey) {
                switch(e.key) {
                    case 's':
                        e.preventDefault();
                        saveAsDraft();
                        break;
                    case 'Enter':
                        if (e.target.classList.contains('item-description')) {
                            e.preventDefault();
                            addItemRow();
                            // Focus on new row's description field
                            const newRow = document.querySelector('.item-row:last-child');
                            newRow.querySelector('.item-description').focus();
                        }
                        break;
                }
            }
        });
    </script>

</body>

</html>