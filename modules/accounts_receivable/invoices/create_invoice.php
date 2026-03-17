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
require_once __DIR__ . '/../includes/ar_validation.php';

$user_id = $_SESSION['user_id'];
$page_title = "Create Invoice - Mwambo Accounts";

// Get customers for dropdown - FIXED: Filter by user_id
$customers = [];
$stmt = $conn->prepare("SELECT id, customer_name, customer_code, contact_person, email, phone, credit_limit, address 
                        FROM customers 
                        WHERE user_id = ? AND status = 'Active' 
                        ORDER BY customer_name");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $customers[] = $row;
}
$stmt->close();

// Get payment terms
$payment_terms = [];
try {
    $stmt = $conn->prepare("SELECT * FROM payment_terms 
                            WHERE user_id = ? OR user_id = 0 OR is_default = 1 
                            ORDER BY is_default DESC, days");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $payment_terms[] = $row;
    }
    $stmt->close();
} catch (Exception $e) {
    $payment_terms = [
        ['id' => 1, 'term_name' => 'Net 30 Days', 'term_code' => 'NET_30', 'days' => 30, 'description' => 'Payment due in 30 days', 'is_default' => 1],
        ['id' => 2, 'term_name' => 'Due on Receipt', 'term_code' => 'DUE_ON_RECEIPT', 'days' => 0, 'description' => 'Payment due immediately', 'is_default' => 0],
        ['id' => 3, 'term_name' => 'Net 15 Days', 'term_code' => 'NET_15', 'days' => 15, 'description' => 'Payment due in 15 days', 'is_default' => 0],
        ['id' => 4, 'term_name' => 'Net 45 Days', 'term_code' => 'NET_45', 'days' => 45, 'description' => 'Payment due in 45 days', 'is_default' => 0],
        ['id' => 5, 'term_name' => 'Net 60 Days', 'term_code' => 'NET_60', 'days' => 60, 'description' => 'Payment due in 60 days', 'is_default' => 0]
    ];
}

// Get tax rates
$tax_rates = [];
try {
    $stmt = $conn->prepare("SELECT * FROM tax_rates WHERE (user_id = ? OR user_id = 0) AND is_active = 1 ORDER BY rate");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows == 0) {
        $tax_rates = [
            ['id' => 1, 'rate_name' => 'Zero Rated', 'rate' => 0.00, 'code' => 'ZERO'],
            ['id' => 2, 'rate_name' => 'Standard VAT', 'rate' => 16.50, 'code' => 'VAT16'],
            ['id' => 3, 'rate_name' => 'Reduced Rate', 'rate' => 8.00, 'code' => 'VAT8']
        ];
    } else {
        while ($row = $result->fetch_assoc()) {
            $tax_rates[] = $row;
        }
    }
    $stmt->close();
} catch (Exception $e) {
    $tax_rates = [
        ['id' => 1, 'rate_name' => 'Zero Rated', 'rate' => 0.00, 'code' => 'ZERO'],
        ['id' => 2, 'rate_name' => 'Standard VAT', 'rate' => 16.50, 'code' => 'VAT16'],
        ['id' => 3, 'rate_name' => 'Reduced Rate', 'rate' => 8.00, 'code' => 'VAT8']
    ];
}

