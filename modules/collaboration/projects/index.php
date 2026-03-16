<?php
// modules/collaboration/projects/index.php
// Projects & Workspaces - The Organizational Operating System

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../auth/login.php');
    exit;
}

// Set page variables
$page_title = "Projects & Workspaces - Mwambo Accounts";
$page_section = "collaboration";

require_once '../../../includes/db_connect.php';
$user_id = $_SESSION['user_id'];

// Get user info
function getUserDisplayInfo($user_id, $conn)
{
    $stmt = $conn->prepare("SELECT first_name, last_name, username, profile_picture, department_id FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc();
}

$current_user = getUserDisplayInfo($user_id, $conn);
$current_view = isset($_GET['view']) ? $_GET['view'] : 'my-projects';
$project_type = isset($_GET['type']) ? $_GET['type'] : 'all';
$project_status = isset($_GET['status']) ? $_GET['status'] : 'active';
$workspace_id = isset($_GET['workspace_id']) ? $_GET['workspace_id'] : null;

// Fetch projects based on view
$projects = [];
$workspaces = [];
$project_counts = [
    'my_projects' => 0,
    'active' => 0,
    'planned' => 0,
    'on_hold' => 0,
    'completed' => 0,
    'overdue' => 0,
    'team_projects' => 0
];

try {
    // Fetch workspaces (department-based or custom)
    $workspace_query = "
        SELECT w.*, d.name as department_name,
               COUNT(DISTINCT p.id) as project_count,
               COUNT(DISTINCT wm.user_id) as member_count
        FROM workspaces w
        LEFT JOIN departments d ON w.department_id = d.id
        LEFT JOIN workspace_members wm ON w.id = wm.workspace_id
        LEFT JOIN projects p ON w.id = p.workspace_id AND p.status != 'completed'
        WHERE w.status = 'active'
        AND (w.department_id = ? OR EXISTS (
            SELECT 1 FROM workspace_members wm2 
            WHERE wm2.workspace_id = w.id AND wm2.user_id = ?
        ))
        GROUP BY w.id
        ORDER BY w.created_at DESC
    ";
    
    $ws_stmt = $conn->prepare($workspace_query);
    $ws_stmt->bind_param("ii", $current_user['department_id'], $user_id);
    $ws_stmt->execute();
    $ws_result = $ws_stmt->get_result();
    
    while ($ws = $ws_result->fetch_assoc()) {
        $workspaces[] = $ws;
    }

    // Base project query
    $base_query = "
        SELECT p.*,
               w.name as workspace_name,
               w.color as workspace_color,
               u1.username as owner_name,
               u1.first_name as owner_first,
               u1.last_name as owner_last,
               u1.profile_picture as owner_avatar,
               COUNT(DISTINCT pm.user_id) as member_count,
               COUNT(DISTINCT t.id) as task_count,
               COUNT(DISTINCT CASE WHEN t.status = 'completed' THEN t.id END) as completed_tasks,
               COUNT(DISTINCT f.id) as file_count,
               COUNT(DISTINCT m.id) as milestone_count,
               COUNT(DISTINCT CASE WHEN m.status = 'achieved' THEN m.id END) as completed_milestones,
               COALESCE(SUM(tl.time_spent), 0) as total_time_spent,
               MAX(a.created_at) as last_activity
        FROM projects p
        LEFT JOIN workspaces w ON p.workspace_id = w.id
        LEFT JOIN users u1 ON p.owner_id = u1.id
        LEFT JOIN project_members pm ON p.id = pm.project_id
        LEFT JOIN tasks t ON p.id = t.project_id
        LEFT JOIN project_files f ON p.id = f.project_id
        LEFT JOIN project_milestones m ON p.id = m.project_id
        LEFT JOIN task_time_logs tl ON t.id = tl.task_id
        LEFT JOIN project_activities a ON p.id = a.project_id
    ";

    // Apply filters based on view
    $where_clauses = [];
    $params = [];
    $types = "";

    if ($current_view === 'my-projects') {
        $where_clauses[] = "pm.user_id = ?";
        $params[] = $user_id;
        $types .= "i";
    } elseif ($current_view === 'owned') {
        $where_clauses[] = "p.owner_id = ?";
        $params[] = $user_id;
        $types .= "i";
    } elseif ($current_view === 'team-projects') {
        // Get projects from user's department
        $dept_stmt = $conn->prepare("SELECT department_id FROM user_departments WHERE user_id = ?");
        $dept_stmt->bind_param("i", $user_id);
        $dept_stmt->execute();
        $dept_result = $dept_stmt->get_result();
        $department = $dept_result->fetch_assoc();

        if ($department) {
            $where_clauses[] = "w.department_id = ?";
            $params[] = $department['department_id'];
            $types .= "i";
        }
    }

    // Workspace filter
    if ($workspace_id) {
        $where_clauses[] = "p.workspace_id = ?";
        $params[] = $workspace_id;
        $types .= "i";
    }

    // Project type filter
    if ($project_type !== 'all') {
        $where_clauses[] = "p.project_type = ?";
        $params[] = $project_type;
        $types .= "s";
    }

    // Status filter
    if ($project_status !== 'all') {
        $where_clauses[] = "p.status = ?";
        $params[] = $project_status;
        $types .= "s";
    }

    // Build query
    $query = $base_query;
    if (!empty($where_clauses)) {
        $query .= " WHERE " . implode(" AND ", $where_clauses);
    }
    $query .= " GROUP BY p.id 
               ORDER BY 
                CASE p.priority 
                    WHEN 'critical' THEN 1
                    WHEN 'high' THEN 2
                    WHEN 'medium' THEN 3
                    WHEN 'low' THEN 4
                    ELSE 5
                END,
                CASE 
                    WHEN p.end_date IS NULL THEN 1
                    WHEN p.end_date < CURDATE() AND p.status != 'completed' THEN 2
                    WHEN DATEDIFF(p.end_date, CURDATE()) <= 7 THEN 3
                    ELSE 4
                END,
                p.created_at DESC";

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
        // Calculate progress
        $row['progress'] = 0;
        if ($row['task_count'] > 0) {
            $row['progress'] = round(($row['completed_tasks'] / $row['task_count']) * 100);
        }
        
        // Check if overdue
        $row['is_overdue'] = ($row['end_date'] && strtotime($row['end_date']) < time() && 
                             !in_array($row['status'], ['completed', 'cancelled']));
        
        $projects[] = $row;
    }

    // Get project counts for dashboard
    $count_queries = [
        'my_projects' => "SELECT COUNT(DISTINCT p.id) FROM projects p 
                         JOIN project_members pm ON p.id = pm.project_id 
                         WHERE pm.user_id = ? AND p.status != 'completed'",
        'active' => "SELECT COUNT(*) FROM projects p 
                    JOIN project_members pm ON p.id = pm.project_id 
                    WHERE pm.user_id = ? AND p.status = 'active'",
        'planned' => "SELECT COUNT(*) FROM projects p 
                     JOIN project_members pm ON p.id = pm.project_id 
                     WHERE pm.user_id = ? AND p.status = 'planned'",
        'on_hold' => "SELECT COUNT(*) FROM projects p 
                     JOIN project_members pm ON p.id = pm.project_id 
                     WHERE pm.user_id = ? AND p.status = 'on_hold'",
        'completed' => "SELECT COUNT(*) FROM projects p 
                       JOIN project_members pm ON p.id = pm.project_id 
                       WHERE pm.user_id = ? AND p.status = 'completed' 
                       AND DATE(p.updated_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)",
        'overdue' => "SELECT COUNT(*) FROM projects p 
                     JOIN project_members pm ON p.id = pm.project_id 
                     WHERE pm.user_id = ? AND p.end_date < CURDATE() 
                     AND p.status NOT IN ('completed', 'cancelled')",
        'team_projects' => "SELECT COUNT(DISTINCT p.id) FROM projects p 
                           JOIN workspaces w ON p.workspace_id = w.id
                           JOIN user_departments ud ON w.department_id = ud.department_id
                           WHERE ud.user_id = ? AND p.status != 'completed'"
    ];

    foreach ($count_queries as $key => $sql) {
        $count_stmt = $conn->prepare($sql);
        $count_stmt->bind_param("i", $user_id);
        $count_stmt->execute();
        $count_result = $count_stmt->get_result();
        $project_counts[$key] = $count_result->fetch_row()[0] ?? 0;
    }

} catch (Exception $e) {
    error_log("Projects data error: " . $e->getMessage());
}

