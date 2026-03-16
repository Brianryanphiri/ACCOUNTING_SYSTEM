<?php
// Petty Cash Helper Functions

function getPettyCashStats($conn, $user_id) {
    $stats = [
        'total_funds' => 0,
        'active_funds' => 0,
        'total_balance' => 0,
        'total_expenses' => 0,
        'pending_approvals' => 0,
        'monthly_spent' => 0
    ];

    // Get fund statistics
    $sql = "SELECT 
            COUNT(*) as total_funds,
            SUM(CASE WHEN pcf.status = 'Active' THEN 1 ELSE 0 END) as active_funds,
            SUM(current_balance) as total_balance
            FROM petty_cash_funds pcf WHERE pcf.user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['total_funds'] = $row['total_funds'] ?? 0;
        $stats['active_funds'] = $row['active_funds'] ?? 0;
        $stats['total_balance'] = $row['total_balance'] ?? 0;
    }
    $stmt->close();

    // Get expense statistics - SPECIFY TABLE ALIASES
    $sql = "SELECT 
            COUNT(*) as total_expenses,
            SUM(CASE WHEN pce.status = 'Pending' THEN 1 ELSE 0 END) as pending_approvals,
            SUM(CASE WHEN MONTH(pce.expense_date) = MONTH(CURDATE()) 
                      AND YEAR(pce.expense_date) = YEAR(CURDATE()) 
                      AND pce.status = 'Approved' THEN pce.amount ELSE 0 END) as monthly_spent
            FROM petty_cash_expenses pce
            JOIN petty_cash_funds pcf ON pce.fund_id = pcf.id
            WHERE pcf.user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['total_expenses'] = $row['total_expenses'] ?? 0;
        $stats['pending_approvals'] = $row['pending_approvals'] ?? 0;
        $stats['monthly_spent'] = $row['monthly_spent'] ?? 0;
    }
    $stmt->close();

    return $stats;
}

function getActiveFunds($conn, $user_id, $limit = 10) {
    $funds = [];
    $sql = "SELECT pcf.*, 
            CONCAT(e.first_name, ' ', e.last_name) as manager_name
            FROM petty_cash_funds pcf
            LEFT JOIN employees e ON pcf.fund_manager = e.id
            WHERE pcf.user_id = ? AND pcf.status = 'Active'
            ORDER BY pcf.created_at DESC
            LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $user_id, $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $funds[] = $row;
    }
    $stmt->close();
    return $funds;
}

function getRecentExpenses($conn, $user_id, $limit = 10) {
    $expenses = [];
    $sql = "SELECT pce.*, pcf.fund_name
            FROM petty_cash_expenses pce
            JOIN petty_cash_funds pcf ON pce.fund_id = pcf.id
            WHERE pcf.user_id = ?
            ORDER BY pce.expense_date DESC, pce.created_at DESC
            LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $user_id, $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $expenses[] = $row;
    }
    $stmt->close();
    return $expenses;
}

function getPendingApprovals($conn, $user_id) {
    $approvals = [];
    
    // Get pending expenses
    $sql = "SELECT pce.id, pce.description, pce.amount, pce.expense_date, 'expense' as type, pcf.fund_name
            FROM petty_cash_expenses pce
            JOIN petty_cash_funds pcf ON pce.fund_id = pcf.id
            WHERE pcf.user_id = ? AND pce.status = 'Pending'";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $approvals[] = $row;
    }
    $stmt->close();

    // Get pending replenishments
    $sql = "SELECT pcr.id, pcr.reason as description, pcr.amount, pcr.request_date, 'replenishment' as type, pcf.fund_name
            FROM petty_cash_replenishments pcr
            JOIN petty_cash_funds pcf ON pcr.fund_id = pcf.id
            WHERE pcf.user_id = ? AND pcr.status = 'Pending'";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $approvals[] = $row;
    }
    $stmt->close();

    return $approvals;
}

function generateFundCode($conn, $user_id) {
    $prefix = "PCF";
    $year = date('Y');
    $month = date('m');
    
    $sql = "SELECT COUNT(*) as count FROM petty_cash_funds 
            WHERE user_id = ? AND YEAR(created_at) = ? AND MONTH(created_at) = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $user_id, $year, $month);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    
    $sequence = ($row['count'] ?? 0) + 1;
    return sprintf("%s-%s%s-%04d", $prefix, $year, $month, $sequence);
}

function generateExpenseNumber($conn, $fund_id) {
    $prefix = "PCE";
    $year = date('Y');
    $month = date('m');
    
    $sql = "SELECT COUNT(*) as count FROM petty_cash_expenses 
            WHERE fund_id = ? AND YEAR(created_at) = ? AND MONTH(created_at) = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $fund_id, $year, $month);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    
    $sequence = ($row['count'] ?? 0) + 1;
    return sprintf("%s-%s%s-%04d", $prefix, $year, $month, $sequence);
}

