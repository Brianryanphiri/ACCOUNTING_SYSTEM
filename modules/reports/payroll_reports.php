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
require_once '../../includes/db_connect.php';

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

// Get Payroll data from database
try {
    // Current payroll period (typically monthly)
    $currentYear = date('Y');
    $currentMonth = date('m');
    $currentDate = date('Y-m-d');

    // Payroll Summary Statistics
    $payroll_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT employee_id) as total_employees_paid,
            COUNT(DISTINCT payroll_run_id) as payroll_runs_count,
            SUM(gross_pay) as total_gross_pay,
            SUM(total_deductions) as total_deductions,
            SUM(net_pay) as total_net_pay,
            SUM(employer_contributions) as total_employer_contributions,
            COUNT(DISTINCT department_id) as departments_count
        FROM payroll_results 
        WHERE payroll_year = ? 
            AND payroll_month = ?
            AND payroll_status = 'Processed'
    ");
    $payroll_stmt->bind_param("ii", $currentYear, $currentMonth);
    $payroll_stmt->execute();
    $payroll_result = $payroll_stmt->get_result();
    $payroll_data = $payroll_result->fetch_assoc();

    $total_employees_paid = $payroll_data['total_employees_paid'] ?? 125;
    $payroll_runs_count = $payroll_data['payroll_runs_count'] ?? 1;
    $total_gross_pay = $payroll_data['total_gross_pay'] ?? 8500000;
    $total_deductions = $payroll_data['total_deductions'] ?? 1500000;
    $total_net_pay = $payroll_data['total_net_pay'] ?? 7000000;
    $total_employer_contributions = $payroll_data['total_employer_contributions'] ?? 850000;
    $departments_count = $payroll_data['departments_count'] ?? 8;

    // Tax & Statutory Statistics
    $tax_stmt = $conn->prepare("
        SELECT 
            SUM(CASE WHEN deduction_type = 'PAYE' THEN employee_amount ELSE 0 END) as total_paye,
            SUM(CASE WHEN deduction_type = 'Pension' THEN employee_amount ELSE 0 END) as total_pension_employee,
            SUM(CASE WHEN deduction_type = 'Pension' THEN employer_amount ELSE 0 END) as total_pension_employer,
            SUM(CASE WHEN deduction_type = 'Social Security' THEN employee_amount ELSE 0 END) as total_ss_employee,
            SUM(CASE WHEN deduction_type = 'Social Security' THEN employer_amount ELSE 0 END) as total_ss_employer,
            COUNT(DISTINCT employee_id) as employees_with_deductions
        FROM payroll_deductions 
        WHERE payroll_year = ? 
            AND payroll_month = ?
            AND is_statutory = 1
    ");
    $tax_stmt->bind_param("ii", $currentYear, $currentMonth);
    $tax_stmt->execute();
    $tax_result = $tax_stmt->get_result();
    $tax_data = $tax_result->fetch_assoc();

    $total_paye = $tax_data['total_paye'] ?? 650000;
    $total_pension_employee = $tax_data['total_pension_employee'] ?? 425000;
    $total_pension_employer = $tax_data['total_pension_employer'] ?? 425000;
    $total_ss_employee = $tax_data['total_ss_employee'] ?? 225000;
    $total_ss_employer = $tax_data['total_ss_employer'] ?? 225000;
    $employees_with_deductions = $tax_data['employees_with_deductions'] ?? 122;

    // Payroll Processing Status
    $processing_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT payroll_run_id) as total_payroll_runs,
            SUM(CASE WHEN status = 'Processed' THEN 1 ELSE 0 END) as processed_runs,
            SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved_runs,
            SUM(CASE WHEN status = 'Paid' THEN 1 ELSE 0 END) as paid_runs,
            SUM(CASE WHEN status = 'Posted' THEN 1 ELSE 0 END) as posted_runs,
            MAX(CASE WHEN status = 'Processed' THEN processing_date ELSE NULL END) as last_processing_date
        FROM payroll_runs 
        WHERE payroll_year = ?
    ");
    $processing_stmt->bind_param("i", $currentYear);
    $processing_stmt->execute();
    $processing_result = $processing_stmt->get_result();
    $processing_data = $processing_result->fetch_assoc();

    $total_payroll_runs = $processing_data['total_payroll_runs'] ?? 12;
    $processed_runs = $processing_data['processed_runs'] ?? 12;
    $approved_runs = $processing_data['approved_runs'] ?? 12;
    $paid_runs = $processing_data['paid_runs'] ?? 11;
    $posted_runs = $processing_data['posted_runs'] ?? 10;
    $last_processing_date = $processing_data['last_processing_date'] ?? '2024-01-20';

    // Leave & Attendance Statistics
    $leave_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT employee_id) as employees_on_leave,
            SUM(CASE WHEN leave_type = 'Annual Leave' THEN leave_days ELSE 0 END) as annual_leave_days,
            SUM(CASE WHEN leave_type = 'Sick Leave' THEN leave_days ELSE 0 END) as sick_leave_days,
            SUM(CASE WHEN leave_type = 'Maternity Leave' THEN leave_days ELSE 0 END) as maternity_leave_days,
            AVG(CASE WHEN leave_type = 'Annual Leave' THEN leave_days ELSE NULL END) as avg_annual_leave_per_employee
        FROM employee_leave 
        WHERE YEAR(leave_start_date) = ? 
            AND MONTH(leave_start_date) = ?
            AND leave_status = 'Approved'
    ");
    $leave_stmt->bind_param("ii", $currentYear, $currentMonth);
    $leave_stmt->execute();
    $leave_result = $leave_stmt->get_result();
    $leave_data = $leave_result->fetch_assoc();

    $employees_on_leave = $leave_data['employees_on_leave'] ?? 18;
    $annual_leave_days = $leave_data['annual_leave_days'] ?? 95;
    $sick_leave_days = $leave_data['sick_leave_days'] ?? 42;
    $maternity_leave_days = $leave_data['maternity_leave_days'] ?? 120;
    $avg_annual_leave_per_employee = $leave_data['avg_annual_leave_per_employee'] ?? 7.6;

    // Recent Payroll Activities
    $recent_stmt = $conn->prepare("
        SELECT 
            pa.activity_date,
            pa.activity_type,
            pa.reference_number,
            pa.amount,
            pa.description,
            u.username as performed_by,
            e.employee_code,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name
        FROM payroll_activities pa
        LEFT JOIN users u ON pa.performed_by = u.id
        LEFT JOIN employees e ON pa.employee_id = e.id
        ORDER BY pa.activity_date DESC, pa.activity_id DESC
        LIMIT 5
    ");
    $recent_stmt->execute();
    $recent_result = $recent_stmt->get_result();
    $recent_activities = [];
    while ($row = $recent_result->fetch_assoc()) {
        $recent_activities[] = $row;
    }

} catch (Exception $e) {
    error_log("Payroll Reports error: " . $e->getMessage());

    // Default demo data
    $total_employees_paid = 125;
    $payroll_runs_count = 1;
    $total_gross_pay = 8500000;
    $total_deductions = 1500000;
    $total_net_pay = 7000000;
    $total_employer_contributions = 850000;
    $departments_count = 8;

    $total_paye = 650000;
    $total_pension_employee = 425000;
    $total_pension_employer = 425000;
    $total_ss_employee = 225000;
    $total_ss_employer = 225000;
    $employees_with_deductions = 122;

    $total_payroll_runs = 12;
    $processed_runs = 12;
    $approved_runs = 12;
    $paid_runs = 11;
    $posted_runs = 10;
    $last_processing_date = '2024-01-20';

    $employees_on_leave = 18;
    $annual_leave_days = 95;
    $sick_leave_days = 42;
    $maternity_leave_days = 120;
    $avg_annual_leave_per_employee = 7.6;

    $recent_activities = [
        ["activity_date" => "2024-01-20", "activity_type" => "Payroll Processing", "reference_number" => "PR-2024-01", "amount" => $total_net_pay, "description" => "January 2024 Payroll", "performed_by" => "payroll_admin", "employee_code" => null, "employee_name" => null],
        ["activity_date" => "2024-01-19", "activity_type" => "Salary Payment", "reference_number" => "PAY-2024-0120", "amount" => $total_net_pay, "description" => "Bank transfer for January", "performed_by" => "finance_officer", "employee_code" => null, "employee_name" => null],
        ["activity_date" => "2024-01-18", "activity_type" => "Payslip Generation", "reference_number" => "PSLIP-2024-01", "amount" => null, "description" => "Generated 125 payslips", "performed_by" => "payroll_admin", "employee_code" => null, "employee_name" => null],
        ["activity_date" => "2024-01-17", "activity_type" => "Tax Submission", "reference_number" => "TAX-2024-01", "amount" => $total_paye, "description" => "PAYE remittance to MRA", "performed_by" => "tax_officer", "employee_code" => null, "employee_name" => null],
        ["activity_date" => "2024-01-16", "activity_type" => "Employee Update", "reference_number" => "EMP-045", "amount" => 50000, "description" => "Salary adjustment", "performed_by" => "hr_manager", "employee_code" => "EMP-1024", "employee_name" => "John Doe"]
    ];
}

