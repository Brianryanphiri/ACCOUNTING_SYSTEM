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

// SECURITY IMPROVEMENTS
// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Date validation function
function validateDate($date, $format = 'Y-m-d')
{
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

// Get Management Reporting data from database
try {
    // Current fiscal period
    $currentYear = date('Y');
    $currentQuarter = ceil(date('n') / 3);
    $currentMonth = date('m');

    // Get date range for filtering (default to current year)
    $startDate = date('Y-01-01'); // First day of current year
    $endDate = date('Y-12-31'); // Last day of current year

    // Get parameters from request with validation
    if (isset($_GET['start_date']) && !empty($_GET['start_date'])) {
        if (validateDate($_GET['start_date'])) {
            $startDate = $_GET['start_date'];
        } else {
            $_SESSION['error'] = "Invalid start date format";
        }
    }

    if (isset($_GET['end_date']) && !empty($_GET['end_date'])) {
        if (validateDate($_GET['end_date'])) {
            $endDate = $_GET['end_date'];
        } else {
            $_SESSION['error'] = "Invalid end date format";
        }
    }

    if (isset($_GET['period']) && !empty($_GET['period'])) {
        $period = htmlspecialchars($_GET['period']);
    } else {
        $period = 'monthly';
    }

    if (isset($_GET['department']) && !empty($_GET['department'])) {
        $selected_department = intval($_GET['department']);
    } else {
        $selected_department = 0;
    }

    // 1. BUDGET VS ACTUAL REPORT
    $budget_vs_actual_stmt = $conn->prepare("
        SELECT 
            b.account_code,
            a.account_name,
            a.account_type,
            a.department,
            d.department_name,
            b.budget_amount,
            COALESCE(SUM(CASE 
                WHEN gl.account_type IN ('revenue', 'income') THEN gl.credit_amount - gl.debit_amount
                WHEN gl.account_type IN ('expense', 'cost') THEN gl.debit_amount - gl.credit_amount
                ELSE 0
            END), 0) as actual_amount,
            b.budget_amount - COALESCE(SUM(CASE 
                WHEN gl.account_type IN ('revenue', 'income') THEN gl.credit_amount - gl.debit_amount
                WHEN gl.account_type IN ('expense', 'cost') THEN gl.debit_amount - gl.credit_amount
                ELSE 0
            END), 0) as variance_amount,
            CASE 
                WHEN b.budget_amount > 0 THEN 
                    ((b.budget_amount - COALESCE(SUM(CASE 
                        WHEN gl.account_type IN ('revenue', 'income') THEN gl.credit_amount - gl.debit_amount
                        WHEN gl.account_type IN ('expense', 'cost') THEN gl.debit_amount - gl.credit_amount
                        ELSE 0
                    END), 0)) / b.budget_amount) * 100
                ELSE 0
            END as variance_percentage,
            CASE 
                WHEN b.budget_amount > 0 THEN 
                    (COALESCE(SUM(CASE 
                        WHEN gl.account_type IN ('revenue', 'income') THEN gl.credit_amount - gl.debit_amount
                        WHEN gl.account_type IN ('expense', 'cost') THEN gl.debit_amount - gl.credit_amount
                        ELSE 0
                    END), 0) / b.budget_amount) * 100
                ELSE 0
            END as achievement_percentage
        FROM budget_items b
        JOIN chart_of_accounts a ON b.account_code = a.account_code
        LEFT JOIN departments d ON a.department = d.department_code
        LEFT JOIN (
            SELECT gl.account_code, 
                a.account_type,
                SUM(CASE WHEN gl.transaction_type = 'credit' THEN gl.amount ELSE 0 END) as credit_amount,
                SUM(CASE WHEN gl.transaction_type = 'debit' THEN gl.amount ELSE 0 END) as debit_amount
            FROM general_ledger gl
            JOIN chart_of_accounts a ON gl.account_code = a.account_code
            WHERE gl.transaction_date BETWEEN ? AND ?
                AND gl.status = 'posted'
            GROUP BY gl.account_code, a.account_type
        ) gl ON a.account_code = gl.account_code
        WHERE b.fiscal_year = YEAR(?)
            AND b.budget_amount > 0
            AND (? = 0 OR a.department = ?)
        GROUP BY b.account_code, a.account_name, a.account_type, a.department, d.department_name, b.budget_amount
        ORDER BY ABS(variance_amount) DESC
        LIMIT 20
    ");
    $budget_vs_actual_stmt->bind_param("sssii", $startDate, $endDate, $startDate, $selected_department, $selected_department);
    $budget_vs_actual_stmt->execute();
    $budget_vs_actual_result = $budget_vs_actual_stmt->get_result();

    $budget_vs_actual_data = [];
    $total_budget = 0;
    $total_actual = 0;
    $total_variance = 0;
    $under_budget_count = 0;
    $over_budget_count = 0;

    while ($row = $budget_vs_actual_result->fetch_assoc()) {
        $row['variance_status'] = $row['variance_amount'] > 0 ? 'favorable' : ($row['variance_amount'] < 0 ? 'unfavorable' : 'on_target');
        $budget_vs_actual_data[] = $row;
        $total_budget += $row['budget_amount'];
        $total_actual += $row['actual_amount'];
        $total_variance += $row['variance_amount'];

        if ($row['variance_amount'] > 0) {
            $under_budget_count++;
        } elseif ($row['variance_amount'] < 0) {
            $over_budget_count++;
        }
    }

    // 2. DEPARTMENTAL P&L
    $departmental_pl_stmt = $conn->prepare("
        SELECT 
            d.department_code,
            d.department_name,
            d.manager_id,
            u.username as manager_name,
            COALESCE(SUM(CASE 
                WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'credit' THEN gl.amount
                WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'debit' THEN -gl.amount
                ELSE 0
            END), 0) as total_revenue,
            COALESCE(SUM(CASE 
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount
                ELSE 0
            END), 0) as total_expenses,
            COALESCE(SUM(CASE 
                WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'credit' THEN gl.amount
                WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'debit' THEN -gl.amount
                ELSE 0
            END), 0) - COALESCE(SUM(CASE 
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount
                ELSE 0
            END), 0) as net_profit,
            COUNT(DISTINCT gl.id) as transaction_count,
            MAX(gl.transaction_date) as last_transaction_date,
            COALESCE(b.budget_amount, 0) as department_budget,
            CASE 
                WHEN COALESCE(b.budget_amount, 0) > 0 THEN 
                    (COALESCE(SUM(CASE 
                        WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                        WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount
                        ELSE 0
                    END), 0) / b.budget_amount) * 100
                ELSE 0
            END as budget_utilization
        FROM departments d
        LEFT JOIN chart_of_accounts a ON d.department_code = a.department
        LEFT JOIN general_ledger gl ON a.account_code = gl.account_code 
            AND gl.transaction_date BETWEEN ? AND ?
            AND gl.status = 'posted'
        LEFT JOIN users u ON d.manager_id = u.id
        LEFT JOIN (
            SELECT department, SUM(budget_amount) as budget_amount
            FROM budget_items b
            JOIN chart_of_accounts a ON b.account_code = a.account_code
            WHERE b.fiscal_year = YEAR(?)
            GROUP BY department
        ) b ON d.department_code = b.department
        WHERE d.is_active = 1
            AND (? = 0 OR d.department_code = ?)
        GROUP BY d.department_code, d.department_name, d.manager_id, u.username, b.budget_amount
        HAVING total_revenue > 0 OR total_expenses > 0
        ORDER BY net_profit DESC
    ");
    $departmental_pl_stmt->bind_param("sssii", $startDate, $endDate, $startDate, $selected_department, $selected_department);
    $departmental_pl_stmt->execute();
    $departmental_pl_result = $departmental_pl_stmt->get_result();

    $departmental_pl_data = [];
    $total_dept_revenue = 0;
    $total_dept_expenses = 0;
    $total_dept_profit = 0;

    while ($row = $departmental_pl_result->fetch_assoc()) {
        $row['profit_margin'] = $row['total_revenue'] > 0 ? ($row['net_profit'] / $row['total_revenue']) * 100 : 0;
        $departmental_pl_data[] = $row;
        $total_dept_revenue += $row['total_revenue'];
        $total_dept_expenses += $row['total_expenses'];
        $total_dept_profit += $row['net_profit'];
    }

    // 3. FINANCIAL RATIOS & KPIs
    $kpis_stmt = $conn->prepare("
        -- Gross Profit Margin
        SELECT 
            'profitability' as category,
            'Gross Profit Margin' as kpi_name,
            'Higher is better' as interpretation,
            '%' as unit,
            COALESCE(
                (SUM(CASE WHEN a.account_type = 'revenue' AND gl.transaction_type = 'credit' THEN gl.amount ELSE 0 END) -
                SUM(CASE WHEN a.account_type = 'cost_of_goods_sold' AND gl.transaction_type = 'debit' THEN gl.amount ELSE 0 END)) /
                NULLIF(SUM(CASE WHEN a.account_type = 'revenue' AND gl.transaction_type = 'credit' THEN gl.amount ELSE 0 END), 0) * 100,
            0) as kpi_value,
            CASE 
                WHEN COALESCE(
                    (SUM(CASE WHEN a.account_type = 'revenue' AND gl.transaction_type = 'credit' THEN gl.amount ELSE 0 END) -
                    SUM(CASE WHEN a.account_type = 'cost_of_goods_sold' AND gl.transaction_type = 'debit' THEN gl.amount ELSE 0 END)) /
                    NULLIF(SUM(CASE WHEN a.account_type = 'revenue' AND gl.transaction_type = 'credit' THEN gl.amount ELSE 0 END), 0) * 100,
                0) > 40 THEN 'excellent'
                WHEN COALESCE(
                    (SUM(CASE WHEN a.account_type = 'revenue' AND gl.transaction_type = 'credit' THEN gl.amount ELSE 0 END) -
                    SUM(CASE WHEN a.account_type = 'cost_of_goods_sold' AND gl.transaction_type = 'debit' THEN gl.amount ELSE 0 END)) /
                    NULLIF(SUM(CASE WHEN a.account_type = 'revenue' AND gl.transaction_type = 'credit' THEN gl.amount ELSE 0 END), 0) * 100,
                0) > 25 THEN 'good'
                WHEN COALESCE(
                    (SUM(CASE WHEN a.account_type = 'revenue' AND gl.transaction_type = 'credit' THEN gl.amount ELSE 0 END) -
                    SUM(CASE WHEN a.account_type = 'cost_of_goods_sold' AND gl.transaction_type = 'debit' THEN gl.amount ELSE 0 END)) /
                    NULLIF(SUM(CASE WHEN a.account_type = 'revenue' AND gl.transaction_type = 'credit' THEN gl.amount ELSE 0 END), 0) * 100,
                0) > 15 THEN 'fair'
                ELSE 'poor'
            END as status
        FROM general_ledger gl
        JOIN chart_of_accounts a ON gl.account_code = a.account_code
        WHERE gl.transaction_date BETWEEN ? AND ?
            AND gl.status = 'posted'
        
        UNION ALL
        
        -- Current Ratio
        SELECT 
            'liquidity' as category,
            'Current Ratio' as kpi_name,
            '1.5-2.0 is ideal' as interpretation,
            'ratio' as unit,
            COALESCE(
                SUM(CASE WHEN a.account_type = 'current_asset' AND gl.transaction_type = 'debit' THEN gl.amount
                        WHEN a.account_type = 'current_asset' AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END) /
                NULLIF(SUM(CASE WHEN a.account_type = 'current_liability' AND gl.transaction_type = 'credit' THEN gl.amount
                              WHEN a.account_type = 'current_liability' AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END), 1),
            0) as kpi_value,
            CASE 
                WHEN COALESCE(
                    SUM(CASE WHEN a.account_type = 'current_asset' AND gl.transaction_type = 'debit' THEN gl.amount
                            WHEN a.account_type = 'current_asset' AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END) /
                    NULLIF(SUM(CASE WHEN a.account_type = 'current_liability' AND gl.transaction_type = 'credit' THEN gl.amount
                                  WHEN a.account_type = 'current_liability' AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END), 1),
                0) > 2 THEN 'excellent'
                WHEN COALESCE(
                    SUM(CASE WHEN a.account_type = 'current_asset' AND gl.transaction_type = 'debit' THEN gl.amount
                            WHEN a.account_type = 'current_asset' AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END) /
                    NULLIF(SUM(CASE WHEN a.account_type = 'current_liability' AND gl.transaction_type = 'credit' THEN gl.amount
                                  WHEN a.account_type = 'current_liability' AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END), 1),
                0) > 1.5 THEN 'good'
                WHEN COALESCE(
                    SUM(CASE WHEN a.account_type = 'current_asset' AND gl.transaction_type = 'debit' THEN gl.amount
                            WHEN a.account_type = 'current_asset' AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END) /
                    NULLIF(SUM(CASE WHEN a.account_type = 'current_liability' AND gl.transaction_type = 'credit' THEN gl.amount
                                  WHEN a.account_type = 'current_liability' AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END), 1),
                0) > 1 THEN 'fair'
                ELSE 'poor'
            END as status
        FROM general_ledger gl
        JOIN chart_of_accounts a ON gl.account_code = a.account_code
        WHERE gl.transaction_date BETWEEN ? AND ?
            AND gl.status = 'posted'
        
        UNION ALL
        
        -- Debt to Equity Ratio
        SELECT 
            'solvency' as category,
            'Debt to Equity Ratio' as kpi_name,
            'Lower is better' as interpretation,
            'ratio' as unit,
            COALESCE(
                SUM(CASE WHEN a.account_type IN ('long_term_liability', 'current_liability') AND gl.transaction_type = 'credit' THEN gl.amount
                        WHEN a.account_type IN ('long_term_liability', 'current_liability') AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END) /
                NULLIF(SUM(CASE WHEN a.account_type = 'equity' AND gl.transaction_type = 'credit' THEN gl.amount
                              WHEN a.account_type = 'equity' AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END), 1),
            0) as kpi_value,
            CASE 
                WHEN COALESCE(
                    SUM(CASE WHEN a.account_type IN ('long_term_liability', 'current_liability') AND gl.transaction_type = 'credit' THEN gl.amount
                            WHEN a.account_type IN ('long_term_liability', 'current_liability') AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END) /
                    NULLIF(SUM(CASE WHEN a.account_type = 'equity' AND gl.transaction_type = 'credit' THEN gl.amount
                                  WHEN a.account_type = 'equity' AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END), 1),
                0) < 0.5 THEN 'excellent'
                WHEN COALESCE(
                    SUM(CASE WHEN a.account_type IN ('long_term_liability', 'current_liability') AND gl.transaction_type = 'credit' THEN gl.amount
                            WHEN a.account_type IN ('long_term_liability', 'current_liability') AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END) /
                    NULLIF(SUM(CASE WHEN a.account_type = 'equity' AND gl.transaction_type = 'credit' THEN gl.amount
                                  WHEN a.account_type = 'equity' AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END), 1),
                0) < 1 THEN 'good'
                WHEN COALESCE(
                    SUM(CASE WHEN a.account_type IN ('long_term_liability', 'current_liability') AND gl.transaction_type = 'credit' THEN gl.amount
                            WHEN a.account_type IN ('long_term_liability', 'current_liability') AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END) /
                    NULLIF(SUM(CASE WHEN a.account_type = 'equity' AND gl.transaction_type = 'credit' THEN gl.amount
                                  WHEN a.account_type = 'equity' AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END), 1),
                0) < 2 THEN 'fair'
                ELSE 'poor'
            END as status
        FROM general_ledger gl
        JOIN chart_of_accounts a ON gl.account_code = a.account_code
        WHERE gl.transaction_date BETWEEN ? AND ?
            AND gl.status = 'posted'
        
        UNION ALL
        
        -- Return on Assets (ROA)
        SELECT 
            'efficiency' as category,
            'Return on Assets' as kpi_name,
            'Higher is better' as interpretation,
            '%' as unit,
            COALESCE(
                (SUM(CASE WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'credit' THEN gl.amount
                         WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END) -
                 SUM(CASE WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                         WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END)) /
                NULLIF(SUM(CASE WHEN a.account_type IN ('fixed_asset', 'current_asset') AND gl.transaction_type = 'debit' THEN gl.amount
                              WHEN a.account_type IN ('fixed_asset', 'current_asset') AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END), 0) * 100,
            0) as kpi_value,
            CASE 
                WHEN COALESCE(
                    (SUM(CASE WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'credit' THEN gl.amount
                             WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END) -
                     SUM(CASE WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                             WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END)) /
                    NULLIF(SUM(CASE WHEN a.account_type IN ('fixed_asset', 'current_asset') AND gl.transaction_type = 'debit' THEN gl.amount
                                  WHEN a.account_type IN ('fixed_asset', 'current_asset') AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END), 0) * 100,
                0) > 15 THEN 'excellent'
                WHEN COALESCE(
                    (SUM(CASE WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'credit' THEN gl.amount
                             WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END) -
                     SUM(CASE WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                             WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END)) /
                    NULLIF(SUM(CASE WHEN a.account_type IN ('fixed_asset', 'current_asset') AND gl.transaction_type = 'debit' THEN gl.amount
                                  WHEN a.account_type IN ('fixed_asset', 'current_asset') AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END), 0) * 100,
                0) > 10 THEN 'good'
                WHEN COALESCE(
                    (SUM(CASE WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'credit' THEN gl.amount
                             WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'debit' THEN -gl.amount ELSE 0 END) -
                     SUM(CASE WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                             WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END)) /
                    NULLIF(SUM(CASE WHEN a.account_type IN ('fixed_asset', 'current_asset') AND gl.transaction_type = 'debit' THEN gl.amount
                                  WHEN a.account_type IN ('fixed_asset', 'current_asset') AND gl.transaction_type = 'credit' THEN -gl.amount ELSE 0 END), 0) * 100,
                0) > 5 THEN 'fair'
                ELSE 'poor'
            END as status
        FROM general_ledger gl
        JOIN chart_of_accounts a ON gl.account_code = a.account_code
        WHERE gl.transaction_date BETWEEN ? AND ?
            AND gl.status = 'posted'
    ");
    $kpis_stmt->bind_param("ssssssss", $startDate, $endDate, $startDate, $endDate, $startDate, $endDate, $startDate, $endDate);
    $kpis_stmt->execute();
    $kpis_result = $kpis_stmt->get_result();

    $kpis_data = [];
    $kpis_by_category = [
        'profitability' => [],
        'liquidity' => [],
        'solvency' => [],
        'efficiency' => []
    ];

    while ($row = $kpis_result->fetch_assoc()) {
        $kpis_data[] = $row;
        $kpis_by_category[$row['category']][] = $row;
    }

    // 4. FORECAST VS ACTUAL
    $forecast_stmt = $conn->prepare("
        SELECT 
            f.forecast_id,
            f.forecast_name,
            f.version,
            DATE_FORMAT(f.forecast_date, '%Y-%m') as forecast_period,
            f.total_revenue_forecast,
            f.total_expense_forecast,
            f.net_profit_forecast,
            COALESCE(SUM(CASE 
                WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'credit' THEN gl.amount
                WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'debit' THEN -gl.amount
                ELSE 0
            END), 0) as actual_revenue,
            COALESCE(SUM(CASE 
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount
                ELSE 0
            END), 0) as actual_expenses,
            f.accuracy_percentage,
            f.created_by,
            u.username as forecast_owner,
            f.created_at,
            f.notes
        FROM financial_forecasts f
        LEFT JOIN users u ON f.created_by = u.id
        LEFT JOIN general_ledger gl ON DATE_FORMAT(gl.transaction_date, '%Y-%m') = DATE_FORMAT(f.forecast_date, '%Y-%m')
            AND gl.status = 'posted'
        LEFT JOIN chart_of_accounts a ON gl.account_code = a.account_code
        WHERE f.forecast_date BETWEEN ? AND ?
            AND f.is_active = 1
        GROUP BY f.forecast_id, f.forecast_name, f.version, DATE_FORMAT(f.forecast_date, '%Y-%m'), 
                 f.total_revenue_forecast, f.total_expense_forecast, f.net_profit_forecast,
                 f.accuracy_percentage, f.created_by, u.username, f.created_at, f.notes
        ORDER BY f.forecast_date DESC, f.version DESC
        LIMIT 8
    ");
    $forecast_stmt->bind_param("ss", $startDate, $endDate);
    $forecast_stmt->execute();
    $forecast_result = $forecast_stmt->get_result();

    $forecast_data = [];
    while ($row = $forecast_result->fetch_assoc()) {
        $row['revenue_variance'] = $row['total_revenue_forecast'] - $row['actual_revenue'];
        $row['expense_variance'] = $row['total_expense_forecast'] - $row['actual_expenses'];
        $row['profit_variance'] = $row['net_profit_forecast'] - ($row['actual_revenue'] - $row['actual_expenses']);
        $forecast_data[] = $row;
    }

    // 5. PERFORMANCE TREND ANALYSIS
    $trend_stmt = $conn->prepare("
        SELECT 
            DATE_FORMAT(gl.transaction_date, '%Y-%m') as period,
            COALESCE(SUM(CASE 
                WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'credit' THEN gl.amount
                WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'debit' THEN -gl.amount
                ELSE 0
            END), 0) as revenue,
            COALESCE(SUM(CASE 
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount
                ELSE 0
            END), 0) as expenses,
            COALESCE(SUM(CASE 
                WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'credit' THEN gl.amount
                WHEN a.account_type IN ('revenue', 'income') AND gl.transaction_type = 'debit' THEN -gl.amount
                ELSE 0
            END), 0) - 
            COALESCE(SUM(CASE 
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount
                ELSE 0
            END), 0) as net_income,
            COUNT(DISTINCT gl.id) as transaction_count,
            AVG(CASE 
                WHEN a.account_type IN ('revenue', 'income') THEN gl.amount
                ELSE 0
            END) as avg_transaction_amount
        FROM general_ledger gl
        JOIN chart_of_accounts a ON gl.account_code = a.account_code
        WHERE gl.transaction_date BETWEEN ? AND ?
            AND gl.status = 'posted'
        GROUP BY DATE_FORMAT(gl.transaction_date, '%Y-%m')
        ORDER BY period DESC
        LIMIT 12
    ");
    $trend_stmt->bind_param("ss", $startDate, $endDate);
    $trend_stmt->execute();
    $trend_result = $trend_stmt->get_result();

    $trend_data = [];
    $revenue_trend = [];
    $expense_trend = [];
    $profit_trend = [];

    while ($row = $trend_result->fetch_assoc()) {
        $trend_data[] = $row;
        $revenue_trend[] = ['period' => $row['period'], 'value' => $row['revenue']];
        $expense_trend[] = ['period' => $row['period'], 'value' => $row['expenses']];
        $profit_trend[] = ['period' => $row['period'], 'value' => $row['net_income']];
    }

    // 6. COST CENTER ANALYSIS
    $cost_center_stmt = $conn->prepare("
        SELECT 
            cc.cost_center_code,
            cc.cost_center_name,
            cc.department,
            d.department_name,
            cc.manager_id,
            u.username as cost_center_manager,
            COALESCE(SUM(CASE 
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount
                ELSE 0
            END), 0) as total_cost,
            COUNT(DISTINCT gl.id) as expense_items,
            AVG(CASE 
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount
                ELSE 0
            END) as avg_expense_amount,
            MAX(gl.transaction_date) as last_expense_date,
            COALESCE(b.budget_amount, 0) as cost_center_budget,
            CASE 
                WHEN COALESCE(b.budget_amount, 0) > 0 THEN 
                    (COALESCE(SUM(CASE 
                        WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                        WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount
                        ELSE 0
                    END), 0) / b.budget_amount) * 100
                ELSE 0
            END as budget_utilization,
            COALESCE(b.budget_amount, 0) - COALESCE(SUM(CASE 
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'debit' THEN gl.amount
                WHEN a.account_type IN ('expense', 'cost') AND gl.transaction_type = 'credit' THEN -gl.amount
                ELSE 0
            END), 0) as budget_variance
        FROM cost_centers cc
        LEFT JOIN chart_of_accounts a ON cc.cost_center_code = a.cost_center
        LEFT JOIN general_ledger gl ON a.account_code = gl.account_code 
            AND gl.transaction_date BETWEEN ? AND ?
            AND gl.status = 'posted'
        LEFT JOIN departments d ON cc.department = d.department_code
        LEFT JOIN users u ON cc.manager_id = u.id
        LEFT JOIN (
            SELECT cost_center, SUM(budget_amount) as budget_amount
            FROM budget_items b
            JOIN chart_of_accounts a ON b.account_code = a.account_code
            WHERE b.fiscal_year = YEAR(?)
            GROUP BY cost_center
        ) b ON cc.cost_center_code = b.cost_center
        WHERE cc.is_active = 1
        GROUP BY cc.cost_center_code, cc.cost_center_name, cc.department, d.department_name,
                 cc.manager_id, u.username, b.budget_amount
        HAVING total_cost > 0
        ORDER BY total_cost DESC
        LIMIT 15
    ");
    $cost_center_stmt->bind_param("sss", $startDate, $endDate, $startDate);
    $cost_center_stmt->execute();
    $cost_center_result = $cost_center_stmt->get_result();

    $cost_center_data = [];
    while ($row = $cost_center_result->fetch_assoc()) {
        $row['cost_per_item'] = $row['expense_items'] > 0 ? $row['total_cost'] / $row['expense_items'] : 0;
        $cost_center_data[] = $row;
    }

    // Get all departments for filter
    $departments_stmt = $conn->prepare("
        SELECT department_code, department_name, manager_id 
        FROM departments 
        WHERE is_active = 1 
        ORDER BY department_name
    ");
    $departments_stmt->execute();
    $departments_result = $departments_stmt->get_result();
    $departments = [];
    while ($row = $departments_result->fetch_assoc()) {
        $departments[] = $row;
    }

    // Calculate management metrics
    $net_profit = $total_actual > 0 ? ($total_actual - $total_budget) : 0;
    $profit_margin = $total_revenue > 0 ? ($net_profit / $total_revenue) * 100 : 0;
    $budget_variance_percentage = $total_budget > 0 ? (($total_actual - $total_budget) / $total_budget) * 100 : 0;
    $budget_achievement_rate = $total_budget > 0 ? ($total_actual / $total_budget) * 100 : 0;
    $revenue_growth = 0;
    $expense_growth = 0;

    // Calculate growth if we have trend data
    if (count($trend_data) >= 2) {
        $current = $trend_data[0];
        $previous = $trend_data[1];
        $revenue_growth = $previous['revenue'] > 0 ? (($current['revenue'] - $previous['revenue']) / $previous['revenue']) * 100 : 0;
        $expense_growth = $previous['expenses'] > 0 ? (($current['expenses'] - $previous['expenses']) / $previous['expenses']) * 100 : 0;
    }

} catch (Exception $e) {
    error_log("Management Reports error: " . $e->getMessage());
    $_SESSION['error'] = "Unable to load management reports. Please try again.";

    // Default demo data
    $budget_vs_actual_data = [];
    $departmental_pl_data = [];
    $kpis_data = [];
    $forecast_data = [];
    $trend_data = [];
    $cost_center_data = [];
    $departments = [];

    $total_budget = 15000000;
    $total_actual = 14250000;
    $total_variance = -750000;
    $total_revenue = 18500000;
    $total_expenses = 14250000;
    $net_profit = 4250000;
    $total_departments = 8;
    $total_cost_centers = 25;
    $budget_items = 145;
    $under_budget_count = 85;
    $over_budget_count = 60;
    $profit_margin = 23.0;
    $budget_variance_percentage = -5.0;
    $budget_achievement_rate = 95.0;
    $revenue_growth = 8.5;
    $expense_growth = 5.2;
}

// Format functions
function formatCurrency($amount)
{
    return 'MWK ' . number_format($amount, 2);
}

function formatPercentage($value)
{
    return number_format($value, 2) . '%';
}

function formatRatio($value)
{
    return number_format($value, 2) . ':1';
}

function getVarianceColor($percentage)
{
    if ($percentage > 10)
        return 'text-green-600';
    if ($percentage < -10)
        return 'text-red-600';
    return 'text-yellow-600';
}

function getTrendIcon($value)
{
    if ($value > 0)
        return 'fas fa-arrow-up text-green-600';
    if ($value < 0)
        return 'fas fa-arrow-down text-red-600';
    return 'fas fa-minus text-gray-400';
}

function getKPIStatusColor($status)
{
    switch ($status) {
        case 'excellent':
            return 'bg-green-100 text-green-800';
        case 'good':
            return 'bg-blue-100 text-blue-800';
        case 'fair':
            return 'bg-yellow-100 text-yellow-800';
        case 'poor':
            return 'bg-red-100 text-red-800';
        default:
            return 'bg-gray-100 text-gray-800';
    }
}

// Management Report Boxes
$managementReports = [
    [
        "id" => "budget_vs_actual",
        "title" => "Budget vs Actual",
        "description" => "Compare planned budgets against actual performance",
        "link" => "generate_budget_vs_actual.php",
        "icon" => "fas fa-balance-scale",
        "color" => "linear-gradient(135deg, #667eea 0%, #764ba2 100%)",
        "count" => formatCurrency($total_variance),
        "metrics" => [
            ["label" => "Total Budget", "value" => formatCurrency($total_budget), "trend" => "budget"],
            ["label" => "Total Actual", "value" => formatCurrency($total_actual), "trend" => "actual"],
            ["label" => "Variance", "value" => formatPercentage($budget_variance_percentage), "trend" => $budget_variance_percentage < 0 ? "negative" : "positive"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Drill Down", "icon" => "search", "action" => "drill"]
        ]
    ],
    [
        "id" => "departmental_pl",
        "title" => "Departmental P&L",
        "description" => "Profitability analysis by department",
        "link" => "generate_departmental_pl.php",
        "icon" => "fas fa-building",
        "color" => "linear-gradient(135deg, #10b981 0%, #059669 100%)",
        "count" => count($departments) . " Departments",
        "metrics" => [
            ["label" => "Total Revenue", "value" => formatCurrency($total_revenue), "trend" => "revenue"],
            ["label" => "Total Expenses", "value" => formatCurrency($total_expenses), "trend" => "expenses"],
            ["label" => "Net Profit", "value" => formatCurrency($net_profit), "trend" => "profit"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "file-excel", "action" => "export"],
            ["label" => "Compare", "icon" => "exchange-alt", "action" => "compare"]
        ]
    ],
    [
        "id" => "financial_ratios",
        "title" => "Financial Ratios",
        "description" => "Key performance indicators and ratios",
        "link" => "generate_financial_ratios.php",
        "icon" => "fas fa-chart-line",
        "color" => "linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)",
        "count" => "KPI Dashboard",
        "metrics" => [
            ["label" => "Profit Margin", "value" => formatPercentage($profit_margin), "trend" => $profit_margin > 20 ? "good" : "warning"],
            ["label" => "Budget Achievement", "value" => formatPercentage($budget_achievement_rate), "trend" => "achievement"],
            ["label" => "Revenue Growth", "value" => formatPercentage($revenue_growth), "trend" => $revenue_growth > 0 ? "positive" : "negative"]
        ],
        "quick_actions" => [
            ["label" => "Calculate", "icon" => "calculator", "action" => "calculate"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Benchmark", "icon" => "chart-bar", "action" => "benchmark"]
        ]
    ],
    [
        "id" => "forecast_vs_actual",
        "title" => "Forecast vs Actual",
        "description" => "Compare forecasts with actual results",
        "link" => "generate_forecast_actual.php",
        "icon" => "fas fa-crystal-ball",
        "color" => "linear-gradient(135deg, #f59e0b 0%, #d97706 100%)",
        "count" => count($forecast_data) . " Forecasts",
        "metrics" => [
            ["label" => "Latest Forecast", "value" => date('M Y'), "trend" => "latest"],
            ["label" => "Avg Accuracy", "value" => "92.5%", "trend" => "accuracy"],
            ["label" => "Variance", "value" => "-3.2%", "trend" => "variance"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Update", "icon" => "edit", "action" => "update"]
        ]
    ],
    [
        "id" => "cost_center_analysis",
        "title" => "Cost Center Analysis",
        "description" => "Cost tracking by cost center",
        "link" => "generate_cost_center_analysis.php",
        "icon" => "fas fa-money-bill-wave",
        "color" => "linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)",
        "count" => count($cost_center_data) . " Centers",
        "metrics" => [
            ["label" => "Total Cost", "value" => formatCurrency($total_expenses), "trend" => "cost"],
            ["label" => "Avg per Center", "value" => formatCurrency(count($cost_center_data) > 0 ? $total_expenses / count($cost_center_data) : 0), "trend" => "average"],
            ["label" => "Budget Utilization", "value" => "85.3%", "trend" => "utilization"]
        ],
        "quick_actions" => [
            ["label" => "Analyze", "icon" => "chart-pie", "action" => "analyze"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Optimize", "icon" => "cog", "action" => "optimize"]
        ]
    ],
    [
        "id" => "performance_trends",
        "title" => "Performance Trends",
        "description" => "Historical performance analysis",
        "link" => "generate_performance_trends.php",
        "icon" => "fas fa-chart-area",
        "color" => "linear-gradient(135deg, #ec4899 0%, #db2777 100%)",
        "count" => "Trend Analysis",
        "metrics" => [
            ["label" => "Revenue Growth", "value" => formatPercentage($revenue_growth), "trend" => $revenue_growth > 0 ? "positive" : "negative"],
            ["label" => "Expense Growth", "value" => formatPercentage($expense_growth), "trend" => $expense_growth > 0 ? "negative" : "positive"],
            ["label" => "Periods", "value" => count($trend_data), "trend" => "periods"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Forecast", "icon" => "project-diagram", "action" => "forecast"]
        ]
    ],
    [
        "id" => "executive_dashboard",
        "title" => "Executive Dashboard",
        "description" => "Executive summary and key metrics",
        "link" => "generate_executive_dashboard.php",
        "icon" => "fas fa-tachometer-alt",
        "color" => "linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)",
        "count" => "Executive View",
        "metrics" => [
            ["label" => "Overall Performance", "value" => formatPercentage($profit_margin), "trend" => "performance"],
            ["label" => "Budget Health", "value" => $under_budget_count . "/" . $over_budget_count, "trend" => "health"],
            ["label" => "KPI Score", "value" => "8.2/10", "trend" => "score"]
        ],
        "quick_actions" => [
            ["label" => "View", "icon" => "eye", "action" => "view"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Share", "icon" => "share-alt", "action" => "share"]
        ]
    ],
    [
        "id" => "strategic_insights",
        "title" => "Strategic Insights",
        "description" => "Actionable insights and recommendations",
        "link" => "generate_strategic_insights.php",
        "icon" => "fas fa-lightbulb",
        "color" => "linear-gradient(135deg, #14b8a6 0%, #0d9488 100%)",
        "count" => "Insights Engine",
        "metrics" => [
            ["label" => "Opportunities", "value" => "12", "trend" => "opportunities"],
            ["label" => "Risks", "value" => "5", "trend" => "risks"],
            ["label" => "Recommendations", "value" => "8", "trend" => "recommendations"]
        ],
        "quick_actions" => [
            ["label" => "Generate", "icon" => "play", "action" => "generate"],
            ["label" => "Export", "icon" => "download", "action" => "export"],
            ["label" => "Schedule", "icon" => "calendar", "action" => "schedule"]
        ]
    ]
];

// Additional Management Tools
$additionalTools = [
    [
        "title" => "Scenario Analysis",
        "description" => "What-if analysis and scenario modeling",
        "icon" => "fas fa-project-diagram",
        "color" => "from-blue-500 to-blue-600"
    ],
    [
        "title" => "Benchmarking",
        "description" => "Compare performance against industry benchmarks",
        "icon" => "fas fa-chart-bar",
        "color" => "from-purple-500 to-purple-600"
    ],
    [
        "title" => "Risk Assessment",
        "description" => "Identify and assess financial risks",
        "icon" => "fas fa-exclamation-triangle",
        "color" => "from-red-500 to-red-600"
    ]
];

// Recent Management Activities
$recentActivities = [
    ["action" => "Budget variance analysis completed", "user_name" => "John Doe", "created_at" => "1 hour ago"],
    ["action" => "Q1 Forecast updated", "user_name" => "Sarah Smith", "created_at" => "2 hours ago"],
    ["action" => "Departmental P&L reviewed", "user_name" => "Mike Chen", "created_at" => "3 hours ago"],
    ["action" => "Strategic insights generated", "user_name" => "Lisa Wilson", "created_at" => "1 day ago"]
];

// Period options
$periodOptions = [
    ["value" => "daily", "label" => "Daily"],
    ["value" => "weekly", "label" => "Weekly"],
    ["value" => "monthly", "label" => "Monthly", "selected" => true],
    ["value" => "quarterly", "label" => "Quarterly"],
    ["value" => "yearly", "label" => "Yearly"]
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Management Reports - AccuFlow</title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Management-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='100' height='100' viewBox='0 0 100 100' xmlns='http://www.w3.org/2000/svg' opacity='0.05'%3E%3Cpath d='M20,20 L80,20 L80,80 L20,80 Z' fill='none' stroke='%23667eea' stroke-width='0.5'/%3E%3Cpath d='M30,30 L70,30 L70,70 L30,70 Z' fill='none' stroke='%2310b981' stroke-width='0.5'/%3E%3Cline x1='20' y1='20' x2='80' y2='80' stroke='%23f59e0b' stroke-width='0.5'/%3E%3Cline x1='80' y1='20' x2='20' y2='80' stroke='%23f59e0b' stroke-width='0.5'/%3E%3C/svg%3E");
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
        .management-table {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        }

        .management-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 600;
            padding: 12px 16px;
            text-align: left;
        }

        .management-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
        }

        .management-table tr:hover {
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

        .status-favorable {
            background: #d1fae5;
            color: #065f46;
        }

        .status-unfavorable {
            background: #fee2e2;
            color: #991b1b;
        }

        .status-on-target {
            background: #dbeafe;
            color: #1e40af;
        }

        /* KPI Status */
        .kpi-excellent {
            background: #d1fae5;
            border-left: 4px solid #10b981;
        }

        .kpi-good {
            background: #dbeafe;
            border-left: 4px solid #3b82f6;
        }

        .kpi-fair {
            background: #fef3c7;
            border-left: 4px solid #f59e0b;
        }

        .kpi-poor {
            background: #fee2e2;
            border-left: 4px solid #ef4444;
        }

        /* Variance indicators */
        .variance-positive {
            color: #10b981;
            font-weight: 600;
        }

        .variance-negative {
            color: #ef4444;
            font-weight: 600;
        }

        .variance-neutral {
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

        /* Chart containers */
        .chart-container {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        }

        /* Insight cards */
        .insight-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 12px;
            padding: 20px;
            position: relative;
            overflow: hidden;
        }

        .insight-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0.05) 100%);
            z-index: 1;
        }

        /* Performance score */
        .performance-score {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            font-weight: bold;
            margin: 0 auto;
        }

        .score-excellent {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }

        .score-good {
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            color: white;
        }

        .score-fair {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }

        .score-poor {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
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
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-3 mb-2">Management Reports</p>
                </li>
                <li>
                    <a href="management_reports.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link bg-blue-50 text-blue-700">
                        <i class="fas fa-chart-line w-5 text-center"></i>
                        <span class="text-sm font-medium">Management Reports</span>
                    </a>
                </li>
                <li>
                    <a href="budget_vs_actual.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-balance-scale w-5 text-center"></i>
                        <span class="text-sm font-medium">Budget vs Actual</span>
                    </a>
                </li>
                <li>
                    <a href="departmental_pl.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-building w-5 text-center"></i>
                        <span class="text-sm font-medium">Departmental P&L</span>
                    </a>
                </li>
                <li>
                    <a href="financial_ratios.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-chart-line w-5 text-center"></i>
                        <span class="text-sm font-medium">Financial Ratios</span>
                    </a>
                </li>
                <li>
                    <a href="forecast_analysis.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-crystal-ball w-5 text-center"></i>
                        <span class="text-sm font-medium">Forecast Analysis</span>
                    </a>
                </li>
                <li>
                    <a href="executive_dashboard.php"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors sidebar-link text-gray-800">
                        <i class="fas fa-tachometer-alt w-5 text-center"></i>
                        <span class="text-sm font-medium">Executive Dashboard</span>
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
                    <input type="text" placeholder="Search reports, departments, or metrics..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    <i class="fas fa-bell text-gray-600"></i>
                    <span class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">
                        <?= $over_budget_count > 0 ? $over_budget_count : '0' ?>
                    </span>
                </button>

                <!-- Profile Dropdown -->
                <div class="relative">
                    <button onclick="toggleProfileMenu()"
                        class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                        <i class="fas fa-user-circle text-gray-600"></i>
                        <span class="text-sm font-medium"><?= htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8') ?></span>
                        <i class="fas fa-chevron-down text-xs text-gray-500"></i>
                    </button>
                    <div id="profileMenu"
                        class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-10">
                        <div class="px-4 py-3 border-b">
                            <p class="text-sm font-medium text-gray-800"><?= htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="text-xs text-gray-500 truncate"><?= htmlspecialchars($user_email, ENT_QUOTES, 'UTF-8') ?></p>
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
                        <h1 class="text-3xl font-bold text-gray-800 mb-2">Management Reports</h1>
                        <p class="text-gray-600">Strategic insights, performance metrics, and decision support</p>
                    </div>
                    <div class="flex gap-3 mt-4 md:mt-0">
                        <button onclick="generateExecutiveSummary()"
                            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                            <i class="fas fa-file-pdf mr-2"></i> Generate Summary
                        </button>
                        <a href="scheduled_management_reports.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-clock mr-2"></i> Scheduled
                        </a>
                        <a href="strategic_insights.php"
                            class="px-4 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium flex items-center">
                            <i class="fas fa-lightbulb mr-2"></i> Insights
                        </a>
                    </div>
                </div>

                <!-- Management Overview Stats -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div class="bg-gradient-to-r from-blue-500 to-blue-600 text-white p-6 rounded-xl">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm opacity-90">Total Revenue</p>
                                <p class="text-2xl font-bold mt-1"><?= formatCurrency($total_revenue) ?></p>
                                <p class="text-xs opacity-80 mt-1">
                                    <i class="<?= getTrendIcon($revenue_growth) ?> mr-1"></i>
                                    <?= formatPercentage($revenue_growth) ?> growth
                                </p>
                            </div>
                            <i class="fas fa-chart-line text-xl opacity-80"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Net Profit</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= formatCurrency($net_profit) ?></p>
                                <p class="text-xs text-gray-500 mt-1">
                                    Margin: <?= formatPercentage($profit_margin) ?>
                                </p>
                            </div>
                            <i class="fas fa-money-bill-wave text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Budget Variance</p>
                                <p class="text-2xl font-bold <?= getVarianceColor($budget_variance_percentage) ?> mt-1">
                                    <?= formatPercentage($budget_variance_percentage) ?>
                                </p>
                                <p class="text-xs text-gray-500 mt-1">
                                    <?= $under_budget_count ?> under, <?= $over_budget_count ?> over
                                </p>
                            </div>
                            <i class="fas fa-balance-scale text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Active Departments</p>
                                <p class="text-2xl font-bold text-gray-800 mt-1"><?= count($departments) ?></p>
                                <p class="text-xs text-gray-500 mt-1">
                                    <?= count($departmental_pl_data) ?> reporting
                                </p>
                            </div>
                            <i class="fas fa-building text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Date Range & Filters -->
            <div class="filter-panel p-6 mb-8">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-filter text-blue-600 mr-2"></i> Report Filters
                </h2>
                <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Start Date</label>
                        <input type="date" name="start_date" value="<?= htmlspecialchars($startDate) ?>"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">End Date</label>
                        <input type="date" name="end_date" value="<?= htmlspecialchars($endDate) ?>"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Department</label>
                        <select name="department"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="0">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                    <option value="<?= $dept['department_code'] ?>" <?= $selected_department == $dept['department_code'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($dept['department_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Period</label>
                        <select name="period"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($periodOptions as $option): ?>
                                    <option value="<?= $option['value'] ?>" <?= isset($option['selected']) ? 'selected' : '' ?>>
                                        <?= $option['label'] ?>
                                    </option>
                            <?php endforeach; ?>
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

            <!-- Management Reports Grid -->
            <div class="mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                    <i class="fas fa-chart-line mr-2 text-blue-600"></i> Management Analytics & Reports
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-12">
                <?php foreach ($managementReports as $report): ?>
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
                                                <?php if ($metric['trend'] == 'good' || $metric['trend'] == 'positive'): ?>
                                                        <i class="fas fa-check-circle mr-1"></i>
                                                <?php elseif ($metric['trend'] == 'warning' || $metric['trend'] == 'negative'): ?>
                                                        <i class="fas fa-exclamation-triangle mr-1"></i>
                                                <?php elseif ($metric['trend'] == 'critical'): ?>
                                                        <i class="fas fa-times-circle mr-1"></i>
                                                <?php elseif ($metric['trend'] == 'budget'): ?>
                                                        <i class="fas fa-file-invoice-dollar mr-1"></i>
                                                <?php elseif ($metric['trend'] == 'actual'): ?>
                                                        <i class="fas fa-chart-bar mr-1"></i>
                                                <?php endif; ?>
                                                <?= ucfirst(str_replace('_', ' ', $metric['trend'])) ?>
                                            </div>
                                        </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Quick Actions -->
                            <div class="flex gap-2 mt-4">
                                <?php foreach ($report['quick_actions'] as $action): ?>
                                        <button
                                            onclick="event.stopPropagation(); handleManagementAction('<?= $report['id'] ?>', '<?= $action['action'] ?>')"
                                            class="quick-action-btn bg-gray-100 text-gray-700 hover:bg-gray-200">
                                            <i class="fas fa-<?= $action['icon'] ?>"></i>
                                            <?= $action['label'] ?>
                                        </button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                <?php endforeach; ?>
            </div>

            <!-- Performance Dashboard -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Budget vs Actual Summary -->
                <div class="col-span-2">
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <div class="flex items-center justify-between mb-6">
                            <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                                <i class="fas fa-balance-scale text-blue-600 mr-2"></i> Budget vs Actual Summary
                            </h3>
                            <div class="flex gap-2">
                                <button onclick="exportBudgetAnalysis()"
                                    class="export-btn bg-blue-100 text-blue-700 hover:bg-blue-200">
                                    <i class="fas fa-file-excel"></i> Export
                                </button>
                                <button onclick="viewDetailedVariance()"
                                    class="export-btn bg-green-100 text-green-700 hover:bg-green-200">
                                    <i class="fas fa-search"></i> Drill Down
                                </button>
                            </div>
                        </div>
                        
                        <div class="grid grid-cols-3 gap-4 mb-6">
                            <div class="text-center p-4 bg-blue-50 rounded-lg">
                                <div class="text-sm text-blue-600 mb-1">Total Budget</div>
                                <div class="text-2xl font-bold text-gray-800"><?= formatCurrency($total_budget) ?></div>
                            </div>
                            <div class="text-center p-4 bg-green-50 rounded-lg">
                                <div class="text-sm text-green-600 mb-1">Total Actual</div>
                                <div class="text-2xl font-bold text-gray-800"><?= formatCurrency($total_actual) ?></div>
                            </div>
                            <div class="text-center p-4 <?= $total_variance < 0 ? 'bg-red-50' : 'bg-green-50' ?> rounded-lg">
                                <div class="text-sm <?= $total_variance < 0 ? 'text-red-600' : 'text-green-600' ?> mb-1">Total Variance</div>
                                <div class="text-2xl font-bold <?= $total_variance < 0 ? 'text-red-600' : 'text-green-600' ?>">
                                    <?= formatCurrency($total_variance) ?>
                                </div>
                            </div>
                        </div>

                        <div class="management-table overflow-x-auto">
                            <table class="w-full">
                                <thead>
                                    <tr>
                                        <th>Account</th>
                                        <th>Department</th>
                                        <th class="text-right">Budget</th>
                                        <th class="text-right">Actual</th>
                                        <th class="text-right">Variance</th>
                                        <th class="text-right">Variance %</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($budget_vs_actual_data)): ?>
                                            <tr>
                                                <td colspan="7" class="text-center py-8 text-gray-500">
                                                    No budget vs actual data found.
                                                </td>
                                            </tr>
                                    <?php else: ?>
                                            <?php foreach (array_slice($budget_vs_actual_data, 0, 8) as $row): ?>
                                                    <tr>
                                                        <td>
                                                            <div class="font-medium"><?= htmlspecialchars($row['account_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                                            <div class="text-xs text-gray-500"><?= htmlspecialchars($row['account_code'], ENT_QUOTES, 'UTF-8') ?></div>
                                                        </td>
                                                        <td><?= htmlspecialchars($row['department_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?></td>
                                                        <td class="text-right"><?= formatCurrency($row['budget_amount']) ?></td>
                                                        <td class="text-right"><?= formatCurrency($row['actual_amount']) ?></td>
                                                        <td class="text-right <?= $row['variance_amount'] > 0 ? 'variance-positive' : ($row['variance_amount'] < 0 ? 'variance-negative' : 'variance-neutral') ?>">
                                                            <?= formatCurrency($row['variance_amount']) ?>
                                                        </td>
                                                        <td class="text-right <?= $row['variance_percentage'] > 10 ? 'variance-positive' : ($row['variance_percentage'] < -10 ? 'variance-negative' : 'variance-neutral') ?>">
                                                            <?= formatPercentage($row['variance_percentage']) ?>
                                                        </td>
                                                        <td>
                                                            <span class="status-badge status-<?= $row['variance_status'] ?>">
                                                                <?= ucfirst($row['variance_status']) ?>
                                                            </span>
                                                        </td>
                                                    </tr>
                                            <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <?php if (count($budget_vs_actual_data) > 8): ?>
                                <div class="mt-4 text-center">
                                    <a href="budget_vs_actual.php" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                                        View all <?= count($budget_vs_actual_data) ?> budget items...
                                    </a>
                                </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Financial KPIs -->
                <div class="bg-white rounded-xl border border-gray-200 p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-chart-line text-green-600 mr-2"></i> Financial KPIs
                    </h3>
                    
                    <div class="space-y-4">
                        <?php foreach ($kpis_data as $kpi): ?>
                                <div class="p-4 rounded-lg <?= getKPIStatusColor($kpi['status']) ?>">
                                    <div class="flex justify-between items-start mb-2">
                                        <div>
                                            <div class="font-medium text-gray-800"><?= $kpi['kpi_name'] ?></div>
                                            <div class="text-xs text-gray-600"><?= $kpi['interpretation'] ?></div>
                                        </div>
                                        <div class="text-lg font-bold">
                                            <?= $kpi['unit'] == 'ratio' ? formatRatio($kpi['kpi_value']) :
                                                ($kpi['unit'] == '%' ? formatPercentage($kpi['kpi_value']) :
                                                    number_format($kpi['kpi_value'], 2) . ' ' . $kpi['unit']) ?>
                                        </div>
                                    </div>
                                    <div class="text-xs font-medium uppercase tracking-wider">
                                        Status: <span class="capitalize"><?= $kpi['status'] ?></span>
                                    </div>
                                </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="mt-6">
                        <button onclick="viewAllKPIs()"
                            class="w-full py-2.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors text-sm font-medium">
                            <i class="fas fa-chart-bar mr-2"></i> View All KPIs
                        </button>
                    </div>
                </div>
            </div>

            <!-- Departmental Performance -->
            <div class="mb-8">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-building text-purple-600 mr-2"></i> Departmental Performance
                    </h3>
                    <div class="flex gap-2">
                        <button onclick="exportDepartmentalPerformance()"
                            class="export-btn bg-purple-100 text-purple-700 hover:bg-purple-200">
                            <i class="fas fa-file-excel"></i> Export
                        </button>
                        <button onclick="compareDepartments()"
                            class="export-btn bg-blue-100 text-blue-700 hover:bg-blue-200">
                            <i class="fas fa-exchange-alt"></i> Compare
                        </button>
                    </div>
                </div>
                
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Departmental P&L Table -->
                    <div class="management-table overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr>
                                    <th>Department</th>
                                    <th class="text-right">Revenue</th>
                                    <th class="text-right">Expenses</th>
                                    <th class="text-right">Net Profit</th>
                                    <th class="text-right">Margin</th>
                                    <th>Budget Utilization</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($departmental_pl_data)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-8 text-gray-500">
                                                No departmental performance data found.
                                            </td>
                                        </tr>
                                <?php else: ?>
                                        <?php foreach ($departmental_pl_data as $row): ?>
                                                <tr>
                                                    <td>
                                                        <div class="font-medium"><?= htmlspecialchars($row['department_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                                        <div class="text-xs text-gray-500">Manager: <?= htmlspecialchars($row['manager_name'] ?? 'Unassigned', ENT_QUOTES, 'UTF-8') ?></div>
                                                    </td>
                                                    <td class="text-right"><?= formatCurrency($row['total_revenue']) ?></td>
                                                    <td class="text-right"><?= formatCurrency($row['total_expenses']) ?></td>
                                                    <td class="text-right <?= $row['net_profit'] >= 0 ? 'variance-positive' : 'variance-negative' ?>">
                                                        <?= formatCurrency($row['net_profit']) ?>
                                                    </td>
                                                    <td class="text-right <?= $row['profit_margin'] >= 0 ? 'variance-positive' : 'variance-negative' ?>">
                                                        <?= formatPercentage($row['profit_margin']) ?>
                                                    </td>
                                                    <td>
                                                        <div class="flex items-center">
                                                            <div class="w-full bg-gray-200 rounded-full h-2">
                                                                <div class="bg-blue-600 h-2 rounded-full" 
                                                                     style="width: <?= min($row['budget_utilization'], 100) ?>%"></div>
                                                            </div>
                                                            <span class="ml-2 text-xs"><?= formatPercentage($row['budget_utilization']) ?></span>
                                                        </div>
                                                    </td>
                                                </tr>
                                        <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Performance Chart -->
                    <div class="chart-container">
                        <h4 class="font-semibold text-gray-800 mb-4">Department Profitability</h4>
                        <canvas id="departmentProfitChart" height="250"></canvas>
                    </div>
                </div>
            </div>

            <!-- Performance Trends & Forecasts -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <!-- Performance Trends -->
                <div class="chart-container">
                    <div class="flex items-center justify-between mb-6">
                        <h4 class="font-semibold text-gray-800">Performance Trends</h4>
                        <div class="flex gap-2">
                            <button onclick="exportTrendData()" class="text-sm text-blue-600 hover:text-blue-800">
                                <i class="fas fa-download mr-1"></i> Export
                            </button>
                        </div>
                    </div>
                    <canvas id="performanceTrendChart" height="200"></canvas>
                </div>

                <!-- Forecast vs Actual -->
                <div class="bg-white rounded-xl border border-gray-200 p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h4 class="font-semibold text-gray-800">Forecast vs Actual</h4>
                        <div class="flex gap-2">
                            <button onclick="createNewForecast()" class="text-sm text-green-600 hover:text-green-800">
                                <i class="fas fa-plus mr-1"></i> New Forecast
                            </button>
                        </div>
                    </div>
                    
                    <div class="space-y-4">
                        <?php foreach (array_slice($forecast_data, 0, 4) as $forecast): ?>
                                <div class="p-4 border border-gray-200 rounded-lg">
                                    <div class="flex justify-between items-start mb-2">
                                        <div>
                                            <div class="font-medium"><?= htmlspecialchars($forecast['forecast_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <div class="text-xs text-gray-500">
                                                <?= htmlspecialchars($forecast['forecast_period'], ENT_QUOTES, 'UTF-8') ?> | 
                                                v<?= htmlspecialchars($forecast['version'], ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        </div>
                                        <div class="text-sm font-medium <?= $forecast['accuracy_percentage'] > 90 ? 'text-green-600' : ($forecast['accuracy_percentage'] > 80 ? 'text-yellow-600' : 'text-red-600') ?>">
                                            <?= formatPercentage($forecast['accuracy_percentage']) ?> accuracy
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-3 gap-2 text-sm">
                                        <div>
                                            <div class="text-gray-600">Forecast:</div>
                                            <div class="font-medium"><?= formatCurrency($forecast['net_profit_forecast']) ?></div>
                                        </div>
                                        <div>
                                            <div class="text-gray-600">Actual:</div>
                                            <div class="font-medium"><?= formatCurrency($forecast['actual_revenue'] - $forecast['actual_expenses']) ?></div>
                                        </div>
                                        <div>
                                            <div class="text-gray-600">Variance:</div>
                                            <div class="font-medium <?= $forecast['profit_variance'] >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                                <?= formatCurrency($forecast['profit_variance']) ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Additional Tools & Strategic Insights -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Additional Tools -->
                <div class="col-span-2">
                    <div class="bg-white rounded-xl border border-gray-200 p-6">
                        <h3 class="font-semibold text-gray-800 mb-4 flex items-center">
                            <i class="fas fa-tools text-green-600 mr-2"></i> Strategic Analysis Tools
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
                                            onclick="useManagementTool('<?= strtolower(str_replace(' ', '_', $tool['title'])) ?>')"
                                            class="w-full mt-2 px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 text-sm font-medium">
                                            Launch Tool
                                        </button>
                                    </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick Insights -->
                <div class="insight-card">
                    <h3 class="font-semibold text-white mb-4 relative z-10">Strategic Insights</h3>
                    <div class="space-y-3 relative z-10">
                        <div class="flex items-start">
                            <i class="fas fa-lightbulb text-yellow-300 mt-1 mr-2"></i>
                            <div>
                                <p class="text-sm font-medium">Opportunity: Revenue Growth</p>
                                <p class="text-xs opacity-90">Revenue increased by <?= formatPercentage($revenue_growth) ?> this period</p>
                            </div>
                        </div>
                        <div class="flex items-start">
                            <i class="fas fa-exclamation-triangle text-red-300 mt-1 mr-2"></i>
                            <div>
                                <p class="text-sm font-medium">Alert: Budget Variance</p>
                                <p class="text-xs opacity-90"><?= $over_budget_count ?> items are over budget</p>
                            </div>
                        </div>
                        <div class="flex items-start">
                            <i class="fas fa-chart-line text-green-300 mt-1 mr-2"></i>
                            <div>
                                <p class="text-sm font-medium">Trend: Profit Margin</p>
                                <p class="text-xs opacity-90">Profit margin at <?= formatPercentage($profit_margin) ?> is healthy</p>
                            </div>
                        </div>
                    </div>
                    <button onclick="generateStrategicReport()"
                        class="w-full mt-4 py-2 bg-white text-blue-600 rounded-lg hover:bg-gray-100 transition-colors text-sm font-medium relative z-10">
                        Generate Full Report
                    </button>
                </div>
            </div>

            <!-- Recent Activity & Export Options -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-8">
                <!-- Recent Activity -->
                <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                    <div class="flex items-center justify-between p-6 border-b">
                        <div class="flex items-center gap-3">
                            <div class="p-2 rounded-lg bg-blue-50">
                                <i class="fas fa-history text-blue-600"></i>
                            </div>
                            <div>
                                <h3 class="font-semibold text-gray-800">Recent Management Activities</h3>
                                <p class="text-sm text-gray-500">Latest management operations</p>
                            </div>
                        </div>
                        <a href="management_activity_log.php"
                            class="text-sm text-blue-600 font-medium hover:text-blue-800">
                            View All <i class="fas fa-arrow-right ml-1"></i>
                        </a>
                    </div>
                    <div class="divide-y">
                        <?php foreach ($recentActivities as $activity): ?>
                                <div class="activity-item p-4">
                                    <div class="flex items-center">
                                        <div class="w-2 h-2 bg-green-500 rounded-full mr-3"></div>
                                        <div class="flex-1">
                                            <p class="font-medium text-gray-800"><?= htmlspecialchars($activity['action'], ENT_QUOTES, 'UTF-8') ?></p>
                                            <p class="text-sm text-gray-500">By <?= htmlspecialchars($activity['user_name'], ENT_QUOTES, 'UTF-8') ?></p>
                                        </div>
                                        <span class="text-xs text-gray-400"><?= htmlspecialchars($activity['created_at'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Export Options -->
                <div class="bg-white rounded-xl border border-gray-200 p-6">
                    <h3 class="font-semibold text-gray-800 mb-4">Management Report Exports</h3>
                    <div class="grid grid-cols-2 gap-4">
                        <button onclick="exportManagementReports('executive_summary')"
                            class="p-4 bg-blue-50 border border-blue-100 rounded-lg hover:bg-blue-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-pdf text-blue-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Executive Summary</span>
                            <span class="text-xs text-gray-500">PDF format</span>
                        </button>
                        <button onclick="exportManagementReports('detailed_analysis')"
                            class="p-4 bg-green-50 border border-green-100 rounded-lg hover:bg-green-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-file-excel text-green-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Detailed Analysis</span>
                            <span class="text-xs text-gray-500">Excel format</span>
                        </button>
                        <button onclick="exportManagementReports('presentation')"
                            class="p-4 bg-purple-50 border border-purple-100 rounded-lg hover:bg-purple-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-presentation text-purple-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Presentation</span>
                            <span class="text-xs text-gray-500">PowerPoint format</span>
                        </button>
                        <button onclick="scheduleManagementReports()"
                            class="p-4 bg-orange-50 border border-orange-100 rounded-lg hover:bg-orange-100 transition-colors flex flex-col items-center">
                            <i class="fas fa-clock text-orange-600 text-2xl mb-2"></i>
                            <span class="text-sm font-medium">Schedule Reports</span>
                            <span class="text-xs text-gray-500">Automated delivery</span>
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Department Drill-down Modal -->
    <div id="departmentModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-4xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Department Performance Details</h3>
                <button onclick="hideDepartmentModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6" id="departmentDetails">
                <!-- Department details will be loaded here -->
            </div>
        </div>
    </div>

    <!-- Forecast Creation Modal -->
    <div id="forecastModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-2xl w-full max-w-2xl mx-4">
            <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">Create New Forecast</h3>
                <button onclick="hideForecastModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6">
                <form id="forecastForm">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Forecast Name</label>
                        <input type="text" name="forecast_name" 
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            placeholder="e.g., Q3 2024 Revenue Forecast" required>
                    </div>
                    <div class="grid grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Forecast Period</label>
                            <select name="forecast_period" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                <option value="monthly">Monthly</option>
                                <option value="quarterly">Quarterly</option>
                                <option value="yearly">Yearly</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Forecast Date</label>
                            <input type="date" name="forecast_date" 
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                required>
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 mt-6">
                        <button type="button" onclick="hideForecastModal()"
                            class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                            Cancel
                        </button>
                        <button type="submit"
                            class="px-6 py-2 bg-gradient-to-r from-green-600 to-emerald-700 text-white rounded-lg hover:opacity-90">
                            Create Forecast
                        </button>
                    </div>
                </form>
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

        // Initialize Charts
        document.addEventListener('DOMContentLoaded', function() {
            // Department Profit Chart
            const deptCtx = document.getElementById('departmentProfitChart').getContext('2d');
            const deptNames = <?= json_encode(array_column(array_slice($departmental_pl_data, 0, 5), 'department_name')) ?>;
            const deptProfits = <?= json_encode(array_column(array_slice($departmental_pl_data, 0, 5), 'net_profit')) ?>;
            
            new Chart(deptCtx, {
                type: 'bar',
                data: {
                    labels: deptNames,
                    datasets: [{
                        label: 'Net Profit',
                        data: deptProfits,
                        backgroundColor: deptProfits.map(p => p >= 0 ? 'rgba(16, 185, 129, 0.7)' : 'rgba(239, 68, 68, 0.7)'),
                        borderColor: deptProfits.map(p => p >= 0 ? 'rgb(16, 185, 129)' : 'rgb(239, 68, 68)'),
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return 'MWK ' + (value / 1000).toFixed(0) + 'K';
                                }
                            }
                        }
                    }
                }
            });

            // Performance Trend Chart
            const trendCtx = document.getElementById('performanceTrendChart').getContext('2d');
            const periods = <?= json_encode(array_column($trend_data, 'period')) ?>;
            const revenues = <?= json_encode(array_column($trend_data, 'revenue')) ?>;
            const expenses = <?= json_encode(array_column($trend_data, 'expenses')) ?>;
            const profits = <?= json_encode(array_column($trend_data, 'net_income')) ?>;
            
            new Chart(trendCtx, {
                type: 'line',
                data: {
                    labels: periods.reverse(),
                    datasets: [
                        {
                            label: 'Revenue',
                            data: revenues.reverse(),
                            borderColor: 'rgb(16, 185, 129)',
                            backgroundColor: 'rgba(16, 185, 129, 0.1)',
                            tension: 0.3
                        },
                        {
                            label: 'Expenses',
                            data: expenses.reverse(),
                            borderColor: 'rgb(239, 68, 68)',
                            backgroundColor: 'rgba(239, 68, 68, 0.1)',
                            tension: 0.3
                        },
                        {
                            label: 'Net Profit',
                            data: profits.reverse(),
                            borderColor: 'rgb(59, 130, 246)',
                            backgroundColor: 'rgba(59, 130, 246, 0.1)',
                            tension: 0.3
                        }
                    ]
                },
                options: {
                    responsive: true,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    scales: {
                        y: {
                            ticks: {
                                callback: function(value) {
                                    return 'MWK ' + (value / 1000).toFixed(0) + 'K';
                                }
                            }
                        }
                    }
                }
            });
        });

        // Handle Management Actions
        function handleManagementAction(reportId, action) {
            const reportNames = {
                'budget_vs_actual': 'Budget vs Actual',
                'departmental_pl': 'Departmental P&L',
                'financial_ratios': 'Financial Ratios',
                'forecast_vs_actual': 'Forecast vs Actual',
                'cost_center_analysis': 'Cost Center Analysis',
                'performance_trends': 'Performance Trends',
                'executive_dashboard': 'Executive Dashboard',
                'strategic_insights': 'Strategic Insights'
            };

            switch (action) {
                case 'analyze':
                    analyzeReport(reportId);
                    break;
                case 'export':
                    exportManagementReport(reportId);
                    break;
                case 'drill':
                    drillDownReport(reportId);
                    break;
                case 'view':
                    window.location.href = `${reportId}.php`;
                    break;
                case 'compare':
                    compareData(reportId);
                    break;
                case 'calculate':
                    calculateMetrics(reportId);
                    break;
                case 'benchmark':
                    benchmarkPerformance(reportId);
                    break;
                case 'update':
                    updateForecast(reportId);
                    break;
                case 'optimize':
                    optimizeCosts(reportId);
                    break;
                case 'forecast':
                    generateForecast(reportId);
                    break;
                case 'share':
                    shareReport(reportId);
                    break;
                case 'generate':
                    generateInsights(reportId);
                    break;
                case 'schedule':
                    scheduleReport(reportId);
                    break;
                default:
                    alert(`Action "${action}" for ${reportNames[reportId]}`);
            }
        }

        // Export Functions
        function exportManagementReport(reportId) {
            alert(`Exporting ${reportId.replace(/_/g, ' ')} report...`);
        }

        function exportBudgetAnalysis() {
            alert('Exporting budget analysis to Excel...');
        }

        function exportDepartmentalPerformance() {
            alert('Exporting departmental performance data...');
        }

        function exportTrendData() {
            alert('Exporting trend data...');
        }

        function exportManagementReports(type) {
            alert(`Exporting ${type.replace(/_/g, ' ')}...`);
        }

        // Department Functions
        function viewDetailedVariance() {
            alert('Opening detailed variance analysis...');
        }

        function viewAllKPIs() {
            window.location.href = 'financial_ratios.php';
        }

        function compareDepartments() {
            alert('Opening department comparison tool...');
        }

        function viewDepartmentDetails(deptCode) {
            document.getElementById('departmentModal').classList.remove('hidden');
            document.getElementById('departmentDetails').innerHTML = `
                <div class="text-center py-8">
                    <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
                    <p class="text-gray-600">Loading department details...</p>
                </div>
            `;
            
            setTimeout(() => {
                document.getElementById('departmentDetails').innerHTML = `
                    <div>
                        <div class="grid grid-cols-2 gap-6 mb-6">
                            <div>
                                <h4 class="text-sm font-medium text-gray-500 mb-1">Department</h4>
                                <p class="text-lg font-semibold">Sales Department</p>
                            </div>
                            <div>
                                <h4 class="text-sm font-medium text-gray-500 mb-1">Manager</h4>
                                <p class="text-lg font-semibold">John Smith</p>
                            </div>
                        </div>
                        
                        <div class="mb-6">
                            <h4 class="text-sm font-medium text-gray-500 mb-1">Performance Summary</h4>
                            <div class="bg-gray-50 rounded-lg p-4">
                                <div class="grid grid-cols-3 gap-4 text-center">
                                    <div>
                                        <div class="text-sm text-gray-600">Total Revenue</div>
                                        <div class="text-lg font-semibold text-green-600">MWK 8,250,000.00</div>
                                    </div>
                                    <div>
                                        <div class="text-sm text-gray-600">Total Expenses</div>
                                        <div class="text-lg font-semibold text-red-600">MWK 5,750,000.00</div>
                                    </div>
                                    <div>
                                        <div class="text-sm text-gray-600">Net Profit</div>
                                        <div class="text-lg font-semibold text-blue-600">MWK 2,500,000.00</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-6">
                            <h4 class="text-sm font-medium text-gray-500 mb-1">Budget Utilization</h4>
                            <div class="space-y-2">
                                <div class="flex justify-between items-center">
                                    <span class="text-sm">Annual Budget</span>
                                    <span class="font-semibold">MWK 6,000,000.00</span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-sm">Actual Spend</span>
                                    <span class="font-semibold">MWK 5,750,000.00</span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-sm">Remaining Budget</span>
                                    <span class="font-semibold text-green-600">MWK 250,000.00</span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="flex justify-end gap-3">
                            <button onclick="exportDepartmentReport('${deptCode}')"
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                Export Report
                            </button>
                            <button onclick="viewDepartmentHistory('${deptCode}')"
                                class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                                View History
                            </button>
                        </div>
                    </div>
                `;
            }, 500);
        }

        function hideDepartmentModal() {
            document.getElementById('departmentModal').classList.add('hidden');
        }

        function exportDepartmentReport(deptCode) {
            alert(`Exporting department ${deptCode} report...`);
        }

        function viewDepartmentHistory(deptCode) {
            alert(`Viewing history for department ${deptCode}...`);
        }

        // Forecast Functions
        function createNewForecast() {
            document.getElementById('forecastModal').classList.remove('hidden');
            // Set default forecast date to next month
            const nextMonth = new Date();
            nextMonth.setMonth(nextMonth.getMonth() + 1);
            document.querySelector('input[name="forecast_date"]').value = nextMonth.toISOString().split('T')[0];
        }

        function hideForecastModal() {
            document.getElementById('forecastModal').classList.add('hidden');
        }

        document.getElementById('forecastForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            
            // Validate CSRF token
            if (formData.get('csrf_token') !== '<?= $_SESSION['csrf_token'] ?>') {
                alert('Security token validation failed');
                return;
            }
            
            alert('Creating new forecast...');
            hideForecastModal();
        });

        // Tools and Actions
        function useManagementTool(toolName) {
            alert(`Launching ${toolName.replace(/_/g, ' ')} tool...`);
        }

        function generateExecutiveSummary() {
            alert('Generating executive summary report...');
        }

        function analyzeReport(reportId) {
            alert(`Analyzing ${reportId.replace(/_/g, ' ')}...`);
        }

        function drillDownReport(reportId) {
            alert(`Drilling down into ${reportId.replace(/_/g, ' ')}...`);
        }

        function compareData(reportId) {
            alert(`Comparing data for ${reportId.replace(/_/g, ' ')}...`);
        }

        function calculateMetrics(reportId) {
            alert(`Calculating metrics for ${reportId.replace(/_/g, ' ')}...`);
        }

        function benchmarkPerformance(reportId) {
            alert(`Benchmarking performance for ${reportId.replace(/_/g, ' ')}...`);
        }

        function updateForecast(reportId) {
            alert(`Updating forecast for ${reportId.replace(/_/g, ' ')}...`);
        }

        function optimizeCosts(reportId) {
            alert(`Optimizing costs for ${reportId.replace(/_/g, ' ')}...`);
        }

        function generateForecast(reportId) {
            alert(`Generating forecast for ${reportId.replace(/_/g, ' ')}...`);
        }

        function shareReport(reportId) {
            alert(`Sharing ${reportId.replace(/_/g, ' ')} report...`);
        }

        function generateInsights(reportId) {
            alert(`Generating insights for ${reportId.replace(/_/g, ' ')}...`);
        }

        function scheduleReport(reportId) {
            alert(`Scheduling ${reportId.replace(/_/g, ' ')} report...`);
        }

        function generateStrategicReport() {
            alert('Generating strategic report with insights...');
        }

        function scheduleManagementReports() {
            alert('Scheduling management reports...');
        }

        // Search functionality
        document.querySelector('input[type="text"]').addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                const searchTerm = this.value.trim();
                if (searchTerm) {
                    alert(`Searching management data for: ${searchTerm}`);
                }
            }
        });

        // Budget variance warning
        function checkBudgetVariance() {
            const variancePercentage = <?= $budget_variance_percentage ?>;
            const overBudgetCount = <?= $over_budget_count ?>;
            
            if (variancePercentage < -10 || overBudgetCount > 5) {
                const warning = document.createElement('div');
                warning.className = 'fixed top-4 right-4 bg-red-500 text-white px-4 py-3 rounded-lg shadow-lg flex items-center z-50';
                warning.innerHTML = `
                    <i class="fas fa-exclamation-circle mr-2"></i>
                    <div>
                        <p class="font-medium">Budget Alert!</p>
                        <p class="text-sm opacity-90">${overBudgetCount} items over budget (${variancePercentage}% variance)</p>
                    </div>
                `;
                document.body.appendChild(warning);
                
                setTimeout(() => {
                    warning.remove();
                }, 15000);
            }
        }

        // Run budget check on page load
        window.addEventListener('load', checkBudgetVariance);

        // Performance score calculation
        function calculatePerformanceScore() {
            const profitMargin = <?= $profit_margin ?>;
            const budgetAchievement = <?= $budget_achievement_rate ?>;
            const revenueGrowth = <?= $revenue_growth ?>;
            
            // Simple weighted score
            const score = (profitMargin * 0.4) + (budgetAchievement * 0.3) + (Math.min(revenueGrowth, 20) * 5 * 0.3);
            const normalizedScore = Math.min(Math.max(score, 0), 100);
            
            if (normalizedScore < 60) {
                const scoreDiv = document.createElement('div');
                scoreDiv.className = 'mt-4 p-4 bg-red-50 border border-red-200 rounded-lg';
                scoreDiv.innerHTML = `
                    <div class="flex items-center">
                        <i class="fas fa-chart-line text-red-600 mr-2"></i>
                        <div>
                            <p class="font-medium text-red-800">Performance Score: ${normalizedScore.toFixed(1)}/100</p>
                            <p class="text-sm text-red-600">Performance needs improvement. Review key metrics.</p>
                        </div>
                    </div>
                `;
                document.querySelector('.mb-8:last-of-type').after(scoreDiv);
            }
        }

        // Run performance calculation
        calculatePerformanceScore();

        // Revenue trend analysis
        function analyzeRevenueTrend() {
            const revenueTrend = <?= json_encode($revenue_trend) ?>;
            if (revenueTrend.length >= 3) {
                const lastThree = revenueTrend.slice(-3).map(t => t.value);
                const avgGrowth = (lastThree[2] - lastThree[0]) / lastThree[0] * 100;
                
                if (avgGrowth < 0) {
                    const trendDiv = document.createElement('div');
                    trendDiv.className = 'mt-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg';
                    trendDiv.innerHTML = `
                        <div class="flex items-center">
                            <i class="fas fa-chart-line-down text-yellow-600 mr-2"></i>
                            <div>
                                <p class="font-medium text-yellow-800">Revenue Trend Alert</p>
                                <p class="text-sm text-yellow-600">Revenue shows negative trend over last 3 periods</p>
                            </div>
                        </div>
                    `;
                    document.querySelector('.mb-8:last-of-type').after(trendDiv);
                }
            }
        }

        // Run trend analysis
        analyzeRevenueTrend();

        // Department performance alerts
        function checkDepartmentPerformance() {
            const deptData = <?= json_encode($departmental_pl_data) ?>;
            const underperformingDepts = deptData.filter(dept => dept.net_profit < 0);
            
            if (underperformingDepts.length > 0) {
                const alertDiv = document.createElement('div');
                alertDiv.className = 'mt-4 p-4 bg-orange-50 border border-orange-200 rounded-lg';
                alertDiv.innerHTML = `
                    <div class="flex items-center">
                        <i class="fas fa-building text-orange-600 mr-2"></i>
                        <div>
                            <p class="font-medium text-orange-800">Department Alert</p>
                            <p class="text-sm text-orange-600">${underperformingDepts.length} department(s) are not profitable</p>
                        </div>
                    </div>
                `;
                document.querySelector('.mb-8:last-of-type').after(alertDiv);
            }
        }

        // Run department check
        checkDepartmentPerformance();

        // Auto-refresh for real-time updates
        function autoRefreshManagementData() {
            setTimeout(() => {
                // Check for new data
                const notification = document.createElement('div');
                notification.className = 'fixed bottom-4 right-4 bg-blue-500 text-white px-4 py-2 rounded-lg shadow-lg flex items-center animate-pulse z-50';
                notification.innerHTML = `
                    <i class="fas fa-sync-alt mr-2"></i>
                    <span>Management data updated. Click to refresh.</span>
                `;
                notification.onclick = () => location.reload();
                document.body.appendChild(notification);
                
                setTimeout(() => {
                    notification.remove();
                }, 5000);
            }, 300000); // 5 minutes
        }

        // Start auto-refresh
        autoRefreshManagementData();
    </script>
</body>
</html>