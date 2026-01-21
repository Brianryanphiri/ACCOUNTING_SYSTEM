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

// Get Fixed Assets data from database
try {
    // Current period
    $currentYear = date('Y');
    $currentMonth = date('m');
    $currentDate = date('Y-m-d');

    // Fixed Assets Statistics
    $fa_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT asset_id) as total_assets,
            SUM(CASE WHEN asset_status = 'Active' THEN acquisition_cost ELSE 0 END) as total_acquisition_cost,
            SUM(CASE WHEN asset_status = 'Active' THEN accumulated_depreciation ELSE 0 END) as total_accumulated_depreciation,
            SUM(CASE WHEN asset_status = 'Active' THEN net_book_value ELSE 0 END) as total_nbv,
            COUNT(DISTINCT asset_category) as categories_count,
            COUNT(DISTINCT location) as locations_count,
            SUM(CASE WHEN asset_status = 'Disposed' THEN acquisition_cost ELSE 0 END) as disposed_assets_cost
        FROM fixed_assets 
        WHERE company_id = 1
    ");
    $fa_stmt->execute();
    $fa_result = $fa_stmt->get_result();
    $fa_data = $fa_result->fetch_assoc();

    $total_assets = $fa_data['total_assets'] ?? 148;
    $total_acquisition_cost = $fa_data['total_acquisition_cost'] ?? 8500000;
    $total_accumulated_depreciation = $fa_data['total_accumulated_depreciation'] ?? 3200000;
    $total_nbv = $fa_data['total_nbv'] ?? 5300000;
    $categories_count = $fa_data['categories_count'] ?? 8;
    $locations_count = $fa_data['locations_count'] ?? 12;
    $disposed_assets_cost = $fa_data['disposed_assets_cost'] ?? 450000;

    // Depreciation Statistics
    $dep_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT asset_id) as assets_depreciated,
            SUM(CASE WHEN period_year = ? AND period_month = ? THEN depreciation_amount ELSE 0 END) as monthly_depreciation,
            AVG(CASE WHEN period_year = ? AND period_month = ? THEN depreciation_amount ELSE NULL END) as avg_monthly_depreciation,
            SUM(CASE WHEN is_posted = 1 THEN 1 ELSE 0 END) as posted_depreciations,
            SUM(CASE WHEN is_posted = 0 THEN 1 ELSE 0 END) as pending_depreciations
        FROM depreciation_entries 
        WHERE period_year = ? OR (period_year = ? AND period_month = ?)
    ");
    $dep_stmt->bind_param("iiiiiii", $currentYear, $currentMonth, $currentYear, $currentMonth, $currentYear, $currentYear, $currentMonth);
    $dep_stmt->execute();
    $dep_result = $dep_stmt->get_result();
    $dep_data = $dep_result->fetch_assoc();

    $assets_depreciated = $dep_data['assets_depreciated'] ?? 132;
    $monthly_depreciation = $dep_data['monthly_depreciation'] ?? 125000;
    $avg_monthly_depreciation = $dep_data['avg_monthly_depreciation'] ?? 950;
    $posted_depreciations = $dep_data['posted_depreciations'] ?? 128;
    $pending_depreciations = $dep_data['pending_depreciations'] ?? 4;

    // Capital Expenditure Statistics
    $capex_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT capex_id) as total_capex_projects,
            SUM(CASE WHEN status = 'Approved' THEN budget_amount ELSE 0 END) as total_capex_budget,
            SUM(CASE WHEN status = 'In Progress' THEN actual_spent ELSE 0 END) as active_capex_spending,
            SUM(CASE WHEN status = 'Completed' THEN actual_spent ELSE 0 END) as completed_capex_spending,
            AVG(CASE WHEN status IN ('Approved', 'In Progress') THEN budget_variance_percent ELSE NULL END) as avg_budget_variance
        FROM capital_expenditure 
        WHERE YEAR(created_date) = ?
    ");
    $capex_stmt->bind_param("i", $currentYear);
    $capex_stmt->execute();
    $capex_result = $capex_stmt->get_result();
    $capex_data = $capex_result->fetch_assoc();

    $total_capex_projects = $capex_data['total_capex_projects'] ?? 15;
    $total_capex_budget = $capex_data['total_capex_budget'] ?? 1200000;
    $active_capex_spending = $capex_data['active_capex_spending'] ?? 350000;
    $completed_capex_spending = $capex_data['completed_capex_spending'] ?? 650000;
    $avg_budget_variance = $capex_data['avg_budget_variance'] ?? 8.5;

    // Asset Aging Statistics
    $aging_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT asset_id) as aged_assets,
            SUM(CASE WHEN age_years < 1 THEN acquisition_cost ELSE 0 END) as under_1_year_cost,
            SUM(CASE WHEN age_years BETWEEN 1 AND 3 THEN acquisition_cost ELSE 0 END) as one_to_three_cost,
            SUM(CASE WHEN age_years BETWEEN 4 AND 7 THEN acquisition_cost ELSE 0 END) as four_to_seven_cost,
            SUM(CASE WHEN age_years >= 8 THEN acquisition_cost ELSE 0 END) as over_eight_cost
        FROM asset_aging_view 
        WHERE asset_status = 'Active'
    ");
    $aging_stmt->execute();
    $aging_result = $aging_stmt->get_result();
    $aging_data = $aging_result->fetch_assoc();

    $aged_assets = $aging_data['aged_assets'] ?? 145;
    $under_1_year_cost = $aging_data['under_1_year_cost'] ?? 1200000;
    $one_to_three_cost = $aging_data['one_to_three_cost'] ?? 2800000;
    $four_to_seven_cost = $aging_data['four_to_seven_cost'] ?? 3200000;
    $over_eight_cost = $aging_data['over_eight_cost'] ?? 1300000;

    // Recent Asset Activities
    $recent_stmt = $conn->prepare("
        SELECT 
            activity_date,
            activity_type,
            asset_id,
            asset_name,
            reference_number,
            amount,
            user_name
        FROM asset_activities 
        ORDER BY activity_date DESC, activity_id DESC
        LIMIT 5
    ");
    $recent_stmt->execute();
    $recent_result = $recent_stmt->get_result();
    $recent_activities = [];
    while ($row = $recent_result->fetch_assoc()) {
        $recent_activities[] = $row;
    }

} catch (Exception $e) {
    error_log("Fixed Assets Reports error: " . $e->getMessage());

    // Default demo data
    $total_assets = 148;
    $total_acquisition_cost = 8500000;
    $total_accumulated_depreciation = 3200000;
    $total_nbv = 5300000;
    $categories_count = 8;
    $locations_count = 12;
    $disposed_assets_cost = 450000;

    $assets_depreciated = 132;
    $monthly_depreciation = 125000;
    $avg_monthly_depreciation = 950;
    $posted_depreciations = 128;
    $pending_depreciations = 4;

    $total_capex_projects = 15;
    $total_capex_budget = 1200000;
    $active_capex_spending = 350000;
    $completed_capex_spending = 650000;
    $avg_budget_variance = 8.5;

    $aged_assets = 145;
    $under_1_year_cost = 1200000;
    $one_to_three_cost = 2800000;
    $four_to_seven_cost = 3200000;
    $over_eight_cost = 1300000;

    $recent_activities = [
        ["activity_date" => "2024-01-15", "activity_type" => "Depreciation Run", "asset_id" => "FA-2023-045", "asset_name" => "Server Rack", "reference_number" => "DEP-2024-01", "amount" => 1250, "user_name" => "System"],
        ["activity_date" => "2024-01-14", "activity_type" => "Asset Acquisition", "asset_id" => "FA-2024-001", "asset_name" => "Delivery Van", "reference_number" => "INV-7890", "amount" => 45000, "user_name" => "John Doe"],
        ["activity_date" => "2024-01-13", "activity_type" => "Asset Transfer", "asset_id" => "FA-2022-128", "asset_name" => "Laptop", "reference_number" => "TRF-045", "amount" => 0, "user_name" => "Sarah Chen"],
        ["activity_date" => "2024-01-12", "activity_type" => "Asset Disposal", "asset_id" => "FA-2019-056", "asset_name" => "Office Desk", "reference_number" => "DSP-023", "amount" => -1200, "user_name" => "Mike Wilson"],
        ["activity_date" => "2024-01-11", "activity_type" => "Capex Approval", "asset_id" => "CAPEX-024", "asset_name" => "Production Machine", "reference_number" => "CAPEX-2024-024", "amount" => 85000, "user_name" => "Lisa Brown"]
    ];
}

