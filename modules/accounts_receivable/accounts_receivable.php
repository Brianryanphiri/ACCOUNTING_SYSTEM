<?php
// Start the session to access session variables
session_start();

// Check if the user is not logged in
if (!isset($_SESSION['user_id'])) {
    // If not logged in, redirect them to the login page
    header("Location: login.html");
    exit;
}

// Get user information from the session
$user_id = $_SESSION['user_id'];
$user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : 'guest';

// Data for sidebar
$sidebarItems = [
    ["id" => "dashboard", "label" => "Dashboard", "icon" => "📊"],
    ["id" => "human_resource", "label" => "Human Resources", "icon" => "👨‍💼"],
    ["id" => "chart_of_accounts", "label" => "Chart of Accounts", "icon" => "🧮"],
    ["id" => "general-ledger", "label" => "General Ledger", "icon" => "📄"],
    ["id" => "accounts-receivable", "label" => "Accounts Receivable", "icon" => "📈"],
    ["id" => "accounts-payable", "label" => "Accounts Payable", "icon" => "🧾"],
    ["id" => "banking", "label" => "Banking", "icon" => "🏦"],
    ["id" => "customers", "label" => "Customers", "icon" => "👥"],
    ["id" => "vendors", "label" => "Vendors", "icon" => "🏢"],
    ["id" => "reports", "label" => "Reports", "icon" => "📉"],
    ["id" => "settings", "label" => "Settings", "icon" => "⚙"]
];

// Set the active section for the sidebar
$activeSection = 'accounts-receivable';

// Initialize variables for report parameters and data
$reportType = "Aging Report"; // Default report type
$fromDate = "";
$toDate = "";
$selectedCustomers = [];
$arData = []; // This is now an empty array

// You would add PHP logic here to process the form and fetch data
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $reportType = $_POST['report_type'];
    $fromDate = $_POST['from_date'];
    $toDate = $_POST['to_date'];
    $selectedCustomers = isset($_POST['customers']) ? $_POST['customers'] : [];

    // This is where you would call your database functions to get and aggregate AR data
    // based on the selected report type, date range, and customers.
    // Example: $arData = getAccountsReceivableData($reportType, $fromDate, $toDate, $selectedCustomers);
}

