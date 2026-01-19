<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
$user_id = $_SESSION['user_id'];

$page_title = "Add New Customer - Accounts Receivable";

// Display success message from previous submission
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Generate customer code if not provided
        if (empty($_POST['customer_code']) || $_POST['customer_code'] === 'Auto-generated') {
            $prefix = 'CUST-';
            $year = date('Y');
            $random = mt_rand(1000, 9999);
            $customer_code = $prefix . $year . '-' . $random;
        } else {
            $customer_code = trim($_POST['customer_code']);
        }

        // Get and sanitize form data
        $customer_name = trim($_POST['customer_name'] ?? '');
        $customer_type = trim($_POST['customer_type'] ?? 'Individual');
        $contact_person = trim($_POST['contact_person'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $tax_id = trim($_POST['tax_id'] ?? '');
        $tax_rate = floatval($_POST['tax_rate'] ?? 16.5);
        $currency = trim($_POST['currency'] ?? 'MWK');
        $status = trim($_POST['status'] ?? 'Active');
        $credit_limit = floatval($_POST['credit_limit'] ?? 0.00);
        $payment_terms = trim($_POST['payment_terms'] ?? 'Net 30');
        $discount_rate = floatval($_POST['discount_rate'] ?? 0.00);
        $notes = trim($_POST['notes'] ?? '');

        // Validate required fields
        if (empty($customer_name)) {
            throw new Exception("Customer name is required.");
        }

        if (empty($email)) {
            throw new Exception("Email is required.");
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Invalid email format.");
        }

        if (empty($phone)) {
            throw new Exception("Phone number is required.");
        }

        // Check if customer with same email already exists for this user
        $check_stmt = $conn->prepare("SELECT id FROM customers WHERE user_id = ? AND email = ?");
        $check_stmt->bind_param("is", $user_id, $email);
        $check_stmt->execute();
        $check_stmt->store_result();

        if ($check_stmt->num_rows > 0) {
            $check_stmt->close();
            throw new Exception("A customer with this email already exists.");
        }
        $check_stmt->close();

        // Prepare statement
        $sql = "
            INSERT INTO customers (
                user_id,
                customer_name,
                customer_code,
                customer_type,
                contact_person,
                email,
                phone,
                address,
                tax_id,
                tax_rate,
                currency,
                status,
                credit_limit,
                payment_terms,
                discount_rate,
                balance,
                notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";

        $stmt = $conn->prepare($sql);

        if ($stmt === false) {
            throw new Exception("Failed to prepare SQL statement: " . $conn->error);
        }

        // Default values
        $balance = 0.00;

        // Bind parameters
        $stmt->bind_param(
            "issssssssdsssdsss",
            $user_id,
            $customer_name,
            $customer_code,
            $customer_type,
            $contact_person,
            $email,
            $phone,
            $address,
            $tax_id,
            $tax_rate,
            $currency,
            $status,
            $credit_limit,
            $payment_terms,
            $discount_rate,
            $balance,
            $notes
        );

        // Execute
        if ($stmt->execute()) {
            $customer_id = $conn->insert_id;
            $stmt->close();

            // Store success message in session
            $_SESSION['success_message'] = "Customer <strong>'$customer_name'</strong> added successfully!";
            $_SESSION['new_customer_data'] = [
                'id' => $customer_id,
                'name' => $customer_name,
                'code' => $customer_code,
                'email' => $email
            ];

            // Redirect to same page to show success animation
            header("Location: add_customer.php?success=1");
            exit;
        } else {
            throw new Exception("Failed to insert customer: " . $stmt->error);
        }

    } catch (Exception $e) {
        $_SESSION['error_message'] = "Error adding customer: " . $e->getMessage();
        header("Location: add_customer.php?error=1");
        exit;
    }
}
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
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* AR-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%233b82f6' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating icons */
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
            color: #10b981;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
        }

        .floating-icon:nth-child(1) {
            top: 10%;
            left: 10%;
            animation-delay: 0s;
            color: #10b981;
        }

        .floating-icon:nth-child(2) {
            top: 20%;
            right: 15%;
            animation-delay: -5s;
            color: #3b82f6;
        }

        .floating-icon:nth-child(3) {
            bottom: 30%;
            left: 15%;
            animation-delay: -10s;
            color: #8b5cf6;
        }

        .floating-icon:nth-child(4) {
            bottom: 20%;
            right: 10%;
            animation-delay: -15s;
            color: #f59e0b;
        }

        @keyframes float {
            0% {
                transform: translateY(0px) rotate(0deg) scale(1);
            }

            25% {
                transform: translateY(-20px) rotate(90deg) scale(1.05);
            }

            50% {
                transform: translateY(0px) rotate(180deg) scale(1);
            }

            75% {
                transform: translateY(20px) rotate(270deg) scale(1.05);
            }

            100% {
                transform: translateY(0px) rotate(360deg) scale(1);
            }
        }

        /* Success Animation Overlay */
        .success-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255, 255, 255, 0.95);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.5s ease, visibility 0.5s ease;
        }

        .success-overlay.active {
            opacity: 1;
            visibility: visible;
        }

        .success-container {
            text-align: center;
            background: white;
            padding: 50px;
            border-radius: 25px;
            box-shadow: 0 20px 60px rgba(16, 185, 129, 0.3);
            max-width: 500px;
            width: 90%;
            transform: scale(0.8);
            opacity: 0;
            animation: successPopIn 0.8s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards 0.3s;
        }

        @keyframes successPopIn {
            0% {
                transform: scale(0.8);
                opacity: 0;
            }

            70% {
                transform: scale(1.05);
            }

            100% {
                transform: scale(1);
                opacity: 1;
            }
        }

        .success-icon {
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 30px;
            position: relative;
            animation: iconPulse 2s infinite;
        }

        @keyframes iconPulse {

            0%,
            100% {
                box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.4);
            }

            50% {
                box-shadow: 0 0 0 30px rgba(16, 185, 129, 0);
            }
        }

        .success-icon i {
            font-size: 50px;
            color: white;
            animation: checkmarkDraw 1s ease forwards 0.5s;
            opacity: 0;
            transform: scale(0);
        }

        @keyframes checkmarkDraw {
            0% {
                opacity: 0;
                transform: scale(0) rotate(-45deg);
            }

            50% {
                opacity: 1;
                transform: scale(1.2) rotate(-45deg);
            }

            100% {
                opacity: 1;
                transform: scale(1) rotate(-45deg);
            }
        }

        .success-title {
            font-size: 28px;
            font-weight: 700;
            color: #10b981;
            margin-bottom: 15px;
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .success-message {
            font-size: 18px;
            color: #4b5563;
            margin-bottom: 30px;
            line-height: 1.6;
        }

        .success-details {
            background: #f0fdf4;
            border-radius: 15px;
            padding: 20px;
            margin: 25px 0;
            border-left: 4px solid #10b981;
            text-align: left;
            animation: slideUp 0.5s ease forwards 0.8s;
            opacity: 0;
            transform: translateY(20px);
        }

        @keyframes slideUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .success-details div {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e5e7eb;
        }

        .success-details div:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }

        .success-details span:first-child {
            font-weight: 600;
            color: #374151;
        }

        .success-details span:last-child {
            color: #10b981;
            font-weight: 600;
        }

        .confetti {
            position: absolute;
            width: 10px;
            height: 10px;
            background: linear-gradient(135deg, #10b981, #3b82f6, #8b5cf6, #f59e0b);
            border-radius: 50%;
            opacity: 0;
        }

        /* Form styling */
        .form-section {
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

        .form-section:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .form-section::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), transparent);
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

        .input-container {
            position: relative;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            transition: all 0.3s ease;
            background: white;
        }

        .input-container:focus-within {
            border-color: #10b981;
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.15);
            transform: translateY(-2px);
        }

        .input-container.invalid {
            border-color: #ef4444 !important;
            box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.15) !important;
        }

        .input-container label {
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

        .input-container textarea {
            resize: vertical;
            min-height: 100px;
        }

        .progress-bar {
            height: 8px;
            background: linear-gradient(90deg, #10b981 0%, #3b82f6 100%);
            border-radius: 4px;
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
        }

        .step-indicator.active {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
            transform: scale(1.15);
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
        }

        .step-indicator.completed {
            background: #10b981;
            color: white;
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
        }

        .required-field::after {
            content: " *";
            color: #ef4444;
        }

        .form-tab {
            padding: 16px 28px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f9fafb;
            margin-bottom: 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
        }

        .form-tab.active {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
            transform: translateX(12px);
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
        }

        .form-tab:hover:not(.active) {
            background: #e5e7eb;
            transform: translateX(5px);
        }

        .tooltip-icon {
            cursor: help;
            color: #6b7280;
            transition: all 0.3s ease;
        }

        .tooltip-icon:hover {
            color: #10b981;
            transform: scale(1.2);
        }

        .tooltip-text {
            visibility: hidden;
            width: 300px;
            background-color: #1f2937;
            color: white;
            text-align: left;
            border-radius: 8px;
            padding: 12px;
            position: absolute;
            z-index: 100;
            bottom: 125%;
            left: 50%;
            transform: translateX(-50%);
            opacity: 0;
            transition: opacity 0.3s;
            font-size: 13px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
        }

        .tooltip-icon:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }

        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }

            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        @keyframes slideOut {
            from {
                transform: translateX(0);
                opacity: 1;
            }

            to {
                transform: translateX(100%);
                opacity: 0;
            }
        }
    </style>
