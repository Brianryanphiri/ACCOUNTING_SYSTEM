<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../../includes/db_connect.php';
require_once __DIR__ . '/includes/journal_functions.php';

$user_id = $_SESSION['user_id'];
$page_title = "Create Journal Entry - AccuFlow";

// Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get accounts for dropdown - filter by user_id
$accounts_sql = "SELECT id, account_number, account_name, account_type 
                 FROM chart_of_accounts 
                 WHERE user_id = ? AND is_active = 1 
                 ORDER BY account_type, account_number";
$accounts_stmt = $conn->prepare($accounts_sql);
$accounts_stmt->bind_param("i", $user_id);
$accounts_stmt->execute();
$accounts_result = $accounts_stmt->get_result();
$accounts = $accounts_result->fetch_all(MYSQLI_ASSOC);

$journal_types = getJournalTypeOptions();
$next_ref = generateJournalReference($conn, $user_id);

// Set default date to today
$default_date = date('Y-m-d');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>
    
    <!-- Use same styling as index.php -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        /* Same styles as index.php */
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
        }
        
        .main-container {
            margin-left: 16rem;
            width: calc(100% - 16rem);
            min-height: 100vh;
        }
        
        .content-wrapper {
            padding: 1.5rem 2rem;
        }
        
        .card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            padding: 2rem;
        }
        
        .journal-line {
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1rem;
            transition: all 0.3s ease;
        }
        
        .journal-line:hover {
            border-color: #667eea;
            background: #f8fafc;
        }
        
        .totals-box {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border: 2px solid #0ea5e9;
            border-radius: 12px;
            padding: 1.5rem;
        }
        
        .balance-valid {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            border-color: #10b981;
        }
        
        .balance-invalid {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            border-color: #ef4444;
        }
    </style>
