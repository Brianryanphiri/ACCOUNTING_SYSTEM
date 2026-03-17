<?php
// Check if the user is logged in (session should already be started by the main file)
if (!isset($_SESSION['user_id'])) {
    // If not logged in and sidebar is accessed directly, redirect to login
    if (basename($_SERVER['PHP_SELF']) === 'sidebar.php') {
        // Define BASE_URL if not already defined
        if (!defined('BASE_URL')) {
            // Automatically detect base URL
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
            $host = $_SERVER['HTTP_HOST'];
            $script_name = $_SERVER['SCRIPT_NAME'];
            $dir_name = dirname($script_name);
            
            // Go up one level from /includes/ to root
            $base_path = dirname($dir_name);
            
            // Ensure it ends with a slash
            $base_url = $protocol . $host . $base_path . '/';
            define('BASE_URL', $base_url);
        }
        header("Location: " . BASE_URL . "auth/login.php");
        exit;
    }
    // If included in another file, just return an empty sidebar
    echo '<div class="sidebar-wrapper w-64 bg-white border-r border-gray-200 h-screen flex flex-col fixed left-0 top-0 z-40 overflow-y-auto">';
    echo '<div class="p-8 text-center text-gray-500">Please login to view navigation</div>';
    echo '</div>';
    return;
}

// Get user information from the session (already started in main file)
$user_id = $_SESSION['user_id'] ?? null;
$user_role = $_SESSION['user_role'] ?? 'guest';
$username = $_SESSION['username'] ?? 'User';
$first_name = $_SESSION['first_name'] ?? '';
$last_name = $_SESSION['last_name'] ?? '';
$email = $_SESSION['email'] ?? '';

// Determine current page for active state
$current_script = basename($_SERVER['PHP_SELF']);
$current_path = $_SERVER['REQUEST_URI'];

