<?php
// Sidebar navigation items with updated paths
$sidebarItems = [
    ["id" => "dashboard", "label" => "Dashboard", "icon" => "fas fa-chart-line", "link" => "../dashboard/dashboard.php"],
    ["id" => "human_resource", "label" => "Human Resources", "icon" => "fas fa-users", "link" => "../modules/human_resource/human_resource.php"],
    ["id" => "chart_of_accounts", "label" => "Chart of Accounts", "icon" => "fas fa-book", "link" => "../modules/accounting/chart_of_accounts.php"],
    ["id" => "general-ledger", "label" => "General Ledger", "icon" => "fas fa-file-invoice-dollar", "link" => "../modules/accounting/general_ledger.php"],
    ["id" => "accounts-receivable", "label" => "Accounts Receivable", "icon" => "fas fa-hand-holding-usd", "link" => "../modules/accounts_receivable/accounts_receivable.php"],
    ["id" => "accounts-payable", "label" => "Accounts Payable", "icon" => "fas fa-file-invoice", "link" => "../modules/accounts_payable/accounts_payable.php"],
    ["id" => "banking", "label" => "Banking", "icon" => "fas fa-university", "link" => "../modules/banking/banking.php"],
    ["id" => "customers", "label" => "Customers", "icon" => "fas fa-user-tie", "link" => "../modules/accounts_receivable/customers.php"],
    ["id" => "vendors", "label" => "Vendors", "icon" => "fas fa-building", "link" => "../modules/accounts_payable/vendors.php"],
    ["id" => "reports", "label" => "Reports", "icon" => "fas fa-chart-bar", "link" => "../modules/reports/reports.php"],
    ["id" => "settings", "label" => "Settings", "icon" => "fas fa-cog", "link" => "../modules/settings/settings.php"]
];

// Determine active section based on current file
$current_file = basename($_SERVER['PHP_SELF']);
$activeSection = 'dashboard'; // default

foreach ($sidebarItems as $item) {
    if (
        strpos($item['link'], $current_file) !== false ||
        (isset($page_section) && $page_section === $item['id'])
    ) {
        $activeSection = $item['id'];
        break;
    }
}
?>
<!-- Sidebar -->
<div class="w-64 bg-white border-r border-gray-200 h-screen flex flex-col">
    <div class="p-6 border-b border-gray-200">
        <h1 class="text-xl font-bold">AccuFlow</h1>
        <p class="text-sm text-gray-500">Accounting System</p>
    </div>
    <nav class="flex-1 p-4">
        <ul class="space-y-2">
            <?php foreach ($sidebarItems as $item): ?>
                <li>
                    <a href="<?= $item['link'] ?>"
                        class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors
                              <?= $activeSection === $item['id'] ? 'bg-blue-100 text-blue-700' : 'text-gray-800 hover:bg-gray-100' ?>">
                        <i class="<?= $item['icon'] ?> w-5 text-center"></i>
                        <span class="text-sm font-medium"><?= $item['label'] ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <div class="p-4 border-t border-gray-200 text-xs text-gray-500">
        <p>© 2024 AccuFlow</p>
        <p>Version 1.0.0</p>
    </div>
</div>