<?php
// reconcile.php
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

// Get bank accounts for reconciliation (filter by user_id)
$stmt = $conn->prepare("SELECT id, account_name, account_number, balance, currency FROM bank_accounts WHERE user_id = ? AND status = 'Active' ORDER BY account_name");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$accounts_result = $stmt->get_result();

// Get existing reconciliations (filter by user_id)
$stmt = $conn->prepare("SELECT br.*, ba.account_name 
                        FROM bank_reconciliations br 
                        JOIN bank_accounts ba ON br.bank_account_id = ba.id 
                        WHERE ba.user_id = ? 
                        ORDER BY br.statement_date DESC 
                        LIMIT 10");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$reconciliations_result = $stmt->get_result();

// Get unreconciled transactions for selected account
$unreconciled_transactions = [];
$selected_account_id = isset($_GET['account_id']) ? intval($_GET['account_id']) : 0;
$statement_date = isset($_GET['statement_date']) ? $_GET['statement_date'] : date('Y-m-d');
$statement_balance = 0;
$calculated_balance = 0;
$selected_account = null;

if ($selected_account_id > 0) {
    // Get selected account details (filter by user_id)
    $stmt = $conn->prepare("SELECT id, account_name, account_number, balance, currency FROM bank_accounts WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $selected_account_id, $user_id);
    $stmt->execute();
    $account_result = $stmt->get_result();
    $selected_account = $account_result->fetch_assoc();
    
    if ($selected_account) {
        // Get transactions for reconciliation (both unreconciled and uncleared) - filter by user_id
        $stmt = $conn->prepare("SELECT bt.*, ba.account_name 
                                FROM bank_transactions bt 
                                JOIN bank_accounts ba ON bt.bank_account_id = ba.id 
                                WHERE ba.id = ? 
                                AND ba.user_id = ?
                                AND bt.transaction_date <= ?
                                AND bt.status IN ('Pending', 'Cleared')
                                ORDER BY bt.transaction_date, bt.created_at");
        $stmt->bind_param("iis", $selected_account_id, $user_id, $statement_date);
        $stmt->execute();
        $unreconciled_result = $stmt->get_result();
        
        while ($transaction = $unreconciled_result->fetch_assoc()) {
            $unreconciled_transactions[] = $transaction;
        }
        
        // Calculate current book balance (system balance) - filter by user_id
        $stmt = $conn->prepare("SELECT SUM(CASE WHEN transaction_type IN ('Deposit', 'Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund') THEN amount ELSE -amount END) as net_amount 
                                FROM bank_transactions 
                                WHERE bank_account_id = ? 
                                AND status = 'Reconciled'
                                AND transaction_date <= ?");
        $stmt->bind_param("is", $selected_account_id, $statement_date);
        $stmt->execute();
        $balance_result = $stmt->get_result();
        $reconciled_balance = $balance_result->fetch_assoc();
        
        $calculated_balance = $selected_account['balance'] - ($reconciled_balance['net_amount'] ?? 0);
    }
}

// Process reconciliation submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['reconcile'])) {
        $bank_account_id = intval($_POST['bank_account_id']);
        $statement_date = $_POST['statement_date'];
        $statement_balance = floatval($_POST['statement_balance']);
        $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
        $reconciled_transactions = isset($_POST['reconciled_transactions']) ? $_POST['reconciled_transactions'] : [];
        
        // Validate
        $errors = [];
        if (empty($bank_account_id)) {
            $errors[] = "Please select a bank account";
        }
        if (empty($statement_date)) {
            $errors[] = "Statement date is required";
        }
        if ($statement_balance < 0) {
            $errors[] = "Statement balance cannot be negative";
        }
        
        // Validate bank account belongs to user
        $check_account = $conn->prepare("SELECT id, gl_account_id FROM bank_accounts WHERE id = ? AND user_id = ?");
        $check_account->bind_param("ii", $bank_account_id, $user_id);
        $check_account->execute();
        $account_check_result = $check_account->get_result();
        if ($account_check_result->num_rows == 0) {
            $errors[] = "Invalid bank account selected";
        } else {
            $bank_gl_account = $account_check_result->fetch_assoc();
            $gl_account_id = $bank_gl_account['gl_account_id'] ?? null;
        }
        
        // Calculate difference
        $difference = $calculated_balance - $statement_balance;
        $needs_adjustment = abs($difference) > 0.01; // Allow for rounding differences
        
        if (empty($errors)) {
            $conn->begin_transaction();
            
            try {
                // Create reconciliation record with user_id
                $stmt = $conn->prepare("INSERT INTO bank_reconciliations (user_id, bank_account_id, statement_date, statement_balance, ending_balance, reconciled_by, status, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, 'Completed', ?, NOW())");
                $stmt->bind_param("iisddss", $user_id, $bank_account_id, $statement_date, $statement_balance, $calculated_balance, $user_id, $notes);
                
                if (!$stmt->execute()) {
                    throw new Exception("Failed to create reconciliation record: " . $conn->error);
                }
                
                $reconciliation_id = $stmt->insert_id;
                
                // Mark transactions as reconciled (filter by bank_account_id)
                if (!empty($reconciled_transactions)) {
                    $placeholders = str_repeat('?,', count($reconciled_transactions) - 1) . '?';
                    
                    $stmt = $conn->prepare("UPDATE bank_transactions SET status = 'Reconciled', reconciliation_id = ? WHERE id IN ($placeholders) AND bank_account_id = ?");
                    
                    // Build parameters array
                    $params = array_merge([$reconciliation_id], $reconciled_transactions, [$bank_account_id]);
                    $types = str_repeat('i', count($params));
                    
                    $stmt->bind_param($types, ...$params);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Failed to update transaction status: " . $conn->error);
                    }
                }
                
                // Create adjustment entries if needed
                if ($needs_adjustment && $gl_account_id) {
                    $adjustment_description = "Reconciliation adjustment for statement " . date('M d, Y', strtotime($statement_date));
                    
                    // Create journal entry for adjustment (with user_id)
                    $stmt = $conn->prepare("INSERT INTO journal_entries (user_id, entry_date, reference, description) VALUES (?, ?, ?, ?)");
                    $ref_number = "ADJ-RECON-" . date('YmdHis');
                    $stmt->bind_param("isss", $user_id, $statement_date, $ref_number, $adjustment_description);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Failed to create adjustment journal entry: " . $conn->error);
                    }
                    
                    $journal_id = $stmt->insert_id;
                    
                    // Find appropriate adjustment account (Bank Reconciliation Differences) - filter by user_id
                    $stmt = $conn->prepare("SELECT id FROM chart_of_accounts WHERE user_id = ? AND account_name LIKE '%Reconciliation%Difference%' LIMIT 1");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $adj_result = $stmt->get_result();
                    $adj_account = $adj_result->fetch_assoc();
                    
                    $adj_account_id = $adj_account['id'] ?? null;
                    
                    if ($adj_account_id) {
                        if ($difference > 0) {
                            // Book balance > Bank balance (Bank owes us)
                            $stmt = $conn->prepare("INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, ?, 0.00), (?, ?, 0.00, ?)");
                            $stmt->bind_param("iidiid", $journal_id, $gl_account_id, $difference, $journal_id, $adj_account_id, $difference);
                        } else {
                            // Bank balance > Book balance (We owe bank)
                            $difference = abs($difference);
                            $stmt = $conn->prepare("INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, ?, 0.00), (?, ?, 0.00, ?)");
                            $stmt->bind_param("iidiid", $journal_id, $adj_account_id, $difference, $journal_id, $gl_account_id, $difference);
                        }
                        
                        if (!$stmt->execute()) {
                            throw new Exception("Failed to create adjustment journal lines: " . $conn->error);
                        }
                    }
                }
                
                $conn->commit();
                $_SESSION['success'] = "Bank account reconciled successfully! " . count($reconciled_transactions) . " transactions marked as reconciled.";
                if ($needs_adjustment) {
                    $_SESSION['success'] .= " Adjustment of " . $selected_account['currency'] . " " . number_format(abs($difference), 2) . " was recorded.";
                }
                
                header("Location: reconcile.php?account_id=" . $bank_account_id . "&success=true");
                exit;
                
            } catch (Exception $e) {
                $conn->rollback();
                $error = $e->getMessage();
            }
        } else {
            $error = implode("<br>", $errors);
        }
    }
    
    // Process statement import
    if (isset($_POST['import_statement'])) {
        // Handle CSV import logic here
        $bank_account_id = intval($_POST['bank_account_id']);
        $import_data = $_POST['import_data'] ?? '';
        
        // Validate bank account belongs to user
        $check_account = $conn->prepare("SELECT id FROM bank_accounts WHERE id = ? AND user_id = ?");
        $check_account->bind_param("ii", $bank_account_id, $user_id);
        $check_account->execute();
        if ($check_account->get_result()->num_rows == 0) {
            $error = "Invalid bank account selected";
        } else {
            // Parse CSV data (simplified example)
            if (!empty($import_data)) {
                $lines = explode("\n", trim($import_data));
                $imported_count = 0;
                
                foreach ($lines as $line) {
                    $fields = str_getcsv($line);
                    if (count($fields) >= 4) {
                        // Process each statement line
                        $stmt_date = date('Y-m-d', strtotime($fields[0]));
                        $description = $conn->real_escape_string($fields[1]);
                        $amount = floatval($fields[2]);
                        $reference = $conn->real_escape_string($fields[3] ?? '');
                        
                        // Check if transaction already exists (filter by bank_account_id and user_id)
                        $check_stmt = $conn->prepare("SELECT id FROM bank_transactions WHERE bank_account_id = ? AND reference = ? AND amount = ? AND transaction_date = ?");
                        $check_stmt->bind_param("isds", $bank_account_id, $reference, $amount, $stmt_date);
                        $check_stmt->execute();
                        
                        if ($check_stmt->get_result()->num_rows == 0) {
                            // Insert as bank transaction with user_id
                            $type = $amount > 0 ? 'Deposit' : 'Withdrawal';
                            $amount = abs($amount);
                            
                            $insert_stmt = $conn->prepare("INSERT INTO bank_transactions (user_id, bank_account_id, transaction_date, description, reference, amount, transaction_type, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')");
                            $insert_stmt->bind_param("iisssds", $user_id, $bank_account_id, $stmt_date, $description, $reference, $amount, $type);
                            $insert_stmt->execute();
                            $imported_count++;
                        }
                    }
                }
                
                $_SESSION['success'] = "Imported $imported_count statement lines successfully!";
                header("Location: reconcile.php?account_id=" . $bank_account_id);
                exit;
            }
        }
    }
}

