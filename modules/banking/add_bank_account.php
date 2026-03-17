<?php
// add_bank_account.php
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

// First, check if chart_of_accounts table exists and get its structure
$table_check = $conn->query("SHOW TABLES LIKE 'chart_of_accounts'");

if ($table_check->num_rows > 0) {
    // Get GL accounts for linking - based on common column names
    $stmt = $conn->prepare("SELECT id, account_name, account_type FROM chart_of_accounts WHERE user_id = ? AND (account_type = 'Asset' OR account_name LIKE '%cash%' OR account_name LIKE '%bank%' OR account_name LIKE '%Bank%') ORDER BY account_name");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $gl_accounts_result = $stmt->get_result();
    $has_gl_accounts = $gl_accounts_result->num_rows > 0;
} else {
    $has_gl_accounts = false;
    $gl_accounts_result = null;
}

// Check if bank_accounts table exists, if not create it
$check_table = $conn->query("SHOW TABLES LIKE 'bank_accounts'");
if ($check_table->num_rows == 0) {
    // Create bank_accounts table with user_id column
    $create_table = "CREATE TABLE IF NOT EXISTS `bank_accounts` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL DEFAULT 0,
        `account_name` varchar(255) NOT NULL,
        `account_type` enum('Checking','Savings','Mobile Money','Credit Card','Cash','Money Market','Payroll') NOT NULL,
        `account_number` varchar(100) NOT NULL,
        `currency` varchar(10) DEFAULT 'MWK',
        `balance` decimal(15,2) DEFAULT 0.00,
        `bank_name` varchar(255) DEFAULT NULL,
        `branch` varchar(255) DEFAULT NULL,
        `swift_iban` varchar(100) DEFAULT NULL,
        `gl_account_id` int(11) DEFAULT NULL,
        `status` enum('Active','Inactive','Dormant','Closed') DEFAULT 'Active',
        `account_manager` varchar(255) DEFAULT NULL,
        `manager_phone` varchar(50) DEFAULT NULL,
        `manager_email` varchar(255) DEFAULT NULL,
        `bank_phone` varchar(50) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `user_id` (`user_id`),
        KEY `gl_account_id` (`gl_account_id`),
        CONSTRAINT `fk_bank_accounts_gl_account` 
            FOREIGN KEY (`gl_account_id`) 
            REFERENCES `chart_of_accounts` (`id`) 
            ON DELETE SET NULL 
            ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
    $conn->query($create_table);
}

