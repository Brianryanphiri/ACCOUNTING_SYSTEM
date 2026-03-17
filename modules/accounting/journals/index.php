<?php
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../../includes/db_connect.php';
require_once __DIR__ . '/includes/journal_functions.php';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'guest';

$page_title = "Journal Entries - AccuFlow";
$page_section = 'journals';

// Get filter parameters
$filter_type = isset($_GET['type']) ? $_GET['type'] : '';
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
$filter_date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$filter_date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$filter_search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query - Filter by user_id
$query = "SELECT je.*, u.username as created_by_name, 
          p.username as posted_by_name, r.username as reversed_by_name
          FROM journal_entries je
          LEFT JOIN users u ON je.created_by = u.id
          LEFT JOIN users p ON je.posted_by = p.id
          LEFT JOIN users r ON je.reversed_by = r.id
          WHERE je.created_by = ?";
$params = [$user_id];
$types = "i";

if (!empty($filter_type)) {
    $query .= " AND je.journal_type = ?";
    $params[] = $filter_type;
    $types .= "s";
}

if (!empty($filter_status)) {
    $query .= " AND je.status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if (!empty($filter_date_from)) {
    $query .= " AND je.entry_date >= ?";
    $params[] = $filter_date_from;
    $types .= "s";
}

if (!empty($filter_date_to)) {
    $query .= " AND je.entry_date <= ?";
    $params[] = $filter_date_to;
    $types .= "s";
}

if (!empty($filter_search)) {
    $query .= " AND (je.reference LIKE ? OR je.description LIKE ?)";
    $search_term = "%{$filter_search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "ss";
}

$query .= " ORDER BY je.entry_date DESC, je.created_at DESC LIMIT 50";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

// Get counts by status
$count_query = "SELECT status, COUNT(*) as count FROM journal_entries WHERE created_by = ? GROUP BY status";
$count_stmt = $conn->prepare($count_query);
$count_stmt->bind_param("i", $user_id);
$count_stmt->execute();
$count_result = $count_stmt->get_result();

$status_counts = ['Draft' => 0, 'Posted' => 0, 'Reversed' => 0];
while ($row = $count_result->fetch_assoc()) {
    $status_counts[$row['status']] = $row['count'];
}

