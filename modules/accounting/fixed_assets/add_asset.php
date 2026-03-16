<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once 'includes/fixed_assets_functions.php';

$user_id = $_SESSION['user_id'];
$page_title = "Add New Fixed Asset - AccuFlow";

// Get categories for dropdown
$categories = [];
$sql = "SELECT * FROM asset_categories WHERE user_id = ? AND is_active = 1 ORDER BY category_name";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $categories[] = $row;
}
$stmt->close();

// Get departments
$departments = [];
$sql = "SELECT * FROM departments WHERE status = 'Active' ORDER BY department_name";
$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $departments[] = $row;
}
$stmt->close();

// Get vendors
$vendors = [];
$sql = "SELECT * FROM vendors_use WHERE user_id = ? ORDER BY vendor_name";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $vendors[] = $row;
}
$stmt->close();

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $asset_name = $_POST['asset_name'] ?? '';
    $category_id = $_POST['category_id'] ?? 0;
    $serial_number = $_POST['serial_number'] ?? '';
    $purchase_date = $_POST['purchase_date'] ?? date('Y-m-d');
    $purchase_cost = $_POST['purchase_cost'] ?? 0;
    $salvage_value = $_POST['salvage_value'] ?? 0;
    $useful_life_years = $_POST['useful_life_years'] ?? 5;
    $depreciation_method = $_POST['depreciation_method'] ?? 'straight_line';
    $supplier_id = $_POST['supplier_id'] ?? null;
    $invoice_number = $_POST['invoice_number'] ?? '';
    $location = $_POST['location'] ?? '';
    $department_id = $_POST['department_id'] ?? null;
    $custodian = $_POST['custodian'] ?? '';
    $warranty_end_date = $_POST['warranty_end_date'] ?? null;
    $insurance_policy = $_POST['insurance_policy'] ?? '';
    $insurance_expiry = $_POST['insurance_expiry'] ?? null;
    $notes = $_POST['notes'] ?? '';

    // Get category details
    $sql = "SELECT * FROM asset_categories WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $category_id);
    $stmt->execute();
    $category = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$category) {
        $_SESSION['error'] = 'Invalid asset category selected';
        header("Location: add_asset.php");
        exit;
    }

    // Generate asset code
    $asset_code = FixedAssets::generateAssetCode($category['category_code'], $user_id);

    // Default capitalization date to purchase date
    $capitalization_date = $purchase_date;

    // Start transaction
    $conn->begin_transaction();

    try {
        // Insert fixed asset
        $sql = "INSERT INTO fixed_assets 
                (user_id, asset_code, asset_name, category_id, serial_number, purchase_date, capitalization_date, 
                 purchase_cost, salvage_value, useful_life_years, depreciation_method, depreciation_rate, 
                 current_book_value, accumulated_depreciation, supplier_id, invoice_number, location, 
                 department_id, custodian, warranty_end_date, insurance_policy, insurance_expiry, 
                 is_capitalized, notes, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($sql);
        $current_book_value = $purchase_cost;
        $depreciation_rate = $category['depreciation_rate'] ?? ($depreciation_method === 'straight_line' ? (100 / $useful_life_years) : 25);
        $is_capitalized = 1;
        $accumulated_depreciation = 0;

        // Convert empty values to appropriate types for binding
        // For integers: use NULL if empty or 0
        $supplier_id = (!empty($supplier_id) && $supplier_id != '') ? intval($supplier_id) : null;
        $department_id = (!empty($department_id) && $department_id != '') ? intval($department_id) : null;

        // For strings: use empty string if null
        $invoice_number = $invoice_number ?? '';
        $location = $location ?? '';
        $custodian = $custodian ?? '';
        $insurance_policy = $insurance_policy ?? '';
        $notes = $notes ?? '';

        // For dates: use NULL if empty
        $warranty_end_date = (!empty($warranty_end_date)) ? $warranty_end_date : null;
        $insurance_expiry = (!empty($insurance_expiry)) ? $insurance_expiry : null;

        // For serial number
        $serial_number = $serial_number ?? '';

        // Use proper binding with correct types
        // i = integer, s = string, d = double
        $stmt->bind_param(
            "ississsddidsssisssssssisi",
            $user_id,                // i - user_id
            $asset_code,            // s - asset_code
            $asset_name,            // s - asset_name
            $category_id,           // i - category_id
            $serial_number,         // s - serial_number
            $purchase_date,         // s - purchase_date
            $capitalization_date,   // s - capitalization_date
            $purchase_cost,         // d - purchase_cost (float)
            $salvage_value,         // d - salvage_value (float)
            $useful_life_years,     // d - useful_life_years (float)
            $depreciation_method,   // s - depreciation_method (string)
            $depreciation_rate,     // d - depreciation_rate (float)
            $current_book_value,    // d - current_book_value (float)
            $accumulated_depreciation, // d - accumulated_depreciation (float)
            $supplier_id,           // s - supplier_id (can be null, but bind as string)
            $invoice_number,        // s - invoice_number
            $location,              // s - location
            $department_id,         // s - department_id (can be null, but bind as string)
            $custodian,             // s - custodian
            $warranty_end_date,     // s - warranty_end_date (can be null)
            $insurance_policy,      // s - insurance_policy
            $insurance_expiry,      // s - insurance_expiry (can be null)
            $is_capitalized,        // i - is_capitalized (integer 0/1)
            $notes,                 // s - notes
            $user_id                // i - created_by
        );

        if (!$stmt->execute()) {
            throw new Exception("Failed to insert asset: " . $stmt->error);
        }

        $asset_id = $conn->insert_id;
        $stmt->close();

        // Generate QR code
        $qr = FixedAssets::generateAssetQR($asset_id, $asset_code, $asset_name);

        // Update asset with QR code
        $sql = "UPDATE fixed_assets SET qr_code = ?, qr_image_path = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssi", $qr['qr_code'], $qr['qr_image_path'], $asset_id);
        $stmt->execute();
        $stmt->close();

        // Create depreciation schedule
        FixedAssets::createDepreciationSchedule($asset_id);

        // Log activity
        FixedAssets::logActivity($asset_id, $user_id, 'created', "Asset created: {$asset_name}");

        $conn->commit();

        $_SESSION['success'] = "Asset '{$asset_name}' added successfully with code: {$asset_code}";
        header("Location: view_asset.php?id={$asset_id}");
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error'] = "Failed to add asset: " . $e->getMessage();
        header("Location: add_asset.php");
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>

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
        }

        /* Main content area with sidebar offset */
        .main-content-area {
            margin-left: 16rem;
            /* Same as sidebar width (w-64 = 16rem) */
            width: calc(100% - 16rem);
            transition: margin-left 0.3s ease;
        }

        /* When sidebar is collapsed */
        .sidebar-wrapper.collapsed~.main-content-area {
            margin-left: 4rem;
            width: calc(100% - 4rem);
        }

        .card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
        }

        .form-section {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            border-left: 5px solid #8b5cf6;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
        }

        .form-input {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 12px 16px;
            width: 100%;
        }

        .form-input:focus {
            border-color: #8b5cf6;
            box-shadow: 0 0 0 4px rgba(139, 92, 246, 0.15);
            outline: none;
        }

        .section-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-right: 15px;
            background: linear-gradient(135deg, #8b5cf6, #6366f1);
            color: white;
            box-shadow: 0 8px 20px rgba(139, 92, 246, 0.3);
        }

        .info-box {
            background: linear-gradient(135deg, #f0f9ff, #e0f2fe);
            border: 2px solid #bae6fd;
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
        }

        .calculation-box {
            background: linear-gradient(135deg, #f0fdf4, #dcfce7);
            border: 2px solid #bbf7d0;
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
        }

        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 30px;
        }

        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 34px;
        }

        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 22px;
            width: 22px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked+.toggle-slider {
            background-color: #8b5cf6;
        }

        input:checked+.toggle-slider:before {
            transform: translateX(30px);
        }
    </style>
