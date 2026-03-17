<?php
if (session_status() === PHP_SESSION_NONE)
    session_start();
require_once __DIR__ . '/../../../includes/db_connect.php';
require_once __DIR__ . '/../../../includes/functions.php';

// Check permission
requirePermission(['Super Admin', 'Admin', 'Accountant', 'Sales', 'Manager']);

$user_id = $_SESSION['user_id'];
$page_title = "Invoices — Mwambo Accounts";

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$customer_filter = $_GET['customer'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 15;
$offset = ($page - 1) * $per_page;

// Build query with filters
$where_conditions = ["i.user_id = ?"];
$params = [$user_id];
$param_types = "i";

// Status filter
if ($status_filter !== 'all') {
    $where_conditions[] = "i.status = ?";
    $params[] = $status_filter;
    $param_types .= "s";
}

// Customer filter
if (!empty($customer_filter)) {
    $where_conditions[] = "i.customer_id = ?";
    $params[] = $customer_filter;
    $param_types .= "i";
}

// Date range filter
if (!empty($date_from) && !empty($date_to)) {
    $where_conditions[] = "DATE(i.invoice_date) BETWEEN ? AND ?";
    $params[] = $date_from;
    $params[] = $date_to;
    $param_types .= "ss";
}

// Search filter
if (!empty($search)) {
    $where_conditions[] = "(i.invoice_number LIKE ? OR c.customer_name LIKE ? OR i.reference LIKE ?)";
    $search_term = "%{$search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $param_types .= "sss";
}

$where_clause = implode(" AND ", $where_conditions);

// Get summary statistics
$summary_query = "
    SELECT 
        COUNT(*) as total_invoices,
        SUM(CASE WHEN i.status != 'Void' AND i.status != 'Cancelled' THEN i.balance_due ELSE 0 END) as total_outstanding,
        SUM(CASE WHEN i.due_date < CURDATE() AND i.balance_due > 0 AND i.status NOT IN ('Paid', 'Void', 'Cancelled') THEN 1 ELSE 0 END) as overdue_invoices,
        SUM(CASE WHEN MONTH(i.invoice_date) = MONTH(CURDATE()) AND YEAR(i.invoice_date) = YEAR(CURDATE()) THEN i.amount_paid ELSE 0 END) as paid_this_month
    FROM invoices i
    LEFT JOIN customers c ON i.customer_id = c.id AND c.user_id = i.user_id
    WHERE {$where_clause}
";

$stmt = $conn->prepare($summary_query);
if (count($params) > 1) {
    $stmt->bind_param($param_types, ...$params);
} else {
    $stmt->bind_param("i", $user_id);
}
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Get total count for pagination
$count_query = "
    SELECT COUNT(*) as total 
    FROM invoices i
    LEFT JOIN customers c ON i.customer_id = c.id AND c.user_id = i.user_id
    WHERE {$where_clause}
";

$stmt = $conn->prepare($count_query);
if (count($params) > 1) {
    $stmt->bind_param($param_types, ...$params);
} else {
    $stmt->bind_param("i", $user_id);
}
$stmt->execute();
$total_rows = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

$total_pages = ceil($total_rows / $per_page);

// Get invoices with filters and pagination
$query = "
    SELECT i.*, c.customer_name, c.email as customer_email, c.phone as customer_phone,
           (SELECT COUNT(*) FROM invoice_items WHERE invoice_id = i.id) as item_count
    FROM invoices i
    LEFT JOIN customers c ON i.customer_id = c.id AND c.user_id = i.user_id
    WHERE {$where_clause}
    ORDER BY i.invoice_date DESC, i.created_at DESC
    LIMIT ? OFFSET ?
";

// Add pagination parameters
$all_params = array_merge($params, [$per_page, $offset]);
$all_types = $param_types . "ii";

$stmt = $conn->prepare($query);
$stmt->bind_param($all_types, ...$all_params);
$stmt->execute();
$invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get customers for filter dropdown
$customers = $conn->prepare("SELECT id, customer_name FROM customers WHERE user_id = ? AND status = 'Active' ORDER BY customer_name");
$customers->bind_param("i", $user_id);
$customers->execute();
$customers_result = $customers->get_result();
$customers_list = $customers_result->fetch_all(MYSQLI_ASSOC);
$customers->close();

// Get status counts for filter tabs
$status_counts = [];
$status_query = "
    SELECT status, COUNT(*) as count 
    FROM invoices 
    WHERE user_id = ? 
    GROUP BY status
";
$stmt = $conn->prepare($status_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$status_result = $stmt->get_result();
while ($row = $status_result->fetch_assoc()) {
    $status_counts[$row['status']] = $row['count'];
}
$stmt->close();

require_once __DIR__ . '/../../../includes/header.php';
include __DIR__ . '/../../../includes/sidebar.php';
?>

<div class="main-content-wrapper ml-64 flex-1 p-6">
    <!-- Page Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Invoices</h1>
            <p class="text-gray-600">Manage and track all customer invoices</p>
        </div>
        <div class="mt-4 md:mt-0">
            <a href="<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/create_invoice.php" 
               class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg font-medium inline-flex items-center">
                <i class="fas fa-plus-circle mr-2"></i> New Invoice
            </a>
        </div>
    </div>

    <?php showFlash(); ?>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <!-- Total Invoices -->
        <div class="bg-white rounded-lg shadow p-6 border-l-4 border-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Total Invoices</p>
                    <h3 class="text-2xl font-bold text-gray-800"><?php echo number_format($summary['total_invoices'] ?? 0); ?></h3>
                </div>
                <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                    <i class="fas fa-file-invoice text-blue-600 text-xl"></i>
                </div>
            </div>
        </div>

        <!-- Total Outstanding -->
        <div class="bg-white rounded-lg shadow p-6 border-l-4 border-yellow-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Total Outstanding</p>
                    <h3 class="text-2xl font-bold text-gray-800"><?php echo formatCurrency($summary['total_outstanding'] ?? 0); ?></h3>
                </div>
                <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                    <i class="fas fa-clock text-yellow-600 text-xl"></i>
                </div>
            </div>
        </div>

        <!-- Overdue Invoices -->
        <div class="bg-white rounded-lg shadow p-6 border-l-4 border-red-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Overdue Invoices</p>
                    <h3 class="text-2xl font-bold text-gray-800"><?php echo number_format($summary['overdue_invoices'] ?? 0); ?></h3>
                </div>
                <div class="w-12 h-12 bg-red-100 rounded-full flex items-center justify-center">
                    <i class="fas fa-exclamation-triangle text-red-600 text-xl"></i>
                </div>
            </div>
        </div>

        <!-- Paid This Month -->
        <div class="bg-white rounded-lg shadow p-6 border-l-4 border-green-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Paid This Month</p>
                    <h3 class="text-2xl font-bold text-gray-800"><?php echo formatCurrency($summary['paid_this_month'] ?? 0); ?></h3>
                </div>
                <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
                    <i class="fas fa-check-circle text-green-600 text-xl"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="bg-white rounded-lg shadow mb-8">
        <div class="p-6">
            <form method="GET" action="" id="filterForm">
                <!-- Status Tabs -->
                <div class="mb-6">
                    <div class="flex flex-wrap gap-2">
                        <input type="hidden" name="status" id="statusInput" value="<?php echo e($status_filter); ?>">
                        <button type="button" onclick="setStatusFilter('all')" 
                                class="px-4 py-2 rounded-lg font-medium <?php echo $status_filter === 'all' ? 'bg-green-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'; ?>">
                            All (<?php echo array_sum($status_counts); ?>)
                        </button>
                        <?php
                        $status_colors = [
                            'Draft' => 'gray',
                            'Sent' => 'blue',
                            'Partial' => 'yellow',
                            'Paid' => 'green',
                            'Overdue' => 'red',
                            'Cancelled' => 'gray',
                            'Void' => 'gray'
                        ];
                        foreach ($status_counts as $status => $count):
                            $color = $status_colors[$status] ?? 'gray';
                            ?>
                                <button type="button" onclick="setStatusFilter('<?php echo e($status); ?>')" 
                                        class="px-4 py-2 rounded-lg font-medium <?php echo $status_filter === $status ? 'bg-green-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'; ?>">
                                    <?php echo e($status); ?> (<?php echo $count; ?>)
                                </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Advanced Filters -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <!-- Search -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Search</label>
                        <div class="relative">
                            <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                            <input type="text" name="search" value="<?php echo e($search); ?>" 
                                   placeholder="Invoice #, Customer, Reference"
                                   class="pl-10 w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-500">
                        </div>
                    </div>

                    <!-- Customer Filter -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Customer</label>
                        <select name="customer" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-500">
                            <option value="">All Customers</option>
                            <?php foreach ($customers_list as $customer): ?>
                                    <option value="<?php echo $customer['id']; ?>" <?php echo $customer_filter == $customer['id'] ? 'selected' : ''; ?>>
                                        <?php echo e($customer['customer_name']); ?>
                                    </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Date From -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Date From</label>
                        <input type="date" name="date_from" value="<?php echo e($date_from); ?>" 
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-500">
                    </div>

                    <!-- Date To -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Date To</label>
                        <input type="date" name="date_to" value="<?php echo e($date_to); ?>" 
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-500">
                    </div>
                </div>

                <!-- Filter Actions -->
                <div class="flex justify-between items-center mt-6 pt-6 border-t border-gray-200">
                    <?php if ($status_filter !== 'all' || !empty($customer_filter) || !empty($date_from) || !empty($date_to) || !empty($search)): ?>
                            <a href="<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/index.php" 
                               class="text-sm text-gray-600 hover:text-gray-800">
                                <i class="fas fa-times mr-1"></i> Clear all filters
                            </a>
                    <?php else: ?>
                            <div></div>
                    <?php endif; ?>

                    <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                        <i class="fas fa-filter mr-2"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Invoices Table -->
    <div class="bg-white rounded-lg shadow overflow-hidden">
        <?php if (empty($invoices)): ?>
                <div class="p-12 text-center">
                    <i class="fas fa-file-invoice text-gray-300 text-5xl mb-4"></i>
                    <h3 class="text-lg font-medium text-gray-700 mb-2">No invoices found</h3>
                    <p class="text-gray-500 mb-6">
                        <?php if ($status_filter !== 'all' || !empty($customer_filter) || !empty($search)): ?>
                                Try adjusting your filters or search terms
                        <?php else: ?>
                                Create your first invoice to get started
                        <?php endif; ?>
                    </p>
                    <?php if ($status_filter === 'all' && empty($customer_filter) && empty($search)): ?>
                            <a href="<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/create_invoice.php" 
                               class="inline-flex items-center px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                                <i class="fas fa-plus mr-2"></i> Create First Invoice
                            </a>
                    <?php else: ?>
                            <a href="<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/index.php" 
                               class="inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50">
                                <i class="fas fa-filter mr-2"></i> Clear Filters
                            </a>
                    <?php endif; ?>
                </div>
        <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Invoice #</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Customer</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Amount (MK)</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Paid (MK)</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Balance (MK)</th>
                                <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($invoices as $invoice): ?>
                                    <?php
                                    $status_color = match ($invoice['status']) {
                                        'Draft' => 'bg-gray-100 text-gray-800',
                                        'Sent' => 'bg-blue-100 text-blue-800',
                                        'Partial' => 'bg-yellow-100 text-yellow-800',
                                        'Paid' => 'bg-green-100 text-green-800',
                                        'Overdue' => 'bg-red-100 text-red-800',
                                        'Cancelled' => 'bg-gray-100 text-gray-800',
                                        'Void' => 'bg-gray-800 text-white',
                                        default => 'bg-gray-100 text-gray-800'
                                    };
                                    $is_overdue = $invoice['status'] != 'Paid' && $invoice['balance_due'] > 0 && strtotime($invoice['due_date']) < time();
                                    ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <a href="<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/view_invoice.php?id=<?php echo $invoice['id']; ?>" 
                                               class="font-medium text-green-600 hover:text-green-900">
                                                <?php echo e($invoice['invoice_number']); ?>
                                            </a>
                                            <?php if (!empty($invoice['reference'])): ?>
                                                    <div class="text-xs text-gray-500">Ref: <?php echo e($invoice['reference']); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="font-medium text-gray-900"><?php echo e($invoice['customer_name']); ?></div>
                                            <?php if (!empty($invoice['customer_email'])): ?>
                                                    <div class="text-xs text-gray-500"><?php echo e($invoice['customer_email']); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <?php echo formatDate($invoice['invoice_date']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="<?php echo $is_overdue ? 'text-red-600 font-medium' : ''; ?>">
                                                <?php echo formatDate($invoice['due_date']); ?>
                                            </span>
                                            <?php if ($is_overdue): ?>
                                                    <span class="ml-2 text-xs bg-red-100 text-red-800 px-2 py-1 rounded-full">Overdue</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right font-medium">
                                            <?php echo formatCurrency($invoice['total_amount']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right text-green-600 font-medium">
                                            <?php echo formatCurrency($invoice['amount_paid']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right <?php echo $invoice['balance_due'] > 0 ? 'text-red-600 font-bold' : 'text-green-600'; ?>">
                                            <?php echo formatCurrency($invoice['balance_due']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-center">
                                            <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full <?php echo $status_color; ?>">
                                                <?php echo e($invoice['status']); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                            <div class="flex items-center justify-end space-x-2">
                                                <a href="<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/view_invoice.php?id=<?php echo $invoice['id']; ?>" 
                                                   class="text-blue-600 hover:text-blue-900" title="View">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                        
                                                <?php if ($invoice['status'] === 'Draft'): ?>
                                                        <a href="<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/edit_invoice.php?id=<?php echo $invoice['id']; ?>" 
                                                           class="text-yellow-600 hover:text-yellow-900" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <button type="button" onclick="postInvoice(<?php echo $invoice['id']; ?>)" 
                                                                class="text-purple-600 hover:text-purple-900" title="Post to GL">
                                                            <i class="fas fa-book"></i>
                                                        </button>
                                                <?php endif; ?>
                                        
                                                <button type="button" onclick="emailInvoice(<?php echo $invoice['id']; ?>)" 
                                                        class="text-indigo-600 hover:text-indigo-900" title="Email">
                                                    <i class="fas fa-envelope"></i>
                                                </button>
                                        
                                                <a href="<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/print_invoice.php?id=<?php echo $invoice['id']; ?>" 
                                                   target="_blank" class="text-gray-600 hover:text-gray-900" title="Print">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                        
                                                <?php if ($invoice['status'] !== 'Paid' && $invoice['status'] !== 'Void'): ?>
                                                        <button type="button" onclick="voidInvoice(<?php echo $invoice['id']; ?>)" 
                                                                class="text-red-600 hover:text-red-900" title="Void">
                                                            <i class="fas fa-ban"></i>
                                                        </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                        <div class="bg-white px-4 py-3 flex items-center justify-between border-t border-gray-200 sm:px-6">
                            <div class="flex-1 flex justify-between sm:hidden">
                                <?php if ($page > 1): ?>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" 
                                           class="relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                            Previous
                                        </a>
                                <?php endif; ?>
                                <?php if ($page < $total_pages): ?>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" 
                                           class="ml-3 relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                            Next
                                        </a>
                                <?php endif; ?>
                            </div>
                            <div class="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
                                <div>
                                    <p class="text-sm text-gray-700">
                                        Showing <span class="font-medium"><?php echo $offset + 1; ?></span> to 
                                        <span class="font-medium"><?php echo min($offset + $per_page, $total_rows); ?></span> of 
                                        <span class="font-medium"><?php echo $total_rows; ?></span> results
                                    </p>
                                </div>
                                <div>
                                    <nav class="relative z-0 inline-flex rounded-md shadow-sm -space-x-px" aria-label="Pagination">
                                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>" 
                                                   class="relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium <?php echo $i == $page ? 'bg-green-50 text-green-600 z-10' : 'bg-white text-gray-500 hover:bg-gray-50'; ?>">
                                                    <?php echo $i; ?>
                                                </a>
                                        <?php endfor; ?>
                                    </nav>
                                </div>
                            </div>
                        </div>
                <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
function setStatusFilter(status) {
    document.getElementById('statusInput').value = status;
    document.getElementById('filterForm').submit();
}

function postInvoice(id) {
    if (!confirm('Post this invoice to General Ledger?')) return;
    
    fetch('<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/post_invoice.php?id=' + id, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/json'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            window.location.reload();
        } else {
            alert('Error posting invoice: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error posting invoice');
    });
}

function emailInvoice(id) {
    const btn = event.currentTarget;
    const originalHtml = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    btn.disabled = true;
    
    fetch('<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/process_invoice.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=send_email&invoice_id=' + id + '&csrf_token=<?php echo generateCsrfToken(); ?>'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Invoice sent successfully');
        } else {
            alert('Error sending invoice: ' + data.message);
        }
        btn.innerHTML = originalHtml;
        btn.disabled = false;
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error sending invoice');
        btn.innerHTML = originalHtml;
        btn.disabled = false;
    });
}

function voidInvoice(id) {
    if (!confirm('Are you sure you want to void this invoice? This action cannot be undone.')) return;
    
    fetch('<?php echo BASE_URL; ?>modules/accounts_receivable/invoices/process_invoice.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=void&invoice_id=' + id + '&csrf_token=<?php echo generateCsrfToken(); ?>'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            window.location.reload();
        } else {
            alert('Error voiding invoice: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error voiding invoice');
    });
}

// Auto-submit on filter changes
document.querySelectorAll('select[name="customer"], input[name="date_from"], input[name="date_to"]').forEach(element => {
    element.addEventListener('change', function() {
        document.getElementById('filterForm').submit();
    });
});

// Search on enter
document.querySelector('input[name="search"]').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        document.getElementById('filterForm').submit();
    }
});
</script>

<?php
require_once __DIR__ . '/../../../includes/footer.php';
?>