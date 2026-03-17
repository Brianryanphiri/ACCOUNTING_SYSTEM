<?php
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$page_title = "General Ledger - AccuFlow";
$page_section = 'general-ledger';

// Check database connection
if (!$conn) {
    error_log("Database connection failed in general_ledger.php");
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php?error=db");
    exit;
}

// Get filter parameters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');
$account_id = isset($_GET['account_id']) ? intval($_GET['account_id']) : 0;
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Get account balances
$balance_sql = "SELECT 
    coa.id,
    coa.account_number,
    coa.account_name,
    coa.account_type,
    coa.normal_balance,
    IFNULL(SUM(CASE WHEN gl.debit > 0 THEN gl.debit ELSE 0 END), 0) as total_debit,
    IFNULL(SUM(CASE WHEN gl.credit > 0 THEN gl.credit ELSE 0 END), 0) as total_credit
    FROM chart_of_accounts coa
    LEFT JOIN general_ledger gl ON coa.id = gl.account_id 
        AND gl.user_id = ? 
        AND gl.transaction_date BETWEEN ? AND ?
    WHERE coa.user_id = ? AND coa.is_active = 1
    GROUP BY coa.id
    ORDER BY 
        CASE coa.account_type 
            WHEN 'Asset' THEN 1
            WHEN 'Liability' THEN 2
            WHEN 'Equity' THEN 3
            WHEN 'Income' THEN 4
            WHEN 'Expense' THEN 5
        END, 
        coa.account_number";

$balance_stmt = $conn->prepare($balance_sql);
if (!$balance_stmt) {
    error_log("Prepare failed in general_ledger.php: " . $conn->error);
    die("An error occurred. Please try again later.");
}

$balance_stmt->bind_param("issi", $user_id, $start_date, $end_date, $user_id);
$balance_stmt->execute();
$balance_result = $balance_stmt->get_result();

// Calculate totals
$total_debit = 0;
$total_credit = 0;
$account_balances = [];

while ($row = $balance_result->fetch_assoc()) {
    $balance = 0;
    if ($row['account_type'] == 'Asset' || $row['account_type'] == 'Expense') {
        // Debit accounts: Assets and Expenses increase with debits
        $balance = $row['total_debit'] - $row['total_credit'];
    } else {
        // Credit accounts: Liabilities, Equity, Income increase with credits
        $balance = $row['total_credit'] - $row['total_debit'];
    }

    $row['balance'] = $balance;
    $account_balances[] = $row;

    $total_debit += $row['total_debit'];
    $total_credit += $row['total_credit'];
}
$balance_stmt->close();

// Get all active accounts for dropdown
$accounts_sql = "SELECT id, account_number, account_name, account_type 
                 FROM chart_of_accounts 
                 WHERE user_id = ? AND is_active = 1 
                 ORDER BY account_type, account_number";
$accounts_stmt = $conn->prepare($accounts_sql);
$accounts_stmt->bind_param("i", $user_id);
$accounts_stmt->execute();
$accounts_result = $accounts_stmt->get_result();

// Get journal entries for the selected period
$journal_sql = "SELECT 
    je.id,
    je.date,
    je.description,
    je.reference_number,
    jel.account_id,
    coa.account_number,
    coa.account_name,
    coa.account_type,
    jel.debit,
    jel.credit,
    u.first_name,
    u.last_name
    FROM journal_entries je
    JOIN journal_entry_lines jel ON je.id = jel.journal_entry_id
    JOIN chart_of_accounts coa ON jel.account_id = coa.id
    JOIN users u ON je.created_by = u.id
    WHERE je.created_by = ? 
    AND je.date BETWEEN ? AND ?
    " . ($account_id ? " AND jel.account_id = ?" : "") . "
    " . ($search ? " AND (je.description LIKE ? OR je.reference_number LIKE ?)" : "") . "
    ORDER BY je.date DESC, je.id DESC, jel.id";

$journal_params = [$user_id, $start_date, $end_date];
$journal_types = "iss";

if ($account_id) {
    $journal_types .= "i";
    $journal_params[] = $account_id;
}

if ($search) {
    $journal_types .= "ss";
    $search_term = "%{$search}%";
    $journal_params[] = $search_term;
    $journal_params[] = $search_term;
}