function recordAuditLog($conn, $fund_id, $action_type, $description, $amount, $performed_by, $ip_address = null) {
    $sql = "INSERT INTO petty_cash_audit_log (fund_id, action_type, description, amount, performed_by, ip_address) 
            VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("issdis", $fund_id, $action_type, $description, $amount, $performed_by, $ip_address);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

// Additional helper functions
function getFundById($conn, $fund_id, $user_id) {
    $sql = "SELECT pcf.*, 
            CONCAT(e.first_name, ' ', e.last_name) as manager_name,
            ca.account_number, ca.account_name
            FROM petty_cash_funds pcf
            LEFT JOIN employees e ON pcf.fund_manager = e.id
            LEFT JOIN chart_of_accounts ca ON pcf.gl_account_id = ca.id
            WHERE pcf.id = ? AND pcf.user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $fund_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $fund = $result->fetch_assoc();
    $stmt->close();
    return $fund;
}

function getExpenseById($conn, $expense_id, $user_id) {
    $sql = "SELECT pce.*, pcf.fund_name, pcf.user_id,
            CONCAT(e.first_name, ' ', e.last_name) as spender_name,
            CONCAT(u.first_name, ' ', u.last_name) as approver_name
            FROM petty_cash_expenses pce
            JOIN petty_cash_funds pcf ON pce.fund_id = pcf.id
            LEFT JOIN employees e ON pce.spent_by = e.id
            LEFT JOIN users u ON pce.approved_by = u.id
            WHERE pce.id = ? AND pcf.user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $expense_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $expense = $result->fetch_assoc();
    $stmt->close();
    return $expense;
}

function updateFundBalance($conn, $fund_id, $amount, $is_expense = true) {
    $operator = $is_expense ? '-' : '+';
    $sql = "UPDATE petty_cash_funds 
            SET current_balance = current_balance $operator ?
            WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("di", $amount, $fund_id);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

function getFundExpenses($conn, $fund_id, $user_id, $status = null) {
    $expenses = [];
    $sql = "SELECT pce.*, 
            CONCAT(e.first_name, ' ', e.last_name) as spender_name
            FROM petty_cash_expenses pce
            JOIN petty_cash_funds pcf ON pce.fund_id = pcf.id
            LEFT JOIN employees e ON pce.spent_by = e.id
            WHERE pce.fund_id = ? AND pcf.user_id = ?";
    
    if ($status) {
        $sql .= " AND pce.status = ?";
    }
    
    $sql .= " ORDER BY pce.expense_date DESC";
    
    $stmt = $conn->prepare($sql);
    
    if ($status) {
        $stmt->bind_param("is", $fund_id, $user_id, $status);
    } else {
        $stmt->bind_param("ii", $fund_id, $user_id);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $expenses[] = $row;
    }
    $stmt->close();
    return $expenses;
}

function getFundReplenishments($conn, $fund_id, $user_id, $status = null) {
    $replenishments = [];
    $sql = "SELECT pcr.*,
            CONCAT(u.first_name, ' ', u.last_name) as requester_name,
            CONCAT(au.first_name, ' ', au.last_name) as approver_name,
            CONCAT(pu.first_name, ' ', pu.last_name) as payer_name
            FROM petty_cash_replenishments pcr
            JOIN petty_cash_funds pcf ON pcr.fund_id = pcf.id
            LEFT JOIN users u ON pcr.requested_by = u.id
            LEFT JOIN users au ON pcr.approved_by = au.id
            LEFT JOIN users pu ON pcr.paid_by = pu.id
            WHERE pcr.fund_id = ? AND pcf.user_id = ?";
    
    if ($status) {
        $sql .= " AND pcr.status = ?";
    }
    
    $sql .= " ORDER BY pcr.request_date DESC";
    
    $stmt = $conn->prepare($sql);
    
    if ($status) {
        $stmt->bind_param("is", $fund_id, $user_id, $status);
    } else {
        $stmt->bind_param("ii", $fund_id, $user_id);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $replenishments[] = $row;
    }
    $stmt->close();
    return $replenishments;
}

function getMonthlyExpenseTrend($conn, $user_id, $months = 6) {
    $trend = [];
    $sql = "SELECT 
            DATE_FORMAT(pce.expense_date, '%Y-%m') as month,
            SUM(pce.amount) as total_spent
            FROM petty_cash_expenses pce
            JOIN petty_cash_funds pcf ON pce.fund_id = pcf.id
            WHERE pcf.user_id = ? 
            AND pce.status = 'Approved'
            AND pce.expense_date >= DATE_SUB(CURDATE(), INTERVAL ? MONTH)
            GROUP BY DATE_FORMAT(pce.expense_date, '%Y-%m')
            ORDER BY month DESC
            LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $user_id, $months, $months);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $trend[] = $row;
    }
    $stmt->close();
    return $trend;
}

function getCategoryBreakdown($conn, $user_id) {
    $breakdown = [];
    $sql = "SELECT 
            pce.category,
            COUNT(*) as count,
            SUM(pce.amount) as total_amount
            FROM petty_cash_expenses pce
            JOIN petty_cash_funds pcf ON pce.fund_id = pcf.id
            WHERE pcf.user_id = ? AND pce.status = 'Approved'
            GROUP BY pce.category
            ORDER BY total_amount DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $breakdown[] = $row;
    }
    $stmt->close();
    return $breakdown;
}

// Function to check if user has permission to approve
function canApproveExpense($conn, $user_id, $expense_id) {
    $sql = "SELECT pcf.id 
            FROM petty_cash_expenses pce
            JOIN petty_cash_funds pcf ON pce.fund_id = pcf.id
            WHERE pce.id = ? AND pce.status = 'Pending'
            AND (pcf.fund_manager = ? OR EXISTS (
                SELECT 1 FROM users u 
                WHERE u.id = ? AND u.role IN ('Admin', 'Manager')
            ))";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $expense_id, $user_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $can_approve = $result->num_rows > 0;
    $stmt->close();
    return $can_approve;
}
?>