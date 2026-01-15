<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once '../../../includes/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('HTTP/1.1 405 Method Not Allowed');
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$id = $data['id'] ?? null;
$status = $data['status'] ?? null;
$approved_by = $data['approved_by'] ?? $_SESSION['user_id'];

if (!$id || !$status) {
    echo json_encode(['success' => false, 'message' => 'Missing required data']);
    exit;
}

try {
    $stmt = $conn->prepare("UPDATE employee_leave SET status = ?, approved_by = ?, approved_date = CURDATE() WHERE id = ?");
    $stmt->bind_param("sii", $status, $approved_by, $id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Leave request updated']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update leave request']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>