</head>
<body>

    <?php include __DIR__ . '/../../../includes/sidebar.php'; ?>
    
    <div class="main-content-wrapper ml-64 p-6 w-full">
        <div class="content-wrapper">
            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-plus-circle text-indigo-600 mr-3"></i>Create Journal Entry
                    </h1>
                    <p class="text-gray-600">Record a new accounting transaction</p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="index.php" 
                       class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Journals
                    </a>
                </div>
            </div>

            <!-- Journal Form -->
            <form action="process_journal.php" method="POST" id="journalForm">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Left Column: Header Information -->
                    <div class="lg:col-span-1 space-y-6">
                        <div class="card">
                            <h2 class="text-xl font-bold text-gray-800 mb-6">Entry Details</h2>
                            
                            <div class="space-y-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Entry Date *</label>
                                    <input type="date" name="entry_date" id="entry_date" 
                                           value="<?php echo $default_date; ?>" required
                                           class="w-full border border-gray-300 rounded-lg px-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Journal Type *</label>
                                    <select name="journal_type" id="journal_type" required
                                            class="w-full border border-gray-300 rounded-lg px-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <?php foreach ($journal_types as $value => $label): ?>
                                            <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Reference *</label>
                                    <input type="text" name="reference" id="reference" 
                                           value="<?php echo $next_ref; ?>" readonly
                                           class="w-full border border-gray-300 bg-gray-50 rounded-lg px-4 py-2.5 font-mono">
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Description *</label>
                                    <textarea name="description" id="description" rows="3" required
                                              placeholder="Enter description of the transaction"
                                              class="w-full border border-gray-300 rounded-lg px-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card">
                            <h2 class="text-xl font-bold text-gray-800 mb-6">Quick Accounts</h2>
                            <div class="space-y-2">
                                <?php 
                                // Group accounts by type
                                $grouped_accounts = [];
                                foreach ($accounts as $account) {
                                    $grouped_accounts[$account['account_type']][] = $account;
                                }
                                
                                foreach ($grouped_accounts as $type => $type_accounts): ?>
                                    <details class="border-b border-gray-200 pb-2">
                                        <summary class="font-medium text-gray-700 cursor-pointer py-2">
                                            <?php echo $type; ?> Accounts
                                        </summary>
                                        <div class="mt-2 space-y-1">
                                            <?php foreach ($type_accounts as $account): ?>
                                                <button type="button" 
                                                        onclick="addAccountLine(<?php echo $account['id']; ?>, '<?php echo htmlspecialchars($account['account_number'] . ' - ' . $account['account_name']); ?>')"
                                                        class="w-full text-left px-3 py-2 text-sm text-gray-600 hover:bg-blue-50 hover:text-blue-700 rounded">
                                                    <span class="font-mono"><?php echo $account['account_number']; ?></span> - 
                                                    <?php echo htmlspecialchars($account['account_name']); ?>
                                                </button>
                                            <?php endforeach; ?>
                                        </div>
                                    </details>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Right Column: Journal Lines -->
                    <div class="lg:col-span-2">
                        <div class="card">
                            <div class="flex items-center justify-between mb-6">
                                <h2 class="text-xl font-bold text-gray-800">Journal Lines</h2>
                                <button type="button" onclick="addLine()" 
                                        class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 flex items-center">
                                    <i class="fas fa-plus mr-2"></i> Add Line
                                </button>
                            </div>
                            
                            <!-- Lines Container -->
                            <div id="linesContainer">
                                <!-- Lines will be added here by JavaScript -->
                            </div>
                            
                            <!-- Totals Display -->
                            <div id="totalsDisplay" class="totals-box mt-6">
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <p class="text-sm text-gray-600">Total Debit</p>
                                        <p id="totalDebit" class="text-2xl font-bold text-green-600">MWK 0.00</p>
                                    </div>
                                    <div>
                                        <p class="text-sm text-gray-600">Total Credit</p>
                                        <p id="totalCredit" class="text-2xl font-bold text-red-600">MWK 0.00</p>
                                    </div>
                                </div>
                                <div id="balanceStatus" class="mt-4 p-3 rounded-lg hidden">
                                    <p class="text-sm font-medium flex items-center">
                                        <i class="fas fa-check-circle mr-2"></i>
                                        <span id="balanceMessage"></span>
                                    </p>
                                </div>
                            </div>
                            
                            <!-- Form Actions -->
                            <div class="mt-8 pt-6 border-t border-gray-200">
                                <div class="flex justify-between items-center">
                                    <div class="text-sm text-gray-500">
                                        <i class="fas fa-info-circle mr-2"></i>
                                        Ensure Debits = Credits before saving
                                    </div>
                                    <div class="flex gap-4">
                                        <button type="button" onclick="saveAsDraft()" 
                                                class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium">
                                            Save as Draft
                                        </button>
                                        <button type="submit" name="action" value="save_and_post" 
                                                class="px-6 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium">
                                            Save & Post
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Hidden field for lines data -->
                <input type="hidden" id="linesData" name="lines_data">
            </form>
        </div>
    </div>

    <!-- Template for journal line -->
    <template id="lineTemplate">
        <div class="journal-line" data-line-index="0">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-medium text-gray-700">Line <span class="line-number">1</span></h3>
                <button type="button" onclick="removeLine(this)" 
                        class="text-red-600 hover:text-red-800">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-sm text-gray-600 mb-1">Account *</label>
                    <select name="account_id[]" required 
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 account-select">
                        <option value="">Select Account</option>
                        <?php foreach ($accounts as $account): ?>
                            <option value="<?php echo $account['id']; ?>">
                                <?php echo htmlspecialchars($account['account_number'] . ' - ' . $account['account_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="account-info text-xs text-gray-500 mt-1 hidden">
                        <span class="account-type"></span> • Normal Balance: <span class="normal-balance"></span>
                    </div>
                </div>
                
                <div>
                    <label class="block text-sm text-gray-600 mb-1">Debit</label>
                    <input type="number" name="debit[]" step="0.01" min="0" 
                           placeholder="0.00"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 debit-input"
                           oninput="updateTotals()">
                </div>
                
                <div>
                    <label class="block text-sm text-gray-600 mb-1">Credit</label>
                    <input type="number" name="credit[]" step="0.01" min="0" 
                           placeholder="0.00"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 credit-input"
                           oninput="updateTotals()">
                </div>
            </div>
            
            <div class="mt-3">
                <label class="block text-sm text-gray-600 mb-1">Memo (Optional)</label>
                <input type="text" name="memo[]" 
                       placeholder="Description for this line"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
        </div>
    </template>

    <script>
        let lineCount = 0;
        
        // Initialize with 2 empty lines
        document.addEventListener('DOMContentLoaded', function() {
            addLine();
            addLine();
            updateTotals();
        });
        
        function addLine() {
            const template = document.getElementById('lineTemplate');
            const clone = template.content.cloneNode(true);
            const lineDiv = clone.querySelector('.journal-line');
            
            lineCount++;
            lineDiv.setAttribute('data-line-index', lineCount);
            lineDiv.querySelector('.line-number').textContent = lineCount;
            
            // Update select and input names
            lineDiv.querySelector('.account-select').name = 'account_id[]';
            lineDiv.querySelector('.debit-input').name = 'debit[]';
            lineDiv.querySelector('.credit-input').name = 'credit[]';
            lineDiv.querySelector('input[name="memo[]"]').name = 'memo[]';
            
            // Add event listeners
            const accountSelect = lineDiv.querySelector('.account-select');
            accountSelect.addEventListener('change', function() {
                updateAccountInfo(this);
                updateTotals();
            });
            
            document.getElementById('linesContainer').appendChild(lineDiv);
            updateTotals();
        }
        
        function addAccountLine(accountId, accountText) {
            // Find first empty line or add new one
            let lineDiv = null;
            const lines = document.querySelectorAll('.journal-line');
            
            for (let line of lines) {
                const select = line.querySelector('.account-select');
                if (!select.value) {
                    lineDiv = line;
                    break;
                }
            }
            
            if (!lineDiv) {
                addLine();
                const lines = document.querySelectorAll('.journal-line');
                lineDiv = lines[lines.length - 1];
            }
            
            const select = lineDiv.querySelector('.account-select');
            select.value = accountId;
            updateAccountInfo(select);
        }
        
        function removeLine(button) {
            if (document.querySelectorAll('.journal-line').length <= 2) {
                alert('At least two journal lines are required');
                return;
            }
            
            const lineDiv = button.closest('.journal-line');
            lineDiv.remove();
            updateLineNumbers();
            updateTotals();
        }
        
        function updateLineNumbers() {
            const lines = document.querySelectorAll('.journal-line');
            lines.forEach((line, index) => {
                line.querySelector('.line-number').textContent = index + 1;
            });
        }
        
        function updateAccountInfo(select) {
            const lineDiv = select.closest('.journal-line');
            const infoDiv = lineDiv.querySelector('.account-info');
            const accountType = lineDiv.querySelector('.account-type');
            const normalBalance = lineDiv.querySelector('.normal-balance');
            
            // In a real app, you would fetch this from a data attribute or API
            // For now, we'll show basic info
            if (select.value) {
                infoDiv.classList.remove('hidden');
                // You would populate these with actual data
                accountType.textContent = 'Asset'; // Example
                normalBalance.textContent = 'Debit'; // Example
            } else {
                infoDiv.classList.add('hidden');
            }
        }
        
        function updateTotals() {
            let totalDebit = 0;
            let totalCredit = 0;
            
            document.querySelectorAll('.journal-line').forEach(line => {
                const debit = parseFloat(line.querySelector('.debit-input').value) || 0;
                const credit = parseFloat(line.querySelector('.credit-input').value) || 0;
                
                totalDebit += debit;
                totalCredit += credit;
                
                // Ensure only one field has value
                if (debit > 0) {
                    line.querySelector('.credit-input').value = '';
                }
                if (credit > 0) {
                    line.querySelector('.debit-input').value = '';
                }
            });
            
            // Update display
            document.getElementById('totalDebit').textContent = 'MWK ' + totalDebit.toFixed(2);
            document.getElementById('totalCredit').textContent = 'MWK ' + totalCredit.toFixed(2);
            
            // Update balance status
            const balanceStatus = document.getElementById('balanceStatus');
            const balanceMessage = document.getElementById('balanceMessage');
            const totalsBox = document.getElementById('totalsDisplay');
            
            const difference = Math.abs(totalDebit - totalCredit);
            
            if (difference < 0.01) { // Allow small rounding differences
                balanceStatus.className = 'mt-4 p-3 rounded-lg bg-green-100 border border-green-200';
                balanceMessage.innerHTML = `<span class="text-green-800">Balanced! Debits = Credits</span>`;
                balanceStatus.classList.remove('hidden');
                totalsBox.classList.add('balance-valid');
                totalsBox.classList.remove('balance-invalid');
            } else {
                balanceStatus.className = 'mt-4 p-3 rounded-lg bg-red-100 border border-red-200';
                balanceMessage.innerHTML = `<span class="text-red-800">Out of balance by MWK ${difference.toFixed(2)}</span>`;
                balanceStatus.classList.remove('hidden');
                totalsBox.classList.add('balance-invalid');
                totalsBox.classList.remove('balance-valid');
            }
        }
        
        function saveAsDraft() {
            // Add hidden field for draft
            const draftInput = document.createElement('input');
            draftInput.type = 'hidden';
            draftInput.name = 'save_as_draft';
            draftInput.value = '1';
            document.getElementById('journalForm').appendChild(draftInput);
            
            // Submit form
            document.getElementById('journalForm').submit();
        }
        
        // Validate form before submission
        document.getElementById('journalForm').addEventListener('submit', function(e) {
            const lines = document.querySelectorAll('.journal-line');
            let hasErrors = false;
            
            // Check each line
            lines.forEach((line, index) => {
                const account = line.querySelector('.account-select').value;
                const debit = parseFloat(line.querySelector('.debit-input').value) || 0;
                const credit = parseFloat(line.querySelector('.credit-input').value) || 0;
                
                if (!account) {
                    alert(`Line ${index + 1}: Please select an account`);
                    hasErrors = true;
                    e.preventDefault();
                    return;
                }
                
                if (debit === 0 && credit === 0) {
                    alert(`Line ${index + 1}: Amount cannot be zero`);
                    hasErrors = true;
                    e.preventDefault();
                    return;
                }
                
                if (debit > 0 && credit > 0) {
                    alert(`Line ${index + 1}: Cannot have both debit and credit`);
                    hasErrors = true;
                    e.preventDefault();
                    return;
                }
            });
            
            // Check balance
            updateTotals();
            const totalDebit = parseFloat(document.getElementById('totalDebit').textContent.replace('MWK ', '')) || 0;
            const totalCredit = parseFloat(document.getElementById('totalCredit').textContent.replace('MWK ', '')) || 0;
            const difference = Math.abs(totalDebit - totalCredit);
            
            if (difference > 0.01) {
                alert(`Journal is out of balance by MWK ${difference.toFixed(2)}. Please ensure Debits = Credits.`);
                hasErrors = true;
                e.preventDefault();
            }
            
            if (!hasErrors) {
                // Prepare lines data for server-side processing
                const linesData = [];
                lines.forEach(line => {
                    linesData.push({
                        account_id: line.querySelector('.account-select').value,
                        debit: line.querySelector('.debit-input').value || 0,
                        credit: line.querySelector('.credit-input').value || 0,
                        memo: line.querySelector('input[name="memo[]"]').value
                    });
                });
                
                document.getElementById('linesData').value = JSON.stringify(linesData);
            }
        });
    </script>
</body>
</html>
<?php
$accounts_stmt->close();
?>