$journal_stmt = $conn->prepare($journal_sql);
if (count($journal_params) > 3) {
    $journal_stmt->bind_param($journal_types, ...$journal_params);
} else {
    $journal_stmt->bind_param("iss", $user_id, $start_date, $end_date);
}
$journal_stmt->execute();
$journal_result = $journal_stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>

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

        /* Remove any potential margin/padding from the root */
        html,
        body {
            margin: 0;
            padding: 0;
            height: 100%;
            overflow: auto;
        }

        /* Accounting-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Accounting Icons - Fixed for sidebar */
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
            color: #667eea;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 5%;
            animation-delay: 0s;
            color: #667eea;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 10%;
            animation-delay: -3s;
            color: #764ba2;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 8%;
            animation-delay: -5s;
            color: #10b981;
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
            color: #3b82f6;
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
        }

        .shape-1 {
            width: 250px;
            height: 250px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            top: 5%;
            right: calc(10% - 16rem);
            transform: rotate(45deg);
            animation: pulse 8s infinite alternate;
        }

        .shape-2 {
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #10b981, #3b82f6);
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

        /* General Ledger specific styles */
        .balance-positive {
            color: #10b981;
            font-weight: 600;
        }

        .balance-negative {
            color: #ef4444;
            font-weight: 600;
        }

        .balance-zero {
            color: #6b7280;
        }

        .journal-entry {
            border-left: 4px solid transparent;
            transition: all 0.3s ease;
        }

        .journal-entry:hover {
            background: rgba(102, 126, 234, 0.03);
            transform: translateX(2px);
        }

        .journal-header {
            background: linear-gradient(135deg, #667eea15, #764ba215);
            border-left: 4px solid #667eea;
        }

        .account-highlight {
            background: linear-gradient(135deg, #10b98115, #3b82f615);
            border-left: 4px solid #10b981;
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

        .debit-amount {
            color: #10b981;
            font-weight: 600;
        }

        .credit-amount {
            color: #ef4444;
            font-weight: 600;
        }

        .trial-balance-check {
            font-weight: 700;
            padding: 8px 16px;
            border-radius: 10px;
            margin: 10px 0;
        }

        .balanced {
            background: linear-gradient(135deg, #10b98120, #3b82f620);
            color: #10b981;
            border-left: 4px solid #10b981;
        }

        .unbalanced {
            background: linear-gradient(135deg, #ef444420, #f59e0b20);
            color: #ef4444;
            border-left: 4px solid #ef4444;
        }
    </style>
</head>

<body>

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-file-invoice-dollar" title="General Ledger"></i>
        <i class="floating-icon fas fa-book" title="Chart of Accounts"></i>
        <i class="floating-icon fas fa-balance-scale" title="Balance Sheet"></i>
        <i class="floating-icon fas fa-chart-line" title="Financial Reports"></i>
        <i class="floating-icon fas fa-calculator" title="Accounting"></i>
        <i class="floating-icon fas fa-money-check-alt" title="Transactions"></i>
    </div>

    <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
    <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>

    <?php
    // Include sidebar
    include __DIR__ . '/../../includes/sidebar.php';
    ?>

    <div class="main-content-wrapper ml-64 p-6 w-full">
        <div class="content-wrapper">
            <!-- Header Section -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-file-invoice-dollar text-blue-600 mr-3"></i>General Ledger
                    </h1>
                    <p class="text-gray-600">Master record of all financial transactions - Double-Entry Accounting
                        System</p>
                </div>
                <div class="flex items-center space-x-4">
                    <button onclick="openAddJournalModal()"
                        class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                        <i class="fas fa-plus-circle mr-2"></i> Add Journal Entry
                    </button>
                    <a href="chart_of_accounts.php"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-book mr-2"></i> Chart of Accounts
                    </a>
                    <button onclick="exportToExcel()"
                        class="px-5 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-file-excel mr-2"></i> Export
                    </button>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Total Debits</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                MWK <?php echo number_format($total_debit, 2); ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-green-100 flex items-center justify-center">
                            <i class="fas fa-arrow-down text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="type-badge type-asset">
                            <i class="fas fa-calculator"></i> Debit Balance
                        </span>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Total Credits</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                MWK <?php echo number_format($total_credit, 2); ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-red-100 flex items-center justify-center">
                            <i class="fas fa-arrow-up text-red-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="type-badge type-liability">
                            <i class="fas fa-calculator"></i> Credit Balance
                        </span>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Accounts Active</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                <?php echo count($account_balances); ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-blue-100 flex items-center justify-center">
                            <i class="fas fa-list text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-green-600">Balanced</span>
                            <span class="text-gray-400">•</span>
                            <span class="text-blue-600">Double Entry</span>
                        </div>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Trial Balance</p>
                            <h3
                                class="text-2xl font-bold <?php echo ($total_debit == $total_credit) ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo ($total_debit == $total_credit) ? 'Balanced' : 'Unbalanced'; ?>
                            </h3>
                        </div>
                        <div
                            class="w-12 h-12 rounded-lg <?php echo ($total_debit == $total_credit) ? 'bg-green-100' : 'bg-red-100'; ?> flex items-center justify-center">
                            <i
                                class="fas fa-balance-scale <?php echo ($total_debit == $total_credit) ? 'text-green-600' : 'text-red-600'; ?> text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span
                            class="type-badge <?php echo ($total_debit == $total_credit) ? 'type-asset' : 'type-liability'; ?>">
                            <i class="fas fa-check-circle"></i>
                            <?php echo number_format($total_debit, 2); ?> =
                            <?php echo number_format($total_credit, 2); ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Filters Section -->
            <div class="card p-6 mb-8">
                <form method="GET" action="" class="space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                        <div class="input-container">
                            <label for="start_date">Start Date</label>
                            <input type="date" id="start_date" name="start_date" value="<?php echo $start_date; ?>"
                                class="w-full">
                        </div>

                        <div class="input-container">
                            <label for="end_date">End Date</label>
                            <input type="date" id="end_date" name="end_date" value="<?php echo $end_date; ?>"
                                class="w-full">
                        </div>

                        <div class="input-container">
                            <label for="account_id">Account</label>
                            <select id="account_id" name="account_id" class="w-full">
                                <option value="">All Accounts</option>
                                <?php while ($account = $accounts_result->fetch_assoc()): ?>
                                    <option value="<?php echo $account['id']; ?>" <?php echo ($account_id == $account['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($account['account_number'] . ' - ' . $account['account_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>

                        <div class="input-container">
                            <label for="search">Search</label>
                            <input type="text" id="search" name="search"
                                value="<?php echo htmlspecialchars($search); ?>"
                                placeholder="Search by description or reference..." class="w-full">
                        </div>
                    </div>

                    <div class="flex justify-between items-center">
                        <div>
                            <button type="submit"
                                class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                                <i class="fas fa-filter mr-2"></i> Apply Filters
                            </button>
                            <a href="general_ledger.php"
                                class="ml-4 px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 inline-flex items-center">
                                <i class="fas fa-redo mr-2"></i> Reset
                            </a>
                        </div>

                        <div class="text-right">
                            <p class="text-sm text-gray-600">
                                <i class="fas fa-calendar-alt mr-2"></i>
                                Period: <?php echo date('F d, Y', strtotime($start_date)); ?> to
                                <?php echo date('F d, Y', strtotime($end_date)); ?>
                            </p>
                        </div>
                    </div>
                </form>

                <!-- Active Filter Tags -->
                <?php if ($start_date != date('Y-m-01') || $end_date != date('Y-m-t') || $account_id || $search): ?>
                    <div class="mt-6 pt-6 border-t border-gray-200">
                        <div class="flex flex-wrap gap-2">
                            <span class="filter-tag active">
                                <i class="fas fa-calendar"></i>
                                <?php echo date('M d, Y', strtotime($start_date)); ?> -
                                <?php echo date('M d, Y', strtotime($end_date)); ?>
                            </span>
                            <?php if ($account_id):
                                $accounts_result->data_seek(0);
                                while ($account = $accounts_result->fetch_assoc()) {
                                    if ($account['id'] == $account_id) {
                                        echo '<span class="filter-tag active">
                                                <i class="fas fa-book"></i> ' . htmlspecialchars($account['account_name']) . '
                                              </span>';
                                        break;
                                    }
                                }
                                $accounts_result->data_seek(0);
                            endif; ?>
                            <?php if ($search): ?>
                                <span class="filter-tag active">
                                    <i class="fas fa-search"></i> "<?php echo htmlspecialchars($search); ?>"
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Account Balances Summary -->
            <div class="card mb-8 overflow-hidden">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xl font-bold text-gray-800">
                            <i class="fas fa-balance-scale text-blue-600 mr-2"></i>Account Balances Summary
                        </h2>
                        <div class="text-sm text-gray-500">
                            <?php echo count($account_balances); ?> active accounts
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="bg-gray-50">
                                <th
                                    class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                    Account No.</th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                    Account Name</th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                    Type</th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                    Normal Balance</th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                    Debit Total</th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                    Credit Total</th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                    Current Balance</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($account_balances as $account):
                                $balance_class = '';
                                if ($account['balance'] > 0) {
                                    $balance_class = 'balance-positive';
                                } elseif ($account['balance'] < 0) {
                                    $balance_class = 'balance-negative';
                                } else {
                                    $balance_class = 'balance-zero';
                                }
                                ?>
                                <tr class="account-row hover:bg-gray-50">
                                    <td class="px-6 py-4">
                                        <div class="font-mono text-sm font-semibold text-gray-800">
                                            <?php echo htmlspecialchars($account['account_number']); ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="font-medium text-gray-900">
                                            <?php echo htmlspecialchars($account['account_name']); ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <?php
                                        $type_classes = [
                                            'Asset' => 'type-asset',
                                            'Liability' => 'type-liability',
                                            'Equity' => 'type-equity',
                                            'Income' => 'type-income',
                                            'Expense' => 'type-expense'
                                        ];
                                        $account_type = $account['account_type'];
                                        ?>
                                        <span class="<?php echo $type_classes[$account_type]; ?> type-badge">
                                            <?php echo $account_type; ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <?php
                                        $balance_classes = [
                                            'Debit' => 'balance-debit',
                                            'Credit' => 'balance-credit'
                                        ];
                                        $normal_balance = $account['normal_balance'];
                                        ?>
                                        <span class="<?php echo $balance_classes[$normal_balance]; ?> balance-badge">
                                            <i
                                                class="fas <?php echo $normal_balance == 'Debit' ? 'fa-arrow-down' : 'fa-arrow-up'; ?>"></i>
                                            <?php echo $normal_balance; ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="debit-amount">
                                            MWK <?php echo number_format($account['total_debit'], 2); ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="credit-amount">
                                            MWK <?php echo number_format($account['total_credit'], 2); ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="<?php echo $balance_class; ?>">
                                            MWK <?php echo number_format(abs($account['balance']), 2); ?>
                                            <?php if ($account['balance'] < 0): ?>
                                                (Cr)
                                            <?php elseif ($account['balance'] > 0): ?>
                                                (Dr)
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="bg-gray-50">
                            <tr>
                                <td colspan="4" class="px-6 py-4 text-right font-bold text-gray-700">
                                    Totals:
                                </td>
                                <td class="px-6 py-4 font-bold text-green-600">
                                    MWK <?php echo number_format($total_debit, 2); ?>
                                </td>
                                <td class="px-6 py-4 font-bold text-red-600">
                                    MWK <?php echo number_format($total_credit, 2); ?>
                                </td>
                                <td class="px-6 py-4">
                                    <div
                                        class="trial-balance-check <?php echo ($total_debit == $total_credit) ? 'balanced' : 'unbalanced'; ?>">
                                        <i
                                            class="fas <?php echo ($total_debit == $total_credit) ? 'fa-check-circle' : 'fa-exclamation-triangle'; ?> mr-2"></i>
                                        <?php echo ($total_debit == $total_credit) ? 'BALANCED' : 'UNBALANCED'; ?>
                                        (Diff: MWK <?php echo number_format(abs($total_debit - $total_credit), 2); ?>)
                                    </div>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Journal Entries -->
            <div class="card overflow-hidden">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xl font-bold text-gray-800">
                            <i class="fas fa-file-invoice text-blue-600 mr-2"></i>Journal Entries
                        </h2>
                        <div class="text-sm text-gray-500">
                            <?php echo $journal_result->num_rows; ?> entries found
                        </div>
                    </div>
                </div>

                <?php if ($journal_result->num_rows > 0):
                    $current_journal_id = null;
                    $journal_total_debit = 0;
                    $journal_total_credit = 0;
                    ?>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Date</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Account</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Description</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Reference</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Debit</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Credit</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Posted By</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php while ($entry = $journal_result->fetch_assoc()):
                                    if ($current_journal_id != $entry['id']) {
                                        // Close previous journal entry if exists
                                        if ($current_journal_id !== null): ?>
                                            <tr class="bg-blue-50">
                                                <td colspan="4" class="px-6 py-3 text-right font-semibold text-gray-700">
                                                    Journal Total:
                                                </td>
                                                <td class="px-6 py-3 font-semibold text-green-600">
                                                    MWK <?php echo number_format($journal_total_debit, 2); ?>
                                                </td>
                                                <td class="px-6 py-3 font-semibold text-red-600">
                                                    MWK <?php echo number_format($journal_total_credit, 2); ?>
                                                </td>
                                                <td class="px-6 py-3">
                                                    <?php if ($journal_total_debit == $journal_total_credit): ?>
                                                        <span class="text-green-600 font-semibold">
                                                            <i class="fas fa-check-circle"></i> Balanced
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-red-600 font-semibold">
                                                            <i class="fas fa-exclamation-triangle"></i> Unbalanced
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="7" class="py-2"></td>
                                            </tr>
                                        <?php endif;

                                        // Start new journal entry
                                        $current_journal_id = $entry['id'];
                                        $journal_total_debit = 0;
                                        $journal_total_credit = 0;
                                        ?>
                                        <tr class="journal-header">
                                            <td colspan="7" class="px-6 py-3 bg-blue-50">
                                                <div class="flex items-center justify-between">
                                                    <div>
                                                        <span class="font-bold text-blue-700">
                                                            <i class="fas fa-file-alt mr-2"></i>
                                                            Journal #<?php echo $entry['id']; ?>
                                                        </span>
                                                        <span class="ml-4 text-sm text-gray-600">
                                                            <?php echo date('F d, Y', strtotime($entry['date'])); ?>
                                                        </span>
                                                    </div>
                                                    <div class="text-sm text-gray-500">
                                                        Ref: <?php echo htmlspecialchars($entry['reference_number']); ?>
                                                    </div>
                                                </div>
                                                <div class="mt-1 text-gray-700">
                                                    <?php echo htmlspecialchars($entry['description']); ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php }

                                    $journal_total_debit += $entry['debit'];
                                    $journal_total_credit += $entry['credit'];
                                    ?>
                                    <tr
                                        class="journal-entry <?php echo ($account_id == $entry['account_id']) ? 'account-highlight' : ''; ?>">
                                        <td class="px-6 py-3 text-sm text-gray-500">
                                            <?php echo date('M d, Y', strtotime($entry['date'])); ?>
                                        </td>
                                        <td class="px-6 py-3">
                                            <div class="flex items-center">
                                                <span class="font-mono text-sm font-semibold text-gray-800 mr-2">
                                                    <?php echo htmlspecialchars($entry['account_number']); ?>
                                                </span>
                                                <span class="text-sm text-gray-700">
                                                    <?php echo htmlspecialchars($entry['account_name']); ?>
                                                </span>
                                            </div>
                                            <div class="text-xs text-gray-500 mt-1">
                                                <?php echo $entry['account_type']; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-3 text-sm text-gray-700">
                                            <?php echo htmlspecialchars($entry['description']); ?>
                                        </td>
                                        <td class="px-6 py-3">
                                            <span class="font-mono text-xs bg-gray-100 px-2 py-1 rounded">
                                                <?php echo htmlspecialchars($entry['reference_number']); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-3">
                                            <?php if ($entry['debit'] > 0): ?>
                                                <span class="debit-amount">
                                                    <i class="fas fa-arrow-down mr-1"></i>
                                                    MWK <?php echo number_format($entry['debit'], 2); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-gray-400">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-3">
                                            <?php if ($entry['credit'] > 0): ?>
                                                <span class="credit-amount">
                                                    <i class="fas fa-arrow-up mr-1"></i>
                                                    MWK <?php echo number_format($entry['credit'], 2); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-gray-400">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-3 text-sm text-gray-600">
                                            <?php echo htmlspecialchars($entry['first_name'] . ' ' . $entry['last_name']); ?>
                                        </td>
                                    </tr>
                                <?php endwhile;

                                // Close the last journal entry
                                if ($current_journal_id !== null): ?>
                                    <tr class="bg-blue-50">
                                        <td colspan="4" class="px-6 py-3 text-right font-semibold text-gray-700">
                                            Journal Total:
                                        </td>
                                        <td class="px-6 py-3 font-semibold text-green-600">
                                            MWK <?php echo number_format($journal_total_debit, 2); ?>
                                        </td>
                                        <td class="px-6 py-3 font-semibold text-red-600">
                                            MWK <?php echo number_format($journal_total_credit, 2); ?>
                                        </td>
                                        <td class="px-6 py-3">
                                            <?php if ($journal_total_debit == $journal_total_credit): ?>
                                                <span class="text-green-600 font-semibold">
                                                    <i class="fas fa-check-circle"></i> Balanced
                                                </span>
                                            <?php else: ?>
                                                <span class="text-red-600 font-semibold">
                                                    <i class="fas fa-exclamation-triangle"></i> Unbalanced
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-12">
                        <i class="fas fa-file-invoice-dollar text-4xl text-gray-300 mb-4"></i>
                        <h3 class="text-lg font-medium text-gray-700 mb-2">No journal entries found</h3>
                        <p class="text-gray-500 mb-6">Start by creating your first journal entry</p>
                        <button onclick="openAddJournalModal()"
                            class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium inline-flex items-center">
                            <i class="fas fa-plus-circle mr-2"></i> Create First Journal Entry
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Help Section -->
            <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-8">
                <div class="card p-6">
                    <div class="flex items-center mb-4">
                        <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                            <i class="fas fa-question-circle"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800">Double-Entry Principles</h3>
                    </div>
                    <div class="space-y-3 text-sm text-gray-600">
                        <div class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span><strong>Rule 1:</strong> Every transaction must have at least 2 entries (Debit and
                                Credit)</span>
                        </div>
                        <div class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span><strong>Rule 2:</strong> Total Debits must always equal Total Credits</span>
                        </div>
                        <div class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span><strong>Rule 3:</strong> Assets = Liabilities + Equity (Accounting Equation)</span>
                        </div>
                        <div class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span><strong>Rule 4:</strong> Revenue increases Equity, Expenses decrease Equity</span>
                        </div>
                    </div>
                </div>

                <div class="card p-6">
                    <div class="flex items-center mb-4">
                        <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                            <i class="fas fa-lightbulb"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800">Quick Tips</h3>
                    </div>
                    <ul class="space-y-2 text-sm text-gray-600">
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Always verify that Debits = Credits before posting</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Use clear, descriptive journal entry descriptions</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Include reference numbers for audit trail</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Review trial balance regularly for accuracy</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Journal Entry Modal -->
    <div id="addJournalModal" class="modal-overlay">
        <div class="modal-content">
            <div class="p-6 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-bold text-gray-800">
                        <i class="fas fa-plus-circle text-blue-600 mr-2"></i> Add Journal Entry
                    </h3>
                    <button onclick="closeAddJournalModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>

            <form id="addJournalForm" action="journals/process_journal.php" method="POST" class="p-6">
                <div class="space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="input-container">
                            <label for="entry_date">Entry Date *</label>
                            <input type="date" id="entry_date" name="entry_date" required
                                value="<?php echo date('Y-m-d'); ?>">
                        </div>

                        <div class="input-container">
                            <label for="reference_number">Reference Number</label>
                            <input type="text" id="reference_number" name="reference_number"
                                placeholder="e.g., JRNL-2024-001">
                        </div>
                    </div>

                    <div class="input-container">
                        <label for="description">Description *</label>
                        <textarea id="description" name="description" rows="3" required
                            placeholder="Enter transaction description..."></textarea>
                    </div>

                    <!-- Journal Entry Lines -->
                    <div id="journalLines">
                        <div class="flex items-center justify-between mb-4">
                            <h4 class="text-lg font-semibold text-gray-800">Journal Entry Lines</h4>
                            <button type="button" onclick="addJournalLine()"
                                class="px-4 py-2 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200 transition-all duration-300 text-sm font-medium">
                                <i class="fas fa-plus mr-1"></i> Add Line
                            </button>
                        </div>

                        <div class="space-y-4">
                            <!-- Line 1 -->
                            <div class="journal-line p-4 border border-gray-200 rounded-lg bg-gray-50">
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-3">
                                    <div class="input-container">
                                        <label>Account *</label>
                                        <select name="account_id[]" required class="account-select">
                                            <option value="">Select Account</option>
                                            <?php
                                            $accounts_result->data_seek(0);
                                            while ($account = $accounts_result->fetch_assoc()): ?>
                                                <option value="<?php echo $account['id']; ?>">
                                                    <?php echo htmlspecialchars($account['account_number'] . ' - ' . $account['account_name']); ?>
                                                </option>
                                            <?php endwhile; ?>
                                        </select>
                                    </div>

                                    <div class="input-container">
                                        <label>Debit Amount</label>
                                        <input type="number" name="debit[]" step="0.01" min="0" placeholder="0.00"
                                            class="debit-input" oninput="updateTotals()">
                                    </div>

                                    <div class="input-container">
                                        <label>Credit Amount</label>
                                        <input type="number" name="credit[]" step="0.01" min="0" placeholder="0.00"
                                            class="credit-input" oninput="updateTotals()">
                                    </div>
                                </div>
                                <button type="button" onclick="removeJournalLine(this)"
                                    class="text-red-600 hover:text-red-800 text-sm font-medium">
                                    <i class="fas fa-trash mr-1"></i> Remove Line
                                </button>
                            </div>

                            <!-- Line 2 (Required for double entry) -->
                            <div class="journal-line p-4 border border-gray-200 rounded-lg bg-gray-50">
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-3">
                                    <div class="input-container">
                                        <label>Account *</label>
                                        <select name="account_id[]" required class="account-select">
                                            <option value="">Select Account</option>
                                            <?php
                                            $accounts_result->data_seek(0);
                                            while ($account = $accounts_result->fetch_assoc()): ?>
                                                <option value="<?php echo $account['id']; ?>">
                                                    <?php echo htmlspecialchars($account['account_number'] . ' - ' . $account['account_name']); ?>
                                                </option>
                                            <?php endwhile; ?>
                                        </select>
                                    </div>

                                    <div class="input-container">
                                        <label>Debit Amount</label>
                                        <input type="number" name="debit[]" step="0.01" min="0" placeholder="0.00"
                                            class="debit-input" oninput="updateTotals()">
                                    </div>

                                    <div class="input-container">
                                        <label>Credit Amount</label>
                                        <input type="number" name="credit[]" step="0.01" min="0" placeholder="0.00"
                                            class="credit-input" oninput="updateTotals()">
                                    </div>
                                </div>
                                <button type="button" onclick="removeJournalLine(this)"
                                    class="text-red-600 hover:text-red-800 text-sm font-medium">
                                    <i class="fas fa-trash mr-1"></i> Remove Line
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Totals -->
                    <div class="bg-blue-50 p-4 rounded-lg">
                        <div class="flex justify-between items-center">
                            <div>
                                <h5 class="font-semibold text-gray-700">Totals</h5>
                                <p class="text-sm text-gray-600">Debits must equal Credits</p>
                            </div>
                            <div class="text-right">
                                <div class="text-lg">
                                    <span class="font-bold text-green-600 mr-4">
                                        Debit Total: MWK <span id="totalDebit">0.00</span>
                                    </span>
                                    <span class="font-bold text-red-600">
                                        Credit Total: MWK <span id="totalCredit">0.00</span>
                                    </span>
                                </div>
                                <div id="balanceStatus" class="text-sm mt-2">
                                    <!-- Status will be updated by JavaScript -->
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-8 flex justify-end space-x-4">
                    <button type="button" onclick="closeAddJournalModal()"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-all duration-300">
                        Cancel
                    </button>
                    <button type="submit" id="submitJournalBtn" disabled
                        class="px-6 py-2.5 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium opacity-50">
                        Post Journal Entry
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Modal functions
        function openAddJournalModal() {
            document.getElementById('addJournalModal').style.display = 'flex';
            updateTotals();
        }

        function closeAddJournalModal() {
            document.getElementById('addJournalModal').style.display = 'none';
        }

        // Journal entry line management
        function addJournalLine() {
            const linesContainer = document.querySelector('#journalLines .space-y-4');
            const lineCount = document.querySelectorAll('.journal-line').length + 1;

            const newLine = document.createElement('div');
            newLine.className = 'journal-line p-4 border border-gray-200 rounded-lg bg-gray-50';
            newLine.innerHTML = `
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-3">
                    <div class="input-container">
                        <label>Account *</label>
                        <select name="account_id[]" required class="account-select">
                            <option value="">Select Account</option>
                            ${document.querySelector('.account-select').innerHTML}
                        </select>
                    </div>

                    <div class="input-container">
                        <label>Debit Amount</label>
                        <input type="number" name="debit[]" step="0.01" min="0" 
                               placeholder="0.00" class="debit-input" oninput="updateTotals()">
                    </div>

                    <div class="input-container">
                        <label>Credit Amount</label>
                        <input type="number" name="credit[]" step="0.01" min="0" 
                               placeholder="0.00" class="credit-input" oninput="updateTotals()">
                    </div>
                </div>
                <button type="button" onclick="removeJournalLine(this)" 
                        class="text-red-600 hover:text-red-800 text-sm font-medium">
                    <i class="fas fa-trash mr-1"></i> Remove Line
                </button>
            `;

            linesContainer.appendChild(newLine);
            updateTotals();
        }

        function removeJournalLine(button) {
            const lines = document.querySelectorAll('.journal-line');
            if (lines.length > 2) { // Minimum 2 lines for double entry
                button.closest('.journal-line').remove();
                updateTotals();
            } else {
                alert('A journal entry must have at least 2 lines for double-entry accounting.');
            }
        }

        // Update totals and validate
        function updateTotals() {
            let totalDebit = 0;
            let totalCredit = 0;
            let isValid = true;

            // Get all debit and credit inputs
            const debitInputs = document.querySelectorAll('.debit-input');
            const creditInputs = document.querySelectorAll('.credit-input');
            const accountSelects = document.querySelectorAll('.account-select');

            // Reset all lines
            document.querySelectorAll('.journal-line').forEach(line => {
                line.style.borderColor = '#e5e7eb';
            });

            // Calculate totals
            debitInputs.forEach(input => {
                const value = parseFloat(input.value) || 0;
                totalDebit += value;

                // Validate that line has either debit OR credit, not both
                const line = input.closest('.journal-line');
                const creditInput = line.querySelector('.credit-input');
                const creditValue = parseFloat(creditInput.value) || 0;

                if (value > 0 && creditValue > 0) {
                    line.style.borderColor = '#ef4444';
                    isValid = false;
                }
            });

            creditInputs.forEach(input => {
                const value = parseFloat(input.value) || 0;
                totalCredit += value;
            });

            // Validate account selections
            accountSelects.forEach(select => {
                if (!select.value) {
                    select.closest('.journal-line').style.borderColor = '#ef4444';
                    isValid = false;
                }
            });

            // Update display
            document.getElementById('totalDebit').textContent = totalDebit.toFixed(2);
            document.getElementById('totalCredit').textContent = totalCredit.toFixed(2);

            // Check if balanced
            const balanceStatus = document.getElementById('balanceStatus');
            const submitBtn = document.getElementById('submitJournalBtn');

            if (totalDebit === totalCredit && totalDebit > 0 && isValid) {
                balanceStatus.innerHTML = `
                    <span class="text-green-600 font-semibold">
                        <i class="fas fa-check-circle"></i> Balanced and Ready to Post
                    </span>
                `;
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-50');
            } else {
                balanceStatus.innerHTML = `
                    <span class="text-red-600 font-semibold">
                        <i class="fas fa-exclamation-triangle"></i> 
                        ${totalDebit === totalCredit ? 'Please fill all required fields' : 'Debits must equal Credits'}
                    </span>
                `;
                submitBtn.disabled = true;
                submitBtn.classList.add('opacity-50');
            }
        }

        // Export to Excel
        function exportToExcel() {
            // In a real implementation, this would generate an Excel file
            // For now, we'll show a notification
            showNotification('Export feature coming soon!', 'info');
        }

        // Notification system
        function showNotification(message, type = 'success') {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium ${type === 'success' ? 'bg-green-500' : type === 'error' ? 'bg-red-500' : 'bg-blue-500'}`;
            notification.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'} mr-2"></i>
                ${message}
            `;
            notification.style.zIndex = '9999';
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.style.opacity = '0';
                notification.style.transform = 'translateX(100%)';
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', function () {
            // Set default dates if not set
            if (!document.getElementById('start_date').value) {
                const firstDay = new Date();
                firstDay.setDate(1);
                document.getElementById('start_date').value = firstDay.toISOString().split('T')[0];
            }

            if (!document.getElementById('end_date').value) {
                const lastDay = new Date();
                lastDay.setMonth(lastDay.getMonth() + 1);
                lastDay.setDate(0);
                document.getElementById('end_date').value = lastDay.toISOString().split('T')[0];
            }

            // Show success/error message if any
            <?php if (isset($_SESSION['message'])): ?>
                const message = <?php echo json_encode($_SESSION['message']); ?>;
                showNotification(message.text, message.type);
                <?php unset($_SESSION['message']); ?>
            <?php endif; ?>
        });

        // Close modals when clicking outside
        window.onclick = function (event) {
            const modal = document.getElementById('addJournalModal');
            if (event.target === modal) {
                closeAddJournalModal();
            }
        }
    </script>

</body>

</html>

<?php
// Close statements and connection
if (isset($accounts_stmt))
    $accounts_stmt->close();
if (isset($journal_stmt))
    $journal_stmt->close();
if (isset($conn))
    $conn->close();
?>