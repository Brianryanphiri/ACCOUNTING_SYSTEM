<?php
// record_transfer.php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];

// Get user info
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_result = $stmt->get_result();
$user = $user_result->fetch_assoc();

// Get bank accounts for transfer (filter by user_id)
$stmt = $conn->prepare("SELECT id, account_name, account_number, balance, currency FROM bank_accounts WHERE user_id = ? AND status = 'Active' ORDER BY account_name");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$accounts_result = $stmt->get_result();

$page_title = "Record Bank Transfer - AccuFlow";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Process form submission
    $from_account_id = intval($_POST['from_account_id']);
    $to_account_id = intval($_POST['to_account_id']);
    $transaction_date = $_POST['transaction_date'];
    $description = trim($_POST['description']);
    $amount = floatval($_POST['amount']);
    $reference = isset($_POST['reference']) ? trim($_POST['reference']) : '';
    $transfer_fee = isset($_POST['transfer_fee']) ? floatval($_POST['transfer_fee']) : 0;
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    $status = $_POST['status'];
    $from_account_name = isset($_POST['from_account_name']) ? trim($_POST['from_account_name']) : '';
    $to_account_name = isset($_POST['to_account_name']) ? trim($_POST['to_account_name']) : '';

    // Validate required fields
    $errors = [];
    if (empty($from_account_id)) {
        $errors[] = "Please select a source account";
    }
    if (empty($to_account_id)) {
        $errors[] = "Please select a destination account";
    }
    if ($from_account_id == $to_account_id) {
        $errors[] = "Source and destination accounts cannot be the same";
    }
    if (empty($transaction_date)) {
        $errors[] = "Transaction date is required";
    }
    if (empty($description)) {
        $errors[] = "Description is required";
    }
    if (empty($amount) || $amount <= 0) {
        $errors[] = "Please enter a valid transfer amount";
    }
    if ($transfer_fee < 0) {
        $errors[] = "Transfer fee cannot be negative";
    }

    // Validate source account belongs to user and has sufficient balance
    if ($from_account_id) {
        $check_account = $conn->prepare("SELECT id, balance, currency FROM bank_accounts WHERE id = ? AND user_id = ?");
        $check_account->bind_param("ii", $from_account_id, $user_id);
        $check_account->execute();
        $account_check_result = $check_account->get_result();
        if ($account_check_result->num_rows == 0) {
            $errors[] = "Invalid source account selected";
        } else {
            $source_account_data = $account_check_result->fetch_assoc();
            $source_currency = $source_account_data['currency'];
            $total_debit = $amount + $transfer_fee;
            
            if ($total_debit > $source_account_data['balance']) {
                $errors[] = "Insufficient balance in source account. Available: " . $source_currency . " " . number_format($source_account_data['balance'], 2);
            }
        }
    }

    // Validate destination account belongs to user
    if ($to_account_id) {
        $check_account = $conn->prepare("SELECT id, currency FROM bank_accounts WHERE id = ? AND user_id = ?");
        $check_account->bind_param("ii", $to_account_id, $user_id);
        $check_account->execute();
        $account_check_result = $check_account->get_result();
        if ($account_check_result->num_rows == 0) {
            $errors[] = "Invalid destination account selected";
        } else {
            $dest_account_data = $account_check_result->fetch_assoc();
            $dest_currency = $dest_account_data['currency'];
            
            // Check if currencies match (for same currency transfers only)
            if ($source_currency !== $dest_currency) {
                $errors[] = "Currency mismatch. Source account uses " . $source_currency . " while destination uses " . $dest_currency . ". Please use same currency accounts or implement currency conversion.";
            }
        }
    }

    if (empty($errors)) {
        // Start transaction
        $conn->begin_transaction();

        try {
            // Generate transaction reference if not provided
            if (empty($reference)) {
                $reference = "TRF-" . date('Ymd') . "-" . str_pad(rand(1000, 9999), 4, '0', STR_PAD_LEFT);
            }

            // Create withdrawal from source account with user_id
            $withdrawal_desc = "Transfer to " . $to_account_name . ": " . $description;
            $stmt = $conn->prepare("INSERT INTO bank_transactions (user_id, bank_account_id, transaction_date, description, reference, amount, transaction_type, status, category, payee_payer, created_at) VALUES (?, ?, ?, ?, ?, ?, 'Withdrawal', ?, 'Transfer', ?, NOW())");
            $stmt->bind_param("iisssdsss", $user_id, $from_account_id, $transaction_date, $withdrawal_desc, $reference, $amount, $status, $to_account_name);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to record withdrawal: " . $conn->error);
            }

            // Update source account balance (with user_id filter)
            $update_stmt = $conn->prepare("UPDATE bank_accounts SET balance = balance - ? WHERE id = ? AND user_id = ?");
            $update_stmt->bind_param("dii", $amount, $from_account_id, $user_id);
            
            if (!$update_stmt->execute()) {
                throw new Exception("Failed to update source account balance: " . $conn->error);
            }

            // Create deposit to destination account with user_id
            $deposit_desc = "Transfer from " . $from_account_name . ": " . $description;
            $stmt = $conn->prepare("INSERT INTO bank_transactions (user_id, bank_account_id, transaction_date, description, reference, amount, transaction_type, status, category, payee_payer, created_at) VALUES (?, ?, ?, ?, ?, ?, 'Deposit', ?, 'Transfer', ?, NOW())");
            $stmt->bind_param("iisssdsss", $user_id, $to_account_id, $transaction_date, $deposit_desc, $reference, $amount, $status, $from_account_name);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to record deposit: " . $conn->error);
            }

            // Update destination account balance (with user_id filter)
            $update_stmt = $conn->prepare("UPDATE bank_accounts SET balance = balance + ? WHERE id = ? AND user_id = ?");
            $update_stmt->bind_param("dii", $amount, $to_account_id, $user_id);
            
            if (!$update_stmt->execute()) {
                throw new Exception("Failed to update destination account balance: " . $conn->error);
            }

            // Record transfer fee if any
            if ($transfer_fee > 0) {
                $fee_desc = "Transfer fee for " . $reference . ": " . $description;
                $stmt = $conn->prepare("INSERT INTO bank_transactions (user_id, bank_account_id, transaction_date, description, reference, amount, transaction_type, status, category, created_at) VALUES (?, ?, ?, ?, ?, ?, 'Fee', ?, 'Bank Charges', NOW())");
                $stmt->bind_param("iisssdss", $user_id, $from_account_id, $transaction_date, $fee_desc, $reference, $transfer_fee, $status);
                
                if (!$stmt->execute()) {
                    throw new Exception("Failed to record transfer fee: " . $conn->error);
                }

                // Deduct transfer fee from source account (with user_id filter)
                $update_stmt = $conn->prepare("UPDATE bank_accounts SET balance = balance - ? WHERE id = ? AND user_id = ?");
                $update_stmt->bind_param("dii", $transfer_fee, $from_account_id, $user_id);
                
                if (!$update_stmt->execute()) {
                    throw new Exception("Failed to deduct transfer fee: " . $conn->error);
                }
            }

            $conn->commit();
            $_SESSION['success'] = "Transfer of " . $source_currency . " " . number_format($amount, 2) . " recorded successfully!";
            if ($transfer_fee > 0) {
                $_SESSION['success'] .= " Transfer fee of " . $source_currency . " " . number_format($transfer_fee, 2) . " applied.";
            }

            // Store animation data in session for showing after redirect
            $_SESSION['transfer_animation'] = [
                'amount' => $amount,
                'from_account' => $from_account_name,
                'to_account' => $to_account_name,
                'currency' => $source_currency,
                'fee' => $transfer_fee
            ];

            // Redirect based on button clicked
            if (isset($_POST['save_and_new'])) {
                header("Location: record_transfer.php?animation=true");
                exit;
            } else {
                header("Location: banking.php?transfer_success=true");
                exit;
            }

        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    } else {
        $error = implode("<br>", $errors);
    }
}

