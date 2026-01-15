<?php
// Start the session to access user information
session_start();
// THIS FILE IS A SINGLE, SELF-CONTAINED EXAMPLE.
// It includes a placeholder for a database connection and fetches the bill list.

// --- Placeholder for database connection. ---
function getDbConnection()
{
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "accounting_system";

    $conn = new mysqli($servername, $username, $password, $dbname);

    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error . ". Please ensure the 'accounting_system' database and 'vendors' table exists.");
    }
    return $conn;
}

// Placeholder user ID for this self-contained example.
$_SESSION['user_id'] = 6;

if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = "Brian Phiri"; // Placeholder user name

// --- Fetch bills with vendor names using a JOIN statement ---
$bills = [];
try {
    $conn = getDbConnection();
    // Corrected SQL query to join the 'bills' and 'vendors' tables.
    // This allows us to select the vendor's name directly.
    // ADDED: The 'b.description' column to the SELECT statement.
    $stmt = $conn->prepare("
        SELECT
            b.id, b.bill_number, b.bill_date, b.due_date, b.total_amount, b.balance_due, b.status, b.description, v.name AS vendor_name
        FROM
            bills b
        JOIN
            vendors v ON b.vendor_id = v.id
        WHERE
            v.user_id = ?
        ORDER BY
            b.bill_date DESC
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $bills = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $e) {
    error_log("Database error in accounts_payable.php: " . $e->getMessage());
    $message = "Database Error: " . $e->getMessage();
    $message_type = "error";
}

$conn->close();

// Sidebar items with the addition of new sections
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
$activeSection = 'accounts_payable'; // Highlight accounts payable as this is the current page
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accounts Payable - AccuFlow</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
        }
    </style>
</head>

<body class="flex bg-gray-100">

    <div class="w-64 bg-white border-r border-gray-200 h-screen flex flex-col">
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
                                 <?= ($activeSection === $item['id']) ? 'bg-blue-100 text-blue-700' : 'text-gray-800 hover:bg-gray-100' ?>">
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
            <p>© 2024 AccuFlow</p>
            <p>Version 1.0.0</p>
        </div>
    </div>

    <div class="flex-1 flex flex-col">
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <div class="relative">
                    <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">🔍</span>
                    <input type="text" placeholder="Search bills..."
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
                        👤 <span class="text-sm font-medium">
                            <?= htmlspecialchars($user_name) ?>
                        </span>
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
            <div class="p-6 bg-gray-100">
                <div class="flex justify-between items-center mb-6">
                    <div>
                        <h1 class="text-3xl font-bold">Accounts Payable</h1>
                        <p class="text-gray-500">Manage your outstanding bills and expenses.</p>
                    </div>
                    <div class="flex gap-2">
                        <a href="add_bill.php"
                            class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm hover:bg-blue-700 flex items-center gap-2">
                            ➕ New Bill
                        </a>
                    </div>
                </div>

                <?php if (!empty($message)): ?>
                    <div
                        class="mb-4 p-4 rounded-lg
                                 <?= $message_type === 'success' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-lg shadow-md overflow-hidden">
                    <?php if (empty($bills)): ?>
                        <div class="p-6 text-center text-gray-500">
                            No bills found. Click "New Bill" to get started!
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Bill Number</th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Vendor</th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Bill Date</th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Due Date</th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Amount</th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Balance Due</th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Description</th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Status</th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($bills as $bill): ?>
                                        <tr>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                                <?= htmlspecialchars($bill['bill_number']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= htmlspecialchars($bill['vendor_name']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= htmlspecialchars($bill['bill_date']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= htmlspecialchars($bill['due_date']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">MWK
                                                <?= number_format($bill['total_amount'], 2) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">MWK
                                                <?= number_format($bill['balance_due'], 2) ?>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-500 max-w-xs truncate"
                                                title="<?= htmlspecialchars($bill['description']) ?>">
                                                <?= htmlspecialchars($bill['description']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <?php
                                                $status_class = 'bg-gray-100 text-gray-800';
                                                switch ($bill['status']) {
                                                    case 'Paid':
                                                        $status_class = 'bg-green-100 text-green-800';
                                                        break;
                                                    case 'Overdue':
                                                        $status_class = 'bg-red-100 text-red-800';
                                                        break;
                                                    case 'Unpaid':
                                                    case 'Partially Paid':
                                                        $status_class = 'bg-yellow-100 text-yellow-800';
                                                        break;
                                                }
                                                ?>
                                                <span
                                                    class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?= $status_class ?>">
                                                    <?= htmlspecialchars($bill['status']) ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                <a href="view_bill.php?id=<?= htmlspecialchars($bill['id']) ?>"
                                                    class="bg-blue-500 text-white px-3 py-1 rounded-lg text-xs hover:bg-blue-600">View</a>
                                                <a href="edit_bill.php?id=<?= htmlspecialchars($bill['id']) ?>"
                                                    class="bg-gray-500 text-white px-3 py-1 rounded-lg text-xs hover:bg-gray-600 ml-2">Edit</a>
                                                <a href="delete_bill.php?id=<?= htmlspecialchars($bill['id']) ?>"
                                                    class="bg-red-500 text-white px-3 py-1 rounded-lg text-xs hover:bg-red-600 ml-2"
                                                    onclick="return confirm('Are you sure you want to delete this bill?');">Delete</a>
                                                <?php if ($bill['status'] === 'Unpaid' || $bill['status'] === 'Partially Paid' || $bill['status'] === 'Overdue'): ?>
                                                    <a href="pay_bill.php?id=<?= htmlspecialchars($bill['id']) ?>"
                                                        class="bg-green-500 text-white px-3 py-1 rounded-lg text-xs hover:bg-green-600 ml-2">Pay
                                                        Bill</a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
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