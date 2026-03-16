<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$page_title = "Tax Management - AccuFlow";
$page_section = 'tax';

// Get tax summary stats
$tax_stats = [
    'vat_payable' => 0,
    'vat_receivable' => 0,
    'wht_payable' => 0,
    'total_tax_liability' => 0,
    'unfiled_periods' => 0,
    'upcoming_deadlines' => 0
];

// Calculate VAT payable/receivable
$sql = "SELECT 
        SUM(CASE WHEN tt.direction = 'output' THEN tt.tax_amount ELSE 0 END) as vat_payable,
        SUM(CASE WHEN tt.direction = 'input' THEN tt.tax_amount ELSE 0 END) as vat_receivable
        FROM tax_transactions tt
        JOIN tax_codes tc ON tt.tax_code_id = tc.id
        WHERE tc.applies_to IN ('sales', 'all') 
        AND tt.status = 'pending'
        AND tt.direction IN ('input', 'output')";
$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $tax_stats['vat_payable'] = $row['vat_payable'] ?? 0;
    $tax_stats['vat_receivable'] = $row['vat_receivable'] ?? 0;
}

// Get WHT payable
$sql = "SELECT SUM(tt.tax_amount) as wht_payable
        FROM tax_transactions tt
        JOIN tax_codes tc ON tt.tax_code_id = tc.id
        WHERE tt.direction = 'withholding' 
        AND tt.status = 'pending'";
$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $tax_stats['wht_payable'] = $row['wht_payable'] ?? 0;
}

$tax_stats['total_tax_liability'] = $tax_stats['vat_payable'] + $tax_stats['wht_payable'];

// Get unfiled periods
$sql = "SELECT COUNT(*) as unfiled_periods 
        FROM tax_periods 
        WHERE status = 'open' 
        AND filing_deadline < CURDATE()";
$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $tax_stats['unfiled_periods'] = $row['unfiled_periods'] ?? 0;
}

// Get upcoming deadlines (next 7 days)
$sql = "SELECT COUNT(*) as upcoming_deadlines 
        FROM tax_periods 
        WHERE status = 'open' 
        AND filing_deadline BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $tax_stats['upcoming_deadlines'] = $row['upcoming_deadlines'] ?? 0;
}

// Get recent tax transactions
$recent_transactions = [];
$sql = "SELECT tt.*, tc.code as tax_code, tc.name as tax_name, tc.direction,
        CASE tt.source_type 
            WHEN 'invoice' THEN CONCAT('INV-', tt.source_id)
            WHEN 'bill' THEN CONCAT('BILL-', tt.source_id)
            WHEN 'payroll' THEN CONCAT('PAY-', tt.source_id)
            ELSE CONCAT('JRN-', tt.source_id)
        END as source_reference
        FROM tax_transactions tt
        JOIN tax_codes tc ON tt.tax_code_id = tc.id
        ORDER BY tt.created_at DESC 
        LIMIT 10";
$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_transactions[] = $row;
}

// Get tax periods
$tax_periods = [];
$sql = "SELECT tp.*, tt.name as tax_type_name, 
        COUNT(CASE WHEN ttr.status = 'pending' THEN 1 END) as pending_transactions
        FROM tax_periods tp
        JOIN tax_types tt ON tp.tax_type_id = tt.id
        LEFT JOIN tax_transactions ttr ON tp.id = ttr.tax_period_id
        GROUP BY tp.id
        ORDER BY tp.period_start DESC 
        LIMIT 5";
