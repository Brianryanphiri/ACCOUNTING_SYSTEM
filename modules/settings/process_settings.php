<?php
session_start();
require_once '../../includes/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('HTTP/1.1 403 Forbidden');
    exit;
}

$user_id = $_SESSION['user_id'];
$action = $_POST['action'] ?? '';
$category = $_POST['category'] ?? '';

$response = ['success' => false, 'message' => ''];

try {
    switch ($action) {
        case 'save_settings':
            // Remove action and category from POST data
            unset($_POST['action'], $_POST['category']);

            foreach ($_POST as $key => $value) {
                // Check if setting exists
                $checkStmt = $conn->prepare("
                    SELECT id FROM settings 
                    WHERE category = ? AND setting_key = ? AND (user_id = ? OR user_id IS NULL OR is_global = 1)
                    LIMIT 1
                ");
                $checkStmt->bind_param("ssi", $category, $key, $user_id);
                $checkStmt->execute();
                $checkResult = $checkStmt->get_result();
                $checkStmt->close();

                if ($checkResult->num_rows > 0) {
                    // Update existing setting
                    $updateStmt = $conn->prepare("
                        UPDATE settings 
                        SET setting_value = ?, updated_at = NOW(), updated_by = ?
                        WHERE category = ? AND setting_key = ? AND (user_id = ? OR user_id IS NULL)
                    ");
                    $updateStmt->bind_param("sissi", $value, $user_id, $category, $key, $user_id);
                    $updateStmt->execute();
                    $updateStmt->close();
                } else {
                    // Insert new setting
                    $insertStmt = $conn->prepare("
                        INSERT INTO settings (category, setting_key, setting_value, user_id, is_global, created_at)
                        VALUES (?, ?, ?, ?, 1, NOW())
                    ");
                    $insertStmt->bind_param("sssi", $category, $key, $value, $user_id);
                    $insertStmt->execute();
                    $insertStmt->close();
                }

                // Log the change
                logAudit($conn, $user_id, 'update_setting', $category, $key, $value);
            }

            $response['success'] = true;
            $response['message'] = ucfirst($category) . ' settings saved successfully';
            break;

        default:
            $response['message'] = 'Invalid action';
    }
} catch (Exception $e) {
    $response['message'] = 'Error: ' . $e->getMessage();
}

header('Content-Type: application/json');
echo json_encode($response);

function logAudit($conn, $user_id, $action, $entity_type, $entity_id, $details)
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

    $stmt = $conn->prepare("
        INSERT INTO audit_log (user_id, action, entity_type, entity_id, new_values, ip_address, user_agent)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("issssss", $user_id, $action, $entity_type, $entity_id, $details, $ip, $user_agent);
    $stmt->execute();
    $stmt->close();
}
?>