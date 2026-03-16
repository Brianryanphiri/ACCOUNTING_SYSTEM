<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once 'includes/quotation_functions.php';

$user_id = $_SESSION['user_id'];
$page_title = "Quotations - AccuFlow";
$page_section = 'quotations';

// Handle delete action
if (isset($_GET['delete']) && isset($_GET['id'])) {
    $quotation_id = intval($_GET['id']);
    
    // Check if quotation can be deleted
    $check_sql = "SELECT status FROM quotations WHERE id = ? AND created_by = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("ii", $quotation_id, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $quotation = $check_result->fetch_assoc();
        
        // Only allow deletion of draft quotations
        if ($quotation['status'] === 'Draft') {
            $delete_sql = "DELETE FROM quotations WHERE id = ? AND created_by = ?";
            $delete_stmt = $conn->prepare($delete_sql);
            $delete_stmt->bind_param("ii", $quotation_id, $user_id);
            
            if ($delete_stmt->execute()) {
                $_SESSION['message'] = ['type' => 'success', 'text' => 'Quotation deleted successfully'];
            } else {
                $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to delete quotation'];
            }
            $delete_stmt->close();
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Only draft quotations can be deleted'];
        }
    }
    $check_stmt->close();
    
    header("Location: index.php");
    exit;
}

// Handle status change
if (isset($_GET['status']) && isset($_GET['id'])) {
    $quotation_id = intval($_GET['id']);
    $new_status = $_GET['status'];
    
    $valid_statuses = ['Draft', 'Sent', 'Accepted', 'Rejected'];
    
    if (in_array($new_status, $valid_statuses)) {
        $update_sql = "UPDATE quotations SET status = ? WHERE id = ? AND created_by = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("sii", $new_status, $quotation_id, $user_id);
        
        if ($update_stmt->execute()) {
            if ($new_status === 'Sent') {
                $sent_sql = "UPDATE quotations SET sent_at = NOW() WHERE id = ?";
                $sent_stmt = $conn->prepare($sent_sql);
                $sent_stmt->bind_param("i", $quotation_id);
                $sent_stmt->execute();
                $sent_stmt->close();
            }
            
            $_SESSION['message'] = ['type' => 'success', 'text' => "Quotation marked as $new_status"];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to update quotation status'];
        }
        $update_stmt->close();
    }
    
    header("Location: index.php");
    exit;
}

// Get filter parameters
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
$filter_customer = isset($_GET['customer']) ? $_GET['customer'] : '';
$filter_date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$filter_date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$filter_search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query with filters
$query = "SELECT q.*, c.customer_name, c.customer_code, 
          CONCAT(u.first_name, ' ', u.last_name) as created_by_name
          FROM quotations q
          LEFT JOIN customers c ON q.customer_id = c.id
          LEFT JOIN users u ON q.created_by = u.id
          WHERE q.created_by = ?";
$params = [$user_id];
$types = "i";

if (!empty($filter_status) && $filter_status !== 'all') {
    $query .= " AND q.status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if (!empty($filter_customer)) {
    $query .= " AND q.customer_id = ?";
    $params[] = $filter_customer;
    $types .= "i";
}

if (!empty($filter_date_from)) {
    $query .= " AND q.quotation_date >= ?";
    $params[] = $filter_date_from;
    $types .= "s";
}

if (!empty($filter_date_to)) {
    $query .= " AND q.quotation_date <= ?";
    $params[] = $filter_date_to;
    $types .= "s";
}

if (!empty($filter_search)) {
    $query .= " AND (q.quotation_number LIKE ? OR c.customer_name LIKE ?)";
    $search_term = "%{$filter_search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "ss";
}

$query .= " ORDER BY q.created_at DESC";

// Get quotation statistics
$stats_query = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'Draft' THEN 1 ELSE 0 END) as draft_count,
    SUM(CASE WHEN status = 'Sent' THEN 1 ELSE 0 END) as sent_count,
    SUM(CASE WHEN status = 'Accepted' THEN 1 ELSE 0 END) as accepted_count,
    SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected_count,
    SUM(CASE WHEN status = 'Converted' THEN 1 ELSE 0 END) as converted_count,
    SUM(total_amount) as total_value,
    SUM(CASE WHEN status IN ('Accepted', 'Converted') THEN total_amount ELSE 0 END) as converted_value
    FROM quotations WHERE created_by = ?";

