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

// Get AP data from database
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

    // AP Aging Report Data
    $aging_stmt = $conn->prepare("
        SELECT 
            v.id as vendor_id,
            v.vendor_name,
            v.vendor_code,
            v.payment_terms,
            COALESCE(SUM(CASE 
                WHEN DATEDIFF(?, b.due_date) BETWEEN 0 AND 30 THEN b.balance_due
                ELSE 0 
            END), 0) as current_amount,
            COALESCE(SUM(CASE 
                WHEN DATEDIFF(?, b.due_date) BETWEEN 31 AND 60 THEN b.balance_due
                ELSE 0 
            END), 0) as days_31_60,
            COALESCE(SUM(CASE 
                WHEN DATEDIFF(?, b.due_date) BETWEEN 61 AND 90 THEN b.balance_due
                ELSE 0 
            END), 0) as days_61_90,
            COALESCE(SUM(CASE 
                WHEN DATEDIFF(?, b.due_date) > 90 THEN b.balance_due
                ELSE 0 
            END), 0) as over_90_days,
            COALESCE(SUM(b.balance_due), 0) as total_balance,
            MAX(b.due_date) as oldest_bill_date,
            COUNT(b.id) as bill_count
        FROM vendors v
        LEFT JOIN bills b ON v.id = b.vendor_id 
            AND b.status = 'unpaid'
            AND b.balance_due > 0
        WHERE v.is_active = 1
        GROUP BY v.id, v.vendor_name, v.vendor_code, v.payment_terms
        HAVING total_balance > 0
        ORDER BY total_balance DESC
    ");
    $today = date('Y-m-d');
    $aging_stmt->bind_param("ssss", $today, $today, $today, $today);
    $aging_stmt->execute();
    $aging_result = $aging_stmt->get_result();
    
    $aging_data = [];
    $total_current = 0;
    $total_31_60 = 0;
    $total_61_90 = 0;
    $total_over_90 = 0;
    $total_ap_balance = 0;
    
    while ($row = $aging_result->fetch_assoc()) {
        $aging_data[] = $row;
        $total_current += $row['current_amount'];
        $total_31_60 += $row['days_31_60'];
        $total_61_90 += $row['days_61_90'];
        $total_over_90 += $row['over_90_days'];
        $total_ap_balance += $row['total_balance'];
    }

    // Bills Register Data
    $bills_stmt = $conn->prepare("
        SELECT 
            b.bill_number,
            b.bill_date,
            b.due_date,
            b.total_amount,
            b.balance_due,
            b.status,
            b.currency,
            b.payment_method,
            v.vendor_name,
            v.vendor_code,
            u.username as entered_by,
            b.created_at,
            b.approved_by,
            b.approved_at
        FROM bills b
        JOIN vendors v ON b.vendor_id = v.id
        LEFT JOIN users u ON b.created_by = u.id
        WHERE b.bill_date BETWEEN ? AND ?
        ORDER BY b.due_date ASC, b.bill_date DESC
        LIMIT 20
    ");
    $bills_stmt->bind_param("ss", $startDate, $endDate);
    $bills_stmt->execute();
    $bills_result = $bills_stmt->get_result();
    
    $bills_data = [];
    while ($row = $bills_result->fetch_assoc()) {
        $bills_data[] = $row;
    }

    // Vendor Balance Summary
    $vendor_balance_stmt = $conn->prepare("
        SELECT 
            v.vendor_name,
            v.vendor_code,
            v.payment_terms,
            v.currency,
            COALESCE(SUM(b.total_amount), 0) as total_billed,
            COALESCE(SUM(CASE WHEN b.status = 'paid' THEN b.total_amount ELSE 0 END), 0) as total_paid,
            COALESCE(SUM(b.balance_due), 0) as total_balance_due,
            COUNT(DISTINCT b.id) as bill_count,
            MAX(b.bill_date) as last_bill_date
        FROM vendors v
        LEFT JOIN bills b ON v.id = b.vendor_id
        WHERE v.is_active = 1
        GROUP BY v.id, v.vendor_name, v.vendor_code, v.payment_terms, v.currency
        ORDER BY total_balance_due DESC
    ");
    $vendor_balance_stmt->execute();
    $vendor_balance_result = $vendor_balance_stmt->get_result();
    
    $vendor_balance_data = [];
    while ($row = $vendor_balance_result->fetch_assoc()) {
        $vendor_balance_data[] = $row;
    }

    // Payment History Data
    $payment_history_stmt = $conn->prepare("
        SELECT 
            p.payment_reference,
            p.payment_date,
            p.amount,
            p.payment_method,
            p.reference_number,
            p.status,
            v.vendor_name,
            v.vendor_code,
            b.bill_number,
            u.username as processed_by,
            p.created_at
        FROM payments p
        JOIN vendors v ON p.vendor_id = v.id
        LEFT JOIN bills b ON p.bill_id = b.id
        LEFT JOIN users u ON p.created_by = u.id
        WHERE p.payment_date BETWEEN ? AND ?
        ORDER BY p.payment_date DESC
        LIMIT 15
    ");
    $payment_history_stmt->bind_param("ss", $startDate, $endDate);
    $payment_history_stmt->execute();
    $payment_history_result = $payment_history_stmt->get_result();
    
    $payment_history_data = [];
    while ($row = $payment_history_result->fetch_assoc()) {
        $payment_history_data[] = $row;
    }

    // Outstanding Payments (due soon)
    $outstanding_stmt = $conn->prepare("
        SELECT 
            b.bill_number,
            b.bill_date,
            b.due_date,
            DATEDIFF(b.due_date, ?) as days_until_due,
            b.total_amount,
            b.balance_due,
            b.currency,
            v.vendor_name,
            v.vendor_code,
            v.payment_terms,
            b.priority
        FROM bills b
        JOIN vendors v ON b.vendor_id = v.id
        WHERE b.status = 'unpaid'
            AND b.balance_due > 0
            AND b.due_date >= ?
            AND b.due_date <= DATE_ADD(?, INTERVAL 30 DAY)
            AND v.is_active = 1
        ORDER BY b.due_date ASC, b.priority DESC, b.balance_due DESC
        LIMIT 15
    ");
    $outstanding_stmt->bind_param("sss", $today, $today, $today);
    $outstanding_stmt->execute();
    $outstanding_result = $outstanding_stmt->get_result();
    
    $outstanding_data = [];
    while ($row = $outstanding_result->fetch_assoc()) {
        $outstanding_data[] = $row;
    }

    // Vendor Credit Notes Data
    $vendor_credit_stmt = $conn->prepare("
        SELECT 
            vcn.credit_note_number,
            vcn.issue_date,
            vcn.reason,
            vcn.total_amount,
            vcn.currency,
            v.vendor_name,
            v.vendor_code,
            b.bill_number as related_bill,
            u.username as issued_by
        FROM vendor_credit_notes vcn
        JOIN vendors v ON vcn.vendor_id = v.id
        LEFT JOIN bills b ON vcn.bill_id = b.id
        LEFT JOIN users u ON vcn.created_by = u.id
        WHERE vcn.issue_date BETWEEN ? AND ?
        ORDER BY vcn.issue_date DESC
        LIMIT 15
    ");
    $vendor_credit_stmt->bind_param("ss", $startDate, $endDate);
    $vendor_credit_stmt->execute();
    $vendor_credit_result = $vendor_credit_stmt->get_result();
    
    $vendor_credit_data = [];
    while ($row = $vendor_credit_result->fetch_assoc()) {
        $vendor_credit_data[] = $row;
    }

    // Get AP Summary Statistics
    $summary_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT b.id) as total_bills,
            COUNT(DISTINCT CASE WHEN b.status = 'unpaid' AND b.balance_due > 0 THEN b.id END) as unpaid_bills,
            COUNT(DISTINCT v.id) as active_vendors,
            COUNT(DISTINCT CASE WHEN b.status = 'paid' THEN b.id END) as paid_bills,
            COALESCE(SUM(b.total_amount), 0) as total_billed,
            COALESCE(SUM(b.balance_due), 0) as total_outstanding,
            COALESCE(SUM(vcn.total_amount), 0) as total_vendor_credits,
            COALESCE(SUM(p.amount), 0) as total_payments
        FROM vendors v
        LEFT JOIN bills b ON v.id = b.vendor_id
        LEFT JOIN vendor_credit_notes vcn ON v.id = vcn.vendor_id AND vcn.issue_date BETWEEN ? AND ?
        LEFT JOIN payments p ON v.id = p.vendor_id AND p.payment_date BETWEEN ? AND ?
        WHERE v.is_active = 1
    ");
    $summary_stmt->bind_param("ssss", $startDate, $endDate, $startDate, $endDate);
    $summary_stmt->execute();
    $summary_result = $summary_stmt->get_result();
    $summary_data = $summary_result->fetch_assoc();

    $total_bills = $summary_data['total_bills'] ?? 0;
    $unpaid_bills = $summary_data['unpaid_bills'] ?? 0;
    $active_vendors = $summary_data['active_vendors'] ?? 0;
    $paid_bills = $summary_data['paid_bills'] ?? 0;
    $total_billed = $summary_data['total_billed'] ?? 0;
    $total_outstanding = $summary_data['total_outstanding'] ?? 0;
    $total_vendor_credits = $summary_data['total_vendor_credits'] ?? 0;
    $total_payments = $summary_data['total_payments'] ?? 0;

    // Calculate payment metrics
    $payment_completion_rate = $total_billed > 0 ? (($total_billed - $total_outstanding) / $total_billed) * 100 : 0;
    $average_days_payable = 45; // Would be calculated from actual data

} catch (Exception $e) {
    error_log("AP Reports error: " . $e->getMessage());
    
    // Default demo data
    $aging_data = [];
    $bills_data = [];
    $vendor_balance_data = [];
    $payment_history_data = [];
    $outstanding_data = [];
    $vendor_credit_data = [];
    
    $total_current = 850000;
    $total_31_60 = 420000;
    $total_61_90 = 180000;
    $total_over_90 = 75000;
    $total_ap_balance = 1525000;
    $total_bills = 287;
    $unpaid_bills = 95;
    $active_vendors = 63;
    $paid_bills = 192;
    $total_billed = 7200000;
    $total_outstanding = 1525000;
    $total_vendor_credits = 85000;
    $total_payments = 5675000;
    $payment_completion_rate = 78.8;
    $average_days_payable = 42;
}

// Format currency function
function formatCurrency($amount) {
    return 'MWK ' . number_format($amount, 2);
}

// Format date
function formatDate($date) {
    return $date ? date('M d, Y', strtotime($date)) : 'N/A';
}

// Calculate days until due (negative = overdue)
function calculateDaysUntilDue($dueDate) {
    if (!$dueDate) return 0;
    $today = new DateTime();
    $due = new DateTime($dueDate);
    $interval = $today->diff($due);
    return $interval->days * ($due > $today ? 1 : -1);
}

// AP Report Boxes
$apReports = [
    [
        "id" => "ap_aging",
        "title" => "AP Aging Report",
        "description" => "Outstanding vendor balances grouped by age buckets",
        "link" => "generate_ap_aging.php",
        "icon" => "fas fa-clock",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => formatCurrency($total_ap_balance),
        "metrics" => [
            ["label" => "Current", "value" => formatCurrency($total_current), "trend" => "good"],
            ["label" => "31-60 Days", "value" => formatCurrency($total_31_60), "trend" => "warning"],
            ["label" => "Over 90 Days", "value" => formatCurrency($total_over_90), "trend" => "critical"]
        ],
        "quick_actions" => [
            ["label" => "Generate", "icon" => "play", "action" => "generate"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Schedule", "icon" => "calendar", "action" => "schedule"]
        ]
    ],
    [
        "id" => "vendor_statement",
        "title" => "Vendor Statement",
        "description" => "Detailed account activity statement per vendor",
        "link" => "generate_vendor_statement.php",
        "icon" => "fas fa-file-invoice",
        "color" => "linear-gradient(135deg, #10b981 0%, #059669 100%)",
        "count" => $active_vendors . " Vendors",
        "metrics" => [
            ["label" => "Statements Ready", "value" => $active_vendors, "trend" => "ready"],
            ["label" => "Payment Terms", "value" => "Net 30", "trend" => "terms"],
            ["label" => "Last Run", "value" => date('M d'), "trend" => "current"]
        ],
        "quick_actions" => [
            ["label" => "Generate", "icon" => "play", "action" => "generate"],
            ["label" => "Email", "icon" => "paper-plane", "action" => "email"],
            ["label" => "Print", "icon" => "print", "action" => "print"]
        ]
    ],
    [
        "id" => "bills_register",
        "title" => "Bills Register",
        "description" => "Complete list of all vendor bills received",
        "link" => "generate_bills_register.php",
        "icon" => "fas fa-receipt",
        "color" => "linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)",
        "count" => $total_bills . " Bills",
        "metrics" => [
            ["label" => "Paid", "value" => $paid_bills, "trend" => "paid"],
            ["label" => "Unpaid", "value" => $unpaid_bills, "trend" => "unpaid"],
            ["label" => "Total Amount", "value" => formatCurrency($total_billed), "trend" => "total"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "file-excel", "action" => "export"],
            ["label" => "Filter", "icon" => "filter", "action" => "filter"]
        ]
    ],
    [
        "id" => "payment_history",
        "title" => "Payment History",
        "description" => "Complete history of vendor payments made",
        "link" => "generate_payment_history.php",
        "icon" => "fas fa-history",
        "color" => "linear-gradient(135deg, #f59e0b 0%, #d97706 100%)",
        "count" => formatCurrency($total_payments),
        "metrics" => [
            ["label" => "Total Payments", "value" => formatCurrency($total_payments), "trend" => "paid"],
            ["label" => "This Period", "value" => formatCurrency($total_payments), "trend" => "period"],
            ["label" => "Completion Rate", "value" => round($payment_completion_rate, 1) . "%", "trend" => $payment_completion_rate > 80 ? "good" : "warning"]
        ],
        "quick_actions" => [
            ["label" => "Review", "icon" => "clipboard-check", "action" => "review"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Reconcile", "icon" => "check-double", "action" => "reconcile"]
        ]
    ],
    [
        "id" => "vendor_credits",
        "title" => "Vendor Credit Notes",
        "description" => "Received credit notes and adjustments",
        "link" => "generate_vendor_credits.php",
        "icon" => "fas fa-credit-card",
        "color" => "linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)",
        "count" => formatCurrency($total_vendor_credits),
        "metrics" => [
            ["label" => "Total Credits", "value" => count($vendor_credit_data), "trend" => "total"],
            ["label" => "Average Amount", "value" => formatCurrency($total_vendor_credits / max(count($vendor_credit_data), 1)), "trend" => "average"],
            ["label" => "This Period", "value" => count($vendor_credit_data), "trend" => "period"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "file-excel", "action" => "export"],
            ["label" => "Apply", "icon" => "check-circle", "action" => "apply"]
        ]
    ],
    [
        "id" => "vendor_balance_summary",
        "title" => "Vendor Balance Summary",
        "description" => "Total AP balances per vendor with payment terms",
        "link" => "generate_vendor_balance.php",
        "icon" => "fas fa-truck",
        "color" => "linear-gradient(135deg, #ec4899 0%, #db2777 100%)",
        "count" => $active_vendors . " Vendors",
        "metrics" => [
            ["label" => "Active Vendors", "value" => $active_vendors, "trend" => "active"],
            ["label" => "Total Outstanding", "value" => formatCurrency($total_outstanding), "trend" => "outstanding"],
            ["label" => "Avg Days Payable", "value" => round($average_days_payable) . " days", "trend" => "average"]
        ],
        "quick_actions" => [
            ["label" => "Summary", "icon" => "chart-pie", "action" => "summary"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Analyze", "icon" => "chart-line", "action" => "analyze"]
        ]
    ],
    [
        "id" => "outstanding_payments",
        "title" => "Outstanding Payments",
        "description" => "Pending payments and payment scheduling",
        "link" => "generate_outstanding_payments.php",
        "icon" => "fas fa-calendar-check",
        "color" => "linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)",
        "count" => formatCurrency($total_outstanding),
        "metrics" => [
            ["label" => "Due Soon", "value" => count($outstanding_data), "trend" => "due"],
            ["label" => "Total Due", "value" => formatCurrency($total_outstanding), "trend" => "total"],
            ["label" => "Avg Days to Due", "value" => "15 days", "trend" => "average"]
        ],
        "quick_actions" => [
            ["label" => "Schedule", "icon" => "calendar", "action" => "schedule"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Process", "icon" => "play-circle", "action" => "process"]
        ]
    ],
    [
        "id" => "expense_analysis",
        "title" => "Expense Analysis",
        "description" => "Expenses by vendor, category, and department",
        "link" => "generate_expense_analysis.php",
        "icon" => "fas fa-chart-bar",
        "color" => "linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)",
        "count" => "Expense Analysis",
        "metrics" => [
            ["label" => "Total Expenses", "value" => formatCurrency($total_billed), "trend" => "expenses"],
            ["label" => "Top Vendor", "value" => "Office Supplies Ltd", "trend" => "top"],
            ["label" => "Growth", "value" => "+8.2%", "trend" => "growth"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Compare", "icon" => "exchange-alt", "action" => "compare"]
        ]
    ]
];

// Additional AP Tools
$additionalTools = [
    [
        "title" => "Payment Scheduler",
        "description" => "Schedule and batch vendor payments",
        "icon" => "fas fa-calendar-alt",
        "color" => "from-blue-500 to-blue-600"
    ],
    [
        "title" => "Vendor Performance",
        "description" => "Analyze vendor payment terms and performance",
        "icon" => "fas fa-chart-line",
        "color" => "from-purple-500 to-purple-600"
    ],
    [
        "title" => "Payment Approval",
        "description" => "Review and approve pending payments",
        "icon" => "fas fa-check-double",
        "color" => "from-green-500 to-green-600"
    ]
];

// Recent AP Activities
$recentActivities = [
    ["action" => "AP Aging Report generated", "user_name" => "John Doe", "created_at" => "1 hour ago"],
    ["action" => "Vendor payment processed", "user_name" => "Sarah Smith", "created_at" => "2 hours ago"],
    ["action" => "Bill approved for payment", "user_name" => "Mike Chen", "created_at" => "3 hours ago"],
    ["action" => "Vendor credit note applied", "user_name" => "Lisa Wilson", "created_at" => "1 day ago"]
];

// Vendor statuses for filtering
$vendorStatuses = [
    ["value" => "all", "label" => "All Vendors", "selected" => true],
    ["value" => "active", "label" => "Active Only"],
    ["value" => "overdue", "label" => "With Overdue"],
    ["value" => "preferred", "label" => "Preferred Vendors"]
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accounts Payable Reports - AccuFlow</title>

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

        /* AP-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='100' height='100' viewBox='0 0 100 100' xmlns='http://www.w3.org/2000/svg' opacity='0.05'%3E%3Cpath d='M20,20 L80,20 L80,80 L20,80 Z' fill='none' stroke='%23667eea' stroke-width='0.5'/%3E%3Ccircle cx='50' cy='50' r='15' fill='none' stroke='%2310b981' stroke-width='0.5'/%3E%3Cpath d='M30,30 L70,70 M70,30 L30,70' stroke='%23f59e0b' stroke-width='0.5'/%3E%3C/svg%3E");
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
        .ap-table {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        }

        .ap-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 600;
            padding: 12px 16px;
            text-align: left;
        }

        .ap-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
        }

        .ap-table tr:hover {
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

        .status-paid {
            background: #d1fae5;
            color: #065f46;
        }

        .status-unpaid {
            background: #fef3c7;
            color: #92400e;
        }

        .status-partial {
            background: #dbeafe;
            color: #1e40af;
        }

        .status-approved {
            background: #d1fae5;
            color: #065f46;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }

        /* Aging bucket colors */
        .aging-current {
            color: #10b981;
            font-weight: 600;
        }

        .aging-31-60 {
            color: #f59e0b;
            font-weight: 600;
        }

        .aging-61-90 {
            color: #f97316;
            font-weight: 600;
        }

        .aging-over-90 {
            color: #ef4444;
            font-weight: 600;
        }

        /* Payment priority indicators */
        .priority-high {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
        }

        .priority-medium {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }

        .priority-low {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }

        .priority-badge {
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 10px;
            font-weight: 600;
            display: inline-block;
        }

        /* Filter panel */
        .filter-panel {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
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

        .trend-up {
            color: #10b981;
        }

        .trend-down {
            color: #ef4444;
        }

        /* Vendor payment status */
        .payment-due-soon {
            border-left: 4px solid #f59e0b;
        }

        .payment-overdue {
            border-left: 4px solid #ef4444;
        }

        .payment-current {
            border-left: 4px solid #10b981;
        }

        /* Payment method colors */
        .payment-bank {
            color: #3b82f6;
        }

        .payment-check {
            color: #8b5cf6;
        }

        .payment-cash {
            color: #10b981;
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
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-3 mb-2">Accounts
                        Payable</p>
                </li>
                <li>
                    <a href="ap_reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link bg-blue-50 text-blue-700">
                        <i class="fas fa-file-invoice w-5 text-center"></i>
                        <span class="text-sm font-medium">AP Reports</span>
                    </a>
                </li>
                <li>
                    <a href="ap_aging.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-clock w-5 text-center"></i>
                        <span class="text-sm font-medium">Aging Report</span>
                    </a>
                </li>
                <li>
                    <a href="vendor_statements.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-file-invoice w-5 text-center"></i>
                        <span class="text-sm font-medium">Vendor Statements</span>
                    </a>
                </li>
                <li>
                    <a href="payment_history.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-history w-5 text-center"></i>
                        <span class="text-sm font-medium">Payment History</span>
                    </a>
                </li>
                <li>
                    <a href="bills_register.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-receipt w-5 text-center"></i>
                        <span class="text-sm font-medium">Bills Register</span>
                    </a>
                </li>
                <li>
                    <a href="vendor_credits.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-credit-card w-5 text-center"></i>
                        <span class="text-sm font-medium">Vendor Credits</span>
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
                    <input type="text" placeholder="Search vendors, bills, or payments..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    <i class="fas fa-bell text-gray-600"></i>
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center"><?= count($outstanding_data) > 0 ? count($outstanding_data) : '0' ?></span>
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Accounts Payable Reports</h1>
                        <p class="text-gray-600">Vendor bills, payment tracking, and cash flow management</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button onclick="runPaymentBatch()"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-play-circle mr-2"></i> Process Payments
                        </button>
                        <a href="scheduled_ap_reports.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-clock mr-2"></i> Scheduled
                        </a>
                        <a href="payment_dashboard.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-tachometer-alt mr-2"></i> Dashboard
                        </a>
                    </div>
                </div>

                <!-- AP Overview Stats -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="stats-card p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Outstanding</p>
                                <p class="text-2xl font-bold mt-1"><?= formatCurrency($total_ap_balance) ?></p>
                            </div>
                            <i class="fas fa-file-invoice-dollar text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Active Vendors</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $active_vendors ?></p>
                            </div>
                            <i class="fas fa-truck text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Payment Rate</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= round($payment_completion_rate, 1) ?>%</p>
                            </div>
                            <i class="fas fa-percentage text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Over 90 Days</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= formatCurrency($total_over_90) ?></p>
                            </div>
                            <i class="fas fa-exclamation-triangle text-red-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Date Range & Vendor Filter -->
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
                        <label class="block text-sm font-medium text-gray-700 mb-2">Vendor Status</label>
                        <select name="vendor_status"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($vendorStatuses as $status): ?>
                                <option value="<?= $status['value'] ?>" <?= isset($status['selected']) ? 'selected' : '' ?>>
                                    <?= $status['label'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Aging Bucket</label>
                        <select name="aging_bucket"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="all">All Ages</option>
                            <option value="current">Current (0-30 days)</option>
                            <option value="31-60">31-60 Days</option>
                            <option value="61-90">61-90 Days</option>
                            <option value="over_90">Over 90 Days</option>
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

            <!-- AP Reports Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-file-invoice mr-2 text-blue-600"></i> Core AP Reports
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-12">
                <?php foreach ($apReports as $report): ?>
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
                                    onclick="event.stopPropagation(); handleAPAction('<?= $report['id'] ?>', '<?= $action['action'] ?>')"
                                    class="quick-action-btn bg-gray-100 text-gray-700 hover:bg-gray-200">
                                    <i class="fas fa-<?= $action['icon'] ?>"></i>
                                    <?= $action['label'] ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- AP Aging Preview -->
            <div class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-clock text-blue-600 mr-2"></i> AP Aging Summary
                    </h3>
                    <div class="flex gap-2">
                        <button onclick="exportAPAging()"
                            class="export-btn bg-blue-100 text-blue-700 hover:bg-blue-200">
                            <i class="fas fa-file-excel"></i> Export
                        </button>
                        <button onclick="printAPAging()"
                            class="export-btn bg-gray-100 text-gray-700 hover:bg-gray-200">
                            <i class="fas fa-print"></i> Print
                        </button>
                        <button onclick="sendAgingToFinance()"
                            class="export-btn bg-green-100 text-green-700 hover:bg-green-200">
                            <i class="fas fa-envelope"></i> Email
                        </button>
                    </div>
                </div>
                <div class="ap-table overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr>
                                <th>Vendor</th>
                                <th>Payment Terms</th>
                                <th class="text-right">Current (0-30)</th>
                                <th class="text-right">31-60 Days</th>
                                <th class="text-right">61-90 Days</th>
                                <th class="text-right">Over 90 Days</th>
                                <th class="text-right">Total Balance</th>
                                <th>Oldest Bill</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($aging_data)): ?>
                                <tr>
                                    <td colspan="9" class="text-center py-8 text-gray-500">
                                        No outstanding AP balances found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach (array_slice($aging_data, 0, 10) as $row): 
                                    $payment_status = $row['over_90_days'] > 0 ? 'payment-overdue' : 
                                                    ($row['current_amount'] > $row['over_90_days'] * 3 ? 'payment-due-soon' : 'payment-current');
                                ?>
                                    <tr class="<?= $payment_status ?>">
                                        <td>
                                            <div class="font-medium"><?= htmlspecialchars($row['vendor_name']) ?></div>
                                            <div class="text-xs text-gray-500"><?= htmlspecialchars($row['vendor_code']) ?></div>
                                        </td>
                                        <td>
                                            <span class="text-xs font-medium bg-gray-100 px-2 py-1 rounded">
                                                <?= htmlspecialchars($row['payment_terms'] ?? 'Net 30') ?>
                                            </span>
                                        </td>
                                        <td class="text-right aging-current">
                                            <?= $row['current_amount'] > 0 ? formatCurrency($row['current_amount']) : '-' ?>
                                        </td>
                                        <td class="text-right aging-31-60">
                                            <?= $row['days_31_60'] > 0 ? formatCurrency($row['days_31_60']) : '-' ?>
                                        </td>
                                        <td class="text-right aging-61-90">
                                            <?= $row['days_61_90'] > 0 ? formatCurrency($row['days_61_90']) : '-' ?>
                                        </td>
                                        <td class="text-right aging-over-90">
                                            <?= $row['over_90_days'] > 0 ? formatCurrency($row['over_90_days']) : '-' ?>
                                        </td>
                                        <td class="text-right font-semibold">
                                            <?= formatCurrency($row['total_balance']) ?>
                                        </td>
                                        <td>
                                            <?= $row['oldest_bill_date'] ? formatDate($row['oldest_bill_date']) : 'N/A' ?>
                                        </td>
                                        <td>
                                            <button onclick="viewVendorAP('<?= $row['vendor_id'] ?>')"
                                                class="text-blue-600 hover:text-blue-800 mr-2"
                                                title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button onclick="schedulePayment('<?= $row['vendor_id'] ?>')"
                                                class="text-green-600 hover:text-green-800"
                                                title="Schedule Payment">
                                                <i class="fas fa-calendar-check"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (count($aging_data) > 10): ?>
                                    <tr>
                                        <td colspan="9" class="text-center py-3 bg-gray-50">
                                            <a href="ap_aging.php" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                                                View all <?= count($aging_data) ?> vendors...
                                            </a>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="bg-gray-50 font-semibold">
                            <tr>
                                <td colspan="2">Totals:</td>
                                <td class="text-right aging-current"><?= formatCurrency($total_current) ?></td>
                                <td class="text-right aging-31-60"><?= formatCurrency($total_31_60) ?></td>
                                <td class="text-right aging-61-90"><?= formatCurrency($total_61_90) ?></td>
                                <td class="text-right aging-over-90"><?= formatCurrency($total_over_90) ?></td>
                                <td class="text-right"><?= formatCurrency($total_ap_balance) ?></td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-4 text-sm">
                    <div class="bg-green-50 p-3 rounded-lg">
                        <div class="font-medium text-green-800">Current (0-30 days)</div>
                        <div class="text-green-600"><?= formatCurrency($total_current) ?></div>
                        <div class="text-xs text-green-500"><?= $total_ap_balance > 0 ? round(($total_current / $total_ap_balance) * 100, 1) : 0 ?>% of total</div>
                    </div>
                    <div class="bg-yellow-50 p-3 rounded-lg">
                        <div class="font-medium text-yellow-800">31-60 Days</div>
                        <div class="text-yellow-600"><?= formatCurrency($total_31_60) ?></div>
                        <div class="text-xs text-yellow-500"><?= $total_ap_balance > 0 ? round(($total_31_60 / $total_ap_balance) * 100, 1) : 0 ?>% of total</div>
                    </div>
                    <div class="bg-orange-50 p-3 rounded-lg">
                        <div class="font-medium text-orange-800">61-90 Days</div>
                        <div class="text-orange-600"><?= formatCurrency($total_61_90) ?></div>
                        <div class="text-xs text-orange-500"><?= $total_ap_balance > 0 ? round(($total_61_90 / $total_ap_balance) * 100, 1) : 0 ?>% of total</div>
                    </div>
                    <div class="bg-red-50 p-3 rounded-lg">
                        <div class="font-medium text-red-800">Over 90 Days</div>
                        <div class="text-red-600"><?= formatCurrency($total_over_90) ?></div>
                        <div class="text-xs text-red-500"><?= $total_ap_balance > 0 ? round(($total_over_90 / $total_ap_balance) * 100, 1) : 0 ?>% of total</div>
                    </div>
                </div>
            </div>

            <!-- Outstanding Payments Preview -->
            <div class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-calendar-check text-orange-600 mr-2"></i> Outstanding Payments Due Soon
                    </h3>
                    <div class="flex gap-2">
                        <button onclick="processBatchPayments()"
                            class="export-btn bg-orange-100 text-orange-700 hover:bg-orange-200">
                            <i class="fas fa-play-circle"></i> Process Batch
                        </button>
                        <button onclick="exportOutstanding()"
                            class="export-btn bg-blue-100 text-blue-700 hover:bg-blue-200">
                            <i class="fas fa-file-excel"></i> Export List
                        </button>
                    </div>
                </div>
                <div class="ap-table overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr>
                                <th>Bill No</th>
                                <th>Vendor</th>
                                <th>Due Date</th>
                                <th>Days Until Due</th>
                                <th class="text-right">Amount Due</th>
                                <th>Payment Terms</th>
                                <th>Priority</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($outstanding_data)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-8 text-gray-500">
                                        No outstanding payments due soon.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($outstanding_data as $row): 
                                    $days_until_due = $row['days_until_due'];
                                    $priority = $days_until_due <= 7 ? 'High' : ($days_until_due <= 14 ? 'Medium' : 'Low');
                                    $priority_class = $priority == 'High' ? 'priority-high' : ($priority == 'Medium' ? 'priority-medium' : 'priority-low');
                                ?>
                                    <tr>
                                        <td class="font-mono"><?= htmlspecialchars($row['bill_number']) ?></td>
                                        <td>
                                            <div class="font-medium"><?= htmlspecialchars($row['vendor_name']) ?></div>
                                            <div class="text-xs text-gray-500"><?= htmlspecialchars($row['vendor_code']) ?></div>
                                        </td>
                                        <td><?= formatDate($row['due_date']) ?></td>
                                        <td>
                                            <span class="<?= $days_until_due <= 7 ? 'text-red-600' : ($days_until_due <= 14 ? 'text-orange-600' : 'text-yellow-600') ?> font-semibold">
                                                <?= $days_until_due ?> days
                                            </span>
                                        </td>
                                        <td class="text-right font-semibold">
                                            <?= formatCurrency($row['balance_due']) ?>
                                        </td>
                                        <td>
                                            <span class="text-xs font-medium bg-gray-100 px-2 py-1 rounded">
                                                <?= htmlspecialchars($row['payment_terms'] ?? 'Net 30') ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="priority-badge <?= $priority_class ?>">
                                                <?= $priority ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button onclick="approvePayment('<?= $row['bill_number'] ?>')"
                                                class="text-blue-600 hover:text-blue-800 mr-2"
                                                title="Approve Payment">
                                                <i class="fas fa-check"></i>
                                            </button>
                                            <button onclick="scheduleSinglePayment('<?= $row['bill_number'] ?>')"
                                                class="text-green-600 hover:text-green-800 mr-2"
                                                title="Schedule Payment">
                                                <i class="fas fa-calendar-alt"></i>
                                            </button>
                                            <button onclick="viewBill('<?= $row['bill_number'] ?>')"
                                                class="text-purple-600 hover:text-purple-800"
                                                title="View Bill">
                                                <i class="fas fa-eye"></i>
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
                            <i class="fas fa-tools text-green-600 mr-2"></i> AP Management Tools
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
                                        onclick="useAPTool('<?= strtolower(str_replace(' ', '_', $tool['title'])) ?>')"
                                        class="w-full mt-2 px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 text-sm font-medium">
                                        Launch Tool
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick AP Actions -->
                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick AP Actions
                    </h3>
                    <div class="space-y-3">
                        <button onclick="generatePaymentSchedule()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-green-500 to-emerald-500 flex items-center justify-center mr-3">
                                <i class="fas fa-calendar-alt text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Generate Schedule</p>
                                <p class="text-xs text-gray-500">Payment schedule for next week</p>
                            </div>
                        </button>
                        <button onclick="runVendorAnalysis()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-orange-500 to-red-500 flex items-center justify-center mr-3">
                                <i class="fas fa-chart-line text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Vendor Analysis</p>
                                <p class="text-xs text-gray-500">Analyze vendor performance</p>
                            </div>
                        </button>
                        <button onclick="scheduleAPReports()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-purple-500 to-pink-500 flex items-center justify-center mr-3">
                                <i class="fas fa-clock text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Schedule Reports</p>
                                <p class="text-xs text-gray-500">Automatic AP reporting</p>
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
                                <h3 class="font-semibold text-gray-800">Recent AP Activities</h3>
                                <p class="text-sm text-gray-500">Latest AP operations</p>
                            </div>
                        </div>
                        <a href="ap_activity_log.php" class="text-sm text-blue-600 font-medium hover:text-blue-800">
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
                        <button onclick="exportAllAPReports('pdf')"
                            class="p-4 bg-red-50 border border-red-100 rounded-lg hover:bg-red-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-pdf text-red-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">PDF Package</span>
                            <span class="text-xs text-gray-500">All AP reports</span>
                        </button>
                        <button onclick="exportAllAPReports('excel')"
                            class="p-4 bg-green-50 border border-green-100 rounded-lg hover:bg-green-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-excel text-green-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Excel Data</span>
                            <span class="text-xs text-gray-500">Raw AP data</span>
                        </button>
                        <button onclick="exportAllAPReports('print')"
                            class="p-4 bg-gray-50 border border-gray-100 rounded-lg hover:bg-gray-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-print text-gray-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Print Ready</span>
                            <span class="text-xs text-gray-500">Formatted reports</span>
                        </button>
                        <button onclick="emailPaymentSchedule()"
                            class="p-4 bg-purple-50 border border-purple-100 rounded-lg hover:bg-purple-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-envelope text-purple-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Email Schedule</span>
                            <span class="text-xs text-gray-500">Payment schedule</span>
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Vendor Details Modal -->
    <div id="vendorModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-4xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Vendor AP Details</h3>
                <button onclick="hideVendorModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6" id="vendorDetails">
                <!-- Vendor details will be loaded here -->
            </div>
        </div>
    </div>

    <!-- Payment Approval Modal -->
    <div id="paymentModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-2xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Approve Payment</h3>
                <button onclick="hidePaymentModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6">
                <div id="paymentDetails"></div>
                <div class="mt-6">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Payment Method</label>
                    <select id="paymentMethod"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="check">Check</option>
                        <option value="cash">Cash</option>
                        <option value="credit_card">Credit Card</option>
                    </select>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <button onclick="hidePaymentModal()"
                        class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                        Cancel
                    </button>
                    <button onclick="confirmPayment()"
                        class="px-6 py-2 bg-gradient-to-r from-green-600 to-emerald-700 text-white rounded-lg hover:opacity-90">
                        Approve Payment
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

        // Handle AP Actions
        function handleAPAction(reportId, action) {
            const reportNames = {
                'ap_aging': 'AP Aging Report',
                'vendor_statement': 'Vendor Statement',
                'bills_register': 'Bills Register',
                'payment_history': 'Payment History',
                'vendor_credits': 'Vendor Credit Notes',
                'vendor_balance_summary': 'Vendor Balance Summary',
                'outstanding_payments': 'Outstanding Payments',
                'expense_analysis': 'Expense Analysis'
            };

            switch (action) {
                case 'generate':
                    window.location.href = `generate_${reportId}.php`;
                    break;
                case 'view':
                    window.location.href = `${reportId}.php`;
                    break;
                case 'export':
                    exportAPReport(reportId);
                    break;
                case 'email':
                    emailAPReport(reportId);
                    break;
                case 'schedule':
                    schedulePayments();
                    break;
                case 'print':
                    printAPReport(reportId);
                    break;
                case 'filter':
                    showAPFilterModal(reportId);
                    break;
                case 'summary':
                    showAPSummary(reportId);
                    break;
                case 'analyze':
                    analyzeAPReport(reportId);
                    break;
                case 'review':
                    reviewPayments();
                    break;
                case 'reconcile':
                    reconcilePayments();
                    break;
                case 'apply':
                    applyCreditNotes();
                    break;
                case 'process':
                    processPayments();
                    break;
                case 'compare':
                    compareExpenses();
                    break;
                default:
                    alert(`Action "${action}" for ${reportNames[reportId]}`);
            }
        }

        // Export Functions
        function exportAPReport(reportId) {
            alert(`Exporting ${reportId.replace('_', ' ')} report...`);
        }

        function emailAPReport(reportId) {
            alert(`Emailing ${reportId.replace('_', ' ')} report...`);
        }

        function printAPReport(reportId) {
            alert(`Printing ${reportId.replace('_', ' ')} report...`);
        }

        function exportAPAging() {
            alert('Exporting AP Aging Report to Excel...');
        }

        function printAPAging() {
            alert('Printing AP Aging Report...');
        }

        function sendAgingToFinance() {
            alert('Sending AP Aging Report to finance department...');
        }

        function exportOutstanding() {
            alert('Exporting Outstanding Payments List to Excel...');
        }

        function exportAllAPReports(format) {
            alert(`Exporting all AP reports as ${format.toUpperCase()} package...`);
        }

        // Vendor Functions
        function viewVendorAP(vendorId) {
            document.getElementById('vendorModal').classList.remove('hidden');
            document.getElementById('vendorDetails').innerHTML = `
                <div class="text-center py-8">
                    <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
                    <p class="text-gray-600">Loading vendor details...</p>
                </div>
            `;
            
            // Simulate API call
            setTimeout(() => {
                document.getElementById('vendorDetails').innerHTML = `
                    <div>
                        <div class="grid grid-cols-2 gap-6 mb-6">
                            <div>
                                <h4 class="text-sm font-medium text-gray-500 mb-1">Vendor Name</h4>
                                <p class="text-lg font-semibold">Office Supplies Ltd</p>
                            </div>
                            <div>
                                <h4 class="text-sm font-medium text-gray-500 mb-1">Payment Terms</h4>
                                <p class="text-lg font-semibold">Net 30</p>
                            </div>
                        </div>
                        
                        <div class="mb-6">
                            <h4 class="text-sm font-medium text-gray-500 mb-1">AP Summary</h4>
                            <div class="bg-gray-50 rounded-lg p-4">
                                <div class="grid grid-cols-4 gap-4 text-center">
                                    <div>
                                        <div class="text-sm text-gray-600">Total Balance</div>
                                        <div class="text-lg font-semibold">MWK 85,000.00</div>
                                    </div>
                                    <div>
                                        <div class="text-sm text-gray-600">Current</div>
                                        <div class="text-lg font-semibold text-green-600">MWK 45,000.00</div>
                                    </div>
                                    <div>
                                        <div class="text-sm text-gray-600">31-60 Days</div>
                                        <div class="text-lg font-semibold text-yellow-600">MWK 25,000.00</div>
                                    </div>
                                    <div>
                                        <div class="text-sm text-gray-600">Over 90 Days</div>
                                        <div class="text-lg font-semibold text-red-600">MWK 5,000.00</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-6">
                            <h4 class="text-sm font-medium text-gray-500 mb-1">Recent Bills</h4>
                            <div class="space-y-2">
                                <div class="flex justify-between items-center p-2 bg-gray-50 rounded">
                                    <span class="font-mono">BILL-2024-001</span>
                                    <span class="text-sm">Due: Jan 20, 2024</span>
                                    <span class="font-semibold">MWK 25,000.00</span>
                                </div>
                                <div class="flex justify-between items-center p-2 bg-gray-50 rounded">
                                    <span class="font-mono">BILL-2023-125</span>
                                    <span class="text-sm">Due: Dec 15, 2023</span>
                                    <span class="font-semibold">MWK 35,000.00</span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="flex justify-end gap-3">
                            <button onclick="scheduleVendorPayment('${vendorId}')"
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                Schedule Payment
                            </button>
                            <button onclick="viewVendorHistory('${vendorId}')"
                                class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                                View History
                            </button>
                        </div>
                    </div>
                `;
            }, 500);
        }

        function hideVendorModal() {
            document.getElementById('vendorModal').classList.add('hidden');
        }

        function schedulePayment(vendorId) {
            alert(`Scheduling payment for vendor ${vendorId}...`);
        }

        function approvePayment(billNumber) {
            document.getElementById('paymentModal').classList.remove('hidden');
            document.getElementById('paymentDetails').innerHTML = `
                <div class="mb-4">
                    <h4 class="font-semibold text-gray-800">Bill: ${billNumber}</h4>
                    <p class="text-sm text-gray-600">Vendor: Office Supplies Ltd</p>
                    <p class="text-lg font-semibold text-blue-600 mt-2">Amount: MWK 25,000.00</p>
                </div>
            `;
        }

        function hidePaymentModal() {
            document.getElementById('paymentModal').classList.add('hidden');
        }

        function confirmPayment() {
            const method = document.getElementById('paymentMethod').value;
            alert(`Payment approved via ${method}`);
            hidePaymentModal();
        }

        function scheduleSinglePayment(billNumber) {
            alert(`Scheduling single payment for bill ${billNumber}...`);
        }

        function viewBill(billNumber) {
            alert(`Viewing bill ${billNumber} details...`);
        }

        function scheduleVendorPayment(vendorId) {
            alert(`Scheduling payment for vendor ${vendorId}...`);
        }

        function viewVendorHistory(vendorId) {
            alert(`Viewing payment history for vendor ${vendorId}...`);
        }

        // Tools and Actions
        function useAPTool(toolName) {
            alert(`Launching ${toolName.replace('_', ' ')} tool...`);
        }

        function generatePaymentSchedule() {
            alert('Generating payment schedule for next week...');
        }

        function runVendorAnalysis() {
            alert('Running vendor performance analysis...');
        }

        function processBatchPayments() {
            if (confirm('Process batch payments for all due bills?')) {
                alert('Processing batch payments...');
            }
        }

        function processPayments() {
            alert('Processing selected payments...');
        }

        function reconcilePayments() {
            alert('Reconciling vendor payments...');
        }

        function applyCreditNotes() {
            alert('Applying vendor credit notes...');
        }

        function compareExpenses() {
            alert('Opening expense comparison analysis...');
        }

        function runPaymentBatch() {
            alert('Running payment batch processing...');
        }

        function scheduleAPReports() {
            alert('Scheduling AP reports...');
        }

        function emailPaymentSchedule() {
            if (confirm('Email payment schedule to finance team?')) {
                alert('Emailing payment schedule...');
            }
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
            
            // Auto-refresh notification for due payments
            setTimeout(() => {
                const dueSoonCount = <?= count($outstanding_data) ?>;
                if (dueSoonCount > 0) {
                    const notification = document.createElement('div');
                    notification.className = 'fixed bottom-4 right-4 bg-orange-500 text-white px-4 py-2 rounded-lg shadow-lg flex items-center animate-pulse z-50';
                    notification.innerHTML = `
                        <i class="fas fa-calendar-exclamation mr-2"></i>
                        <span>${dueSoonCount} payment(s) due within 30 days</span>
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
                    alert(`Searching AP data for: ${searchTerm}`);
                    // In real app, would filter reports and data
                }
            }
        });

        // Overdue payment warning
        function checkOverduePayments() {
            const overdueAmount = <?= $total_over_90 ?>;
            const overduePercentage = <?= $total_ap_balance > 0 ? round(($total_over_90 / $total_ap_balance) * 100, 1) : 0 ?>;
            
            if (overduePercentage > 10) {
                const warning = document.createElement('div');
                warning.className = 'fixed top-4 right-4 bg-red-500 text-white px-4 py-3 rounded-lg shadow-lg flex items-center z-50';
                warning.innerHTML = `
                    <i class="fas fa-exclamation-circle mr-2"></i>
                    <div>
                        <p class="font-medium">Overdue Payment Alert!</p>
                        <p class="text-sm opacity-90">${overduePercentage}% of AP is over 90 days overdue</p>
                    </div>
                `;
                document.body.appendChild(warning);
                
                setTimeout(() => {
                    warning.remove();
                }, 15000);
            }
        }

        // Run overdue check on page load
        window.addEventListener('load', checkOverduePayments);

        // Auto-calculate aging summary
        function updateAPAgingSummary() {
            const currentPercent = <?= $total_ap_balance > 0 ? round(($total_current / $total_ap_balance) * 100, 1) : 0 ?>;
            const over90Percent = <?= $total_ap_balance > 0 ? round(($total_over_90 / $total_ap_balance) * 100, 1) : 0 ?>;
            
            if (over90Percent > 10) {
                const alertDiv = document.createElement('div');
                alertDiv.className = 'mt-4 p-4 bg-red-50 border border-red-200 rounded-lg';
                alertDiv.innerHTML = `
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-triangle text-red-600 mr-2"></i>
                        <div>
                            <p class="font-medium text-red-800">Warning: High Overdue Amount</p>
                            <p class="text-sm text-red-600">${over90Percent}% of AP is over 90 days overdue. Review vendor relationships.</p>
                        </div>
                    </div>
                `;
                document.querySelector('.mt-4.grid').after(alertDiv);
            }
        }

        // Run aging summary on page load
        updateAPAgingSummary();

        // Payment efficiency calculation
        function calculatePaymentEfficiency() {
            const efficiency = <?= $payment_completion_rate ?>;
            if (efficiency < 70) {
                const efficiencyDiv = document.createElement('div');
                efficiencyDiv.className = 'mt-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg';
                efficiencyDiv.innerHTML = `
                    <div class="flex items-center">
                        <i class="fas fa-clock text-yellow-600 mr-2"></i>
                        <div>
                            <p class="font-medium text-yellow-800">Payment Efficiency: ${efficiency}%</p>
                            <p class="text-sm text-yellow-600">Consider improving payment processing time to maintain vendor relationships.</p>
                        </div>
                    </div>
                `;
                document.querySelector('.mt-4.grid').after(efficiencyDiv);
            }
        }

        // Run efficiency calculation
        calculatePaymentEfficiency();
    </script>
</body>

</html>