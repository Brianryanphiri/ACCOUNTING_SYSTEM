<?php
// modules/collaboration/calendar/create_meeting.php
// Handle meeting creation

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../auth/login.php');
    exit;
}

require_once '../../../includes/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $conn->begin_transaction();

        $organizer_id = $_SESSION['user_id'];
        $title = $conn->real_escape_string($_POST['title']);
        $description = $conn->real_escape_string($_POST['description'] ?? '');
        $start_time = $conn->real_escape_string($_POST['start_date'] . ' ' . $_POST['start_time']);
        $end_time = $conn->real_escape_string($_POST['end_date'] . ' ' . $_POST['end_time']);
        $location = $conn->real_escape_string($_POST['location'] ?? '');
        $meeting_type = $conn->real_escape_string($_POST['meeting_type'] ?? 'team');
        $status = 'scheduled';

        // Insert meeting
        $stmt = $conn->prepare("
            INSERT INTO meetings (organizer_id, title, description, start_time, end_time, location, meeting_type, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->bind_param("isssssss", $organizer_id, $title, $description, $start_time, $end_time, $location, $meeting_type, $status);
        $stmt->execute();
        $meeting_id = $conn->insert_id;

        // Add participants
        if (isset($_POST['participants']) && is_array($_POST['participants'])) {
            foreach ($_POST['participants'] as $participant_id) {
                $participant_stmt = $conn->prepare("
                    INSERT INTO meeting_participants (meeting_id, user_id, status, created_at)
                    VALUES (?, ?, 'invited', NOW())
                ");
                $participant_stmt->bind_param("ii", $meeting_id, $participant_id);
                $participant_stmt->execute();

                // Send notification (in real system)
                // sendMeetingInvitation($participant_id, $meeting_id);
            }
        }

        // Add organizer as participant (accepted)
        $organizer_stmt = $conn->prepare("
            INSERT INTO meeting_participants (meeting_id, user_id, status, created_at)
            VALUES (?, ?, 'accepted', NOW())
        ");
        $organizer_stmt->bind_param("ii", $meeting_id, $organizer_id);
        $organizer_stmt->execute();

        // Add organizer response
        $response_stmt = $conn->prepare("
            INSERT INTO meeting_responses (meeting_id, user_id, response, responded_at)
            VALUES (?, ?, 'accepted', NOW())
        ");
        $response_stmt->bind_param("iis", $meeting_id, $organizer_id, 'accepted');
        $response_stmt->execute();

        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Meeting created successfully',
            'meeting_id' => $meeting_id
        ]);

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode([
            'success' => false,
            'message' => 'Error creating meeting: ' . $e->getMessage()
        ]);
    }
}