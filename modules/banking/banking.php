<?php
// Start the session to access user information.
session_start();

// --- Configuration and Database Connection ---
function getDbConnection()
{
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "accounting_system";

    $conn = new mysqli($servername, $username, $password, $dbname);

    if ($conn->connect_error) {
        error_log("Database connection failed: " . $conn->connect_error);
        die("Connection failed. Please try again later.");
    }
    return $conn;
}

// Check if the user is authenticated
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

$user_id = $_SESSION['user_id'];
$message = null;
$message_type = null;

// --- Generate next internal account number for form preview ---
$nextInternalAccountNumber = null;
try {
    $conn = getDbConnection();
    $stmt = $conn->query("SELECT MAX(account_number) AS max_acc FROM bank_accounts");
    $row = $stmt->fetch_assoc();
    $maxAccNumber = $row['max_acc'] ?? 1000;
    $nextInternalAccountNumber = $maxAccNumber + 1;
    $conn->close();
} catch (mysqli_sql_exception $e) {
    error_log("Error fetching next account number: " . $e->getMessage());
    $nextInternalAccountNumber = 1001;
}

// --- Handle form submission for adding a new bank account ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_account') {
    $account_name = trim($_POST['account_name']);
    $account_type = trim($_POST['account_type']);
    $bank_name = trim($_POST['bank_name'] ?? ''); // New field
    $bank_account_number = trim($_POST['bank_account_number']);
    $branch = trim($_POST['branch'] ?? '');
    $currency = trim($_POST['currency']);
    $swift_iban = trim($_POST['swift_iban'] ?? '');
    $initial_balance = floatval($_POST['initial_balance']);

    if (empty($account_name) || empty($account_type) || empty($currency) || empty($bank_account_number) || empty($bank_name)) {
        $message = "Please fill in all required fields.";
        $message_type = "error";
    } else {
        try {
            $conn = getDbConnection();
            $conn->begin_transaction();

            $stmt = $conn->query("SELECT MAX(account_number) AS max_acc FROM bank_accounts");
            $row = $stmt->fetch_assoc();
            $maxAccNumber = $row['max_acc'] ?? 1000;
            $internal_account_number = $maxAccNumber + 1;

            // Step 1: Insert new bank account with the new `bank_name` field.
            // NOTE: You must add a `bank_name` column to your `bank_accounts` table.
            // SQL: ALTER TABLE `bank_accounts` ADD `bank_name` VARCHAR(255) NULL AFTER `account_type`;
            $stmt = $conn->prepare("
                INSERT INTO bank_accounts (user_id, account_name, account_type, bank_name, account_number, bank_account_number, branch, currency, swift_iban, balance)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("isssissssd", $user_id, $account_name, $account_type, $bank_name, $internal_account_number, $bank_account_number, $branch, $currency, $swift_iban, $initial_balance);
            $stmt->execute();
            $bankAccountId = $stmt->insert_id;
            $stmt->close();

            // Step 2: Check if COA entry exists
            $stmt = $conn->prepare("SELECT id FROM chart_of_accounts WHERE account_name = ? LIMIT 1");
            $stmt->bind_param("s", $account_name);
            $stmt->execute();
            $result = $stmt->get_result();
            $coa = $result->fetch_assoc();
            $stmt->close();

            if (!$coa) {
                // Generate unique COA number
                $stmt = $conn->query("SELECT MAX(account_number) AS max_acc FROM chart_of_accounts");
                $row = $stmt->fetch_assoc();
                $maxCoaNumber = $row['max_acc'] ?? 2000;
                $newCoaNumber = $maxCoaNumber + 1;

                // Create COA entry
                $stmt = $conn->prepare("
                    INSERT INTO chart_of_accounts (account_number, account_name, account_type, normal_balance, user_id)
                    VALUES (?, ?, 'Asset', 'Debit', ?)
                ");
                $stmt->bind_param("isi", $newCoaNumber, $account_name, $user_id);
                $stmt->execute();
                $chartAccountId = $stmt->insert_id;
                $stmt->close();

                // Link bank account to COA
                $stmt = $conn->prepare("UPDATE bank_accounts SET chart_account_id = ? WHERE id = ?");
                $stmt->bind_param("ii", $chartAccountId, $bankAccountId);
                $stmt->execute();
                $stmt->close();
            }

            $conn->commit();
            $conn->close();

            $message = "Bank account '{$account_name}' added successfully!";
            $message_type = "success";

        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            error_log("Database error in banking.php: " . $e->getMessage());
            $message = "Database Error: " . $e->getMessage();
            $message_type = "error";
        }
    }
}

// --- Fetch all bank accounts for the current user ---
$bank_accounts = [];
try {
    $conn = getDbConnection();
    // Select the new 'bank_name' field for display.
    $stmt = $conn->prepare("SELECT id, account_name, account_type, bank_name, account_number, bank_account_number, currency, balance FROM bank_accounts WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $bank_accounts[] = $row;
    }
    $stmt->close();
    $conn->close();
} catch (mysqli_sql_exception $e) {
    error_log("Database error in banking.php: " . $e->getMessage());
    $message = "Database Error: We were unable to retrieve bank accounts.";
    $message_type = "error";
}

// Sidebar and HTML remains the same
$sidebarItems = [
    ["id" => "dashboard", "label" => "Dashboard", "icon" => "📊"],
    ["id" => "human_resource", "label" => "Human Resources", "icon" => "👨‍💼"],
    ["id" => "chart_of_accounts", "label" => "Chart of Accounts", "icon" => "🧮"],
    ["id" => "general-ledger", "label" => "General Ledger", "icon" => "📄"],
    ["id" => "accounts-receivable", "label" => "Accounts Receivable", "icon" => "📈"],
    ["id" => "accounts-payable", "label" => "Accounts Payable", "icon" => "🧾"],
    ["id" => "banking", "label" => "Banking", "icon" => "🏦"],
    ["id" => "petty_cash", "label" => "Petty Cash", "icon" => "💰"],
    ["id" => "customers", "label" => "Customers", "icon" => "👥"],
    ["id" => "vendors", "label" => "Vendors", "icon" => "🏢"],
    ["id" => "reports", "label" => "Reports", "icon" => "📉"],
    ["id" => "settings", "label" => "Settings", "icon" => "⚙"]
];
$activeSection = 'banking';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Banking & Treasury - AccuFlow</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
        }
    </style>
