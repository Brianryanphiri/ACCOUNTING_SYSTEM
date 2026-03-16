<?php
// modules/collaboration/calendar/respond_meeting.php
// Handle meeting responses

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

require_once '../../../includes/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $user_id = $_SESSION['user_id'];
        $meeting_id = (int) ($_POST['meeting_id'] ?? 0);
        $response = $conn->real_escape_string($_POST['response'] ?? '');

        if (!in_array($response, ['accepted', 'tentative', 'declined'])) {
            throw new Exception('Invalid response type');
        }

        // Check if user is a participant
        $check_stmt = $conn->prepare("
            SELECT 1 FROM meeting_participants 
            WHERE meeting_id = ? AND user_id = ?
        ");
        $check_stmt->bind_param("ii", $meeting_id, $user_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();

        if ($check_result->num_rows === 0) {
            throw new Exception('Not a participant in this meeting');
        }

        // Update response
        $stmt = $conn->prepare("
            INSERT INTO meeting_responses (meeting_id, user_id, response, responded_at)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE response = VALUES(response), responded_at = NOW()
        ");
        $stmt->bind_param("iis", $meeting_id, $user_id, $response);
        $stmt->execute();

        // Update participant status
        $update_stmt = $conn->prepare("
            UPDATE meeting_participants 
            SET status = ?, updated_at = NOW()
            WHERE meeting_id = ? AND user_id = ?
        ");
        $update_stmt->bind_param("sii", $response, $meeting_id, $user_id);
        $update_stmt->execute();

        echo json_encode([
            'success' => true,
            'message' => 'Response recorded successfully'
        ]);

    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Error recording response: ' . $e->getMessage()
        ]);
    }
}