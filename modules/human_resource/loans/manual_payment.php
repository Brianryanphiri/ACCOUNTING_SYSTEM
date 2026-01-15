<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$page_title = "Manual Payment Entry - AccuFlow";

// Get user info for receipt
try {
    $user_stmt = $conn->prepare("SELECT username, email FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_data = $user_stmt->get_result()->fetch_assoc();
    $cashier_name = $user_data['username'] ?? 'Unknown';
} catch (Exception $e) {
    $cashier_name = 'Unknown';
}

// Process payment
$payment_success = false;
$receipt_data = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_payment'])) {
    $loan_id = intval($_POST['loan_id']);
    $payment_date = $_POST['payment_date'];
    $amount = floatval($_POST['amount']);
    $payment_method = $_POST['payment_method'];
    $reference_number = $_POST['reference_number'] ?? '';
    $notes = $_POST['notes'] ?? '';
    
    try {
        $conn->begin_transaction();
        
        // Get loan details for validation
        $loan_stmt = $conn->prepare("
            SELECT el.*, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) as employee_name
            FROM employee_loans el
            JOIN employees e ON el.employee_id = e.id
            WHERE el.id = ? AND el.status = 'Active'
        ");
        $loan_stmt->bind_param("i", $loan_id);
        $loan_stmt->execute();
        $loan = $loan_stmt->get_result()->fetch_assoc();
        
        if (!$loan) {
            throw new Exception("Loan not found or not active");
        }
        
        if ($amount > $loan['balance']) {
            throw new Exception("Payment amount cannot exceed outstanding balance");
        }
        
        if ($amount <= 0) {
            throw new Exception("Payment amount must be greater than zero");
        }
        
        // Insert payment
        $payment_stmt = $conn->prepare("
            INSERT INTO loan_payments 
            (loan_id, payment_date, amount, payment_method, reference_number, notes, recorded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $payment_stmt->bind_param("isdsssi", 
            $loan_id, $payment_date, $amount, $payment_method, $reference_number, $notes, $user_id
        );
        $payment_stmt->execute();
        $payment_id = $conn->insert_id;
        
        // Update loan balance
        $update_stmt = $conn->prepare("
            UPDATE employee_loans 
            SET balance = balance - ? 
            WHERE id = ?
        ");
        $update_stmt->bind_param("di", $amount, $loan_id);
        $update_stmt->execute();
        
        // Check if fully paid
        if (($loan['balance'] - $amount) <= 0) {
            $complete_stmt = $conn->prepare("
                UPDATE employee_loans 
                SET status = 'Paid', 
                    balance = 0,
                    completed_date = CURDATE()
                WHERE id = ?
            ");
            $complete_stmt->bind_param("i", $loan_id);
            $complete_stmt->execute();
        }
        
        $conn->commit();
        
        // Prepare receipt data
        $receipt_data = [
            'payment_id' => $payment_id,
            'receipt_number' => 'RCPT-' . date('Ymd') . '-' . str_pad($payment_id, 6, '0', STR_PAD_LEFT),
            'loan_id' => $loan_id,
            'employee_code' => $loan['employee_code'],
            'employee_name' => $loan['employee_name'],
            'loan_type' => $loan['loan_type'],
            'payment_date' => $payment_date,
            'amount' => $amount,
            'payment_method' => $payment_method,
            'reference_number' => $reference_number,
            'previous_balance' => $loan['balance'],
            'new_balance' => $loan['balance'] - $amount,
            'cashier_name' => $cashier_name,
            'timestamp' => date('Y-m-d H:i:s'),
            'notes' => $notes
        ];
        
        $payment_success = true;
        
    } catch (Exception $e) {
        $conn->rollback();
        $error = $e->getMessage();
    }
}

// Search for loans by employee code/name
$search_results = [];
if (isset($_GET['search'])) {
    $search_term = '%' . $_GET['search'] . '%';
    try {
        $search_stmt = $conn->prepare("
            SELECT 
                el.id as loan_id,
                el.loan_type,
                el.balance,
                el.monthly_installment,
                e.employee_code,
                CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                e.department_id,
                d.department_name
            FROM employee_loans el
            JOIN employees e ON el.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE el.status = 'Active'
            AND (e.employee_code LIKE ? OR e.first_name LIKE ? OR e.last_name LIKE ?)
            ORDER BY el.balance DESC
            LIMIT 10
        ");
        $search_stmt->bind_param("sss", $search_term, $search_term, $search_term);
        $search_stmt->execute();
        $search_results = $search_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Exception $e) {
        // Silent fail on search
    }
}

// Get recent payments for today
try {
    $recent_stmt = $conn->prepare("
        SELECT 
            lp.*,
            el.loan_type,
            e.employee_code,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name
        FROM loan_payments lp
        JOIN employee_loans el ON lp.loan_id = el.id
        JOIN employees e ON el.employee_id = e.id
        WHERE DATE(lp.payment_date) = CURDATE()
        ORDER BY lp.created_at DESC
        LIMIT 5
    ");
    $recent_stmt->execute();
    $today_payments = $recent_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    $today_payments = [];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?></title>
    
    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Animate.css -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap');

        :root {
            --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --success-gradient: linear-gradient(135deg, #10b981 0%, #059669 100%);
            --warning-gradient: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            --danger-gradient: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            --glass-bg: rgba(255, 255, 255, 0.95);
            --glass-border: rgba(255, 255, 255, 0.2);
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            margin: 0;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
        }

        /* Animated Background */
        .animated-bg {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            overflow: hidden;
        }

        .floating-shape {
            position: absolute;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.1);
            animation: float 20s infinite linear;
        }

        .shape-1 { width: 300px; height: 300px; top: -150px; right: -150px; animation-delay: 0s; }
        .shape-2 { width: 200px; height: 200px; bottom: -100px; left: -100px; animation-delay: -5s; background: rgba(102, 126, 234, 0.15); }
        .shape-3 { width: 150px; height: 150px; top: 20%; right: 20%; animation-delay: -10s; background: rgba(118, 75, 162, 0.15); }
        .shape-4 { width: 100px; height: 100px; bottom: 30%; left: 15%; animation-delay: -15s; }

        @keyframes float {
            0% { transform: rotate(0deg) translate(0, 0); }
            100% { transform: rotate(360deg) translate(20px, 20px); }
        }

        /* Glass Effect */
        .glass-card {
            background: var(--glass-bg);
            backdrop-filter: blur(10px);
            border-radius: 24px;
            border: 1px solid var(--glass-border);
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
            position: relative;
            overflow: hidden;
        }

        .glass-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 150px;
            height: 150px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
            border-radius: 0 24px 0 0;
        }

        /* Payment Terminal Effect */
        .payment-terminal {
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.1);
            font-family: 'JetBrains Mono', monospace;
            color: #00ff88;
            position: relative;
            overflow: hidden;
        }

        .terminal-header {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid rgba(0, 255, 136, 0.2);
        }

        .terminal-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 8px;
        }

        .dot-red { background: #ff5f56; }
        .dot-yellow { background: #ffbd2e; }
        .dot-green { background: #27ca3f; }

        .terminal-line {
            margin: 10px 0;
            display: flex;
            align-items: center;
        }

        .terminal-prompt {
            color: #00ff88;
            margin-right: 10px;
            font-weight: bold;
        }

        .terminal-input {
            background: transparent;
            border: none;
            color: #00ff88;
            font-family: 'JetBrains Mono', monospace;
            font-size: 16px;
            flex: 1;
            outline: none;
        }

        /* Currency Display */
        .currency-display {
            font-size: 48px;
            font-weight: 700;
            background: linear-gradient(135deg, #00ff88, #00cc6a);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-shadow: 0 2px 10px rgba(0, 255, 136, 0.3);
            font-family: 'JetBrains Mono', monospace;
        }

        /* Payment Method Cards */
        .payment-method-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px solid transparent;
            position: relative;
            overflow: hidden;
        }

        .payment-method-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--primary-gradient);
            transform: translateY(-100%);
            transition: transform 0.3s ease;
        }

        .payment-method-card:hover::before {
            transform: translateY(0);
        }

        .payment-method-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1);
            border-color: #667eea;
        }

        .payment-method-card.selected {
            border-color: #667eea;
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.2);
        }

        /* Receipt Design */
        .receipt-container {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.15);
            position: relative;
            transform-style: preserve-3d;
            perspective: 1000px;
        }

        .receipt-header {
            text-align: center;
            margin-bottom: 30px;
            position: relative;
        }

        .receipt-header::after {
            content: '';
            position: absolute;
            bottom: -15px;
            left: 10%;
            right: 10%;
            height: 2px;
            background: linear-gradient(90deg, transparent, #667eea, transparent);
        }

        .receipt-line {
            display: flex;
            justify-content: space-between;
            margin: 12px 0;
            padding: 8px 0;
            border-bottom: 1px dashed #e5e7eb;
        }

        .receipt-line.total {
            border-top: 2px solid #667eea;
            border-bottom: none;
            font-weight: 700;
            font-size: 18px;
            margin-top: 20px;
            padding-top: 20px;
        }

        /* Confetti Animation */
        .confetti {
            position: fixed;
            width: 15px;
            height: 15px;
            background: var(--primary-gradient);
            top: -20px;
            animation: confetti-fall 3s linear forwards;
            z-index: 1000;
        }

        @keyframes confetti-fall {
            to {
                transform: translateY(100vh) rotate(720deg);
                opacity: 0;
            }
        }

        /* Animated Button */
        .btn-pulse {
            position: relative;
            overflow: hidden;
        }

        .btn-pulse::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 5px;
            height: 5px;
            background: rgba(255, 255, 255, 0.5);
            opacity: 0;
            border-radius: 100%;
            transform: scale(1, 1) translate(-50%);
            transform-origin: 50% 50%;
        }

        .btn-pulse:focus:not(:active)::after {
            animation: ripple 1s ease-out;
        }

        @keyframes ripple {
            0% {
                transform: scale(0, 0);
                opacity: 0.5;
            }
            100% {
                transform: scale(40, 40);
                opacity: 0;
            }
        }

        /* Scan Animation */
        .scan-line {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, transparent, #00ff88, transparent);
            animation: scan 2s linear infinite;
            box-shadow: 0 0 20px #00ff88;
        }

        @keyframes scan {
            0% { top: 0; }
            100% { top: 100%; }
        }

        /* Glowing Input */
        .glow-input {
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 16px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: white;
        }

        .glow-input:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.2), 0 0 20px rgba(102, 126, 234, 0.3);
            outline: none;
        }

        /* Digital Clock */
        .digital-clock {
            font-family: 'JetBrains Mono', monospace;
            font-size: 14px;
            color: #6b7280;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .clock-segment {
            background: #1f2937;
            color: #00ff88;
            padding: 4px 8px;
            border-radius: 6px;
            font-weight: 500;
        }
    </style>