// Get products/items
$products = [];
try {
    $stmt = $conn->prepare("SELECT id, item_code, item_name, unit_price, description, tax_rate, unit_of_measure 
                            FROM inventory_items 
                            WHERE user_id = ? AND is_active = 1 
                            ORDER BY item_name");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
    $stmt->close();
} catch (Exception $e) {
    // Sample products if table doesn't exist
    $products = [
        ['id' => 1, 'item_code' => 'SERV-001', 'item_name' => 'Consulting Services', 'unit_price' => 15000.00, 'description' => 'Professional consulting per hour', 'tax_rate' => 16.5, 'unit_of_measure' => 'Hour'],
        ['id' => 2, 'item_code' => 'SERV-002', 'item_name' => 'Web Development', 'unit_price' => 250000.00, 'description' => 'Custom website development', 'tax_rate' => 16.5, 'unit_of_measure' => 'Project'],
        ['id' => 3, 'item_code' => 'SERV-003', 'item_name' => 'Training Session', 'unit_price' => 50000.00, 'description' => 'Employee training per day', 'tax_rate' => 0, 'unit_of_measure' => 'Day'],
        ['id' => 4, 'item_code' => 'SERV-004', 'item_name' => 'Software License', 'unit_price' => 120000.00, 'description' => 'Annual software license', 'tax_rate' => 16.5, 'unit_of_measure' => 'Year'],
        ['id' => 5, 'item_code' => 'SERV-005', 'item_name' => 'Maintenance Support', 'unit_price' => 75000.00, 'description' => 'Monthly maintenance', 'tax_rate' => 16.5, 'unit_of_measure' => 'Month']
    ];
}

// Generate invoice number using function from ar_functions.php
$invoice_number = generateInvoiceNumber($user_id, $conn);

// Display any messages
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);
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

        /* Invoice-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='150' height='150' viewBox='0 0 150 150' xmlns='http://www.w3.org/2000/svg' opacity='0.05'%3E%3Cpath d='M75 20 L130 75 L75 130 L20 75 Z' fill='none' stroke='%2310b981' stroke-width='2'/%3E%3Cpath d='M75 50 L100 75 L75 100 L50 75 Z' fill='none' stroke='%233b82f6' stroke-width='1.5'/%3E%3Ccircle cx='75' cy='75' r='15' fill='none' stroke='%23f59e0b' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 150px;
            z-index: -1;
        }

        /* Floating Invoice Icons */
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

        /* Invoice Form Sections */
        .invoice-section {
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

        .invoice-section::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

        .invoice-section:hover {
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

        /* Step Progress */
        .step-progress {
            height: 10px;
            background: linear-gradient(90deg, #10b981 0%, #3b82f6 100%);
            border-radius: 5px;
            transition: width 0.5s ease;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .step-indicator {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            background: #e5e7eb;
            color: #6b7280;
            transition: all 0.3s ease;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            border: 3px solid white;
            cursor: pointer;
        }

        .step-indicator.active {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
            transform: scale(1.15);
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
        }

        .step-indicator.completed {
            background: #3b82f6;
            color: white;
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.4);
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

        /* Item Rows - FIXED Layout */
        .item-row {
            background: linear-gradient(135deg, #f8fafc, #f1f5f9);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .item-row::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: linear-gradient(to bottom, #10b981, #3b82f6);
        }

        .item-row:hover {
            transform: translateX(5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            border-color: #10b981;
        }

        .item-actions {
            position: absolute;
            top: 15px;
            right: 15px;
            display: flex;
            gap: 10px;
            opacity: 1;
            transition: opacity 0.3s ease;
        }

        .item-row:hover .item-actions {
            opacity: 1;
        }

        /* Item Input Fields */
        .item-input {
            background: transparent;
            border: none;
            outline: none;
            width: 100%;
            padding: 8px 0;
            font-size: 14px;
            color: #1f2937;
        }

        .item-input:focus {
            outline: none;
            box-shadow: none;
        }

        .item-total-display {
            font-weight: 600;
            color: #10b981;
            font-size: 14px;
            padding: 8px 0;
            text-align: right;
            min-width: 80px;
        }

        /* Product Search Container */
        .product-search-container {
            position: relative;
            margin-bottom: 25px;
        }

        .product-search-input {
            width: 100%;
            padding: 16px 50px 16px 20px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 15px;
            background: white;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        .product-search-input:focus {
            border-color: #10b981;
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.15);
            transform: translateY(-2px);
            outline: none;
        }

        .product-search-icon {
            position: absolute;
            right: 20px;
            top: 50%;
            transform: translateY(-50%);
            color: #6b7280;
            font-size: 18px;
        }

        .product-suggestions {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            margin-top: 8px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
            z-index: 1000;
            max-height: 300px;
            overflow-y: auto;
            display: none;
        }

        .product-suggestion {
            padding: 12px 20px;
            border-bottom: 1px solid #f3f4f6;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .product-suggestion:hover {
            background: #f0fdf4;
            transform: translateX(5px);
        }

        .product-suggestion.selected {
            background: rgba(16, 185, 129, 0.1);
            border-left: 3px solid #10b981;
        }

        .product-info {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .product-name {
            font-weight: 600;
            color: #1f2937;
        }

        .product-code {
            font-size: 12px;
            color: #6b7280;
            background: #f3f4f6;
            padding: 2px 8px;
            border-radius: 4px;
            margin-top: 4px;
        }

        .product-price {
            font-weight: 700;
            color: #10b981;
            font-size: 14px;
        }

        /* Totals Display - FIXED Positioning */
        .totals-display {
            background: linear-gradient(135deg, #10b981, #3b82f6);
            color: white;
            border-radius: 16px;
            padding: 25px;
            margin-top: 20px;
            box-shadow: 0 15px 35px rgba(16, 185, 129, 0.3);
            position: relative;
            overflow: hidden;
            z-index: 10;
        }

        .totals-display::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 1px, transparent 1px);
            background-size: 20px 20px;
            opacity: 0.2;
        }

        /* Totals Input Fields */
        .total-input {
            background: transparent;
            border: 1px solid rgba(255, 255, 255, 0.3);
            border-radius: 8px;
            color: white;
            padding: 4px 8px;
            width: 100px;
            text-align: center;
        }

        .total-input:focus {
            outline: none;
            border-color: white;
            box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.2);
        }

        .total-input::-webkit-inner-spin-button,
        .total-input::-webkit-outer-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }

        /* Customer Info Card */
        .customer-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            border: 2px solid #e5e7eb;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .customer-card::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #10b981, #3b82f6);
        }

        .customer-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1);
            border-color: #10b981;
        }

        /* Payment Terms */
        .payment-term-option {
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 20px;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-bottom: 15px;
        }

        .payment-term-option:hover {
            border-color: #10b981;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
        }

        .payment-term-option.selected {
            border-color: #10b981;
            background: rgba(16, 185, 129, 0.05);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1);
        }

        /* Delivery Options */
        .delivery-option {
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 20px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .delivery-option:hover {
            border-color: #3b82f6;
            transform: translateY(-2px);
        }

        .delivery-option.selected {
            border-color: #3b82f6;
            background: rgba(59, 130, 246, 0.05);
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

        /* Action Buttons */
        .action-btn {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            background: transparent;
            color: #6b7280;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .action-btn:hover {
            background: #f3f4f6;
            color: #1f2937;
        }

        .action-btn.duplicate:hover {
            color: #3b82f6;
            background: rgba(59, 130, 246, 0.1);
        }

        .action-btn.delete:hover {
            color: #ef4444;
            background: rgba(239, 68, 68, 0.1);
        }

        /* Print Preview */
        .print-preview {
            background: white;
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            border: 1px solid #e5e7eb;
            margin-top: 20px;
            display: none;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .item-row {
                padding: 15px;
            }

            .item-row .grid {
                display: grid;
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .item-actions {
                position: relative;
                top: 0;
                right: 0;
                justify-content: flex-end;
                margin-top: 10px;
                opacity: 1;
            }

            .form-input-container {
                padding: 12px;
            }

            .step-indicator {
                width: 40px;
                height: 40px;
                font-size: 14px;
            }

            .section-icon {
                width: 45px;
                height: 45px;
                font-size: 1.5rem;
            }
        }

        /* Grid Layout Fixes */
        .items-header {
            display: grid;
            grid-template-columns: 5fr 2fr 2fr 2fr 1fr;
            gap: 15px;
            padding: 0 20px 10px;
            font-weight: 600;
            color: #4b5563;
            border-bottom: 2px solid #e5e7eb;
            margin-bottom: 15px;
        }

        @media (max-width: 1024px) {
            .items-header {
                grid-template-columns: 4fr 2fr 2fr 2fr 1fr;
            }
        }

        @media (max-width: 768px) {
            .items-header {
                display: none;
            }
        }
    </style>
</head>

<body class="py-8">

    <!-- Floating Background Icons -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-file-invoice-dollar" title="Invoice"></i>
        <i class="floating-icon fas fa-hand-holding-usd" title="Payment"></i>
        <i class="floating-icon fas fa-calculator" title="Calculation"></i>
        <i class="floating-icon fas fa-receipt" title="Receipt"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
    </div>

    <div class="container mx-auto px-4 max-w-7xl">

        <!-- Header Section -->
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-8">
            <div class="mb-4 md:mb-0">
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-file-invoice-dollar text-green-600 mr-3"></i>Create New Invoice
                </h1>
                <p class="text-gray-600">Transform your sales into professional invoices in minutes</p>
            </div>
            <div class="flex items-center space-x-4">
                <div class="text-right">
                    <p class="text-sm text-gray-500">Auto-save enabled</p>
                    <p class="text-xs text-green-600"><i class="fas fa-save mr-1"></i> Last saved: Just now</p>
                </div>
                <a href="../accounts_receivable.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to AR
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

        <!-- Step Progress -->
        <div class="invoice-section p-6 mb-8">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center space-x-6">
                    <div class="step-indicator active" data-step="1">1</div>
                    <div class="step-indicator" data-step="2">2</div>
                    <div class="step-indicator" data-step="3">3</div>
                    <div class="step-indicator" data-step="4">4</div>
                </div>
                <div class="w-2/3 bg-gray-200 rounded-full h-3">
                    <div class="step-progress w-1/4" id="progressBar"></div>
                </div>
            </div>

            <div class="flex justify-between text-sm font-medium">
                <span class="text-green-600">Customer Details</span>
                <span class="text-blue-600">Invoice Items</span>
                <span class="text-purple-600">Payment Terms</span>
                <span class="text-orange-600">Review & Submit</span>
            </div>
        </div>

        <!-- Main Form -->
        <form action="process_invoice.php" method="POST" id="invoiceForm" enctype="multipart/form-data">
            <input type="hidden" name="payment_terms" id="paymentTermsInput">
            <input type="hidden" name="totals" id="totalsInput">
            <input type="hidden" name="action" id="formAction" value="save_approve">

            <!-- Step 1: Customer Details -->
            <div class="invoice-section p-8 border-l-5 border-green-500" id="step1">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Customer Details</h2>
                        <p class="text-gray-600">Select customer and basic invoice information</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

                    <!-- Left Column: Customer Selection -->
                    <div class="lg:col-span-2">
                        <div class="form-input-container">
                            <label for="customer_id">Select Customer *</label>
                            <select id="customer_id" name="customer_id" required class="form-select">
                                <option value="">Choose a customer...</option>
                                <?php foreach ($customers as $customer): ?>
                                    <option value="<?php echo $customer['id']; ?>"
                                        data-email="<?php echo htmlspecialchars($customer['email']); ?>"
                                        data-phone="<?php echo htmlspecialchars($customer['phone']); ?>"
                                        data-contact="<?php echo htmlspecialchars($customer['contact_person']); ?>"
                                        data-address="<?php echo htmlspecialchars($customer['address'] ?? ''); ?>"
                                        data-credit="<?php echo $customer['credit_limit']; ?>">
                                        <?php echo htmlspecialchars($customer['customer_name']); ?>
                                        (<?php echo $customer['customer_code'] ?? 'N/A'; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-6">
                            <div class="form-input-container">
                                <label for="invoice_number">Invoice Number *</label>
                                <input type="text" id="invoice_number" name="invoice_number"
                                    value="<?php echo htmlspecialchars($invoice_number); ?>" required readonly
                                    class="bg-gray-50">
                            </div>

                            <div class="form-input-container">
                                <label for="invoice_date">Invoice Date *</label>
                                <input type="date" id="invoice_date" name="invoice_date"
                                    value="<?php echo date('Y-m-d'); ?>" required>
                            </div>

                            <div class="form-input-container">
                                <label for="due_date">Due Date *</label>
                                <input type="date" id="due_date" name="due_date"
                                    value="<?php echo date('Y-m-d', strtotime('+30 days')); ?>" required>
                            </div>

                            <div class="form-input-container">
                                <label for="reference">Reference/PO Number</label>
                                <input type="text" id="reference" name="reference" placeholder="e.g., PO-2024-001">
                            </div>

                            <div class="form-input-container">
                                <label for="currency">Currency *</label>
                                <select id="currency" name="currency" required class="form-select">
                                    <option value="MWK" selected>Malawian Kwacha (MWK)</option>
                                    <option value="USD">US Dollar (USD)</option>
                                    <option value="EUR">Euro (EUR)</option>
                                    <option value="GBP">British Pound (GBP)</option>
                                </select>
                            </div>
                        </div>

                        <div class="mt-6">
                            <label class="block text-sm font-medium text-gray-700 mb-2">Invoice Description</label>
                            <div class="form-input-container">
                                <textarea id="description" name="description" rows="3"
                                    placeholder="Describe what this invoice is for..." class="resize-none"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Customer Preview -->
                    <div>
                        <div class="customer-card">
                            <div class="text-center mb-4">
                                <div
                                    class="w-16 h-16 rounded-full bg-gradient-to-br from-green-100 to-blue-100 flex items-center justify-center mx-auto mb-3">
                                    <i class="fas fa-user text-green-600 text-xl"></i>
                                </div>
                                <h3 class="font-bold text-gray-800" id="customerPreviewName">Customer Name</h3>
                                <p class="text-sm text-gray-500" id="customerPreviewCode">Code: -</p>
                            </div>

                            <div class="space-y-3 mt-6">
                                <div class="flex items-center text-sm">
                                    <i class="fas fa-envelope text-gray-400 mr-3 w-5"></i>
                                    <span id="customerPreviewEmail">No email</span>
                                </div>
                                <div class="flex items-center text-sm">
                                    <i class="fas fa-phone text-gray-400 mr-3 w-5"></i>
                                    <span id="customerPreviewPhone">No phone</span>
                                </div>
                                <div class="flex items-center text-sm">
                                    <i class="fas fa-user-tag text-gray-400 mr-3 w-5"></i>
                                    <span id="customerPreviewContact">No contact person</span>
                                </div>
                                <div class="flex items-center text-sm">
                                    <i class="fas fa-map-marker-alt text-gray-400 mr-3 w-5"></i>
                                    <span id="customerPreviewAddress">No address</span>
                                </div>
                            </div>

                            <div class="mt-6 pt-4 border-t border-gray-100">
                                <div class="flex justify-between text-sm mb-2">
                                    <span class="text-gray-600">Credit Limit:</span>
                                    <span class="font-semibold" id="customerCredit">Unlimited</span>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-600">Current Balance:</span>
                                    <span class="font-semibold" id="customerBalance">MWK 0.00</span>
                                </div>
                                <div class="mt-4 p-3 bg-blue-50 rounded-lg">
                                    <div class="flex justify-between text-sm">
                                        <span class="text-blue-700">Available Credit:</span>
                                        <span class="font-bold text-green-600" id="availableCredit">MWK 0.00</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            class="mt-6 p-4 bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl border border-blue-200">
                            <h4 class="font-semibold text-blue-800 mb-2 flex items-center">
                                <i class="fas fa-lightbulb mr-2"></i> Quick Tip
                            </h4>
                            <p class="text-sm text-blue-700">
                                All invoices are automatically posted to General Ledger and update AR Aging reports.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Navigation -->
                <div class="flex justify-end mt-8 pt-6 border-t border-gray-200">
                    <button type="button" onclick="nextStep(2)"
                        class="px-8 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                        Next: Add Items <i class="fas fa-arrow-right ml-2"></i>
                    </button>
                </div>
            </div>

            <!-- Step 2: Invoice Items -->
            <div class="invoice-section p-8 border-l-5 border-blue-500 hidden" id="step2">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Invoice Items</h2>
                        <p class="text-gray-600">Add products or services to your invoice</p>
                    </div>
                </div>

                <!-- Product Search -->
                <div class="product-search-container">
                    <input type="text" id="productSearch"
                        placeholder="Type product name, code, or description to add items..."
                        class="product-search-input">
                    <i class="fas fa-search product-search-icon"></i>

                    <div id="productSuggestions" class="product-suggestions"></div>
                </div>

                <!-- Items Table Header -->
                <div class="items-header">
                    <div>Description</div>
                    <div>Quantity</div>
                    <div>Unit Price</div>
                    <div>Tax</div>
                    <div>Total</div>
                </div>

                <!-- Items Container -->
                <div id="itemsContainer">
                    <!-- Items will be added here dynamically -->
                </div>

                <!-- Add Item Button -->
                <button type="button" onclick="addItem()"
                    class="mt-6 px-6 py-3 border-2 border-dashed border-gray-300 text-gray-600 rounded-xl hover:border-green-500 hover:text-green-600 hover:bg-green-50 transition-all duration-300 w-full">
                    <i class="fas fa-plus mr-2"></i> Add Another Line Item
                </button>

                <!-- Totals Summary -->
                <div class="totals-display mt-8">
                    <div class="relative z-10">
                        <h3 class="text-xl font-bold mb-6 text-white">Invoice Summary</h3>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div class="text-center p-4 bg-white/10 rounded-lg">
                                <p class="text-sm text-white/80">Subtotal</p>
                                <p class="text-2xl font-bold" id="subtotalDisplay">MWK 0.00</p>
                            </div>
                            <div class="text-center p-4 bg-white/10 rounded-lg">
                                <p class="text-sm text-white/80">Tax Amount</p>
                                <p class="text-2xl font-bold" id="taxDisplay">MWK 0.00</p>
                            </div>
                            <div class="text-center p-4 bg-white/20 rounded-lg border-2 border-white/30">
                                <p class="text-sm text-white/80">Total Amount</p>
                                <p class="text-3xl font-bold" id="totalDisplay">MWK 0.00</p>
                            </div>
                        </div>

                        <div class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="p-4 bg-white/10 rounded-lg">
                                <div class="flex justify-between items-center text-sm mb-3">
                                    <span class="text-white/80">Discount:</span>
                                    <div class="flex items-center">
                                        <input type="number" id="discountPercent" class="total-input" min="0" max="100"
                                            step="0.01" value="0">
                                        <span class="ml-2 text-white">%</span>
                                    </div>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-white/80">Discount Amount:</span>
                                    <span class="font-semibold" id="discountDisplay">MWK 0.00</span>
                                </div>
                            </div>

                            <div class="p-4 bg-white/10 rounded-lg">
                                <div class="flex justify-between items-center text-sm mb-3">
                                    <span class="text-white/80">Shipping:</span>
                                    <div class="currency-input">
                                        <input type="number" id="shippingAmount" class="total-input" min="0" step="0.01"
                                            value="0">
                                    </div>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-white/80">Shipping Amount:</span>
                                    <span class="font-semibold" id="shippingDisplay">MWK 0.00</span>
                                </div>
                            </div>
                        </div>

                        <div class="mt-6 p-4 bg-white/20 rounded-lg">
                            <div class="flex justify-between items-center">
                                <div>
                                    <p class="text-sm text-white/80">Grand Total</p>
                                    <p class="text-2xl font-bold" id="grandTotalDisplay">MWK 0.00</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm text-white/80">Due Date</p>
                                    <p class="text-lg font-semibold" id="dueDateDisplay">
                                        <?php echo date('M d, Y', strtotime('+30 days')); ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Navigation -->
                <div class="flex justify-between mt-8 pt-6 border-t border-gray-200">
                    <button type="button" onclick="prevStep(1)"
                        class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Customer
                    </button>
                    <button type="button" onclick="nextStep(3)"
                        class="px-8 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                        Next: Payment Terms <i class="fas fa-arrow-right ml-2"></i>
                    </button>
                </div>
            </div>

            <!-- Step 3: Payment & Terms -->
            <div class="invoice-section p-8 border-l-5 border-purple-500 hidden" id="step3">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                        <i class="fas fa-file-contract"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Payment & Terms</h2>
                        <p class="text-gray-600">Configure payment terms and additional options</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">

                    <!-- Left Column: Payment Terms -->
                    <div>
                        <h3 class="text-lg font-bold text-gray-800 mb-6">Payment Terms</h3>

                        <div class="space-y-4" id="paymentTermsContainer">
                            <?php foreach ($payment_terms as $term): ?>
                                <div class="payment-term-option" data-term='<?php echo json_encode($term); ?>'>
                                    <div class="flex items-start">
                                        <input type="radio" name="payment_terms_radio"
                                            value="<?php echo $term['term_code']; ?>" <?php echo ($term['is_default'] ?? 0) ? 'checked' : ''; ?> class="h-5 w-5 text-purple-600 focus:ring-purple-500 mt-1">
                                        <div class="ml-4">
                                            <span
                                                class="font-semibold text-gray-800"><?php echo htmlspecialchars($term['term_name']); ?></span>
                                            <p class="text-sm text-gray-600 mt-1">
                                                <?php echo htmlspecialchars($term['description'] ?? ''); ?>
                                            </p>
                                            <div class="flex items-center mt-2 text-sm">
                                                <i class="fas fa-clock text-gray-400 mr-2"></i>
                                                <span class="text-gray-700"><?php echo $term['days'] ?? 30; ?> days</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Custom Payment Terms -->
                        <div
                            class="mt-8 p-4 bg-gradient-to-r from-purple-50 to-pink-50 rounded-xl border border-purple-200">
                            <h4 class="font-semibold text-purple-800 mb-4 flex items-center">
                                <i class="fas fa-edit mr-2"></i> Custom Payment Terms
                            </h4>
                            <div class="grid grid-cols-2 gap-4">
                                <div class="form-input-container">
                                    <label for="custom_days">Days</label>
                                    <input type="number" id="custom_days" min="0" max="365" class="custom-payment-input"
                                        placeholder="30">
                                </div>
                                <div class="form-input-container">
                                    <label for="custom_percentage">Deposit %</label>
                                    <input type="number" id="custom_percentage" min="0" max="100" step="0.01"
                                        class="custom-payment-input" placeholder="e.g., 50">
                                </div>
                            </div>
                            <button type="button" onclick="setCustomTerms()"
                                class="mt-4 px-4 py-2 bg-gradient-to-r from-purple-500 to-pink-600 text-white rounded-lg hover:opacity-90 transition-all duration-300">
                                Set as Payment Terms
                            </button>
                        </div>

                        <!-- Early Payment Discount -->
                        <div
                            class="mt-8 p-4 bg-gradient-to-r from-green-50 to-emerald-50 rounded-xl border border-green-200">
                            <h4 class="font-semibold text-green-800 mb-4 flex items-center">
                                <i class="fas fa-percentage mr-2"></i> Early Payment Discount
                            </h4>
                            <div class="grid grid-cols-2 gap-4">
                                <div class="form-input-container">
                                    <label for="early_discount_days">Days to Pay</label>
                                    <input type="number" id="early_discount_days" name="early_discount_days"
                                        class="w-full border-0 bg-transparent focus:ring-0" min="0" max="30" value="10">
                                </div>
                                <div class="form-input-container">
                                    <label for="early_discount_percent">Discount %</label>
                                    <input type="number" id="early_discount_percent" name="early_discount_percent"
                                        class="w-full border-0 bg-transparent focus:ring-0" min="0" max="100"
                                        step="0.01" value="2">
                                </div>
                            </div>
                            <p class="text-sm text-green-600 mt-3">
                                <i class="fas fa-info-circle mr-1"></i>
                                Offer <span id="earlyDiscountPercent">2%</span> discount if paid within
                                <span id="earlyDiscountDays">10</span> days
                            </p>
                        </div>
                    </div>

                    <!-- Right Column: Additional Options -->
                    <div>
                        <h3 class="text-lg font-bold text-gray-800 mb-6">Additional Options</h3>

                        <!-- Delivery Method -->
                        <div class="mb-8">
                            <label class="block text-sm font-medium text-gray-700 mb-4">Delivery Method</label>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <label class="delivery-option">
                                    <input type="radio" name="delivery_method" value="email" checked
                                        class="h-5 w-5 text-green-600 focus:ring-green-500">
                                    <div class="ml-4">
                                        <i class="fas fa-envelope text-green-600 text-xl mb-2"></i>
                                        <span class="font-semibold text-gray-800 block">Email</span>
                                        <p class="text-sm text-gray-600">Send invoice via email</p>
                                    </div>
                                </label>

                                <label class="delivery-option">
                                    <input type="radio" name="delivery_method" value="print"
                                        class="h-5 w-5 text-blue-600 focus:ring-blue-500">
                                    <div class="ml-4">
                                        <i class="fas fa-print text-blue-600 text-xl mb-2"></i>
                                        <span class="font-semibold text-gray-800 block">Print</span>
                                        <p class="text-sm text-gray-600">Print physical copy</p>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Reminders & Follow-ups -->
                        <div class="mb-8">
                            <label class="block text-sm font-medium text-gray-700 mb-4">Payment Reminders</label>
                            <div class="space-y-3">
                                <label class="flex items-center">
                                    <input type="checkbox" name="reminders[]" value="7_days"
                                        class="h-5 w-5 text-purple-600 focus:ring-purple-500 mr-3">
                                    <span>Send reminder 7 days before due date</span>
                                </label>
                                <label class="flex items-center">
                                    <input type="checkbox" name="reminders[]" value="on_due" checked
                                        class="h-5 w-5 text-purple-600 focus:ring-purple-500 mr-3">
                                    <span>Send reminder on due date</span>
                                </label>
                                <label class="flex items-center">
                                    <input type="checkbox" name="reminders[]" value="3_days_overdue"
                                        class="h-5 w-5 text-purple-600 focus:ring-purple-500 mr-3">
                                    <span>Send reminder 3 days after due date</span>
                                </label>
                            </div>
                        </div>

                        <!-- Notes -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Additional Notes</label>
                            <div class="form-input-container">
                                <textarea name="notes" rows="4"
                                    placeholder="Add any special instructions, terms, or notes for the customer..."
                                    class="resize-none"></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Navigation -->
                <div class="flex justify-between mt-8 pt-6 border-t border-gray-200">
                    <button type="button" onclick="prevStep(2)"
                        class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Items
                    </button>
                    <button type="button" onclick="nextStep(4)"
                        class="px-8 py-3 bg-gradient-to-r from-purple-500 to-pink-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                        Next: Review & Submit <i class="fas fa-arrow-right ml-2"></i>
                    </button>
                </div>
            </div>

            <!-- Step 4: Review & Submit -->
            <div class="invoice-section p-8 border-l-5 border-orange-500 hidden" id="step4">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-orange-100 to-orange-300 text-orange-700">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Review & Submit</h2>
                        <p class="text-gray-600">Verify all information and create invoice</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

                    <!-- Left Column: Invoice Preview -->
                    <div class="lg:col-span-2">
                        <div class="bg-white rounded-2xl shadow-inner p-8 border-2 border-gray-100">
                            <!-- Invoice Header -->
                            <div class="flex justify-between items-start mb-8 pb-6 border-b-2">
                                <div>
                                    <h2 class="text-2xl font-bold text-gray-800">INVOICE</h2>
                                    <p class="text-gray-600">#<span
                                            id="reviewInvoiceNumber"><?php echo htmlspecialchars($invoice_number); ?></span>
                                    </p>
                                </div>
                                <div class="text-right">
                                    <div
                                        class="inline-flex px-3 py-1 rounded-full text-sm font-semibold bg-yellow-100 text-yellow-800">
                                        DRAFT</div>
                                </div>
                            </div>

                            <!-- From/To -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                                <div>
                                    <h4 class="font-bold text-gray-800 mb-3">From</h4>
                                    <div class="text-sm text-gray-700">
                                        <p class="font-semibold">Your Company Name</p>
                                        <p>Your Company Address</p>
                                        <p>City, Country</p>
                                        <p>Phone: +265 XXX XXX XXX</p>
                                        <p>Email: billing@company.com</p>
                                    </div>
                                </div>
                                <div>
                                    <h4 class="font-bold text-gray-800 mb-3">To</h4>
                                    <div class="text-sm text-gray-700" id="reviewCustomerInfo">
                                        <p class="font-semibold">Customer Name</p>
                                        <p>Customer Address</p>
                                        <p>City, Country</p>
                                        <p>Phone: -</p>
                                        <p>Email: -</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Invoice Details -->
                            <div class="mb-6">
                                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                                    <div>
                                        <p class="text-gray-600">Invoice Date</p>
                                        <p class="font-semibold" id="reviewInvoiceDate"><?php echo date('M d, Y'); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-gray-600">Due Date</p>
                                        <p class="font-semibold" id="reviewDueDate">
                                            <?php echo date('M d, Y', strtotime('+30 days')); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-gray-600">Payment Terms</p>
                                        <p class="font-semibold" id="reviewPaymentTerms">Net 30</p>
                                    </div>
                                    <div>
                                        <p class="text-gray-600">Currency</p>
                                        <p class="font-semibold" id="reviewCurrency">MWK</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Items Table -->
                            <div class="mb-8">
                                <div class="overflow-x-auto">
                                    <table class="w-full">
                                        <thead>
                                            <tr class="bg-gray-50 text-left text-sm text-gray-600">
                                                <th class="py-3 px-4">Description</th>
                                                <th class="py-3 px-4 text-center">Qty</th>
                                                <th class="py-3 px-4 text-right">Unit Price</th>
                                                <th class="py-3 px-4 text-right">Tax</th>
                                                <th class="py-3 px-4 text-right">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody id="reviewItemsTable">
                                            <!-- Items will be populated here -->
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Totals -->
                            <div class="border-t-2 pt-6">
                                <div class="max-w-md ml-auto">
                                    <div class="space-y-2 text-sm">
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Subtotal</span>
                                            <span id="reviewSubtotal">MWK 0.00</span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Discount</span>
                                            <span id="reviewDiscount">MWK 0.00</span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Shipping</span>
                                            <span id="reviewShipping">MWK 0.00</span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Tax</span>
                                            <span id="reviewTax">MWK 0.00</span>
                                        </div>
                                        <div class="flex justify-between text-lg font-bold pt-2 border-t">
                                            <span>Grand Total</span>
                                            <span id="reviewGrandTotal">MWK 0.00</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Actions & Summary -->
                    <div>
                        <!-- Actions -->
                        <div
                            class="bg-gradient-to-r from-green-50 to-emerald-50 rounded-2xl p-6 mb-8 border border-green-200">
                            <h3 class="text-lg font-bold text-gray-800 mb-6">Ready to Create Invoice</h3>

                            <div class="space-y-4">
                                <button type="button" onclick="saveAsDraft()"
                                    class="w-full px-6 py-3 bg-white border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-all duration-300 font-medium flex items-center justify-center shadow-md hover:shadow-lg">
                                    <i class="fas fa-save mr-2"></i> Save as Draft
                                </button>

                                <button type="submit" name="action" value="save_approve"
                                    class="w-full px-6 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center justify-center shadow-lg hover:shadow-xl">
                                    <i class="fas fa-check-circle mr-2"></i> Approve & Create
                                </button>

                                <button type="submit" name="action" value="save_send"
                                    class="w-full px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center justify-center shadow-lg hover:shadow-xl">
                                    <i class="fas fa-paper-plane mr-2"></i> Create & Send Email
                                </button>
                            </div>

                            <div class="mt-6 p-4 bg-white rounded-lg border border-green-100">
                                <div class="flex items-center text-sm text-green-700">
                                    <i class="fas fa-shield-alt mr-2"></i>
                                    <span>All invoice data is encrypted and securely stored</span>
                                </div>
                            </div>
                        </div>

                        <!-- Summary -->
                        <div class="bg-white rounded-2xl shadow p-6 mb-6">
                            <h3 class="font-bold text-gray-800 mb-4">Invoice Summary</h3>
                            <div class="space-y-3">
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-600">Invoice #</span>
                                    <span class="font-semibold"
                                        id="summaryNumber"><?php echo htmlspecialchars($invoice_number); ?></span>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-600">Customer</span>
                                    <span class="font-semibold" id="summaryCustomer">-</span>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-600">Items Count</span>
                                    <span class="font-semibold" id="summaryItemsCount">0</span>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-600">Payment Terms</span>
                                    <span class="font-semibold" id="summaryTerms">Net 30</span>
                                </div>
                                <div class="pt-3 border-t">
                                    <div class="flex justify-between font-semibold">
                                        <span class="text-gray-800">Total Amount</span>
                                        <span class="text-green-700" id="summaryTotal">MWK 0.00</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Next Steps -->
                        <div class="p-4 bg-blue-50 rounded-xl">
                            <h4 class="font-semibold text-blue-800 mb-3">Next Steps</h4>
                            <ul class="space-y-2 text-sm text-blue-700">
                                <li class="flex items-center">
                                    <i class="fas fa-check-circle text-green-500 mr-2"></i>
                                    Invoice number generated
                                </li>
                                <li class="flex items-center">
                                    <i class="fas fa-book text-purple-500 mr-2"></i>
                                    Will post to General Ledger
                                </li>
                                <li class="flex items-center">
                                    <i class="fas fa-envelope text-blue-500 mr-2"></i>
                                    Email notification ready
                                </li>
                                <li class="flex items-center">
                                    <i class="fas fa-chart-line text-orange-500 mr-2"></i>
                                    Will update AR Aging
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Navigation -->
                <div class="flex justify-between mt-8 pt-6 border-t border-gray-200">
                    <button type="button" onclick="prevStep(3)"
                        class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Payment Terms
                    </button>
                    <button type="button" onclick="printPreview()"
                        class="px-6 py-3 bg-gradient-to-r from-gray-600 to-gray-800 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center">
                        <i class="fas fa-print mr-2"></i> Print Preview
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="text-center">
            <div class="loading-spinner mb-4"></div>
            <p class="text-gray-700 font-semibold">Processing your invoice...</p>
            <p class="text-sm text-gray-600 mt-2">Please wait a moment</p>
        </div>
    </div>

    <!-- Notification Container -->
    <div id="notificationContainer"></div>

    <!-- JavaScript -->
    <script>
        // Global variables
        let currentStep = 1;
        let items = [];
        let products = <?php echo json_encode($products); ?>;
        let taxRates = <?php echo json_encode($tax_rates); ?>;
        let selectedPaymentTerm = null;

        let invoiceState = {
            subtotal: 0,
            taxTotal: 0,
            discountPercent: 0,
            discountAmount: 0,
            shippingAmount: 0,
            grandTotal: 0
        };

        // Initialize
        document.addEventListener('DOMContentLoaded', function () {
            // Add first item
            addItem();

            // Set up event listeners
            document.querySelectorAll('.step-indicator').forEach(indicator => {
                indicator.addEventListener('click', function () {
                    const step = parseInt(this.dataset.step);
                    if (step < currentStep) {
                        showStep(step);
                    }
                });
            });

            // Calculate initial totals
            calculateTotals();

            // Auto-save every 30 seconds
            setInterval(() => {
                console.log('Auto-saving invoice data...');
                // Implement auto-save to localStorage
                const invoiceData = {
                    customerId: document.getElementById('customer_id').value,
                    items: items,
                    invoiceState: invoiceState,
                    lastSaved: new Date().toISOString()
                };
                localStorage.setItem('invoiceDraft', JSON.stringify(invoiceData));
            }, 30000);

            // Load draft from localStorage
            const savedDraft = localStorage.getItem('invoiceDraft');
            if (savedDraft) {
                try {
                    const draft = JSON.parse(savedDraft);
                    if (confirm('Found saved draft. Would you like to continue where you left off?')) {
                        // Restore draft data
                        document.getElementById('customer_id').value = draft.customerId;
                        items = draft.items || [];
                        invoiceState = draft.invoiceState || invoiceState;

                        // Trigger change event for customer
                        if (draft.customerId) {
                            document.getElementById('customer_id').dispatchEvent(new Event('change'));
                        }

                        // Update items display
                        updateItemsDisplay();
                        calculateTotals();

                        showNotification('Draft restored successfully', 'success');
                    }
                } catch (e) {
                    console.error('Error loading draft:', e);
                }
            }

            // Product search
            const productSearch = document.getElementById('productSearch');
            const productSuggestions = document.getElementById('productSuggestions');

            productSearch.addEventListener('input', function (e) {
                const searchTerm = e.target.value.toLowerCase();

                if (searchTerm.length < 2) {
                    productSuggestions.style.display = 'none';
                    return;
                }

                const filteredProducts = products.filter(product =>
                    product.item_name.toLowerCase().includes(searchTerm) ||
                    product.item_code.toLowerCase().includes(searchTerm) ||
                    (product.description && product.description.toLowerCase().includes(searchTerm))
                );

                if (filteredProducts.length === 0) {
                    productSuggestions.innerHTML = `
                    <div class="product-suggestion">
                        <div class="text-gray-500 text-center py-4">
                            <i class="fas fa-search fa-lg mb-2"></i>
                            <div>No products found</div>
                        </div>
                    </div>
                `;
                    productSuggestions.style.display = 'block';
                    return;
                }

                let html = '';
                filteredProducts.forEach(product => {
                    html += `
                    <div class="product-suggestion" onclick="addProductItem(${JSON.stringify(product).replace(/"/g, '&quot;')})">
                        <div class="product-info">
                            <div>
                                <div class="product-name">${product.item_name}</div>
                                <div class="product-code">${product.item_code}</div>
                            </div>
                            <div class="product-price">MWK ${parseFloat(product.unit_price).toFixed(2)}</div>
                        </div>
                        ${product.description ? `<div class="text-xs text-gray-600 mt-2">${product.description}</div>` : ''}
                    </div>
                `;
                });

                productSuggestions.innerHTML = html;
                productSuggestions.style.display = 'block';
            });

            // Close suggestions when clicking outside
            document.addEventListener('click', function (e) {
                if (!e.target.closest('#productSearch') && !e.target.closest('#productSuggestions')) {
                    productSuggestions.style.display = 'none';
                }
            });

            // Handle escape key
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    productSuggestions.style.display = 'none';
                }
            });

            // Payment terms selection
            document.querySelectorAll('.payment-term-option').forEach(option => {
                option.addEventListener('click', function (e) {
                    if (e.target.type === 'radio' || e.target.type === 'checkbox') return;

                    document.querySelectorAll('.payment-term-option').forEach(opt => {
                        opt.classList.remove('selected');
                    });
                    this.classList.add('selected');

                    const radio = this.querySelector('input[type="radio"]');
                    if (radio) {
                        radio.checked = true;
                        const termData = JSON.parse(this.dataset.term || '{}');
                        selectedPaymentTerm = termData;
                    }
                });
            });

            // Early payment discount handlers
            document.getElementById('early_discount_days').addEventListener('input', function () {
                document.getElementById('earlyDiscountDays').textContent = this.value;
            });

            document.getElementById('early_discount_percent').addEventListener('input', function () {
                document.getElementById('earlyDiscountPercent').textContent = `${this.value}%`;
            });

            // Customer selection handler
            document.getElementById('customer_id').addEventListener('change', function () {
                const selectedOption = this.options[this.selectedIndex];

                if (selectedOption.value) {
                    const customerName = selectedOption.text.split('(')[0].trim();
                    const customerCode = selectedOption.text.match(/\((.*?)\)/)?.[1] || 'N/A';
                    const customerData = selectedOption.dataset;

                    document.getElementById('customerPreviewName').textContent = customerName;
                    document.getElementById('customerPreviewCode').textContent = `Code: ${customerCode}`;
                    document.getElementById('customerPreviewEmail').textContent = customerData.email || 'No email';
                    document.getElementById('customerPreviewPhone').textContent = customerData.phone || 'No phone';
                    document.getElementById('customerPreviewContact').textContent = customerData.contact || 'No contact person';
                    document.getElementById('customerPreviewAddress').textContent = customerData.address || 'No address';

                    const creditLimit = parseFloat(customerData.credit) || 0;
                    document.getElementById('customerCredit').textContent =
                        creditLimit > 0 ? `MWK ${creditLimit.toLocaleString()}` : 'Unlimited';

                    // TODO: Fetch actual balance from server
                    document.getElementById('customerBalance').textContent = 'MWK 0.00';
                    document.getElementById('availableCredit').textContent =
                        creditLimit > 0 ? `MWK ${creditLimit.toLocaleString()}` : 'Unlimited';

                    // Update due date to 30 days from invoice date
                    const invoiceDate = document.getElementById('invoice_date').value;
                    if (invoiceDate) {
                        const dueDate = new Date(invoiceDate);
                        dueDate.setDate(dueDate.getDate() + 30);
                        document.getElementById('due_date').value = dueDate.toISOString().split('T')[0];
                    }
                }
            });

            // Discount and shipping handlers
            document.getElementById('discountPercent').addEventListener('input', function () {
                invoiceState.discountPercent = parseFloat(this.value) || 0;
                calculateTotals();
            });

            document.getElementById('shippingAmount').addEventListener('input', function () {
                invoiceState.shippingAmount = parseFloat(this.value) || 0;
                calculateTotals();
            });

            console.log('Invoice creator initialized successfully');
        });

        // Step Navigation
        function showStep(step) {
            // Hide all steps
            document.querySelectorAll('[id^="step"]').forEach(el => {
                el.classList.add('hidden');
            });

            // Show selected step
            document.getElementById(`step${step}`).classList.remove('hidden');

            // Update progress bar
            const progress = (step / 4) * 100;
            document.getElementById('progressBar').style.width = `${progress}%`;

            // Update step indicators
            document.querySelectorAll('.step-indicator').forEach((indicator, index) => {
                const stepNum = index + 1;
                indicator.classList.remove('active', 'completed');

                if (stepNum < step) {
                    indicator.classList.add('completed');
                } else if (stepNum === step) {
                    indicator.classList.add('active');
                }
            });

            // Update current step
            currentStep = step;

            // If on step 4, update review
            if (step === 4) {
                updateReview();
            }
        }

        function nextStep(step) {
            if (!validateStep(currentStep)) {
                showNotification('Please fill in all required fields', 'error');
                return;
            }
            showStep(step);
        }

        function prevStep(step) {
            showStep(step);
        }

        function validateStep(step) {
            switch (step) {
                case 1:
                    const customer = document.getElementById('customer_id').value;
                    const invoiceDate = document.getElementById('invoice_date').value;
                    const dueDate = document.getElementById('due_date').value;

                    if (!customer || !invoiceDate || !dueDate) {
                        highlightInvalidFields(['customer_id', 'invoice_date', 'due_date']);
                        return false;
                    }
                    return true;

                case 2:
                    if (items.length === 0) {
                        showNotification('Please add at least one item', 'error');
                        return false;
                    }

                    // Check if all items have description and price
                    const validItems = items.every(item => item.description && item.unitPrice > 0);
                    if (!validItems) {
                        showNotification('Please complete all item details', 'error');
                        return false;
                    }
                    return true;

                case 3:
                    if (!selectedPaymentTerm) {
                        const selectedRadio = document.querySelector('input[name="payment_terms_radio"]:checked');
                        if (selectedRadio) {
                            const termOption = selectedRadio.closest('.payment-term-option');
                            if (termOption) {
                                selectedPaymentTerm = JSON.parse(termOption.dataset.term || '{}');
                            }
                        }
                    }

                    if (!selectedPaymentTerm) {
                        showNotification('Please select payment terms', 'error');
                        return false;
                    }
                    return true;

                default:
                    return true;
            }
        }

        // Product Item Management
        function addProductItem(product) {
            const newItem = {
                id: Date.now() + Math.random(),
                productId: product.id,
                description: product.item_name,
                itemCode: product.item_code,
                quantity: 1,
                unitPrice: parseFloat(product.unit_price),
                unitOfMeasure: product.unit_of_measure || 'Unit',
                taxRate: product.tax_rate || 0,
                lineTotal: parseFloat(product.unit_price),
                taxAmount: (parseFloat(product.unit_price) * (product.tax_rate || 0)) / 100
            };

            items.push(newItem);
            updateItemsDisplay();

            // Clear search
            document.getElementById('productSearch').value = '';
            document.getElementById('productSuggestions').style.display = 'none';

            calculateTotals();
            showNotification(`Added ${product.item_name} to invoice`, 'success');
        }

        function addItem() {
            const newItem = {
                id: Date.now() + Math.random(),
                productId: null,
                description: '',
                itemCode: '',
                quantity: 1,
                unitPrice: 0,
                unitOfMeasure: 'Unit',
                taxRate: taxRates[0]?.rate || 0,
                lineTotal: 0,
                taxAmount: 0
            };

            items.push(newItem);
            updateItemsDisplay();

            // Focus on the new item's description input
            setTimeout(() => {
                const lastItem = items[items.length - 1];
                const input = document.querySelector(`[data-item-id="${lastItem.id}"] .item-description`);
                if (input) input.focus();
            }, 100);
        }

        function updateItemsDisplay() {
            const container = document.getElementById('itemsContainer');
            container.innerHTML = '';

            if (items.length === 0) {
                container.innerHTML = `
                <div class="text-center py-12">
                    <i class="fas fa-shopping-cart text-gray-300 text-4xl mb-4"></i>
                    <div class="text-gray-500">No items added yet</div>
                    <div class="text-sm text-gray-400 mt-2">Use the search above or click "Add New Line Item"</div>
                </div>
            `;
                return;
            }

            items.forEach((item, index) => {
                const itemRow = document.createElement('div');
                itemRow.className = 'item-row';
                itemRow.dataset.itemId = item.id;
                itemRow.innerHTML = `
                <div class="grid grid-cols-12 gap-4 items-center">
                    <div class="col-span-5">
                        <input type="text" name="items[${index}][description]" 
                               value="${item.description}"
                               placeholder="Item description" required 
                               class="item-input item-description"
                               oninput="updateItem(${item.id}, 'description', this.value)">
                        ${item.itemCode ? `<div class="text-xs text-gray-500 mt-1">${item.itemCode}</div>` : ''}
                    </div>
                    <div class="col-span-2">
                        <input type="number" name="items[${index}][quantity]" 
                               value="${item.quantity}" step="0.01" min="0.01" required 
                               class="item-input item-quantity text-center"
                               oninput="updateItem(${item.id}, 'quantity', this.value)">
                    </div>
                    <div class="col-span-2">
                        <input type="number" name="items[${index}][unit_price]" 
                               value="${item.unitPrice}"
                               step="0.01" min="0" required 
                               class="item-input item-price"
                               placeholder="0.00"
                               oninput="updateItem(${item.id}, 'unitPrice', this.value)">
                    </div>
                    <div class="col-span-2">
                        <select name="items[${index}][tax_rate]" 
                                class="item-input item-tax"
                                onchange="updateItem(${item.id}, 'taxRate', this.value)">
                            ${taxRates.map(tax => `
                                <option value="${tax.rate}" ${Math.abs(item.taxRate - tax.rate) < 0.01 ? 'selected' : ''}>
                                    ${tax.rate_name} (${tax.rate}%)
                                </option>
                            `).join('')}
                        </select>
                    </div>
                    <div class="col-span-1">
                        <div class="item-total-display">MWK ${(item.lineTotal + item.taxAmount).toFixed(2)}</div>
                    </div>
                </div>
                <div class="item-actions">
                    <button type="button" onclick="duplicateItem(${item.id})" 
                            class="action-btn duplicate" title="Duplicate">
                        <i class="fas fa-copy"></i>
                    </button>
                    <button type="button" onclick="removeItem(${item.id})" 
                            class="action-btn delete" title="Remove">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            `;
                container.appendChild(itemRow);
            });
        }

        function updateItem(id, field, value) {
            const itemIndex = items.findIndex(item => item.id === id);
            if (itemIndex === -1) return;

            const item = items[itemIndex];

            switch (field) {
                case 'description':
                    item.description = value;
                    break;
                case 'quantity':
                    item.quantity = parseFloat(value) || 0;
                    break;
                case 'unitPrice':
                    item.unitPrice = parseFloat(value) || 0;
                    break;
                case 'taxRate':
                    item.taxRate = parseFloat(value) || 0;
                    break;
            }

            // Recalculate line totals
            item.lineTotal = item.quantity * item.unitPrice;
            item.taxAmount = item.lineTotal * (item.taxRate / 100);

            // Update display
            const row = document.querySelector(`[data-item-id="${id}"]`);
            if (row) {
                row.querySelector('.item-total-display').textContent = `MWK ${(item.lineTotal + item.taxAmount).toFixed(2)}`;
            }

            calculateTotals();
        }

        function duplicateItem(id) {
            const originalItem = items.find(item => item.id === id);
            if (!originalItem) return;

            const newItem = {
                ...originalItem,
                id: Date.now() + Math.random(),
                description: `${originalItem.description} (Copy)`
            };

            items.push(newItem);
            updateItemsDisplay();
            calculateTotals();

            showNotification('Item duplicated', 'success');
        }

        function removeItem(id) {
            if (items.length <= 1) {
                showNotification('Invoice must have at least one item', 'warning');
                return;
            }

            items = items.filter(item => item.id !== id);
            updateItemsDisplay();
            calculateTotals();

            showNotification('Item removed', 'success');
        }

        // Totals Calculation
        function calculateTotals() {
            invoiceState.subtotal = items.reduce((sum, item) => sum + item.lineTotal, 0);
            invoiceState.taxTotal = items.reduce((sum, item) => sum + item.taxAmount, 0);

            // Calculate discount
            invoiceState.discountAmount = invoiceState.subtotal * (invoiceState.discountPercent / 100);

            // Calculate grand total
            invoiceState.grandTotal = invoiceState.subtotal + invoiceState.taxTotal - invoiceState.discountAmount + invoiceState.shippingAmount;

            updateTotalsDisplay();
        }

        function updateTotalsDisplay() {
            document.getElementById('subtotalDisplay').textContent = `MWK ${invoiceState.subtotal.toFixed(2)}`;
            document.getElementById('taxDisplay').textContent = `MWK ${invoiceState.taxTotal.toFixed(2)}`;
            document.getElementById('discountDisplay').textContent = `MWK ${invoiceState.discountAmount.toFixed(2)}`;
            document.getElementById('shippingDisplay').textContent = `MWK ${invoiceState.shippingAmount.toFixed(2)}`;
            document.getElementById('totalDisplay').textContent = `MWK ${invoiceState.subtotal.toFixed(2)}`;
            document.getElementById('grandTotalDisplay').textContent = `MWK ${invoiceState.grandTotal.toFixed(2)}`;

            // Update due date
            const invoiceDate = document.getElementById('invoice_date').value;
            if (invoiceDate) {
                const dueDate = new Date(invoiceDate);
                if (selectedPaymentTerm && selectedPaymentTerm.days !== undefined) {
                    dueDate.setDate(dueDate.getDate() + parseInt(selectedPaymentTerm.days));
                } else {
                    dueDate.setDate(dueDate.getDate() + 30);
                }

                const formattedDate = dueDate.toLocaleDateString('en-US', {
                    month: 'short',
                    day: 'numeric',
                    year: 'numeric'
                });
                document.getElementById('dueDateDisplay').textContent = formattedDate;
            }
        }

        // Custom Payment Terms
        function setCustomTerms() {
            const days = document.getElementById('custom_days').value;
            const percentage = document.getElementById('custom_percentage').value;

            if (!days || days <= 0) {
                showNotification('Please enter valid number of days', 'error');
                return;
            }

            selectedPaymentTerm = {
                term_name: 'Custom Terms',
                term_code: `CUSTOM_${days}`,
                days: parseInt(days),
                description: percentage ? `${days} days with ${percentage}% deposit` : `${days} days`
            };

            // Create custom option
            const customOption = document.createElement('div');
            customOption.className = 'payment-term-option selected';
            customOption.dataset.term = JSON.stringify(selectedPaymentTerm);
            customOption.innerHTML = `
            <div class="flex items-start">
                <input type="radio" name="payment_terms_radio" value="CUSTOM_${days}" checked
                       class="h-5 w-5 text-purple-600 focus:ring-purple-500 mt-1">
                <div class="ml-4">
                    <span class="font-semibold text-gray-800">Custom Terms</span>
                    <p class="text-sm text-gray-600 mt-1">${selectedPaymentTerm.description}</p>
                    <div class="flex items-center mt-2 text-sm">
                        <i class="fas fa-clock text-gray-400 mr-2"></i>
                        <span class="text-gray-700">${days} days</span>
                    </div>
                </div>
            </div>
        `;

            // Remove any existing custom selections
            document.querySelectorAll('.payment-term-option').forEach(opt => {
                opt.classList.remove('selected');
            });

            // Add custom option to container
            document.getElementById('paymentTermsContainer').appendChild(customOption);

            // Update due date
            const invoiceDate = document.getElementById('invoice_date').value;
            if (invoiceDate) {
                const dueDate = new Date(invoiceDate);
                dueDate.setDate(dueDate.getDate() + parseInt(days));
                document.getElementById('due_date').value = dueDate.toISOString().split('T')[0];
            }

            showNotification('Custom terms set successfully', 'success');
        }

        // Review Section Update
        function updateReview() {
            // Customer info
            const selectedOption = document.getElementById('customer_id').options[document.getElementById('customer_id').selectedIndex];

            if (selectedOption.value) {
                const customerName = selectedOption.text.split('(')[0].trim();
                const customerData = selectedOption.dataset;

                document.getElementById('reviewCustomerInfo').innerHTML = `
                <p class="font-semibold">${customerName}</p>
                <p>${customerData.address || 'Customer Address'}</p>
                <p>City, Country</p>
                <p>Phone: ${customerData.phone || '-'}</p>
                <p>Email: ${customerData.email || '-'}</p>
            `;

                document.getElementById('summaryCustomer').textContent = customerName;
            }

            // Invoice details
            document.getElementById('reviewInvoiceNumber').textContent = document.getElementById('invoice_number').value;

            const invoiceDate = document.getElementById('invoice_date').value;
            if (invoiceDate) {
                document.getElementById('reviewInvoiceDate').textContent = new Date(invoiceDate).toLocaleDateString('en-US', {
                    month: 'short',
                    day: 'numeric',
                    year: 'numeric'
                });
            }

            const dueDate = document.getElementById('due_date').value;
            if (dueDate) {
                document.getElementById('reviewDueDate').textContent = new Date(dueDate).toLocaleDateString('en-US', {
                    month: 'short',
                    day: 'numeric',
                    year: 'numeric'
                });
            }

            document.getElementById('reviewCurrency').textContent = document.getElementById('currency').value;

            // Payment terms
            if (selectedPaymentTerm) {
                document.getElementById('reviewPaymentTerms').textContent = selectedPaymentTerm.term_name;
                document.getElementById('summaryTerms').textContent = selectedPaymentTerm.term_name;
            }

            // Items table
            const itemsTable = document.getElementById('reviewItemsTable');
            itemsTable.innerHTML = '';

            let itemCount = 0;
            items.forEach(item => {
                if (item.description && item.unitPrice > 0) {
                    itemCount++;
                    itemsTable.innerHTML += `
                    <tr class="border-b hover:bg-gray-50">
                        <td class="py-3 px-4">
                            <div>${item.description}</div>
                            ${item.itemCode ? `<div class="text-xs text-gray-500">${item.itemCode}</div>` : ''}
                        </td>
                        <td class="py-3 px-4 text-center">${item.quantity} ${item.unitOfMeasure}</td>
                        <td class="py-3 px-4 text-right">MWK ${item.unitPrice.toFixed(2)}</td>
                        <td class="py-3 px-4 text-right">${item.taxRate}%</td>
                        <td class="py-3 px-4 text-right">MWK ${(item.lineTotal + item.taxAmount).toFixed(2)}</td>
                    </tr>
                `;
                }
            });

            document.getElementById('summaryItemsCount').textContent = itemCount;

            // Totals
            document.getElementById('reviewSubtotal').textContent = `MWK ${invoiceState.subtotal.toFixed(2)}`;
            document.getElementById('reviewDiscount').textContent = `MWK ${invoiceState.discountAmount.toFixed(2)}`;
            document.getElementById('reviewShipping').textContent = `MWK ${invoiceState.shippingAmount.toFixed(2)}`;
            document.getElementById('reviewTax').textContent = `MWK ${invoiceState.taxTotal.toFixed(2)}`;
            document.getElementById('reviewGrandTotal').textContent = `MWK ${invoiceState.grandTotal.toFixed(2)}`;
            document.getElementById('summaryTotal').textContent = `MWK ${invoiceState.grandTotal.toFixed(2)}`;
        }

        // Form Submission
        document.getElementById('invoiceForm').addEventListener('submit', function (e) {
            e.preventDefault();

            if (!validateStep(currentStep)) {
                showNotification('Please fix validation errors', 'error');
                return;
            }

            // Set hidden inputs
            document.getElementById('paymentTermsInput').value = JSON.stringify(selectedPaymentTerm || {});
            document.getElementById('totalsInput').value = JSON.stringify(invoiceState);

            // Show loading
            document.getElementById('loadingOverlay').classList.add('active');

            // Submit form
            this.submit();
        });

        function saveAsDraft() {
            // Set the form action to save_draft
            document.getElementById('formAction').value = 'save_draft';

            // Validate required fields
            const customer = document.getElementById('customer_id').value;
            if (!customer) {
                showNotification('Please select a customer before saving as draft', 'error');
                return;
            }

            // Set hidden inputs
            document.getElementById('paymentTermsInput').value = JSON.stringify(selectedPaymentTerm || {});
            document.getElementById('totalsInput').value = JSON.stringify(invoiceState);

            // Show loading
            document.getElementById('loadingOverlay').classList.add('active');

            // Submit the form
            document.getElementById('invoiceForm').submit();
        }

        function printPreview() {
            const printWindow = window.open('', '_blank');

            // Get current review content
            const invoicePreview = document.querySelector('.invoice-preview');
            if (!invoicePreview) {
                showNotification('Please complete the review first', 'error');
                return;
            }

            const content = invoicePreview.outerHTML;

            printWindow.document.write(`
            <!DOCTYPE html>
            <html>
            <head>
                <title>Invoice Preview - ${document.getElementById('reviewInvoiceNumber').textContent}</title>
                <style>
                    body { font-family: Arial, sans-serif; padding: 20px; color: #333; }
                    .invoice-header { border-bottom: 2px solid #000; padding-bottom: 20px; margin-bottom: 30px; }
                    .invoice-details { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-bottom: 30px; }
                    table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                    th { background-color: #f5f5f5; font-weight: bold; }
                    th, td { border: 1px solid #ddd; padding: 10px; text-align: left; }
                    .totals { float: right; margin-top: 20px; }
                    @media print {
                        body { padding: 0; }
                        .no-print { display: none; }
                        button { display: none; }
                    }
                </style>
            </head>
            <body>
                ${content}
                <div class="no-print" style="margin-top: 40px; text-align: center;">
                    <button onclick="window.print()" style="padding: 10px 20px; background: #10b981; color: white; border: none; border-radius: 5px; cursor: pointer; margin-right: 10px;">Print</button>
                    <button onclick="window.close()" style="padding: 10px 20px; background: #6b7280; color: white; border: none; border-radius: 5px; cursor: pointer;">Close</button>
                </div>
            </body>
            </html>
        `);
            printWindow.document.close();
        }

        // Notification System
        function showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.className = `notification ${type}`;
            notification.innerHTML = `
            <i class="fas fa-${getNotificationIcon(type)}"></i>
            <span>${message}</span>
        `;
            notification.style.zIndex = '10000';
            document.body.appendChild(notification);

            // Show notification
            setTimeout(() => {
                notification.classList.add('show');
            }, 10);

            // Hide after 3 seconds
            setTimeout(() => {
                notification.classList.remove('show');
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        function getNotificationIcon(type) {
            switch (type) {
                case 'success': return 'check-circle';
                case 'error': return 'exclamation-triangle';
                case 'warning': return 'exclamation-circle';
                default: return 'info-circle';
            }
        }

        function highlightInvalidFields(fieldIds) {
            fieldIds.forEach(id => {
                const field = document.getElementById(id);
                if (field && !field.value) {
                    field.style.borderColor = '#ef4444';
                    setTimeout(() => {
                        if (field) field.style.borderColor = '';
                    }, 2000);
                }
            });
        }
    </script>
</body>

</html>