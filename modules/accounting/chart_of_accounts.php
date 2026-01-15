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
    ["id" => "dashboard", "label" => "Dashboard", "icon" => "fas fa-chart-line"],
    ["id" => "chart_of_accounts", "label" => "Chart of Accounts", "icon" => "fas fa-book"],
    ["id" => "general_ledger", "label" => "General Ledger", "icon" => "fas fa-file-invoice-dollar"],
    ["id" => "accounts_receivable", "label" => "Accounts Receivable", "icon" => "fas fa-hand-holding-usd"],
    ["id" => "accounts_payable", "label" => "Accounts Payable", "icon" => "fas fa-file-invoice"],
    ["id" => "banking", "label" => "Banking", "icon" => "fas fa-university"],
    ["id" => "customers", "label" => "Customers", "icon" => "fas fa-user-tie"],
    ["id" => "vendors", "label" => "Vendors", "icon" => "fas fa-building"],
    ["id" => "reports", "label" => "Reports", "icon" => "fas fa-chart-bar"],
    ["id" => "settings", "label" => "Settings", "icon" => "fas fa-cog"]
];
$activeSection = 'chart_of_accounts';

// Initialize an array to hold the accounts
$accounts = [];

// Get the current user's ID from the session
$user_id = $_SESSION['user_id'];

// Prepare the SQL statement to fetch accounts for the current user
$stmt = $conn->prepare("SELECT id, account_number, account_name, account_type, normal_balance FROM chart_of_accounts WHERE user_id = ? ORDER BY account_number ASC");

if ($stmt) {
    // Bind the user_id parameter
    $stmt->bind_param("i", $user_id);

    // Execute the query
    $stmt->execute();

    // Get the result set
    $result = $stmt->get_result();

    // Fetch all accounts into the array
    while ($row = $result->fetch_assoc()) {
        // Add a default balance of 0.00 since the column doesn't exist
        $row['balance'] = 0.00;
        $accounts[] = $row;
    }

    $stmt->close();
} else {
    // Handle error if statement preparation fails
    echo "Error preparing statement: " . $conn->error;
}

// Get account statistics (without balance sums since column doesn't exist)
$accountTypes = ['Asset', 'Liability', 'Equity', 'Revenue', 'Expense'];
$accountStats = [];

foreach ($accountTypes as $type) {
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM chart_of_accounts WHERE user_id = ? AND account_type = ?");
    $stmt->bind_param("is", $user_id, $type);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats = $result->fetch_assoc();
    $accountStats[$type] = [
        'count' => $stats['count'] ?? 0,
        'total' => 0.00 // Default to 0 since balance column doesn't exist
    ];
    $stmt->close();
}

$conn->close();

// Function to get icon for account type
function getAccountTypeIcon($type) {
    $icons = [
        'Asset' => 'fas fa-wallet',
        'Liability' => 'fas fa-file-invoice-dollar',
        'Equity' => 'fas fa-chart-line',
        'Revenue' => 'fas fa-money-bill-wave',
        'Expense' => 'fas fa-shopping-cart'
    ];
    return $icons[$type] ?? 'fas fa-book';
}

// Function to get color for account type
function getAccountTypeColor($type) {
    $colors = [
        'Asset' => 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)',
        'Liability' => 'linear-gradient(135deg, #f093fb 0%, #f5576c 100%)',
        'Equity' => 'linear-gradient(135deg, #4facfe 0%, #00f2fe 100%)',
        'Revenue' => 'linear-gradient(135deg, #43e97b 0%, #38f9d7 100%)',
        'Expense' => 'linear-gradient(135deg, #fa709a 0%, #fee140 100%)'
    ];
    return $colors[$type] ?? '#6b7280';
}

// Function to get badge color for normal balance
function getBalanceBadgeColor($balance) {
    $colors = [
        'Debit' => 'bg-green-100 text-green-800',
        'Credit' => 'bg-blue-100 text-blue-800'
    ];
    return $colors[$balance] ?? 'bg-gray-100 text-gray-800';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chart of Accounts - AccuFlow</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
        }

        .account-card {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border-left: 4px solid transparent;
        }

        .account-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        }

        .stats-card {
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .stats-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px -10px rgba(0, 0, 0, 0.1);
        }

        .stats-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--card-gradient);
        }

        .type-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .balance-positive {
            color: #10b981;
        }

        .balance-negative {
            color: #ef4444;
        }

        .table-row {
            transition: all 0.2s ease;
        }

        .table-row:hover {
            background-color: #f9fafb;
        }
        
        .coming-soon {
            opacity: 0.7;
            cursor: not-allowed;
        }
        
        .coming-soon::after {
            content: 'Coming Soon';
            position: absolute;
            top: 8px;
            right: 8px;
            background: #fbbf24;
            color: #92400e;
            font-size: 10px;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
        }
    </style>
</head>