$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $tax_periods[] = $row;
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
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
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
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Cpath d='M30 30 L90 30 L90 90 L30 90 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }
        
        /* Floating Icons */
        .floating-icons {
            position: fixed;
            width: calc(100% - 16rem);
            height: 100%;
            pointer-events: none;
            z-index: -1;
            top: 0;
            left: 16rem;
        }
        
        .floating-icon {
            position: absolute;
            opacity: 0.15;
            color: #667eea;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }
        
        .floating-icon:nth-child(1) { top: 5%; left: 8%; animation-delay: 0s; color: #667eea; font-size: 3rem; }
        .floating-icon:nth-child(2) { top: 15%; right: 12%; animation-delay: -3s; color: #764ba2; font-size: 2.8rem; }
        .floating-icon:nth-child(3) { bottom: 25%; left: 10%; animation-delay: -5s; color: #10b981; font-size: 3.2rem; }
        
        @keyframes float {
            0% { transform: translateY(0px) rotate(0deg) scale(1); }
            25% { transform: translateY(-25px) rotate(90deg) scale(1.05); }
            50% { transform: translateY(0px) rotate(180deg) scale(1); }
            75% { transform: translateY(25px) rotate(270deg) scale(1.05); }
            100% { transform: translateY(0px) rotate(360deg) scale(1); }
        }
        
        /* Container */
        .main-container {
            margin-left: 16rem;
            width: calc(100% - 16rem);
            min-height: 100vh;
            padding: 0;
            position: relative;
            z-index: 1;
        }
        
        .content-wrapper {
            padding: 1.5rem 2rem;
            position: relative;
            z-index: 10;
        }
        
        /* Card styling */
        .tax-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .tax-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }
        
        .stat-card {
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            border-color: #667eea;
            box-shadow: 0 20px 40px rgba(102, 126, 234, 0.2);
        }
        
        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-pending {
            background: linear-gradient(135deg, #f59e0b 0%, #ec4899 100%);
            color: white;
        }
        
        .status-filed {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
        }
        
        .status-paid {
            background: linear-gradient(135deg, #3b82f6 0%, #8b5cf6 100%);
            color: white;
        }
        
        .status-overdue {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }
        
        .tax-type-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }
        
        .tax-type-vat {
            background: rgba(59, 130, 246, 0.15);
            color: #1d4ed8;
            border: 1px solid rgba(59, 130, 246, 0.3);
        }
        
        .tax-type-wht {
            background: rgba(16, 185, 129, 0.15);
            color: #047857;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        
        .tax-type-sales {
            background: rgba(168, 85, 247, 0.15);
            color: #7c3aed;
            border: 1px solid rgba(168, 85, 247, 0.3);
        }
        
        .direction-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }
        
        .direction-output {
            background: rgba(239, 68, 68, 0.15);
            color: #dc2626;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }
        
        .direction-input {
            background: rgba(16, 185, 129, 0.15);
            color: #047857;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        
        .direction-withholding {
            background: rgba(245, 158, 11, 0.15);
            color: #d97706;
            border: 1px solid rgba(245, 158, 11, 0.3);
        }
    </style>
</head>
<body>
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-receipt" title="Tax Receipts"></i>
        <i class="floating-icon fas fa-balance-scale" title="Tax Compliance"></i>
        <i class="floating-icon fas fa-file-invoice" title="Tax Invoices"></i>
    </div>
    
    <?php
    // Include sidebar
    include '../../../includes/sidebar.php';
    ?>
    
    <!-- Main Content -->
    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header Section -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-receipt text-rose-600 mr-3"></i>Tax Management
                    </h1>
                    <p class="text-gray-600">Manage tax compliance, calculations, and reporting</p>
                </div>
                <div class="flex items-center space-x-4">
                    <button onclick="window.location.href='tax_periods.php'"
                        class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                        <i class="fas fa-calendar-lock mr-2"></i> Manage Tax Periods
                    </button>
                    <button onclick="window.location.href='tax_reports.php'"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-file-pdf mr-2"></i> Generate Reports
                    </button>
                </div>
            </div>
            
            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <!-- VAT Payable -->
                <div class="stat-card tax-card p-6 border-l-5 border-blue-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">VAT Payable</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                MWK <?= number_format($tax_stats['vat_payable'], 2) ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-blue-100 flex items-center justify-center">
                            <i class="fas fa-arrow-up text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <div class="flex items-center text-sm">
                            <span class="text-green-600 mr-2">
                                <i class="fas fa-arrow-down"></i> MWK <?= number_format($tax_stats['vat_receivable'], 2) ?> receivable
                            </span>
                        </div>
                    </div>
                </div>
                
                <!-- WHT Payable -->
                <div class="stat-card tax-card p-6 border-l-5 border-green-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">WHT Payable</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                MWK <?= number_format($tax_stats['wht_payable'], 2) ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-green-100 flex items-center justify-center">
                            <i class="fas fa-hand-holding-usd text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <div class="text-sm text-gray-500">Withholding Tax Liability</div>
                    </div>
                </div>
                
                <!-- Total Liability -->
                <div class="stat-card tax-card p-6 border-l-5 border-purple-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Total Tax Liability</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                MWK <?= number_format($tax_stats['total_tax_liability'], 2) ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center">
                            <i class="fas fa-balance-scale text-purple-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <div class="text-sm text-gray-500">Current outstanding tax</div>
                    </div>
                </div>
                
                <!-- Compliance Status -->
                <div class="stat-card tax-card p-6 border-l-5 border-red-500">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Compliance Status</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                <?= $tax_stats['unfiled_periods'] > 0 ? '⚠️ Action Required' : '✅ Compliant' ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg <?= $tax_stats['unfiled_periods'] > 0 ? 'bg-red-100' : 'bg-green-100' ?> flex items-center justify-center">
                            <i class="fas <?= $tax_stats['unfiled_periods'] > 0 ? 'fa-exclamation-triangle text-red-600' : 'fa-check-circle text-green-600' ?> text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <div class="text-sm <?= $tax_stats['unfiled_periods'] > 0 ? 'text-red-600' : 'text-green-600' ?>">
                            <i class="fas <?= $tax_stats['unfiled_periods'] > 0 ? 'fa-clock' : 'fa-calendar-check' ?> mr-1"></i>
                            <?= $tax_stats['unfiled_periods'] ?> unfiled period(s)
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Main Content Area -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
                <!-- Left Column: Recent Transactions -->
                <div class="tax-card p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center mr-4 shadow-lg">
                                <i class="fas fa-exchange-alt text-white text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-xl font-bold text-gray-800">Recent Tax Transactions</h2>
                                <p class="text-gray-600">Latest tax movements</p>
                            </div>
                        </div>
                        <button onclick="window.location.href='tax_transactions.php'"
                            class="px-4 py-2 text-blue-600 hover:text-blue-800 font-medium">
                            View All <i class="fas fa-arrow-right ml-2"></i>
                        </button>
                    </div>
                    
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600">Date</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600">Tax Code</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600">Source</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600">Base Amount</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600">Tax Amount</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recent_transactions)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-8 text-gray-500">
                                            <i class="fas fa-receipt text-3xl mb-3 block opacity-50"></i>
                                            No tax transactions found
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recent_transactions as $transaction): ?>
                                        <?php
                                        $status_class = 'status-pending';
                                        if ($transaction['status'] === 'filed') $status_class = 'status-filed';
                                        if ($transaction['status'] === 'paid') $status_class = 'status-paid';
                                        
                                        $direction_class = $transaction['direction'] === 'output' ? 'direction-output' : 
                                                          ($transaction['direction'] === 'input' ? 'direction-input' : 'direction-withholding');
                                        ?>
                                        <tr class="border-b border-gray-200 hover:bg-gray-50">
                                            <td class="px-4 py-3">
                                                <div class="text-sm text-gray-900">
                                                    <?= date('M d, Y', strtotime($transaction['transaction_date'])) ?>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="flex flex-col">
                                                    <span class="font-medium"><?= htmlspecialchars($transaction['tax_code']) ?></span>
                                                    <span class="text-xs text-gray-500"><?= htmlspecialchars($transaction['tax_name']) ?></span>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="flex items-center">
                                                    <span class="text-sm font-mono bg-gray-100 px-2 py-1 rounded">
                                                        <?= htmlspecialchars($transaction['source_reference']) ?>
                                                    </span>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="text-sm font-medium text-gray-900">
                                                    MWK <?= number_format($transaction['base_amount'], 2) ?>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="flex items-center">
                                                    <span class="text-sm font-bold <?= $transaction['direction'] === 'input' ? 'text-green-600' : 'text-red-600' ?>">
                                                        <?= $transaction['direction'] === 'input' ? '+' : '-' ?>
                                                        MWK <?= number_format($transaction['tax_amount'], 2) ?>
                                                    </span>
                                                    <span class="ml-2 <?= $direction_class ?> direction-badge">
                                                        <?= ucfirst($transaction['direction']) ?>
                                                    </span>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <span class="<?= $status_class ?> status-badge">
                                                    <?= ucfirst($transaction['status']) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Right Column: Tax Periods -->
                <div class="tax-card p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-teal-600 flex items-center justify-center mr-4 shadow-lg">
                                <i class="fas fa-calendar-alt text-white text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-xl font-bold text-gray-800">Tax Periods</h2>
                                <p class="text-gray-600">Filing periods and deadlines</p>
                            </div>
                        </div>
                        <button onclick="window.location.href='tax_periods.php?action=create'"
                            class="px-4 py-2 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-lg hover:opacity-90">
                            <i class="fas fa-plus mr-2"></i> New Period
                        </button>
                    </div>
                    
                    <div class="space-y-4">
                        <?php if (empty($tax_periods)): ?>
                            <div class="text-center py-8 text-gray-500">
                                <i class="fas fa-calendar-times text-3xl mb-3 block opacity-50"></i>
                                No tax periods configured
                            </div>
                        <?php else: ?>
                            <?php foreach ($tax_periods as $period): ?>
                                <?php
                                $status_class = 'status-pending';
                                $status_text = 'Open';
                                if ($period['status'] === 'filed') {
                                    $status_class = 'status-filed';
                                    $status_text = 'Filed';
                                } elseif ($period['status'] === 'closed') {
                                    $status_class = 'status-paid';
                                    $status_text = 'Closed';
                                }
                                
                                $is_overdue = strtotime($period['filing_deadline']) < time() && $period['status'] === 'open';
                                if ($is_overdue) {
                                    $status_class = 'status-overdue';
                                    $status_text = 'Overdue';
                                }
                                ?>
                                <div class="p-4 border border-gray-200 rounded-xl hover:border-blue-300 transition-colors">
                                    <div class="flex justify-between items-start mb-2">
                                        <div>
                                            <h4 class="font-bold text-gray-800"><?= htmlspecialchars($period['period_name']) ?></h4>
                                            <p class="text-sm text-gray-500"><?= htmlspecialchars($period['tax_type_name']) ?></p>
                                        </div>
                                        <span class="<?= $status_class ?> status-badge">
                                            <?= $status_text ?>
                                        </span>
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-4 mb-3">
                                        <div>
                                            <p class="text-xs text-gray-500">Period</p>
                                            <p class="text-sm font-medium">
                                                <?= date('M d, Y', strtotime($period['period_start'])) ?> - 
                                                <?= date('M d, Y', strtotime($period['period_end'])) ?>
                                            </p>
                                        </div>
                                        <div>
                                            <p class="text-xs text-gray-500">Deadline</p>
                                            <p class="text-sm font-medium <?= $is_overdue ? 'text-red-600' : 'text-gray-800' ?>">
                                                <?= date('M d, Y', strtotime($period['filing_deadline'])) ?>
                                                <?php if ($is_overdue): ?>
                                                    <i class="fas fa-exclamation-circle ml-1"></i>
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                    </div>
                                    
                                    <div class="flex justify-between items-center">
                                        <div class="text-xs text-gray-500">
                                            <i class="fas fa-receipt mr-1"></i>
                                            <?= $period['pending_transactions'] ?> pending transaction(s)
                                        </div>
                                        <button onclick="window.location.href='tax_periods.php?id=<?= $period['id'] ?>'"
                                            class="px-3 py-1 text-sm bg-blue-50 text-blue-600 hover:bg-blue-100 rounded-lg">
                                            View Details
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <div class="tax-card p-6">
                    <div class="flex items-center mb-4">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-blue-100 to-blue-300 flex items-center justify-center mr-3">
                            <i class="fas fa-cog text-blue-600"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800">Tax Configuration</h3>
                    </div>
                    <p class="text-sm text-gray-600 mb-4">Setup tax rates, codes, and accounts</p>
                    <button onclick="window.location.href='tax_configuration.php'"
                        class="w-full py-2.5 bg-gradient-to-r from-blue-50 to-blue-100 text-blue-600 rounded-lg hover:from-blue-100 hover:to-blue-200 border border-blue-200">
                        Configure Taxes
                    </button>
                </div>
                
                <div class="tax-card p-6">
                    <div class="flex items-center mb-4">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-100 to-green-300 flex items-center justify-center mr-3">
                            <i class="fas fa-file-alt text-green-600"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800">Tax Reports</h3>
                    </div>
                    <p class="text-sm text-gray-600 mb-4">Generate VAT, WHT, and compliance reports</p>
                    <button onclick="window.location.href='tax_reports.php'"
                        class="w-full py-2.5 bg-gradient-to-r from-green-50 to-green-100 text-green-600 rounded-lg hover:from-green-100 hover:to-green-200 border border-green-200">
                        View Reports
                    </button>
                </div>
                
                <div class="tax-card p-6">
                    <div class="flex items-center mb-4">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-purple-100 to-purple-300 flex items-center justify-center mr-3">
                            <i class="fas fa-money-check-alt text-purple-600"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800">Tax Payments</h3>
                    </div>
                    <p class="text-sm text-gray-600 mb-4">Record tax payments and settlements</p>
                    <button onclick="window.location.href='tax_payments.php'"
                        class="w-full py-2.5 bg-gradient-to-r from-purple-50 to-purple-100 text-purple-600 rounded-lg hover:from-purple-100 hover:to-purple-200 border border-purple-200">
                        Make Payment
                    </button>
                </div>
            </div>
            
            <!-- Tax Compliance Checklist -->
            <div class="tax-card p-6">
                <div class="flex items-center mb-6">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-amber-500 to-orange-600 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-clipboard-check text-white text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-xl font-bold text-gray-800">Compliance Checklist</h2>
                        <p class="text-gray-600">Monthly tax compliance tasks</p>
                    </div>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="flex items-center p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                        <div class="w-8 h-8 rounded-full bg-green-100 flex items-center justify-center mr-3">
                            <i class="fas fa-check text-green-600 text-sm"></i>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-800">VAT Calculation</p>
                            <p class="text-xs text-gray-500">Sales & Purchases</p>
                        </div>
                    </div>
                    
                    <div class="flex items-center p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                        <div class="w-8 h-8 rounded-full <?= $tax_stats['unfiled_periods'] > 0 ? 'bg-red-100' : 'bg-green-100' ?> flex items-center justify-center mr-3">
                            <i class="fas <?= $tax_stats['unfiled_periods'] > 0 ? 'fa-exclamation text-red-600' : 'fa-check text-green-600' ?> text-sm"></i>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-800">Tax Filing</p>
                            <p class="text-xs <?= $tax_stats['unfiled_periods'] > 0 ? 'text-red-600' : 'text-gray-500' ?>">
                                <?= $tax_stats['unfiled_periods'] > 0 ? 'Action Required' : 'Up to date' ?>
                            </p>
                        </div>
                    </div>
                    
                    <div class="flex items-center p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                        <div class="w-8 h-8 rounded-full bg-yellow-100 flex items-center justify-center mr-3">
                            <i class="fas fa-clock text-yellow-600 text-sm"></i>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-800">WHT Deductions</p>
                            <p class="text-xs text-gray-500">Monthly review needed</p>
                        </div>
                    </div>
                    
                    <div class="flex items-center p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                        <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                            <i class="fas fa-file-invoice text-blue-600 text-sm"></i>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-800">Tax Invoices</p>
                            <p class="text-xs text-gray-500">Proper documentation</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Auto-refresh tax data every 60 seconds
        setInterval(() => {
            console.log('Refreshing tax data...');
            // In production, make AJAX call to refresh stats
        }, 60000);
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey || e.metaKey) {
                switch(e.key) {
                    case 't':
                        e.preventDefault();
                        window.location.href = 'tax_configuration.php';
                        break;
                    case 'r':
                        e.preventDefault();
                        window.location.href = 'tax_reports.php';
                        break;
                    case 'p':
                        e.preventDefault();
                        window.location.href = 'tax_payments.php';
                        break;
                }
            }
        });
        
        // Show notification
        function showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium z-50 ${
                type === 'success' ? 'bg-green-500' : 
                type === 'error' ? 'bg-red-500' : 
                'bg-blue-500'
            }`;
            notification.textContent = message;
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.remove();
            }, 3000);
        }
    </script>
    
</body>
</html>
<?php
$conn->close();
?>