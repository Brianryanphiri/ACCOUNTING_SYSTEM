<?php
// helpers.php — Shared utility functions for Mwambo Accounts

// ─── Get system setting from database ────────────────────────────────────────
if (!function_exists('getSetting')) {
    function getSetting($key, $default = '')
    {
        global $conn;
        if (!$conn)
            return $default;
        $stmt = $conn->prepare(
            "SELECT setting_value FROM system_settings WHERE setting_key = ?"
        );
        if (!$stmt)
            return $default;
        $stmt->bind_param("s", $key);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            return $row['setting_value'];
        }
        return $default;
    }
}

// ─── Format currency ─────────────────────────────────────────────────────────
if (!function_exists('formatCurrency')) {
    function formatCurrency($amount, $symbol = null)
    {
        if ($symbol === null) {
            $symbol = getSetting('currency_symbol', 'MK');
        }
        return $symbol . ' ' . number_format((float) $amount, 2);
    }
}

// ─── Format date ─────────────────────────────────────────────────────────────
if (!function_exists('formatDate')) {
    function formatDate($date, $format = null)
    {
        if (empty($date) || $date === '0000-00-00')
            return '-';
        if ($format === null) {
            $format = getSetting('date_format', 'd/m/Y');
        }
        return date($format, strtotime($date));
    }
}

// ─── Generate document number ─────────────────────────────────────────────────
if (!function_exists('generateDocumentNumber')) {
    function generateDocumentNumber($type)
    {
        global $conn;
        $prefix_key = $type . '_prefix';
        $number_key = $type . '_next_number';
        $prefix = getSetting($prefix_key, strtoupper($type));
        $next = getSetting($number_key, '1001');
        $number = $prefix . '-' . str_pad($next, 4, '0', STR_PAD_LEFT);
        $new_next = (int) $next + 1;
        $stmt = $conn->prepare(
            "UPDATE system_settings SET setting_value = ? WHERE setting_key = ?"
        );
        $stmt->bind_param("ss", $new_next, $number_key);
        $stmt->execute();
        return $number;
    }
}

// ─── Flash messages ───────────────────────────────────────────────────────────
if (!function_exists('setFlash')) {
    function setFlash($type, $message)
    {
        if (session_status() === PHP_SESSION_NONE)
            session_start();
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }
}

if (!function_exists('getFlash')) {
    function getFlash()
    {
        if (isset($_SESSION['flash'])) {
            $flash = $_SESSION['flash'];
            unset($_SESSION['flash']);
            return $flash;
        }
        return null;
    }
}

if (!function_exists('showFlash')) {
    function showFlash()
    {
        $flash = getFlash();
        if (!$flash)
            return '';
        $colors = [
            'success' => 'bg-green-50 border-green-500 text-green-800',
            'error' => 'bg-red-50 border-red-500 text-red-800',
            'warning' => 'bg-yellow-50 border-yellow-500 text-yellow-800',
            'info' => 'bg-blue-50 border-blue-500 text-blue-800',
        ];
        $icons = [
            'success' => 'check-circle',
            'error' => 'exclamation-circle',
            'warning' => 'exclamation-triangle',
            'info' => 'info-circle',
        ];
        $color = $colors[$flash['type']] ?? $colors['info'];
        $icon = $icons[$flash['type']] ?? 'info-circle';
        $msg = htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8');
        return "
        <div class='border-l-4 p-4 mb-4 {$color} rounded-lg flex items-center gap-3 shadow-sm'>
            <i class='fas fa-{$icon} text-lg'></i>
            <span class='flex-1 font-medium'>{$msg}</span>
            <button onclick='this.parentElement.remove()'
                class='ml-auto text-current opacity-60 hover:opacity-100'>
                <i class='fas fa-times'></i>
            </button>
        </div>";
    }
}

// ─── Permissions ──────────────────────────────────────────────────────────────
if (!function_exists('hasPermission')) {
    function hasPermission($required_roles)
    {
        $user_role = $_SESSION['user_role'] ?? 'Viewer';
        if ($user_role === 'Super Admin')
            return true;
        if (is_string($required_roles))
            $required_roles = [$required_roles];
        return in_array($user_role, $required_roles);
    }
}