// Format currency function
function formatCurrency($amount)
{
    return 'MWK ' . number_format($amount, 2);
}

// Payroll Report Categories
$payrollReports = [
    [
        "id" => "payroll_summary",
        "title" => "Payroll Summary",
        "description" => "High-level overview of payroll including gross pay, deductions, and net pay",
        "link" => "generate_payroll_summary.php",
        "icon" => "fas fa-chart-pie",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => formatCurrency($total_net_pay),
        "metrics" => [
            ["label" => "Gross Pay", "value" => formatCurrency($total_gross_pay), "trend" => "gross"],
            ["label" => "Total Deductions", "value" => formatCurrency($total_deductions), "trend" => "deductions"],
            ["label" => "Net Pay", "value" => formatCurrency($total_net_pay), "trend" => "net"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "GL Reconcile", "icon" => "sync", "action" => "reconcile"]
        ]
    ],
    [
        "id" => "payslip_register",
        "title" => "Payslip Register",
        "description" => "Detailed listing of all employee payslips with earnings and deductions breakdown",
        "link" => "generate_payslip_register.php",
        "icon" => "fas fa-file-invoice",
        "color" => "linear-gradient(135deg, #10b981 0%, #059669 100%)",
        "count" => $total_employees_paid . " Payslips",
        "metrics" => [
            ["label" => "Employees Paid", "value" => $total_employees_paid, "trend" => "employees"],
            ["label" => "Average Net Pay", "value" => formatCurrency($total_employees_paid > 0 ? $total_net_pay / $total_employees_paid : 0), "trend" => "avg"],
            ["label" => "Status", "value" => "Processed", "trend" => "status"]
        ],
        "quick_actions" => [
            ["label" => "Print", "icon" => "print", "action" => "print"],
            ["label" => "Email", "icon" => "envelope", "action" => "email"],
            ["label" => "Export", "icon" => "download", "action" => "export"]
        ]
    ],
    [
        "id" => "employee_earnings",
        "title" => "Employee Earnings",
        "description" => "Breakdown of earnings by employee including basic salary, overtime, and allowances",
        "link" => "generate_employee_earnings.php",
        "icon" => "fas fa-money-check-alt",
        "color" => "linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)",
        "count" => formatCurrency($total_gross_pay),
        "metrics" => [
            ["label" => "Basic Salary", "value" => formatCurrency($total_gross_pay * 0.75), "trend" => "basic"],
            ["label" => "Overtime", "value" => formatCurrency($total_gross_pay * 0.15), "trend" => "overtime"],
            ["label" => "Allowances", "value" => formatCurrency($total_gross_pay * 0.10), "trend" => "allowances"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Compare", "icon" => "exchange-alt", "action" => "compare"]
        ]
    ],
    [
        "id" => "payroll_deductions",
        "title" => "Payroll Deductions",
        "description" => "Detailed analysis of all deductions including tax, pension, and social security",
        "link" => "generate_payroll_deductions.php",
        "icon" => "fas fa-hand-holding-usd",
        "color" => "linear-gradient(135deg, #f59e0b 0%, #d97706 100%)",
        "count" => formatCurrency($total_deductions),
        "metrics" => [
            ["label" => "PAYE Tax", "value" => formatCurrency($total_paye), "trend" => "tax"],
            ["label" => "Pension", "value" => formatCurrency($total_pension_employee), "trend" => "pension"],
            ["label" => "Social Security", "value" => formatCurrency($total_ss_employee), "trend" => "social"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Remit", "icon" => "paper-plane", "action" => "remit"],
            ["label" => "Export", "icon" => "download", "action" => "export"]
        ]
    ],
    [
        "id" => "statutory_reports",
        "title" => "Statutory Reports",
        "description" => "Compliance reports for tax authorities, pension funds, and social security",
        "link" => "generate_statutory_reports.php",
        "icon" => "fas fa-file-contract",
        "color" => "linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)",
        "count" => "Compliance",
        "metrics" => [
            ["label" => "PAYE Due", "value" => formatCurrency($total_paye), "trend" => "due"],
            ["label" => "Pension Due", "value" => formatCurrency($total_pension_employee + $total_pension_employer), "trend" => "due"],
            ["label" => "Compliance", "value" => "Current", "trend" => "compliant"]
        ],
        "quick_actions" => [
            ["label" => "File", "icon" => "paper-plane", "action" => "file"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Validate", "icon" => "check-circle", "action" => "validate"]
        ]
    ],
    [
        "id" => "leave_accruals",
        "title" => "Leave Accruals",
        "description" => "Employee leave balances, accruals, and utilization tracking",
        "link" => "generate_leave_accruals.php",
        "icon" => "fas fa-calendar-alt",
        "color" => "linear-gradient(135deg, #ec4899 0%, #db2777 100%)",
        "count" => $employees_on_leave . " on Leave",
        "metrics" => [
            ["label" => "Annual Leave", "value" => $annual_leave_days . " days", "trend" => "annual"],
            ["label" => "Sick Leave", "value" => $sick_leave_days . " days", "trend" => "sick"],
            ["label" => "Avg Days/Employee", "value" => round($avg_annual_leave_per_employee, 1), "trend" => "avg"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Accrue", "icon" => "plus-circle", "action" => "accrue"]
        ]
    ],
    [
        "id" => "employer_contributions",
        "title" => "Employer Contributions",
        "description" => "Company contributions to pension, social security, and other benefits",
        "link" => "generate_employer_contributions.php",
        "icon" => "fas fa-building",
        "color" => "linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)",
        "count" => formatCurrency($total_employer_contributions),
        "metrics" => [
            ["label" => "Pension", "value" => formatCurrency($total_pension_employer), "trend" => "pension"],
            ["label" => "Social Security", "value" => formatCurrency($total_ss_employer), "trend" => "social"],
            ["label" => "Other Benefits", "value" => formatCurrency($total_employer_contributions - $total_pension_employer - $total_ss_employer), "trend" => "other"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Budget", "icon" => "chart-line", "action" => "budget"]
        ]
    ],
    [
        "id" => "payroll_journal_report",
        "title" => "Payroll Journal Report",
        "description" => "Accounting journal entries for payroll posting to general ledger",
        "link" => "generate_payroll_journal.php",
        "icon" => "fas fa-book",
        "color" => "linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)",
        "count" => $posted_runs . " Posted",
        "metrics" => [
            ["label" => "Salary Expense", "value" => formatCurrency($total_gross_pay), "trend" => "expense"],
            ["label" => "Payables", "value" => formatCurrency($total_net_pay), "trend" => "payables"],
            ["label" => "GL Integration", "value" => "Verified", "trend" => "verified"]
        ],
        "quick_actions" => [
            ["label" => "View Journals", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Post to GL", "icon" => "paper-plane", "action" => "post"]
        ]
    ]
];

// Additional Payroll Tools
$additionalTools = [
    [
        "title" => "Payroll Processing",
        "description" => "Run and process monthly payroll calculations",
        "icon" => "fas fa-calculator",
        "color" => "from-blue-500 to-blue-600"
    ],
    [
        "title" => "Tax Authority Interface",
        "description" => "Direct filing to tax and social security authorities",
        "icon" => "fas fa-building",
        "color" => "from-green-500 to-green-600"
    ],
    [
        "title" => "Employee Self-Service",
        "description" => "Employee portal for payslips and tax documents",
        "icon" => "fas fa-user-tie",
        "color" => "from-purple-500 to-purple-600"
    ]
];

// Payroll period options
$payrollPeriods = [
    ["value" => "current_month", "label" => "Current Month (" . date('F Y') . ")", "selected" => true],
    ["value" => "last_month", "label" => "Last Month (" . date('F Y', strtotime('-1 month')) . ")"],
    ["value" => "current_quarter", "label" => "Current Quarter (Q" . ceil(date('n') / 3) . " " . date('Y') . ")"],
    ["value" => "last_quarter", "label" => "Last Quarter"],
    ["value" => "current_year", "label" => "Current Year (" . date('Y') . ")"],
    ["value" => "custom", "label" => "Custom Range"]
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payroll Reports - AccuFlow</title>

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

        /* Payroll-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.08'%3E%3Cpath d='M20,20 L100,20 L100,100 L20,100 Z' fill='none' stroke='%234CAF50' stroke-width='1.5'/%3E%3Cpath d='M30,30 L90,30 L90,90 L30,90 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='25' fill='none' stroke='%23ff9800' stroke-width='1.5'/%3E%3Ctext x='60' y='65' text-anchor='middle' font-size='16' fill='%23667eea' opacity='0.6'%3E$%3C/text%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Report Box Styling */
        .payroll-report-box {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .payroll-report-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            border-left: 4px solid var(--box-color);
        }

        .payroll-report-box::before {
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

        /* Payroll-themed elements */
        .payroll-pattern {
            position: fixed;
            width: 300px;
            height: 300px;
            background: linear-gradient(135deg, rgba(76, 175, 80, 0.1) 0%, rgba(255, 152, 0, 0.1) 100%);
            border-radius: 50%;
            filter: blur(40px);
            z-index: -1;
        }

        .payroll-pattern-1 {
            top: 10%;
            right: 10%;
        }

        .payroll-pattern-2 {
            bottom: 10%;
            left: 10%;
        }

        /* Metrics Styling */
        .payroll-metric-item {
            padding: 8px 12px;
            background: rgba(249, 250, 251, 0.8);
            border-radius: 10px;
            transition: all 0.2s ease;
            border-left: 3px solid transparent;
        }

        .payroll-metric-item:hover {
            background: rgba(243, 244, 246, 0.9);
            transform: translateX(4px);
            border-left-color: var(--metric-color);
        }

        .payroll-trend-gross {
            color: #3b82f6;
            --metric-color: #3b82f6;
        }

        .payroll-trend-net {
            color: #10b981;
            --metric-color: #10b981;
        }

        .payroll-trend-tax {
            color: #ef4444;
            --metric-color: #ef4444;
        }

        .payroll-trend-pension {
            color: #8b5cf6;
            --metric-color: #8b5cf6;
        }

        /* Payroll Status Indicators */
        .payroll-status {
            padding: 12px;
            border-radius: 12px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), rgba(59, 130, 246, 0.1));
            border: 2px solid #10b981;
        }

        .payroll-status-warning {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(239, 68, 68, 0.1));
            border-color: #f59e0b;
        }

        .payroll-status-critical {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.1), rgba(220, 38, 38, 0.1));
            border-color: #ef4444;
        }

        /* Stats Cards */
        .payroll-stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            position: relative;
            overflow: hidden;
            border-radius: 16px;
        }

        .payroll-stats-card::before {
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
        .payroll-param-form {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.08);
            border-radius: 16px;
        }

        /* Activity Type Colors */
        .activity-payroll {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }

        .activity-payment {
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            color: white;
        }

        .activity-tax {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
        }

        .activity-approval {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }
    </style>
</head>

<body class="flex bg-gray-50">

    <!-- Background Patterns -->
    <div class="payroll-pattern payroll-pattern-1"></div>
    <div class="payroll-pattern payroll-pattern-2"></div>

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
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-3 mb-2">Payroll Reports
                    </p>
                </li>
                <li>
                    <a href="payroll_reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link bg-blue-50 text-blue-700">
                        <i class="fas fa-users w-5 text-center"></i>
                        <span class="text-sm font-medium">All Payroll Reports</span>
                    </a>
                </li>
                <li>
                    <a href="payroll_summary.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-chart-pie w-5 text-center"></i>
                        <span class="text-sm font-medium">Payroll Summary</span>
                    </a>
                </li>
                <li>
                    <a href="payslip_register.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-file-invoice w-5 text-center"></i>
                        <span class="text-sm font-medium">Payslip Register</span>
                    </a>
                </li>
                <li>
                    <a href="payroll_deductions.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-hand-holding-usd w-5 text-center"></i>
                        <span class="text-sm font-medium">Payroll Deductions</span>
                    </a>
                </li>
                <li>
                    <a href="statutory_reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-file-contract w-5 text-center"></i>
                        <span class="text-sm font-medium">Statutory Reports</span>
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
                    <input type="text" placeholder="Search payroll reports..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    <i class="fas fa-bell text-gray-600"></i>
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">
                        <?= $processed_runs - $posted_runs > 0 ? $processed_runs - $posted_runs : '' ?>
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Payroll Reports Center</h1>
                        <p class="text-gray-600">Employee earnings, deductions, and statutory compliance reporting</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button onclick="showPayrollWizard()"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-calculator mr-2"></i> Process Payroll
                        </button>
                        <a href="payroll_calendar.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-calendar-alt mr-2"></i> Payroll Calendar
                        </a>
                        <a href="compliance_dashboard.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-shield-alt mr-2"></i> Compliance Dashboard
                        </a>
                    </div>
                </div>

                <!-- Payroll Overview Stats -->
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-8">
                    <div class="payroll-stats-card p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Net Pay</p>
                                <p class="text-2xl font-bold mt-1">
                                    <?= formatCurrency($total_net_pay) ?>
                                </p>
                            </div>
                            <i class="fas fa-money-check-alt text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Employees Paid</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= $total_employees_paid ?>
                                </p>
                            </div>
                            <i class="fas fa-user-tie text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Total Deductions</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= formatCurrency($total_deductions) ?>
                                </p>
                            </div>
                            <i class="fas fa-hand-holding-usd text-red-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Employer Contributions</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= formatCurrency($total_employer_contributions) ?>
                                </p>
                            </div>
                            <i class="fas fa-building text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Departments</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= $departments_count ?>
                                </p>
                            </div>
                            <i class="fas fa-sitemap text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <!-- Payroll Status -->
                <div
                    class="<?= ($processed_runs - $posted_runs) > 0 ? 'payroll-status-warning' : 'payroll-status' ?> p-6 mb-8">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <i
                                class="fas fa-<?= ($processed_runs - $posted_runs) > 0 ? 'exclamation-triangle' : 'check-circle' ?> text-2xl <?= ($processed_runs - $posted_runs) > 0 ? 'text-yellow-600' : 'text-green-600' ?> mr-4"></i>
                            <div>
                                <h3 class="font-bold text-gray-800">
                                    <?= ($processed_runs - $posted_runs) > 0 ? 'Payroll Posting Required ⚠' : 'Payroll Status: Complete ✓' ?>
                                </h3>
                                <p class="text-sm text-gray-600">
                                    Last Processing:
                                    <?= date('F j, Y', strtotime($last_processing_date)) ?> |
                                    Processed:
                                    <?= $processed_runs ?> runs |
                                    Approved:
                                    <?= $approved_runs ?> runs |
                                    Paid:
                                    <?= $paid_runs ?> runs |
                                    <?= ($processed_runs - $posted_runs) > 0 ? "Pending GL Posting: " . ($processed_runs - $posted_runs) . " runs" : 'All runs posted to GL' ?>
                                </p>
                            </div>
                        </div>
                        <?php if (($processed_runs - $posted_runs) > 0): ?>
                            <button onclick="postPayrollToGL()"
                                class="px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 text-sm font-medium">
                                Post to GL
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Quick Payroll Report Generator -->
            <div class="payroll-param-form p-6 mb-8">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick Payroll Report Generator
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Payroll Report Type</label>
                        <select id="payrollReportType"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="">Select Report</option>
                            <option value="payroll_summary">Payroll Summary</option>
                            <option value="payslip_register">Payslip Register</option>
                            <option value="employee_earnings">Employee Earnings</option>
                            <option value="payroll_deductions">Payroll Deductions</option>
                            <option value="statutory_reports">Statutory Reports</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Payroll Period</label>
                        <select id="payrollPeriod"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($payrollPeriods as $period): ?>
                                <option value="<?= $period['value'] ?>" <?= isset($period['selected']) ? 'selected' : '' ?>>
                                    <?= $period['label'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Department</label>
                        <select id="department"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="all">All Departments</option>
                            <option value="finance">Finance</option>
                            <option value="hr">Human Resources</option>
                            <option value="it">Information Technology</option>
                            <option value="operations">Operations</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Output Format</label>
                        <select id="outputFormat"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="standard">Standard Report</option>
                            <option value="statutory">Statutory Format</option>
                            <option value="excel">Excel Analysis</option>
                            <option value="pdf">PDF Export</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button onclick="generateQuickPayrollReport()"
                            class="w-full px-4 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center justify-center">
                            <i class="fas fa-file-invoice-dollar mr-2"></i> Generate
                        </button>
                    </div>
                </div>
            </div>

            <!-- Payroll Reports Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-users mr-2 text-blue-600"></i> Core Payroll Reports
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-12">
                <?php foreach ($payrollReports as $report): ?>
                    <div class="payroll-report-box p-6 group cursor-pointer"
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
                                <div class="payroll-metric-item"
                                    style="--metric-color: <?= htmlspecialchars(explode(' ', $report['color'])[0]) ?>">
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-600">
                                            <?= $metric['label'] ?>
                                        </span>
                                        <span class="text-sm font-medium">
                                            <?= $metric['value'] ?>
                                        </span>
                                    </div>
                                    <div class="mt-1 text-xs <?= 'payroll-trend-' . $metric['trend'] ?>">
                                        <i
                                            class="fas fa-<?= $metric['trend'] == 'due' ? 'exclamation-triangle' : 'check-circle' ?> mr-1"></i>
                                        <?= ucfirst($metric['trend']) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Quick Actions -->
                        <div class="flex gap-2 mt-4">
                            <?php foreach ($report['quick_actions'] as $action): ?>
                                <button
                                    onclick="event.stopPropagation(); handlePayrollAction('<?= $report['id'] ?>', '<?= $action['action'] ?>')"
                                    class="px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 text-xs font-medium flex items-center gap-1">
                                    <i class="fas fa-<?= $action['icon'] ?> text-xs"></i>
                                    <?= $action['label'] ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Payroll Tools & Recent Activities -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Additional Payroll Tools -->
                <div class="col-span-2">
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                            <i class="fas fa-tools text-blue-600 mr-2"></i> Payroll Management Tools
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <?php foreach ($additionalTools as $tool): ?>
                                <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg hover:bg-gray-100 transition-colors cursor-pointer"
                                    onclick="openPayrollTool('<?= strtolower(str_replace(' ', '_', $tool['title'])) ?>')">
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

                <!-- Recent Payroll Activities -->
                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-history text-blue-600 mr-2"></i> Recent Payroll Activities
                    </h3>
                    <div class="space-y-3">
                        <?php foreach ($recent_activities as $activity): ?>
                            <div class="p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow">
                                <div class="flex justify-between items-start mb-2">
                                    <div>
                                        <p class="font-medium text-gray-800">
                                            <?= $activity['description'] ?>
                                        </p>
                                        <p class="text-xs text-gray-500">
                                            <?= date('M d, Y', strtotime($activity['activity_date'])) ?> |
                                            By:
                                            <?= $activity['performed_by'] ?>
                                        </p>
                                    </div>
                                    <span
                                        class="px-2 py-1 text-xs rounded-full <?= 'activity-' . strtolower($activity['activity_type']) ?>">
                                        <?= $activity['activity_type'] ?>
                                    </span>
                                </div>
                                <div class="flex justify-between text-xs text-gray-500">
                                    <span>
                                        <?= $activity['employee_code'] ? "Employee: {$activity['employee_code']}" : "System Activity" ?>
                                    </span>
                                    <span
                                        class="<?= $activity['amount'] ? ($activity['amount'] >= 0 ? 'text-green-600' : 'text-red-600') : 'text-gray-500' ?>">
                                        <?= $activity['amount'] ? formatCurrency($activity['amount']) : 'No Amount' ?>
                                    </span>
                                    <span>Ref:
                                        <?= $activity['reference_number'] ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Compliance & Export Options -->
            <div class="bg-white rounded-xl border border-gray-200 p-6">
                <h3 class="font-semibold text-gray-800 mb-4">Compliance Filing & Export Options</h3>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <button onclick="filePAYEReturn()"
                        class="p-4 bg-green-50 border border-green-100 rounded-lg hover:bg-green-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-paper-plane text-green-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">File PAYE Return</span>
                        <span class="text-xs text-gray-500">Submit to MRA</span>
                    </button>
                    <button onclick="remitPension()"
                        class="p-4 bg-blue-50 border border-blue-100 rounded-lg hover:bg-blue-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-university text-blue-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Remit Pension</span>
                        <span class="text-xs text-gray-500">Pension fund</span>
                    </button>
                    <button onclick="generateP60Forms()"
                        class="p-4 bg-purple-50 border border-purple-100 rounded-lg hover:bg-purple-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-file-certificate text-purple-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">P60 Forms</span>
                        <span class="text-xs text-gray-500">Tax certificates</span>
                    </button>
                    <button onclick="schedulePayroll()"
                        class="p-4 bg-yellow-50 border border-yellow-100 rounded-lg hover:bg-yellow-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-calendar-plus text-yellow-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Schedule Payroll</span>
                        <span class="text-xs text-gray-500">Auto-processing</span>
                    </button>
                </div>
            </div>
        </main>
    </div>

    <!-- Payroll Processing Wizard Modal -->
    <div id="payrollWizard" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-4xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Payroll Processing Wizard</h3>
                <button onclick="hidePayrollWizard()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-3 gap-6">
                    <div class="col-span-1">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 1: Select Payroll Type</h4>
                        <div class="space-y-2">
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectPayrollType('monthly')">
                                <p class="font-medium">Monthly Payroll</p>
                                <p class="text-xs text-gray-500">Regular monthly payroll</p>
                            </div>
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectPayrollType('advance')">
                                <p class="font-medium">Salary Advance</p>
                                <p class="text-xs text-gray-500">Partial salary payment</p>
                            </div>
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectPayrollType('bonus')">
                                <p class="font-medium">Bonus Payment</p>
                                <p class="text-xs text-gray-500">One-time bonus processing</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-span-2">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 2: Configure Payroll Run</h4>
                        <div id="payrollParams" class="space-y-4">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Payroll Period</label>
                                    <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                        <option>January 2024</option>
                                        <option>February 2024</option>
                                        <option>March 2024</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Payment Date</label>
                                    <input type="date" class="w-full border border-gray-300 rounded-lg px-3 py-2"
                                        value="<?= date('Y-m-25') ?>">
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Employee Filter</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>All Active Employees</option>
                                    <option>Specific Department Only</option>
                                    <option>Employees with Changes</option>
                                    <option>Manual Selection</option>
                                </select>
                            </div>
                            <div>
                                <label class="flex items-center">
                                    <input type="checkbox" class="mr-2 h-5 w-5 text-blue-600" checked>
                                    <span class="text-sm text-gray-700">Validate calculations before processing</span>
                                </label>
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <button onclick="hidePayrollWizard()"
                                class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                Cancel
                            </button>
                            <button onclick="runPayroll()"
                                class="px-6 py-2 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-lg hover:opacity-90">
                                Process Payroll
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

        // Payroll Wizard
        function showPayrollWizard() {
            document.getElementById('payrollWizard').classList.remove('hidden');
        }

        function hidePayrollWizard() {
            document.getElementById('payrollWizard').classList.add('hidden');
        }

        function selectPayrollType(payrollType) {
            const paramsDiv = document.getElementById('payrollParams');
            let html = '';

            switch (payrollType) {
                case 'monthly':
                    html = `
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">For Period</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>January 2024</option>
                                    <option>February 2024</option>
                                    <option>March 2024</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Estimated Net Pay</label>
                                <input type="text" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-gray-50" value="<?= formatCurrency($total_net_pay) ?>" readonly>
                            </div>
                        </div>
                        <div>
                            <label class="flex items-center">
                                <input type="checkbox" class="mr-2 h-5 w-5 text-blue-600" checked>
                                <span class="text-sm text-gray-700">Generate payslips after processing</span>
                            </label>
                        </div>
                    `;
                    break;
                case 'advance':
                    html = `
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Advance Percentage</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>25% of Basic Salary</option>
                                    <option>50% of Basic Salary</option>
                                    <option>Fixed Amount</option>
                                    <option>Custom Percentage</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Repayment Date</label>
                                <input type="date" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            </div>
                        </div>
                    `;
                    break;
            }

            paramsDiv.innerHTML = html;
        }

        function runPayroll() {
            alert('Payroll processing initiated. Calculations will be validated.');
            hidePayrollWizard();
        }

        // Quick Payroll Report Generator
        function generateQuickPayrollReport() {
            const reportType = document.getElementById('payrollReportType').value;
            const period = document.getElementById('payrollPeriod').value;
            const department = document.getElementById('department').value;
            const format = document.getElementById('outputFormat').value;

            if (!reportType) {
                alert('Please select a payroll report type');
                return;
            }

            const reportNames = {
                'payroll_summary': 'Payroll Summary',
                'payslip_register': 'Payslip Register',
                'employee_earnings': 'Employee Earnings',
                'payroll_deductions': 'Payroll Deductions',
                'statutory_reports': 'Statutory Reports'
            };

            alert(`Generating ${reportNames[reportType]} for ${period} (Department: ${department}) in ${format} format...`);
        }

        // Handle Payroll Action Buttons
        function handlePayrollAction(reportId, action) {
            const reportNames = {
                'payroll_summary': 'Payroll Summary',
                'payslip_register': 'Payslip Register',
                'employee_earnings': 'Employee Earnings',
                'payroll_deductions': 'Payroll Deductions',
                'statutory_reports': 'Statutory Reports',
                'leave_accruals': 'Leave Accruals',
                'employer_contributions': 'Employer Contributions',
                'payroll_journal_report': 'Payroll Journal Report'
            };

            switch (action) {
                case 'view':
                    window.location.href = `${reportId}.php`;
                    break;
                case 'export':
                    alert(`Exporting ${reportNames[reportId]}...`);
                    break;
                case 'reconcile':
                    alert(`Reconciling ${reportNames[reportId]} with GL...`);
                    break;
                case 'print':
                    alert(`Printing ${reportNames[reportId]}...`);
                    break;
                case 'email':
                    alert(`Emailing ${reportNames[reportId]}...`);
                    break;
                case 'analyze':
                    alert(`Analyzing ${reportNames[reportId]}...`);
                    break;
                case 'compare':
                    alert(`Comparing ${reportNames[reportId]}...`);
                    break;
                case 'remit':
                    alert(`Remitting ${reportNames[reportId]}...`);
                    break;
                case 'file':
                    alert(`Filing ${reportNames[reportId]}...`);
                    break;
                case 'validate':
                    alert(`Validating ${reportNames[reportId]}...`);
                    break;
                case 'accrue':
                    alert(`Accruing ${reportNames[reportId]}...`);
                    break;
                case 'budget':
                    alert(`Budgeting ${reportNames[reportId]}...`);
                    break;
                case 'post':
                    postPayrollToGL();
                    break;
            }
        }

        // Additional Payroll Tools
        function openPayrollTool(toolType) {
            alert(`Opening ${toolType.replace('_', ' ')}...`);
        }

        // Post Payroll to GL
        function postPayrollToGL() {
            alert('Posting payroll results to General Ledger...');
        }

        // Compliance Filing Functions
        function filePAYEReturn() {
            alert('Filing PAYE return with tax authorities...');
        }

        function remitPension() {
            alert('Remitting pension contributions to pension fund...');
        }

        function generateP60Forms() {
            alert('Generating P60 tax certificates for employees...');
        }

        function schedulePayroll() {
            alert('Opening payroll scheduling and automation settings...');
        }

        // Set default dates
        document.addEventListener('DOMContentLoaded', function () {
            // Set default payroll period to current month
            document.getElementById('payrollPeriod').value = 'current_month';

            // Payroll processing notification
            setTimeout(() => {
                const today = new Date();
                const dayOfMonth = today.getDate();

                if (dayOfMonth >= 20 && dayOfMonth <= 23) { // Payroll processing period
                    showPayrollNotification();
                }
            }, 3000);
        });

        // Search functionality
        document.querySelector('input[type="text"]').addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                const searchTerm = this.value.trim();
                if (searchTerm) {
                    alert(`Searching payroll reports for: ${searchTerm}`);
                    // In real app, filter the payroll report boxes
                }
            }
        });

        // Payroll Notification
        function showPayrollNotification() {
            const notification = document.createElement('div');
            notification.className = 'fixed bottom-4 right-4 bg-blue-500 text-white px-4 py-2 rounded-lg shadow-lg flex items-center animate-pulse';
            notification.innerHTML = `
                <i class="fas fa-calendar-alt mr-2"></i>
                <span>Payroll Processing Due: January 25, 2024 (Net Pay: <?= formatCurrency($total_net_pay) ?>)</span>
            `;
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.remove();
            }, 8000);
        }
    </script>
</body>

</html>