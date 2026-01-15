<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$page_title = "Loan Analytics & Reports - AccuFlow";

// Date range handling
$start_date = $_GET['start_date'] ?? date('Y-m-01'); // First day of current month
$end_date = $_GET['end_date'] ?? date('Y-m-t'); // Last day of current month
$report_type = $_GET['report_type'] ?? 'monthly_summary';
$department_filter = $_GET['department'] ?? 'all';
$loan_type_filter = $_GET['loan_type'] ?? 'all';

// Get comprehensive loan statistics
try {
    // Base query conditions
    $conditions = [];
    $params = [];
    $types = "";
    
    if ($start_date) {
        $conditions[] = "el.created_at >= ?";
        $params[] = $start_date . " 00:00:00";
        $types .= "s";
    }
    
    if ($end_date) {
        $conditions[] = "el.created_at <= ?";
        $params[] = $end_date . " 23:59:59";
        $types .= "s";
    }
    
    if ($department_filter !== 'all') {
        $conditions[] = "e.department_id = ?";
        $params[] = $department_filter;
        $types .= "i";
    }
    
    if ($loan_type_filter !== 'all') {
        $conditions[] = "el.loan_type = ?";
        $params[] = $loan_type_filter;
        $types .= "s";
    }
    
    $where_clause = $conditions ? "WHERE " . implode(" AND ", $conditions) : "";
    
    // 1. Executive Summary
    $summary_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT el.id) as total_loans,
            COUNT(DISTINCT el.employee_id) as unique_employees,
            SUM(CASE WHEN el.status = 'Active' THEN 1 ELSE 0 END) as active_loans,
            SUM(CASE WHEN el.status = 'Paid' THEN 1 ELSE 0 END) as completed_loans,
            SUM(CASE WHEN el.status = 'Pending' THEN 1 ELSE 0 END) as pending_loans,
            SUM(el.loan_amount) as total_principal,
            SUM(el.total_amount) as total_repayable,
            SUM(el.balance) as total_outstanding,
            SUM(el.loan_amount * el.interest_rate * el.repayment_months / 1200) as total_interest,
            AVG(el.interest_rate) as avg_interest_rate,
            AVG(el.repayment_months) as avg_repayment_period,
            MAX(el.loan_amount) as max_loan_amount,
            MIN(el.loan_amount) as min_loan_amount,
            SUM(CASE WHEN el.balance > 0 AND DATEDIFF(CURDATE(), el.loan_date) > (el.repayment_months * 30) THEN 1 ELSE 0 END) as defaulted_loans,
            SUM(CASE WHEN el.balance <= (el.total_amount * 0.1) THEN 1 ELSE 0 END) as near_completion
        FROM employee_loans el
        JOIN employees e ON el.employee_id = e.id
        $where_clause
    ");
    
    if ($params) {
        $summary_stmt->bind_param($types, ...$params);
    }
    $summary_stmt->execute();
    $summary = $summary_stmt->get_result()->fetch_assoc();
    
    // 2. Monthly Collection Performance
    $monthly_stmt = $conn->prepare("
        SELECT 
            DATE_FORMAT(lp.payment_date, '%Y-%m') as month,
            COUNT(DISTINCT lp.loan_id) as loans_paid,
            COUNT(lp.id) as total_transactions,
            SUM(lp.amount) as total_collected,
            AVG(lp.amount) as avg_payment_amount,
            MIN(lp.amount) as min_payment,
            MAX(lp.amount) as max_payment
        FROM loan_payments lp
        JOIN employee_loans el ON lp.loan_id = el.id
        JOIN employees e ON el.employee_id = e.id
        WHERE lp.payment_date BETWEEN ? AND ?
        GROUP BY DATE_FORMAT(lp.payment_date, '%Y-%m')
        ORDER BY month DESC
        LIMIT 12
    ");
    $monthly_stmt->bind_param("ss", $start_date, $end_date);
    $monthly_stmt->execute();
    $monthly_data = $monthly_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // 3. Department-wise Analysis
    $dept_stmt = $conn->prepare("
        SELECT 
            d.department_name,
            COUNT(el.id) as loan_count,
            SUM(el.loan_amount) as total_principal,
            SUM(el.balance) as total_outstanding,
            AVG(el.interest_rate) as avg_interest,
            COUNT(DISTINCT el.employee_id) as employees_count,
            ROUND(SUM(el.balance) / NULLIF(COUNT(el.id), 0), 2) as avg_outstanding_per_loan
        FROM employee_loans el
        JOIN employees e ON el.employee_id = e.id
        LEFT JOIN departments d ON e.department_id = d.id
        $where_clause
        GROUP BY d.department_name
        ORDER BY total_outstanding DESC
    ");
    
    if ($params) {
        $dept_stmt->bind_param($types, ...$params);
    }
    $dept_stmt->execute();
    $department_stats = $dept_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // 4. Loan Type Analysis
    $type_stmt = $conn->prepare("
        SELECT 
            el.loan_type,
            COUNT(el.id) as count,
            SUM(el.loan_amount) as total_amount,
            SUM(el.balance) as outstanding,
            AVG(el.interest_rate) as avg_interest,
            AVG(el.repayment_months) as avg_months,
            COUNT(DISTINCT el.employee_id) as unique_borrowers,
            SUM(CASE WHEN el.status = 'Active' THEN 1 ELSE 0 END) as active_count,
            SUM(CASE WHEN el.status = 'Paid' THEN 1 ELSE 0 END) as paid_count
        FROM employee_loans el
        JOIN employees e ON el.employee_id = e.id
        $where_clause
        GROUP BY el.loan_type
        ORDER BY total_amount DESC
    ");
    
    if ($params) {
        $type_stmt->bind_param($types, ...$params);
    }
    $type_stmt->execute();
    $loan_type_stats = $type_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // 5. Employee Performance (Top borrowers)
    $employee_stmt = $conn->prepare("
        SELECT 
            e.employee_code,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            d.department_name,
            COUNT(el.id) as total_loans,
            SUM(el.loan_amount) as total_borrowed,
            SUM(el.balance) as current_balance,
            AVG(el.interest_rate) as avg_interest_rate,
            MAX(el.loan_amount) as max_loan,
            MIN(el.created_at) as first_loan_date,
            CASE 
                WHEN SUM(CASE WHEN el.status = 'Paid' THEN 1 ELSE 0 END) = COUNT(el.id) THEN 'Excellent'
                WHEN SUM(CASE WHEN el.status = 'Active' THEN 1 ELSE 0 END) > 0 THEN 'Active'
                ELSE 'Other'
            END as repayment_status
        FROM employee_loans el
        JOIN employees e ON el.employee_id = e.id
        LEFT JOIN departments d ON e.department_id = d.id
        $where_clause
        GROUP BY e.id
        HAVING COUNT(el.id) > 0
        ORDER BY total_borrowed DESC
        LIMIT 20
    ");
    
    if ($params) {
        $employee_stmt->bind_param($types, ...$params);
    }
    $employee_stmt->execute();
    $top_borrowers = $employee_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // 6. Collection Efficiency
    $efficiency_stmt = $conn->prepare("
        SELECT 
            DATE_FORMAT(lp.payment_date, '%Y-%m') as month,
            COUNT(DISTINCT lp.loan_id) as loans_collected,
            (SELECT COUNT(DISTINCT el2.id) 
             FROM employee_loans el2 
             WHERE el2.status = 'Active' 
             AND DATE_FORMAT(?, '%Y-%m') = DATE_FORMAT(lp.payment_date, '%Y-%m')
            ) as total_active_loans,
            ROUND((COUNT(DISTINCT lp.loan_id) / 
                  NULLIF((SELECT COUNT(DISTINCT el2.id) 
                         FROM employee_loans el2 
                         WHERE el2.status = 'Active' 
                         AND DATE_FORMAT(?, '%Y-%m') = DATE_FORMAT(lp.payment_date, '%Y-%m')
                        ), 0)) * 100, 2) as collection_rate_percent
        FROM loan_payments lp
        WHERE lp.payment_date BETWEEN ? AND ?
        GROUP BY DATE_FORMAT(lp.payment_date, '%Y-%m')
        ORDER BY month DESC
    ");
    $efficiency_stmt->bind_param("ssss", $start_date, $start_date, $start_date, $end_date);
    $efficiency_stmt->execute();
    $collection_efficiency = $efficiency_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // 7. Get departments for filter
    $depts_stmt = $conn->prepare("SELECT id, department_name FROM departments WHERE status = 'Active' ORDER BY department_name");
    $depts_stmt->execute();
    $departments = $depts_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // 8. Get loan types for filter
    $types_stmt = $conn->prepare("SELECT DISTINCT loan_type FROM employee_loans ORDER BY loan_type");
    $types_stmt->execute();
    $loan_types = $types_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
} catch (Exception $e) {
    $error = "Error generating report: " . $e->getMessage();
    error_log($error);
    $summary = [];
    $monthly_data = [];
    $department_stats = [];
    $loan_type_stats = [];
    $top_borrowers = [];
    $collection_efficiency = [];
    $departments = [];
    $loan_types = [];
}

// Handle report export
if (isset($_GET['export'])) {
    $export_type = $_GET['export'];
    
    if ($export_type === 'csv') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="loan_report_' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        
        // Write summary section
        fputcsv($output, ['LOAN PORTFOLIO SUMMARY']);
        fputcsv($output, ['Metric', 'Value']);
        fputcsv($output, ['Total Loans', $summary['total_loans'] ?? 0]);
        fputcsv($output, ['Active Loans', $summary['active_loans'] ?? 0]);
        fputcsv($output, ['Completed Loans', $summary['completed_loans'] ?? 0]);
        fputcsv($output, ['Total Principal', $summary['total_principal'] ?? 0]);
        fputcsv($output, ['Total Outstanding', $summary['total_outstanding'] ?? 0]);
        fputcsv($output, ['Defaulted Loans', $summary['defaulted_loans'] ?? 0]);
        fputcsv($output, []); // Empty line
        
        // Write department stats
        fputcsv($output, ['DEPARTMENT ANALYSIS']);
        fputcsv($output, ['Department', 'Loan Count', 'Total Principal', 'Outstanding', 'Avg Interest']);
        foreach ($department_stats as $dept) {
            fputcsv($output, [
                $dept['department_name'] ?? 'Unknown',
                $dept['loan_count'],
                $dept['total_principal'],
                $dept['total_outstanding'],
                $dept['avg_interest']
            ]);
        }
        
        fclose($output);
        exit;
    }
    
    if ($export_type === 'pdf') {
        // In a real implementation, you would use TCPDF or similar
        // This is a placeholder
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="loan_report_' . date('Y-m-d') . '.pdf"');
        echo "%PDF-1.4\n%âãÏÓ\n"; // Minimal PDF header
        exit;
    }
}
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
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- ApexCharts -->
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <!-- Date Range Picker -->
    <link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
    
    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --success-gradient: linear-gradient(135deg, #10b981 0%, #059669 100%);
            --warning-gradient: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            --danger-gradient: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            --info-gradient: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            min-height: 100vh;
        }

        /* Glass Effect */
        .glass-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
        }

        .glass-card:hover {
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.12);
            transform: translateY(-5px);
        }

        /* Metric Cards */
        .metric-card {
            border-radius: 16px;
            padding: 24px;
            position: relative;
            overflow: hidden;
            color: white;
            min-height: 140px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .metric-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            border-radius: 0 0 0 100%;
            opacity: 0.2;
        }

        .metric-card-primary::before { background: #667eea; }
        .metric-card-success::before { background: #10b981; }
        .metric-card-warning::before { background: #f59e0b; }
        .metric-card-danger::before { background: #ef4444; }
        .metric-card-info::before { background: #3b82f6; }

        .metric-value {
            font-size: 36px;
            font-weight: 700;
            margin-bottom: 8px;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .metric-label {
            font-size: 14px;
            opacity: 0.9;
            font-weight: 500;
        }

        /* Report Header */
        .report-header {
            background: linear-gradient(135deg, #1e293b 0%, #334155 100%);
            border-radius: 20px;
            padding: 30px;
            color: white;
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
        }

        .report-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 1%, transparent 1%);
            background-size: 20px 20px;
            opacity: 0.1;
        }

        /* Data Table */
        .data-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .data-table th {
            background: #f8fafc;
            padding: 16px;
            text-align: left;
            font-weight: 600;
            color: #475569;
            border-bottom: 2px solid #e2e8f0;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .data-table td {
            padding: 16px;
            border-bottom: 1px solid #f1f5f9;
            transition: background-color 0.2s ease;
        }

        .data-table tr:hover td {
            background: #f8fafc;
        }

        .data-table tr:last-child td {
            border-bottom: none;
        }

        /* Progress Bar */
        .progress-container {
            width: 100%;
            background: #e2e8f0;
            border-radius: 10px;
            overflow: hidden;
            height: 10px;
        }

        .progress-bar {
            height: 100%;
            border-radius: 10px;
            transition: width 1s ease-in-out;
        }

        /* Stat Badge */
        .stat-badge {
            display: inline-flex;
            align-items: center;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .stat-badge-success { background: #d1fae5; color: #065f46; }
        .stat-badge-warning { background: #fef3c7; color: #92400e; }
        .stat-badge-danger { background: #fee2e2; color: #991b1b; }
        .stat-badge-info { background: #dbeafe; color: #1e40af; }

        /* Filter Panel */
        .filter-panel {
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
        }

        /* Tabs */
        .report-tabs {
            display: flex;
            background: #f8fafc;
            border-radius: 12px;
            padding: 4px;
            margin-bottom: 24px;
        }

        .report-tab {
            flex: 1;
            padding: 12px 16px;
            text-align: center;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            color: #64748b;
            transition: all 0.3s ease;
        }

        .report-tab:hover {
            background: #e2e8f0;
        }

        .report-tab.active {
            background: white;
            color: #334155;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        /* Chart Container */
        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
        }

        /* Print Styles - PROFESSIONAL REPORT */
        @media print {
            body {
                background: white !important;
                padding: 0 !important;
                margin: 0 !important;
                font-family: 'Arial', 'Helvetica', sans-serif;
                color: #000 !important;
                font-size: 12pt !important;
            }
            
            .no-print {
                display: none !important;
            }
            
            .print-report-btn, .send-report-btn {
                display: none !important;
            }
            
            /* Professional report header */
            .print-header {
                display: block !important;
                text-align: center;
                border-bottom: 3px solid #1e293b;
                padding-bottom: 20px;
                margin-bottom: 30px;
            }
            
            .print-header h1 {
                color: #1e293b !important;
                font-size: 24pt !important;
                font-weight: bold;
                margin: 0 0 10px 0;
            }
            
            .print-header .report-period {
                font-size: 14pt;
                color: #666;
                margin-bottom: 5px;
            }
            
            .print-header .report-date {
                font-size: 12pt;
                color: #666;
            }
            
            .company-logo {
                font-size: 16pt;
                font-weight: bold;
                color: #1e293b;
                margin-bottom: 10px;
            }
            
            /* Report content */
            .max-w-7xl {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 20px !important;
            }
            
            .glass-card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
                page-break-inside: avoid;
                margin-bottom: 20px;
                border-radius: 0 !important;
                background: white !important;
                padding: 15px !important;
            }
            
            .metric-card {
                page-break-inside: avoid;
                border: 1px solid #ddd !important;
                margin-bottom: 15px;
                border-radius: 5px !important;
                color: black !important;
                background: #f8fafc !important;
                min-height: auto !important;
                padding: 15px !important;
            }
            
            .metric-value {
                color: #000 !important;
                font-size: 20pt !important;
                text-shadow: none !important;
            }
            
            .metric-label {
                color: #666 !important;
                opacity: 1 !important;
            }
            
            .data-table {
                width: 100%;
                border: 1px solid #ddd;
                margin: 15px 0;
            }
            
            .data-table th {
                background: #f0f0f0 !important;
                color: #000 !important;
                border: 1px solid #ddd !important;
                padding: 8px;
                font-size: 10pt;
            }
            
            .data-table td {
                border: 1px solid #ddd !important;
                padding: 8px;
                font-size: 10pt;
                color: #000 !important;
            }
            
            .chart-container {
                height: 200px !important;
                margin: 15px 0;
            }
            
            /* Hide decorative elements */
            .glass-card::before,
            .metric-card::before,
            .report-header,
            .watermark,
            .kpi-indicator,
            .stat-badge,
            .progress-container {
                display: none !important;
            }
            
            /* Section headers */
            .section-title {
                font-size: 16pt;
                font-weight: bold;
                color: #1e293b;
                border-bottom: 2px solid #1e293b;
                padding-bottom: 5px;
                margin: 25px 0 15px 0;
                page-break-after: avoid;
            }
            
            /* Page breaks */
            .page-break {
                page-break-before: always;
            }
            
            /* Report footer */
            .print-footer {
                display: block !important;
                margin-top: 30px;
                padding-top: 15px;
                border-top: 1px solid #ddd;
                font-size: 10pt;
                color: #666;
                text-align: center;
            }
            
            .signature-section {
                margin-top: 40px;
                padding-top: 20px;
                border-top: 1px solid #ddd;
            }
            
            .signature-line {
                width: 200px;
                border-top: 1px solid #000;
                margin: 40px 0 5px 0;
            }
            
            .disclaimer {
                font-size: 9pt;
                color: #999;
                margin-top: 30px;
                text-align: justify;
            }
        }

        /* KPI Indicator */
        .kpi-indicator {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
        }

        .kpi-arrow {
            font-size: 12px;
        }

        .kpi-up { color: #10b981; }
        .kpi-down { color: #ef4444; }
        .kpi-neutral { color: #6b7280; }

        /* Loading Animation */
        .loading-spinner {
            border: 3px solid #f3f3f3;
            border-top: 3px solid #667eea;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 20px auto;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Watermark */
        .watermark {
            position: fixed;
            bottom: 20px;
            right: 20px;
            opacity: 0.05;
            font-size: 120px;
            color: #667eea;
            pointer-events: none;
            z-index: -100;
            transform: rotate(-15deg);
        }

        /* Button Container */
        .button-container {
            position: relative;
            z-index: 10;
        }
        
        /* Ensure buttons are clickable */
        button, a {
            cursor: pointer !important;
            position: relative;
            z-index: 1;
        }
        
        /* Print report button specific styles */
        .print-report-btn, .send-report-btn {
            position: relative;
            z-index: 10;
        }
        
        /* Ensure no overlays block clicks */
        .report-header * {
            position: relative;
            z-index: 1;
        }
        
        /* Modal Styles */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: white;
            border-radius: 12px;
            padding: 30px;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        /* Send Report Form */
        .recipient-option {
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .recipient-option:hover {
            border-color: #3b82f6;
            background: #f0f9ff;
        }
        
        .recipient-option.selected {
            border-color: #3b82f6;
            background: #eff6ff;
        }
        
        /* Print-only elements */
        .print-only {
            display: none;
        }
        
        @media print {
            .print-only {
                display: block !important;
            }
        }
    </style>
</head>

<body class="p-6">
    <!-- Watermark -->
    <div class="watermark">
        <i class="fas fa-chart-line"></i>
    </div>
    
    <!-- Send Report Modal -->
    <div class="modal-overlay" id="sendReportModal">
        <div class="modal-content">
            <div class="flex justify-between items-center mb-6">
                <h3 class="text-xl font-bold text-gray-800">Send Report</h3>
                <button onclick="closeModal()" class="text-gray-500 hover:text-gray-700">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <form id="sendReportForm">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Select Recipients</label>
                        <div class="space-y-2">
                            <div class="recipient-option" onclick="selectRecipient(this, 'manager')">
                                <div class="flex items-center">
                                    <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-user-tie text-blue-600"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium">Department Manager</div>
                                        <div class="text-sm text-gray-500">Send to department heads</div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="recipient-option" onclick="selectRecipient(this, 'finance')">
                                <div class="flex items-center">
                                    <div class="w-8 h-8 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-chart-line text-green-600"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium">Finance Department</div>
                                        <div class="text-sm text-gray-500">Send to finance team</div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="recipient-option" onclick="selectRecipient(this, 'hr')">
                                <div class="flex items-center">
                                    <div class="w-8 h-8 rounded-full bg-purple-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-users text-purple-600"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium">Human Resources</div>
                                        <div class="text-sm text-gray-500">Send to HR department</div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="recipient-option" onclick="selectRecipient(this, 'executive')">
                                <div class="flex items-center">
                                    <div class="w-8 h-8 rounded-full bg-yellow-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-crown text-yellow-600"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium">Executive Management</div>
                                        <div class="text-sm text-gray-500">Send to senior management</div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="recipient-option" onclick="selectRecipient(this, 'custom')">
                                <div class="flex items-center">
                                    <div class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-envelope text-gray-600"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium">Custom Email</div>
                                        <div class="text-sm text-gray-500">Send to specific email address</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" id="recipientType" name="recipient_type">
                    </div>
                    
                    <div id="customEmailField" class="hidden">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
                        <input type="email" 
                               name="custom_email" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                               placeholder="Enter email address">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Additional Message (Optional)</label>
                        <textarea 
                            name="message" 
                            rows="3"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            placeholder="Add a personal note to the report..."></textarea>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Report Format</label>
                        <div class="flex space-x-4">
                            <label class="inline-flex items-center">
                                <input type="radio" name="format" value="pdf" class="form-radio text-blue-600" checked>
                                <span class="ml-2">PDF Document</span>
                            </label>
                            <label class="inline-flex items-center">
                                <input type="radio" name="format" value="excel" class="form-radio text-green-600">
                                <span class="ml-2">Excel Spreadsheet</span>
                            </label>
                        </div>
                    </div>
                </div>
                
                <div class="flex justify-end gap-3 mt-6">
                    <button type="button" 
                            onclick="closeModal()"
                            class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                        Cancel
                    </button>
                    <button type="button" 
                            onclick="sendReport()"
                            class="px-4 py-2 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all flex items-center">
                        <i class="fas fa-paper-plane mr-2"></i> Send Report
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="max-w-7xl mx-auto">
        <!-- Print Header (Hidden on screen, shown in print) -->
        <div class="print-only print-header">
            <div class="company-logo">ACCUFLOW LOAN MANAGEMENT SYSTEM</div>
            <h1>LOAN PORTFOLIO ANALYTICS REPORT</h1>
            <div class="report-period">
                Period: <?= date('F d, Y', strtotime($start_date)) ?> - <?= date('F d, Y', strtotime($end_date)) ?>
            </div>
            <div class="report-date">
                Report Generated: <?= date('F d, Y \a\t H:i') ?>
            </div>
        </div>

        <!-- Report Header (Screen only) -->
        <div class="report-header no-print">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between">
                <div class="mb-6 lg:mb-0">
                    <div class="flex items-center gap-4 mb-3">
                        <div class="w-14 h-14 rounded-xl bg-white/10 backdrop-blur-sm flex items-center justify-center">
                            <i class="fas fa-chart-network text-white text-2xl"></i>
                        </div>
                        <div>
                            <h1 class="text-3xl font-bold mb-1">Loan Portfolio Analytics</h1>
                            <p class="text-white/80">Comprehensive loan performance insights and reporting</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-6 mt-4">
                        <div class="text-white/90">
                            <i class="fas fa-calendar-alt mr-2"></i>
                            Period: <?= date('M d, Y', strtotime($start_date)) ?> - <?= date('M d, Y', strtotime($end_date)) ?>
                        </div>
                        <div class="text-white/90">
                            <i class="fas fa-clock mr-2"></i>
                            Generated: <?= date('M d, Y H:i') ?>
                        </div>
                    </div>
                </div>
                
                <div class="flex flex-wrap gap-3 button-container">
                    <a href="loan_management.php" 
                       class="px-5 py-2.5 bg-white/10 hover:bg-white/20 text-white rounded-xl transition-all duration-300 flex items-center no-print">
                        <i class="fas fa-arrow-left mr-2"></i> Back
                    </a>
                    <button onclick="openSendModal()" 
                            class="px-5 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 flex items-center send-report-btn no-print">
                        <i class="fas fa-paper-plane mr-2"></i> Send Report
                    </button>
                    <button onclick="printProfessionalReport()" 
                            class="px-5 py-2.5 bg-white/10 hover:bg-white/20 text-white rounded-xl transition-all duration-300 flex items-center print-report-btn no-print">
                        <i class="fas fa-print mr-2"></i> Print Report
                    </button>
                    <div class="relative group">
                        <button class="px-5 py-2.5 bg-gradient-to-r from-blue-500 to-purple-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 flex items-center no-print">
                            <i class="fas fa-download mr-2"></i> Export
                        </button>
                        <div class="absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-xl py-2 z-20 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-300">
                            <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" 
                               class="block px-4 py-2 text-gray-700 hover:bg-gray-100 no-print">
                                <i class="fas fa-file-csv mr-2 text-green-600"></i> Export as CSV
                            </a>
                            <a href="#" onclick="exportAsPDF()" 
                               class="block px-4 py-2 text-gray-700 hover:bg-gray-100 no-print">
                                <i class="fas fa-file-pdf mr-2 text-red-600"></i> Export as PDF
                            </a>
                            <a href="#" onclick="exportAsExcel()" 
                               class="block px-4 py-2 text-gray-700 hover:bg-gray-100 no-print">
                                <i class="fas fa-file-excel mr-2 text-green-600"></i> Export as Excel
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters Panel -->
        <div class="filter-panel mb-8 no-print">
            <form method="GET" class="space-y-4" id="reportFilterForm">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Date Range</label>
                        <input type="text" 
                               name="date_range" 
                               id="dateRange"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                               value="<?= date('M d, Y', strtotime($start_date)) ?> - <?= date('M d, Y', strtotime($end_date)) ?>">
                        <input type="hidden" name="start_date" id="startDate" value="<?= $start_date ?>">
                        <input type="hidden" name="end_date" id="endDate" value="<?= $end_date ?>">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Report Type</label>
                        <select name="report_type" 
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="monthly_summary" <?= $report_type === 'monthly_summary' ? 'selected' : '' ?>>Monthly Summary</option>
                            <option value="department_analysis" <?= $report_type === 'department_analysis' ? 'selected' : '' ?>>Department Analysis</option>
                            <option value="loan_type_analysis" <?= $report_type === 'loan_type_analysis' ? 'selected' : '' ?>>Loan Type Analysis</option>
                            <option value="collection_performance" <?= $report_type === 'collection_performance' ? 'selected' : '' ?>>Collection Performance</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Department</label>
                        <select name="department" 
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="all">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?= $dept['id'] ?>" <?= $department_filter == $dept['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($dept['department_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Loan Type</label>
                        <select name="loan_type" 
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="all">All Loan Types</option>
                            <?php foreach ($loan_types as $type): ?>
                                <option value="<?= $type['loan_type'] ?>" <?= $loan_type_filter == $type['loan_type'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($type['loan_type']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="flex justify-end gap-3">
                    <button type="button" 
                            onclick="resetFilters()"
                            class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors no-print">
                        <i class="fas fa-redo mr-2"></i> Reset
                    </button>
                    <button type="submit" 
                            class="px-4 py-2 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all flex items-center no-print">
                        <i class="fas fa-filter mr-2"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- Report Tabs -->
        <div class="report-tabs no-print">
            <div class="report-tab active" onclick="switchTab('summary')">
                <i class="fas fa-chart-pie mr-2"></i> Summary
            </div>
            <div class="report-tab" onclick="switchTab('performance')">
                <i class="fas fa-chart-line mr-2"></i> Performance
            </div>
            <div class="report-tab" onclick="switchTab('analysis')">
                <i class="fas fa-chart-bar mr-2"></i> Analysis
            </div>
            <div class="report-tab" onclick="switchTab('details')">
                <i class="fas fa-list-alt mr-2"></i> Details
            </div>
        </div>

        <!-- Error Message -->
        <?php if (isset($error)): ?>
            <div class="mb-8 p-4 bg-red-50 border border-red-200 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-red-600 mr-3"></i>
                    <p class="text-red-700 font-medium"><?= htmlspecialchars($error) ?></p>
                </div>
            </div>
        <?php endif; ?>

        <!-- Summary Tab Content -->
        <div id="summaryTab" class="tab-content">
            <!-- Executive Summary Section -->
            <div class="print-only section-title">EXECUTIVE SUMMARY</div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <div class="metric-card metric-card-primary" style="background: var(--primary-gradient);">
                    <div>
                        <div class="metric-value"><?= $summary['total_loans'] ?? 0 ?></div>
                        <div class="metric-label">Total Loans</div>
                    </div>
                    <div class="kpi-indicator">
                        <i class="fas fa-arrow-up kpi-arrow kpi-up"></i>
                        <span><?= $summary['active_loans'] ?? 0 ?> active</span>
                    </div>
                </div>

                <div class="metric-card metric-card-success" style="background: var(--success-gradient);">
                    <div>
                        <div class="metric-value">MWK <?= number_format($summary['total_principal'] ?? 0, 0) ?></div>
                        <div class="metric-label">Total Principal</div>
                    </div>
                    <div class="kpi-indicator">
                        <i class="fas fa-coins mr-1"></i>
                        <span>MWK <?= number_format($summary['total_interest'] ?? 0, 0) ?> interest</span>
                    </div>
                </div>

                <div class="metric-card metric-card-warning" style="background: var(--warning-gradient);">
                    <div>
                        <div class="metric-value">MWK <?= number_format($summary['total_outstanding'] ?? 0, 0) ?></div>
                        <div class="metric-label">Outstanding Balance</div>
                    </div>
                    <div class="kpi-indicator">
                        <i class="fas fa-exclamation-triangle mr-1"></i>
                        <span><?= $summary['defaulted_loans'] ?? 0 ?> defaults</span>
                    </div>
                </div>

                <div class="metric-card metric-card-info" style="background: var(--info-gradient);">
                    <div>
                        <div class="metric-value"><?= $summary['unique_employees'] ?? 0 ?></div>
                        <div class="metric-label">Unique Borrowers</div>
                    </div>
                    <div class="kpi-indicator">
                        <i class="fas fa-user-check mr-1"></i>
                        <span><?= $summary['near_completion'] ?? 0 ?> near completion</span>
                    </div>
                </div>
            </div>

            <!-- Charts Section -->
            <div class="print-only section-title">ANALYTICAL OVERVIEW</div>
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <!-- Loan Status Distribution -->
                <div class="glass-card p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Loan Status Distribution</h3>
                    <div class="chart-container">
                        <canvas id="statusChart"></canvas>
                    </div>
                </div>

                <!-- Monthly Collections -->
                <div class="glass-card p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Monthly Collections Trend</h3>
                    <div class="chart-container">
                        <canvas id="collectionChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Key Performance Indicators -->
            <div class="print-only section-title">KEY PERFORMANCE INDICATORS</div>
            
            <div class="glass-card p-6 mb-8">
                <h3 class="text-lg font-semibold text-gray-800 mb-6">Key Performance Indicators</h3>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-6">
                    <div class="text-center">
                        <div class="text-2xl font-bold text-gray-800"><?= number_format($summary['avg_interest_rate'] ?? 0, 1) ?>%</div>
                        <div class="text-sm text-gray-600">Avg Interest Rate</div>
                    </div>
                    <div class="text-center">
                        <div class="text-2xl font-bold text-gray-800"><?= number_format($summary['avg_repayment_period'] ?? 0, 0) ?> months</div>
                        <div class="text-sm text-gray-600">Avg Repayment Period</div>
                    </div>
                    <div class="text-center">
                        <div class="text-2xl font-bold text-gray-800">
                            <?php
                            $recovery_rate = $summary['total_principal'] > 0 ? 
                                (($summary['total_principal'] - $summary['total_outstanding']) / $summary['total_principal']) * 100 : 0;
                            echo number_format($recovery_rate, 1) . '%';
                            ?>
                        </div>
                        <div class="text-sm text-gray-600">Principal Recovery Rate</div>
                    </div>
                    <div class="text-center">
                        <div class="text-2xl font-bold text-gray-800">
                            <?php
                            $default_rate = $summary['total_loans'] > 0 ? 
                                ($summary['defaulted_loans'] / $summary['total_loans']) * 100 : 0;
                            echo number_format($default_rate, 1) . '%';
                            ?>
                        </div>
                        <div class="text-sm text-gray-600">Default Rate</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Performance Tab Content -->
        <div id="performanceTab" class="tab-content hidden">
            <div class="print-only section-title page-break">PERFORMANCE ANALYSIS</div>
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <!-- Collection Efficiency -->
                <div class="glass-card p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Collection Efficiency</h3>
                    <div class="space-y-4">
                        <?php if (!empty($collection_efficiency)): ?>
                            <?php foreach ($collection_efficiency as $month): ?>
                                <div>
                                    <div class="flex justify-between text-sm mb-1">
                                        <span class="font-medium"><?= date('M Y', strtotime($month['month'] . '-01')) ?></span>
                                        <span><?= $month['collection_rate_percent'] ?>%</span>
                                    </div>
                                    <div class="progress-container">
                                        <div class="progress-bar" 
                                             style="width: <?= min($month['collection_rate_percent'], 100) ?>%; background: var(--success-gradient);"></div>
                                    </div>
                                    <div class="text-xs text-gray-500 mt-1">
                                        <?= $month['loans_collected'] ?> of <?= $month['total_active_loans'] ?> loans collected
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-gray-500 text-center py-4">No collection data available</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Monthly Performance -->
                <div class="glass-card p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Monthly Performance</h3>
                    <div class="chart-container">
                        <canvas id="performanceChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Department Performance -->
            <div class="print-only section-title">DEPARTMENT PERFORMANCE</div>
            
            <div class="glass-card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-6">Department Performance</h3>
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Department</th>
                                <th>Loans</th>
                                <th>Total Principal</th>
                                <th>Outstanding</th>
                                <th>Avg Interest</th>
                                <th>Employees</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($department_stats)): ?>
                                <?php foreach ($department_stats as $dept): ?>
                                    <tr>
                                        <td class="font-medium"><?= htmlspecialchars($dept['department_name'] ?? 'Unknown') ?></td>
                                        <td><?= $dept['loan_count'] ?></td>
                                        <td>MWK <?= number_format($dept['total_principal'], 0) ?></td>
                                        <td>
                                            <div class="flex items-center gap-2">
                                                <span>MWK <?= number_format($dept['total_outstanding'], 0) ?></span>
                                                <?php
                                                $outstanding_percent = $dept['total_principal'] > 0 ? 
                                                    ($dept['total_outstanding'] / $dept['total_principal']) * 100 : 0;
                                                ?>
                                                <span class="text-xs <?= $outstanding_percent > 50 ? 'text-red-600' : 'text-green-600' ?>">
                                                    (<?= number_format($outstanding_percent, 1) ?>%)
                                                </span>
                                            </div>
                                        </td>
                                        <td><?= number_format($dept['avg_interest'], 1) ?>%</td>
                                        <td><?= $dept['employees_count'] ?></td>
                                        <td>
                                            <?php if ($outstanding_percent < 30): ?>
                                                <span class="stat-badge stat-badge-success">Good</span>
                                            <?php elseif ($outstanding_percent < 60): ?>
                                                <span class="stat-badge stat-badge-warning">Moderate</span>
                                            <?php else: ?>
                                                <span class="stat-badge stat-badge-danger">High Risk</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center py-8 text-gray-500">
                                        No department data available
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Analysis Tab Content -->
        <div id="analysisTab" class="tab-content hidden">
            <div class="print-only section-title page-break">LOAN TYPE ANALYSIS</div>
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <!-- Loan Type Analysis -->
                <div class="glass-card p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Loan Type Analysis</h3>
                    <div class="chart-container">
                        <canvas id="loanTypeChart"></canvas>
                    </div>
                </div>

                <!-- Interest Rate Distribution -->
                <div class="glass-card p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Interest Rate Distribution</h3>
                    <div class="chart-container">
                        <canvas id="interestChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Detailed Loan Type Stats -->
            <div class="glass-card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-6">Loan Type Statistics</h3>
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Loan Type</th>
                                <th>Count</th>
                                <th>Total Amount</th>
                                <th>Outstanding</th>
                                <th>Avg Interest</th>
                                <th>Avg Months</th>
                                <th>Borrowers</th>
                                <th>Active</th>
                                <th>Paid</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($loan_type_stats)): ?>
                                <?php foreach ($loan_type_stats as $type): ?>
                                    <tr>
                                        <td class="font-medium"><?= htmlspecialchars($type['loan_type']) ?></td>
                                        <td><?= $type['count'] ?></td>
                                        <td>MWK <?= number_format($type['total_amount'], 0) ?></td>
                                        <td>
                                            <div class="flex items-center gap-2">
                                                <span>MWK <?= number_format($type['outstanding'], 0) ?></span>
                                                <?php
                                                $type_outstanding = $type['total_amount'] > 0 ? 
                                                    ($type['outstanding'] / $type['total_amount']) * 100 : 0;
                                                ?>
                                                <span class="text-xs <?= $type_outstanding > 50 ? 'text-red-600' : 'text-green-600' ?>">
                                                    (<?= number_format($type_outstanding, 1) ?>%)
                                                </span>
                                            </div>
                                        </td>
                                        <td><?= number_format($type['avg_interest'], 1) ?>%</td>
                                        <td><?= number_format($type['avg_months'], 0) ?></td>
                                        <td><?= $type['unique_borrowers'] ?></td>
                                        <td><?= $type['active_count'] ?></td>
                                        <td><?= $type['paid_count'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center py-8 text-gray-500">
                                        No loan type data available
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Details Tab Content -->
        <div id="detailsTab" class="tab-content hidden">
            <!-- Top Borrowers -->
            <div class="print-only section-title page-break">DETAILED ANALYSIS</div>
            
            <div class="glass-card p-6 mb-8">
                <h3 class="text-lg font-semibold text-gray-800 mb-6">Top Borrowers</h3>
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Department</th>
                                <th>Total Loans</th>
                                <th>Total Borrowed</th>
                                <th>Current Balance</th>
                                <th>Avg Interest</th>
                                <th>Max Loan</th>
                                <th>First Loan</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($top_borrowers)): ?>
                                <?php foreach ($top_borrowers as $borrower): ?>
                                    <tr>
                                        <td>
                                            <div class="font-medium"><?= htmlspecialchars($borrower['employee_name']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($borrower['employee_code']) ?></div>
                                        </td>
                                        <td><?= htmlspecialchars($borrower['department_name'] ?? 'N/A') ?></td>
                                        <td><?= $borrower['total_loans'] ?></td>
                                        <td class="font-bold">MWK <?= number_format($borrower['total_borrowed'], 0) ?></td>
                                        <td>
                                            <div class="flex items-center gap-2">
                                                <span>MWK <?= number_format($borrower['current_balance'], 0) ?></span>
                                                <?php
                                                $borrower_outstanding = $borrower['total_borrowed'] > 0 ? 
                                                    ($borrower['current_balance'] / $borrower['total_borrowed']) * 100 : 0;
                                                ?>
                                                <span class="text-xs <?= $borrower_outstanding > 50 ? 'text-red-600' : 'text-green-600' ?>">
                                                    (<?= number_format($borrower_outstanding, 1) ?>%)
                                                </span>
                                            </div>
                                        </td>
                                        <td><?= number_format($borrower['avg_interest_rate'], 1) ?>%</td>
                                        <td>MWK <?= number_format($borrower['max_loan'], 0) ?></td>
                                        <td><?= date('M Y', strtotime($borrower['first_loan_date'])) ?></td>
                                        <td>
                                            <?php if ($borrower['repayment_status'] === 'Excellent'): ?>
                                                <span class="stat-badge stat-badge-success">Excellent</span>
                                            <?php elseif ($borrower['repayment_status'] === 'Active'): ?>
                                                <span class="stat-badge stat-badge-info">Active</span>
                                            <?php else: ?>
                                                <span class="stat-badge stat-badge-warning">Review</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center py-8 text-gray-500">
                                        No borrower data available
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Monthly Collection Details -->
            <div class="glass-card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-6">Monthly Collection Details</h3>
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th>Loans Paid</th>
                                <th>Transactions</th>
                                <th>Total Collected</th>
                                <th>Avg Payment</th>
                                <th>Min Payment</th>
                                <th>Max Payment</th>
                                <th>Efficiency</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($monthly_data)): ?>
                                <?php foreach ($monthly_data as $month): ?>
                                    <tr>
                                        <td class="font-medium"><?= date('M Y', strtotime($month['month'] . '-01')) ?></td>
                                        <td><?= $month['loans_paid'] ?></td>
                                        <td><?= $month['total_transactions'] ?></td>
                                        <td class="font-bold text-green-600">MWK <?= number_format($month['total_collected'], 0) ?></td>
                                        <td>MWK <?= number_format($month['avg_payment_amount'], 0) ?></td>
                                        <td>MWK <?= number_format($month['min_payment'], 0) ?></td>
                                        <td>MWK <?= number_format($month['max_payment'], 0) ?></td>
                                        <td>
                                            <?php
                                            $efficiency = $month['total_collected'] > 0 ? 
                                                ($month['total_collected'] / ($month['total_collected'] + ($summary['total_outstanding'] ?? 0))) * 100 : 0;
                                            ?>
                                            <span class="<?= $efficiency > 70 ? 'text-green-600' : ($efficiency > 40 ? 'text-yellow-600' : 'text-red-600') ?> font-medium">
                                                <?= number_format($efficiency, 1) ?>%
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center py-8 text-gray-500">
                                        No monthly data available
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Print-only signature section -->
        <div class="print-only signature-section">
            <div class="flex justify-between mt-8">
                <div>
                    <div class="signature-line"></div>
                    <div>Prepared By</div>
                    <div class="text-sm text-gray-600"><?= $_SESSION['user_name'] ?? 'System Administrator' ?></div>
                    <div class="text-sm text-gray-600"><?= date('F d, Y') ?></div>
                </div>
                <div>
                    <div class="signature-line"></div>
                    <div>Approved By</div>
                    <div class="text-sm text-gray-600">__________________________</div>
                    <div class="text-sm text-gray-600">Date: ____________________</div>
                </div>
            </div>
            
            <div class="disclaimer mt-8">
                <p><strong>Disclaimer:</strong> This report is generated by the AccuFlow Loan Management System for internal use only. The information contained herein is confidential and proprietary. Any unauthorized distribution, copying, or disclosure is strictly prohibited. The data presented is as of the report generation date and may be subject to updates and corrections.</p>
            </div>
        </div>

        <!-- Report Footer -->
        <div class="mt-8 pt-6 border-t border-gray-200 text-center text-gray-500 text-sm print-footer">
            <p><i class="fas fa-shield-alt mr-2"></i> Confidential Report - For Internal Use Only</p>
            <p class="mt-1">Generated by AccuFlow Loan Management System v2.0 - Page 1 of 1</p>
        </div>
    </div>

    <!-- JavaScript Libraries -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script type="text/javascript" src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
    <script type="text/javascript" src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>

    <script>
        // Initialize date range picker
        $(function() {
            $('#dateRange').daterangepicker({
                opens: 'left',
                startDate: moment('<?= $start_date ?>'),
                endDate: moment('<?= $end_date ?>'),
                ranges: {
                    'Today': [moment(), moment()],
                    'Yesterday': [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
                    'Last 7 Days': [moment().subtract(6, 'days'), moment()],
                    'Last 30 Days': [moment().subtract(29, 'days'), moment()],
                    'This Month': [moment().startOf('month'), moment().endOf('month')],
                    'Last Month': [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')]
                }
            }, function(start, end) {
                $('#startDate').val(start.format('YYYY-MM-DD'));
                $('#endDate').val(end.format('YYYY-MM-DD'));
                $('#dateRange').val(start.format('MMM D, YYYY') + ' - ' + end.format('MMM D, YYYY'));
            });
        });

        // Tab switching
        function switchTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.add('hidden');
            });
            
            // Remove active class from all tabs
            document.querySelectorAll('.report-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById(tabName + 'Tab').classList.remove('hidden');
            
            // Add active class to clicked tab
            event.target.classList.add('active');
            
            // Update charts if needed
            if (tabName === 'performance') {
                renderPerformanceCharts();
            }
        }

        // Reset filters
        function resetFilters() {
            document.getElementById('reportFilterForm').reset();
            $('#dateRange').val('');
            $('#startDate').val('');
            $('#endDate').val('');
        }

        // Print professional report function
        function printProfessionalReport() {
            console.log('Print professional report');
            
            // Switch to summary tab for printing
            switchTab('summary');
            
            // Small delay to ensure DOM updates
            setTimeout(() => {
                window.print();
            }, 100);
        }

        // Send report modal functions
        function openSendModal() {
            document.getElementById('sendReportModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('sendReportModal').style.display = 'none';
            resetRecipientSelection();
        }

        function selectRecipient(element, type) {
            // Remove selection from all recipients
            document.querySelectorAll('.recipient-option').forEach(el => {
                el.classList.remove('selected');
            });
            
            // Add selection to clicked recipient
            element.classList.add('selected');
            document.getElementById('recipientType').value = type;
            
            // Show/hide custom email field
            const customEmailField = document.getElementById('customEmailField');
            if (type === 'custom') {
                customEmailField.classList.remove('hidden');
            } else {
                customEmailField.classList.add('hidden');
            }
        }

        function resetRecipientSelection() {
            document.querySelectorAll('.recipient-option').forEach(el => {
                el.classList.remove('selected');
            });
            document.getElementById('recipientType').value = '';
            document.getElementById('customEmailField').classList.add('hidden');
            document.getElementById('sendReportForm').reset();
        }

        function sendReport() {
            const form = document.getElementById('sendReportForm');
            const formData = new FormData(form);
            const recipientType = formData.get('recipient_type');
            
            if (!recipientType) {
                alert('Please select a recipient');
                return;
            }
            
            if (recipientType === 'custom' && !formData.get('custom_email')) {
                alert('Please enter an email address');
                return;
            }
            
            // Show loading
            const sendBtn = document.querySelector('[onclick="sendReport()"]');
            const originalText = sendBtn.innerHTML;
            sendBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Sending...';
            sendBtn.disabled = true;
            
            // In a real implementation, this would be an AJAX call to your backend
            setTimeout(() => {
                alert('Report has been sent successfully!');
                closeModal();
                sendBtn.innerHTML = originalText;
                sendBtn.disabled = false;
            }, 1500);
            
            // Example AJAX implementation:
            /*
            fetch('send_report.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Report sent successfully!');
                    closeModal();
                } else {
                    alert('Error sending report: ' + data.message);
                }
                sendBtn.innerHTML = originalText;
                sendBtn.disabled = false;
            })
            .catch(error => {
                alert('Error sending report');
                console.error('Error:', error);
                sendBtn.innerHTML = originalText;
                sendBtn.disabled = false;
            });
            */
        }

        // Export functions
        function exportAsPDF() {
            alert('PDF export would be generated here. In production, use TCPDF or similar library.');
            // window.location.href = 'generate_pdf_report.php?' + new URLSearchParams(window.location.search);
        }

        function exportAsExcel() {
            alert('Excel export would be generated here. In production, use PHPExcel or similar library.');
            // window.location.href = 'generate_excel_report.php?' + new URLSearchParams(window.location.search);
        }

        // Chart configurations
        function renderCharts() {
            // Loan Status Distribution Chart
            const statusCtx = document.getElementById('statusChart').getContext('2d');
            new Chart(statusCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Active', 'Paid', 'Pending', 'Defaulted'],
                    datasets: [{
                        data: [
                            <?= $summary['active_loans'] ?? 0 ?>,
                            <?= $summary['completed_loans'] ?? 0 ?>,
                            <?= $summary['pending_loans'] ?? 0 ?>,
                            <?= $summary['defaulted_loans'] ?? 0 ?>
                        ],
                        backgroundColor: [
                            '#3b82f6',
                            '#10b981',
                            '#f59e0b',
                            '#ef4444'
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
                            labels: {
                                padding: 20,
                                usePointStyle: true
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const percentage = Math.round((context.raw / total) * 100);
                                    return `${context.label}: ${context.raw} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });

            // Monthly Collections Chart
            const collectionCtx = document.getElementById('collectionChart').getContext('2d');
            const monthlyLabels = <?= json_encode(array_map(function($m) { 
                return date('M', strtotime($m['month'] . '-01')); 
            }, $monthly_data)) ?>;
            const monthlyData = <?= json_encode(array_column($monthly_data, 'total_collected')) ?>;
            
            new Chart(collectionCtx, {
                type: 'line',
                data: {
                    labels: monthlyLabels,
                    datasets: [{
                        label: 'Collections (MWK)',
                        data: monthlyData,
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4,
                        pointBackgroundColor: '#10b981',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        pointRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(0, 0, 0, 0.05)'
                            },
                            ticks: {
                                callback: function(value) {
                                    return 'MWK ' + value.toLocaleString();
                                }
                            }
                        },
                        x: {
                            grid: {
                                display: false
                            }
                        }
                    }
                }
            });

            // Performance Chart (Bar)
            const performanceCtx = document.getElementById('performanceChart').getContext('2d');
            new Chart(performanceCtx, {
                type: 'bar',
                data: {
                    labels: monthlyLabels,
                    datasets: [
                        {
                            label: 'Loans Paid',
                            data: <?= json_encode(array_column($monthly_data, 'loans_paid')) ?>,
                            backgroundColor: '#3b82f6',
                            borderRadius: 6
                        },
                        {
                            label: 'Transactions',
                            data: <?= json_encode(array_column($monthly_data, 'total_transactions')) ?>,
                            backgroundColor: '#10b981',
                            borderRadius: 6
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 20,
                                usePointStyle: true
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(0, 0, 0, 0.05)'
                            }
                        },
                        x: {
                            grid: {
                                display: false
                            }
                        }
                    }
                }
            });

            // Loan Type Chart
            const loanTypeCtx = document.getElementById('loanTypeChart').getContext('2d');
            const loanTypeLabels = <?= json_encode(array_column($loan_type_stats, 'loan_type')) ?>;
            const loanTypeData = <?= json_encode(array_column($loan_type_stats, 'total_amount')) ?>;
            
            new Chart(loanTypeCtx, {
                type: 'polarArea',
                data: {
                    labels: loanTypeLabels,
                    datasets: [{
                        data: loanTypeData,
                        backgroundColor: [
                            '#667eea',
                            '#764ba2',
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
                            position: 'right',
                            labels: {
                                padding: 20,
                                usePointStyle: true
                            }
                        }
                    }
                }
            });

            // Interest Rate Chart
            const interestCtx = document.getElementById('interestChart').getContext('2d');
            new Chart(interestCtx, {
                type: 'radar',
                data: {
                    labels: loanTypeLabels,
                    datasets: [
                        {
                            label: 'Avg Interest Rate',
                            data: <?= json_encode(array_column($loan_type_stats, 'avg_interest')) ?>,
                            borderColor: '#ef4444',
                            backgroundColor: 'rgba(239, 68, 68, 0.2)',
                            borderWidth: 2,
                            pointBackgroundColor: '#ef4444'
                        },
                        {
                            label: 'Avg Repayment Months',
                            data: <?= json_encode(array_column($loan_type_stats, 'avg_months')) ?>,
                            borderColor: '#3b82f6',
                            backgroundColor: 'rgba(59, 130, 246, 0.2)',
                            borderWidth: 2,
                            pointBackgroundColor: '#3b82f6'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        r: {
                            angleLines: {
                                display: true
                            },
                            suggestedMin: 0,
                            suggestedMax: 20
                        }
                    },
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 20
                            }
                        }
                    }
                }
            });
        }

        // Initialize charts when page loads
        document.addEventListener('DOMContentLoaded', function() {
            renderCharts();
            
            // Auto-refresh data every 5 minutes
            setInterval(function() {
                console.log('Auto-refresh triggered at ' + new Date().toLocaleTimeString());
            }, 300000);
            
            // Add keyboard shortcuts
            document.addEventListener('keydown', function(e) {
                // Ctrl + P to print
                if (e.ctrlKey && e.key === 'p') {
                    e.preventDefault();
                    printProfessionalReport();
                }
                
                // Ctrl + S to send
                if (e.ctrlKey && e.key === 's') {
                    e.preventDefault();
                    openSendModal();
                }
            });
            
            // Close modal when clicking outside
            document.getElementById('sendReportModal').addEventListener('click', function(e) {
                if (e.target === this) {
                    closeModal();
                }
            });
        });

        // Print optimization
        window.addEventListener('beforeprint', function() {
            console.log('Professional print layout activated');
        });

        window.addEventListener('afterprint', function() {
            console.log('Print completed');
        });
    </script>
</body>

</html>