$stats_stmt = $conn->prepare($stats_query);
$stats_stmt->bind_param("i", $user_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();
$stats_stmt->close();

// Get customers for filter
$customers_query = "SELECT id, customer_name, customer_code FROM customers 
                    WHERE user_id = ? AND status = 'Active' 
                    ORDER BY customer_name";
$customers_stmt = $conn->prepare($customers_query);
$customers_stmt->bind_param("i", $user_id);
$customers_stmt->execute();
$customers_result = $customers_stmt->get_result();
$customers = [];
while ($customer = $customers_result->fetch_assoc()) {
    $customers[] = $customer;
}
$customers_stmt->close();

// Execute main query
$stmt = $conn->prepare($query);
if (strlen($types) > 1) {
    $stmt->bind_param($types, ...$params);
} else {
    $stmt->bind_param($types, $user_id);
}
$stmt->execute();
$result = $stmt->get_result();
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
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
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
        }
        
        /* Quotation-themed background */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Cpath d='M40 40 L80 40 L80 80 L40 80 Z' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }
        
        /* Main container */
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
        
        /* Status badges */
        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .status-draft {
            background: linear-gradient(135deg, #6b7280, #9ca3af);
            color: white;
        }
        
        .status-sent {
            background: linear-gradient(135deg, #3b82f6, #60a5fa);
            color: white;
        }
        
        .status-accepted {
            background: linear-gradient(135deg, #10b981, #34d399);
            color: white;
        }
        
        .status-rejected {
            background: linear-gradient(135deg, #ef4444, #f87171);
            color: white;
        }
        
        .status-converted {
            background: linear-gradient(135deg, #8b5cf6, #a78bfa);
            color: white;
        }
        
        .status-expired {
            background: linear-gradient(135deg, #f59e0b, #fbbf24);
            color: white;
        }
        
        /* Progress bar */
        .progress-bar {
            height: 8px;
            border-radius: 4px;
            overflow: hidden;
            background: #e5e7eb;
        }
        
        .progress-fill {
            height: 100%;
            border-radius: 4px;
            transition: width 0.5s ease;
        }
        
        /* Action buttons */
        .action-btn {
            padding: 8px 16px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .btn-primary:hover {
            background: linear-gradient(135deg, #5a6fd8 0%, #6b419c 100%);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
        }
        
        .btn-success:hover {
            background: linear-gradient(135deg, #0da271 0%, #2d70d5 100%);
        }
        
        /* Filter tags */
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
        
        /* Stats cards */
        .stat-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.4);
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 15px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }
        
        /* Table styling */
        .quotations-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .quotations-table thead {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .quotations-table th {
            padding: 16px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .quotations-table tbody tr {
            border-bottom: 1px solid #e5e7eb;
            transition: all 0.2s ease;
        }
        
        .quotations-table tbody tr:hover {
            background-color: #f9fafb;
            transform: scale(1.01);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }
        
        .quotations-table td {
            padding: 14px;
            font-size: 14px;
        }
        
        /* Quick actions */
        .quick-action {
            width: 100px;
            height: 100px;
            border-radius: 16px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: white;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .quick-action:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }
        
        .quick-action i {
            font-size: 2rem;
            margin-bottom: 10px;
        }
        
        .quick-action span {
            font-size: 12px;
            font-weight: 600;
            text-align: center;
        }
        
        /* Expiry warning */
        .expiry-warning {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.4);
            }
            70% {
                box-shadow: 0 0 0 10px rgba(245, 158, 11, 0);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(245, 158, 11, 0);
            }
        }
    </style>
</head>

<body>
    
    <?php include '../../../includes/sidebar.php'; ?>
    
    <!-- Main Content -->
    <div class="main-container">
        <div class="content-wrapper">
            
            <!-- Header Section -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-file-signature text-indigo-600 mr-3"></i>Quotations
                    </h1>
                    <p class="text-gray-600">Manage client quotes and proposals</p>
                </div>
                <div class="flex items-center space-x-4">
                    <button onclick="window.location.href='create_quotation.php'"
                            class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                        <i class="fas fa-plus mr-2"></i> New Quotation
                    </button>
                    <a href="../customers/customers.php"
                       class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-user-tie mr-2"></i> Customers
                    </a>
                </div>
            </div>
            
            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-6 mb-8">
                <div class="stat-card">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Total Quotations</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['total'] ?? 0; ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-blue-100 flex items-center justify-center">
                            <i class="fas fa-file-invoice text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="progress-bar">
                            <div class="progress-fill bg-blue-500" style="width: 100%"></div>
                        </div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Draft</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['draft_count'] ?? 0; ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-gray-100 flex items-center justify-center">
                            <i class="fas fa-edit text-gray-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="progress-bar">
                            <div class="progress-fill bg-gray-500" style="width: <?php echo $stats['total'] ? ($stats['draft_count'] / $stats['total']) * 100 : 0; ?>%"></div>
                        </div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Sent</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['sent_count'] ?? 0; ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-indigo-100 flex items-center justify-center">
                            <i class="fas fa-paper-plane text-indigo-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="progress-bar">
                            <div class="progress-fill bg-indigo-500" style="width: <?php echo $stats['total'] ? ($stats['sent_count'] / $stats['total']) * 100 : 0; ?>%"></div>
                        </div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Accepted</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['accepted_count'] ?? 0; ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-green-100 flex items-center justify-center">
                            <i class="fas fa-check-circle text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="progress-bar">
                            <div class="progress-fill bg-green-500" style="width: <?php echo $stats['total'] ? ($stats['accepted_count'] / $stats['total']) * 100 : 0; ?>%"></div>
                        </div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Converted</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['converted_count'] ?? 0; ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center">
                            <i class="fas fa-exchange-alt text-purple-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="progress-bar">
                            <div class="progress-fill bg-purple-500" style="width: <?php echo $stats['total'] ? ($stats['converted_count'] / $stats['total']) * 100 : 0; ?>%"></div>
                        </div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Total Value</p>
                            <h3 class="text-2xl font-bold text-gray-800">MWK <?php echo number_format($stats['total_value'] ?? 0, 2); ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-teal-100 flex items-center justify-center">
                            <i class="fas fa-money-bill-wave text-teal-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xs text-teal-600">
                            <i class="fas fa-chart-line mr-1"></i> MWK <?php echo number_format($stats['converted_value'] ?? 0, 2); ?> converted
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div class="card p-6 mb-8">
                <div class="flex items-center mb-6">
                    <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center mr-4">
                        <i class="fas fa-bolt text-white"></i>
                    </div>
                    <div>
                        <h2 class="text-xl font-bold text-gray-800">Quick Actions</h2>
                        <p class="text-gray-600">Frequently used quotation operations</p>
                    </div>
                </div>
                
                <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-6">
                    <div class="quick-action" onclick="window.location.href='create_quotation.php'">
                        <div class="w-14 h-14 rounded-full bg-gradient-to-br from-blue-100 to-blue-300 flex items-center justify-center mb-2">
                            <i class="fas fa-plus text-blue-600 text-2xl"></i>
                        </div>
                        <span>New Quotation</span>
                    </div>
                    
                    <div class="quick-action" onclick="window.location.href='#'" onclick="filterByStatus('Draft')">
                        <div class="w-14 h-14 rounded-full bg-gradient-to-br from-gray-100 to-gray-300 flex items-center justify-center mb-2">
                            <i class="fas fa-edit text-gray-600 text-2xl"></i>
                        </div>
                        <span>Drafts</span>
                    </div>
                    
                    <div class="quick-action" onclick="window.location.href='#'" onclick="filterByStatus('Sent')">
                        <div class="w-14 h-14 rounded-full bg-gradient-to-br from-indigo-100 to-indigo-300 flex items-center justify-center mb-2">
                            <i class="fas fa-paper-plane text-indigo-600 text-2xl"></i>
                        </div>
                        <span>Sent</span>
                    </div>
                    
                    <div class="quick-action" onclick="window.location.href='#'" onclick="filterByStatus('Accepted')">
                        <div class="w-14 h-14 rounded-full bg-gradient-to-br from-green-100 to-green-300 flex items-center justify-center mb-2">
                            <i class="fas fa-check-circle text-green-600 text-2xl"></i>
                        </div>
                        <span>Accepted</span>
                    </div>
                    
                    <div class="quick-action" onclick="window.location.href='#'" onclick="filterByStatus('Expired')">
                        <div class="w-14 h-14 rounded-full bg-gradient-to-br from-yellow-100 to-yellow-300 flex items-center justify-center mb-2">
                            <i class="fas fa-clock text-yellow-600 text-2xl"></i>
                        </div>
                        <span>Expired</span>
                    </div>
                    
                    <div class="quick-action" onclick="window.location.href='?status=all'">
                        <div class="w-14 h-14 rounded-full bg-gradient-to-br from-purple-100 to-purple-300 flex items-center justify-center mb-2">
                            <i class="fas fa-list text-purple-600 text-2xl"></i>
                        </div>
                        <span>View All</span>
                    </div>
                </div>
            </div>
            
            <!-- Filters Section -->
            <div class="card p-6 mb-8">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center space-x-4">
                        <div class="relative">
                            <input type="text" id="searchInput" placeholder="Search quotations..."
                                   value="<?php echo htmlspecialchars($filter_search); ?>"
                                   class="border border-gray-300 rounded-lg pl-10 pr-4 py-2.5 w-64 focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                        </div>
                        
                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">Status:</span>
                            <select id="statusFilter"
                                    class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">All Status</option>
                                <option value="Draft" <?php echo $filter_status === 'Draft' ? 'selected' : ''; ?>>Draft</option>
                                <option value="Sent" <?php echo $filter_status === 'Sent' ? 'selected' : ''; ?>>Sent</option>
                                <option value="Accepted" <?php echo $filter_status === 'Accepted' ? 'selected' : ''; ?>>Accepted</option>
                                <option value="Rejected" <?php echo $filter_status === 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
                                <option value="Converted" <?php echo $filter_status === 'Converted' ? 'selected' : ''; ?>>Converted</option>
                                <option value="Expired" <?php echo $filter_status === 'Expired' ? 'selected' : ''; ?>>Expired</option>
                            </select>
                        </div>
                        
                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">Customer:</span>
                            <select id="customerFilter"
                                    class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">All Customers</option>
                                <?php foreach ($customers as $customer): ?>
                                <option value="<?php echo $customer['id']; ?>" 
                                        <?php echo $filter_customer == $customer['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($customer['customer_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="flex items-center space-x-2">
                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">From:</span>
                            <input type="date" id="dateFromFilter" value="<?php echo $filter_date_from; ?>"
                                   class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        
                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">To:</span>
                            <input type="date" id="dateToFilter" value="<?php echo $filter_date_to; ?>"
                                   class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        
                        <button onclick="applyFilters()"
                                class="action-btn btn-primary">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        
                        <?php if ($filter_status || $filter_customer || $filter_date_from || $filter_date_to || $filter_search): ?>
                        <a href="index.php"
                           class="action-btn bg-white border border-gray-300 text-gray-700 hover:bg-gray-50">
                            <i class="fas fa-times"></i> Clear
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Active Filter Tags -->
                <?php if ($filter_status || $filter_customer || $filter_date_from || $filter_date_to || $filter_search): ?>
                <div class="mt-4 pt-4 border-t border-gray-200">
                    <div class="flex flex-wrap gap-2">
                        <?php if ($filter_status): ?>
                        <span class="filter-tag active">
                            <i class="fas fa-tag"></i> Status: <?php echo $filter_status; ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => ''])); ?>" class="ml-2">
                                <i class="fas fa-times"></i>
                            </a>
                        </span>
                        <?php endif; ?>
                        
                        <?php if ($filter_customer): 
                            $customer_name = '';
                            foreach ($customers as $c) {
                                if ($c['id'] == $filter_customer) {
                                    $customer_name = $c['customer_name'];
                                    break;
                                }
                            }
                        ?>
                        <span class="filter-tag active">
                            <i class="fas fa-user-tie"></i> Customer: <?php echo htmlspecialchars($customer_name); ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['customer' => ''])); ?>" class="ml-2">
                                <i class="fas fa-times"></i>
                            </a>
                        </span>
                        <?php endif; ?>
                        
                        <?php if ($filter_date_from): ?>
                        <span class="filter-tag active">
                            <i class="fas fa-calendar"></i> From: <?php echo $filter_date_from; ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['date_from' => ''])); ?>" class="ml-2">
                                <i class="fas fa-times"></i>
                            </a>
                        </span>
                        <?php endif; ?>
                        
                        <?php if ($filter_date_to): ?>
                        <span class="filter-tag active">
                            <i class="fas fa-calendar"></i> To: <?php echo $filter_date_to; ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['date_to' => ''])); ?>" class="ml-2">
                                <i class="fas fa-times"></i>
                            </a>
                        </span>
                        <?php endif; ?>
                        
                        <?php if ($filter_search): ?>
                        <span class="filter-tag active">
                            <i class="fas fa-search"></i> Search: "<?php echo htmlspecialchars($filter_search); ?>"
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['search' => ''])); ?>" class="ml-2">
                                <i class="fas fa-times"></i>
                            </a>
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Quotations Table -->
            <div class="card overflow-hidden">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xl font-bold text-gray-800">Quotations List</h2>
                        <div class="text-sm text-gray-500">
                            Showing <span class="font-semibold"><?php echo $result->num_rows; ?></span> quotations
                        </div>
                    </div>
                </div>
                
                <?php if ($result->num_rows > 0): ?>
                <div class="overflow-x-auto">
                    <table class="quotations-table">
                        <thead>
                            <tr>
                                <th>Quotation #</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th>Expiry</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Created By</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($quotation = $result->fetch_assoc()): 
                                // Check if quotation is expired
                                $is_expired = (strtotime($quotation['expiry_date']) < time() && 
                                               !in_array($quotation['status'], ['Accepted', 'Rejected', 'Converted']));
                                
                                if ($is_expired && $quotation['status'] !== 'Expired') {
                                    // Auto-update expired quotations
                                    $update_sql = "UPDATE quotations SET status = 'Expired' WHERE id = ?";
                                    $update_stmt = $conn->prepare($update_sql);
                                    $update_stmt->bind_param("i", $quotation['id']);
                                    $update_stmt->execute();
                                    $update_stmt->close();
                                    $quotation['status'] = 'Expired';
                                }
                            ?>
                            <tr class="<?php echo $is_expired ? 'expiry-warning' : ''; ?>">
                                <td>
                                    <div class="font-mono font-semibold text-gray-800">
                                        <?php echo htmlspecialchars($quotation['quotation_number']); ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="font-medium text-gray-900">
                                        <?php echo htmlspecialchars($quotation['customer_name']); ?>
                                    </div>
                                    <div class="text-xs text-gray-500"><?php echo htmlspecialchars($quotation['customer_code']); ?></div>
                                </td>
                                <td>
                                    <div class="text-sm text-gray-800">
                                        <?php echo date('M d, Y', strtotime($quotation['quotation_date'])); ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="text-sm <?php echo $is_expired ? 'text-red-600' : 'text-gray-800'; ?>">
                                        <?php echo date('M d, Y', strtotime($quotation['expiry_date'])); ?>
                                        <?php if ($is_expired): ?>
                                        <div class="text-xs text-red-500">Expired</div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="font-bold text-gray-800">
                                        MWK <?php echo number_format($quotation['total_amount'], 2); ?>
                                    </div>
                                </td>
                                <td>
                                    <?php
                                    $status_classes = [
                                        'Draft' => 'status-draft',
                                        'Sent' => 'status-sent',
                                        'Accepted' => 'status-accepted',
                                        'Rejected' => 'status-rejected',
                                        'Converted' => 'status-converted',
                                        'Expired' => 'status-expired'
                                    ];
                                    ?>
                                    <span class="status-badge <?php echo $status_classes[$quotation['status']]; ?>">
                                        <i class="fas 
                                            <?php 
                                            if ($quotation['status'] == 'Draft') echo 'fa-edit';
                                            elseif ($quotation['status'] == 'Sent') echo 'fa-paper-plane';
                                            elseif ($quotation['status'] == 'Accepted') echo 'fa-check-circle';
                                            elseif ($quotation['status'] == 'Rejected') echo 'fa-times-circle';
                                            elseif ($quotation['status'] == 'Converted') echo 'fa-exchange-alt';
                                            elseif ($quotation['status'] == 'Expired') echo 'fa-clock';
                                            ?>
                                        "></i>
                                        <?php echo $quotation['status']; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="text-sm text-gray-700">
                                        <?php echo htmlspecialchars($quotation['created_by_name']); ?>
                                    </div>
                                    <div class="text-xs text-gray-500">
                                        <?php echo date('M d', strtotime($quotation['created_at'])); ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="flex items-center space-x-2">
                                        <a href="view_quotation.php?id=<?php echo $quotation['id']; ?>"
                                           class="p-2 text-blue-600 hover:text-blue-800 transition-colors duration-200"
                                           title="View Quotation">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        
                                        <?php if ($quotation['status'] === 'Draft'): ?>
                                        <a href="edit_quotation.php?id=<?php echo $quotation['id']; ?>"
                                           class="p-2 text-yellow-600 hover:text-yellow-800 transition-colors duration-200"
                                           title="Edit Quotation">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <?php endif; ?>
                                        
                                        <a href="print_quotation.php?id=<?php echo $quotation['id']; ?>" target="_blank"
                                           class="p-2 text-gray-600 hover:text-gray-800 transition-colors duration-200"
                                           title="Print Quotation">
                                            <i class="fas fa-print"></i>
                                        </a>
                                        
                                        <?php if ($quotation['status'] === 'Accepted'): ?>
                                        <a href="convert_to_invoice.php?id=<?php echo $quotation['id']; ?>"
                                           class="p-2 text-green-600 hover:text-green-800 transition-colors duration-200"
                                           title="Convert to Invoice">
                                            <i class="fas fa-exchange-alt"></i>
                                        </a>
                                        <?php endif; ?>
                                        
                                        <?php if ($quotation['status'] === 'Draft'): ?>
                                        <button onclick="confirmDelete(<?php echo $quotation['id']; ?>, '<?php echo htmlspecialchars(addslashes($quotation['quotation_number'])); ?>')"
                                                class="p-2 text-red-600 hover:text-red-800 transition-colors duration-200"
                                                title="Delete Quotation">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                        <?php endif; ?>
                                        
                                        <!-- Status Actions -->
                                        <div class="relative group">
                                            <button class="p-2 text-purple-600 hover:text-purple-800 transition-colors duration-200"
                                                    title="Change Status">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <div class="absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-50 hidden group-hover:block">
                                                <div class="py-1">
                                                    <?php if ($quotation['status'] === 'Draft'): ?>
                                                    <button onclick="updateStatus(<?php echo $quotation['id']; ?>, 'Sent')"
                                                            class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                                        <i class="fas fa-paper-plane mr-2 text-blue-500"></i> Mark as Sent
                                                    </button>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($quotation['status'] === 'Sent'): ?>
                                                    <button onclick="updateStatus(<?php echo $quotation['id']; ?>, 'Accepted')"
                                                            class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                                        <i class="fas fa-check-circle mr-2 text-green-500"></i> Mark as Accepted
                                                    </button>
                                                    <button onclick="updateStatus(<?php echo $quotation['id']; ?>, 'Rejected')"
                                                            class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                                        <i class="fas fa-times-circle mr-2 text-red-500"></i> Mark as Rejected
                                                    </button>
                                                    <?php endif; ?>
                                                    
                                                    <button onclick="window.location.href='email_quotation.php?id=<?php echo $quotation['id']; ?>'"
                                                            class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                                        <i class="fas fa-envelope mr-2 text-indigo-500"></i> Email to Client
                                                    </button>
                                                    
                                                    <a href="download_quotation.php?id=<?php echo $quotation['id']; ?>"
                                                       class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                                        <i class="fas fa-download mr-2 text-gray-500"></i> Download PDF
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <div class="p-6 border-t border-gray-200">
                    <div class="flex items-center justify-between">
                        <div class="text-sm text-gray-500">
                            Showing <?php echo $result->num_rows; ?> of <?php echo $stats['total']; ?> quotations
                        </div>
                        <div class="flex space-x-2">
                            <button class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                                <i class="fas fa-chevron-left"></i> Previous
                            </button>
                            <button class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                1
                            </button>
                            <button class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                                Next <i class="fas fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                </div>
                
                <?php else: ?>
                <div class="text-center py-12">
                    <i class="fas fa-file-signature text-4xl text-gray-300 mb-4"></i>
                    <h3 class="text-lg font-medium text-gray-700 mb-2">No quotations found</h3>
                    <p class="text-gray-500 mb-6">Get started by creating your first quotation</p>
                    <button onclick="window.location.href='create_quotation.php'"
                            class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium inline-flex items-center">
                        <i class="fas fa-plus mr-2"></i> Create First Quotation
                    </button>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Recent Activity -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mt-8">
                <!-- Conversion Rate -->
                <div class="card p-6">
                    <div class="flex items-center mb-6">
                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-teal-600 flex items-center justify-center mr-4">
                            <i class="fas fa-chart-line text-white"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">Conversion Rate</h2>
                            <p class="text-gray-600">Quotation to invoice performance</p>
                        </div>
                    </div>
                    
                    <div class="mb-6">
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-gray-700">Conversion Rate</span>
                            <span class="font-bold text-green-600">
                                <?php 
                                $sent_total = $stats['sent_count'] + $stats['accepted_count'] + $stats['converted_count'];
                                $conversion_rate = $sent_total > 0 ? ($stats['converted_count'] / $sent_total) * 100 : 0;
                                echo number_format($conversion_rate, 1); ?>%
                            </span>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill bg-green-500" style="width: <?php echo min(100, $conversion_rate); ?>%"></div>
                        </div>
                    </div>
                    
                    <div class="space-y-3">
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Total Sent</span>
                            <span class="font-medium"><?php echo $sent_total; ?></span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Converted</span>
                            <span class="font-medium"><?php echo $stats['converted_count']; ?></span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Pending</span>
                            <span class="font-medium"><?php echo $stats['sent_count']; ?></span>
                        </div>
                    </div>
                </div>
                
                <!-- Recent Activity -->
                <div class="card p-6 lg:col-span-2">
                    <div class="flex items-center mb-6">
                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-500 to-pink-600 flex items-center justify-center mr-4">
                            <i class="fas fa-history text-white"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">Recent Activity</h2>
                            <p class="text-gray-600">Latest quotation updates</p>
                        </div>
                    </div>
                    
                    <div class="space-y-4">
                        <?php 
                        // Get recent activity
                        $activity_query = "SELECT q.*, c.customer_name, 
                                          CONCAT(u.first_name, ' ', u.last_name) as creator_name
                                          FROM quotations q
                                          LEFT JOIN customers c ON q.customer_id = c.id
                                          LEFT JOIN users u ON q.created_by = u.id
                                          WHERE q.created_by = ?
                                          ORDER BY q.updated_at DESC 
                                          LIMIT 5";
                        $activity_stmt = $conn->prepare($activity_query);
                        $activity_stmt->bind_param("i", $user_id);
                        $activity_stmt->execute();
                        $activity_result = $activity_stmt->get_result();
                        
                        if ($activity_result->num_rows > 0):
                            while ($activity = $activity_result->fetch_assoc()):
                                $time_ago = time() - strtotime($activity['updated_at']);
                                if ($time_ago < 3600) {
                                    $time_text = floor($time_ago / 60) . " minutes ago";
                                } elseif ($time_ago < 86400) {
                                    $time_text = floor($time_ago / 3600) . " hours ago";
                                } else {
                                    $time_text = floor($time_ago / 86400) . " days ago";
                                }
                        ?>
                        <div class="flex items-center justify-between p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                            <div class="flex items-center">
                                <div class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center mr-3">
                                    <i class="fas fa-file-signature text-gray-600"></i>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-800">
                                        <?php echo htmlspecialchars($activity['customer_name']); ?>
                                    </p>
                                    <p class="text-xs text-gray-500">
                                        <?php echo $activity['quotation_number']; ?> • <?php echo $activity['status']; ?>
                                    </p>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="font-bold text-gray-800">MWK <?php echo number_format($activity['total_amount'], 2); ?></p>
                                <p class="text-xs text-gray-500"><?php echo $time_text; ?></p>
                            </div>
                        </div>
                        <?php 
                            endwhile;
                        else:
                        ?>
                        <div class="text-center py-8 text-gray-500">
                            <i class="fas fa-history text-2xl mb-2 block"></i>
                            <p>No recent activity</p>
                        </div>
                        <?php endif; 
                        $activity_stmt->close();
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Success/Error Messages -->
    <?php if (isset($_SESSION['message'])): ?>
    <div id="notification" class="fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium z-50 
        <?php echo $_SESSION['message']['type'] == 'success' ? 'bg-green-500' : 'bg-red-500'; ?>">
        <i class="fas <?php echo $_SESSION['message']['type'] == 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> mr-2"></i>
        <?php echo $_SESSION['message']['text']; ?>
    </div>
    <?php 
        unset($_SESSION['message']);
    endif; 
    ?>
    
    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
        <div class="bg-white rounded-xl p-6 max-w-md w-full mx-4">
            <div class="flex items-center mb-4">
                <div class="w-12 h-12 rounded-full bg-red-100 flex items-center justify-center mr-4">
                    <i class="fas fa-exclamation-triangle text-red-600 text-xl"></i>
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-800">Confirm Deletion</h3>
                    <p class="text-gray-600">Are you sure you want to delete this quotation?</p>
                </div>
            </div>
            
            <div class="mb-6">
                <p class="text-sm text-gray-700 mb-2">Quotation #<span id="deleteQuotationNumber"></span></p>
                <p class="text-xs text-gray-500">This action cannot be undone.</p>
            </div>
            
            <div class="flex justify-end space-x-4">
                <button onclick="closeDeleteModal()"
                        class="px-5 py-2 border-2 border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-all duration-300">
                    Cancel
                </button>
                <a href="#" id="deleteConfirmLink"
                   class="px-6 py-2 bg-gradient-to-r from-red-500 to-pink-600 text-white rounded-lg hover:opacity-90 transition-all duration-300 font-medium">
                    Delete Quotation
                </a>
            </div>
        </div>
    </div>
    
    <script>
        // Filter functions
        function applyFilters() {
            const status = document.getElementById('statusFilter').value;
            const customer = document.getElementById('customerFilter').value;
            const dateFrom = document.getElementById('dateFromFilter').value;
            const dateTo = document.getElementById('dateToFilter').value;
            const search = document.getElementById('searchInput').value;
            
            const params = new URLSearchParams();
            if (status) params.set('status', status);
            if (customer) params.set('customer', customer);
            if (dateFrom) params.set('date_from', dateFrom);
            if (dateTo) params.set('date_to', dateTo);
            if (search) params.set('search', search);
            
            window.location.href = 'index.php?' + params.toString();
        }
        
        function filterByStatus(status) {
            window.location.href = 'index.php?status=' + status;
        }
        
        // Auto-apply search on Enter
        document.getElementById('searchInput').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                applyFilters();
            }
        });
        
        // Status update function
        function updateStatus(quotationId, status) {
            if (confirm('Are you sure you want to mark this quotation as ' + status + '?')) {
                window.location.href = 'index.php?status=' + status + '&id=' + quotationId;
            }
        }
        
        // Delete confirmation
        function confirmDelete(quotationId, quotationNumber) {
            document.getElementById('deleteQuotationNumber').textContent = quotationNumber;
            const deleteLink = document.getElementById('deleteConfirmLink');
            deleteLink.href = 'index.php?delete=true&id=' + quotationId;
            
            document.getElementById('deleteModal').classList.remove('hidden');
        }
        
        function closeDeleteModal() {
            document.getElementById('deleteModal').classList.add('hidden');
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('deleteModal');
            if (event.target === modal) {
                closeDeleteModal();
            }
        }
        
        // Auto-hide notification
        <?php if (isset($_SESSION['message'])): ?>
        setTimeout(() => {
            const notification = document.getElementById('notification');
            if (notification) {
                notification.style.opacity = '0';
                notification.style.transform = 'translateX(100%)';
                setTimeout(() => notification.remove(), 300);
            }
        }, 3000);
        <?php endif; ?>
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey || e.metaKey) {
                switch(e.key) {
                    case 'n':
                        e.preventDefault();
                        window.location.href = 'create_quotation.php';
                        break;
                    case 'f':
                        e.preventDefault();
                        document.getElementById('searchInput').focus();
                        break;
                    case 'e':
                        e.preventDefault();
                        if (window.location.href.includes('view_quotation.php')) {
                            const id = new URLSearchParams(window.location.search).get('id');
                            window.location.href = 'edit_quotation.php?id=' + id;
                        }
                        break;
                }
            }
        });
        
        // Auto-check for expired quotations
        setInterval(() => {
            // In a real app, you might want to refresh the page or update via AJAX
            console.log('Checking for expired quotations...');
        }, 60000); // Check every minute
    </script>
</body>

</html>

<?php
$stmt->close();
$conn->close();
?>