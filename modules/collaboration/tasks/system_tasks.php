<?php
// modules/collaboration/tasks/system_tasks.php
// Handle system-generated tasks

class TaskAutomation
{
    private $conn;

    public function __construct($conn)
    {
        $this->conn = $conn;
    }

    public function createInvoiceTask($invoice_id, $user_id)
    {
        // Create task for invoice approval
        return $this->createTask([
            'created_by' => $user_id,
            'title' => "Approve Invoice #{$invoice_id}",
            'description' => "Review and approve invoice before payment processing.",
            'priority' => 'high',
            'related_module' => 'invoice',
            'related_id' => $invoice_id,
            'task_type' => 'system',
            'due_date' => date('Y-m-d', strtotime('+2 days'))
        ]);
    }

    public function createBillPaymentTask($bill_id, $user_id)
    {
        // Create task for bill payment
        return $this->createTask([
            'created_by' => $user_id,
            'title' => "Process Bill Payment #{$bill_id}",
            'description' => "Schedule payment for outstanding bill before due date.",
            'priority' => 'high',
            'related_module' => 'bill',
            'related_id' => $bill_id,
            'task_type' => 'system',
            'due_date' => date('Y-m-d', strtotime('+3 days'))
        ]);
    }

    public function createMonthEndTask($user_id)
    {
        // Create month-end closing tasks
        $tasks = [];

        $tasks[] = $this->createTask([
            'created_by' => $user_id,
            'title' => "Month-End Bank Reconciliation",
            'description' => "Reconcile all bank accounts for month-end closing.",
            'priority' => 'critical',
            'task_type' => 'system',
            'due_date' => date('Y-m-d', strtotime('first day of next month'))
        ]);

        $tasks[] = $this->createTask([
            'created_by' => $user_id,
            'title' => "Accounts Receivable Review",
            'description' => "Review and follow up on overdue customer invoices.",
            'priority' => 'high',
            'task_type' => 'system',
            'due_date' => date('Y-m-d', strtotime('first day of next month'))
        ]);

        return $tasks;
    }

    public function createMeetingActionItems($meeting_id, $actions, $user_id)
    {
        // Create tasks from meeting action items
        $created_tasks = [];

        foreach ($actions as $action) {
            $task = $this->createTask([
                'created_by' => $user_id,
                'title' => $action['title'],
                'description' => $action['description'] . "\n\nFrom Meeting ID: {$meeting_id}",
                'priority' => $action['priority'] ?? 'medium',
                'related_module' => 'meeting',
                'related_id' => $meeting_id,
                'task_type' => 'meeting',
                'due_date' => $action['due_date'] ?? null
            ]);

            // Assign to specific users if provided
            if (!empty($action['assignees'])) {
                foreach ($action['assignees'] as $assignee_id) {
                    $this->assignTask($task['id'], $assignee_id);
                }
            }

            $created_tasks[] = $task;
        }

        return $created_tasks;
    }

    private function createTask($data)
    {
        $stmt = $this->conn->prepare("
            INSERT INTO tasks (
                created_by, title, description, priority, status,
                related_module, related_id, task_type, due_date,
                created_at, updated_at
            ) VALUES (?, ?, ?, ?, 'todo', ?, ?, ?, ?, NOW(), NOW())
        ");

        $stmt->bind_param(
            "isssssss",
            $data['created_by'],
            $data['title'],
            $data['description'],
            $data['priority'],
            $data['related_module'] ?? null,
            $data['related_id'] ?? null,
            $data['task_type'] ?? 'system',
            $data['due_date'] ?? null
        );

        $stmt->execute();
        $task_id = $this->conn->insert_id;

        return [
            'id' => $task_id,
            'title' => $data['title']
        ];
    }

    private function assignTask($task_id, $user_id)
    {
        $stmt = $this->conn->prepare("
            INSERT INTO task_assignees (task_id, user_id, assigned_at)
            VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE assigned_at = NOW()
        ");
        $stmt->bind_param("ii", $task_id, $user_id);
        return $stmt->execute();
    }

    public function checkOverdueTasks()
    {
        // Find overdue tasks and escalate if needed
        $query = "
            SELECT t.id, t.title, t.priority, t.due_date,
                   GROUP_CONCAT(ta.user_id) as assignee_ids
            FROM tasks t
            JOIN task_assignees ta ON t.id = ta.task_id
            WHERE t.status NOT IN ('completed', 'cancelled')
            AND t.due_date < CURDATE()
            GROUP BY t.id
        ";

        $result = $this->conn->query($query);
        $overdue_tasks = [];

        while ($row = $result->fetch_assoc()) {
            $overdue_tasks[] = $row;

            // Escalate high priority overdue tasks
            if ($row['priority'] === 'high' || $row['priority'] === 'critical') {
                $this->escalateTask($row['id']);
            }
        }

        return $overdue_tasks;
    }

    private function escalateTask($task_id)
    {
        // Notify managers about overdue critical tasks
        $notification_stmt = $this->conn->prepare("
            INSERT INTO task_notifications (task_id, user_id, type, sent_at)
            SELECT ?, um.manager_id, 'escalation', NOW()
            FROM user_managers um
            JOIN task_assignees ta ON um.user_id = ta.user_id
            WHERE ta.task_id = ?
            AND um.manager_id IS NOT NULL
        ");
        $notification_stmt->bind_param("ii", $task_id, $task_id);
        $notification_stmt->execute();

        // Log escalation
        $activity_stmt = $this->conn->prepare("
            INSERT INTO task_activities (task_id, user_id, action, description, created_at)
            VALUES (?, 0, 'escalated', 'Task escalated due to overdue status', NOW())
        ");
        $activity_stmt->bind_param("i", $task_id);
        $activity_stmt->execute();
    }
}