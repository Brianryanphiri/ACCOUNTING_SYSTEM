<?php
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$account_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Validate CSRF token function
function validateCsrfToken($token)
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Get account details for editing
if ($account_id > 0) {
    $sql = "SELECT * FROM chart_of_accounts WHERE id = ? AND user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $account_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $account = $result->fetch_assoc();
    $stmt->close();

    if (!$account) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Account not found'];
        require_once __DIR__ . '/../../includes/config.php';
        header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
        exit;
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid security token. Please try again.'];
        require_once __DIR__ . '/../../includes/config.php';
        header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
        exit;
    }

    $account_id = intval($_POST['account_id']);
    $account_number = $_POST['account_number'] ?? '';
    $account_name = $_POST['account_name'] ?? '';
    $account_type = $_POST['account_type'] ?? '';
    $normal_balance = $_POST['normal_balance'] ?? '';
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    // Validate inputs
    if (empty($account_number) || empty($account_name) || empty($account_type) || empty($normal_balance)) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'All required fields must be filled'];
        require_once __DIR__ . '/../../includes/config.php';
        header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
        exit;
    }

    // Check if account number already exists for another account (same user)
    $check_sql = "SELECT id FROM chart_of_accounts WHERE user_id = ? AND account_number = ? AND id != ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("isi", $user_id, $account_number, $account_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows > 0) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Account number already exists'];
        $check_stmt->close();
        require_once __DIR__ . '/../../includes/config.php';
        header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
        exit;
    }
    $check_stmt->close();

    // Update account
    $update_sql = "UPDATE chart_of_accounts SET 
                   account_number = ?, 
                   account_name = ?, 
                   account_type = ?, 
                   normal_balance = ?, 
                   is_active = ?, 
                   updated_at = NOW()
                   WHERE id = ? AND user_id = ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("ssssiii", $account_number, $account_name, $account_type, $normal_balance, $is_active, $account_id, $user_id);

    if ($update_stmt->execute()) {
        $_SESSION['message'] = ['type' => 'success', 'text' => 'Account updated successfully'];
    } else {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to update account: ' . $conn->error];
    }

    $update_stmt->close();
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
    exit;
}

// If not POST, show edit form
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Account - AccuFlow</title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
        }
    </style>
</head>

<body class="flex items-center justify-center min-h-screen p-4">
    <div class="bg-white rounded-xl shadow-2xl p-8 max-w-md w-full">
        <div class="flex items-center mb-6">
            <div class="w-12 h-12 rounded-lg bg-blue-100 flex items-center justify-center mr-4">
                <i class="fas fa-edit text-blue-600 text-xl"></i>
            </div>
            <div>
                <h1 class="text-2xl font-bold text-gray-800">Edit Account</h1>
                <p class="text-gray-600">Update account details</p>
            </div>
        </div>

        <form method="POST" action="edit_account.php">
            <input type="hidden" name="account_id" value="<?= $account_id ?>">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Account Number *</label>
                    <input type="text" name="account_number"
                        value="<?= htmlspecialchars($account['account_number'] ?? '') ?>" required
                        class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Account Name *</label>
                    <input type="text" name="account_name"
                        value="<?= htmlspecialchars($account['account_name'] ?? '') ?>" required
                        class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Account Type *</label>
                    <select name="account_type" required
                        class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <option value="">Select Type</option>
                        <option value="Asset" <?= ($account['account_type'] ?? '') === 'Asset' ? 'selected' : '' ?>>Asset
                        </option>
                        <option value="Liability" <?= ($account['account_type'] ?? '') === 'Liability' ? 'selected' : '' ?>>Liability</option>
                        <option value="Equity" <?= ($account['account_type'] ?? '') === 'Equity' ? 'selected' : '' ?>>
                            Equity</option>
                        <option value="Income" <?= ($account['account_type'] ?? '') === 'Income' ? 'selected' : '' ?>>
                            Income</option>
                        <option value="Expense" <?= ($account['account_type'] ?? '') === 'Expense' ? 'selected' : '' ?>>
                            Expense</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Normal Balance *</label>
                    <select name="normal_balance" required
                        class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <option value="">Select Balance</option>
                        <option value="Debit" <?= ($account['normal_balance'] ?? '') === 'Debit' ? 'selected' : '' ?>>Debit
                        </option>
                        <option value="Credit" <?= ($account['normal_balance'] ?? '') === 'Credit' ? 'selected' : '' ?>>
                            Credit</option>
                    </select>
                </div>

                <div class="pt-2">
                    <label class="flex items-center">
                        <input type="checkbox" name="is_active" value="1" <?= ($account['is_active'] ?? 1) ? 'checked' : '' ?> class="mr-3 h-5 w-5 text-blue-600">
                        <span class="text-sm text-gray-700">Account is active</span>
                    </label>
                </div>
            </div>

            <div class="mt-8 flex justify-end space-x-4">
                <a href="chart_of_accounts.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-all duration-300">
                    Cancel
                </a>
                <button type="submit"
                    class="px-6 py-2.5 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                    Update Account
                </button>
            </div>
        </form>
    </div>
</body>

</html>