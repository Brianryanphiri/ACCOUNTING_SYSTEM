<?php
// Start the session and check for login
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

// Include database connection
require_once 'db_connect.php';

// Data for sidebar
$sidebarItems = [
    ["id" => "dashboard", "label" => "Dashboard", "icon" => "📊"],
    ["id" => "chart_of_accounts", "label" => "Chart of Accounts", "icon" => "🧮"],
    ["id" => "general_ledger", "label" => "General Ledger", "icon" => "📄"],
    ["id" => "accounts_receivable", "label" => "Accounts Receivable", "icon" => "📈"],
    ["id" => "accounts_payable", "label" => "Accounts Payable", "icon" => "🧾"],
    ["id" => "banking", "label" => "Banking", "icon" => "🏦"],
    ["id" => "customers", "label" => "Customers", "icon" => "👥"],
    ["id" => "vendors", "label" => "Vendors", "icon" => "🏢"],
    ["id" => "reports", "label" => "Reports", "icon" => "📉"],
    ["id" => "settings", "label" => "Settings", "icon" => "⚙️"]
];
$activeSection = 'chart_of_accounts';

$message = '';
$messageType = '';

// Check if an ID is provided in the URL
if (!isset($_GET['id']) || empty($_GET['id'])) {
    $message = "No account ID provided.";
    $messageType = "error";
    // Redirect to the list if no ID is provided.
    header("Location: chart_of_accounts.php?message=" . urlencode($message));
    exit;
} else {
    $account_id = $_GET['id'];

    // Handle form submission for updating the account
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        // Sanitize and validate input
        $account_number = htmlspecialchars($_POST['account_number'] ?? '');
        $account_name = htmlspecialchars($_POST['account_name'] ?? '');
        $account_type = htmlspecialchars($_POST['account_type'] ?? '');
        $normal_balance = htmlspecialchars($_POST['normal_balance'] ?? '');

        // Prepare SQL statement to update the account
        // Changed "isssii" to "ssssii" to allow non-numeric account numbers
        $stmt = $conn->prepare("UPDATE chart_of_accounts SET account_number = ?, account_name = ?, account_type = ?, normal_balance = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ssssii", $account_number, $account_name, $account_type, $normal_balance, $account_id, $_SESSION['user_id']);

        if ($stmt->execute()) {
            $message = "Account updated successfully! You will be redirected shortly.";
            $messageType = "success";
            header("refresh:3;url=chart_of_accounts.php?message=" . urlencode("Account updated successfully!"));

        } else {
            $message = "Error updating account: " . $stmt->error;
            $messageType = "error";
        }
        $stmt->close();
    }

    // Fetch existing account details for display in the form
    $stmt = $conn->prepare("SELECT * FROM chart_of_accounts WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $account_id, $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $account = $result->fetch_assoc();

    if (!$account) {
        $message = "Account not found or you don't have permission to edit it.";
        $messageType = "error";
        // Redirect if account is not found
        header("Location: chart_of_accounts.php?message=" . urlencode($message));
        exit;
    }
    $stmt->close();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Edit Account - AccuFlow</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
        }
    </style>
</head>

