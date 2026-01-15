<?php
// Start the session to access user information
session_start();
// THIS FILE IS A SINGLE, SELF-CONTAINED EXAMPLE.
// It includes a placeholder for a database connection and handles form submission.

// --- Placeholder for database connection. ---
function getDbConnection()
{
    $servername = "localhost";
    $username = "root";
    $password = "";
    // Updated to the new database name
    $dbname = "accounting_system";

    $conn = new mysqli($servername, $username, $password, $dbname);

    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error . ". Please ensure the 'accounting_system' database exists and has the 'vendors_use' table.");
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

$message = "";
$message_type = "";

// --- Handle form submission ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Collect and sanitize form data.
    // The names here now correctly match the database columns.
    $vendor_name = $_POST['vendor_name'] ?? '';
    $contact_person = $_POST['contact_person'] ?? '';
    $email = $_POST['email'] ?? '';
    $phone = $_POST['phone'] ?? '';
    $address = $_POST['address'] ?? '';
    $city = $_POST['city'] ?? '';
    $country = $_POST['country'] ?? '';
    $notes = $_POST['notes'] ?? '';

    // Validate input
    if (empty($vendor_name) || empty($email)) {
        $message = "Please fill in all required fields (Vendor Name and Email).";
        $message_type = "error";
    } else {
        try {
            $conn = getDbConnection();
            // Prepare and bind the SQL statement to prevent SQL injection.
            // IMPORTANT: The table name in the INSERT statement is now corrected to match your new schema.
            $stmt = $conn->prepare("INSERT INTO vendors_use (user_id, vendor_name, contact_person, email, phone, address, city, country, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            $stmt->bind_param("issssssss", $user_id, $vendor_name, $contact_person, $email, $phone, $address, $city, $country, $notes);

            if ($stmt->execute()) {
                $message = "Vendor '{$vendor_name}' has been added successfully!";
                $message_type = "success";
            } else {
                $message = "Error adding vendor: " . $stmt->error;
                $message_type = "error";
            }

            $stmt->close();
            $conn->close();

        } catch (mysqli_sql_exception $e) {
            error_log("Database error in add_vendor.php: " . $e->getMessage());
            $message = "Database Error: " . $e->getMessage();
            $message_type = "error";
        }
    }
}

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
$activeSection = 'vendors'; // Highlight vendors as this is the current page
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Vendor - AccuFlow</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap');
        body { font-family: 'Poppins', sans-serif; }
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
                    <input type="text"
                           placeholder="Search..."
                           class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    🔔
                    <span class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">3</span>
                </button>
                <div class="relative">
                    <button onclick="toggleProfileMenu()" class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                        👤 <span class="text-sm font-medium"><?= htmlspecialchars($user_name) ?></span>
                    </button>
                    <div id="profileMenu" class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-10">
                        <div class="px-4 py-2 text-xs text-gray-500">My Account</div>
                        <hr>
                        <a href="#" class="flex items-center px-4 py-2 text-sm hover:bg-gray-100">👤 Profile</a>
                        <a href="logout.php" class="flex items-center px-4 py-2 text-sm hover:bg-gray-100">🚪 Log out</a>
                    </div>
                </div>
            </div>
        </div>

        <main class="flex-1 overflow-y-auto p-6">
            <div class="p-6 bg-gray-100">
                <div class="flex justify-between items-center mb-6">
                    <div>
                        <h1 class="text-3xl font-bold">Add New Vendor</h1>
                        <p class="text-gray-500">Enter the details for a new vendor to track payables.</p>
                    </div>
                    <div class="flex gap-2">
                        <a href="vendors.php" class="bg-gray-200 text-gray-800 px-4 py-2 rounded-lg text-sm hover:bg-gray-300 flex items-center gap-2">
                            ← Back to Vendors
                        </a>
                    </div>
                </div>

                <!-- Message container for success/error -->
                <?php if (!empty($message)): ?>
                    <div class="mb-4 p-4 rounded-lg
                                  <?= $message_type === 'success' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <!-- Vendor Form -->
                <div class="bg-white rounded-lg shadow-md p-6 max-w-2xl mx-auto">
                    <form action="add_vendor.php" method="POST">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Vendor Name -->
                            <div class="mb-4">
                                <label for="vendor_name" class="block text-sm font-medium text-gray-700">Vendor Name</label>
                                <input type="text" id="vendor_name" name="vendor_name" required
                                       class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm py-2 px-3 text-sm focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <!-- Contact Person -->
                            <div class="mb-4">
                                <label for="contact_person" class="block text-sm font-medium text-gray-700">Contact Person</label>
                                <input type="text" id="contact_person" name="contact_person"
                                       class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm py-2 px-3 text-sm focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <!-- Email -->
                            <div class="mb-4">
                                <label for="email" class="block text-sm font-medium text-gray-700">Email</label>
                                <input type="email" id="email" name="email" required
                                       class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm py-2 px-3 text-sm focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <!-- Phone -->
                            <div class="mb-4">
                                <label for="phone" class="block text-sm font-medium text-gray-700">Phone</label>
                                <input type="tel" id="phone" name="phone"
                                       class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm py-2 px-3 text-sm focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <!-- Address -->
                            <div class="mb-4 col-span-1 md:col-span-2">
                                <label for="address" class="block text-sm font-medium text-gray-700">Address</label>
                                <input type="text" id="address" name="address"
                                       class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm py-2 px-3 text-sm focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <!-- City -->
                            <div class="mb-4">
                                <label for="city" class="block text-sm font-medium text-gray-700">City</label>
                                <input type="text" id="city" name="city"
                                       class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm py-2 px-3 text-sm focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <!-- Country -->
                            <div class="mb-4">
                                <label for="country" class="block text-sm font-medium text-gray-700">Country</label>
                                <input type="text" id="country" name="country"
                                       class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm py-2 px-3 text-sm focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <!-- Notes -->
                            <div class="mb-4 col-span-1 md:col-span-2">
                                <label for="notes" class="block text-sm font-medium text-gray-700">Notes</label>
                                <textarea id="notes" name="notes" rows="3"
                                          class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm py-2 px-3 text-sm focus:ring-blue-500 focus:border-blue-500"></textarea>
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-2">
                            <button type="submit"
                                    class="bg-blue-600 text-white px-6 py-2 rounded-lg text-sm font-semibold hover:bg-blue-700 transition-colors">
                                Add Vendor
                            </button>
                        </div>
                    </form>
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
