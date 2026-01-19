<?php
// Sidebar navigation items with updated absolute paths
$base_url = '/Mwambo_accounts'; // Adjust this to your project's base URL
$sidebarItems = [
    ["id" => "dashboard", "label" => "Dashboard", "icon" => "fas fa-chart-line", "link" => "$base_url/dashboard/dashboard.php"],
    ["id" => "human_resource", "label" => "Human Resources", "icon" => "fas fa-users", "link" => "$base_url/modules/human_resource/human_resource.php"],
    ["id" => "chart_of_accounts", "label" => "Chart of Accounts", "icon" => "fas fa-book", "link" => "$base_url/modules/accounting/chart_of_accounts.php"],
    ["id" => "general-ledger", "label" => "General Ledger", "icon" => "fas fa-file-invoice-dollar", "link" => "$base_url/modules/accounting/general_ledger.php"],
    ["id" => "accounts-receivable", "label" => "Accounts Receivable", "icon" => "fas fa-hand-holding-usd", "link" => "$base_url/modules/accounts_receivable/accounts_receivable.php"],
    ["id" => "accounts-payable", "label" => "Accounts Payable", "icon" => "fas fa-file-invoice", "link" => "$base_url/modules/accounts_payable/accounts_payable.php"],
    ["id" => "banking", "label" => "Banking", "icon" => "fas fa-university", "link" => "$base_url/modules/banking/banking.php"],
    ["id" => "customers", "label" => "Customers", "icon" => "fas fa-user-tie", "link" => "$base_url/modules/accounts_receivable/customers/index.php"],
    ["id" => "vendors", "label" => "Vendors", "icon" => "fas fa-building", "link" => "$base_url/modules/accounts_payable/vendors.php"],
    ["id" => "reports", "label" => "Reports", "icon" => "fas fa-chart-bar", "link" => "$base_url/modules/reports/reports.php"],
    ["id" => "settings", "label" => "Settings", "icon" => "fas fa-cog", "link" => "$base_url/modules/settings/settings.php"]
];

// Determine active section based on current file
$current_file = basename($_SERVER['PHP_SELF']);
$activeSection = 'dashboard'; // default

foreach ($sidebarItems as $item) {
    $path_parts = explode('/', $item['link']);
    $filename = end($path_parts);

    if (
        $filename === $current_file ||
        (isset($page_section) && $page_section === $item['id'])
    ) {
        $activeSection = $item['id'];
        break;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        /* Sidebar Styles */
        .sidebar-wrapper {
            position: fixed;
            left: 0;
            top: 0;
            width: 16rem;
            height: 100vh;
            background: white;
            border-right: 1px solid #e5e7eb;
            z-index: 50;
            display: flex;
            flex-direction: column;
            box-shadow: 4px 0 10px rgba(0, 0, 0, 0.05);
        }

        .sidebar-header {
            padding: 1.5rem;
            border-bottom: 1px solid #e5e7eb;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .sidebar-header h1 {
            font-size: 1.5rem;
            font-weight: bold;
            color: white;
            margin: 0;
        }

        .sidebar-header p {
            font-size: 0.875rem;
            color: rgba(255, 255, 255, 0.8);
            margin: 0.25rem 0 0 0;
        }

        .sidebar-nav {
            flex: 1;
            padding: 1rem;
            overflow-y: auto;
        }

        .sidebar-nav ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .sidebar-nav li {
            margin-bottom: 0.5rem;
        }

        .sidebar-nav a {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            text-decoration: none;
            transition: all 0.2s ease;
            font-size: 0.875rem;
            font-weight: 500;
        }

        .sidebar-nav a:hover {
            background-color: #f3f4f6;
            transform: translateX(4px);
        }

        .sidebar-nav a.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 4px 6px rgba(102, 126, 234, 0.2);
        }

        .sidebar-nav a.active:hover {
            background: linear-gradient(135deg, #5a6fd8 0%, #6b419c 100%);
        }

        .sidebar-nav i {
            width: 1.25rem;
            text-align: center;
            font-size: 1rem;
        }

        .sidebar-footer {
            padding: 1rem;
            border-top: 1px solid #e5e7eb;
            background-color: #f9fafb;
        }

        .sidebar-footer p {
            font-size: 0.75rem;
            color: #6b7280;
            margin: 0.25rem 0;
        }

        /* Main content spacer */
        .sidebar-spacer {
            width: 16rem;
            flex-shrink: 0;
        }

        /* Responsive styles */
        @media (max-width: 768px) {
            .sidebar-wrapper {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }

            .sidebar-wrapper.mobile-open {
                transform: translateX(0);
            }

            .sidebar-overlay {
                display: none;
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: rgba(0, 0, 0, 0.5);
                z-index: 49;
            }

            .sidebar-overlay.active {
                display: block;
            }
        }
    </style>
</head>

<body>
    <!-- Mobile Overlay (for mobile menu) -->
    <div class="sidebar-overlay" onclick="closeSidebar()"></div>

    <!-- Sidebar -->
    <div class="sidebar-wrapper">
        <!-- Header -->
        <div class="sidebar-header">
            <h1>Mwambo</h1>
            <p>Accounting System</p>
        </div>

        <!-- Navigation -->
        <nav class="sidebar-nav">
            <ul>
                <?php foreach ($sidebarItems as $item): ?>
                    <li>
                        <a href="<?php echo $item['link']; ?>"
                            class="<?php echo $activeSection === $item['id'] ? 'active' : ''; ?>">
                            <i class="<?php echo $item['icon']; ?>"></i>
                            <span><?php echo $item['label']; ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <!-- Footer -->
        <div class="sidebar-footer">
            <p>© 2024 AccuFlow</p>
            <p>Version 1.0.0</p>
        </div>
    </div>

    <!-- Mobile Menu Toggle Button (for mobile) -->
    <button id="mobileMenuToggle" class="md:hidden fixed top-4 left-4 z-50 p-2 bg-white rounded-lg shadow-lg">
        <i class="fas fa-bars"></i>
    </button>

    <script>
        // Mobile sidebar toggle
        function toggleSidebar() {
            const sidebar = document.querySelector('.sidebar-wrapper');
            const overlay = document.querySelector('.sidebar-overlay');
            sidebar.classList.toggle('mobile-open');
            overlay.classList.toggle('active');
        }

        function closeSidebar() {
            const sidebar = document.querySelector('.sidebar-wrapper');
            const overlay = document.querySelector('.sidebar-overlay');
            sidebar.classList.remove('mobile-open');
            overlay.classList.remove('active');
        }

        // Add mobile menu toggle button functionality
        document.addEventListener('DOMContentLoaded', function () {
            const toggleBtn = document.getElementById('mobileMenuToggle');
            if (toggleBtn) {
                toggleBtn.addEventListener('click', toggleSidebar);
            }

            // Close sidebar when clicking on a link (mobile)
            const navLinks = document.querySelectorAll('.sidebar-nav a');
            navLinks.forEach(link => {
                link.addEventListener('click', function () {
                    if (window.innerWidth < 768) {
                        closeSidebar();
                    }
                });
            });

            // Auto-close sidebar on window resize (if resized to desktop)
            window.addEventListener('resize', function () {
                if (window.innerWidth >= 768) {
                    closeSidebar();
                }
            });
        });
    </script>
</body>

</html>