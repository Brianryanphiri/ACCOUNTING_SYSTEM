<?php
// Start the session and check for login
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

// Include database connection
require 'db_connect.php';

// Sanitize and get search query
$search_query = $_GET['search'] ?? '';
$message = isset($_GET['message']) ? htmlspecialchars($_GET['message']) : '';
$messageType = isset($_GET['type']) ? htmlspecialchars($_GET['type']) : 'success';
$activeSection = 'general_ledger';
$ledgerEntries = [];

$stmt = null;

try {
    // Get ledger entries with account names
    $sql = "
        SELECT gl.*, coa.account_name, coa.account_type
        FROM general_ledger gl
        JOIN chart_of_accounts coa ON gl.account_id = coa.id
        WHERE gl.user_id = ?
        AND gl.is_deleted = 0
    ";

    // Add search filter if a query is provided
    if ($search_query) {
        $sql .= " AND (
            gl.transaction_date LIKE ? OR
            coa.account_name LIKE ? OR
            gl.description LIKE ?
        )";
    }
    $sql .= " ORDER BY gl.transaction_date DESC, gl.id DESC";

    $stmt = $conn->prepare($sql);

    // Bind parameters for the search query if it exists
    if ($search_query) {
        $searchTerm = "%" . $search_query . "%";
        $stmt->bind_param("isss", $_SESSION['user_id'], $searchTerm, $searchTerm, $searchTerm);
    } else {
        $stmt->bind_param("i", $_SESSION['user_id']);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $ledgerEntries = $result->fetch_all(MYSQLI_ASSOC);

    // Calculate totals
    $totalDebit = 0;
    $totalCredit = 0;
    foreach ($ledgerEntries as $entry) {
        $totalDebit += $entry['debit'];
        $totalCredit += $entry['credit'];
    }

} catch (mysqli_sql_exception $e) {
    error_log("Database error in general_ledger.php: " . $e->getMessage());
    $message = "Database connection failed. Please try again later.";
    $messageType = "error";
} finally {
    if ($stmt) {
        $stmt->close();
    }
}

// Data for sidebar
$sidebarItems = [
    ["id" => "dashboard", "label" => "Dashboard", "icon" => "fas fa-chart-line"],
    ["id" => "human_resource", "label" => "Human Resources", "icon" => "fas fa-users"],
    ["id" => "chart_of_accounts", "label" => "Chart of Accounts", "icon" => "fas fa-book"],
    ["id" => "general_ledger", "label" => "General Ledger", "icon" => "fas fa-file-invoice-dollar"],
    ["id" => "accounts_receivable", "label" => "Accounts Receivable", "icon" => "fas fa-hand-holding-usd"],
    ["id" => "accounts_payable", "label" => "Accounts Payable", "icon" => "fas fa-file-invoice"],
    ["id" => "banking", "label" => "Banking", "icon" => "fas fa-university"],
    ["id" => "petty_cash", "label" => "Petty Cash", "icon" => "fas fa-money-bill-wave"],
    ["id" => "customers", "label" => "Customers", "icon" => "fas fa-user-tie"],
    ["id" => "vendors", "label" => "Vendors", "icon" => "fas fa-building"],
    ["id" => "reports", "label" => "Reports", "icon" => "fas fa-chart-bar"],
    ["id" => "settings", "label" => "Settings", "icon" => "fas fa-cog"]
];

// Function to get icon for account type
function getAccountTypeIcon($type)
{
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
function getAccountTypeColor($type)
{
    $colors = [
        'Asset' => 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)',
        'Liability' => 'linear-gradient(135deg, #f093fb 0%, #f5576c 100%)',
        'Equity' => 'linear-gradient(135deg, #4facfe 0%, #00f2fe 100%)',
        'Revenue' => 'linear-gradient(135deg, #43e97b 0%, #38f9d7 100%)',
        'Expense' => 'linear-gradient(135deg, #fa709a 0%, #fee140 100%)'
    ];
    return $colors[$type] ?? '#6b7280';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>General Ledger - AccuFlow</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
        }

        .ledger-card {
            background: white;
            border-radius: 16px;
            border: 1px solid #e5e7eb;
            transition: all 0.3s ease;
        }

        .ledger-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.1);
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

        .table-row {
            transition: all 0.2s ease;
            border-left: 4px solid transparent;
        }

        .table-row:hover {
            background-color: #f9fafb;
            border-left-color: #3b82f6;
        }

        .type-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .modal-overlay {
            background-color: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
        }

        .amount-debit {
            color: #10b981;
            font-weight: 600;
        }

        .amount-credit {
            color: #ef4444;
            font-weight: 600;
        }

        .filter-card {
            background: white;
            border-radius: 12px;
            border: 1px solid #e5e7eb;
        }
    </style>