<body class="flex bg-gray-100">

    <!-- Sidebar -->
    <div class="w-64 bg-white border-r border-gray-200 h-screen flex flex-col">
        <div class="p-6 border-b border-gray-200">
            <h1 class="text-xl font-bold">AccuFlow</h1>
            <p class="text-sm text-gray-500">Accounting System</p>
        </div>
        <nav class="flex-1 p-4">
            <ul class="space-y-2">
                <?php foreach ($sidebarItems as $item): ?>
                    <li>
                        <a href="<?= str_replace('-', '_', $item['id']) ?>.php"
                            class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors
                                 <?= $activeSection === $item['id'] ? 'bg-blue-100 text-blue-700' : 'text-gray-800 hover:bg-gray-100' ?>">
                            <span><?= $item['icon'] ?></span>
                            <span class="text-sm font-medium"><?= $item['label'] ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <div class="p-4 border-t border-gray-200 text-xs text-gray-500">
            <p>© 2024 AccuFlow</p>
            <p>Version 1.0.0</p>
        </div>
    </div>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col">
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <div class="relative">
                    <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">🔍</span>
                    <input type="text" placeholder="Search transactions, customers, vendors..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    🔔
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">3</span>
                </button>
                <div class="relative">
                    <button onclick="toggleProfileMenu()"
                        class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                        👤 <span class="text-sm font-medium">John Doe</span>
                    </button>
                    <div id="profileMenu"
                        class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-10">
                        <div class="px-4 py-2 text-xs text-gray-500">My Account</div>
                        <hr>
                        <a href="#" class="flex items-center px-4 py-2 text-sm hover:bg-gray-100">👤 Profile</a>
                        <a href="logout.php" class="flex items-center px-4 py-2 text-sm hover:bg-gray-100">🚪 Log
                            out</a>
                    </div>
                </div>
            </div>
        </div>

        <main class="flex-1 overflow-y-auto p-6">
            <div class="flex justify-between items-center mb-6">
                <div>
                    <h1 class="text-3xl font-bold">Edit Account</h1>
                    <p class="text-gray-500">Modify the details of an existing financial account.</p>
                </div>
            </div>

            <?php if (!empty($message)): ?>
                <div class="p-4 mb-4 text-sm rounded-lg <?= $messageType === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>"
                    role="alert">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <?php if (isset($account)): ?>
                <div class="bg-white rounded-lg shadow p-8 max-w-2xl mx-auto">
                    <form action="edit_account.php?id=<?= htmlspecialchars($account['id']) ?>" method="POST"
                        class="space-y-6">
                        <div>
                            <label for="account_number" class="block text-sm font-medium text-gray-700">Account
                                Number</label>
                            <input type="text" name="account_number" id="account_number" required
                                value="<?= htmlspecialchars($account['account_number']) ?>"
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="account_name" class="block text-sm font-medium text-gray-700">Account Name</label>
                            <input type="text" name="account_name" id="account_name" required
                                value="<?= htmlspecialchars($account['account_name']) ?>"
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="account_type" class="block text-sm font-medium text-gray-700">Account Type</label>
                            <select name="account_type" id="account_type" required
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="Asset" <?= ($account['account_type'] ?? '') == 'Asset' ? 'selected' : '' ?>>
                                    Asset</option>
                                <option value="Liability" <?= ($account['account_type'] ?? '') == 'Liability' ? 'selected' : '' ?>>Liability</option>
                                <option value="Equity" <?= ($account['account_type'] ?? '') == 'Equity' ? 'selected' : '' ?>>
                                    Equity</option>
                                <option value="Revenue" <?= ($account['account_type'] ?? '') == 'Revenue' ? 'selected' : '' ?>>
                                    Revenue</option>
                                <option value="Expense" <?= ($account['account_type'] ?? '') == 'Expense' ? 'selected' : '' ?>>
                                    Expense</option>
                            </select>
                        </div>
                        <div>
                            <label for="normal_balance" class="block text-sm font-medium text-gray-700">Normal
                                Balance</label>
                            <select name="normal_balance" id="normal_balance" required
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="Debit" <?= ($account['normal_balance'] ?? '') == 'Debit' ? 'selected' : '' ?>>
                                    Debit</option>
                                <option value="Credit" <?= ($account['normal_balance'] ?? '') == 'Credit' ? 'selected' : '' ?>>
                                    Credit</option>
                            </select>
                        </div>
                        <div class="flex justify-end gap-3 mt-6">
                            <a href="chart_of_accounts.php"
                                class="inline-flex justify-center py-2 px-4 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                Cancel
                            </a>
                            <button type="submit"
                                class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700">
                                Save Changes
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <script>
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }
    </script>
</body>

</html>