if (!function_exists('requirePermission')) {
    function requirePermission($required_roles)
    {
        if (!hasPermission($required_roles)) {
            setFlash('error', 'You do not have permission to access this page.');
            header("Location: " . BASE_URL . "dashboard/dashboard.php");
            exit;
        }
    }
}

// ─── Output escaping ─────────────────────────────────────────────────────────
if (!function_exists('e')) {
    function e($string)
    {
        return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
    }
}

// ─── Get current user ─────────────────────────────────────────────────────────
if (!function_exists('getCurrentUser')) {
    function getCurrentUser()
    {
        global $conn;
        if (!isset($_SESSION['user_id']))
            return null;
        $stmt = $conn->prepare(
            "SELECT * FROM users WHERE id = ? LIMIT 1"
        );
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
}

// ─── Profile picture ─────────────────────────────────────────────────────────
if (!function_exists('getProfilePictureUrl')) {
    function getProfilePictureUrl($profile_pic)
    {
        if (empty($profile_pic))
            return '';
        $filename = basename($profile_pic);
        $full_path = PROFILE_PIC_DIR . $filename;
        if (file_exists($full_path)) {
            return PROFILE_PIC_URL . $filename;
        }
        return '';
    }
}

// ─── User initials ────────────────────────────────────────────────────────────
if (!function_exists('getUserInitials')) {
    function getUserInitials($user)
    {
        if (!empty($user['first_name']) && !empty($user['last_name'])) {
            return strtoupper(
                substr($user['first_name'], 0, 1) .
                substr($user['last_name'], 0, 1)
            );
        }
        if (!empty($user['username'])) {
            return strtoupper(substr($user['username'], 0, 2));
        }
        return 'U';
    }
}

// ─── Display name ─────────────────────────────────────────────────────────────
if (!function_exists('getDisplayName')) {
    function getDisplayName($user)
    {
        if (!empty($user['first_name']) && !empty($user['last_name'])) {
            return $user['first_name'] . ' ' . $user['last_name'];
        }
        return $user['username'] ?? 'User';
    }
}

// ─── Audit log ────────────────────────────────────────────────────────────────
if (!function_exists('auditLog')) {
    function auditLog(
        $action,
        $table_name,
        $record_id,
        $old_values = null,
        $new_values = null
    ) {
        global $conn;
        if (!$conn)
            return;
        $user_id = $_SESSION['user_id'] ?? null;
        $username = $_SESSION['username'] ?? 'System';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $old_json = $old_values ? json_encode($old_values) : null;
        $new_json = $new_values ? json_encode($new_values) : null;

        // Create audit_log table if it does not exist
        $conn->query("CREATE TABLE IF NOT EXISTS audit_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            username VARCHAR(100) NULL,
            action VARCHAR(100),
            table_name VARCHAR(100),
            record_id INT NULL,
            old_values LONGTEXT NULL,
            new_values LONGTEXT NULL,
            ip_address VARCHAR(45),
            user_agent TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_id (user_id),
            INDEX idx_action (action),
            INDEX idx_created_at (created_at)
        )");

        $stmt = $conn->prepare(
            "INSERT INTO audit_log
             (user_id, username, action, table_name, record_id,
              old_values, new_values, ip_address, user_agent)
             VALUES (?,?,?,?,?,?,?,?,?)"
        );
        $stmt->bind_param(
            "issssisss",
            $user_id,
            $username,
            $action,
            $table_name,
            $record_id,
            $old_json,
            $new_json,
            $ip,
            $user_agent
        );
        $stmt->execute();
    }
}

// ─── Company info ─────────────────────────────────────────────────────────────
if (!function_exists('getCompanyInfo')) {
    function getCompanyInfo()
    {
        return [
            'name' => getSetting('company_name', 'Mwambo Accounts'),
            'address' => getSetting('company_address', 'Lilongwe City Centre, Malawi'),
            'phone' => getSetting('company_phone', '0997265470'),
            'email' => getSetting('company_email', 'mwambo2.0.2.0@gmail.com'),
            'logo' => BASE_URL . getSetting('company_logo', 'assets/images/logo.png'),
            'currency' => getSetting('currency', 'MWK'),
            'symbol' => getSetting('currency_symbol', 'MK'),
            'vat_rate' => getSetting('vat_rate', '17.5'),
            'wht_rate' => getSetting('wht_rate', '10'),
        ];
    }
}

// ─── VAT / WHT calculators ────────────────────────────────────────────────────
if (!function_exists('calculateVat')) {
    function calculateVat($amount, $rate = null)
    {
        if ($rate === null)
            $rate = (float) getSetting('vat_rate', 17.5);
        return round($amount * ($rate / 100), 2);
    }
}

if (!function_exists('calculateWht')) {
    function calculateWht($amount, $rate = null)
    {
        if ($rate === null)
            $rate = (float) getSetting('wht_rate', 10);
        return round($amount * ($rate / 100), 2);
    }
}

// ─── CSRF ─────────────────────────────────────────────────────────────────────
if (!function_exists('generateCsrfToken')) {
    function generateCsrfToken()
    {
        if (session_status() === PHP_SESSION_NONE)
            session_start();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('validateCsrfToken')) {
    function validateCsrfToken($token)
    {
        if (empty($_SESSION['csrf_token']))
            return false;
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

// ─── Pagination ───────────────────────────────────────────────────────────────
if (!function_exists('paginate')) {
    function paginate($total, $per_page, $current_page)
    {
        $total_pages = max(1, ceil($total / $per_page));
        $current_page = max(1, min($current_page, $total_pages));
        return [
            'total' => $total,
            'per_page' => $per_page,
            'current_page' => $current_page,
            'total_pages' => $total_pages,
            'offset' => ($current_page - 1) * $per_page,
            'has_prev' => $current_page > 1,
            'has_next' => $current_page < $total_pages,
        ];
    }
}

if (!function_exists('renderPagination')) {
    function renderPagination($pagination, $url_pattern)
    {
        if ($pagination['total_pages'] <= 1)
            return '';
        $from = (($pagination['current_page'] - 1) * $pagination['per_page']) + 1;
        $to = min(
            $pagination['current_page'] * $pagination['per_page'],
            $pagination['total']
        );
        $html = "<div class='flex items-center justify-between mt-6 pt-4 border-t border-gray-100'>";
        $html .= "<span class='text-sm text-gray-500'>
                    Showing {$from} to {$to} of {$pagination['total']} results
                  </span>";
        $html .= "<div class='flex gap-1'>";

        if ($pagination['has_prev']) {
            $url = sprintf($url_pattern, $pagination['current_page'] - 1);
            $html .= "<a href='{$url}'
                class='px-3 py-2 text-sm border border-gray-300 rounded-lg
                       hover:bg-gray-50 text-gray-700 flex items-center gap-1'>
                <i class='fas fa-chevron-left text-xs'></i> Prev
              </a>";
        }

        $start = max(1, $pagination['current_page'] - 2);
        $end = min($pagination['total_pages'], $pagination['current_page'] + 2);

        for ($i = $start; $i <= $end; $i++) {
            $url = sprintf($url_pattern, $i);
            $active = $i === $pagination['current_page']
                ? 'bg-blue-600 text-white border-blue-600'
                : 'border-gray-300 text-gray-700 hover:bg-gray-50';
            $html .= "<a href='{$url}'
                class='px-3 py-2 text-sm border rounded-lg {$active}'>{$i}</a>";
        }

        if ($pagination['has_next']) {
            $url = sprintf($url_pattern, $pagination['current_page'] + 1);
            $html .= "<a href='{$url}'
                class='px-3 py-2 text-sm border border-gray-300 rounded-lg
                       hover:bg-gray-50 text-gray-700 flex items-center gap-1'>
                Next <i class='fas fa-chevron-right text-xs'></i>
              </a>";
        }

        $html .= "</div></div>";
        return $html;
    }
}

// ─── Sanitize input ───────────────────────────────────────────────────────────
if (!function_exists('sanitize')) {
    function sanitize($input)
    {
        return trim(strip_tags($input ?? ''));
    }
}