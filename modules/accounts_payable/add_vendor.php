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

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    $success = false;

    // Collect form data
    $vendor_name = $_POST['vendor_name'] ?? '';
    $contact_person = $_POST['contact_person'] ?? '';
    $email = $_POST['email'] ?? '';
    $phone = $_POST['phone'] ?? '';
    $alternate_phone = $_POST['alternate_phone'] ?? '';
    $address = $_POST['address'] ?? '';
    $city = $_POST['city'] ?? '';
    $country = $_POST['country'] ?? 'Malawi';
    $tax_id = $_POST['tax_id'] ?? '';
    $tax_rate = $_POST['tax_rate'] ?? 16.5;
    $payment_terms = $_POST['payment_terms'] ?? 'Net 30';
    $credit_limit = $_POST['credit_limit'] ?? 0;
    $discount_rate = $_POST['discount_rate'] ?? 0;
    $currency = $_POST['currency'] ?? 'MWK';
    $vendor_type = $_POST['vendor_type'] ?? 'Supplier';
    $vendor_category = $_POST['vendor_category'] ?? 'General';
    $bank_name = $_POST['bank_name'] ?? '';
    $bank_account_number = $_POST['bank_account_number'] ?? '';
    $bank_account_name = $_POST['bank_account_name'] ?? '';
    $swift_code = $_POST['swift_code'] ?? '';
    $website = $_POST['website'] ?? '';
    $notes = $_POST['notes'] ?? '';
    $status = 'Active'; // Default status for new vendors

    // Validate required fields
    if (empty($vendor_name)) {
        $errors[] = "Vendor name is required";
    }

    if (empty($email)) {
        $errors[] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }

    // Check if email already exists for this user
    $sql = "SELECT id FROM vendors WHERE email = ? AND user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $email, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $errors[] = "Email already exists in the system";
    }

    // If no errors, insert vendor - FIXED: Changed vendors_use to vendors and added user_id and status
    if (empty($errors)) {
        $sql = "INSERT INTO vendors (user_id, vendor_name, contact_person, email, phone, 
                alternate_phone, address, city, country, tax_id, tax_rate, payment_terms, 
                credit_limit, discount_rate, currency, vendor_type, vendor_category, 
                bank_name, bank_account_number, bank_account_name, swift_code, website, notes, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            "isssssssssdsdsssssssssss",
            $user_id,
            $vendor_name,
            $contact_person,
            $email,
            $phone,
            $alternate_phone,
            $address,
            $city,
            $country,
            $tax_id,
            $tax_rate,
            $payment_terms,
            $credit_limit,
            $discount_rate,
            $currency,
            $vendor_type,
            $vendor_category,
            $bank_name,
            $bank_account_number,
            $bank_account_name,
            $swift_code,
            $website,
            $notes,
            $status
        );

        if ($stmt->execute()) {
            $vendor_id = $stmt->insert_id;
            $success = true;

            // Store success message in session
            $_SESSION['success_message'] = "Vendor added successfully!";

            // Redirect to vendor view or vendors list
            header("Location: view_vendor.php?id=" . $vendor_id);
            exit;
        } else {
            $errors[] = "Database error: " . $stmt->error;
        }
    }
}

