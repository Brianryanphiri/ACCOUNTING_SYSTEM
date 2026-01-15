<?php
// Start the session to access user information
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

// Include database connection
require_once 'db_connect.php';

$user_id = $_SESSION['user_id'];
$user_name = "John Doe"; // Placeholder user information
$message = '';
$message_type = '';
$vendor = null; // Initialize vendor variable

// Check if a vendor ID is provided in the URL
if (isset($_GET['vendor_id'])) {
    $vendor_id = intval($_GET['vendor_id']);

    // Fetch the existing vendor data
    try {
        $stmt = $conn->prepare("SELECT * FROM vendors WHERE vendor_id = ? AND user_id = ?");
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
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);

    if (empty($name) || empty($email) || empty($phone) || empty($address)) {
        $message = "All fields are required.";
        $message_type = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Invalid email format.";
        $message_type = "error";
    } else {
        try {
            // Prepare and bind the SQL UPDATE statement
            $stmt = $conn->prepare("
                UPDATE vendors
                SET name = ?, email = ?, phone = ?, address = ?
                WHERE vendor_id = ? AND user_id = ?
            ");
            $stmt->bind_param("ssssii", $name, $email, $phone, $address, $vendor_id, $user_id);

            // Execute the statement and check for success
            if ($stmt->execute()) {
                $message = "Vendor " . htmlspecialchars($name) . " updated successfully!";
                $message_type = "success";
                // Update the local vendor array to reflect the changes immediately
                $vendor['name'] = $name;
                $vendor['email'] = $email;
                $vendor['phone'] = $phone;
                $vendor['address'] = $address;
            } else {
                $message = "Error: " . $stmt->error;
                $message_type = "error";
            }
            $stmt->close();
        } catch (mysqli_sql_exception $e) {
            $message = "Database Error: " . $e->getMessage();
            $message_type = "error";
        }
    }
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
$activeSection = 'vendors'; // Still highlight vendors as this page is related
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Vendor - AccuFlow</title>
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
                        <h1 class="text-3xl font-bold">Edit Vendor</h1>
                        <p class="text-gray-500">Update the details for an existing vendor.</p>
                    </div>
                </div>

                <!-- Message container for success/error -->
                <?php if ($message): ?>
                    <div
                        class="mb-4 p-4 rounded-lg
                                <?= $message_type === 'success' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <!-- Edit Vendor Form -->
                <div class="bg-white rounded-lg shadow-md p-6">
                    <?php if ($vendor): ?>
                        <form method="POST"
                            action="edit_vendor.php?vendor_id=<?= htmlspecialchars($vendor['vendor_id']) ?>">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Vendor Name -->
                                <div>
                                    <label for="name" class="block text-sm font-medium text-gray-700">Vendor Name</label>
                                    <input type="text" name="name" id="name" required
                                        value="<?= htmlspecialchars($vendor['name']) ?>"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
                                </div>

                                <!-- Email -->
                                <div>
                                    <label for="email" class="block text-sm font-medium text-gray-700">Email Address</label>
                                    <input type="email" name="email" id="email" required
                                        value="<?= htmlspecialchars($vendor['email']) ?>"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
                                </div>

                                <!-- Phone -->
                                <div>
                                    <label for="phone" class="block text-sm font-medium text-gray-700">Phone Number</label>
                                    <input type="tel" name="phone" id="phone" required
                                        value="<?= htmlspecialchars($vendor['phone']) ?>"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
                                </div>

                                <!-- Address -->
                                <div>
                                    <label for="address" class="block text-sm font-medium text-gray-700">Address</label>
                                    <textarea name="address" id="address" rows="3" required
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm"><?= htmlspecialchars($vendor['address']) ?></textarea>
                                </div>
                            </div>

                            <div class="mt-6 flex justify-end gap-2">
                                <a href="vendors.php"
                                    class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-gray-700 bg-gray-200 hover:bg-gray-300 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500">
                                    Cancel
                                </a>
                                <button type="submit"
                                    class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                    Save Changes
                                </button>
                            </div>
                        </form>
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