// Format currency function
function formatCurrency($amount)
{
    return 'MWK ' . number_format($amount, 2);
}

// Fixed Assets Report Categories
$assetReports = [
    [
        "id" => "asset_register",
        "title" => "Asset Register",
        "description" => "Master list of all fixed assets with acquisition details and current values",
        "link" => "generate_asset_register.php",
        "icon" => "fas fa-building",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => $total_assets . " Assets",
        "metrics" => [
            ["label" => "Acquisition Cost", "value" => formatCurrency($total_acquisition_cost), "trend" => "cost"],
            ["label" => "Accum Depreciation", "value" => formatCurrency($total_accumulated_depreciation), "trend" => "depreciation"],
            ["label" => "Net Book Value", "value" => formatCurrency($total_nbv), "trend" => "nbv"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Print Tags", "icon" => "barcode", "action" => "print_tags"]
        ]
    ],
    [
        "id" => "depreciation_schedule",
        "title" => "Depreciation Schedule",
        "description" => "Planned and posted depreciation for each asset using straight-line or declining balance methods",
        "link" => "generate_depreciation_schedule.php",
        "icon" => "fas fa-chart-line",
        "color" => "linear-gradient(135deg, #10b981 0%, #059669 100%)",
        "count" => formatCurrency($monthly_depreciation),
        "metrics" => [
            ["label" => "Monthly Depreciation", "value" => formatCurrency($monthly_depreciation), "trend" => "monthly"],
            ["label" => "Assets Depreciated", "value" => $assets_depreciated, "trend" => "assets"],
            ["label" => "Avg Dep/Asset", "value" => formatCurrency($avg_monthly_depreciation), "trend" => "avg"]
        ],
        "quick_actions" => [
            ["label" => "Run Depreciation", "icon" => "play", "action" => "run_depreciation"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Forecast", "icon" => "crystal-ball", "action" => "forecast"]
        ]
    ],
    [
        "id" => "asset_disposal_report",
        "title" => "Asset Disposal Report",
        "description" => "Assets sold, scrapped, or written off with gain/loss calculations",
        "link" => "generate_asset_disposal.php",
        "icon" => "fas fa-trash-alt",
        "color" => "linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)",
        "count" => "Disposed Assets",
        "metrics" => [
            ["label" => "Disposed Cost", "value" => formatCurrency($disposed_assets_cost), "trend" => "disposed"],
            ["label" => "Gain/Loss", "value" => "Calculated", "trend" => "gainloss"],
            ["label" => "Tax Impact", "value" => "Reported", "trend" => "tax"]
        ],
        "quick_actions" => [
            ["label" => "Audit", "icon" => "search", "action" => "audit"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Tax Report", "icon" => "file-invoice", "action" => "tax_report"]
        ]
    ],
    [
        "id" => "net_book_value_report",
        "title" => "Net Book Value Report",
        "description" => "Current asset values after accumulated depreciation for balance sheet reporting",
        "link" => "generate_nbv_report.php",
        "icon" => "fas fa-balance-scale",
        "color" => "linear-gradient(135deg, #f59e0b 0%, #d97706 100%)",
        "count" => formatCurrency($total_nbv),
        "metrics" => [
            ["label" => "Total NBV", "value" => formatCurrency($total_nbv), "trend" => "nbv"],
            ["label" => "Accum Depreciation", "value" => formatCurrency($total_accumulated_depreciation), "trend" => "depreciation"],
            ["label" => "Depreciation Rate", "value" => "By Asset", "trend" => "rate"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Reconcile", "icon" => "sync", "action" => "reconcile"]
        ]
    ],
    [
        "id" => "capital_expenditure",
        "title" => "Capital Expenditure",
        "description" => "Tracking of spending on long-term assets and construction-in-progress (CIP)",
        "link" => "generate_capex_report.php",
        "icon" => "fas fa-hard-hat",
        "color" => "linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)",
        "count" => $total_capex_projects . " Projects",
        "metrics" => [
            ["label" => "Total Budget", "value" => formatCurrency($total_capex_budget), "trend" => "budget"],
            ["label" => "Active Spending", "value" => formatCurrency($active_capex_spending), "trend" => "active"],
            ["label" => "Budget Variance", "value" => $avg_budget_variance . "%", "trend" => $avg_budget_variance <= 10 ? "good" : "warning"]
        ],
        "quick_actions" => [
            ["label" => "Track", "icon" => "chart-line", "action" => "track"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Approve", "icon" => "check-circle", "action" => "approve"]
        ]
    ],
    [
        "id" => "asset_aging_report",
        "title" => "Asset Aging Report",
        "description" => "Analysis of asset age for maintenance planning and replacement forecasting",
        "link" => "generate_asset_aging.php",
        "icon" => "fas fa-clock",
        "color" => "linear-gradient(135deg, #ec4899 0%, #db2777 100%)",
        "count" => $aged_assets . " Assets",
        "metrics" => [
            ["label" => "Under 1 Year", "value" => formatCurrency($under_1_year_cost), "trend" => "new"],
            ["label" => "1-3 Years", "value" => formatCurrency($one_to_three_cost), "trend" => "mid"],
            ["label" => "Over 8 Years", "value" => formatCurrency($over_eight_cost), "trend" => "old"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Plan Replacement", "icon" => "sync-alt", "action" => "plan_replacement"]
        ]
    ],
    [
        "id" => "asset_audit_report",
        "title" => "Asset Audit Report",
        "description" => "Physical asset verification with tag scanning and variance reporting",
        "link" => "generate_asset_audit.php",
        "icon" => "fas fa-clipboard-check",
        "color" => "linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)",
        "count" => "Audit Ready",
        "metrics" => [
            ["label" => "Last Audit", "value" => "Dec 2023", "trend" => "audit"],
            ["label" => "Variance Rate", "value" => "2.1%", "trend" => "variance"],
            ["label" => "Compliance", "value" => "98.5%", "trend" => "compliance"]
        ],
        "quick_actions" => [
            ["label" => "Start Audit", "icon" => "play", "action" => "start_audit"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Reconcile", "icon" => "sync", "action" => "reconcile"]
        ]
    ],
    [
        "id" => "asset_maintenance_schedule",
        "title" => "Asset Maintenance Schedule",
        "description" => "Planned maintenance activities and historical service records",
        "link" => "generate_maintenance_schedule.php",
        "icon" => "fas fa-tools",
        "color" => "linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)",
        "count" => "Maintenance Plans",
        "metrics" => [
            ["label" => "Due This Month", "value" => "8 Assets", "trend" => "due"],
            ["label" => "Overdue", "value" => "3 Assets", "trend" => "overdue"],
            ["label" => "Preventive", "value" => "Scheduled", "trend" => "preventive"]
        ],
        "quick_actions" => [
            ["label" => "Schedule", "icon" => "calendar", "action" => "schedule"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Service Records", "icon" => "file-medical", "action" => "service_records"]
        ]
    ]
];

// Additional Asset Tools
$additionalTools = [
    [
        "title" => "Asset Tag Printing",
        "description" => "Generate barcode/RFID tags for physical asset tracking",
        "icon" => "fas fa-barcode",
        "color" => "from-blue-500 to-blue-600"
    ],
    [
        "title" => "Depreciation Policy Setup",
        "description" => "Configure depreciation methods and useful lives",
        "icon" => "fas fa-cogs",
        "color" => "from-green-500 to-green-600"
    ],
    [
        "title" => "Asset Transfer Management",
        "description" => "Track asset movements between locations/departments",
        "icon" => "fas fa-exchange-alt",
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
    <title>Fixed Assets Reports - AccuFlow</title>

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

        /* Assets-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.08'%3E%3Cpath d='M20,20 L100,20 L100,100 L20,100 Z' fill='none' stroke='%234CAF50' stroke-width='1.5'/%3E%3Cpath d='M30,30 L90,30 L90,90 L30,90 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='25' fill='none' stroke='%23ff9800' stroke-width='1.5'/%3E%3Cpath d='M40,40 L80,80 M80,40 L40,80' stroke='%23ef4444' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Report Box Styling */
        .asset-report-box {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .asset-report-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            border-left: 4px solid var(--box-color);
        }

        .asset-report-box::before {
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

        /* Assets-themed elements */
        .asset-pattern {
            position: fixed;
            width: 300px;
            height: 300px;
            background: linear-gradient(135deg, rgba(76, 175, 80, 0.1) 0%, rgba(255, 152, 0, 0.1) 100%);
            border-radius: 50%;
            filter: blur(40px);
            z-index: -1;
        }

        .asset-pattern-1 {
            top: 10%;
            right: 10%;
        }

        .asset-pattern-2 {
            bottom: 10%;
            left: 10%;
        }

        /* Metrics Styling */
        .asset-metric-item {
            padding: 8px 12px;
            background: rgba(249, 250, 251, 0.8);
            border-radius: 10px;
            transition: all 0.2s ease;
            border-left: 3px solid transparent;
        }

        .asset-metric-item:hover {
            background: rgba(243, 244, 246, 0.9);
            transform: translateX(4px);
            border-left-color: var(--metric-color);
        }

        .asset-trend-depreciation {
            color: #3b82f6;
            --metric-color: #3b82f6;
        }

        .asset-trend-nbv {
            color: #10b981;
            --metric-color: #10b981;
        }

        .asset-trend-disposed {
            color: #ef4444;
            --metric-color: #ef4444;
        }

        .asset-trend-capex {
            color: #8b5cf6;
            --metric-color: #8b5cf6;
        }

        /* Asset Status Indicators */
        .asset-status {
            padding: 12px;
            border-radius: 12px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), rgba(59, 130, 246, 0.1));
            border: 2px solid #10b981;
        }

        .asset-status-warning {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(239, 68, 68, 0.1));
            border-color: #f59e0b;
        }

        .asset-status-critical {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.1), rgba(220, 38, 38, 0.1));
            border-color: #ef4444;
        }

        /* Stats Cards */
        .asset-stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            position: relative;
            overflow: hidden;
            border-radius: 16px;
        }

        .asset-stats-card::before {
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
        .asset-param-form {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.08);
            border-radius: 16px;
        }

        /* Activity Type Colors */
        .activity-depreciation {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }

        .activity-acquisition {
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            color: white;
        }

        .activity-disposal {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
        }

        .activity-transfer {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }
    </style>
</head>

<body class="flex bg-gray-50">

    <!-- Background Patterns -->
    <div class="asset-pattern asset-pattern-1"></div>
    <div class="asset-pattern asset-pattern-2"></div>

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
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-3 mb-2">Fixed Assets
                        Reports</p>
                </li>
                <li>
                    <a href="assets_reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link bg-blue-50 text-blue-700">
                        <i class="fas fa-building w-5 text-center"></i>
                        <span class="text-sm font-medium">All Asset Reports</span>
                    </a>
                </li>
                <li>
                    <a href="asset_register.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-list-alt w-5 text-center"></i>
                        <span class="text-sm font-medium">Asset Register</span>
                    </a>
                </li>
                <li>
                    <a href="depreciation_schedule.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-chart-line w-5 text-center"></i>
                        <span class="text-sm font-medium">Depreciation</span>
                    </a>
                </li>
                <li>
                    <a href="asset_disposal.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-trash-alt w-5 text-center"></i>
                        <span class="text-sm font-medium">Asset Disposal</span>
                    </a>
                </li>
                <li>
                    <a href="capital_expenditure.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-hard-hat w-5 text-center"></i>
                        <span class="text-sm font-medium">Capital Expenditure</span>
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
                    <input type="text" placeholder="Search asset reports..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    <i class="fas fa-bell text-gray-600"></i>
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">
                        <?= $pending_depreciations > 0 ? $pending_depreciations : '' ?>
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Fixed Assets Reports Center</h1>
                        <p class="text-gray-600">Asset register, depreciation, disposals, and capital expenditure
                            tracking</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button onclick="showDepreciationWizard()"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-calculator mr-2"></i> Depreciation Run
                        </button>
                        <a href="asset_tagging.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-barcode mr-2"></i> Asset Tagging
                        </a>
                        <a href="asset_dashboard.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-chart-pie mr-2"></i> Asset Dashboard
                        </a>
                    </div>
                </div>

                <!-- Fixed Assets Overview Stats -->
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-8">
                    <div class="asset-stats-card p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Assets</p>
                                <p class="text-2xl font-bold mt-1">
                                    <?= $total_assets ?>
                                </p>
                            </div>
                            <i class="fas fa-building text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Total NBV</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= formatCurrency($total_nbv) ?>
                                </p>
                            </div>
                            <i class="fas fa-balance-scale text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Monthly Depreciation</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= formatCurrency($monthly_depreciation) ?>
                                </p>
                            </div>
                            <i class="fas fa-chart-line text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Capex Projects</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= $total_capex_projects ?>
                                </p>
                            </div>
                            <i class="fas fa-hard-hat text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Asset Categories</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1">
                                    <?= $categories_count ?>
                                </p>
                            </div>
                            <i class="fas fa-layer-group text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <!-- Asset Status -->
                <div class="<?= $pending_depreciations > 0 ? 'asset-status-warning' : 'asset-status' ?> p-6 mb-8">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <i
                                class="fas fa-<?= $pending_depreciations > 0 ? 'exclamation-triangle' : 'check-circle' ?> text-2xl <?= $pending_depreciations > 0 ? 'text-yellow-600' : 'text-green-600' ?> mr-4"></i>
                            <div>
                                <h3 class="font-bold text-gray-800">
                                    <?= $pending_depreciations > 0 ? 'Depreciation Run Required ⚠' : 'Asset Management Status: Current ✓' ?>
                                </h3>
                                <p class="text-sm text-gray-600">
                                    Total Assets:
                                    <?= $total_assets ?> |
                                    Acquisition Cost:
                                    <?= formatCurrency($total_acquisition_cost) ?> |
                                    Accumulated Depreciation:
                                    <?= formatCurrency($total_accumulated_depreciation) ?> |
                                    <?= $pending_depreciations > 0 ? "Pending Depreciations: {$pending_depreciations}" : 'All depreciations posted' ?>
                                </p>
                            </div>
                        </div>
                        <?php if ($pending_depreciations > 0): ?>
                            <button onclick="runPendingDepreciation()"
                                class="px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 text-sm font-medium">
                                Run Depreciation
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Quick Asset Report Generator -->
            <div class="asset-param-form p-6 mb-8">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick Asset Report Generator
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Asset Report Type</label>
                        <select id="assetReportType"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="">Select Report</option>
                            <option value="asset_register">Asset Register</option>
                            <option value="depreciation">Depreciation Schedule</option>
                            <option value="asset_aging">Asset Aging Report</option>
                            <option value="nbv">Net Book Value</option>
                            <option value="capex">Capital Expenditure</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Period</label>
                        <select id="assetPeriod"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($periods as $period): ?>
                                <option value="<?= $period['value'] ?>" <?= isset($period['selected']) ? 'selected' : '' ?>>
                                    <?= $period['label'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Asset Category</label>
                        <select id="assetCategory"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="all">All Categories</option>
                            <option value="vehicles">Vehicles</option>
                            <option value="equipment">Equipment</option>
                            <option value="computers">Computers</option>
                            <option value="furniture">Furniture</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Depreciation Method</label>
                        <select id="depreciationMethod"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="straight_line">Straight-Line</option>
                            <option value="declining_balance">Declining Balance</option>
                            <option value="sum_of_years">Sum of Years' Digits</option>
                            <option value="units_of_production">Units of Production</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button onclick="generateQuickAssetReport()"
                            class="w-full px-4 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center justify-center">
                            <i class="fas fa-building mr-2"></i> Generate
                        </button>
                    </div>
                </div>
            </div>

            <!-- Fixed Assets Reports Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-building mr-2 text-blue-600"></i> Core Fixed Assets Reports
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-12">
                <?php foreach ($assetReports as $report): ?>
                    <div class="asset-report-box p-6 group cursor-pointer"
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
                                <div class="asset-metric-item"
                                    style="--metric-color: <?= htmlspecialchars(explode(' ', $report['color'])[0]) ?>">
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-600">
                                            <?= $metric['label'] ?>
                                        </span>
                                        <span class="text-sm font-medium">
                                            <?= $metric['value'] ?>
                                        </span>
                                    </div>
                                    <div class="mt-1 text-xs <?= 'asset-trend-' . $metric['trend'] ?>">
                                        <i
                                            class="fas fa-<?= $metric['trend'] == 'warning' ? 'exclamation-triangle' : 'check-circle' ?> mr-1"></i>
                                        <?= ucfirst($metric['trend']) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Quick Actions -->
                        <div class="flex gap-2 mt-4">
                            <?php foreach ($report['quick_actions'] as $action): ?>
                                <button
                                    onclick="event.stopPropagation(); handleAssetAction('<?= $report['id'] ?>', '<?= $action['action'] ?>')"
                                    class="px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 text-xs font-medium flex items-center gap-1">
                                    <i class="fas fa-<?= $action['icon'] ?> text-xs"></i>
                                    <?= $action['label'] ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Asset Tools & Recent Activities -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Additional Asset Tools -->
                <div class="col-span-2">
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                            <i class="fas fa-tools text-blue-600 mr-2"></i> Asset Management Tools
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <?php foreach ($additionalTools as $tool): ?>
                                <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg hover:bg-gray-100 transition-colors cursor-pointer"
                                    onclick="openAssetTool('<?= strtolower(str_replace(' ', '_', $tool['title'])) ?>')">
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

                <!-- Recent Asset Activities -->
                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-history text-blue-600 mr-2"></i> Recent Asset Activities
                    </h3>
                    <div class="space-y-3">
                        <?php foreach ($recent_activities as $activity): ?>
                            <div class="p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow">
                                <div class="flex justify-between items-start mb-2">
                                    <div>
                                        <p class="font-medium text-gray-800">
                                            <?= $activity['asset_name'] ?>
                                        </p>
                                        <p class="text-xs text-gray-500">
                                            <?= date('M d, Y', strtotime($activity['activity_date'])) ?> |
                                            Asset ID:
                                            <?= $activity['asset_id'] ?>
                                        </p>
                                    </div>
                                    <span
                                        class="px-2 py-1 text-xs rounded-full <?= 'activity-' . strtolower($activity['activity_type']) ?>">
                                        <?= $activity['activity_type'] ?>
                                    </span>
                                </div>
                                <div class="flex justify-between text-xs text-gray-500">
                                    <span>By:
                                        <?= $activity['user_name'] ?>
                                    </span>
                                    <span class="<?= $activity['amount'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                        <?= $activity['amount'] != 0 ? formatCurrency($activity['amount']) : 'No Amount' ?>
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

            <!-- Asset Management & Export Options -->
            <div class="bg-white rounded-xl border border-gray-200 p-6">
                <h3 class="font-semibold text-gray-800 mb-4">Asset Management & Export Options</h3>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <button onclick="runAssetAudit()"
                        class="p-4 bg-green-50 border border-green-100 rounded-lg hover:bg-green-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-clipboard-check text-green-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Asset Audit</span>
                        <span class="text-xs text-gray-500">Physical verification</span>
                    </button>
                    <button onclick="exportAssetRegister()"
                        class="p-4 bg-blue-50 border border-blue-100 rounded-lg hover:bg-blue-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-file-export text-blue-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Export Register</span>
                        <span class="text-xs text-gray-500">Excel/PDF</span>
                    </button>
                    <button onclick="generateTaxReports()"
                        class="p-4 bg-purple-50 border border-purple-100 rounded-lg hover:bg-purple-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-file-invoice-dollar text-purple-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Tax Reports</span>
                        <span class="text-xs text-gray-500">Capital allowances</span>
                    </button>
                    <button onclick="scheduleMaintenance()"
                        class="p-4 bg-yellow-50 border border-yellow-100 rounded-lg hover:bg-yellow-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-calendar-plus text-yellow-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Schedule Maintenance</span>
                        <span class="text-xs text-gray-500">Preventive care</span>
                    </button>
                </div>
            </div>
        </main>
    </div>

    <!-- Depreciation Run Wizard Modal -->
    <div id="depreciationWizard"
        class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-4xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Depreciation Run Wizard</h3>
                <button onclick="hideDepreciationWizard()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-3 gap-6">
                    <div class="col-span-1">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 1: Select Run Type</h4>
                        <div class="space-y-2">
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectDepreciationType('monthly')">
                                <p class="font-medium">Monthly Depreciation</p>
                                <p class="text-xs text-gray-500">Regular monthly run</p>
                            </div>
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectDepreciationType('year_end')">
                                <p class="font-medium">Year-End Adjustment</p>
                                <p class="text-xs text-gray-500">Annual adjustments</p>
                            </div>
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectDepreciationType('partial')">
                                <p class="font-medium">Partial Period</p>
                                <p class="text-xs text-gray-500">Specific assets only</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-span-2">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 2: Configure Depreciation Run</h4>
                        <div id="depreciationParams" class="space-y-4">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Depreciation
                                        Period</label>
                                    <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                        <option>January 2024</option>
                                        <option>February 2024</option>
                                        <option>March 2024</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Posting Date</label>
                                    <input type="date" class="w-full border border-gray-300 rounded-lg px-3 py-2"
                                        value="<?= $currentDate ?>">
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Asset Filter</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>All Active Assets</option>
                                    <option>Specific Category Only</option>
                                    <option>Assets Acquired Before</option>
                                    <option>Manual Selection</option>
                                </select>
                            </div>
                            <div>
                                <label class="flex items-center">
                                    <input type="checkbox" class="mr-2 h-5 w-5 text-blue-600" checked>
                                    <span class="text-sm text-gray-700">Generate preview before posting</span>
                                </label>
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <button onclick="hideDepreciationWizard()"
                                class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                Cancel
                            </button>
                            <button onclick="runDepreciation()"
                                class="px-6 py-2 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-lg hover:opacity-90">
                                Run Depreciation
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

        // Depreciation Wizard
        function showDepreciationWizard() {
            document.getElementById('depreciationWizard').classList.remove('hidden');
        }

        function hideDepreciationWizard() {
            document.getElementById('depreciationWizard').classList.add('hidden');
        }

        function selectDepreciationType(depType) {
            const paramsDiv = document.getElementById('depreciationParams');
            let html = '';

            switch (depType) {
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
                                <label class="block text-sm font-medium text-gray-700 mb-2">Estimated Depreciation</label>
                                <input type="text" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-gray-50" value="<?= formatCurrency($monthly_depreciation) ?>" readonly>
                            </div>
                        </div>
                        <div>
                            <label class="flex items-center">
                                <input type="checkbox" class="mr-2 h-5 w-5 text-blue-600" checked>
                                <span class="text-sm text-gray-700">Post depreciation journal entries to GL</span>
                            </label>
                        </div>
                    `;
                    break;
                case 'year_end':
                    html = `
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Fiscal Year</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>2024</option>
                                    <option>2023</option>
                                    <option>2022</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Adjustment Type</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>Year-End True Up</option>
                                    <option>Tax Depreciation</option>
                                    <option>Impairment Testing</option>
                                </select>
                            </div>
                        </div>
                    `;
                    break;
            }

            paramsDiv.innerHTML = html;
        }

        function runDepreciation() {
            alert('Depreciation run initiated. Journal entries will be posted.');
            hideDepreciationWizard();
        }

        // Quick Asset Report Generator
        function generateQuickAssetReport() {
            const reportType = document.getElementById('assetReportType').value;
            const period = document.getElementById('assetPeriod').value;
            const category = document.getElementById('assetCategory').value;
            const method = document.getElementById('depreciationMethod').value;

            if (!reportType) {
                alert('Please select an asset report type');
                return;
            }

            const reportNames = {
                'asset_register': 'Asset Register',
                'depreciation': 'Depreciation Schedule',
                'asset_aging': 'Asset Aging Report',
                'nbv': 'Net Book Value Report',
                'capex': 'Capital Expenditure Report'
            };

            alert(`Generating ${reportNames[reportType]} for ${period} (Category: ${category}, Method: ${method})...`);
        }

        // Handle Asset Action Buttons
        function handleAssetAction(reportId, action) {
            const reportNames = {
                'asset_register': 'Asset Register',
                'depreciation_schedule': 'Depreciation Schedule',
                'asset_disposal_report': 'Asset Disposal Report',
                'net_book_value_report': 'Net Book Value Report',
                'capital_expenditure': 'Capital Expenditure',
                'asset_aging_report': 'Asset Aging Report',
                'asset_audit_report': 'Asset Audit Report',
                'asset_maintenance_schedule': 'Asset Maintenance Schedule'
            };

            switch (action) {
                case 'view':
                    window.location.href = `${reportId}.php`;
                    break;
                case 'export':
                    alert(`Exporting ${reportNames[reportId]}...`);
                    break;
                case 'print_tags':
                    alert(`Printing asset tags for ${reportNames[reportId]}...`);
                    break;
                case 'run_depreciation':
                    showDepreciationWizard();
                    break;
                case 'forecast':
                    alert(`Forecasting depreciation for ${reportNames[reportId]}...`);
                    break;
                case 'audit':
                    alert(`Auditing ${reportNames[reportId]}...`);
                    break;
                case 'tax_report':
                    alert(`Generating tax report for ${reportNames[reportId]}...`);
                    break;
                case 'reconcile':
                    alert(`Reconciling ${reportNames[reportId]} with GL...`);
                    break;
                case 'track':
                    alert(`Tracking ${reportNames[reportId]}...`);
                    break;
                case 'approve':
                    alert(`Approving ${reportNames[reportId]}...`);
                    break;
                case 'analyze':
                    alert(`Analyzing ${reportNames[reportId]}...`);
                    break;
                case 'plan_replacement':
                    alert(`Planning replacements for ${reportNames[reportId]}...`);
                    break;
                case 'start_audit':
                    alert(`Starting physical audit for ${reportNames[reportId]}...`);
                    break;
                case 'schedule':
                    alert(`Scheduling maintenance for ${reportNames[reportId]}...`);
                    break;
                case 'service_records':
                    alert(`Viewing service records for ${reportNames[reportId]}...`);
                    break;
            }
        }

        // Additional Asset Tools
        function openAssetTool(toolType) {
            alert(`Opening ${toolType.replace('_', ' ')}...`);
        }

        // Run Pending Depreciation
        function runPendingDepreciation() {
            showDepreciationWizard();
        }

        // Asset Management Functions
        function runAssetAudit() {
            alert('Starting physical asset audit. Please scan asset tags...');
        }

        function exportAssetRegister() {
            alert('Exporting complete asset register to Excel/PDF format...');
        }

        function generateTaxReports() {
            alert('Generating tax reports for capital allowances and deductions...');
        }

        function scheduleMaintenance() {
            alert('Opening preventive maintenance scheduling system...');
        }

        // Set default dates
        document.addEventListener('DOMContentLoaded', function () {
            // Set default asset period to current month
            document.getElementById('assetPeriod').value = 'current_month';

            // Asset depreciation notification
            setTimeout(() => {
                const today = new Date();
                const dayOfMonth = today.getDate();

                if (dayOfMonth >= 25 && dayOfMonth <= 28) { // Depreciation run period
                    showDepreciationNotification();
                }
            }, 3000);
        });

        // Search functionality
        document.querySelector('input[type="text"]').addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                const searchTerm = this.value.trim();
                if (searchTerm) {
                    alert(`Searching asset reports for: ${searchTerm}`);
                    // In real app, filter the asset report boxes
                }
            }
        });

        // Depreciation Notification
        function showDepreciationNotification() {
            const notification = document.createElement('div');
            notification.className = 'fixed bottom-4 right-4 bg-blue-500 text-white px-4 py-2 rounded-lg shadow-lg flex items-center animate-pulse';
            notification.innerHTML = `
                <i class="fas fa-calculator mr-2"></i>
                <span>Monthly Depreciation Run Due: <?= formatCurrency($monthly_depreciation) ?> estimated</span>
            `;
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.remove();
            }, 8000);
        }
    </script>
</body>

</html>