// Define sidebar structure with proper grouping
$sidebar_items = [
    // Dashboard
    [
        'section' => 'Dashboard',
        'items' => [
            [
                'id' => 'dashboard',
                'label' => 'Dashboard',
                'icon' => 'fas fa-chart-line',
                'link' => '../dashboard/dashboard.php',
                'badge' => null,
                'color' => 'text-blue-600'
            ]
        ]
    ],
    
    // Human Resources
    [
        'section' => 'Human Resources',
        'items' => [
            [
                'id' => 'human-resource',
                'label' => 'Human Resources',
                'icon' => 'fas fa-users',
                'link' => '../modules/human_resource/human_resource.php',
                'badge' => null,
                'color' => 'text-purple-600'
            ]
        ]
    ],
    
    // Accounting Section
    [
        'section' => 'Accounting',
        'items' => [
            [
                'id' => 'chart-of-accounts',
                'label' => 'Chart of Accounts',
                'icon' => 'fas fa-book',
                'link' => '../modules/accounting/chart_of_accounts.php',
                'badge' => null,
                'color' => 'text-green-600'
            ],
            [
                'id' => 'journals',
                'label' => 'Journal Entries',
                'icon' => 'fas fa-pen-alt',
                'link' => '../modules/accounting/journals',
                'badge' => 'New',
                'badge_color' => 'bg-blue-100 text-blue-800',
                'color' => 'text-indigo-600'
            ],
            [
                'id' => 'general-ledger',
                'label' => 'General Ledger',
                'icon' => 'fas fa-file-invoice-dollar',
                'link' => '../modules/accounting/general_ledger.php',
                'badge' => null,
                'color' => 'text-blue-600'
            ],
            [
                'id' => 'budgets',
                'label' => 'Budgets & Forecasts',
                'icon' => 'fas fa-wallet',
                'link' => '../modules/accounting/budgets',
                'badge' => 'New',
                'badge_color' => 'bg-green-100 text-green-800',
                'color' => 'text-emerald-600'
            ],
            [
                'id' => 'fixed-assets',
                'label' => 'Fixed Assets',
                'icon' => 'fas fa-building',
                'link' => '../modules/accounting/fixed_assets',
                'badge' => 'New',
                'badge_color' => 'bg-purple-100 text-purple-800',
                'color' => 'text-violet-600'
            ],
            [
                'id' => 'tax',
                'label' => 'Tax Management',
                'icon' => 'fas fa-receipt',
                'link' => '../modules/accounting/taxes',
                'badge' => 'New',
                'badge_color' => 'bg-red-100 text-red-800',
                'color' => 'text-rose-600'
            ],
            [
                'id' => 'accounting-periods',
                'label' => 'Accounting Periods',
                'icon' => 'fas fa-calendar-lock',
                'link' => '../modules/accounting/periods',
                'badge' => null,
                'color' => 'text-amber-600'
            ],
            [
                'id' => 'petty-cash',
                'label' => 'Petty Cash',
                'icon' => 'fas fa-wallet',
                'link' => '../modules/accounting/petty_cash',
                'badge' => null,
                'color' => 'text-yellow-600'
            ],

        ]
    ],
    
    // Sales Section
    [
        'section' => 'Sales',
        'items' => [
            [
                'id' => 'customers',
                'label' => 'Customers',
                'icon' => 'fas fa-user-tie',
                'link' => '../modules/customers/customers.php',
                'badge' => null,
                'color' => 'text-teal-600'
            ],
            [
                'id' => 'accounts-receivable',
                'label' => 'Accounts Receivable',
                'icon' => 'fas fa-hand-holding-usd',
                'link' => '../modules/accounts_receivable/accounts_receivable.php',
                'badge' => null,
                'color' => 'text-sky-600'
            ],
            [
                'id' => 'quotations',
                'label' => 'Quotations',
                'icon' => 'fas fa-file-signature',
                'link' => '../modules/accounting/quotations',
                'badge' => null,
                'color' => 'text-indigo-600'
            ]

        ]
    ],
    
    // Purchases Section
    [
        'section' => 'Purchases',
        'items' => [
            [
                'id' => 'vendors',
                'label' => 'Vendors',
                'icon' => 'fas fa-building',
                'link' => '../modules/vendors/vendors.php',
                'badge' => null,
                'color' => 'text-orange-600'
            ],
            [
                'id' => 'accounts-payable',
                'label' => 'Accounts Payable',
                'icon' => 'fas fa-file-invoice',
                'link' => '../modules/accounts_payable/accounts_payable.php',
                'badge' => null,
                'color' => 'text-pink-600'
            ]
        ]
    ],
    
    // Banking Section
    [
        'section' => 'Banking',
        'items' => [
            [
                'id' => 'banking',
                'label' => 'Banking & Reconciliation',
                'icon' => 'fas fa-university',
                'link' => '../modules/banking/banking.php',
                'badge' => null,
                'color' => 'text-cyan-600'
            ]
        ]
    ],
    
    // Reports Section
    [
        'section' => 'Reports',
        'items' => [
            [
                'id' => 'financial-statements',
                'label' => 'Financial Statements',
                'icon' => 'fas fa-file-alt',
                'link' => '../modules/reports/financial/financial_statements.php',
                'badge' => 'New',
                'badge_color' => 'bg-green-100 text-green-800',
                'color' => 'text-emerald-600'
            ],
            [
                'id' => 'reports',
                'label' => 'Management Reports',
                'icon' => 'fas fa-chart-bar',
                'link' => '../modules/reports/reports.php',
                'badge' => null,
                'color' => 'text-blue-600'
            ]
        ]
    ],
    
    // Settings Section
    [
        'section' => 'Settings',
        'items' => [
            [
                'id' => 'settings',
                'label' => 'Company Settings',
                'icon' => 'fas fa-cog',
                'link' => '../modules/settings/settings.php',
                'badge' => null,
                'color' => 'text-gray-600'
            ],
            [
                'id' => 'audit-logs',
                'label' => 'Audit Logs',
                'icon' => 'fas fa-shield-alt',
                'link' => '../modules/settings/audit_logs.php',
                'badge' => 'New',
                'badge_color' => 'bg-indigo-100 text-indigo-800',
                'color' => 'text-indigo-600'
            ]
        ]
    ]
];

