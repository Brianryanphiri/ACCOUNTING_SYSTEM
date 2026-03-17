<?php
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../includes/db_connect.php';

$message = '';

// Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Validate CSRF token function
function validateCsrfToken($token)
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Check if an ID is provided in the URL
if (!isset($_GET['id']) || empty($_GET['id'])) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Error: No account ID provided.'];
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
    exit;
} else {
    $account_id = $_GET['id'];
    $user_id = $_SESSION['user_id'];

    // Validate CSRF token from session or URL parameter
    if (!isset($_GET['csrf_token']) || !validateCsrfToken($_GET['csrf_token'])) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid security token. Please try again.'];
        require_once __DIR__ . '/../../includes/config.php';
        header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
        exit;
    }

    // Check if account has transactions
    $check_sql = "SELECT COUNT(*) as count FROM general_ledger WHERE account_id = ? AND user_id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("ii", $account_id, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $check_data = $check_result->fetch_assoc();

    if ($check_data['count'] > 0) {
        // Mark as inactive instead of deleting
        $update_sql = "UPDATE chart_of_accounts SET is_active = 0 WHERE id = ? AND user_id = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("ii", $account_id, $user_id);

        if ($update_stmt->execute()) {
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Account has transactions and was marked as inactive'];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Error updating account: ' . $update_stmt->error];
        }
        $update_stmt->close();
    } else {
        // Prepare SQL statement to delete the account
        $stmt = $conn->prepare("DELETE FROM chart_of_accounts WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ii", $account_id, $user_id);

        if ($stmt->execute()) {
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Account deleted successfully.'];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Error deleting account: ' . $stmt->error];
        }
        $stmt->close();
    }
    $check_stmt->close();
}

$conn->close();

require_once __DIR__ . '/../../includes/config.php';
header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
exit;
?>