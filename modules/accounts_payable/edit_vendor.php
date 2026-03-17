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

// Include database connection with absolute path
require_once __DIR__ . '/../../includes/db_connect.php';
require_once __DIR__ . '/../../includes/functions.php';

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = '';
$vendor = null; // Initialize vendor variable

// Check if a vendor ID is provided in the URL
if (isset($_GET['id'])) {
    $vendor_id = intval($_GET['id']);

    // Fetch the existing vendor data - FIXED: Changed vendors_use to vendors and added user_id
    try {
        $stmt = $conn->prepare("SELECT * FROM vendors WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ii", $vendor_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $vendor = $result->fetch_assoc();
        } else {
            $message = "Vendor not found or you do not have permission to edit it.";
            $message_type = "error";
        }
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        $message = "Database Error: " . $e->getMessage();
        $message_type = "error";
    }
} else {
    // If no vendor ID, redirect to the vendors list page
    header("Location: vendors.php");
    exit;
}

// Check if the form was submitted to update the vendor
if ($_SERVER["REQUEST_METHOD"] == "POST" && $vendor) {
    // Sanitize and validate form data
    $vendor_name = trim($_POST['vendor_name'] ?? '');
    $contact_person = trim($_POST['contact_person'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $alternate_phone = trim($_POST['alternate_phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $country = trim($_POST['country'] ?? 'Malawi');
    $tax_id = trim($_POST['tax_id'] ?? '');
    $tax_rate = $_POST['tax_rate'] ?? 16.5;
    $payment_terms = $_POST['payment_terms'] ?? 'Net 30';
    $credit_limit = $_POST['credit_limit'] ?? 0;
    $discount_rate = $_POST['discount_rate'] ?? 0;
    $currency = $_POST['currency'] ?? 'MWK';
    $vendor_type = $_POST['vendor_type'] ?? 'Supplier';
    $vendor_category = $_POST['vendor_category'] ?? 'General';
    $bank_name = trim($_POST['bank_name'] ?? '');
    $bank_account_number = trim($_POST['bank_account_number'] ?? '');
    $bank_account_name = trim($_POST['bank_account_name'] ?? '');
    $swift_code = trim($_POST['swift_code'] ?? '');
    $website = trim($_POST['website'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $status = $_POST['status'] ?? 'Active';

    if (empty($vendor_name) || empty($email) || empty($phone)) {
        $message = "Vendor name, email, and phone are required fields.";
        $message_type = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Invalid email format.";
        $message_type = "error";
    } else {
        try {
            // Check if email already exists for another vendor
            $check_stmt = $conn->prepare("SELECT id FROM vendors WHERE email = ? AND user_id = ? AND id != ?");
            $check_stmt->bind_param("sii", $email, $user_id, $vendor_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();

            if ($check_result->num_rows > 0) {
                $message = "Email already exists for another vendor.";
                $message_type = "error";
            } else {
                // Prepare and bind the SQL UPDATE statement - FIXED: Changed vendors_use to vendors
                $stmt = $conn->prepare("
                    UPDATE vendors
                    SET vendor_name = ?, contact_person = ?, email = ?, phone = ?, 
                        alternate_phone = ?, address = ?, city = ?, country = ?, 
                        tax_id = ?, tax_rate = ?, payment_terms = ?, credit_limit = ?, 
                        discount_rate = ?, currency = ?, vendor_type = ?, vendor_category = ?, 
                        bank_name = ?, bank_account_number = ?, bank_account_name = ?, 
                        swift_code = ?, website = ?, notes = ?, status = ?
                    WHERE id = ? AND user_id = ?
                ");

                $stmt->bind_param(
                    "sssssssssdsdsssssssssssii",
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
                    $status,
                    $vendor_id,
                    $user_id
                );

                // Execute the statement and check for success
                if ($stmt->execute()) {
                    $message = "Vendor " . htmlspecialchars($vendor_name) . " updated successfully!";
                    $message_type = "success";

                    // Refresh vendor data
                    $refresh_stmt = $conn->prepare("SELECT * FROM vendors WHERE id = ? AND user_id = ?");
                    $refresh_stmt->bind_param("ii", $vendor_id, $user_id);
                    $refresh_stmt->execute();
                    $refresh_result = $refresh_stmt->get_result();
                    $vendor = $refresh_result->fetch_assoc();
                    $refresh_stmt->close();
                } else {
                    $message = "Error: " . $stmt->error;
                    $message_type = "error";
                }
                $stmt->close();
            }
            $check_stmt->close();
        } catch (mysqli_sql_exception $e) {
            $message = "Database Error: " . $e->getMessage();
            $message_type = "error";
        }
    }
}

$page_title = "Edit Vendor - Accounts Payable";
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
        <i class="floating-icon fas fa-building" title="Vendor"></i>
        <i class="floating-icon fas fa-handshake" title="Partnership"></i>
        <i class="floating-icon fas fa-address-card" title="Contact"></i>
        <i class="floating-icon fas fa-bank" title="Banking"></i>
        <i class="floating-icon fas fa-file-contract" title="Contract"></i>
        <i class="floating-icon fas fa-edit" title="Edit"></i>
    </div>
    
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="spinner"></div>
    </div>
    
    <div class="container mx-auto px-4 max-w-6xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-edit text-blue-600 mr-3"></i>Edit Vendor
                </h1>
                <p class="text-gray-600">Update vendor information and details</p>
            </div>
            <div class="flex items-center space-x-4">
                <button onclick="window.location.href='vendors.php'"
                    class="btn bg-white border-2 border-gray-300 text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Vendors
                </button>
                <button onclick="window.location.href='view_vendor.php?id=<?= $vendor_id ?>'"
                    class="btn bg-gradient-to-r from-blue-500 to-blue-600 text-white">
                    <i class="fas fa-eye mr-2"></i> View Vendor
                </button>
            </div>
        </div>

        <!-- Display Messages -->
        <?php if ($message): ?>
                    <div class="mb-6 <?= $message_type === 'success' ? 'success-message' : 'error-message' ?>">
                        <div class="flex items-center">
                            <i class="fas <?= $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> mr-3 text-xl"></i>
                            <div>
                                <p class="font-bold"><?= $message_type === 'success' ? 'Success!' : 'Error!' ?></p>
                                <p class="text-sm"><?= htmlspecialchars($message) ?></p>
                            </div>
                        </div>
                    </div>
        <?php endif; ?>

        <!-- Main Form -->
        <?php if ($vendor): ?>
                    <form method="POST" action="edit_vendor.php?id=<?= $vendor_id ?>" class="space-y-8" id="vendorForm">
                        <div class="vendor-card p-8 border-l-5 border-blue-500">
                            <div class="flex items-center mb-8">
                                <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                                    <i class="fas fa-info-circle"></i>
                                </div>
                                <div>
                                    <h2 class="text-2xl font-bold text-gray-800">Vendor Information</h2>
                                    <p class="text-gray-600">Edit vendor details</p>
                                </div>
                            </div>

                            <div class="space-y-6">
                                <!-- Vendor Name -->
                                <div class="input-container">
                                    <label for="vendor_name">Vendor Name *</label>
                                    <input type="text" id="vendor_name" name="vendor_name" required
                                           placeholder="e.g., Meru Oil Suppliers"
                                           value="<?= htmlspecialchars($vendor['vendor_name'] ?? '') ?>">
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <!-- Contact Person -->
                                    <div class="input-container">
                                        <label for="contact_person">Contact Person</label>
                                        <input type="text" id="contact_person" name="contact_person"
                                               placeholder="e.g., John Doe"
                                               value="<?= htmlspecialchars($vendor['contact_person'] ?? '') ?>">
                                    </div>

                                    <!-- Email -->
                                    <div class="input-container">
                                        <label for="email">Email Address *</label>
                                        <input type="email" id="email" name="email" required
                                               placeholder="vendor@company.com"
                                               value="<?= htmlspecialchars($vendor['email'] ?? '') ?>">
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <!-- Phone -->
                                    <div class="input-container">
                                        <label for="phone">Phone Number *</label>
                                        <input type="tel" id="phone" name="phone" required
                                               placeholder="+265 XXX XXX XXX"
                                               value="<?= htmlspecialchars($vendor['phone'] ?? '') ?>">
                                    </div>

                                    <!-- Alternate Phone -->
                                    <div class="input-container">
                                        <label for="alternate_phone">Alternate Phone</label>
                                        <input type="tel" id="alternate_phone" name="alternate_phone"
                                               placeholder="+265 XXX XXX XXX (Optional)"
                                               value="<?= htmlspecialchars($vendor['alternate_phone'] ?? '') ?>">
                                    </div>
                                </div>

                                <!-- Address -->
                                <div class="input-container">
                                    <label for="address">Address</label>
                                    <textarea id="address" name="address" rows="2"
                                              placeholder="Street address, P.O. Box"><?= htmlspecialchars($vendor['address'] ?? '') ?></textarea>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                    <!-- City -->
                                    <div class="input-container">
                                        <label for="city">City/Town</label>
                                        <input type="text" id="city" name="city"
                                               placeholder="e.g., Lilongwe"
                                               value="<?= htmlspecialchars($vendor['city'] ?? '') ?>">
                                    </div>

                                    <!-- Country -->
                                    <div class="input-container">
                                        <label for="country">Country</label>
                                        <select id="country" name="country">
                                            <option value="Malawi" <?= ($vendor['country'] ?? 'Malawi') === 'Malawi' ? 'selected' : '' ?>>Malawi</option>
                                            <option value="South Africa" <?= ($vendor['country'] ?? '') === 'South Africa' ? 'selected' : '' ?>>South Africa</option>
                                            <option value="Zambia" <?= ($vendor['country'] ?? '') === 'Zambia' ? 'selected' : '' ?>>Zambia</option>
                                            <option value="Zimbabwe" <?= ($vendor['country'] ?? '') === 'Zimbabwe' ? 'selected' : '' ?>>Zimbabwe</option>
                                            <option value="Tanzania" <?= ($vendor['country'] ?? '') === 'Tanzania' ? 'selected' : '' ?>>Tanzania</option>
                                            <option value="Other" <?= ($vendor['country'] ?? '') === 'Other' ? 'selected' : '' ?>>Other</option>
                                        </select>
                                    </div>

                                    <!-- Status -->
                                    <div class="input-container">
                                        <label for="status">Status</label>
                                        <select id="status" name="status">
                                            <option value="Active" <?= ($vendor['status'] ?? 'Active') === 'Active' ? 'selected' : '' ?>>Active</option>
                                            <option value="Inactive" <?= ($vendor['status'] ?? '') === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                                            <option value="Pending" <?= ($vendor['status'] ?? '') === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <!-- Vendor Type -->
                                    <div class="input-container">
                                        <label for="vendor_type">Vendor Type</label>
                                        <select id="vendor_type" name="vendor_type">
                                            <option value="Supplier" <?= ($vendor['vendor_type'] ?? 'Supplier') === 'Supplier' ? 'selected' : '' ?>>Supplier</option>
                                            <option value="Service Provider" <?= ($vendor['vendor_type'] ?? '') === 'Service Provider' ? 'selected' : '' ?>>Service Provider</option>
                                            <option value="Contractor" <?= ($vendor['vendor_type'] ?? '') === 'Contractor' ? 'selected' : '' ?>>Contractor</option>
                                            <option value="Consultant" <?= ($vendor['vendor_type'] ?? '') === 'Consultant' ? 'selected' : '' ?>>Consultant</option>
                                            <option value="Distributor" <?= ($vendor['vendor_type'] ?? '') === 'Distributor' ? 'selected' : '' ?>>Distributor</option>
                                            <option value="Manufacturer" <?= ($vendor['vendor_type'] ?? '') === 'Manufacturer' ? 'selected' : '' ?>>Manufacturer</option>
                                        </select>
                                    </div>

                                    <!-- Vendor Category -->
                                    <div class="input-container">
                                        <label for="vendor_category">Vendor Category</label>
                                        <select id="vendor_category" name="vendor_category">
                                            <option value="General" <?= ($vendor['vendor_category'] ?? 'General') === 'General' ? 'selected' : '' ?>>General</option>
                                            <option value="IT Services" <?= ($vendor['vendor_category'] ?? '') === 'IT Services' ? 'selected' : '' ?>>IT Services</option>
                                            <option value="Office Supplies" <?= ($vendor['vendor_category'] ?? '') === 'Office Supplies' ? 'selected' : '' ?>>Office Supplies</option>
                                            <option value="Professional Services" <?= ($vendor['vendor_category'] ?? '') === 'Professional Services' ? 'selected' : '' ?>>Professional Services</option>
                                            <option value="Raw Materials" <?= ($vendor['vendor_category'] ?? '') === 'Raw Materials' ? 'selected' : '' ?>>Raw Materials</option>
                                            <option value="Utilities" <?= ($vendor['vendor_category'] ?? '') === 'Utilities' ? 'selected' : '' ?>>Utilities</option>
                                            <option value="Transportation" <?= ($vendor['vendor_category'] ?? '') === 'Transportation' ? 'selected' : '' ?>>Transportation</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <!-- Currency -->
                                    <div class="input-container">
                                        <label for="currency">Default Currency</label>
                                        <select id="currency" name="currency">
                                            <option value="MWK" <?= ($vendor['currency'] ?? 'MWK') === 'MWK' ? 'selected' : '' ?>>Malawian Kwacha (MWK)</option>
                                            <option value="USD" <?= ($vendor['currency'] ?? '') === 'USD' ? 'selected' : '' ?>>US Dollar (USD)</option>
                                            <option value="EUR" <?= ($vendor['currency'] ?? '') === 'EUR' ? 'selected' : '' ?>>Euro (EUR)</option>
                                            <option value="GBP" <?= ($vendor['currency'] ?? '') === 'GBP' ? 'selected' : '' ?>>British Pound (GBP)</option>
                                            <option value="ZAR" <?= ($vendor['currency'] ?? '') === 'ZAR' ? 'selected' : '' ?>>South African Rand (ZAR)</option>
                                        </select>
                                    </div>

                                    <!-- Website -->
                                    <div class="input-container">
                                        <label for="website">Website</label>
                                        <input type="url" id="website" name="website"
                                               placeholder="https://www.example.com"
                                               value="<?= htmlspecialchars($vendor['website'] ?? '') ?>">
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <!-- Payment Terms -->
                                    <div class="input-container">
                                        <label for="payment_terms">Payment Terms</label>
                                        <select id="payment_terms" name="payment_terms">
                                            <option value="Due on Receipt" <?= ($vendor['payment_terms'] ?? '') === 'Due on Receipt' ? 'selected' : '' ?>>Due on Receipt</option>
                                            <option value="Net 7" <?= ($vendor['payment_terms'] ?? '') === 'Net 7' ? 'selected' : '' ?>>Net 7 Days</option>
                                            <option value="Net 14" <?= ($vendor['payment_terms'] ?? '') === 'Net 14' ? 'selected' : '' ?>>Net 14 Days</option>
                                            <option value="Net 30" <?= ($vendor['payment_terms'] ?? 'Net 30') === 'Net 30' ? 'selected' : '' ?>>Net 30 Days</option>
                                            <option value="Net 60" <?= ($vendor['payment_terms'] ?? '') === 'Net 60' ? 'selected' : '' ?>>Net 60 Days</option>
                                            <option value="EOM" <?= ($vendor['payment_terms'] ?? '') === 'EOM' ? 'selected' : '' ?>>End of Month</option>
                                        </select>
                                    </div>

                                    <!-- Credit Limit -->
                                    <div class="input-container">
                                        <label for="credit_limit">Credit Limit (MWK)</label>
                                        <input type="number" id="credit_limit" name="credit_limit" step="0.01"
                                               placeholder="0.00"
                                               value="<?= htmlspecialchars($vendor['credit_limit'] ?? '0') ?>">
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <!-- Tax ID -->
                                    <div class="input-container">
                                        <label for="tax_id">Tax Identification Number</label>
                                        <input type="text" id="tax_id" name="tax_id"
                                               placeholder="e.g., TIN123456789"
                                               value="<?= htmlspecialchars($vendor['tax_id'] ?? '') ?>">
                                    </div>

                                    <!-- Tax Rate -->
                                    <div class="input-container">
                                        <label for="tax_rate">Default Tax Rate (%)</label>
                                        <input type="number" id="tax_rate" name="tax_rate" step="0.01" min="0" max="100"
                                               placeholder="16.5"
                                               value="<?= htmlspecialchars($vendor['tax_rate'] ?? '16.5') ?>">
                                    </div>
                                </div>

                                <!-- Discount Rate -->
                                <div class="input-container">
                                    <label for="discount_rate">Standard Discount Rate (%)</label>
                                    <input type="number" id="discount_rate" name="discount_rate" step="0.01" min="0" max="100"
                                           placeholder="0.00"
                                           value="<?= htmlspecialchars($vendor['discount_rate'] ?? '0') ?>">
                                </div>

                                <!-- Banking Details -->
                                <div class="p-4 bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl border border-blue-200">
                                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Banking Details</h3>
                                
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                        <!-- Bank Name -->
                                        <div class="input-container">
                                            <label for="bank_name">Bank Name</label>
                                            <input type="text" id="bank_name" name="bank_name"
                                                   placeholder="e.g., National Bank of Malawi"
                                                   value="<?= htmlspecialchars($vendor['bank_name'] ?? '') ?>">
                                        </div>

                                        <!-- Account Number -->
                                        <div class="input-container">
                                            <label for="bank_account_number">Account Number</label>
                                            <input type="text" id="bank_account_number" name="bank_account_number"
                                                   placeholder="e.g., 100584565854"
                                                   value="<?= htmlspecialchars($vendor['bank_account_number'] ?? '') ?>">
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-4">
                                        <!-- Account Name -->
                                        <div class="input-container">
                                            <label for="bank_account_name">Account Name</label>
                                            <input type="text" id="bank_account_name" name="bank_account_name"
                                                   placeholder="e.g., Meru Oil Suppliers"
                                                   value="<?= htmlspecialchars($vendor['bank_account_name'] ?? '') ?>">
                                        </div>

                                        <!-- SWIFT Code -->
                                        <div class="input-container">
                                            <label for="swift_code">SWIFT/BIC Code</label>
                                            <input type="text" id="swift_code" name="swift_code"
                                                   placeholder="e.g., NBMAMWMW"
                                                   value="<?= htmlspecialchars($vendor['swift_code'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>

                                <!-- Notes -->
                                <div class="input-container">
                                    <label for="notes">Notes</label>
                                    <textarea id="notes" name="notes" rows="3"
                                              placeholder="Additional vendor notes"><?= htmlspecialchars($vendor['notes'] ?? '') ?></textarea>
                                </div>

                                <!-- Form Actions -->
                                <div class="flex justify-end gap-4 pt-6 border-t border-gray-200">
                                    <button type="button" onclick="window.location.href='vendors.php'"
                                            class="btn bg-gradient-to-r from-gray-500 to-gray-600 text-white">
                                        <i class="fas fa-times mr-2"></i> Cancel
                                    </button>

                                    <button type="submit" id="submitBtn"
                                            class="btn btn-success">
                                        <i class="fas fa-save mr-2"></i> Save Changes
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
        <?php endif; ?>
    </div>

    <script>
        // Show/hide loading
        function showLoading() {
            document.getElementById('loadingOverlay').style.display = 'flex';
        }

        function hideLoading() {
            document.getElementById('loadingOverlay').style.display = 'none';
        }

        // Form submission
        document.getElementById('vendorForm')?.addEventListener('submit', function(e) {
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

        // Format phone number
        document.getElementById('phone')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length > 0) {
                if (!value.startsWith('+')) {
                    value = '+265' + value;
                }
                e.target.value = value.replace(/(\+\d{3})(\d{3})(\d{3})(\d{3})/, '$1 $2 $3 $4');
            }
        });

        // Suggest bank details based on bank name
        document.getElementById('bank_name')?.addEventListener('change', function() {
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

        // Warn before leaving unsaved changes
        let formChanged = false;
        document.querySelectorAll('#vendorForm input, #vendorForm select, #vendorForm textarea').forEach(field => {
            field.addEventListener('change', () => {
                formChanged = true;
            });
        });

        window.addEventListener('beforeunload', function(e) {
            if (formChanged) {
                e.preventDefault();
                e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
            }
        });

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey || e.metaKey) {
                switch(e.key) {
                    case 's':
                        e.preventDefault();
                        document.getElementById('submitBtn')?.click();
                        break;
                }
            }
        });
    </script>

</body>

</html>