$page_title = "Bank Reconciliation - AccuFlow";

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
        /* Your existing CSS styles remain the same */
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Reconciliation-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M10 10 L110 10 L110 110 L10 110 Z' fill='none' stroke='%230ea5e9' stroke-width='1.5'/%3E%3Cpath d='M20 20 L100 20 L100 100 L20 100 Z' fill='none' stroke='%230ea5e9' stroke-width='1.5'/%3E%3Cpath d='M30 30 L90 30 L90 90 L30 90 Z' fill='none' stroke='%230ea5e9' stroke-width='1.5'/%3E%3Cpath d='M40 40 L80 40 L80 80 L40 80 Z' fill='none' stroke='%230ea5e9' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Reconciliation Icons */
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
            color: #0ea5e9;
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
            border-color: #0ea5e9;
            box-shadow: 0 0 0 4px rgba(14, 165, 233, 0.15);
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
            color: #0ea5e9;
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
            color: #0ea5e9;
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
            color: #0ea5e9;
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
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border: 1px solid #bae6fd;
            border-radius: 16px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        /* Transaction item */
        .transaction-item {
            padding: 1rem;
            border-radius: 12px;
            background: white;
            margin-bottom: 0.5rem;
            transition: all 0.2s ease;
            border: 2px solid #e5e7eb;
            cursor: pointer;
            position: relative;
        }

        .transaction-item:hover {
            border-color: #0ea5e9;
            background: #f0f9ff;
        }

        .transaction-item.selected {
            border-color: #10b981;
            background: #f0fdf4;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.15);
        }

        .transaction-item.reconciled {
            border-color: #d1d5db;
            background: #f9fafb;
            opacity: 0.7;
        }

        .checkbox-circle {
            width: 22px;
            height: 22px;
            border: 2px solid #d1d5db;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
            margin-right: 12px;
        }

        .transaction-item.selected .checkbox-circle {
            border-color: #10b981;
            background: #10b981;
        }

        .transaction-item.selected .checkbox-circle::after {
            content: '✓';
            color: white;
            font-size: 14px;
            font-weight: bold;
        }

        /* Status badges */
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-pending {
            background: rgba(245, 158, 11, 0.1);
            color: #d97706;
        }

        .status-cleared {
            background: rgba(59, 130, 246, 0.1);
            color: #1d4ed8;
        }

        .status-reconciled {
            background: rgba(16, 185, 129, 0.1);
            color: #047857;
        }

        .type-badge {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }

        .type-deposit {
            background: rgba(16, 185, 129, 0.15);
            color: #047857;
        }

        .type-withdrawal {
            background: rgba(239, 68, 68, 0.15);
            color: #dc2626;
        }

        /* Progress bar */
        .progress-container {
            width: 100%;
            height: 8px;
            background: #e5e7eb;
            border-radius: 4px;
            overflow: hidden;
            margin: 1rem 0;
        }

        .progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #0ea5e9, #3b82f6);
            border-radius: 4px;
            transition: width 0.5s ease;
        }

        /* Balance comparison */
        .balance-comparison {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 1.5rem 0;
            padding: 1.5rem;
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-radius: 16px;
            border: 2px solid #e2e8f0;
        }

        .balance-item {
            text-align: center;
            flex: 1;
        }

        .balance-label {
            font-size: 14px;
            color: #64748b;
            margin-bottom: 0.5rem;
        }

        .balance-amount {
            font-size: 24px;
            font-weight: bold;
            color: #1e293b;
        }

        .balance-difference {
            text-align: center;
            padding: 0 2rem;
        }

        .difference-label {
            font-size: 14px;
            color: #64748b;
            margin-bottom: 0.5rem;
        }

        .difference-amount {
            font-size: 20px;
            font-weight: bold;
        }

        .difference-match {
            color: #10b981;
        }

        .difference-mismatch {
            color: #ef4444;
        }

        /* Toggle switch */
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 30px;
        }

        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #d1d5db;
            transition: .4s;
            border-radius: 34px;
        }

        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 22px;
            width: 22px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked + .toggle-slider {
            background-color: #10b981;
        }

        input:checked + .toggle-slider:before {
            transform: translateX(30px);
        }

        /* Filter tabs */
        .filter-tab {
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            background: #f1f5f9;
            color: #64748b;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-right: 0.5rem;
            font-weight: 500;
        }

        .filter-tab:hover {
            background: #e2e8f0;
        }

        .filter-tab.active {
            background: #0ea5e9;
            color: white;
        }

        /* Summary card */
        .summary-card {
            background: linear-gradient(135deg, #0ea5e9 0%, #3b82f6 100%);
            color: white;
            border-radius: 16px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .summary-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.75rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        }

        .summary-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        /* Modal styles */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            animation: fadeIn 0.3s ease;
        }

        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
            animation: scaleIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes scaleIn {
            from { transform: scale(0.8); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
    </style>
</head>

<body>
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-check-double" title="Reconcile"></i>
        <i class="floating-icon fas fa-balance-scale" title="Balance"></i>
        <i class="floating-icon fas fa-file-invoice-dollar" title="Statement"></i>
        <i class="floating-icon fas fa-search" title="Search"></i>
        <i class="floating-icon fas fa-calendar-check" title="Calendar"></i>
        <i class="floating-icon fas fa-calculator" title="Calculator"></i>
    </div>
    
    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>
    
    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-check-double text-sky-600 mr-3"></i>Bank Reconciliation
                    </h1>
                    <p class="text-gray-600">Reconcile your bank accounts with statements</p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="banking.php"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg btn">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Banking
                    </a>
                    <div class="text-right">
                        <p class="text-sm text-gray-500">Audit trail enabled</p>
                        <p class="text-xs text-sky-600"><i class="fas fa-shield-alt mr-1"></i> Secure reconciliation</p>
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

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left Column: Account Selection & Reconciliation Summary -->
                <div class="lg:col-span-1">
                    <!-- Account Selection -->
                    <div class="card p-6 mb-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Select Account</h2>
                        
                        <form method="GET" action="" class="space-y-4">
                            <div class="input-container">
                                <label for="account_id">Bank Account</label>
                                <select id="account_id" name="account_id" required onchange="this.form.submit()">
                                    <option value="">Select Account to Reconcile</option>
                                    <?php if ($accounts_result->num_rows > 0): ?>
                                        <?php $accounts_result->data_seek(0); ?>
                                        <?php while ($account = $accounts_result->fetch_assoc()): ?>
                                            <option value="<?= $account['id'] ?>" 
                                                <?= $selected_account_id == $account['id'] ? 'selected' : '' ?>
                                                data-balance="<?= $account['balance'] ?>"
                                                data-currency="<?= $account['currency'] ?>">
                                                <?= htmlspecialchars($account['account_name']) ?> 
                                                (••••<?= substr($account['account_number'], -4) ?>) 
                                                - <?= htmlspecialchars($account['currency']) ?> <?= number_format($account['balance'], 2) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    <?php endif; ?>
                                </select>
                            </div>

                            <div class="input-container">
                                <label for="statement_date">Statement Cut-off Date</label>
                                <input type="date" id="statement_date" name="statement_date" 
                                       value="<?= htmlspecialchars($statement_date) ?>"
                                       onchange="this.form.submit()">
                            </div>

                            <div class="flex space-x-2">
                                <button type="submit" class="flex-1 py-2.5 bg-sky-500 text-white rounded-lg hover:bg-sky-600 transition-all flex items-center justify-center btn">
                                    <i class="fas fa-search mr-2"></i> Load Transactions
                                </button>
                                <button type="button" onclick="clearSelection()" class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-all flex items-center btn">
                                    <i class="fas fa-redo mr-2"></i> Clear
                                </button>
                            </div>
                        </form>
                        
                        <!-- Statement Import Section -->
                        <?php if ($selected_account_id > 0): ?>
                        <div class="mt-6 pt-6 border-t border-gray-200">
                            <h3 class="text-lg font-bold text-gray-800 mb-4">Import Bank Statement</h3>
                            <form method="POST" id="importForm">
                                <input type="hidden" name="bank_account_id" value="<?= $selected_account_id ?>">
                                <div class="input-container mb-4">
                                    <label for="import_data">Paste CSV Data (Date,Description,Amount,Reference)</label>
                                    <textarea id="import_data" name="import_data" rows="4" placeholder="2024-01-15,Salary Deposit,5000.00,SAL-001&#10;2024-01-16,ATM Withdrawal,-200.00,ATM123"></textarea>
                                </div>
                                <button type="submit" name="import_statement" class="w-full py-2.5 bg-purple-500 text-white rounded-lg hover:bg-purple-600 transition-all flex items-center justify-center btn">
                                    <i class="fas fa-file-import mr-2"></i> Import Statement
                                </button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Reconciliation Summary -->
                    <?php if ($selected_account_id > 0 && $selected_account): ?>
                        <?php
                        // Calculate summary for selected account
                        $total_unreconciled = count($unreconciled_transactions);
                        $total_deposits = 0;
                        $total_withdrawals = 0;
                        
                        foreach ($unreconciled_transactions as $transaction) {
                            if ($transaction['transaction_type'] == 'Deposit' || 
                                in_array($transaction['transaction_type'], ['Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund'])) {
                                $total_deposits += $transaction['amount'];
                            } else {
                                $total_withdrawals += $transaction['amount'];
                            }
                        }
                        ?>
                        
                        <div class="summary-card">
                            <h3 class="text-lg font-bold mb-4">Reconciliation Summary</h3>
                            
                            <div class="summary-item">
                                <span>Account Balance:</span>
                                <span class="font-mono"><?= $selected_account['currency'] ?> <?= number_format($selected_account['balance'], 2) ?></span>
                            </div>
                            
                            <div class="summary-item">
                                <span>Uncleared Transactions:</span>
                                <span class="font-mono"><?= $total_unreconciled ?></span>
                            </div>
                            
                            <div class="summary-item">
                                <span>Total Deposits:</span>
                                <span class="font-mono text-green-200">+<?= $selected_account['currency'] ?> <?= number_format($total_deposits, 2) ?></span>
                            </div>
                            
                            <div class="summary-item">
                                <span>Total Withdrawals:</span>
                                <span class="font-mono text-red-200">-<?= $selected_account['currency'] ?> <?= number_format($total_withdrawals, 2) ?></span>
                            </div>
                            
                            <div class="summary-item">
                                <span class="font-semibold">Calculated Balance:</span>
                                <span class="font-mono font-bold"><?= $selected_account['currency'] ?> <?= number_format($calculated_balance, 2) ?></span>
                            </div>
                        </div>

                        <!-- Reconciliation Progress -->
                        <div class="card p-6 mb-6">
                            <h3 class="text-lg font-bold text-gray-800 mb-4">Reconciliation Progress</h3>
                            
                            <div class="progress-container">
                                <div class="progress-bar" id="reconciliationProgress" style="width: 0%"></div>
                            </div>
                            
                            <div class="flex justify-between text-sm text-gray-600 mt-2">
                                <span>0%</span>
                                <span id="progressText">Select transactions</span>
                                <span>100%</span>
                            </div>
                        </div>

                        <!-- Recent Reconciliations -->
                        <div class="card p-6">
                            <h3 class="text-lg font-bold text-gray-800 mb-4">Recent Reconciliations</h3>
                            
                            <?php if ($reconciliations_result->num_rows > 0): ?>
                                <div class="space-y-3">
                                    <?php $reconciliations_result->data_seek(0); ?>
                                    <?php while ($reconciliation = $reconciliations_result->fetch_assoc()): ?>
                                        <?php if ($reconciliation['bank_account_id'] == $selected_account_id): ?>
                                            <div class="p-3 bg-gray-50 rounded-lg">
                                                <div class="flex justify-between items-center mb-2">
                                                    <span class="text-sm font-medium text-gray-700">
                                                        <?= date('M d, Y', strtotime($reconciliation['statement_date'])) ?>
                                                    </span>
                                                    <span class="status-badge status-reconciled">Completed</span>
                                                </div>
                                                <div class="text-sm text-gray-600">
                                                    Statement: <?= $selected_account['currency'] ?> <?= number_format($reconciliation['statement_balance'], 2) ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500 text-center py-4">No previous reconciliations found</p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Right Column: Transaction List & Reconciliation Form -->
                <div class="lg:col-span-2">
                    <?php if ($selected_account_id > 0 && $selected_account): ?>
                        <!-- Transaction List -->
                        <div class="card p-6 mb-6">
                            <div class="flex items-center justify-between mb-6">
                                <h2 class="text-xl font-bold text-gray-800">Uncleared Transactions</h2>
                                <div class="flex items-center space-x-2">
                                    <span class="text-sm text-gray-600">Select all</span>
                                    <label class="toggle-switch">
                                        <input type="checkbox" id="selectAllToggle" onchange="toggleAllTransactions()">
                                        <span class="toggle-slider"></span>
                                    </label>
                                </div>
                            </div>

                            <!-- Filter Tabs -->
                            <div class="flex mb-6 overflow-x-auto">
                                <div class="filter-tab active" onclick="filterTransactions('all')">All (<?= $total_unreconciled ?>)</div>
                                <div class="filter-tab" onclick="filterTransactions('deposit')">Deposits</div>
                                <div class="filter-tab" onclick="filterTransactions('withdrawal')">Withdrawals</div>
                                <div class="filter-tab" onclick="filterTransactions('pending')">Pending</div>
                                <div class="filter-tab" onclick="filterTransactions('cleared')">Cleared</div>
                            </div>

                            <form id="reconciliationForm" method="POST">
                                <input type="hidden" name="bank_account_id" value="<?= $selected_account_id ?>">
                                <input type="hidden" name="statement_date" value="<?= $statement_date ?>">
                                
                                <div id="transactionsContainer" class="max-h-96 overflow-y-auto">
                                    <?php if (!empty($unreconciled_transactions)): ?>
                                        <?php foreach ($unreconciled_transactions as $transaction): ?>
                                            <div class="transaction-item" data-type="<?= strtolower($transaction['transaction_type']) ?>" data-status="<?= strtolower($transaction['status']) ?>">
                                                <div class="flex items-center">
                                                    <div class="checkbox-circle" onclick="toggleTransaction(this, <?= $transaction['id'] ?>)"></div>
                                                    <input type="checkbox" name="reconciled_transactions[]" value="<?= $transaction['id'] ?>" class="hidden" id="trans_<?= $transaction['id'] ?>">
                                                    
                                                    <div class="flex-1 ml-3">
                                                        <div class="flex justify-between items-start">
                                                            <div>
                                                                <h4 class="font-medium text-gray-800"><?= htmlspecialchars($transaction['description']) ?></h4>
                                                                <div class="flex items-center space-x-2 mt-1">
                                                                    <span class="text-sm text-gray-600">
                                                                        <?= date('M d, Y', strtotime($transaction['transaction_date'])) ?>
                                                                    </span>
                                                                    <span class="type-badge <?= $transaction['transaction_type'] == 'Deposit' ? 'type-deposit' : 'type-withdrawal' ?>">
                                                                        <?= $transaction['transaction_type'] ?>
                                                                    </span>
                                                                    <span class="status-badge status-<?= strtolower($transaction['status']) ?>">
                                                                        <?= $transaction['status'] ?>
                                                                    </span>
                                                                </div>
                                                            </div>
                                                            <div class="text-right">
                                                                <p class="font-bold <?= $transaction['transaction_type'] == 'Deposit' ? 'text-green-600' : 'text-red-600' ?>">
                                                                    <?= $transaction['transaction_type'] == 'Deposit' ? '+' : '-' ?><?= $selected_account['currency'] ?> <?= number_format($transaction['amount'], 2) ?>
                                                                </p>
                                                                <p class="text-xs text-gray-500 mt-1">Ref: <?= htmlspecialchars($transaction['reference']) ?></p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="text-center py-12">
                                            <i class="fas fa-check-circle text-4xl text-green-300 mb-4"></i>
                                            <p class="text-gray-500 text-lg mb-2">All transactions are reconciled!</p>
                                            <p class="text-gray-400 text-sm">No uncleared transactions found for this period.</p>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($unreconciled_transactions)): ?>
                                    <!-- Reconciliation Form -->
                                    <div class="mt-8 pt-8 border-t border-gray-200">
                                        <h3 class="text-xl font-bold text-gray-800 mb-6">Complete Reconciliation</h3>
                                        
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                            <div class="input-container">
                                                <label for="statement_balance">Statement Balance *</label>
                                                <div class="currency-input">
                                                    <span class="currency-symbol"><?= $selected_account['currency'] ?></span>
                                                    <input type="number" id="statement_balance" name="statement_balance" step="0.01" min="0" required 
                                                           placeholder="0.00" oninput="calculateDifference()">
                                                </div>
                                            </div>

                                            <div class="input-container">
                                                <label for="calculated_balance">Calculated Book Balance</label>
                                                <div class="currency-input">
                                                    <span class="currency-symbol"><?= $selected_account['currency'] ?></span>
                                                    <input type="text" id="calculated_balance" readonly 
                                                           value="<?= number_format($calculated_balance, 2) ?>" class="bg-gray-50">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Balance Comparison -->
                                        <div class="balance-comparison">
                                            <div class="balance-item">
                                                <div class="balance-label">Statement Balance</div>
                                                <div class="balance-amount" id="displayStatementBalance"><?= $selected_account['currency'] ?> 0.00</div>
                                            </div>
                                            
                                            <div class="balance-difference">
                                                <div class="difference-label">Difference</div>
                                                <div class="difference-amount" id="balanceDifference"><?= $selected_account['currency'] ?> 0.00</div>
                                            </div>
                                            
                                            <div class="balance-item">
                                                <div class="balance-label">Book Balance</div>
                                                <div class="balance-amount" id="displayCalculatedBalance"><?= $selected_account['currency'] ?> <?= number_format($calculated_balance, 2) ?></div>
                                            </div>
                                        </div>

                                        <div class="input-container mt-6">
                                            <label for="notes">Reconciliation Notes</label>
                                            <textarea id="notes" name="notes" rows="3" 
                                                      placeholder="Add any notes about this reconciliation (optional)"></textarea>
                                        </div>

                                        <!-- Action Buttons -->
                                        <div class="flex space-x-4 mt-8">
                                            <button type="submit" name="reconcile" 
                                                    class="flex-1 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center justify-center shadow-lg hover:shadow-xl btn">
                                                <i class="fas fa-check-double mr-2"></i> Complete Reconciliation
                                            </button>

                                            <button type="button" onclick="saveDraft()" 
                                                    class="px-6 py-3 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-all duration-300 font-medium flex items-center justify-center shadow-md hover:shadow-lg btn">
                                                <i class="fas fa-save mr-2"></i> Save Draft
                                            </button>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </form>
                        </div>
                    <?php else: ?>
                        <!-- Welcome/Instructions -->
                        <div class="card p-8 text-center">
                            <div class="mb-6">
                                <i class="fas fa-check-double text-6xl text-sky-300 mb-4"></i>
                                <h2 class="text-2xl font-bold text-gray-800 mb-4">Start Bank Reconciliation</h2>
                                <p class="text-gray-600 mb-6">Select a bank account and statement date to begin reconciling your transactions.</p>
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                                <div class="p-4 bg-sky-50 rounded-lg">
                                    <i class="fas fa-file-invoice-dollar text-2xl text-sky-600 mb-3"></i>
                                    <h4 class="font-semibold text-gray-800 mb-2">Import Statement</h4>
                                    <p class="text-sm text-gray-600">Upload your bank statement for automatic matching</p>
                                </div>
                                
                                <div class="p-4 bg-sky-50 rounded-lg">
                                    <i class="fas fa-search text-2xl text-sky-600 mb-3"></i>
                                    <h4 class="font-semibold text-gray-800 mb-2">Review Transactions</h4>
                                    <p class="text-sm text-gray-600">Compare your records with bank statement items</p>
                                </div>
                                
                                <div class="p-4 bg-sky-50 rounded-lg">
                                    <i class="fas fa-balance-scale text-2xl text-sky-600 mb-3"></i>
                                    <h4 class="font-semibold text-gray-800 mb-2">Reconcile Balances</h4>
                                    <p class="text-sm text-gray-600">Match transactions and balance your accounts</p>
                                </div>
                            </div>
                            
                            <div class="text-left bg-gray-50 rounded-lg p-6">
                                <h4 class="font-semibold text-gray-800 mb-3">Reconciliation Tips:</h4>
                                <ul class="text-sm text-gray-600 space-y-2">
                                    <li class="flex items-start">
                                        <i class="fas fa-check text-green-500 mr-2 mt-0.5"></i>
                                        <span>Reconcile regularly (weekly or monthly) to catch errors early</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="fas fa-check text-green-500 mr-2 mt-0.5"></i>
                                        <span>Ensure statement date includes all transactions you want to reconcile</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="fas fa-check text-green-500 mr-2 mt-0.5"></i>
                                        <span>Look for discrepancies like missing transactions or incorrect amounts</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="fas fa-check text-green-500 mr-2 mt-0.5"></i>
                                        <span>Document any adjustments made during reconciliation</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Track selected transactions
        let selectedTransactions = new Set();
        let allTransactions = <?= !empty($unreconciled_transactions) ? count($unreconciled_transactions) : 0 ?>;
        
        // Toggle transaction selection
        function toggleTransaction(element, transactionId) {
            const checkbox = document.getElementById(`trans_${transactionId}`);
            const transactionItem = element.closest('.transaction-item');
            
            if (checkbox.checked) {
                checkbox.checked = false;
                transactionItem.classList.remove('selected');
                selectedTransactions.delete(transactionId);
            } else {
                checkbox.checked = true;
                transactionItem.classList.add('selected');
                selectedTransactions.add(transactionId);
            }
            
            updateProgress();
        }
        
        // Toggle all transactions
        function toggleAllTransactions() {
            const toggle = document.getElementById('selectAllToggle');
            const checkboxes = document.querySelectorAll('input[name="reconciled_transactions[]"]');
            const transactionItems = document.querySelectorAll('.transaction-item');
            
            if (toggle.checked) {
                checkboxes.forEach(checkbox => {
                    checkbox.checked = true;
                    selectedTransactions.add(parseInt(checkbox.value));
                });
                transactionItems.forEach(item => item.classList.add('selected'));
            } else {
                checkboxes.forEach(checkbox => {
                    checkbox.checked = false;
                    selectedTransactions.delete(parseInt(checkbox.value));
                });
                transactionItems.forEach(item => item.classList.remove('selected'));
            }
            
            updateProgress();
        }
        
        // Update reconciliation progress
        function updateProgress() {
            const progressBar = document.getElementById('reconciliationProgress');
            const progressText = document.getElementById('progressText');
            
            if (allTransactions === 0) {
                progressBar.style.width = '100%';
                progressText.textContent = 'No transactions to reconcile';
                return;
            }
            
            const progress = (selectedTransactions.size / allTransactions) * 100;
            progressBar.style.width = `${progress}%`;
            progressText.textContent = `${selectedTransactions.size} of ${allTransactions} selected`;
        }
        
        // Filter transactions by type/status
        function filterTransactions(filter) {
            // Update active tab
            document.querySelectorAll('.filter-tab').forEach(tab => tab.classList.remove('active'));
            event.target.classList.add('active');
            
            // Show/hide transactions based on filter
            const transactionItems = document.querySelectorAll('.transaction-item');
            transactionItems.forEach(item => {
                const type = item.getAttribute('data-type');
                const status = item.getAttribute('data-status');
                
                let show = false;
                
                switch(filter) {
                    case 'all':
                        show = true;
                        break;
                    case 'deposit':
                        show = type === 'deposit' || type === 'transfer' || type === 'interest' || 
                               type === 'customer payment' || type === 'loan disbursement' || type === 'refund';
                        break;
                    case 'withdrawal':
                        show = type === 'withdrawal' || type === 'fee' || type === 'supplier payment' || 
                               type === 'salary payment' || type === 'loan repayment' || type === 'bank charges' || 
                               type === 'tax payment';
                        break;
                    case 'pending':
                        show = status === 'pending';
                        break;
                    case 'cleared':
                        show = status === 'cleared';
                        break;
                }
                
                item.style.display = show ? 'block' : 'none';
            });
        }
        
        // Calculate balance difference
        function calculateDifference() {
            const statementBalance = parseFloat(document.getElementById('statement_balance').value) || 0;
            const calculatedBalance = <?= $calculated_balance ?>;
            const currency = '<?= isset($selected_account) ? $selected_account["currency"] : "MWK" ?>';
            
            // Update displayed balances
            document.getElementById('displayStatementBalance').textContent = 
                `${currency} ${statementBalance.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
            document.getElementById('displayCalculatedBalance').textContent = 
                `${currency} ${calculatedBalance.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
            
            // Calculate and display difference
            const difference = calculatedBalance - statementBalance;
            const differenceElement = document.getElementById('balanceDifference');
            differenceElement.textContent = `${currency} ${Math.abs(difference).toLocaleString('en-US', {minimumFractionDigits: 2})}`;
            
            if (Math.abs(difference) < 0.01) {
                differenceElement.className = 'difference-amount difference-match';
            } else {
                differenceElement.className = 'difference-amount difference-mismatch';
            }
        }
        
        // Save reconciliation draft
        function saveDraft() {
            const formData = new FormData(document.getElementById('reconciliationForm'));
            const draftData = {};
            
            formData.forEach((value, key) => {
                if (key === 'reconciled_transactions[]') {
                    if (!draftData[key]) draftData[key] = [];
                    draftData[key].push(value);
                } else {
                    draftData[key] = value;
                }
            });
            
            // Save to localStorage
            localStorage.setItem(`reconciliation_draft_${<?= $selected_account_id ?>}`, JSON.stringify(draftData));
            
            showNotification('Draft saved successfully!', 'success');
        }
        
        // Load draft from localStorage
        function loadDraft() {
            const draft = localStorage.getItem(`reconciliation_draft_${<?= $selected_account_id ?>}`);
            if (draft) {
                const draftData = JSON.parse(draft);
                
                // Load form values
                Object.keys(draftData).forEach(key => {
                    const element = document.querySelector(`[name="${key}"]`);
                    if (element) {
                        if (key === 'reconciled_transactions[]') {
                            // Select transactions from draft
                            draftData[key].forEach(transId => {
                                const checkbox = document.getElementById(`trans_${transId}`);
                                if (checkbox) {
                                    checkbox.checked = true;
                                    checkbox.closest('.transaction-item').classList.add('selected');
                                    selectedTransactions.add(parseInt(transId));
                                }
                            });
                        } else {
                            element.value = draftData[key];
                        }
                    }
                });
                
                // Update progress and calculations
                updateProgress();
                calculateDifference();
                
                showNotification('Draft loaded successfully!', 'info');
            }
        }
        
        // Clear selection
        function clearSelection() {
            window.location.href = 'reconcile.php';
        }
        
        // Show notification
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
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            <?php if ($selected_account_id > 0 && !empty($unreconciled_transactions)): ?>
                updateProgress();
                calculateDifference();
                loadDraft();
            <?php endif; ?>
        });
        
        // Form validation
        document.getElementById('reconciliationForm').addEventListener('submit', function(e) {
            const statementBalance = parseFloat(document.getElementById('statement_balance').value);
            
            if (isNaN(statementBalance) || statementBalance < 0) {
                e.preventDefault();
                alert('Please enter a valid statement balance');
                document.getElementById('statement_balance').focus();
                return false;
            }
            
            if (selectedTransactions.size === 0 && allTransactions > 0) {
                e.preventDefault();
                alert('Please select at least one transaction to reconcile');
                return false;
            }
            
            // Clear draft on successful submission
            localStorage.removeItem(`reconciliation_draft_${<?= $selected_account_id ?>}`);
            
            return true;
        });
    </script>

</body>

</html>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>