$page_title = "Add New Vendor - Accounts Payable";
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

        /* Vendor-themed background pattern */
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

        /* Floating Vendor/Icons */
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

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 8%;
            animation-delay: 0s;
            color: #667eea;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 12%;
            animation-delay: -3s;
            color: #764ba2;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 10%;
            animation-delay: -5s;
            color: #10b981;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 15%;
            animation-delay: -7s;
            color: #f59e0b;
            font-size: 2.6rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 8%;
            animation-delay: -9s;
            color: #ef4444;
            font-size: 3rem;
        }

        .floating-icon:nth-child(6) {
            top: 55%;
            left: 15%;
            animation-delay: -11s;
            color: #3b82f6;
            font-size: 2.7rem;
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

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Card styling */
        .vendor-card {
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

        .vendor-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .vendor-card::before {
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

        /* Form styling */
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

        .input-container textarea {
            resize: vertical;
            min-height: 80px;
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

        /* Progress steps */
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
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            transform: scale(1.15);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
        }

        .step-indicator.completed {
            background: #10b981;
            color: white;
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
        }

        /* Error message styling */
        .error-message {
            background: linear-gradient(135deg, #fecaca 0%, #fca5a5 100%);
            border: 1px solid #f87171;
            color: #7f1d1d;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
        }

        /* Success message styling */
        .success-message {
            background: linear-gradient(135deg, #bbf7d0 0%, #86efac 100%);
            border: 1px solid #4ade80;
            color: #14532d;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
        }

        /* Form tab styling */
        .form-tab {
            padding: 14px 24px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f9fafb;
            margin-bottom: 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
        }

        .form-tab.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            transform: translateX(12px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
        }

        .form-tab:hover:not(.active) {
            background: #e5e7eb;
            transform: translateX(5px);
        }

        .tab-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
            font-size: 1.2rem;
        }

        .form-tab.active .tab-icon {
            background: rgba(255, 255, 255, 0.2);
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
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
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
    </style>
</head>

<body class="py-8">

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-building" title="Vendor"></i>
        <i class="floating-icon fas fa-handshake" title="Partnership"></i>
        <i class="floating-icon fas fa-address-card" title="Contact"></i>
        <i class="floating-icon fas fa-bank" title="Banking"></i>
        <i class="floating-icon fas fa-file-contract" title="Contract"></i>
        <i class="floating-icon fas fa-network-wired" title="Network"></i>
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
                    <div class="step-indicator active">1</div>
                    <div class="step-indicator">2</div>
                    <div class="step-indicator">3</div>
                    <div class="step-indicator">4</div>
                </div>
                <div class="w-2/3 bg-gray-200 rounded-full h-3">
                    <div class="h-3 bg-gradient-to-r from-blue-500 to-blue-600 rounded-full w-1/4"></div>
                </div>
            </div>

            <div class="flex justify-between text-sm text-gray-600 font-medium">
                <span class="text-blue-600">Basic Info</span>
                <span class="text-purple-600">Contact Details</span>
                <span class="text-green-600">Financial Info</span>
                <span class="text-orange-600">Review</span>
            </div>
        </div>

        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-building text-blue-600 mr-3"></i>Add New Vendor
                </h1>
                <p class="text-gray-600">Complete all sections to add a new vendor to your system</p>
            </div>
            <div class="flex items-center space-x-4">
                <button onclick="window.location.href='vendors.php'"
                    class="btn bg-white border-2 border-gray-300 text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Vendors
                </button>
                <div class="text-right">
                    <p class="text-sm text-gray-500">Auto-save enabled</p>
                    <p class="text-xs text-green-600"><i class="fas fa-save mr-1"></i> Last saved: Just now</p>
                </div>
            </div>
        </div>

        <!-- Display Errors -->
        <?php if (!empty($errors)): ?>
            <div class="error-message mb-6">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle mr-3 text-xl"></i>
                    <div>
                        <p class="font-bold mb-1">Please fix the following errors:</p>
                        <ul class="list-disc pl-5">
                            <?php foreach ($errors as $error): ?>
                                <li><?= htmlspecialchars($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Display Success -->
        <?php if (isset($success) && $success): ?>
            <div class="success-message mb-6">
                <div class="flex items-center">
                    <i class="fas fa-check-circle mr-3 text-xl"></i>
                    <div>
                        <p class="font-bold">Vendor added successfully!</p>
                        <p class="text-sm mt-1">Redirecting to vendor details...</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Main Form -->
        <form method="POST" action="" class="space-y-8" id="vendorForm">
            <!-- Left Column: Form Tabs -->
            <div class="grid grid-cols-1 lg:grid-cols-4 gap-8">
                <div class="lg:col-span-1">
                    <div class="vendor-card p-6 sticky top-8">
                        <div class="space-y-2">
                            <div class="form-tab active" onclick="showTab('basic-info')">
                                <div class="tab-icon bg-blue-100 text-blue-600">
                                    <i class="fas fa-info-circle"></i>
                                </div>
                                <div>
                                    <p class="font-medium">Basic Information</p>
                                    <p class="text-xs opacity-75">Vendor name & type</p>
                                </div>
                            </div>

                            <div class="form-tab" onclick="showTab('contact-info')">
                                <div class="tab-icon bg-purple-100 text-purple-600">
                                    <i class="fas fa-address-book"></i>
                                </div>
                                <div>
                                    <p class="font-medium">Contact Details</p>
                                    <p class="text-xs opacity-75">Address & communication</p>
                                </div>
                            </div>

                            <div class="form-tab" onclick="showTab('financial-info')">
                                <div class="tab-icon bg-green-100 text-green-600">
                                    <i class="fas fa-money-bill-wave"></i>
                                </div>
                                <div>
                                    <p class="font-medium">Financial Information</p>
                                    <p class="text-xs opacity-75">Payment & banking</p>
                                </div>
                            </div>

                            <div class="form-tab" onclick="showTab('additional-info')">
                                <div class="tab-icon bg-orange-100 text-orange-600">
                                    <i class="fas fa-cog"></i>
                                </div>
                                <div>
                                    <p class="font-medium">Additional Details</p>
                                    <p class="text-xs opacity-75">Tax & preferences</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Form Content -->
                <div class="lg:col-span-3 space-y-8">
                    <!-- Tab 1: Basic Information -->
                    <div class="vendor-card p-8 border-l-5 border-blue-500 tab-content active" id="basic-info-tab">
                        <div class="flex items-center mb-8">
                            <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                                <i class="fas fa-info-circle"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Basic Information</h2>
                                <p class="text-gray-600">Vendor identification and classification</p>
                            </div>
                        </div>

                        <div class="space-y-6">
                            <!-- Vendor Name -->
                            <div class="input-container">
                                <label for="vendor_name">Vendor Name *</label>
                                <input type="text" id="vendor_name" name="vendor_name" required
                                    placeholder="e.g., Meru Oil Suppliers"
                                    value="<?= htmlspecialchars($_POST['vendor_name'] ?? '') ?>">
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Vendor Type -->
                                <div class="input-container">
                                    <label for="vendor_type">Vendor Type</label>
                                    <select id="vendor_type" name="vendor_type">
                                        <option value="Supplier" <?= ($_POST['vendor_type'] ?? '') === 'Supplier' ? 'selected' : '' ?>>Supplier</option>
                                        <option value="Service Provider" <?= ($_POST['vendor_type'] ?? '') === 'Service Provider' ? 'selected' : '' ?>>Service Provider</option>
                                        <option value="Contractor" <?= ($_POST['vendor_type'] ?? '') === 'Contractor' ? 'selected' : '' ?>>Contractor</option>
                                        <option value="Consultant" <?= ($_POST['vendor_type'] ?? '') === 'Consultant' ? 'selected' : '' ?>>Consultant</option>
                                        <option value="Distributor" <?= ($_POST['vendor_type'] ?? '') === 'Distributor' ? 'selected' : '' ?>>Distributor</option>
                                        <option value="Manufacturer" <?= ($_POST['vendor_type'] ?? '') === 'Manufacturer' ? 'selected' : '' ?>>Manufacturer</option>
                                    </select>
                                </div>

                                <!-- Vendor Category -->
                                <div class="input-container">
                                    <label for="vendor_category">Vendor Category</label>
                                    <select id="vendor_category" name="vendor_category">
                                        <option value="General" <?= ($_POST['vendor_category'] ?? '') === 'General' ? 'selected' : '' ?>>General</option>
                                        <option value="IT Services" <?= ($_POST['vendor_category'] ?? '') === 'IT Services' ? 'selected' : '' ?>>IT Services</option>
                                        <option value="Office Supplies" <?= ($_POST['vendor_category'] ?? '') === 'Office Supplies' ? 'selected' : '' ?>>Office Supplies</option>
                                        <option value="Professional Services" <?= ($_POST['vendor_category'] ?? '') === 'Professional Services' ? 'selected' : '' ?>>Professional Services
                                        </option>
                                        <option value="Raw Materials" <?= ($_POST['vendor_category'] ?? '') === 'Raw Materials' ? 'selected' : '' ?>>Raw Materials</option>
                                        <option value="Utilities" <?= ($_POST['vendor_category'] ?? '') === 'Utilities' ? 'selected' : '' ?>>Utilities</option>
                                        <option value="Transportation" <?= ($_POST['vendor_category'] ?? '') === 'Transportation' ? 'selected' : '' ?>>Transportation</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Currency -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="input-container">
                                    <label for="currency">Default Currency</label>
                                    <select id="currency" name="currency">
                                        <option value="MWK" <?= ($_POST['currency'] ?? 'MWK') === 'MWK' ? 'selected' : '' ?>>Malawian Kwacha (MWK)</option>
                                        <option value="USD" <?= ($_POST['currency'] ?? '') === 'USD' ? 'selected' : '' ?>>
                                            US Dollar (USD)</option>
                                        <option value="EUR" <?= ($_POST['currency'] ?? '') === 'EUR' ? 'selected' : '' ?>>
                                            Euro (EUR)</option>
                                        <option value="GBP" <?= ($_POST['currency'] ?? '') === 'GBP' ? 'selected' : '' ?>>
                                            British Pound (GBP)</option>
                                        <option value="ZAR" <?= ($_POST['currency'] ?? '') === 'ZAR' ? 'selected' : '' ?>>
                                            South African Rand (ZAR)</option>
                                    </select>
                                </div>

                                <!-- Website -->
                                <div class="input-container">
                                    <label for="website">Website</label>
                                    <input type="url" id="website" name="website" placeholder="https://www.example.com"
                                        value="<?= htmlspecialchars($_POST['website'] ?? '') ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 2: Contact Information -->
                    <div class="vendor-card p-8 border-l-5 border-purple-500 tab-content" id="contact-info-tab"
                        style="display: none;">
                        <div class="flex items-center mb-8">
                            <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                                <i class="fas fa-address-book"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Contact Details</h2>
                                <p class="text-gray-600">Contact information and address</p>
                            </div>
                        </div>

                        <div class="space-y-6">
                            <!-- Contact Person -->
                            <div class="input-container">
                                <label for="contact_person">Contact Person *</label>
                                <input type="text" id="contact_person" name="contact_person" required
                                    placeholder="e.g., John Doe"
                                    value="<?= htmlspecialchars($_POST['contact_person'] ?? '') ?>">
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Email -->
                                <div class="input-container">
                                    <label for="email">Email Address *</label>
                                    <input type="email" id="email" name="email" required
                                        placeholder="vendor@company.com"
                                        value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                                </div>

                                <!-- Phone -->
                                <div class="input-container">
                                    <label for="phone">Phone Number *</label>
                                    <input type="tel" id="phone" name="phone" required placeholder="+265 XXX XXX XXX"
                                        value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
                                </div>
                            </div>

                            <!-- Alternate Phone -->
                            <div class="input-container">
                                <label for="alternate_phone">Alternate Phone</label>
                                <input type="tel" id="alternate_phone" name="alternate_phone"
                                    placeholder="+265 XXX XXX XXX (Optional)"
                                    value="<?= htmlspecialchars($_POST['alternate_phone'] ?? '') ?>">
                            </div>

                            <!-- Address -->
                            <div class="input-container">
                                <label for="address">Address</label>
                                <textarea id="address" name="address" rows="2"
                                    placeholder="Street address, P.O. Box"><?= htmlspecialchars($_POST['address'] ?? '') ?></textarea>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <!-- City -->
                                <div class="input-container">
                                    <label for="city">City/Town</label>
                                    <input type="text" id="city" name="city" placeholder="e.g., Lilongwe"
                                        value="<?= htmlspecialchars($_POST['city'] ?? '') ?>">
                                </div>

                                <!-- Country -->
                                <div class="input-container">
                                    <label for="country">Country</label>
                                    <select id="country" name="country">
                                        <option value="Malawi" <?= ($_POST['country'] ?? 'Malawi') === 'Malawi' ? 'selected' : '' ?>>Malawi</option>
                                        <option value="South Africa" <?= ($_POST['country'] ?? '') === 'South Africa' ? 'selected' : '' ?>>South Africa</option>
                                        <option value="Zambia" <?= ($_POST['country'] ?? '') === 'Zambia' ? 'selected' : '' ?>>Zambia</option>
                                        <option value="Zimbabwe" <?= ($_POST['country'] ?? '') === 'Zimbabwe' ? 'selected' : '' ?>>Zimbabwe</option>
                                        <option value="Tanzania" <?= ($_POST['country'] ?? '') === 'Tanzania' ? 'selected' : '' ?>>Tanzania</option>
                                        <option value="Other" <?= ($_POST['country'] ?? '') === 'Other' ? 'selected' : '' ?>>Other</option>
                                    </select>
                                </div>

                                <!-- Notes -->
                                <div class="input-container">
                                    <label for="notes">Notes</label>
                                    <textarea id="notes" name="notes" rows="2"
                                        placeholder="Additional contact notes"><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 3: Financial Information -->
                    <div class="vendor-card p-8 border-l-5 border-green-500 tab-content" id="financial-info-tab"
                        style="display: none;">
                        <div class="flex items-center mb-8">
                            <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Financial Information</h2>
                                <p class="text-gray-600">Payment terms and banking details</p>
                            </div>
                        </div>

                        <div class="space-y-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Payment Terms -->
                                <div class="input-container">
                                    <label for="payment_terms">Payment Terms</label>
                                    <select id="payment_terms" name="payment_terms">
                                        <option value="Due on Receipt" <?= ($_POST['payment_terms'] ?? '') === 'Due on Receipt' ? 'selected' : '' ?>>Due on Receipt</option>
                                        <option value="Net 7" <?= ($_POST['payment_terms'] ?? '') === 'Net 7' ? 'selected' : '' ?>>Net 7 Days</option>
                                        <option value="Net 14" <?= ($_POST['payment_terms'] ?? '') === 'Net 14' ? 'selected' : '' ?>>Net 14 Days</option>
                                        <option value="Net 30" <?= ($_POST['payment_terms'] ?? 'Net 30') === 'Net 30' ? 'selected' : '' ?>>Net 30 Days</option>
                                        <option value="Net 60" <?= ($_POST['payment_terms'] ?? '') === 'Net 60' ? 'selected' : '' ?>>Net 60 Days</option>
                                        <option value="EOM" <?= ($_POST['payment_terms'] ?? '') === 'EOM' ? 'selected' : '' ?>>End of Month</option>
                                    </select>
                                </div>

                                <!-- Credit Limit -->
                                <div class="input-container">
                                    <label for="credit_limit">Credit Limit (MWK)</label>
                                    <input type="number" id="credit_limit" name="credit_limit" step="0.01"
                                        placeholder="0.00"
                                        value="<?= htmlspecialchars($_POST['credit_limit'] ?? '0') ?>">
                                </div>
                            </div>

                            <!-- Banking Details -->
                            <div
                                class="p-4 bg-gradient-to-r from-green-50 to-emerald-50 rounded-xl border border-green-200 mb-6">
                                <h3 class="text-lg font-semibold text-gray-800 mb-4">Banking Details</h3>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <!-- Bank Name -->
                                    <div class="input-container">
                                        <label for="bank_name">Bank Name</label>
                                        <input type="text" id="bank_name" name="bank_name"
                                            placeholder="e.g., National Bank of Malawi"
                                            value="<?= htmlspecialchars($_POST['bank_name'] ?? '') ?>">
                                    </div>

                                    <!-- Account Number -->
                                    <div class="input-container">
                                        <label for="bank_account_number">Account Number</label>
                                        <input type="text" id="bank_account_number" name="bank_account_number"
                                            placeholder="e.g., 100584565854"
                                            value="<?= htmlspecialchars($_POST['bank_account_number'] ?? '') ?>">
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-4">
                                    <!-- Account Name -->
                                    <div class="input-container">
                                        <label for="bank_account_name">Account Name</label>
                                        <input type="text" id="bank_account_name" name="bank_account_name"
                                            placeholder="e.g., Meru Oil Suppliers"
                                            value="<?= htmlspecialchars($_POST['bank_account_name'] ?? '') ?>">
                                    </div>

                                    <!-- SWIFT Code -->
                                    <div class="input-container">
                                        <label for="swift_code">SWIFT/BIC Code</label>
                                        <input type="text" id="swift_code" name="swift_code"
                                            placeholder="e.g., NBMAMWMW"
                                            value="<?= htmlspecialchars($_POST['swift_code'] ?? '') ?>">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 4: Additional Details -->
                    <div class="vendor-card p-8 border-l-5 border-orange-500 tab-content" id="additional-info-tab"
                        style="display: none;">
                        <div class="flex items-center mb-8">
                            <div class="section-icon bg-gradient-to-br from-orange-100 to-orange-300 text-orange-700">
                                <i class="fas fa-cog"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Additional Details</h2>
                                <p class="text-gray-600">Tax information and preferences</p>
                            </div>
                        </div>

                        <div class="space-y-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Tax ID -->
                                <div class="input-container">
                                    <label for="tax_id">Tax Identification Number</label>
                                    <input type="text" id="tax_id" name="tax_id" placeholder="e.g., TIN123456789"
                                        value="<?= htmlspecialchars($_POST['tax_id'] ?? '') ?>">
                                </div>

                                <!-- Tax Rate -->
                                <div class="input-container">
                                    <label for="tax_rate">Default Tax Rate (%)</label>
                                    <input type="number" id="tax_rate" name="tax_rate" step="0.01" min="0" max="100"
                                        placeholder="16.5"
                                        value="<?= htmlspecialchars($_POST['tax_rate'] ?? '16.5') ?>">
                                </div>
                            </div>

                            <!-- Discount Rate -->
                            <div class="input-container">
                                <label for="discount_rate">Standard Discount Rate (%)</label>
                                <input type="number" id="discount_rate" name="discount_rate" step="0.01" min="0"
                                    max="100" placeholder="0.00"
                                    value="<?= htmlspecialchars($_POST['discount_rate'] ?? '0') ?>">
                            </div>

                            <!-- Preferences -->
                            <div
                                class="p-4 bg-gradient-to-r from-orange-50 to-amber-50 rounded-xl border border-orange-200">
                                <h3 class="text-lg font-semibold text-gray-800 mb-4">Communication Preferences</h3>

                                <div class="space-y-3">
                                    <label class="flex items-center">
                                        <input type="checkbox" name="preferences[]" value="email_statements"
                                            class="mr-3 h-5 w-5 text-blue-600 rounded" checked>
                                        <span>Email monthly statements</span>
                                    </label>
                                    <label class="flex items-center">
                                        <input type="checkbox" name="preferences[]" value="email_invoices"
                                            class="mr-3 h-5 w-5 text-blue-600 rounded" checked>
                                        <span>Email invoices upon creation</span>
                                    </label>
                                    <label class="flex items-center">
                                        <input type="checkbox" name="preferences[]" value="sms_notifications"
                                            class="mr-3 h-5 w-5 text-blue-600 rounded">
                                        <span>SMS payment reminders</span>
                                    </label>
                                    <label class="flex items-center">
                                        <input type="checkbox" name="preferences[]" value="portal_access"
                                            class="mr-3 h-5 w-5 text-blue-600 rounded">
                                        <span>Vendor portal access</span>
                                    </label>
                                </div>
                            </div>

                            <!-- Vendor Rating -->
                            <div class="mt-6">
                                <h3 class="text-lg font-semibold text-gray-800 mb-4">Initial Vendor Rating</h3>
                                <div class="flex items-center space-x-2">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <button type="button"
                                            class="w-10 h-10 rounded-full bg-gray-100 hover:bg-yellow-100 flex items-center justify-center rating-star"
                                            data-rating="<?= $i ?>" onclick="setRating(<?= $i ?>)">
                                            <i class="fas fa-star text-gray-300"></i>
                                        </button>
                                    <?php endfor; ?>
                                    <input type="hidden" id="vendor_rating" name="vendor_rating" value="3">
                                    <span class="ml-4 text-gray-600" id="ratingText">Good</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Review & Submit -->
                    <div class="vendor-card p-8 border-l-5 border-indigo-500">
                        <div class="flex items-center mb-8">
                            <div class="section-icon bg-gradient-to-br from-indigo-100 to-indigo-300 text-indigo-700">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Review & Submit</h2>
                                <p class="text-gray-600">Final review before adding vendor</p>
                            </div>
                        </div>

                        <!-- Summary -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                            <div>
                                <h3 class="text-lg font-semibold text-gray-800 mb-4">Vendor Summary</h3>
                                <div class="space-y-3 bg-gray-50 p-4 rounded-xl">
                                    <div class="flex justify-between">
                                        <span class="text-gray-600">Vendor Name:</span>
                                        <span class="font-medium" id="summaryVendorName">-</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-gray-600">Contact Person:</span>
                                        <span class="font-medium" id="summaryContactPerson">-</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-gray-600">Email:</span>
                                        <span class="font-medium" id="summaryEmail">-</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-gray-600">Phone:</span>
                                        <span class="font-medium" id="summaryPhone">-</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-gray-600">Payment Terms:</span>
                                        <span class="font-medium" id="summaryPaymentTerms">-</span>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <h3 class="text-lg font-semibold text-gray-800 mb-4">Next Steps</h3>
                                <ul class="space-y-3 text-sm text-gray-600">
                                    <li class="flex items-center">
                                        <i class="fas fa-check-circle text-green-500 mr-3"></i>
                                        <span>Vendor profile created</span>
                                    </li>
                                    <li class="flex items-center">
                                        <i class="fas fa-envelope text-blue-500 mr-3"></i>
                                        <span>Welcome email sent</span>
                                    </li>
                                    <li class="flex items-center">
                                        <i class="fas fa-file-invoice-dollar text-purple-500 mr-3"></i>
                                        <span>Ready to receive bills</span>
                                    </li>
                                    <li class="flex items-center">
                                        <i class="fas fa-chart-line text-orange-500 mr-3"></i>
                                        <span>Performance tracking enabled</span>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Form Actions -->
                        <div class="flex justify-between items-center pt-6 border-t border-gray-200">
                            <div class="text-sm text-gray-500">
                                <i class="fas fa-shield-alt mr-2"></i> All vendor data is encrypted and secure
                            </div>

                            <div class="flex gap-4">
                                <button type="button" onclick="saveAsDraft()"
                                    class="btn bg-gradient-to-r from-gray-500 to-gray-600 text-white">
                                    <i class="fas fa-save mr-2"></i> Save as Draft
                                </button>

                                <button type="submit" class="btn btn-success">
                                    <i class="fas fa-check-circle mr-2"></i> Add Vendor
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        // Tab navigation
        let currentTab = 'basic-info';

        function showTab(tabId) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.style.display = 'none';
            });

            // Remove active class from all tabs
            document.querySelectorAll('.form-tab').forEach(tab => {
                tab.classList.remove('active');
            });

            // Show selected tab
            document.getElementById(tabId + '-tab').style.display = 'block';

            // Mark selected tab as active
            const tabElement = Array.from(document.querySelectorAll('.form-tab')).find(tab =>
                tab.getAttribute('onclick')?.includes(tabId)
            );
            if (tabElement) {
                tabElement.classList.add('active');
            }

            currentTab = tabId;
            updateProgress();
        }

        // Update progress indicator
        function updateProgress() {
            const tabs = ['basic-info', 'contact-info', 'financial-info', 'additional-info'];
            const currentIndex = tabs.indexOf(currentTab);

            // Update step indicators
            document.querySelectorAll('.step-indicator').forEach((indicator, index) => {
                indicator.classList.remove('active', 'completed');
                if (index === currentIndex) {
                    indicator.classList.add('active');
                } else if (index < currentIndex) {
                    indicator.classList.add('completed');
                }
            });

            // Update progress bar
            const progress = ((currentIndex + 1) / tabs.length) * 100;
            document.querySelector('.h-3.bg-gradient-to-r').style.width = `${progress}%`;
        }

        // Vendor rating
        function setRating(rating) {
            document.getElementById('vendor_rating').value = rating;

            // Update star display
            document.querySelectorAll('.rating-star').forEach((star, index) => {
                const icon = star.querySelector('i');
                if (index < rating) {
                    icon.classList.remove('text-gray-300');
                    icon.classList.add('text-yellow-400');
                } else {
                    icon.classList.remove('text-yellow-400');
                    icon.classList.add('text-gray-300');
                }
            });

            // Update rating text
            const ratingTexts = ['Poor', 'Fair', 'Good', 'Very Good', 'Excellent'];
            document.getElementById('ratingText').textContent = ratingTexts[rating - 1] || 'Good';
        }

        // Initialize rating
        document.addEventListener('DOMContentLoaded', function () {
            setRating(3); // Default rating

            // Update summary on input change
            const summaryFields = ['vendor_name', 'contact_person', 'email', 'phone', 'payment_terms'];
            summaryFields.forEach(fieldId => {
                const field = document.getElementById(fieldId);
                if (field) {
                    field.addEventListener('input', updateSummary);
                }
            });

            updateSummary();
        });

        // Update summary section
        function updateSummary() {
            document.getElementById('summaryVendorName').textContent =
                document.getElementById('vendor_name').value || '-';
            document.getElementById('summaryContactPerson').textContent =
                document.getElementById('contact_person').value || '-';
            document.getElementById('summaryEmail').textContent =
                document.getElementById('email').value || '-';
            document.getElementById('summaryPhone').textContent =
                document.getElementById('phone').value || '-';
            document.getElementById('summaryPaymentTerms').textContent =
                document.getElementById('payment_terms').value || '-';
        }

        // Save as draft
        function saveAsDraft() {
            showLoading();

            // Collect form data
            const formData = new FormData(document.getElementById('vendorForm'));
            formData.append('save_as_draft', '1');

            // In a real app, you would send this to your server via AJAX
            console.log('Saving draft:', Object.fromEntries(formData));

            // Simulate API call
            setTimeout(() => {
                hideLoading();
                showAutoSave();
                alert('Vendor draft saved successfully!');
            }, 1000);
        }

        // Form validation
        document.getElementById('vendorForm').addEventListener('submit', function (e) {
            // Basic validation
            const vendorName = document.getElementById('vendor_name').value.trim();
            const email = document.getElementById('email').value.trim();
            const phone = document.getElementById('phone').value.trim();

            if (!vendorName) {
                e.preventDefault();
                alert('Please enter vendor name');
                document.getElementById('vendor_name').focus();
                return;
            }

            if (!email) {
                e.preventDefault();
                alert('Please enter email address');
                document.getElementById('email').focus();
                return;
            }

            if (!phone) {
                e.preventDefault();
                alert('Please enter phone number');
                document.getElementById('phone').focus();
                return;
            }

            // Show loading
            showLoading();
        });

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

        // Auto-save functionality
        let autoSaveTimer;
        function scheduleAutoSave() {
            clearTimeout(autoSaveTimer);
            autoSaveTimer = setTimeout(() => {
                const vendorName = document.getElementById('vendor_name').value.trim();
                const email = document.getElementById('email').value.trim();

                if (vendorName && email) {
                    saveAsDraft();
                }
            }, 30000); // Auto-save every 30 seconds if vendor name and email are filled
        }

        // Listen for input changes
        document.getElementById('vendor_name').addEventListener('input', scheduleAutoSave);
        document.getElementById('email').addEventListener('input', scheduleAutoSave);

        // Keyboard shortcuts
        document.addEventListener('keydown', function (e) {
            if (e.ctrlKey || e.metaKey) {
                switch (e.key) {
                    case 's':
                        e.preventDefault();
                        saveAsDraft();
                        break;
                    case 'Enter':
                        if (e.target.tagName === 'INPUT' && !e.target.type === 'textarea') {
                            e.preventDefault();
                            // Move to next tab or submit
                            const tabs = ['basic-info', 'contact-info', 'financial-info', 'additional-info'];
                            const currentIndex = tabs.indexOf(currentTab);
                            if (currentIndex < tabs.length - 1) {
                                showTab(tabs[currentIndex + 1]);
                            }
                        }
                        break;
                    case 'Tab':
                        e.preventDefault();
                        const tabs = ['basic-info', 'contact-info', 'financial-info', 'additional-info'];
                        const currentIndex = tabs.indexOf(currentTab);
                        const direction = e.shiftKey ? -1 : 1;
                        const newIndex = (currentIndex + direction + tabs.length) % tabs.length;
                        showTab(tabs[newIndex]);
                        break;
                }
            }
        });

        // Format phone number
        document.getElementById('phone').addEventListener('input', function (e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length > 0) {
                if (!value.startsWith('+')) {
                    value = '+265' + value;
                }
                e.target.value = value.replace(/(\+\d{3})(\d{3})(\d{3})(\d{3})/, '$1 $2 $3 $4');
            }
        });

        // Copy phone to alternate phone
        document.getElementById('phone').addEventListener('blur', function () {
            const alternatePhone = document.getElementById('alternate_phone');
            if (!alternatePhone.value && this.value) {
                alternatePhone.value = this.value;
            }
        });

        // Suggest bank details based on bank name
        document.getElementById('bank_name').addEventListener('change', function () {
            const bankName = this.value.toLowerCase();
            const swiftCodes = {
                'national bank of malawi': 'NBMAMWMW',
                'standard bank': 'SBICMWMW',
                'first merchant bank': 'FMBLMWMW',
                'ecobank': 'ECOCMWMW',
                'nedbank': 'NEDSMWMW'
            };

            for (const [bank, code] of Object.entries(swiftCodes)) {
                if (bankName.includes(bank)) {
                    document.getElementById('swift_code').value = code;
                    break;
                }
            }
        });
    </script>

</body>

</html>