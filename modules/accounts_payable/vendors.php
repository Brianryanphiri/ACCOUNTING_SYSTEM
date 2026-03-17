<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../includes/db_connect.php';
require_once __DIR__ . '/../../includes/functions.php';

$user_id = $_SESSION['user_id'];

// Handle vendor deletion
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $vendor_id = $_GET['delete'];

    // Check if vendor has bills
    $sql = "SELECT COUNT(*) as bill_count FROM bills WHERE vendor_id = ? AND user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $vendor_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    if ($row['bill_count'] > 0) {
        $_SESSION['error_message'] = "Cannot delete vendor. Vendor has associated bills.";
    } else {
        // Delete vendor
        $sql = "DELETE FROM vendors WHERE id = ? AND user_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $vendor_id, $user_id);

        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Vendor deleted successfully!";
        } else {
            $_SESSION['error_message'] = "Error deleting vendor: " . $stmt->error;
        }
    }

    header("Location: vendors.php");
    exit;
}

// Handle vendor status toggle - FIXED: Working query
if (isset($_GET['toggle_status']) && is_numeric($_GET['toggle_status'])) {
    $vendor_id = $_GET['toggle_status'];

    $sql = "UPDATE vendors SET status = CASE WHEN status = 'Active' THEN 'Inactive' ELSE 'Active' END WHERE id = ? AND user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $vendor_id, $user_id);

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Vendor status updated!";
    } else {
        $_SESSION['error_message'] = "Error updating vendor status.";
    }

    header("Location: vendors.php");
    exit;
}

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Search and filter
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Build query
$where_conditions = ["user_id = ?"];
$params = [$user_id];
$types = 'i';

if (!empty($search)) {
    $where_conditions[] = "(vendor_name LIKE ? OR email LIKE ? OR phone LIKE ? OR contact_person LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $types .= 'ssss';
}

if (!empty($status_filter)) {
    $where_conditions[] = "status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

$where_sql = 'WHERE ' . implode(' AND ', $where_conditions);

// Get total vendors count
$count_sql = "SELECT COUNT(*) as total FROM vendors $where_sql";
$stmt = $conn->prepare($count_sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$total_vendors = $result->fetch_assoc()['total'] ?? 0;
$total_pages = ceil($total_vendors / $per_page);

// Get vendors with pagination
$sql = "SELECT * FROM vendors $where_sql ORDER BY vendor_name LIMIT ? OFFSET ?";
$params[] = $per_page;
$params[] = $offset;
$types .= 'ii';

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$vendors = [];
while ($row = $result->fetch_assoc()) {
    $vendors[] = $row;
}

// Get vendor statistics
$vendor_stats = [
    'total_vendors' => $total_vendors,
    'active_vendors' => 0,
    'total_billed' => 0,
    'avg_bills_per_vendor' => 0
];

// Get active vendors count
$sql = "SELECT COUNT(*) as count FROM vendors WHERE user_id = ? AND status = 'Active'";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$vendor_stats['active_vendors'] = $row['count'] ?? 0;

// Get total billed amount
$sql = "SELECT SUM(b.total_amount) as total_billed, COUNT(DISTINCT b.vendor_id) as vendors_with_bills
        FROM bills b
        JOIN vendors v ON b.vendor_id = v.id
        WHERE b.user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $vendor_stats['total_billed'] = $row['total_billed'] ?? 0;
    $vendor_stats['avg_bills_per_vendor'] = $row['vendors_with_bills'] > 0 ?
        round($vendor_stats['total_vendors'] / $row['vendors_with_bills'], 1) : 0;
}

// Get top vendors by bill amount - FIXED: Join properly and filter by user_id
$top_vendors = [];
$sql = "SELECT v.id, v.vendor_name, COUNT(b.id) as bill_count, 
        SUM(b.total_amount) as total_billed, AVG(b.total_amount) as avg_bill_amount
        FROM vendors v
        LEFT JOIN bills b ON v.id = b.vendor_id AND b.user_id = ?
        WHERE v.user_id = ?
        GROUP BY v.id, v.vendor_name
        ORDER BY total_billed DESC
        LIMIT 5";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $user_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $top_vendors[] = $row;
}