// Function to check if a link is active
function isActive($item_link, $current_path, $item_id) {
    // Check if current path contains the item link or ID
    $link_basename = basename($item_link, '.php');
    $current_basename = basename($current_path, '.php');
    
    // Check multiple conditions for active state
    if (strpos($current_path, $item_id) !== false) {
        return true;
    }
    
    if (strpos($current_path, $link_basename) !== false) {
        return true;
    }
    
    // Special cases
    if ($item_id === 'dashboard' && strpos($current_path, 'dashboard') !== false) {
        return true;
    }
    
    return false;
}

// Determine active item
$active_item = null;
foreach ($sidebar_items as $section) {
    foreach ($section['items'] as $item) {
        if (isActive($item['link'], $current_path, $item['id'])) {
            $active_item = $item['id'];
            break 2;
        }
    }
}
?>

<!-- Sidebar Component -->
<div class="sidebar-wrapper w-64 bg-white border-r border-gray-200 h-screen flex flex-col fixed left-0 top-0 z-40 overflow-y-auto">
    <!-- Logo Section -->
    <div class="p-6 border-b border-gray-200">
        <div class="flex items-center space-x-3">
            <div class="w-10 h-10 bg-gradient-to-br from-blue-600 to-indigo-600 rounded-lg flex items-center justify-center">
                <i class="fas fa-calculator text-white text-lg"></i>
            </div>
            <div>
                <h1 class="text-xl font-bold text-gray-800">Mwambo Accounts</h1>
                <p class="text-xs text-gray-500">Accounting System</p>
            </div>
        </div>
    </div>
    
    <!-- Search Bar -->
    <div class="p-4 border-b border-gray-200">
        <div class="relative">
            <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400 text-sm"></i>
            <input type="text" 
                   placeholder="Search modules..." 
                   class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200"
                   id="sidebarSearch">
        </div>
    </div>
    
    <!-- Navigation -->
    <nav class="flex-1 p-4 overflow-y-auto">
        <div class="space-y-6">
            <?php foreach ($sidebar_items as $section): ?>
                <div class="sidebar-section">
                    <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-3 px-2">
                        <?php echo htmlspecialchars($section['section']); ?>
                    </h3>
                    <ul class="space-y-1">
                        <?php foreach ($section['items'] as $item): 
                            $is_active = $active_item === $item['id'];
                        ?>
                            <li>
                                <a href="<?php echo htmlspecialchars($item['link']); ?>" 
                                   class="sidebar-link group flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all duration-200 relative overflow-hidden <?php echo $is_active ? 'active' : ''; ?>"
                                   data-item-id="<?php echo htmlspecialchars($item['id']); ?>">
                                    <!-- Active indicator -->
                                    <?php if ($is_active): ?>
                                        <div class="absolute left-0 top-0 bottom-0 w-1 bg-gradient-to-b from-blue-500 to-indigo-600 rounded-r"></div>
                                    <?php endif; ?>
                                    
                                    <!-- Icon -->
                                    <div class="relative">
                                        <div class="w-8 h-8 rounded-lg flex items-center justify-center transition-all duration-200 <?php echo $is_active ? 'bg-gradient-to-br from-blue-500 to-indigo-500 text-white' : 'bg-gray-100 text-gray-600 group-hover:bg-blue-50 group-hover:text-blue-600'; ?>">
                                            <i class="<?php echo htmlspecialchars($item['icon']); ?> text-sm"></i>
                                        </div>
                                        
                                        <!-- Notification dot -->
                                        <?php if ($item['badge'] == 'New'): ?>
                                            <div class="absolute -top-1 -right-1 w-2 h-2 bg-red-500 rounded-full animate-pulse"></div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Label -->
                                    <div class="flex-1 min-w-0">
                                        <span class="text-sm font-medium <?php echo $is_active ? 'text-blue-700' : 'text-gray-800 group-hover:text-blue-600'; ?> transition-colors duration-200">
                                            <?php echo htmlspecialchars($item['label']); ?>
                                        </span>
                                    </div>
                                    
                                    <!-- Badge -->
                                    <?php if ($item['badge']): ?>
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full <?php echo htmlspecialchars($item['badge_color'] ?? 'bg-blue-100 text-blue-800'); ?>">
                                            <?php echo htmlspecialchars($item['badge']); ?>
                                        </span>
                                    <?php endif; ?>
                                    
                                    <!-- Hover arrow -->
                                    <div class="opacity-0 group-hover:opacity-100 transition-opacity duration-200">
                                        <i class="fas fa-chevron-right text-xs text-gray-400"></i>
                                    </div>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Recent Activity (Optional) -->
        <div class="mt-8 pt-6 border-t border-gray-200">
            <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-3 px-2">Quick Access</h3>
            <div class="space-y-2">
                <a href="../modules/accounting/journals/create_journal.php" 
                   class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-blue-50 transition-colors duration-150 group">
                    <div class="w-6 h-6 rounded bg-blue-100 flex items-center justify-center group-hover:bg-blue-200">
                        <i class="fas fa-plus text-blue-600 text-xs"></i>
                    </div>
                    <span class="text-sm text-gray-700 group-hover:text-blue-600">New Journal Entry</span>
                </a>
                <a href="../modules/reports/financial/financial_statements.php" 
                   class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-green-50 transition-colors duration-150 group">
                    <div class="w-6 h-6 rounded bg-green-100 flex items-center justify-center group-hover:bg-green-200">
                        <i class="fas fa-file-export text-green-600 text-xs"></i>
                    </div>
                    <span class="text-sm text-gray-700 group-hover:text-green-600">Generate Reports</span>
                </a>
            </div>
        </div>
    </nav>
    
    <!-- User Profile & Footer -->
    <div class="border-t border-gray-200">
        <!-- User Profile -->
        <div class="p-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="relative">
                        <div class="w-10 h-10 bg-gradient-to-br from-blue-500 to-indigo-600 rounded-full flex items-center justify-center text-white font-semibold">
                            <?php 
                            // Get user initials
                            $initials = 'U';
                            if (!empty($first_name) && !empty($last_name)) {
                                $initials = substr($first_name, 0, 1) . substr($last_name, 0, 1);
                            } elseif (!empty($username)) {
                                $initials = substr($username, 0, 1);
                            }
                            echo strtoupper($initials);
                            ?>
                        </div>
                        <div class="absolute bottom-0 right-0 w-3 h-3 bg-green-500 border-2 border-white rounded-full"></div>
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800 truncate">
                            <?php 
                            if (!empty($first_name) && !empty($last_name)) {
                                echo htmlspecialchars($first_name . ' ' . $last_name);
                            } else {
                                echo htmlspecialchars($username);
                            }
                            ?>
                        </p>
                        <p class="text-xs text-gray-500 truncate">
                            <?php echo htmlspecialchars(ucfirst($user_role)); ?>
                        </p>
                    </div>
                </div>
                <div class="relative" id="sidebarProfileDropdown">
                    <button type="button" 
                            class="p-1.5 rounded-lg hover:bg-gray-100 transition-colors duration-200"
                            onclick="toggleSidebarProfileDropdown()">
                        <i class="fas fa-chevron-down text-gray-400 text-xs"></i>
                    </button>
                    
                    <!-- Dropdown Menu -->
                    <div id="sidebarProfileMenu" 
                         class="hidden absolute bottom-full right-0 mb-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-50">
                        <div class="p-3 border-b border-gray-200">
                            <p class="text-sm font-medium text-gray-800"><?php echo htmlspecialchars($username); ?></p>
                            <p class="text-xs text-gray-500 truncate"><?php echo htmlspecialchars($email); ?></p>
                        </div>
                        <div class="py-1">
                            <a href="../modules/profile/view_profile.php" 
                               class="flex items-center px-3 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-user mr-2 text-gray-400 w-5"></i> My Profile
                            </a>
                            <a href="../modules/profile/edit_profile.php" 
                               class="flex items-center px-3 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-cog mr-2 text-gray-400 w-5"></i> Account Settings
                            </a>
                            <div class="border-t my-1"></div>
                            <a href="../auth/logout.php" 
                               class="flex items-center px-3 py-2 text-sm text-red-600 hover:bg-gray-100">
                                <i class="fas fa-sign-out-alt mr-2 w-5"></i> Log out
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="px-4 py-3 border-t border-gray-200 bg-gray-50">
            <div class="flex items-center justify-between">
                <div class="text-xs text-gray-500">
                    <p>© 2025 Mwambo Accounts</p>
                    <p class="mt-0.5">v1.2.0</p>
                </div>
                <div class="flex items-center gap-2">
                    <button onclick="toggleCollapsedSidebar()" 
                            class="p-1.5 rounded-lg hover:bg-gray-200 transition-colors duration-200"
                            title="Collapse sidebar">
                        <i class="fas fa-chevron-left text-gray-500 text-xs"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    /* Sidebar Styles */
    .sidebar-link {
        position: relative;
        background: transparent;
        color: #4b5563;
    }
    
    .sidebar-link.active {
        background: linear-gradient(90deg, rgba(59, 130, 246, 0.1) 0%, rgba(59, 130, 246, 0.05) 100%);
        color: #1d4ed8;
    }
    
    .sidebar-link:hover:not(.active) {
        background-color: #f9fafb;
        transform: translateX(2px);
    }
    
    /* Custom scrollbar */
    .sidebar-wrapper::-webkit-scrollbar {
        width: 4px;
    }
    
    .sidebar-wrapper::-webkit-scrollbar-track {
        background: #f1f5f9;
    }
    
    .sidebar-wrapper::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 2px;
    }
    
    .sidebar-wrapper::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
    }
