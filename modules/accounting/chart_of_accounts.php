<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once '../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$page_title = "Chart of Accounts - AccuFlow";
$page_section = 'chart_of_accounts';

// Handle account deletion
if (isset($_GET['delete']) && isset($_GET['id'])) {
    $account_id = intval($_GET['id']);

    // Check if account has transactions
    $check_sql = "SELECT COUNT(*) as count FROM general_ledger WHERE account_id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("i", $account_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $check_data = $check_result->fetch_assoc();

    if ($check_data['count'] > 0) {
        // Mark as inactive instead of deleting
        $update_sql = "UPDATE chart_of_accounts SET is_active = 0 WHERE id = ? AND user_id = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("ii", $account_id, $user_id);

        if ($update_stmt->execute()) {
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Account marked as inactive'];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to update account'];
        }
        $update_stmt->close();
    } else {
        // Delete the account
        $delete_sql = "DELETE FROM chart_of_accounts WHERE id = ? AND user_id = ?";
        $delete_stmt = $conn->prepare($delete_sql);
        $delete_stmt->bind_param("ii", $account_id, $user_id);

        if ($delete_stmt->execute()) {
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Account deleted successfully'];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to delete account'];
        }
        $delete_stmt->close();
    }
    $check_stmt->close();

    header("Location: chart_of_accounts.php");
    exit;
}

// Handle status toggle
if (isset($_GET['toggle']) && isset($_GET['id'])) {
    $account_id = intval($_GET['id']);

    // Get current status
    $status_sql = "SELECT is_active FROM chart_of_accounts WHERE id = ? AND user_id = ?";
    $status_stmt = $conn->prepare($status_sql);
    $status_stmt->bind_param("ii", $account_id, $user_id);
    $status_stmt->execute();
    $status_result = $status_stmt->get_result();

    if ($status_result->num_rows > 0) {
        $account = $status_result->fetch_assoc();
        $new_status = $account['is_active'] ? 0 : 1;

        $toggle_sql = "UPDATE chart_of_accounts SET is_active = ? WHERE id = ? AND user_id = ?";
        $toggle_stmt = $conn->prepare($toggle_sql);
        $toggle_stmt->bind_param("iii", $new_status, $account_id, $user_id);

        if ($toggle_stmt->execute()) {
            $status_text = $new_status ? 'activated' : 'deactivated';
            $_SESSION['message'] = ['type' => 'success', 'text' => "Account $status_text successfully"];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to update account status'];
        }
        $toggle_stmt->close();
    }
    $status_stmt->close();

    header("Location: chart_of_accounts.php");
    exit;
}

// Get filter parameters
$filter_type = isset($_GET['type']) ? $_GET['type'] : '';
$filter_search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';

// Build query with filters
$query = "SELECT * FROM chart_of_accounts WHERE user_id = ?";
$params = [$user_id];
$types = "i";

if (!empty($filter_type)) {
    $query .= " AND account_type = ?";
    $params[] = $filter_type;
    $types .= "s";
}

if (!empty($filter_status)) {
    if ($filter_status === 'active') {
        $query .= " AND is_active = 1";
    } elseif ($filter_status === 'inactive') {
        $query .= " AND is_active = 0";
    }
}

if (!empty($filter_search)) {
    $query .= " AND (account_number LIKE ? OR account_name LIKE ?)";
    $search_term = "%{$filter_search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "ss";
}

$query .= " ORDER BY 
    CASE account_type 
        WHEN 'Asset' THEN 1
        WHEN 'Liability' THEN 2
        WHEN 'Equity' THEN 3
        WHEN 'Income' THEN 4
        WHEN 'Expense' THEN 5
    END, 
    account_number";

$stmt = $conn->prepare($query);

if (strlen($types) > 1) {
    $stmt->bind_param($types, ...$params);
} else {
    $stmt->bind_param($types, $user_id);
}

$stmt->execute();
$result = $stmt->get_result();

// Get counts by type
$count_sql = "SELECT 
    account_type,
    COUNT(*) as count,
    SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_count
    FROM chart_of_accounts 
    WHERE user_id = ?
    GROUP BY account_type";
$count_stmt = $conn->prepare($count_sql);
$count_stmt->bind_param("i", $user_id);
$count_stmt->execute();
$count_result = $count_stmt->get_result();

$type_counts = [];
$total_accounts = 0;
$total_active = 0;