<body class="flex bg-gray-50">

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
                            <i class="<?= $item['icon'] ?> w-5 text-center"></i>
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
        <!-- Top Nav -->
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <div class="relative">
                    <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                    <input type="text" placeholder="Search accounts, types..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    <i class="fas fa-bell text-gray-600"></i>
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">3</span>
                </button>
                <div class="relative">
                    <button onclick="toggleProfileMenu()"
                        class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                        <i class="fas fa-user-circle"></i>
                        <span class="text-sm font-medium">John Doe</span>
                    </button>
                    <div id="profileMenu"
                        class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-10">
                        <div class="px-4 py-2 text-xs text-gray-500">My Account</div>
                        <hr>
                        <a href="#" class="flex items-center px-4 py-2 text-sm hover:bg-gray-100">
                            <i class="fas fa-user mr-2"></i> Profile
                        </a>
                        <a href="logout.php" class="flex items-center px-4 py-2 text-sm hover:bg-gray-100">
                            <i class="fas fa-sign-out-alt mr-2"></i> Log out
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Page Content -->
        <main class="flex-1 overflow-y-auto p-6">
            <!-- Header Section -->
            <div class="mb-8">
                <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Chart of Accounts</h1>
                        <p class="text-gray-600">View and manage your financial accounts</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <a href="add_account.php"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-plus mr-2"></i> Add New Account
                        </a>
                        <button class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center coming-soon relative">
                            <i class="fas fa-download mr-2"></i> Export Accounts
                        </button>
                    </div>
                </div>

                <!-- Account Statistics -->
                <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-8">
                    <?php foreach ($accountStats as $type => $stats): ?>
                        <div class="stats-card bg-white rounded-xl border border-gray-200 p-4" 
                             style="--card-gradient: <?= getAccountTypeColor($type) ?>">
                            <div class="flex items-center mb-3">
                                <div class="p-2 rounded-lg" style="background: <?= getAccountTypeColor($type) ?>; opacity: 0.1">
                                    <i class="<?= getAccountTypeIcon($type) ?>" style="color: <?= explode(' ', getAccountTypeColor($type))[0] ?>"></i>
                                </div>
                                <span class="ml-auto text-xs font-medium type-badge" style="background: <?= getAccountTypeColor($type) ?>; color: white">
                                    <?= $type ?>
                                </span>
                            </div>
                            <p class="text-2xl font-bold text-gray-800 mb-1"><?= $stats['count'] ?></p>
                            <p class="text-sm text-gray-600">Accounts</p>
                            <p class="text-sm font-medium mt-2 text-gray-500">
                                Balance tracking
                            </p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Accounts Table -->
            <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                <!-- Table Header -->
                <div class="flex items-center justify-between p-6 border-b">
                    <div class="flex items-center gap-3">
                        <div class="p-2 rounded-lg bg-blue-50">
                            <i class="fas fa-list-alt text-blue-600"></i>
                        </div>
                        <div>
                            <h3 class="font-semibold text-gray-800">All Accounts</h3>
                            <p class="text-sm text-gray-500">Total: <?= count($accounts) ?> accounts</p>
                        </div>
                    </div>
                    <div class="flex items-center space-x-3">
                        <select class="border border-gray-300 rounded-lg text-sm px-3 py-2 outline-none">
                            <option>All Types</option>
                            <option>Asset</option>
                            <option>Liability</option>
                            <option>Equity</option>
                            <option>Revenue</option>
                            <option>Expense</option>
                        </select>
                        <button class="text-sm text-blue-600 font-medium hover:text-blue-800">
                            <i class="fas fa-filter mr-1"></i> Filter
                        </button>
                    </div>
                </div>

                <!-- Table Content -->
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Account Details
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Type
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Normal Balance
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Status
                                </th>
                                <th scope="col" class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php if (count($accounts) > 0): ?>
                                <?php foreach ($accounts as $account): ?>
                                    <tr class="table-row">
                                        <td class="px-6 py-4">
                                            <div class="flex items-center">
                                                <div class="p-2 rounded-lg mr-3" style="background: <?= getAccountTypeColor($account['account_type']) ?>; opacity: 0.1">
                                                    <i class="<?= getAccountTypeIcon($account['account_type']) ?>" style="color: <?= explode(' ', getAccountTypeColor($account['account_type']))[0] ?>"></i>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-medium text-gray-900">
                                                        <?= htmlspecialchars($account['account_number']) ?>
                                                    </p>
                                                    <p class="text-sm text-gray-500">
                                                        <?= htmlspecialchars($account['account_name']) ?>
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="type-badge" style="background: <?= getAccountTypeColor($account['account_type']) ?>; color: white">
                                                <?= htmlspecialchars($account['account_type']) ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="<?= getBalanceBadgeColor($account['normal_balance']) ?> px-3 py-1 rounded-full text-xs font-medium">
                                                <?= htmlspecialchars($account['normal_balance']) ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="flex items-center">
                                                <div class="w-2 h-2 rounded-full bg-green-500 mr-2"></div>
                                                <span class="text-xs text-gray-600">Active</span>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                            <div class="flex justify-end space-x-2">
                                                <a href="edit_account.php?id=<?= $account['id'] ?>"
                                                    class="inline-flex items-center px-3 py-1.5 border border-blue-300 text-xs font-medium rounded-md text-blue-700 bg-blue-50 hover:bg-blue-100 transition-colors">
                                                    <i class="fas fa-edit mr-1"></i> Edit
                                                </a>
                                                <a href="#"
                                                    class="inline-flex items-center px-3 py-1.5 border border-red-300 text-xs font-medium rounded-md text-red-700 bg-red-50 hover:bg-red-100 transition-colors delete-btn"
                                                    data-id="<?= $account['id'] ?>">
                                                    <i class="fas fa-trash mr-1"></i> Delete
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="px-6 py-8 text-center">
                                        <div class="flex flex-col items-center justify-center">
                                            <div class="p-4 rounded-full bg-gray-100 mb-4">
                                                <i class="fas fa-book text-gray-400 text-2xl"></i>
                                            </div>
                                            <h4 class="text-lg font-medium text-gray-800 mb-2">No Accounts Found</h4>
                                            <p class="text-gray-600 mb-4">Get started by creating your first account</p>
                                            <a href="add_account.php"
                                                class="px-4 py-2 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                                                <i class="fas fa-plus mr-2"></i> Add First Account
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Table Footer -->
                <?php if (count($accounts) > 0): ?>
                    <div class="px-6 py-4 border-t border-gray-200 flex items-center justify-between">
                        <div class="text-sm text-gray-500">
                            Showing <span class="font-medium">1</span> to <span class="font-medium"><?= count($accounts) ?></span> of <span class="font-medium"><?= count($accounts) ?></span> accounts
                        </div>
                        <div class="flex space-x-2">
                            <button class="px-3 py-1 border border-gray-300 rounded text-sm hover:bg-gray-50">Previous</button>
                            <button class="px-3 py-1 border border-gray-300 rounded text-sm hover:bg-gray-50">Next</button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Quick Summary -->
            <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-lightbulb text-blue-600 mr-2"></i> Tips & Best Practices
                    </h3>
                    <ul class="space-y-3 text-sm text-gray-600">
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2"></i>
                            <span>Keep account numbers consistent and logical for easy navigation</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2"></i>
                            <span>Regularly review and update your chart of accounts</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2"></i>
                            <span>Use clear, descriptive account names for better understanding</span>
                        </li>
                    </ul>
                </div>
                <div class="bg-gradient-to-r from-green-50 to-emerald-50 rounded-xl border border-green-100 p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-chart-pie text-green-600 mr-2"></i> Account Distribution
                    </h3>
                    <div class="space-y-3">
                        <?php foreach ($accountStats as $type => $stats): ?>
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-3 h-3 rounded-full mr-2" style="background: <?= explode(' ', getAccountTypeColor($type))[0] ?>"></div>
                                    <span class="text-sm text-gray-600"><?= $type ?> Accounts</span>
                                </div>
                                <span class="text-sm font-medium text-gray-800"><?= $stats['count'] ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Custom Delete Confirmation Modal -->
    <div id="deleteModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl p-6 shadow-2xl max-w-sm mx-auto w-full">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center">
                    <div class="p-2 rounded-lg bg-red-100 mr-3">
                        <i class="fas fa-exclamation-triangle text-red-600"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800">Confirm Deletion</h3>
                </div>
                <button id="closeModal" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <p class="text-gray-700 mb-6">Are you sure you want to delete this account? This action cannot be undone and may affect your financial reports.</p>
            <div class="flex justify-end space-x-3">
                <button id="cancelDelete"
                    class="py-2.5 px-4 rounded-lg border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50 transition-colors">Cancel</button>
                <a id="confirmDeleteLink" href="#"
                    class="py-2.5 px-4 rounded-lg border border-transparent text-sm font-medium text-white bg-red-600 hover:bg-red-700 transition-colors">Delete Account</a>
            </div>
        </div>
    </div>

    <script>
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }

        document.addEventListener('DOMContentLoaded', () => {
            const deleteButtons = document.querySelectorAll('.delete-btn');
            const modal = document.getElementById('deleteModal');
            const confirmLink = document.getElementById('confirmDeleteLink');
            const cancelBtn = document.getElementById('cancelDelete');
            const closeBtn = document.getElementById('closeModal');

            deleteButtons.forEach(button => {
                button.addEventListener('click', (e) => {
                    e.preventDefault();
                    const accountId = e.target.closest('.delete-btn').getAttribute('data-id');
                    confirmLink.href = `delete_account.php?id=${accountId}`;
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                });
            });

            cancelBtn.addEventListener('click', () => {
                modal.classList.remove('flex');
                modal.classList.add('hidden');
            });

            closeBtn.addEventListener('click', () => {
                modal.classList.remove('flex');
                modal.classList.add('hidden');
            });

            // Close modal when clicking outside of it
            window.addEventListener('click', (e) => {
                if (e.target === modal) {
                    modal.classList.remove('flex');
                    modal.classList.add('hidden');
                }
            });
            
            // Add "Coming Soon" tooltip functionality
            const comingSoonButtons = document.querySelectorAll('.coming-soon');
            comingSoonButtons.forEach(button => {
                button.addEventListener('click', (e) => {
                    e.preventDefault();
                    alert('This feature is coming soon!');
                });
            });
        });
    </script>
</body>

</html>