// Available customers for selection (this list would be retrieved from your database)
// This list is now empty to represent the removal of mock data.
$availableCustomers = [];

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Accounts Receivable Report - AccuFlow</title>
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
                        <a href="<?= $item['id'] ?>.php"
                            class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors
                                   <?= $activeSection === $item['id'] ? 'bg-blue-100 text-blue-700' : 'text-gray-800 hover:bg-gray-100' ?>">
                            <span>
                                <?= $item['icon'] ?>
                            </span>
                            <span class="text-sm font-medium">
                                <?= $item['label'] ?>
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

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col">

        <!-- Top Header -->
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <div class="relative">
                    <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">🔍</span>
                    <input type="text" placeholder="Search..."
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

        <!-- Main Content Section -->
        <main class="flex-1 overflow-y-auto p-6">
            <div class="p-6 bg-white rounded-lg shadow-md">
                <div class="flex items-center mb-6">
                    <a href="financial_statements_reports.php"
                        class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-gray-700 bg-gray-200 hover:bg-gray-300 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500">
                        ← Back to Reports
                    </a>
                    <h1 class="text-3xl font-bold text-gray-800 ml-4">Accounts Receivable Report</h1>
                </div>

                <!-- Report Parameters Form -->
                <div class="bg-gray-50 p-6 rounded-lg border border-gray-200 mb-8">
                    <h2 class="text-xl font-semibold mb-4">Set Report Parameters</h2>
                    <form method="POST">
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                            <!-- Report Type -->
                            <div class="flex flex-col">
                                <label for="report_type" class="text-sm font-medium text-gray-700">Report Type</label>
                                <select id="report_type" name="report_type"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50">
                                    <option value="Aging Report">Aging Report</option>
                                    <option value="Customer Statement">Customer Statement</option>
                                    <option value="Collections Report">Collections Report</option>
                                </select>
                            </div>
                            <!-- Date Ranges -->
                            <div class="flex flex-col">
                                <label for="from_date" class="text-sm font-medium text-gray-700">From Date</label>
                                <input type="date" id="from_date" name="from_date"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50"
                                    value="<?= htmlspecialchars($fromDate) ?>">
                            </div>
                            <div class="flex flex-col">
                                <label for="to_date" class="text-sm font-medium text-gray-700">To Date</label>
                                <input type="date" id="to_date" name="to_date"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50"
                                    value="<?= htmlspecialchars($toDate) ?>">
                            </div>
                        </div>

                        <!-- Customers Selection - Dynamic Search Input -->
                        <div class="mt-4 flex flex-col">
                            <label class="text-sm font-medium text-gray-700" for="customer-search">Select
                                Customers</label>
                            <input type="text" id="customer-search" placeholder="Type to search for customers..."
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50">
                            <div id="customer-list-container"
                                class="mt-2 grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 max-h-48 overflow-y-auto border border-gray-300 p-2 rounded-md">
                                <?php foreach ($availableCustomers as $customer): ?>
                                    <label class="inline-flex items-center customer-item">
                                        <input type="checkbox" name="customers[]" value="<?= htmlspecialchars($customer) ?>"
                                            class="rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50">
                                        <span class="ml-2 text-sm text-gray-700 customer-name">
                                            <?= htmlspecialchars($customer) ?>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="mt-6 flex justify-end">
                            <button type="submit"
                                class="inline-flex items-center px-6 py-2 border border-transparent text-base font-medium rounded-md shadow-sm text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                Run Report
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Report Display Area -->
                <div class="bg-white p-6 rounded-lg shadow-md border border-gray-200">
                    <div class="text-center mb-6">
                        <h2 class="text-2xl font-bold text-gray-800">Aging Report</h2>
                        <p class="text-sm text-gray-600">Period:
                            <?= empty($fromDate) ? '-- / -- / ----' : htmlspecialchars($fromDate) ?> to
                            <?= empty($toDate) ? '-- / -- / ----' : htmlspecialchars($toDate) ?>
                        </p>
                        <p class="text-sm text-gray-600">Generated:
                            <?= date('Y-m-d H:i:s') ?>
                        </p>
                    </div>

                    <!-- Report Table -->
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Customer</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Invoice #</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Due Date</th>
                                    <th
                                        class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Outstanding (MWK)</th>
                                    <th
                                        class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        0-30 Days</th>
                                    <th
                                        class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        31-60 Days</th>
                                    <th
                                        class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        61-90 Days</th>
                                    <th
                                        class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        90+ Days</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php
                                if (!empty($arData)) {
                                    foreach ($arData as $row) {
                                        echo "<tr>";
                                        echo "<td class='px-6 py-2 text-sm text-gray-700'>" . htmlspecialchars($row['customer']) . "</td>";
                                        echo "<td class='px-6 py-2 text-sm text-gray-700'>" . htmlspecialchars($row['invoice_num']) . "</td>";
                                        echo "<td class='px-6 py-2 text-sm text-gray-700'>" . htmlspecialchars($row['due_date']) . "</td>";
                                        echo "<td class='px-6 py-2 text-right text-sm font-medium text-gray-900'>MWK " . number_format($row['outstanding_balance'], 2) . "</td>";
                                        echo "<td class='px-6 py-2 text-right text-sm text-gray-700'>" . ($row['aging_bucket'] == '0-30 days' ? 'MWK ' . number_format($row['outstanding_balance'], 2) : 'MWK 0.00') . "</td>";
                                        echo "<td class='px-6 py-2 text-right text-sm text-gray-700'>" . ($row['aging_bucket'] == '31-60 days' ? 'MWK ' . number_format($row['outstanding_balance'], 2) : 'MWK 0.00') . "</td>";
                                        echo "<td class='px-6 py-2 text-right text-sm text-gray-700'>" . ($row['aging_bucket'] == '61-90 days' ? 'MWK ' . number_format($row['outstanding_balance'], 2) : 'MWK 0.00') . "</td>";
                                        echo "<td class='px-6 py-2 text-right text-sm text-gray-700'>" . ($row['aging_bucket'] == '90+ days' ? 'MWK ' . number_format($row['outstanding_balance'], 2) : 'MWK 0.00') . "</td>";
                                        echo "</tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='8' class='text-center py-4 text-gray-500'>No outstanding receivables found for the selected customers and periods.</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Exporting/Sharing Options -->
                <div class="mt-8 flex justify-end gap-2">
                    <button
                        class="inline-flex items-center px-4 py-2 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                        View Report
                    </button>
                    <button
                        class="inline-flex items-center px-4 py-2 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                        Export to Excel
                    </button>
                    <button
                        class="inline-flex items-center px-4 py-2 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                        Export to PDF
                    </button>
                </div>
            </div>
        </main>
    </div>

    <script>
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }

        // JavaScript for filtering customers based on search input
        document.addEventListener('DOMContentLoaded', () => {
            const searchInput = document.getElementById('customer-search');
            const customerItems = document.querySelectorAll('.customer-item');

            searchInput.addEventListener('keyup', (event) => {
                const searchValue = event.target.value.toLowerCase();

                customerItems.forEach(item => {
                    const customerName = item.querySelector('.customer-name').textContent.toLowerCase();
                    if (customerName.includes(searchValue)) {
                        item.style.display = 'flex';
                    } else {
                        item.style.display = 'none';
                    }
                });
            });
        });
    </script>
</body>

</html>