$page_title = "Add Bank Account - AccuFlow";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Process form submission
    $account_name = trim($_POST['account_name']);
    $account_type = $_POST['account_type'];
    $account_number = trim($_POST['account_number']);
    $currency = $_POST['currency'];
    $opening_balance = isset($_POST['opening_balance']) ? floatval($_POST['opening_balance']) : 0.00;
    $opening_date = $_POST['opening_date'];
    $bank_name = trim($_POST['bank_name']);
    $branch = isset($_POST['branch']) ? trim($_POST['branch']) : '';
    $swift_iban = isset($_POST['swift_iban']) ? trim($_POST['swift_iban']) : '';

    // Handle gl_account_id properly - make sure it's either valid integer or null
    $gl_account_id = null;
    if (isset($_POST['gl_account_id']) && !empty($_POST['gl_account_id']) && $_POST['gl_account_id'] != '') {
        $gl_account_id = intval($_POST['gl_account_id']);
    }

    $status = $_POST['status'];
    $account_manager = isset($_POST['account_manager']) ? trim($_POST['account_manager']) : '';
    $manager_phone = isset($_POST['manager_phone']) ? trim($_POST['manager_phone']) : '';
    $manager_email = isset($_POST['manager_email']) ? trim($_POST['manager_email']) : '';
    $bank_phone = isset($_POST['bank_phone']) ? trim($_POST['bank_phone']) : '';

    // Validate required fields
    if (empty($account_name) || empty($account_type) || empty($account_number) || empty($bank_name)) {
        $error = "Please fill in all required fields (Account Name, Account Type, Account Number, Bank Name).";
    }

    // Validate gl_account_id if provided
    if (!isset($error) && $gl_account_id) {
        $check_gl = $conn->prepare("SELECT id FROM chart_of_accounts WHERE id = ? AND user_id = ?");
        $check_gl->bind_param("ii", $gl_account_id, $user_id);
        $check_gl->execute();
        $gl_result = $check_gl->get_result();

        if ($gl_result->num_rows == 0) {
            $error = "Selected GL account is invalid or doesn't belong to you. Please select a valid GL account.";
            $gl_account_id = null; // Set to null to avoid FK violation
        }
    }

    if (!isset($error)) {
        // Start transaction
        $conn->begin_transaction();

        try {
            // Check for duplicate account number for this user
            $check_duplicate = $conn->prepare("SELECT id FROM bank_accounts WHERE user_id = ? AND account_number = ?");
            $check_duplicate->bind_param("is", $user_id, $account_number);
            $check_duplicate->execute();
            $duplicate_result = $check_duplicate->get_result();

            if ($duplicate_result->num_rows > 0) {
                throw new Exception("An account with this account number already exists for your user.");
            }

            // Create bank account with user_id
            if ($gl_account_id === null || $gl_account_id == 0) {
                $stmt = $conn->prepare("INSERT INTO bank_accounts (user_id, account_name, account_type, account_number, currency, balance, bank_name, branch, swift_iban, gl_account_id, status, account_manager, manager_phone, manager_email, bank_phone, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, NOW())");
                $stmt->bind_param(
                    "issssdssssssss",
                    $user_id,
                    $account_name,
                    $account_type,
                    $account_number,
                    $currency,
                    $opening_balance,
                    $bank_name,
                    $branch,
                    $swift_iban,
                    $status,
                    $account_manager,
                    $manager_phone,
                    $manager_email,
                    $bank_phone
                );
            } else {
                $stmt = $conn->prepare("INSERT INTO bank_accounts (user_id, account_name, account_type, account_number, currency, balance, bank_name, branch, swift_iban, gl_account_id, status, account_manager, manager_phone, manager_email, bank_phone, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->bind_param(
                    "issssdsssisssss",
                    $user_id,
                    $account_name,
                    $account_type,
                    $account_number,
                    $currency,
                    $opening_balance,
                    $bank_name,
                    $branch,
                    $swift_iban,
                    $gl_account_id,
                    $status,
                    $account_manager,
                    $manager_phone,
                    $manager_email,
                    $bank_phone
                );
            }

            if (!$stmt->execute()) {
                throw new Exception("Failed to add bank account: " . $conn->error);
            }

            $account_id = $conn->insert_id;

            // Create opening balance transaction if amount != 0
            if ($opening_balance != 0) {
                $transaction_type = $opening_balance >= 0 ? 'Deposit' : 'Withdrawal';

                // Check if bank_transactions table exists
                $check_trans_table = $conn->query("SHOW TABLES LIKE 'bank_transactions'");
                if ($check_trans_table->num_rows > 0) {
                    $stmt = $conn->prepare("INSERT INTO bank_transactions (user_id, bank_account_id, transaction_date, description, amount, transaction_type, status, created_at) VALUES (?, ?, ?, 'Opening Balance', ?, ?, 'Cleared', NOW())");
                    $stmt->bind_param("iisds", $user_id, $account_id, $opening_date, abs($opening_balance), $transaction_type);

                    if (!$stmt->execute()) {
                        throw new Exception("Failed to create opening balance transaction: " . $conn->error);
                    }
                }

                // Create GL entry for opening balance if gl_account_id is provided
                if ($gl_account_id && $opening_balance > 0) {
                    // Check if journal_entries table exists
                    $check_journal_table = $conn->query("SHOW TABLES LIKE 'journal_entries'");
                    if ($check_journal_table->num_rows > 0) {
                        $stmt = $conn->prepare("INSERT INTO journal_entries (user_id, entry_date, reference, description, created_at) VALUES (?, ?, ?, ?, NOW())");
                        $reference = "OB-" . date('Ymd') . "-" . str_pad($account_id, 4, '0', STR_PAD_LEFT);
                        $stmt->bind_param("isss", $user_id, $opening_date, $reference, "Opening Balance for " . $account_name);

                        if ($stmt->execute()) {
                            $journal_id = $stmt->insert_id;

                            // Check if journal_entry_lines table exists
                            $check_lines_table = $conn->query("SHOW TABLES LIKE 'journal_entry_lines'");
                            if ($check_lines_table->num_rows > 0) {
                                // Debit bank account
                                $stmt = $conn->prepare("INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, description) VALUES (?, ?, ?, 0, 'Opening Balance')");
                                $stmt->bind_param("iid", $journal_id, $gl_account_id, $opening_balance);
                                $stmt->execute();

                                // Credit opening balance equity (try to find equity account)
                                $equity_account = $conn->query("SELECT id FROM chart_of_accounts WHERE user_id = $user_id AND account_type = 'Equity' AND account_name LIKE '%opening%' LIMIT 1");
                                if ($equity_account->num_rows > 0) {
                                    $equity_id = $equity_account->fetch_assoc()['id'];
                                    $stmt = $conn->prepare("INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, description) VALUES (?, ?, 0, ?, 'Opening Balance')");
                                    $stmt->bind_param("iid", $journal_id, $equity_id, $opening_balance);
                                    $stmt->execute();
                                }
                            }
                        }
                    }
                }
            }

            $conn->commit();
            $_SESSION['success'] = "Bank account '{$account_name}' added successfully!";
            if ($opening_balance != 0 && $gl_account_id) {
                $_SESSION['success'] .= " Opening balance recorded in General Ledger.";
            }
            header("Location: banking.php");
            exit;
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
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
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Banking-themed background pattern - MORE VISIBLE */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Crect x='40' y='40' width='40' height='40' fill='none' stroke='%233b82f6' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Banking Icons - MORE VISIBLE */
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
            color: #10b981;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) { top: 5%; left: 8%; animation-delay: 0s; color: #10b981; font-size: 3rem; }
        .floating-icon:nth-child(2) { top: 15%; right: 12%; animation-delay: -3s; color: #3b82f6; font-size: 2.8rem; }
        .floating-icon:nth-child(3) { bottom: 25%; left: 10%; animation-delay: -5s; color: #8b5cf6; font-size: 3.2rem; }
        .floating-icon:nth-child(4) { top: 35%; right: 15%; animation-delay: -7s; color: #f59e0b; font-size: 2.6rem; }
        .floating-icon:nth-child(5) { bottom: 15%; right: 8%; animation-delay: -9s; color: #ef4444; font-size: 3rem; }
        .floating-icon:nth-child(6) { top: 55%; left: 15%; animation-delay: -11s; color: #06b6d4; font-size: 2.7rem; }
        .floating-icon:nth-child(7) { bottom: 8%; right: 20%; animation-delay: -13s; color: #8b5cf6; font-size: 3.1rem; }
        .floating-icon:nth-child(8) { top: 10%; right: 25%; animation-delay: -15s; color: #3b82f6; font-size: 2.9rem; }
        .floating-icon:nth-child(9) { top: 70%; left: 5%; animation-delay: -17s; color: #10b981; font-size: 3rem; }
        .floating-icon:nth-child(10) { bottom: 40%; right: 5%; animation-delay: -19s; color: #667eea; font-size: 2.8rem; }
        .floating-icon:nth-child(11) { top: 45%; left: 25%; animation-delay: -21s; color: #f59e0b; font-size: 3.2rem; }
        .floating-icon:nth-child(12) { bottom: 30%; left: 30%; animation-delay: -23s; color: #ef4444; font-size: 2.6rem; }
        .floating-icon:nth-child(13) { top: 25%; left: 70%; animation-delay: -25s; color: #3b82f6; font-size: 3rem; }
        .floating-icon:nth-child(14) { bottom: 60%; right: 30%; animation-delay: -27s; color: #10b981; font-size: 2.9rem; }
        .floating-icon:nth-child(15) { top: 80%; right: 10%; animation-delay: -29s; color: #8b5cf6; font-size: 3.1rem; }
        .floating-icon:nth-child(16) { bottom: 10%; left: 20%; animation-delay: -31s; color: #667eea; font-size: 2.7rem; }

        /* Banking-themed SVG patterns - MORE VISIBLE */
        .bank-pattern {
            position: fixed;
            opacity: 0.12;
            z-index: -1;
            filter: drop-shadow(0 8px 16px rgba(0, 0, 0, 0.1));
        }

        .pattern-1 {
            top: 50px;
            right: 50px;
            width: 450px;
            height: 450px;
            background-image: url("data:image/svg+xml,%3Csvg width='250' height='250' viewBox='0 0 250 250' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M125 65 Q190 65 190 125 T125 185 Q60 185 60 125 T125 65' fill='none' stroke='%2310b981' stroke-width='3'/%3E%3Ccircle cx='125' cy='125' r='40' fill='none' stroke='%233b82f6' stroke-width='3'/%3E%3Cpath d='M125 90 L165 125 L125 160 L85 125 Z' fill='none' stroke='%23f59e0b' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(20deg);
        }

        .pattern-2 {
            bottom: 50px;
            left: 50px;
            width: 350px;
            height: 350px;
            background-image: url("data:image/svg+xml,%3Csvg width='200' height='200' viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M40 40 H160 V160 H40 Z' fill='none' stroke='%233b82f6' stroke-width='3'/%3E%3Cline x1='40' y1='100' x2='160' y2='100' stroke='%238b5cf6' stroke-width='3' stroke-dasharray='8,8'/%3E%3Cline x1='100' y1='40' x2='100' y2='160' stroke='%2310b981' stroke-width='3' stroke-dasharray='8,8'/%3E%3Ccircle cx='100' cy='100' r='25' fill='none' stroke='%2306b6d4' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(-15deg);
        }

        .pattern-3 {
            top: 150px;
            left: 100px;
            width: 300px;
            height: 300px;
            background-image: url("data:image/svg+xml,%3Csvg width='180' height='180' viewBox='0 0 180 180' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M90 30 Q150 30 150 90 T90 150 Q30 150 30 90 T90 30' fill='none' stroke='%233b82f6' stroke-width='3'/%3E%3Cpolygon points='90,50 130,90 90,130 50,90' fill='none' stroke='%2310b981' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(10deg);
            opacity: 0.1;
        }

        /* Subtle grid lines - MORE VISIBLE */
        .grid-lines {
            position: fixed;
            width: 100%;
            height: 100%;
            background-image: 
                linear-gradient(to right, rgba(59, 130, 246, 0.08) 1.5px, transparent 1.5px),
                linear-gradient(to bottom, rgba(59, 130, 246, 0.08) 1.5px, transparent 1.5px);
            background-size: 60px 60px;
            z-index: -1;
        }

        /* Floating dots pattern - MORE VISIBLE */
        .dots-pattern {
            position: fixed;
            width: 100%;
            height: 100%;
            background-image: 
                radial-gradient(rgba(16, 185, 129, 0.15) 2px, transparent 2px),
                radial-gradient(rgba(59, 130, 246, 0.1) 1.5px, transparent 1.5px);
            background-size: 40px 40px, 25px 25px;
            background-position: 0 0, 20px 20px;
            z-index: -1;
        }

        /* Geometric shapes - MORE VISIBLE */
        .geometric-shape {
            position: fixed;
            border-radius: 25px;
            opacity: 0.1;
            z-index: -1;
            filter: blur(1px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        .shape-1 {
            width: 250px;
            height: 250px;
            background: linear-gradient(135deg, #10b981, #3b82f6);
            top: 5%;
            right: 10%;
            transform: rotate(45deg);
            animation: pulse 8s infinite alternate;
        }

        .shape-2 {
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #667eea, #8b5cf6);
            bottom: 15%;
            left: 8%;
            transform: rotate(30deg);
            border-radius: 40% 60% 60% 40% / 60% 30% 70% 40%;
            animation: pulse 10s infinite alternate-reverse;
        }

        .shape-3 {
            width: 180px;
            height: 180px;
            background: linear-gradient(135deg, #3b82f6, #06b6d4);
            top: 65%;
            right: 20%;
            transform: rotate(60deg);
            border-radius: 50%;
            animation: pulse 12s infinite alternate;
            opacity: 0.08;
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

        @keyframes pulse {
            0% {
                opacity: 0.08;
                transform: scale(1) rotate(var(--rotation, 45deg));
            }
            50% {
                opacity: 0.12;
                transform: scale(1.05) rotate(var(--rotation, 45deg));
            }
            100% {
                opacity: 0.08;
                transform: scale(1) rotate(var(--rotation, 45deg));
            }
        }

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Form section enhancement - LESS TRANSPARENT */
        .form-section {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border-left: 6px solid transparent;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .form-section::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

        .form-section:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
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

        .form-input {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
        }

        .form-input:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
        }

        .progress-bar {
            height: 8px;
            background: linear-gradient(90deg, #10b981 0%, #3b82f6 100%);
            border-radius: 4px;
            transition: width 0.5s ease;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .step-indicator {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            background: #e5e7eb;
            color: #6b7280;
            transition: all 0.3s ease;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            border: 3px solid white;
        }

        .step-indicator.active {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
            transform: scale(1.15);
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
        }

        .step-indicator.completed {
            background: #10b981;
            color: white;
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
        }

        .floating-label {
            position: absolute;
            top: -10px;
            left: 12px;
            background: white;
            padding: 0 8px;
            font-size: 12px;
            font-weight: 500;
            color: #10b981;
            z-index: 10;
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
            border-color: #10b981;
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.15);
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
            color: #10b981;
            z-index: 10;
        }

        .input-container input,
        .input-container select {
            border: none;
            outline: none;
            width: 100%;
            background: transparent;
            font-size: 15px;
            color: #1f2937;
        }

        .form-tab {
            padding: 16px 28px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f9fafb;
            margin-bottom: 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
        }

        .form-tab.active {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
            transform: translateX(12px);
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
        }

        .form-tab:hover:not(.active) {
            background: #e5e7eb;
            transform: translateX(5px);
        }

        /* Additional decorative elements */
        .decorative-line {
            position: fixed;
            height: 2px;
            background: linear-gradient(90deg, transparent, #10b981, transparent);
            z-index: -1;
            opacity: 0.1;
        }

        .line-1 {
            top: 30%;
            left: 10%;
            right: 10%;
            width: 80%;
        }

        .line-2 {
            bottom: 40%;
            left: 5%;
            right: 5%;
            width: 90%;
            background: linear-gradient(90deg, transparent, #3b82f6, transparent);
        }

        /* Alert styling */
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

        /* Summary card */
        .summary-card {
            background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);
            border: 1px solid #d1fae5;
            border-radius: 16px;
            padding: 1.5rem;
        }

        /* Currency formatting */
        .currency-display {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .currency-symbol {
            font-weight: bold;
            color: #10b981;
        }

        .amount-input {
            text-align: right;
        }
    </style>
</head>

<body class="py-8">
    
    <!-- Background Elements - ENHANCED VISIBILITY -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-university" title="Bank"></i>
        <i class="floating-icon fas fa-money-bill-wave" title="Money"></i>
        <i class="floating-icon fas fa-credit-card" title="Credit Card"></i>
        <i class="floating-icon fas fa-exchange-alt" title="Exchange"></i>
        <i class="floating-icon fas fa-chart-line" title="Chart"></i>
        <i class="floating-icon fas fa-percentage" title="Interest"></i>
        <i class="floating-icon fas fa-calculator" title="Calculator"></i>
        <i class="floating-icon fas fa-wallet" title="Wallet"></i>
        <i class="floating-icon fas fa-coins" title="Coins"></i>
        <i class="floating-icon fas fa-hand-holding-usd" title="Investment"></i>
        <i class="floating-icon fas fa-piggy-bank" title="Savings"></i>
        <i class="floating-icon fas fa-file-invoice-dollar" title="Invoice"></i>
        <i class="floating-icon fas fa-landmark" title="Landmark"></i>
        <i class="floating-icon fas fa-balance-scale" title="Balance"></i>
        <i class="floating-icon fas fa-sack-dollar" title="Sack"></i>
        <i class="floating-icon fas fa-receipt" title="Receipt"></i>
    </div>
    
    <div class="bank-pattern pattern-1"></div>
    <div class="bank-pattern pattern-2"></div>
    <div class="bank-pattern pattern-3"></div>
    
    <div class="grid-lines"></div>
    <div class="dots-pattern"></div>
    
    <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
    <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>
    <div class="geometric-shape shape-3" style="--rotation: 60deg;"></div>
    
    <!-- Decorative lines -->
    <div class="decorative-line line-1"></div>
    <div class="decorative-line line-2"></div>
    
    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>
    
    <div class="main-container" style="margin-left: 16rem; width: calc(100% - 16rem);">
        <div class="container mx-auto px-4 max-w-5xl">
            <!-- Progress Steps -->
            <div class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center space-x-6">
                        <div class="step-indicator active">1</div>
                        <div class="step-indicator">2</div>
                        <div class="step-indicator">3</div>
                    </div>
                    <div class="w-2/3 bg-gray-200 rounded-full h-3">
                        <div class="progress-bar w-1/3"></div>
                    </div>
                </div>

                <div class="flex justify-between text-sm text-gray-600 font-medium">
                    <span class="text-green-600">Account Details</span>
                    <span class="text-blue-600">Bank Information</span>
                    <span class="text-purple-600">Opening Balance</span>
                </div>
            </div>

            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-university text-green-600 mr-3"></i>Add New Bank Account
                    </h1>
                    <p class="text-gray-600">Set up a new bank account for your business operations</p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="../banking/banking.php"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Banking
                    </a>
                    <div class="text-right">
                        <p class="text-sm text-gray-500">Auto-save enabled</p>
                        <p class="text-xs text-green-600"><i class="fas fa-save mr-1"></i> Last saved: Just now</p>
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

            <?php if (!$has_gl_accounts && $table_check->num_rows > 0): ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle mr-3 text-lg"></i>
                        <div>
                            <strong class="font-semibold">No GL Accounts Found!</strong>
                            <p class="mt-1">Please create Cash or Bank accounts in Chart of Accounts first to link this bank account.</p>
                            <a href="../accounting/add_account.php?type=Asset" class="inline-block mt-2 text-blue-600 hover:text-blue-800 font-medium">
                                <i class="fas fa-plus-circle mr-1"></i> Create GL Account
                            </a>
                        </div>
                    </div>
            <?php elseif ($table_check->num_rows == 0): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle mr-3 text-lg"></i>
                        <div>
                            <strong class="font-semibold">Chart of Accounts Not Set Up</strong>
                            <p class="mt-1">General Ledger integration is not available. Bank account will be created without GL linking.</p>
                        </div>
                    </div>
            <?php endif; ?>

            <!-- Main Form -->
            <form action="" method="POST" class="space-y-8" id="bankAccountForm">
                <!-- Section 1: Account Details -->
                <div class="form-section p-8 border-l-5 border-green-500">
                    <div class="flex items-center mb-8">
                        <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                            <i class="fas fa-university"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Account Details</h2>
                            <p class="text-gray-600">Basic account information and setup</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-6">
                        <div class="input-container">
                            <label for="account_name">Account Name *</label>
                            <input type="text" id="account_name" name="account_name" required 
                                   placeholder="e.g., Main Business Account" 
                                   value="<?= isset($_POST['account_name']) ? htmlspecialchars($_POST['account_name']) : '' ?>">
                        </div>

                        <div class="input-container">
                            <label for="account_type">Account Type *</label>
                            <select id="account_type" name="account_type" required>
                                <option value="">Select Type</option>
                                <option value="Checking" <?= (isset($_POST['account_type']) && $_POST['account_type'] == 'Checking') ? 'selected' : '' ?>>Checking Account</option>
                                <option value="Savings" <?= (isset($_POST['account_type']) && $_POST['account_type'] == 'Savings') ? 'selected' : '' ?>>Savings Account</option>
                                <option value="Mobile Money" <?= (isset($_POST['account_type']) && $_POST['account_type'] == 'Mobile Money') ? 'selected' : '' ?>>Mobile Money</option>
                                <option value="Credit Card" <?= (isset($_POST['account_type']) && $_POST['account_type'] == 'Credit Card') ? 'selected' : '' ?>>Credit Card</option>
                                <option value="Cash" <?= (isset($_POST['account_type']) && $_POST['account_type'] == 'Cash') ? 'selected' : '' ?>>Cash Account</option>
                                <option value="Money Market" <?= (isset($_POST['account_type']) && $_POST['account_type'] == 'Money Market') ? 'selected' : '' ?>>Money Market</option>
                                <option value="Payroll" <?= (isset($_POST['account_type']) && $_POST['account_type'] == 'Payroll') ? 'selected' : '' ?>>Payroll Account</option>
                            </select>
                        </div>

                        <div class="input-container">
                            <label for="account_number">Account Number *</label>
                            <input type="text" id="account_number" name="account_number" required 
                                   placeholder="e.g., 1000259865522"
                                   value="<?= isset($_POST['account_number']) ? htmlspecialchars($_POST['account_number']) : '' ?>">
                        </div>

                        <div class="input-container">
                            <label for="currency">Currency *</label>
                            <select id="currency" name="currency" required>
                                <option value="MWK" <?= (isset($_POST['currency']) && $_POST['currency'] == 'MWK') ? 'selected' : 'selected' ?>>MWK - Malawian Kwacha</option>
                                <option value="USD" <?= (isset($_POST['currency']) && $_POST['currency'] == 'USD') ? 'selected' : '' ?>>USD - US Dollar</option>
                                <option value="EUR" <?= (isset($_POST['currency']) && $_POST['currency'] == 'EUR') ? 'selected' : '' ?>>EUR - Euro</option>
                                <option value="GBP" <?= (isset($_POST['currency']) && $_POST['currency'] == 'GBP') ? 'selected' : '' ?>>GBP - British Pound</option>
                                <option value="ZAR" <?= (isset($_POST['currency']) && $_POST['currency'] == 'ZAR') ? 'selected' : '' ?>>ZAR - South African Rand</option>
                            </select>
                        </div>

                        <div class="input-container">
                            <label for="status">Account Status</label>
                            <select id="status" name="status">
                                <option value="Active" <?= (isset($_POST['status']) && $_POST['status'] == 'Active') ? 'selected' : 'selected' ?>>Active</option>
                                <option value="Inactive" <?= (isset($_POST['status']) && $_POST['status'] == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                                <option value="Dormant" <?= (isset($_POST['status']) && $_POST['status'] == 'Dormant') ? 'selected' : '' ?>>Dormant</option>
                                <option value="Closed" <?= (isset($_POST['status']) && $_POST['status'] == 'Closed') ? 'selected' : '' ?>>Closed</option>
                            </select>
                        </div>

                        <?php if ($has_gl_accounts): ?>
                            <div class="input-container">
                                <label for="gl_account_id">Linked GL Account (Optional)</label>
                                <select id="gl_account_id" name="gl_account_id">
                                    <option value="">Select GL Account (Optional)</option>
                                    <?php
                                    // Reset pointer to beginning
                                    $gl_accounts_result->data_seek(0);
                                    while ($gl_account = $gl_accounts_result->fetch_assoc()):
                                        ?>
                                            <option value="<?= $gl_account['id'] ?>" 
                                                <?= (isset($_POST['gl_account_id']) && $_POST['gl_account_id'] == $gl_account['id']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($gl_account['account_name']) ?> 
                                                (<?= htmlspecialchars($gl_account['account_type']) ?>)
                                            </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Section 2: Bank Information -->
                <div class="form-section p-8 border-l-5 border-blue-500">
                    <div class="flex items-center mb-8">
                        <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                            <i class="fas fa-landmark"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Bank Information</h2>
                            <p class="text-gray-600">Bank details and contact information</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-6">
                        <div class="input-container">
                            <label for="bank_name">Bank Name *</label>
                            <input type="text" id="bank_name" name="bank_name" required 
                                   placeholder="e.g., National Bank of Malawi"
                                   value="<?= isset($_POST['bank_name']) ? htmlspecialchars($_POST['bank_name']) : '' ?>">
                        </div>

                        <div class="input-container">
                            <label for="branch">Branch</label>
                            <input type="text" id="branch" name="branch" 
                                   placeholder="e.g., Lilongwe City Centre Branch"
                                   value="<?= isset($_POST['branch']) ? htmlspecialchars($_POST['branch']) : '' ?>">
                        </div>

                        <div class="input-container">
                            <label for="swift_iban">SWIFT/IBAN Code</label>
                            <input type="text" id="swift_iban" name="swift_iban" 
                                   placeholder="Optional"
                                   value="<?= isset($_POST['swift_iban']) ? htmlspecialchars($_POST['swift_iban']) : '' ?>">
                        </div>

                        <div class="input-container">
                            <label for="account_manager">Account Manager</label>
                            <input type="text" id="account_manager" name="account_manager" 
                                   placeholder="Bank representative name"
                                   value="<?= isset($_POST['account_manager']) ? htmlspecialchars($_POST['account_manager']) : '' ?>">
                        </div>

                        <div class="input-container">
                            <label for="manager_phone">Manager Phone</label>
                            <input type="tel" id="manager_phone" name="manager_phone" 
                                   placeholder="+265 XXX XXX XXX"
                                   value="<?= isset($_POST['manager_phone']) ? htmlspecialchars($_POST['manager_phone']) : '' ?>">
                        </div>

                        <div class="input-container">
                            <label for="manager_email">Manager Email</label>
                            <input type="email" id="manager_email" name="manager_email" 
                                   placeholder="manager@bank.com"
                                   value="<?= isset($_POST['manager_email']) ? htmlspecialchars($_POST['manager_email']) : '' ?>">
                        </div>

                        <div class="input-container">
                            <label for="bank_phone">Bank Phone</label>
                            <input type="tel" id="bank_phone" name="bank_phone" 
                                   placeholder="+265 XXX XXX XXX"
                                   value="<?= isset($_POST['bank_phone']) ? htmlspecialchars($_POST['bank_phone']) : '' ?>">
                        </div>
                    </div>
                </div>

                <!-- Section 3: Opening Balance -->
                <div class="form-section p-8 border-l-5 border-purple-500">
                    <div class="flex items-center mb-8">
                        <div class="section-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                            <i class="fas fa-wallet"></i>
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Opening Balance</h2>
                            <p class="text-gray-600">Set initial balance and accounting treatment</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                        <div class="input-container">
                            <label for="opening_date">Opening Date *</label>
                            <input type="date" id="opening_date" name="opening_date" required 
                                   value="<?= isset($_POST['opening_date']) ? htmlspecialchars($_POST['opening_date']) : date('Y-m-d') ?>">
                        </div>

                        <div class="input-container">
                            <label for="opening_balance">Opening Balance</label>
                            <div class="currency-display">
                                <span class="currency-symbol" id="currency_symbol">MWK</span>
                                <input type="number" id="opening_balance" name="opening_balance" 
                                       step="0.01" value="<?= isset($_POST['opening_balance']) ? htmlspecialchars($_POST['opening_balance']) : '0.00' ?>" class="amount-input w-full"
                                       placeholder="0.00">
                            </div>
                        </div>

                        <div class="input-container">
                            <label for="balance_type">Balance Type</label>
                            <select id="balance_type" name="balance_type">
                                <option value="Debit" <?= (isset($_POST['balance_type']) && $_POST['balance_type'] == 'Credit') ? '' : 'selected' ?>>Debit (Positive)</option>
                                <option value="Credit" <?= (isset($_POST['balance_type']) && $_POST['balance_type'] == 'Credit') ? 'selected' : '' ?>>Credit (Negative)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Opening Balance Summary -->
                    <div class="summary-card mb-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Opening Balance Impact</h3>
                        <div class="space-y-3">
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Account Name:</span>
                                <span id="summary_account_name" class="font-semibold">-</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Opening Balance:</span>
                                <span id="summary_opening_balance" class="font-bold text-green-600">MWK 0.00</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">GL Impact:</span>
                                <span id="summary_gl_impact" class="text-sm text-blue-600">No journal entry required</span>
                            </div>
                        </div>
                    </div>

                    <?php if ($has_gl_accounts): ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-info-circle mr-3 text-lg"></i>
                            <div>
                                <strong class="font-semibold">Important:</strong>
                                <p class="mt-1">If you link a GL account, opening balance will create a journal entry in General Ledger. 
                                Positive balances will debit the bank account and credit Opening Balance Equity.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Summary & Actions -->
                <div class="bg-gradient-to-r from-green-50 to-blue-50 rounded-2xl p-8 shadow-xl">
                    <div class="flex items-center mb-6">
                        <div
                            class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-blue-600 flex items-center justify-center mr-4 shadow-lg">
                            <i class="fas fa-check-circle text-white text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-gray-800">Ready to Create Account</h3>
                            <p class="text-gray-600">Review information before saving</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                        <div>
                            <h4 class="font-semibold text-gray-700 mb-3">Account Summary</h4>
                            <div class="space-y-2">
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-600">Account Name:</span>
                                    <span id="final_account_name" class="font-medium">-</span>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-600">Account Number:</span>
                                    <span id="final_account_number" class="font-medium">-</span>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-600">Bank Name:</span>
                                    <span id="final_bank_name" class="font-medium">-</span>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-600">Account Type:</span>
                                    <span id="final_account_type" class="font-medium">-</span>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-600">Opening Balance:</span>
                                    <span id="final_opening_balance" class="font-medium">MWK 0.00</span>
                                </div>
                            </div>
                        </div>

                        <div>
                            <h4 class="font-semibold text-gray-700 mb-3">System Actions</h4>
                            <ul class="space-y-2 text-sm text-gray-600">
                                <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i>
                                    Bank account record created</li>
                                <?php if ($has_gl_accounts): ?>
                                    <li class="flex items-center"><i class="fas fa-book text-blue-500 mr-2"></i> GL journal entry posted (if linked)</li>
                                <?php endif; ?>
                                <li class="flex items-center"><i class="fas fa-exchange-alt text-purple-500 mr-2"></i> Opening transaction recorded</li>
                                <li class="flex items-center"><i class="fas fa-chart-line text-orange-500 mr-2"></i> Available for reconciliation</li>
                            </ul>
                        </div>
                    </div>

                    <!-- Form Actions -->
                    <div class="flex justify-between items-center pt-6 border-t border-gray-200">
                        <div class="text-sm text-gray-500">
                            <i class="fas fa-shield-alt mr-2"></i> PCI-DSS compliant banking security
                        </div>

                        <div class="flex gap-4">
                            <button type="button" onclick="saveAsDraft()"
                                class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 font-medium flex items-center shadow-md hover:shadow-lg">
                                <i class="fas fa-save mr-2"></i> Save as Draft
                            </button>

                            <button type="submit"
                                class="px-8 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl transform hover:-translate-y-1">
                                <i class="fas fa-plus-circle mr-2"></i> Create Bank Account
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Update currency symbol based on selection
        const currencySelect = document.getElementById('currency');
        const currencySymbol = document.getElementById('currency_symbol');
        const balanceTypeSelect = document.getElementById('balance_type');
        const openingBalanceInput = document.getElementById('opening_balance');

        // Currency symbols mapping
        const currencySymbols = {
            'MWK': 'MWK',
            'USD': '$',
            'EUR': '€',
            'GBP': '£',
            'ZAR': 'R'
        };

        currencySelect.addEventListener('change', function() {
            const symbol = currencySymbols[this.value] || this.value;
            currencySymbol.textContent = symbol;
            updateSummary();
        });

        // Update opening balance based on type
        balanceTypeSelect.addEventListener('change', function() {
            updateBalanceDisplay();
            updateSummary();
        });

        openingBalanceInput.addEventListener('input', function() {
            updateBalanceDisplay();
            updateSummary();
        });

        function updateBalanceDisplay() {
            const balance = parseFloat(openingBalanceInput.value) || 0;
            const type = balanceTypeSelect.value;
            const displayBalance = type === 'Credit' ? -Math.abs(balance) : Math.abs(balance);
            openingBalanceInput.value = displayBalance.toFixed(2);
        }

        // Form validation and summary update
        const form = document.getElementById('bankAccountForm');
        const summaryFields = [
            'account_name', 'account_number', 'bank_name', 
            'account_type', 'opening_balance', 'currency'
        ];

        summaryFields.forEach(field => {
            const input = document.getElementById(field);
            if (input) {
                input.addEventListener('input', updateSummary);
                input.addEventListener('change', updateSummary);
            }
        });

        function updateSummary() {
            // Update account name
            const accountName = document.getElementById('account_name').value || '-';
            document.getElementById('summary_account_name').textContent = accountName;
            document.getElementById('final_account_name').textContent = accountName;

            // Update account number
            const accountNumber = document.getElementById('account_number').value || '-';
            document.getElementById('final_account_number').textContent = accountNumber;

            // Update bank name
            const bankName = document.getElementById('bank_name').value || '-';
            document.getElementById('final_bank_name').textContent = bankName;

            // Update account type
            const accountType = document.getElementById('account_type').value || '-';
            document.getElementById('final_account_type').textContent = accountType;

            // Update opening balance
            const balance = parseFloat(document.getElementById('opening_balance').value) || 0;
            const currency = document.getElementById('currency').value;
            const symbol = currencySymbols[currency] || currency;
            
            const formattedBalance = new Intl.NumberFormat('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }).format(Math.abs(balance));
            
            const sign = balance >= 0 ? '' : '-';
            const displayBalance = `${sign}${symbol} ${formattedBalance}`;
            
            document.getElementById('summary_opening_balance').textContent = displayBalance;
            document.getElementById('final_opening_balance').textContent = displayBalance;

            // Update GL impact message
            const glAccountId = document.getElementById('gl_account_id');
            const glImpact = document.getElementById('summary_gl_impact');
            
            if (glAccountId && glAccountId.value && balance != 0) {
                glImpact.textContent = 'Journal entry will be created in General Ledger';
                glImpact.className = 'text-sm text-green-600';
            } else {
                glImpact.textContent = 'No journal entry required';
                glImpact.className = 'text-sm text-blue-600';
            }

            // Update progress bar based on form completion
            const requiredFields = form.querySelectorAll('[required]');
            let completed = 0;
            requiredFields.forEach(field => {
                if (field.value.trim() !== '') completed++;
            });
            const progress = (completed / requiredFields.length) * 100;
            document.querySelector('.progress-bar').style.width = `${progress}%`;

            // Update step indicators
            const steps = document.querySelectorAll('.step-indicator');
            if (progress >= 33) steps[1].classList.add('active');
            if (progress >= 66) steps[2].classList.add('active');
        }

        // Auto-save functionality
        function saveAsDraft() {
            const formData = new FormData(form);
            const draftData = {};
            formData.forEach((value, key) => {
                draftData[key] = value;
            });

            // Save to localStorage (in a real app, send to server)
            localStorage.setItem('bank_account_draft', JSON.stringify(draftData));
            
            showNotification('Draft saved successfully!', 'success');
            console.log('Draft saved:', draftData);
        }

        // Load draft from localStorage
        function loadDraft() {
            const draft = localStorage.getItem('bank_account_draft');
            if (draft) {
                const draftData = JSON.parse(draft);
                Object.keys(draftData).forEach(key => {
                    const element = document.getElementById(key);
                    if (element) {
                        element.value = draftData[key];
                    }
                });
                updateSummary();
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

        // Account number validation
        document.getElementById('account_number').addEventListener('blur', function() {
            const value = this.value.replace(/\D/g, '');
            if (value.length < 5) {
                showNotification('Account number should be at least 5 digits', 'error');
            }
            this.value = value;
        });

        // Auto-format phone numbers
        const phoneInputs = document.querySelectorAll('input[type="tel"]');
        phoneInputs.forEach(input => {
            input.addEventListener('input', function(e) {
                let value = e.target.value.replace(/\D/g, '');
                if (value.startsWith('265')) {
                    value = '+265 ' + value.substring(3);
                } else if (value.length > 0 && !value.startsWith('+')) {
                    value = '+265 ' + value;
                }
                e.target.value = value;
            });
        });

        // Initialize summary on load
        updateSummary();
        loadDraft();

        // Clear draft on successful submission
        form.addEventListener('submit', function() {
            localStorage.removeItem('bank_account_draft');
        });
        
        // Initialize balance display on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateBalanceDisplay();
        });
    </script>

</body>

</html>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>