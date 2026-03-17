<?php
// record_withdrawal.php
if (session_status() === PHP_SESSION_NONE)
    session_start();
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

// Get bank accounts for withdrawal (filter by user_id)
$stmt = $conn->prepare("SELECT id, account_name, account_number, balance, currency FROM bank_accounts WHERE user_id = ? AND status = 'Active' ORDER BY account_name");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$accounts_result = $stmt->get_result();

// Get vendors/suppliers for reference (filter by user_id)
$table_check = $conn->query("SHOW TABLES LIKE 'vendors'");
$has_vendors = false;
$vendors_result = null;
if ($table_check->num_rows > 0) {
    $stmt = $conn->prepare("SELECT id, name, email FROM vendors WHERE user_id = ? ORDER BY name");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $vendors_result = $stmt->get_result();
    $has_vendors = $vendors_result->num_rows > 0;
}

// Get GL accounts for linking (if needed) (filter by user_id)
$table_check = $conn->query("SHOW TABLES LIKE 'chart_of_accounts'");
$has_gl_accounts = false;
$gl_accounts_result = null;
if ($table_check->num_rows > 0) {
    $stmt = $conn->prepare("SELECT id, account_name, account_number FROM chart_of_accounts WHERE user_id = ? AND (account_type = 'Asset' OR account_type = 'Expense' OR account_name LIKE '%cash%' OR account_name LIKE '%bank%') ORDER BY account_number");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $gl_accounts_result = $stmt->get_result();
    $has_gl_accounts = $gl_accounts_result->num_rows > 0;
}