require_once __DIR__ . '/../../includes/header.php';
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
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Transfer-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M30 30 L90 30 L90 90 L30 90 Z' fill='none' stroke='%233b82f6' stroke-width='1.5'/%3E%3Cpath d='M60 10 L110 60 L60 110 L10 60 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Cpath d='M20 20 L100 100 M20 100 L100 20' stroke='%23667eea' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Transfer Icons */
        .floating-icons {
            position: fixed;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.15;
            color: #3b82f6;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        /* Main container */
        .main-container {
            margin-left: 16rem;
            width: calc(100% - 16rem);
            min-height: 100vh;
            padding: 0;
            position: relative;
            z-index: 1;
        }

        .content-wrapper {
            padding: 1.5rem 2rem;
            position: relative;
            z-index: 10;
        }

        /* Card styling */
        .card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
            position: relative;
            z-index: 10;
        }

        .card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .input-container {
            position: relative;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            transition: all 0.3s ease;
            background: white;
        }

        .input-container:focus-within {
            border-color: #3b82f6;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.15);
            transform: translateY(-2px);
        }

        .input-container label {
            position: absolute;
            top: -10px;
            left: 12px;
            background: white;
            padding: 0 8px;
            font-size: 13px;
            font-weight: 600;
            color: #3b82f6;
            z-index: 10;
        }

        .input-container input,
        .input-container select,
        .input-container textarea {
            border: none;
            outline: none;
            width: 100%;
            background: transparent;
            font-size: 15px;
            color: #1f2937;
        }

        .alert {
            padding: 1rem 1.5rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            animation: slideIn 0.3s ease;
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: #047857;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: #dc2626;
        }

        .alert-warning {
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.3);
            color: #d97706;
        }

        .alert-info {
            background: rgba(59, 130, 246, 0.1);
            border: 1px solid rgba(59, 130, 246, 0.3);
            color: #1d4ed8;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes float {
            0% {
                transform: translateY(0px) rotate(0deg) scale(1);
            }
            25% {
                transform: translateY(-25px) rotate(90deg) scale(1.05);
            }
            50% {
                transform: translateY(0px) rotate(180deg) scale(1);
            }
            75% {
                transform: translateY(25px) rotate(270deg) scale(1.05);
            }
            100% {
                transform: translateY(0px) rotate(360deg) scale(1);
            }
        }

        .section-icon {
            width: 55px;
            height: 55px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-right: 15px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        .amount-display {
            font-size: 2.5rem;
            font-weight: bold;
            color: #3b82f6;
            text-align: center;
            margin: 1rem 0;
        }

        .currency-input {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .currency-symbol {
            font-weight: bold;
            color: #3b82f6;
            font-size: 1.2rem;
        }

        .btn {
            transition: all 0.3s ease;
            position: relative;
            z-index: 20;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
        }

        .info-box {
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
            border: 1px solid #bfdbfe;
            border-radius: 16px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        /* Transfer Animation Styles */
        .transfer-animation-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 9999;
            animation: fadeIn 0.5s ease;
        }

        .transfer-animation-container {
            background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            border-radius: 20px;
            padding: 3rem;
            max-width: 600px;
            width: 90%;
            text-align: center;
            color: white;
            position: relative;
            overflow: hidden;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
            animation: scaleIn 0.5s ease;
        }

        .transfer-animation-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url("data:image/svg+xml,%3Csvg width='100' height='100' viewBox='0 0 100 100' xmlns='http://www.w3.org/2000/svg' opacity='0.1'%3E%3Cpath d='M30 30 L70 30 L70 70 L30 70 Z' fill='none' stroke='white' stroke-width='2'/%3E%3Cpath d='M20 20 L80 80 M20 80 L80 20' stroke='white' stroke-width='2'/%3E%3Ccircle cx='50' cy='50' r='20' fill='none' stroke='white' stroke-width='2'/%3E%3C/svg%3E");
            background-size: 100px;
            z-index: 0;
        }

        .success-check {
            font-size: 3rem;
            color: #10b981;
            margin-bottom: 1.5rem;
            animation: checkMark 0.5s ease;
            position: relative;
            z-index: 1;
        }

        .money-icon {
            font-size: 4rem;
            color: #fbbf24;
            margin-bottom: 1.5rem;
            animation: bounce 2s infinite;
            filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.3));
            position: relative;
            z-index: 1;
        }

        .arrow-right {
            font-size: 2rem;
            color: white;
            animation: moveRight 2s infinite;
            margin: 1rem 0;
            position: relative;
            z-index: 1;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes scaleIn {
            from { transform: scale(0.8); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }

        @keyframes bounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-20px); }
        }

        @keyframes moveRight {
            0% { transform: translateX(-50px); opacity: 0; }
            50% { transform: translateX(0); opacity: 1; }
            100% { transform: translateX(50px); opacity: 0; }
        }

        @keyframes checkMark {
            0% { transform: scale(0); }
            70% { transform: scale(1.2); }
            100% { transform: scale(1); }
        }

        @keyframes amountCountUp {
            from { 
                opacity: 0;
                transform: translateY(20px) scale(0.5);
            }
            to { 
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .amount-display-animation {
            font-size: 3rem;
            font-weight: bold;
            color: #fbbf24;
            margin: 1.5rem 0;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
            animation: amountCountUp 1s ease-out;
            position: relative;
            z-index: 1;
        }

        .close-animation-btn {
            background: white;
            color: #3b82f6;
            border: none;
            padding: 12px 30px;
            border-radius: 50px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 2rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            position: relative;
            z-index: 1;
        }

        .close-animation-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.3);
            background: #f0f0f0;
        }

        /* Transfer visualization - COMPACT VERSION */
        .transfer-visualization {
            background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            border-radius: 12px;
            padding: 1rem 1.25rem;
            margin-top: 1rem;
            color: white;
            position: relative;
            overflow: hidden;
            max-width: 800px;
        }

        .balance-meter {
            height: 20px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 10px;
            margin: 0.5rem 0;
            position: relative;
            overflow: hidden;
        }

        .balance-fill {
            height: 100%;
            background: linear-gradient(90deg, #fbbf24, #f59e0b);
            border-radius: 10px;
            width: 0%;
            transition: width 1.5s ease-in-out;
            position: relative;
        }

        .balance-fill::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, 
                transparent 0%, 
                rgba(255, 255, 255, 0.3) 50%, 
                transparent 100%);
            animation: shimmer 2s infinite;
        }

        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }

        .balance-labels {
            display: flex;
            justify-content: space-between;
            margin-top: 0.25rem;
            font-size: 0.85rem;
            opacity: 0.9;
        }

        /* Transfer flow visualization */
        .transfer-flow {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 1rem 0;
            position: relative;
        }

        .account-box {
            background: white;
            color: #1f2937;
            padding: 0.75rem 1rem;
            border-radius: 8px;
            text-align: center;
            flex: 1;
            margin: 0 0.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .account-box.from {
            background: #fee2e2;
            color: #dc2626;
        }

        .account-box.to {
            background: #d1fae5;
            color: #047857;
        }

        /* Badge styles */
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-success {
            background: rgba(16, 185, 129, 0.2);
            color: #10b981;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }

        .badge-warning {
            background: rgba(245, 158, 11, 0.2);
            color: #f59e0b;
            border: 1px solid rgba(245, 158, 11, 0.3);
        }

        .badge-info {
            background: rgba(59, 130, 246, 0.2);
            color: #3b82f6;
            border: 1px solid rgba(59, 130, 246, 0.3);
        }

        /* Notification styles */
        .notification {
            transition: all 0.3s ease;
        }
    </style>
</head>

<body>
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-university" title="Bank"></i>
        <i class="floating-icon fas fa-exchange-alt" title="Exchange"></i>
        <i class="floating-icon fas fa-arrow-right" title="Transfer"></i>
        <i class="floating-icon fas fa-money-bill-wave" title="Money"></i>
        <i class="floating-icon fas fa-chart-line" title="Chart"></i>
        <i class="floating-icon fas fa-sync-alt" title="Sync"></i>
    </div>
    
    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>
    
    <!-- Transfer Animation Overlay -->
    <div class="transfer-animation-overlay" id="transferAnimation">
        <div class="transfer-animation-container">
            <div class="success-check">
                <i class="fas fa-check-circle"></i>
            </div>
            <h2 class="text-2xl font-bold mb-4">Transfer Successful!</h2>
            
            <div class="money-icon">
                <i class="fas fa-money-bill-wave"></i>
            </div>
            
            <div class="arrow-right">
                <i class="fas fa-arrow-right"></i>
            </div>
            
            <div class="amount-display-animation" id="animatedAmount">
                MWK 0.00
            </div>
            
            <p class="mb-4" id="transferMessage">has been transferred between accounts</p>
            
            <button class="close-animation-btn" onclick="closeAnimation()">
                <i class="fas fa-check mr-2"></i> Continue
            </button>
        </div>
    </div>
    
    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-exchange-alt text-blue-600 mr-3"></i>Record Bank Transfer
                    </h1>
                    <p class="text-gray-600">Transfer funds between your bank accounts</p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="banking.php"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg btn">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Banking
                    </a>
                    <div class="text-right">
                        <p class="text-sm text-gray-500">Auto-save enabled</p>
                        <p class="text-xs text-blue-600"><i class="fas fa-sync-alt mr-1"></i> Real-time validation</p>
                    </div>
                </div>
            </div>

            <!-- Alerts -->
            <?php if (isset($error)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle mr-3 text-lg"></i>
                    <div>
                        <strong class="font-semibold">Error!</strong>
                        <p class="mt-1"><?= htmlspecialchars($error) ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle mr-3 text-lg"></i>
                    <div>
                        <strong class="font-semibold">Success!</strong>
                        <p class="mt-1"><?= htmlspecialchars($_SESSION['success']) ?></p>
                    </div>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

            <!-- Compact Transfer Visualization -->
            <div class="transfer-visualization">
                <div class="transfer-flow">
                    <div class="account-box from" id="fromAccountLabel">
                        <p class="text-xs font-semibold">FROM</p>
                        <p class="text-sm font-bold">-</p>
                    </div>
                    <div class="arrow-right">
                        <i class="fas fa-arrow-right text-white"></i>
                    </div>
                    <div class="account-box to" id="toAccountLabel">
                        <p class="text-xs font-semibold">TO</p>
                        <p class="text-sm font-bold">-</p>
                    </div>
                </div>
                <div class="balance-labels">
                    <span id="fromBalanceLabel">From Balance: -</span>
                    <span id="toBalanceLabel">To Balance: -</span>
                </div>
                <div class="balance-meter">
                    <div class="balance-fill" id="balanceFill"></div>
                </div>
                <div class="balance-labels">
                    <span id="newFromBalanceLabel">New: -</span>
                    <span id="newToBalanceLabel">New: -</span>
                </div>
            </div>

            <!-- Main Form -->
            <form action="" method="POST" class="space-y-8" id="transferForm">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Left Column: Transfer Details -->
                    <div class="lg:col-span-2">
                        <div class="card p-8 border-l-5 border-blue-500">
                            <div class="flex items-center mb-8">
                                <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                                    <i class="fas fa-exchange-alt"></i>
                                </div>
                                <div>
                                    <h2 class="text-2xl font-bold text-gray-800">Transfer Details</h2>
                                    <p class="text-gray-600">Enter transfer information</p>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                <div class="input-container">
                                    <label for="from_account_id">From Account *</label>
                                    <select id="from_account_id" name="from_account_id" required onchange="updateBalances()">
                                        <option value="">Select Source Account</option>
                                        <?php if ($accounts_result->num_rows > 0): ?>
                                            <?php while ($account = $accounts_result->fetch_assoc()): ?>
                                                <option value="<?= $account['id'] ?>" 
                                                    <?= (isset($_POST['from_account_id']) && $_POST['from_account_id'] == $account['id']) ? 'selected' : '' ?>
                                                    data-balance="<?= $account['balance'] ?>"
                                                    data-currency="<?= $account['currency'] ?>"
                                                    data-account-name="<?= htmlspecialchars($account['account_name']) ?>"
                                                    data-account-number="<?= $account['account_number'] ?>">
                                                    <?= htmlspecialchars($account['account_name']) ?> 
                                                    (••••<?= substr($account['account_number'], -4) ?>) 
                                                    - <?= htmlspecialchars($account['currency']) ?> <?= number_format($account['balance'], 2) ?>
                                                </option>
                                            <?php endwhile; ?>
                                        <?php endif; ?>
                                    </select>
                                    <input type="hidden" id="from_account_name" name="from_account_name" value="">
                                </div>

                                <div class="input-container">
                                    <label for="to_account_id">To Account *</label>
                                    <select id="to_account_id" name="to_account_id" required onchange="updateBalances()">
                                        <option value="">Select Destination Account</option>
                                        <?php 
                                        // Reset pointer to beginning
                                        $accounts_result->data_seek(0);
                                        if ($accounts_result->num_rows > 0): ?>
                                            <?php while ($account = $accounts_result->fetch_assoc()): ?>
                                                <option value="<?= $account['id'] ?>" 
                                                    <?= (isset($_POST['to_account_id']) && $_POST['to_account_id'] == $account['id']) ? 'selected' : '' ?>
                                                    data-balance="<?= $account['balance'] ?>"
                                                    data-currency="<?= $account['currency'] ?>"
                                                    data-account-name="<?= htmlspecialchars($account['account_name']) ?>"
                                                    data-account-number="<?= $account['account_number'] ?>">
                                                    <?= htmlspecialchars($account['account_name']) ?> 
                                                    (••••<?= substr($account['account_number'], -4) ?>) 
                                                    - <?= htmlspecialchars($account['currency']) ?> <?= number_format($account['balance'], 2) ?>
                                                </option>
                                            <?php endwhile; ?>
                                        <?php endif; ?>
                                    </select>
                                    <input type="hidden" id="to_account_name" name="to_account_name" value="">
                                </div>

                                <div class="input-container">
                                    <label for="transaction_date">Transfer Date *</label>
                                    <input type="date" id="transaction_date" name="transaction_date" required 
                                           value="<?= isset($_POST['transaction_date']) ? htmlspecialchars($_POST['transaction_date']) : date('Y-m-d') ?>">
                                </div>

                                <div class="input-container">
                                    <label for="amount">Transfer Amount *</label>
                                    <div class="currency-input">
                                        <span class="currency-symbol" id="currency_symbol">MWK</span>
                                        <input type="number" id="amount" name="amount" step="0.01" min="0.01" required 
                                               placeholder="0.00"
                                               value="<?= isset($_POST['amount']) ? htmlspecialchars($_POST['amount']) : '' ?>"
                                               oninput="formatAmount(this); updateBalances();">
                                    </div>
                                </div>

                                <div class="input-container">
                                    <label for="transfer_fee">Transfer Fee</label>
                                    <div class="currency-input">
                                        <span class="currency-symbol" id="fee_currency_symbol">MWK</span>
                                        <input type="number" id="transfer_fee" name="transfer_fee" step="0.01" min="0" 
                                               placeholder="0.00"
                                               value="<?= isset($_POST['transfer_fee']) ? htmlspecialchars($_POST['transfer_fee']) : '0.00' ?>"
                                               oninput="formatAmount(this); updateBalances();">
                                    </div>
                                </div>

                                <div class="input-container">
                                    <label for="status">Status</label>
                                    <select id="status" name="status">
                                        <option value="Cleared" <?= (isset($_POST['status']) && $_POST['status'] == 'Cleared') ? 'selected' : 'selected' ?>>Cleared</option>
                                        <option value="Pending" <?= (isset($_POST['status']) && $_POST['status'] == 'Pending') ? 'selected' : '' ?>>Pending</option>
                                        <option value="Reconciled" <?= (isset($_POST['status']) && $_POST['status'] == 'Reconciled') ? 'selected' : '' ?>>Reconciled</option>
                                    </select>
                                </div>

                                <div class="input-container md:col-span-2">
                                    <label for="description">Description *</label>
                                    <input type="text" id="description" name="description" required 
                                           placeholder="e.g., Transfer to savings, Inter-account transfer, Business transfer"
                                           value="<?= isset($_POST['description']) ? htmlspecialchars($_POST['description']) : '' ?>">
                                </div>

                                <div class="input-container">
                                    <label for="reference">Reference Number</label>
                                    <input type="text" id="reference" name="reference" 
                                           placeholder="Optional (auto-generated if empty)"
                                           value="<?= isset($_POST['reference']) ? htmlspecialchars($_POST['reference']) : '' ?>">
                                </div>

                                <div class="input-container md:col-span-2">
                                    <label for="notes">Notes</label>
                                    <textarea id="notes" name="notes" rows="3" 
                                              placeholder="Additional notes about this transfer"><?= isset($_POST['notes']) ? htmlspecialchars($_POST['notes']) : '' ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Summary & Actions -->
                    <div class="lg:col-span-1">
                        <div class="card p-8 border-l-5 border-purple-500">
                            <div class="security-shield">
                                <i class="fas fa-shield-alt"></i>
                            </div>

                            <div class="flex items-center mb-8">
                                <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                                    <i class="fas fa-calculator"></i>
                                </div>
                                <div>
                                    <h2 class="text-2xl font-bold text-gray-800">Summary</h2>
                                    <p class="text-gray-600">Transfer overview</p>
                                </div>
                            </div>

                            <div class="info-box mb-6">
                                <h3 class="text-lg font-semibold text-gray-800 mb-4">Account Information</h3>
                                <div class="space-y-3">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">From Account:</span>
                                        <span id="summary_from_account" class="font-semibold">-</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">Current Balance:</span>
                                        <span id="summary_from_balance" class="font-semibold">-</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">New Balance:</span>
                                        <span id="summary_from_new_balance" class="font-bold text-red-600">-</span>
                                    </div>
                                    <div class="mt-2 pt-2 border-t border-gray-200">
                                        <div class="flex justify-between items-center mb-2">
                                            <span class="text-gray-600">To Account:</span>
                                            <span id="summary_to_account" class="font-semibold">-</span>
                                        </div>
                                        <div class="flex justify-between items-center">
                                            <span class="text-gray-600">Current Balance:</span>
                                            <span id="summary_to_balance" class="font-semibold">-</span>
                                        </div>
                                        <div class="flex justify-between items-center">
                                            <span class="text-gray-600">New Balance:</span>
                                            <span id="summary_to_new_balance" class="font-bold text-green-600">-</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="info-box">
                                <h3 class="text-lg font-semibold text-gray-800 mb-4">Transfer Information</h3>
                                <div class="space-y-3">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">Date:</span>
                                        <span id="summary_date" class="font-medium"><?= date('M d, Y') ?></span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">Amount:</span>
                                        <span id="summary_amount" class="font-bold text-blue-600 text-xl">MWK 0.00</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">Transfer Fee:</span>
                                        <span id="summary_fee" class="font-medium text-red-600">MWK 0.00</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">Total Debit:</span>
                                        <span id="summary_total_debit" class="font-bold text-red-600">MWK 0.00</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">Status:</span>
                                        <span id="summary_status" class="font-medium badge badge-success">Cleared</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Balance Warning Alert -->
                            <div id="balanceWarning" class="alert alert-warning mt-4" style="display: none;">
                                <i class="fas fa-exclamation-triangle mr-3 text-lg"></i>
                                <div>
                                    <strong class="font-semibold">Insufficient Funds!</strong>
                                    <p class="mt-1" id="warningMessage"></p>
                                </div>
                            </div>

                            <!-- System Actions -->
                            <div class="mt-8">
                                <h3 class="text-lg font-semibold text-gray-800 mb-4">System Actions</h3>
                                <ul class="space-y-2 text-sm text-gray-600 mb-6">
                                    <li class="flex items-center"><i class="fas fa-minus-circle text-red-500 mr-2"></i> Debit source account</li>
                                    <li class="flex items-center"><i class="fas fa-plus-circle text-green-500 mr-2"></i> Credit destination account</li>
                                    <li class="flex items-center"><i class="fas fa-file-invoice-dollar text-yellow-500 mr-2"></i> Record transfer fee (if any)</li>
                                    <li class="flex items-center"><i class="fas fa-history text-orange-500 mr-2"></i> Transaction history updated</li>
                                </ul>
                            </div>

                            <!-- Action Buttons -->
                            <div class="space-y-4 mt-8">
                                <button type="submit" name="save" id="submitButton"
                                        class="w-full py-3 bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center justify-center shadow-lg hover:shadow-xl btn"
                                        onclick="return validateTransfer()">
                                    <i class="fas fa-check-circle mr-2"></i> Process Transfer
                                </button>

                                <button type="submit" name="save_and_new" id="submitButtonNew"
                                        class="w-full py-3 border-2 border-blue-500 text-blue-600 rounded-xl hover:bg-blue-50 transition-all duration-300 font-medium flex items-center justify-center shadow-md hover:shadow-lg btn"
                                        onclick="return validateTransfer()">
                                    <i class="fas fa-plus-circle mr-2"></i> Save & Transfer Another
                                </button>

                                <button type="button" onclick="saveAsDraft()" 
                                        class="w-full py-3 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-all duration-300 font-medium flex items-center justify-center shadow-md hover:shadow-lg btn">
                                    <i class="fas fa-save mr-2"></i> Save as Draft
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Update balances based on form inputs
        const fromAccountSelect = document.getElementById('from_account_id');
        const toAccountSelect = document.getElementById('to_account_id');
        const amountInput = document.getElementById('amount');
        const feeInput = document.getElementById('transfer_fee');
        const statusSelect = document.getElementById('status');
        const descriptionInput = document.getElementById('description');
        const currencySymbol = document.getElementById('currency_symbol');
        const feeCurrencySymbol = document.getElementById('fee_currency_symbol');
        let fromAccountBalance = 0;
        let toAccountBalance = 0;
        let fromAccountCurrency = 'MWK';
        let toAccountCurrency = 'MWK';

        // Currency symbols mapping
        const currencySymbols = {
            'MWK': 'MWK',
            'USD': '$',
            'EUR': '€',
            'GBP': '£',
            'ZAR': 'R'
        };

        // Update accounts and balances
        function updateBalances() {
            // Update from account info
            const fromAccount = fromAccountSelect.options[fromAccountSelect.selectedIndex];
            if (fromAccount && fromAccount.value) {
                const accountName = fromAccount.getAttribute('data-account-name') || fromAccount.text.split('(')[0].trim();
                fromAccountBalance = parseFloat(fromAccount.getAttribute('data-balance')) || 0;
                fromAccountCurrency = fromAccount.getAttribute('data-currency') || 'MWK';
                const symbol = currencySymbols[fromAccountCurrency] || fromAccountCurrency;
                
                document.getElementById('summary_from_account').textContent = accountName;
                document.getElementById('summary_from_balance').textContent = 
                    `${symbol} ${fromAccountBalance.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
                document.getElementById('fromAccountLabel').innerHTML = 
                    `<p class="text-xs font-semibold">FROM</p><p class="text-sm font-bold">${accountName}</p>`;
                document.getElementById('from_account_name').value = accountName;
                
                currencySymbol.textContent = symbol;
                feeCurrencySymbol.textContent = symbol;
            } else {
                document.getElementById('summary_from_account').textContent = '-';
                document.getElementById('summary_from_balance').textContent = '-';
                document.getElementById('fromAccountLabel').innerHTML = 
                    '<p class="text-xs font-semibold">FROM</p><p class="text-sm font-bold">-</p>';
                fromAccountBalance = 0;
                fromAccountCurrency = 'MWK';
            }

            // Update to account info
            const toAccount = toAccountSelect.options[toAccountSelect.selectedIndex];
            if (toAccount && toAccount.value) {
                const accountName = toAccount.getAttribute('data-account-name') || toAccount.text.split('(')[0].trim();
                toAccountBalance = parseFloat(toAccount.getAttribute('data-balance')) || 0;
                toAccountCurrency = toAccount.getAttribute('data-currency') || 'MWK';
                
                document.getElementById('summary_to_account').textContent = accountName;
                document.getElementById('summary_to_balance').textContent = 
                    `${currencySymbols[toAccountCurrency] || toAccountCurrency} ${toAccountBalance.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
                document.getElementById('toAccountLabel').innerHTML = 
                    `<p class="text-xs font-semibold">TO</p><p class="text-sm font-bold">${accountName}</p>`;
                document.getElementById('to_account_name').value = accountName;
            } else {
                document.getElementById('summary_to_account').textContent = '-';
                document.getElementById('summary_to_balance').textContent = '-';
                document.getElementById('toAccountLabel').innerHTML = 
                    '<p class="text-xs font-semibold">TO</p><p class="text-sm font-bold">-</p>';
                toAccountBalance = 0;
                toAccountCurrency = 'MWK';
            }

            // Check for currency mismatch
            checkCurrencyMismatch();
            
            // Calculate and update balances
            calculateBalances();
            checkBalance();
        }

        // Calculate balances
        function calculateBalances() {
            const transferAmount = parseFloat(amountInput.value) || 0;
            const transferFee = parseFloat(feeInput.value) || 0;
            const totalDebit = transferAmount + transferFee;
            
            const fromSymbol = currencySymbols[fromAccountCurrency] || fromAccountCurrency;
            const toSymbol = currencySymbols[toAccountCurrency] || toAccountCurrency;

            // Update from account new balance
            const newFromBalance = fromAccountBalance - totalDebit;
            document.getElementById('summary_from_new_balance').textContent = 
                `${fromSymbol} ${newFromBalance.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
            document.getElementById('fromBalanceLabel').textContent = 
                `From Balance: ${fromSymbol} ${fromAccountBalance.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
            document.getElementById('newFromBalanceLabel').textContent = 
                `New: ${fromSymbol} ${newFromBalance.toLocaleString('en-US', {minimumFractionDigits: 2})}`;

            // Update to account new balance
            const newToBalance = toAccountBalance + transferAmount;
            document.getElementById('summary_to_new_balance').textContent = 
                `${toSymbol} ${newToBalance.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
            document.getElementById('toBalanceLabel').textContent = 
                `To Balance: ${toSymbol} ${toAccountBalance.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
            document.getElementById('newToBalanceLabel').textContent = 
                `New: ${toSymbol} ${newToBalance.toLocaleString('en-US', {minimumFractionDigits: 2})}`;

            // Update summary
            const dateInput = document.getElementById('transaction_date');
            const date = dateInput.value || '<?= date('Y-m-d') ?>';
            const formattedDate = new Date(date).toLocaleDateString('en-US', {
                month: 'short',
                day: 'numeric',
                year: 'numeric'
            });
            document.getElementById('summary_date').textContent = formattedDate;
            
            document.getElementById('summary_amount').textContent = 
                `${fromSymbol} ${transferAmount.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
            document.getElementById('summary_fee').textContent = 
                `${fromSymbol} ${transferFee.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
            document.getElementById('summary_total_debit').textContent = 
                `${fromSymbol} ${totalDebit.toLocaleString('en-US', {minimumFractionDigits: 2})}`;

            // Update status badge
            const status = statusSelect.value;
            const statusBadge = document.getElementById('summary_status');
            statusBadge.textContent = status;
            statusBadge.className = 'font-medium badge ';
            if (status === 'Cleared') {
                statusBadge.className += 'badge-success';
            } else if (status === 'Pending') {
                statusBadge.className += 'badge-warning';
            } else if (status === 'Reconciled') {
                statusBadge.className += 'badge-info';
            }

            // Update visualization
            updateVisualization();
        }

        // Check for currency mismatch
        function checkCurrencyMismatch() {
            if (fromAccountCurrency !== toAccountCurrency) {
                const warningDiv = document.getElementById('balanceWarning');
                warningDiv.style.display = 'flex';
                document.getElementById('warningMessage').textContent = 
                    `Currency mismatch! From account uses ${fromAccountCurrency}, To account uses ${toAccountCurrency}. Transfers between different currencies are not supported in this version.`;
                
                // Disable submit buttons
                document.getElementById('submitButton').disabled = true;
                document.getElementById('submitButtonNew').disabled = true;
                document.getElementById('submitButton').classList.add('opacity-50', 'cursor-not-allowed');
                document.getElementById('submitButtonNew').classList.add('opacity-50', 'cursor-not-allowed');
            } else {
                // Hide warning if previously shown for currency mismatch
                const warningDiv = document.getElementById('balanceWarning');
                if (warningDiv.style.display === 'flex' && 
                    warningDiv.querySelector('#warningMessage').textContent.includes('Currency mismatch')) {
                    warningDiv.style.display = 'none';
                    checkBalance(); // Now check for balance issues
                }
            }
        }

        // Check if sufficient balance
        function checkBalance() {
            const transferAmount = parseFloat(amountInput.value) || 0;
            const transferFee = parseFloat(feeInput.value) || 0;
            const totalDebit = transferAmount + transferFee;

            if (fromAccountSelect.value) {
                const warningDiv = document.getElementById('balanceWarning');
                const warningMessage = document.getElementById('warningMessage');
                const submitButton = document.getElementById('submitButton');
                const submitButtonNew = document.getElementById('submitButtonNew');

                if (totalDebit > fromAccountBalance) {
                    // Show warning
                    warningDiv.style.display = 'flex';
                    const symbol = currencySymbols[fromAccountCurrency] || fromAccountCurrency;
                    warningMessage.textContent = 
                        `Insufficient funds! Total debit (${symbol} ${totalDebit.toLocaleString('en-US', { minimumFractionDigits: 2 })}) exceeds available balance (${symbol} ${fromAccountBalance.toLocaleString('en-US', { minimumFractionDigits: 2 })}).`;

                    // Disable submit buttons
                    submitButton.disabled = true;
                    submitButtonNew.disabled = true;
                    submitButton.classList.add('opacity-50', 'cursor-not-allowed');
                    submitButtonNew.classList.add('opacity-50', 'cursor-not-allowed');
                } else {
                    // Hide warning if not for currency mismatch
                    if (!warningMessage.textContent.includes('Currency mismatch')) {
                        warningDiv.style.display = 'none';
                        
                        // Enable submit buttons
                        submitButton.disabled = false;
                        submitButtonNew.disabled = false;
                        submitButton.classList.remove('opacity-50', 'cursor-not-allowed');
                        submitButtonNew.classList.remove('opacity-50', 'cursor-not-allowed');
                    }
                }
            }
        }

        // Update visualization
        function updateVisualization() {
            const transferAmount = parseFloat(amountInput.value) || 0;
            const transferFee = parseFloat(feeInput.value) || 0;
            const totalDebit = transferAmount + transferFee;
            const newFromBalance = fromAccountBalance - totalDebit;
            const newToBalance = toAccountBalance + transferAmount;

            // Calculate fill percentages
            const fromMax = Math.max(fromAccountBalance, totalDebit * 2, 1000);
            const toMax = Math.max(toAccountBalance, transferAmount * 2, 1000);
            
            const fromCurrentPercent = (fromAccountBalance / fromMax) * 100;
            const fromNewPercent = (newFromBalance / fromMax) * 100;
            const toCurrentPercent = (toAccountBalance / toMax) * 100;
            const toNewPercent = (newToBalance / toMax) * 100;

            // Update balance fill animation
            const balanceFill = document.getElementById('balanceFill');
            balanceFill.style.width = `${fromCurrentPercent}%`;
            
            // After a delay, animate to show transfer
            setTimeout(() => {
                balanceFill.style.width = `${fromNewPercent}%`;
            }, 100);
        }

        // Format amount input
        function formatAmount(input) {
            let value = input.value.replace(/[^\d.]/g, '');
            const parts = value.split('.');
            if (parts.length > 2) {
                value = parts[0] + '.' + parts.slice(1).join('');
            }
            if (parts[1] && parts[1].length > 2) {
                value = parts[0] + '.' + parts[1].substring(0, 2);
            }
            input.value = value;
            calculateBalances();
        }

        // Show transfer animation
        function showTransferAnimation() {
            // Get transfer details
            const fromAccount = fromAccountSelect.options[fromAccountSelect.selectedIndex];
            const toAccount = toAccountSelect.options[toAccountSelect.selectedIndex];
            const transferAmount = parseFloat(amountInput.value) || 0;
            const transferFee = parseFloat(feeInput.value) || 0;
            const description = descriptionInput.value || 'Transfer';
            const fromAccountName = fromAccount ? fromAccount.getAttribute('data-account-name') || 'Account' : 'Account';
            const toAccountName = toAccount ? toAccount.getAttribute('data-account-name') || 'Account' : 'Account';
            const currency = fromAccount ? fromAccount.getAttribute('data-currency') || 'MWK' : 'MWK';
            const symbol = currencySymbols[currency] || currency;

            // Update animation content
            document.getElementById('animatedAmount').textContent = 
                `${symbol} ${transferAmount.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
            
            let message = `${description} from ${fromAccountName} to ${toAccountName}`;
            if (transferFee > 0) {
                message += ` (Fee: ${symbol} ${transferFee.toLocaleString('en-US', {minimumFractionDigits: 2})})`;
            }
            document.getElementById('transferMessage').textContent = message;

            // Show animation
            document.getElementById('transferAnimation').style.display = 'flex';

            // Auto-hide after 5 seconds
            setTimeout(() => {
                closeAnimation();
            }, 5000);

            return false;
        }

        function closeAnimation() {
            document.getElementById('transferAnimation').style.display = 'none';
        }

        // Validate transfer before submission
        function validateTransfer() {
            const fromAccount = fromAccountSelect.options[fromAccountSelect.selectedIndex];
            const toAccount = toAccountSelect.options[toAccountSelect.selectedIndex];
            const transferAmount = parseFloat(amountInput.value) || 0;
            const transferFee = parseFloat(feeInput.value) || 0;
            const totalDebit = transferAmount + transferFee;

            if (!fromAccount || !fromAccount.value) {
                alert('Please select a source account');
                fromAccountSelect.focus();
                return false;
            }

            if (!toAccount || !toAccount.value) {
                alert('Please select a destination account');
                toAccountSelect.focus();
                return false;
            }

            if (fromAccount.value === toAccount.value) {
                alert('Source and destination accounts cannot be the same');
                toAccountSelect.focus();
                return false;
            }

            if (transferAmount <= 0) {
                alert('Please enter a valid transfer amount');
                amountInput.focus();
                return false;
            }

            if (transferFee < 0) {
                alert('Transfer fee cannot be negative');
                feeInput.focus();
                return false;
            }

            const fromCurrency = fromAccount.getAttribute('data-currency') || 'MWK';
            const toCurrency = toAccount.getAttribute('data-currency') || 'MWK';
            
            if (fromCurrency !== toCurrency) {
                alert('Currency mismatch! Please select accounts with the same currency.');
                return false;
            }

            fromAccountBalance = parseFloat(fromAccount.getAttribute('data-balance')) || 0;
            
            if (totalDebit > fromAccountBalance) {
                alert('Insufficient funds in source account!');
                amountInput.focus();
                return false;
            }

            // Show animation
            showTransferAnimation();

            // Continue with form submission after animation
            return true;
        }

        // Auto-save functionality
        function saveAsDraft() {
            const formData = new FormData(document.getElementById('transferForm'));
            const draftData = {};
            formData.forEach((value, key) => {
                draftData[key] = value;
            });

            // Save to localStorage
            localStorage.setItem('transfer_draft', JSON.stringify(draftData));
            
            showNotification('Draft saved successfully!', 'success');
            console.log('Draft saved:', draftData);
        }

        // Load draft from localStorage
        function loadDraft() {
            const draft = localStorage.getItem('transfer_draft');
            if (draft) {
                const draftData = JSON.parse(draft);
                Object.keys(draftData).forEach(key => {
                    const element = document.getElementById(key);
                    if (element) {
                        element.value = draftData[key];
                    }
                });
                updateBalances();
                showNotification('Draft loaded from previous session', 'info');
            }
        }

        function showNotification(message, type) {
            // Remove existing notifications
            const existing = document.querySelectorAll('.notification');
            existing.forEach(n => n.remove());

            const notification = document.createElement('div');
            notification.className = `notification fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium z-50 ${
                type === 'success' ? 'bg-green-500' : 
                type === 'error' ? 'bg-red-500' : 'bg-blue-500'
            }`;
            notification.innerHTML = `
                <div class="flex items-center">
                    <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-circle' : 'info-circle'} mr-3"></i>
                    <span>${message}</span>
                </div>
            `;
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.style.opacity = '0';
                notification.style.transform = 'translateX(100%)';
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        // Auto-generate reference if empty
        document.getElementById('reference').addEventListener('blur', function() {
            if (!this.value.trim()) {
                this.value = "TRF-" + new Date().toISOString().slice(0,10).replace(/-/g, '') + "-" + 
                           Math.floor(1000 + Math.random() * 9000);
            }
        });

        // Initialize on load
        updateBalances();
        loadDraft();

        // Clear draft on successful submission
        document.getElementById('transferForm').addEventListener('submit', function() {
            localStorage.removeItem('transfer_draft');
        });

        // Check if animation should be shown on page load (for redirects)
        <?php if (isset($_GET['animation']) && $_GET['animation'] == 'true'): ?>
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(() => {
                showTransferAnimation();
            }, 1000);
        });
        <?php endif; ?>
    </script>

</body>

</html>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>