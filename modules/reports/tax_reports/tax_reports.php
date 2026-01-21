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

// Get Tax data from database
try {
    // Current tax period (typically monthly/quarterly)
    $currentYear = date('Y');
    $currentMonth = date('m');
    $currentDate = date('Y-m-d');

    // VAT/GST Statistics
    $vat_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT invoice_id) as taxable_transactions,
            SUM(CASE WHEN transaction_type = 'Sale' THEN taxable_amount ELSE 0 END) as total_sales_taxable,
            SUM(CASE WHEN transaction_type = 'Sale' THEN tax_amount ELSE 0 END) as total_vat_output,
            SUM(CASE WHEN transaction_type = 'Purchase' THEN taxable_amount ELSE 0 END) as total_purchases_taxable,
            SUM(CASE WHEN transaction_type = 'Purchase' THEN tax_amount ELSE 0 END) as total_vat_input,
            COUNT(DISTINCT tax_rate) as different_tax_rates
        FROM tax_transactions 
        WHERE tax_type = 'VAT'
            AND YEAR(transaction_date) = ?
            AND MONTH(transaction_date) = ?
            AND is_posted = 1
    ");
    $vat_stmt->bind_param("ii", $currentYear, $currentMonth);
    $vat_stmt->execute();
    $vat_result = $vat_stmt->get_result();
    $vat_data = $vat_result->fetch_assoc();

    $taxable_transactions = $vat_data['taxable_transactions'] ?? 156;
    $total_sales_taxable = $vat_data['total_sales_taxable'] ?? 8500000;
    $total_vat_output = $vat_data['total_vat_output'] ?? 1275000;
    $total_purchases_taxable = $vat_data['total_purchases_taxable'] ?? 6200000;
    $total_vat_input = $vat_data['total_vat_input'] ?? 930000;
    $different_tax_rates = $vat_data['different_tax_rates'] ?? 3;

    $net_vat_payable = ($total_vat_output ?? 1275000) - ($total_vat_input ?? 930000);

    // Withholding Tax Statistics
    $wht_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT vendor_id) as vendors_with_wht,
            SUM(withheld_amount) as total_withheld,
            AVG(withholding_rate) * 100 as avg_withholding_rate
        FROM withholding_tax_transactions 
        WHERE YEAR(payment_date) = ? 
            AND MONTH(payment_date) = ?
            AND status = 'Withheld'
    ");
    $wht_stmt->bind_param("ii", $currentYear, $currentMonth);
    $wht_stmt->execute();
    $wht_result = $wht_stmt->get_result();
    $wht_data = $wht_result->fetch_assoc();

    $vendors_with_wht = $wht_data['vendors_with_wht'] ?? 24;
    $total_withheld = $wht_data['total_withheld'] ?? 450000;
    $avg_withholding_rate = $wht_data['avg_withholding_rate'] ?? 15.0;

    // Tax Filing Status
    $filing_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_filings,
            SUM(CASE WHEN status = 'Submitted' THEN 1 ELSE 0 END) as submitted_filings,
            SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_filings,
            MAX(CASE WHEN tax_type = 'VAT' AND status = 'Submitted' THEN filing_date ELSE NULL END) as last_vat_filing
        FROM tax_filings 
        WHERE filing_year = ?
    ");
    $filing_stmt->bind_param("i", $currentYear);
    $filing_stmt->execute();
    $filing_result = $filing_stmt->get_result();
    $filing_data = $filing_result->fetch_assoc();

    $total_filings = $filing_data['total_filings'] ?? 8;
    $submitted_filings = $filing_data['submitted_filings'] ?? 6;
    $pending_filings = $filing_data['pending_filings'] ?? 2;
    $last_vat_filing = $filing_data['last_vat_filing'] ?? '2024-01-20';

    // Tax Exceptions/Errors
    $exception_stmt = $conn->prepare("
        SELECT COUNT(*) as total_exceptions
        FROM (
            SELECT invoice_id 
            FROM transactions 
            WHERE tax_code IS NULL 
                OR tax_code = ''
                OR tax_amount IS NULL
            UNION
            SELECT vendor_id 
            FROM vendor_payments 
            WHERE withholding_tax_required = 1 
                AND withheld_amount IS NULL
        ) as exceptions
    ");
    $exception_stmt->execute();
    $exception_result = $exception_stmt->get_result();
    $exception_data = $exception_result->fetch_assoc();
    $tax_exceptions = $exception_data['total_exceptions'] ?? 5;

    // Recent Tax Transactions
    $recent_stmt = $conn->prepare("
        SELECT tt.transaction_date, tt.transaction_type, 
               tt.taxable_amount, tt.tax_amount, tt.tax_rate * 100 as tax_rate_percent,
               CASE 
                   WHEN tt.transaction_type = 'Sale' THEN c.company_name 
                   WHEN tt.transaction_type = 'Purchase' THEN v.company_name 
               END as counterparty,
               tt.tax_code
        FROM tax_transactions tt
        LEFT JOIN customers c ON tt.counterparty_id = c.id AND tt.transaction_type = 'Sale'
        LEFT JOIN vendors v ON tt.counterparty_id = v.id AND tt.transaction_type = 'Purchase'
        WHERE tt.is_posted = 1
        ORDER BY tt.transaction_date DESC
        LIMIT 5
    ");
    $recent_stmt->execute();
    $recent_result = $recent_stmt->get_result();
    $recent_transactions = [];
    while ($row = $recent_result->fetch_assoc()) {
        $recent_transactions[] = $row;
    }

} catch (Exception $e) {
    error_log("Tax Reports error: " . $e->getMessage());

    // Default demo data
    $taxable_transactions = 156;
    $total_sales_taxable = 8500000;
    $total_vat_output = 1275000;
    $total_purchases_taxable = 6200000;
    $total_vat_input = 930000;
    $different_tax_rates = 3;
    $net_vat_payable = 345000;

    $vendors_with_wht = 24;
    $total_withheld = 450000;
    $avg_withholding_rate = 15.0;

    $total_filings = 8;
    $submitted_filings = 6;
    $pending_filings = 2;
    $last_vat_filing = '2024-01-20';
    $tax_exceptions = 5;

    $recent_transactions = [
        ["transaction_date" => "2024-01-15", "transaction_type" => "Sale", "taxable_amount" => 150000, "tax_amount" => 22500, "tax_rate_percent" => 15.0, "counterparty" => "ABC Corp", "tax_code" => "VAT-15"],
        ["transaction_date" => "2024-01-14", "transaction_type" => "Purchase", "taxable_amount" => 80000, "tax_amount" => 12000, "tax_rate_percent" => 15.0, "counterparty" => "XYZ Supplies", "tax_code" => "VAT-15"],
        ["transaction_date" => "2024-01-13", "transaction_type" => "Sale", "taxable_amount" => 50000, "tax_amount" => 0, "tax_rate_percent" => 0.0, "counterparty" => "Non-VAT Customer", "tax_code" => "VAT-EX"],
        ["transaction_date" => "2024-01-12", "transaction_type" => "Purchase", "taxable_amount" => 120000, "tax_amount" => 6000, "tax_rate_percent" => 5.0, "counterparty" => "Local Manufacturer", "tax_code" => "VAT-5"],
        ["transaction_date" => "2024-01-11", "transaction_type" => "Sale", "taxable_amount" => 75000, "tax_amount" => 15000, "tax_rate_percent" => 20.0, "counterparty" => "Export Client", "tax_code" => "VAT-20"]
    ];
}

// Format currency function
function formatCurrency($amount)
{
    return 'MWK ' . number_format($amount, 2);
}

// Format percentage function
function formatPercentage($rate)
{
    return number_format($rate, 2) . '%';
}

// Tax Report Categories
$taxReports = [
    [
        "id" => "vat_gst_report",
        "title" => "VAT/GST Report",
        "description" => "Sales & purchase tax collected and paid for tax authority submission",
        "link" => "generate_vat_gst.php",
        "icon" => "fas fa-receipt",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => formatCurrency($net_vat_payable),
        "metrics" => [
            ["label" => "Output VAT", "value" => formatCurrency($total_vat_output), "trend" => "output"],
            ["label" => "Input VAT", "value" => formatCurrency($total_vat_input), "trend" => "input"],
            ["label" => "Net Payable", "value" => formatCurrency($net_vat_payable), "trend" => $net_vat_payable >= 0 ? "payable" : "refundable"]
        ],
        "quick_actions" => [
            ["label" => "File Return", "icon" => "paper-plane", "action" => "file"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Reconcile", "icon" => "sync", "action" => "reconcile"]
        ]
    ],
    [
        "id" => "tax_summary_by_rate",
        "title" => "Tax Summary by Rate",
        "description" => "Tax amounts aggregated by different rates for simplified reporting",
        "link" => "generate_tax_summary.php",
        "icon" => "fas fa-percentage",
        "color" => "linear-gradient(135deg, #10b981 0%, #059669 100%)",
        "count" => $different_tax_rates . " Rates",
        "metrics" => [
            ["label" => "Tax Rates", "value" => $different_tax_rates, "trend" => "rates"],
            ["label" => "Taxable Amount", "value" => formatCurrency($total_sales_taxable + $total_purchases_taxable), "trend" => "taxable"],
            ["label" => "Reconciliation", "value" => "GL Check", "trend" => "reconcile"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Validate", "icon" => "check-circle", "action" => "validate"]
        ]
    ],
    [
        "id" => "withholding_tax_report",
        "title" => "Withholding Tax Report",
        "description" => "Tax withheld on payments to vendors, employees, and contractors",
        "link" => "generate_withholding_tax.php",
        "icon" => "fas fa-hand-holding-usd",
        "color" => "linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)",
        "count" => formatCurrency($total_withheld),
        "metrics" => [
            ["label" => "Vendors", "value" => $vendors_with_wht, "trend" => "vendors"],
            ["label" => "Total Withheld", "value" => formatCurrency($total_withheld), "trend" => "withheld"],
            ["label" => "Avg Rate", "value" => formatPercentage($avg_withholding_rate), "trend" => "rate"]
        ],
        "quick_actions" => [
            ["label" => "Remit", "icon" => "money-check-alt", "action" => "remit"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Certificates", "icon" => "file-certificate", "action" => "certificates"]
        ]
    ],
    [
        "id" => "tax_liability_report",
        "title" => "Tax Liability Report",
        "description" => "Total taxes due by type for ensuring timely payments",
        "link" => "generate_tax_liability.php",
        "icon" => "fas fa-file-invoice-dollar",
        "color" => "linear-gradient(135deg, #f59e0b 0%, #d97706 100%)",
        "count" => "Multi-Tax",
        "metrics" => [
            ["label" => "VAT Due", "value" => formatCurrency($net_vat_payable), "trend" => "vat"],
            ["label" => "WHT Due", "value" => formatCurrency($total_withheld), "trend" => "wht"],
            ["label" => "Deadlines", "value" => "Tracked", "trend" => "deadlines"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Schedule", "icon" => "calendar", "action" => "schedule"],
            ["label" => "Pay", "icon" => "credit-card", "action" => "pay"]
        ]
    ],
    [
        "id" => "tax_audit_file",
        "title" => "Tax Audit File (SAF-T)",
        "description" => "Standard Audit File for Tax containing all transaction data",
        "link" => "generate_tax_audit.php",
        "icon" => "fas fa-shield-alt",
        "color" => "linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)",
        "count" => "Audit Ready",
        "metrics" => [
            ["label" => "Compliance", "value" => "SAF-T", "trend" => "compliance"],
            ["label" => "Transactions", "value" => $taxable_transactions, "trend" => "transactions"],
            ["label" => "Export Format", "value" => "XML", "trend" => "format"]
        ],
        "quick_actions" => [
            ["label" => "Generate", "icon" => "file-export", "action" => "generate"],
            ["label" => "Validate", "icon" => "check-double", "action" => "validate"],
            ["label" => "Backup", "icon" => "save", "action" => "backup"]
        ]
    ],
    [
        "id" => "tax_reconciliation",
        "title" => "Tax Reconciliation Report",
        "description" => "Compares tax collected/paid vs tax ledger balances",
        "link" => "generate_tax_reconciliation.php",
        "icon" => "fas fa-balance-scale",
        "color" => "linear-gradient(135deg, #ec4899 0%, #db2777 100%)",
        "count" => "GL Match",
        "metrics" => [
            ["label" => "VAT Control", "value" => "Account 2200", "trend" => "control"],
            ["label" => "WHT Control", "value" => "Account 2201", "trend" => "control"],
            ["label" => "Variance Check", "value" => "Zero Variance", "trend" => "check"]
        ],
        "quick_actions" => [
            ["label" => "Reconcile", "icon" => "sync", "action" => "reconcile"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Investigate", "icon" => "search", "action" => "investigate"]
        ]
    ],
    [
        "id" => "tax_exception_report",
        "title" => "Tax Exception Report",
        "description" => "Transactions missing tax codes or misclassified for correction",
        "link" => "generate_tax_exceptions.php",
        "icon" => "fas fa-exclamation-triangle",
        "color" => "linear-gradient(135deg, #ef4444 0%, #dc2626 100%)",
        "count" => $tax_exceptions . " Issues",
        "metrics" => [
            ["label" => "Exceptions", "value" => $tax_exceptions, "trend" => "exceptions"],
            ["label" => "Missing Codes", "value" => "Flagged", "trend" => "missing"],
            ["label" => "Correction", "value" => "Required", "trend" => "correction"]
        ],
        "quick_actions" => [
            ["label" => "Review", "icon" => "eye", "action" => "review"],
            ["label" => "Correct", "icon" => "edit", "action" => "correct"],
            ["label" => "Export", "icon" => "download", "action" => "export"]
        ]
    ],
    [
        "id" => "tax_filing_calendar",
        "title" => "Tax Filing Calendar",
        "description" => "Schedule of all tax filing deadlines and submissions",
        "link" => "generate_tax_calendar.php",
        "icon" => "fas fa-calendar-alt",
        "color" => "linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)",
        "count" => $pending_filings . " Pending",
        "metrics" => [
            ["label" => "Total Filings", "value" => $total_filings, "trend" => "filings"],
            ["label" => "Submitted", "value" => $submitted_filings, "trend" => "submitted"],
            ["label" => "Deadlines", "value" => "Tracked", "trend" => "deadlines"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "calendar", "action" => "view"],
            ["label" => "Remind", "icon" => "bell", "action" => "remind"],
            ["label" => "Schedule", "icon" => "clock", "action" => "schedule"]
        ]
    ]
];

// Additional Tax Tools
$additionalTools = [
    [
        "title" => "Tax Code Maintenance",
        "description" => "Manage tax codes, rates, and exemptions",
        "icon" => "fas fa-cogs",
        "color" => "from-blue-500 to-blue-600"
    ],
    [
        "title" => "Tax Authority Interface",
        "description" => "Direct filing to tax authorities",
        "icon" => "fas fa-building",
        "color" => "from-green-500 to-green-600"
    ],
    [
        "title" => "Tax Compliance Dashboard",
        "description" => "Real-time compliance status",
        "icon" => "fas fa-chart-pie",
        "color" => "from-purple-500 to-purple-600"
    ]
];

// Period options
$periods = [
    ["value" => "current_month", "label" => "Current Month", "selected" => true],
    ["value" => "last_month", "label" => "Last Month"],
    ["value" => "current_quarter", "label" => "Current Quarter"],
    ["value" => "last_quarter", "label" => "Last Quarter"],
    ["value" => "current_year", "label" => "Current Year"],
    ["value" => "custom", "label" => "Custom Range"]
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Reports - AccuFlow</title>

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
            background: linear-gradient(135deg, #f0f9ff 0%, #e6f7ff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Tax-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.08'%3E%3Cpath d='M20,20 L100,20 L100,100 L20,100 Z' fill='none' stroke='%234CAF50' stroke-width='1.5'/%3E%3Cpath d='M40,40 L80,40 L80,80 L40,80 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%23ff9800' stroke-width='1.5'/%3E%3Ctext x='60' y='65' text-anchor='middle' font-size='14' fill='%23667eea' opacity='0.6'%3E%25%3C/text%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Report Box Styling */
        .tax-report-box {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .tax-report-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            border-left: 4px solid var(--box-color);
        }

        .tax-report-box::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--box-gradient);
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

        /* Compliance Status Indicators */
        .compliance-good {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), rgba(59, 130, 246, 0.1));
            border: 2px solid #10b981;
        }

        .compliance-warning {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(239, 68, 68, 0.1));
            border: 2px solid #f59e0b;
        }

        .compliance-critical {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.1), rgba(220, 38, 38, 0.1));
            border: 2px solid #ef4444;
        }

        /* Tax-themed elements */
        .tax-pattern {
            position: fixed;
            width: 300px;
            height: 300px;
            background: linear-gradient(135deg, rgba(76, 175, 80, 0.1) 0%, rgba(102, 126, 234, 0.1) 100%);
            border-radius: 50%;
            filter: blur(40px);
            z-index: -1;
        }

        .tax-pattern-1 {
            top: 10%;
            right: 10%;
        }

        .tax-pattern-2 {
            bottom: 10%;
            left: 10%;
        }

        /* Metrics Styling */
        .tax-metric-item {
            padding: 8px 12px;
            background: rgba(249, 250, 251, 0.8);
            border-radius: 10px;
            transition: all 0.2s ease;
            border-left: 3px solid transparent;
        }

        .tax-metric-item:hover {
            background: rgba(243, 244, 246, 0.9);
            transform: translateX(4px);
            border-left-color: var(--metric-color);
        }

        .tax-trend-payable {
            color: #ef4444;
            --metric-color: #ef4444;
        }

        .tax-trend-refundable {
            color: #10b981;
            --metric-color: #10b981;
        }

        .tax-trend-output {
            color: #3b82f6;
            --metric-color: #3b82f6;
        }

        .tax-trend-input {
            color: #8b5cf6;
            --metric-color: #8b5cf6;
        }

        /* Stats Cards */
        .tax-stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            position: relative;
            overflow: hidden;
            border-radius: 16px;
        }

        .tax-stats-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 1%, transparent 1%);
            background-size: 10px 10px;
            transform: rotate(30deg);
            opacity: 0.2;
        }

        /* Parameter Form */
        .tax-param-form {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.08);
            border-radius: 16px;
        }

        /* Filing Status */
        .filing-submitted {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }

        .filing-pending {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }

        .filing-overdue {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
        }
    </style>
