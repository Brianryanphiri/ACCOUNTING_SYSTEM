<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    echo '<div class="p-8 text-center text-red-600">Unauthorized access</div>';
    exit;
}

require_once '../../../includes/db_connect.php';
$user_id = $_SESSION['user_id'];

if (!isset($_GET['id'])) {
    echo '<div class="p-8 text-center text-red-600">Customer ID not provided</div>';
    exit;
}

$customer_id = (int)$_GET['id'];

try {
    // Fetch customer details
    $query = "SELECT * FROM customers WHERE id = ? AND user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $customer_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo '<div class="p-8 text-center text-red-600">Customer not found</div>';
        $stmt->close();
        $conn->close();
        exit;
    }

    $customer = $result->fetch_assoc();
    $stmt->close();

    // Determine status badge class
    $statusClass = '';
    switch ($customer['status']) {
        case 'Active':
            $statusClass = 'status-active';
            break;
        case 'Inactive':
            $statusClass = 'status-inactive';
            break;
        case 'On Hold':
            $statusClass = 'status-onhold';
            break;
    }

    // Calculate credit usage
    $creditUsage = $customer['credit_limit'] > 0 ? ($customer['balance'] / $customer['credit_limit'] * 100) : 0;
    $isOverLimit = $customer['balance'] > $customer['credit_limit'] && $customer['credit_limit'] > 0;

} catch (Exception $e) {
    echo '<div class="p-8 text-center text-red-600">Error loading customer: ' . htmlspecialchars($e->getMessage()) . '</div>';
    if (isset($conn)) $conn->close();
    exit;
}
?>