// Generate next reference
$next_ref = generateJournalReference($conn, $user_id);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>

    <!-- Use your existing styling from chart_of_accounts.php -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        /* Use the exact same styles from your chart_of_accounts.php */
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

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

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .status-draft {
            background: linear-gradient(135deg, #f59e0b, #ec4899);
            color: white;
        }

        .status-posted {
            background: linear-gradient(135deg, #10b981, #3b82f6);
            color: white;
        }

        .status-reversed {
            background: linear-gradient(135deg, #ef4444, #dc2626);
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

        .type-general {
            background: rgba(59, 130, 246, 0.15);
            color: #1d4ed8;
        }

        .type-sales {
            background: rgba(16, 185, 129, 0.15);
            color: #047857;
        }

        .type-purchase {
            background: rgba(239, 68, 68, 0.15);
            color: #dc2626;
        }

        .type-payment {
            background: rgba(168, 85, 247, 0.15);
            color: #7c3aed;
        }

        .type-receipt {
            background: rgba(245, 158, 11, 0.15);
            color: #d97706;
        }

        .journal-row {
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }

        .journal-row:hover {
            transform: translateX(5px);
            background: rgba(102, 126, 234, 0.05);
        }

        .amount-cell {
            font-family: 'Courier New', monospace;
            font-weight: 600;
        }

        .debit-amount {
            color: #10b981;
        }

        .credit-amount {
            color: #ef4444;
        }

        .form-input {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
        }

        .form-input:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.15);
        }

        /* Floating icons for journals */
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
        }

        @keyframes float {
            0% {
                transform: translateY(0px) rotate(0deg);
            }

            25% {
                transform: translateY(-25px) rotate(90deg);
            }

            50% {
                transform: translateY(0px) rotate(180deg);
            }

            75% {
                transform: translateY(25px) rotate(270deg);
            }

            100% {
                transform: translateY(0px) rotate(360deg);
            }
        }
    </style>
</head>

<body>

    <!-- Floating Icons -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-pen-alt" style="top: 5%; left: 5%;"></i>
        <i class="floating-icon fas fa-book" style="top: 15%; right: 10%;"></i>
        <i class="floating-icon fas fa-balance-scale" style="bottom: 25%; left: 8%;"></i>
        <i class="floating-icon fas fa-file-invoice" style="top: 35%; right: 12%;"></i>
        <i class="floating-icon fas fa-calculator" style="bottom: 15%; right: 6%;"></i>
    </div>

    <?php include __DIR__ . '/../../../includes/sidebar.php'; ?>

    <div class="main-content-wrapper ml-64 p-6 w-full">
        <div class="content-wrapper">
            <!-- Header Section -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-pen-alt text-indigo-600 mr-3"></i>Journal Entries
                    </h1>
                    <p class="text-gray-600">Record and manage all accounting transactions</p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="create_journal.php"
                        class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center shadow-lg hover:shadow-xl">
                        <i class="fas fa-plus mr-2"></i> New Journal Entry
                    </a>
                    <a href="../general_ledger.php"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                        <i class="fas fa-file-invoice-dollar mr-2"></i> General Ledger
                    </a>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <div class="card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Total Entries</p>
                            <h3 class="text-2xl font-bold text-gray-800">
                                <?php echo array_sum($status_counts); ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-blue-100 flex items-center justify-center">
                            <i class="fas fa-list text-blue-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Draft</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $status_counts['Draft']; ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-yellow-100 flex items-center justify-center">
                            <i class="fas fa-edit text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="status-badge status-draft">
                            <i class="fas fa-pen"></i> Editable
                        </span>
                    </div>
                </div>

                <div class="card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Posted</p>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo $status_counts['Posted']; ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-green-100 flex items-center justify-center">
                            <i class="fas fa-check-circle text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="status-badge status-posted">
                            <i class="fas fa-lock"></i> Locked
                        </span>
                    </div>
                </div>

                <div class="card p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Next Reference</p>
                            <h3 class="text-xl font-bold text-gray-800 font-mono"><?php echo $next_ref; ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center">
                            <i class="fas fa-hashtag text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters Section -->
            <div class="card p-6 mb-8">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center space-x-4">
                        <div class="relative">
                            <input type="text" id="searchInput" placeholder="Search journals..."
                                value="<?php echo htmlspecialchars($filter_search); ?>"
                                class="form-input pl-10 pr-4 py-2.5 rounded-xl w-64 focus:outline-none">
                            <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                        </div>

                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">Type:</span>
                            <select id="typeFilter"
                                class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">All Types</option>
                                <option value="General" <?php echo $filter_type === 'General' ? 'selected' : ''; ?>>
                                    General</option>
                                <option value="Sales" <?php echo $filter_type === 'Sales' ? 'selected' : ''; ?>>Sales
                                </option>
                                <option value="Purchase" <?php echo $filter_type === 'Purchase' ? 'selected' : ''; ?>>
                                    Purchase</option>
                                <option value="Payment" <?php echo $filter_type === 'Payment' ? 'selected' : ''; ?>>
                                    Payment</option>
                                <option value="Receipt" <?php echo $filter_type === 'Receipt' ? 'selected' : ''; ?>>
                                    Receipt</option>
                                <option value="Adjustment" <?php echo $filter_type === 'Adjustment' ? 'selected' : ''; ?>>
                                    Adjustment</option>
                            </select>
                        </div>

                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">Status:</span>
                            <select id="statusFilter"
                                class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">All Status</option>
                                <option value="Draft" <?php echo $filter_status === 'Draft' ? 'selected' : ''; ?>>Draft
                                </option>
                                <option value="Posted" <?php echo $filter_status === 'Posted' ? 'selected' : ''; ?>>Posted
                                </option>
                                <option value="Reversed" <?php echo $filter_status === 'Reversed' ? 'selected' : ''; ?>>
                                    Reversed</option>
                            </select>
                        </div>

                        <div class="flex items-center space-x-2">
                            <span class="text-sm text-gray-600 font-medium">Date:</span>
                            <input type="date" id="dateFrom" value="<?php echo $filter_date_from; ?>"
                                class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <span class="text-gray-400">to</span>
                            <input type="date" id="dateTo" value="<?php echo $filter_date_to; ?>"
                                class="border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>

                    <div class="flex items-center space-x-2">
                        <button onclick="applyFilters()"
                            class="px-4 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-all duration-300 flex items-center">
                            <i class="fas fa-filter mr-2"></i> Apply Filters
                        </button>
                        <?php if ($filter_type || $filter_status || $filter_date_from || $filter_date_to || $filter_search): ?>
                            <a href="index.php"
                                class="px-4 py-2.5 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-all duration-300 flex items-center">
                                <i class="fas fa-times mr-2"></i> Clear
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Journals Table -->
            <div class="card overflow-hidden">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xl font-bold text-gray-800">Recent Journal Entries</h2>
                        <div class="text-sm text-gray-500">
                            Showing <span class="font-semibold"><?php echo $result->num_rows; ?></span> entries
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
                                        Date</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Reference</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Type</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Description</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Debit</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Credit</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Status</th>
                                    <th
                                        class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php while ($journal = $result->fetch_assoc()): ?>
                                    <tr class="journal-row">
                                        <td class="px-6 py-4">
                                            <div class="text-sm font-medium text-gray-900">
                                                <?php echo date('M d, Y', strtotime($journal['entry_date'])); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="font-mono text-sm font-semibold text-gray-800">
                                                <?php echo htmlspecialchars($journal['reference']); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php
                                            $type_classes = [
                                                'General' => 'type-general',
                                                'Sales' => 'type-sales',
                                                'Purchase' => 'type-purchase',
                                                'Payment' => 'type-payment',
                                                'Receipt' => 'type-receipt',
                                                'Adjustment' => 'type-general',
                                                'Opening' => 'type-general',
                                                'Reversal' => 'type-general'
                                            ];
                                            ?>
                                            <span
                                                class="<?php echo $type_classes[$journal['journal_type']] ?? 'type-general'; ?> type-badge">
                                                <?php echo $journal['journal_type']; ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="text-sm text-gray-800">
                                                <?php echo htmlspecialchars(substr($journal['description'], 0, 50)); ?>
                                                <?php if (strlen($journal['description']) > 50): ?>...<?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="amount-cell debit-amount">
                                                MWK <?php echo number_format($journal['total_debit'], 2); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="amount-cell credit-amount">
                                                MWK <?php echo number_format($journal['total_credit'], 2); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if ($journal['status'] === 'Draft'): ?>
                                                <span class="status-badge status-draft">
                                                    <i class="fas fa-edit"></i> Draft
                                                </span>
                                            <?php elseif ($journal['status'] === 'Posted'): ?>
                                                <span class="status-badge status-posted">
                                                    <i class="fas fa-lock"></i> Posted
                                                </span>
                                            <?php else: ?>
                                                <span class="status-badge status-reversed">
                                                    <i class="fas fa-exchange-alt"></i> Reversed
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex items-center space-x-2">
                                                <a href="view_journal.php?id=<?php echo $journal['id']; ?>"
                                                    class="p-2 text-blue-600 hover:text-blue-800 transition-colors duration-200"
                                                    title="View Journal">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <?php if ($journal['status'] === 'Draft'): ?>
                                                    <a href="edit_journal.php?id=<?php echo $journal['id']; ?>"
                                                        class="p-2 text-green-600 hover:text-green-800 transition-colors duration-200"
                                                        title="Edit Journal">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <button onclick="postJournal(<?php echo $journal['id']; ?>)"
                                                        class="p-2 text-indigo-600 hover:text-indigo-800 transition-colors duration-200"
                                                        title="Post Journal">
                                                        <i class="fas fa-check-circle"></i>
                                                    </button>
                                                    <button onclick="confirmDelete(<?php echo $journal['id']; ?>)"
                                                        class="p-2 text-red-600 hover:text-red-800 transition-colors duration-200"
                                                        title="Delete Journal">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                <?php elseif ($journal['status'] === 'Posted' && $user_role === 'manager'): ?>
                                                    <button onclick="reverseJournal(<?php echo $journal['id']; ?>)"
                                                        class="p-2 text-orange-600 hover:text-orange-800 transition-colors duration-200"
                                                        title="Reverse Journal">
                                                        <i class="fas fa-exchange-alt"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-12">
                        <i class="fas fa-pen-alt text-4xl text-gray-300 mb-4"></i>
                        <h3 class="text-lg font-medium text-gray-700 mb-2">No journal entries found</h3>
                        <p class="text-gray-500 mb-6">Get started by creating your first journal entry</p>
                        <a href="create_journal.php"
                            class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium inline-flex items-center">
                            <i class="fas fa-plus mr-2"></i> Create First Journal
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Filter functions
        function applyFilters() {
            const type = document.getElementById('typeFilter').value;
            const status = document.getElementById('statusFilter').value;
            const dateFrom = document.getElementById('dateFrom').value;
            const dateTo = document.getElementById('dateTo').value;
            const search = document.getElementById('searchInput').value;

            const params = new URLSearchParams();
            if (type) params.set('type', type);
            if (status) params.set('status', status);
            if (dateFrom) params.set('date_from', dateFrom);
            if (dateTo) params.set('date_to', dateTo);
            if (search) params.set('search', search);

            window.location.href = 'index.php?' + params.toString();
        }

        // Journal actions
        function postJournal(journalId) {
            if (confirm('Are you sure you want to post this journal entry? This action cannot be undone.')) {
                window.location.href = 'post_journal.php?id=' + journalId;
            }
        }

        function reverseJournal(journalId) {
            if (confirm('Are you sure you want to reverse this journal entry? This will create a reversing entry.')) {
                window.location.href = 'reverse_journal.php?id=' + journalId;
            }
        }

        function confirmDelete(journalId) {
            if (confirm('Are you sure you want to delete this journal entry? This action cannot be undone.')) {
                window.location.href = 'delete_journal.php?id=' + journalId;
            }
        }

        // Auto-submit search on Enter
        document.getElementById('searchInput').addEventListener('keypress', function (e) {
            if (e.key === 'Enter') {
                applyFilters();
            }
        });
    </script>
</body>

</html>
<?php
$stmt->close();
$conn->close();
?>