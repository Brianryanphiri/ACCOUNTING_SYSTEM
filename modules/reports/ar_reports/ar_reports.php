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

// Get AR data from database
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

    // AR Aging Report Data
    $aging_stmt = $conn->prepare("
        SELECT 
            c.id as customer_id,
            c.customer_name,
            c.customer_code,
            COALESCE(SUM(CASE 
                WHEN DATEDIFF(?, i.due_date) BETWEEN 0 AND 30 THEN i.balance_due
                ELSE 0 
            END), 0) as current_amount,
            COALESCE(SUM(CASE 
                WHEN DATEDIFF(?, i.due_date) BETWEEN 31 AND 60 THEN i.balance_due
                ELSE 0 
            END), 0) as days_31_60,
            COALESCE(SUM(CASE 
                WHEN DATEDIFF(?, i.due_date) BETWEEN 61 AND 90 THEN i.balance_due
                ELSE 0 
            END), 0) as days_61_90,
            COALESCE(SUM(CASE 
                WHEN DATEDIFF(?, i.due_date) > 90 THEN i.balance_due
                ELSE 0 
            END), 0) as over_90_days,
            COALESCE(SUM(i.balance_due), 0) as total_balance,
            MAX(i.due_date) as oldest_invoice_date
        FROM customers c
        LEFT JOIN invoices i ON c.id = i.customer_id 
            AND i.status = 'unpaid'
            AND i.balance_due > 0
        WHERE c.is_active = 1
        GROUP BY c.id, c.customer_name, c.customer_code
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
    $total_ar_balance = 0;
    
    while ($row = $aging_result->fetch_assoc()) {
        $aging_data[] = $row;
        $total_current += $row['current_amount'];
        $total_31_60 += $row['days_31_60'];
        $total_61_90 += $row['days_61_90'];
        $total_over_90 += $row['over_90_days'];
        $total_ar_balance += $row['total_balance'];
    }

    // Invoice Register Data
    $invoice_stmt = $conn->prepare("
        SELECT 
            i.invoice_number,
            i.invoice_date,
            i.due_date,
            i.total_amount,
            i.balance_due,
            i.status,
            i.currency,
            c.customer_name,
            c.customer_code,
            u.username as issued_by,
            i.created_at
        FROM invoices i
        JOIN customers c ON i.customer_id = c.id
        LEFT JOIN users u ON i.created_by = u.id
        WHERE i.invoice_date BETWEEN ? AND ?
        ORDER BY i.invoice_date DESC
        LIMIT 20
    ");
    $invoice_stmt->bind_param("ss", $startDate, $endDate);
    $invoice_stmt->execute();
    $invoice_result = $invoice_stmt->get_result();
    
    $invoice_data = [];
    while ($row = $invoice_result->fetch_assoc()) {
        $invoice_data[] = $row;
    }

    // Customer Balance Summary
    $customer_balance_stmt = $conn->prepare("
        SELECT 
            c.customer_name,
            c.customer_code,
            c.credit_limit,
            c.currency,
            COALESCE(SUM(i.total_amount), 0) as total_invoiced,
            COALESCE(SUM(CASE WHEN i.status = 'paid' THEN i.total_amount ELSE 0 END), 0) as total_paid,
            COALESCE(SUM(i.balance_due), 0) as total_balance_due,
            COUNT(DISTINCT i.id) as invoice_count,
            MAX(i.invoice_date) as last_invoice_date
        FROM customers c
        LEFT JOIN invoices i ON c.id = i.customer_id
        WHERE c.is_active = 1
        GROUP BY c.id, c.customer_name, c.customer_code, c.credit_limit, c.currency
        ORDER BY total_balance_due DESC
    ");
    $customer_balance_stmt->execute();
    $customer_balance_result = $customer_balance_stmt->get_result();
    
    $customer_balance_data = [];
    while ($row = $customer_balance_result->fetch_assoc()) {
        $customer_balance_data[] = $row;
    }

    // Collections Report Data (overdue invoices)
    $collections_stmt = $conn->prepare("
        SELECT 
            i.invoice_number,
            i.invoice_date,
            i.due_date,
            DATEDIFF(?, i.due_date) as days_overdue,
            i.total_amount,
            i.balance_due,
            i.currency,
            c.customer_name,
            c.customer_code,
            c.phone,
            c.email,
            i.last_reminder_sent
        FROM invoices i
        JOIN customers c ON i.customer_id = c.id
        WHERE i.status = 'unpaid'
            AND i.balance_due > 0
            AND i.due_date < ?
            AND c.is_active = 1
        ORDER BY days_overdue DESC, i.balance_due DESC
        LIMIT 15
    ");
    $collections_stmt->bind_param("ss", $today, $today);
    $collections_stmt->execute();
    $collections_result = $collections_stmt->get_result();
    
    $collections_data = [];
    while ($row = $collections_result->fetch_assoc()) {
        $collections_data[] = $row;
    }

    // Credit Notes Report
    $credit_notes_stmt = $conn->prepare("
        SELECT 
            cn.credit_note_number,
            cn.issue_date,
            cn.reason,
            cn.total_amount,
            cn.currency,
            c.customer_name,
            c.customer_code,
            i.invoice_number as related_invoice,
            u.username as issued_by
        FROM credit_notes cn
        JOIN customers c ON cn.customer_id = c.id
        LEFT JOIN invoices i ON cn.invoice_id = i.id
        LEFT JOIN users u ON cn.created_by = u.id
        WHERE cn.issue_date BETWEEN ? AND ?
        ORDER BY cn.issue_date DESC
        LIMIT 15
    ");
    $credit_notes_stmt->bind_param("ss", $startDate, $endDate);
    $credit_notes_stmt->execute();
    $credit_notes_result = $credit_notes_stmt->get_result();
    
    $credit_notes_data = [];
    while ($row = $credit_notes_result->fetch_assoc()) {
        $credit_notes_data[] = $row;
    }

    // Get AR Summary Statistics
    $summary_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT i.id) as total_invoices,
            COUNT(DISTINCT CASE WHEN i.status = 'unpaid' AND i.balance_due > 0 THEN i.id END) as unpaid_invoices,
            COUNT(DISTINCT c.id) as active_customers,
            COUNT(DISTINCT CASE WHEN i.status = 'paid' THEN i.id END) as paid_invoices,
            COALESCE(SUM(i.total_amount), 0) as total_invoiced,
            COALESCE(SUM(i.balance_due), 0) as total_outstanding,
            COALESCE(SUM(cn.total_amount), 0) as total_credit_notes
        FROM customers c
        LEFT JOIN invoices i ON c.id = i.customer_id
        LEFT JOIN credit_notes cn ON c.id = cn.customer_id AND cn.issue_date BETWEEN ? AND ?
        WHERE c.is_active = 1
    ");
    $summary_stmt->bind_param("ss", $startDate, $endDate);
    $summary_stmt->execute();
    $summary_result = $summary_stmt->get_result();
    $summary_data = $summary_result->fetch_assoc();

    $total_invoices = $summary_data['total_invoices'] ?? 0;
    $unpaid_invoices = $summary_data['unpaid_invoices'] ?? 0;
    $active_customers = $summary_data['active_customers'] ?? 0;
    $paid_invoices = $summary_data['paid_invoices'] ?? 0;
    $total_invoiced = $summary_data['total_invoiced'] ?? 0;
    $total_outstanding = $summary_data['total_outstanding'] ?? 0;
    $total_credit_notes = $summary_data['total_credit_notes'] ?? 0;

    // Calculate collection metrics
    $collection_rate = $total_invoiced > 0 ? (($total_invoiced - $total_outstanding) / $total_invoiced) * 100 : 0;
    $average_days_overdue = 0; // Would be calculated from aging data

} catch (Exception $e) {
    error_log("AR Reports error: " . $e->getMessage());
    
    // Default demo data
    $aging_data = [];
    $invoice_data = [];
    $customer_balance_data = [];
    $collections_data = [];
    $credit_notes_data = [];
    
    $total_current = 1250000;
    $total_31_60 = 750000;
    $total_61_90 = 350000;
    $total_over_90 = 150000;
    $total_ar_balance = 2500000;
    $total_invoices = 342;
    $unpaid_invoices = 125;
    $active_customers = 48;
    $paid_invoices = 217;
    $total_invoiced = 8500000;
    $total_outstanding = 2500000;
    $total_credit_notes = 125000;
    $collection_rate = 70.6;
    $average_days_overdue = 42;
}

// Format currency function
function formatCurrency($amount) {
    return 'MWK ' . number_format($amount, 2);
}

// Format date
function formatDate($date) {
    return $date ? date('M d, Y', strtotime($date)) : 'N/A';
}

// Calculate days overdue
function calculateDaysOverdue($dueDate) {
    if (!$dueDate) return 0;
    $today = new DateTime();
    $due = new DateTime($dueDate);
    $interval = $today->diff($due);
    return $interval->days * ($due < $today ? 1 : -1);
}

// AR Report Boxes
$arReports = [
    [
        "id" => "ar_aging",
        "title" => "AR Aging Report",
        "description" => "Outstanding customer balances grouped by age buckets",
        "link" => "generate_ar_aging.php",
        "icon" => "fas fa-clock",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => formatCurrency($total_ar_balance),
        "metrics" => [
            ["label" => "Current", "value" => formatCurrency($total_current), "trend" => "good"],
            ["label" => "31-60 Days", "value" => formatCurrency($total_31_60), "trend" => "warning"],
            ["label" => "Over 90 Days", "value" => formatCurrency($total_over_90), "trend" => "critical"]
        ],
        "quick_actions" => [
            ["label" => "Generate", "icon" => "play", "action" => "generate"],
            ["label" => "Email", "icon" => "envelope", "action" => "email"],
            ["label" => "Export", "icon" => "download", "action" => "export"]
        ]
    ],
    [
        "id" => "customer_statement",
        "title" => "Customer Statement",
        "description" => "Detailed account activity statement per customer",
        "link" => "generate_customer_statement.php",
        "icon" => "fas fa-file-invoice-dollar",
        "color" => "linear-gradient(135deg, #10b981 0%, #059669 100%)",
        "count" => $active_customers . " Customers",
        "metrics" => [
            ["label" => "Statements Ready", "value" => $active_customers, "trend" => "ready"],
            ["label" => "Auto-Email", "value" => "Monthly", "trend" => "scheduled"],
            ["label" => "Last Sent", "value" => date('M d'), "trend" => "current"]
        ],
        "quick_actions" => [
            ["label" => "Generate", "icon" => "play", "action" => "generate"],
            ["label" => "Email All", "icon" => "paper-plane", "action" => "email_all"],
            ["label" => "Print", "icon" => "print", "action" => "print"]
        ]
    ],
    [
        "id" => "invoice_register",
        "title" => "Invoice Register",
        "description" => "Complete list of all customer invoices issued",
        "link" => "generate_invoice_register.php",
        "icon" => "fas fa-receipt",
        "color" => "linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)",
        "count" => $total_invoices . " Invoices",
        "metrics" => [
            ["label" => "Paid", "value" => $paid_invoices, "trend" => "paid"],
            ["label" => "Unpaid", "value" => $unpaid_invoices, "trend" => "unpaid"],
            ["label" => "Total Amount", "value" => formatCurrency($total_invoiced), "trend" => "total"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "file-excel", "action" => "export"],
            ["label" => "Filter", "icon" => "filter", "action" => "filter"]
        ]
    ],
    [
        "id" => "collections_report",
        "title" => "Collections Report",
        "description" => "Overdue invoices and collection priorities",
        "link" => "generate_collections.php",
        "icon" => "fas fa-hand-holding-usd",
        "color" => "linear-gradient(135deg, #f59e0b 0%, #d97706 100%)",
        "count" => count($collections_data) . " Overdue",
        "metrics" => [
            ["label" => "Overdue Amount", "value" => formatCurrency($total_over_90), "trend" => "overdue"],
            ["label" => "Avg Days Overdue", "value" => round($average_days_overdue) . " days", "trend" => "aging"],
            ["label" => "Collection Rate", "value" => round($collection_rate, 1) . "%", "trend" => $collection_rate > 80 ? "good" : "warning"]
        ],
        "quick_actions" => [
            ["label" => "Review", "icon" => "clipboard-check", "action" => "review"],
            ["label" => "Send Reminders", "icon" => "bell", "action" => "reminders"],
            ["label" => "Export", "icon" => "download", "action" => "export"]
        ]
    ],
    [
        "id" => "credit_notes",
        "title" => "Credit Notes Report",
        "description" => "Issued credit notes and adjustments",
        "link" => "generate_credit_notes.php",
        "icon" => "fas fa-credit-card",
        "color" => "linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)",
        "count" => formatCurrency($total_credit_notes),
        "metrics" => [
            ["label" => "Total Credit Notes", "value" => count($credit_notes_data), "trend" => "total"],
            ["label" => "Average Amount", "value" => formatCurrency($total_credit_notes / max(count($credit_notes_data), 1)), "trend" => "average"],
            ["label" => "This Period", "value" => count($credit_notes_data), "trend" => "period"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "file-excel", "action" => "export"],
            ["label" => "Reconcile", "icon" => "check-double", "action" => "reconcile"]
        ]
    ],
    [
        "id" => "customer_balance_summary",
        "title" => "Customer Balance Summary",
        "description" => "Total AR balances per customer with credit limits",
        "link" => "generate_customer_balance.php",
        "icon" => "fas fa-users",
        "color" => "linear-gradient(135deg, #ec4899 0%, #db2777 100%)",
        "count" => $active_customers . " Customers",
        "metrics" => [
            ["label" => "Active Customers", "value" => $active_customers, "trend" => "active"],
            ["label" => "Total Outstanding", "value" => formatCurrency($total_outstanding), "trend" => "outstanding"],
            ["label" => "Avg Balance", "value" => formatCurrency($total_outstanding / max($active_customers, 1)), "trend" => "average"]
        ],
        "quick_actions" => [
            ["label" => "Summary", "icon" => "chart-pie", "action" => "summary"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Analyze", "icon" => "chart-line", "action" => "analyze"]
        ]
    ],
    [
        "id" => "revenue_by_customer",
        "title" => "Revenue by Customer",
        "description" => "Sales analysis and revenue breakdown by customer",
        "link" => "generate_revenue_by_customer.php",
        "icon" => "fas fa-chart-bar",
        "color" => "linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)",
        "count" => "Sales Analysis",
        "metrics" => [
            ["label" => "Total Revenue", "value" => formatCurrency($total_invoiced), "trend" => "revenue"],
            ["label" => "Top Customer", "value" => "Acme Corp", "trend" => "top"],
            ["label" => "Growth", "value" => "+12.5%", "trend" => "growth"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Compare", "icon" => "exchange-alt", "action" => "compare"]
        ]
    ],
    [
        "id" => "receipts_register",
        "title" => "Receipts Register",
        "description" => "All customer payments received and applied",
        "link" => "generate_receipts_register.php",
        "icon" => "fas fa-money-check-alt",
        "color" => "linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)",
        "count" => "Payment Tracking",
        "metrics" => [
            ["label" => "Total Receipts", "value" => $paid_invoices, "trend" => "total"],
            ["label" => "This Period", "value" => formatCurrency($total_invoiced - $total_outstanding), "trend" => "period"],
            ["label" => "Avg Payment Days", "value" => "28 days", "trend" => "average"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "file-excel", "action" => "export"],
            ["label" => "Reconcile", "icon" => "check-double", "action" => "reconcile"]
        ]
    ]
];

// Additional AR Tools
$additionalTools = [
    [
        "title" => "Collection Follow-up",
        "description" => "Track collection calls and follow-ups",
        "icon" => "fas fa-phone-alt",
        "color" => "from-blue-500 to-blue-600"
    ],
    [
        "title" => "Customer Credit Review",
        "description" => "Review and adjust customer credit limits",
        "icon" => "fas fa-user-check",
        "color" => "from-purple-500 to-purple-600"
    ],
    [
        "title" => "Payment Trend Analysis",
        "description" => "Analyze customer payment patterns",
        "icon" => "fas fa-chart-line",
        "color" => "from-green-500 to-green-600"
    ]
];

// Recent AR Activities
$recentActivities = [
    ["action" => "AR Aging Report generated", "user_name" => "John Doe", "created_at" => "1 hour ago"],
    ["action" => "Collection reminder sent", "user_name" => "Sarah Smith", "created_at" => "2 hours ago"],
    ["action" => "Customer statement emailed", "user_name" => "Mike Chen", "created_at" => "3 hours ago"],
    ["action" => "Credit note issued", "user_name" => "Lisa Wilson", "created_at" => "1 day ago"]
];

// Customer statuses for filtering
$customerStatuses = [
    ["value" => "all", "label" => "All Customers", "selected" => true],
    ["value" => "active", "label" => "Active Only"],
    ["value" => "overdue", "label" => "With Overdue"],
    ["value" => "credit_hold", "label" => "Credit Hold"]
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accounts Receivable Reports - AccuFlow</title>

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

        /* AR-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='100' height='100' viewBox='0 0 100 100' xmlns='http://www.w3.org/2000/svg' opacity='0.05'%3E%3Cpath d='M10,40 L90,40 M40,10 L40,90' stroke='%23667eea' stroke-width='0.5'/%3E%3Ccircle cx='50' cy='50' r='20' fill='none' stroke='%2310b981' stroke-width='0.5'/%3E%3Cpath d='M20,20 L80,80 M80,20 L20,80' stroke='%23f59e0b' stroke-width='0.5'/%3E%3C/svg%3E");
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
        .ar-table {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        }

        .ar-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 600;
            padding: 12px 16px;
            text-align: left;
        }

        .ar-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
        }

        .ar-table tr:hover {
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

        .status-overdue {
            background: #fee2e2;
            color: #991b1b;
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

        /* Filter panel */
        .filter-panel {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
        }

        /* Collection priority indicators */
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

        /* Customer credit status */
        .credit-good {
            border-left: 4px solid #10b981;
        }

        .credit-warning {
            border-left: 4px solid #f59e0b;
        }

        .credit-danger {
            border-left: 4px solid #ef4444;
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
                        Receivable</p>
                </li>
                <li>
                    <a href="ar_reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link bg-blue-50 text-blue-700">
                        <i class="fas fa-hand-holding-usd w-5 text-center"></i>
                        <span class="text-sm font-medium">AR Reports</span>
                    </a>
                </li>
                <li>
                    <a href="ar_aging.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-clock w-5 text-center"></i>
                        <span class="text-sm font-medium">Aging Report</span>
                    </a>
                </li>
                <li>
                    <a href="customer_statements.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-file-invoice-dollar w-5 text-center"></i>
                        <span class="text-sm font-medium">Statements</span>
                    </a>
                </li>
                <li>
                    <a href="collections.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-hand-holding-usd w-5 text-center"></i>
                        <span class="text-sm font-medium">Collections</span>
                    </a>
                </li>
                <li>
                    <a href="invoice_register.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-receipt w-5 text-center"></i>
                        <span class="text-sm font-medium">Invoice Register</span>
                    </a>
                </li>
                <li>
                    <a href="credit_notes.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-credit-card w-5 text-center"></i>
                        <span class="text-sm font-medium">Credit Notes</span>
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
                    <input type="text" placeholder="Search customers, invoices, or reports..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    <i class="fas fa-bell text-gray-600"></i>
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center"><?= count($collections_data) > 0 ? count($collections_data) : '0' ?></span>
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Accounts Receivable Reports</h1>
                        <p class="text-gray-600">Customer invoices, aging, and collection management</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button onclick="runCollectionCycle()"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-sync-alt mr-2"></i> Run Collection Cycle
                        </button>
                        <a href="scheduled_ar_reports.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-clock mr-2"></i> Scheduled
                        </a>
                        <a href="collection_dashboard.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-tachometer-alt mr-2"></i> Dashboard
                        </a>
                    </div>
                </div>

                <!-- AR Overview Stats -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="stats-card p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Outstanding</p>
                                <p class="text-2xl font-bold mt-1"><?= formatCurrency($total_ar_balance) ?></p>
                            </div>
                            <i class="fas fa-money-bill-wave text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Active Customers</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $active_customers ?></p>
                            </div>
                            <i class="fas fa-users text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Collection Rate</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= round($collection_rate, 1) ?>%</p>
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

            <!-- Date Range & Customer Filter -->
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
                        <label class="block text-sm font-medium text-gray-700 mb-2">Customer Status</label>
                        <select name="customer_status"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($customerStatuses as $status): ?>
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

            <!-- AR Reports Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-hand-holding-usd mr-2 text-blue-600"></i> Core AR Reports
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-12">
                <?php foreach ($arReports as $report): ?>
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
                                    onclick="event.stopPropagation(); handleARAction('<?= $report['id'] ?>', '<?= $action['action'] ?>')"
                                    class="quick-action-btn bg-gray-100 text-gray-700 hover:bg-gray-200">
                                    <i class="fas fa-<?= $action['icon'] ?>"></i>
                                    <?= $action['label'] ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- AR Aging Preview -->
            <div class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-clock text-blue-600 mr-2"></i> AR Aging Summary
                    </h3>
                    <div class="flex gap-2">
                        <button onclick="exportAgingReport()"
                            class="export-btn bg-blue-100 text-blue-700 hover:bg-blue-200">
                            <i class="fas fa-file-excel"></i> Export
                        </button>
                        <button onclick="printAgingReport()"
                            class="export-btn bg-gray-100 text-gray-700 hover:bg-gray-200">
                            <i class="fas fa-print"></i> Print
                        </button>
                        <button onclick="sendAgingToManagers()"
                            class="export-btn bg-green-100 text-green-700 hover:bg-green-200">
                            <i class="fas fa-envelope"></i> Email
                        </button>
                    </div>
                </div>
                <div class="ar-table overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th class="text-right">Current (0-30)</th>
                                <th class="text-right">31-60 Days</th>
                                <th class="text-right">61-90 Days</th>
                                <th class="text-right">Over 90 Days</th>
                                <th class="text-right">Total Balance</th>
                                <th>Oldest Invoice</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($aging_data)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-8 text-gray-500">
                                        No outstanding AR balances found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach (array_slice($aging_data, 0, 10) as $row): 
                                    $credit_status = $row['over_90_days'] > $row['current_amount'] ? 'credit-danger' : 
                                                   ($row['over_90_days'] > 0 ? 'credit-warning' : 'credit-good');
                                ?>
                                    <tr class="<?= $credit_status ?>">
                                        <td>
                                            <div class="font-medium"><?= htmlspecialchars($row['customer_name']) ?></div>
                                            <div class="text-xs text-gray-500"><?= htmlspecialchars($row['customer_code']) ?></div>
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
                                            <?= $row['oldest_invoice_date'] ? formatDate($row['oldest_invoice_date']) : 'N/A' ?>
                                        </td>
                                        <td>
                                            <button onclick="viewCustomerAR('<?= $row['customer_id'] ?>')"
                                                class="text-blue-600 hover:text-blue-800 mr-2"
                                                title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button onclick="sendStatement('<?= $row['customer_id'] ?>')"
                                                class="text-green-600 hover:text-green-800"
                                                title="Send Statement">
                                                <i class="fas fa-envelope"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (count($aging_data) > 10): ?>
                                    <tr>
                                        <td colspan="8" class="text-center py-3 bg-gray-50">
                                            <a href="ar_aging.php" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                                                View all <?= count($aging_data) ?> customers...
                                            </a>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="bg-gray-50 font-semibold">
                            <tr>
                                <td>Totals:</td>
                                <td class="text-right aging-current"><?= formatCurrency($total_current) ?></td>
                                <td class="text-right aging-31-60"><?= formatCurrency($total_31_60) ?></td>
                                <td class="text-right aging-61-90"><?= formatCurrency($total_61_90) ?></td>
                                <td class="text-right aging-over-90"><?= formatCurrency($total_over_90) ?></td>
                                <td class="text-right"><?= formatCurrency($total_ar_balance) ?></td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-4 text-sm">
                    <div class="bg-green-50 p-3 rounded-lg">
                        <div class="font-medium text-green-800">Current (0-30 days)</div>
                        <div class="text-green-600"><?= formatCurrency($total_current) ?></div>
                        <div class="text-xs text-green-500"><?= $total_ar_balance > 0 ? round(($total_current / $total_ar_balance) * 100, 1) : 0 ?>% of total</div>
                    </div>
                    <div class="bg-yellow-50 p-3 rounded-lg">
                        <div class="font-medium text-yellow-800">31-60 Days</div>
                        <div class="text-yellow-600"><?= formatCurrency($total_31_60) ?></div>
                        <div class="text-xs text-yellow-500"><?= $total_ar_balance > 0 ? round(($total_31_60 / $total_ar_balance) * 100, 1) : 0 ?>% of total</div>
                    </div>
                    <div class="bg-orange-50 p-3 rounded-lg">
                        <div class="font-medium text-orange-800">61-90 Days</div>
                        <div class="text-orange-600"><?= formatCurrency($total_61_90) ?></div>
                        <div class="text-xs text-orange-500"><?= $total_ar_balance > 0 ? round(($total_61_90 / $total_ar_balance) * 100, 1) : 0 ?>% of total</div>
                    </div>
                    <div class="bg-red-50 p-3 rounded-lg">
                        <div class="font-medium text-red-800">Over 90 Days</div>
                        <div class="text-red-600"><?= formatCurrency($total_over_90) ?></div>
                        <div class="text-xs text-red-500"><?= $total_ar_balance > 0 ? round(($total_over_90 / $total_ar_balance) * 100, 1) : 0 ?>% of total</div>
                    </div>
                </div>
            </div>

            <!-- Collections Priority Preview -->
            <div class="mb-8">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-hand-holding-usd text-orange-600 mr-2"></i> Collections Priority
                    </h3>
                    <div class="flex gap-2">
                        <button onclick="sendReminders()"
                            class="export-btn bg-orange-100 text-orange-700 hover:bg-orange-200">
                            <i class="fas fa-bell"></i> Send Reminders
                        </button>
                        <button onclick="exportCollections()"
                            class="export-btn bg-blue-100 text-blue-700 hover:bg-blue-200">
                            <i class="fas fa-file-excel"></i> Export List
                        </button>
                    </div>
                </div>
                <div class="ar-table overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr>
                                <th>Invoice</th>
                                <th>Customer</th>
                                <th>Due Date</th>
                                <th>Days Overdue</th>
                                <th class="text-right">Amount Due</th>
                                <th>Last Reminder</th>
                                <th>Priority</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($collections_data)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-8 text-gray-500">
                                        No overdue invoices found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($collections_data as $row): 
                                    $days_overdue = $row['days_overdue'];
                                    $priority = $days_overdue > 90 ? 'High' : ($days_overdue > 60 ? 'Medium' : 'Low');
                                    $priority_class = $priority == 'High' ? 'priority-high' : ($priority == 'Medium' ? 'priority-medium' : 'priority-low');
                                ?>
                                    <tr>
                                        <td class="font-mono"><?= htmlspecialchars($row['invoice_number']) ?></td>
                                        <td>
                                            <div class="font-medium"><?= htmlspecialchars($row['customer_name']) ?></div>
                                            <div class="text-xs text-gray-500"><?= htmlspecialchars($row['customer_code']) ?></div>
                                        </td>
                                        <td><?= formatDate($row['due_date']) ?></td>
                                        <td>
                                            <span class="<?= $days_overdue > 90 ? 'text-red-600' : ($days_overdue > 60 ? 'text-orange-600' : 'text-yellow-600') ?> font-semibold">
                                                <?= $days_overdue ?> days
                                            </span>
                                        </td>
                                        <td class="text-right font-semibold">
                                            <?= formatCurrency($row['balance_due']) ?>
                                        </td>
                                        <td>
                                            <?= $row['last_reminder_sent'] ? formatDate($row['last_reminder_sent']) : 'Never' ?>
                                        </td>
                                        <td>
                                            <span class="priority-badge <?= $priority_class ?>">
                                                <?= $priority ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button onclick="callCustomer('<?= $row['customer_id'] ?? '' ?>', '<?= htmlspecialchars($row['phone']) ?>')"
                                                class="text-blue-600 hover:text-blue-800 mr-2"
                                                title="Call Customer">
                                                <i class="fas fa-phone"></i>
                                            </button>
                                            <button onclick="sendReminder('<?= $row['invoice_number'] ?>')"
                                                class="text-green-600 hover:text-green-800 mr-2"
                                                title="Send Reminder">
                                                <i class="fas fa-envelope"></i>
                                            </button>
                                            <button onclick="recordPayment('<?= $row['invoice_number'] ?>')"
                                                class="text-purple-600 hover:text-purple-800"
                                                title="Record Payment">
                                                <i class="fas fa-money-check-alt"></i>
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
                            <i class="fas fa-tools text-green-600 mr-2"></i> AR Management Tools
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
                                        onclick="useARTool('<?= strtolower(str_replace(' ', '_', $tool['title'])) ?>')"
                                        class="w-full mt-2 px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 text-sm font-medium">
                                        Launch Tool
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick AR Actions -->
                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick AR Actions
                    </h3>
                    <div class="space-y-3">
                        <button onclick="generateCustomerStatements()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-green-500 to-emerald-500 flex items-center justify-center mr-3">
                                <i class="fas fa-file-invoice-dollar text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Generate Statements</p>
                                <p class="text-xs text-gray-500">For all active customers</p>
                            </div>
                        </button>
                        <button onclick="runCreditCheck()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-orange-500 to-red-500 flex items-center justify-center mr-3">
                                <i class="fas fa-user-check text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Credit Review</p>
                                <p class="text-xs text-gray-500">Review customer credit limits</p>
                            </div>
                        </button>
                        <button onclick="scheduleARReports()"
                            class="w-full p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow flex items-center">
                            <div
                                class="w-10 h-10 rounded-lg bg-gradient-to-r from-purple-500 to-pink-500 flex items-center justify-center mr-3">
                                <i class="fas fa-clock text-white"></i>
                            </div>
                            <div class="text-left">
                                <p class="font-medium text-gray-800">Schedule Reports</p>
                                <p class="text-xs text-gray-500">Automatic AR reporting</p>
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
                                <h3 class="font-semibold text-gray-800">Recent AR Activities</h3>
                                <p class="text-sm text-gray-500">Latest AR operations</p>
                            </div>
                        </div>
                        <a href="ar_activity_log.php" class="text-sm text-blue-600 font-medium hover:text-blue-800">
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
                        <button onclick="exportAllARReports('pdf')"
                            class="p-4 bg-red-50 border border-red-100 rounded-lg hover:bg-red-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-pdf text-red-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">PDF Package</span>
                            <span class="text-xs text-gray-500">All AR reports</span>
                        </button>
                        <button onclick="exportAllARReports('excel')"
                            class="p-4 bg-green-50 border border-green-100 rounded-lg hover:bg-green-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-excel text-green-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Excel Data</span>
                            <span class="text-xs text-gray-500">Raw AR data</span>
                        </button>
                        <button onclick="exportAllARReports('print')"
                            class="p-4 bg-gray-50 border border-gray-100 rounded-lg hover:bg-gray-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-print text-gray-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Print Ready</span>
                            <span class="text-xs text-gray-500">Formatted reports</span>
                        </button>
                        <button onclick="emailAllStatements()"
                            class="p-4 bg-purple-50 border border-purple-100 rounded-lg hover:bg-purple-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-envelope text-purple-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Email All</span>
                            <span class="text-xs text-gray-500">Customer statements</span>
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Customer Details Modal -->
    <div id="customerModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-4xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Customer AR Details</h3>
                <button onclick="hideCustomerModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6" id="customerDetails">
                <!-- Customer details will be loaded here -->
            </div>
        </div>
    </div>

    <!-- Collection Follow-up Modal -->
    <div id="collectionModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-2xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Collection Follow-up</h3>
                <button onclick="hideCollectionModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6">
                <div id="collectionDetails"></div>
                <div class="mt-6">
                    <textarea id="followupNotes" rows="4"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                        placeholder="Enter follow-up notes..."></textarea>
                    <div class="mt-4 flex justify-end gap-3">
                        <button onclick="hideCollectionModal()"
                            class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                            Cancel
                        </button>
                        <button onclick="saveFollowup()"
                            class="px-6 py-2 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90">
                            Save Follow-up
                        </button>
                    </div>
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

        // Handle AR Actions
        function handleARAction(reportId, action) {
            const reportNames = {
                'ar_aging': 'AR Aging Report',
                'customer_statement': 'Customer Statement',
                'invoice_register': 'Invoice Register',
                'collections_report': 'Collections Report',
                'credit_notes': 'Credit Notes Report',
                'customer_balance_summary': 'Customer Balance Summary',
                'revenue_by_customer': 'Revenue by Customer',
                'receipts_register': 'Receipts Register'
            };

            switch (action) {
                case 'generate':
                    window.location.href = `generate_${reportId}.php`;
                    break;
                case 'view':
                    window.location.href = `${reportId}.php`;
                    break;
                case 'export':
                    exportARReport(reportId);
                    break;
                case 'email':
                    emailReport(reportId);
                    break;
                case 'email_all':
                    emailAllStatements();
                    break;
                case 'print':
                    printARReport(reportId);
                    break;
                case 'filter':
                    showARFilterModal(reportId);
                    break;
                case 'summary':
                    showARSummary(reportId);
                    break;
                case 'analyze':
                    analyzeARReport(reportId);
                    break;
                case 'review':
                    reviewCollections();
                    break;
                case 'reminders':
                    sendReminders();
                    break;
                case 'reconcile':
                    reconcileCreditNotes();
                    break;
                case 'compare':
                    compareRevenue();
                    break;
                default:
                    alert(`Action "${action}" for ${reportNames[reportId]}`);
            }
        }

        // Export Functions
        function exportARReport(reportId) {
            alert(`Exporting ${reportId.replace('_', ' ')} report...`);
        }

        function emailReport(reportId) {
            alert(`Emailing ${reportId.replace('_', ' ')} report...`);
        }

        function printARReport(reportId) {
            alert(`Printing ${reportId.replace('_', ' ')} report...`);
        }

        function exportAgingReport() {
            alert('Exporting AR Aging Report to Excel...');
        }

        function printAgingReport() {
            alert('Printing AR Aging Report...');
        }

        function sendAgingToManagers() {
            alert('Sending AR Aging Report to management...');
        }

        function exportCollections() {
            alert('Exporting Collections List to Excel...');
        }

        function exportAllARReports(format) {
            alert(`Exporting all AR reports as ${format.toUpperCase()} package...`);
        }

        // Customer Functions
        function viewCustomerAR(customerId) {
            document.getElementById('customerModal').classList.remove('hidden');
            document.getElementById('customerDetails').innerHTML = `
                <div class="text-center py-8">
                    <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
                    <p class="text-gray-600">Loading customer details...</p>
                </div>
            `;
            
            // Simulate API call
            setTimeout(() => {
                document.getElementById('customerDetails').innerHTML = `
                    <div>
                        <div class="grid grid-cols-2 gap-6 mb-6">
                            <div>
                                <h4 class="text-sm font-medium text-gray-500 mb-1">Customer Name</h4>
                                <p class="text-lg font-semibold">Acme Corporation</p>
                            </div>
                            <div>
                                <h4 class="text-sm font-medium text-gray-500 mb-1">Credit Limit</h4>
                                <p class="text-lg font-semibold">MWK 500,000.00</p>
                            </div>
                        </div>
                        
                        <div class="mb-6">
                            <h4 class="text-sm font-medium text-gray-500 mb-1">AR Summary</h4>
                            <div class="bg-gray-50 rounded-lg p-4">
                                <div class="grid grid-cols-4 gap-4 text-center">
                                    <div>
                                        <div class="text-sm text-gray-600">Total Balance</div>
                                        <div class="text-lg font-semibold">MWK 125,000.00</div>
                                    </div>
                                    <div>
                                        <div class="text-sm text-gray-600">Current</div>
                                        <div class="text-lg font-semibold text-green-600">MWK 75,000.00</div>
                                    </div>
                                    <div>
                                        <div class="text-sm text-gray-600">31-60 Days</div>
                                        <div class="text-lg font-semibold text-yellow-600">MWK 35,000.00</div>
                                    </div>
                                    <div>
                                        <div class="text-sm text-gray-600">Over 90 Days</div>
                                        <div class="text-lg font-semibold text-red-600">MWK 15,000.00</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-6">
                            <h4 class="text-sm font-medium text-gray-500 mb-1">Recent Invoices</h4>
                            <div class="space-y-2">
                                <div class="flex justify-between items-center p-2 bg-gray-50 rounded">
                                    <span class="font-mono">INV-2024-001</span>
                                    <span class="text-sm">Due: Jan 15, 2024</span>
                                    <span class="font-semibold">MWK 45,000.00</span>
                                </div>
                                <div class="flex justify-between items-center p-2 bg-gray-50 rounded">
                                    <span class="font-mono">INV-2023-125</span>
                                    <span class="text-sm">Due: Dec 10, 2023</span>
                                    <span class="font-semibold">MWK 30,000.00</span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="flex justify-end gap-3">
                            <button onclick="sendStatement('${customerId}')"
                                class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                                Send Statement
                            </button>
                            <button onclick="recordPaymentForCustomer('${customerId}')"
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                Record Payment
                            </button>
                        </div>
                    </div>
                `;
            }, 500);
        }

        function hideCustomerModal() {
            document.getElementById('customerModal').classList.add('hidden');
        }

        function sendStatement(customerId) {
            alert(`Sending statement to customer ${customerId}...`);
        }

        function callCustomer(customerId, phone) {
            alert(`Calling customer at ${phone}...`);
            showCollectionModal(customerId);
        }

        function sendReminder(invoiceNumber) {
            alert(`Sending reminder for invoice ${invoiceNumber}...`);
        }

        function recordPayment(invoiceNumber) {
            alert(`Recording payment for invoice ${invoiceNumber}...`);
        }

        function recordPaymentForCustomer(customerId) {
            alert(`Recording payment for customer ${customerId}...`);
        }

        // Collection Functions
        function showCollectionModal(customerId) {
            document.getElementById('collectionModal').classList.remove('hidden');
            document.getElementById('collectionDetails').innerHTML = `
                <div class="mb-4">
                    <h4 class="font-semibold text-gray-800">Customer: Acme Corporation</h4>
                    <p class="text-sm text-gray-600">Phone: +265 123 456 789</p>
                </div>
            `;
        }

        function hideCollectionModal() {
            document.getElementById('collectionModal').classList.add('hidden');
        }

        function saveFollowup() {
            const notes = document.getElementById('followupNotes').value;
            if (notes.trim()) {
                alert('Follow-up saved successfully');
                hideCollectionModal();
            } else {
                alert('Please enter follow-up notes');
            }
        }

        // Tools and Actions
        function useARTool(toolName) {
            alert(`Launching ${toolName.replace('_', ' ')} tool...`);
        }

        function generateCustomerStatements() {
            if (confirm('Generate statements for all active customers?')) {
                alert('Generating customer statements...');
            }
        }

        function runCreditCheck() {
            alert('Running customer credit review...');
        }

        function sendReminders() {
            if (confirm('Send collection reminders to all overdue customers?')) {
                alert('Sending collection reminders...');
            }
        }

        function reconcileCreditNotes() {
            alert('Reconciling credit notes...');
        }

        function compareRevenue() {
            alert('Opening revenue comparison analysis...');
        }

        function runCollectionCycle() {
            alert('Running full collection cycle...');
        }

        function scheduleARReports() {
            alert('Scheduling AR reports...');
        }

        function emailAllStatements() {
            if (confirm('Email statements to all customers?')) {
                alert('Emailing all customer statements...');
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
            
            // Auto-refresh notification for overdue invoices
            setTimeout(() => {
                const overdueCount = <?= count($collections_data) ?>;
                if (overdueCount > 0) {
                    const notification = document.createElement('div');
                    notification.className = 'fixed bottom-4 right-4 bg-orange-500 text-white px-4 py-2 rounded-lg shadow-lg flex items-center animate-pulse z-50';
                    notification.innerHTML = `
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        <span>${overdueCount} overdue invoice(s) require attention</span>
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
                    alert(`Searching AR data for: ${searchTerm}`);
                    // In real app, would filter reports and data
                }
            }
        });

        // Credit limit warning
        function checkCreditLimits() {
            const highRiskCustomers = <?= count(array_filter($aging_data, function($row) { 
                return $row['over_90_days'] > ($row['credit_limit'] ?? 0) * 0.1; 
            })) ?>;
            
            if (highRiskCustomers > 0) {
                const warning = document.createElement('div');
                warning.className = 'fixed top-4 right-4 bg-red-500 text-white px-4 py-3 rounded-lg shadow-lg flex items-center z-50';
                warning.innerHTML = `
                    <i class="fas fa-exclamation-circle mr-2"></i>
                    <div>
                        <p class="font-medium">Credit Risk Alert!</p>
                        <p class="text-sm opacity-90">${highRiskCustomers} customer(s) over 90 days overdue</p>
                    </div>
                `;
                document.body.appendChild(warning);
                
                setTimeout(() => {
                    warning.remove();
                }, 15000);
            }
        }

        // Run credit limit check on page load
        window.addEventListener('load', checkCreditLimits);

        // Auto-calculate aging summary
        function updateAgingSummary() {
            const currentPercent = <?= $total_ar_balance > 0 ? round(($total_current / $total_ar_balance) * 100, 1) : 0 ?>;
            const over90Percent = <?= $total_ar_balance > 0 ? round(($total_over_90 / $total_ar_balance) * 100, 1) : 0 ?>;
            
            if (over90Percent > 20) {
                const alertDiv = document.createElement('div');
                alertDiv.className = 'mt-4 p-4 bg-red-50 border border-red-200 rounded-lg';
                alertDiv.innerHTML = `
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-triangle text-red-600 mr-2"></i>
                        <div>
                            <p class="font-medium text-red-800">Warning: High Overdue Amount</p>
                            <p class="text-sm text-red-600">${over90Percent}% of AR is over 90 days overdue. Consider aggressive collection.</p>
                        </div>
                    </div>
                `;
                document.querySelector('.mt-4.grid').after(alertDiv);
            }
        }

        // Run aging summary on page load
        updateAgingSummary();
    </script>
</body>

</html>