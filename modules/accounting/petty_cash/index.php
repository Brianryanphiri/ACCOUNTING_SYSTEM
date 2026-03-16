<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once 'includes/petty_cash_functions.php';

$page_title = "Petty Cash Management - AccuFlow";
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];

// Get petty cash statistics
$stats = getPettyCashStats($conn, $user_id);
$active_funds = getActiveFunds($conn, $user_id);
$recent_expenses = getRecentExpenses($conn, $user_id, 10);
$pending_approvals = getPendingApprovals($conn, $user_id);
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

        /* Petty Cash-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23f59e0b' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Icons */
        .floating-icons {
            position: fixed;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.15;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) { top: 5%; left: 8%; animation-delay: 0s; color: #f59e0b; font-size: 3rem; }
        .floating-icon:nth-child(2) { top: 15%; right: 12%; animation-delay: -3s; color: #10b981; font-size: 2.8rem; }
        .floating-icon:nth-child(3) { bottom: 25%; left: 10%; animation-delay: -5s; color: #3b82f6; font-size: 3.2rem; }

        .petty-cash-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border-left: 6px solid transparent;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .petty-cash-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .petty-cash-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

        .stat-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.4);
        }

        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 20px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        .action-btn {
            padding: 14px 28px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        .action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
        }

        .btn-primary {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #e08e0a 0%, #c46105 100%);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }

        .btn-success:hover {
            background: linear-gradient(135deg, #0da271 0%, #047857 100%);
        }

        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .status-active { background: linear-gradient(135deg, #10b981, #3b82f6); color: white; }
        .status-pending { background: linear-gradient(135deg, #f59e0b, #ec4899); color: white; }
        .status-approved { background: linear-gradient(135deg, #10b981, #3b82f6); color: white; }
        .status-rejected { background: linear-gradient(135deg, #ef4444, #dc2626); color: white; }
        .status-closed { background: linear-gradient(135deg, #6b7280, #4b5563); color: white; }

        @keyframes float {
            0% { transform: translateY(0px) rotate(0deg) scale(1); }
            25% { transform: translateY(-25px) rotate(90deg) scale(1.05); }
            50% { transform: translateY(0px) rotate(180deg) scale(1); }
            75% { transform: translateY(25px) rotate(270deg) scale(1.05); }
            100% { transform: translateY(0px) rotate(360deg) scale(1); }
        }
    </style>
</head>

<body class="py-8">
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-money-bill-wave" title="Petty Cash"></i>
        <i class="floating-icon fas fa-wallet" title="Wallet"></i>
        <i class="floating-icon fas fa-receipt" title="Receipts"></i>
    </div>
    
    <?php include '../../../includes/sidebar.php'; ?>
    
    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header -->
            <div class="flex items-center justify-between mb-10">
                <div>
                    <h1 class="text-4xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-money-bill-wave text-yellow-600 mr-4"></i>Petty Cash Management
                    </h1>
                    <p class="text-gray-600">Manage small cash expenses and fund reconciliations</p>
                </div>
                <div class="flex items-center space-x-4">
                    <button onclick="window.location.href='add_fund.php'"
                        class="action-btn btn-primary">
                        <i class="fas fa-plus mr-2"></i> New Fund
                    </button>
                    <button onclick="window.location.href='add_expense.php'"
                        class="action-btn btn-success">
                        <i class="fas fa-receipt mr-2"></i> Record Expense
                    </button>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
                <div class="stat-card border-l-5 border-yellow-500">
                    <div class="stat-icon bg-gradient-to-br from-yellow-100 to-yellow-300 text-yellow-700">
                        <i class="fas fa-wallet"></i>
                    </div>
                    <h3 class="text-2xl font-bold text-gray-800 mb-2">
                        MWK <?= number_format($stats['total_funds'] ?? 0, 2) ?>
                    </h3>
                    <p class="text-gray-600 text-sm mb-1">Total Funds</p>
                    <p class="text-yellow-600 text-xs">
                        <i class="fas fa-chart-line mr-1"></i> <?= $stats['active_funds'] ?? 0 ?> active
                    </p>
                </div>

                <div class="stat-card border-l-5 border-green-500">
                    <div class="stat-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <h3 class="text-2xl font-bold text-gray-800 mb-2">
                        MWK <?= number_format($stats['total_balance'] ?? 0, 2) ?>
                    </h3>
                    <p class="text-gray-600 text-sm mb-1">Available Balance</p>
                    <p class="text-green-600 text-xs">
                        <i class="fas fa-coins mr-1"></i> Across all funds
                    </p>
                </div>

                <div class="stat-card border-l-5 border-blue-500">
                    <div class="stat-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                        <i class="fas fa-receipt"></i>
                    </div>
                    <h3 class="text-2xl font-bold text-gray-800 mb-2">
                        <?= $stats['total_expenses'] ?? 0 ?>
                    </h3>
                    <p class="text-gray-600 text-sm mb-1">Total Expenses</p>
                    <p class="text-blue-600 text-xs">
                        <i class="fas fa-clock mr-1"></i> <?= $stats['pending_approvals'] ?? 0 ?> pending
                    </p>
                </div>

                <div class="stat-card border-l-5 border-purple-500">
                    <div class="stat-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                        <i class="fas fa-exchange-alt"></i>
                    </div>
                    <h3 class="text-2xl font-bold text-gray-800 mb-2">
                        MWK <?= number_format($stats['monthly_spent'] ?? 0, 2) ?>
                    </h3>
                    <p class="text-gray-600 text-sm mb-1">Spent This Month</p>
                    <p class="text-purple-600 text-xs">
                        <i class="fas fa-calendar mr-1"></i> <?= date('F Y') ?>
                    </p>
                </div>
            </div>

            <!-- Main Content Area -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-10">
                <!-- Left Column: Active Funds -->
                <div class="lg:col-span-2 space-y-8">
                    <!-- Active Funds Table -->
                    <div class="petty-cash-card p-8">
                        <div class="flex items-center justify-between mb-8">
                            <div class="flex items-center">
                                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-yellow-500 to-orange-600 flex items-center justify-center mr-4 shadow-lg">
                                    <i class="fas fa-wallet text-white text-xl"></i>
                                </div>
                                <div>
                                    <h2 class="text-2xl font-bold text-gray-800">Active Funds</h2>
                                    <p class="text-gray-600">Manage your petty cash funds</p>
                                </div>
                            </div>
                            <button onclick="window.location.href='add_fund.php'"
                                class="px-4 py-2 text-yellow-600 hover:text-yellow-800 font-medium">
                                <i class="fas fa-plus mr-2"></i> Add Fund
                            </button>
                        </div>

                        <div class="overflow-x-auto rounded-xl shadow-sm">
                            <table class="w-full">
                                <thead>
                                    <tr class="bg-gradient-to-r from-yellow-50 to-orange-50">
                                        <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Fund Name</th>
                                        <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Code</th>
                                        <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Starting Balance</th>
                                        <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Current Balance</th>
                                        <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Status</th>
                                        <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    <?php if (empty($active_funds)): ?>
                                            <tr>
                                                <td colspan="6" class="text-center py-8 text-gray-500">
                                                    <i class="fas fa-wallet text-3xl mb-3 block opacity-50"></i>
                                                    No active funds found. Create your first petty cash fund.
                                                </td>
                                            </tr>
                                    <?php else: ?>
                                            <?php foreach ($active_funds as $fund): ?>
                                                    <tr class="hover:bg-yellow-50 transition-colors">
                                                        <td class="px-6 py-4">
                                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($fund['fund_name']) ?></div>
                                                            <div class="text-xs text-gray-500">Created: <?= date('M d, Y', strtotime($fund['created_at'])) ?></div>
                                                        </td>
                                                        <td class="px-6 py-4">
                                                            <span class="font-mono bg-gray-100 px-2 py-1 rounded text-sm"><?= htmlspecialchars($fund['fund_code']) ?></span>
                                                        </td>
                                                        <td class="px-6 py-4">
                                                            <span class="font-bold text-gray-800">MWK <?= number_format($fund['starting_balance'], 2) ?></span>
                                                        </td>
                                                        <td class="px-6 py-4">
                                                            <span class="font-bold <?= $fund['current_balance'] < $fund['starting_balance'] * 0.2 ? 'text-red-600' : 'text-green-600' ?>">
                                                                MWK <?= number_format($fund['current_balance'], 2) ?>
                                                            </span>
                                                            <?php if ($fund['current_balance'] < $fund['starting_balance'] * 0.2): ?>
                                                                    <div class="text-xs text-red-600 mt-1">
                                                                        <i class="fas fa-exclamation-triangle"></i> Low balance
                                                                    </div>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="px-6 py-4">
                                                            <span class="status-badge status-active">
                                                                <i class="fas fa-check-circle"></i> Active
                                                            </span>
                                                        </td>
                                                        <td class="px-6 py-4">
                                                            <div class="flex space-x-2">
                                                                <button onclick="window.location.href='fund_details.php?id=<?= $fund['id'] ?>'"
                                                                    class="px-3 py-1 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200 text-sm font-medium">
                                                                    View
                                                                </button>
                                                                <button onclick="window.location.href='add_expense.php?fund_id=<?= $fund['id'] ?>'"
                                                                    class="px-3 py-1 bg-green-100 text-green-600 rounded-lg hover:bg-green-200 text-sm font-medium">
                                                                    Expense
                                                                </button>
                                                                <button onclick="window.location.href='reconcile_fund.php?id=<?= $fund['id'] ?>'"
                                                                    class="px-3 py-1 bg-purple-100 text-purple-600 rounded-lg hover:bg-purple-200 text-sm font-medium">
                                                                    Reconcile
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                            <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Recent Expenses -->
                    <div class="petty-cash-card p-8">
                        <div class="flex items-center mb-8">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-emerald-600 flex items-center justify-center mr-4 shadow-lg">
                                <i class="fas fa-receipt text-white text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Recent Expenses</h2>
                                <p class="text-gray-600">Latest petty cash transactions</p>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <?php if (empty($recent_expenses)): ?>
                                    <div class="text-center py-6 text-gray-500">
                                        <i class="fas fa-receipt text-3xl mb-3 block opacity-50"></i>
                                        No expenses recorded yet.
                                    </div>
                            <?php else: ?>
                                    <?php foreach ($recent_expenses as $expense): ?>
                                            <div class="p-4 border border-gray-200 rounded-xl hover:border-yellow-300 transition-colors">
                                                <div class="flex justify-between items-start mb-2">
                                                    <div>
                                                        <p class="font-medium text-gray-800"><?= htmlspecialchars($expense['description']) ?></p>
                                                        <p class="text-sm text-gray-500">Fund: <?= htmlspecialchars($expense['fund_name']) ?> • <?= date('M d, Y', strtotime($expense['expense_date'])) ?></p>
                                                    </div>
                                                    <span class="px-3 py-1 bg-gray-100 text-gray-600 rounded-full text-xs font-medium">
                                                        <?= htmlspecialchars($expense['category']) ?>
                                                    </span>
                                                </div>
                                                <div class="flex justify-between items-center">
                                                    <div class="flex items-center">
                                                        <span class="font-bold text-lg text-gray-800">
                                                            MWK <?= number_format($expense['amount'], 2) ?>
                                                        </span>
                                                        <?php if ($expense['receipt_number']): ?>
                                                                <span class="ml-3 px-2 py-1 bg-blue-100 text-blue-600 rounded text-xs">
                                                                    <i class="fas fa-paperclip mr-1"></i> Receipt: <?= htmlspecialchars($expense['receipt_number']) ?>
                                                                </span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="flex items-center space-x-2">
                                                        <span class="status-badge <?= $expense['status'] == 'Approved' ? 'status-approved' : ($expense['status'] == 'Pending' ? 'status-pending' : 'status-rejected') ?>">
                                                            <i class="fas <?= $expense['status'] == 'Approved' ? 'fa-check' : ($expense['status'] == 'Pending' ? 'fa-clock' : 'fa-times') ?>"></i>
                                                            <?= $expense['status'] ?>
                                                        </span>
                                                        <button onclick="window.location.href='view_expense.php?id=<?= $expense['id'] ?>'"
                                                            class="px-3 py-1 bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200 text-sm">
                                                            Details
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                    <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <div class="mt-6">
                            <button onclick="window.location.href='add_expense.php'"
                                class="w-full py-3 bg-gradient-to-r from-gray-100 to-gray-200 text-gray-700 rounded-xl hover:from-gray-200 hover:to-gray-300 transition-all duration-300 font-medium">
                                <i class="fas fa-plus mr-2"></i> Record New Expense
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Quick Actions & Pending Approvals -->
                <div class="space-y-8">
                    <!-- Quick Actions -->
                    <div class="petty-cash-card p-8">
                        <div class="flex items-center mb-8">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center mr-4 shadow-lg">
                                <i class="fas fa-bolt text-white text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Quick Actions</h2>
                                <p class="text-gray-600">Common petty cash operations</p>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <button onclick="window.location.href='add_expense.php'"
                                class="w-full p-4 bg-gradient-to-r from-green-50 to-emerald-50 border border-green-200 rounded-xl hover:from-green-100 hover:to-emerald-100 transition-all duration-300 flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-receipt text-green-600"></i>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-800">Record Expense</p>
                                        <p class="text-sm text-gray-500">Add petty cash transaction</p>
                                    </div>
                                </div>
                                <i class="fas fa-chevron-right text-gray-400"></i>
                            </button>

                            <button onclick="window.location.href='request_replenishment.php'"
                                class="w-full p-4 bg-gradient-to-r from-yellow-50 to-amber-50 border border-yellow-200 rounded-xl hover:from-yellow-100 hover:to-amber-100 transition-all duration-300 flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-lg bg-yellow-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-exchange-alt text-yellow-600"></i>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-800">Request Replenishment</p>
                                        <p class="text-sm text-gray-500">Top up fund balance</p>
                                    </div>
                                </div>
                                <i class="fas fa-chevron-right text-gray-400"></i>
                            </button>

                            <button onclick="window.location.href='reconcile_fund.php'"
                                class="w-full p-4 bg-gradient-to-r from-purple-50 to-violet-50 border border-purple-200 rounded-xl hover:from-purple-100 hover:to-violet-100 transition-all duration-300 flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-balance-scale text-purple-600"></i>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-800">Reconcile Fund</p>
                                        <p class="text-sm text-gray-500">Verify cash balance</p>
                                    </div>
                                </div>
                                <i class="fas fa-chevron-right text-gray-400"></i>
                            </button>

                            <button onclick="window.location.href='petty_cash_reports.php'"
                                class="w-full p-4 bg-gradient-to-r from-blue-50 to-cyan-50 border border-blue-200 rounded-xl hover:from-blue-100 hover:to-cyan-100 transition-all duration-300 flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                        <i class="fas fa-chart-bar text-blue-600"></i>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-800">Generate Reports</p>
                                        <p class="text-sm text-gray-500">View analytics</p>
                                    </div>
                                </div>
                                <i class="fas fa-chevron-right text-gray-400"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Pending Approvals -->
                    <?php if (!empty($pending_approvals) && in_array($user_role, ['Admin', 'Manager'])): ?>
                            <div class="petty-cash-card p-8">
                                <div class="flex items-center mb-8">
                                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-red-500 to-pink-600 flex items-center justify-center mr-4 shadow-lg">
                                        <i class="fas fa-clock text-white text-xl"></i>
                                    </div>
                                    <div>
                                        <h2 class="text-2xl font-bold text-gray-800">Pending Approvals</h2>
                                        <p class="text-gray-600">Awaiting your action</p>
                                    </div>
                                </div>

                                <div class="space-y-4">
                                    <?php foreach ($pending_approvals as $approval): ?>
                                            <div class="p-4 border border-gray-200 rounded-xl hover:border-red-300 transition-colors">
                                                <div class="flex justify-between items-start mb-2">
                                                    <div>
                                                        <p class="font-medium text-gray-800">
                                                            <?= $approval['type'] == 'expense' ? 'Expense Claim' : 'Fund Replenishment' ?>
                                                        </p>
                                                        <p class="text-sm text-gray-500">
                                                            <?= $approval['type'] == 'expense' ? htmlspecialchars($approval['description']) : 'Fund: ' . htmlspecialchars($approval['fund_name']) ?>
                                                        </p>
                                                    </div>
                                                    <span class="px-3 py-1 bg-yellow-100 text-yellow-600 rounded-full text-xs font-medium">
                                                        Pending
                                                    </span>
                                                </div>
                                                <div class="flex justify-between items-center">
                                                    <span class="font-bold text-lg text-gray-800">
                                                        MWK <?= number_format($approval['amount'], 2) ?>
                                                    </span>
                                                    <div class="flex space-x-2">
                                                        <button onclick="window.location.href='<?= $approval['type'] == 'expense' ? 'approve_expense.php?id=' . $approval['id'] : 'approve_replenishment.php?id=' . $approval['id'] ?>'"
                                                            class="px-3 py-1 bg-green-100 text-green-600 rounded-lg hover:bg-green-200 text-sm">
                                                            Review
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                    <?php endif; ?>

                    <!-- Fund Health Status -->
                    <div class="petty-cash-card p-8">
                        <div class="flex items-center mb-6">
                            <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-gray-100 to-gray-300 flex items-center justify-center mr-3">
                                <i class="fas fa-heartbeat text-gray-600"></i>
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-800">Fund Health Status</h3>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <?php foreach ($active_funds as $fund): ?>
                                    <div>
                                        <div class="flex justify-between mb-1">
                                            <span class="text-sm font-medium text-gray-700"><?= htmlspecialchars($fund['fund_name']) ?></span>
                                            <span class="text-sm font-medium <?= $fund['current_balance'] < $fund['starting_balance'] * 0.2 ? 'text-red-600' : ($fund['current_balance'] < $fund['starting_balance'] * 0.5 ? 'text-yellow-600' : 'text-green-600') ?>">
                                                <?= number_format(($fund['current_balance'] / $fund['starting_balance']) * 100, 1) ?>%
                                            </span>
                                        </div>
                                        <div class="w-full bg-gray-200 rounded-full h-2">
                                            <div class="h-2 rounded-full <?= $fund['current_balance'] < $fund['starting_balance'] * 0.2 ? 'bg-red-600' : ($fund['current_balance'] < $fund['starting_balance'] * 0.5 ? 'bg-yellow-600' : 'bg-green-600') ?>"
                                                style="width: <?= min(100, ($fund['current_balance'] / $fund['starting_balance']) * 100) ?>%">
                                            </div>
                                        </div>
                                        <div class="flex justify-between mt-1 text-xs text-gray-500">
                                            <span>MWK <?= number_format($fund['current_balance'], 2) ?></span>
                                            <span>MWK <?= number_format($fund['starting_balance'], 2) ?></span>
                                        </div>
                                    </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="mt-6 p-4 bg-gradient-to-r from-yellow-50 to-orange-50 rounded-xl border border-yellow-200">
                            <div class="flex items-center">
                                <i class="fas fa-lightbulb text-yellow-600 mr-3 text-xl"></i>
                                <div>
                                    <p class="text-sm font-medium text-yellow-800">Best Practice:</p>
                                    <p class="text-xs text-yellow-600">
                                        Replenish funds when balance falls below 20% of starting amount.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Petty Cash Process Flow -->
            <div class="petty-cash-card p-8">
                <div class="flex items-center mb-8">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-teal-500 to-cyan-600 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-sitemap text-white text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Petty Cash Process Flow</h2>
                        <p class="text-gray-600">Standard operating procedure</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                    <!-- Step 1: Fund Setup -->
                    <div class="bg-gradient-to-br from-yellow-50 to-orange-100 p-6 rounded-2xl border border-yellow-200">
                        <div class="w-16 h-16 rounded-full bg-gradient-to-br from-yellow-500 to-orange-600 flex items-center justify-center mb-4 mx-auto">
                            <i class="fas fa-wallet text-white text-2xl"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">1. Fund Setup</h3>
                        <ul class="text-sm text-gray-600 space-y-2">
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Create petty cash fund</li>
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Assign custodian</li>
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Set starting balance</li>
                        </ul>
                    </div>

                    <!-- Step 2: Expense Recording -->
                    <div class="bg-gradient-to-br from-green-50 to-emerald-100 p-6 rounded-2xl border border-green-200">
                        <div class="w-16 h-16 rounded-full bg-gradient-to-br from-green-500 to-emerald-600 flex items-center justify-center mb-4 mx-auto">
                            <i class="fas fa-receipt text-white text-2xl"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">2. Expense Recording</h3>
                        <ul class="text-sm text-gray-600 space-y-2">
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Record expense</li>
                            <li class="fas fa-check-circle text-green-500 mr-2"></i> Attach receipt</li>
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Submit for approval</li>
                        </ul>
                    </div>

                    <!-- Step 3: Approval & Payment -->
                    <div class="bg-gradient-to-br from-blue-50 to-indigo-100 p-6 rounded-2xl border border-blue-200">
                        <div class="w-16 h-16 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center mb-4 mx-auto">
                            <i class="fas fa-check-circle text-white text-2xl"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">3. Approval & Payment</h3>
                        <ul class="text-sm text-gray-600 space-y-2">
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Manager approval</li>
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Disburse cash</li>
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Update fund balance</li>
                        </ul>
                    </div>

                    <!-- Step 4: Reconciliation -->
                    <div class="bg-gradient-to-br from-purple-50 to-violet-100 p-6 rounded-2xl border border-purple-200">
                        <div class="w-16 h-16 rounded-full bg-gradient-to-br from-purple-500 to-violet-600 flex items-center justify-center mb-4 mx-auto">
                            <i class="fas fa-balance-scale text-white text-2xl"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800 mb-3 text-center">4. Reconciliation</h3>
                        <ul class="text-sm text-gray-600 space-y-2">
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Periodic reconciliation</li>
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Request replenishment</li>
                            <li class="flex items-center"><i class="fas fa-check-circle text-green-500 mr-2"></i> Generate reports</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Initialize tooltips
        document.addEventListener('DOMContentLoaded', function() {
            // Add any JavaScript functionality here
            console.log('Petty Cash dashboard loaded');
        });

        // Auto-refresh data every 60 seconds
        setInterval(() => {
            // In a real app, you could fetch updated data via AJAX
            console.log('Auto-refreshing petty cash data...');
        }, 60000);

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey || e.metaKey) {
                switch(e.key) {
                    case 'n':
                        e.preventDefault();
                        window.location.href = 'add_fund.php';
                        break;
                    case 'e':
                        e.preventDefault();
                        window.location.href = 'add_expense.php';
                        break;
                    case 'r':
                        e.preventDefault();
                        window.location.href = 'request_replenishment.php';
                        break;
                    case 'p':
                        e.preventDefault();
                        window.location.href = 'petty_cash_reports.php';
                        break;
                }
            }
        });
    </script>
</body>
</html>