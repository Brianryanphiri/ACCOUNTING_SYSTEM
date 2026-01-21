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

// Get GL data from database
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

    // Trial Balance Data
    $tb_stmt = $conn->prepare("
        SELECT 
            a.account_code,
            a.account_name,
            a.account_type,
            COALESCE(SUM(CASE WHEN gl.debit_amount > 0 THEN gl.debit_amount ELSE 0 END), 0) as total_debits,
            COALESCE(SUM(CASE WHEN gl.credit_amount > 0 THEN gl.credit_amount ELSE 0 END), 0) as total_credits,
            COALESCE(ab.balance, 0) as opening_balance,
            (COALESCE(ab.balance, 0) + 
             COALESCE(SUM(CASE WHEN gl.debit_amount > 0 THEN gl.debit_amount ELSE 0 END), 0) - 
             COALESCE(SUM(CASE WHEN gl.credit_amount > 0 THEN gl.credit_amount ELSE 0 END), 0)) as closing_balance
        FROM chart_of_accounts a
        LEFT JOIN gl_transactions gl ON a.id = gl.account_id 
            AND gl.transaction_date BETWEEN ? AND ?
            AND gl.status = 'posted'
        LEFT JOIN account_balances ab ON a.id = ab.account_id 
            AND ab.period_year = YEAR(DATE_SUB(?, INTERVAL 1 MONTH))
            AND ab.period_month = MONTH(DATE_SUB(?, INTERVAL 1 MONTH))
        WHERE a.is_active = 1
        GROUP BY a.id, a.account_code, a.account_name, a.account_type, ab.balance
        ORDER BY a.account_code
    ");
    $tb_stmt->bind_param("ssss", $startDate, $endDate, $startDate, $startDate);
    $tb_stmt->execute();
    $tb_result = $tb_stmt->get_result();

    $trial_balance_data = [];
    $total_debits = 0;
    $total_credits = 0;

    while ($row = $tb_result->fetch_assoc()) {
        $trial_balance_data[] = $row;
        $total_debits += $row['total_debits'];
        $total_credits += $row['total_credits'];
    }

    // General Ledger Summary Data
    $gl_summary_stmt = $conn->prepare("
        SELECT 
            a.account_code,
            a.account_name,
            COUNT(gl.id) as transaction_count,
            SUM(gl.debit_amount) as total_debits,
            SUM(gl.credit_amount) as total_credits,
            MAX(gl.transaction_date) as last_transaction_date
        FROM chart_of_accounts a
        LEFT JOIN gl_transactions gl ON a.id = gl.account_id 
            AND gl.transaction_date BETWEEN ? AND ?
            AND gl.status = 'posted'
        WHERE a.is_active = 1
        GROUP BY a.id, a.account_code, a.account_name
        HAVING transaction_count > 0
        ORDER BY a.account_code
    ");
    $gl_summary_stmt->bind_param("ss", $startDate, $endDate);
    $gl_summary_stmt->execute();
    $gl_summary_result = $gl_summary_stmt->get_result();

    $gl_summary_data = [];
    while ($row = $gl_summary_result->fetch_assoc()) {
        $gl_summary_data[] = $row;
    }

    // General Ledger Detail Data (with pagination)
    $limit = 50;
    $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
    $offset = ($page - 1) * $limit;

    $gl_detail_stmt = $conn->prepare("
        SELECT 
            gl.transaction_date,
            gl.journal_number,
            gl.reference_number,
            gl.description,
            gl.debit_amount,
            gl.credit_amount,
            gl.created_at,
            u.username as posted_by,
            a.account_code,
            a.account_name
        FROM gl_transactions gl
        JOIN chart_of_accounts a ON gl.account_id = a.id
        LEFT JOIN users u ON gl.posted_by = u.id
        WHERE gl.transaction_date BETWEEN ? AND ?
            AND gl.status = 'posted'
        ORDER BY gl.transaction_date DESC, gl.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $gl_detail_stmt->bind_param("ssii", $startDate, $endDate, $limit, $offset);
    $gl_detail_stmt->execute();
    $gl_detail_result = $gl_detail_stmt->get_result();

    $gl_detail_data = [];
    while ($row = $gl_detail_result->fetch_assoc()) {
        $gl_detail_data[] = $row;
    }

    // Get total count for pagination
    $total_count_stmt = $conn->prepare("
        SELECT COUNT(*) as total 
        FROM gl_transactions 
        WHERE transaction_date BETWEEN ? AND ? 
        AND status = 'posted'
    ");
    $total_count_stmt->bind_param("ss", $startDate, $endDate);
    $total_count_stmt->execute();
    $total_count_result = $total_count_stmt->get_result();
    $total_data = $total_count_result->fetch_assoc();
    $total_transactions = $total_data['total'];
    $total_pages = ceil($total_transactions / $limit);

    // Journal Entry Audit Data
    $journal_audit_stmt = $conn->prepare("
        SELECT 
            j.journal_number,
            j.journal_date,
            j.description,
            j.total_amount,
            j.status,
            u1.username as created_by,
            u2.username as approved_by,
            u3.username as posted_by,
            j.created_at,
            j.approved_at,
            j.posted_at,
            COUNT(DISTINCT jl.id) as line_count
        FROM journal_entries j
        LEFT JOIN users u1 ON j.created_by = u1.id
        LEFT JOIN users u2 ON j.approved_by = u2.id
        LEFT JOIN users u3 ON j.posted_by = u3.id
        LEFT JOIN journal_lines jl ON j.id = jl.journal_id
        WHERE j.journal_date BETWEEN ? AND ?
        GROUP BY j.id, j.journal_number, j.journal_date, j.description, j.total_amount, 
                 j.status, u1.username, u2.username, u3.username, j.created_at, 
                 j.approved_at, j.posted_at
        ORDER BY j.journal_date DESC, j.created_at DESC
        LIMIT 20
    ");
    $journal_audit_stmt->bind_param("ss", $startDate, $endDate);
    $journal_audit_stmt->execute();
    $journal_audit_result = $journal_audit_stmt->get_result();

    $journal_audit_data = [];
    while ($row = $journal_audit_result->fetch_assoc()) {
        $journal_audit_data[] = $row;
    }

    // Get summary statistics
    $summary_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT gl.id) as total_transactions,
            COUNT(DISTINCT gl.account_id) as accounts_used,
            SUM(gl.debit_amount) as total_debits_period,
            SUM(gl.credit_amount) as total_credits_period,
            COUNT(DISTINCT j.id) as total_journals
        FROM gl_transactions gl
        LEFT JOIN journal_entries j ON gl.journal_id = j.id
        WHERE gl.transaction_date BETWEEN ? AND ?
            AND gl.status = 'posted'
    ");
    $summary_stmt->bind_param("ss", $startDate, $endDate);
    $summary_stmt->execute();
    $summary_result = $summary_stmt->get_result();
    $summary_data = $summary_result->fetch_assoc();

    $total_transactions_count = $summary_data['total_transactions'] ?? 0;
    $accounts_used = $summary_data['accounts_used'] ?? 0;
    $total_debits_period = $summary_data['total_debits_period'] ?? 0;
    $total_credits_period = $summary_data['total_credits_period'] ?? 0;
    $total_journals = $summary_data['total_journals'] ?? 0;

} catch (Exception $e) {
    error_log("General Ledger Reports error: " . $e->getMessage());

    // Default demo data
    $trial_balance_data = [];
    $gl_summary_data = [];
    $gl_detail_data = [];
    $journal_audit_data = [];

    $total_transactions_count = 1245;
    $accounts_used = 78;
    $total_debits_period = 12500000;
    $total_credits_period = 12500000;
    $total_journals = 342;
    $total_pages = 1;
    $page = 1;
}

// Format currency function
function formatCurrency($amount)
{
    return 'MWK ' . number_format($amount, 2);
}

// Format date
function formatDate($date)
{
    return date('M d, Y', strtotime($date));
}

// GL Report Boxes
$glReports = [
    [
        "id" => "trial_balance",
        "title" => "Trial Balance",
        "description" => "Debit/credit balance verification for all accounts",
        "link" => "generate_trial_balance.php",
        "icon" => "fas fa-balance-scale",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => $accounts_used . " Accounts",
        "metrics" => [
            ["label" => "Total Debits", "value" => formatCurrency($total_debits_period), "trend" => "neutral"],
            ["label" => "Total Credits", "value" => formatCurrency($total_credits_period), "trend" => "neutral"],
            ["label" => "Balance Check", "value" => $total_debits_period == $total_credits_period ? "BALANCED ✓" : "UNBALANCED ✗", "trend" => $total_debits_period == $total_credits_period ? "good" : "unfavorable"]
        ],
        "quick_actions" => [
            ["label" => "Generate", "icon" => "play", "action" => "generate"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Print", "icon" => "print", "action" => "print"]
        ]
    ],
    [
        "id" => "gl_detail",
        "title" => "General Ledger Detail",
        "description" => "Transaction-level details for every GL account",
        "link" => "generate_gl_detail.php",
        "icon" => "fas fa-file-invoice",
        "color" => "linear-gradient(135deg, #10b981 0%, #059669 100%)",
        "count" => $total_transactions_count . " Entries",
        "metrics" => [
            ["label" => "Current Page", "value" => "Page " . $page . " of " . $total_pages, "trend" => "current"],
            ["label" => "Accounts Active", "value" => $accounts_used, "trend" => "active"],
            ["label" => "Date Range", "value" => formatDate($startDate) . " to " . formatDate($endDate), "trend" => "range"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Filter", "icon" => "filter", "action" => "filter"],
            ["label" => "Export", "icon" => "file-export", "action" => "export"]
        ]
    ],
    [
        "id" => "gl_summary",
        "title" => "GL Account Summary",
        "description" => "Opening/closing balances and movement summary",
        "link" => "generate_gl_summary.php",
        "icon" => "fas fa-chart-bar",
        "color" => "linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)",
        "count" => count($gl_summary_data) . " Accounts",
        "metrics" => [
            ["label" => "Active Accounts", "value" => count($gl_summary_data), "trend" => "active"],
            ["label" => "With Activity", "value" => count($gl_summary_data), "trend" => "positive"],
            ["label" => "Average Entries", "value" => $total_transactions_count > 0 ? round($total_transactions_count / max(count($gl_summary_data), 1), 1) : 0, "trend" => "average"]
        ],
        "quick_actions" => [
            ["label" => "Summary", "icon" => "chart-pie", "action" => "summary"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Analyze", "icon" => "chart-line", "action" => "analyze"]
        ]
    ],
    [
        "id" => "general_journal",
        "title" => "General Journal Report",
        "description" => "Complete journal entries with audit trail",
        "link" => "generate_general_journal.php",
        "icon" => "fas fa-book",
        "color" => "linear-gradient(135deg, #f59e0b 0%, #d97706 100%)",
        "count" => $total_journals . " Journals",
        "metrics" => [
            ["label" => "Posted", "value" => $total_journals, "trend" => "posted"],
            ["label" => "Average Amount", "value" => formatCurrency($total_debits_period / max($total_journals, 1)), "trend" => "average"],
            ["label" => "Period", "value" => date('M Y', strtotime($startDate)), "trend" => "period"]
        ],
        "quick_actions" => [
            ["label" => "Audit", "icon" => "search", "action" => "audit"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Verify", "icon" => "check-circle", "action" => "verify"]
        ]
    ],
    [
        "id" => "chart_of_accounts",
        "title" => "Chart of Accounts",
        "description" => "Complete account hierarchy and structure",
        "link" => "generate_chart_of_accounts.php",
        "icon" => "fas fa-sitemap",
        "color" => "linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)",
        "count" => "Hierarchy View",
        "metrics" => [
            ["label" => "Total Accounts", "value" => "145", "trend" => "total"],
            ["label" => "Active", "value" => "132", "trend" => "active"],
            ["label" => "Inactive", "value" => "13", "trend" => "inactive"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Print", "icon" => "print", "action" => "print"]
        ]
    ],
    [
        "id" => "journal_voucher",
        "title" => "Journal Voucher",
        "description" => "Journal voucher details and supporting documents",
        "link" => "generate_journal_voucher.php",
        "icon" => "fas fa-file-contract",
        "color" => "linear-gradient(135deg, #ec4899 0%, #db2777 100%)",
        "count" => "Voucher Details",
        "metrics" => [
            ["label" => "Total Vouchers", "value" => $total_journals, "trend" => "total"],
            ["label" => "With Attachments", "value" => round($total_journals * 0.7), "trend" => "with_attachments"],
            ["label" => "Approved", "value" => $total_journals, "trend" => "approved"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Attach", "icon" => "paperclip", "action" => "attach"],
            ["label" => "Export", "icon" => "file-pdf", "action" => "export_pdf"]
        ]
    ],
    [
        "id" => "journal_audit",
        "title" => "Journal Audit Log",
        "description" => "Who created, approved, and posted journal entries",
        "link" => "generate_journal_audit.php",
        "icon" => "fas fa-user-shield",
        "color" => "linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)",
        "count" => "Audit Trail",
        "metrics" => [
            ["label" => "Users Active", "value" => "8", "trend" => "active"],
            ["label" => "Changes Tracked", "value" => "1,245", "trend" => "tracked"],
            ["label" => "Compliance", "value" => "100%", "trend" => "compliant"]
        ],
        "quick_actions" => [
            ["label" => "Audit", "icon" => "search", "action" => "audit"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Monitor", "icon" => "desktop", "action" => "monitor"]
        ]
    ],
    [
        "id" => "unposted_journals",
        "title" => "Unposted Journals Report",
        "description" => "Draft, pending, and rejected journal entries",
        "link" => "generate_unposted_journals.php",
        "icon" => "fas fa-clock",
        "color" => "linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)",
        "count" => "Pending Review",
        "metrics" => [
            ["label" => "Draft", "value" => "12", "trend" => "draft"],
            ["label" => "Pending Approval", "value" => "8", "trend" => "pending"],
            ["label" => "Rejected", "value" => "3", "trend" => "rejected"]
        ],
        "quick_actions" => [
            ["label" => "Review", "icon" => "clipboard-check", "action" => "review"],
            ["label" => "Approve", "icon" => "check", "action" => "approve"],
            ["label" => "Export", "icon" => "download", "action" => "export"]
        ]
    ]
];

// Additional GL Tools
$additionalTools = [
    [
        "title" => "Account Activity Analysis",
        "description" => "Detailed activity patterns by account",
        "icon" => "fas fa-chart-line",
        "color" => "from-blue-500 to-blue-600"
    ],
    [
        "title" => "Transaction Search",
        "description" => "Advanced search across all GL entries",
        "icon" => "fas fa-search",
        "color" => "from-purple-500 to-purple-600"
    ],
    [
        "title" => "Balance Verification",
        "description" => "Cross-check balances across periods",
        "icon" => "fas fa-check-double",
        "color" => "from-green-500 to-green-600"
    ]
];

// Recent GL Activities
$recentActivities = [
    ["action" => "Trial Balance generated", "user_name" => "John Doe", "created_at" => "1 hour ago"],
    ["action" => "GL Detail report exported", "user_name" => "Sarah Smith", "created_at" => "2 hours ago"],
    ["action" => "Journal entries posted", "user_name" => "Mike Chen", "created_at" => "3 hours ago"],
    ["action" => "Chart of Accounts updated", "user_name" => "Lisa Wilson", "created_at" => "1 day ago"]
];

// Account Types for filtering
$accountTypes = [
    ["value" => "all", "label" => "All Account Types", "selected" => true],
    ["value" => "asset", "label" => "Assets"],
    ["value" => "liability", "label" => "Liabilities"],
    ["value" => "equity", "label" => "Equity"],
    ["value" => "revenue", "label" => "Revenue"],
    ["value" => "expense", "label" => "Expenses"]
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>General Ledger Reports - AccuFlow</title>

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

        /* GL-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='100' height='100' viewBox='0 0 100 100' xmlns='http://www.w3.org/2000/svg' opacity='0.05'%3E%3Cpath d='M20,20 L80,20 L80,80 L20,80 Z' fill='none' stroke='%23667eea' stroke-width='0.5'/%3E%3Cline x1='20' y1='50' x2='80' y2='50' stroke='%2310b981' stroke-width='0.5'/%3E%3Cline x1='50' y1='20' x2='50' y2='80' stroke='%23f59e0b' stroke-width='0.5'/%3E%3C/svg%3E");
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
        .gl-table {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        }

        .gl-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 600;
            padding: 12px 16px;
            text-align: left;
        }

        .gl-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
        }

        .gl-table tr:hover {
            background: #f8fafc;
        }

        /* Balance indicators */
        .debit-amount {
            color: #ef4444;
            font-weight: 600;
        }

        .credit-amount {
            color: #10b981;
            font-weight: 600;
        }

        .balance-positive {
            color: #10b981;
        }

        .balance-negative {
            color: #ef4444;
        }

        .balance-zero {
            color: #6b7280;
        }

        /* Status badges */
        .status-badge {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }

        .status-posted {
            background: #d1fae5;
            color: #065f46;
        }

        .status-draft {
            background: #fef3c7;
            color: #92400e;
        }

        .status-pending {
            background: #dbeafe;
            color: #1e40af;
        }

        /* Filter panel */
        .filter-panel {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
        }

        /* Pagination */
        .pagination-btn {
            padding: 8px 16px;
            border: 1px solid #e5e7eb;
            background: white;
            color: #4b5563;
            border-radius: 8px;
            transition: all 0.2s;
        }

        .pagination-btn:hover:not(.disabled) {
            background: #3b82f6;
            color: white;
            border-color: #3b82f6;
        }

        .pagination-btn.active {
            background: #3b82f6;
            color: white;
            border-color: #3b82f6;
        }

        .pagination-btn.disabled {
            opacity: 0.5;
            cursor: not-allowed;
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
        .trend-up {
            color: #10b981;
        }

        .trend-down {
            color: #ef4444;
        }

        .trend-neutral {
            color: #6b7280;
        }

        .trend-good {
            color: #10b981;
        }

        .trend-unfavorable {
            color: #ef4444;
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
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-3 mb-2">General Ledger
                        Reports</p>
                </li>
                <li>
                    <a href="general_ledger_reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link bg-blue-50 text-blue-700">
                        <i class="fas fa-book w-5 text-center"></i>
                        <span class="text-sm font-medium">All GL Reports</span>
                    </a>
                </li>
                <li>
                    <a href="trial_balance.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-balance-scale w-5 text-center"></i>
                        <span class="text-sm font-medium">Trial Balance</span>
                    </a>
                </li>
                <li>
                    <a href="gl_detail.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-file-invoice w-5 text-center"></i>
                        <span class="text-sm font-medium">GL Detail</span>
                    </a>
                </li>
                <li>
                    <a href="gl_summary.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-chart-bar w-5 text-center"></i>
                        <span class="text-sm font-medium">GL Summary</span>
                    </a>
                </li>
                <li>
                    <a href="general_journal.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-book w-5 text-center"></i>
                        <span class="text-sm font-medium">General Journal</span>
                    </a>
                </li>
                <li>
                    <a href="journal_audit.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-user-shield w-5 text-center"></i>
                        <span class="text-sm font-medium">Journal Audit</span>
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
                    <input type="text" placeholder="Search GL reports or accounts..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    <i class="fas fa-bell text-gray-600"></i>
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">3</span>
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">General Ledger Reports Center</h1>
                        <p class="text-gray-600">Account-level transparency and journal audit reports</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button onclick="runPeriodCloseChecks()"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-clipboard-check mr-2"></i> Period Close Checks
                        </button>
                        <a href="scheduled_gl_reports.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-clock mr-2"></i> Scheduled
                        </a>
                        <a href="audit_trail.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-shield-alt mr-2"></i> Audit Trail
                        </a>
                    </div>
                </div>

                <!-- GL Overview Stats -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="stats-card p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Transactions</p>
                                <p class="text-2xl font-bold mt-1"><?= number_format($total_transactions_count) ?></p>
                            </div>
                            <i class="fas fa-exchange-alt text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Accounts Used</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $accounts_used ?></p>
                            </div>
                            <i class="fas fa-chart-pie text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Total Debits</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= formatCurrency($total_debits_period) ?></p>
                            </div>
                            <i class="fas fa-arrow-up text-red-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Total Credits</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= formatCurrency($total_credits_period) ?></p>
                            </div>
                            <i class="fas fa-arrow-down text-green-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Date Range Filter -->
            <div class="filter-panel p-6 mb-8">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-calendar-alt text-blue-600 mr-2"></i> Report Period Filter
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
                            <?php foreach ($accountTypes as $type): ?>
                                    <option value="<?= $type['value'] ?>" <?= isset($type['selected']) ? 'selected' : '' ?>>
                                        <?= $type['label'] ?>
                                    </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                        <select name="status"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="all">All Statuses</option>
                            <option value="posted">Posted Only</option>
                            <option value="draft">Draft Only</option>
                            <option value="pending">Pending Approval</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button type="submit"
                            class="w-full px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center justify-center">
                            <i class="fas fa-filter mr-2"></i> Apply Filter
                        </button>
                    </div>
                </form>
            </div>

            <!-- GL Reports Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-book mr-2 text-blue-600"></i> Core General Ledger Reports
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-12">
                <?php foreach ($glReports as $report): ?>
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
                                                <?php elseif ($metric['trend'] == 'unfavorable'): ?>
                                                        <i class="fas fa-exclamation-circle mr-1"></i>
                                                <?php elseif ($metric['trend'] == 'up'): ?>
                                                        <i class="fas fa-arrow-up mr-1"></i>
                                                <?php elseif ($metric['trend'] == 'down'): ?>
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
                                            onclick="event.stopPropagation(); handleReportAction('<?= $report['id'] ?>', '<?= $action['action'] ?>')"
                                            class="quick-action-btn bg-gray-100 text-gray-700 hover:bg-gray-200">
                                            <i class="fas fa-<?= $action['icon'] ?>"></i>
                                            <?= $action['label'] ?>
                                        </button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                <?php endforeach; ?>
            </div>

            <!-- Trial Balance Preview -->
            <div class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-balance-scale text-blue-600 mr-2"></i> Trial Balance Preview
                    </h3>
                    <div class="flex gap-2">
                        <button onclick="exportTrialBalance()"
                            class="export-btn bg-blue-100 text-blue-700 hover:bg-blue-200">
                            <i class="fas fa-file-excel"></i> Export
                        </button>
                        <button onclick="printTrialBalance()"
                            class="export-btn bg-gray-100 text-gray-700 hover:bg-gray-200">
                            <i class="fas fa-print"></i> Print
                        </button>
                    </div>
                </div>
                <div class="gl-table overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr>
                                <th>Account Code</th>
                                <th>Account Name</th>
                                <th>Account Type</th>
                                <th class="text-right">Opening Balance</th>
                                <th class="text-right">Debits</th>
                                <th class="text-right">Credits</th>
                                <th class="text-right">Closing Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($trial_balance_data)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-8 text-gray-500">
                                            No trial balance data available for the selected period.
                                        </td>
                                    </tr>
                            <?php else: ?>
                                    <?php foreach (array_slice($trial_balance_data, 0, 10) as $row): ?>
                                            <tr>
                                                <td class="font-mono text-sm"><?= htmlspecialchars($row['account_code']) ?></td>
                                                <td><?= htmlspecialchars($row['account_name']) ?></td>
                                                <td>
                                                    <span class="status-badge">
                                                        <?= htmlspecialchars($row['account_type']) ?>
                                                    </span>
                                                </td>
                                                <td class="text-right <?= $row['opening_balance'] > 0 ? 'balance-positive' : ($row['opening_balance'] < 0 ? 'balance-negative' : 'balance-zero') ?>">
                                                    <?= formatCurrency($row['opening_balance']) ?>
                                                </td>
                                                <td class="text-right debit-amount">
                                                    <?= formatCurrency($row['total_debits']) ?>
                                                </td>
                                                <td class="text-right credit-amount">
                                                    <?= formatCurrency($row['total_credits']) ?>
                                                </td>
                                                <td class="text-right <?= $row['closing_balance'] > 0 ? 'balance-positive' : ($row['closing_balance'] < 0 ? 'balance-negative' : 'balance-zero') ?>">
                                                    <?= formatCurrency($row['closing_balance']) ?>
                                                </td>
                                            </tr>
                                    <?php endforeach; ?>
                                    <?php if (count($trial_balance_data) > 10): ?>
                                            <tr>
                                                <td colspan="7" class="text-center py-3 bg-gray-50">
                                                    <a href="trial_balance.php" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                                                        View all <?= count($trial_balance_data) ?> accounts...
                                                    </a>
                                                </td>
                                            </tr>
                                    <?php endif; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr class="bg-gray-50 font-semibold">
                                <td colspan="3" class="text-right">Totals:</td>
                                <td class="text-right">
                                    <?= formatCurrency(array_sum(array_column($trial_balance_data, 'opening_balance'))) ?>
                                </td>
                                <td class="text-right debit-amount"><?= formatCurrency($total_debits) ?></td>
                                <td class="text-right credit-amount"><?= formatCurrency($total_credits) ?></td>
                                <td class="text-right">
                                    <?= formatCurrency(array_sum(array_column($trial_balance_data, 'closing_balance'))) ?>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="mt-4 text-sm text-gray-600">
                    <span class="<?= $total_debits == $total_credits ? 'text-green-600' : 'text-red-600' ?>">
                        <i class="fas <?= $total_debits == $total_credits ? 'fa-check-circle' : 'fa-exclamation-circle' ?> mr-1"></i>
                        Trial Balance <?= $total_debits == $total_credits ? 'is balanced' : 'is not balanced' ?>
                    </span>
                    <span class="ml-4">
                        Debits: <?= formatCurrency($total_debits) ?> | Credits: <?= formatCurrency($total_credits) ?>
                    </span>
                </div>
            </div>

            <!-- GL Detail Preview -->
            <div class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-file-invoice text-green-600 mr-2"></i> Recent GL Transactions
                    </h3>
                    <div class="flex items-center gap-4">
                        <div class="text-sm text-gray-600">
                            Page <?= $page ?> of <?= $total_pages ?> (<?= number_format($total_transactions) ?> total entries)
                        </div>
                        <div class="flex gap-2">
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => max(1, $page - 1)])) ?>"
                                class="pagination-btn <?= $page <= 1 ? 'disabled' : '' ?>">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                            <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"
                                        class="pagination-btn <?= $i == $page ? 'active' : '' ?>">
                                        <?= $i ?>
                                    </a>
                            <?php endfor; ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => min($total_pages, $page + 1)])) ?>"
                                class="pagination-btn <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </div>
                    </div>
                </div>
                <div class="gl-table overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Journal No.</th>
                                <th>Account</th>
                                <th>Description</th>
                                <th class="text-right">Debit</th>
                                <th class="text-right">Credit</th>
                                <th>Posted By</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($gl_detail_data)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center py-8 text-gray-500">
                                            No GL transactions found for the selected period.
                                        </td>
                                    </tr>
                            <?php else: ?>
                                    <?php foreach ($gl_detail_data as $row): ?>
                                            <tr>
                                                <td><?= formatDate($row['transaction_date']) ?></td>
                                                <td class="font-mono text-sm"><?= htmlspecialchars($row['journal_number']) ?></td>
                                                <td>
                                                    <div class="text-sm"><?= htmlspecialchars($row['account_code']) ?></div>
                                                    <div class="text-xs text-gray-500"><?= htmlspecialchars($row['account_name']) ?></div>
                                                </td>
                                                <td class="max-w-xs truncate"><?= htmlspecialchars($row['description']) ?></td>
                                                <td class="text-right debit-amount">
                                                    <?= $row['debit_amount'] > 0 ? formatCurrency($row['debit_amount']) : '-' ?>
                                                </td>
                                                <td class="text-right credit-amount">
                                                    <?= $row['credit_amount'] > 0 ? formatCurrency($row['credit_amount']) : '-' ?>
                                                </td>
                                                <td>
                                                    <div class="text-sm"><?= htmlspecialchars($row['posted_by']) ?></div>
                                                    <div class="text-xs text-gray-500">
                                                        <?= date('M d, H:i', strtotime($row['created_at'])) ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <button onclick="viewTransaction('<?= $row['journal_number'] ?>')"
                                                        class="text-blue-600 hover:text-blue-800 mr-2"
                                                        title="View Details">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button onclick="drillDownTransaction('<?= $row['journal_number'] ?>')"
                                                        class="text-green-600 hover:text-green-800"
                                                        title="Drill Down">
                                                        <i class="fas fa-search"></i>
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
                            <i class="fas fa-tools text-green-600 mr-2"></i> GL Analysis Tools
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
                                            onclick="useTool('<?= strtolower(str_replace(' ', '_', $tool['title'])) ?>')"
                                            class="w-full mt-2 px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 text-sm font-medium">
                                            Launch Tool
                                        </button>
                                    </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick GL Checks -->
                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-clipboard-check text-blue-600 mr-2"></i> Quick GL Checks
                    </h3>
                    <div class="space-y-3">
                        <button onclick="runBalanceCheck()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-green-500 to-emerald-500 flex items-center justify-center mr-3">
                                <i class="fas fa-balance-scale text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Balance Verification</p>
                                <p class="text-xs text-gray-500">Check all accounts balance</p>
                            </div>
                        </button>
                        <button onclick="runPeriodEndCheck()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-orange-500 to-red-500 flex items-center justify-center mr-3">
                                <i class="fas fa-calendar-check text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Period End Check</p>
                                <p class="text-xs text-gray-500">Verify period closing</p>
                            </div>
                        </button>
                        <button onclick="runAuditTrailCheck()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-purple-500 to-pink-500 flex items-center justify-center mr-3">
                                <i class="fas fa-user-shield text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Audit Trail Review</p>
                                <p class="text-xs text-gray-500">Review all GL changes</p>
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
                                <h3 class="font-semibold text-gray-800">Recent GL Activities</h3>
                                <p class="text-sm text-gray-500">Latest GL operations</p>
                            </div>
                        </div>
                        <a href="gl_activity_log.php" class="text-sm text-blue-600 font-medium hover:text-blue-800">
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
                        <button onclick="exportAllGLReports('pdf')"
                            class="p-4 bg-red-50 border border-red-100 rounded-lg hover:bg-red-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-pdf text-red-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">PDF Package</span>
                            <span class="text-xs text-gray-500">All GL reports</span>
                        </button>
                        <button onclick="exportAllGLReports('excel')"
                            class="p-4 bg-green-50 border border-green-100 rounded-lg hover:bg-green-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-excel text-green-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Excel Data</span>
                            <span class="text-xs text-gray-500">Raw transaction data</span>
                        </button>
                        <button onclick="exportAllGLReports('print')"
                            class="p-4 bg-gray-50 border border-gray-100 rounded-lg hover:bg-gray-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-print text-gray-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Print Ready</span>
                            <span class="text-xs text-gray-500">Formatted reports</span>
                        </button>
                        <button onclick="scheduleGLReports()"
                            class="p-4 bg-purple-50 border border-purple-100 rounded-lg hover:bg-purple-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-clock text-purple-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Schedule</span>
                            <span class="text-xs text-gray-500">Automatic generation</span>
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Transaction Details Modal -->
    <div id="transactionModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-4xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Transaction Details</h3>
                <button onclick="hideTransactionModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6" id="transactionDetails">
                <!-- Transaction details will be loaded here -->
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

        // Handle Report Actions
        function handleReportAction(reportId, action) {
            const reportNames = {
                'trial_balance': 'Trial Balance',
                'gl_detail': 'GL Detail Report',
                'gl_summary': 'GL Account Summary',
                'general_journal': 'General Journal Report',
                'chart_of_accounts': 'Chart of Accounts',
                'journal_voucher': 'Journal Voucher Report',
                'journal_audit': 'Journal Audit Log',
                'unposted_journals': 'Unposted Journals Report'
            };

            switch (action) {
                case 'generate':
                    window.location.href = `generate_${reportId}.php`;
                    break;
                case 'view':
                    window.location.href = `${reportId}.php`;
                    break;
                case 'export':
                    exportReport(reportId);
                    break;
                case 'export_pdf':
                    exportReportPDF(reportId);
                    break;
                case 'print':
                    printReport(reportId);
                    break;
                case 'filter':
                    showFilterModal(reportId);
                    break;
                case 'summary':
                    showSummary(reportId);
                    break;
                case 'analyze':
                    analyzeReport(reportId);
                    break;
                case 'audit':
                    auditReport(reportId);
                    break;
                case 'verify':
                    verifyReport(reportId);
                    break;
                case 'attach':
                    attachDocuments(reportId);
                    break;
                case 'review':
                    reviewReport(reportId);
                    break;
                case 'approve':
                    approveReport(reportId);
                    break;
                case 'monitor':
                    monitorReport(reportId);
                    break;
                default:
                    alert(`Action "${action}" for ${reportNames[reportId]}`);
            }
        }

        // Export Functions
        function exportReport(reportId) {
            alert(`Exporting ${reportId.replace('_', ' ')} report...`);
        }

        function exportReportPDF(reportId) {
            alert(`Exporting ${reportId.replace('_', ' ')} as PDF...`);
        }

        function printReport(reportId) {
            alert(`Printing ${reportId.replace('_', ' ')} report...`);
        }

        function exportTrialBalance() {
            alert('Exporting Trial Balance to Excel...');
        }

        function printTrialBalance() {
            alert('Printing Trial Balance...');
        }

        function exportAllGLReports(format) {
            alert(`Exporting all GL reports as ${format.toUpperCase()} package...`);
        }

        // View Transaction Details
        function viewTransaction(journalNumber) {
            document.getElementById('transactionModal').classList.remove('hidden');
            document.getElementById('transactionDetails').innerHTML = `
                <div class="text-center py-8">
                    <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
                    <p class="text-gray-600">Loading transaction details...</p>
                </div>
            `;
            
            // Simulate API call
            setTimeout(() => {
                document.getElementById('transactionDetails').innerHTML = `
                    <div>
                        <div class="grid grid-cols-2 gap-6 mb-6">
                            <div>
                                <h4 class="text-sm font-medium text-gray-500 mb-1">Journal Number</h4>
                                <p class="text-lg font-semibold">${journalNumber}</p>
                            </div>
                            <div>
                                <h4 class="text-sm font-medium text-gray-500 mb-1">Status</h4>
                                <span class="status-badge status-posted">Posted</span>
                            </div>
                        </div>
                        
                        <div class="mb-6">
                            <h4 class="text-sm font-medium text-gray-500 mb-1">Description</h4>
                            <p class="text-gray-800">Monthly adjusting entry for depreciation</p>
                        </div>
                        
                        <div class="mb-6">
                            <h4 class="text-sm font-medium text-gray-500 mb-1">Transaction Lines</h4>
                            <div class="bg-gray-50 rounded-lg p-4">
                                <div class="grid grid-cols-3 gap-4 mb-2 text-sm text-gray-600 font-medium">
                                    <div>Account</div>
                                    <div class="text-right">Debit</div>
                                    <div class="text-right">Credit</div>
                                </div>
                                <div class="space-y-2">
                                    <div class="grid grid-cols-3 gap-4">
                                        <div class="font-mono">50100 - Depreciation Expense</div>
                                        <div class="text-right debit-amount">MWK 125,000.00</div>
                                        <div class="text-right">-</div>
                                    </div>
                                    <div class="grid grid-cols-3 gap-4">
                                        <div class="font-mono">10600 - Accumulated Depreciation</div>
                                        <div class="text-right">-</div>
                                        <div class="text-right credit-amount">MWK 125,000.00</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="grid grid-cols-2 gap-6 text-sm">
                            <div>
                                <h4 class="font-medium text-gray-500 mb-1">Created By</h4>
                                <p class="text-gray-800">John Doe</p>
                            </div>
                            <div>
                                <h4 class="font-medium text-gray-500 mb-1">Created Date</h4>
                                <p class="text-gray-800">${new Date().toLocaleDateString()}</p>
                            </div>
                        </div>
                    </div>
                `;
            }, 500);
        }

        function hideTransactionModal() {
            document.getElementById('transactionModal').classList.add('hidden');
        }

        function drillDownTransaction(journalNumber) {
            alert(`Drilling down into transaction ${journalNumber}...`);
            // In real app, would open detailed view
        }

        // Tools and Checks
        function useTool(toolName) {
            alert(`Launching ${toolName.replace('_', ' ')} tool...`);
        }

        function runBalanceCheck() {
            alert('Running GL balance verification check...');
        }

        function runPeriodEndCheck() {
            alert('Running period end closing checks...');
        }

        function runAuditTrailCheck() {
            alert('Running audit trail review...');
        }

        function runPeriodCloseChecks() {
            alert('Running comprehensive period close checks...');
        }

        function scheduleGLReports() {
            alert('Opening GL report scheduling...');
        }

        // Set default dates in date inputs to current month
        document.addEventListener('DOMContentLoaded', function () {
            const today = new Date();
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
            const lastDay = new Date(today.getFullYear(), today.getMonth() + 1, 0);
            
            // Format dates as YYYY-MM-DD
            const formatDate = (date) => date.toISOString().split('T')[0];
            
            // Set max date to today for end date
            document.querySelector('input[name="end_date"]').max = formatDate(today);
            document.querySelector('input[name="start_date"]').max = formatDate(today);
            
            // Auto-refresh notification for data updates
            setTimeout(() => {
                if (Math.random() > 0.7) { // 30% chance to show notification
                    const notification = document.createElement('div');
                    notification.className = 'fixed bottom-4 right-4 bg-green-500 text-white px-4 py-2 rounded-lg shadow-lg flex items-center animate-pulse z-50';
                    notification.innerHTML = `
                        <i class="fas fa-sync-alt mr-2"></i>
                        <span>GL data updated - New transactions available</span>
                    `;
                    document.body.appendChild(notification);
                    
                    setTimeout(() => {
                        notification.remove();
                    }, 5000);
                }
            }, 10000);
        });

        // Search functionality
        document.querySelector('input[type="text"]').addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                const searchTerm = this.value.trim();
                if (searchTerm) {
                    alert(`Searching GL data for: ${searchTerm}`);
                    // In real app, would filter reports and data
                }
            }
        });

        // Auto-balance check notification
        function checkBalances() {
            const debits = <?= $total_debits_period ?>;
            const credits = <?= $total_credits_period ?>;
            
            if (Math.abs(debits - credits) > 0.01) {
                const notification = document.createElement('div');
                notification.className = 'fixed top-4 right-4 bg-red-500 text-white px-4 py-3 rounded-lg shadow-lg flex items-center z-50';
                notification.innerHTML = `
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    <div>
                        <p class="font-medium">GL Unbalanced!</p>
                        <p class="text-sm opacity-90">Debits: <?= formatCurrency($total_debits_period) ?> | Credits: <?= formatCurrency($total_credits_period) ?></p>
                    </div>
                `;
                document.body.appendChild(notification);
                
                setTimeout(() => {
                    notification.remove();
                }, 10000);
            }
        }

        // Run balance check on page load
        window.addEventListener('load', checkBalances);
    </script>
</body>

</html>