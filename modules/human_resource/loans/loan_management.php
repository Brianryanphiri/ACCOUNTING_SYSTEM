<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

// Get user information
$user_id = $_SESSION['user_id'];

// First, let's create the loan_payments table if it doesn't exist
try {
    $check_table = $conn->query("SHOW TABLES LIKE 'loan_payments'");
    if ($check_table->num_rows == 0) {
        $create_table = "
            CREATE TABLE loan_payments (
                id INT PRIMARY KEY AUTO_INCREMENT,
                loan_id INT NOT NULL,
                payment_date DATE NOT NULL,
                amount DECIMAL(15,2) NOT NULL,
                payment_method VARCHAR(50) NOT NULL,
                reference_number VARCHAR(100),
                notes TEXT,
                recorded_by INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (loan_id) REFERENCES employee_loans(id) ON DELETE CASCADE,
                FOREIGN KEY (recorded_by) REFERENCES users(id)
            )
        ";
        $conn->query($create_table);
    }
} catch (Exception $e) {
    // Table might already exist or there's permission issue
    error_log("Table creation check: " . $e->getMessage());
}

// Get statistics for active loans
try {
    // Total active loans statistics
    $stats_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_active_loans,
            SUM(balance) as total_outstanding,
            SUM(monthly_installment) as monthly_collection,
            AVG(balance) as avg_balance,
            SUM(CASE WHEN balance <= (total_amount * 0.1) THEN 1 ELSE 0 END) as near_completion,
            SUM(CASE WHEN DATEDIFF(CURDATE(), loan_date) > (repayment_months * 30) THEN 1 ELSE 0 END) as overdue_loans
        FROM employee_loans 
        WHERE status = 'Active'
    ");
    $stats_stmt->execute();
    $stats = $stats_stmt->get_result()->fetch_assoc();
    
    // Get active loans with employee details
    $loans_stmt = $conn->prepare("
        SELECT 
            el.*,
            e.employee_code,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            e.department_id,
            d.department_name,
            e.basic_salary,
            (
                SELECT SUM(amount) 
                FROM loan_payments 
                WHERE loan_id = el.id
            ) as total_paid,
            (
                SELECT payment_date 
                FROM loan_payments 
                WHERE loan_id = el.id 
                ORDER BY payment_date DESC 
                LIMIT 1
            ) as last_payment_date
        FROM employee_loans el
        JOIN employees e ON el.employee_id = e.id
        LEFT JOIN departments d ON e.department_id = d.id
        WHERE el.status = 'Active'
        ORDER BY el.balance DESC
    ");
    $loans_stmt->execute();
    $active_loans = $loans_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // Get recent payments
    $payments_stmt = $conn->prepare("
        SELECT 
            lp.*,
            el.loan_type,
            e.employee_code,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            u.username as recorded_by_name
        FROM loan_payments lp
        JOIN employee_loans el ON lp.loan_id = el.id
        JOIN employees e ON el.employee_id = e.id
        JOIN users u ON lp.recorded_by = u.id
        ORDER BY lp.payment_date DESC, lp.created_at DESC
        LIMIT 10
    ");
    $payments_stmt->execute();
    $recent_payments = $payments_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // Get monthly collection data for chart
    $monthly_stmt = $conn->prepare("
        SELECT 
            DATE_FORMAT(payment_date, '%Y-%m') as month,
            SUM(amount) as total_collected
        FROM loan_payments
        WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(payment_date, '%Y-%m')
        ORDER BY month
    ");
    $monthly_stmt->execute();
    $monthly_collection = $monthly_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
} catch (Exception $e) {
    $error = "Error fetching data: " . $e->getMessage();
    error_log($error);
    $stats = [];
    $active_loans = [];
    $recent_payments = [];
    $monthly_collection = [];
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['record_payment'])) {
        $loan_id = intval($_POST['loan_id']);
        $payment_date = $_POST['payment_date'];
        $amount = floatval($_POST['amount']);
        $payment_method = $_POST['payment_method'];
        $reference_number = $_POST['reference_number'] ?? '';
        $notes = $_POST['notes'] ?? '';
        
        try {
            // Start transaction
            $conn->begin_transaction();
            
            // Insert payment record
            $payment_stmt = $conn->prepare("
                INSERT INTO loan_payments 
                (loan_id, payment_date, amount, payment_method, reference_number, notes, recorded_by)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $payment_stmt->bind_param("isdsssi", 
                $loan_id, $payment_date, $amount, $payment_method, $reference_number, $notes, $user_id
            );
            $payment_stmt->execute();
            
            // Update loan balance
            $update_stmt = $conn->prepare("
                UPDATE employee_loans 
                SET balance = balance - ? 
                WHERE id = ?
            ");
            $update_stmt->bind_param("di", $amount, $loan_id);
            $update_stmt->execute();
            
            // Check if loan is fully paid
            $check_stmt = $conn->prepare("
                SELECT balance FROM employee_loans WHERE id = ?
            ");
            $check_stmt->bind_param("i", $loan_id);
            $check_stmt->execute();
            $loan_balance = $check_stmt->get_result()->fetch_assoc()['balance'];
            
            if ($loan_balance <= 0) {
                $complete_stmt = $conn->prepare("
                    UPDATE employee_loans 
                    SET status = 'Paid', 
                        balance = 0,
                        completed_date = CURDATE()
                    WHERE id = ?
                ");
                $complete_stmt->bind_param("i", $loan_id);
                $complete_stmt->execute();
            }
            
            $conn->commit();
            
            $success = "Payment recorded successfully!";
            // Refresh page
            header("Location: loan_management.php?success=payment_recorded");
            exit;
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Failed to record payment: " . $e->getMessage();
            error_log("Payment error: " . $e->getMessage());
        }
    }
    
    if (isset($_POST['bulk_payment'])) {
        // Handle bulk payment processing (for payroll integration)
        $payment_date = $_POST['bulk_payment_date'];
        $payment_method = 'Payroll Deduction';
        
        try {
            $conn->begin_transaction();
            
            foreach ($active_loans as $loan) {
                $payment_amount = $loan['monthly_installment'];
                
                // Insert payment
                $payment_stmt = $conn->prepare("
                    INSERT INTO loan_payments 
                    (loan_id, payment_date, amount, payment_method, reference_number, recorded_by)
                    VALUES (?, ?, ?, ?, 'BULK-' . DATE_FORMAT(?, '%Y%m'), ?)
                ");
                $ref = 'BULK-' . date('Ym', strtotime($payment_date));
                $payment_stmt->bind_param("isdssi", 
                    $loan['id'], $payment_date, $payment_amount, $payment_method, $ref, $user_id
                );
                $payment_stmt->execute();
                
                // Update balance
                $update_stmt = $conn->prepare("
                    UPDATE employee_loans 
                    SET balance = balance - ? 
                    WHERE id = ?
                ");
                $update_stmt->bind_param("di", $payment_amount, $loan['id']);
                $update_stmt->execute();
                
                // Check if fully paid
                $check_stmt = $conn->prepare("
                    SELECT balance FROM employee_loans WHERE id = ?
                ");
                $check_stmt->bind_param("i", $loan['id']);
                $check_stmt->execute();
                $loan_balance = $check_stmt->get_result()->fetch_assoc()['balance'];
                
                if ($loan_balance <= 0) {
                    $complete_stmt = $conn->prepare("
                        UPDATE employee_loans 
                        SET status = 'Paid', 
                            balance = 0,
                            completed_date = CURDATE()
                        WHERE id = ?
                    ");
                    $complete_stmt->bind_param("i", $loan['id']);
                    $complete_stmt->execute();
                }
            }
            
            $conn->commit();
            $success = "Bulk payroll payments processed successfully!";
            header("Location: loan_management.php?success=bulk_payment_processed");
            exit;
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Failed to process bulk payments: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['export_data'])) {
        // Export data to CSV
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="loan_repayments_' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        
        // Write headers
        fputcsv($output, ['Loan ID', 'Employee', 'Loan Type', 'Total Amount', 'Balance', 'Monthly Payment', 'Last Payment', 'Status']);
        
        // Write data
        foreach ($active_loans as $loan) {
            $status = $loan['balance'] <= 0 ? 'Paid' : 'Active';
            fputcsv($output, [
                $loan['id'],
                $loan['employee_name'],
                $loan['loan_type'],
                $loan['total_amount'],
                $loan['balance'],
                $loan['monthly_installment'],
                $loan['last_payment_date'] ?? 'No payments',
                $status
            ]);
        }
        
        fclose($output);
        exit;
    }
}

$page_title = "Loan Management - AccuFlow";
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
    
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
        }

        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
            border-radius: 0 16px 0 0;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        .loan-row {
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }

        .loan-row:hover {
            background: #f8fafc;
            border-left-color: #667eea;
        }

        .loan-row.overdue {
            border-left-color: #ef4444;
            background: #fef2f2;
        }

        .loan-row.near-completion {
            border-left-color: #10b981;
            background: #f0fdf4;
        }

        .payment-method-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }

        .badge-payroll { background: #dbeafe; color: #1e40af; }
        .badge-cash { background: #dcfce7; color: #166534; }
        .badge-bank { background: #fef3c7; color: #92400e; }
        .badge-mobile { background: #f3e8ff; color: #6b21a8; }

        .progress-bar {
            height: 8px;
            background: #e5e7eb;
            border-radius: 4px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
            border-radius: 4px;
            transition: width 0.5s ease;
        }

        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }

        .modal-content {
            background: white;
            border-radius: 20px;
            padding: 32px;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .input-group {
            margin-bottom: 20px;
        }

        .input-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #374151;
        }

        .input-group input,
        .input-group select,
        .input-group textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
        }

        .input-group input:focus,
        .input-group select:focus,
        .input-group textarea:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
            outline: none;
        }

        .btn {
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s ease;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border: none;
        }

        .btn-danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            border: none;
        }

        .btn-secondary {
            background: #6b7280;
            color: white;
            border: none;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
            opacity: 0.95;
        }

        .section-title {
            font-size: 20px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .section-title i {
            color: #667eea;
            font-size: 24px;
        }
    </style>
</head>

<body class="p-6">
    <div class="max-w-7xl mx-auto">
        <!-- Header -->
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-money-check-alt text-blue-600 mr-3"></i>Loan Repayment Management
                </h1>
                <p class="text-gray-600">Manage active loans, record payments, and track collections</p>
            </div>
            <div class="flex gap-3 mt-4 md:mt-0">
                <a href="loan_applications.php" 
                   class="btn btn-secondary">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Loans
                </a>
                <button onclick="openPaymentModal()" 
                        class="btn btn-primary">
                    <i class="fas fa-plus-circle mr-2"></i> Record Payment
                </button>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if (isset($_GET['success'])): ?>
            <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-check-circle text-green-600 mr-3"></i>
                    <p class="text-green-700 font-medium">
                        <?php
                        switch ($_GET['success']) {
                            case 'payment_recorded':
                                echo 'Payment recorded successfully!';
                                break;
                            case 'bulk_payment_processed':
                                echo 'Bulk payroll payments processed successfully!';
                                break;
                            default:
                                echo 'Action completed successfully!';
                        }
                        ?>
                    </p>
                </div>
            </div>
        <?php endif; ?>

        <?php if (isset($error)): ?>
            <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-red-600 mr-3"></i>
                    <p class="text-red-700 font-medium"><?= htmlspecialchars($error) ?></p>
                </div>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="stat-card">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Active Loans</p>
                        <p class="text-2xl font-bold text-gray-800">
                            <?= $stats['total_active_loans'] ?? 0 ?>
                        </p>
                    </div>
                    <div class="w-12 h-12 rounded-lg bg-blue-100 flex items-center justify-center">
                        <i class="fas fa-file-invoice-dollar text-blue-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-xs text-gray-500">
                        <i class="fas fa-chart-line mr-1"></i>
                        <?= $stats['near_completion'] ?? 0 ?> near completion
                    </p>
                </div>
            </div>

            <div class="stat-card">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Total Outstanding</p>
                        <p class="text-2xl font-bold text-gray-800">
                            MWK <?= number_format($stats['total_outstanding'] ?? 0, 2) ?>
                        </p>
                    </div>
                    <div class="w-12 h-12 rounded-lg bg-green-100 flex items-center justify-center">
                        <i class="fas fa-money-bill-wave text-green-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-xs text-gray-500">
                        <i class="fas fa-exclamation-triangle mr-1"></i>
                        <?= $stats['overdue_loans'] ?? 0 ?> overdue loans
                    </p>
                </div>
            </div>

            <div class="stat-card">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Monthly Collection</p>
                        <p class="text-2xl font-bold text-gray-800">
                            MWK <?= number_format($stats['monthly_collection'] ?? 0, 2) ?>
                        </p>
                    </div>
                    <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center">
                        <i class="fas fa-calendar-alt text-purple-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-xs text-gray-500">
                        <i class="fas fa-chart-bar mr-1"></i>
                        Average: MWK <?= number_format($stats['avg_balance'] ?? 0, 2) ?>
                    </p>
                </div>
            </div>

            <div class="stat-card">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">Collection Rate</p>
                        <p class="text-2xl font-bold text-gray-800">
                            <?php
                            $total_expected = ($stats['monthly_collection'] ?? 0) * 12;
                            $collection_rate = $total_expected > 0 ? 
                                round((($stats['total_outstanding'] ?? 0) / $total_expected) * 100, 1) : 0;
                            echo $collection_rate . '%';
                            ?>
                        </p>
                    </div>
                    <div class="w-12 h-12 rounded-lg bg-orange-100 flex items-center justify-center">
                        <i class="fas fa-percentage text-orange-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: <?= $collection_rate ?>%"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
            <!-- Left Column: Active Loans List -->
            <div class="lg:col-span-2">
                <div class="bg-white rounded-xl shadow-lg p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div class="section-title">
                            <i class="fas fa-list"></i>
                            Active Loans
                        </div>
                        <div class="flex gap-3">
                            <form method="POST" class="inline">
                                <button type="submit" name="export_data" 
                                        class="btn btn-secondary text-sm">
                                    <i class="fas fa-download mr-2"></i> Export
                                </button>
                            </form>
                            <button onclick="openBulkPaymentModal()" 
                                    class="btn btn-success text-sm">
                                <i class="fas fa-bolt mr-2"></i> Bulk Payroll
                            </button>
                        </div>
                    </div>

                    <!-- Search and Filters -->
                    <div class="mb-6 grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <input type="text" id="searchLoans" 
                                   placeholder="Search employees..." 
                                   class="w-full p-3 border border-gray-300 rounded-lg">
                        </div>
                        <div>
                            <select id="filterDepartment" class="w-full p-3 border border-gray-300 rounded-lg">
                                <option value="">All Departments</option>
                                <option value="HR">HR</option>
                                <option value="Finance">Finance</option>
                                <option value="IT">IT</option>
                            </select>
                        </div>
                        <div>
                            <select id="filterStatus" class="w-full p-3 border border-gray-300 rounded-lg">
                                <option value="">All Status</option>
                                <option value="active">Active</option>
                                <option value="overdue">Overdue</option>
                                <option value="near">Near Completion</option>
                            </select>
                        </div>
                    </div>

                    <!-- Loans Table -->
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Employee</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Loan Type</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Balance</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Monthly</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Progress</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($active_loans)): ?>
                                    <tr>
                                        <td colspan="6" class="px-4 py-8 text-center text-gray-500">
                                            <i class="fas fa-inbox text-3xl mb-2 block text-gray-300"></i>
                                            <p>No active loans found</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($active_loans as $loan): ?>
                                        <?php
                                        // Determine row class
                                        $row_class = 'loan-row';
                                        $progress = (($loan['total_amount'] - $loan['balance']) / $loan['total_amount']) * 100;
                                        
                                        if ($loan['balance'] <= ($loan['total_amount'] * 0.1)) {
                                            $row_class .= ' near-completion';
                                        }
                                        
                                        // Check if overdue (more than repayment period)
                                        $loan_date = new DateTime($loan['loan_date']);
                                        $due_date = clone $loan_date;
                                        $due_date->modify('+' . $loan['repayment_months'] . ' months');
                                        $today = new DateTime();
                                        
                                        if ($today > $due_date && $loan['balance'] > 0) {
                                            $row_class .= ' overdue';
                                        }
                                        ?>
                                        <tr class="<?= $row_class ?>">
                                            <td class="px-4 py-3">
                                                <div class="flex items-center">
                                                    <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                                                        <i class="fas fa-user text-blue-600"></i>
                                                    </div>
                                                    <div>
                                                        <div class="font-medium text-gray-800"><?= htmlspecialchars($loan['employee_name']) ?></div>
                                                        <div class="text-xs text-gray-500"><?= htmlspecialchars($loan['employee_code']) ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="text-sm text-gray-800"><?= htmlspecialchars($loan['loan_type']) ?></div>
                                                <div class="text-xs text-gray-500"><?= htmlspecialchars($loan['department_name'] ?? 'N/A') ?></div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="font-bold text-gray-800">
                                                    MWK <?= number_format($loan['balance'], 2) ?>
                                                </div>
                                                <div class="text-xs text-gray-500">
                                                    Total: MWK <?= number_format($loan['total_amount'], 2) ?>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="font-medium text-blue-600">
                                                    MWK <?= number_format($loan['monthly_installment'], 2) ?>
                                                </div>
                                                <div class="text-xs text-gray-500">
                                                    <?php if ($loan['last_payment_date']): ?>
                                                        Last: <?= date('M d', strtotime($loan['last_payment_date'])) ?>
                                                    <?php else: ?>
                                                        No payments
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="w-32">
                                                    <div class="progress-bar mb-1">
                                                        <div class="progress-fill" style="width: <?= $progress ?>%"></div>
                                                    </div>
                                                    <div class="text-xs text-gray-500 text-right">
                                                        <?= round($progress, 1) ?>%
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="flex gap-2">
                                                    <button onclick="recordPaymentForLoan(<?= $loan['id'] ?>, '<?= htmlspecialchars($loan['employee_name']) ?>', <?= $loan['monthly_installment'] ?>)"
                                                            class="px-3 py-1 bg-green-100 text-green-700 rounded-lg text-sm hover:bg-green-200 transition-colors">
                                                        <i class="fas fa-money-bill-wave mr-1"></i> Pay
                                                    </button>
                                                    <a href="loan_details.php?id=<?= $loan['id'] ?>"
                                                       class="px-3 py-1 bg-blue-100 text-blue-700 rounded-lg text-sm hover:bg-blue-200 transition-colors">
                                                        <i class="fas fa-eye mr-1"></i> View
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Right Column: Recent Payments & Chart -->
            <div class="space-y-6">
                <!-- Recent Payments -->
                <div class="bg-white rounded-xl shadow-lg p-6">
                    <div class="section-title">
                        <i class="fas fa-history"></i>
                        Recent Payments
                    </div>
                    
                    <div class="space-y-4">
                        <?php if (empty($recent_payments)): ?>
                            <p class="text-gray-500 text-center py-4">No recent payments</p>
                        <?php else: ?>
                            <?php foreach ($recent_payments as $payment): ?>
                                <div class="p-3 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">
                                    <div class="flex justify-between items-start mb-2">
                                        <div>
                                            <div class="font-medium text-gray-800">
                                                <?= htmlspecialchars($payment['employee_name']) ?>
                                            </div>
                                            <div class="text-xs text-gray-500">
                                                <?= date('M d, Y', strtotime($payment['payment_date'])) ?>
                                            </div>
                                        </div>
                                        <span class="font-bold text-green-600">
                                            MWK <?= number_format($payment['amount'], 2) ?>
                                        </span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="payment-method-badge badge-<?= strtolower(str_replace(' ', '-', $payment['payment_method'])) ?>">
                                            <?= htmlspecialchars($payment['payment_method']) ?>
                                        </span>
                                        <div class="text-xs text-gray-500">
                                            By: <?= htmlspecialchars($payment['recorded_by_name']) ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Collection Chart -->
                <div class="bg-white rounded-xl shadow-lg p-6">
                    <div class="section-title">
                        <i class="fas fa-chart-line"></i>
                        Collection Trend
                    </div>
                    <div class="h-64">
                        <canvas id="collectionChart"></canvas>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="bg-gradient-to-br from-blue-500 to-purple-600 rounded-xl shadow-lg p-6 text-white">
                    <div class="section-title text-white">
                        <i class="fas fa-bolt"></i>
                        Quick Actions
                    </div>
                    <div class="space-y-3">
                        <button onclick="openPaymentModal()"
                                class="w-full p-3 bg-white/10 hover:bg-white/20 rounded-lg transition-colors text-left flex items-center">
                            <div class="w-10 h-10 rounded-lg bg-white/20 flex items-center justify-center mr-3">
                                <i class="fas fa-plus-circle"></i>
                            </div>
                            <div>
                                <div class="font-medium">Record Payment</div>
                                <div class="text-sm opacity-80">Enter manual payment</div>
                            </div>
                        </button>
                        
                        <button onclick="openBulkPaymentModal()"
                                class="w-full p-3 bg-white/10 hover:bg-white/20 rounded-lg transition-colors text-left flex items-center">
                            <div class="w-10 h-10 rounded-lg bg-white/20 flex items-center justify-center mr-3">
                                <i class="fas fa-bolt"></i>
                            </div>
                            <div>
                                <div class="font-medium">Process Payroll</div>
                                <div class="text-sm opacity-80">Bulk monthly deductions</div>
                            </div>
                        </button>
                        
                        <a href="generate_loan_report.php"
                           class="w-full p-3 bg-white/10 hover:bg-white/20 rounded-lg transition-colors text-left flex items-center">
                            <div class="w-10 h-10 rounded-lg bg-white/20 flex items-center justify-center mr-3">
                                <i class="fas fa-chart-bar"></i>
                            </div>
                            <div>
                                <div class="font-medium">Generate Report</div>
                                <div class="text-sm opacity-80">Monthly analysis</div>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Modal -->
    <div id="paymentModal" class="modal-overlay">
        <div class="modal-content">
            <div class="flex items-center justify-between mb-6">
                <h2 class="text-2xl font-bold text-gray-800 flex items-center">
                    <i class="fas fa-money-check-alt text-green-600 mr-3"></i>Record Loan Payment
                </h2>
                <button onclick="closePaymentModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <form id="paymentForm" method="POST">
                <input type="hidden" id="loan_id_input" name="loan_id">
                
                <div class="input-group">
                    <label for="employee_name">Employee</label>
                    <input type="text" id="employee_name" readonly class="bg-gray-50">
                </div>
                
                <div class="grid grid-cols-2 gap-4">
                    <div class="input-group">
                        <label for="payment_date">Payment Date *</label>
                        <input type="date" id="payment_date" name="payment_date" required 
                               value="<?= date('Y-m-d') ?>">
                    </div>
                    
                    <div class="input-group">
                        <label for="amount">Amount (MWK) *</label>
                        <input type="number" id="amount" name="amount" required step="0.01" min="0.01">
                    </div>
                </div>
                
                <div class="input-group">
                    <label for="payment_method">Payment Method *</label>
                    <select id="payment_method" name="payment_method" required>
                        <option value="">Select Method</option>
                        <option value="Cash">Cash</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="Mobile Money">Mobile Money</option>
                        <option value="Payroll Deduction">Payroll Deduction</option>
                        <option value="Check">Check</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                
                <div class="grid grid-cols-2 gap-4">
                    <div class="input-group">
                        <label for="reference_number">Reference Number</label>
                        <input type="text" id="reference_number" name="reference_number" 
                               placeholder="e.g., TRX-123456">
                    </div>
                    
                    <div class="input-group">
                        <label for="suggested_amount">Suggested Amount</label>
                        <input type="number" id="suggested_amount" readonly class="bg-gray-50">
                    </div>
                </div>
                
                <div class="input-group">
                    <label for="notes">Notes (Optional)</label>
                    <textarea id="notes" name="notes" rows="2" 
                              placeholder="Payment details or comments"></textarea>
                </div>
                
                <div class="flex justify-end gap-4 pt-6 border-t">
                    <button type="button" onclick="closePaymentModal()"
                            class="btn btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" name="record_payment"
                            class="btn btn-success">
                        <i class="fas fa-check mr-2"></i> Record Payment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bulk Payment Modal -->
    <div id="bulkPaymentModal" class="modal-overlay">
        <div class="modal-content">
            <div class="flex items-center justify-between mb-6">
                <h2 class="text-2xl font-bold text-gray-800 flex items-center">
                    <i class="fas fa-bolt text-orange-600 mr-3"></i>Process Payroll Deductions
                </h2>
                <button onclick="closeBulkPaymentModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <form id="bulkPaymentForm" method="POST">
                <div class="mb-6 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                    <div class="flex items-start">
                        <i class="fas fa-exclamation-triangle text-yellow-600 mr-3 mt-1"></i>
                        <div>
                            <h4 class="font-semibold text-gray-700 mb-1">Important Notice</h4>
                            <p class="text-sm text-gray-600">
                                This will process monthly deductions for ALL active loans. 
                                Each loan will be deducted its monthly installment amount.
                            </p>
                        </div>
                    </div>
                </div>
                
                <div class="input-group">
                    <label for="bulk_payment_date">Deduction Date *</label>
                    <input type="date" id="bulk_payment_date" name="bulk_payment_date" required 
                           value="<?= date('Y-m-d') ?>">
                </div>
                
                <div class="mb-6">
                    <h4 class="font-semibold text-gray-700 mb-3">Summary</h4>
                    <div class="space-y-2">
                        <div class="flex justify-between">
                            <span class="text-gray-600">Total Active Loans:</span>
                            <span class="font-medium"><?= $stats['total_active_loans'] ?? 0 ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">Total Monthly Collection:</span>
                            <span class="font-medium text-green-600">
                                MWK <?= number_format($stats['monthly_collection'] ?? 0, 2) ?>
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">Loans Near Completion:</span>
                            <span class="font-medium"><?= $stats['near_completion'] ?? 0 ?></span>
                        </div>
                    </div>
                </div>
                
                <div class="flex justify-end gap-4 pt-6 border-t">
                    <button type="button" onclick="closeBulkPaymentModal()"
                            class="btn btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" name="bulk_payment"
                            class="btn btn-success">
                        <i class="fas fa-bolt mr-2"></i> Process Deductions
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Modal functions
        function openPaymentModal() {
            document.getElementById('paymentModal').style.display = 'flex';
        }

        function closePaymentModal() {
            document.getElementById('paymentModal').style.display = 'none';
            resetPaymentForm();
        }

        function openBulkPaymentModal() {
            document.getElementById('bulkPaymentModal').style.display = 'flex';
        }

        function closeBulkPaymentModal() {
            document.getElementById('bulkPaymentModal').style.display = 'none';
        }

        function recordPaymentForLoan(loanId, employeeName, suggestedAmount) {
            document.getElementById('loan_id_input').value = loanId;
            document.getElementById('employee_name').value = employeeName;
            document.getElementById('suggested_amount').value = suggestedAmount.toFixed(2);
            document.getElementById('amount').value = suggestedAmount.toFixed(2);
            document.getElementById('amount').focus();
            openPaymentModal();
        }

        function resetPaymentForm() {
            document.getElementById('paymentForm').reset();
            document.getElementById('loan_id_input').value = '';
            document.getElementById('employee_name').value = '';
            document.getElementById('suggested_amount').value = '';
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const paymentModal = document.getElementById('paymentModal');
            const bulkPaymentModal = document.getElementById('bulkPaymentModal');
            
            if (event.target === paymentModal) {
                closePaymentModal();
            }
            if (event.target === bulkPaymentModal) {
                closeBulkPaymentModal();
            }
        };

        // Search and filter functionality
        document.getElementById('searchLoans').addEventListener('input', filterLoans);
        document.getElementById('filterDepartment').addEventListener('change', filterLoans);
        document.getElementById('filterStatus').addEventListener('change', filterLoans);

        function filterLoans() {
            const search = document.getElementById('searchLoans').value.toLowerCase();
            const department = document.getElementById('filterDepartment').value;
            const status = document.getElementById('filterStatus').value;
            
            const rows = document.querySelectorAll('.loan-row');
            
            rows.forEach(row => {
                const employeeName = row.querySelector('.font-medium').textContent.toLowerCase();
                const deptName = row.querySelector('.text-xs.text-gray-500').textContent;
                const isOverdue = row.classList.contains('overdue');
                const isNearCompletion = row.classList.contains('near-completion');
                
                let show = true;
                
                // Search filter
                if (search && !employeeName.includes(search)) {
                    show = false;
                }
                
                // Department filter
                if (department && deptName !== department) {
                    show = false;
                }
                
                // Status filter
                if (status === 'overdue' && !isOverdue) {
                    show = false;
                }
                if (status === 'near' && !isNearCompletion) {
                    show = false;
                }
                
                row.style.display = show ? '' : 'none';
            });
        }

        // Collection Chart
        <?php if (!empty($monthly_collection)): ?>
        const ctx = document.getElementById('collectionChart').getContext('2d');
        const collectionChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?= json_encode(array_column($monthly_collection, 'month')) ?>,
                datasets: [{
                    label: 'Collections (MWK)',
                    data: <?= json_encode(array_column($monthly_collection, 'total_collected')) ?>,
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4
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
        <?php endif; ?>

        // Set today's date as default for bulk payment
        document.getElementById('bulk_payment_date').valueAsDate = new Date();
    </script>
</body>

</html>