<?php
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

// Use absolute path based on __DIR__
require_once __DIR__ . '/../../includes/db_connect.php';

// Debug: Check if we have a database connection - log error instead of displaying to user
if (!$conn) {
    error_log("Banking error: Database connection failed in banking.php");
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "dashboard/dashboard.php?error=db");
    exit;
}

// Get user info
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_result = $stmt->get_result();
$user = $user_result->fetch_assoc();

// Get total bank accounts
$stmt = $conn->prepare("SELECT COUNT(*) as total, SUM(balance) as total_balance FROM bank_accounts WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$account_result = $stmt->get_result();
$account_stats = $account_result->fetch_assoc();

// Get recent transactions
$stmt = $conn->prepare("SELECT 
    bt.*, 
    ba.account_name,
    ba.account_number,
    bt.transaction_type,
    CASE 
        WHEN bt.transaction_type IN ('Deposit', 'Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund') THEN 'IN'
        WHEN bt.transaction_type IN ('Withdrawal', 'Fee', 'Supplier Payment', 'Salary Payment', 'Loan Repayment', 'Bank Charges', 'Tax Payment') THEN 'OUT'
        ELSE 'OTHER'
    END as flow
    FROM bank_transactions bt
    JOIN bank_accounts ba ON bt.bank_account_id = ba.id
    WHERE ba.user_id = ?
    ORDER BY bt.transaction_date DESC, bt.created_at DESC
    LIMIT 10");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$transactions_result = $stmt->get_result();

// Get bank accounts list
$stmt = $conn->prepare("SELECT * FROM bank_accounts WHERE user_id = ? ORDER BY account_name");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$accounts_result = $stmt->get_result();

// Check if bank_transactions table exists with proper structure
$check_table = $conn->query("SHOW TABLES LIKE 'bank_transactions'");
if ($check_table->num_rows == 0) {
    // Create bank_transactions table with user_id column
    $create_table = "CREATE TABLE IF NOT EXISTS `bank_transactions` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL DEFAULT 0,
        `bank_account_id` int(11) NOT NULL,
        `transaction_date` date NOT NULL,
        `description` varchar(255) NOT NULL,
        `reference` varchar(100) DEFAULT NULL,
        `amount` decimal(15,2) NOT NULL,
        `transaction_type` enum('Deposit','Withdrawal','Transfer','Fee','Interest','Adjustment','Customer Payment','Supplier Payment','Salary Payment','Loan Disbursement','Loan Repayment','Refund','Bank Charges','Tax Payment') NOT NULL,
        `status` enum('Pending','Cleared','Reconciled','Void') DEFAULT 'Pending',
        `category` varchar(100) DEFAULT NULL,
        `payee_payer` varchar(255) DEFAULT NULL,
        `cheque_number` varchar(50) DEFAULT NULL,
        `gl_journal_id` int(11) DEFAULT NULL,
        `reconciliation_id` int(11) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `user_id` (`user_id`),
        KEY `bank_account_id` (`bank_account_id`),
        KEY `transaction_date` (`transaction_date`),
        KEY `status` (`status`),
        KEY `gl_journal_id` (`gl_journal_id`),
        KEY `reconciliation_id` (`reconciliation_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
    $conn->query($create_table);
}

// Check if bank_reconciliations table exists
$check_table = $conn->query("SHOW TABLES LIKE 'bank_reconciliations'");
if ($check_table->num_rows == 0) {
    // Create bank_reconciliations table with user_id column
    $create_table = "CREATE TABLE IF NOT EXISTS `bank_reconciliations` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL DEFAULT 0,
        `bank_account_id` int(11) NOT NULL,
        `statement_date` date NOT NULL,
        `statement_balance` decimal(15,2) NOT NULL,
        `ending_balance` decimal(15,2) NOT NULL,
        `reconciled_by` int(11) NOT NULL,
        `status` enum('Draft','Completed','Locked') DEFAULT 'Draft',
        `notes` text DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `user_id` (`user_id`),
        KEY `bank_account_id` (`bank_account_id`),
        KEY `statement_date` (`statement_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
    $conn->query($create_table);
}

// Calculate monthly summary
$current_month = date('Y-m');
$stmt = $conn->prepare("SELECT 
    SUM(CASE WHEN bt.transaction_type IN ('Deposit', 'Transfer', 'Interest', 'Customer Payment', 'Loan Disbursement', 'Refund') THEN bt.amount ELSE 0 END) as total_income,
    SUM(CASE WHEN bt.transaction_type IN ('Withdrawal', 'Fee', 'Supplier Payment', 'Salary Payment', 'Loan Repayment', 'Bank Charges', 'Tax Payment') THEN bt.amount ELSE 0 END) as total_expense
    FROM bank_transactions bt
    JOIN bank_accounts ba ON bt.bank_account_id = ba.id
    WHERE ba.user_id = ? 
    AND DATE_FORMAT(bt.transaction_date, '%Y-%m') = ?
    AND bt.status != 'Void'");
$stmt->bind_param("is", $user_id, $current_month);
$stmt->execute();
$monthly_result = $stmt->get_result();
$monthly_stats = $monthly_result->fetch_assoc();

// Get pending transaction count
$stmt = $conn->prepare("SELECT COUNT(*) as pending_count FROM bank_transactions bt
    JOIN bank_accounts ba ON bt.bank_account_id = ba.id
    WHERE ba.user_id = ? AND bt.status = 'Pending'");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$pending_result = $stmt->get_result();
$pending_stats = $pending_result->fetch_assoc();

$page_title = "Banking Dashboard - AccuFlow";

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

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
            margin: 0;
            padding: 0;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            height: 100%;
            overflow: auto;
        }

        /* Banking-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3Cpath d='M30 60 L90 60 M60 30 L60 90' stroke='%233b82f6' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Banking Icons - Fixed for sidebar */
        .floating-icons {
            position: fixed;
            width: calc(100% - 16rem);
            height: 100%;
            pointer-events: none;
            z-index: -1;
            top: 0;
            left: 16rem;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.15;
            color: #10b981;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
            pointer-events: none;
            z-index: -1;
        }

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 5%;
            animation-delay: 0s;
            color: #10b981;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 10%;
            animation-delay: -3s;
            color: #3b82f6;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 8%;
            animation-delay: -5s;
            color: #8b5cf6;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 12%;
            animation-delay: -7s;
            color: #f59e0b;
            font-size: 2.6rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 6%;
            animation-delay: -9s;
            color: #ef4444;
            font-size: 3rem;
        }

        .floating-icon:nth-child(6) {
            top: 55%;
            left: 12%;
            animation-delay: -11s;
            color: #06b6d4;
            font-size: 2.7rem;
        }

        /* Geometric shapes - Fixed for sidebar */
        .geometric-shape {
            position: fixed;
            border-radius: 25px;
            opacity: 0.1;
            z-index: -1;
            filter: blur(1px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            pointer-events: none;
        }

        .shape-1 {
            width: 250px;
            height: 250px;
            background: linear-gradient(135deg, #10b981, #3b82f6);
            top: 5%;
            right: calc(10% - 16rem);
            transform: rotate(45deg);
            animation: pulse 8s infinite alternate;
        }

        .shape-2 {
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #8b5cf6, #ec4899);
            bottom: 15%;
            left: calc(8% - 16rem);
            transform: rotate(30deg);
            border-radius: 40% 60% 60% 40% / 60% 30% 70% 40%;
            animation: pulse 10s infinite alternate-reverse;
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

        /* Main container - Updated for sidebar */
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

        .type-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .type-asset {
            background: rgba(16, 185, 129, 0.15);
            color: #047857;
        }

        .type-liability {
            background: rgba(239, 68, 68, 0.15);
            color: #dc2626;
        }

        .type-equity {
            background: rgba(59, 130, 246, 0.15);
            color: #1d4ed8;
        }

        .type-income {
            background: rgba(168, 85, 247, 0.15);
            color: #7c3aed;
        }

        .type-expense {
            background: rgba(245, 158, 11, 0.15);
            color: #d97706;
        }

        .balance-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .balance-debit {
            background: rgba(16, 185, 129, 0.15);
            color: #047857;
        }

        .balance-credit {
            background: rgba(239, 68, 68, 0.15);
            color: #dc2626;
        }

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
        }

        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
        }

        .stat-card {
            transition: all 0.3s ease;
            border: 2px solid transparent;
            position: relative;
            z-index: 10;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: #667eea;
            box-shadow: 0 20px 40px rgba(102, 126, 234, 0.2);
        }

        .search-input {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
        }

        .search-input:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
        }

        .filter-tag {
            padding: 8px 16px;
            border-radius: 25px;
            background: rgba(102, 126, 234, 0.1);
            color: #667eea;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .filter-tag:hover {
            background: rgba(102, 126, 234, 0.2);
            transform: translateY(-2px);
        }

        .filter-tag.active {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }

        .account-row {
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }

        .account-row:hover {
            transform: translateX(5px);
            background: rgba(102, 126, 234, 0.05);
            border-left-color: #667eea;
        }

        .tooltip {
            position: relative;
            cursor: help;
        }

        .tooltip-text {
            visibility: hidden;
            width: 200px;
            background: #1f2937;
            color: white;
            text-align: center;
            border-radius: 6px;
            padding: 8px;
            position: absolute;
            z-index: 1000;
            bottom: 125%;
            left: 50%;
            transform: translateX(-50%);
            opacity: 0;
            transition: opacity 0.3s;
            font-size: 12px;
        }

        .tooltip:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }

        /* Banking specific styles */
        .bank-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
            z-index: 10;
        }

        .bank-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .bank-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), transparent);
            border-radius: 0 20px 0 0;
            z-index: -1;
        }

        .quick-action-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 16px 24px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            transition: all 0.3s ease;
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.3);
            cursor: pointer;
            text-decoration: none;
            position: relative;
            z-index: 10;
        }

        .quick-action-btn:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(102, 126, 234, 0.4);
            text-decoration: none;
            color: white;
        }

        .transaction-item {
            padding: 16px;
            border-radius: 12px;
            background: white;
            margin-bottom: 8px;
            transition: all 0.2s ease;
            border-left: 4px solid transparent;
            position: relative;
            z-index: 10;
        }

        .transaction-item:hover {
            background: #f9fafb;
            transform: translateX(5px);
        }

        .transaction-income {
            border-left-color: #10b981;
        }

        .transaction-expense {
            border-left-color: #ef4444;
        }

        .account-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 16px;
            padding: 24px;
            position: relative;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
            z-index: 10;
        }

        .account-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 1px, transparent 1px);
            background-size: 20px 20px;
            opacity: 0.3;
            z-index: -1;
        }

        .account-card a {
            position: relative;
            z-index: 20;
            cursor: pointer;
        }

        .account-card .view-btn,
        .account-card .edit-btn {
            background: rgba(255, 255, 255, 0.2) !important;
            backdrop-filter: blur(10px);
        }

        .account-card .view-btn:hover,
        .account-card .edit-btn:hover {
            background: rgba(255, 255, 255, 0.3) !important;
        }

        .form-input {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
        }

        .form-input:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
        }

        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
            z-index: 10;
        }

        /* Badge */
        .badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .badge-success {
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
        }

        .badge-warning {
            background: rgba(245, 158, 11, 0.1);
            color: #f59e0b;
        }

        .badge-danger {
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
        }

        .badge-info {
            background: rgba(59, 130, 246, 0.1);
            color: #3b82f6;
        }

        .tab-button {
            padding: 12px 24px;
            border-radius: 12px;
            background: #f9fafb;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-right: 8px;
            font-weight: 500;
            position: relative;
            z-index: 10;
        }

        .tab-button.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
        }

        .tab-button:hover:not(.active) {
            background: #e5e7eb;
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
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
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
            color: #667eea;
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

        .reconciliation-status {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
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

        .status-void {
            background: rgba(107, 114, 128, 0.1);
            color: #4b5563;
        }

        /* Fix for clickable elements */
        .clickable {
            position: relative;
            z-index: 20 !important;
            cursor: pointer;
        }

        .btn {
            position: relative;
            z-index: 20 !important;
            cursor: pointer !important;
        }

        /* Fix background elements to be truly behind content */
        .background-elements {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 0;
        }

        /* Ensure all interactive elements have proper z-index */
        a,
        button,
        .btn,
        .tab-button,
        .quick-action-btn,
        .transaction-item {
            position: relative;
            z-index: 20;
        }

        /* Fix for buttons in account cards */
        .account-card>div>div:last-child a {
            position: relative;
            z-index: 30 !important;
            pointer-events: auto !important;
        }

        /* Make sure buttons are clickable */
        .bg-blue-500,
        .bg-green-500,
        .bg-red-500,
        .bg-yellow-500,
        .bg-purple-500 {
            position: relative;
            z-index: 20 !important;
            cursor: pointer !important;
        }

        /* Remove pointer-events from background decorative elements */
        body::before,
        .floating-icons,
        .geometric-shape,
        .bank-card::before,
        .account-card::before {
            pointer-events: none !important;
        }
    </style>
</head>

<body>

    <!-- Background Elements -->
    <div class="background-elements">
        <div class="floating-icons">
            <i class="floating-icon fas fa-university" title="Bank"></i>
            <i class="floating-icon fas fa-money-bill-wave" title="Money"></i>
            <i class="floating-icon fas fa-credit-card" title="Credit Card"></i>
            <i class="floating-icon fas fa-exchange-alt" title="Exchange"></i>
            <i class="floating-icon fas fa-chart-line" title="Chart"></i>
            <i class="floating-icon fas fa-percentage" title="Interest"></i>
        </div>

        <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
        <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>
    </div>

    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-university text-green-600 mr-3"></i>Banking Module
                    </h1>
                    <p class="text-gray-600">Manage bank accounts, transactions, reconciliations, and cash flow</p>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="text-right">
                        <p class="text-sm text-gray-500">Last updated: Just now</p>
                        <p class="text-xs text-green-600"><i class="fas fa-sync-alt mr-1"></i> Auto-refresh enabled</p>
                    </div>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-500 text-sm mb-1">Total Balance</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                MWK <?= number_format($account_stats['total_balance'] ?? 0, 2) ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-green-100 flex items-center justify-center">
                            <i class="fas fa-wallet text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <p class="text-sm text-gray-600">Across <?= $account_stats['total'] ?? 0 ?> account(s)</p>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-500 text-sm mb-1">Monthly Income</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                MWK <?= number_format($monthly_stats['total_income'] ?? 0, 2) ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-blue-100 flex items-center justify-center">
                            <i class="fas fa-arrow-down text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <p class="text-sm text-gray-600"><?= date('F Y') ?></p>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-500 text-sm mb-1">Monthly Expenses</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                MWK <?= number_format($monthly_stats['total_expense'] ?? 0, 2) ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-red-100 flex items-center justify-center">
                            <i class="fas fa-arrow-up text-red-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <p class="text-sm text-gray-600"><?= date('F Y') ?></p>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-500 text-sm mb-1">Pending Transactions</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?= $pending_stats['pending_count'] ?? 0 ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-yellow-100 flex items-center justify-center">
                            <i class="fas fa-clock text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <p class="text-sm text-gray-600">Awaiting clearance</p>
                    </div>
                </div>
            </div>

            <!-- Main Content -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left Column: Accounts & Quick Actions -->
                <div class="lg:col-span-1">
                    <!-- Bank Accounts -->
                    <div class="bank-card p-6 mb-6">
                        <div class="flex items-center justify-between mb-6">
                            <h2 class="text-xl font-bold text-gray-800">Bank Accounts</h2>
                            <a href="add_bank_account.php"
                                class="px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-all flex items-center btn clickable">
                                <i class="fas fa-plus mr-2"></i> Add Account
                            </a>
                        </div>

                        <div class="space-y-4">
                            <?php if ($accounts_result->num_rows > 0): ?>
                                <?php while ($account = $accounts_result->fetch_assoc()): ?>
                                    <div class="account-card">
                                        <div class="flex items-center justify-between mb-4">
                                            <div>
                                                <h3 class="font-bold text-lg"><?= htmlspecialchars($account['account_name']) ?>
                                                </h3>
                                                <p class="text-sm opacity-90"><?= htmlspecialchars($account['account_type']) ?>
                                                </p>
                                            </div>
                                            <div class="text-right">
                                                <span class="badge badge-success">Active</span>
                                            </div>
                                        </div>
                                        <div class="mb-4">
                                            <p class="text-sm opacity-90 mb-1">Account No:
                                                ••••<?= substr($account['account_number'], -4) ?></p>
                                            <p class="text-sm opacity-90">Currency:
                                                <?= htmlspecialchars($account['currency']) ?>
                                            </p>
                                        </div>
                                        <div class="flex items-center justify-between">
                                            <h4 class="text-2xl font-bold">MWK <?= number_format($account['balance'], 2) ?></h4>
                                            <div class="flex space-x-2">
                                                <a href="view_bank_account.php?id=<?= $account['id'] ?>"
                                                    class="p-2 bg-white bg-opacity-20 rounded-lg hover:bg-opacity-30 view-btn clickable"
                                                    title="View Account">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="edit_bank_account.php?id=<?= $account['id'] ?>"
                                                    class="p-2 bg-white bg-opacity-20 rounded-lg hover:bg-opacity-30 edit-btn clickable"
                                                    title="Edit Account">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <div class="text-center py-8">
                                    <i class="fas fa-university text-4xl text-gray-300 mb-4"></i>
                                    <p class="text-gray-500">No bank accounts found</p>
                                    <a href="add_bank_account.php"
                                        class="mt-4 px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-all inline-block btn clickable">
                                        Add Your First Account
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="bank-card p-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Quick Actions</h2>
                        <div class="grid grid-cols-2 gap-4">
                            <a href="record_deposit.php" class="quick-action-btn clickable">
                                <div>
                                    <i class="fas fa-arrow-down text-2xl mb-2"></i>
                                    <p class="font-medium">Record Deposit</p>
                                </div>
                            </a>
                            <a href="record_withdrawal.php" class="quick-action-btn clickable"
                                style="background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);">
                                <div>
                                    <i class="fas fa-arrow-up text-2xl mb-2"></i>
                                    <p class="font-medium">Record Withdrawal</p>
                                </div>
                            </a>
                            <a href="record_transfer.php" class="quick-action-btn clickable"
                                style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);">
                                <div>
                                    <i class="fas fa-exchange-alt text-2xl mb-2"></i>
                                    <p class="font-medium">Bank Transfer</p>
                                </div>
                            </a>
                            <a href="reconcile.php" class="quick-action-btn clickable"
                                style="background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);">
                                <div>
                                    <i class="fas fa-check-double text-2xl mb-2"></i>
                                    <p class="font-medium">Reconcile</p>
                                </div>
                            </a>
                            <a href="import_statement.php" class="quick-action-btn clickable"
                                style="background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);">
                                <div>
                                    <i class="fas fa-file-import text-2xl mb-2"></i>
                                    <p class="font-medium">Import Statement</p>
                                </div>
                            </a>
                            <a href="bank_reports.php" class="quick-action-btn clickable"
                                style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
                                <div>
                                    <i class="fas fa-chart-bar text-2xl mb-2"></i>
                                    <p class="font-medium">Reports</p>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Transactions & Charts -->
                <div class="lg:col-span-2">
                    <!-- Recent Transactions -->
                    <div class="bank-card p-6 mb-6">
                        <div class="flex items-center justify-between mb-6">
                            <h2 class="text-xl font-bold text-gray-800">Recent Transactions</h2>
                            <div class="flex space-x-2">
                                <a href="transactions.php"
                                    class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-all flex items-center btn clickable">
                                    <i class="fas fa-list mr-2"></i> View All
                                </a>
                                <a href="add_transaction.php"
                                    class="px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-all flex items-center btn clickable">
                                    <i class="fas fa-plus mr-2"></i> Add Transaction
                                </a>
                            </div>
                        </div>

                        <!-- Tabs -->
                        <div class="flex mb-6 overflow-x-auto">
                            <div class="tab-button active clickable" onclick="changeTab('all')">All</div>
                            <div class="tab-button clickable" onclick="changeTab('income')">Income</div>
                            <div class="tab-button clickable" onclick="changeTab('expense')">Expense</div>
                            <div class="tab-button clickable" onclick="changeTab('pending')">Pending</div>
                            <div class="tab-button clickable" onclick="changeTab('cleared')">Cleared</div>
                            <div class="tab-button clickable" onclick="changeTab('reconciled')">Reconciled</div>
                        </div>

                        <div id="transactionsList">
                            <?php if ($transactions_result && $transactions_result->num_rows > 0): ?>
                                <?php while ($transaction = $transactions_result->fetch_assoc()): ?>
                                    <div
                                        class="transaction-item <?= $transaction['flow'] == 'IN' ? 'transaction-income' : 'transaction-expense' ?>">
                                        <div class="flex items-center justify-between">
                                            <div class="flex items-center">
                                                <div
                                                    class="w-10 h-10 rounded-full <?= $transaction['flow'] == 'IN' ? 'bg-green-100' : 'bg-red-100' ?> flex items-center justify-center mr-4">
                                                    <i
                                                        class="fas <?= $transaction['flow'] == 'IN' ? 'fa-arrow-down text-green-600' : 'fa-arrow-up text-red-600' ?>"></i>
                                                </div>
                                                <div>
                                                    <h4 class="font-medium text-gray-800">
                                                        <?= htmlspecialchars($transaction['description']) ?>
                                                    </h4>
                                                    <p class="text-sm text-gray-600">
                                                        <?= htmlspecialchars($transaction['account_name']) ?> •
                                                        <?= htmlspecialchars($transaction['transaction_type']) ?> •
                                                        <?= date('M d, Y', strtotime($transaction['transaction_date'])) ?>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <p
                                                    class="font-bold <?= $transaction['flow'] == 'IN' ? 'text-green-600' : 'text-red-600' ?>">
                                                    <?= $transaction['flow'] == 'IN' ? '+' : '-' ?>MWK
                                                    <?= number_format($transaction['amount'], 2) ?>
                                                </p>
                                                <span
                                                    class="reconciliation-status status-<?= strtolower($transaction['status']) ?>">
                                                    <?= $transaction['status'] ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <div class="text-center py-8">
                                    <i class="fas fa-exchange-alt text-4xl text-gray-300 mb-4"></i>
                                    <p class="text-gray-500">No transactions found</p>
                                    <a href="add_transaction.php"
                                        class="mt-4 px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-all inline-block btn clickable">
                                        Record Your First Transaction
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Charts -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="bank-card p-6">
                            <h2 class="text-xl font-bold text-gray-800 mb-6">Cash Flow</h2>
                            <div class="chart-container">
                                <canvas id="cashFlowChart"></canvas>
                            </div>
                        </div>

                        <div class="bank-card p-6">
                            <h2 class="text-xl font-bold text-gray-800 mb-6">Account Distribution</h2>
                            <div class="chart-container">
                                <canvas id="accountDistributionChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Banking Module Navigation -->
            <div class="mt-8">
                <div class="bank-card p-6">
                    <h2 class="text-xl font-bold text-gray-800 mb-6">Banking Module Navigation</h2>
                    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
                        <a href="bank_accounts.php"
                            class="text-center p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all clickable">
                            <i class="fas fa-university text-2xl text-blue-600 mb-2"></i>
                            <p class="text-sm font-medium">Accounts</p>
                        </a>
                        <a href="transactions.php"
                            class="text-center p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all clickable">
                            <i class="fas fa-exchange-alt text-2xl text-green-600 mb-2"></i>
                            <p class="text-sm font-medium">Transactions</p>
                        </a>
                        <a href="reconcile.php"
                            class="text-center p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all clickable">
                            <i class="fas fa-check-double text-2xl text-purple-600 mb-2"></i>
                            <p class="text-sm font-medium">Reconciliation</p>
                        </a>
                        <a href="payments.php"
                            class="text-center p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all clickable">
                            <i class="fas fa-money-check-alt text-2xl text-red-600 mb-2"></i>
                            <p class="text-sm font-medium">Payments</p>
                        </a>
                        <a href="receipts.php"
                            class="text-center p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all clickable">
                            <i class="fas fa-receipt text-2xl text-green-600 mb-2"></i>
                            <p class="text-sm font-medium">Receipts</p>
                        </a>
                        <a href="bank_reports.php"
                            class="text-center p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-all clickable">
                            <i class="fas fa-chart-pie text-2xl text-yellow-600 mb-2"></i>
                            <p class="text-sm font-medium">Reports</p>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        // Tab switching
        function changeTab(tab) {
            // Remove active class from all tabs
            document.querySelectorAll('.tab-button').forEach(btn => {
                btn.classList.remove('active');
            });

            // Add active class to clicked tab
            event.target.classList.add('active');

            // In a real application, you would filter transactions here
            console.log('Switching to tab:', tab);

            // For now, we'll just show a message
            // alert('In a real application, transactions would be filtered by: ' + tab);
        }

        // Add click event listeners to all clickable elements to ensure they work
        document.addEventListener('DOMContentLoaded', function () {
            // Make sure all links and buttons are clickable
            document.querySelectorAll('a, button, .btn, .tab-button, .quick-action-btn').forEach(element => {
                element.style.position = 'relative';
                element.style.zIndex = '20';
                element.style.cursor = 'pointer';
            });

            // Force pointer-events on all interactive elements
            const interactiveSelectors = [
                'a', 'button', '.btn', '.clickable',
                '.tab-button', '.quick-action-btn',
                '.transaction-item', '.bg-blue-500',
                '.bg-green-500', '.bg-red-500',
                '.view-btn', '.edit-btn'
            ];

            interactiveSelectors.forEach(selector => {
                document.querySelectorAll(selector).forEach(element => {
                    element.style.pointerEvents = 'auto';
                    element.style.zIndex = '20';
                });
            });
        });

        // Chart.js implementation
        document.addEventListener('DOMContentLoaded', function () {
            // Cash Flow Chart
            const cashFlowCtx = document.getElementById('cashFlowChart').getContext('2d');
            const cashFlowChart = new Chart(cashFlowCtx, {
                type: 'line',
                data: {
                    labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                    datasets: [{
                        label: 'Income',
                        data: [50000, 75000, 60000, 90000, 85000, 95000],
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        tension: 0.4,
                        fill: true
                    }, {
                        label: 'Expenses',
                        data: [30000, 45000, 35000, 55000, 50000, 60000],
                        borderColor: '#ef4444',
                        backgroundColor: 'rgba(239, 68, 68, 0.1)',
                        tension: 0.4,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function (value) {
                                    return 'MWK ' + value.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });

            // Account Distribution Chart
            const accountDistCtx = document.getElementById('accountDistributionChart').getContext('2d');
            const accountDistChart = new Chart(accountDistCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Checking', 'Savings', 'Mobile Money', 'Credit Card', 'Cash'],
                    datasets: [{
                        data: [45, 25, 15, 10, 5],
                        backgroundColor: [
                            '#667eea',
                            '#10b981',
                            '#f59e0b',
                            '#ef4444',
                            '#8b5cf6'
                        ],
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                        },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    return context.label + ': ' + context.parsed + '%';
                                }
                            }
                        }
                    }
                }
            });
        });
    </script>

</body>

</html>

<?php
// Close statements and connection
if (isset($stmt))
    $stmt->close();
if (isset($conn))
    $conn->close();

require_once __DIR__ . '/../../includes/footer.php';
?>