</head>

<body class="flex bg-gray-50">

    <!-- Background Patterns -->
    <div class="tax-pattern tax-pattern-1"></div>
    <div class="tax-pattern tax-pattern-2"></div>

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
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link">
                        <i class="fas fa-chart-bar w-5 text-center"></i>
                        <span class="text-sm font-medium">Reports</span>
                    </a>
                </li>
                <li class="mt-6">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-3 mb-2">Tax Reports</p>
                </li>
                <li>
                    <a href="tax_reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link bg-blue-50 text-blue-700">
                        <i class="fas fa-receipt w-5 text-center"></i>
                        <span class="text-sm font-medium">All Tax Reports</span>
                    </a>
                </li>
                <li>
                    <a href="vat_gst_report.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-percentage w-5 text-center"></i>
                        <span class="text-sm font-medium">VAT/GST Report</span>
                    </a>
                </li>
                <li>
                    <a href="withholding_tax.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-hand-holding-usd w-5 text-center"></i>
                        <span class="text-sm font-medium">Withholding Tax</span>
                    </a>
                </li>
                <li>
                    <a href="tax_reconciliation.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-balance-scale w-5 text-center"></i>
                        <span class="text-sm font-medium">Tax Reconciliation</span>
                    </a>
                </li>
                <li>
                    <a href="tax_filing_calendar.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-calendar-alt w-5 text-center"></i>
                        <span class="text-sm font-medium">Filing Calendar</span>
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
                    <input type="text" placeholder="Search tax reports..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    <i class="fas fa-bell text-gray-600"></i>
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">
                        <?= $pending_filings ?>
                    </span>
                </button>

                <!-- Profile Dropdown -->
                <div class="relative">
                    <button onclick="toggleProfileMenu()"
                        class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                        <i class="fas fa-user-circle text-gray-600"></i>
                        <span class="text-sm font-medium">
                            <?= htmlspecialchars($display_name) ?>
                        </span>
                        <i class="fas fa-chevron-down text-xs text-gray-500"></i>
                    </button>
                    <div id="profileMenu"
                        class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-10">
                        <div class="px-4 py-3 border-b">
                            <p class="text-sm font-medium text-gray-800">
                                <?= htmlspecialchars($display_name) ?>
                            </p>
                            <p class="text-xs text-gray-500 truncate">
                                <?= htmlspecialchars($user_email) ?>
                            </p>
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Tax Reports & Compliance Center</h1>
                        <p class="text-gray-600">VAT, GST, Withholding Tax and regulatory compliance reporting</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button onclick="showTaxFilingWizard()"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-file-export mr-2"></i> Filing Wizard
                        </button>
                        <a href="tax_authority_portal.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-building mr-2"></i> Authority Portal
                        </a>
                        <a href="tax_compliance_dashboard.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-chart-pie mr-2"></i> Compliance Dashboard
                        </a>
                    </div>
                </div>

                <!-- Tax Overview Stats -->
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-8">
                    <div class="tax-stats-card p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">VAT Payable</p>
                                <p class="text-2xl font-bold mt-1">
                                    <?= formatCurrency($net_vat_payable) ?>
                                </p>
                            </div>
                            <i class="fas fa-receipt text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">WHT Withheld</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= formatCurrency($total_withheld) ?>
                                </p>
                            </div>
                            <i class="fas fa-hand-holding-usd text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Pending Filings</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= $pending_filings ?>
                                </p>
                            </div>
                            <i class="fas fa-clock text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Tax Exceptions</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= $tax_exceptions ?>
                                </p>
                            </div>
                            <i class="fas fa-exclamation-triangle text-red-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Last VAT Filing</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= date('M d', strtotime($last_vat_filing)) ?>
                                </p>
                            </div>
                            <i class="fas fa-calendar-check text-green-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <!-- Compliance Status -->
                <div class="<?= $pending_filings == 0 ? 'compliance-good' : 'compliance-warning' ?> p-6 mb-8">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <i
                                class="fas fa-<?= $pending_filings == 0 ? 'check-circle' : 'exclamation-triangle' ?> text-2xl <?= $pending_filings == 0 ? 'text-green-600' : 'text-yellow-600' ?> mr-4"></i>
                            <div>
                                <h3 class="font-bold text-gray-800">
                                    <?= $pending_filings == 0 ? 'Tax Compliance Status: Good ✓' : 'Tax Compliance: Attention Needed ⚠' ?>
                                </h3>
                                <p class="text-sm text-gray-600">
                                    <?= $pending_filings == 0 ? 'All tax filings are up to date.' : "{$pending_filings} tax filing(s) pending submission." ?>
                                    <?= $tax_exceptions > 0 ? " {$tax_exceptions} tax exception(s) need review." : '' ?>
                                </p>
                            </div>
                        </div>
                        <?php if ($pending_filings > 0 || $tax_exceptions > 0): ?>
                            <button onclick="reviewComplianceIssues()"
                                class="px-4 py-2 bg-<?= $pending_filings > 0 ? 'yellow' : 'red' ?>-600 text-white rounded-lg hover:bg-<?= $pending_filings > 0 ? 'yellow' : 'red' ?>-700 text-sm font-medium">
                                Review Issues
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Quick Tax Report Generator -->
            <div class="tax-param-form p-6 mb-8">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick Tax Report Generator
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Tax Report Type</label>
                        <select id="taxReportType"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="">Select Report</option>
                            <option value="vat_gst">VAT/GST Report</option>
                            <option value="withholding_tax">Withholding Tax Report</option>
                            <option value="tax_summary">Tax Summary by Rate</option>
                            <option value="tax_reconciliation">Tax Reconciliation</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Tax Period</label>
                        <select id="taxPeriod"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($periods as $period): ?>
                                <option value="<?= $period['value'] ?>" <?= isset($period['selected']) ? 'selected' : '' ?>>
                                    <?= $period['label'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Tax Type</label>
                        <select id="taxType"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="all">All Taxes</option>
                            <option value="vat">VAT Only</option>
                            <option value="gst">GST Only</option>
                            <option value="wht">Withholding Tax Only</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Output Format</label>
                        <select id="outputFormat"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="standard">Standard Report</option>
                            <option value="authority">Tax Authority Format</option>
                            <option value="saf_t">SAF-T XML</option>
                            <option value="excel">Excel Analysis</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button onclick="generateQuickTaxReport()"
                            class="w-full px-4 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center justify-center">
                            <i class="fas fa-file-export mr-2"></i> Generate
                        </button>
                    </div>
                </div>
            </div>

            <!-- Tax Reports Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-receipt mr-2 text-blue-600"></i> Core Tax Compliance Reports
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-12">
                <?php foreach ($taxReports as $report): ?>
                    <div class="tax-report-box p-6 group cursor-pointer"
                        style="--box-gradient: <?= htmlspecialchars($report['color']) ?>; --box-color: <?= htmlspecialchars(explode(' ', $report['color'])[0]) ?>"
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
                                <div class="tax-metric-item"
                                    style="--metric-color: <?= htmlspecialchars(explode(' ', $report['color'])[0]) ?>">
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-600">
                                            <?= $metric['label'] ?>
                                        </span>
                                        <span class="text-sm font-medium">
                                            <?= $metric['value'] ?>
                                        </span>
                                    </div>
                                    <div class="mt-1 text-xs <?= 'tax-trend-' . $metric['trend'] ?>">
                                        <i
                                            class="fas fa-<?= $metric['trend'] == 'exceptions' ? 'exclamation-triangle' : 'check-circle' ?> mr-1"></i>
                                        <?= ucfirst($metric['trend']) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Quick Actions -->
                        <div class="flex gap-2 mt-4">
                            <?php foreach ($report['quick_actions'] as $action): ?>
                                <button
                                    onclick="event.stopPropagation(); handleTaxAction('<?= $report['id'] ?>', '<?= $action['action'] ?>')"
                                    class="px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 text-xs font-medium flex items-center gap-1">
                                    <i class="fas fa-<?= $action['icon'] ?> text-xs"></i>
                                    <?= $action['label'] ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Tax Tools & Recent Transactions -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Additional Tax Tools -->
                <div class="col-span-2">
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                            <i class="fas fa-tools text-blue-600 mr-2"></i> Additional Tax Tools & Utilities
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <?php foreach ($additionalTools as $tool): ?>
                                <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg hover:bg-gray-100 transition-colors cursor-pointer"
                                    onclick="openTaxTool('<?= strtolower(str_replace(' ', '_', $tool['title'])) ?>')">
                                    <div class="flex items-center mb-3">
                                        <div
                                            class="w-10 h-10 rounded-lg bg-gradient-to-r <?= $tool['color'] ?> flex items-center justify-center mr-3">
                                            <i class="<?= $tool['icon'] ?> text-white"></i>
                                        </div>
                                        <div>
                                            <p class="font-medium text-gray-800">
                                                <?= $tool['title'] ?>
                                            </p>
                                            <p class="text-xs text-gray-500">
                                                <?= $tool['description'] ?>
                                            </p>
                                        </div>
                                    </div>
                                    <div class="flex justify-end">
                                        <span class="text-xs text-gray-400">Click to open</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Recent Tax Transactions -->
                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-exchange-alt text-blue-600 mr-2"></i> Recent Tax Transactions
                    </h3>
                    <div class="space-y-3">
                        <?php foreach ($recent_transactions as $transaction): ?>
                            <div class="p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow">
                                <div class="flex justify-between items-start mb-2">
                                    <div>
                                        <p class="font-medium text-gray-800">
                                            <?= $transaction['transaction_type'] == 'Sale' ? 'Sale to' : 'Purchase from' ?>
                                            <?= $transaction['counterparty'] ?>
                                        </p>
                                        <p class="text-xs text-gray-500">
                                            <?= date('M d, Y', strtotime($transaction['transaction_date'])) ?> |
                                            Tax Code:
                                            <?= $transaction['tax_code'] ?>
                                        </p>
                                    </div>
                                    <span
                                        class="px-2 py-1 text-xs rounded-full <?= $transaction['transaction_type'] == 'Sale' ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800' ?>">
                                        <?= $transaction['transaction_type'] ?>
                                    </span>
                                </div>
                                <div class="flex justify-between text-xs text-gray-500">
                                    <span>Taxable:
                                        <?= formatCurrency($transaction['taxable_amount']) ?>
                                    </span>
                                    <span>Tax:
                                        <?= formatCurrency($transaction['tax_amount']) ?>
                                    </span>
                                    <span>
                                        <?= formatPercentage($transaction['tax_rate_percent']) ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Authority Filing & Export -->
            <div class="bg-white rounded-xl border border-gray-200 p-6">
                <h3 class="font-semibold text-gray-800 mb-4">Tax Authority Filing & Export Options</h3>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <button onclick="fileVATReturn()"
                        class="p-4 bg-green-50 border border-green-100 rounded-lg hover:bg-green-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-paper-plane text-green-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">File VAT Return</span>
                        <span class="text-xs text-gray-500">Submit to MRA</span>
                    </button>
                    <button onclick="generateSAFT()"
                        class="p-4 bg-purple-50 border border-purple-100 rounded-lg hover:bg-purple-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-file-code text-purple-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Generate SAF-T</span>
                        <span class="text-xs text-gray-500">XML format</span>
                    </button>
                    <button onclick="exportTaxCertificates()"
                        class="p-4 bg-blue-50 border border-blue-100 rounded-lg hover:bg-blue-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-file-certificate text-blue-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Tax Certificates</span>
                        <span class="text-xs text-gray-500">WHT & VAT</span>
                    </button>
                    <button onclick="scheduleTaxFilings()"
                        class="p-4 bg-yellow-50 border border-yellow-100 rounded-lg hover:bg-yellow-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-calendar-plus text-yellow-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Schedule Filings</span>
                        <span class="text-xs text-gray-500">Auto-reminders</span>
                    </button>
                </div>
            </div>
        </main>
    </div>

    <!-- Tax Filing Wizard Modal -->
    <div id="taxFilingWizard" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-4xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Tax Filing Wizard</h3>
                <button onclick="hideTaxFilingWizard()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-3 gap-6">
                    <div class="col-span-1">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 1: Select Filing Type</h4>
                        <div class="space-y-2">
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectFilingType('vat')">
                                <p class="font-medium">VAT Return</p>
                                <p class="text-xs text-gray-500">Monthly VAT submission</p>
                            </div>
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectFilingType('wht')">
                                <p class="font-medium">Withholding Tax</p>
                                <p class="text-xs text-gray-500">WHT remittance</p>
                            </div>
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectFilingType('annual')">
                                <p class="font-medium">Annual Tax Return</p>
                                <p class="text-xs text-gray-500">Year-end tax filing</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-span-2">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 2: Configure Filing Details</h4>
                        <div id="filingDetails" class="space-y-4">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Tax Period</label>
                                    <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                        <option>January 2024</option>
                                        <option>February 2024</option>
                                        <option>March 2024</option>
                                        <option>Q1 2024</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Filing Date</label>
                                    <input type="date" class="w-full border border-gray-300 rounded-lg px-3 py-2"
                                        value="<?= $currentDate ?>">
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Payment Method</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>Bank Transfer</option>
                                    <option>Tax Authority Portal</option>
                                    <option>Check</option>
                                    <option>Credit Card</option>
                                </select>
                            </div>
                            <div>
                                <label class="flex items-center">
                                    <input type="checkbox" class="mr-2 h-5 w-5 text-blue-600" checked>
                                    <span class="text-sm text-gray-700">Validate against GL accounts</span>
                                </label>
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <button onclick="hideTaxFilingWizard()"
                                class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                Cancel
                            </button>
                            <button onclick="submitTaxFiling()"
                                class="px-6 py-2 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-lg hover:opacity-90">
                                Submit Filing
                            </button>
                        </div>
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

        // Tax Filing Wizard
        function showTaxFilingWizard() {
            document.getElementById('taxFilingWizard').classList.remove('hidden');
        }

        function hideTaxFilingWizard() {
            document.getElementById('taxFilingWizard').classList.add('hidden');
        }

        function selectFilingType(filingType) {
            const detailsDiv = document.getElementById('filingDetails');
            let html = '';

            switch (filingType) {
                case 'vat':
                    html = `
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">VAT Period</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>January 2024</option>
                                    <option>February 2024</option>
                                    <option>March 2024</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Net VAT Payable</label>
                                <input type="text" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-gray-50" value="<?= formatCurrency($net_vat_payable) ?>" readonly>
                            </div>
                        </div>
                        <div>
                            <label class="flex items-center">
                                <input type="checkbox" class="mr-2 h-5 w-5 text-blue-600" checked>
                                <span class="text-sm text-gray-700">Include supporting schedules</span>
                            </label>
                        </div>
                    `;
                    break;
                case 'wht':
                    html = `
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">WHT Period</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>January 2024</option>
                                    <option>February 2024</option>
                                    <option>March 2024</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Total Withheld</label>
                                <input type="text" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-gray-50" value="<?= formatCurrency($total_withheld) ?>" readonly>
                            </div>
                        </div>
                        <div>
                            <label class="flex items-center">
                                <input type="checkbox" class="mr-2 h-5 w-5 text-blue-600" checked>
                                <span class="text-sm text-gray-700">Generate withholding certificates</span>
                            </label>
                        </div>
                    `;
                    break;
            }

            detailsDiv.innerHTML = html;
        }

        function submitTaxFiling() {
            alert('Tax filing submitted successfully. Payment reference generated.');
            hideTaxFilingWizard();
        }

        // Quick Tax Report Generator
        function generateQuickTaxReport() {
            const reportType = document.getElementById('taxReportType').value;
            const taxPeriod = document.getElementById('taxPeriod').value;
            const taxType = document.getElementById('taxType').value;
            const outputFormat = document.getElementById('outputFormat').value;

            if (!reportType) {
                alert('Please select a tax report type');
                return;
            }

            const reportNames = {
                'vat_gst': 'VAT/GST Report',
                'withholding_tax': 'Withholding Tax Report',
                'tax_summary': 'Tax Summary by Rate',
                'tax_reconciliation': 'Tax Reconciliation Report'
            };

            alert(`Generating ${reportNames[reportType]} for ${taxPeriod} (${taxType}) in ${outputFormat} format...`);
        }

        // Handle Tax Action Buttons
        function handleTaxAction(reportId, action) {
            const reportNames = {
                'vat_gst_report': 'VAT/GST Report',
                'tax_summary_by_rate': 'Tax Summary by Rate',
                'withholding_tax_report': 'Withholding Tax Report',
                'tax_liability_report': 'Tax Liability Report',
                'tax_audit_file': 'Tax Audit File',
                'tax_reconciliation': 'Tax Reconciliation Report',
                'tax_exception_report': 'Tax Exception Report',
                'tax_filing_calendar': 'Tax Filing Calendar'
            };

            switch (action) {
                case 'file':
                    showTaxFilingWizard();
                    break;
                case 'export':
                    alert(`Exporting ${reportNames[reportId]}...`);
                    break;
                case 'reconcile':
                    alert(`Reconciling ${reportNames[reportId]}...`);
                    break;
                case 'validate':
                    alert(`Validating ${reportNames[reportId]}...`);
                    break;
                case 'remit':
                    alert(`Remitting ${reportNames[reportId]}...`);
                    break;
                case 'certificates':
                    alert(`Generating certificates for ${reportNames[reportId]}...`);
                    break;
                case 'schedule':
                    alert(`Scheduling ${reportNames[reportId]}...`);
                    break;
                case 'pay':
                    alert(`Processing payment for ${reportNames[reportId]}...`);
                    break;
                case 'generate':
                    alert(`Generating ${reportNames[reportId]}...`);
                    break;
                case 'backup':
                    alert(`Backing up ${reportNames[reportId]}...`);
                    break;
                case 'review':
                    alert(`Reviewing ${reportNames[reportId]}...`);
                    break;
                case 'correct':
                    alert(`Correcting ${reportNames[reportId]}...`);
                    break;
                case 'remind':
                    alert(`Setting reminders for ${reportNames[reportId]}...`);
                    break;
            }
        }

        // Additional Tax Tools
        function openTaxTool(toolType) {
            alert(`Opening ${toolType.replace('_', ' ')}...`);
        }

        // Review Compliance Issues
        function reviewComplianceIssues() {
            alert('Opening compliance issues dashboard for review...');
        }

        // Authority Filing Functions
        function fileVATReturn() {
            showTaxFilingWizard();
        }

        function generateSAFT() {
            alert('Generating Standard Audit File for Tax (SAF-T) in XML format...');
        }

        function exportTaxCertificates() {
            alert('Exporting tax certificates (WHT & VAT) for distribution...');
        }

        function scheduleTaxFilings() {
            alert('Opening tax filing scheduling and reminder system...');
        }

        // Set default dates
        document.addEventListener('DOMContentLoaded', function () {
            // Set default tax period to current month
            document.getElementById('taxPeriod').value = 'current_month';

            // Tax deadline notification
            setTimeout(() => {
                const today = new Date();
                const dayOfMonth = today.getDate();

                if (dayOfMonth >= 20 && dayOfMonth <= 25) { // VAT filing period
                    showTaxDeadlineNotification();
                }
            }, 2000);
        });

        // Search functionality
        document.querySelector('input[type="text"]').addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                const searchTerm = this.value.trim();
                if (searchTerm) {
                    alert(`Searching tax reports for: ${searchTerm}`);
                    // In real app, filter the tax report boxes
                }
            }
        });

        // Tax Deadline Notification
        function showTaxDeadlineNotification() {
            const notification = document.createElement('div');
            notification.className = 'fixed bottom-4 right-4 bg-yellow-500 text-white px-4 py-2 rounded-lg shadow-lg flex items-center animate-pulse';
            notification.innerHTML = `
                <i class="fas fa-calendar-exclamation mr-2"></i>
                <span>VAT Filing Deadline: January 31, 2024</span>
            `;
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.remove();
            }, 8000);
        }
    </script>
</body>

</html>