</style>

<script>
    // Toggle collapsed sidebar function
    function toggleCollapsedSidebar() {
        const sidebar = document.querySelector('.sidebar-wrapper');
        const mainContent = document.querySelector('.main-content-wrapper');
        const isCollapsed = sidebar.classList.contains('collapsed');
        
        if (isCollapsed) {
            // Expand sidebar
            sidebar.classList.remove('collapsed');
            sidebar.style.width = '16rem';
            mainContent.style.marginLeft = '16rem';
            mainContent.style.width = 'calc(100% - 16rem)';
            localStorage.setItem('sidebarCollapsed', 'false');
        } else {
            // Collapse sidebar
            sidebar.classList.add('collapsed');
            sidebar.style.width = '4rem';
            mainContent.style.marginLeft = '4rem';
            mainContent.style.width = 'calc(100% - 4rem)';
            localStorage.setItem('sidebarCollapsed', 'true');
        }
    }
    
    // Profile dropdown
    function toggleSidebarProfileDropdown() {
        const menu = document.getElementById('sidebarProfileMenu');
        menu.classList.toggle('hidden');
    }
    
    // Initialize search functionality
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('sidebarSearch');
        
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const searchTerm = this.value.toLowerCase();
                const sidebarLinks = document.querySelectorAll('.sidebar-link');
                
                sidebarLinks.forEach(link => {
                    const label = link.querySelector('span').textContent.toLowerCase();
                    if (label.includes(searchTerm)) {
                        link.style.display = 'flex';
                    } else {
                        link.style.display = 'none';
                    }
                });
                
                // Show/hide sections based on visible items
                document.querySelectorAll('.sidebar-section').forEach(section => {
                    const visibleItems = section.querySelectorAll('.sidebar-link[style*="display: flex"]');
                    if (visibleItems.length > 0) {
                        section.style.display = 'block';
                    } else {
                        section.style.display = 'none';
                    }
                });
            });
            
            // Clear search on escape
            searchInput.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    this.value = '';
                    this.dispatchEvent(new Event('input'));
                }
            });
        }
        
        // Check if sidebar should be collapsed on load
        if (localStorage.getItem('sidebarCollapsed') === 'true') {
            toggleCollapsedSidebar();
        }
    });
    
    // Close dropdowns when clicking outside
    document.addEventListener('click', function(event) {
        const profileDropdown = document.getElementById('sidebarProfileDropdown');
        const profileMenu = document.getElementById('sidebarProfileMenu');
        
        if (profileMenu && !profileMenu.classList.contains('hidden')) {
            if (!profileDropdown.contains(event.target) && !profileMenu.contains(event.target)) {
                profileMenu.classList.add('hidden');
            }
        }
    });
</script>