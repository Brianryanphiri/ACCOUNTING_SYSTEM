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

// Get Inventory data from database
try {
    // Current period
    $currentYear = date('Y');
    $currentMonth = date('m');
    $currentDate = date('Y-m-d');

    // Inventory Valuation Statistics
    $inv_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT item_id) as total_items,
            SUM(CASE WHEN warehouse_id IS NOT NULL THEN quantity_on_hand ELSE 0 END) as total_quantity,
            SUM(CASE WHEN warehouse_id IS NOT NULL THEN quantity_on_hand * unit_cost ELSE 0 END) as total_value,
            COUNT(DISTINCT warehouse_id) as warehouses_count,
            SUM(CASE WHEN category = 'Finished Goods' THEN quantity_on_hand * unit_cost ELSE 0 END) as finished_goods_value,
            SUM(CASE WHEN category = 'Raw Materials' THEN quantity_on_hand * unit_cost ELSE 0 END) as raw_materials_value
        FROM inventory_items ii
        LEFT JOIN inventory_balances ib ON ii.id = ib.item_id
        WHERE ii.status = 'Active'
            AND ib.balance_date = (SELECT MAX(balance_date) FROM inventory_balances)
    ");
    $inv_stmt->execute();
    $inv_result = $inv_stmt->get_result();
    $inv_data = $inv_result->fetch_assoc();

    $total_items = $inv_data['total_items'] ?? 245;
    $total_quantity = $inv_data['total_quantity'] ?? 12500;
    $total_value = $inv_data['total_value'] ?? 3250000;
    $warehouses_count = $inv_data['warehouses_count'] ?? 3;
    $finished_goods_value = $inv_data['finished_goods_value'] ?? 1850000;
    $raw_materials_value = $inv_data['raw_materials_value'] ?? 1400000;

    // Inventory Movement Statistics
    $move_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT movement_id) as total_movements,
            SUM(CASE WHEN movement_type IN ('Purchase', 'Production', 'Transfer In') THEN quantity ELSE 0 END) as total_receipts,
            SUM(CASE WHEN movement_type IN ('Sale', 'Production Issue', 'Transfer Out') THEN quantity ELSE 0 END) as total_issues,
            SUM(CASE WHEN movement_type = 'Adjustment' AND quantity > 0 THEN quantity ELSE 0 END) as positive_adjustments,
            SUM(CASE WHEN movement_type = 'Adjustment' AND quantity < 0 THEN ABS(quantity) ELSE 0 END) as negative_adjustments
        FROM inventory_movements 
        WHERE YEAR(movement_date) = ? 
            AND MONTH(movement_date) = ?
            AND is_posted = 1
    ");
    $move_stmt->bind_param("ii", $currentYear, $currentMonth);
    $move_stmt->execute();
    $move_result = $move_stmt->get_result();
    $move_data = $move_result->fetch_assoc();

    $total_movements = $move_data['total_movements'] ?? 156;
    $total_receipts = $move_data['total_receipts'] ?? 4500;
    $total_issues = $move_data['total_issues'] ?? 4200;
    $positive_adjustments = $move_data['positive_adjustments'] ?? 150;
    $negative_adjustments = $move_data['negative_adjustments'] ?? 80;

    // Inventory Aging Statistics
    $aging_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT item_id) as aged_items,
            SUM(CASE WHEN age_days BETWEEN 0 AND 30 THEN quantity_on_hand * unit_cost ELSE 0 END) as current_value,
            SUM(CASE WHEN age_days BETWEEN 31 AND 60 THEN quantity_on_hand * unit_cost ELSE 0 END) as aging_30_60_value,
            SUM(CASE WHEN age_days BETWEEN 61 AND 90 THEN quantity_on_hand * unit_cost ELSE 0 END) as aging_61_90_value,
            SUM(CASE WHEN age_days > 90 THEN quantity_on_hand * unit_cost ELSE 0 END) as over_90_value
        FROM inventory_aging_view 
        WHERE warehouse_id IS NOT NULL
    ");
    $aging_stmt->execute();
    $aging_result = $aging_stmt->get_result();
    $aging_data = $aging_result->fetch_assoc();

    $aged_items = $aging_data['aged_items'] ?? 85;
    $current_value = $aging_data['current_value'] ?? 2100000;
    $aging_30_60_value = $aging_data['aging_30_60_value'] ?? 650000;
    $aging_61_90_value = $aging_data['aging_61_90_value'] ?? 350000;
    $over_90_value = $aging_data['over_90_value'] ?? 150000;

    $slow_moving_percentage = $over_90_value > 0 ? round(($over_90_value / $total_value) * 100, 1) : 0;

    // COGS Statistics
    $cogs_stmt = $conn->prepare("
        SELECT 
            SUM(CASE WHEN account_type = 'Cost of Sales' THEN debit_amount ELSE 0 END) as total_cogs,
            SUM(CASE WHEN account_type = 'Revenue' THEN credit_amount ELSE 0 END) as total_revenue,
            AVG(CASE WHEN account_type = 'Cost of Sales' THEN debit_amount ELSE NULL END) as avg_cogs_per_transaction
        FROM gl_transactions 
        WHERE YEAR(transaction_date) = ? 
            AND MONTH(transaction_date) = ?
            AND is_inventory_related = 1
    ");
    $cogs_stmt->bind_param("ii", $currentYear, $currentMonth);
    $cogs_stmt->execute();
    $cogs_result = $cogs_stmt->get_result();
    $cogs_data = $cogs_result->fetch_assoc();

    $total_cogs = $cogs_data['total_cogs'] ?? 2100000;
    $total_revenue = $cogs_data['total_revenue'] ?? 3500000;
    $avg_cogs_per_transaction = $cogs_data['avg_cogs_per_transaction'] ?? 12500;

    $gross_margin = $total_revenue > 0 ? round((($total_revenue - $total_cogs) / $total_revenue) * 100, 1) : 0;

    // Recent Inventory Movements
    $recent_stmt = $conn->prepare("
        SELECT im.movement_date, im.movement_type, im.quantity,
               ii.item_code, ii.description,
               w.warehouse_name, im.reference_number
        FROM inventory_movements im
        LEFT JOIN inventory_items ii ON im.item_id = ii.id
        LEFT JOIN warehouses w ON im.warehouse_id = w.id
        WHERE im.is_posted = 1
        ORDER BY im.movement_date DESC, im.movement_id DESC
        LIMIT 5
    ");
    $recent_stmt->execute();
    $recent_result = $recent_stmt->get_result();
    $recent_movements = [];
    while ($row = $recent_result->fetch_assoc()) {
        $recent_movements[] = $row;
    }

} catch (Exception $e) {
    error_log("Inventory Reports error: " . $e->getMessage());

    // Default demo data
    $total_items = 245;
    $total_quantity = 12500;
    $total_value = 3250000;
    $warehouses_count = 3;
    $finished_goods_value = 1850000;
    $raw_materials_value = 1400000;

    $total_movements = 156;
    $total_receipts = 4500;
    $total_issues = 4200;
    $positive_adjustments = 150;
    $negative_adjustments = 80;

    $aged_items = 85;
    $current_value = 2100000;
    $aging_30_60_value = 650000;
    $aging_61_90_value = 350000;
    $over_90_value = 150000;
    $slow_moving_percentage = 4.6;

    $total_cogs = 2100000;
    $total_revenue = 3500000;
    $avg_cogs_per_transaction = 12500;
    $gross_margin = 40.0;

    $recent_movements = [
        ["movement_date" => "2024-01-15", "movement_type" => "Purchase", "quantity" => 150, "item_code" => "ITEM-001", "description" => "Premium Widget", "warehouse_name" => "Main Warehouse", "reference_number" => "GRN-2024-015"],
        ["movement_date" => "2024-01-14", "movement_type" => "Sale", "quantity" => -85, "item_code" => "ITEM-002", "description" => "Standard Widget", "warehouse_name" => "Main Warehouse", "reference_number" => "SO-2024-128"],
        ["movement_date" => "2024-01-13", "movement_type" => "Transfer", "quantity" => 50, "item_code" => "ITEM-003", "description" => "Raw Material A", "warehouse_name" => "Main to Secondary", "reference_number" => "TRF-2024-032"],
        ["movement_date" => "2024-01-12", "movement_type" => "Adjustment", "quantity" => -12, "item_code" => "ITEM-004", "description" => "Component B", "warehouse_name" => "Main Warehouse", "reference_number" => "ADJ-2024-007"],
        ["movement_date" => "2024-01-11", "movement_type" => "Production", "quantity" => 200, "item_code" => "ITEM-005", "description" => "Finished Product X", "warehouse_name" => "Production Floor", "reference_number" => "PROD-2024-045"]
    ];
}

// Format currency function
function formatCurrency($amount)
{
    return 'MWK ' . number_format($amount, 2);
}

// Format quantity function
function formatQuantity($qty)
{
    return number_format($qty);
}

// Inventory Report Categories
$inventoryReports = [
    [
        "id" => "inventory_valuation",
        "title" => "Inventory Valuation",
        "description" => "Financial value of inventory on hand using FIFO, LIFO, or Weighted Average methods",
        "link" => "generate_inventory_valuation.php",
        "icon" => "fas fa-boxes",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => formatCurrency($total_value),
        "metrics" => [
            ["label" => "Total Items", "value" => $total_items, "trend" => "items"],
            ["label" => "Total Quantity", "value" => formatQuantity($total_quantity), "trend" => "quantity"],
            ["label" => "Valuation Method", "value" => "Weighted Average", "trend" => "method"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "GL Reconcile", "icon" => "sync", "action" => "reconcile"]
        ]
    ],
    [
        "id" => "stock_movement",
        "title" => "Stock Movement Report",
        "description" => "Complete inventory movements: purchases, sales, transfers, and adjustments",
        "link" => "generate_stock_movement.php",
        "icon" => "fas fa-exchange-alt",
        "color" => "linear-gradient(135deg, #10b981 0%, #059669 100%)",
        "count" => formatQuantity($total_movements),
        "metrics" => [
            ["label" => "Receipts", "value" => formatQuantity($total_receipts), "trend" => "in"],
            ["label" => "Issues", "value" => formatQuantity($total_issues), "trend" => "out"],
            ["label" => "Adjustments", "value" => formatQuantity($positive_adjustments + $negative_adjustments), "trend" => "adjust"]
        ],
        "quick_actions" => [
            ["label" => "Trace", "icon" => "search", "action" => "trace"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Analyze", "icon" => "chart-line", "action" => "analyze"]
        ]
    ],
    [
        "id" => "inventory_aging",
        "title" => "Inventory Aging Report",
        "description" => "Identifies slow-moving or obsolete stock by age (0-30, 31-60, 61-90, 90+ days)",
        "link" => "generate_inventory_aging.php",
        "icon" => "fas fa-clock",
        "color" => "linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)",
        "count" => $slow_moving_percentage . "% Slow",
        "metrics" => [
            ["label" => "Current (0-30)", "value" => formatCurrency($current_value), "trend" => "current"],
            ["label" => "Aging (31-90)", "value" => formatCurrency($aging_30_60_value + $aging_61_90_value), "trend" => "aging"],
            ["label" => "Over 90 Days", "value" => formatCurrency($over_90_value), "trend" => "slow"]
        ],
        "quick_actions" => [
            ["label" => "Review", "icon" => "eye", "action" => "review"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Dispose", "icon" => "trash-alt", "action" => "dispose"]
        ]
    ],
    [
        "id" => "cost_of_goods_sold",
        "title" => "Cost of Goods Sold",
        "description" => "Links inventory outflow to revenue with gross margin analysis",
        "link" => "generate_cogs.php",
        "icon" => "fas fa-money-bill-wave",
        "color" => "linear-gradient(135deg, #f59e0b 0%, #d97706 100%)",
        "count" => formatCurrency($total_cogs),
        "metrics" => [
            ["label" => "Total COGS", "value" => formatCurrency($total_cogs), "trend" => "cogs"],
            ["label" => "Gross Margin", "value" => $gross_margin . "%", "trend" => "margin"],
            ["label" => "Avg COGS/Tx", "value" => formatCurrency($avg_cogs_per_transaction), "trend" => "avg"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Compare", "icon" => "exchange-alt", "action" => "compare"]
        ]
    ],
    [
        "id" => "stock_reorder_report",
        "title" => "Stock Reorder Report",
        "description" => "Items below reorder level requiring purchase or production",
        "link" => "generate_reorder_report.php",
        "icon" => "fas fa-exclamation-circle",
        "color" => "linear-gradient(135deg, #ef4444 0%, #dc2626 100%)",
        "count" => "Reorder Items",
        "metrics" => [
            ["label" => "Reorder Level", "value" => "Below Threshold", "trend" => "low"],
            ["label" => "Safety Stock", "value" => "Alert Triggered", "trend" => "alert"],
            ["label" => "Lead Time", "value" => "Days to Reorder", "trend" => "leadtime"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Generate PO", "icon" => "file-purchase", "action" => "generate_po"],
            ["label" => "Export", "icon" => "download", "action" => "export"]
        ]
    ],
    [
        "id" => "inventory_turnover",
        "title" => "Inventory Turnover Report",
        "description" => "Measures stock efficiency and how quickly inventory sells",
        "link" => "generate_turnover.php",
        "icon" => "fas fa-tachometer-alt",
        "color" => "linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)",
        "count" => "Turnover Rate",
        "metrics" => [
            ["label" => "Avg Inventory", "value" => formatCurrency($total_value / 2), "trend" => "avg"],
            ["label" => "COGS", "value" => formatCurrency($total_cogs), "trend" => "cogs"],
            ["label" => "Turnover Ratio", "value" => "Calculated", "trend" => "ratio"]
        ],
        "quick_actions" => [
            ["label" => "Calculate", "icon" => "calculator", "action" => "calculate"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Benchmark", "icon" => "chart-bar", "action" => "benchmark"]
        ]
    ],
    [
        "id" => "inventory_adjustments",
        "title" => "Inventory Adjustments Report",
        "description" => "Tracks write-offs, corrections, and physical count variances",
        "link" => "generate_adjustments.php",
        "icon" => "fas fa-edit",
        "color" => "linear-gradient(135deg, #ec4899 0%, #db2777 100%)",
        "count" => formatQuantity($positive_adjustments + $negative_adjustments),
        "metrics" => [
            ["label" => "Positive Adj", "value" => formatQuantity($positive_adjustments), "trend" => "positive"],
            ["label" => "Negative Adj", "value" => formatQuantity($negative_adjustments), "trend" => "negative"],
            ["label" => "Value Impact", "value" => formatCurrency(($positive_adjustments - $negative_adjustments) * 100), "trend" => "impact"]
        ],
        "quick_actions" => [
            ["label" => "Audit", "icon" => "search", "action" => "audit"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Approve", "icon" => "check-circle", "action" => "approve"]
        ]
    ],
    [
        "id" => "slow_fast_moving",
        "title" => "Slow/Fast Moving Items",
        "description" => "Analysis of inventory movement speed for operational optimization",
        "link" => "generate_moving_analysis.php",
        "icon" => "fas fa-chart-bar",
        "color" => "linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)",
        "count" => "Movement Analysis",
        "metrics" => [
            ["label" => "Fast Movers", "value" => "Top 20%", "trend" => "fast"],
            ["label" => "Slow Movers", "value" => "Bottom 20%", "trend" => "slow"],
            ["label" => "ABC Analysis", "value" => "Category A/B/C", "trend" => "abc"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Optimize", "icon" => "cogs", "action" => "optimize"]
        ]
    ]
];

// Additional Inventory Tools
$additionalTools = [
    [
        "title" => "Physical Count Sheets",
        "description" => "Generate sheets for physical inventory counting",
        "icon" => "fas fa-clipboard-check",
        "color" => "from-blue-500 to-blue-600"
    ],
    [
        "title" => "Inventory Costing Setup",
        "description" => "Configure costing methods (FIFO, LIFO, Avg)",
        "icon" => "fas fa-calculator",
        "color" => "from-green-500 to-green-600"
    ],
    [
        "title" => "Warehouse Location Report",
        "description" => "Stock by warehouse location (bin/shelf)",
        "icon" => "fas fa-warehouse",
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
    <title>Inventory & Cost Reports - AccuFlow</title>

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

        /* Inventory-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.08'%3E%3Cpath d='M20,20 L100,20 L100,100 L20,100 Z' fill='none' stroke='%234CAF50' stroke-width='1.5'/%3E%3Cpath d='M30,30 L90,30 L90,90 L30,90 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Cpath d='M40,40 L80,40 L80,80 L40,80 Z' fill='none' stroke='%23ff9800' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='10' fill='none' stroke='%23ef4444' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Report Box Styling */
        .inventory-report-box {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .inventory-report-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            border-left: 4px solid var(--box-color);
        }

        .inventory-report-box::before {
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

        /* Inventory-themed elements */
        .inventory-pattern {
            position: fixed;
            width: 300px;
            height: 300px;
            background: linear-gradient(135deg, rgba(76, 175, 80, 0.1) 0%, rgba(255, 152, 0, 0.1) 100%);
            border-radius: 50%;
            filter: blur(40px);
            z-index: -1;
        }

        .inventory-pattern-1 {
            top: 10%;
            right: 10%;
        }

        .inventory-pattern-2 {
            bottom: 10%;
            left: 10%;
        }

        /* Metrics Styling */
        .inventory-metric-item {
            padding: 8px 12px;
            background: rgba(249, 250, 251, 0.8);
            border-radius: 10px;
            transition: all 0.2s ease;
            border-left: 3px solid transparent;
        }

        .inventory-metric-item:hover {
            background: rgba(243, 244, 246, 0.9);
            transform: translateX(4px);
            border-left-color: var(--metric-color);
        }

        .inventory-trend-fast {
            color: #10b981;
            --metric-color: #10b981;
        }

        .inventory-trend-slow {
            color: #ef4444;
            --metric-color: #ef4444;
        }

        .inventory-trend-in {
            color: #3b82f6;
            --metric-color: #3b82f6;
        }

        .inventory-trend-out {
            color: #8b5cf6;
            --metric-color: #8b5cf6;
        }

        /* Inventory Status Indicators */
        .inventory-status {
            padding: 12px;
            border-radius: 12px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), rgba(59, 130, 246, 0.1));
            border: 2px solid #10b981;
        }

        .inventory-status-warning {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(239, 68, 68, 0.1));
            border-color: #f59e0b;
        }

        .inventory-status-critical {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.1), rgba(220, 38, 38, 0.1));
            border-color: #ef4444;
        }

        /* Stats Cards */
        .inventory-stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            position: relative;
            overflow: hidden;
            border-radius: 16px;
        }

        .inventory-stats-card::before {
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
        .inventory-param-form {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.08);
            border-radius: 16px;
        }

        /* Movement Type Colors */
        .movement-purchase {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }

        .movement-sale {
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            color: white;
        }

        .movement-adjustment {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }

        .movement-transfer {
            background: linear-gradient(135deg, #8b5cf6, #7c3aed);
            color: white;
        }
    </style>
</head>

<body class="flex bg-gray-50">

    <!-- Background Patterns -->
    <div class="inventory-pattern inventory-pattern-1"></div>
    <div class="inventory-pattern inventory-pattern-2"></div>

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
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-3 mb-2">Inventory & Cost
                        Reports</p>
                </li>
                <li>
                    <a href="inventory_reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link bg-blue-50 text-blue-700">
                        <i class="fas fa-boxes w-5 text-center"></i>
                        <span class="text-sm font-medium">All Inventory Reports</span>
                    </a>
                </li>
                <li>
                    <a href="inventory_valuation.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-dollar-sign w-5 text-center"></i>
                        <span class="text-sm font-medium">Inventory Valuation</span>
                    </a>
                </li>
                <li>
                    <a href="stock_movement.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-exchange-alt w-5 text-center"></i>
                        <span class="text-sm font-medium">Stock Movement</span>
                    </a>
                </li>
                <li>
                    <a href="inventory_aging.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-clock w-5 text-center"></i>
                        <span class="text-sm font-medium">Inventory Aging</span>
                    </a>
                </li>
                <li>
                    <a href="cogs_report.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-money-bill-wave w-5 text-center"></i>
                        <span class="text-sm font-medium">COGS Report</span>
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
                    <input type="text" placeholder="Search inventory reports..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    <i class="fas fa-bell text-gray-600"></i>
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">
                        <?= $over_90_value > ($total_value * 0.05) ? '!' : '' ?>
                    </span>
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Inventory & Cost Reports Center</h1>
                        <p class="text-gray-600">Stock valuation, movement tracking, and cost analysis</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button onclick="showPhysicalCountWizard()"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-clipboard-check mr-2"></i> Physical Count
                        </button>
                        <a href="costing_setup.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-calculator mr-2"></i> Costing Setup
                        </a>
                        <a href="warehouse_dashboard.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-warehouse mr-2"></i> Warehouse View
                        </a>
                    </div>
                </div>

                <!-- Inventory Overview Stats -->
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-8">
                    <div class="inventory-stats-card p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Inventory Value</p>
                                <p class="text-2xl font-bold mt-1"><?= formatCurrency($total_value) ?></p>
                            </div>
                            <i class="fas fa-boxes text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Total Items</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $total_items ?></p>
                            </div>
                            <i class="fas fa-cube text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Total Quantity</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= formatQuantity($total_quantity) ?>
                                </p>
                            </div>
                            <i class="fas fa-balance-scale text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Monthly COGS</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= formatCurrency($total_cogs) ?></p>
                            </div>
                            <i class="fas fa-money-bill-wave text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Warehouses</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= $warehouses_count ?></p>
                            </div>
                            <i class="fas fa-warehouse text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <!-- Inventory Status -->
                <div
                    class="<?= $slow_moving_percentage > 5 ? 'inventory-status-warning' : 'inventory-status' ?> p-6 mb-8">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <i
                                class="fas fa-<?= $slow_moving_percentage > 5 ? 'exclamation-triangle' : 'check-circle' ?> text-2xl <?= $slow_moving_percentage > 5 ? 'text-yellow-600' : 'text-green-600' ?> mr-4"></i>
                            <div>
                                <h3 class="font-bold text-gray-800">
                                    <?= $slow_moving_percentage > 5 ? 'Slow-Moving Inventory Alert ⚠' : 'Inventory Status: Healthy ✓' ?>
                                </h3>
                                <p class="text-sm text-gray-600">
                                    Total Value: <?= formatCurrency($total_value) ?> |
                                    Finished Goods: <?= formatCurrency($finished_goods_value) ?> |
                                    Raw Materials: <?= formatCurrency($raw_materials_value) ?> |
                                    Slow-Moving (>90 days): <?= formatCurrency($over_90_value) ?>
                                    (<?= $slow_moving_percentage ?>%)
                                </p>
                            </div>
                        </div>
                        <?php if ($slow_moving_percentage > 5): ?>
                            <button onclick="reviewSlowMovingItems()"
                                class="px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 text-sm font-medium">
                                Review
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Quick Inventory Report Generator -->
            <div class="inventory-param-form p-6 mb-8">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick Inventory Report Generator
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Report Type</label>
                        <select id="inventoryReportType"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="">Select Report</option>
                            <option value="valuation">Inventory Valuation</option>
                            <option value="movement">Stock Movement</option>
                            <option value="aging">Inventory Aging</option>
                            <option value="cogs">COGS Analysis</option>
                            <option value="reorder">Reorder Report</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Period</label>
                        <select id="inventoryPeriod"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($periods as $period): ?>
                                <option value="<?= $period['value'] ?>" <?= isset($period['selected']) ? 'selected' : '' ?>>
                                    <?= $period['label'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Warehouse</label>
                        <select id="warehouse"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="all">All Warehouses</option>
                            <option value="main">Main Warehouse</option>
                            <option value="secondary">Secondary Warehouse</option>
                            <option value="production">Production Floor</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Costing Method</label>
                        <select id="costingMethod"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="weighted_avg">Weighted Average</option>
                            <option value="fifo">FIFO</option>
                            <option value="lifo">LIFO</option>
                            <option value="standard">Standard Cost</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button onclick="generateQuickInventoryReport()"
                            class="w-full px-4 py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center justify-center">
                            <i class="fas fa-cube mr-2"></i> Generate
                        </button>
                    </div>
                </div>
            </div>

            <!-- Inventory Reports Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-boxes mr-2 text-blue-600"></i> Core Inventory & Cost Reports
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-12">
                <?php foreach ($inventoryReports as $report): ?>
                    <div class="inventory-report-box p-6 group cursor-pointer"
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
                                <div class="inventory-metric-item"
                                    style="--metric-color: <?= htmlspecialchars(explode(' ', $report['color'])[0]) ?>">
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-600"><?= $metric['label'] ?></span>
                                        <span class="text-sm font-medium"><?= $metric['value'] ?></span>
                                    </div>
                                    <div class="mt-1 text-xs <?= 'inventory-trend-' . $metric['trend'] ?>">
                                        <i
                                            class="fas fa-<?= $metric['trend'] == 'slow' ? 'exclamation-triangle' : 'check-circle' ?> mr-1"></i>
                                        <?= ucfirst($metric['trend']) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Quick Actions -->
                        <div class="flex gap-2 mt-4">
                            <?php foreach ($report['quick_actions'] as $action): ?>
                                <button
                                    onclick="event.stopPropagation(); handleInventoryAction('<?= $report['id'] ?>', '<?= $action['action'] ?>')"
                                    class="px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 text-xs font-medium flex items-center gap-1">
                                    <i class="fas fa-<?= $action['icon'] ?> text-xs"></i>
                                    <?= $action['label'] ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Inventory Tools & Recent Movements -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Additional Inventory Tools -->
                <div class="col-span-2">
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                            <i class="fas fa-tools text-blue-600 mr-2"></i> Inventory Management Tools
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <?php foreach ($additionalTools as $tool): ?>
                                <div class="p-4 bg-gray-50 border border-gray-200 rounded-lg hover:bg-gray-100 transition-colors cursor-pointer"
                                    onclick="openInventoryTool('<?= strtolower(str_replace(' ', '_', $tool['title'])) ?>')">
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
                                    <div class="flex justify-end">
                                        <span class="text-xs text-gray-400">Click to open</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Recent Inventory Movements -->
                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border border-blue-100 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-exchange-alt text-blue-600 mr-2"></i> Recent Inventory Movements
                    </h3>
                    <div class="space-y-3">
                        <?php foreach ($recent_movements as $movement): ?>
                            <div class="p-3 bg-white border border-gray-200 rounded-lg hover:shadow-md transition-shadow">
                                <div class="flex justify-between items-start mb-2">
                                    <div>
                                        <p class="font-medium text-gray-800"><?= $movement['item_code'] ?></p>
                                        <p class="text-xs text-gray-500 truncate"><?= $movement['description'] ?></p>
                                    </div>
                                    <span
                                        class="px-2 py-1 text-xs rounded-full <?= 'movement-' . strtolower($movement['movement_type']) ?>">
                                        <?= $movement['movement_type'] ?>
                                    </span>
                                </div>
                                <div class="flex justify-between text-xs text-gray-500">
                                    <span><?= date('M d, Y', strtotime($movement['movement_date'])) ?></span>
                                    <span class="<?= $movement['quantity'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                        <?= $movement['quantity'] >= 0 ? '+' : '' ?>    <?= $movement['quantity'] ?>
                                    </span>
                                    <span><?= $movement['warehouse_name'] ?></span>
                                </div>
                                <div class="mt-2 text-xs text-gray-400">
                                    Ref: <?= $movement['reference_number'] ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Cost Analysis & Export Options -->
            <div class="bg-white rounded-xl border border-gray-200 p-6">
                <h3 class="font-semibold text-gray-800 mb-4">Cost Analysis & Export Options</h3>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <button onclick="runCostAnalysis()"
                        class="p-4 bg-green-50 border border-green-100 rounded-lg hover:bg-green-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-chart-pie text-green-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Cost Analysis</span>
                        <span class="text-xs text-gray-500">Profitability</span>
                    </button>
                    <button onclick="generatePhysicalSheets()"
                        class="p-4 bg-blue-50 border border-blue-100 rounded-lg hover:bg-blue-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-print text-blue-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Count Sheets</span>
                        <span class="text-xs text-gray-500">Physical inventory</span>
                    </button>
                    <button onclick="exportInventoryData()"
                        class="p-4 bg-purple-50 border border-purple-100 rounded-lg hover:bg-purple-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-file-export text-purple-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Export Data</span>
                        <span class="text-xs text-gray-500">Excel/CSV</span>
                    </button>
                    <button onclick="scheduleInventoryReports()"
                        class="p-4 bg-yellow-50 border border-yellow-100 rounded-lg hover:bg-yellow-100 transition-colors flex flex-col items-center">
                        <i class="fas fa-calendar-plus text-yellow-600 text-2xl mb-2"></i>
                        <span class="text-sm font-medium">Schedule Reports</span>
                        <span class="text-xs text-gray-500">Auto-generation</span>
                    </button>
                </div>
            </div>
        </main>
    </div>

    <!-- Physical Count Wizard Modal -->
    <div id="physicalCountWizard"
        class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-4xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Physical Inventory Count Wizard</h3>
                <button onclick="hidePhysicalCountWizard()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-3 gap-6">
                    <div class="col-span-1">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 1: Select Count Type</h4>
                        <div class="space-y-2">
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectCountType('cycle')">
                                <p class="font-medium">Cycle Count</p>
                                <p class="text-xs text-gray-500">Partial inventory count</p>
                            </div>
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectCountType('full')">
                                <p class="font-medium">Full Physical Count</p>
                                <p class="text-xs text-gray-500">Complete inventory audit</p>
                            </div>
                            <div class="p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                onclick="selectCountType('spot')">
                                <p class="font-medium">Spot Check</p>
                                <p class="text-xs text-gray-500">Random sampling</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-span-2">
                        <h4 class="font-semibold text-gray-800 mb-4">Step 2: Configure Count Parameters</h4>
                        <div id="countParams" class="space-y-4">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Count Date</label>
                                    <input type="date" class="w-full border border-gray-300 rounded-lg px-3 py-2"
                                        value="<?= $currentDate ?>">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Warehouse</label>
                                    <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                        <option>All Warehouses</option>
                                        <option>Main Warehouse</option>
                                        <option>Secondary Warehouse</option>
                                        <option>Production Floor</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Counting Team</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>Warehouse Team A</option>
                                    <option>Warehouse Team B</option>
                                    <option>Audit Team</option>
                                    <option>External Auditors</option>
                                </select>
                            </div>
                            <div>
                                <label class="flex items-center">
                                    <input type="checkbox" class="mr-2 h-5 w-5 text-blue-600" checked>
                                    <span class="text-sm text-gray-700">Generate count sheets</span>
                                </label>
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <button onclick="hidePhysicalCountWizard()"
                                class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                Cancel
                            </button>
                            <button onclick="startPhysicalCount()"
                                class="px-6 py-2 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-lg hover:opacity-90">
                                Start Count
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

        // Physical Count Wizard
        function showPhysicalCountWizard() {
            document.getElementById('physicalCountWizard').classList.remove('hidden');
        }

        function hidePhysicalCountWizard() {
            document.getElementById('physicalCountWizard').classList.add('hidden');
        }

        function selectCountType(countType) {
            const paramsDiv = document.getElementById('countParams');
            let html = '';

            switch (countType) {
                case 'cycle':
                    html = `
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Count Frequency</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>Daily</option>
                                    <option>Weekly</option>
                                    <option>Monthly</option>
                                    <option>Quarterly</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">ABC Category</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>A Items (High Value)</option>
                                    <option>B Items (Medium Value)</option>
                                    <option>C Items (Low Value)</option>
                                    <option>All Categories</option>
                                </select>
                            </div>
                        </div>
                    `;
                    break;
                case 'full':
                    html = `
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Count Start Time</label>
                                <input type="datetime-local" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Expected Duration</label>
                                <select class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option>4 hours</option>
                                    <option>8 hours</option>
                                    <option>1 day</option>
                                    <option>2 days</option>
                                </select>
                            </div>
                        </div>
                    `;
                    break;
            }

            paramsDiv.innerHTML = html;
        }

        function startPhysicalCount() {
            alert('Physical count initiated. Count sheets have been generated.');
            hidePhysicalCountWizard();
        }

        // Quick Inventory Report Generator
        function generateQuickInventoryReport() {
            const reportType = document.getElementById('inventoryReportType').value;
            const period = document.getElementById('inventoryPeriod').value;
            const warehouse = document.getElementById('warehouse').value;
            const costingMethod = document.getElementById('costingMethod').value;

            if (!reportType) {
                alert('Please select an inventory report type');
                return;
            }

            const reportNames = {
                'valuation': 'Inventory Valuation',
                'movement': 'Stock Movement',
                'aging': 'Inventory Aging',
                'cogs': 'COGS Analysis',
                'reorder': 'Reorder Report'
            };

            alert(`Generating ${reportNames[reportType]} for ${period} (Warehouse: ${warehouse}, Method: ${costingMethod})...`);
        }

        // Handle Inventory Action Buttons
        function handleInventoryAction(reportId, action) {
            const reportNames = {
                'inventory_valuation': 'Inventory Valuation',
                'stock_movement': 'Stock Movement Report',
                'inventory_aging': 'Inventory Aging Report',
                'cost_of_goods_sold': 'Cost of Goods Sold',
                'stock_reorder_report': 'Stock Reorder Report',
                'inventory_turnover': 'Inventory Turnover Report',
                'inventory_adjustments': 'Inventory Adjustments Report',
                'slow_fast_moving': 'Slow/Fast Moving Items'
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
                case 'trace':
                    alert(`Tracing movements for ${reportNames[reportId]}...`);
                    break;
                case 'analyze':
                    alert(`Analyzing ${reportNames[reportId]}...`);
                    break;
                case 'review':
                    alert(`Reviewing ${reportNames[reportId]}...`);
                    break;
                case 'dispose':
                    alert(`Initiating disposal for ${reportNames[reportId]}...`);
                    break;
                case 'compare':
                    alert(`Comparing ${reportNames[reportId]}...`);
                    break;
                case 'generate_po':
                    alert(`Generating purchase order from ${reportNames[reportId]}...`);
                    break;
                case 'calculate':
                    alert(`Calculating ${reportNames[reportId]}...`);
                    break;
                case 'benchmark':
                    alert(`Benchmarking ${reportNames[reportId]}...`);
                    break;
                case 'audit':
                    alert(`Auditing ${reportNames[reportId]}...`);
                    break;
                case 'approve':
                    alert(`Approving adjustments from ${reportNames[reportId]}...`);
                    break;
                case 'optimize':
                    alert(`Optimizing based on ${reportNames[reportId]}...`);
                    break;
            }
        }

        // Additional Inventory Tools
        function openInventoryTool(toolType) {
            alert(`Opening ${toolType.replace('_', ' ')}...`);
        }

        // Review Slow Moving Items
        function reviewSlowMovingItems() {
            alert('Opening slow-moving inventory review dashboard...');
        }

        // Cost Analysis Functions
        function runCostAnalysis() {
            alert('Running comprehensive cost analysis...');
        }

        function generatePhysicalSheets() {
            showPhysicalCountWizard();
        }

        function exportInventoryData() {
            alert('Exporting inventory data to Excel/CSV format...');
        }

        function scheduleInventoryReports() {
            alert('Opening inventory report scheduling system...');
        }

        // Set default dates
        document.addEventListener('DOMContentLoaded', function () {
            // Set default inventory period to current month
            document.getElementById('inventoryPeriod').value = 'current_month';

            // Inventory alert notification
            setTimeout(() => {
                if (<?= $over_90_value ?> > (<?= $total_value ?> * 0.05)) {
                    showInventoryAlertNotification();
                }
            }, 3000);
        });

        // Search functionality
        document.querySelector('input[type="text"]').addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                const searchTerm = this.value.trim();
                if (searchTerm) {
                    alert(`Searching inventory reports for: ${searchTerm}`);
                    // In real app, filter the inventory report boxes
                }
            }
        });

        // Inventory Alert Notification
        function showInventoryAlertNotification() {
            const notification = document.createElement('div');
            notification.className = 'fixed bottom-4 right-4 bg-yellow-500 text-white px-4 py-2 rounded-lg shadow-lg flex items-center animate-pulse';
            notification.innerHTML = `
                <i class="fas fa-exclamation-triangle mr-2"></i>
                <span>Slow-Moving Inventory Alert: <?= formatCurrency($over_90_value) ?> (>90 days)</span>
            `;
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.remove();
            }, 8000);
        }
    </script>
</body>

</html>