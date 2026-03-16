<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once 'includes/petty_cash_functions.php';

$page_title = "Add New Petty Cash Fund - AccuFlow";
$user_id = $_SESSION['user_id'];

// Get employees for fund manager selection
$employees = [];
$sql = "SELECT id, CONCAT(first_name, ' ', last_name) as name, position_title 
        FROM employees WHERE employment_status = 'Active' ORDER BY first_name";
$result = $conn->query($sql);
while ($row = $result->fetch_assoc()) {
    $employees[] = $row;
}

// Get GL accounts for asset accounts
$gl_accounts = [];
$sql = "SELECT id, account_number, account_name 
        FROM chart_of_accounts 
        WHERE account_type = 'Asset' AND is_active = 1 
        ORDER BY account_number";
$result = $conn->query($sql);
while ($row = $result->fetch_assoc()) {
    $gl_accounts[] = $row;
}

// Generate fund code
$fund_code = generateFundCode($conn, $user_id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fund_name = $_POST['fund_name'] ?? '';
    $starting_balance = $_POST['starting_balance'] ?? 0;
    $fund_manager = $_POST['fund_manager'] ?? null;
    $gl_account_id = $_POST['gl_account_id'] ?? null;
    $notes = $_POST['notes'] ?? '';

    // Validate
    if (empty($fund_name) || $starting_balance <= 0) {
        $error = "Please fill in all required fields with valid values.";
    } else {
        // Insert fund
        $sql = "INSERT INTO petty_cash_funds 
                (fund_name, fund_code, user_id, starting_balance, current_balance, 
                 fund_manager, gl_account_id, notes, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            "ssiddiisi",
            $fund_name,
            $fund_code,
            $user_id,
            $starting_balance,
            $starting_balance,
            $fund_manager,
            $gl_account_id,
            $notes,
            $user_id
        );

        if ($stmt->execute()) {
            $fund_id = $stmt->insert_id;

            // Record audit log
            recordAuditLog(
                $conn,
                $fund_id,
                'FUND_CREATED',
                "Petty cash fund created: $fund_name",
                $starting_balance,
                $user_id
            );

            // Redirect to fund details
            header("Location: fund_details.php?id=$fund_id&success=Fund created successfully");
            exit;
        } else {
            $error = "Failed to create fund. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $page_title ?>
    </title>

    <!-- Add your CSS includes here (same as index.php) -->
    <style>
        /* Copy the styles from index.php */
        /* ... */
    </style>
</head>

<body>
    <?php include '../../../includes/sidebar.php'; ?>

    <div class="main-container">
        <div class="content-wrapper">
            <!-- Form Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-plus-circle text-yellow-600 mr-3"></i>Create New Petty Cash Fund
                    </h1>
                    <p class="text-gray-600">Set up a new petty cash fund for small expenses</p>
                </div>
                <div class="text-sm text-gray-500">
                    <p><i class="fas fa-info-circle mr-1"></i> Fund Code: <span class="font-bold">
                            <?= $fund_code ?>
                        </span></p>
                    <p class="text-xs mt-1">Auto-generated</p>
                </div>
            </div>

            <!-- Form -->
            <form method="POST" class="space-y-8">
                <div class="petty-cash-card p-8">
                    <!-- Form content similar to your HR add_employee.php -->
                    <!-- Include fields for fund name, starting balance, manager, GL account, notes -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="input-container">
                            <label for="fund_name">Fund Name *</label>
                            <input type="text" id="fund_name" name="fund_name" required
                                placeholder="e.g., Office Petty Cash">
                        </div>

                        <div class="input-container">
                            <label for="starting_balance">Starting Balance (MWK) *</label>
                            <input type="number" id="starting_balance" name="starting_balance" required step="0.01"
                                min="0" placeholder="500,000.00">
                        </div>

                        <div class="input-container">
                            <label for="fund_manager">Fund Custodian/Manager</label>
                            <select id="fund_manager" name="fund_manager">
                                <option value="">Select Custodian</option>
                                <?php foreach ($employees as $emp): ?>
                                    <option value="<?= $emp['id'] ?>">
                                        <?= htmlspecialchars($emp['name']) ?> -
                                        <?= htmlspecialchars($emp['position_title']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="input-container">
                            <label for="gl_account_id">GL Account (Asset)</label>
                            <select id="gl_account_id" name="gl_account_id">
                                <option value="">Select GL Account</option>
                                <?php foreach ($gl_accounts as $account): ?>
                                    <option value="<?= $account['id'] ?>">
                                        <?= htmlspecialchars($account['account_number']) ?> -
                                        <?= htmlspecialchars($account['account_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mt-6">
                        <label for="notes" class="block text-sm font-medium text-gray-700 mb-2">Notes</label>
                        <textarea id="notes" name="notes" rows="3"
                            class="w-full border border-gray-300 rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-yellow-500"
                            placeholder="Any additional notes about this fund..."></textarea>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="flex justify-between items-center">
                    <a href="index.php"
                        class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium flex items-center">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Dashboard
                    </a>

                    <button type="submit"
                        class="px-8 py-3 bg-gradient-to-r from-yellow-500 to-orange-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                        <i class="fas fa-save mr-2"></i> Create Fund
                    </button>
                </div>
            </form>
        </div>
    </div>
</body>

</html>