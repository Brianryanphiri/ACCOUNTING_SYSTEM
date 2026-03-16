<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once 'includes/journal_functions.php';
require_once 'includes/journal_validation.php';

$user_id = $_SESSION['user_id'];
$journal_id = $_GET['id'] ?? 0;

// Get journal details
$sql = "SELECT * FROM journal_entries WHERE id = ? AND created_by = ? AND status = 'Draft'";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $journal_id, $user_id);
$stmt->execute();
$journal = $stmt->get_result()->fetch_assoc();

if (!$journal) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Journal not found or cannot be edited'];
    header("Location: index.php");
    exit;
}

// Get journal lines
$sql = "SELECT jl.*, coa.account_number, coa.account_name 
        FROM journal_lines jl 
        JOIN chart_of_accounts coa ON jl.account_id = coa.id 
        WHERE jl.journal_entry_id = ? 
        ORDER BY jl.line_order";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $journal_id);
$stmt->execute();
$lines = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get accounts for dropdown
$accounts = getAccountSelectOptions($conn, $user_id);
$journal_types = getJournalTypeOptions();

$page_title = "Edit Journal Entry - AccuFlow";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>
    
    <!-- Same styling as create_journal.php -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        /* Copy styles from create_journal.php */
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

    <?php include '../../../includes/sidebar.php'; ?>

    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-edit text-indigo-600 mr-3"></i>Edit Journal Entry
                    </h1>
                    <p class="text-gray-600">Edit journal entry <?php echo $journal['reference']; ?></p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="index.php" 
                       class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Journals
                    </a>
                </div>
            </div>

            <!-- Journal Form -->
            <form action="process_journal.php?action=update&id=<?php echo $journal_id; ?>" method="POST" id="journalForm">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Left Column: Header Information -->
                    <div class="lg:col-span-1 space-y-6">
                        <div class="card">
                            <h2 class="text-xl font-bold text-gray-800 mb-6">Entry Details</h2>
                            
                            <div class="space-y-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Entry Date *</label>
                                    <input type="date" name="entry_date" id="entry_date" 
                                           value="<?php echo $journal['entry_date']; ?>" required
                                           class="w-full border border-gray-300 rounded-lg px-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Journal Type *</label>
                                    <select name="journal_type" id="journal_type" required
                                            class="w-full border border-gray-300 rounded-lg px-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <?php foreach ($journal_types as $value => $label): ?>
                                            <option value="<?php echo $value; ?>" <?php echo $journal['journal_type'] == $value ? 'selected' : ''; ?>>
                                                <?php echo $label; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Reference *</label>
                                    <input type="text" name="reference" id="reference" 
                                           value="<?php echo $journal['reference']; ?>" readonly
                                           class="w-full border border-gray-300 bg-gray-50 rounded-lg px-4 py-2.5 font-mono">
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Description *</label>
                                    <textarea name="description" id="description" rows="3" required
                                              placeholder="Enter description of the transaction"
                                              class="w-full border border-gray-300 rounded-lg px-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500"><?php echo htmlspecialchars($journal['description']); ?></textarea>
                                </div>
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
                                        <button type="submit" name="action" value="update" 
                                                class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium">
                                            Update Journal
                                        </button>
                                        <button type="button" onclick="postJournal()" 
                                                class="px-6 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium">
                                            Post Now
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
        // Load existing lines
        document.addEventListener('DOMContentLoaded', function() {
            const lines = <?php echo json_encode($lines); ?>;
            
            if (lines.length > 0) {
                lines.forEach(line => {
                    addLine();
                    const lastLine = document.querySelector('.journal-line:last-child');
                    
                    if (lastLine) {
                        lastLine.querySelector('.account-select').value = line.account_id;
                        lastLine.querySelector('.debit-input').value = line.debit > 0 ? line.debit : '';
                        lastLine.querySelector('.credit-input').value = line.credit > 0 ? line.credit : '';
                        lastLine.querySelector('input[name="memo[]"]').value = line.memo || '';
                        
                        updateAccountInfo(lastLine.querySelector('.account-select'));
                    }
                });
            } else {
                // Add 2 empty lines if no lines exist
                addLine();
                addLine();
            }
            
            updateTotals();
        });
        
        // Copy all JavaScript functions from create_journal.php
        let lineCount = 0;
        
        function addLine() {
            const template = document.getElementById('lineTemplate');
            const clone = template.content.cloneNode(true);
            const lineDiv = clone.querySelector('.journal-line');
            
            lineCount++;
            lineDiv.setAttribute('data-line-index', lineCount);
            lineDiv.querySelector('.line-number').textContent = lineCount;
            
            document.getElementById('linesContainer').appendChild(lineDiv);
            updateTotals();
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
        
        function updateTotals() {
            let totalDebit = 0;
            let totalCredit = 0;
            
            document.querySelectorAll('.journal-line').forEach(line => {
                const debit = parseFloat(line.querySelector('.debit-input').value) || 0;
                const credit = parseFloat(line.querySelector('.credit-input').value) || 0;
                
                totalDebit += debit;
                totalCredit += credit;
            });
            
            document.getElementById('totalDebit').textContent = 'MWK ' + totalDebit.toFixed(2);
            document.getElementById('totalCredit').textContent = 'MWK ' + totalCredit.toFixed(2);
            
            const difference = Math.abs(totalDebit - totalCredit);
            const balanceStatus = document.getElementById('balanceStatus');
            const balanceMessage = document.getElementById('balanceMessage');
            const totalsBox = document.getElementById('totalsDisplay');
            
            if (difference < 0.01) {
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
        
        function postJournal() {
            if (confirm('Are you sure you want to post this journal? This will lock it and update the General Ledger.')) {
                window.location.href = 'post_journal.php?id=<?php echo $journal_id; ?>';
            }
        }
        
        // Form validation
        document.getElementById('journalForm').addEventListener('submit', function(e) {
            const lines = document.querySelectorAll('.journal-line');
            let hasErrors = false;
            
            lines.forEach((line, index) => {
                const account = line.querySelector('.account-select').value;
                const debit = parseFloat(line.querySelector('.debit-input').value) || 0;
                const credit = parseFloat(line.querySelector('.credit-input').value) || 0;
                
                if (!account) {
                    alert(`Line ${index + 1}: Please select an account`);
                    hasErrors = true;
                    e.preventDefault();
                }
                
                if (debit === 0 && credit === 0) {
                    alert(`Line ${index + 1}: Amount cannot be zero`);
                    hasErrors = true;
                    e.preventDefault();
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
                // Prepare lines data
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