while ($row = $count_result->fetch_assoc()) {
    $type_counts[$row['account_type']] = [
        'total' => $row['count'],
        'active' => $row['active_count']
    ];
    $total_accounts += $row['count'];
    $total_active += $row['active_count'];
}
$count_stmt->close();

// Generate account numbering suggestions
function getNextAccountNumber($type)
{
    global $conn, $user_id;

    $ranges = [
        'Asset' => ['min' => 1000, 'max' => 1999],
        'Liability' => ['min' => 2000, 'max' => 2999],
        'Equity' => ['min' => 3000, 'max' => 3999],
        'Income' => ['min' => 4000, 'max' => 4999],
        'Expense' => ['min' => 5000, 'max' => 5999]
    ];

    if (!isset($ranges[$type]))
        return '1000';

    $sql = "SELECT account_number FROM chart_of_accounts 
            WHERE user_id = ? AND account_type = ? 
            AND CAST(account_number AS UNSIGNED) BETWEEN ? AND ?
            ORDER BY CAST(account_number AS UNSIGNED) DESC 
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("isii", $user_id, $type, $ranges[$type]['min'], $ranges[$type]['max']);
    $stmt->execute();
    $stmt->bind_result($last_number);
    $stmt->fetch();
    $stmt->close();

    if ($last_number) {
        $next = intval($last_number) + 1;
        if ($next <= $ranges[$type]['max']) {
            return strval($next);
        }
    }

    return strval($ranges[$type]['min']);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
            margin: 0;
            padding: 0;
        }

        /* Remove any potential margin/padding from the root */
        html,
        body {
            margin: 0;
            padding: 0;
            height: 100%;
            overflow: auto;
        }

        /* Accounting-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Accounting Icons - Fixed for sidebar */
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

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 5%;
            animation-delay: 0s;
            color: #667eea;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 10%;
            animation-delay: -3s;
            color: #764ba2;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 8%;
            animation-delay: -5s;
            color: #10b981;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 12%;
            animation-delay: -7s;
            color: #f59e0b;
            font-size: 2.6rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 6%;
            animation-delay: -9s;
            color: #ef4444;
            font-size: 3rem;
        }

        .floating-icon:nth-child(6) {
            top: 55%;
            left: 12%;
            animation-delay: -11s;
            color: #3b82f6;
            font-size: 2.7rem;
        }

        /* Geometric shapes - Fixed for sidebar */
        .geometric-shape {
            position: fixed;
            border-radius: 25px;
            opacity: 0.1;
            z-index: -1;
            filter: blur(1px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        .shape-1 {
            width: 250px;
            height: 250px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            top: 5%;
            right: calc(10% - 16rem);
            transform: rotate(45deg);
            animation: pulse 8s infinite alternate;
        }

        .shape-2 {
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #10b981, #3b82f6);
            bottom: 15%;
            left: calc(8% - 16rem);
            transform: rotate(30deg);
            border-radius: 40% 60% 60% 40% / 60% 30% 70% 40%;
            animation: pulse 10s infinite alternate-reverse;
        }

        @keyframes float {
            0% {
                transform: translateY(0px) rotate(0deg) scale(1);
            }

            25% {
                transform: translateY(-25px) rotate(90deg) scale(1.05);
            }

            50% {
                transform: translateY(0px) rotate(180deg) scale(1);
            }

            75% {
                transform: translateY(25px) rotate(270deg) scale(1.05);
            }

            100% {
                transform: translateY(0px) rotate(360deg) scale(1);
            }
        }

        @keyframes pulse {
            0% {
                opacity: 0.08;
                transform: scale(1) rotate(var(--rotation, 45deg));
            }

            50% {
                opacity: 0.12;
                transform: scale(1.05) rotate(var(--rotation, 45deg));
            }

            100% {
                opacity: 0.08;
                transform: scale(1) rotate(var(--rotation, 45deg));
            }
        }

        /* Main container - Updated for sidebar */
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
        .card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .section-icon {
            width: 55px;
            height: 55px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-right: 15px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .status-active {
            background: linear-gradient(135deg, #10b981, #3b82f6);
            color: white;
        }

        .status-inactive {
            background: linear-gradient(135deg, #f59e0b, #ef4444);
            color: white;
        }

        .type-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .type-asset {
            background: rgba(16, 185, 129, 0.15);
            color: #047857;
        }

        .type-liability {
            background: rgba(239, 68, 68, 0.15);
            color: #dc2626;
        }

        .type-equity {
            background: rgba(59, 130, 246, 0.15);
            color: #1d4ed8;
        }

        .type-income {
            background: rgba(168, 85, 247, 0.15);
            color: #7c3aed;
        }

        .type-expense {
            background: rgba(245, 158, 11, 0.15);
            color: #d97706;
        }

        .balance-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .balance-debit {
            background: rgba(16, 185, 129, 0.15);
            color: #047857;
        }

        .balance-credit {
            background: rgba(239, 68, 68, 0.15);
            color: #dc2626;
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
            z-index: 9999;
        }

        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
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

        .search-input {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
        }

        .search-input:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
        }

        .filter-tag {
            padding: 8px 16px;
            border-radius: 25px;
            background: rgba(102, 126, 234, 0.1);
            color: #667eea;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .filter-tag:hover {
            background: rgba(102, 126, 234, 0.2);
            transform: translateY(-2px);
        }

        .filter-tag.active {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }

        .account-row {
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }

        .account-row:hover {
            transform: translateX(5px);
            background: rgba(102, 126, 234, 0.05);
            border-left-color: #667eea;
        }

        .tooltip {
            position: relative;
            cursor: help;
        }

        .tooltip-text {
            visibility: hidden;
            width: 200px;
            background: #1f2937;
            color: white;
            text-align: center;
            border-radius: 6px;
            padding: 8px;
            position: absolute;
            z-index: 1000;
            bottom: 125%;
            left: 50%;
            transform: translateX(-50%);
            opacity: 0;
            transition: opacity 0.3s;
            font-size: 12px;
        }

        .tooltip:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }
    </style>
</head>

<body>

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-book" title="Chart of Accounts"></i>
        <i class="floating-icon fas fa-file-invoice-dollar" title="General Ledger"></i>
        <i class="floating-icon fas fa-balance-scale" title="Balance Sheet"></i>
        <i class="floating-icon fas fa-chart-line" title="Financial Reports"></i>
        <i class="floating-icon fas fa-calculator" title="Accounting"></i>
        <i class="floating-icon fas fa-money-check-alt" title="Transactions"></i>
    </div>

    <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
    <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>

    <?php
    // Include sidebar
    include '../../includes/sidebar.php';
    ?>

    <!-- Main Content -->
    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header Section -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-book text-blue-600 mr-3"></i>Chart of Accounts
                    </h1>
                    <p class="text-gray-600">Manage your accounting structure and account classifications</p>
                </div>
                <div class="flex items-center space-x-4">
                    <button onclick="openAddAccountModal()"
                        class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                        <i class="fas fa-plus mr-2"></i> Add New Account
                    </button>
                    <a href="general_ledger.php"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-file-invoice-dollar mr-2"></i> General Ledger
                    </a>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-6 mb-8">
                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Total Accounts</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $total_accounts; ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-blue-100 flex items-center justify-center">
                            <i class="fas fa-list text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <div class="flex items-center text-sm">
                            <span class="text-green-600 mr-2"><i class="fas fa-check-circle"></i>
                                <?php echo $total_active; ?> active</span>
                            <span class="text-gray-400">•</span>
                            <span class="text-orange-600 ml-2"><?php echo $total_accounts - $total_active; ?>
                                inactive</span>
                        </div>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Assets</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                <?php echo isset($type_counts['Asset']) ? $type_counts['Asset']['total'] : 0; ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-green-100 flex items-center justify-center">
                            <i class="fas fa-building text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="type-badge type-asset">
                            <i class="fas fa-arrow-down"></i> Debit Balance
                        </span>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Liabilities</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                <?php echo isset($type_counts['Liability']) ? $type_counts['Liability']['total'] : 0; ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-red-100 flex items-center justify-center">
                            <i class="fas fa-file-invoice text-red-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="type-badge type-liability">
                            <i class="fas fa-arrow-up"></i> Credit Balance
                        </span>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Income</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                <?php echo isset($type_counts['Income']) ? $type_counts['Income']['total'] : 0; ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center">
                            <i class="fas fa-money-bill-wave text-purple-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="type-badge type-income">
                            <i class="fas fa-arrow-up"></i> Credit Balance
                        </span>
                    </div>
                </div>

                <div class="stat-card card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Expenses</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                <?php echo isset($type_counts['Expense']) ? $type_counts['Expense']['total'] : 0; ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-orange-100 flex items-center justify-center">
                            <i class="fas fa-receipt text-orange-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="type-badge type-expense">
                            <i class="fas fa-arrow-down"></i> Debit Balance
                        </span>
                    </div>
                </div>
            </div>

            <!-- Filters Section -->
            <div class="card p-6 mb-8">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center space-x-4">
                        <div class="relative">
                            <input type="text" id="searchInput" placeholder="Search accounts..."
                                value="<?php echo htmlspecialchars($filter_search); ?>"
                                class="search-input pl-10 pr-4 py-2.5 rounded-xl w-64 focus:outline-none">
                            <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                        </div>

                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">Type:</span>
                            <select id="typeFilter"
                                class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">All Types</option>
                                <option value="Asset" <?php echo $filter_type === 'Asset' ? 'selected' : ''; ?>>Assets
                                </option>
                                <option value="Liability" <?php echo $filter_type === 'Liability' ? 'selected' : ''; ?>>
                                    Liabilities</option>
                                <option value="Equity" <?php echo $filter_type === 'Equity' ? 'selected' : ''; ?>>Equity
                                </option>
                                <option value="Income" <?php echo $filter_type === 'Income' ? 'selected' : ''; ?>>Income
                                </option>
                                <option value="Expense" <?php echo $filter_type === 'Expense' ? 'selected' : ''; ?>>
                                    Expenses</option>
                            </select>
                        </div>

                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">Status:</span>
                            <select id="statusFilter"
                                class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">All Status</option>
                                <option value="active" <?php echo $filter_status === 'active' ? 'selected' : ''; ?>>Active
                                </option>
                                <option value="inactive" <?php echo $filter_status === 'inactive' ? 'selected' : ''; ?>>
                                    Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex items-center space-x-2">
                        <button onclick="applyFilters()"
                            class="px-4 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-all duration-300 flex items-center">
                            <i class="fas fa-filter mr-2"></i> Apply Filters
                        </button>
                        <?php if ($filter_type || $filter_search || $filter_status): ?>
                            <a href="chart_of_accounts.php"
                                class="px-4 py-2.5 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-all duration-300 flex items-center">
                                <i class="fas fa-times mr-2"></i> Clear
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Active Filter Tags -->
                <?php if ($filter_type || $filter_search || $filter_status): ?>
                    <div class="mt-4 pt-4 border-t border-gray-200">
                        <div class="flex flex-wrap gap-2">
                            <?php if ($filter_type): ?>
                                <span class="filter-tag active">
                                    <i class="fas fa-tag"></i> Type: <?php echo $filter_type; ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['type' => ''])); ?>" class="ml-2">
                                        <i class="fas fa-times"></i>
                                    </a>
                                </span>
                            <?php endif; ?>
                            <?php if ($filter_search): ?>
                                <span class="filter-tag active">
                                    <i class="fas fa-search"></i> Search: "<?php echo htmlspecialchars($filter_search); ?>"
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['search' => ''])); ?>"
                                        class="ml-2">
                                        <i class="fas fa-times"></i>
                                    </a>
                                </span>
                            <?php endif; ?>
                            <?php if ($filter_status): ?>
                                <span class="filter-tag active">
                                    <i class="fas fa-circle"></i> Status: <?php echo ucfirst($filter_status); ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => ''])); ?>"
                                        class="ml-2">
                                        <i class="fas fa-times"></i>
                                    </a>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Accounts Table -->
            <div class="card overflow-hidden">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xl font-bold text-gray-800">Accounts List</h2>
                        <div class="text-sm text-gray-500">
                            Showing <span class="font-semibold"><?php echo $result->num_rows; ?></span> accounts
                        </div>
                    </div>
                </div>

                <?php if ($result->num_rows > 0): ?>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Account No.</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Account Name</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Type</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Normal Balance</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Status</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php while ($account = $result->fetch_assoc()): ?>
                                    <tr class="account-row hover:bg-gray-50">
                                        <td class="px-6 py-4">
                                            <div class="font-mono text-sm font-semibold text-gray-800">
                                                <?php echo htmlspecialchars($account['account_number']); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="font-medium text-gray-900">
                                                <?php echo htmlspecialchars($account['account_name']); ?>
                                            </div>
                                            <div class="text-xs text-gray-500">Created:
                                                <?php echo date('M d, Y', strtotime($account['created_at'])); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php
                                            $type_classes = [
                                                'Asset' => 'type-asset',
                                                'Liability' => 'type-liability',
                                                'Equity' => 'type-equity',
                                                'Income' => 'type-income',
                                                'Expense' => 'type-expense'
                                            ];
                                            $type_icons = [
                                                'Asset' => 'fa-building',
                                                'Liability' => 'fa-file-invoice',
                                                'Equity' => 'fa-hand-holding-usd',
                                                'Income' => 'fa-money-bill-wave',
                                                'Expense' => 'fa-receipt'
                                            ];
                                            $account_type = $account['account_type'];
                                            ?>
                                            <span class="<?php echo $type_classes[$account_type]; ?> type-badge">
                                                <i class="fas <?php echo $type_icons[$account_type]; ?>"></i>
                                                <?php echo $account_type; ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php
                                            $balance_classes = [
                                                'Debit' => 'balance-debit',
                                                'Credit' => 'balance-credit'
                                            ];
                                            $balance_icons = [
                                                'Debit' => 'fa-arrow-down',
                                                'Credit' => 'fa-arrow-up'
                                            ];
                                            $normal_balance = $account['normal_balance'];
                                            ?>
                                            <span class="<?php echo $balance_classes[$normal_balance]; ?> balance-badge">
                                                <i class="fas <?php echo $balance_icons[$normal_balance]; ?>"></i>
                                                <?php echo $normal_balance; ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if ($account['is_active']): ?>
                                                <span class="status-badge status-active">
                                                    <i class="fas fa-check-circle"></i> Active
                                                </span>
                                            <?php else: ?>
                                                <span class="status-badge status-inactive">
                                                    <i class="fas fa-times-circle"></i> Inactive
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex items-center space-x-2">
                                                <a href="edit_account.php?id=<?php echo $account['id']; ?>"
                                                    class="p-2 text-blue-600 hover:text-blue-800 transition-colors duration-200 tooltip"
                                                    title="Edit Account">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <button
                                                    onclick="toggleAccountStatus(<?php echo $account['id']; ?>, <?php echo $account['is_active'] ? 'true' : 'false'; ?>)"
                                                    class="p-2 <?php echo $account['is_active'] ? 'text-orange-600 hover:text-orange-800' : 'text-green-600 hover:text-green-800'; ?> transition-colors duration-200 tooltip"
                                                    title="<?php echo $account['is_active'] ? 'Deactivate Account' : 'Activate Account'; ?>">
                                                    <i
                                                        class="fas <?php echo $account['is_active'] ? 'fa-pause' : 'fa-play'; ?>"></i>
                                                </button>
                                                <button
                                                    onclick="confirmDelete(<?php echo $account['id']; ?>, '<?php echo htmlspecialchars(addslashes($account['account_name'])); ?>')"
                                                    class="p-2 text-red-600 hover:text-red-800 transition-colors duration-200 tooltip"
                                                    title="Delete Account">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-12">
                        <i class="fas fa-book-open text-4xl text-gray-300 mb-4"></i>
                        <h3 class="text-lg font-medium text-gray-700 mb-2">No accounts found</h3>
                        <p class="text-gray-500 mb-6">Get started by creating your first account</p>
                        <button onclick="openAddAccountModal()"
                            class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium inline-flex items-center">
                            <i class="fas fa-plus mr-2"></i> Add First Account
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Help Section -->
            <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-8">
                <div class="card p-6">
                    <div class="flex items-center mb-4">
                        <div class="section-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                            <i class="fas fa-question-circle"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800">Account Numbering Guide</h3>
                    </div>
                    <div class="space-y-3 text-sm text-gray-600">
                        <div class="flex items-center">
                            <span class="font-mono bg-gray-100 px-2 py-1 rounded mr-2">1000-1999</span>
                            <span>Assets</span>
                        </div>
                        <div class="flex items-center">
                            <span class="font-mono bg-gray-100 px-2 py-1 rounded mr-2">2000-2999</span>
                            <span>Liabilities</span>
                        </div>
                        <div class="flex items-center">
                            <span class="font-mono bg-gray-100 px-2 py-1 rounded mr-2">3000-3999</span>
                            <span>Equity</span>
                        </div>
                        <div class="flex items-center">
                            <span class="font-mono bg-gray-100 px-2 py-1 rounded mr-2">4000-4999</span>
                            <span>Income/Revenue</span>
                        </div>
                        <div class="flex items-center">
                            <span class="font-mono bg-gray-100 px-2 py-1 rounded mr-2">5000-5999</span>
                            <span>Expenses</span>
                        </div>
                    </div>
                </div>

                <div class="card p-6">
                    <div class="flex items-center mb-4">
                        <div class="section-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                            <i class="fas fa-lightbulb"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800">Quick Tips</h3>
                    </div>
                    <ul class="space-y-2 text-sm text-gray-600">
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Start with the standard numbering system for consistency</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Deactivate accounts instead of deleting if they have transactions</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Use clear, descriptive account names</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mt-1 mr-2"></i>
                            <span>Review your chart of accounts quarterly for updates</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Account Modal -->
    <div id="addAccountModal" class="modal-overlay">
        <div class="modal-content">
            <div class="p-6 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-bold text-gray-800">
                        <i class="fas fa-plus-circle text-blue-600 mr-2"></i> Add New Account
                    </h3>
                    <button onclick="closeAddAccountModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>

            <form id="addAccountForm" action="add_account.php" method="POST" class="p-6">
                <div class="space-y-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Account Type *</label>
                        <select id="accountType" name="account_type" required
                            class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            onchange="updateAccountNumber()">
                            <option value="">Select Account Type</option>
                            <option value="Asset">Asset</option>
                            <option value="Liability">Liability</option>
                            <option value="Equity">Equity</option>
                            <option value="Income">Income</option>
                            <option value="Expense">Expense</option>
                        </select>
                        <div id="typeDescription" class="mt-2 text-sm text-gray-500"></div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Account Number *</label>
                        <input type="text" id="accountNumber" name="account_number" required
                            class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            placeholder="e.g., 1010">
                        <div class="mt-2 text-sm text-gray-500">
                            <span id="numberSuggestion"></span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Account Name *</label>
                        <input type="text" name="account_name" required
                            class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            placeholder="e.g., Cash in Bank">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Normal Balance *</label>
                        <div class="grid grid-cols-2 gap-4">
                            <label
                                class="flex items-center p-4 border border-gray-300 rounded-lg cursor-pointer hover:bg-blue-50">
                                <input type="radio" name="normal_balance" value="Debit" checked
                                    class="mr-3 h-5 w-5 text-blue-600">
                                <div>
                                    <span class="font-medium">Debit</span>
                                    <p class="text-sm text-gray-500">Assets, Expenses</p>
                                </div>
                            </label>
                            <label
                                class="flex items-center p-4 border border-gray-300 rounded-lg cursor-pointer hover:bg-blue-50">
                                <input type="radio" name="normal_balance" value="Credit"
                                    class="mr-3 h-5 w-5 text-blue-600">
                                <div>
                                    <span class="font-medium">Credit</span>
                                    <p class="text-sm text-gray-500">Liabilities, Equity, Income</p>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div>
                        <label class="flex items-center">
                            <input type="checkbox" name="is_active" value="1" checked
                                class="mr-3 h-5 w-5 text-blue-600">
                            <span class="text-sm text-gray-700">Account is active</span>
                        </label>
                    </div>
                </div>

                <div class="mt-8 flex justify-end space-x-4">
                    <button type="button" onclick="closeAddAccountModal()"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-all duration-300">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-6 py-2.5 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                        Create Account
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal-overlay">
        <div class="modal-content">
            <div class="p-6 border-b border-gray-200">
                <h3 class="text-xl font-bold text-gray-800">
                    <i class="fas fa-exclamation-triangle text-red-600 mr-2"></i> Confirm Deletion
                </h3>
            </div>
            <div class="p-6">
                <p class="text-gray-700 mb-4">Are you sure you want to delete account "<span
                        id="accountNameToDelete"></span>"?</p>
                <p class="text-sm text-gray-500 mb-6">If this account has transactions, it will be marked as inactive
                    instead of deleted.</p>
                <div class="flex justify-end space-x-4">
                    <button onclick="closeDeleteModal()"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-all duration-300">
                        Cancel
                    </button>
                    <a href="#" id="deleteConfirmLink"
                        class="px-6 py-2.5 bg-gradient-to-r from-red-500 to-pink-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                        Delete Account
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        function openAddAccountModal() {
            document.getElementById('addAccountModal').style.display = 'flex';
            updateAccountNumber();
        }

        function closeAddAccountModal() {
            document.getElementById('addAccountModal').style.display = 'none';
        }

        function openDeleteModal() {
            document.getElementById('deleteModal').style.display = 'flex';
        }

        function closeDeleteModal() {
            document.getElementById('deleteModal').style.display = 'none';
        }

        // Account type descriptions
        const typeDescriptions = {
            'Asset': 'Resources owned by the company (Cash, Inventory, Equipment)',
            'Liability': 'Company debts and obligations (Loans, Accounts Payable)',
            'Equity': 'Owner\'s interest in the company (Capital, Retained Earnings)',
            'Income': 'Revenue generated from business operations (Sales, Services)',
            'Expense': 'Costs incurred to generate revenue (Rent, Salaries, Utilities)'
        };

        // Update account number suggestion based on type
        function updateAccountNumber() {
            const type = document.getElementById('accountType').value;
            const numberField = document.getElementById('accountNumber');
            const suggestionSpan = document.getElementById('numberSuggestion');
            const descriptionDiv = document.getElementById('typeDescription');

            if (type) {
                // This would normally be an AJAX call to get the next number
                const ranges = {
                    'Asset': '1000-1999',
                    'Liability': '2000-2999',
                    'Equity': '3000-3999',
                    'Income': '4000-4999',
                    'Expense': '5000-5999'
                };

                descriptionDiv.innerHTML = `<i class="fas fa-info-circle"></i> ${typeDescriptions[type]}`;
                suggestionSpan.innerHTML = `Suggested range: ${ranges[type]}`;

                // Auto-fill with suggested number (in real app, get from server)
                if (!numberField.value) {
                    const suggested = getSuggestedNumber(type);
                    numberField.value = suggested;
                }
            } else {
                descriptionDiv.innerHTML = '';
                suggestionSpan.innerHTML = '';
            }
        }

        function getSuggestedNumber(type) {
            // In a real app, this would be an AJAX call to the server
            // For now, we'll use a simple mapping
            const suggestions = {
                'Asset': '1010',
                'Liability': '2010',
                'Equity': '3010',
                'Income': '4010',
                'Expense': '5010'
            };
            return suggestions[type] || '';
        }

        // Filter functions
        function applyFilters() {
            const type = document.getElementById('typeFilter').value;
            const search = document.getElementById('searchInput').value;
            const status = document.getElementById('statusFilter').value;

            const params = new URLSearchParams();
            if (type) params.set('type', type);
            if (search) params.set('search', search);
            if (status) params.set('status', status);

            window.location.href = 'chart_of_accounts.php?' + params.toString();
        }

        // Initialize filter inputs from URL
        document.addEventListener('DOMContentLoaded', function () {
            // Auto-submit search on Enter
            document.getElementById('searchInput').addEventListener('keypress', function (e) {
                if (e.key === 'Enter') {
                    applyFilters();
                }
            });

            // Show success/error message if any
            <?php if (isset($_SESSION['message'])): ?>
                const message = <?php echo json_encode($_SESSION['message']); ?>;
                showNotification(message.text, message.type);
                <?php unset($_SESSION['message']); ?>
            <?php endif; ?>
        });

        // Account management functions
        function confirmDelete(accountId, accountName) {
            document.getElementById('accountNameToDelete').textContent = accountName;
            const deleteLink = document.getElementById('deleteConfirmLink');
            deleteLink.href = `chart_of_accounts.php?delete=true&id=${accountId}`;
            openDeleteModal();
        }

        function toggleAccountStatus(accountId, isActive) {
            if (confirm(`Are you sure you want to ${isActive ? 'deactivate' : 'activate'} this account?`)) {
                window.location.href = `chart_of_accounts.php?toggle=true&id=${accountId}`;
            }
        }

        // Notification system
        function showNotification(message, type = 'success') {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium ${type === 'success' ? 'bg-green-500' : 'bg-red-500'}`;
            notification.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'} mr-2"></i>
                ${message}
            `;
            notification.style.zIndex = '9999';
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.style.opacity = '0';
                notification.style.transform = 'translateX(100%)';
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        // Close modals when clicking outside
        window.onclick = function (event) {
            const addModal = document.getElementById('addAccountModal');
            const deleteModal = document.getElementById('deleteModal');

            if (event.target === addModal) {
                closeAddAccountModal();
            }
            if (event.target === deleteModal) {
                closeDeleteModal();
            }
        }
    </script>

</body>

</html>
<?php
$stmt->close();
$conn->close();
?>