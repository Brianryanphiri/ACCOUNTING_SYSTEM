<?php
// modules/collaboration/calendar/search_users.php
// Search users for meeting invitations

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode([]);
    exit;
}

require_once '../../../includes/db_connect.php';

$search = isset($_GET['q']) ? $conn->real_escape_string($_GET['q']) : '';
$current_user_id = $_SESSION['user_id'];

$query = "
    SELECT id, username, email, first_name, last_name, profile_picture
    FROM users 
    WHERE (username LIKE ? OR email LIKE ? OR first_name LIKE ? OR last_name LIKE ?)
    AND id != ?
    AND status = 'active'
    LIMIT 10
";

$search_term = "%$search%";
$stmt = $conn->prepare($query);
$stmt->bind_param("ssssi", $search_term, $search_term, $search_term, $search_term, $current_user_id);
$stmt->execute();
$result = $stmt->get_result();

$users = [];
while ($row = $result->fetch_assoc()) {
    $users[] = [
        'id' => $row['id'],
        'name' => trim($row['first_name'] . ' ' . $row['last_name']) ?: $row['username'],
        'email' => $row['email'],
        'avatar' => getInitials($row)
    ];
}

function getInitials($user)
{
    if (!empty($user['first_name']) && !empty($user['last_name'])) {
        return strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1));
    }
    return strtoupper(substr($user['username'], 0, 2));
}

header('Content-Type: application/json');
echo json_encode($users);