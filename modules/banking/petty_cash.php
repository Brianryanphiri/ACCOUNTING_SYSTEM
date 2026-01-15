<?php
// Start the session to maintain user state, which is necessary for authentication.
session_start();

// --- AUTHENTICATION & ACCESS CONTROL ---
// In a production environment, this would check against a user database or
// a secure authentication service. For this example, we assume a user is logged in.
if (!isset($_SESSION['user_id'])) {
    // If no user is logged in, redirect them to the login page.
    header("Location: login.html");
    exit;
}

// Retrieve user details from the session for a personalized experience.
$user_id = $_SESSION['user_id'];
$user_name = isset($_SESSION['user_name']) ? $_SESSION['user_name'] : 'John Doe';
$user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : 'Admin';

// --- APPLICATION-WIDE DATA & CONFIGURATION ---
// Data for the sidebar navigation menu.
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
$activeSection = 'reports'; // Highlights 'Reports' in the sidebar.

// In a real application, this array would be dynamically populated from
// a database table for 'Petty Cash Funds'.
// I have removed the mock data as requested. You can now fetch this from your database.
$pettyCashFunds = [
    // ['id' => '1', 'name' => 'Main Office Petty Cash', 'custodian' => 'Jane Doe', 'initial_balance' => 10000.00],
    // ['id' => '2', 'name' => 'Warehouse Petty Cash', 'custodian' => 'Peter Jones', 'initial_balance' => 5000.00],
];

// --- REPORT DATA & FORM PROCESSING ---
// Initialize report variables with default values.
$startDate = date('Y-m-01');
$endDate = date('Y-m-d');
$selectedFund = "";
$reportData = [];
$hasData = false;
$reportGenerated = false;
$runningBalance = 0;

// Check if the form has been submitted via the POST method.
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $reportGenerated = true;
    // Sanitize and get form data.
    $startDate = htmlspecialchars($_POST['start_date']);
    $endDate = htmlspecialchars($_POST['end_date']);
    $selectedFundId = htmlspecialchars($_POST['fund']);

    // Find the selected fund to get its initial balance for the running total.
    $currentFund = null;
    foreach ($pettyCashFunds as $fund) {
        if ($fund['id'] === $selectedFundId) {
            $currentFund = $fund;
            break;
        }
    }

    // Initialize running balance with the initial balance of the selected fund.
    if ($currentFund) {
        $runningBalance = $currentFund['initial_balance'];
        $selectedFund = $currentFund['name'];
    }

    // This is the logical place for a database query in a real application.
    // The query would fetch petty cash transactions based on the selected parameters.
    // $reportData = fetchPettyCashTransactions($selectedFundId, $startDate, $endDate);

    // For demonstration, we'll use a hardcoded data set.
    $reportData = [
        [
            'date' => '2025-01-01',
            'voucher_no' => 'PV001',
            'payee' => 'Office Staff',
            'description' => 'Stationery Purchase',
            'debit' => 500.00,
            'credit' => 0.00,
            'category' => 'Office Supplies'
        ],
        [
            'date' => '2025-01-03',
            'voucher_no' => 'PV002',
            'payee' => 'John Doe',
            'description' => 'Taxi Fare',
            'debit' => 300.00,
            'credit' => 0.00,
            'category' => 'Transport'
        ],
        [
            'date' => '2025-01-05',
            'voucher_no' => 'PV003',
            'payee' => 'Cash Replenishment',
            'description' => 'Replenishment',
            'debit' => 0.00,
            'credit' => 1000.00,
            'category' => 'Replenishment'
        ],
        [
            'date' => '2025-01-06',
            'voucher_no' => 'PV004',
            'payee' => 'Sarah Green',
            'description' => 'Coffee & refreshments for team meeting',
            'debit' => 150.00,
            'credit' => 0.00,
            'category' => 'Refreshments'
        ]
    ];

    $hasData = !empty($reportData);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Petty Cash Report - AccuFlow</title>
    <!-- Use Tailwind CSS for rapid and responsive styling -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Import Poppins font for a clean, professional look, as per our standard design. */
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
        }

        /* Style for the drill-down links to make them look clickable. */
        .drill-down-link:hover {
            text-decoration: underline;
        }
    </style>
</head>