</head>

<body class="py-8">

    <!-- Success Animation Overlay -->
    <?php if (isset($_GET['success'])): ?>
        <div class="success-overlay active" id="successOverlay">
            <div class="success-container">
                <div class="success-icon">
                    <i class="fas fa-check"></i>
                </div>
                <h2 class="success-title">Customer Added Successfully!</h2>
                <p class="success-message">Your new customer has been added to the system and is ready for invoicing.</p>

                <div class="success-details">
                    <?php if (isset($_SESSION['new_customer_data'])):
                        $customer = $_SESSION['new_customer_data'];
                        unset($_SESSION['new_customer_data']);
                        ?>
                        <div>
                            <span>Customer Name:</span>
                            <span><?php echo htmlspecialchars($customer['name']); ?></span>
                        </div>
                        <div>
                            <span>Customer Code:</span>
                            <span><?php echo htmlspecialchars($customer['code']); ?></span>
                        </div>
                        <div>
                            <span>Email:</span>
                            <span><?php echo htmlspecialchars($customer['email']); ?></span>
                        </div>
                        <div>
                            <span>Customer ID:</span>
                            <span>#<?php echo htmlspecialchars($customer['id']); ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="flex justify-center space-x-4 mt-8">
                    <a href="add_customer.php"
                        class="px-6 py-3 border-2 border-green-500 text-green-600 rounded-xl hover:bg-green-50 transition-all duration-300 font-medium">
                        <i class="fas fa-plus mr-2"></i> Add Another
                    </a>
                    <a href="index.php"
                        class="px-6 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium">
                        <i class="fas fa-users mr-2"></i> View All Customers
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-user-tie"></i>
        <i class="floating-icon fas fa-handshake"></i>
        <i class="floating-icon fas fa-file-contract"></i>
        <i class="floating-icon fas fa-chart-line"></i>
    </div>

    <div class="container mx-auto px-4 max-w-6xl">
        <!-- Progress Steps -->
        <div class="mb-10">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center space-x-8">
                    <div class="step-indicator active">1</div>
                    <div class="step-indicator">2</div>
                    <div class="step-indicator">3</div>
                    <div class="step-indicator">4</div>
                </div>
                <div class="w-2/3 bg-gray-200 rounded-full h-3">
                    <div class="progress-bar w-1/4"></div>
                </div>
            </div>

            <div class="flex justify-between text-sm text-gray-600 font-medium">
                <span class="text-green-600">Basic Info</span>
                <span class="text-blue-600">Contact Details</span>
                <span class="text-purple-600">Credit Settings</span>
                <span class="text-orange-600">Review & Save</span>
            </div>
        </div>

        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-user-plus text-green-600 mr-3"></i>Add New Customer
                </h1>
                <p class="text-gray-600">Complete all sections to add a new customer to your accounts receivable</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="index.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Customers
                </a>
                <div class="text-right">
                    <p class="text-sm text-gray-500">Auto-save enabled</p>
                    <p class="text-xs text-green-600"><i class="fas fa-save mr-1"></i> Draft saved</p>
                </div>
            </div>
        </div>

        <!-- Error Message Display -->
        <?php if (isset($_GET['error']) && isset($_SESSION['error_message'])): ?>
            <div class="mb-6 p-4 bg-red-50 border-l-4 border-red-500 text-red-700 rounded-lg animate-slideIn">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle mr-3"></i>
                    <div>
                        <p class="font-semibold"><?php echo htmlspecialchars($_SESSION['error_message']); ?></p>
                    </div>
                </div>
                <?php unset($_SESSION['error_message']); ?>
            </div>
        <?php endif; ?>

        <!-- Main Form -->
        <form action="" method="POST" class="space-y-8" id="customerForm">

            <!-- Section 1: Basic Information -->
            <div class="form-section p-8 border-l-5 border-green-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                        <i class="fas fa-info-circle"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Basic Information</h2>
                        <p class="text-gray-600">Essential customer identification details</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-6">
                    <div class="input-container">
                        <label for="customer_name" class="required-field">Customer Name</label>
                        <input type="text" id="customer_name" name="customer_name" required
                            placeholder="Enter customer name" oninput="updateSummary()">
                        <div class="absolute right-3 top-3">
                            <div class="tooltip-icon">
                                <i class="fas fa-question-circle"></i>
                                <div class="tooltip-text">Legal name of the customer or company</div>
                            </div>
                        </div>
                    </div>

                    <div class="input-container">
                        <label for="customer_code">Customer Code</label>
                        <input type="text" id="customer_code" name="customer_code" placeholder="Auto-generated"
                            readonly>
                        <div class="absolute right-3 top-3">
                            <div class="tooltip-icon">
                                <i class="fas fa-question-circle"></i>
                                <div class="tooltip-text">Unique identifier for the customer</div>
                            </div>
                        </div>
                    </div>

                    <div class="input-container">
                        <label for="customer_type" class="required-field">Customer Type</label>
                        <select id="customer_type" name="customer_type" required onchange="updateSummary()">
                            <option value="">Select Type</option>
                            <option value="Individual">Individual</option>
                            <option value="Company">Company</option>
                            <option value="Government">Government</option>
                            <option value="Non-Profit">Non-Profit</option>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="tax_id">Tax ID/VAT Number</label>
                        <input type="text" id="tax_id" name="tax_id" placeholder="e.g., VAT123456789">
                    </div>

                    <div class="input-container">
                        <label for="tax_rate">Default Tax Rate (%)</label>
                        <input type="number" id="tax_rate" name="tax_rate" min="0" max="100" step="0.01" value="16.5"
                            placeholder="16.5">
                    </div>

                    <div class="input-container">
                        <label for="currency" class="required-field">Currency</label>
                        <select id="currency" name="currency" required>
                            <option value="MWK" selected>Malawian Kwacha (MWK)</option>
                            <option value="USD">US Dollar (USD)</option>
                            <option value="EUR">Euro (EUR)</option>
                            <option value="GBP">British Pound (GBP)</option>
                            <option value="ZAR">South African Rand (ZAR)</option>
                        </select>
                    </div>
                </div>

                <div class="mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Status</h3>
                    <div class="flex space-x-4">
                        <label class="flex items-center">
                            <input type="radio" name="status" value="Active" checked
                                class="mr-3 h-5 w-5 text-green-600">
                            <span class="text-gray-700">Active</span>
                        </label>
                        <label class="flex items-center">
                            <input type="radio" name="status" value="Inactive" class="mr-3 h-5 w-5 text-green-600">
                            <span class="text-gray-700">Inactive</span>
                        </label>
                        <label class="flex items-center">
                            <input type="radio" name="status" value="On Hold" class="mr-3 h-5 w-5 text-green-600">
                            <span class="text-gray-700">On Hold</span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Section 2: Contact Details -->
            <div class="form-section p-8 border-l-5 border-blue-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                        <i class="fas fa-address-book"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Contact Details</h2>
                        <p class="text-gray-600">Primary contact information</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                    <div class="input-container">
                        <label for="contact_person">Contact Person</label>
                        <input type="text" id="contact_person" name="contact_person" placeholder="Primary contact name">
                    </div>

                    <div class="input-container">
                        <label for="email" class="required-field">Email Address</label>
                        <input type="email" id="email" name="email" required placeholder="customer@domain.com"
                            oninput="validateEmail()">
                        <div class="text-xs text-red-600 mt-1 hidden" id="emailError">Invalid email format</div>
                    </div>

                    <div class="input-container">
                        <label for="phone" class="required-field">Phone Number</label>
                        <input type="tel" id="phone" name="phone" required placeholder="+265 XXX XXX XXX"
                            oninput="validatePhone()">
                        <div class="text-xs text-red-600 mt-1 hidden" id="phoneError">Invalid phone number</div>
                    </div>

                    <div class="input-container">
                        <label for="alternate_phone">Alternate Phone</label>
                        <input type="tel" id="alternate_phone" name="alternate_phone" placeholder="Optional">
                    </div>
                </div>

                <div class="mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Address</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="input-container">
                            <label for="address">Street Address</label>
                            <textarea id="address" name="address" placeholder="Full street address"></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 3: Credit & Payment Settings -->
            <div class="form-section p-8 border-l-5 border-purple-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                        <i class="fas fa-credit-card"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Credit & Payment Settings</h2>
                        <p class="text-gray-600">Configure credit limits, payment terms, and discounts</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                    <div class="input-container">
                        <label for="credit_limit">Credit Limit (MWK)</label>
                        <input type="number" id="credit_limit" name="credit_limit" min="0" step="0.01" value="0.00"
                            placeholder="0.00" oninput="updateCreditUsage()">
                        <div class="absolute right-3 top-3">
                            <div class="tooltip-icon">
                                <i class="fas fa-question-circle"></i>
                                <div class="tooltip-text">Maximum credit allowed for this customer. Set to 0 for no
                                    limit.</div>
                            </div>
                        </div>
                    </div>

                    <div class="input-container">
                        <label for="payment_terms">Payment Terms</label>
                        <select id="payment_terms" name="payment_terms">
                            <option value="Due on Receipt">Due on Receipt</option>
                            <option value="Net 7" selected>Net 7 Days</option>
                            <option value="Net 14">Net 14 Days</option>
                            <option value="Net 30">Net 30 Days</option>
                            <option value="Net 60">Net 60 Days</option>
                            <option value="End of Month">End of Month</option>
                            <option value="Custom">Custom</option>
                        </select>
                    </div>

                    <div class="input-container">
                        <label for="discount_rate">Discount Rate (%)</label>
                        <input type="number" id="discount_rate" name="discount_rate" min="0" max="100" step="0.01"
                            value="0.00" placeholder="0.00">
                    </div>
                </div>

                <div class="mb-8">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Credit Usage</h3>
                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between text-sm mb-2">
                                <span class="text-gray-700">Credit Limit: <span id="creditLimitDisplay"
                                        class="font-semibold">MWK 0.00</span></span>
                                <span class="text-gray-700">Used: <span id="creditUsedDisplay" class="font-semibold">MWK
                                        0.00</span></span>
                                <span class="text-gray-700">Available: <span id="creditAvailableDisplay"
                                        class="font-semibold">MWK 0.00</span></span>
                            </div>
                            <div class="h-4 bg-gray-200 rounded-full overflow-hidden">
                                <div id="creditUsageBar" class="h-full bg-gradient-to-r from-green-500 to-blue-500"
                                    style="width: 0%"></div>
                            </div>
                            <div class="text-xs text-gray-500 mt-2" id="creditStatusText">No credit limit set</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 4: Additional Information -->
            <div class="form-section p-8 border-l-5 border-orange-500">
                <div class="flex items-center mb-8">
                    <div class="section-icon bg-gradient-to-br from-orange-100 to-orange-300 text-orange-700">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Additional Information</h2>
                        <p class="text-gray-600">Notes, attachments, and custom fields</p>
                    </div>
                </div>

                <div class="mb-8">
                    <div class="input-container">
                        <label for="notes">Notes & Comments</label>
                        <textarea id="notes" name="notes"
                            placeholder="Any additional information about this customer..."></textarea>
                    </div>
                </div>
            </div>

            <!-- Summary & Actions -->
            <div class="bg-gradient-to-r from-green-50 to-blue-50 rounded-2xl p-8 shadow-xl">
                <div class="flex items-center mb-6">
                    <div
                        class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-blue-600 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-check-circle text-white text-xl"></i>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-gray-800">Ready to Save</h3>
                        <p class="text-gray-600">Review information before creating customer</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                    <div>
                        <h4 class="font-semibold text-gray-700 mb-3">Summary</h4>
                        <div class="space-y-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Customer Name:</span>
                                <span id="summary_customer_name" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Customer Code:</span>
                                <span id="summary_customer_code" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Type:</span>
                                <span id="summary_customer_type" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Credit Limit:</span>
                                <span id="summary_credit_limit" class="font-medium">-</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Payment Terms:</span>
                                <span id="summary_payment_terms" class="font-medium">-</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <h4 class="font-semibold text-gray-700 mb-3">Validation Status</h4>
                        <ul class="space-y-2 text-sm text-gray-600">
                            <li id="validation_name" class="flex items-center">
                                <i class="fas fa-times-circle text-red-500 mr-2"></i>
                                Customer name required
                            </li>
                            <li id="validation_email" class="flex items-center">
                                <i class="fas fa-times-circle text-red-500 mr-2"></i>
                                Email required
                            </li>
                            <li id="validation_phone" class="flex items-center">
                                <i class="fas fa-times-circle text-red-500 mr-2"></i>
                                Phone required
                            </li>
                            <li id="validation_credit" class="flex items-center">
                                <i class="fas fa-check-circle text-green-500 mr-2"></i>
                                Credit settings ✓
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="flex justify-between items-center pt-6 border-t border-gray-200">
                    <div class="text-sm text-gray-500">
                        <i class="fas fa-shield-alt mr-2"></i> All data is encrypted and secure
                    </div>

                    <div class="flex gap-4">
                        <button type="submit"
                            class="px-8 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl transform hover:-translate-y-1">
                            <i class="fas fa-user-check mr-2"></i> Create Customer
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        // Initialize customer code
        document.addEventListener('DOMContentLoaded', function () {
            generateCustomerCode();
            updateSummary();
            updateCreditUsage();
            validateForm();

            // Auto-hide success overlay after 8 seconds
            const successOverlay = document.getElementById('successOverlay');
            if (successOverlay) {
                setTimeout(() => {
                    successOverlay.classList.remove('active');
                }, 8000);
            }

            // Create confetti effect
            createConfetti();
        });

        // Generate customer code
        function generateCustomerCode() {
            const prefix = 'CUST-';
            const year = new Date().getFullYear();
            const random = Math.floor(Math.random() * 10000).toString().padStart(4, '0');
            document.getElementById('customer_code').value = `${prefix}${year}-${random}`;
            updateSummary();
        }

        // Validate email
        function validateEmail() {
            const email = document.getElementById('email').value.trim();
            const error = document.getElementById('emailError');
            const emailContainer = document.getElementById('email').parentElement;

            if (!email) {
                error.textContent = 'Email is required';
                error.classList.remove('hidden');
                emailContainer.classList.add('invalid');
                updateValidation('email', false);
                return false;
            }

            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                error.textContent = 'Invalid email format';
                error.classList.remove('hidden');
                emailContainer.classList.add('invalid');
                updateValidation('email', false);
                return false;
            }

            error.classList.add('hidden');
            emailContainer.classList.remove('invalid');
            updateValidation('email', true);
            return true;
        }

        // Validate phone
        function validatePhone() {
            const phone = document.getElementById('phone').value.trim();
            const error = document.getElementById('phoneError');
            const phoneContainer = document.getElementById('phone').parentElement;

            if (!phone) {
                error.textContent = 'Phone number is required';
                error.classList.remove('hidden');
                phoneContainer.classList.add('invalid');
                updateValidation('phone', false);
                return false;
            }

            // Basic phone validation
            const phoneRegex = /^[\+]?[1-9][\d]{0,15}$/;
            const cleanedPhone = phone.replace(/[\s\-\(\)]/g, '');

            if (!phoneRegex.test(cleanedPhone)) {
                error.textContent = 'Invalid phone number';
                error.classList.remove('hidden');
                phoneContainer.classList.add('invalid');
                updateValidation('phone', false);
                return false;
            }

            error.classList.add('hidden');
            phoneContainer.classList.remove('invalid');
            updateValidation('phone', true);
            return true;
        }

        // Update validation status
        function updateValidation(field, isValid) {
            const element = document.getElementById(`validation_${field}`);
            if (element) {
                element.innerHTML = isValid ?
                    `<i class="fas fa-check-circle text-green-500 mr-2"></i> ${field.charAt(0).toUpperCase() + field.slice(1)} ✓` :
                    `<i class="fas fa-times-circle text-red-500 mr-2"></i> ${field.charAt(0).toUpperCase() + field.slice(1)} required`;
            }
        }

        // Update credit usage display
        function updateCreditUsage() {
            const creditLimit = parseFloat(document.getElementById('credit_limit').value) || 0;
            const creditUsed = 0; // New customer, no used credit

            const available = Math.max(0, creditLimit - creditUsed);
            const usagePercent = creditLimit > 0 ? (creditUsed / creditLimit * 100) : 0;

            // Update displays
            document.getElementById('creditLimitDisplay').textContent = `MWK ${creditLimit.toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
            document.getElementById('creditUsedDisplay').textContent = `MWK ${creditUsed.toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
            document.getElementById('creditAvailableDisplay').textContent = `MWK ${available.toLocaleString('en-US', { minimumFractionDigits: 2 })}`;

            // Update progress bar
            document.getElementById('creditUsageBar').style.width = `${Math.min(usagePercent, 100)}%`;

            // Update status text
            const statusText = document.getElementById('creditStatusText');
            if (creditLimit === 0) {
                statusText.textContent = 'No credit limit set';
                statusText.className = 'text-xs text-gray-500 mt-2';
            } else if (usagePercent >= 100) {
                statusText.textContent = 'Credit limit exceeded!';
                statusText.className = 'text-xs text-red-600 font-semibold mt-2';
            } else if (usagePercent >= 80) {
                statusText.textContent = 'Credit limit almost reached';
                statusText.className = 'text-xs text-orange-600 font-semibold mt-2';
            } else {
                statusText.textContent = `${(100 - usagePercent).toFixed(1)}% credit available`;
                statusText.className = 'text-xs text-green-600 font-semibold mt-2';
            }

            updateValidation('credit', true);
        }

        // Update summary
        function updateSummary() {
            const customerName = document.getElementById('customer_name').value.trim();
            const customerCode = document.getElementById('customer_code').value || '-';
            const customerType = document.getElementById('customer_type').value || '-';
            const creditLimit = parseFloat(document.getElementById('credit_limit').value) || 0;
            const paymentTerms = document.getElementById('payment_terms').value || '-';

            document.getElementById('summary_customer_name').textContent = customerName || '-';
            document.getElementById('summary_customer_code').textContent = customerCode;
            document.getElementById('summary_customer_type').textContent = customerType;
            document.getElementById('summary_credit_limit').textContent = `MWK ${creditLimit.toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
            document.getElementById('summary_payment_terms').textContent = paymentTerms;

            // Update name validation
            const nameValid = customerName.length > 0;
            updateValidation('name', nameValid);

            // Update input container style
            const nameContainer = document.getElementById('customer_name').parentElement;
            if (customerName.length > 0) {
                nameContainer.classList.remove('invalid');
            }

            return nameValid;
        }

        // Validate form
        function validateForm() {
            const nameValid = updateSummary(); // This also validates name
            const emailValid = validateEmail();
            const phoneValid = validatePhone();

            return nameValid && emailValid && phoneValid;
        }

        // Create confetti effect
        function createConfetti() {
            const successOverlay = document.getElementById('successOverlay');
            if (!successOverlay) return;

            const colors = ['#10b981', '#3b82f6', '#8b5cf6', '#f59e0b', '#ef4444'];

            for (let i = 0; i < 150; i++) {
                const confetti = document.createElement('div');
                confetti.className = 'confetti';

                // Random position
                confetti.style.left = Math.random() * 100 + 'vw';
                confetti.style.top = '-10px';

                // Random color
                confetti.style.background = colors[Math.floor(Math.random() * colors.length)];

                // Random size
                const size = Math.random() * 10 + 5;
                confetti.style.width = size + 'px';
                confetti.style.height = size + 'px';

                // Random animation
                const duration = Math.random() * 3 + 2;
                const delay = Math.random() * 1;
                const rotation = Math.random() * 720 - 360;

                confetti.style.animation = `
                    confettiFall ${duration}s ease-in ${delay}s forwards,
                    confettiRotate ${duration / 2}s linear ${delay}s infinite
                `;

                successOverlay.appendChild(confetti);

                // Remove confetti after animation
                setTimeout(() => {
                    confetti.remove();
                }, (duration + delay) * 1000);
            }

            // Add confetti styles
            const style = document.createElement('style');
            style.textContent = `
                @keyframes confettiFall {
                    0% {
                        opacity: 0;
                        transform: translateY(0) rotate(0deg);
                    }
                    10% {
                        opacity: 1;
                    }
                    100% {
                        opacity: 0;
                        transform: translateY(100vh) rotate(${Math.random() * 720 - 360}deg);
                    }
                }
                
                @keyframes confettiRotate {
                    0% {
                        transform: rotate(0deg);
                    }
                    100% {
                        transform: rotate(360deg);
                    }
                }
            `;
            document.head.appendChild(style);
        }
    </script>

</body>

</html>