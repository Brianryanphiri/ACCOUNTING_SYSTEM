<?php
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];

// Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Validate CSRF token function
function validateCsrfToken($token)
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid security token. Please try again.'];
        require_once __DIR__ . '/../../includes/config.php';
        header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
        exit;
    }

    $account_number = $_POST['account_number'] ?? '';
    $account_name = $_POST['account_name'] ?? '';
    $account_type = $_POST['account_type'] ?? '';
    $normal_balance = $_POST['normal_balance'] ?? '';
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    // Validate inputs
    if (empty($account_number) || empty($account_name) || empty($account_type) || empty($normal_balance)) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'All required fields must be filled'];
        require_once __DIR__ . '/../../includes/config.php';
        header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
        exit;
    }

    // Check if account number already exists for this user
    $check_sql = "SELECT id FROM chart_of_accounts WHERE user_id = ? AND account_number = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("is", $user_id, $account_number);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows > 0) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Account number already exists'];
        $check_stmt->close();
        require_once __DIR__ . '/../../includes/config.php';
        header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
        exit;
    }
    $check_stmt->close();

    // Insert new account with user_id
    $insert_sql = "INSERT INTO chart_of_accounts (user_id, account_number, account_name, account_type, normal_balance, is_active, created_at, updated_at) 
                   VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())";
    $insert_stmt = $conn->prepare($insert_sql);
    $insert_stmt->bind_param("issssi", $user_id, $account_number, $account_name, $account_type, $normal_balance, $is_active);

    if ($insert_stmt->execute()) {
        $_SESSION['message'] = ['type' => 'success', 'text' => 'Account created successfully'];
    } else {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to create account: ' . $conn->error];
    }

    $insert_stmt->close();
}

require_once __DIR__ . '/../../includes/config.php';
header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
exit;
?>