$page_title = "Vendor Management - Accounts Payable";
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
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <!-- DataTables CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.tailwindcss.min.css">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Vendor-themed background pattern */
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

        /* Floating Vendor/Icons */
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
            color: #667eea;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 8%;
            animation-delay: 0s;
            color: #667eea;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 12%;
            animation-delay: -3s;
            color: #764ba2;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 10%;
            animation-delay: -5s;
            color: #10b981;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 15%;
            animation-delay: -7s;
            color: #f59e0b;
            font-size: 2.6rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 8%;
            animation-delay: -9s;
            color: #ef4444;
            font-size: 3rem;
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

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Card styling */
        .vendor-card {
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

        .vendor-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .vendor-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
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

        /* Button styling */
        .btn {
            padding: 10px 20px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
            border: none;
            cursor: pointer;
            font-size: 14px;
        }

        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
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

        .btn-warning {
            background: linear-gradient(135deg, #f59e0b 0%, #ec4899 100%);
            color: white;
        }

        .btn-warning:hover {
            background: linear-gradient(135deg, #e08e0a 0%, #d43a87 100%);
        }

        .btn-danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }

        .btn-danger:hover {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
        }

        /* Table styling */
        .vendor-table {
            width: 100%;
            border-collapse: collapse;
        }

        .vendor-table thead {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .vendor-table th {
            padding: 16px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .vendor-table tbody tr {
            border-bottom: 1px solid #e5e7eb;
            transition: all 0.2s ease;
        }

        .vendor-table tbody tr:hover {
            background-color: #f9fafb;
            transform: scale(1.01);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        .vendor-table td {
            padding: 14px;
            font-size: 14px;
        }

        /* Status badges */
        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }

        .status-active {
            background: linear-gradient(135deg, #10b981 0%, #3b82f6 100%);
            color: white;
        }

        .status-inactive {
            background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
            color: white;
        }

        .status-pending {
            background: linear-gradient(135deg, #f59e0b 0%, #ec4899 100%);
            color: white;
        }

        /* Search and filter */
        .search-container {
            position: relative;
        }

        .search-input {
            padding: 12px 45px 12px 20px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            width: 100%;
            font-size: 15px;
            transition: all 0.3s ease;
        }

        .search-input:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
            outline: none;
        }

        .search-icon {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #6b7280;
        }

        /* Modal styling */
        .modal {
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
            border-radius: 20px;
            padding: 30px;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.2);
        }

        /* Vendor card in list */
        .vendor-list-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            border: 1px solid #e5e7eb;
        }

        .vendor-list-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            border-color: #667eea;
        }

        /* Empty state */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
        }

        .empty-state-icon {
            font-size: 4rem;
            color: #9ca3af;
            margin-bottom: 20px;
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin-top: 30px;
        }

        .page-link {
            padding: 8px 16px;
            border-radius: 8px;
            background: white;
            color: #374151;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            border: 1px solid #e5e7eb;
        }

        .page-link:hover {
            background: #f3f4f6;
            transform: translateY(-2px);
        }

        .page-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-color: transparent;
        }
    </style>
</head>