</head>

<body class="flex bg-gray-50 min-h-screen">

    <!-- Sidebar -->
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
                            <i class="<?= $item['icon'] ?> w-5 text-center"></i>
                            <span class="text-sm font-medium"><?= htmlspecialchars($item['label']) ?></span>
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

    <!-- Main Content -->
    <div class="flex-1 flex flex-col">
        <!-- Top Header -->
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <div class="relative">
                    <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                    <input type="text" id="search-input" placeholder="Search transactions, accounts, descriptions..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                        value="<?= htmlspecialchars($search_query) ?>">
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    <i class="fas fa-bell text-gray-600"></i>
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">3</span>
                </button>
                <div class="relative">
                    <button id="profileMenuButton"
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">General Ledger</h1>
                        <p class="text-gray-600">Detailed chronological record of all financial transactions</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <a href="add_transaction.php"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-plus mr-2"></i> Add New Transaction
                        </a>
                        <button
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-download mr-2"></i> Export
                        </button>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                    <div class="stats-card p-6 rounded-xl"
                        style="--card-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%)">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-white opacity-90">Total Transactions</p>
                                <p class="text-2xl font-bold text-white mt-1"><?= count($ledgerEntries) ?></p>
                            </div>
                            <i class="fas fa-exchange-alt text-xl text-white opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Total Debit</p>
                                <p class="text-2xl font-bold text-green-600 mt-1">MWK
                                    <?= number_format($totalDebit, 2) ?>
                                </p>
                            </div>
                            <i class="fas fa-arrow-left text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Total Credit</p>
                                <p class="text-2xl font-bold text-red-600 mt-1">MWK
                                    <?= number_format($totalCredit, 2) ?>
                                </p>
                            </div>
                            <i class="fas fa-arrow-right text-red-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <!-- Message Display -->
                <?php if (!empty($message)): ?>
                    <div class="mb-6 success-toast">
                        <div
                            class="p-4 rounded-xl <?= $messageType === 'success' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200' ?>">
                            <div class="flex items-center">
                                <div
                                    class="p-2 rounded-lg mr-3 <?= $messageType === 'success' ? 'bg-green-100 text-green-600' : 'bg-red-100 text-red-600' ?>">
                                    <i
                                        class="<?= $messageType === 'success' ? 'fas fa-check-circle' : 'fas fa-exclamation-circle' ?>"></i>
                                </div>
                                <div>
                                    <p
                                        class="font-medium <?= $messageType === 'success' ? 'text-green-800' : 'text-red-800' ?>">
                                        <?= $message ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Filters and Search -->
            <div class="filter-card p-6 mb-6">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <h3 class="font-semibold text-gray-800 mb-1">Transaction Filter</h3>
                        <p class="text-sm text-gray-500">Filter transactions by date, account, or amount</p>
                    </div>
                    <div class="flex items-center space-x-3">
                        <div class="relative">
                            <i
                                class="fas fa-calendar absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                            <input type="date"
                                class="pl-10 border border-gray-300 rounded-lg text-sm py-2 outline-none">
                        </div>
                        <select class="border border-gray-300 rounded-lg text-sm px-3 py-2 outline-none">
                            <option>All Accounts</option>
                            <option>Assets</option>
                            <option>Liabilities</option>
                            <option>Revenue</option>
                            <option>Expenses</option>
                        </select>
                        <button class="text-sm text-blue-600 font-medium hover:text-blue-800">
                            <i class="fas fa-filter mr-1"></i> Apply Filters
                        </button>
                    </div>
                </div>
            </div>

            <!-- Ledger Table -->
            <div class="ledger-card overflow-hidden">
                <!-- Table Header -->
                <div class="flex items-center justify-between p-6 border-b">
                    <div class="flex items-center gap-3">
                        <div class="p-2 rounded-lg bg-blue-50">
                            <i class="fas fa-file-invoice-dollar text-blue-600"></i>
                        </div>
                        <div>
                            <h3 class="font-semibold text-gray-800">All Transactions</h3>
                            <p class="text-sm text-gray-500">Showing <?= count($ledgerEntries) ?> entries</p>
                        </div>
                    </div>
                    <div class="text-sm text-gray-500">
                        <span class="font-medium text-green-600">Debit: MWK <?= number_format($totalDebit, 2) ?></span>
                        <span class="mx-2">•</span>
                        <span class="font-medium text-red-600">Credit: MWK <?= number_format($totalCredit, 2) ?></span>
                    </div>
                </div>

                <!-- Table Content -->
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    <i class="fas fa-calendar mr-1"></i> Date
                                </th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    <i class="fas fa-tag mr-1"></i> Account Details
                                </th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    <i class="fas fa-align-left mr-1"></i> Description
                                </th>
                                <th
                                    class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    <i class="fas fa-arrow-left mr-1"></i> Debit (MWK)
                                </th>
                                <th
                                    class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    <i class="fas fa-arrow-right mr-1"></i> Credit (MWK)
                                </th>
                                <th
                                    class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    <i class="fas fa-cog mr-1"></i> Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php if (empty($ledgerEntries)): ?>
                                <tr>
                                    <td colspan="6" class="px-6 py-8 text-center">
                                        <div class="flex flex-col items-center justify-center">
                                            <div class="p-4 rounded-full bg-gray-100 mb-4">
                                                <i class="fas fa-file-invoice-dollar text-gray-400 text-2xl"></i>
                                            </div>
                                            <h4 class="text-lg font-medium text-gray-800 mb-2">No Transactions Found</h4>
                                            <p class="text-gray-600 mb-4">Get started by adding your first transaction</p>
                                            <a href="add_transaction.php"
                                                class="px-4 py-2 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                                                <i class="fas fa-plus mr-2"></i> Add First Transaction
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($ledgerEntries as $entry): ?>
                                    <tr class="table-row">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="flex items-center">
                                                <div class="p-2 rounded-lg bg-gray-50 mr-3">
                                                    <i class="fas fa-calendar text-gray-600"></i>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-medium text-gray-900">
                                                        <?= htmlspecialchars($entry['transaction_date']) ?>
                                                    </p>
                                                    <p class="text-xs text-gray-500">Date</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex items-center">
                                                <div class="p-2 rounded-lg mr-3"
                                                    style="background: <?= getAccountTypeColor($entry['account_type']) ?>; opacity: 0.1">
                                                    <i class="<?= getAccountTypeIcon($entry['account_type']) ?>"
                                                        style="color: <?= explode(' ', getAccountTypeColor($entry['account_type']))[0] ?>"></i>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-medium text-gray-900">
                                                        <?= htmlspecialchars($entry['account_name']) ?>
                                                    </p>
                                                    <span class="type-badge"
                                                        style="background: <?= getAccountTypeColor($entry['account_type']) ?>; color: white">
                                                        <?= htmlspecialchars($entry['account_type']) ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <p class="text-sm text-gray-900 max-w-xs truncate">
                                                <?= htmlspecialchars($entry['description']) ?>
                                            </p>
                                            <?php if ($entry['reference'] ?? ''): ?>
                                                <p class="text-xs text-gray-500 mt-1">Ref:
                                                    <?= htmlspecialchars($entry['reference']) ?>
                                                </p>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right">
                                            <?php if ($entry['debit'] > 0): ?>
                                                <div class="amount-debit">
                                                    <i class="fas fa-arrow-left mr-1"></i> MWK
                                                    <?= number_format($entry['debit'], 2) ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-gray-400">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right">
                                            <?php if ($entry['credit'] > 0): ?>
                                                <div class="amount-credit">
                                                    <i class="fas fa-arrow-right mr-1"></i> MWK
                                                    <?= number_format($entry['credit'], 2) ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-gray-400">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right">
                                            <div class="flex justify-end space-x-2">
                                                <a href="edit_transaction.php?id=<?= htmlspecialchars($entry['id']) ?>"
                                                    class="inline-flex items-center px-3 py-1.5 border border-blue-300 text-xs font-medium rounded-md text-blue-700 bg-blue-50 hover:bg-blue-100 transition-colors">
                                                    <i class="fas fa-edit mr-1"></i> Edit
                                                </a>
                                                <button type="button"
                                                    class="inline-flex items-center px-3 py-1.5 border border-red-300 text-xs font-medium rounded-md text-red-700 bg-red-50 hover:bg-red-100 transition-colors"
                                                    data-id="<?= htmlspecialchars($entry['id']) ?>"
                                                    onclick="showDeleteModal(this)">
                                                    <i class="fas fa-trash mr-1"></i> Delete
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Table Footer -->
                <?php if (!empty($ledgerEntries)): ?>
                    <div class="px-6 py-4 border-t border-gray-200 flex items-center justify-between">
                        <div class="text-sm text-gray-500">
                            Showing <span class="font-medium">1</span> to <span
                                class="font-medium"><?= min(10, count($ledgerEntries)) ?></span> of <span
                                class="font-medium"><?= count($ledgerEntries) ?></span> transactions
                        </div>
                        <div class="flex space-x-2">
                            <button class="px-3 py-1 border border-gray-300 rounded text-sm hover:bg-gray-50">
                                <i class="fas fa-chevron-left mr-1"></i> Previous
                            </button>
                            <button class="px-3 py-1 border border-gray-300 rounded text-sm hover:bg-gray-50">
                                Next <i class="fas fa-chevron-right ml-1"></i>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Quick Stats -->
            <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-lightbulb text-blue-600 mr-2"></i> Accounting Principles
                    </h3>
                    <ul class="space-y-3 text-sm text-gray-600">
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2"></i>
                            <span>Every transaction must have equal debits and credits (Double-entry accounting)</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2"></i>
                            <span>Assets = Liabilities + Equity (Accounting equation)</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-0.5 mr-2"></i>
                            <span>Transactions should be recorded in chronological order</span>
                        </li>
                    </ul>
                </div>
                <div class="bg-gradient-to-r from-green-50 to-emerald-50 rounded-xl border border-green-100 p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-chart-bar text-green-600 mr-2"></i> Transaction Summary
                    </h3>
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-gray-600">Total Transactions</span>
                            <span class="text-sm font-medium text-gray-800"><?= count($ledgerEntries) ?></span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-gray-600">Average Debit</span>
                            <span class="text-sm font-medium text-green-600">
                                MWK
                                <?= count($ledgerEntries) > 0 ? number_format($totalDebit / count($ledgerEntries), 2) : '0.00' ?>
                            </span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-gray-600">Average Credit</span>
                            <span class="text-sm font-medium text-red-600">
                                MWK
                                <?= count($ledgerEntries) > 0 ? number_format($totalCredit / count($ledgerEntries), 2) : '0.00' ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="fixed inset-0 hidden items-center justify-center z-50 modal-overlay">
        <div class="bg-white rounded-xl p-6 shadow-2xl max-w-sm mx-auto w-full">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center">
                    <div class="p-2 rounded-lg bg-red-100 mr-3">
                        <i class="fas fa-exclamation-triangle text-red-600"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800">Confirm Deletion</h3>
                </div>
                <button onclick="hideDeleteModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <p class="text-gray-700 mb-6">Are you sure you want to delete this transaction? This action cannot be undone
                and will affect your financial records.</p>
            <div class="flex justify-end space-x-3">
                <button onclick="hideDeleteModal()"
                    class="py-2.5 px-4 rounded-lg border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50 transition-colors">
                    Cancel
                </button>
                <form id="deleteForm" action="delete_transaction.php" method="POST">
                    <input type="hidden" name="id" id="transactionIdInput">
                    <button type="submit"
                        class="py-2.5 px-4 rounded-lg border border-transparent text-sm font-medium text-white bg-red-600 hover:bg-red-700 transition-colors">
                        Delete Transaction
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Toggle profile menu
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }

        // Handle delete modal
        function showDeleteModal(button) {
            const transactionId = button.dataset.id;
            document.getElementById('transactionIdInput').value = transactionId;
            document.getElementById('deleteModal').classList.remove('hidden');
            document.getElementById('deleteModal').classList.add('flex');
        }

        function hideDeleteModal() {
            document.getElementById('deleteModal').classList.add('hidden');
            document.getElementById('deleteModal').classList.remove('flex');
        }

        document.addEventListener('DOMContentLoaded', () => {
            const profileMenuButton = document.getElementById('profileMenuButton');
            if (profileMenuButton) {
                profileMenuButton.addEventListener('click', toggleProfileMenu);
            }

            // Hide modal if user clicks outside
            const modal = document.getElementById('deleteModal');
            if (modal) {
                modal.addEventListener('click', (event) => {
                    if (event.target === event.currentTarget) {
                        hideDeleteModal();
                    }
                });
            }

            // Handle search debounce
            const searchInput = document.getElementById('search-input');
            if (searchInput) {
                let timeout = null;
                searchInput.addEventListener('input', (e) => {
                    clearTimeout(timeout);
                    timeout = setTimeout(() => {
                        window.location.href = `general_ledger.php?search=${encodeURIComponent(e.target.value)}`;
                    }, 500);
                });
            }

            // Add keyboard shortcuts
            document.addEventListener('keydown', (e) => {
                // Ctrl/Cmd + F to focus search
                if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
                    e.preventDefault();
                    const searchInput = document.getElementById('search-input');
                    if (searchInput) {
                        searchInput.focus();
                        searchInput.select();
                    }
                }

                // Escape to close modal
                if (e.key === 'Escape') {
                    hideDeleteModal();
                }
            });

            // Close profile menu when clicking outside
            document.addEventListener('click', (event) => {
                const profileMenu = document.getElementById('profileMenu');
                const profileButton = document.getElementById('profileMenuButton');

                if (profileMenu && !profileMenu.contains(event.target) && !profileButton.contains(event.target)) {
                    profileMenu.classList.add('hidden');
                }
            });
        });
    </script>
</body>

</html>s