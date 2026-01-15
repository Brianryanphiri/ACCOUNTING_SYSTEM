<?php
// Start the session to access user information
session_start();

// Redirect to login if the user is not authenticated
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

// Include database connection
// Make sure this file exists and contains a valid database connection.
require_once 'db_connect.php';

$user_id = $_SESSION['user_id'];
// Fetch the user's name from the database based on their user_id
// For this example, we will use a placeholder.
$user_name = "John Doe"; // Placeholder user information

$message = '';
$message_type = '';

// --- Handle DELETE form submission ---
// This code block runs only when a POST request is made,
// which happens when a user clicks the "Delete" button.
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Check if the 'action' and 'vendor_id' keys exist in the POST data
    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $vendor_id = filter_input(INPUT_POST, 'vendor_id', FILTER_VALIDATE_INT);

        if ($vendor_id) {
            try {
                // Prepare a statement to delete the vendor.
                // We also check that the vendor belongs to the current user for security.
                $stmt = $conn->prepare("DELETE FROM vendors WHERE id = ? AND user_id = ?");
                $stmt->bind_param("ii", $vendor_id, $user_id);
                $stmt->execute();

                if ($stmt->affected_rows > 0) {
                    $message = "Vendor deleted successfully!";
                    $message_type = "success";
                } else {
                    $message = "Vendor not found or you do not have permission to delete it.";
                    $message_type = "error";
                }
                $stmt->close();
            } catch (mysqli_sql_exception $e) {
                $message = "Database Error: " . $e->getMessage();
                $message_type = "error";
            }
        } else {
            $message = "Invalid vendor ID provided.";
            $message_type = "error";
        }
    }
}


// --- Fetch all vendors for the current user ---
$vendors = [];
try {
    // The query now includes a WHERE clause to only fetch vendors for the logged-in user.
    $stmt = $conn->prepare("SELECT id, name, email, phone, address FROM vendors WHERE user_id = ? ORDER BY name ASC");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $vendors = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $e) {
    error_log("Database error in vendors.php: " . $e->getMessage());
    $message = "Could not fetch vendors. Please try again later.";
    $message_type = "error";
}

// Close the database connection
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
$activeSection = 'vendors';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vendors - AccuFlow</title>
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
                        <a href="<?= htmlspecialchars($item['id']) ?>.php"
                            class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors
                            <?= ($activeSection === $item['id']) ? 'bg-blue-100 text-blue-700' : 'text-gray-800 hover:bg-gray-100' ?>">
                            <span><?= htmlspecialchars($item['icon']) ?></span>
                            <span class="text-sm font-medium"><?= htmlspecialchars($item['label']) ?></span>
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

    <!-- Main content -->
    <div class="flex-1 flex flex-col">
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <div class="relative">
                    <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">🔍</span>
                    <input type="text" placeholder="Search vendors..."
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
                        👤 <span class="text-sm font-medium"><?= htmlspecialchars($user_name) ?></span>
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
                        <h1 class="text-3xl font-bold">Vendors</h1>
                        <p class="text-gray-500">Manage your vendor information.</p>
                    </div>
                    <div class="flex gap-2">
                        <a href="add_vendor.php"
                            class="bg-blue-600 text-white px-4 py-2 rounded text-sm hover:bg-blue-700">
                            ➕ New Vendor
                        </a>
                    </div>
                </div>

                <!-- Message container for success/error -->
                <?php if ($message): ?>
                    <div class="p-4 mb-4 text-sm rounded-lg <?= $message_type === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>"
                        role="alert">
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <!-- Vendors Table -->
                <div class="bg-white rounded-lg shadow-md overflow-hidden">
                    <div class="p-4 border-b">
                        <h2 class="font-bold text-lg">Vendor List</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Vendor ID</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Name</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Email</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Phone</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Address</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php if (empty($vendors)): ?>
                                    <tr>
                                        <td colspan="6"
                                            class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-center">
                                            No vendors found.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($vendors as $vendor): ?>
                                        <tr>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                                <?= htmlspecialchars($vendor['id']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= htmlspecialchars($vendor['name']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= htmlspecialchars($vendor['email']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= htmlspecialchars($vendor['phone']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= htmlspecialchars($vendor['address']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium flex items-center gap-2">
                                                <a href="edit_vendor.php?id=<?= htmlspecialchars($vendor['id']) ?>"
                                                    class="bg-blue-500 text-white px-3 py-1 rounded-md text-xs hover:bg-blue-600 transition-colors">Edit</a>
                                                <form action="vendors.php" method="POST" class="inline-block"
                                                    onsubmit="return confirm('Are you sure you want to delete this vendor? This cannot be undone.');">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="vendor_id"
                                                        value="<?= htmlspecialchars($vendor['id']) ?>">
                                                    <button type="submit"
                                                        class="bg-red-500 text-white px-3 py-1 rounded-md text-xs hover:bg-red-600 transition-colors">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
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