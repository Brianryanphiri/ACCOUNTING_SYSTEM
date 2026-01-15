<?php
session_start();
require_once '../../includes/db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 403 Forbidden');
    exit;
}

$response = ['success' => false, 'message' => ''];

try {
    // Create backup directory if it doesn't exist
    $backup_dir = '../../backups/';
    if (!file_exists($backup_dir)) {
        mkdir($backup_dir, 0755, true);
    }

    // Generate backup filename
    $backup_file = $backup_dir . 'settings_backup_' . date('Y-m-d_H-i-s') . '.json';

    // Get all settings
    $settings = [];
    $result = $conn->query("SELECT * FROM settings ORDER BY category, setting_key");
    while ($row = $result->fetch_assoc()) {
        $settings[] = $row;
    }

    // Get users (without passwords)
    $users = [];
    $result = $conn->query("SELECT id, username, email, role, is_active, created_at FROM users");
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }

    // Create backup data
    $backup_data = [
        'timestamp' => date('Y-m-d H:i:s'),
        'system' => 'AccuFlow Accounting System',
        'version' => '1.0.0',
        'settings' => $settings,
        'users' => $users,
        'backup_type' => 'settings_only'
    ];

    // Write to file
    file_put_contents($backup_file, json_encode($backup_data, JSON_PRETTY_PRINT));

    $response['success'] = true;
    $response['message'] = 'Backup created successfully at: ' . $backup_file;
    $response['file'] = $backup_file;

    // Log the backup
    $user_id = $_SESSION['user_id'];
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

    $stmt = $conn->prepare("
        INSERT INTO audit_log (user_id, action, entity_type, entity_id, new_values, ip_address, user_agent)
        VALUES (?, 'create_backup', 'system', 0, ?, ?, ?)
    ");
    $backup_info = json_encode(['file' => $backup_file, 'type' => 'settings']);
    $stmt->bind_param("isss", $user_id, $backup_info, $ip, $user_agent);
    $stmt->execute();
    $stmt->close();

} catch (Exception $e) {
    $response['message'] = 'Backup failed: ' . $e->getMessage();
}

header('Content-Type: application/json');
echo json_encode($response);
?>