</head>

<body>
    <!-- Animated Background -->
    <div class="animated-bg">
        <div class="floating-shape shape-1"></div>
        <div class="floating-shape shape-2"></div>
        <div class="floating-shape shape-3"></div>
        <div class="floating-shape shape-4"></div>
    </div>

    <!-- Confetti Container -->
    <div id="confettiContainer"></div>

    <div class="max-w-7xl mx-auto">
        <!-- Header -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between mb-8">
            <div class="mb-6 lg:mb-0">
                <div class="flex items-center gap-4 mb-3">
                    <div class="w-16 h-16 rounded-2xl bg-white/10 backdrop-blur-sm flex items-center justify-center">
                        <i class="fas fa-money-check-alt text-white text-2xl"></i>
                    </div>
                    <div>
                        <h1 class="text-4xl font-bold text-white mb-1">Payment Terminal</h1>
                        <p class="text-white/80">Record loan payments with digital precision</p>
                    </div>
                </div>
                <div class="flex items-center gap-6 mt-4">
                    <div class="digital-clock">
                        <i class="fas fa-clock"></i>
                        <span class="clock-segment" id="currentDate"><?= date('Y-m-d') ?></span>
                        <span class="clock-segment" id="currentTime"><?= date('H:i:s') ?></span>
                    </div>
                    <div class="text-white/80">
                        <i class="fas fa-user-circle mr-2"></i>
                        Cashier: <span class="font-medium"><?= htmlspecialchars($cashier_name) ?></span>
                    </div>
                </div>
            </div>
            
            <div class="flex gap-4">
                <a href="loan_management.php" 
                   class="px-6 py-3 bg-white/10 hover:bg-white/20 text-white rounded-xl transition-all duration-300 flex items-center backdrop-blur-sm">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Dashboard
                </a>
                <div class="px-6 py-3 bg-white/20 backdrop-blur-sm rounded-xl text-white">
                    <div class="text-sm opacity-80">Terminal ID</div>
                    <div class="font-mono font-bold">TP-<?= str_pad($user_id, 4, '0', STR_PAD_LEFT) ?></div>
                </div>
            </div>
        </div>

        <!-- Success Message -->
        <?php if ($payment_success && $receipt_data): ?>
            <div class="mb-8 animate__animated animate__fadeInDown">
                <div class="glass-card p-6 border-l-4 border-green-500">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center">
                                <i class="fas fa-check-circle text-green-600 text-xl"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-gray-800">Payment Processed Successfully!</h3>
                                <p class="text-gray-600">Receipt #<?= $receipt_data['receipt_number'] ?> has been generated</p>
                            </div>
                        </div>
                        <button onclick="printReceipt()" 
                                class="px-6 py-2 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all">
                            <i class="fas fa-print mr-2"></i> Print Receipt
                        </button>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Error Message -->
        <?php if (isset($error)): ?>
            <div class="mb-8 animate__animated animate__shakeX">
                <div class="glass-card p-6 border-l-4 border-red-500">
                    <div class="flex items-center">
                        <div class="w-12 h-12 rounded-full bg-red-100 flex items-center justify-center mr-4">
                            <i class="fas fa-exclamation-circle text-red-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-gray-800">Payment Failed</h3>
                            <p class="text-gray-600"><?= htmlspecialchars($error) ?></p>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Main Content Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Left Column: Loan Search & Selection -->
            <div class="lg:col-span-2 space-y-8">
                <!-- Payment Terminal Interface -->
                <div class="payment-terminal animate__animated animate__fadeInLeft">
                    <div class="terminal-header">
                        <div class="terminal-dot dot-red"></div>
                        <div class="terminal-dot dot-yellow"></div>
                        <div class="terminal-dot dot-green"></div>
                        <div class="ml-4 text-lg font-bold">PAYMENT TERMINAL v2.0</div>
                    </div>

                    <div class="terminal-line">
                        <span class="terminal-prompt">$></span>
                        <span class="text-white">search_loan --employee="</span>
                        <form method="GET" class="flex-1" onsubmit="searchLoans(event)">
                            <input type="text" name="search" 
                                   value="<?= htmlspecialchars($_GET['search'] ?? '') ?>"
                                   placeholder="Enter employee code or name"
                                   class="terminal-input"
                                   id="searchInput">
                        </form>
                        <span class="text-white">"</span>
                    </div>

                    <div class="terminal-line">
                        <span class="terminal-prompt">$></span>
                        <span class="text-white">loading_active_loans...</span>
                    </div>

                    <?php if (!empty($search_results)): ?>
                        <div class="mt-6">
                            <div class="text-green-400 mb-4">// Found <?= count($search_results) ?> active loans</div>
                            <div class="space-y-3">
                                <?php foreach ($search_results as $loan): ?>
                                    <div class="p-4 bg-gray-900/50 rounded-lg border border-gray-700 hover:border-green-500 transition-colors cursor-pointer"
                                         onclick="selectLoan(<?= $loan['loan_id'] ?>, '<?= htmlspecialchars($loan['employee_name']) ?>', <?= $loan['balance'] ?>)">
                                        <div class="flex justify-between items-center">
                                            <div>
                                                <div class="text-white font-bold"><?= htmlspecialchars($loan['employee_name']) ?></div>
                                                <div class="text-gray-400 text-sm">ID: <?= htmlspecialchars($loan['employee_code']) ?> | Dept: <?= htmlspecialchars($loan['department_name'] ?? 'N/A') ?></div>
                                            </div>
                                            <div class="text-right">
                                                <div class="text-green-400 font-bold">MWK <?= number_format($loan['balance'], 2) ?></div>
                                                <div class="text-gray-400 text-sm"><?= htmlspecialchars($loan['loan_type']) ?> Loan</div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php elseif (isset($_GET['search'])): ?>
                        <div class="mt-6">
                            <div class="text-yellow-400">// No active loans found for "<?= htmlspecialchars($_GET['search']) ?>"</div>
                            <div class="text-gray-400 text-sm mt-2">Try searching by employee code or full name</div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Payment Amount Input -->
                <div class="glass-card p-8">
                    <div class="flex items-center justify-between mb-8">
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800 mb-2">Payment Amount</h2>
                            <p class="text-gray-600">Enter payment details for selected loan</p>
                        </div>
                        <div class="currency-display" id="amountDisplay">MWK 0.00</div>
                    </div>

                    <div class="mb-8">
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-gray-700 font-medium">Quick Amounts</span>
                            <span class="text-sm text-gray-500" id="selectedLoanInfo"></span>
                        </div>
                        <div class="grid grid-cols-4 gap-4">
                            <button onclick="setAmount(10000)" 
                                    class="px-4 py-3 bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-xl font-medium transition-colors">
                                MWK 10,000
                            </button>
                            <button onclick="setAmount(25000)" 
                                    class="px-4 py-3 bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-xl font-medium transition-colors">
                                MWK 25,000
                            </button>
                            <button onclick="setAmount(50000)" 
                                    class="px-4 py-3 bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-xl font-medium transition-colors">
                                MWK 50,000
                            </button>
                            <button onclick="setAmount(100000)" 
                                    class="px-4 py-3 bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-xl font-medium transition-colors">
                                MWK 100,000
                            </button>
                        </div>
                    </div>

                    <!-- Amount Input -->
                    <div class="mb-8">
                        <label class="block text-gray-700 font-medium mb-3">Custom Amount (MWK)</label>
                        <div class="relative">
                            <div class="absolute left-4 top-1/2 transform -translate-y-1/2 text-gray-400">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                            <input type="number" 
                                   id="paymentAmount" 
                                   name="amount"
                                   min="0.01"
                                   step="0.01"
                                   oninput="updateAmountDisplay(this.value)"
                                   class="glow-input w-full pl-12 text-2xl font-bold"
                                   placeholder="0.00">
                            <div class="absolute right-4 top-1/2 transform -translate-y-1/2 text-gray-500">
                                MWK
                            </div>
                        </div>
                        <div class="mt-2 text-sm text-gray-500" id="balanceInfo">
                            Enter payment amount between MWK 0.01 and MWK 0.00
                        </div>
                    </div>
                </div>

                <!-- Payment Method Selection -->
                <div class="glass-card p-8">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6">Payment Method</h2>
                    <div class="grid grid-cols-2 md:grid-cols-3 gap-4" id="paymentMethods">
                        <div class="payment-method-card" onclick="selectPaymentMethod('Cash')">
                            <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center mx-auto mb-3">
                                <i class="fas fa-money-bill-wave text-green-600 text-xl"></i>
                            </div>
                            <div class="font-medium text-gray-800">Cash</div>
                            <div class="text-sm text-gray-500 mt-1">Physical cash payment</div>
                        </div>
                        
                        <div class="payment-method-card" onclick="selectPaymentMethod('Bank Transfer')">
                            <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center mx-auto mb-3">
                                <i class="fas fa-university text-blue-600 text-xl"></i>
                            </div>
                            <div class="font-medium text-gray-800">Bank Transfer</div>
                            <div class="text-sm text-gray-500 mt-1">Direct bank transfer</div>
                        </div>
                        
                        <div class="payment-method-card" onclick="selectPaymentMethod('Mobile Money')">
                            <div class="w-12 h-12 rounded-full bg-purple-100 flex items-center justify-center mx-auto mb-3">
                                <i class="fas fa-mobile-alt text-purple-600 text-xl"></i>
                            </div>
                            <div class="font-medium text-gray-800">Mobile Money</div>
                            <div class="text-sm text-gray-500 mt-1">Airtel/TNM mobile money</div>
                        </div>
                        
                        <div class="payment-method-card" onclick="selectPaymentMethod('Check')">
                            <div class="w-12 h-12 rounded-full bg-yellow-100 flex items-center justify-center mx-auto mb-3">
                                <i class="fas fa-file-invoice-dollar text-yellow-600 text-xl"></i>
                            </div>
                            <div class="font-medium text-gray-800">Check</div>
                            <div class="text-sm text-gray-500 mt-1">Bank check payment</div>
                        </div>
                        
                        <div class="payment-method-card" onclick="selectPaymentMethod('Payroll Deduction')">
                            <div class="w-12 h-12 rounded-full bg-indigo-100 flex items-center justify-center mx-auto mb-3">
                                <i class="fas fa-users text-indigo-600 text-xl"></i>
                            </div>
                            <div class="font-medium text-gray-800">Payroll</div>
                            <div class="text-sm text-gray-500 mt-1">Salary deduction</div>
                        </div>
                        
                        <div class="payment-method-card" onclick="selectPaymentMethod('Other')">
                            <div class="w-12 h-12 rounded-full bg-gray-100 flex items-center justify-center mx-auto mb-3">
                                <i class="fas fa-ellipsis-h text-gray-600 text-xl"></i>
                            </div>
                            <div class="font-medium text-gray-800">Other</div>
                            <div class="text-sm text-gray-500 mt-1">Other payment method</div>
                        </div>
                    </div>
                    
                    <input type="hidden" id="selectedPaymentMethod" name="payment_method" value="">
                </div>
            </div>

            <!-- Right Column: Payment Details & Actions -->
            <div class="space-y-8">
                <!-- Payment Details Form -->
                <div class="glass-card p-8">
                    <div class="relative mb-6">
                        <div class="scan-line"></div>
                        <h2 class="text-2xl font-bold text-gray-800 mb-2">Payment Details</h2>
                        <p class="text-gray-600">Complete payment information</p>
                    </div>

                    <form id="paymentForm" method="POST" onsubmit="return validatePayment()">
                        <input type="hidden" id="selectedLoanId" name="loan_id" value="">
                        
                        <div class="space-y-6">
                            <div>
                                <label class="block text-gray-700 font-medium mb-2">Payment Date</label>
                                <input type="date" 
                                       name="payment_date" 
                                       value="<?= date('Y-m-d') ?>"
                                       class="glow-input w-full">
                            </div>
                            
                            <div>
                                <label class="block text-gray-700 font-medium mb-2">Reference Number</label>
                                <div class="relative">
                                    <div class="absolute left-4 top-1/2 transform -translate-y-1/2 text-gray-400">
                                        <i class="fas fa-hashtag"></i>
                                    </div>
                                    <input type="text" 
                                           name="reference_number"
                                           class="glow-input w-full pl-12"
                                           placeholder="TRX-123456">
                                </div>
                                <div class="text-xs text-gray-500 mt-2">
                                    Transaction ID, receipt number, or other reference
                                </div>
                            </div>
                            
                            <div>
                                <label class="block text-gray-700 font-medium mb-2">Notes (Optional)</label>
                                <textarea name="notes" 
                                          rows="3"
                                          class="glow-input w-full"
                                          placeholder="Additional payment details or comments"></textarea>
                            </div>
                            
                            <div class="pt-6 border-t">
                                <div class="receipt-line">
                                    <span class="text-gray-600">Selected Loan:</span>
                                    <span class="font-medium" id="receiptLoanInfo">-</span>
                                </div>
                                <div class="receipt-line">
                                    <span class="text-gray-600">Payment Method:</span>
                                    <span class="font-medium" id="receiptMethodInfo">-</span>
                                </div>
                                <div class="receipt-line">
                                    <span class="text-gray-600">Amount:</span>
                                    <span class="font-bold text-blue-600" id="receiptAmountInfo">MWK 0.00</span>
                                </div>
                                <div class="receipt-line total">
                                    <span>Total to Process:</span>
                                    <span class="text-green-600" id="receiptTotalInfo">MWK 0.00</span>
                                </div>
                            </div>
                            
                            <button type="submit" 
                                    name="process_payment"
                                    class="btn-pulse w-full py-4 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl font-bold text-lg hover:opacity-90 transition-all transform hover:-translate-y-1">
                                <i class="fas fa-lock mr-2"></i> PROCESS PAYMENT
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Today's Payments -->
                <div class="glass-card p-8">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6">
                        <i class="fas fa-history mr-2"></i>Today's Payments
                    </h2>
                    
                    <div class="space-y-4">
                        <?php if (empty($today_payments)): ?>
                            <div class="text-center py-8 text-gray-500">
                                <i class="fas fa-receipt text-3xl mb-3 block opacity-30"></i>
                                <p>No payments recorded today</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($today_payments as $payment): ?>
                                <div class="p-4 bg-gray-50 rounded-xl hover:bg-gray-100 transition-colors">
                                    <div class="flex justify-between items-start mb-2">
                                        <div>
                                            <div class="font-medium text-gray-800">
                                                <?= htmlspecialchars($payment['employee_name']) ?>
                                            </div>
                                            <div class="text-sm text-gray-500">
                                                <?= date('H:i', strtotime($payment['created_at'])) ?>
                                            </div>
                                        </div>
                                        <span class="font-bold text-green-600">
                                            MWK <?= number_format($payment['amount'], 2) ?>
                                        </span>
                                    </div>
                                    <div class="flex justify-between items-center text-sm">
                                        <span class="px-2 py-1 bg-blue-100 text-blue-700 rounded text-xs">
                                            <?= htmlspecialchars($payment['payment_method']) ?>
                                        </span>
                                        <span class="text-gray-500">
                                            <?= htmlspecialchars($payment['reference_number'] ?? 'No Ref') ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <div class="text-center pt-4 border-t">
                                <a href="loan_management.php" 
                                   class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                                    <i class="fas fa-external-link-alt mr-1"></i> View All Payments
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Stats -->
                <div class="glass-card p-8 bg-gradient-to-br from-blue-500 to-purple-600 text-white">
                    <h2 class="text-xl font-bold mb-6">Terminal Stats</h2>
                    <div class="space-y-4">
                        <div class="flex justify-between items-center">
                            <span>Payments Today</span>
                            <span class="font-bold text-2xl"><?= count($today_payments) ?></span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span>Total Today</span>
                            <span class="font-bold text-2xl">
                                <?php
                                $today_total = array_sum(array_column($today_payments, 'amount'));
                                echo 'MWK ' . number_format($today_total, 2);
                                ?>
                            </span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span>Average Payment</span>
                            <span class="font-bold">
                                <?php
                                $avg = count($today_payments) > 0 ? $today_total / count($today_payments) : 0;
                                echo 'MWK ' . number_format($avg, 2);
                                ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Receipt Modal -->
        <?php if ($payment_success && $receipt_data): ?>
            <div id="receiptModal" class="modal-overlay" style="display: flex;">
                <div class="modal-content max-w-2xl">
                    <div class="receipt-container animate__animated animate__zoomIn">
                        <div class="receipt-header">
                            <div class="w-20 h-20 rounded-full bg-gradient-to-br from-green-400 to-blue-500 flex items-center justify-center mx-auto mb-4">
                                <i class="fas fa-check text-white text-3xl"></i>
                            </div>
                            <h2 class="text-3xl font-bold text-gray-800 mb-2">PAYMENT RECEIPT</h2>
                            <div class="text-gray-500 mb-1"><?= $receipt_data['receipt_number'] ?></div>
                            <div class="text-sm text-gray-500">Issued: <?= $receipt_data['timestamp'] ?></div>
                        </div>
                        
                        <div class="my-8">
                            <div class="receipt-line">
                                <span>Employee:</span>
                                <span class="font-bold"><?= htmlspecialchars($receipt_data['employee_name']) ?></span>
                            </div>
                            <div class="receipt-line">
                                <span>Employee Code:</span>
                                <span><?= htmlspecialchars($receipt_data['employee_code']) ?></span>
                            </div>
                            <div class="receipt-line">
                                <span>Loan Type:</span>
                                <span><?= htmlspecialchars($receipt_data['loan_type']) ?></span>
                            </div>
                            <div class="receipt-line">
                                <span>Payment Date:</span>
                                <span><?= $receipt_data['payment_date'] ?></span>
                            </div>
                            <div class="receipt-line">
                                <span>Payment Method:</span>
                                <span><?= htmlspecialchars($receipt_data['payment_method']) ?></span>
                            </div>
                            <?php if ($receipt_data['reference_number']): ?>
                            <div class="receipt-line">
                                <span>Reference No:</span>
                                <span class="font-mono"><?= htmlspecialchars($receipt_data['reference_number']) ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="receipt-line">
                                <span>Previous Balance:</span>
                                <span class="text-red-600">MWK <?= number_format($receipt_data['previous_balance'], 2) ?></span>
                            </div>
                            <div class="receipt-line">
                                <span>Amount Paid:</span>
                                <span class="text-green-600 font-bold">MWK <?= number_format($receipt_data['amount'], 2) ?></span>
                            </div>
                            <div class="receipt-line">
                                <span>New Balance:</span>
                                <span class="text-blue-600 font-bold">MWK <?= number_format($receipt_data['new_balance'], 2) ?></span>
                            </div>
                            <?php if ($receipt_data['notes']): ?>
                            <div class="receipt-line">
                                <span>Notes:</span>
                                <span class="text-gray-600"><?= nl2br(htmlspecialchars($receipt_data['notes'])) ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="receipt-line total">
                                <span>Receipt Total:</span>
                                <span class="text-green-600">MWK <?= number_format($receipt_data['amount'], 2) ?></span>
                            </div>
                        </div>
                        
                        <div class="text-center mt-10 pt-8 border-t">
                            <div class="text-gray-500 mb-4">
                                Processed by: <span class="font-medium"><?= htmlspecialchars($receipt_data['cashier_name']) ?></span>
                            </div>
                            <div class="text-sm text-gray-400">
                                <i class="fas fa-shield-alt mr-1"></i>
                                This is an official electronic receipt
                            </div>
                        </div>
                    </div>
                    
                    <div class="flex justify-center gap-4 mt-8">
                        <button onclick="closeReceiptModal()"
                                class="px-6 py-3 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                            Close
                        </button>
                        <button onclick="printReceipt()"
                                class="px-6 py-3 bg-gradient-to-r from-blue-500 to-purple-600 text-white rounded-lg hover:opacity-90 transition-all">
                            <i class="fas fa-print mr-2"></i> Print Receipt
                        </button>
                        <button onclick="emailReceipt()"
                                class="px-6 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all">
                            <i class="fas fa-envelope mr-2"></i> Email Receipt
                        </button>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Current loan selection
        let selectedLoanId = null;
        let selectedLoanBalance = 0;
        let selectedLoanName = '';
        let selectedPaymentMethod = '';

        // Update clock
        function updateClock() {
            const now = new Date();
            document.getElementById('currentTime').textContent = 
                now.getHours().toString().padStart(2, '0') + ':' +
                now.getMinutes().toString().padStart(2, '0') + ':' +
                now.getSeconds().toString().padStart(2, '0');
        }
        setInterval(updateClock, 1000);

        // Search function
        function searchLoans(event) {
            const searchInput = document.getElementById('searchInput');
            if (!searchInput.value.trim()) {
                event.preventDefault();
                return false;
            }
            return true;
        }

        // Select loan
        function selectLoan(loanId, employeeName, balance) {
            selectedLoanId = loanId;
            selectedLoanName = employeeName;
            selectedLoanBalance = balance;
            
            // Update form
            document.getElementById('selectedLoanId').value = loanId;
            document.getElementById('selectedLoanInfo').textContent = `${employeeName} • Balance: MWK ${balance.toLocaleString()}`;
            document.getElementById('receiptLoanInfo').textContent = `${employeeName} (Loan #${loanId})`;
            
            // Update balance info
            document.getElementById('balanceInfo').textContent = 
                `Enter payment amount between MWK 0.01 and MWK ${balance.toLocaleString()}`;
            
            // Set max amount
            const amountInput = document.getElementById('paymentAmount');
            amountInput.max = balance;
            
            // Animate selection
            const event = new CustomEvent('loanSelected', { detail: { loanId, employeeName, balance } });
            document.dispatchEvent(event);
            
            // Show notification
            showNotification(`Selected: ${employeeName}`, 'success');
        }

        // Select payment method
        function selectPaymentMethod(method) {
            selectedPaymentMethod = method;
            document.getElementById('selectedPaymentMethod').value = method;
            document.getElementById('receiptMethodInfo').textContent = method;
            
            // Update UI
            document.querySelectorAll('.payment-method-card').forEach(card => {
                card.classList.remove('selected');
                if (card.querySelector('.font-medium').textContent === method) {
                    card.classList.add('selected');
                }
            });
            
            // Animate
            document.querySelectorAll('.payment-method-card.selected').forEach(card => {
                card.style.transform = 'translateY(-5px)';
                setTimeout(() => {
                    card.style.transform = '';
                }, 300);
            });
            
            updateReceiptSummary();
        }

        // Set payment amount
        function setAmount(amount) {
            if (!selectedLoanId) {
                showNotification('Please select a loan first', 'error');
                return;
            }
            
            if (amount > selectedLoanBalance) {
                showNotification(`Amount exceeds balance of MWK ${selectedLoanBalance.toLocaleString()}`, 'error');
                return;
            }
            
            document.getElementById('paymentAmount').value = amount;
            updateAmountDisplay(amount);
            
            // Animate button
            event.target.style.transform = 'scale(0.95)';
            setTimeout(() => {
                event.target.style.transform = '';
            }, 200);
        }

        // Update amount display
        function updateAmountDisplay(value) {
            const amount = parseFloat(value) || 0;
            document.getElementById('amountDisplay').textContent = `MWK ${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            document.getElementById('receiptAmountInfo').textContent = `MWK ${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            updateReceiptSummary();
        }

        // Update receipt summary
        function updateReceiptSummary() {
            const amount = parseFloat(document.getElementById('paymentAmount').value) || 0;
            document.getElementById('receiptTotalInfo').textContent = `MWK ${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        }

        // Validate payment
        function validatePayment() {
            if (!selectedLoanId) {
                showNotification('Please select a loan', 'error');
                return false;
            }
            
            const amount = parseFloat(document.getElementById('paymentAmount').value) || 0;
            if (amount <= 0) {
                showNotification('Please enter a valid payment amount', 'error');
                return false;
            }
            
            if (amount > selectedLoanBalance) {
                showNotification(`Payment amount cannot exceed balance of MWK ${selectedLoanBalance.toLocaleString()}`, 'error');
                return false;
            }
            
            if (!selectedPaymentMethod) {
                showNotification('Please select a payment method', 'error');
                return false;
            }
            
            // Create confetti
            createConfetti();
            
            return true;
        }

        // Show notification
        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium animate__animated animate__fadeInRight ${type === 'success' ? 'bg-green-500' : 'bg-red-500'}`;
            notification.textContent = message;
            notification.style.zIndex = '9999';
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.classList.add('animate__fadeOutRight');
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        // Create confetti
        function createConfetti() {
            const container = document.getElementById('confettiContainer');
            for (let i = 0; i < 50; i++) {
                const confetti = document.createElement('div');
                confetti.className = 'confetti';
                confetti.style.left = Math.random() * 100 + 'vw';
                confetti.style.width = Math.random() * 10 + 5 + 'px';
                confetti.style.height = confetti.style.width;
                confetti.style.background = getRandomGradient();
                confetti.style.animationDelay = Math.random() * 2 + 's';
                container.appendChild(confetti);
                
                setTimeout(() => confetti.remove(), 3000);
            }
        }

        function getRandomGradient() {
            const gradients = [
                'linear-gradient(135deg, #667eea 0%, #764ba2 100%)',
                'linear-gradient(135deg, #10b981 0%, #059669 100%)',
                'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)',
                'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)',
                'linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)'
            ];
            return gradients[Math.floor(Math.random() * gradients.length)];
        }

        // Receipt functions
        function closeReceiptModal() {
            document.getElementById('receiptModal').style.display = 'none';
            window.location.href = 'manual_payment.php';
        }

        function printReceipt() {
            window.print();
        }

        function emailReceipt() {
            alert('Email receipt functionality would be implemented here. In production, this would send the receipt via email.');
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Focus search input
            document.getElementById('searchInput').focus();
            
            // Update receipt summary on input
            document.getElementById('paymentAmount').addEventListener('input', function() {
                updateAmountDisplay(this.value);
            });
            
            // Add keyboard shortcuts
            document.addEventListener('keydown', function(e) {
                // Ctrl + Enter to process payment
                if (e.ctrlKey && e.key === 'Enter') {
                    document.querySelector('button[name="process_payment"]').click();
                }
                
                // Escape to clear selection
                if (e.key === 'Escape') {
                    selectedLoanId = null;
                    document.getElementById('selectedLoanId').value = '';
                    document.getElementById('selectedLoanInfo').textContent = '';
                    document.getElementById('receiptLoanInfo').textContent = '-';
                    showNotification('Selection cleared', 'info');
                }
            });
            
            // Add loan selected event listener
            document.addEventListener('loanSelected', function(e) {
                const detail = e.detail;
                console.log(`Loan selected: ${detail.employeeName} (Balance: MWK ${detail.balance})`);
            });
        });

        // Modal overlay click handler
        window.onclick = function(event) {
            const receiptModal = document.getElementById('receiptModal');
            if (event.target === receiptModal) {
                closeReceiptModal();
            }
        };
    </script>
</body>

</html>