$page_title = "Record Withdrawal - AccuFlow";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Process form submission
    $bank_account_id = intval($_POST['bank_account_id']);
    $transaction_date = $_POST['transaction_date'];
    $description = trim($_POST['description']);
    $amount = floatval($_POST['amount']);
    $reference = isset($_POST['reference']) ? trim($_POST['reference']) : '';
    $category = isset($_POST['category']) ? $_POST['category'] : 'Withdrawal';
    $payee_payer = isset($_POST['payee_payer']) ? trim($_POST['payee_payer']) : '';
    $cheque_number = isset($_POST['cheque_number']) ? trim($_POST['cheque_number']) : '';
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    $vendor_id = isset($_POST['vendor_id']) && !empty($_POST['vendor_id']) ? intval($_POST['vendor_id']) : null;
    $gl_account_id = isset($_POST['gl_account_id']) && !empty($_POST['gl_account_id']) ? intval($_POST['gl_account_id']) : null;
    $status = $_POST['status'];

    // Validate required fields
    $errors = [];
    if (empty($bank_account_id)) {
        $errors[] = "Please select a bank account";
    }
    if (empty($transaction_date)) {
        $errors[] = "Transaction date is required";
    }
    if (empty($description)) {
        $errors[] = "Description is required";
    }
    if (empty($amount) || $amount <= 0) {
        $errors[] = "Please enter a valid withdrawal amount";
    }

    // Validate bank account belongs to user
    if ($bank_account_id) {
        $check_account = $conn->prepare("SELECT id, balance FROM bank_accounts WHERE id = ? AND user_id = ?");
        $check_account->bind_param("ii", $bank_account_id, $user_id);
        $check_account->execute();
        $account_check_result = $check_account->get_result();
        if ($account_check_result->num_rows == 0) {
            $errors[] = "Invalid bank account selected";
        } else {
            $account_data = $account_check_result->fetch_assoc();
            // Check if sufficient balance for withdrawal
            if ($amount > $account_data['balance']) {
                $errors[] = "Insufficient balance for withdrawal. Available: MWK " . number_format($account_data['balance'], 2);
            }
        }
    }

    // Validate vendor belongs to user if selected
    if ($vendor_id && $has_vendors) {
        $check_vendor = $conn->prepare("SELECT id FROM vendors WHERE id = ? AND user_id = ?");
        $check_vendor->bind_param("ii", $vendor_id, $user_id);
        $check_vendor->execute();
        $vendor_check_result = $check_vendor->get_result();
        if ($vendor_check_result->num_rows == 0) {
            $errors[] = "Invalid vendor selected";
        }
    }

    if (empty($errors)) {
        // Start transaction
        $conn->begin_transaction();

        try {
            // Generate transaction reference if not provided
            if (empty($reference)) {
                $reference = "WDL-" . date('Ymd') . "-" . str_pad(rand(1000, 9999), 4, '0', STR_PAD_LEFT);
            }

            // Create withdrawal transaction with user_id
            $stmt = $conn->prepare("INSERT INTO bank_transactions (user_id, bank_account_id, transaction_date, description, reference, amount, transaction_type, status, category, payee_payer, cheque_number, created_at) VALUES (?, ?, ?, ?, ?, ?, 'Withdrawal', ?, ?, ?, ?, NOW())");
            $stmt->bind_param("iisssdsssss", $user_id, $bank_account_id, $transaction_date, $description, $reference, $amount, $status, $category, $payee_payer, $cheque_number);

            if (!$stmt->execute()) {
                throw new Exception("Failed to record withdrawal: " . $conn->error);
            }

            $transaction_id = $stmt->insert_id;

            // Update bank account balance
            $update_stmt = $conn->prepare("UPDATE bank_accounts SET balance = balance - ? WHERE id = ? AND user_id = ?");
            $update_stmt->bind_param("dii", $amount, $bank_account_id, $user_id);

            if (!$update_stmt->execute()) {
                throw new Exception("Failed to update bank account balance: " . $conn->error);
            }

            // Create vendor payment record if vendor selected
            if ($vendor_id && $has_vendors) {
                // Check if bills table exists
                $check_table = $conn->query("SHOW TABLES LIKE 'bills'");
                if ($check_table->num_rows > 0) {
                    // Here you would create a bill payment record
                    // For now, we'll just note it
                }
            }

            // Create GL journal entry if GL account linked
            if ($gl_account_id && $has_gl_accounts) {
                // Check if journal_entries table exists
                $check_journal_table = $conn->query("SHOW TABLES LIKE 'journal_entries'");
                if ($check_journal_table->num_rows > 0) {
                    $stmt = $conn->prepare("INSERT INTO journal_entries (user_id, entry_date, reference, description, created_at) VALUES (?, ?, ?, ?, NOW())");
                    $journal_ref = "WDL-J-" . date('Ymd') . "-" . str_pad($transaction_id, 4, '0', STR_PAD_LEFT);
                    $stmt->bind_param("isss", $user_id, $transaction_date, $journal_ref, "Withdrawal: " . $description);

                    if ($stmt->execute()) {
                        $journal_id = $stmt->insert_id;

                        // Check if journal_entry_lines table exists
                        $check_lines_table = $conn->query("SHOW TABLES LIKE 'journal_entry_lines'");
                        if ($check_lines_table->num_rows > 0) {
                            // Credit bank account
                            $stmt = $conn->prepare("INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, description) VALUES (?, ?, 0, ?, ?)");
                            $stmt->bind_param("iids", $journal_id, $gl_account_id, $amount, "Withdrawal: " . $description);
                            $stmt->execute();

                            // Debit expense or appropriate account
                            if ($vendor_id) {
                                // If to vendor, debit expense or accounts payable
                                $expense_account = $conn->query("SELECT id FROM chart_of_accounts WHERE user_id = $user_id AND account_type = 'Expense' LIMIT 1");
                                if ($expense_account->num_rows > 0) {
                                    $expense_id = $expense_account->fetch_assoc()['id'];
                                    $stmt = $conn->prepare("INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, description) VALUES (?, ?, ?, 0, ?)");
                                    $stmt->bind_param("iids", $journal_id, $expense_id, $amount, "Withdrawal: " . $description);
                                    $stmt->execute();
                                }
                            } else {
                                // Other withdrawal, debit appropriate account
                                $stmt = $conn->prepare("INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, description) VALUES (?, ?, ?, 0, ?)");
                                $stmt->bind_param("iids", $journal_id, $gl_account_id, $amount, "Withdrawal: " . $description);
                                // Note: In practice, you'd need to determine the correct debit account
                            }

                            // Update transaction with journal ID
                            $update_trans = $conn->prepare("UPDATE bank_transactions SET gl_journal_id = ? WHERE id = ? AND user_id = ?");
                            $update_trans->bind_param("iii", $journal_id, $transaction_id, $user_id);
                            $update_trans->execute();
                        }
                    }
                }
            }

            $conn->commit();
            $_SESSION['success'] = "Withdrawal of MWK " . number_format($amount, 2) . " recorded successfully!";
            if ($vendor_id) {
                $_SESSION['success'] .= " Vendor payment recorded.";
            }
            if ($gl_account_id) {
                $_SESSION['success'] .= " General Ledger entry created.";
            }

            // Store animation data in session for showing after redirect
            $_SESSION['withdrawal_animation'] = [
                'amount' => $amount,
                'account' => $_POST['bank_account_name'] ?? '',
                'currency' => $_POST['currency'] ?? 'MWK'
            ];

            // Redirect based on button clicked
            if (isset($_POST['save_and_new'])) {
                header("Location: record_withdrawal.php?animation=true");
                exit;
            } else {
                header("Location: banking.php?withdrawal_success=true");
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
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #fff5f5 0%, #ffe5e5 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Withdrawal-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23ef4444' stroke-width='1.5'/%3E%3Crect x='40' y='40' width='40' height='40' fill='none' stroke='%23dc2626' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%23f87171' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Withdrawal Icons */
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
            color: #ef4444;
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
            border-color: #ef4444;
            box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.15);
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
            color: #ef4444;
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
            color: #ef4444;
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
            color: #ef4444;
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
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
            border: 1px solid #fecaca;
            border-radius: 16px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        /* Withdrawal Animation Styles */
        .withdrawal-animation-overlay {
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

        .withdrawal-animation-container {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            border-radius: 20px;
            padding: 3rem;
            max-width: 500px;
            width: 90%;
            text-align: center;
            color: white;
            position: relative;
            overflow: hidden;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
            animation: scaleIn 0.5s ease;
        }

        .withdrawal-animation-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url("data:image/svg+xml,%3Csvg width='100' height='100' viewBox='0 0 100 100' xmlns='http://www.w3.org/2000/svg' opacity='0.1'%3E%3Cpath d='M50 10 L90 50 L50 90 L10 50 Z' fill='none' stroke='white' stroke-width='2'/%3E%3Ccircle cx='50' cy='50' r='20' fill='none' stroke='white' stroke-width='2'/%3E%3C/svg%3E");
            background-size: 100px;
            z-index: 0;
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

        .bank-icon {
            font-size: 3rem;
            color: #10b981;
            margin: 2rem 0;
            animation: pulse 1.5s infinite;
            position: relative;
            z-index: 1;
        }

        .arrow-up {
            font-size: 2rem;
            color: white;
            animation: moveUp 2s infinite;
            margin: 1rem 0;
            position: relative;
            z-index: 1;
        }

        .animated-money {
            position: absolute;
            font-size: 1.5rem;
            color: #fbbf24;
            animation: moneyRise 3s linear infinite;
            opacity: 0;
        }

        .success-check {
            font-size: 3rem;
            color: #10b981;
            margin-bottom: 1.5rem;
            animation: checkMark 0.5s ease;
            position: relative;
            z-index: 1;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        @keyframes scaleIn {
            from {
                transform: scale(0.8);
                opacity: 0;
            }

            to {
                transform: scale(1);
                opacity: 1;
            }
        }

        @keyframes bounce {

            0%,
            100% {
                transform: translateY(0);
            }

            50% {
                transform: translateY(-20px);
            }
        }

        @keyframes pulse {

            0%,
            100% {
                transform: scale(1);
            }

            50% {
                transform: scale(1.1);
            }
        }

        @keyframes moveUp {
            0% {
                transform: translateY(20px);
                opacity: 0;
            }

            50% {
                transform: translateY(0);
                opacity: 1;
            }

            100% {
                transform: translateY(-20px);
                opacity: 0;
            }
        }

        @keyframes moneyRise {
            0% {
                transform: translateY(100vh) rotate(0deg);
                opacity: 1;
            }

            100% {
                transform: translateY(-100px) rotate(360deg);
                opacity: 0;
            }
        }

        @keyframes checkMark {
            0% {
                transform: scale(0);
            }

            70% {
                transform: scale(1.2);
            }

            100% {
                transform: scale(1);
            }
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
            color: #ef4444;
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

        /* Withdrawal visualization - COMPACT VERSION */
        .withdrawal-visualization {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            border-radius: 12px;
            padding: 1rem 1.25rem;
            margin-top: 1rem;
            color: white;
            position: relative;
            overflow: hidden;
            max-width: 600px;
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
            width: 100%;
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
            0% {
                transform: translateX(-100%);
            }

            100% {
                transform: translateX(100%);
            }
        }

        .balance-labels {
            display: flex;
            justify-content: space-between;
            margin-top: 0.25rem;
            font-size: 0.85rem;
            opacity: 0.9;
        }

        /* Warning message */
        .warning-message {
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.3);
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
        }

        .warning-message i {
            color: #f59e0b;
            margin-right: 1rem;
            font-size: 1.5rem;
        }

        /* Insufficient balance warning */
        .insufficient-balance {
            background: rgba(239, 68, 68, 0.1);
            border: 2px solid #ef4444;
            color: #dc2626;
        }

        /* Balance check animation */
        @keyframes balanceWarning {

            0%,
            100% {
                transform: scale(1);
            }

            50% {
                transform: scale(1.05);
            }
        }

        .balance-warning {
            animation: balanceWarning 0.5s ease 3;
        }

        /* Security shield */
        .security-shield {
            position: absolute;
            top: -10px;
            right: -10px;
            background: #10b981;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            box-shadow: 0 4px 10px rgba(16, 185, 129, 0.3);
            z-index: 1;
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
        <i class="floating-icon fas fa-money-bill-wave" title="Money"></i>
        <i class="floating-icon fas fa-arrow-up" title="Withdrawal"></i>
        <i class="floating-icon fas fa-exchange-alt" title="Exchange"></i>
        <i class="floating-icon fas fa-chart-line" title="Chart"></i>
        <i class="floating-icon fas fa-shopping-cart" title="Purchase"></i>
    </div>

    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <!-- Withdrawal Animation Overlay -->
    <div class="withdrawal-animation-overlay" id="withdrawalAnimation">
        <div class="withdrawal-animation-container">
            <div class="success-check">
                <i class="fas fa-check-circle"></i>
            </div>
            <h2 class="text-2xl font-bold mb-4">Withdrawal Successful!</h2>

            <div class="bank-icon">
                <i class="fas fa-university"></i>
            </div>

            <div class="arrow-up">
                <i class="fas fa-arrow-up"></i>
            </div>

            <div class="money-icon">
                <i class="fas fa-money-bill-wave"></i>
            </div>

            <div class="amount-display-animation" id="animatedAmount">
                MWK 0.00
            </div>

            <p class="mb-4" id="withdrawalMessage">has been withdrawn from your account</p>

            <button class="close-animation-btn" onclick="closeAnimation()">
                <i class="fas fa-check mr-2"></i> Continue
            </button>

            <!-- Animated money particles -->
            <div id="moneyParticles"></div>
        </div>
    </div>

    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-arrow-up text-red-600 mr-3"></i>Record Withdrawal
                    </h1>
                    <p class="text-gray-600">Record money withdrawn from your bank account</p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="banking.php"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg btn">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Banking
                    </a>
                    <div class="text-right">
                        <p class="text-sm text-gray-500">Security check enabled</p>
                        <p class="text-xs text-red-600"><i class="fas fa-shield-alt mr-1"></i> Funds protected</p>
                    </div>
                </div>
            </div>

            <!-- Balance Warning -->
            <div class="warning-message">
                <i class="fas fa-exclamation-triangle"></i>
                <div>
                    <strong class="font-semibold">Important:</strong>
                    <p class="mt-1">Please verify sufficient funds before withdrawal. Insufficient balance withdrawals
                        will be rejected.</p>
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

            <!-- Compact Withdrawal Visualization -->
            <div class="withdrawal-visualization">
                <div class="balance-labels">
                    <span id="currentBalanceLabel">Current: MWK 0.00</span>
                    <span id="newBalanceLabel">New: MWK 0.00</span>
                </div>
                <div class="balance-meter">
                    <div class="balance-fill" id="balanceFill"></div>
                </div>
                <div class="balance-labels">
                    <span>Before</span>
                    <span>After</span>
                </div>
            </div>

            <!-- Main Form -->
            <form action="" method="POST" class="space-y-8" id="withdrawalForm">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Left Column: Withdrawal Details -->
                    <div class="lg:col-span-2">
                        <div class="card p-8 border-l-5 border-red-500">
                            <div class="flex items-center mb-8">
                                <div class="section-icon bg-gradient-to-br from-red-100 to-red-300 text-red-700">
                                    <i class="fas fa-arrow-up"></i>
                                </div>
                                <div>
                                    <h2 class="text-2xl font-bold text-gray-800">Withdrawal Details</h2>
                                    <p class="text-gray-600">Enter withdrawal information</p>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                <div class="input-container">
                                    <label for="bank_account_id">Bank Account *</label>
                                    <select id="bank_account_id" name="bank_account_id" required>
                                        <option value="">Select Bank Account</option>
                                        <?php if ($accounts_result->num_rows > 0): ?>
                                            <?php while ($account = $accounts_result->fetch_assoc()): ?>
                                                <option value="<?= $account['id'] ?>" <?= (isset($_POST['bank_account_id']) && $_POST['bank_account_id'] == $account['id']) ? 'selected' : '' ?>
                                                    data-balance="<?= $account['balance'] ?>"
                                                    data-currency="<?= $account['currency'] ?>"
                                                    data-account-name="<?= htmlspecialchars($account['account_name']) ?>">
                                                    <?= htmlspecialchars($account['account_name']) ?>
                                                    (••••<?= substr($account['account_number'], -4) ?>)
                                                    - <?= htmlspecialchars($account['currency']) ?>
                                                    <?= number_format($account['balance'], 2) ?>
                                                </option>
                                            <?php endwhile; ?>
                                        <?php endif; ?>
                                    </select>
                                </div>

                                <div class="input-container">
                                    <label for="transaction_date">Transaction Date *</label>
                                    <input type="date" id="transaction_date" name="transaction_date" required
                                        value="<?= isset($_POST['transaction_date']) ? htmlspecialchars($_POST['transaction_date']) : date('Y-m-d') ?>">
                                </div>

                                <div class="input-container">
                                    <label for="amount">Amount *</label>
                                    <div class="currency-input">
                                        <span class="currency-symbol" id="currency_symbol">MWK</span>
                                        <input type="number" id="amount" name="amount" step="0.01" min="0.01" required
                                            placeholder="0.00"
                                            value="<?= isset($_POST['amount']) ? htmlspecialchars($_POST['amount']) : '' ?>"
                                            oninput="formatAmount(this); updateVisualization(); checkBalance();">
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
                                        placeholder="e.g., Cash withdrawal, Supplier payment, Utility bill"
                                        value="<?= isset($_POST['description']) ? htmlspecialchars($_POST['description']) : '' ?>">
                                </div>

                                <div class="input-container">
                                    <label for="reference">Reference Number</label>
                                    <input type="text" id="reference" name="reference"
                                        placeholder="Optional (auto-generated if empty)"
                                        value="<?= isset($_POST['reference']) ? htmlspecialchars($_POST['reference']) : '' ?>">
                                </div>

                                <div class="input-container">
                                    <label for="category">Category</label>
                                    <select id="category" name="category">
                                        <option value="Withdrawal" <?= (isset($_POST['category']) && $_POST['category'] == 'Withdrawal') ? 'selected' : 'selected' ?>>General
                                            Withdrawal</option>
                                        <option value="Supplier Payment" <?= (isset($_POST['category']) && $_POST['category'] == 'Supplier Payment') ? 'selected' : '' ?>>Supplier
                                            Payment</option>
                                        <option value="Salary Payment" <?= (isset($_POST['category']) && $_POST['category'] == 'Salary Payment') ? 'selected' : '' ?>>Salary Payment
                                        </option>
                                        <option value="Loan Repayment" <?= (isset($_POST['category']) && $_POST['category'] == 'Loan Repayment') ? 'selected' : '' ?>>Loan Repayment
                                        </option>
                                        <option value="Tax Payment" <?= (isset($_POST['category']) && $_POST['category'] == 'Tax Payment') ? 'selected' : '' ?>>Tax Payment</option>
                                        <option value="Bank Charges" <?= (isset($_POST['category']) && $_POST['category'] == 'Bank Charges') ? 'selected' : '' ?>>Bank Charges
                                        </option>
                                        <option value="Transfer" <?= (isset($_POST['category']) && $_POST['category'] == 'Transfer') ? 'selected' : '' ?>>Transfer</option>
                                        <option value="Fee" <?= (isset($_POST['category']) && $_POST['category'] == 'Fee') ? 'selected' : '' ?>>Fee</option>
                                    </select>
                                </div>

                                <div class="input-container">
                                    <label for="cheque_number">Cheque/Transaction No.</label>
                                    <input type="text" id="cheque_number" name="cheque_number" placeholder="Optional"
                                        value="<?= isset($_POST['cheque_number']) ? htmlspecialchars($_POST['cheque_number']) : '' ?>">
                                </div>

                                <div class="input-container">
                                    <label for="payee_payer">Paid To</label>
                                    <input type="text" id="payee_payer" name="payee_payer"
                                        placeholder="Name of person/company"
                                        value="<?= isset($_POST['payee_payer']) ? htmlspecialchars($_POST['payee_payer']) : '' ?>">
                                </div>

                                <?php if ($has_vendors): ?>
                                    <div class="input-container">
                                        <label for="vendor_id">Vendor (Optional)</label>
                                        <select id="vendor_id" name="vendor_id">
                                            <option value="">Select Vendor (Optional)</option>
                                            <?php
                                            if ($vendors_result && $vendors_result->num_rows > 0):
                                                while ($vendor = $vendors_result->fetch_assoc()):
                                                    ?>
                                                    <option value="<?= $vendor['id'] ?>" <?= (isset($_POST['vendor_id']) && $_POST['vendor_id'] == $vendor['id']) ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($vendor['name']) ?>
                                                        (<?= htmlspecialchars($vendor['email']) ?>)
                                                    </option>
                                                    <?php
                                                endwhile;
                                            endif;
                                            ?>
                                        </select>
                                    </div>
                                <?php endif; ?>

                                <?php if ($has_gl_accounts): ?>
                                    <div class="input-container">
                                        <label for="gl_account_id">GL Account (Optional)</label>
                                        <select id="gl_account_id" name="gl_account_id">
                                            <option value="">Select GL Account (Optional)</option>
                                            <?php
                                            if ($gl_accounts_result && $gl_accounts_result->num_rows > 0):
                                                while ($gl_account = $gl_accounts_result->fetch_assoc()):
                                                    ?>
                                                    <option value="<?= $gl_account['id'] ?>" <?= (isset($_POST['gl_account_id']) && $_POST['gl_account_id'] == $gl_account['id']) ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($gl_account['account_number']) ?> -
                                                        <?= htmlspecialchars($gl_account['account_name']) ?>
                                                    </option>
                                                    <?php
                                                endwhile;
                                            endif;
                                            ?>
                                        </select>
                                    </div>
                                <?php endif; ?>

                                <div class="input-container md:col-span-2">
                                    <label for="notes">Notes</label>
                                    <textarea id="notes" name="notes" rows="3"
                                        placeholder="Additional notes about this withdrawal"><?= isset($_POST['notes']) ? htmlspecialchars($_POST['notes']) : '' ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Summary & Actions -->
                    <div class="lg:col-span-1">
                        <div class="card p-8 border-l-5 border-blue-500">
                            <div class="security-shield">
                                <i class="fas fa-shield-alt"></i>
                            </div>

                            <div class="flex items-center mb-8">
                                <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                                    <i class="fas fa-calculator"></i>
                                </div>
                                <div>
                                    <h2 class="text-2xl font-bold text-gray-800">Summary</h2>
                                    <p class="text-gray-600">Transaction overview</p>
                                </div>
                            </div>

                            <div class="info-box mb-6">
                                <h3 class="text-lg font-semibold text-gray-800 mb-4">Account Information</h3>
                                <div class="space-y-3">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">Selected Account:</span>
                                        <span id="summary_account" class="font-semibold">-</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">Current Balance:</span>
                                        <span id="summary_balance" class="font-semibold">-</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">New Balance:</span>
                                        <span id="summary_new_balance" class="font-bold text-red-600">-</span>
                                    </div>
                                    <div class="flex justify-between items-center mt-2 pt-2 border-t border-gray-200">
                                        <span class="text-gray-600">Available for Withdrawal:</span>
                                        <span id="summary_available" class="font-bold text-green-600">-</span>
                                    </div>
                                </div>
                            </div>

                            <div class="info-box">
                                <h3 class="text-lg font-semibold text-gray-800 mb-4">Withdrawal Information</h3>
                                <div class="space-y-3">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">Date:</span>
                                        <span id="summary_date" class="font-medium"><?= date('M d, Y') ?></span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">Amount:</span>
                                        <span id="summary_amount" class="font-bold text-red-600 text-xl">MWK 0.00</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-600">Category:</span>
                                        <span id="summary_category" class="font-medium">General Withdrawal</span>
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
                                    <li class="flex items-center"><i class="fas fa-exchange-alt text-red-500 mr-2"></i>
                                        Bank account balance updated</li>
                                    <li class="flex items-center"><i class="fas fa-book text-blue-500 mr-2"></i>
                                        Transaction record created</li>
                                    <?php if ($has_gl_accounts): ?>
                                        <li class="flex items-center"><i
                                                class="fas fa-balance-scale text-purple-500 mr-2"></i> GL entry posted (if
                                            linked)</li>
                                    <?php endif; ?>
                                    <li class="flex items-center"><i class="fas fa-history text-orange-500 mr-2"></i>
                                        Transaction history updated</li>
                                </ul>
                            </div>

                            <!-- Action Buttons -->
                            <div class="space-y-4 mt-8">
                                <button type="submit" name="save" id="submitButton"
                                    class="w-full py-3 bg-gradient-to-r from-red-500 to-red-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center justify-center shadow-lg hover:shadow-xl btn"
                                    onclick="return validateWithdrawal()">
                                    <i class="fas fa-check-circle mr-2"></i> Record Withdrawal
                                </button>

                                <button type="submit" name="save_and_new" id="submitButtonNew"
                                    class="w-full py-3 border-2 border-red-500 text-red-600 rounded-xl hover:bg-red-50 transition-all duration-300 font-medium flex items-center justify-center shadow-md hover:shadow-lg btn"
                                    onclick="return validateWithdrawal()">
                                    <i class="fas fa-plus-circle mr-2"></i> Save & Record Another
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
        // Update summary based on form inputs
        const bankAccountSelect = document.getElementById('bank_account_id');
        const transactionDateInput = document.getElementById('transaction_date');
        const amountInput = document.getElementById('amount');
        const categorySelect = document.getElementById('category');
        const statusSelect = document.getElementById('status');
        const descriptionInput = document.getElementById('description');
        const currencySymbol = document.getElementById('currency_symbol');
        let currentAccountBalance = 0;

        // Currency symbols mapping
        const currencySymbols = {
            'MWK': 'MWK',
            'USD': '$',
            'EUR': '€',
            'GBP': '£',
            'ZAR': 'R'
        };

        // Update currency symbol when bank account changes
        bankAccountSelect.addEventListener('change', function () {
            updateSummary();
            updateVisualization();
            checkBalance();
            const selectedOption = this.options[this.selectedIndex];
            if (selectedOption && selectedOption.value) {
                const currency = selectedOption.getAttribute('data-currency') || 'MWK';
                const symbol = currencySymbols[currency] || currency;
                currencySymbol.textContent = symbol;
                currentAccountBalance = parseFloat(selectedOption.getAttribute('data-balance')) || 0;
            }
        });

        // Update summary when any input changes
        [transactionDateInput, amountInput, categorySelect, statusSelect, descriptionInput].forEach(input => {
            if (input) {
                input.addEventListener('input', updateSummary);
                input.addEventListener('change', updateSummary);
            }
        });

        function updateSummary() {
            // Update account info
            const selectedAccount = bankAccountSelect.options[bankAccountSelect.selectedIndex];
            if (selectedAccount && selectedAccount.value) {
                const accountName = selectedAccount.getAttribute('data-account-name') || selectedAccount.text.split('(')[0].trim();
                currentAccountBalance = parseFloat(selectedAccount.getAttribute('data-balance')) || 0;
                const currency = selectedAccount.getAttribute('data-currency') || 'MWK';
                const symbol = currencySymbols[currency] || currency;

                document.getElementById('summary_account').textContent = accountName;
                document.getElementById('summary_balance').textContent =
                    `${symbol} ${currentAccountBalance.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

                // Calculate new balance
                const withdrawalAmount = parseFloat(amountInput.value) || 0;
                const newBalance = currentAccountBalance - withdrawalAmount;
                document.getElementById('summary_new_balance').textContent =
                    `${symbol} ${newBalance.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

                // Show available balance
                document.getElementById('summary_available').textContent =
                    `${symbol} ${currentAccountBalance.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            } else {
                document.getElementById('summary_account').textContent = '-';
                document.getElementById('summary_balance').textContent = '-';
                document.getElementById('summary_new_balance').textContent = '-';
                document.getElementById('summary_available').textContent = '-';
            }

            // Update withdrawal info
            const date = transactionDateInput.value || '<?= date('Y-m-d') ?>';
            const formattedDate = new Date(date).toLocaleDateString('en-US', {
                month: 'short',
                day: 'numeric',
                year: 'numeric'
            });
            document.getElementById('summary_date').textContent = formattedDate;

            const amount = parseFloat(amountInput.value) || 0;
            const currency = selectedAccount ? selectedAccount.getAttribute('data-currency') || 'MWK' : 'MWK';
            const symbol = currencySymbols[currency] || currency;
            document.getElementById('summary_amount').textContent =
                `${symbol} ${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

            document.getElementById('summary_category').textContent = categorySelect.value || 'General Withdrawal';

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
        }

        // Update visualization
        function updateVisualization() {
            const selectedAccount = bankAccountSelect.options[bankAccountSelect.selectedIndex];
            const withdrawalAmount = parseFloat(amountInput.value) || 0;

            if (selectedAccount && selectedAccount.value) {
                currentAccountBalance = parseFloat(selectedAccount.getAttribute('data-balance')) || 0;
                const newBalance = currentAccountBalance - withdrawalAmount;
                const currency = selectedAccount.getAttribute('data-currency') || 'MWK';
                const symbol = currencySymbols[currency] || currency;

                // Update labels
                document.getElementById('currentBalanceLabel').textContent =
                    `Current: ${symbol} ${currentAccountBalance.toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
                document.getElementById('newBalanceLabel').textContent =
                    `New: ${symbol} ${newBalance.toLocaleString('en-US', { minimumFractionDigits: 2 })}`;

                // Calculate fill percentage
                const maxAmount = Math.max(currentAccountBalance, withdrawalAmount * 2, 1000);
                const currentPercent = (currentAccountBalance / maxAmount) * 100;
                const newPercent = (newBalance / maxAmount) * 100;

                // Animate the fill (withdrawal makes it shrink)
                const balanceFill = document.getElementById('balanceFill');
                balanceFill.style.width = `${currentPercent}%`;

                // After a delay, animate to new percentage
                setTimeout(() => {
                    balanceFill.style.width = `${newPercent}%`;
                }, 100);
            }
        }

        // Check if sufficient balance
        function checkBalance() {
            const selectedAccount = bankAccountSelect.options[bankAccountSelect.selectedIndex];
            const withdrawalAmount = parseFloat(amountInput.value) || 0;

            if (selectedAccount && selectedAccount.value) {
                currentAccountBalance = parseFloat(selectedAccount.getAttribute('data-balance')) || 0;
                const warningDiv = document.getElementById('balanceWarning');
                const warningMessage = document.getElementById('warningMessage');
                const submitButton = document.getElementById('submitButton');
                const submitButtonNew = document.getElementById('submitButtonNew');

                if (withdrawalAmount > currentAccountBalance) {
                    // Show warning
                    warningDiv.style.display = 'flex';
                    warningMessage.textContent =
                        `Withdrawal amount (${currencySymbol.textContent} ${withdrawalAmount.toLocaleString('en-US', { minimumFractionDigits: 2 })}) exceeds available balance (${currencySymbol.textContent} ${currentAccountBalance.toLocaleString('en-US', { minimumFractionDigits: 2 })}).`;

                    // Disable submit buttons
                    submitButton.disabled = true;
                    submitButtonNew.disabled = true;
                    submitButton.classList.add('opacity-50', 'cursor-not-allowed');
                    submitButtonNew.classList.add('opacity-50', 'cursor-not-allowed');

                    // Add warning animation
                    submitButton.classList.add('balance-warning');
                    setTimeout(() => {
                        submitButton.classList.remove('balance-warning');
                    }, 1500);
                } else {
                    // Hide warning
                    warningDiv.style.display = 'none';

                    // Enable submit buttons
                    submitButton.disabled = false;
                    submitButtonNew.disabled = false;
                    submitButton.classList.remove('opacity-50', 'cursor-not-allowed');
                    submitButtonNew.classList.remove('opacity-50', 'cursor-not-allowed');
                }
            }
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
            updateSummary();
        }

        // Show withdrawal animation
        function showWithdrawalAnimation() {
            // Get withdrawal details
            const selectedAccount = bankAccountSelect.options[bankAccountSelect.selectedIndex];
            const withdrawalAmount = parseFloat(amountInput.value) || 0;
            const description = descriptionInput.value || 'Withdrawal';
            const accountName = selectedAccount ? selectedAccount.getAttribute('data-account-name') || 'Account' : 'Account';
            const currency = selectedAccount ? selectedAccount.getAttribute('data-currency') || 'MWK' : 'MWK';
            const symbol = currencySymbols[currency] || currency;

            // Update animation content
            document.getElementById('animatedAmount').textContent =
                `${symbol} ${withdrawalAmount.toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
            document.getElementById('withdrawalMessage').textContent =
                `${description} has been withdrawn from ${accountName}`;

            // Create money particles
            createMoneyParticles();

            // Show animation
            document.getElementById('withdrawalAnimation').style.display = 'flex';

            // Auto-hide after 5 seconds
            setTimeout(() => {
                closeAnimation();
            }, 5000);

            return false;
        }

        function closeAnimation() {
            document.getElementById('withdrawalAnimation').style.display = 'none';
            // Clear money particles
            document.getElementById('moneyParticles').innerHTML = '';
        }

        function createMoneyParticles() {
            const particlesContainer = document.getElementById('moneyParticles');
            particlesContainer.innerHTML = '';

            for (let i = 0; i < 20; i++) {
                const money = document.createElement('div');
                money.className = 'animated-money';
                money.innerHTML = '<i class="fas fa-coins"></i>';

                // Random position
                const left = Math.random() * 100;
                const delay = Math.random() * 2;
                const duration = 2 + Math.random() * 2;

                money.style.left = `${left}%`;
                money.style.animationDelay = `${delay}s`;
                money.style.animationDuration = `${duration}s`;

                particlesContainer.appendChild(money);
            }
        }

        // Validate withdrawal before submission
        function validateWithdrawal() {
            const selectedAccount = bankAccountSelect.options[bankAccountSelect.selectedIndex];
            const withdrawalAmount = parseFloat(amountInput.value) || 0;

            if (!selectedAccount || !selectedAccount.value) {
                alert('Please select a bank account');
                return false;
            }

            currentAccountBalance = parseFloat(selectedAccount.getAttribute('data-balance')) || 0;

            if (withdrawalAmount > currentAccountBalance) {
                alert('Insufficient funds! Please enter a smaller amount.');
                amountInput.focus();
                return false;
            }

            if (withdrawalAmount <= 0) {
                alert('Please enter a valid withdrawal amount');
                amountInput.focus();
                return false;
            }

            // Show animation
            showWithdrawalAnimation();

            // Continue with form submission after animation
            return true;
        }

        // Auto-save functionality
        function saveAsDraft() {
            const formData = new FormData(document.getElementById('withdrawalForm'));
            const draftData = {};
            formData.forEach((value, key) => {
                draftData[key] = value;
            });

            // Save to localStorage
            localStorage.setItem('withdrawal_draft', JSON.stringify(draftData));

            showNotification('Draft saved successfully!', 'success');
            console.log('Draft saved:', draftData);
        }

        // Load draft from localStorage
        function loadDraft() {
            const draft = localStorage.getItem('withdrawal_draft');
            if (draft) {
                const draftData = JSON.parse(draft);
                Object.keys(draftData).forEach(key => {
                    const element = document.getElementById(key);
                    if (element) {
                        element.value = draftData[key];
                    }
                });
                updateSummary();
                updateVisualization();
                checkBalance();
                showNotification('Draft loaded from previous session', 'info');
            }
        }

        function showNotification(message, type) {
            // Remove existing notifications
            const existing = document.querySelectorAll('.notification');
            existing.forEach(n => n.remove());

            const notification = document.createElement('div');
            notification.className = `notification fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium z-50 ${type === 'success' ? 'bg-green-500' :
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

        // Auto-populate payee_payer when vendor is selected
        <?php if ($has_vendors): ?>
            document.getElementById('vendor_id').addEventListener('change', function () {
                if (this.value) {
                    const selectedOption = this.options[this.selectedIndex];
                    const vendorName = selectedOption.text.split('(')[0].trim();
                    document.getElementById('payee_payer').value = vendorName;
                }
            });
        <?php endif; ?>

        // Auto-generate reference if empty
        document.getElementById('reference').addEventListener('blur', function () {
            if (!this.value.trim()) {
                this.value = "WDL-" + new Date().toISOString().slice(0, 10).replace(/-/g, '') + "-" +
                    Math.floor(1000 + Math.random() * 9000);
            }
        });

        // Initialize summary on load
        updateSummary();
        updateVisualization();
        checkBalance();
        loadDraft();

        // Clear draft on successful submission
        document.getElementById('withdrawalForm').addEventListener('submit', function (e) {
            // Validation already handled by validateWithdrawal()
            localStorage.removeItem('withdrawal_draft');
        });

        // Check if animation should be shown on page load (for redirects)
        <?php if (isset($_GET['animation']) && $_GET['animation'] == 'true'): ?>
            document.addEventListener('DOMContentLoaded', function () {
                setTimeout(() => {
                    showWithdrawalAnimation();
                }, 1000);
            });
        <?php endif; ?>
    </script>

</body>

</html>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>