<div class="relative">
    <!-- Close button -->
    <button onclick="closeModal()" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 z-10">
        <i class="fas fa-times text-2xl"></i>
    </button>

    <!-- Header -->
    <div class="flex items-start mb-8">
        <div class="customer-avatar mr-6">
            <?= strtoupper(substr($customer['customer_name'] ?? '', 0, 1)) ?>
        </div>
        <div class="flex-1">
            <h3 class="text-3xl font-bold text-gray-800 mb-2"><?= htmlspecialchars($customer['customer_name'] ?? 'N/A') ?></h3>
            <div class="flex items-center space-x-4 mb-4">
                <span class="<?= $statusClass ?> status-badge">
                    <?= htmlspecialchars($customer['status'] ?? 'Active') ?>
                </span>
                <span class="text-gray-600"><?= htmlspecialchars($customer['customer_type'] ?? 'N/A') ?></span>
                <span class="text-gray-600">
                    <i class="fas fa-id-card mr-1"></i> <?= htmlspecialchars($customer['customer_code'] ?? 'N/A') ?>
                </span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-gray-50 p-4 rounded-xl">
                    <div class="text-sm text-gray-500 mb-1">Balance</div>
                    <div class="text-2xl font-bold <?= ($customer['balance'] ?? 0) > 0 ? 'text-red-600' : 'text-green-600' ?>">
                        MWK <?= number_format($customer['balance'] ?? 0, 2) ?>
                    </div>
                </div>
                <div class="bg-gray-50 p-4 rounded-xl">
                    <div class="text-sm text-gray-500 mb-1">Credit Limit</div>
                    <div class="text-2xl font-bold text-gray-800">
                        MWK <?= number_format($customer['credit_limit'] ?? 0, 2) ?>
                    </div>
                </div>
                <div class="bg-gray-50 p-4 rounded-xl">
                    <div class="text-sm text-gray-500 mb-1">Credit Used</div>
                    <div class="text-2xl font-bold text-gray-800">
                        <?= number_format($creditUsage, 1) ?>%
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <!-- Left Column: Customer Information -->
        <div class="lg:col-span-2 space-y-8">
            <!-- Contact Information -->
            <div class="card p-6">
                <h4 class="text-lg font-bold text-gray-800 mb-4">
                    <i class="fas fa-address-book text-blue-500 mr-2"></i> Contact Information
                </h4>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm text-gray-500 mb-1">Email</label>
                        <p class="font-medium"><?= htmlspecialchars($customer['email'] ?: 'Not provided') ?></p>
                    </div>
                    <div>
                        <label class="block text-sm text-gray-500 mb-1">Phone</label>
                        <p class="font-medium"><?= htmlspecialchars($customer['phone'] ?: 'Not provided') ?></p>
                    </div>
                    <div>
                        <label class="block text-sm text-gray-500 mb-1">Alternate Phone</label>
                        <p class="font-medium"><?= htmlspecialchars($customer['alternate_phone'] ?: 'Not provided') ?></p>
                    </div>
                    <div>
                        <label class="block text-sm text-gray-500 mb-1">Contact Person</label>
                        <p class="font-medium"><?= htmlspecialchars($customer['contact_person'] ?: 'Not provided') ?></p>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm text-gray-500 mb-1">Address</label>
                        <p class="font-medium"><?= htmlspecialchars($customer['address'] ?: 'Not provided') ?></p>
                    </div>
                    <div>
                        <label class="block text-sm text-gray-500 mb-1">City</label>
                        <p class="font-medium"><?= htmlspecialchars($customer['city'] ?: 'Not provided') ?></p>
                    </div>
                    <div>
                        <label class="block text-sm text-gray-500 mb-1">Country</label>
                        <p class="font-medium"><?= htmlspecialchars($customer['country'] ?: 'Not provided') ?></p>
                    </div>
                </div>
            </div>

            <!-- Financial Information -->
            <div class="card p-6">
                <h4 class="text-lg font-bold text-gray-800 mb-4">
                    <i class="fas fa-chart-line text-green-500 mr-2"></i> Financial Information
                </h4>
                <div class="space-y-4">
                    <div>
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-sm font-medium text-gray-700">Payment Terms</span>
                            <span class="font-bold"><?= htmlspecialchars($customer['payment_terms'] ?? 'Net 30') ?></span>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-sm font-medium text-gray-700">Discount Rate</span>
                            <span class="font-bold"><?= htmlspecialchars($customer['discount_rate'] ?? '0') ?>%</span>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-sm font-medium text-gray-700">Tax Rate</span>
                            <span class="font-bold"><?= htmlspecialchars($customer['tax_rate'] ?? '16.5') ?>%</span>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-sm font-medium text-gray-700">Currency</span>
                            <span class="font-bold"><?= htmlspecialchars($customer['currency'] ?? 'MWK') ?></span>
                        </div>
                    </div>
                    <?php if ($isOverLimit): ?>
                    <div class="bg-red-50 border-l-4 border-red-500 p-4 rounded">
                        <div class="flex items-center">
                            <i class="fas fa-exclamation-triangle text-red-500 mr-2"></i>
                            <div>
                                <p class="font-medium text-red-800">Credit Limit Exceeded</p>
                                <p class="text-sm text-red-600">
                                    Current balance exceeds credit limit by MWK <?= number_format(($customer['balance'] - $customer['credit_limit']), 2) ?>
                                </p>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Right Column: Recent Activity & Actions -->
        <div class="space-y-8">
            <!-- Notes -->
            <?php if (!empty($customer['notes'])): ?>
            <div class="card p-6">
                <h4 class="text-lg font-bold text-gray-800 mb-4">
                    <i class="fas fa-sticky-note text-yellow-500 mr-2"></i> Notes
                </h4>
                <p class="text-gray-700"><?= nl2br(htmlspecialchars($customer['notes'])) ?></p>
            </div>
            <?php endif; ?>

            <!-- Quick Actions -->
            <div class="card p-6">
                <h4 class="text-lg font-bold text-gray-800 mb-4">
                    <i class="fas fa-bolt text-orange-500 mr-2"></i> Quick Actions
                </h4>
                <div class="space-y-2">
                    <a href="edit_customer.php?id=<?= $customer_id ?>" 
                       class="block w-full text-left px-4 py-3 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100 transition-all duration-300">
                        <i class="fas fa-edit mr-2"></i> Edit Customer
                    </a>
                    <a href="../invoices/create_invoice.php?customer_id=<?= $customer_id ?>" 
                       class="block w-full text-left px-4 py-3 bg-purple-50 text-purple-700 rounded-lg hover:bg-purple-100 transition-all duration-300">
                        <i class="fas fa-file-invoice mr-2"></i> Create Invoice
                    </a>
                    <a href="../payments/record_payment.php?customer_id=<?= $customer_id ?>" 
                       class="block w-full text-left px-4 py-3 bg-green-50 text-green-700 rounded-lg hover:bg-green-100 transition-all duration-300">
                        <i class="fas fa-money-check-alt mr-2"></i> Record Payment
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <div class="mt-8 pt-6 border-t border-gray-200">
        <div class="flex justify-between items-center">
            <div class="text-sm text-gray-500">
                <i class="fas fa-calendar-alt mr-1"></i>
                Created: <?= date('F d, Y', strtotime($customer['created_at'] ?? 'now')) ?>
                <?php if (!empty($customer['updated_at'])): ?>
                    | Updated: <?= date('F d, Y', strtotime($customer['updated_at'])) ?>
                <?php endif; ?>
            </div>
            <div class="flex space-x-3">
                <button onclick="closeModal()" 
                        class="px-4 py-2 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-all duration-300">
                    Close
                </button>
                <a href="edit_customer.php?id=<?= $customer_id ?>" 
                   class="px-4 py-2 bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-lg hover:opacity-90 transition-all duration-300">
                    Edit Customer
                </a>
            </div>
        </div>
    </div>
</div>

<?php
if (isset($conn)) {
    $conn->close();
}
?>