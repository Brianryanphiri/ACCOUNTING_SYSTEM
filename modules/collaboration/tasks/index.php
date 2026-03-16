<?php
// modules/collaboration/tasks/index.php
// Tasks & To-Do Lists Main Interface

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../auth/login.php');
    exit;
}

// Set page variables
$page_title = "Tasks & To-Do Lists - Mwambo Accounts";
$page_section = "collaboration";

require_once '../../../includes/db_connect.php';
$user_id = $_SESSION['user_id'];

// Get user info
function getUserDisplayInfo($user_id, $conn)
{
    $stmt = $conn->prepare("SELECT first_name, last_name, username, profile_picture FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc();
}

$current_user = getUserDisplayInfo($user_id, $conn);
$current_view = isset($_GET['view']) ? $_GET['view'] : 'my-tasks';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$priority_filter = isset($_GET['priority']) ? $_GET['priority'] : 'all';

// Fetch tasks based on view
$tasks = [];
$task_counts = [
    'my_tasks' => 0,
    'overdue' => 0,
    'today' => 0,
    'this_week' => 0,
    'team_tasks' => 0,
    'completed' => 0
];

try {
    // Base query
    $base_query = "
        SELECT t.*,
               u1.username as creator_name,
               u1.first_name as creator_first,
               u1.last_name as creator_last,
               u2.username as assignee_name,
               u2.first_name as assignee_first,
               u2.last_name as assignee_last,
               GROUP_CONCAT(DISTINCT ta.user_id) as assignee_ids,
               COUNT(DISTINCT ta.user_id) as assignee_count,
               COUNT(DISTINCT c.id) as comment_count,
               COUNT(DISTINCT a.id) as attachment_count,
               tl.total_time
        FROM tasks t
        LEFT JOIN users u1 ON t.created_by = u1.id
        LEFT JOIN task_assignees ta ON t.id = ta.task_id
        LEFT JOIN users u2 ON ta.user_id = u2.id
        LEFT JOIN task_comments c ON t.id = c.task_id
        LEFT JOIN task_attachments a ON t.id = a.task_id
        LEFT JOIN (
            SELECT task_id, SUM(time_spent) as total_time
            FROM task_time_logs
            GROUP BY task_id
        ) tl ON t.id = tl.task_id
    ";

    // Apply filters based on view
    $where_clauses = [];
    $params = [];
    $types = "";

    if ($current_view === 'my-tasks') {
        $where_clauses[] = "ta.user_id = ?";
        $params[] = $user_id;
        $types .= "i";
    } elseif ($current_view === 'team-tasks') {
        // Get user's department
        $dept_stmt = $conn->prepare("SELECT department_id FROM user_departments WHERE user_id = ?");
        $dept_stmt->bind_param("i", $user_id);
        $dept_stmt->execute();
        $dept_result = $dept_stmt->get_result();
        $department = $dept_result->fetch_assoc();

        if ($department) {
            $where_clauses[] = "t.department_id = ?";
            $params[] = $department['department_id'];
            $types .= "i";
        }
    } elseif ($current_view === 'created') {
        $where_clauses[] = "t.created_by = ?";
        $params[] = $user_id;
        $types .= "i";
    }

    // Status filter
    if ($status_filter !== 'all') {
        $where_clauses[] = "t.status = ?";
        $params[] = $status_filter;
        $types .= "s";
    }

    // Priority filter
    if ($priority_filter !== 'all') {
        $where_clauses[] = "t.priority = ?";
        $params[] = $priority_filter;
        $types .= "s";
    }

    // Build query
    $query = $base_query;
    if (!empty($where_clauses)) {
        $query .= " WHERE " . implode(" AND ", $where_clauses);
    }
    $query .= " GROUP BY t.id ORDER BY 
        CASE t.priority 
            WHEN 'critical' THEN 1
            WHEN 'high' THEN 2
            WHEN 'medium' THEN 3
            WHEN 'low' THEN 4
            ELSE 5
        END,
        CASE WHEN t.due_date IS NULL THEN 1 ELSE 0 END,
        t.due_date ASC,
        t.created_at DESC";

    // Execute query
    if (!empty($params)) {
        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($query);
    }

    while ($row = $result->fetch_assoc()) {
        $tasks[] = $row;
    }

    // Get task counts for dashboard
    $count_queries = [
        'my_tasks' => "SELECT COUNT(DISTINCT t.id) FROM tasks t 
                      JOIN task_assignees ta ON t.id = ta.task_id 
                      WHERE ta.user_id = ? AND t.status != 'completed'",
        'overdue' => "SELECT COUNT(*) FROM tasks t 
                     JOIN task_assignees ta ON t.id = ta.task_id 
                     WHERE ta.user_id = ? AND t.due_date < CURDATE() AND t.status NOT IN ('completed', 'cancelled')",
        'today' => "SELECT COUNT(*) FROM tasks t 
                   JOIN task_assignees ta ON t.id = ta.task_id 
                   WHERE ta.user_id = ? AND DATE(t.due_date) = CURDATE() AND t.status != 'completed'",
        'this_week' => "SELECT COUNT(*) FROM tasks t 
                       JOIN task_assignees ta ON t.id = ta.task_id 
                       WHERE ta.user_id = ? AND YEARWEEK(t.due_date, 1) = YEARWEEK(CURDATE(), 1) 
                       AND t.status != 'completed'",
        'team_tasks' => "SELECT COUNT(DISTINCT t.id) FROM tasks t 
                        JOIN task_assignees ta ON t.id = ta.task_id 
                        JOIN user_departments ud ON ta.user_id = ud.user_id
                        JOIN user_departments my_ud ON ud.department_id = my_ud.department_id
                        WHERE my_ud.user_id = ? AND t.status != 'completed'",
        'completed' => "SELECT COUNT(*) FROM tasks t 
                       JOIN task_assignees ta ON t.id = ta.task_id 
                       WHERE ta.user_id = ? AND t.status = 'completed' 
                       AND DATE(t.completed_at) = CURDATE()"
    ];

    foreach ($count_queries as $key => $sql) {
        $count_stmt = $conn->prepare($sql);
        $count_stmt->bind_param("i", $user_id);
        $count_stmt->execute();
        $count_result = $count_stmt->get_result();
        $task_counts[$key] = $count_result->fetch_row()[0] ?? 0;
    }

} catch (Exception $e) {
    error_log("Tasks data error: " . $e->getMessage());
}

require_once '../../../includes/header.php';
?>

<!-- TASKS SPECIFIC STYLES -->
<style>
    :root {
        --task-primary: #10b981;
        --task-secondary: #059669;
        --priority-critical: #ef4444;
        --priority-high: #f59e0b;
        --priority-medium: #3b82f6;
        --priority-low: #6b7280;
        --status-todo: #9ca3af;
        --status-progress: #3b82f6;
        --status-review: #8b5cf6;
        --status-blocked: #ef4444;
        --status-completed: #10b981;
    }

    /* LAYOUT FIXES */
    .min-h-screen.bg-gray-50 {
        display: flex;
        width: 100%;
        min-width: 100%;
    }

    .main-content-wrapper {
        flex: 1;
        margin-left: 250px;
        width: calc(100% - 250px);
        max-width: none !important;
    }

    /* Override any container constraints */
    .container,
    .container-fluid,
    .mx-auto {
        max-width: none !important;
        width: 100% !important;
    }

    main.flex-1.overflow-y-auto {
        width: 100% !important;
        max-width: none !important;
    }

    .tasks-container {
        background: white;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        overflow: hidden;
        min-height: 600px;
        width: 100% !important;
        max-width: none !important;
    }

    .tasks-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 1.5rem;
        border-bottom: 1px solid #e5e7eb;
        background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        width: 100%;
    }

    .view-tabs {
        display: flex;
        gap: 0.5rem;
        background: white;
        border-radius: 10px;
        padding: 4px;
        border: 1px solid #e5e7eb;
        overflow-x: auto;
    }

    .view-tab {
        padding: 8px 16px;
        border: none;
        background: transparent;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 500;
        color: #6b7280;
        cursor: pointer;
        transition: all 0.2s ease;
        white-space: nowrap;
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .view-tab.active {
        background: linear-gradient(135deg, var(--task-primary), var(--task-secondary));
        color: white;
    }

    .view-tab .badge {
        background: rgba(255, 255, 255, 0.2);
        padding: 2px 6px;
        border-radius: 10px;
        font-size: 11px;
        font-weight: 600;
    }

    .tasks-filters {
        display: flex;
        gap: 1rem;
        align-items: center;
    }

    .filter-group {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .filter-label {
        font-size: 14px;
        font-weight: 500;
        color: #4b5563;
    }

    .filter-select {
        padding: 8px 12px;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        font-size: 14px;
        background: white;
        color: #374151;
        min-width: 120px;
        cursor: pointer;
    }

    .filter-select:focus {
        outline: none;
        border-color: var(--task-primary);
        box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1);
    }

    /* Task Views */
    .tasks-content {
        padding: 1.5rem;
        width: 100% !important;
    }

    /* List View */
    .task-list {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        width: 100% !important;
    }

    .task-item {
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        padding: 1rem;
        transition: all 0.2s ease;
        position: relative;
        width: 100% !important;
    }

    .task-item:hover {
        border-color: var(--task-primary);
        box-shadow: 0 4px 12px rgba(16, 185, 129, 0.1);
        transform: translateY(-1px);
    }

    .task-item.overdue {
        border-left: 4px solid var(--priority-critical);
        background: linear-gradient(to right, rgba(239, 68, 68, 0.05), white);
    }

    .task-item.high-priority {
        border-left: 4px solid var(--priority-high);
    }

    .task-item.medium-priority {
        border-left: 4px solid var(--priority-medium);
    }

    .task-item.low-priority {
        border-left: 4px solid var(--priority-low);
    }

    .task-checkbox {
        position: absolute;
        top: 1rem;
        left: 1rem;
    }

    .task-content {
        margin-left: 2rem;
    }

    .task-title {
        font-weight: 600;
        color: #1f2937;
        margin-bottom: 0.5rem;
        font-size: 15px;
        cursor: pointer;
    }

    .task-title.completed {
        text-decoration: line-through;
        color: #9ca3af;
    }

    .task-meta {
        display: flex;
        align-items: center;
        gap: 1rem;
        margin-bottom: 0.5rem;
        flex-wrap: wrap;
    }

    .meta-item {
        display: flex;
        align-items: center;
        gap: 4px;
        font-size: 12px;
        color: #6b7280;
    }

    .priority-badge {
        padding: 2px 8px;
        border-radius: 12px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .priority-critical {
        background: rgba(239, 68, 68, 0.1);
        color: var(--priority-critical);
    }

    .priority-high {
        background: rgba(245, 158, 11, 0.1);
        color: var(--priority-high);
    }

    .priority-medium {
        background: rgba(59, 130, 246, 0.1);
        color: var(--priority-medium);
    }

    .priority-low {
        background: rgba(107, 114, 128, 0.1);
        color: var(--priority-low);
    }

    .status-badge {
        padding: 2px 8px;
        border-radius: 12px;
        font-size: 11px;
        font-weight: 600;
    }

    .status-todo {
        background: rgba(156, 163, 175, 0.1);
        color: var(--status-todo);
    }

    .status-progress {
        background: rgba(59, 130, 246, 0.1);
        color: var(--status-progress);
    }

    .status-review {
        background: rgba(139, 92, 246, 0.1);
        color: var(--status-review);
    }

    .status-blocked {
        background: rgba(239, 68, 68, 0.1);
        color: var(--status-blocked);
    }

    .status-completed {
        background: rgba(16, 185, 129, 0.1);
        color: var(--status-completed);
    }

    .task-description {
        font-size: 14px;
        color: #4b5563;
        margin-bottom: 0.75rem;
        line-height: 1.5;
    }

    .task-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-top: 0.75rem;
        border-top: 1px solid #f3f4f6;
    }

    .task-assignees {
        display: flex;
        align-items: center;
        gap: 0.25rem;
    }

    .assignee-avatar {
        width: 24px;
        height: 24px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--task-primary), var(--task-secondary));
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 10px;
        font-weight: 600;
        border: 2px solid white;
        margin-left: -6px;
    }

    .assignee-avatar:first-child {
        margin-left: 0;
    }

    .task-actions {
        display: flex;
        gap: 0.5rem;
    }

    .action-btn {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        border: 1px solid #e5e7eb;
        background: white;
        color: #6b7280;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .action-btn:hover {
        background: #f3f4f6;
        color: #374151;
    }

    /* Kanban View */
    .kanban-board {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 1rem;
        height: 600px;
        width: 100% !important;
        min-width: 1000px;
    }

    .kanban-column {
        background: #f9fafb;
        border-radius: 12px;
        padding: 1rem;
        display: flex;
        flex-direction: column;
        min-width: 200px;
    }

    .column-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1rem;
        padding-bottom: 0.75rem;
        border-bottom: 1px solid #e5e7eb;
    }

    .column-title {
        font-weight: 600;
        color: #374151;
        font-size: 14px;
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .column-count {
        background: white;
        border: 1px solid #e5e7eb;
        width: 24px;
        height: 24px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        font-weight: 600;
        color: #6b7280;
    }

    .column-items {
        flex: 1;
        overflow-y: auto;
        padding: 0.5rem;
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        min-height: 200px;
    }

    .kanban-card {
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        padding: 0.75rem;
        cursor: move;
        transition: all 0.2s ease;
        user-select: none;
        width: 100% !important;
    }

    .kanban-card:hover {
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    }

    .kanban-card.dragging {
        opacity: 0.5;
        transform: rotate(2deg);
    }

    /* Calendar View */
    .calendar-tasks {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 1rem;
        width: 100% !important;
        min-width: 1200px;
    }

    .calendar-day {
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        padding: 1rem;
        min-height: 200px;
    }

    .day-header {
        font-weight: 600;
        color: #374151;
        margin-bottom: 0.75rem;
        padding-bottom: 0.5rem;
        border-bottom: 1px solid #f3f4f6;
    }

    /* Quick Stats */
    .quick-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1rem;
        margin-bottom: 2rem;
        width: 100% !important;
    }

    .stat-card {
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        padding: 1.5rem;
        display: flex;
        align-items: center;
        gap: 1rem;
        transition: all 0.2s ease;
        cursor: pointer;
        width: 100% !important;
    }

    .stat-card:hover {
        border-color: var(--task-primary);
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(16, 185, 129, 0.1);
    }

    .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
        color: white;
    }

    .stat-content {
        flex: 1;
    }

    .stat-value {
        font-size: 1.5rem;
        font-weight: 700;
        color: #1f2937;
        line-height: 1;
    }

    .stat-label {
        font-size: 14px;
        color: #6b7280;
        margin-top: 4px;
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 4rem 2rem;
        color: #6b7280;
        width: 100% !important;
    }

    .empty-state-icon {
        font-size: 3rem;
        color: #d1d5db;
        margin-bottom: 1rem;
    }

    /* Modal Styles - UPDATED TO FIX ISSUE */
    .modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.5);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 1000;
        opacity: 0;
        visibility: hidden;
        transition: all 0.3s ease;
    }

    .modal-overlay.active {
        opacity: 1;
        visibility: visible;
    }

    .task-modal .modal-content {
        max-width: 800px;
        width: 90% !important;
        background: white;
        border-radius: 16px;
        max-height: 90vh;
        overflow-y: auto;
        transform: translateY(20px);
        transition: transform 0.3s ease;
    }

    .modal-overlay.active .modal-content {
        transform: translateY(0);
    }

    .task-tabs {
        display: flex;
        border-bottom: 1px solid #e5e7eb;
        margin-bottom: 1.5rem;
        overflow-x: auto;
    }

    .task-tab {
        padding: 0.75rem 1.5rem;
        border: none;
        background: none;
        font-size: 14px;
        font-weight: 500;
        color: #6b7280;
        cursor: pointer;
        position: relative;
        white-space: nowrap;
    }

    .task-tab.active {
        color: var(--task-primary);
    }

    .task-tab.active::after {
        content: '';
        position: absolute;
        bottom: -1px;
        left: 0;
        right: 0;
        height: 2px;
        background: var(--task-primary);
        border-radius: 2px;
    }

    .task-form-section {
        margin-bottom: 1.5rem;
    }

    .section-title {
        font-size: 16px;
        font-weight: 600;
        color: #1f2937;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .form-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1rem;
        width: 100% !important;
    }

    .form-group.full-width {
        grid-column: 1 / -1;
    }

    .assignee-selector {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-top: 0.5rem;
        width: 100% !important;
    }

    .assignee-option {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 6px 12px;
        background: #f3f4f6;
        border-radius: 20px;
        font-size: 14px;
        cursor: pointer;
        transition: all 0.2s ease;
        white-space: nowrap;
    }

    .assignee-option.selected {
        background: var(--task-primary);
        color: white;
    }

    .assignee-option.selected .option-avatar {
        background: white;
        color: var(--task-primary);
    }

    .option-avatar {
        width: 24px;
        height: 24px;
        border-radius: 50%;
        background: #d1d5db;
        color: #6b7280;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        font-weight: 600;
    }

    .time-tracker {
        display: flex;
        align-items: center;
        gap: 1rem;
        padding: 1rem;
        background: #f9fafb;
        border-radius: 8px;
        margin-top: 1rem;
        width: 100% !important;
    }

    .time-display {
        font-size: 1.5rem;
        font-family: 'Poppins', monospace;
        font-weight: 600;
        color: #1f2937;
        min-width: 100px;
    }

    .time-btn {
        padding: 8px 16px;
        border-radius: 6px;
        border: none;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .time-start {
        background: var(--task-primary);
        color: white;
    }

    .time-stop {
        background: #ef4444;
        color: white;
    }

    .time-log {
        font-size: 12px;
        color: #6b7280;
    }

    /* Responsive */
    @media (max-width: 1024px) {
        .kanban-board {
            grid-template-columns: 1fr;
            height: auto;
            min-width: 100% !important;
        }

        .calendar-tasks {
            grid-template-columns: repeat(2, 1fr);
            min-width: 100% !important;
        }

        .main-content-wrapper {
            margin-left: 220px;
            width: calc(100% - 220px);
        }
    }

    @media (max-width: 768px) {
        .main-content-wrapper {
            margin-left: 0 !important;
            width: 100% !important;
        }

        .tasks-header {
            flex-direction: column;
            gap: 1rem;
            align-items: stretch;
        }

        .view-tabs {
            overflow-x: auto;
            justify-content: flex-start;
        }

        .tasks-filters {
            flex-direction: column;
            align-items: stretch;
        }

        .form-grid {
            grid-template-columns: 1fr;
        }

        .kanban-board {
            grid-template-columns: 1fr;
            min-width: 100% !important;
        }

        .calendar-tasks {
            grid-template-columns: 1fr;
            min-width: 100% !important;
        }

        .quick-stats {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 640px) {
        .time-tracker {
            flex-direction: column;
            align-items: stretch;
        }

        .task-footer {
            flex-direction: column;
            gap: 1rem;
            align-items: flex-start;
        }

        .task-actions {
            width: 100%;
            justify-content: flex-end;
        }

        .tasks-content {
            padding: 1rem;
        }

        .task-item {
            padding: 0.75rem;
        }

        .task-content {
            margin-left: 1.5rem;
        }

        .task-meta {
            gap: 0.5rem;
        }

        .modal-content {
            width: 95% !important;
            margin: 1rem;
        }
    }
</style>

<!-- TASK MODAL - HIDDEN BY DEFAULT -->
<div id="taskModal" class="modal-overlay">
    <div class="modal-content task-modal">
        <div class="modal-header">
            <h3 class="modal-title" id="taskModalTitle">Create New Task</h3>
            <button class="modal-close" onclick="closeTaskModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div class="task-tabs">
                <button class="task-tab active" onclick="switchTaskTab('details')">Details</button>
                <button class="task-tab" onclick="switchTaskTab('assignees')">Assignees</button>
                <button class="task-tab" onclick="switchTaskTab('time')">Time Tracking</button>
                <button class="task-tab" onclick="switchTaskTab('attachments')">Attachments</button>
            </div>

            <form id="taskForm" onsubmit="saveTask(event)">
                <input type="hidden" id="taskId" name="task_id">

                <!-- Details Tab -->
                <div id="detailsTab" class="task-tab-content">
                    <div class="form-grid">
                        <div class="form-group full-width">
                            <label class="form-label" for="taskTitle">Task Title *</label>
                            <input type="text" id="taskTitle" name="title" class="form-control" required
                                placeholder="What needs to be done?">
                        </div>

                        <div class="form-group full-width">
                            <label class="form-label" for="taskDescription">Description</label>
                            <textarea id="taskDescription" name="description" class="form-control" rows="4"
                                placeholder="Add details, instructions, or context..."></textarea>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="taskPriority">Priority</label>
                            <select id="taskPriority" name="priority" class="form-control">
                                <option value="low">Low</option>
                                <option value="medium" selected>Medium</option>
                                <option value="high">High</option>
                                <option value="critical">Critical</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="taskStatus">Status</label>
                            <select id="taskStatus" name="status" class="form-control">
                                <option value="todo">To Do</option>
                                <option value="progress">In Progress</option>
                                <option value="review">Review</option>
                                <option value="blocked">Blocked</option>
                                <option value="completed">Completed</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="startDate">Start Date</label>
                            <input type="date" id="startDate" name="start_date" class="form-control">
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="dueDate">Due Date</label>
                            <input type="date" id="dueDate" name="due_date" class="form-control">
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="estimatedTime">Estimated Time (hours)</label>
                            <input type="number" id="estimatedTime" name="estimated_time" class="form-control" min="0"
                                step="0.5" placeholder="2.5">
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="taskType">Task Type</label>
                            <select id="taskType" name="task_type" class="form-control">
                                <option value="personal">Personal</option>
                                <option value="team">Team</option>
                                <option value="system">System</option>
                                <option value="project">Project</option>
                                <option value="meeting">Meeting Action</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="relatedModule">Related To</label>
                            <select id="relatedModule" name="related_module" class="form-control">
                                <option value="">None</option>
                                <option value="invoice">Invoice</option>
                                <option value="bill">Bill</option>
                                <option value="project">Project</option>
                                <option value="customer">Customer</option>
                                <option value="vendor">Vendor</option>
                                <option value="meeting">Meeting</option>
                            </select>
                        </div>

                        <div class="form-group full-width">
                            <label class="form-label" for="relatedId">Related ID</label>
                            <input type="text" id="relatedId" name="related_id" class="form-control"
                                placeholder="Enter ID of related item">
                        </div>

                        <div class="form-group full-width">
                            <label class="form-label" for="taskTags">Tags</label>
                            <input type="text" id="taskTags" name="tags" class="form-control"
                                placeholder="Add tags separated by commas">
                        </div>
                    </div>
                </div>

                <!-- Assignees Tab -->
                <div id="assigneesTab" class="task-tab-content" style="display: none;">
                    <div class="section-title">
                        <i class="fas fa-users"></i>
                        Assign Task To
                    </div>

                    <div class="assignee-selector" id="assigneeSelector">
                        <!-- Assignees will be loaded here -->
                    </div>

                    <div class="mt-4">
                        <label class="form-label">Quick Groups</label>
                        <div class="flex gap-2 mt-2 flex-wrap">
                            <button type="button" class="btn-secondary" onclick="selectTeamGroup()">
                                My Team
                            </button>
                            <button type="button" class="btn-secondary" onclick="selectDepartmentGroup()">
                                My Department
                            </button>
                            <button type="button" class="btn-secondary" onclick="clearAssignees()">
                                Clear All
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Time Tracking Tab -->
                <div id="timeTab" class="task-tab-content" style="display: none;">
                    <div class="section-title">
                        <i class="fas fa-clock"></i>
                        Time Tracking
                    </div>

                    <div class="time-tracker">
                        <div class="time-display" id="timeDisplay">00:00:00</div>
                        <button type="button" class="time-btn time-start" id="startTimerBtn" onclick="startTimer()">
                            Start Timer
                        </button>
                        <button type="button" class="time-btn time-stop" id="stopTimerBtn" onclick="stopTimer()"
                            disabled>
                            Stop Timer
                        </button>
                    </div>

                    <div class="mt-4">
                        <label class="form-label">Manual Time Entry</label>
                        <div class="form-grid mt-2">
                            <div class="form-group">
                                <input type="number" id="manualHours" class="form-control" min="0" step="0.5"
                                    placeholder="Hours">
                            </div>
                            <div class="form-group">
                                <input type="number" id="manualMinutes" class="form-control" min="0" max="59"
                                    placeholder="Minutes">
                            </div>
                        </div>
                        <button type="button" class="btn-secondary mt-2" onclick="addManualTime()">
                            Add Time
                        </button>
                    </div>

                    <div class="mt-4">
                        <label class="form-label">Time Log</label>
                        <div id="timeLog" class="space-y-2 mt-2">
                            <!-- Time logs will appear here -->
                        </div>
                    </div>
                </div>

                <!-- Attachments Tab -->
                <div id="attachmentsTab" class="task-tab-content" style="display: none;">
                    <div class="section-title">
                        <i class="fas fa-paperclip"></i>
                        Attachments
                    </div>

                    <div class="mb-4">
                        <input type="file" id="fileUpload" multiple class="form-control" onchange="previewFiles()">
                    </div>

                    <div id="filePreview" class="space-y-3">
                        <!-- File previews will appear here -->
                    </div>

                    <div class="mt-4">
                        <label class="form-label">Existing Attachments</label>
                        <div id="existingAttachments" class="space-y-2 mt-2">
                            <!-- Existing attachments will appear here -->
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-6 pt-6 border-t">
                    <button type="button" class="btn-secondary" onclick="closeTaskModal()">Cancel</button>
                    <button type="submit" class="btn-primary">Save Task</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- TASK DETAIL MODAL - HIDDEN BY DEFAULT -->
<div id="taskDetailModal" class="modal-overlay">
    <div class="modal-content task-modal">
        <div class="modal-header">
            <h3 class="modal-title" id="taskDetailTitle"></h3>
            <button class="modal-close" onclick="closeTaskDetailModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div id="taskDetailContent">
                <!-- Task details will be loaded here -->
            </div>
        </div>
    </div>
</div>

<div class="min-h-screen bg-gray-50">
    <?php require_once '../../../includes/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content-wrapper">
        <!-- Top Header -->
        <div
            class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-4 md:px-6 mobile-header">
            <div class="flex items-center gap-4">
                <!-- Breadcrumb -->
                <div class="flex items-center gap-2 text-sm text-gray-600">
                    <a href="../" class="hover:text-blue-600">Collaboration</a>
                    <i class="fas fa-chevron-right text-xs"></i>
                    <span class="font-medium text-gray-800">Tasks & To-Do Lists</span>
                </div>
            </div>

            <div class="flex items-center gap-4">
                <!-- Quick Add Button -->
                <button onclick="openTaskModal()"
                    class="px-4 py-2 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                    <i class="fas fa-plus mr-2"></i>
                    <span class="hidden md:inline">New Task</span>
                </button>

                <!-- Profile Dropdown -->
                <div class="relative">
                    <button onclick="toggleProfileMenu()"
                        class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                        <div class="user-avatar">
                            <div class="avatar-initials">
                                <?php echo strtoupper(substr($current_user['first_name'] ?? $current_user['username'], 0, 2)); ?>
                            </div>
                        </div>
                        <span class="text-sm font-medium hidden md:inline">
                            <?php echo htmlspecialchars($current_user['first_name'] ?? $current_user['username']); ?>
                        </span>
                        <i class="fas fa-chevron-down text-xs text-gray-500"></i>
                    </button>
                    <div id="profileMenu"
                        class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-50">
                        <!-- Profile menu content -->
                        <div class="py-1">
                            <a href="../../../modules/profile/view_profile.php"
                                class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-user mr-3 text-gray-400"></i> My Profile
                            </a>
                            <a href="../../../auth/logout.php"
                                class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-100">
                                <i class="fas fa-sign-out-alt mr-3"></i> Log out
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content Area -->
        <main class="flex-1 overflow-y-auto p-4 md:p-6">
            <!-- Quick Stats -->
            <div class="quick-stats mb-6">
                <div class="stat-card" onclick="filterTasks('view', 'my-tasks')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #3b82f6, #1d4ed8);">
                        <i class="fas fa-tasks"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $task_counts['my_tasks']; ?></div>
                        <div class="stat-label">My Tasks</div>
                    </div>
                </div>

                <div class="stat-card" onclick="filterTasks('status', 'overdue')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #ef4444, #dc2626);">
                        <i class="fas fa-exclamation-circle"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $task_counts['overdue']; ?></div>
                        <div class="stat-label">Overdue</div>
                    </div>
                </div>

                <div class="stat-card" onclick="filterTasks('due', 'today')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                        <i class="fas fa-calendar-day"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $task_counts['today']; ?></div>
                        <div class="stat-label">Due Today</div>
                    </div>
                </div>

                <div class="stat-card" onclick="filterTasks('due', 'week')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #8b5cf6, #7c3aed);">
                        <i class="fas fa-calendar-week"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $task_counts['this_week']; ?></div>
                        <div class="stat-label">This Week</div>
                    </div>
                </div>

                <div class="stat-card" onclick="filterTasks('view', 'team-tasks')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $task_counts['team_tasks']; ?></div>
                        <div class="stat-label">Team Tasks</div>
                    </div>
                </div>

                <div class="stat-card" onclick="filterTasks('status', 'completed')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #6b7280, #4b5563);">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $task_counts['completed']; ?></div>
                        <div class="stat-label">Completed Today</div>
                    </div>
                </div>
            </div>

            <!-- Main Tasks Container -->
            <div class="tasks-container">
                <!-- Tasks Header -->
                <div class="tasks-header">
                    <div class="view-tabs">
                        <button class="view-tab <?php echo $current_view === 'my-tasks' ? 'active' : ''; ?>"
                            onclick="changeView('my-tasks')">
                            <i class="fas fa-user"></i>
                            My Tasks
                            <span class="badge"><?php echo $task_counts['my_tasks']; ?></span>
                        </button>
                        <button class="view-tab <?php echo $current_view === 'team-tasks' ? 'active' : ''; ?>"
                            onclick="changeView('team-tasks')">
                            <i class="fas fa-users"></i>
                            Team Tasks
                            <span class="badge"><?php echo $task_counts['team_tasks']; ?></span>
                        </button>
                        <button class="view-tab <?php echo $current_view === 'kanban' ? 'active' : ''; ?>"
                            onclick="changeView('kanban')">
                            <i class="fas fa-columns"></i>
                            Kanban Board
                        </button>
                        <button class="view-tab <?php echo $current_view === 'calendar' ? 'active' : ''; ?>"
                            onclick="changeView('calendar')">
                            <i class="fas fa-calendar-alt"></i>
                            Calendar View
                        </button>
                        <button class="view-tab <?php echo $current_view === 'created' ? 'active' : ''; ?>"
                            onclick="changeView('created')">
                            <i class="fas fa-plus-circle"></i>
                            Created by Me
                        </button>
                    </div>

                    <div class="tasks-filters">
                        <div class="filter-group">
                            <span class="filter-label">Status:</span>
                            <select class="filter-select" onchange="filterTasks('status', this.value)">
                                <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status
                                </option>
                                <option value="todo" <?php echo $status_filter === 'todo' ? 'selected' : ''; ?>>To Do
                                </option>
                                <option value="progress" <?php echo $status_filter === 'progress' ? 'selected' : ''; ?>>In
                                    Progress</option>
                                <option value="review" <?php echo $status_filter === 'review' ? 'selected' : ''; ?>>Review
                                </option>
                                <option value="blocked" <?php echo $status_filter === 'blocked' ? 'selected' : ''; ?>>
                                    Blocked</option>
                                <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>
                                    Completed</option>
                            </select>
                        </div>

                        <div class="filter-group">
                            <span class="filter-label">Priority:</span>
                            <select class="filter-select" onchange="filterTasks('priority', this.value)">
                                <option value="all" <?php echo $priority_filter === 'all' ? 'selected' : ''; ?>>All
                                    Priority</option>
                                <option value="critical" <?php echo $priority_filter === 'critical' ? 'selected' : ''; ?>>
                                    Critical</option>
                                <option value="high" <?php echo $priority_filter === 'high' ? 'selected' : ''; ?>>High
                                </option>
                                <option value="medium" <?php echo $priority_filter === 'medium' ? 'selected' : ''; ?>>
                                    Medium</option>
                                <option value="low" <?php echo $priority_filter === 'low' ? 'selected' : ''; ?>>Low
                                </option>
                            </select>
                        </div>

                        <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 text-sm font-medium"
                            onclick="exportTasks()">
                            <i class="fas fa-download mr-2"></i>
                            Export
                        </button>
                    </div>
                </div>

                <!-- Tasks Content -->
                <div class="tasks-content">
                    <?php if ($current_view === 'kanban'): ?>
                        <!-- Kanban Board View -->
                        <div class="kanban-board" id="kanbanBoard">
                            <div class="kanban-column">
                                <div class="column-header">
                                    <div class="column-title">
                                        <i class="fas fa-circle text-gray-400"></i>
                                        To Do
                                    </div>
                                    <div class="column-count">
                                        <?php echo count(array_filter($tasks, fn($t) => $t['status'] === 'todo')); ?></div>
                                </div>
                                <div class="column-items" data-status="todo">
                                    <?php foreach ($tasks as $task): ?>
                                        <?php if ($task['status'] === 'todo'): ?>
                                            <div class="kanban-card" data-task-id="<?php echo $task['id']; ?>" draggable="true">
                                                <div class="task-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                                <div class="flex items-center gap-2 mt-2">
                                                    <span class="priority-badge priority-<?php echo $task['priority']; ?>">
                                                        <?php echo ucfirst($task['priority']); ?>
                                                    </span>
                                                    <?php if ($task['due_date'] && strtotime($task['due_date']) < time()): ?>
                                                        <span class="text-xs text-red-600">
                                                            <i class="fas fa-clock"></i> Overdue
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="kanban-column">
                                <div class="column-header">
                                    <div class="column-title">
                                        <i class="fas fa-circle text-blue-500"></i>
                                        In Progress
                                    </div>
                                    <div class="column-count">
                                        <?php echo count(array_filter($tasks, fn($t) => $t['status'] === 'progress')); ?>
                                    </div>
                                </div>
                                <div class="column-items" data-status="progress">
                                    <?php foreach ($tasks as $task): ?>
                                        <?php if ($task['status'] === 'progress'): ?>
                                            <div class="kanban-card" data-task-id="<?php echo $task['id']; ?>" draggable="true">
                                                <div class="task-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                                <div class="flex items-center gap-2 mt-2">
                                                    <span class="priority-badge priority-<?php echo $task['priority']; ?>">
                                                        <?php echo ucfirst($task['priority']); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="kanban-column">
                                <div class="column-header">
                                    <div class="column-title">
                                        <i class="fas fa-circle text-purple-500"></i>
                                        Review
                                    </div>
                                    <div class="column-count">
                                        <?php echo count(array_filter($tasks, fn($t) => $t['status'] === 'review')); ?>
                                    </div>
                                </div>
                                <div class="column-items" data-status="review">
                                    <?php foreach ($tasks as $task): ?>
                                        <?php if ($task['status'] === 'review'): ?>
                                            <div class="kanban-card" data-task-id="<?php echo $task['id']; ?>" draggable="true">
                                                <div class="task-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                                <div class="flex items-center gap-2 mt-2">
                                                    <span class="priority-badge priority-<?php echo $task['priority']; ?>">
                                                        <?php echo ucfirst($task['priority']); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="kanban-column">
                                <div class="column-header">
                                    <div class="column-title">
                                        <i class="fas fa-circle text-red-500"></i>
                                        Blocked
                                    </div>
                                    <div class="column-count">
                                        <?php echo count(array_filter($tasks, fn($t) => $t['status'] === 'blocked')); ?>
                                    </div>
                                </div>
                                <div class="column-items" data-status="blocked">
                                    <?php foreach ($tasks as $task): ?>
                                        <?php if ($task['status'] === 'blocked'): ?>
                                            <div class="kanban-card" data-task-id="<?php echo $task['id']; ?>" draggable="true">
                                                <div class="task-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                                <div class="flex items-center gap-2 mt-2">
                                                    <span class="priority-badge priority-<?php echo $task['priority']; ?>">
                                                        <?php echo ucfirst($task['priority']); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="kanban-column">
                                <div class="column-header">
                                    <div class="column-title">
                                        <i class="fas fa-circle text-green-500"></i>
                                        Completed
                                    </div>
                                    <div class="column-count">
                                        <?php echo count(array_filter($tasks, fn($t) => $t['status'] === 'completed')); ?>
                                    </div>
                                </div>
                                <div class="column-items" data-status="completed">
                                    <?php foreach ($tasks as $task): ?>
                                        <?php if ($task['status'] === 'completed'): ?>
                                            <div class="kanban-card" data-task-id="<?php echo $task['id']; ?>" draggable="true">
                                                <div class="task-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                                <div class="flex items-center gap-2 mt-2">
                                                    <span class="text-xs text-green-600">
                                                        <i class="fas fa-check"></i> Completed
                                                    </span>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                    <?php elseif ($current_view === 'calendar'): ?>
                        <!-- Calendar View -->
                        <div class="calendar-tasks">
                            <?php
                            $today = date('Y-m-d');
                            for ($i = 0; $i < 7; $i++):
                                $date = date('Y-m-d', strtotime("+$i days"));
                                $day_tasks = array_filter($tasks, function ($task) use ($date) {
                                    return $task['due_date'] && substr($task['due_date'], 0, 10) === $date;
                                });
                                ?>
                                <div class="calendar-day <?php echo $date === $today ? 'today' : ''; ?>">
                                    <div class="day-header">
                                        <?php echo date('D, M j', strtotime($date)); ?>
                                        <?php if ($date === $today): ?>
                                            <span class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded ml-2">Today</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="space-y-2">
                                        <?php foreach ($day_tasks as $task): ?>
                                            <div class="kanban-card" onclick="viewTask(<?php echo $task['id']; ?>)">
                                                <div class="task-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                                <div class="flex items-center gap-2 mt-1">
                                                    <span class="priority-badge priority-<?php echo $task['priority']; ?>">
                                                        <?php echo ucfirst($task['priority']); ?>
                                                    </span>
                                                    <span class="status-badge status-<?php echo $task['status']; ?>">
                                                        <?php echo ucfirst($task['status']); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endfor; ?>
                        </div>

                    <?php else: ?>
                        <!-- List View -->
                        <div class="task-list">
                            <?php if (empty($tasks)): ?>
                                <div class="empty-state">
                                    <div class="empty-state-icon">
                                        <i class="fas fa-tasks"></i>
                                    </div>
                                    <h3 class="text-lg font-medium text-gray-700 mb-2">No tasks found</h3>
                                    <p class="text-gray-500 mb-4">
                                        <?php if ($status_filter !== 'all' || $priority_filter !== 'all'): ?>
                                            Try changing your filters or create a new task.
                                        <?php else: ?>
                                            You're all caught up! Create a new task to get started.
                                        <?php endif; ?>
                                    </p>
                                    <button onclick="openTaskModal()"
                                        class="px-4 py-2 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-lg hover:opacity-90">
                                        <i class="fas fa-plus mr-2"></i>
                                        Create New Task
                                    </button>
                                </div>
                            <?php else: ?>
                                <?php foreach ($tasks as $task):
                                    $is_overdue = $task['due_date'] && strtotime($task['due_date']) < time() && $task['status'] !== 'completed';
                                    $is_completed = $task['status'] === 'completed';
                                    ?>
                                    <div
                                        class="task-item <?php echo $is_overdue ? 'overdue' : ''; ?> <?php echo $task['priority'] . '-priority'; ?>">
                                        <div class="task-checkbox">
                                            <input type="checkbox"
                                                class="h-5 w-5 rounded border-gray-300 text-green-600 focus:ring-green-500" <?php echo $is_completed ? 'checked' : ''; ?>
                                                onchange="toggleTaskComplete(<?php echo $task['id']; ?>, this.checked)">
                                        </div>

                                        <div class="task-content">
                                            <div class="task-title <?php echo $is_completed ? 'completed' : ''; ?>"
                                                onclick="viewTask(<?php echo $task['id']; ?>)">
                                                <?php echo htmlspecialchars($task['title']); ?>
                                            </div>

                                            <div class="task-meta">
                                                <span class="priority-badge priority-<?php echo $task['priority']; ?>">
                                                    <?php echo ucfirst($task['priority']); ?>
                                                </span>

                                                <span class="status-badge status-<?php echo $task['status']; ?>">
                                                    <?php echo ucfirst($task['status']); ?>
                                                </span>

                                                <?php if ($task['due_date']): ?>
                                                    <span class="meta-item">
                                                        <i class="fas fa-calendar"></i>
                                                        <?php echo date('M j, Y', strtotime($task['due_date'])); ?>
                                                        <?php if ($is_overdue && !$is_completed): ?>
                                                            <span class="text-red-600 ml-1">
                                                                <i class="fas fa-exclamation-circle"></i> Overdue
                                                            </span>
                                                        <?php endif; ?>
                                                    </span>
                                                <?php endif; ?>

                                                <?php if ($task['estimated_time']): ?>
                                                    <span class="meta-item">
                                                        <i class="fas fa-clock"></i>
                                                        <?php echo $task['estimated_time']; ?>h
                                                    </span>
                                                <?php endif; ?>

                                                <?php if ($task['total_time']): ?>
                                                    <span class="meta-item">
                                                        <i class="fas fa-hourglass-half"></i>
                                                        <?php echo $task['total_time']; ?>h spent
                                                    </span>
                                                <?php endif; ?>

                                                <?php if ($task['comment_count'] > 0): ?>
                                                    <span class="meta-item">
                                                        <i class="fas fa-comment"></i>
                                                        <?php echo $task['comment_count']; ?>
                                                    </span>
                                                <?php endif; ?>

                                                <?php if ($task['attachment_count'] > 0): ?>
                                                    <span class="meta-item">
                                                        <i class="fas fa-paperclip"></i>
                                                        <?php echo $task['attachment_count']; ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>

                                            <?php if (!empty($task['description'])): ?>
                                                <div class="task-description">
                                                    <?php echo nl2br(htmlspecialchars(substr($task['description'], 0, 200))); ?>
                                                    <?php if (strlen($task['description']) > 200): ?>...<?php endif; ?>
                                                </div>
                                            <?php endif; ?>

                                            <div class="task-footer">
                                                <div class="task-assignees">
                                                    <?php if ($task['assignee_count'] > 0): ?>
                                                        <?php
                                                        $assignee_ids = explode(',', $task['assignee_ids']);
                                                        $display_count = min(3, count($assignee_ids));
                                                        for ($i = 0; $i < $display_count; $i++): ?>
                                                            <div class="assignee-avatar" title="Assignee">
                                                                <?php echo strtoupper(substr($task['assignee_name'] ?? 'U', 0, 1)); ?>
                                                            </div>
                                                        <?php endfor; ?>
                                                        <?php if (count($assignee_ids) > 3): ?>
                                                            <span class="text-xs text-gray-500 ml-2">
                                                                +<?php echo count($assignee_ids) - 3; ?> more
                                                            </span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="text-xs text-gray-500">Unassigned</span>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="task-actions">
                                                    <button class="action-btn" title="Start Timer"
                                                        onclick="startTaskTimer(<?php echo $task['id']; ?>)">
                                                        <i class="fas fa-play"></i>
                                                    </button>
                                                    <button class="action-btn" title="Add Comment"
                                                        onclick="addComment(<?php echo $task['id']; ?>)">
                                                        <i class="fas fa-comment"></i>
                                                    </button>
                                                    <button class="action-btn" title="Edit"
                                                        onclick="editTask(<?php echo $task['id']; ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button class="action-btn" title="Delete"
                                                        onclick="deleteTask(<?php echo $task['id']; ?>)">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
    // Global variables
    let currentView = '<?php echo $current_view; ?>';
    let selectedAssignees = [];
    let activeTimer = null;
    let timerStartTime = null;
    let currentTaskId = null;
    
    // View navigation
    function changeView(view) {
        const params = new URLSearchParams(window.location.search);
        params.set('view', view);
        window.location.href = `?${params.toString()}`;
    }
    
    function filterTasks(type, value) {
        const params = new URLSearchParams(window.location.search);
        
        if (type === 'status') {
            params.set('status', value);
        } else if (type === 'priority') {
            params.set('priority', value);
        } else if (type === 'view') {
            params.set('view', value);
        } else if (type === 'due') {
            params.set('view', 'my-tasks');
            if (value === 'today') {
                // Filter for today's tasks
                // This would need backend implementation
            }
        }
        
        window.location.href = `?${params.toString()}`;
    }
    
    // Task modal functions
    function openTaskModal(taskId = null) {
        const modal = document.getElementById('taskModal');
        const title = document.getElementById('taskModalTitle');
        
        if (taskId) {
            title.textContent = 'Edit Task';
            loadTaskData(taskId);
        } else {
            title.textContent = 'Create New Task';
            resetTaskForm();
        }
        
        modal.classList.add('active');
        loadAssignees();
        switchTaskTab('details');
    }
    
    function closeTaskModal() {
        const modal = document.getElementById('taskModal');
        modal.classList.remove('active');
        stopTimer();
    }
    
    function closeTaskDetailModal() {
        const modal = document.getElementById('taskDetailModal');
        modal.classList.remove('active');
    }
    
    function switchTaskTab(tabName) {
        // Hide all tabs
        document.querySelectorAll('.task-tab-content').forEach(tab => {
            tab.style.display = 'none';
        });
        
        // Remove active class from all tabs
        document.querySelectorAll('.task-tab').forEach(tabBtn => {
            tabBtn.classList.remove('active');
        });
        
        // Show selected tab
        document.getElementById(`${tabName}Tab`).style.display = 'block';
        
        // Add active class to clicked tab
        event.target.classList.add('active');
        
        // Special handling for each tab
        if (tabName === 'time') {
            loadTimeLogs();
        } else if (tabName === 'attachments') {
            loadAttachments();
        }
    }
    
    async function loadAssignees() {
        try {
            const response = await fetch('search_users.php?q=');
            const users = await response.json();
            
            const selector = document.getElementById('assigneeSelector');
            selector.innerHTML = '';
            
            users.forEach(user => {
                const option = document.createElement('div');
                option.className = `assignee-option ${selectedAssignees.includes(user.id) ? 'selected' : ''}`;
                option.onclick = () => toggleAssignee(user.id);
                
                option.innerHTML = `
                    <div class="option-avatar">${user.avatar}</div>
                    <span>${user.name}</span>
                `;
                
                selector.appendChild(option);
            });
            
        } catch (error) {
            console.error('Error loading assignees:', error);
        }
    }
    
    function toggleAssignee(userId) {
        const index = selectedAssignees.indexOf(userId);
        if (index > -1) {
            selectedAssignees.splice(index, 1);
        } else {
            selectedAssignees.push(userId);
        }
        loadAssignees();
    }
    
    function selectTeamGroup() {
        // In real system, this would fetch team members
        selectedAssignees = [2, 3, 4]; // Mock team member IDs
        loadAssignees();
    }
    
    function selectDepartmentGroup() {
        // In real system, this would fetch department members
        selectedAssignees = [2, 3, 4, 5]; // Mock department member IDs
        loadAssignees();
    }
    
    function clearAssignees() {
        selectedAssignees = [];
        loadAssignees();
    }
    
    // Time tracking
    function startTimer() {
        if (activeTimer) return;
        
        timerStartTime = Date.now();
        activeTimer = setInterval(updateTimerDisplay, 1000);
        
        document.getElementById('startTimerBtn').disabled = true;
        document.getElementById('stopTimerBtn').disabled = false;
    }
    
    function stopTimer() {
        if (!activeTimer) return;
        
        clearInterval(activeTimer);
        activeTimer = null;
        
        const elapsedSeconds = Math.floor((Date.now() - timerStartTime) / 1000);
        saveTimeEntry(elapsedSeconds);
        
        document.getElementById('startTimerBtn').disabled = false;
        document.getElementById('stopTimerBtn').disabled = true;
        document.getElementById('timeDisplay').textContent = '00:00:00';
    }
    
    function updateTimerDisplay() {
        const elapsedSeconds = Math.floor((Date.now() - timerStartTime) / 1000);
        const hours = Math.floor(elapsedSeconds / 3600);
        const minutes = Math.floor((elapsedSeconds % 3600) / 60);
        const seconds = elapsedSeconds % 60;
        
        document.getElementById('timeDisplay').textContent = 
            `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
    }
    
    function addManualTime() {
        const hours = parseFloat(document.getElementById('manualHours').value) || 0;
        const minutes = parseFloat(document.getElementById('manualMinutes').value) || 0;
        const totalSeconds = (hours * 3600) + (minutes * 60);
        
        saveTimeEntry(totalSeconds);
        
        document.getElementById('manualHours').value = '';
        document.getElementById('manualMinutes').value = '';
    }
    
    async function saveTimeEntry(seconds) {
        const taskId = document.getElementById('taskId').value;
        if (!taskId) {
            alert('Please save the task first');
            return;
        }
        
        try {
            const response = await fetch('log_time.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    task_id: taskId,
                    time_spent: seconds,
                    description: 'Time tracked'
                })
            });
            
            const result = await response.json();
            if (result.success) {
                loadTimeLogs();
            } else {
                alert('Error saving time entry: ' + result.message);
            }
        } catch (error) {
            console.error('Error saving time entry:', error);
            alert('Error saving time entry');
        }
    }
    
    async function loadTimeLogs() {
        const taskId = document.getElementById('taskId').value;
        if (!taskId) return;
        
        try {
            const response = await fetch(`get_time_logs.php?task_id=${taskId}`);
            const logs = await response.json();
            
            const logContainer = document.getElementById('timeLog');
            logContainer.innerHTML = '';
            
            let totalTime = 0;
            logs.forEach(log => {
                totalTime += log.time_spent;
                const hours = Math.floor(log.time_spent / 3600);
                const minutes = Math.floor((log.time_spent % 3600) / 60);
                
                const logDiv = document.createElement('div');
                logDiv.className = 'time-log';
                logDiv.innerHTML = `
                    <div class="flex justify-between">
                        <span>${new Date(log.logged_at).toLocaleDateString()}</span>
                        <span class="font-medium">${hours}h ${minutes}m</span>
                    </div>
                    ${log.description ? `<div class="text-gray-600 text-xs mt-1">${log.description}</div>` : ''}
                `;
                logContainer.appendChild(logDiv);
            });
            
            // Add total
            if (logs.length > 0) {
                const totalHours = Math.floor(totalTime / 3600);
                const totalMinutes = Math.floor((totalTime % 3600) / 60);
                
                const totalDiv = document.createElement('div');
                totalDiv.className = 'time-log border-t pt-2 mt-2';
                totalDiv.innerHTML = `
                    <div class="flex justify-between font-medium">
                        <span>Total Time:</span>
                        <span>${totalHours}h ${totalMinutes}m</span>
                    </div>
                `;
                logContainer.appendChild(totalDiv);
            }
            
        } catch (error) {
            console.error('Error loading time logs:', error);
        }
    }
    
    // File handling
    function previewFiles() {
        const files = document.getElementById('fileUpload').files;
        const preview = document.getElementById('filePreview');
        preview.innerHTML = '';
        
        Array.from(files).forEach(file => {
            const fileDiv = document.createElement('div');
            fileDiv.className = 'flex items-center gap-3 p-3 bg-gray-50 rounded-lg';
            
            let icon = 'fa-file';
            if (file.type.startsWith('image/')) icon = 'fa-file-image';
            else if (file.type === 'application/pdf') icon = 'fa-file-pdf';
            else if (file.type.includes('word') || file.type.includes('document')) icon = 'fa-file-word';
            else if (file.type.includes('excel') || file.type.includes('spreadsheet')) icon = 'fa-file-excel';
            
            fileDiv.innerHTML = `
                <i class="fas ${icon} text-gray-400"></i>
                <div class="flex-1">
                    <div class="font-medium text-sm">${file.name}</div>
                    <div class="text-xs text-gray-500">${(file.size / 1024).toFixed(1)} KB</div>
                </div>
                <button type="button" class="text-red-600 hover:text-red-800" onclick="removeFile('${file.name}')">
                    <i class="fas fa-times"></i>
                </button>
            `;
            
            preview.appendChild(fileDiv);
        });
    }
    
    function removeFile(fileName) {
        // This would need more complex handling for actual file uploads
        alert('File removal would be implemented with actual file upload');
    }
    
    async function loadAttachments() {
        const taskId = document.getElementById('taskId').value;
        if (!taskId) return;
        
        try {
            const response = await fetch(`get_attachments.php?task_id=${taskId}`);
            const attachments = await response.json();
            
            const container = document.getElementById('existingAttachments');
            container.innerHTML = '';
            
            if (attachments.length === 0) {
                container.innerHTML = '<p class="text-gray-500 text-sm">No attachments yet</p>';
                return;
            }
            
            attachments.forEach(attachment => {
                const div = document.createElement('div');
                div.className = 'flex items-center gap-3 p-2 hover:bg-gray-50 rounded';
                
                let icon = 'fa-file';
                if (attachment.file_type === 'image') icon = 'fa-file-image';
                else if (attachment.file_type === 'pdf') icon = 'fa-file-pdf';
                else if (attachment.file_type === 'document') icon = 'fa-file-word';
                
                div.innerHTML = `
                    <i class="fas ${icon} text-gray-400"></i>
                    <div class="flex-1">
                        <div class="font-medium text-sm">${attachment.file_name}</div>
                        <div class="text-xs text-gray-500">
                            ${(attachment.file_size / 1024).toFixed(1)} KB • 
                            ${new Date(attachment.uploaded_at).toLocaleDateString()}
                        </div>
                    </div>
                    <a href="${attachment.file_path}" target="_blank" class="text-blue-600 hover:text-blue-800">
                        <i class="fas fa-download"></i>
                    </a>
                `;
                
                container.appendChild(div);
            });
            
        } catch (error) {
            console.error('Error loading attachments:', error);
        }
    }
    
    // Task CRUD operations
    async function saveTask(event) {
        event.preventDefault();
        
        const formData = new FormData(event.target);
        const data = Object.fromEntries(formData.entries());
        
        // Add assignees
        data.assignees = selectedAssignees;
        
        try {
            const response = await fetch('save_task.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(data)
            });
            
            const result = await response.json();
            if (result.success) {
                alert('Task saved successfully!');
                closeTaskModal();
                location.reload();
            } else {
                alert('Error saving task: ' + result.message);
            }
        } catch (error) {
            console.error('Error saving task:', error);
            alert('Error saving task');
        }
    }
    
    async function loadTaskData(taskId) {
        try {
            const response = await fetch(`get_task.php?id=${taskId}`);
            const task = await response.json();
            
            if (task) {
                document.getElementById('taskId').value = task.id;
                document.getElementById('taskTitle').value = task.title;
                document.getElementById('taskDescription').value = task.description;
                document.getElementById('taskPriority').value = task.priority;
                document.getElementById('taskStatus').value = task.status;
                document.getElementById('startDate').value = task.start_date;
                document.getElementById('dueDate').value = task.due_date;
                document.getElementById('estimatedTime').value = task.estimated_time;
                document.getElementById('taskType').value = task.task_type;
                document.getElementById('relatedModule').value = task.related_module;
                document.getElementById('relatedId').value = task.related_id;
                document.getElementById('taskTags').value = task.tags;
                
                selectedAssignees = task.assignees || [];
                loadAssignees();
            }
        } catch (error) {
            console.error('Error loading task:', error);
        }
    }
    
    function resetTaskForm() {
        document.getElementById('taskForm').reset();
        document.getElementById('taskId').value = '';
        selectedAssignees = [];
        
        // Set default dates
        const today = new Date().toISOString().split('T')[0];
        const nextWeek = new Date(Date.now() + 7 * 24 * 60 * 60 * 1000).toISOString().split('T')[0];
        
        document.getElementById('startDate').value = today;
        document.getElementById('dueDate').value = nextWeek;
    }
    
    async function viewTask(taskId) {
        try {
            const response = await fetch(`get_task.php?id=${taskId}&details=1`);
            const task = await response.json();
            
            document.getElementById('taskDetailTitle').textContent = task.title;
            
            const details = document.getElementById('taskDetailContent');
            details.innerHTML = `
                <div class="space-y-4">
                    <div>
                        <div class="text-sm text-gray-500 mb-1">Description</div>
                        <div class="text-gray-800">${task.description || 'No description'}</div>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <div class="text-sm text-gray-500 mb-1">Status</div>
                            <span class="status-badge status-${task.status}">
                                ${task.status.charAt(0).toUpperCase() + task.status.slice(1)}
                            </span>
                        </div>
                        
                        <div>
                            <div class="text-sm text-gray-500 mb-1">Priority</div>
                            <span class="priority-badge priority-${task.priority}">
                                ${task.priority.charAt(0).toUpperCase() + task.priority.slice(1)}
                            </span>
                        </div>
                        
                        <div>
                            <div class="text-sm text-gray-500 mb-1">Created</div>
                            <div class="text-gray-800">
                                ${new Date(task.created_at).toLocaleDateString()} by ${task.creator_name}
                            </div>
                        </div>
                        
                        <div>
                            <div class="text-sm text-gray-500 mb-1">Due Date</div>
                            <div class="text-gray-800">
                                ${task.due_date ? new Date(task.due_date).toLocaleDateString() : 'No due date'}
                                ${task.due_date && new Date(task.due_date) < new Date() ? 
                                  '<span class="text-red-600 ml-2">(Overdue)</span>' : ''}
                            </div>
                        </div>
                    </div>
                    
                    <div>
                        <div class="text-sm text-gray-500 mb-1">Assignees</div>
                        <div class="flex flex-wrap gap-2 mt-2">
                            ${task.assignees.map(assignee => `
                                <div class="flex items-center gap-2 px-3 py-1 bg-gray-100 rounded-full">
                                    <div class="w-6 h-6 bg-gradient-to-r from-green-500 to-blue-500 rounded-full 
                                                flex items-center justify-center text-white text-xs font-bold">
                                        ${assignee.avatar}
                                    </div>
                                    <span class="text-sm">${assignee.name}</span>
                                </div>
                            `).join('')}
                        </div>
                    </div>
                    
                    ${task.time_spent ? `
                    <div>
                        <div class="text-sm text-gray-500 mb-1">Time Spent</div>
                        <div class="text-gray-800">
                            ${Math.floor(task.time_spent / 3600)}h ${Math.floor((task.time_spent % 3600) / 60)}m
                            ${task.estimated_time ? `of ${task.estimated_time}h estimated` : ''}
                        </div>
                    </div>
                    ` : ''}
                    
                    <div class="pt-4 border-t">
                        <div class="flex gap-3">
                            <button class="btn-primary flex-1" onclick="editTask(${taskId})">
                                <i class="fas fa-edit mr-2"></i> Edit Task
                            </button>
                            <button class="btn-secondary" onclick="closeTaskDetailModal()">
                                Close
                            </button>
                        </div>
                    </div>
                </div>
            `;
            
            const modal = document.getElementById('taskDetailModal');
            modal.classList.add('active');
            
        } catch (error) {
            console.error('Error loading task details:', error);
            alert('Error loading task details');
        }
    }
    
    function editTask(taskId) {
        closeTaskDetailModal();
        openTaskModal(taskId);
    }
    
    async function toggleTaskComplete(taskId, completed) {
        try {
            const response = await fetch('update_task.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    task_id: taskId,
                    status: completed ? 'completed' : 'todo'
                })
            });
            
            const result = await response.json();
            if (result.success) {
                location.reload();
            }
        } catch (error) {
            console.error('Error updating task:', error);
            alert('Error updating task');
        }
    }
    
    async function deleteTask(taskId) {
        if (!confirm('Are you sure you want to delete this task?')) return;
        
        try {
            const response = await fetch(`delete_task.php?id=${taskId}`, {
                method: 'DELETE'
            });
            
            const result = await response.json();
            if (result.success) {
                location.reload();
            } else {
                alert('Error deleting task: ' + result.message);
            }
        } catch (error) {
            console.error('Error deleting task:', error);
            alert('Error deleting task');
        }
    }
    
    function startTaskTimer(taskId) {
        currentTaskId = taskId;
        openTaskModal(taskId);
        switchTaskTab('time');
        startTimer();
    }
    
    function exportTasks() {
        // Generate CSV export
        const tasks = <?php echo json_encode($tasks); ?>;
        const csvRows = [];
        
        // Headers
        csvRows.push(['Title', 'Description', 'Status', 'Priority', 'Due Date', 'Assignee', 'Created']);
        
        // Data
        tasks.forEach(task => {
            csvRows.push([
                task.title,
                task.description || '',
                task.status,
                task.priority,
                task.due_date || '',
                task.assignee_name || 'Unassigned',
                task.created_at
            ]);
        });
        
        // Create CSV string
        const csvString = csvRows.map(row => 
            row.map(field => `"${field.replace(/"/g, '""')}"`).join(',')
        ).join('\n');
        
        // Download
        const blob = new Blob([csvString], { type: 'text/csv' });
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `tasks-${new Date().toISOString().split('T')[0]}.csv`;
        a.click();
    }
    
    // Kanban drag and drop
    document.addEventListener('DOMContentLoaded', function() {
        const kanbanBoard = document.getElementById('kanbanBoard');
        if (kanbanBoard) {
            initKanbanDragDrop();
        }
        
        // Initialize modal state
        const modals = document.querySelectorAll('.modal-overlay');
        modals.forEach(modal => {
            modal.style.display = 'none';
        });
    });
    
    function initKanbanDragDrop() {
        const cards = document.querySelectorAll('.kanban-card');
        const columns = document.querySelectorAll('.column-items');
        
        cards.forEach(card => {
            card.addEventListener('dragstart', dragStart);
            card.addEventListener('dragend', dragEnd);
        });
        
        columns.forEach(column => {
            column.addEventListener('dragover', dragOver);
            column.addEventListener('dragenter', dragEnter);
            column.addEventListener('dragleave', dragLeave);
            column.addEventListener('drop', dragDrop);
        });
    }
    
    function dragStart(e) {
        e.dataTransfer.setData('text/plain', e.target.dataset.taskId);
        e.target.classList.add('dragging');
    }
    
    function dragEnd(e) {
        e.target.classList.remove('dragging');
    }
    
    function dragOver(e) {
        e.preventDefault();
    }
    
    function dragEnter(e) {
        e.preventDefault();
        e.target.closest('.column-items').classList.add('drag-over');
    }
    
    function dragLeave(e) {
        e.target.closest('.column-items').classList.remove('drag-over');
    }
    
    async function dragDrop(e) {
        e.preventDefault();
        const column = e.target.closest('.column-items');
        column.classList.remove('drag-over');
        
        const taskId = e.dataTransfer.getData('text/plain');
        const newStatus = column.dataset.status;
        
        try {
            const response = await fetch('update_task.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    task_id: taskId,
                    status: newStatus
                })
            });
            
            const result = await response.json();
            if (result.success) {
                location.reload();
            }
        } catch (error) {
            console.error('Error updating task status:', error);
            alert('Error updating task status');
        }
    }
    
    // Layout adjustment
    function adjustTasksLayout() {
        const tasksContainer = document.querySelector('.tasks-container');
        const tasksContent = document.querySelector('.tasks-content');
        
        if (tasksContainer && tasksContent) {
            // Get available width
            const containerWidth = tasksContainer.clientWidth;
            
            // Adjust kanban and calendar views
            if (currentView === 'kanban') {
                const kanbanBoard = document.getElementById('kanbanBoard');
                if (kanbanBoard) {
                    kanbanBoard.style.minWidth = Math.max(1000, containerWidth - 32) + 'px';
                }
            } else if (currentView === 'calendar') {
                const calendarTasks = document.querySelector('.calendar-tasks');
                if (calendarTasks) {
                    calendarTasks.style.minWidth = Math.max(1200, containerWidth - 32) + 'px';
                }
            }
        }
    }
    
    // Initialize layout
    window.addEventListener('load', () => {
        adjustTasksLayout();
    });
    
    window.addEventListener('resize', adjustTasksLayout);
    
    // Profile menu
    function toggleProfileMenu() {
        const menu = document.getElementById('profileMenu');
        menu.classList.toggle('hidden');
    }
    
    // Close modals on ESC key
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeTaskModal();
            closeTaskDetailModal();
        }
    });
    
    // Close profile menu when clicking outside
    document.addEventListener('click', (e) => {
        const profileMenu = document.getElementById('profileMenu');
        const profileButton = document.querySelector('[onclick="toggleProfileMenu()"]');
        
        if (profileMenu && profileButton) {
            if (!profileMenu.contains(e.target) && !profileButton.contains(e.target)) {
                profileMenu.classList.add('hidden');
            }
        }
    });
</script>

<?php require_once '../../../includes/footer.php'; ?>