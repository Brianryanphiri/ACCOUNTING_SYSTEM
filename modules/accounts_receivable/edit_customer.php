<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

require_once 'db_connect.php';

$user_id = $_SESSION['user_id'];
$user_name = "John Doe"; // Placeholder

$customer = null;
$message = '';
$messageType = '';

// Check if an ID was provided and it's a valid integer
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $message = "Error: Invalid customer ID provided.";
    $messageType = "error";
} else {
    $id = $_GET['id'];

    // Handle form submission for updating the customer
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Corrected to use 'customer_name'
        $name = $_POST['name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $address = $_POST['address'];

        // Use a prepared statement to update the customer's information
        // Corrected the column name from 'name' to 'customer_name'
        $stmt = $conn->prepare("UPDATE customers SET customer_name = ?, email = ?, phone = ?, address = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ssssii", $name, $email, $phone, $address, $id, $user_id);

        if ($stmt->execute()) {
            $message = "Customer updated successfully!";
            $messageType = "success";
            // Redirect after successful update to prevent form resubmission
            header("Location: customers.php?message=" . urlencode($message) . "&type=" . urlencode($messageType));
            exit;
        } else {
            $message = "Error updating record: " . $stmt->error;
            $messageType = "error";
        }
        $stmt->close();
    }

    // Fetch the existing customer data to pre-populate the form
    // Corrected the column name from 'name' to 'customer_name'
    $stmt = $conn->prepare("SELECT id, customer_name, email, phone, address FROM customers WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $customer = $result->fetch_assoc();
    } else {
        $message = "Error: Customer not found or you do not have permission to edit this customer.";
        $messageType = "error";
    }
    $stmt->close();
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Customer - AccuFlow</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap');
        body { font-family: 'Poppins', sans-serif; }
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
                <?php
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
                $activeSection = 'customers';
                foreach ($sidebarItems as $item): ?>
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
    <div class="flex-1 flex flex-col">
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <div class="relative">
                    <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">🔍</span>
                    <input type="text"
                               placeholder="Search customers..."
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
            <div class="flex justify-between items-center mb-6">
                <div>
                    <h1 class="text-3xl font-bold">Edit Customer</h1>
                    <p class="text-gray-500">Update the customer's information.</p>
                </div>
            </div>

            <?php if (!empty($message)): ?>
                <div class="p-4 mb-4 text-sm rounded-lg <?= $messageType === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>" role="alert">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <?php if ($customer): ?>
                <div class="bg-white rounded-lg shadow p-8 max-w-2xl mx-auto">
                    <form action="edit_customer.php?id=<?= htmlspecialchars($customer['id']) ?>" method="POST" class="space-y-6">
                        <div>
                            <label for="name" class="block text-sm font-medium text-gray-700">Customer Name</label>
                            <input type="text" name="name" id="name" value="<?= htmlspecialchars($customer['customer_name']) ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700">Email</label>
                            <input type="email" name="email" id="email" value="<?= htmlspecialchars($customer['email']) ?>" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-medium text-gray-700">Phone</label>
                            <input type="text" name="phone" id="phone" value="<?= htmlspecialchars($customer['phone']) ?>" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="address" class="block text-sm font-medium text-gray-700">Address</label>
                            <textarea name="address" id="address" rows="3" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"><?= htmlspecialchars($customer['address']) ?></textarea>
                        </div>
                        <div class="flex justify-end gap-3 mt-6">
                            <a href="customers.php" class="inline-flex justify-center py-2 px-4 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                Cancel
                            </a>
                            <button type="submit" class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700">
                                Update Customer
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