</head>

<body>

    <?php include '../../../includes/sidebar.php'; ?>

    <!-- Main Content Area with sidebar offset -->
    <div class="main-content-area p-8">
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-plus-circle text-purple-600 mr-3"></i>Add New Fixed Asset
                </h1>
                <p class="text-gray-600">Register a new fixed asset in the system</p>
            </div>
            <div>
                <a href="index.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Assets
                </a>
            </div>
        </div>

        <!-- Messages -->
        <?php if (isset($_SESSION['error'])): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-6 py-4 rounded-xl mb-6">
                <i class="fas fa-exclamation-circle mr-2"></i> <?php echo $_SESSION['error'];
                unset($_SESSION['error']); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-6 py-4 rounded-xl mb-6">
                <i class="fas fa-check-circle mr-2"></i> <?php echo $_SESSION['success'];
                unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>

        <!-- Main Form -->
        <form action="add_asset.php" method="POST" class="space-y-8">
            <div class="card p-8">
                <!-- Basic Information -->
                <div class="form-section">
                    <div class="flex items-center mb-6">
                        <div class="section-icon">
                            <i class="fas fa-info-circle"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">Basic Information</h2>
                            <p class="text-gray-600">Essential asset details</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Asset Name -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Asset Name *
                            </label>
                            <input type="text" name="asset_name" required class="form-input"
                                placeholder="e.g., Toyota Hilux Double Cab">
                        </div>

                        <!-- Category -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Asset Category *
                            </label>
                            <select name="category_id" required class="form-input">
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo $category['id']; ?>">
                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                        (<?php echo $category['useful_life_years']; ?> years)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Serial Number -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Serial Number
                            </label>
                            <input type="text" name="serial_number" class="form-input"
                                placeholder="Manufacturer serial number">
                        </div>

                        <!-- Purchase Date -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Purchase Date *
                            </label>
                            <input type="date" name="purchase_date" required class="form-input"
                                value="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                </div>

                <!-- Financial Information -->
                <div class="form-section">
                    <div class="flex items-center mb-6">
                        <div class="section-icon">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">Financial Information</h2>
                            <p class="text-gray-600">Cost, depreciation, and valuation</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Purchase Cost -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Purchase Cost (MWK) *
                            </label>
                            <input type="number" name="purchase_cost" required step="0.01" min="0" class="form-input"
                                placeholder="0.00" id="purchase_cost">
                        </div>

                        <!-- Salvage Value -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Salvage Value (MWK)
                            </label>
                            <input type="number" name="salvage_value" step="0.01" min="0" class="form-input"
                                placeholder="0.00" id="salvage_value" value="0">
                        </div>

                        <!-- Useful Life -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Useful Life (Years) *
                            </label>
                            <input type="number" name="useful_life_years" required step="0.5" min="0.5" max="100"
                                class="form-input" placeholder="5" id="useful_life_years" value="5">
                        </div>

                        <!-- Depreciation Method -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Depreciation Method *
                            </label>
                            <select name="depreciation_method" required class="form-input" id="depreciation_method">
                                <option value="straight_line">Straight Line</option>
                                <option value="reducing_balance">Reducing Balance</option>
                                <option value="double_declining">Double Declining Balance</option>
                                <option value="sum_of_years">Sum of Years' Digits</option>
                                <option value="none">No Depreciation</option>
                            </select>
                        </div>
                    </div>

                    <!-- Depreciation Calculation Preview -->
                    <div class="calculation-box mt-6">
                        <h3 class="font-semibold text-gray-800 mb-3">Depreciation Preview</h3>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div>
                                <p class="text-sm text-gray-600">Annual Depreciation</p>
                                <p class="text-lg font-bold text-purple-600" id="annual_depreciation">MWK 0.00</p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Monthly Depreciation</p>
                                <p class="text-lg font-bold text-blue-600" id="monthly_depreciation">MWK 0.00</p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Depreciable Amount</p>
                                <p class="text-lg font-bold text-green-600" id="depreciable_amount">MWK 0.00</p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Depreciation Rate</p>
                                <p class="text-lg font-bold text-yellow-600" id="depreciation_rate">0.00%</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Location & Assignment -->
                <div class="form-section">
                    <div class="flex items-center mb-6">
                        <div class="section-icon">
                            <i class="fas fa-map-marker-alt"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">Location & Assignment</h2>
                            <p class="text-gray-600">Where and who manages the asset</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Location -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Location
                            </label>
                            <input type="text" name="location" class="form-input"
                                placeholder="e.g., Main Office, Warehouse">
                        </div>

                        <!-- Department -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Department
                            </label>
                            <select name="department_id" class="form-input">
                                <option value="">Select Department</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo $dept['id']; ?>">
                                        <?php echo htmlspecialchars($dept['department_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Custodian -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Custodian/User
                            </label>
                            <input type="text" name="custodian" class="form-input"
                                placeholder="Person responsible for the asset">
                        </div>

                        <!-- Supplier -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Supplier/Vendor
                            </label>
                            <select name="supplier_id" class="form-input">
                                <option value="">Select Supplier</option>
                                <?php foreach ($vendors as $vendor): ?>
                                    <option value="<?php echo $vendor['id']; ?>">
                                        <?php echo htmlspecialchars($vendor['vendor_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Additional Information -->
                <div class="form-section">
                    <div class="flex items-center mb-6">
                        <div class="section-icon">
                            <i class="fas fa-file-alt"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">Additional Information</h2>
                            <p class="text-gray-600">Warranty, insurance, and notes</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Invoice Number -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Invoice Number
                            </label>
                            <input type="text" name="invoice_number" class="form-input"
                                placeholder="Supplier invoice reference">
                        </div>

                        <!-- Warranty End Date -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Warranty End Date
                            </label>
                            <input type="date" name="warranty_end_date" class="form-input">
                        </div>

                        <!-- Insurance Policy -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Insurance Policy
                            </label>
                            <input type="text" name="insurance_policy" class="form-input" placeholder="Policy number">
                        </div>

                        <!-- Insurance Expiry -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Insurance Expiry Date
                            </label>
                            <input type="date" name="insurance_expiry" class="form-input">
                        </div>
                    </div>

                    <!-- Notes -->
                    <div class="mt-6">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Notes
                        </label>
                        <textarea name="notes" rows="4" class="form-input"
                            placeholder="Additional information about the asset..."></textarea>
                    </div>
                </div>

                <!-- Information Box -->
                <div class="info-box">
                    <div class="flex items-start">
                        <i class="fas fa-lightbulb text-blue-500 text-xl mr-3 mt-1"></i>
                        <div>
                            <h3 class="font-semibold text-gray-800 mb-2">Important Information</h3>
                            <ul class="text-sm text-gray-600 space-y-1">
                                <li>• Asset will be capitalized immediately upon saving</li>
                                <li>• Depreciation schedule will be generated automatically</li>
                                <li>• A unique QR code will be created for asset tracking</li>
                                <li>• Asset code will be generated automatically</li>
                                <li>• You can edit asset details after creation</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="flex justify-end space-x-4 mt-8 pt-6 border-t border-gray-200">
                    <button type="button" onclick="window.history.back()"
                        class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium">
                        <i class="fas fa-times mr-2"></i> Cancel
                    </button>
                    <button type="submit"
                        class="px-8 py-3 bg-gradient-to-r from-purple-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium shadow-lg hover:shadow-xl">
                        <i class="fas fa-save mr-2"></i> Save & Capitalize Asset
                    </button>
                </div>
            </div>
        </form>
    </div>

    <script>
        // Real-time depreciation calculation
        function calculateDepreciation() {
            const cost = parseFloat(document.getElementById('purchase_cost').value) || 0;
            const salvage = parseFloat(document.getElementById('salvage_value').value) || 0;
            const life = parseFloat(document.getElementById('useful_life_years').value) || 1;
            const method = document.getElementById('depreciation_method').value;

            const depreciableAmount = cost - salvage;
            let annualDepreciation = 0;
            let rate = 0;

            switch (method) {
                case 'straight_line':
                    annualDepreciation = life > 0 ? depreciableAmount / life : 0;
                    rate = life > 0 ? (100 / life) : 0;
                    break;

                case 'reducing_balance':
                    rate = 25; // Default rate for reducing balance
                    annualDepreciation = cost * (rate / 100);
                    break;

                case 'double_declining':
                    rate = life > 0 ? (200 / life) : 0;
                    annualDepreciation = cost * (rate / 100);
                    break;

                case 'sum_of_years':
                    const sum = (life * (life + 1)) / 2;
                    annualDepreciation = depreciableAmount * (life / sum);
                    rate = (life / sum) * 100;
                    break;

                default:
                    annualDepreciation = 0;
                    rate = 0;
            }

            // Update display
            document.getElementById('annual_depreciation').textContent =
                `MWK ${annualDepreciation.toFixed(2)}`;
            document.getElementById('monthly_depreciation').textContent =
                `MWK ${(annualDepreciation / 12).toFixed(2)}`;
            document.getElementById('depreciable_amount').textContent =
                `MWK ${depreciableAmount.toFixed(2)}`;
            document.getElementById('depreciation_rate').textContent =
                `${rate.toFixed(2)}%`;
        }

        // Add event listeners
        document.getElementById('purchase_cost').addEventListener('input', calculateDepreciation);
        document.getElementById('salvage_value').addEventListener('input', calculateDepreciation);
        document.getElementById('useful_life_years').addEventListener('input', calculateDepreciation);
        document.getElementById('depreciation_method').addEventListener('change', calculateDepreciation);

        // Initial calculation
        calculateDepreciation();

        // Auto-fill useful life based on category
        document.querySelector('select[name="category_id"]').addEventListener('change', function () {
            const selected = this.options[this.selectedIndex];
            if (selected.text.includes('years')) {
                const match = selected.text.match(/\((\d+\.?\d*) years\)/);
                if (match) {
                    document.getElementById('useful_life_years').value = match[1];
                    calculateDepreciation();
                }
            }
        });

        // Form validation
        document.querySelector('form').addEventListener('submit', function (e) {
            const cost = parseFloat(document.getElementById('purchase_cost').value) || 0;
            const salvage = parseFloat(document.getElementById('salvage_value').value) || 0;

            if (cost <= 0) {
                e.preventDefault();
                alert('Purchase cost must be greater than zero.');
                return false;
            }

            if (salvage > cost) {
                e.preventDefault();
                alert('Salvage value cannot exceed purchase cost.');
                return false;
            }

            return true;
        });
    </script>

</body>

</html>