<body class="flex bg-gray-100">

    <!-- Sidebar component for navigation -->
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

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col">

        <!-- Top Header with search and user profile -->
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
                    <h1 class="text-3xl font-bold text-gray-800 ml-4">Petty Cash Report</h1>
                </div>

                <!-- Report Parameters Form -->
                <div class="bg-gray-50 p-6 rounded-lg border border-gray-200 mb-8">
                    <h2 class="text-xl font-semibold mb-4">Set Report Parameters</h2>
                    <form method="POST">
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                            <!-- Select Petty Cash Fund -->
                            <div class="flex flex-col">
                                <label for="fund" class="text-sm font-medium text-gray-700">Petty Cash Fund</label>
                                <select id="fund" name="fund"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50">
                                    <?php if (empty($pettyCashFunds)): ?>
                                            <option value="" disabled selected>No funds found</option>
                                    <?php endif; ?>
                                    <?php foreach ($pettyCashFunds as $fund): ?>
                                            <option value="<?= htmlspecialchars($fund['id']) ?>"
                                                <?= $selectedFund == $fund['name'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($fund['name']) ?> (Custodian: <?= htmlspecialchars($fund['custodian']) ?>)
                                            </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <!-- Start Date -->
                            <div class="flex flex-col">
                                <label for="start_date" class="text-sm font-medium text-gray-700">From Date</label>
                                <input type="date" id="start_date" name="start_date" value="<?= $startDate ?>"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50">
                            </div>
                            <!-- End Date -->
                            <div class="flex flex-col">
                                <label for="end_date" class="text-sm font-medium text-gray-700">To Date</label>
                                <input type="date" id="end_date" name="end_date" value="<?= $endDate ?>"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50">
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
                        <h2 class="text-2xl font-bold text-gray-800">Petty Cash Report</h2>
                        <?php if ($reportGenerated): ?>
                                <p class="text-sm text-gray-600">
                                    Fund: <span class="font-semibold"><?= htmlspecialchars($selectedFund) ?></span>
                                </p>
                                <p class="text-sm text-gray-600">
                                    For the period: <span class="font-semibold"><?= htmlspecialchars($startDate) ?></span> to <span class="font-semibold"><?= htmlspecialchars($endDate) ?></span>
                                </p>
                        <?php endif; ?>
                    </div>

                    <!-- Report Table -->
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Voucher No</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payee / Recipient</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                                    <th scope="col" class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Debit (MWK)</th>
                                    <th scope="col" class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Credit (MWK)</th>
                                    <th scope="col" class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Running Balance (MWK)</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Category</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php if ($reportGenerated && $hasData): ?>
                                        <!-- Display the initial balance row -->
                                        <tr>
                                            <td colspan="6" class="px-6 py-4 whitespace-nowrap text-right text-sm font-semibold text-gray-900">Initial Balance:</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-semibold text-gray-900"><?= number_format($runningBalance, 2) ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"></td>
                                        </tr>
                                        <!-- Loop through the report data to display transactions -->
                                        <?php foreach ($reportData as $row): ?>
                                                <?php
                                                // Update the running balance for each transaction.
                                                $runningBalance -= $row['debit'];
                                                $runningBalance += $row['credit'];
                                                ?>
                                                <tr>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?= htmlspecialchars($row['date']) ?></td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-600 hover:text-blue-800 drill-down-link cursor-pointer"><?= htmlspecialchars($row['voucher_no']) ?></td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= htmlspecialchars($row['payee']) ?></td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= htmlspecialchars($row['description']) ?></td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm text-red-600"><?= number_format($row['debit'], 2) ?></td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm text-green-600"><?= number_format($row['credit'], 2) ?></td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm text-gray-900"><?= number_format($runningBalance, 2) ?></td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?= htmlspecialchars($row['category']) ?></td>
                                                </tr>
                                        <?php endforeach; ?>
                                <?php else: ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-4 text-gray-500">Select a fund and a date range to run the report.</td>
                                        </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Exporting/Sharing Options -->
                <div class="mt-8 flex justify-end gap-2">
                    <button
                        class="inline-flex items-center px-4 py-2 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                        Export to Excel
                    </button>
                    <button
                        class="inline-flex items-center px-4 py-2 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                        Export to PDF
                    </button>
                    <button
                        class="inline-flex items-center px-4 py-2 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                        Send via Email
                    </button>
                </div>
            </div>
        </main>
    </div>

    <script>
        // JavaScript for profile menu.
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }
    </script>
</body>

</html>
<?php
// Placeholder files to ensure navigation works without errors.
?>
<!-- Placeholder for login.html -->
<div style="display:none;" id="login_html">
  <h1>Login Page Placeholder</h1>
</div>
<!-- Placeholder for logout.php -->
<div style="display:none;" id="logout_php">
  <h1>Logout Page Placeholder</h1>
</div>
<!-- Placeholder for dashboard.php -->
<div style="display:none;" id="dashboard_php">
  <h1>Dashboard Page Placeholder</h1>
</div>
<!-- Placeholder for human_resource.php -->
<div style="display:none;" id="human_resource_php">
  <h1>Human Resources Page Placeholder</h1>
</div>
<!-- Placeholder for chart_of_accounts.php -->
<div style="display:none;" id="chart_of_accounts_php">
  <h1>Chart of Accounts Page Placeholder</h1>
</div>
<!-- Placeholder for general-ledger.php -->
<div style="display:none;" id="general_ledger_php">
  <h1>General Ledger Page Placeholder</h1>
</div>
<!-- Placeholder for accounts-receivable.php -->
<div style="display:none;" id="accounts_receivable_php">
  <h1>Accounts Receivable Page Placeholder</h1>
</div>
<!-- Placeholder for accounts-payable.php -->
<div style="display:none;" id="accounts_payable_php">
  <h1>Accounts Payable Page Placeholder</h1>
</div>
<!-- Placeholder for banking.php -->
<div style="display:none;" id="banking_php">
  <h1>Banking Page Placeholder</h1>
</div>
<!-- Placeholder for customers.php -->
<div style="display:none;" id="customers_php">
  <h1>Customers Page Placeholder</h1>
</div>
<!-- Placeholder for vendors.php -->
<div style="display:none;" id="vendors_php">
  <h1>Vendors Page Placeholder</h1>
</div>
<!-- Placeholder for financial_statements_reports.php -->
<div style="display:none;" id="financial_statements_reports_php">
  <h1>Financial Statements Reports Page Placeholder</h1>
</div>
<!-- Placeholder for settings.php -->
<div style="display:none;" id="settings_php">
  <h1>Settings Page Placeholder</h1>
</div>
