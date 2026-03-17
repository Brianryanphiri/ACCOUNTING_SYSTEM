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
$journal_id = $_GET['id'] ?? 0;

// Get journal details - filter by created_by (user_id)
$sql = "SELECT je.*, u.username as created_by_name, 
        p.username as posted_by_name, r.username as reversed_by_name
        FROM journal_entries je
        LEFT JOIN users u ON je.created_by = u.id
        LEFT JOIN users p ON je.posted_by = p.id
        LEFT JOIN users r ON je.reversed_by = r.id
        WHERE je.id = ? AND je.created_by = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $journal_id, $user_id);
$stmt->execute();
$journal = $stmt->get_result()->fetch_assoc();

if (!$journal) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Journal not found'];
    require_once __DIR__ . '/../../../includes/config.php';
    header("Location: " . BASE_URL . "modules/accounting/journals/index.php");
    exit;
}

// Get journal lines - join with chart_of_accounts (already filtered by user_id via journal entry)
$sql = "SELECT jl.*, coa.account_number, coa.account_name, coa.account_type
        FROM journal_lines jl
        JOIN chart_of_accounts coa ON jl.account_id = coa.id
        WHERE jl.journal_entry_id = ?
        ORDER BY jl.line_order";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $journal_id);
$stmt->execute();
$lines = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$page_title = "Journal " . $journal['reference'] . " - AccuFlow";
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?php echo $page_title; ?>
    </title>

    <!-- Same styling as other pages -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        /* Same styles as index.php */
        .main-container {
            margin-left: 16rem;
            width: calc(100% - 16rem);
        }

        .journal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .line-row {
            border-bottom: 1px solid #e5e7eb;
            padding: 1rem 0;
        }

        .line-row:last-child {
            border-bottom: none;
        }

        .total-row {
            background: #f8fafc;
            font-weight: bold;
            border-top: 2px solid #cbd5e1;
        }
    </style>
</head>

<body>

    <?php include __DIR__ . '/../../../includes/sidebar.php'; ?>

    <div class="main-content-wrapper ml-64 p-6 w-full">
        <div class="content-wrapper">
            <!-- Header with actions -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-file-invoice text-indigo-600 mr-3"></i>Journal Entry
                    </h1>
                    <p class="text-gray-600">View journal details and transaction lines</p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="index.php"
                        class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-arrow-left mr-2"></i> Back
                    </a>
                    <button onclick="window.print()"
                        class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                        <i class="fas fa-print mr-2"></i> Print
                    </button>
                    <?php if ($journal['status'] === 'Draft'): ?>
                        <a href="edit_journal.php?id=<?php echo $journal_id; ?>"
                            class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                            <i class="fas fa-edit mr-2"></i> Edit
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Journal Header -->
            <div class="journal-header">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <p class="text-sm opacity-80">Reference</p>
                        <h2 class="text-2xl font-bold">
                            <?php echo $journal['reference']; ?>
                        </h2>
                    </div>
                    <div>
                        <p class="text-sm opacity-80">Date</p>
                        <p class="text-lg">
                            <?php echo date('F j, Y', strtotime($journal['entry_date'])); ?>
                        </p>
                    </div>
                    <div>
                        <p class="text-sm opacity-80">Status</p>
                        <span class="inline-block px-3 py-1 rounded-full text-sm font-medium 
                            <?php echo $journal['status'] === 'Posted' ? 'bg-green-500' :
                                ($journal['status'] === 'Draft' ? 'bg-yellow-500' : 'bg-red-500'); ?>">
                            <?php echo $journal['status']; ?>
                        </span>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-sm opacity-80">Description</p>
                    <p class="text-lg">
                        <?php echo htmlspecialchars($journal['description']); ?>
                    </p>
                </div>
            </div>

            <!-- Journal Lines -->
            <div class="card">
                <h2 class="text-xl font-bold text-gray-800 mb-6">Transaction Details</h2>

                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="bg-gray-50">
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Account</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Account Name</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Debit</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Credit</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Memo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $total_debit = 0;
                            $total_credit = 0;

                            foreach ($lines as $line):
                                $total_debit += $line['debit'];
                                $total_credit += $line['credit'];
                                ?>
                                <tr class="line-row">
                                    <td class="px-4 py-3">
                                        <span class="font-mono text-sm">
                                            <?php echo $line['account_number']; ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?php echo htmlspecialchars($line['account_name']); ?>
                                        <div class="text-xs text-gray-500">
                                            <?php echo $line['account_type']; ?>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?php if ($line['debit'] > 0): ?>
                                            <span class="text-green-600 font-medium">
                                                MWK
                                                <?php echo number_format($line['debit'], 2); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?php if ($line['credit'] > 0): ?>
                                            <span class="text-red-600 font-medium">
                                                MWK
                                                <?php echo number_format($line['credit'], 2); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-600">
                                        <?php echo htmlspecialchars($line['memo']); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <!-- Totals Row -->
                            <tr class="total-row">
                                <td colspan="2" class="px-4 py-3 text-right font-medium">Totals:</td>
                                <td class="px-4 py-3 font-bold text-green-600">
                                    MWK
                                    <?php echo number_format($total_debit, 2); ?>
                                </td>
                                <td class="px-4 py-3 font-bold text-red-600">
                                    MWK
                                    <?php echo number_format($total_credit, 2); ?>
                                </td>
                                <td class="px-4 py-3">
                                    <?php if (abs($total_debit - $total_credit) < 0.01): ?>
                                        <span class="text-green-600 font-medium">
                                            <i class="fas fa-check-circle"></i> Balanced
                                        </span>
                                    <?php else: ?>
                                        <span class="text-red-600 font-medium">
                                            <i class="fas fa-exclamation-triangle"></i> Out of Balance
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Audit Trail -->
            <div class="card mt-8">
                <h2 class="text-xl font-bold text-gray-800 mb-6">Audit Trail</h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <p class="text-sm text-gray-600">Created By</p>
                        <p class="font-medium">
                            <?php echo $journal['created_by_name']; ?>
                        </p>
                        <p class="text-sm text-gray-500">
                            <?php echo date('M d, Y H:i', strtotime($journal['created_at'])); ?>
                        </p>
                    </div>

                    <?php if ($journal['posted_by']): ?>
                        <div>
                            <p class="text-sm text-gray-600">Posted By</p>
                            <p class="font-medium">
                                <?php echo $journal['posted_by_name']; ?>
                            </p>
                            <p class="text-sm text-gray-500">
                                <?php echo date('M d, Y H:i', strtotime($journal['posted_at'])); ?>
                            </p>
                        </div>
                    <?php endif; ?>

                    <?php if ($journal['reversed_by']): ?>
                        <div>
                            <p class="text-sm text-gray-600">Reversed By</p>
                            <p class="font-medium">
                                <?php echo $journal['reversed_by_name']; ?>
                            </p>
                            <p class="text-sm text-gray-500">
                                <?php echo date('M d, Y H:i', strtotime($journal['reversed_at'])); ?>
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
<?php
$conn->close();
?>