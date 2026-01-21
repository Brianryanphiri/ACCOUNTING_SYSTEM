<?php
// Start the session to access session variables
session_start();

// Check if the user is not logged in
if (!isset($_SESSION['user_id'])) {
    // If not logged in, redirect them to the login page
    header("Location: ../../../auth/login.php");
    exit;
}

// Get user information from the session
$user_id = $_SESSION['user_id'];
$user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : 'guest';

// Include database connection
require_once '../../../includes/db_connect.php';

// Set the active section
$activeSection = 'reports';

// Get user data for profile
try {
    $user_stmt = $conn->prepare("SELECT username, email, first_name, last_name FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    $user_data = $user_result->fetch_assoc();

    if ($user_data) {
        $display_name = !empty($user_data['first_name']) ? $user_data['first_name'] . ' ' . $user_data['last_name'] : $user_data['username'];
        $user_email = $user_data['email'];
    } else {
        $display_name = "User";
        $user_email = "";
    }
} catch (Exception $e) {
    $display_name = "User";
    $user_email = "";
}

// Get Banking & Cash data from database
try {
    // Current period
    $currentYear = date('Y');
    $currentMonth = date('m');

    // Get date range for filtering (default to current month)
    $startDate = date('Y-m-01'); // First day of current month
    $endDate = date('Y-m-t'); // Last day of current month

    // Get parameters from request if available
    if (isset($_GET['start_date']) && !empty($_GET['start_date'])) {
        $startDate = $_GET['start_date'];
    }
    if (isset($_GET['end_date']) && !empty($_GET['end_date'])) {
        $endDate = $_GET['end_date'];
    }

    // Bank Accounts Data
    $bank_accounts_stmt = $conn->prepare("
        SELECT 
            ba.id,
            ba.account_name,
            ba.account_number,
            ba.bank_name,
            ba.branch,
            ba.currency,
            ba.current_balance,
            ba.reconciled_balance,
            ba.last_reconciled_date,
            ba.status,
            (SELECT COUNT(*) FROM bank_transactions WHERE bank_account_id = ba.id AND status = 'unreconciled') as unreconciled_count
        FROM bank_accounts ba
        WHERE ba.is_active = 1
        ORDER BY ba.current_balance DESC
    ");
    $bank_accounts_stmt->execute();
    $bank_accounts_result = $bank_accounts_stmt->get_result();

    $bank_accounts_data = [];
    $total_cash_balance = 0;
    $total_reconciled_balance = 0;

    while ($row = $bank_accounts_result->fetch_assoc()) {
        $bank_accounts_data[] = $row;
        $total_cash_balance += $row['current_balance'];
        $total_reconciled_balance += $row['reconciled_balance'] ?? $row['current_balance'];
    }

    // Bank Ledger Transactions
    $bank_ledger_stmt = $conn->prepare("
        SELECT 
            bt.transaction_date,
            bt.reference_number,
            bt.description,
            bt.transaction_type,
            bt.amount,
            bt.currency,
            bt.status,
            ba.account_name,
            ba.bank_name,
            ba.account_number,
            u.username as entered_by,
            bt.created_at,
            bt.reconciled_date,
            bt.reconciled_by
        FROM bank_transactions bt
        JOIN bank_accounts ba ON bt.bank_account_id = ba.id
        LEFT JOIN users u ON bt.created_by = u.id
        WHERE bt.transaction_date BETWEEN ? AND ?
        ORDER BY bt.transaction_date DESC, bt.created_at DESC
        LIMIT 20
    ");
    $bank_ledger_stmt->bind_param("ss", $startDate, $endDate);
    $bank_ledger_stmt->execute();
    $bank_ledger_result = $bank_ledger_stmt->get_result();

    $bank_ledger_data = [];
    while ($row = $bank_ledger_result->fetch_assoc()) {
        $bank_ledger_data[] = $row;
    }

    // Cash Book Data (Combined bank & petty cash)
    $cash_book_stmt = $conn->prepare("
        SELECT 
            transaction_date,
            reference,
            description,
            account_type,
            CASE 
                WHEN transaction_type = 'deposit' OR transaction_type = 'receipt' THEN amount
                ELSE 0 
            END as debit_amount,
            CASE 
                WHEN transaction_type = 'withdrawal' OR transaction_type = 'payment' THEN amount
                ELSE 0 
            END as credit_amount,
            currency,
            status
        FROM (
            SELECT 
                transaction_date,
                reference_number as reference,
                description,
                'bank' as account_type,
                transaction_type,
                amount,
                currency,
                status
            FROM bank_transactions
            WHERE transaction_date BETWEEN ? AND ?
            
            UNION ALL
            
            SELECT 
                transaction_date,
                voucher_number as reference,
                description,
                'petty_cash' as account_type,
                transaction_type,
                amount,
                currency,
                status
            FROM petty_cash_transactions
            WHERE transaction_date BETWEEN ? AND ?
        ) as cash_transactions
        ORDER BY transaction_date DESC
        LIMIT 15
    ");
    $cash_book_stmt->bind_param("ssss", $startDate, $endDate, $startDate, $endDate);
    $cash_book_stmt->execute();
    $cash_book_result = $cash_book_stmt->get_result();

    $cash_book_data = [];
    while ($row = $cash_book_result->fetch_assoc()) {
        $cash_book_data[] = $row;
    }

    // Outstanding Items for Reconciliation
    $outstanding_stmt = $conn->prepare("
        SELECT 
            bt.transaction_date,
            bt.reference_number,
            bt.description,
            bt.amount,
            bt.currency,
            ba.account_name,
            ba.bank_name,
            DATEDIFF(?, bt.transaction_date) as days_outstanding,
            bt.transaction_type,
            bt.created_at
        FROM bank_transactions bt
        JOIN bank_accounts ba ON bt.bank_account_id = ba.id
        WHERE bt.status = 'unreconciled'
            AND bt.transaction_date <= ?
        ORDER BY bt.transaction_date ASC, bt.amount DESC
        LIMIT 15
    ");
    $today = date('Y-m-d');
    $outstanding_stmt->bind_param("ss", $today, $today);
    $outstanding_stmt->execute();
    $outstanding_result = $outstanding_stmt->get_result();

    $outstanding_data = [];
    while ($row = $outstanding_result->fetch_assoc()) {
        $outstanding_data[] = $row;
    }

    // Bank Reconciliation Status
    $reconciliation_stmt = $conn->prepare("
        SELECT 
            ba.account_name,
            ba.bank_name,
            ba.current_balance,
            ba.reconciled_balance,
            ba.last_reconciled_date,
            (SELECT COUNT(*) FROM bank_transactions WHERE bank_account_id = ba.id AND status = 'unreconciled') as unreconciled_count,
            (SELECT SUM(amount) FROM bank_transactions WHERE bank_account_id = ba.id AND status = 'unreconciled') as unreconciled_amount,
            ba.reconciliation_period
        FROM bank_accounts ba
        WHERE ba.is_active = 1
        ORDER BY ba.last_reconciled_date ASC
    ");
    $reconciliation_stmt->execute();
    $reconciliation_result = $reconciliation_stmt->get_result();

    $reconciliation_data = [];
    while ($row = $reconciliation_result->fetch_assoc()) {
        $reconciliation_data[] = $row;
    }

    // Cash Position Summary
    $cash_position_stmt = $conn->prepare("
        SELECT 
            'Bank Accounts' as category,
            COUNT(*) as count,
            SUM(current_balance) as total_balance,
            AVG(current_balance) as avg_balance
        FROM bank_accounts
        WHERE is_active = 1
        
        UNION ALL
        
        SELECT 
            'Petty Cash' as category,
            COUNT(*) as count,
            SUM(current_balance) as total_balance,
            AVG(current_balance) as avg_balance
        FROM petty_cash_funds
        WHERE is_active = 1
        
        UNION ALL
        
        SELECT 
            'Cash in Transit' as category,
            COUNT(*) as count,
            SUM(amount) as total_balance,
            AVG(amount) as avg_balance
        FROM cash_in_transit
        WHERE status = 'pending'
    ");
    $cash_position_stmt->execute();
    $cash_position_result = $cash_position_stmt->get_result();

    $cash_position_data = [];
    while ($row = $cash_position_result->fetch_assoc()) {
        $cash_position_data[] = $row;
    }

    // Get Banking Summary Statistics
    $summary_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT ba.id) as total_accounts,
            COUNT(DISTINCT CASE WHEN ba.status = 'active' THEN ba.id END) as active_accounts,
            COUNT(DISTINCT bt.id) as total_transactions,
            COUNT(DISTINCT CASE WHEN bt.status = 'unreconciled' THEN bt.id END) as unreconciled_transactions,
            COUNT(DISTINCT CASE WHEN bt.transaction_type = 'deposit' THEN bt.id END) as deposits,
            COUNT(DISTINCT CASE WHEN bt.transaction_type = 'withdrawal' THEN bt.id END) as withdrawals,
            COALESCE(SUM(CASE WHEN bt.transaction_type = 'deposit' THEN bt.amount ELSE 0 END), 0) as total_deposits,
            COALESCE(SUM(CASE WHEN bt.transaction_type = 'withdrawal' THEN bt.amount ELSE 0 END), 0) as total_withdrawals,
            COALESCE(SUM(pc.current_balance), 0) as petty_cash_balance
        FROM bank_accounts ba
        LEFT JOIN bank_transactions bt ON ba.id = bt.bank_account_id AND bt.transaction_date BETWEEN ? AND ?
        LEFT JOIN petty_cash_funds pc ON 1=1
        WHERE ba.is_active = 1
    ");
    $summary_stmt->bind_param("ss", $startDate, $endDate);
    $summary_stmt->execute();
    $summary_result = $summary_stmt->get_result();
    $summary_data = $summary_result->fetch_assoc();

    $total_accounts = $summary_data['total_accounts'] ?? 0;
    $active_accounts = $summary_data['active_accounts'] ?? 0;
    $total_transactions = $summary_data['total_transactions'] ?? 0;
    $unreconciled_transactions = $summary_data['unreconciled_transactions'] ?? 0;
    $deposits = $summary_data['deposits'] ?? 0;
    $withdrawals = $summary_data['withdrawals'] ?? 0;
    $total_deposits = $summary_data['total_deposits'] ?? 0;
    $total_withdrawals = $summary_data['total_withdrawals'] ?? 0;
    $petty_cash_balance = $summary_data['petty_cash_balance'] ?? 0;

    // Calculate reconciliation metrics
    $reconciliation_rate = $total_transactions > 0 ? (($total_transactions - $unreconciled_transactions) / $total_transactions) * 100 : 100;
    $net_cash_flow = $total_deposits - $total_withdrawals;

} catch (Exception $e) {
    error_log("Banking Reports error: " . $e->getMessage());

    // Default demo data
    $bank_accounts_data = [];
    $bank_ledger_data = [];
    $cash_book_data = [];
    $outstanding_data = [];
    $reconciliation_data = [];
    $cash_position_data = [];

    $total_cash_balance = 4500000;
    $total_reconciled_balance = 4300000;
    $total_accounts = 6;
    $active_accounts = 5;
    $total_transactions = 345;
    $unreconciled_transactions = 28;
    $deposits = 187;
    $withdrawals = 158;
    $total_deposits = 3250000;
    $total_withdrawals = 3000000;
    $petty_cash_balance = 150000;
    $reconciliation_rate = 91.9;
    $net_cash_flow = 250000;
}

// Format currency function
function formatCurrency($amount)
{
    return 'MWK ' . number_format($amount, 2);
}

// Format date
function formatDate($date)
{
    return $date ? date('M d, Y', strtotime($date)) : 'N/A';
}

// Calculate days outstanding
function calculateDaysOutstanding($transactionDate)
{
    if (!$transactionDate)
        return 0;
    $today = new DateTime();
    $transDate = new DateTime($transactionDate);
    $interval = $today->diff($transDate);
    return $interval->days;
}

// Banking Report Boxes
$bankingReports = [
    [
        "id" => "bank_ledger",
        "title" => "Bank Ledger",
        "description" => "Complete transaction details for all bank accounts",
        "link" => "generate_bank_ledger.php",
        "icon" => "fas fa-university",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => formatCurrency($total_cash_balance),
        "metrics" => [
            ["label" => "Total Accounts", "value" => $total_accounts, "trend" => "accounts"],
            ["label" => "Transactions", "value" => $total_transactions, "trend" => "transactions"],
            ["label" => "Net Flow", "value" => formatCurrency($net_cash_flow), "trend" => $net_cash_flow > 0 ? "positive" : "negative"]
        ],
        "quick_actions" => [
            ["label" => "Generate", "icon" => "play", "action" => "generate"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Filter", "icon" => "filter", "action" => "filter"]
        ]
    ],
    [
        "id" => "cash_book",
        "title" => "Cash Book",
        "description" => "Daily cash and bank transaction register",
        "link" => "generate_cash_book.php",
        "icon" => "fas fa-book",
        "color" => "linear-gradient(135deg, #10b981 0%, #059669 100%)",
        "count" => "Daily Register",
        "metrics" => [
            ["label" => "Deposits", "value" => $deposits, "trend" => "deposits"],
            ["label" => "Withdrawals", "value" => $withdrawals, "trend" => "withdrawals"],
            ["label" => "Petty Cash", "value" => formatCurrency($petty_cash_balance), "trend" => "cash"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Print", "icon" => "print", "action" => "print"],
            ["label" => "Export", "icon" => "file-excel", "action" => "export"]
        ]
    ],
    [
        "id" => "bank_reconciliation",
        "title" => "Bank Reconciliation",
        "description" => "Reconcile system balances with bank statements",
        "link" => "generate_bank_reconciliation.php",
        "icon" => "fas fa-balance-scale",
        "color" => "linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)",
        "count" => $unreconciled_transactions . " Unreconciled",
        "metrics" => [
            ["label" => "Reconciliation Rate", "value" => round($reconciliation_rate, 1) . "%", "trend" => $reconciliation_rate > 95 ? "good" : "warning"],
            ["label" => "Unreconciled", "value" => $unreconciled_transactions, "trend" => "pending"],
            ["label" => "Last Reconciled", "value" => date('M d'), "trend" => "current"]
        ],
        "quick_actions" => [
            ["label" => "Reconcile", "icon" => "check-double", "action" => "reconcile"],
            ["label" => "Import", "icon" => "file-import", "action" => "import"],
            ["label" => "Report", "icon" => "file-export", "action" => "report"]
        ]
    ],
    [
        "id" => "outstanding_cheques",
        "title" => "Outstanding Cheques",
        "description" => "Cheques issued but not yet cleared by bank",
        "link" => "generate_outstanding_cheques.php",
        "icon" => "fas fa-money-check",
        "color" => "linear-gradient(135deg, #f59e0b 0%, #d97706 100%)",
        "count" => "Cheque Tracking",
        "metrics" => [
            ["label" => "Outstanding", "value" => "23 cheques", "trend" => "outstanding"],
            ["label" => "Total Amount", "value" => "MWK 425,000.00", "trend" => "amount"],
            ["label" => "Oldest", "value" => "45 days", "trend" => "aging"]
        ],
        "quick_actions" => [
            ["label" => "Review", "icon" => "clipboard-check", "action" => "review"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Stop", "icon" => "ban", "action" => "stop"]
        ]
    ],
    [
        "id" => "deposits_in_transit",
        "title" => "Deposits in Transit",
        "description" => "Deposits made but not yet reflected in bank",
        "link" => "generate_deposits_transit.php",
        "icon" => "fas fa-truck-loading",
        "color" => "linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)",
        "count" => "Deposit Tracking",
        "metrics" => [
            ["label" => "In Transit", "value" => "8 deposits", "trend" => "transit"],
            ["label" => "Total Amount", "value" => "MWK 185,000.00", "trend" => "amount"],
            ["label" => "Avg Days", "value" => "2.5 days", "trend" => "average"]
        ],
        "quick_actions" => [
            ["label" => "Track", "icon" => "map-marker-alt", "action" => "track"],
            ["label" => "Confirm", "icon" => "check-circle", "action" => "confirm"],
            ["label" => "Export", "icon" => "file-excel", "action" => "export"]
        ]
    ],
    [
        "id" => "cash_position_summary",
        "title" => "Cash Position Summary",
        "description" => "Overall cash position across all accounts",
        "link" => "generate_cash_position.php",
        "icon" => "fas fa-chart-pie",
        "color" => "linear-gradient(135deg, #ec4899 0%, #db2777 100%)",
        "count" => formatCurrency($total_cash_balance),
        "metrics" => [
            ["label" => "Bank Accounts", "value" => $total_accounts, "trend" => "accounts"],
            ["label" => "Total Cash", "value" => formatCurrency($total_cash_balance), "trend" => "total"],
            ["label" => "Reconciled", "value" => formatCurrency($total_reconciled_balance), "trend" => "reconciled"]
        ],
        "quick_actions" => [
            ["label" => "Summary", "icon" => "chart-pie", "action" => "summary"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Analyze", "icon" => "chart-line", "action" => "analyze"]
        ]
    ],
    [
        "id" => "bank_charges_interest",
        "title" => "Bank Charges & Interest",
        "description" => "Bank fees, charges, and interest earned/paid",
        "link" => "generate_bank_charges.php",
        "icon" => "fas fa-percentage",
        "color" => "linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)",
        "count" => "Fees Analysis",
        "metrics" => [
            ["label" => "Total Charges", "value" => "MWK 12,500.00", "trend" => "charges"],
            ["label" => "Interest Earned", "value" => "MWK 8,250.00", "trend" => "interest"],
            ["label" => "This Period", "value" => date('M Y'), "trend" => "period"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Compare", "icon" => "exchange-alt", "action" => "compare"]
        ]
    ],
    [
        "id" => "cash_flow_forecast",
        "title" => "Cash Flow Forecast",
        "description" => "Projected cash inflows and outflows",
        "link" => "generate_cash_flow_forecast.php",
        "icon" => "fas fa-chart-line",
        "color" => "linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)",
        "count" => "Forecast Analysis",
        "metrics" => [
            ["label" => "30-Day Projection", "value" => formatCurrency($total_cash_balance + $net_cash_flow), "trend" => "projection"],
            ["label" => "Expected Inflows", "value" => "MWK 1,250,000", "trend" => "inflows"],
            ["label" => "Expected Outflows", "value" => "MWK 950,000", "trend" => "outflows"]
        ],
        "quick_actions" => [
            ["label" => "Forecast", "icon" => "crystal-ball", "action" => "forecast"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Schedule", "icon" => "calendar", "action" => "schedule"]
        ]
    ]
];

// Additional Banking Tools
$additionalTools = [
    [
        "title" => "Bank Statement Import",
        "description" => "Import bank statements from various formats",
        "icon" => "fas fa-file-import",
        "color" => "from-blue-500 to-blue-600"
    ],
    [
        "title" => "Cash Flow Analysis",
        "description" => "Analyze cash flow patterns and trends",
        "icon" => "fas fa-chart-line",
        "color" => "from-purple-500 to-purple-600"
    ],
    [
        "title" => "Reconciliation Wizard",
        "description" => "Guided bank reconciliation process",
        "icon" => "fas fa-magic",
        "color" => "from-green-500 to-green-600"
    ]
];

// Recent Banking Activities
$recentActivities = [
    ["action" => "Bank reconciliation completed", "user_name" => "John Doe", "created_at" => "1 hour ago"],
    ["action" => "Cash deposit recorded", "user_name" => "Sarah Smith", "created_at" => "2 hours ago"],
    ["action" => "Bank statement imported", "user_name" => "Mike Chen", "created_at" => "3 hours ago"],
    ["action" => "Cash position updated", "user_name" => "Lisa Wilson", "created_at" => "1 day ago"]
];

// Bank account types for filtering
$bankAccountTypes = [
    ["value" => "all", "label" => "All Accounts", "selected" => true],
    ["value" => "current", "label" => "Current Accounts"],
    ["value" => "savings", "label" => "Savings Accounts"],
    ["value" => "petty_cash", "label" => "Petty Cash"]
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Banking & Cash Reports - AccuFlow</title>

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
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Banking-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='100' height='100' viewBox='0 0 100 100' xmlns='http://www.w3.org/2000/svg' opacity='0.05'%3E%3Cpath d='M20,20 L80,20 L80,80 L20,80 Z' fill='none' stroke='%23667eea' stroke-width='0.5'/%3E%3Ccircle cx='50' cy='50' r='20' fill='none' stroke='%2310b981' stroke-width='0.5'/%3E%3Cline x1='30' y1='30' x2='70' y2='70' stroke='%23f59e0b' stroke-width='0.5'/%3E%3C/svg%3E");
            background-size: 100px;
            z-index: -1;
        }

        /* Report Box Styling */
        .report-box {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.04);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .report-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.08);
        }

        .report-box::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--box-gradient);
        }

        .report-box:hover::before {
            height: 6px;
        }

        .icon-container {
            width: 64px;
            height: 64px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            position: relative;
            z-index: 1;
        }

        .count-badge {
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(0, 0, 0, 0.1);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        /* Table Styling */
        .bank-table {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        }

        .bank-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 600;
            padding: 12px 16px;
            text-align: left;
        }

        .bank-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
        }

        .bank-table tr:hover {
            background: #f8fafc;
        }

        /* Status badges */
        .status-badge {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }

        .status-reconciled {
            background: #d1fae5;
            color: #065f46;
        }

        .status-unreconciled {
            background: #fef3c7;
            color: #92400e;
        }

        .status-cleared {
            background: #dbeafe;
            color: #1e40af;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }

        /* Transaction type colors */
        .transaction-deposit {
            color: #10b981;
            font-weight: 600;
        }

        .transaction-withdrawal {
            color: #ef4444;
            font-weight: 600;
        }

        .transaction-transfer {
            color: #3b82f6;
            font-weight: 600;
        }

        /* Balance indicators */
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
            font-weight: 600;
        }

        /* Filter panel */
        .filter-panel {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
        }

        /* Reconciliation status */
        .reconciliation-good {
            border-left: 4px solid #10b981;
        }

        .reconciliation-warning {
            border-left: 4px solid #f59e0b;
        }

        .reconciliation-danger {
            border-left: 4px solid #ef4444;
        }

        /* Export buttons */
        .export-btn {
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .export-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        /* Sidebar */
        .sidebar-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .sidebar-link:hover:not(.active) {
            background-color: #f3f4f6;
        }

        /* Loading animation */
        @keyframes pulse {

            0%,
            100% {
                opacity: 1;
            }

            50% {
                opacity: 0.5;
            }
        }

        .loading {
            animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
        }

        /* Quick action buttons */
        .quick-action-btn {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .quick-action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        /* Trend indicators */
        .trend-good {
            color: #10b981;
        }

        .trend-warning {
            color: #f59e0b;
        }

        .trend-critical {
            color: #ef4444;
        }

        .trend-positive {
            color: #10b981;
        }

        .trend-negative {
            color: #ef4444;
        }

        /* Cash flow indicators */
        .cash-inflow {
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            color: #065f46;
        }

        .cash-outflow {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            color: #991b1b;
        }

        .cash-flow-badge {
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 10px;
            font-weight: 600;
            display: inline-block;
        }
    </style>
</head>

<body class="flex bg-gray-50">

    <!-- Sidebar -->
    <div class="w-64 bg-white border-r border-gray-200 h-screen flex flex-col sticky top-0">
        <div class="p-6 border-b border-gray-200">
            <h1 class="text-xl font-bold text-gray-800">AccuFlow</h1>
            <p class="text-sm text-gray-500">Accounting System</p>
        </div>
        <nav class="flex-1 p-4 overflow-y-auto">
            <ul class="space-y-2">
                <li>
                    <a href="../../dashboard.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link <?= $activeSection === 'dashboard' ? 'active' : 'text-gray-800' ?>">
                        <i class="fas fa-chart-line w-5 text-center"></i>
                        <span class="text-sm font-medium">Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="../reports/reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link active">
                        <i class="fas fa-chart-bar w-5 text-center"></i>
                        <span class="text-sm font-medium">Reports</span>
                    </a>
                </li>
                <li class="mt-6">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-3 mb-2">Banking & Cash</p>
                </li>
                <li>
                    <a href="banking_reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link bg-blue-50 text-blue-700">
                        <i class="fas fa-university w-5 text-center"></i>
                        <span class="text-sm font-medium">Banking Reports</span>
                    </a>
                </li>
                <li>
                    <a href="bank_ledger.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-university w-5 text-center"></i>
                        <span class="text-sm font-medium">Bank Ledger</span>
                    </a>
                </li>
                <li>
                    <a href="cash_book.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-book w-5 text-center"></i>
                        <span class="text-sm font-medium">Cash Book</span>
                    </a>
                </li>
                <li>
                    <a href="bank_reconciliation.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-balance-scale w-5 text-center"></i>
                        <span class="text-sm font-medium">Reconciliation</span>
                    </a>
                </li>
                <li>
                    <a href="cash_position.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-chart-pie w-5 text-center"></i>
                        <span class="text-sm font-medium">Cash Position</span>
                    </a>
                </li>
                <li>
                    <a href="cash_flow_forecast.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-chart-line w-5 text-center"></i>
                        <span class="text-sm font-medium">Cash Flow</span>
                    </a>
                </li>
            </ul>
        </nav>
        <div class="p-4 border-t border-gray-200 text-xs text-gray-500">
            <p>© 2024 AccuFlow</p>
            <p>Version 1.0.0</p>
        </div>
    </div>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col">

        <!-- Top Header -->
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <div class="relative">
                    <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                    <input type="text" placeholder="Search bank accounts or transactions..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    <i class="fas fa-bell text-gray-600"></i>
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center"><?= $unreconciled_transactions > 0 ? $unreconciled_transactions : '0' ?></span>
                </button>

                <!-- Profile Dropdown -->
                <div class="relative">
                    <button onclick="toggleProfileMenu()"
                        class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                        <i class="fas fa-user-circle text-gray-600"></i>
                        <span class="text-sm font-medium"><?= htmlspecialchars($display_name) ?></span>
                        <i class="fas fa-chevron-down text-xs text-gray-500"></i>
                    </button>
                    <div id="profileMenu"
                        class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-10">
                        <div class="px-4 py-3 border-b">
                            <p class="text-sm font-medium text-gray-800"><?= htmlspecialchars($display_name) ?></p>
                            <p class="text-xs text-gray-500 truncate"><?= htmlspecialchars($user_email) ?></p>
                        </div>
                        <div class="py-1">
                            <a href="../../modules/profile/view_profile.php"
                                class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-user mr-3 text-gray-400"></i> My Profile
                            </a>
                            <a href="../../modules/profile/edit_profile.php"
                                class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-edit mr-3 text-gray-400"></i> Edit Profile
                            </a>
                            <div class="border-t my-1"></div>
                            <a href="../../auth/logout.php"
                                class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-100">
                                <i class="fas fa-sign-out-alt mr-3"></i> Log out
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <main class="flex-1 overflow-y-auto p-6">
            <!-- Header Section -->
            <div class="mb-8">
                <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Banking & Cash Reports</h1>
                        <p class="text-gray-600">Bank reconciliation, cash position, and transaction analysis</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button onclick="runReconciliation()"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-sync-alt mr-2"></i> Run Reconciliation
                        </button>
                        <a href="scheduled_banking_reports.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-clock mr-2"></i> Scheduled
                        </a>
                        <a href="cash_flow_dashboard.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-tachometer-alt mr-2"></i> Dashboard
                        </a>
                    </div>
                </div>

                <!-- Banking Overview Stats -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="stats-card p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Cash Balance</p>
                                <p class="text-2xl font-bold mt-1"><?= formatCurrency($total_cash_balance) ?></p>
                            </div>
                            <i class="fas fa-money-bill-wave text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Bank Accounts</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $total_accounts ?></p>
                            </div>
                            <i class="fas fa-university text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Reconciliation Rate</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= round($reconciliation_rate, 1) ?>%
                                </p>
                            </div>
                            <i class="fas fa-percentage text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Unreconciled Items</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $unreconciled_transactions ?></p>
                            </div>
                            <i class="fas fa-exclamation-triangle text-red-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Date Range & Account Filter -->
            <div class="filter-panel p-6 mb-8">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-filter text-blue-600 mr-2"></i> Report Filters
                </h2>
                <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Start Date</label>
                        <input type="date" name="start_date" value="<?= $startDate ?>"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">End Date</label>
                        <input type="date" name="end_date" value="<?= $endDate ?>"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Account Type</label>
                        <select name="account_type"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($bankAccountTypes as $type): ?>
                                <option value="<?= $type['value'] ?>" <?= isset($type['selected']) ? 'selected' : '' ?>>
                                    <?= $type['label'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Transaction Type</label>
                        <select name="transaction_type"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="all">All Transactions</option>
                            <option value="deposit">Deposits Only</option>
                            <option value="withdrawal">Withdrawals Only</option>
                            <option value="transfer">Transfers Only</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button type="submit"
                            class="w-full px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center justify-center">
                            <i class="fas fa-filter mr-2"></i> Apply Filters
                        </button>
                    </div>
                </form>
            </div>

            <!-- Banking Reports Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-university mr-2 text-blue-600"></i> Core Banking & Cash Reports
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-12">
                <?php foreach ($bankingReports as $report): ?>
                    <div class="report-box p-6 group cursor-pointer"
                        style="--box-gradient: <?= htmlspecialchars($report['color']) ?>"
                        onclick="window.location.href='<?= htmlspecialchars($report['link']) ?>'">

                        <!-- Report Header -->
                        <div class="flex items-start justify-between mb-4">
                            <div class="icon-container" style="background: <?= htmlspecialchars($report['color']) ?>">
                                <i class="<?= htmlspecialchars($report['icon']) ?> text-white"></i>
                            </div>
                            <div class="count-badge"
                                style="color: <?= htmlspecialchars(explode(' ', $report['color'])[0]) ?>">
                                <?= htmlspecialchars($report['count']) ?>
                            </div>
                        </div>

                        <!-- Report Content -->
                        <h3 class="text-lg font-semibold text-gray-800 mb-2 group-hover:text-blue-700 transition-colors">
                            <?= htmlspecialchars($report['title']) ?>
                        </h3>
                        <p class="text-sm text-gray-600 mb-4 leading-relaxed">
                            <?= htmlspecialchars($report['description']) ?>
                        </p>

                        <!-- Key Metrics -->
                        <div class="space-y-2 mb-4">
                            <?php foreach ($report['metrics'] as $metric): ?>
                                <div class="metric-item">
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-600"><?= $metric['label'] ?></span>
                                        <span class="text-sm font-medium"><?= $metric['value'] ?></span>
                                    </div>
                                    <div class="mt-1 text-xs <?= 'trend-' . $metric['trend'] ?>">
                                        <?php if ($metric['trend'] == 'good'): ?>
                                            <i class="fas fa-check-circle mr-1"></i>
                                        <?php elseif ($metric['trend'] == 'warning'): ?>
                                            <i class="fas fa-exclamation-triangle mr-1"></i>
                                        <?php elseif ($metric['trend'] == 'critical'): ?>
                                            <i class="fas fa-times-circle mr-1"></i>
                                        <?php elseif ($metric['trend'] == 'positive'): ?>
                                            <i class="fas fa-arrow-up mr-1"></i>
                                        <?php elseif ($metric['trend'] == 'negative'): ?>
                                            <i class="fas fa-arrow-down mr-1"></i>
                                        <?php endif; ?>
                                        <?= ucfirst($metric['trend']) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Quick Actions -->
                        <div class="flex gap-2 mt-4">
                            <?php foreach ($report['quick_actions'] as $action): ?>
                                <button
                                    onclick="event.stopPropagation(); handleBankingAction('<?= $report['id'] ?>', '<?= $action['action'] ?>')"
                                    class="quick-action-btn bg-gray-100 text-gray-700 hover:bg-gray-200">
                                    <i class="fas fa-<?= $action['icon'] ?>"></i>
                                    <?= $action['label'] ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Bank Accounts Overview -->
            <div class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-university text-blue-600 mr-2"></i> Bank Accounts Summary
                    </h3>
                    <div class="flex gap-2">
                        <button onclick="exportBankAccounts()"
                            class="export-btn bg-blue-100 text-blue-700 hover:bg-blue-200">
                            <i class="fas fa-file-excel"></i> Export
                        </button>
                        <button onclick="printBankAccounts()"
                            class="export-btn bg-gray-100 text-gray-700 hover:bg-gray-200">
                            <i class="fas fa-print"></i> Print
                        </button>
                        <button onclick="addBankAccount()"
                            class="export-btn bg-green-100 text-green-700 hover:bg-green-200">
                            <i class="fas fa-plus"></i> Add Account
                        </button>
                    </div>
                </div>
                <div class="bank-table overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr>
                                <th>Bank Account</th>
                                <th>Bank Name</th>
                                <th>Account Number</th>
                                <th>Currency</th>
                                <th class="text-right">Current Balance</th>
                                <th class="text-right">Reconciled Balance</th>
                                <th>Last Reconciled</th>
                                <th>Reconciliation Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($bank_accounts_data)): ?>
                                <tr>
                                    <td colspan="9" class="text-center py-8 text-gray-500">
                                        No bank accounts configured.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($bank_accounts_data as $row):
                                    $reconciliation_status = $row['unreconciled_count'] == 0 ? 'reconciliation-good' :
                                        ($row['unreconciled_count'] > 5 ? 'reconciliation-danger' : 'reconciliation-warning');
                                    ?>
                                    <tr class="<?= $reconciliation_status ?>">
                                        <td>
                                            <div class="font-medium"><?= htmlspecialchars($row['account_name']) ?></div>
                                            <div class="text-xs text-gray-500">
                                                <?= htmlspecialchars($row['branch'] ?? 'Main Branch') ?></div>
                                        </td>
                                        <td><?= htmlspecialchars($row['bank_name']) ?></td>
                                        <td class="font-mono"><?= htmlspecialchars($row['account_number']) ?></td>
                                        <td>
                                            <span class="text-xs font-medium bg-gray-100 px-2 py-1 rounded">
                                                <?= htmlspecialchars($row['currency'] ?? 'MWK') ?>
                                            </span>
                                        </td>
                                        <td
                                            class="text-right font-semibold <?= $row['current_balance'] > 0 ? 'balance-positive' : ($row['current_balance'] < 0 ? 'balance-negative' : 'balance-zero') ?>">
                                            <?= formatCurrency($row['current_balance']) ?>
                                        </td>
                                        <td class="text-right">
                                            <?= $row['reconciled_balance'] ? formatCurrency($row['reconciled_balance']) : 'N/A' ?>
                                        </td>
                                        <td>
                                            <?= $row['last_reconciled_date'] ? formatDate($row['last_reconciled_date']) : 'Never' ?>
                                        </td>
                                        <td>
                                            <?php if ($row['unreconciled_count'] == 0): ?>
                                                <span class="status-badge status-reconciled">Reconciled</span>
                                            <?php else: ?>
                                                <span class="status-badge status-unreconciled">
                                                    <?= $row['unreconciled_count'] ?> pending
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <button onclick="viewAccountTransactions('<?= $row['id'] ?>')"
                                                class="text-blue-600 hover:text-blue-800 mr-2" title="View Transactions">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button onclick="reconcileAccount('<?= $row['id'] ?>')"
                                                class="text-green-600 hover:text-green-800 mr-2" title="Reconcile">
                                                <i class="fas fa-check-double"></i>
                                            </button>
                                            <button onclick="downloadStatement('<?= $row['id'] ?>')"
                                                class="text-purple-600 hover:text-purple-800" title="Download Statement">
                                                <i class="fas fa-download"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="bg-gray-50 font-semibold">
                            <tr>
                                <td colspan="4" class="text-right">Totals:</td>
                                <td class="text-right"><?= formatCurrency($total_cash_balance) ?></td>
                                <td class="text-right"><?= formatCurrency($total_reconciled_balance) ?></td>
                                <td colspan="3"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Bank Ledger Preview -->
            <div class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-exchange-alt text-green-600 mr-2"></i> Recent Bank Transactions
                    </h3>
                    <div class="flex gap-2">
                        <button onclick="importStatement()"
                            class="export-btn bg-green-100 text-green-700 hover:bg-green-200">
                            <i class="fas fa-file-import"></i> Import Statement
                        </button>
                        <button onclick="recordTransaction()"
                            class="export-btn bg-blue-100 text-blue-700 hover:bg-blue-200">
                            <i class="fas fa-plus"></i> Record Transaction
                        </button>
                    </div>
                </div>
                <div class="bank-table overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Reference</th>
                                <th>Account</th>
                                <th>Description</th>
                                <th class="text-right">Debit (Out)</th>
                                <th class="text-right">Credit (In)</th>
                                <th>Status</th>
                                <th>Entered By</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($bank_ledger_data)): ?>
                                <tr>
                                    <td colspan="9" class="text-center py-8 text-gray-500">
                                        No bank transactions found for the selected period.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($bank_ledger_data as $row): ?>
                                    <tr>
                                        <td><?= formatDate($row['transaction_date']) ?></td>
                                        <td class="font-mono"><?= htmlspecialchars($row['reference_number']) ?></td>
                                        <td>
                                            <div class="text-sm"><?= htmlspecialchars($row['account_name']) ?></div>
                                            <div class="text-xs text-gray-500"><?= htmlspecialchars($row['bank_name']) ?></div>
                                        </td>
                                        <td class="max-w-xs truncate"><?= htmlspecialchars($row['description']) ?></td>
                                        <td
                                            class="text-right <?= $row['transaction_type'] == 'withdrawal' ? 'transaction-withdrawal' : '' ?>">
                                            <?= $row['transaction_type'] == 'withdrawal' ? formatCurrency($row['amount']) : '-' ?>
                                        </td>
                                        <td
                                            class="text-right <?= $row['transaction_type'] == 'deposit' ? 'transaction-deposit' : '' ?>">
                                            <?= $row['transaction_type'] == 'deposit' ? formatCurrency($row['amount']) : '-' ?>
                                        </td>
                                        <td>
                                            <?php if ($row['status'] == 'reconciled'): ?>
                                                <span class="status-badge status-reconciled">Reconciled</span>
                                            <?php else: ?>
                                                <span class="status-badge status-unreconciled">Unreconciled</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="text-sm"><?= htmlspecialchars($row['entered_by']) ?></div>
                                            <div class="text-xs text-gray-500">
                                                <?= date('M d, H:i', strtotime($row['created_at'])) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <button onclick="viewTransaction('<?= $row['reference_number'] ?>')"
                                                class="text-blue-600 hover:text-blue-800 mr-2" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <?php if ($row['status'] == 'unreconciled'): ?>
                                                <button onclick="reconcileTransaction('<?= $row['reference_number'] ?>')"
                                                    class="text-green-600 hover:text-green-800" title="Reconcile">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Outstanding Items for Reconciliation -->
            <div class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-clock text-orange-600 mr-2"></i> Outstanding Items for Reconciliation
                    </h3>
                    <div class="flex gap-2">
                        <button onclick="reconcileAll()"
                            class="export-btn bg-orange-100 text-orange-700 hover:bg-orange-200">
                            <i class="fas fa-check-double"></i> Reconcile All
                        </button>
                        <button onclick="exportOutstanding()"
                            class="export-btn bg-blue-100 text-blue-700 hover:bg-blue-200">
                            <i class="fas fa-file-excel"></i> Export List
                        </button>
                    </div>
                </div>
                <div class="bank-table overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Reference</th>
                                <th>Account</th>
                                <th>Description</th>
                                <th>Days Outstanding</th>
                                <th class="text-right">Amount</th>
                                <th>Type</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($outstanding_data)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-8 text-gray-500">
                                        No outstanding items for reconciliation.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($outstanding_data as $row):
                                    $days_outstanding = $row['days_outstanding'];
                                    $cash_flow_type = $row['transaction_type'] == 'deposit' ? 'cash-inflow' : 'cash-outflow';
                                    ?>
                                    <tr>
                                        <td><?= formatDate($row['transaction_date']) ?></td>
                                        <td class="font-mono"><?= htmlspecialchars($row['reference_number']) ?></td>
                                        <td>
                                            <div class="text-sm"><?= htmlspecialchars($row['account_name']) ?></div>
                                            <div class="text-xs text-gray-500"><?= htmlspecialchars($row['bank_name']) ?></div>
                                        </td>
                                        <td class="max-w-xs truncate"><?= htmlspecialchars($row['description']) ?></td>
                                        <td>
                                            <span
                                                class="<?= $days_outstanding > 30 ? 'text-red-600' : ($days_outstanding > 15 ? 'text-orange-600' : 'text-yellow-600') ?> font-semibold">
                                                <?= $days_outstanding ?> days
                                            </span>
                                        </td>
                                        <td class="text-right font-semibold">
                                            <?= formatCurrency($row['amount']) ?>
                                        </td>
                                        <td>
                                            <span class="cash-flow-badge <?= $cash_flow_type ?>">
                                                <?= ucfirst($row['transaction_type']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button onclick="matchTransaction('<?= $row['reference_number'] ?>')"
                                                class="text-blue-600 hover:text-blue-800 mr-2" title="Match">
                                                <i class="fas fa-exchange-alt"></i>
                                            </button>
                                            <button onclick="reconcileSingle('<?= $row['reference_number'] ?>')"
                                                class="text-green-600 hover:text-green-800 mr-2" title="Reconcile">
                                                <i class="fas fa-check"></i>
                                            </button>
                                            <button onclick="addNote('<?= $row['reference_number'] ?>')"
                                                class="text-purple-600 hover:text-purple-800" title="Add Note">
                                                <i class="fas fa-sticky-note"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Additional Tools & Quick Actions -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Additional Tools -->
                <div class="col-span-2">
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                            <i class="fas fa-tools text-green-600 mr-2"></i> Banking Management Tools
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <?php foreach ($additionalTools as $tool): ?>
                                <div class="export-option">
                                    <div class="flex items-center mb-3">
                                        <div
                                            class="w-10 h-10 rounded-lg bg-gradient-to-r <?= $tool['color'] ?> flex items-center justify-center mr-3">
                                            <i class="<?= $tool['icon'] ?> text-white"></i>
                                        </div>
                                        <div>
                                            <p class="font-medium text-gray-800"><?= $tool['title'] ?></p>
                                            <p class="text-xs text-gray-500"><?= $tool['description'] ?></p>
                                        </div>
                                    </div>
                                    <button
                                        onclick="useBankingTool('<?= strtolower(str_replace(' ', '_', $tool['title'])) ?>')"
                                        class="w-full mt-2 px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 text-sm font-medium">
                                        Launch Tool
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick Banking Actions -->
                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick Banking Actions
                    </h3>
                    <div class="space-y-3">
                        <button onclick="runDailyReconciliation()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-green-500 to-emerald-500 flex items-center justify-center mr-3">
                                <i class="fas fa-sync-alt text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Daily Reconciliation</p>
                                <p class="text-xs text-gray-500">Run daily bank reconciliation</p>
                            </div>
                        </button>
                        <button onclick="generateCashPosition()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-orange-500 to-red-500 flex items-center justify-center mr-3">
                                <i class="fas fa-chart-pie text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Cash Position</p>
                                <p class="text-xs text-gray-500">Generate cash position report</p>
                            </div>
                        </button>
                        <button onclick="scheduleBankingReports()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-purple-500 to-pink-500 flex items-center justify-center mr-3">
                                <i class="fas fa-clock text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Schedule Reports</p>
                                <p class="text-xs text-gray-500">Automatic banking reports</p>
                            </div>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Recent Activity & Export Options -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Recent Activity -->
                <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                    <div class="flex items-center justify-between p-6 border-b">
                        <div class="flex items-center gap-3">
                            <div class="p-2 rounded-lg bg-blue-50">
                                <i class="fas fa-history text-blue-600"></i>
                            </div>
                            <div>
                                <h3 class="font-semibold text-gray-800">Recent Banking Activities</h3>
                                <p class="text-sm text-gray-500">Latest banking operations</p>
                            </div>
                        </div>
                        <a href="banking_activity_log.php"
                            class="text-sm text-blue-600 font-medium hover:text-blue-800">
                            View All <i class="fas fa-arrow-right ml-1"></i>
                        </a>
                    </div>
                    <div class="divide-y">
                        <?php foreach ($recentActivities as $activity): ?>
                            <div class="activity-item">
                                <div class="flex items-center">
                                    <span class="status-indicator status-completed"></span>
                                    <div class="flex-1">
                                        <p class="font-medium text-gray-800"><?= $activity['action'] ?></p>
                                        <p class="text-sm text-gray-500">By <?= $activity['user_name'] ?></p>
                                    </div>
                                    <span class="text-xs text-gray-400"><?= $activity['created_at'] ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Export Options -->
                <div class="bg-white rounded-xl border border-gray-200 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4">Bulk Export Options</h3>
                    <div class="grid grid-cols-2 gap-4">
                        <button onclick="exportAllBankingReports('pdf')"
                            class="p-4 bg-red-50 border border-red-100 rounded-lg hover:bg-red-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-pdf text-red-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">PDF Package</span>
                            <span class="text-xs text-gray-500">All banking reports</span>
                        </button>
                        <button onclick="exportAllBankingReports('excel')"
                            class="p-4 bg-green-50 border border-green-100 rounded-lg hover:bg-green-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-excel text-green-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Excel Data</span>
                            <span class="text-xs text-gray-500">Raw banking data</span>
                        </button>
                        <button onclick="exportAllBankingReports('print')"
                            class="p-4 bg-gray-50 border border-gray-100 rounded-lg hover:bg-gray-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-print text-gray-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Print Ready</span>
                            <span class="text-xs text-gray-500">Formatted reports</span>
                        </button>
                        <button onclick="emailBankingReports()"
                            class="p-4 bg-purple-50 border border-purple-100 rounded-lg hover:bg-purple-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-envelope text-purple-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Email Reports</span>
                            <span class="text-xs text-gray-500">To finance team</span>
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Account Transactions Modal -->
    <div id="transactionsModal"
        class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-6xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Account Transactions</h3>
                <button onclick="hideTransactionsModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6" id="transactionsDetails">
                <!-- Account transactions will be loaded here -->
            </div>
        </div>
    </div>

    <!-- Reconciliation Modal -->
    <div id="reconcileModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-4xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Bank Reconciliation</h3>
                <button onclick="hideReconcileModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6">
                <div id="reconcileDetails"></div>
                <div class="mt-6">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Reconciliation Notes</label>
                    <textarea id="reconciliationNotes" rows="4"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                        placeholder="Enter reconciliation notes..."></textarea>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <button onclick="hideReconcileModal()"
                        class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                        Cancel
                    </button>
                    <button onclick="completeReconciliation()"
                        class="px-6 py-2 bg-gradient-to-r from-green-600 to-emerald-700 text-white rounded-lg hover:opacity-90">
                        Complete Reconciliation
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Profile Menu
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }

        // Close menu when clicking outside
        document.addEventListener('click', function (event) {
            const profileMenu = document.getElementById('profileMenu');
            const profileButton = document.querySelector('[onclick="toggleProfileMenu()"]');

            if (!profileMenu.contains(event.target) && !profileButton.contains(event.target)) {
                profileMenu.classList.add('hidden');
            }
        });

        // Handle Banking Actions
        function handleBankingAction(reportId, action) {
            const reportNames = {
                'bank_ledger': 'Bank Ledger',
                'cash_book': 'Cash Book',
                'bank_reconciliation': 'Bank Reconciliation',
                'outstanding_cheques': 'Outstanding Cheques',
                'deposits_in_transit': 'Deposits in Transit',
                'cash_position_summary': 'Cash Position Summary',
                'bank_charges_interest': 'Bank Charges & Interest',
                'cash_flow_forecast': 'Cash Flow Forecast'
            };

            switch (action) {
                case 'generate':
                    window.location.href = `generate_${reportId}.php`;
                    break;
                case 'view':
                    window.location.href = `${reportId}.php`;
                    break;
                case 'export':
                    exportBankingReport(reportId);
                    break;
                case 'print':
                    printBankingReport(reportId);
                    break;
                case 'filter':
                    showBankingFilterModal(reportId);
                    break;
                case 'reconcile':
                    runReconciliation();
                    break;
                case 'import':
                    importStatement();
                    break;
                case 'report':
                    generateReconciliationReport();
                    break;
                case 'review':
                    reviewOutstanding();
                    break;
                case 'stop':
                    stopCheque();
                    break;
                case 'track':
                    trackDeposits();
                    break;
                case 'confirm':
                    confirmDeposits();
                    break;
                case 'summary':
                    showCashPosition();
                    break;
                case 'analyze':
                    analyzeBanking();
                    break;
                case 'compare':
                    compareBankCharges();
                    break;
                case 'forecast':
                    generateForecast();
                    break;
                case 'schedule':
                    schedulePayments();
                    break;
                default:
                    alert(`Action "${action}" for ${reportNames[reportId]}`);
            }
        }

        // Export Functions
        function exportBankingReport(reportId) {
            alert(`Exporting ${reportId.replace('_', ' ')} report...`);
        }

        function printBankingReport(reportId) {
            alert(`Printing ${reportId.replace('_', ' ')} report...`);
        }

        function exportBankAccounts() {
            alert('Exporting Bank Accounts List to Excel...');
        }

        function printBankAccounts() {
            alert('Printing Bank Accounts Summary...');
        }

        function exportOutstanding() {
            alert('Exporting Outstanding Items List to Excel...');
        }

        function exportAllBankingReports(format) {
            alert(`Exporting all banking reports as ${format.toUpperCase()} package...`);
        }

        // Account Functions
        function viewAccountTransactions(accountId) {
            document.getElementById('transactionsModal').classList.remove('hidden');
            document.getElementById('transactionsDetails').innerHTML = `
                <div class="text-center py-8">
                    <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
                    <p class="text-gray-600">Loading account transactions...</p>
                </div>
            `;

            // Simulate API call
            setTimeout(() => {
                document.getElementById('transactionsDetails').innerHTML = `
                    <div>
                        <div class="grid grid-cols-2 gap-6 mb-6">
                            <div>
                                <h4 class="text-sm font-medium text-gray-500 mb-1">Bank Account</h4>
                                <p class="text-lg font-semibold">Standard Bank Current Account</p>
                            </div>
                            <div>
                                <h4 class="text-sm font-medium text-gray-500 mb-1">Current Balance</h4>
                                <p class="text-lg font-semibold text-blue-600">MWK 1,250,000.00</p>
                            </div>
                        </div>
                        
                        <div class="mb-6">
                            <h4 class="text-sm font-medium text-gray-500 mb-1">Recent Transactions</h4>
                            <div class="bg-gray-50 rounded-lg p-4">
                                <table class="w-full">
                                    <thead>
                                        <tr class="text-sm text-gray-600">
                                            <th class="text-left">Date</th>
                                            <th class="text-left">Description</th>
                                            <th class="text-right">Debit</th>
                                            <th class="text-right">Credit</th>
                                            <th class="text-left">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr class="text-sm">
                                            <td>Jan 15, 2024</td>
                                            <td>Customer Payment - Acme Corp</td>
                                            <td class="text-right">-</td>
                                            <td class="text-right text-green-600">MWK 45,000.00</td>
                                            <td><span class="status-badge status-reconciled">Reconciled</span></td>
                                        </tr>
                                        <tr class="text-sm">
                                            <td>Jan 14, 2024</td>
                                            <td>Vendor Payment - Office Supplies</td>
                                            <td class="text-right text-red-600">MWK 25,000.00</td>
                                            <td class="text-right">-</td>
                                            <td><span class="status-badge status-unreconciled">Unreconciled</span></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        
                        <div class="flex justify-end gap-3">
                            <button onclick="downloadAccountStatement('${accountId}')"
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                Download Statement
                            </button>
                            <button onclick="reconcileAccount('${accountId}')"
                                class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                                Reconcile Now
                            </button>
                        </div>
                    </div>
                `;
            }, 500);
        }

        function hideTransactionsModal() {
            document.getElementById('transactionsModal').classList.add('hidden');
        }

        function reconcileAccount(accountId) {
            document.getElementById('reconcileModal').classList.remove('hidden');
            document.getElementById('reconcileDetails').innerHTML = `
                <div class="mb-4">
                    <h4 class="font-semibold text-gray-800">Reconcile Account: Standard Bank Current Account</h4>
                    <p class="text-sm text-gray-600">Account Number: 1234567890</p>
                </div>
                <div class="bg-gray-50 p-4 rounded-lg mb-4">
                    <div class="grid grid-cols-2 gap-4 text-sm">
                        <div>
                            <p class="text-gray-600">System Balance:</p>
                            <p class="font-semibold">MWK 1,250,000.00</p>
                        </div>
                        <div>
                            <p class="text-gray-600">Bank Statement Balance:</p>
                            <p class="font-semibold">MWK 1,245,000.00</p>
                        </div>
                        <div>
                            <p class="text-gray-600">Difference:</p>
                            <p class="font-semibold text-red-600">MWK 5,000.00</p>
                        </div>
                        <div>
                            <p class="text-gray-600">Unreconciled Items:</p>
                            <p class="font-semibold">3 transactions</p>
                        </div>
                    </div>
                </div>
            `;
        }

        function hideReconcileModal() {
            document.getElementById('reconcileModal').classList.add('hidden');
        }

        function completeReconciliation() {
            const notes = document.getElementById('reconciliationNotes').value;
            if (confirm('Complete reconciliation for this account?')) {
                alert('Reconciliation completed successfully');
                hideReconcileModal();
            }
        }

        function downloadStatement(accountId) {
            alert(`Downloading statement for account ${accountId}...`);
        }

        function addBankAccount() {
            alert('Opening add bank account form...');
        }

        function viewTransaction(referenceNumber) {
            alert(`Viewing transaction ${referenceNumber} details...`);
        }

        function reconcileTransaction(referenceNumber) {
            alert(`Reconciling transaction ${referenceNumber}...`);
        }

        function matchTransaction(referenceNumber) {
            alert(`Matching transaction ${referenceNumber} with bank statement...`);
        }

        function reconcileSingle(referenceNumber) {
            alert(`Reconciling single transaction ${referenceNumber}...`);
        }

        function addNote(referenceNumber) {
            const note = prompt(`Add note for transaction ${referenceNumber}:`);
            if (note) {
                alert('Note added successfully');
            }
        }

        function importStatement() {
            alert('Importing bank statement...');
        }

        function recordTransaction() {
            alert('Opening record transaction form...');
        }

        // Tools and Actions
        function useBankingTool(toolName) {
            alert(`Launching ${toolName.replace('_', ' ')} tool...`);
        }

        function runReconciliation() {
            alert('Running bank reconciliation process...');
        }

        function runDailyReconciliation() {
            alert('Running daily bank reconciliation...');
        }

        function generateCashPosition() {
            alert('Generating cash position report...');
        }

        function reconcileAll() {
            if (confirm('Reconcile all outstanding items?')) {
                alert('Reconciling all outstanding items...');
            }
        }

        function reviewOutstanding() {
            alert('Reviewing outstanding cheques...');
        }

        function stopCheque() {
            alert('Opening stop cheque form...');
        }

        function trackDeposits() {
            alert('Tracking deposits in transit...');
        }

        function confirmDeposits() {
            alert('Confirming deposits...');
        }

        function showCashPosition() {
            alert('Showing cash position summary...');
        }

        function analyzeBanking() {
            alert('Analyzing banking data...');
        }

        function compareBankCharges() {
            alert('Comparing bank charges...');
        }

        function generateForecast() {
            alert('Generating cash flow forecast...');
        }

        function schedulePayments() {
            alert('Scheduling payments...');
        }

        function generateReconciliationReport() {
            alert('Generating reconciliation report...');
        }

        function scheduleBankingReports() {
            alert('Scheduling banking reports...');
        }

        function emailBankingReports() {
            if (confirm('Email banking reports to finance team?')) {
                alert('Emailing banking reports...');
            }
        }

        function downloadAccountStatement(accountId) {
            alert(`Downloading account statement for ${accountId}...`);
        }

        // Set default dates
        document.addEventListener('DOMContentLoaded', function () {
            const today = new Date();
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
            const lastDay = new Date(today.getFullYear(), today.getMonth() + 1, 0);

            // Format dates as YYYY-MM-DD
            const formatDate = (date) => date.toISOString().split('T')[0];

            // Set max date to today for end date
            document.querySelector('input[name="end_date"]').max = formatDate(today);
            document.querySelector('input[name="start_date"]').max = formatDate(today);

            // Auto-refresh notification for unreconciled items
            setTimeout(() => {
                const unreconciledCount = <?= $unreconciled_transactions ?>;
                if (unreconciledCount > 0) {
                    const notification = document.createElement('div');
                    notification.className = 'fixed bottom-4 right-4 bg-orange-500 text-white px-4 py-2 rounded-lg shadow-lg flex items-center animate-pulse z-50';
                    notification.innerHTML = `
                        <i class="fas fa-clock mr-2"></i>
                        <span>${unreconciledCount} item(s) need reconciliation</span>
                    `;
                    document.body.appendChild(notification);

                    setTimeout(() => {
                        notification.remove();
                    }, 10000);
                }
            }, 5000);
        });

        // Search functionality
        document.querySelector('input[type="text"]').addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                const searchTerm = this.value.trim();
                if (searchTerm) {
                    alert(`Searching banking data for: ${searchTerm}`);
                    // In real app, would filter reports and data
                }
            }
        });

        // Reconciliation status warning
        function checkReconciliationStatus() {
            const reconciliationRate = <?= $reconciliation_rate ?>;
            const unreconciledCount = <?= $unreconciled_transactions ?>;

            if (reconciliationRate < 90 || unreconciledCount > 10) {
                const warning = document.createElement('div');
                warning.className = 'fixed top-4 right-4 bg-red-500 text-white px-4 py-3 rounded-lg shadow-lg flex items-center z-50';
                warning.innerHTML = `
                    <i class="fas fa-exclamation-circle mr-2"></i>
                    <div>
                        <p class="font-medium">Reconciliation Alert!</p>
                        <p class="text-sm opacity-90">${unreconciledCount} item(s) pending reconciliation (${reconciliationRate}% complete)</p>
                    </div>
                `;
                document.body.appendChild(warning);

                setTimeout(() => {
                    warning.remove();
                }, 15000);
            }
        }

        // Run reconciliation check on page load
        window.addEventListener('load', checkReconciliationStatus);

        // Cash position analysis
        function analyzeCashPosition() {
            const totalCash = <?= $total_cash_balance ?>;
            const netFlow = <?= $net_cash_flow ?>;

            if (netFlow < 0) {
                const alertDiv = document.createElement('div');
                alertDiv.className = 'mt-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg';
                alertDiv.innerHTML = `
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-triangle text-yellow-600 mr-2"></i>
                        <div>
                            <p class="font-medium text-yellow-800">Cash Flow Alert</p>
                            <p class="text-sm text-yellow-600">Negative net cash flow detected. Review cash position.</p>
                        </div>
                    </div>
                `;
                // Insert after bank accounts table
                const bankAccountsSection = document.querySelector('.mb-8:last-of-type');
                if (bankAccountsSection) {
                    bankAccountsSection.after(alertDiv);
                }
            }
        }

        // Run cash position analysis
        analyzeCashPosition();

        // Calculate cash flow efficiency
        function calculateCashFlowEfficiency() {
            const depositRatio = <?= $total_deposits > 0 ? ($total_withdrawals / $total_deposits) * 100 : 0 ?>;
            if (depositRatio > 100) {
                const efficiencyDiv = document.createElement('div');
                efficiencyDiv.className = 'mt-4 p-4 bg-red-50 border border-red-200 rounded-lg';
                efficiencyDiv.innerHTML = `
                    <div class="flex items-center">
                        <i class="fas fa-chart-line text-red-600 mr-2"></i>
                        <div>
                            <p class="font-medium text-red-800">Cash Efficiency: ${depositRatio.toFixed(1)}%</p>
                            <p class="text-sm text-red-600">Withdrawals exceed deposits. Monitor cash position closely.</p>
                        </div>
                    </div>
                `;
                // Insert after bank accounts table
                const bankAccountsSection = document.querySelector('.mb-8:last-of-type');
                if (bankAccountsSection) {
                    bankAccountsSection.after(efficiencyDiv);
                }
            }
        }

        // Run cash flow efficiency calculation
        calculateCashFlowEfficiency();
    </script>
</body>

</html>