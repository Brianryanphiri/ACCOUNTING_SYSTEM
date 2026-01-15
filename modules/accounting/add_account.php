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

$message = '';
$messageType = '';

// Check if the form has been submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get form data
    $account_number = $_POST['account_number'];
    $account_name = $_POST['account_name'];
    $account_type = $_POST['account_type'];
    $normal_balance = $_POST['normal_balance'];
    $user_id = $_SESSION['user_id'];

    // Validate input
    if (!empty($account_number) && !empty($account_name) && !empty($account_type) && !empty($normal_balance)) {
        // Prepare SQL statement to insert new account
        $stmt = $conn->prepare("INSERT INTO chart_of_accounts (user_id, account_number, account_name, account_type, normal_balance) VALUES (?, ?, ?, ?, ?)");

        // Check if the statement was prepared successfully
        if ($stmt) {
            // Bind parameters
            $stmt->bind_param("iisss", $user_id, $account_number, $account_name, $account_type, $normal_balance);

            // Execute the statement within a try-catch block to handle exceptions
            try {
                if ($stmt->execute()) {
                    $message = "New account created successfully! You will be redirected shortly.";
                    $messageType = "success";
                    // Only redirect on success
                    header("refresh:3;url=chart_of_accounts.php");
                } else {
                    // Check for a specific duplicate entry error code (1062 for MySQL)
                    if ($conn->errno == 1062) {
                        $message = "Error: An account with this number already exists. Please choose a different number.";
                        $messageType = "error";
                    } else {
                        $message = "Error: " . $stmt->error;
                        $messageType = "error";
                    }
                }
            } catch (mysqli_sql_exception $e) {
                // Catching the exception for more robust error handling
                if ($e->getCode() == 1062) {
                    $message = "Error: An account with this number already exists. Please choose a different number.";
                    $messageType = "error";
                } else {
                    $message = "Database Error: " . $e->getMessage();
                    $messageType = "error";
                }
            }
            $stmt->close();
        } else {
            $message = "Error preparing statement: " . $conn->error;
            $messageType = "error";
        }
    } else {
        $message = "All fields are required.";
        $messageType = "error";
    }
}
$conn->close();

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
    <title>Add Account - AccuFlow</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
        }

        .form-card {
            background: white;
            border-radius: 16px;
            border: 1px solid #e5e7eb;
            transition: all 0.3s ease;
        }

        .form-card:hover {
            box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.1);
        }

        .form-group {
            position: relative;
        }

        .form-icon {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #6b7280;
        }

        .form-input {
            padding-left: 48px;
            transition: all 0.2s ease;
        }

        .form-input:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .account-type-option {
            display: flex;
            align-items: center;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
            border: 2px solid transparent;
        }

        .account-type-option:hover {
            background-color: #f9fafb;
        }

        .account-type-option.selected {
            border-color: #3b82f6;
            background-color: #eff6ff;
        }

        .type-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
            font-size: 1.25rem;
        }

        .success-toast {
            animation: slideIn 0.3s ease-out;
        }

        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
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
                    <input type="text" placeholder="Search..."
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Add New Account</h1>
                        <p class="text-gray-600">Create a new financial account for your chart of accounts</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <a href="chart_of_accounts.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-arrow-left mr-2"></i> Back to Accounts
                        </a>
                    </div>
                </div>
            </div>

            <!-- Success/Error Message -->
            <?php if (!empty($message)): ?>
                    <div class="mb-8 success-toast">
                        <div class="p-4 rounded-xl <?= $messageType === 'success' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200' ?>">
                            <div class="flex items-center">
                                <div class="p-2 rounded-lg mr-3 <?= $messageType === 'success' ? 'bg-green-100 text-green-600' : 'bg-red-100 text-red-600' ?>">
                                    <i class="<?= $messageType === 'success' ? 'fas fa-check-circle' : 'fas fa-exclamation-circle' ?>"></i>
                                </div>
                                <div>
                                    <p class="font-medium <?= $messageType === 'success' ? 'text-green-800' : 'text-red-800' ?>">
                                        <?= htmlspecialchars($message) ?>
                                    </p>
                                    <?php if ($messageType === 'success'): ?>
                                            <p class="text-sm text-green-600 mt-1">Redirecting in 3 seconds...</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
            <?php endif; ?>

            <!-- Form Card -->
            <div class="form-card p-8 max-w-2xl mx-auto">
                <form action="add_account.php" method="POST" class="space-y-8">
                    <!-- Account Number -->
                    <div class="form-group">
                        <label for="account_number" class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-hashtag mr-2 text-blue-600"></i> Account Number
                        </label>
                        <div class="relative">
                            <i class="fas fa-hashtag form-icon"></i>
                            <input type="number" name="account_number" id="account_number" required
                                placeholder="Enter account number (e.g., 1000)"
                                class="form-input w-full rounded-lg border border-gray-300 py-3 focus:outline-none">
                        </div>
                        <p class="text-xs text-gray-500 mt-2">Use a consistent numbering system for easy organization</p>
                    </div>

                    <!-- Account Name -->
                    <div class="form-group">
                        <label for="account_name" class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-font mr-2 text-blue-600"></i> Account Name
                        </label>
                        <div class="relative">
                            <i class="fas fa-font form-icon"></i>
                            <input type="text" name="account_name" id="account_name" required
                                placeholder="Enter descriptive account name"
                                class="form-input w-full rounded-lg border border-gray-300 py-3 focus:outline-none">
                        </div>
                        <p class="text-xs text-gray-500 mt-2">Use clear, descriptive names for better understanding</p>
                    </div>

                    <!-- Account Type -->
                    <div class="form-group">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-tag mr-2 text-blue-600"></i> Account Type
                        </label>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <?php
                            $accountTypes = [
                                'Asset' => ['icon' => 'fas fa-wallet', 'color' => '#667eea'],
                                'Liability' => ['icon' => 'fas fa-file-invoice-dollar', 'color' => '#f093fb'],
                                'Equity' => ['icon' => 'fas fa-chart-line', 'color' => '#4facfe'],
                                'Revenue' => ['icon' => 'fas fa-money-bill-wave', 'color' => '#43e97b'],
                                'Expense' => ['icon' => 'fas fa-shopping-cart', 'color' => '#fa709a']
                            ];
                            ?>
                            <?php foreach ($accountTypes as $type => $info): ?>
                                    <div class="account-type-option" onclick="selectAccountType('<?= $type ?>')">
                                        <div class="type-icon" style="background: <?= $info['color'] ?>20; color: <?= $info['color'] ?>">
                                            <i class="<?= $info['icon'] ?>"></i>
                                        </div>
                                        <div>
                                            <p class="font-medium text-gray-800"><?= $type ?></p>
                                            <p class="text-xs text-gray-500">
                                                <?= $type === 'Asset' ? 'Resources owned' :
                                                    ($type === 'Liability' ? 'Obligations owed' :
                                                        ($type === 'Equity' ? 'Owner\'s interest' :
                                                            ($type === 'Revenue' ? 'Income earned' : 'Costs incurred'))) ?>
                                            </p>
                                        </div>
                                        <input type="radio" name="account_type" value="<?= $type ?>" 
                                               id="type_<?= strtolower($type) ?>" 
                                               class="ml-auto h-5 w-5 text-blue-600 focus:ring-blue-500" required>
                                    </div>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" id="selected_account_type" name="account_type">
                    </div>

                    <!-- Normal Balance -->
                    <div class="form-group">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-balance-scale mr-2 text-blue-600"></i> Normal Balance
                        </label>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="account-type-option" onclick="selectNormalBalance('Debit')">
                                <div class="type-icon" style="background: #10b98120; color: #10b981">
                                    <i class="fas fa-arrow-left"></i>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-800">Debit (Dr)</p>
                                    <p class="text-xs text-gray-500">Assets and Expenses increase with debits</p>
                                </div>
                                <input type="radio" name="normal_balance" value="Debit" 
                                       id="balance_debit" 
                                       class="ml-auto h-5 w-5 text-blue-600 focus:ring-blue-500" required>
                            </div>
                            <div class="account-type-option" onclick="selectNormalBalance('Credit')">
                                <div class="type-icon" style="background: #3b82f620; color: #3b82f6">
                                    <i class="fas fa-arrow-right"></i>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-800">Credit (Cr)</p>
                                    <p class="text-xs text-gray-500">Liabilities, Equity, and Revenue increase with credits</p>
                                </div>
                                <input type="radio" name="normal_balance" value="Credit" 
                                       id="balance_credit" 
                                       class="ml-auto h-5 w-5 text-blue-600 focus:ring-blue-500" required>
                            </div>
                        </div>
                        <input type="hidden" id="selected_normal_balance" name="normal_balance">
                    </div>

                    <!-- Quick Guide -->
                    <div class="bg-blue-50 rounded-xl p-6 border border-blue-100">
                        <h4 class="text-sm font-semibold text-gray-800 mb-3 flex items-center">
                            <i class="fas fa-info-circle text-blue-600 mr-2"></i> Quick Reference Guide
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm text-gray-600">
                            <div>
                                <p class="font-medium mb-1">Asset Accounts:</p>
                                <p class="text-xs">Normal Balance: Debit • Examples: Cash, Inventory, Equipment</p>
                            </div>
                            <div>
                                <p class="font-medium mb-1">Liability Accounts:</p>
                                <p class="text-xs">Normal Balance: Credit • Examples: Loans, Accounts Payable</p>
                            </div>
                        </div>
                    </div>

                    <!-- Form Actions -->
                    <div class="flex justify-end gap-3 pt-6 border-t border-gray-100">
                        <a href="chart_of_accounts.php"
                            class="inline-flex justify-center items-center py-3 px-6 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                            <i class="fas fa-times mr-2"></i> Cancel
                        </a>
                        <button type="submit"
                            class="inline-flex justify-center items-center py-3 px-6 border border-transparent rounded-lg text-sm font-medium text-white bg-gradient-to-r from-blue-600 to-blue-700 hover:opacity-90 transition-all shadow-sm">
                            <i class="fas fa-save mr-2"></i> Create Account
                        </button>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <script>
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }

        function selectAccountType(type) {
            // Remove selected class from all options
            document.querySelectorAll('.account-type-option').forEach(option => {
                option.classList.remove('selected');
            });
            
            // Add selected class to clicked option
            event.currentTarget.classList.add('selected');
            
            // Check the corresponding radio button
            const radioBtn = document.getElementById(`type_${type.toLowerCase()}`);
            radioBtn.checked = true;
            
            // Update hidden input
            document.getElementById('selected_account_type').value = type;
        }

        function selectNormalBalance(balance) {
            // Remove selected class from all options
            document.querySelectorAll('.account-type-option').forEach(option => {
                option.classList.remove('selected');
            });
            
            // Add selected class to clicked option
            event.currentTarget.classList.add('selected');
            
            // Check the corresponding radio button
            const radioBtn = document.getElementById(`balance_${balance.toLowerCase()}`);
            radioBtn.checked = true;
            
            // Update hidden input
            document.getElementById('selected_normal_balance').value = balance;
        }

        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const accountNumber = document.getElementById('account_number').value;
            const accountName = document.getElementById('account_name').value;
            const accountType = document.querySelector('input[name="account_type"]:checked');
            const normalBalance = document.querySelector('input[name="normal_balance"]:checked');
            
            let isValid = true;
            let errorMessage = '';
            
            if (!accountNumber) {
                isValid = false;
                errorMessage = 'Please enter an account number';
            } else if (!accountName) {
                isValid = false;
                errorMessage = 'Please enter an account name';
            } else if (!accountType) {
                isValid = false;
                errorMessage = 'Please select an account type';
            } else if (!normalBalance) {
                isValid = false;
                errorMessage = 'Please select a normal balance';
            }
            
            if (!isValid) {
                e.preventDefault();
                alert(errorMessage);
            }
        });

        // Add visual feedback for selected options
        document.addEventListener('DOMContentLoaded', function() {
            const accountTypeOptions = document.querySelectorAll('input[name="account_type"]');
            const balanceOptions = document.querySelectorAll('input[name="normal_balance"]');
            
            accountTypeOptions.forEach(option => {
                option.addEventListener('change', function() {
                    document.querySelectorAll('.account-type-option').forEach(div => {
                        div.classList.remove('selected');
                    });
                    
                    if (this.checked) {
                        this.closest('.account-type-option').classList.add('selected');
                    }
                });
            });
            
            balanceOptions.forEach(option => {
                option.addEventListener('change', function() {
                    document.querySelectorAll('.account-type-option').forEach(div => {
                        div.classList.remove('selected');
                    });
                    
                    if (this.checked) {
                        this.closest('.account-type-option').classList.add('selected');
                    }
                });
            });
        });
    </script>
</body>

</html>