<?php
// modules/collaboration/tasks/save_task.php
// Handle task creation/updating

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

require_once '../../../includes/db_connect.php';

header('Content-Type: application/json');

try {
    $conn->begin_transaction();

    $data = json_decode(file_get_contents('php://input'), true);
    $user_id = $_SESSION['user_id'];

    if (empty($data['title'])) {
        throw new Exception('Task title is required');
    }

    if (isset($data['task_id']) && !empty($data['task_id'])) {
        // Update existing task
        $task_id = (int) $data['task_id'];

        // Check permissions
        $check_stmt = $conn->prepare("
            SELECT 1 FROM tasks 
            WHERE id = ? AND (created_by = ? OR ? IN (SELECT user_id FROM task_assignees WHERE task_id = ?))
        ");
        $check_stmt->bind_param("iiii", $task_id, $user_id, $user_id, $task_id);
        $check_stmt->execute();

        if ($check_stmt->get_result()->num_rows === 0) {
            throw new Exception('You do not have permission to edit this task');
        }

        $update_fields = [
            'title = ?',
            'description = ?',
            'priority = ?',
            'status = ?',
            'start_date = ?',
            'due_date = ?',
            'estimated_time = ?',
            'task_type = ?',
            'related_module = ?',
            'related_id = ?',
            'tags = ?',
            'updated_at = NOW()'
        ];

        $update_values = [
            $data['title'],
            $data['description'] ?? null,
            $data['priority'] ?? 'medium',
            $data['status'] ?? 'todo',
            !empty($data['start_date']) ? $data['start_date'] : null,
            !empty($data['due_date']) ? $data['due_date'] : null,
            !empty($data['estimated_time']) ? (float) $data['estimated_time'] : null,
            $data['task_type'] ?? 'personal',
            $data['related_module'] ?? null,
            $data['related_id'] ?? null,
            $data['tags'] ?? null,
        ];

        $update_stmt = $conn->prepare("
            UPDATE tasks 
            SET " . implode(', ', $update_fields) . "
            WHERE id = ?
        ");
        $update_values[] = $task_id;
        $update_stmt->bind_param(str_repeat('s', count($update_values)), ...$update_values);
        $update_stmt->execute();

    } else {
        // Create new task
        $stmt = $conn->prepare("
            INSERT INTO tasks (
                created_by, title, description, priority, status, 
                start_date, due_date, estimated_time, task_type,
                related_module, related_id, tags, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");

        $stmt->bind_param(
            "issssssdssss",
            $user_id,
            $data['title'],
            $data['description'] ?? null,
            $data['priority'] ?? 'medium',
            $data['status'] ?? 'todo',
            !empty($data['start_date']) ? $data['start_date'] : null,
            !empty($data['due_date']) ? $data['due_date'] : null,
            !empty($data['estimated_time']) ? (float) $data['estimated_time'] : null,
            $data['task_type'] ?? 'personal',
            $data['related_module'] ?? null,
            $data['related_id'] ?? null,
            $data['tags'] ?? null
        );

        $stmt->execute();
        $task_id = $conn->insert_id;

        // Log task creation
        logTaskActivity($task_id, $user_id, 'created', 'Task created', $conn);
    }

    // Handle assignees
    if (isset($data['assignees']) && is_array($data['assignees'])) {
        // Remove existing assignees
        $delete_stmt = $conn->prepare("DELETE FROM task_assignees WHERE task_id = ?");
        $delete_stmt->bind_param("i", $task_id);
        $delete_stmt->execute();

        // Add new assignees
        foreach ($data['assignees'] as $assignee_id) {
            $assignee_stmt = $conn->prepare("
                INSERT INTO task_assignees (task_id, user_id, assigned_at)
                VALUES (?, ?, NOW())
            ");
            $assignee_stmt->bind_param("ii", $task_id, $assignee_id);
            $assignee_stmt->execute();

            // Send notification if not the creator
            if ($assignee_id != $user_id) {
                sendTaskNotification($task_id, $assignee_id, 'assigned', $conn);
            }
        }

        // Log assignment if assignees changed
        if (!empty($data['assignees'])) {
            logTaskActivity(
                $task_id,
                $user_id,
                'assigned',
                'Task assigned to ' . count($data['assignees']) . ' user(s)',
                $conn
            );
        }
    }

    // Handle file uploads
    if (isset($_FILES['attachments']) && is_array($_FILES['attachments'])) {
        foreach ($_FILES['attachments'] as $file) {
            if ($file['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../../../uploads/tasks/' . $task_id . '/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $filename = uniqid() . '_' . basename($file['name']);
                $filepath = $upload_dir . $filename;

                if (move_uploaded_file($file['tmp_name'], $filepath)) {
                    $attachment_stmt = $conn->prepare("
                        INSERT INTO task_attachments (task_id, user_id, file_name, file_path, file_size, file_type, uploaded_at)
                        VALUES (?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $attachment_stmt->bind_param(
                        "iissss",
                        $task_id,
                        $user_id,
                        $file['name'],
                        $filepath,
                        $file['size'],
                        $file['type']
                    );
                    $attachment_stmt->execute();

                    logTaskActivity(
                        $task_id,
                        $user_id,
                        'attachment_added',
                        'Added attachment: ' . $file['name'],
                        $conn
                    );
                }
            }
        }
    }

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Task saved successfully',
        'task_id' => $task_id
    ]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        'success' => false,
        'message' => 'Error saving task: ' . $e->getMessage()
    ]);
}

function logTaskActivity($task_id, $user_id, $action, $description, $conn)
{
    $stmt = $conn->prepare("
        INSERT INTO task_activities (task_id, user_id, action, description, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    $stmt->bind_param("iiss", $task_id, $user_id, $action, $description);
    $stmt->execute();
}

function sendTaskNotification($task_id, $user_id, $type, $conn)
{
    // In a real system, this would send email/push notifications
    $stmt = $conn->prepare("
        INSERT INTO task_notifications (task_id, user_id, type, sent_at)
        VALUES (?, ?, ?, NOW())
    ");
    $stmt->bind_param("iis", $task_id, $user_id, $type);
    $stmt->execute();
}