</head>

<body class="flex bg-gray-100 min-h-screen">

    <div class="w-64 bg-white border-r border-gray-200 flex flex-col">
        <div class="p-6 border-b border-gray-200">
            <h1 class="text-xl font-bold">AccuFlow</h1>
            <p class="text-sm text-gray-500">Accounting System</p>
        </div>
        <nav class="flex-1 p-4">
            <ul class="space-y-2">
                <?php foreach ($sidebarItems as $item): ?>
                    <li>
                        <a href="<?= htmlspecialchars($item['id']) ?>.php"
                            class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors
                           <?= $activeSection === $item['id'] ? 'bg-blue-100 text-blue-700' : 'text-gray-800 hover:bg-gray-100' ?>">
                            <span>
                                <?= htmlspecialchars($item['icon']) ?>
                            </span>
                            <span class="text-sm font-medium">
                                <?= htmlspecialchars($item['label']) ?>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <div class="p-4 border-t border-gray-200 text-xs text-gray-500">
            <p>&copy; 2024 AccuFlow</p>
            <p>Version 1.0.0</p>
        </div>
    </div>

    <div class="flex-1 flex flex-col">
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <h2 class="text-2xl font-semibold">Banking & Treasury</h2>
        </div>

        <main class="flex-1 overflow-y-auto p-6">
            <?php if ($message): ?>
                <div
                    class="mb-6 p-4 rounded-lg <?= $message_type === 'success' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">

                <div class="md:col-span-2 bg-white rounded-2xl shadow-xl p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-2xl font-bold text-gray-700">Your Bank Accounts</h2>
                        <button id="toggle-add-form"
                            class="bg-blue-600 text-white px-4 py-2 rounded-xl text-sm font-semibold hover:bg-blue-700">
                            Add New Account
                        </button>
                    </div>

                    <div id="add-account-form" class="hidden bg-gray-50 p-6 rounded-xl border border-gray-200 mb-6">
                        <h3 class="text-xl font-bold text-gray-700 mb-4">Add a New Bank Account</h3>
                        <form action="banking.php" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <input type="hidden" name="action" value="add_account">

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Internal Account Number</label>
                                <input type="text" name="internal_account_number"
                                    value="<?= htmlspecialchars($nextInternalAccountNumber) ?>" readonly
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm bg-gray-100 cursor-not-allowed py-2 px-3 text-lg">
                                <p class="text-xs text-gray-500 mt-1">This is an internal ID for your system.</p>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Account Name</label>
                                <input type="text" name="account_name" required
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm py-2 px-3 text-lg">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Actual Bank Account
                                    Number</label>
                                <input type="text" name="bank_account_number" placeholder="e.g., 0123456789" required
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm py-2 px-3 text-lg">
                                <p class="text-xs text-gray-500 mt-1">The actual number from your bank.</p>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Bank Name</label>
                                <input type="text" name="bank_name" placeholder="e.g., National Bank of Malawi" required
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm py-2 px-3 text-lg">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Account Type</label>
                                <select name="account_type" required
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm py-2 px-3 text-lg">
                                    <option value="Checking">Checking</option>
                                    <option value="Savings">Savings</option>
                                    <option value="Credit Card">Credit Card</option>
                                    <option value="Mobile Money">Mobile Money</option>
                                    <option value="Petty Cash">Petty Cash</option>
                                    <option value="Loan">Loan</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Currency</label>
                                <input type="text" name="currency" value="MWK" required
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm py-2 px-3 text-lg">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Initial Balance</label>
                                <input type="number" step="0.01" name="initial_balance" value="0.00" required
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm py-2 px-3 text-lg">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">SWIFT/IBAN (Optional)</label>
                                <input type="text" name="swift_iban"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm py-2 px-3 text-lg">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Branch (Optional)</label>
                                <input type="text" name="branch"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm py-2 px-3 text-lg">
                            </div>

                            <div class="sm:col-span-2 flex justify-end gap-4 mt-2">
                                <button type="button" id="cancel-add-form"
                                    class="bg-gray-300 text-gray-700 px-4 py-2 rounded-xl">Cancel</button>
                                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-xl">Save
                                    Account</button>
                            </div>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500">Account Name</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500">Bank Name</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500">Type</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500">Internal ID</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500">Bank Account No.
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500">Balance</th>
                                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php if (empty($bank_accounts)): ?>
                                    <tr>
                                        <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500">No bank accounts
                                            found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($bank_accounts as $account): ?>
                                        <tr>
                                            <td class="px-6 py-4 text-sm font-medium text-gray-900">
                                                <?= htmlspecialchars($account['account_name']) ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-500">
                                                <?= htmlspecialchars($account['bank_name'] ?? 'N/A') ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-500">
                                                <?= htmlspecialchars($account['account_type']) ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-500">
                                                <?= htmlspecialchars($account['account_number']) ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-500">
                                                <?= htmlspecialchars($account['bank_account_number']) ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-500">
                                                <?= htmlspecialchars($account['currency']) ?>
                                                <?= number_format($account['balance'], 2) ?>
                                            </td>
                                            <td class="px-6 py-4 text-right text-sm"><a href="#"
                                                    class="text-blue-600 mr-4">View</a><a href="#"
                                                    class="text-red-600">Delete</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="bg-white rounded-2xl shadow-xl p-6">
                    <h2 class="text-2xl font-bold text-gray-700 mb-6">Banking Functions</h2>
                    <div class="space-y-4">
                        <a href="record_cash_receipt.php" class="flex items-center p-4 bg-gray-100 rounded-lg">📥 Record
                            Cash Receipts</a>
                        <a href="record_cash_payment.php" class="flex items-center p-4 bg-gray-100 rounded-lg">📤 Record
                            Cash Payments</a>
                        <a href="bank_transfer.php" class="flex items-center p-4 bg-gray-100 rounded-lg">🔁 Bank
                            Transfers</a>
                        <a href="bank_reconciliation.php" class="flex items-center p-4 bg-gray-100 rounded-lg">🧾 Bank
                            Reconciliation</a>
                        <a href="petty_cash.php" class="flex items-center p-4 bg-gray-100 rounded-lg">💰 Petty Cash
                            Management</a>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <script>
        document.getElementById('toggle-add-form').addEventListener('click', () => {
            document.getElementById('add-account-form').classList.toggle('hidden');
        });
        document.getElementById('cancel-add-form').addEventListener('click', () => {
            document.getElementById('add-account-form').classList.add('hidden');
        });
    </script>
</body>

</html>