<body class="py-8">

    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-building" title="Vendors"></i>
        <i class="floating-icon fas fa-handshake" title="Partnership"></i>
        <i class="floating-icon fas fa-users" title="Network"></i>
        <i class="floating-icon fas fa-address-book" title="Contacts"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <div class="text-center mb-6">
                <div
                    class="w-16 h-16 rounded-full bg-gradient-to-br from-red-100 to-red-300 flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-exclamation-triangle text-red-600 text-2xl"></i>
                </div>
                <h3 class="text-xl font-bold text-gray-800 mb-2">Delete Vendor</h3>
                <p class="text-gray-600" id="deleteMessage">Are you sure you want to delete this vendor? This action
                    cannot be undone.</p>
            </div>
            <div class="flex justify-center gap-4">
                <button onclick="closeModal()" class="btn bg-gray-200 text-gray-700 hover:bg-gray-300">
                    Cancel
                </button>
                <button id="confirmDelete" class="btn btn-danger">
                    <i class="fas fa-trash mr-2"></i> Delete Vendor
                </button>
            </div>
        </div>
    </div>

    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-10">
            <div>
                <h1 class="text-4xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-building text-blue-600 mr-4"></i>Vendor Management
                </h1>
                <p class="text-gray-600">Manage your vendor relationships and track vendor performance</p>
            </div>
            <div class="flex items-center space-x-4">
                <button onclick="window.location.href='accounts_payable.php'"
                    class="btn bg-white border-2 border-gray-300 text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-arrow-left mr-2"></i> Back to AP
                </button>
                <button onclick="window.location.href='add_vendor.php'" class="btn btn-primary">
                    <i class="fas fa-plus mr-2"></i> Add New Vendor
                </button>
            </div>
        </div>

        <!-- Display Messages -->
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="mb-6 p-4 bg-gradient-to-r from-green-50 to-green-100 border border-green-200 rounded-xl">
                <div class="flex items-center">
                    <i class="fas fa-check-circle text-green-600 text-xl mr-3"></i>
                    <div>
                        <p class="font-medium text-green-800"><?= $_SESSION['success_message'] ?></p>
                    </div>
                </div>
            </div>
            <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="mb-6 p-4 bg-gradient-to-r from-red-50 to-red-100 border border-red-200 rounded-xl">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-red-600 text-xl mr-3"></i>
                    <div>
                        <p class="font-medium text-red-800"><?= $_SESSION['error_message'] ?></p>
                    </div>
                </div>
            </div>
            <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
            <!-- Total Vendors -->
            <div class="stat-card border-l-5 border-blue-500">
                <div class="stat-icon bg-gradient-to-br from-blue-100 to-blue-300 text-blue-700">
                    <i class="fas fa-building"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-800 mb-2">
                    <?= number_format($vendor_stats['total_vendors']) ?>
                </h3>
                <p class="text-gray-600 text-sm mb-1">Total Vendors</p>
                <p class="text-blue-600 text-xs">
                    <i class="fas fa-chart-line mr-1"></i> All vendor accounts
                </p>
            </div>

            <!-- Active Vendors -->
            <div class="stat-card border-l-5 border-green-500">
                <div class="stat-icon bg-gradient-to-br from-green-100 to-green-300 text-green-700">
                    <i class="fas fa-check-circle"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-800 mb-2">
                    <?= number_format($vendor_stats['active_vendors']) ?>
                </h3>
                <p class="text-gray-600 text-sm mb-1">Active Vendors</p>
                <p class="text-green-600 text-xs">
                    <i class="fas fa-user-check mr-1"></i> Currently active
                </p>
            </div>

            <!-- Total Billed -->
            <div class="stat-card border-l-5 border-purple-500">
                <div class="stat-icon bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-800 mb-2">
                    MWK <?= number_format($vendor_stats['total_billed'], 2) ?>
                </h3>
                <p class="text-gray-600 text-sm mb-1">Total Billed</p>
                <p class="text-purple-600 text-xs">
                    <i class="fas fa-chart-bar mr-1"></i> Lifetime billing
                </p>
            </div>

            <!-- Avg Bills/Vendor -->
            <div class="stat-card border-l-5 border-orange-500">
                <div class="stat-icon bg-gradient-to-br from-orange-100 to-orange-300 text-orange-700">
                    <i class="fas fa-chart-pie"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-800 mb-2">
                    <?= number_format($vendor_stats['avg_bills_per_vendor'], 1) ?>
                </h3>
                <p class="text-gray-600 text-sm mb-1">Avg. Bills/Vendor</p>
                <p class="text-orange-600 text-xs">
                    <i class="fas fa-balance-scale mr-1"></i> Average engagement
                </p>
            </div>
        </div>

        <!-- Search and Filter Section -->
        <div class="vendor-card p-8 mb-10">
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Vendor Directory</h2>
                    <p class="text-gray-600">Search and filter your vendor list</p>
                </div>
                <div class="flex items-center space-x-4">
                    <button onclick="exportVendors()"
                        class="btn bg-gradient-to-r from-gray-100 to-gray-200 text-gray-700 hover:from-gray-200 hover:to-gray-300">
                        <i class="fas fa-file-export mr-2"></i> Export
                    </button>
                    <button onclick="printVendors()"
                        class="btn bg-gradient-to-r from-indigo-100 to-indigo-200 text-indigo-700 hover:from-indigo-200 hover:to-indigo-300">
                        <i class="fas fa-print mr-2"></i> Print
                    </button>
                </div>
            </div>

            <!-- Search and Filter Form -->
            <form method="GET" action="" class="mb-8">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- Search -->
                    <div class="search-container">
                        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                            placeholder="Search vendors..." class="search-input">
                        <i class="fas fa-search search-icon"></i>
                    </div>

                    <!-- Status Filter -->
                    <div>
                        <select name="status" class="search-input" onchange="this.form.submit()">
                            <option value="">All Status</option>
                            <option value="Active" <?= $status_filter === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= $status_filter === 'Inactive' ? 'selected' : '' ?>>Inactive
                            </option>
                            <option value="Pending" <?= $status_filter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                        </select>
                    </div>

                    <!-- Actions -->
                    <div class="flex gap-4">
                        <button type="submit" class="btn btn-primary flex-1">
                            <i class="fas fa-filter mr-2"></i> Apply Filters
                        </button>
                        <button type="button" onclick="window.location.href='vendors.php'"
                            class="btn bg-gray-200 text-gray-700 hover:bg-gray-300">
                            <i class="fas fa-redo mr-2"></i> Reset
                        </button>
                    </div>
                </div>
            </form>

            <!-- Vendors Table -->
            <div class="overflow-x-auto rounded-xl shadow-sm">
                <?php if (empty($vendors)): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <i class="fas fa-building"></i>
                        </div>
                        <h3 class="text-xl font-bold text-gray-700 mb-2">No Vendors Found</h3>
                        <p class="text-gray-500 mb-6">
                            <?= !empty($search) ? 'No vendors match your search criteria.' : 'You haven\'t added any vendors yet.' ?>
                        </p>
                        <a href="add_vendor.php" class="btn btn-primary">
                            <i class="fas fa-plus mr-2"></i> Add Your First Vendor
                        </a>
                    </div>
                <?php else: ?>
                    <table class="vendor-table">
                        <thead>
                            <tr>
                                <th>Vendor Name</th>
                                <th>Contact Person</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>City</th>
                                <th>Total Billed</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($vendors as $vendor): ?>
                                <?php
                                // Get vendor statistics
                                $vendor_id = $vendor['id'];
                                $sql_stats = "SELECT COUNT(*) as bill_count, SUM(total_amount) as total_billed 
                                            FROM bills WHERE vendor_id = ? AND user_id = ?";
                                $stmt_stats = $conn->prepare($sql_stats);
                                $stmt_stats->bind_param("ii", $vendor_id, $user_id);
                                $stmt_stats->execute();
                                $result_stats = $stmt_stats->get_result();
                                $stats = $result_stats->fetch_assoc();
                                ?>
                                <tr>
                                    <td>
                                        <div class="font-medium text-gray-800"><?= htmlspecialchars($vendor['vendor_name']) ?>
                                        </div>
                                        <div class="text-xs text-gray-500">ID:
                                            VEND-<?= str_pad($vendor['id'], 4, '0', STR_PAD_LEFT) ?></div>
                                    </td>
                                    <td><?= htmlspecialchars($vendor['contact_person'] ?? 'Not specified') ?></td>
                                    <td>
                                        <?php if (!empty($vendor['email'])): ?>
                                            <a href="mailto:<?= htmlspecialchars($vendor['email']) ?>"
                                                class="text-blue-600 hover:text-blue-800 hover:underline">
                                                <?= htmlspecialchars($vendor['email']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-gray-400">Not specified</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($vendor['phone'])): ?>
                                            <a href="tel:<?= htmlspecialchars($vendor['phone']) ?>"
                                                class="text-blue-600 hover:text-blue-800 hover:underline">
                                                <?= htmlspecialchars($vendor['phone']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-gray-400">Not specified</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($vendor['city'] ?? 'Not specified') ?></td>
                                    <td>
                                        <div class="font-bold text-gray-800">MWK
                                            <?= number_format($stats['total_billed'] ?? 0, 2) ?></div>
                                        <div class="text-xs text-gray-500"><?= $stats['bill_count'] ?? 0 ?> bill(s)</div>
                                    </td>
                                    <td>
                                        <?php
                                        $status_class = 'status-active';
                                        $status_text = $vendor['status'] ?? 'Active';
                                        if ($status_text === 'Inactive') {
                                            $status_class = 'status-inactive';
                                        } elseif ($status_text === 'Pending') {
                                            $status_class = 'status-pending';
                                        }
                                        ?>
                                        <span class="status-badge <?= $status_class ?>"><?= $status_text ?></span>
                                    </td>
                                    <td>
                                        <div class="flex space-x-2">
                                            <button onclick="viewVendor(<?= $vendor['id'] ?>)"
                                                class="w-8 h-8 rounded-full bg-blue-100 text-blue-600 hover:bg-blue-200 flex items-center justify-center"
                                                title="View Vendor">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button onclick="editVendor(<?= $vendor['id'] ?>)"
                                                class="w-8 h-8 rounded-full bg-yellow-100 text-yellow-600 hover:bg-yellow-200 flex items-center justify-center"
                                                title="Edit Vendor">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button onclick="toggleVendorStatus(<?= $vendor['id'] ?>)"
                                                class="w-8 h-8 rounded-full bg-green-100 text-green-600 hover:bg-green-200 flex items-center justify-center"
                                                title="Toggle Status">
                                                <i class="fas fa-power-off"></i>
                                            </button>
                                            <button
                                                onclick="openDeleteModal(<?= $vendor['id'] ?>, '<?= htmlspecialchars(addslashes($vendor['vendor_name'])) ?>')"
                                                class="w-8 h-8 rounded-full bg-red-100 text-red-600 hover:bg-red-200 flex items-center justify-center"
                                                title="Delete Vendor">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <div class="pagination mt-8">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>"
                            class="page-link">
                            <i class="fas fa-chevron-left mr-1"></i> Previous
                        </a>
                    <?php endif; ?>

                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);

                    for ($i = $start_page; $i <= $end_page; $i++): ?>
                        <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>"
                            class="page-link <?= $i == $page ? 'active' : '' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>"
                            class="page-link">
                            Next <i class="fas fa-chevron-right ml-1"></i>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Top Vendors Section -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-10">
            <!-- Top Vendors by Bill Amount -->
            <div class="vendor-card p-8">
                <div class="flex items-center mb-8">
                    <div
                        class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-500 to-teal-600 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-trophy text-white text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Top Vendors</h2>
                        <p class="text-gray-600">Highest billing vendors</p>
                    </div>
                </div>

                <div class="space-y-6">
                    <?php if (empty($top_vendors)): ?>
                        <div class="text-center py-8 text-gray-500">
                            <i class="fas fa-chart-bar text-3xl mb-3 block opacity-50"></i>
                            No billing data available
                        </div>
                    <?php else: ?>
                        <?php foreach ($top_vendors as $index => $vendor): ?>
                            <div class="flex items-center justify-between p-4 hover:bg-gray-50 rounded-xl transition-colors">
                                <div class="flex items-center">
                                    <div
                                        class="w-12 h-12 rounded-full bg-gradient-to-br from-green-100 to-green-300 flex items-center justify-center mr-4">
                                        <span class="font-bold text-green-700">#<?= $index + 1 ?></span>
                                    </div>
                                    <div>
                                        <p class="font-medium text-gray-800"><?= htmlspecialchars($vendor['vendor_name']) ?></p>
                                        <p class="text-sm text-gray-500"><?= $vendor['bill_count'] ?? 0 ?> bill(s)</p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="font-bold text-gray-800">MWK <?= number_format($vendor['total_billed'] ?? 0, 2) ?>
                                    </p>
                                    <p class="text-xs text-green-600">
                                        <i class="fas fa-chart-line mr-1"></i> Avg: MWK
                                        <?= number_format($vendor['avg_bill_amount'] ?? 0, 2) ?>
                                    </p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Activity -->
            <div class="vendor-card p-8">
                <div class="flex items-center mb-8">
                    <div
                        class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-500 to-pink-600 flex items-center justify-center mr-4 shadow-lg">
                        <i class="fas fa-history text-white text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Recent Activity</h2>
                        <p class="text-gray-600">Latest vendor interactions</p>
                    </div>
                </div>

                <div class="space-y-6">
                    <!-- This would be populated from an activity log table -->
                    <div class="p-4 border border-gray-200 rounded-xl">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center">
                                <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                                    <i class="fas fa-file-invoice-dollar text-blue-600"></i>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-800">New Bill Added</p>
                                    <p class="text-sm text-gray-500">Meru Oil Suppliers</p>
                                </div>
                            </div>
                            <span class="text-xs text-gray-500">2 hours ago</span>
                        </div>
                        <p class="text-sm text-gray-600">Bill #INV-2024-001 for MWK 1,586,652.00</p>
                    </div>

                    <div class="p-4 border border-gray-200 rounded-xl">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center">
                                <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                    <i class="fas fa-user-plus text-green-600"></i>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-800">New Vendor Added</p>
                                    <p class="text-sm text-gray-500">Chisomo Enterprise</p>
                                </div>
                            </div>
                            <span class="text-xs text-gray-500">1 day ago</span>
                        </div>
                        <p class="text-sm text-gray-600">Added to vendor directory</p>
                    </div>

                    <div class="p-4 border border-gray-200 rounded-xl">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center">
                                <div class="w-10 h-10 rounded-full bg-yellow-100 flex items-center justify-center mr-3">
                                    <i class="fas fa-edit text-yellow-600"></i>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-800">Vendor Updated</p>
                                    <p class="text-sm text-gray-500">Brian Phiri</p>
                                </div>
                            </div>
                            <span class="text-xs text-gray-500">2 days ago</span>
                        </div>
                        <p class="text-sm text-gray-600">Updated contact information</p>
                    </div>
                </div>

                <div class="mt-6">
                    <button onclick="window.location.href='vendor_activity.php'"
                        class="w-full py-3 bg-gradient-to-r from-gray-100 to-gray-200 text-gray-700 rounded-xl hover:from-gray-200 hover:to-gray-300 transition-all duration-300 font-medium">
                        <i class="fas fa-list mr-2"></i> View All Activity
                    </button>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="vendor-card p-8">
            <div class="flex items-center mb-8">
                <div
                    class="w-12 h-12 rounded-xl bg-gradient-to-br from-indigo-500 to-purple-600 flex items-center justify-center mr-4 shadow-lg">
                    <i class="fas fa-bolt text-white text-xl"></i>
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Quick Actions</h2>
                    <p class="text-gray-600">Common vendor management tasks</p>
                </div>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-6">
                <button onclick="window.location.href='add_vendor.php'"
                    class="p-6 bg-gradient-to-br from-blue-50 to-blue-100 border border-blue-200 rounded-2xl hover:from-blue-100 hover:to-blue-200 transition-all duration-300 text-center">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-plus text-white text-2xl"></i>
                    </div>
                    <h3 class="font-bold text-gray-800 mb-2">Add Vendor</h3>
                    <p class="text-sm text-gray-600">Create new vendor profile</p>
                </button>

                <button onclick="exportVendors()"
                    class="p-6 bg-gradient-to-br from-green-50 to-green-100 border border-green-200 rounded-2xl hover:from-green-100 hover:to-green-200 transition-all duration-300 text-center">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-green-500 to-green-600 flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-file-export text-white text-2xl"></i>
                    </div>
                    <h3 class="font-bold text-gray-800 mb-2">Export Data</h3>
                    <p class="text-sm text-gray-600">Export vendor list</p>
                </button>

                <button onclick="window.location.href='vendor_reports.php'"
                    class="p-6 bg-gradient-to-br from-purple-50 to-purple-100 border border-purple-200 rounded-2xl hover:from-purple-100 hover:to-purple-200 transition-all duration-300 text-center">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-purple-500 to-purple-600 flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-chart-bar text-white text-2xl"></i>
                    </div>
                    <h3 class="font-bold text-gray-800 mb-2">Reports</h3>
                    <p class="text-sm text-gray-600">Vendor analytics</p>
                </button>

                <button onclick="window.location.href='vendor_settings.php'"
                    class="p-6 bg-gradient-to-br from-orange-50 to-orange-100 border border-orange-200 rounded-2xl hover:from-orange-100 hover:to-orange-200 transition-all duration-300 text-center">
                    <div
                        class="w-16 h-16 rounded-full bg-gradient-to-br from-orange-500 to-orange-600 flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-cog text-white text-2xl"></i>
                    </div>
                    <h3 class="font-bold text-gray-800 mb-2">Settings</h3>
                    <p class="text-sm text-gray-600">Vendor preferences</p>
                </button>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script>
        // Modal functions
        let vendorToDelete = null;
        let vendorNameToDelete = '';

        function openDeleteModal(vendorId, vendorName) {
            vendorToDelete = vendorId;
            vendorNameToDelete = vendorName;

            const message = `Are you sure you want to delete "${vendorName}"? This action cannot be undone.`;
            document.getElementById('deleteMessage').textContent = message;

            document.getElementById('deleteModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('deleteModal').style.display = 'none';
            vendorToDelete = null;
            vendorNameToDelete = '';
        }

        // Confirm delete
        document.getElementById('confirmDelete').addEventListener('click', function () {
            if (vendorToDelete) {
                window.location.href = `vendors.php?delete=${vendorToDelete}`;
            }
        });

        // Close modal on background click
        document.getElementById('deleteModal').addEventListener('click', function (e) {
            if (e.target === this) {
                closeModal();
            }
        });

        // Action functions
        function viewVendor(vendorId) {
            window.location.href = `view_vendor.php?id=${vendorId}`;
        }

        function editVendor(vendorId) {
            window.location.href = `edit_vendor.php?id=${vendorId}`;
        }

        function toggleVendorStatus(vendorId) {
            if (confirm('Toggle vendor status?')) {
                window.location.href = `vendors.php?toggle_status=${vendorId}`;
            }
        }

        function exportVendors() {
            // Collect current search parameters
            const search = '<?= urlencode($search) ?>';
            const status = '<?= urlencode($status_filter) ?>';

            // Open export in new window/tab
            window.open(`export_vendors.php?search=${search}&status=${status}`, '_blank');
        }

        function printVendors() {
            window.print();
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeModal();
            }

            if (e.ctrlKey || e.metaKey) {
                switch (e.key) {
                    case 'n':
                        e.preventDefault();
                        window.location.href = 'add_vendor.php';
                        break;
                    case 'e':
                        e.preventDefault();
                        exportVendors();
                        break;
                    case 'f':
                        e.preventDefault();
                        document.querySelector('input[name="search"]').focus();
                        break;
                }
            }
        });

        // Auto-refresh vendor count
        function refreshVendorCount() {
            // In a real app, you would fetch this via AJAX
            console.log('Auto-refreshing vendor statistics...');
        }

        // Auto-refresh every 60 seconds
        setInterval(refreshVendorCount, 60000);

        // Initialize tooltips
        function initTooltips() {
            const tooltips = document.querySelectorAll('[title]');
            tooltips.forEach(el => {
                el.addEventListener('mouseenter', function (e) {
                    // Create tooltip
                    const tooltip = document.createElement('div');
                    tooltip.className = 'fixed bg-gray-900 text-white px-3 py-2 rounded-lg text-sm z-50';
                    tooltip.textContent = this.getAttribute('title');
                    tooltip.style.top = (e.clientY + 15) + 'px';
                    tooltip.style.left = (e.clientX + 15) + 'px';
                    tooltip.id = 'tooltip';
                    document.body.appendChild(tooltip);
                });

                el.addEventListener('mouseleave', function () {
                    const tooltip = document.getElementById('tooltip');
                    if (tooltip) {
                        tooltip.remove();
                    }
                });
            });
        }

        // Initialize on load
        document.addEventListener('DOMContentLoaded', function () {
            initTooltips();

            // Add confirmation for delete links
            document.querySelectorAll('a[href*="delete"]').forEach(link => {
                link.addEventListener('click', function (e) {
                    if (!confirm('Are you sure you want to delete this vendor?')) {
                        e.preventDefault();
                    }
                });
            });
        });
    </script>

</body>

</html>