require_once '../../../includes/header.php';
?>

<!-- PROJECTS SPECIFIC STYLES -->
<style>
    :root {
        --project-primary: #8b5cf6;
        --project-secondary: #7c3aed;
        --priority-critical: #ef4444;
        --priority-high: #f59e0b;
        --priority-medium: #3b82f6;
        --priority-low: #6b7280;
        --status-planned: #9ca3af;
        --status-active: #10b981;
        --status-on-hold: #f59e0b;
        --status-completed: #8b5cf6;
        --status-cancelled: #ef4444;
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
    .container, .container-fluid, .mx-auto {
        max-width: none !important;
        width: 100% !important;
    }

    main.flex-1.overflow-y-auto {
        width: 100% !important;
        max-width: none !important;
    }

    .projects-container {
        background: white;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        overflow: hidden;
        min-height: 600px;
        width: 100% !important;
        max-width: none !important;
    }

    .projects-header {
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
        background: linear-gradient(135deg, var(--project-primary), var(--project-secondary));
        color: white;
    }

    .view-tab .badge {
        background: rgba(255, 255, 255, 0.2);
        padding: 2px 6px;
        border-radius: 10px;
        font-size: 11px;
        font-weight: 600;
    }

    .projects-filters {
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
        border-color: var(--project-primary);
        box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.1);
    }

    /* Workspace Sidebar */
    .workspace-sidebar {
        width: 280px;
        background: white;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        overflow: hidden;
        flex-shrink: 0;
    }

    .workspace-section {
        padding: 1.5rem;
        border-bottom: 1px solid #e5e7eb;
    }

    .workspace-title {
        font-size: 16px;
        font-weight: 600;
        color: #1f2937;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .workspace-item {
        padding: 12px;
        border-radius: 10px;
        background: #f8fafc;
        margin-bottom: 8px;
        cursor: pointer;
        transition: all 0.2s ease;
        border-left: 4px solid;
    }

    .workspace-item:hover {
        background: #f1f5f9;
        transform: translateX(2px);
    }

    .workspace-item.active {
        background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(124, 58, 237, 0.1));
        border-left-color: var(--project-primary);
    }

    .workspace-name {
        font-weight: 600;
        color: #1f2937;
        font-size: 14px;
    }

    .workspace-stats {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 11px;
        color: #6b7280;
        margin-top: 4px;
    }

    /* Project Grid View */
    .projects-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
        gap: 1.5rem;
        width: 100% !important;
    }

    .project-card {
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 16px;
        overflow: hidden;
        transition: all 0.3s ease;
        cursor: pointer;
        position: relative;
    }

    .project-card:hover {
        border-color: var(--project-primary);
        box-shadow: 0 12px 32px rgba(139, 92, 246, 0.15);
        transform: translateY(-4px);
    }

    .project-card.overdue {
        border-left: 4px solid var(--priority-critical);
        background: linear-gradient(to right, rgba(239, 68, 68, 0.05), white);
    }

    .project-card.high-priority {
        border-left: 4px solid var(--priority-high);
    }

    .project-header {
        padding: 1.5rem;
        position: relative;
    }

    .project-badge {
        position: absolute;
        top: 1rem;
        right: 1rem;
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .badge-planned {
        background: rgba(156, 163, 175, 0.1);
        color: var(--status-planned);
    }

    .badge-active {
        background: rgba(16, 185, 129, 0.1);
        color: var(--status-active);
    }

    .badge-on-hold {
        background: rgba(245, 158, 11, 0.1);
        color: var(--status-on-hold);
    }

    .badge-completed {
        background: rgba(139, 92, 246, 0.1);
        color: var(--status-completed);
    }

    .badge-cancelled {
        background: rgba(239, 68, 68, 0.1);
        color: var(--status-cancelled);
    }

    .project-title {
        font-size: 18px;
        font-weight: 700;
        color: #1f2937;
        margin-bottom: 0.5rem;
        line-height: 1.3;
    }

    .project-description {
        font-size: 14px;
        color: #4b5563;
        margin-bottom: 1rem;
        line-height: 1.5;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .project-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 1rem;
    }

    .project-workspace {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        color: #6b7280;
    }

    .workspace-color {
        width: 12px;
        height: 12px;
        border-radius: 50%;
    }

    .project-dates {
        font-size: 12px;
        color: #6b7280;
    }

    /* Progress Bar */
    .progress-container {
        margin-bottom: 1.5rem;
    }

    .progress-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 0.5rem;
    }

    .progress-label {
        font-size: 12px;
        font-weight: 600;
        color: #374151;
    }

    .progress-value {
        font-size: 12px;
        font-weight: 600;
        color: var(--project-primary);
    }

    .progress-bar {
        height: 8px;
        background: #e5e7eb;
        border-radius: 4px;
        overflow: hidden;
    }

    .progress-fill {
        height: 100%;
        background: linear-gradient(90deg, var(--project-primary), var(--project-secondary));
        border-radius: 4px;
        transition: width 0.3s ease;
    }

    /* Project Stats */
    .project-stats {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 0.5rem;
        margin-bottom: 1.5rem;
    }

    .stat-item {
        text-align: center;
        padding: 0.5rem;
        background: #f9fafb;
        border-radius: 8px;
    }

    .stat-value {
        font-size: 14px;
        font-weight: 700;
        color: #1f2937;
        line-height: 1;
    }

    .stat-label {
        font-size: 10px;
        color: #6b7280;
        margin-top: 2px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    /* Project Footer */
    .project-footer {
        padding: 1rem 1.5rem;
        border-top: 1px solid #f3f4f6;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .project-members {
        display: flex;
        align-items: center;
    }

    .member-avatar {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--project-primary), var(--project-secondary));
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 600;
        border: 2px solid white;
        margin-left: -6px;
    }

    .member-avatar:first-child {
        margin-left: 0;
    }

    .more-members {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #f3f4f6;
        color: #6b7280;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 600;
        border: 2px solid white;
        margin-left: -6px;
    }

    .project-actions {
        display: flex;
        gap: 0.5rem;
    }

    .project-btn {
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

    .project-btn:hover {
        background: #f3f4f6;
        color: #374151;
        border-color: var(--project-primary);
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 4rem 2rem;
        color: #6b7280;
        width: 100% !important;
        grid-column: 1 / -1;
    }

    .empty-state-icon {
        font-size: 3rem;
        color: #d1d5db;
        margin-bottom: 1rem;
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
        border-color: var(--project-primary);
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(139, 92, 246, 0.1);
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

    /* Modal Styles */
    .project-modal .modal-content {
        max-width: 800px;
        width: 90% !important;
        background: white;
        border-radius: 16px;
        max-height: 90vh;
        overflow-y: auto;
    }

    .project-tabs {
        display: flex;
        border-bottom: 1px solid #e5e7eb;
        margin-bottom: 1.5rem;
        overflow-x: auto;
    }

    .project-tab {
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

    .project-tab.active {
        color: var(--project-primary);
    }

    .project-tab.active::after {
        content: '';
        position: absolute;
        bottom: -1px;
        left: 0;
        right: 0;
        height: 2px;
        background: var(--project-primary);
        border-radius: 2px;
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

    .tool-selector {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 0.75rem;
        margin-top: 0.5rem;
    }

    .tool-option {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 12px;
        background: #f3f4f6;
        border-radius: 10px;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .tool-option.selected {
        background: var(--project-primary);
        color: white;
    }

    .tool-option.selected .tool-icon {
        color: white;
    }

    .tool-icon {
        font-size: 18px;
        color: #6b7280;
    }

    .tool-name {
        font-size: 14px;
        font-weight: 500;
    }

    /* Kanban Preview */
    .kanban-preview {
        background: #f9fafb;
        border-radius: 12px;
        padding: 1.5rem;
        margin-top: 1rem;
    }

    .kanban-columns {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 0.75rem;
    }

    .preview-column {
        background: white;
        border-radius: 8px;
        padding: 0.75rem;
        min-height: 120px;
    }

    .preview-card {
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 6px;
        padding: 0.5rem;
        margin-bottom: 0.5rem;
        font-size: 11px;
    }

    /* Responsive */
    @media (max-width: 1024px) {
        .workspace-sidebar {
            width: 240px;
        }
        
        .projects-grid {
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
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
        
        .projects-header {
            flex-direction: column;
            gap: 1rem;
            align-items: stretch;
        }
        
        .view-tabs {
            overflow-x: auto;
            justify-content: flex-start;
        }
        
        .projects-filters {
            flex-direction: column;
            align-items: stretch;
        }
        
        .workspace-sidebar {
            display: none;
        }
        
        .projects-grid {
            grid-template-columns: 1fr;
        }
        
        .form-grid {
            grid-template-columns: 1fr;
        }
        
        .tool-selector {
            grid-template-columns: repeat(2, 1fr);
        }
        
        .kanban-columns {
            grid-template-columns: repeat(2, 1fr);
        }
        
        .quick-stats {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 640px) {
        .project-stats {
            grid-template-columns: repeat(2, 1fr);
        }
        
        .project-footer {
            flex-direction: column;
            gap: 1rem;
            align-items: flex-start;
        }
        
        .project-actions {
            width: 100%;
            justify-content: flex-end;
        }
        
        .modal-content {
            width: 95% !important;
            margin: 1rem;
        }
    }
</style>

<!-- PROJECT MODAL -->
<div id="projectModal" class="modal-overlay">
    <div class="modal-content project-modal">
        <div class="modal-header">
            <h3 class="modal-title" id="projectModalTitle">Create New Project</h3>
            <button class="modal-close" onclick="closeProjectModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div class="project-tabs">
                <button class="project-tab active" onclick="switchProjectTab('basic')">Basic Info</button>
                <button class="project-tab" onclick="switchProjectTab('team')">Team</button>
                <button class="project-tab" onclick="switchProjectTab('tools')">Tools</button>
                <button class="project-tab" onclick="switchProjectTab('milestones')">Milestones</button>
            </div>
            
            <form id="projectForm" onsubmit="saveProject(event)">
                <input type="hidden" id="projectId" name="project_id">
                
                <!-- Basic Info Tab -->
                <div id="basicTab" class="project-tab-content">
                    <div class="form-grid">
                        <div class="form-group full-width">
                            <label class="form-label" for="projectName">Project Name *</label>
                            <input type="text" id="projectName" name="name" class="form-control" required
                                   placeholder="Website Redesign, Q4 Campaign, ERP Implementation...">
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="form-label" for="projectDescription">Project Objective</label>
                            <textarea id="projectDescription" name="description" class="form-control" 
                                      rows="3" placeholder="What problem does this project solve? What are the expected outcomes?"></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="projectType">Project Type</label>
                            <select id="projectType" name="project_type" class="form-control">
                                <option value="internal">Internal</option>
                                <option value="client">Client Project</option>
                                <option value="compliance">Compliance</option>
                                <option value="operational">Operational</option>
                                <option value="marketing">Marketing</option>
                                <option value="development">Development</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="workspaceSelect">Workspace</label>
                            <select id="workspaceSelect" name="workspace_id" class="form-control" required>
                                <option value="">Select Workspace</option>
                                <?php foreach ($workspaces as $workspace): ?>
                                    <option value="<?php echo $workspace['id']; ?>" 
                                            style="color: <?php echo $workspace['color'] ?? '#8b5cf6'; ?>">
                                        <?php echo htmlspecialchars($workspace['name']); ?>
                                        <?php if ($workspace['department_name']): ?>
                                            (<?php echo htmlspecialchars($workspace['department_name']); ?>)
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="startDate">Start Date</label>
                            <input type="date" id="startDate" name="start_date" class="form-control" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="endDate">Target Completion</label>
                            <input type="date" id="endDate" name="end_date" class="form-control">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="projectPriority">Priority</label>
                            <select id="projectPriority" name="priority" class="form-control">
                                <option value="low">Low</option>
                                <option value="medium" selected>Medium</option>
                                <option value="high">High</option>
                                <option value="critical">Critical</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="projectStatus">Status</label>
                            <select id="projectStatus" name="status" class="form-control">
                                <option value="planned">Planned</option>
                                <option value="active" selected>Active</option>
                                <option value="on_hold">On Hold</option>
                                <option value="completed">Completed</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="form-label" for="projectTags">Tags</label>
                            <input type="text" id="projectTags" name="tags" class="form-control" 
                                   placeholder="Add tags separated by commas">
                        </div>
                    </div>
                </div>
                
                <!-- Team Tab -->
                <div id="teamTab" class="project-tab-content" style="display: none;">
                    <div class="section-title">
                        <i class="fas fa-users"></i>
                        Project Team
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="projectOwner">Project Owner</label>
                        <select id="projectOwner" name="owner_id" class="form-control" required>
                            <option value="">Select Project Owner</option>
                            <!-- Users will be loaded here -->
                        </select>
                    </div>
                    
                    <div class="mt-4">
                        <label class="form-label">Team Members</label>
                        <div class="assignee-selector" id="teamSelector">
                            <!-- Team members will be loaded here -->
                        </div>
                        
                        <div class="mt-4">
                            <label class="form-label">Quick Groups</label>
                            <div class="flex gap-2 mt-2 flex-wrap">
                                <button type="button" class="btn-secondary" onclick="selectWorkspaceTeam()">
                                    Workspace Members
                                </button>
                                <button type="button" class="btn-secondary" onclick="selectDepartmentTeam()">
                                    Department
                                </button>
                                <button type="button" class="btn-secondary" onclick="clearTeam()">
                                    Clear All
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Tools Tab -->
                <div id="toolsTab" class="project-tab-content" style="display: none;">
                    <div class="section-title">
                        <i class="fas fa-tools"></i>
                        Project Tools
                    </div>
                    
                    <p class="text-gray-600 mb-4">Select which collaboration tools to enable for this project:</p>
                    
                    <div class="tool-selector">
                        <div class="tool-option selected" data-tool="tasks" onclick="toggleTool('tasks')">
                            <div class="tool-icon">
                                <i class="fas fa-tasks"></i>
                            </div>
                            <div class="tool-name">Tasks</div>
                        </div>
                        
                        <div class="tool-option selected" data-tool="kanban" onclick="toggleTool('kanban')">
                            <div class="tool-icon">
                                <i class="fas fa-columns"></i>
                            </div>
                            <div class="tool-name">Kanban</div>
                        </div>
                        
                        <div class="tool-option selected" data-tool="files" onclick="toggleTool('files')">
                            <div class="tool-icon">
                                <i class="fas fa-folder"></i>
                            </div>
                            <div class="tool-name">Files</div>
                        </div>
                        
                        <div class="tool-option selected" data-tool="chat" onclick="toggleTool('chat')">
                            <div class="tool-icon">
                                <i class="fas fa-comments"></i>
                            </div>
                            <div class="tool-name">Chat</div>
                        </div>
                        
                        <div class="tool-option selected" data-tool="calendar" onclick="toggleTool('calendar')">
                            <div class="tool-icon">
                                <i class="fas fa-calendar"></i>
                            </div>
                            <div class="tool-name">Calendar</div>
                        </div>
                        
                        <div class="tool-option selected" data-tool="reports" onclick="toggleTool('reports')">
                            <div class="tool-icon">
                                <i class="fas fa-chart-bar"></i>
                            </div>
                            <div class="tool-name">Reports</div>
                        </div>
                    </div>
                    
                    <div class="kanban-preview mt-6">
                        <div class="section-title">
                            <i class="fas fa-columns"></i>
                            Kanban Board Preview
                        </div>
                        <div class="kanban-columns">
                            <div class="preview-column">
                                <div class="preview-card">Backlog</div>
                            </div>
                            <div class="preview-column">
                                <div class="preview-card">To Do</div>
                                <div class="preview-card">Design Homepage</div>
                            </div>
                            <div class="preview-column">
                                <div class="preview-card">In Progress</div>
                                <div class="preview-card">API Integration</div>
                            </div>
                            <div class="preview-column">
                                <div class="preview-card">Review</div>
                            </div>
                            <div class="preview-column">
                                <div class="preview-card">Done</div>
                                <div class="preview-card">Project Setup</div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Milestones Tab -->
                <div id="milestonesTab" class="project-tab-content" style="display: none;">
                    <div class="section-title">
                        <i class="fas fa-flag-checkered"></i>
                        Project Milestones
                    </div>
                    
                    <div class="mb-4">
                        <button type="button" class="btn-secondary" onclick="addMilestone()">
                            <i class="fas fa-plus mr-2"></i>
                            Add Milestone
                        </button>
                    </div>
                    
                    <div id="milestoneList" class="space-y-3">
                        <!-- Milestones will be added here -->
                    </div>
                </div>
                
                <div class="flex justify-end gap-3 mt-6 pt-6 border-t">
                    <button type="button" class="btn-secondary" onclick="closeProjectModal()">Cancel</button>
                    <button type="submit" class="btn-primary">Create Project</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="min-h-screen bg-gray-50">
    <?php require_once '../../../includes/sidebar.php'; ?>
    
    <!-- Main Content -->
    <div class="main-content-wrapper">
        <!-- Top Header -->
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-4 md:px-6 mobile-header">
            <div class="flex items-center gap-4">
                <!-- Breadcrumb -->
                <div class="flex items-center gap-2 text-sm text-gray-600">
                    <a href="../" class="hover:text-blue-600">Collaboration</a>
                    <i class="fas fa-chevron-right text-xs"></i>
                    <span class="font-medium text-gray-800">Projects & Workspaces</span>
                </div>
            </div>
            
            <div class="flex items-center gap-4">
                <!-- Quick Add Button -->
                <button onclick="openProjectModal()" 
                        class="px-4 py-2 bg-gradient-to-r from-purple-600 to-purple-700 text-white rounded-lg hover:opacity-90 transition-all text-sm font-medium flex items-center">
                    <i class="fas fa-plus mr-2"></i>
                    <span class="hidden md:inline">New Project</span>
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
                    <div id="profileMenu" class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-50">
                        <!-- Profile menu content -->
                        <div class="py-1">
                            <a href="../../../modules/profile/view_profile.php" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-user mr-3 text-gray-400"></i> My Profile
                            </a>
                            <a href="../../../auth/logout.php" class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-100">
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
                <div class="stat-card" onclick="filterProjects('view', 'my-projects')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #8b5cf6, #7c3aed);">
                        <i class="fas fa-briefcase"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $project_counts['my_projects']; ?></div>
                        <div class="stat-label">My Projects</div>
                    </div>
                </div>
                
                <div class="stat-card" onclick="filterProjects('status', 'active')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                        <i class="fas fa-play-circle"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $project_counts['active']; ?></div>
                        <div class="stat-label">Active</div>
                    </div>
                </div>
                
                <div class="stat-card" onclick="filterProjects('status', 'overdue')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #ef4444, #dc2626);">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $project_counts['overdue']; ?></div>
                        <div class="stat-label">Overdue</div>
                    </div>
                </div>
                
                <div class="stat-card" onclick="filterProjects('view', 'team-projects')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #3b82f6, #1d4ed8);">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $project_counts['team_projects']; ?></div>
                        <div class="stat-label">Team Projects</div>
                    </div>
                </div>
                
                <div class="stat-card" onclick="filterProjects('status', 'planned')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $project_counts['planned']; ?></div>
                        <div class="stat-label">Planned</div>
                    </div>
                </div>
                
                <div class="stat-card" onclick="filterProjects('status', 'completed')">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #6b7280, #4b5563);">
                        <i class="fas fa-check-double"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $project_counts['completed']; ?></div>
                        <div class="stat-label">Completed</div>
                    </div>
                </div>
            </div>
            
            <div class="flex flex-col lg:flex-row gap-6">
                <!-- Workspace Sidebar -->
                <div class="workspace-sidebar">
                    <div class="workspace-section">
                        <h4 class="workspace-title">
                            <i class="fas fa-building text-blue-500"></i>
                            My Workspaces
                        </h4>
                        <div class="space-y-2">
                            <div class="workspace-item <?php echo !$workspace_id ? 'active' : ''; ?>" 
                                 onclick="filterByWorkspace(null)">
                                <div class="workspace-name">All Workspaces</div>
                                <div class="workspace-stats">
                                    <span><i class="fas fa-briefcase"></i> <?php echo count($projects); ?> projects</span>
                                </div>
                            </div>
                            <?php foreach ($workspaces as $workspace): ?>
                                <div class="workspace-item <?php echo $workspace_id == $workspace['id'] ? 'active' : ''; ?>" 
                                     onclick="filterByWorkspace(<?php echo $workspace['id']; ?>)" 
                                     style="border-left-color: <?php echo $workspace['color'] ?? '#8b5cf6'; ?>">
                                    <div class="workspace-name"><?php echo htmlspecialchars($workspace['name']); ?></div>
                                    <div class="workspace-stats">
                                        <span><i class="fas fa-briefcase"></i> <?php echo $workspace['project_count']; ?> projects</span>
                                        <span><i class="fas fa-users"></i> <?php echo $workspace['member_count']; ?> members</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="workspace-section">
                        <h4 class="workspace-title">
                            <i class="fas fa-rocket text-purple-500"></i>
                            Quick Actions
                        </h4>
                        <div class="space-y-2">
                            <button class="w-full text-left px-4 py-3 bg-gradient-to-r from-purple-50 to-blue-50 hover:from-purple-100 hover:to-blue-100 rounded-lg transition-all"
                                    onclick="openProjectModal()">
                                <div class="font-medium text-purple-700">New Project</div>
                                <div class="text-xs text-purple-600 mt-1">Create a new project</div>
                            </button>
                            <button class="w-full text-left px-4 py-3 bg-gradient-to-r from-green-50 to-emerald-50 hover:from-green-100 hover:to-emerald-100 rounded-lg transition-all"
                                    onclick="openWorkspaceModal()">
                                <div class="font-medium text-green-700">New Workspace</div>
                                <div class="text-xs text-green-600 mt-1">Create team workspace</div>
                            </button>
                            <button class="w-full text-left px-4 py-3 bg-gradient-to-r from-blue-50 to-cyan-50 hover:from-blue-100 hover:to-cyan-100 rounded-lg transition-all"
                                    onclick="exportProjects()">
                                <div class="font-medium text-blue-700">Export Report</div>
                                <div class="text-xs text-blue-600 mt-1">Export project data</div>
                            </button>
                        </div>
                    </div>
                    
                    <div class="workspace-section">
                        <h4 class="workspace-title">
                            <i class="fas fa-chart-line text-green-500"></i>
                            Productivity
                        </h4>
                        <div class="space-y-3">
                            <div>
                                <div class="flex justify-between text-sm mb-1">
                                    <span class="text-gray-600">Task Completion</span>
                                    <span class="font-medium">
                                        <?php
                                        $total_tasks = 0;
                                        $completed_tasks = 0;
                                        foreach ($projects as $project) {
                                            $total_tasks += $project['task_count'];
                                            $completed_tasks += $project['completed_tasks'];
                                        }
                                        echo $total_tasks > 0 ? round(($completed_tasks / $total_tasks) * 100) : 0;
                                        ?>%
                                    </span>
                                </div>
                                <div class="h-2 bg-gray-200 rounded-full overflow-hidden">
                                    <div class="h-full bg-green-500 rounded-full" 
                                         style="width: <?php echo $total_tasks > 0 ? ($completed_tasks / $total_tasks) * 100 : 0; ?>%"></div>
                                </div>
                            </div>
                            <div>
                                <div class="flex justify-between text-sm mb-1">
                                    <span class="text-gray-600">Milestone Progress</span>
                                    <span class="font-medium">
                                        <?php
                                        $total_milestones = 0;
                                        $completed_milestones = 0;
                                        foreach ($projects as $project) {
                                            $total_milestones += $project['milestone_count'];
                                            $completed_milestones += $project['completed_milestones'];
                                        }
                                        echo $total_milestones > 0 ? round(($completed_milestones / $total_milestones) * 100) : 0;
                                        ?>%
                                    </span>
                                </div>
                                <div class="h-2 bg-gray-200 rounded-full overflow-hidden">
                                    <div class="h-full bg-blue-500 rounded-full" 
                                         style="width: <?php echo $total_milestones > 0 ? ($completed_milestones / $total_milestones) * 100 : 0; ?>%"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Main Projects Area -->
                <div class="flex-1">
                    <div class="projects-container">
                        <!-- Projects Header -->
                        <div class="projects-header">
                            <div class="view-tabs">
                                <button class="view-tab <?php echo $current_view === 'my-projects' ? 'active' : ''; ?>" 
                                        onclick="changeView('my-projects')">
                                    <i class="fas fa-user"></i>
                                    My Projects
                                    <span class="badge"><?php echo $project_counts['my_projects']; ?></span>
                                </button>
                                <button class="view-tab <?php echo $current_view === 'owned' ? 'active' : ''; ?>" 
                                        onclick="changeView('owned')">
                                    <i class="fas fa-crown"></i>
                                    Owned by Me
                                    <span class="badge"><?php echo $project_counts['my_projects']; ?></span>
                                </button>
                                <button class="view-tab <?php echo $current_view === 'team-projects' ? 'active' : ''; ?>" 
                                        onclick="changeView('team-projects')">
                                    <i class="fas fa-users"></i>
                                    Team Projects
                                    <span class="badge"><?php echo $project_counts['team_projects']; ?></span>
                                </button>
                                <button class="view-tab <?php echo $current_view === 'active' ? 'active' : ''; ?>" 
                                        onclick="changeView('active')">
                                    <i class="fas fa-play-circle"></i>
                                    Active
                                    <span class="badge"><?php echo $project_counts['active']; ?></span>
                                </button>
                                <button class="view-tab <?php echo $current_view === 'completed' ? 'active' : ''; ?>" 
                                        onclick="changeView('completed')">
                                    <i class="fas fa-check-double"></i>
                                    Completed
                                    <span class="badge"><?php echo $project_counts['completed']; ?></span>
                                </button>
                            </div>
                            
                            <div class="projects-filters">
                                <div class="filter-group">
                                    <span class="filter-label">Type:</span>
                                    <select class="filter-select" onchange="filterProjects('type', this.value)">
                                        <option value="all" <?php echo $project_type === 'all' ? 'selected' : ''; ?>>All Types</option>
                                        <option value="internal" <?php echo $project_type === 'internal' ? 'selected' : ''; ?>>Internal</option>
                                        <option value="client" <?php echo $project_type === 'client' ? 'selected' : ''; ?>>Client</option>
                                        <option value="compliance" <?php echo $project_type === 'compliance' ? 'selected' : ''; ?>>Compliance</option>
                                        <option value="operational" <?php echo $project_type === 'operational' ? 'selected' : ''; ?>>Operational</option>
                                        <option value="marketing" <?php echo $project_type === 'marketing' ? 'selected' : ''; ?>>Marketing</option>
                                        <option value="development" <?php echo $project_type === 'development' ? 'selected' : ''; ?>>Development</option>
                                    </select>
                                </div>
                                
                                <div class="filter-group">
                                    <span class="filter-label">Status:</span>
                                    <select class="filter-select" onchange="filterProjects('status', this.value)">
                                        <option value="all" <?php echo $project_status === 'all' ? 'selected' : ''; ?>>All Status</option>
                                        <option value="planned" <?php echo $project_status === 'planned' ? 'selected' : ''; ?>>Planned</option>
                                        <option value="active" <?php echo $project_status === 'active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="on_hold" <?php echo $project_status === 'on_hold' ? 'selected' : ''; ?>>On Hold</option>
                                        <option value="completed" <?php echo $project_status === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                        <option value="cancelled" <?php echo $project_status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                    </select>
                                </div>
                                
                                <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 text-sm font-medium"
                                        onclick="exportProjects()">
                                    <i class="fas fa-download mr-2"></i>
                                    Export
                                </button>
                            </div>
                        </div>
                        
                        <!-- Projects Content -->
                        <div class="tasks-content p-6">
                            <div class="projects-grid">
                                <?php if (empty($projects)): ?>
                                    <div class="empty-state">
                                        <div class="empty-state-icon">
                                            <i class="fas fa-briefcase"></i>
                                        </div>
                                        <h3 class="text-lg font-medium text-gray-700 mb-2">No projects found</h3>
                                        <p class="text-gray-500 mb-4">
                                            <?php if ($project_type !== 'all' || $project_status !== 'all' || $workspace_id): ?>
                                                Try changing your filters or create a new project.
                                            <?php else: ?>
                                                You're not involved in any projects yet. Create a new project to get started.
                                            <?php endif; ?>
                                        </p>
                                        <button onclick="openProjectModal()" 
                                                class="px-4 py-2 bg-gradient-to-r from-purple-600 to-purple-700 text-white rounded-lg hover:opacity-90">
                                            <i class="fas fa-plus mr-2"></i>
                                            Create New Project
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($projects as $project):
                                        $badge_class = 'badge-' . str_replace('_', '-', $project['status']);
                                        $priority_class = $project['priority'] . '-priority';
                                        ?>
                                        <div class="project-card <?php echo $project['is_overdue'] ? 'overdue' : ''; ?> <?php echo $priority_class; ?>"
                                             onclick="openProjectDetail(<?php echo $project['id']; ?>)">
                                            <div class="project-header">
                                                <span class="project-badge <?php echo $badge_class; ?>">
                                                    <?php echo ucfirst($project['status']); ?>
                                                </span>
                                                <h3 class="project-title"><?php echo htmlspecialchars($project['name']); ?></h3>
                                                <p class="project-description">
                                                    <?php echo htmlspecialchars($project['description'] ?: 'No description provided'); ?>
                                                </p>
                                                <div class="project-meta">
                                                    <div class="project-workspace">
                                                        <div class="workspace-color" style="background: <?php echo $project['workspace_color'] ?? '#8b5cf6'; ?>"></div>
                                                        <span><?php echo htmlspecialchars($project['workspace_name']); ?></span>
                                                    </div>
                                                    <div class="project-dates">
                                                        <i class="far fa-calendar-alt"></i>
                                                        <?php 
                                                        if ($project['end_date']) {
                                                            echo date('M j, Y', strtotime($project['end_date']));
                                                        } else {
                                                            echo 'No deadline';
                                                        }
                                                        ?>
                                                    </div>
                                                </div>
                                                <div class="progress-container">
                                                    <div class="progress-header">
                                                        <span class="progress-label">Progress</span>
                                                        <span class="progress-value"><?php echo $project['progress']; ?>%</span>
                                                    </div>
                                                    <div class="progress-bar">
                                                        <div class="progress-fill" style="width: <?php echo $project['progress']; ?>%"></div>
                                                    </div>
                                                </div>
                                                <div class="project-stats">
                                                    <div class="stat-item">
                                                        <div class="stat-value"><?php echo $project['task_count']; ?></div>
                                                        <div class="stat-label">Tasks</div>
                                                    </div>
                                                    <div class="stat-item">
                                                        <div class="stat-value"><?php echo $project['completed_tasks']; ?></div>
                                                        <div class="stat-label">Done</div>
                                                    </div>
                                                    <div class="stat-item">
                                                        <div class="stat-value"><?php echo $project['milestone_count']; ?></div>
                                                        <div class="stat-label">Milestones</div>
                                                    </div>
                                                    <div class="stat-item">
                                                        <div class="stat-value"><?php echo $project['file_count']; ?></div>
                                                        <div class="stat-label">Files</div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="project-footer">
                                                <div class="project-members">
                                                    <!-- Project members avatars would go here -->
                                                    <div class="member-avatar" title="Project Owner">
                                                        <?php echo strtoupper(substr($project['owner_first'] ?? $project['owner_name'], 0, 1)); ?>
                                                    </div>
                                                    <?php if ($project['member_count'] > 1): ?>
                                                        <div class="more-members" title="<?php echo $project['member_count'] - 1; ?> more members">
                                                            +<?php echo $project['member_count'] - 1; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="project-actions">
                                                    <button class="project-btn" title="Quick Actions" onclick="event.stopPropagation(); showProjectActions(<?php echo $project['id']; ?>)">
                                                        <i class="fas fa-ellipsis-h"></i>
                                                    </button>
                                                    <button class="project-btn" title="Add Task" onclick="event.stopPropagation(); quickAddTask(<?php echo $project['id']; ?>)">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
    // Global variables
    let currentView = '<?php echo $current_view; ?>';
    let selectedTeamMembers = [];
    let selectedTools = ['tasks', 'kanban', 'files', 'chat', 'calendar', 'reports'];
    let milestones = [];
    let currentProjectId = null;
    
    // View navigation
    function changeView(view) {
        const params = new URLSearchParams(window.location.search);
        params.set('view', view);
        window.location.href = `?${params.toString()}`;
    }
    
    function filterProjects(type, value) {
        const params = new URLSearchParams(window.location.search);
        
        if (type === 'type') {
            params.set('type', value);
        } else if (type === 'status') {
            params.set('status', value);
        } else if (type === 'view') {
            params.set('view', value);
        }
        
        window.location.href = `?${params.toString()}`;
    }
    
    function filterByWorkspace(workspaceId) {
        const params = new URLSearchParams(window.location.search);
        
        if (workspaceId) {
            params.set('workspace_id', workspaceId);
        } else {
            params.delete('workspace_id');
        }
        
        window.location.href = `?${params.toString()}`;
    }
    
    // Project modal functions
    function openProjectModal(projectId = null) {
        const modal = document.getElementById('projectModal');
        const title = document.getElementById('projectModalTitle');
        
        if (projectId) {
            title.textContent = 'Edit Project';
            loadProjectData(projectId);
        } else {
            title.textContent = 'Create New Project';
            resetProjectForm();
        }
        
        modal.style.display = 'flex';
        setTimeout(() => modal.classList.add('active'), 10);
        loadTeamMembers();
        loadWorkspaceUsers();
        switchProjectTab('basic');
    }
    
    function closeProjectModal() {
        const modal = document.getElementById('projectModal');
        modal.classList.remove('active');
        setTimeout(() => modal.style.display = 'none', 300);
    }
    
    function switchProjectTab(tabName) {
        // Hide all tabs
        document.querySelectorAll('.project-tab-content').forEach(tab => {
            tab.style.display = 'none';
        });
        
        // Remove active class from all tabs
        document.querySelectorAll('.project-tab').forEach(tabBtn => {
            tabBtn.classList.remove('active');
        });
        
        // Show selected tab
        document.getElementById(`${tabName}Tab`).style.display = 'block';
        
        // Add active class to clicked tab
        event.target.classList.add('active');
    }
    
    async function loadTeamMembers() {
        try {
            // In real system, this would fetch from database
            const mockUsers = [
                {id: 1, name: 'John Doe', avatar: 'JD', role: 'Manager'},
                {id: 2, name: 'Sarah Smith', avatar: 'SS', role: 'Designer'},
                {id: 3, name: 'Michael Chen', avatar: 'MC', role: 'Developer'},
                {id: 4, name: 'Lisa Wong', avatar: 'LW', role: 'Analyst'},
                {id: 5, name: 'Robert Johnson', avatar: 'RJ', role: 'Tester'},
            ];
            
            const selector = document.getElementById('teamSelector');
            selector.innerHTML = '';
            
            mockUsers.forEach(user => {
                const option = document.createElement('div');
                option.className = `assignee-option ${selectedTeamMembers.includes(user.id) ? 'selected' : ''}`;
                option.onclick = () => toggleTeamMember(user.id);
                
                option.innerHTML = `
                    <div class="option-avatar">${user.avatar}</div>
                    <div>
                        <div>${user.name}</div>
                        <div class="text-xs text-gray-500">${user.role}</div>
                    </div>
                `;
                
                selector.appendChild(option);
            });
            
        } catch (error) {
            console.error('Error loading team members:', error);
        }
    }
    
    async function loadWorkspaceUsers() {
        try {
            const workspaceId = document.getElementById('workspaceSelect').value;
            if (!workspaceId) return;
            
            // In real system, this would fetch workspace members
            const mockUsers = [
                {id: 1, name: 'John Doe', avatar: 'JD'},
                {id: 2, name: 'Sarah Smith', avatar: 'SS'},
                {id: 3, name: 'Michael Chen', avatar: 'MC'},
                {id: 6, name: 'David Brown', avatar: 'DB'},
                {id: 7, name: 'Emily Davis', avatar: 'ED'},
            ];
            
            const ownerSelect = document.getElementById('projectOwner');
            ownerSelect.innerHTML = '<option value="">Select Project Owner</option>';
            
            mockUsers.forEach(user => {
                const option = document.createElement('option');
                option.value = user.id;
                option.textContent = user.name;
                ownerSelect.appendChild(option);
            });
            
        } catch (error) {
            console.error('Error loading workspace users:', error);
        }
    }
    
    function toggleTeamMember(userId) {
        const index = selectedTeamMembers.indexOf(userId);
        if (index > -1) {
            selectedTeamMembers.splice(index, 1);
        } else {
            selectedTeamMembers.push(userId);
        }
        loadTeamMembers();
    }
    
    function selectWorkspaceTeam() {
        // In real system, this would fetch workspace members
        selectedTeamMembers = [1, 2, 3, 6, 7];
        loadTeamMembers();
    }
    
    function selectDepartmentTeam() {
        // In real system, this would fetch department members
        selectedTeamMembers = [1, 2, 3, 4, 5, 6, 7];
        loadTeamMembers();
    }
    
    function clearTeam() {
        selectedTeamMembers = [];
        loadTeamMembers();
    }
    
    // Tools management
    function toggleTool(tool) {
        const toolElement = document.querySelector(`.tool-option[data-tool="${tool}"]`);
        const index = selectedTools.indexOf(tool);
        
        if (index > -1) {
            selectedTools.splice(index, 1);
            toolElement.classList.remove('selected');
        } else {
            selectedTools.push(tool);
            toolElement.classList.add('selected');
        }
    }
    
    // Milestones management
    function addMilestone() {
        const milestoneId = Date.now();
        milestones.push({
            id: milestoneId,
            name: '',
            description: '',
            due_date: '',
            status: 'planned'
        });
        
        renderMilestones();
    }
    
    function removeMilestone(milestoneId) {
        milestones = milestones.filter(m => m.id !== milestoneId);
        renderMilestones();
    }
    
    function updateMilestone(milestoneId, field, value) {
        const milestone = milestones.find(m => m.id === milestoneId);
        if (milestone) {
            milestone[field] = value;
        }
    }
    
    function renderMilestones() {
        const container = document.getElementById('milestoneList');
        container.innerHTML = '';
        
        milestones.forEach((milestone, index) => {
            const milestoneDiv = document.createElement('div');
            milestoneDiv.className = 'border border-gray-200 rounded-lg p-4';
            milestoneDiv.innerHTML = `
                <div class="flex justify-between items-start mb-3">
                    <h4 class="font-medium">Milestone ${index + 1}</h4>
                    <button type="button" class="text-red-600 hover:text-red-800" 
                            onclick="removeMilestone(${milestone.id})">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Name</label>
                        <input type="text" class="form-control" 
                               value="${milestone.name}"
                               onchange="updateMilestone(${milestone.id}, 'name', this.value)"
                               placeholder="Kickoff, Alpha Release, etc.">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Due Date</label>
                        <input type="date" class="form-control" 
                               value="${milestone.due_date}"
                               onchange="updateMilestone(${milestone.id}, 'due_date', this.value)">
                    </div>
                    <div class="form-group full-width">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" rows="2"
                                  onchange="updateMilestone(${milestone.id}, 'description', this.value)"
                                  placeholder="What needs to be achieved?">${milestone.description}</textarea>
                    </div>
                </div>
            `;
            container.appendChild(milestoneDiv);
        });
    }
    
    // Project CRUD operations
    async function saveProject(event) {
        event.preventDefault();
        
        const formData = new FormData(event.target);
        const data = Object.fromEntries(formData.entries());
        
        // Add team members
        data.team_members = selectedTeamMembers;
        
        // Add selected tools
        data.tools = selectedTools;
        
        // Add milestones
        data.milestones = milestones;
        
        try {
            const response = await fetch('save_project.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(data)
            });
            
            const result = await response.json();
            if (result.success) {
                alert('Project created successfully!');
                closeProjectModal();
                location.reload();
            } else {
                alert('Error saving project: ' + result.message);
            }
        } catch (error) {
            console.error('Error saving project:', error);
            alert('Error saving project');
        }
    }
    
    async function loadProjectData(projectId) {
        try {
            const response = await fetch(`get_project.php?id=${projectId}`);
            const project = await response.json();
            
            if (project) {
                document.getElementById('projectId').value = project.id;
                document.getElementById('projectName').value = project.name;
                document.getElementById('projectDescription').value = project.description;
                document.getElementById('projectType').value = project.project_type;
                document.getElementById('workspaceSelect').value = project.workspace_id;
                document.getElementById('startDate').value = project.start_date;
                document.getElementById('endDate').value = project.end_date;
                document.getElementById('projectPriority').value = project.priority;
                document.getElementById('projectStatus').value = project.status;
                document.getElementById('projectTags').value = project.tags;
                document.getElementById('projectOwner').value = project.owner_id;
                
                selectedTeamMembers = project.team_members || [];
                selectedTools = project.tools || ['tasks', 'kanban', 'files', 'chat', 'calendar', 'reports'];
                milestones = project.milestones || [];
                
                loadTeamMembers();
                loadWorkspaceUsers();
                renderMilestones();
                updateToolSelection();
            }
        } catch (error) {
            console.error('Error loading project:', error);
        }
    }
    
    function updateToolSelection() {
        document.querySelectorAll('.tool-option').forEach(tool => {
            const toolName = tool.dataset.tool;
            if (selectedTools.includes(toolName)) {
                tool.classList.add('selected');
            } else {
                tool.classList.remove('selected');
            }
        });
    }
    
    function resetProjectForm() {
        document.getElementById('projectForm').reset();
        document.getElementById('projectId').value = '';
        selectedTeamMembers = [];
        selectedTools = ['tasks', 'kanban', 'files', 'chat', 'calendar', 'reports'];
        milestones = [];
        
        // Set default dates
        const today = new Date().toISOString().split('T')[0];
        const nextMonth = new Date(Date.now() + 30 * 24 * 60 * 60 * 1000).toISOString().split('T')[0];
        
        document.getElementById('startDate').value = today;
        document.getElementById('endDate').value = nextMonth;
        
        loadTeamMembers();
        renderMilestones();
        updateToolSelection();
    }
    
    function openProjectDetail(projectId) {
        window.location.href = `project_detail.php?id=${projectId}`;
    }
    
    function showProjectActions(projectId) {
        // Show context menu with project actions
        alert(`Project actions for ID: ${projectId}`);
    }
    
    function quickAddTask(projectId) {
        window.location.href = `../tasks/?project_id=${projectId}&action=add`;
    }
    
    function exportProjects() {
        // Generate CSV export
        const projects = <?php echo json_encode($projects); ?>;
        const csvRows = [];
        
        // Headers
        csvRows.push(['Project Name', 'Workspace', 'Status', 'Progress', 'Tasks', 'Completed Tasks', 'Due Date', 'Owner']);
        
        // Data
        projects.forEach(project => {
            csvRows.push([
                project.name,
                project.workspace_name,
                project.status,
                project.progress + '%',
                project.task_count,
                project.completed_tasks,
                project.end_date || 'No deadline',
                project.owner_name
            ]);
        });
        
        // Create CSV string
        const csvString = csvRows.map(row => 
            row.map(field => `"${field.toString().replace(/"/g, '""')}"`).join(',')
        ).join('\n');
        
        // Download
        const blob = new Blob([csvString], { type: 'text/csv' });
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `projects-${new Date().toISOString().split('T')[0]}.csv`;
        a.click();
    }
    
    // Workspace modal
    function openWorkspaceModal() {
        alert('Workspace creation modal would open here');
        // Similar to project modal but for workspaces
    }
    
    // Initialize
    document.addEventListener('DOMContentLoaded', function() {
        // Set workspace select change handler
        document.getElementById('workspaceSelect').addEventListener('change', loadWorkspaceUsers);
        
        // Initialize modal state
        const modal = document.getElementById('projectModal');
        modal.style.display = 'none';
    });
    
    // Profile menu
    function toggleProfileMenu() {
        const menu = document.getElementById('profileMenu');
        menu.classList.toggle('hidden');
    }
    
    // Close modals on ESC key
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeProjectModal();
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