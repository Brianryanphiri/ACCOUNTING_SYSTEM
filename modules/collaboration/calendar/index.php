<?php
// modules/collaboration/calendar/index.php
// Calendar & Meetings Main Interface

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../auth/login.php');
    exit;
}

// Set page variables
$page_title = "Calendar & Meetings - Mwambo Accounts";
$page_section = "collaboration";

// Include database connection
require_once '../../../includes/db_connect.php';

// Fetch user data
$user_id = $_SESSION['user_id'];

// Get current date or specified date
$current_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
$current_view = isset($_GET['view']) ? $_GET['view'] : 'month';
$current_month = date('m', strtotime($current_date));
$current_year = date('Y', strtotime($current_date));

// Function to get user display info
function getUserDisplayInfo($user_id, $conn)
{
    $stmt = $conn->prepare("SELECT first_name, last_name, username, profile_picture FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc();
}

// Function to get user initials
function getUserInitials($user)
{
    if (!empty($user['first_name']) && !empty($user['last_name'])) {
        return strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1));
    }
    return strtoupper(substr($user['username'] ?? 'US', 0, 2));
}

// Get current user info
$current_user = getUserDisplayInfo($user_id, $conn);
$user_initials = getUserInitials($current_user);

// Fetch meetings for the current view
$meetings = [];
$pending_invitations = [];

try {
    // Get meetings where user is a participant
    $meeting_query = "
        SELECT m.*, 
               u.username as organizer_name,
               u.first_name as organizer_first,
               u.last_name as organizer_last,
               COUNT(DISTINCT p.user_id) as participant_count,
               GROUP_CONCAT(DISTINCT p.user_id) as participant_ids,
               r.response as user_response
        FROM meetings m
        LEFT JOIN users u ON m.organizer_id = u.id
        LEFT JOIN meeting_participants p ON m.id = p.meeting_id
        LEFT JOIN meeting_responses r ON m.id = r.meeting_id AND r.user_id = ?
        WHERE (m.organizer_id = ? OR p.user_id = ?) 
        AND m.status = 'scheduled'
        GROUP BY m.id
        ORDER BY m.start_time ASC
    ";

    $stmt = $conn->prepare($meeting_query);
    $stmt->bind_param("iii", $user_id, $user_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $meetings[] = $row;

        // Check if user hasn't responded
        if (empty($row['user_response'])) {
            $pending_invitations[] = $row;
        }
    }

    // Get today's meetings
    $today = date('Y-m-d');
    $today_meetings = array_filter($meetings, function ($meeting) use ($today) {
        return date('Y-m-d', strtotime($meeting['start_time'])) === $today;
    });

    // Get upcoming meetings (next 7 days)
    $next_week = date('Y-m-d', strtotime('+7 days'));
    $upcoming_meetings = array_filter($meetings, function ($meeting) use ($today, $next_week) {
        $meeting_date = date('Y-m-d', strtotime($meeting['start_time']));
        return $meeting_date > $today && $meeting_date <= $next_week;
    });

} catch (Exception $e) {
    error_log("Calendar data error: " . $e->getMessage());
}

// Include header
require_once '../../../includes/header.php';
?>

<!-- CALENDAR SPECIFIC STYLES -->
<style>
    :root {
        --calendar-primary: #667eea;
        --calendar-secondary: #764ba2;
        --meeting-color: #3b82f6;
        --task-color: #10b981;
        --deadline-color: #ef4444;
        --event-color: #8b5cf6;
        --busy-color: #f59e0b;
        --available-color: #10b981;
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

    .calendar-container {
        background: white;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        overflow: hidden;
        width: 100% !important;
        max-width: none !important;
    }

    .calendar-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 1.5rem;
        border-bottom: 1px solid #e5e7eb;
        background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        width: 100%;
    }

    .view-toggle {
        display: flex;
        gap: 0.5rem;
        background: white;
        border-radius: 10px;
        padding: 4px;
        border: 1px solid #e5e7eb;
    }

    .view-toggle button {
        padding: 8px 16px;
        border: none;
        background: transparent;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 500;
        color: #6b7280;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .view-toggle button.active {
        background: linear-gradient(135deg, var(--calendar-primary), var(--calendar-secondary));
        color: white;
    }

    .calendar-grid {
        display: grid;
        height: 600px;
        overflow-y: auto;
        width: 100% !important;
        min-width: 800px;
    }

    /* Month View */
    .month-view {
        grid-template-columns: repeat(7, 1fr);
        grid-template-rows: auto 1fr;
    }

    .month-header {
        display: contents;
    }

    .weekday-header {
        padding: 1rem;
        text-align: center;
        font-weight: 600;
        color: #4b5563;
        border-bottom: 1px solid #e5e7eb;
        background: #f9fafb;
    }

    .month-day {
        border: 1px solid #e5e7eb;
        padding: 0.5rem;
        min-height: 120px;
        position: relative;
        background: white;
        transition: all 0.2s ease;
    }

    .month-day:hover {
        background: #f8fafc;
    }

    .month-day.today {
        background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
    }

    .month-day.other-month {
        background: #f9fafb;
        color: #9ca3af;
    }

    .day-number {
        position: absolute;
        top: 8px;
        right: 8px;
        width: 28px;
        height: 28px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        font-weight: 600;
        font-size: 14px;
    }

    .today .day-number {
        background: linear-gradient(135deg, var(--calendar-primary), var(--calendar-secondary));
        color: white;
    }

    .day-events {
        margin-top: 30px;
        overflow-y: auto;
        max-height: 80px;
    }

    .event-dot {
        display: inline-block;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        margin-right: 4px;
    }

    .event-item {
        font-size: 11px;
        padding: 2px 4px;
        border-radius: 4px;
        margin-bottom: 2px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .event-item:hover {
        transform: translateX(2px);
    }

    .event-meeting {
        background: rgba(59, 130, 246, 0.1);
        color: #1d4ed8;
        border-left: 3px solid var(--meeting-color);
    }

    .event-task {
        background: rgba(16, 185, 129, 0.1);
        color: #065f46;
        border-left: 3px solid var(--task-color);
    }

    .event-deadline {
        background: rgba(239, 68, 68, 0.1);
        color: #b91c1c;
        border-left: 3px solid var(--deadline-color);
    }

    .event-company {
        background: rgba(139, 92, 246, 0.1);
        color: #5b21b6;
        border-left: 3px solid var(--event-color);
    }

    /* Week View */
    .week-view {
        grid-template-columns: 80px repeat(7, 1fr);
        grid-template-rows: auto 1fr;
    }

    .time-column {
        background: #f9fafb;
        border-right: 1px solid #e5e7eb;
    }

    .time-slot {
        height: 60px;
        border-bottom: 1px solid #e5e7eb;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        color: #6b7280;
    }

    .week-day {
        border-right: 1px solid #e5e7eb;
        border-bottom: 1px solid #e5e7eb;
        position: relative;
    }

    .week-day-header {
        padding: 0.75rem;
        text-align: center;
        font-weight: 600;
        color: #4b5563;
        border-bottom: 1px solid #e5e7eb;
        background: #f9fafb;
    }

    .week-day.today {
        background: linear-gradient(135deg, rgba(102, 126, 234, 0.05), rgba(118, 75, 162, 0.05));
    }

    .week-event {
        position: absolute;
        left: 2px;
        right: 2px;
        border-radius: 6px;
        padding: 6px 8px;
        font-size: 12px;
        overflow: hidden;
        z-index: 1;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .week-event:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    /* Day View */
    .day-view {
        grid-template-columns: 80px 1fr;
        grid-template-rows: auto 1fr;
    }

    .day-header {
        padding: 1rem;
        text-align: center;
        font-weight: 600;
        color: #4b5563;
        border-bottom: 1px solid #e5e7eb;
        background: #f9fafb;
        font-size: 1.25rem;
    }

    .hour-slot {
        height: 80px;
        border-bottom: 1px solid #e5e7eb;
        position: relative;
    }

    .hour-label {
        position: absolute;
        top: -10px;
        left: 8px;
        font-size: 12px;
        color: #6b7280;
        background: white;
        padding: 0 4px;
    }

    .day-event {
        position: absolute;
        left: 2px;
        right: 2px;
        border-radius: 6px;
        padding: 8px;
        font-size: 13px;
        overflow: hidden;
        z-index: 1;
        cursor: pointer;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    /* Sidebar Styles */
    .calendar-sidebar {
        width: 320px;
        background: white;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        overflow: hidden;
        flex-shrink: 0;
    }

    .sidebar-section {
        padding: 1.5rem;
        border-bottom: 1px solid #e5e7eb;
    }

    .sidebar-title {
        font-size: 16px;
        font-weight: 600;
        color: #1f2937;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .meeting-item {
        padding: 12px;
        border-radius: 10px;
        background: #f8fafc;
        margin-bottom: 8px;
        border-left: 4px solid var(--meeting-color);
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .meeting-item:hover {
        background: #f1f5f9;
        transform: translateX(2px);
    }

    .meeting-time {
        font-size: 12px;
        color: #6b7280;
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .meeting-title {
        font-weight: 600;
        color: #1f2937;
        margin: 4px 0;
        font-size: 14px;
    }

    .meeting-participants {
        display: flex;
        align-items: center;
        gap: 4px;
        font-size: 11px;
        color: #6b7280;
    }

    .participant-avatar {
        width: 20px;
        height: 20px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--calendar-primary), var(--calendar-secondary));
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 9px;
        font-weight: 600;
    }

    .rsvp-buttons {
        display: flex;
        gap: 8px;
        margin-top: 8px;
    }

    .rsvp-btn {
        flex: 1;
        padding: 6px 12px;
        border: none;
        border-radius: 6px;
        font-size: 12px;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .rsvp-accept {
        background: #10b981;
        color: white;
    }

    .rsvp-accept:hover {
        background: #059669;
    }

    .rsvp-tentative {
        background: #f59e0b;
        color: white;
    }

    .rsvp-tentative:hover {
        background: #d97706;
    }

    .rsvp-decline {
        background: #ef4444;
        color: white;
    }

    .rsvp-decline:hover {
        background: #dc2626;
    }

    .quick-actions {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 8px;
    }

    .quick-action {
        padding: 12px;
        background: #f8fafc;
        border: 1px solid #e5e7eb;
        border-radius: 10px;
        text-align: center;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .quick-action:hover {
        background: #f1f5f9;
        border-color: var(--calendar-primary);
        transform: translateY(-2px);
    }

    .quick-action i {
        font-size: 20px;
        margin-bottom: 8px;
        color: var(--calendar-primary);
    }

    .quick-action span {
        display: block;
        font-size: 12px;
        font-weight: 500;
        color: #1f2937;
    }

    .availability-indicator {
        display: inline-block;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        margin-right: 6px;
    }

    .availability-busy {
        background: #ef4444;
    }

    .availability-available {
        background: #10b981;
    }

    .availability-tentative {
        background: #f59e0b;
    }

    /* Modal Styles */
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

    .modal-content {
        background: white;
        border-radius: 16px;
        width: 90%;
        max-width: 600px;
        max-height: 90vh;
        overflow-y: auto;
        transform: translateY(20px);
        transition: transform 0.3s ease;
    }

    .modal-overlay.active .modal-content {
        transform: translateY(0);
    }

    .modal-header {
        padding: 1.5rem;
        border-bottom: 1px solid #e5e7eb;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .modal-title {
        font-size: 1.25rem;
        font-weight: 600;
        color: #1f2937;
    }

    .modal-close {
        background: none;
        border: none;
        font-size: 1.5rem;
        color: #6b7280;
        cursor: pointer;
        padding: 0;
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
    }

    .modal-close:hover {
        background: #f3f4f6;
    }

    .modal-body {
        padding: 1.5rem;
    }

    .form-group {
        margin-bottom: 1rem;
    }

    .form-label {
        display: block;
        font-size: 14px;
        font-weight: 500;
        color: #374151;
        margin-bottom: 4px;
    }

    .form-control {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        font-size: 14px;
        transition: all 0.2s ease;
    }

    .form-control:focus {
        outline: none;
        border-color: var(--calendar-primary);
        box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
    }

    .form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1rem;
    }

    .btn-primary {
        background: linear-gradient(135deg, var(--calendar-primary), var(--calendar-secondary));
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 8px;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .btn-primary:hover {
        opacity: 0.9;
        transform: translateY(-1px);
    }

    .btn-secondary {
        background: #f3f4f6;
        color: #374151;
        border: 1px solid #d1d5db;
        padding: 10px 20px;
        border-radius: 8px;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .btn-secondary:hover {
        background: #e5e7eb;
    }

    .participant-list {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 8px;
    }

    .participant-tag {
        display: flex;
        align-items: center;
        gap: 6px;
        background: #f3f4f6;
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 13px;
    }

    .participant-remove {
        background: none;
        border: none;
        color: #6b7280;
        cursor: pointer;
        padding: 0;
        font-size: 14px;
    }

    .participant-remove:hover {
        color: #ef4444;
    }

    /* MAIN CONTENT FIXES */
    main.flex-1.overflow-y-auto {
        width: 100% !important;
        max-width: none !important;
    }

    .flex.flex-col.lg\:flex-row.gap-6 {
        width: 100% !important;
        max-width: none !important;
    }

    .flex-1 {
        flex: 1 1 100% !important;
        min-width: 0;
        /* Allows flex item to shrink below content size */
    }

    /* Responsive */
    @media (max-width: 1024px) {
        .calendar-sidebar {
            width: 280px;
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

        .calendar-sidebar {
            display: none;
        }

        .calendar-container {
            border-radius: 0;
            width: 100% !important;
        }

        .view-toggle {
            overflow-x: auto;
            width: 100%;
        }

        .view-toggle button {
            white-space: nowrap;
        }

        .calendar-grid {
            min-width: 100% !important;
            overflow-x: auto;
        }

        .month-view {
            min-width: 700px;
        }

        .week-view {
            min-width: 900px;
        }

        .day-view {
            min-width: 500px;
        }
    }

    @media (max-width: 640px) {
        .calendar-header {
            flex-direction: column;
            gap: 1rem;
            align-items: flex-start;
        }

        .view-toggle {
            width: 100%;
            justify-content: center;
        }

        .calendar-grid {
            height: 500px;
        }
    }
</style>

<!-- MEETING MODAL -->
<div id="meetingModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="modalTitle">Schedule Meeting</h3>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <div class="modal-body">
            <form id="meetingForm" onsubmit="saveMeeting(event)">
                <input type="hidden" id="meetingId" name="meeting_id">

                <div class="form-group">
                    <label class="form-label" for="meetingTitle">Meeting Title *</label>
                    <input type="text" id="meetingTitle" name="title" class="form-control" required
                        placeholder="Weekly Team Sync, Project Review, etc.">
                </div>

                <div class="form-group">
                    <label class="form-label" for="meetingDescription">Description & Agenda</label>
                    <textarea id="meetingDescription" name="description" class="form-control" rows="3"
                        placeholder="Meeting agenda, topics to discuss..."></textarea>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="startDate">Start Date *</label>
                        <input type="date" id="startDate" name="start_date" class="form-control" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="startTime">Start Time *</label>
                        <input type="time" id="startTime" name="start_time" class="form-control" required>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="endDate">End Date *</label>
                        <input type="date" id="endDate" name="end_date" class="form-control" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="endTime">End Time *</label>
                        <input type="time" id="endTime" name="end_time" class="form-control" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="meetingLocation">Location</label>
                    <input type="text" id="meetingLocation" name="location" class="form-control"
                        placeholder="Conference Room A, Zoom, Google Meet link...">
                </div>

                <div class="form-group">
                    <label class="form-label" for="meetingType">Meeting Type</label>
                    <select id="meetingType" name="meeting_type" class="form-control">
                        <option value="team">Team Meeting</option>
                        <option value="one_on_one">One-on-One</option>
                        <option value="project">Project Review</option>
                        <option value="client">Client Meeting</option>
                        <option value="training">Training Session</option>
                        <option value="other">Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Participants</label>
                    <div class="participant-list" id="participantList">
                        <!-- Participants will be added here -->
                    </div>
                    <input type="text" id="participantSearch" class="form-control"
                        placeholder="Search for colleagues to invite..." onkeyup="searchParticipants(event)">
                    <div id="participantResults"
                        class="hidden mt-2 bg-white border rounded-lg shadow-lg max-h-40 overflow-y-auto"></div>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <input type="checkbox" id="sendNotifications" name="send_notifications" checked>
                        Send email notifications to participants
                    </label>
                </div>

                <div class="flex justify-end gap-3 mt-6">
                    <button type="button" class="btn-secondary" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn-primary">Save Meeting</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- VIEW MEETING MODAL -->
<div id="viewMeetingModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="viewMeetingTitle"></h3>
            <button class="modal-close" onclick="closeViewModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div id="meetingDetails">
                <!-- Meeting details will be loaded here -->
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
                    <span class="font-medium text-gray-800">Calendar & Meetings</span>
                </div>
            </div>

            <div class="flex items-center gap-4">
                <!-- Quick Stats -->
                <div class="flex items-center gap-6">
                    <div class="text-center">
                        <div class="text-lg font-bold text-gray-800"><?php echo count($today_meetings); ?></div>
                        <div class="text-xs text-gray-500">Today</div>
                    </div>
                    <div class="text-center">
                        <div class="text-lg font-bold text-gray-800"><?php echo count($upcoming_meetings); ?></div>
                        <div class="text-xs text-gray-500">This Week</div>
                    </div>
                    <div class="text-center">
                        <div class="text-lg font-bold text-gray-800"><?php echo count($pending_invitations); ?></div>
                        <div class="text-xs text-gray-500">Pending</div>
                    </div>
                </div>

                <!-- Profile Dropdown -->
                <div class="relative">
                    <button onclick="toggleProfileMenu()"
                        class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                        <div class="user-avatar">
                            <div class="avatar-initials">
                                <?php echo htmlspecialchars($user_initials); ?>
                            </div>
                        </div>
                        <span
                            class="text-sm font-medium hidden md:inline"><?php echo htmlspecialchars($current_user['first_name'] ?? $current_user['username']); ?></span>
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
            <div class="flex flex-col lg:flex-row gap-6 w-full">
                <!-- Main Calendar - Takes full available space -->
                <div class="flex-1 min-w-0"> <!-- min-w-0 allows flex item to shrink -->
                    <div class="calendar-container w-full">
                        <!-- Calendar Header -->
                        <div class="calendar-header">
                            <div class="flex items-center gap-4">
                                <button onclick="prevPeriod()" class="p-2 hover:bg-gray-100 rounded-lg">
                                    <i class="fas fa-chevron-left"></i>
                                </button>

                                <h2 class="text-xl font-bold text-gray-800" id="calendarTitle">
                                    <?php
                                    if ($current_view === 'month') {
                                        echo date('F Y', strtotime($current_date));
                                    } elseif ($current_view === 'week') {
                                        $week_start = date('M j', strtotime('monday this week', strtotime($current_date)));
                                        $week_end = date('M j, Y', strtotime('sunday this week', strtotime($current_date)));
                                        echo "Week of $week_start - $week_end";
                                    } else {
                                        echo date('l, F j, Y', strtotime($current_date));
                                    }
                                    ?>
                                </h2>

                                <button onclick="nextPeriod()" class="p-2 hover:bg-gray-100 rounded-lg">
                                    <i class="fas fa-chevron-right"></i>
                                </button>

                                <button onclick="goToToday()"
                                    class="px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-lg text-sm font-medium">
                                    Today
                                </button>
                            </div>

                            <div class="view-toggle">
                                <button class="<?php echo $current_view === 'day' ? 'active' : ''; ?>"
                                    onclick="changeView('day')">
                                    <i class="fas fa-calendar-day"></i>
                                    <span class="hidden md:inline">Day</span>
                                </button>
                                <button class="<?php echo $current_view === 'week' ? 'active' : ''; ?>"
                                    onclick="changeView('week')">
                                    <i class="fas fa-calendar-week"></i>
                                    <span class="hidden md:inline">Week</span>
                                </button>
                                <button class="<?php echo $current_view === 'month' ? 'active' : ''; ?>"
                                    onclick="changeView('month')">
                                    <i class="fas fa-calendar-alt"></i>
                                    <span class="hidden md:inline">Month</span>
                                </button>
                                <button onclick="openMeetingModal()" class="bg-green-500 text-white hover:bg-green-600">
                                    <i class="fas fa-plus"></i>
                                    <span class="hidden md:inline">New Meeting</span>
                                </button>
                            </div>
                        </div>

                        <!-- Calendar Grid -->
                        <div class="calendar-grid <?php echo $current_view . '-view'; ?>" id="calendarGrid">
                            <?php if ($current_view === 'month'): ?>
                                <!-- Month View -->
                                <div class="month-header">
                                    <?php
                                    $weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                                    foreach ($weekdays as $day): ?>
                                        <div class="weekday-header"><?php echo $day; ?></div>
                                    <?php endforeach; ?>
                                </div>

                                <?php
                                // Generate month calendar
                                $first_day = date('Y-m-01', strtotime($current_date));
                                $last_day = date('Y-m-t', strtotime($current_date));
                                $start_day = date('w', strtotime($first_day));
                                $total_days = date('t', strtotime($current_date));

                                // Previous month days
                                $prev_month = date('Y-m', strtotime('-1 month', strtotime($current_date)));
                                $prev_month_days = date('t', strtotime($prev_month));

                                // Next month days
                                $next_month_days = 42 - ($total_days + $start_day); // 6 rows * 7 days
                            
                                for ($i = 0; $i < 42; $i++):
                                    if ($i < $start_day) {
                                        $day_num = $prev_month_days - ($start_day - $i - 1);
                                        $date = date('Y-m-d', strtotime("-$start_day + $i days", strtotime($first_day)));
                                        $is_today = $date === date('Y-m-d');
                                        $is_other_month = true;
                                    } elseif ($i >= $start_day + $total_days) {
                                        $day_num = $i - ($start_day + $total_days) + 1;
                                        $date = date('Y-m-d', strtotime("+" . ($i - $start_day) . " days", strtotime($first_day)));
                                        $is_today = $date === date('Y-m-d');
                                        $is_other_month = true;
                                    } else {
                                        $day_num = $i - $start_day + 1;
                                        $date = date('Y-m-d', strtotime("+" . ($i - $start_day) . " days", strtotime($first_day)));
                                        $is_today = $date === date('Y-m-d');
                                        $is_other_month = false;
                                    }

                                    // Get events for this day
                                    $day_events = array_filter($meetings, function ($meeting) use ($date) {
                                        return date('Y-m-d', strtotime($meeting['start_time'])) === $date;
                                    });
                                    ?>
                                    <div class="month-day <?php echo $is_today ? 'today' : ''; ?> <?php echo $is_other_month ? 'other-month' : ''; ?>"
                                        onclick="openDayView('<?php echo $date; ?>')">
                                        <div class="day-number"><?php echo $day_num; ?></div>
                                        <div class="day-events">
                                            <?php foreach (array_slice($day_events, 0, 3) as $event): ?>
                                                <div class="event-item event-meeting"
                                                    onclick="event.stopPropagation(); viewMeeting(<?php echo $event['id']; ?>)">
                                                    <span class="event-dot" style="background: var(--meeting-color);"></span>
                                                    <?php echo htmlspecialchars($event['title']); ?>
                                                </div>
                                            <?php endforeach; ?>
                                            <?php if (count($day_events) > 3): ?>
                                                <div class="event-item" style="color: #6b7280; font-style: italic;">
                                                    +<?php echo count($day_events) - 3; ?> more
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endfor; ?>

                            <?php elseif ($current_view === 'week'): ?>
                                <!-- Week View -->
                                <div class="time-column">
                                    <?php for ($hour = 8; $hour <= 20; $hour++): ?>
                                        <div class="time-slot"><?php echo sprintf('%02d:00', $hour); ?></div>
                                    <?php endfor; ?>
                                </div>

                                <?php
                                // Generate week days
                                $week_start = strtotime('monday this week', strtotime($current_date));
                                for ($day = 0; $day < 7; $day++):
                                    $date = date('Y-m-d', strtotime("+$day days", $week_start));
                                    $is_today = $date === date('Y-m-d');
                                    $day_name = date('D', strtotime($date));
                                    $day_num = date('j', strtotime($date));
                                    ?>
                                    <div class="week-day <?php echo $is_today ? 'today' : ''; ?>">
                                        <div class="week-day-header">
                                            <?php echo "$day_name $day_num"; ?>
                                        </div>

                                        <?php
                                        // Get events for this day
                                        $day_events = array_filter($meetings, function ($meeting) use ($date) {
                                            return date('Y-m-d', strtotime($meeting['start_time'])) === $date;
                                        });

                                        foreach ($day_events as $event):
                                            $start_time = strtotime($event['start_time']);
                                            $end_time = strtotime($event['end_time']);
                                            $top = (date('H', $start_time) - 8) * 60 + date('i', $start_time);
                                            $height = (($end_time - $start_time) / 60) - 1; // Convert to minutes
                                            ?>
                                            <div class="week-event event-meeting"
                                                style="top: <?php echo $top; ?>px; height: <?php echo $height; ?>px;"
                                                onclick="viewMeeting(<?php echo $event['id']; ?>)">
                                                <div class="font-medium"><?php echo htmlspecialchars($event['title']); ?></div>
                                                <div class="text-xs opacity-75">
                                                    <?php echo date('g:i A', $start_time); ?> -
                                                    <?php echo date('g:i A', $end_time); ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endfor; ?>

                            <?php else: ?>
                                <!-- Day View -->
                                <div class="time-column">
                                    <?php for ($hour = 8; $hour <= 20; $hour++): ?>
                                        <div class="hour-slot">
                                            <span class="hour-label"><?php echo sprintf('%02d:00', $hour); ?></span>
                                        </div>
                                    <?php endfor; ?>
                                </div>

                                <div class="day-content">
                                    <div class="day-header">
                                        <?php echo date('l, F j, Y', strtotime($current_date)); ?>
                                    </div>

                                    <?php
                                    // Get events for this day
                                    $day_events = array_filter($meetings, function ($meeting) use ($current_date) {
                                        return date('Y-m-d', strtotime($meeting['start_time'])) === $current_date;
                                    });

                                    for ($hour = 8; $hour <= 20; $hour++): ?>
                                        <div class="hour-slot">
                                            <?php
                                            // Find events in this hour
                                            $hour_events = array_filter($day_events, function ($event) use ($hour) {
                                                $event_hour = date('H', strtotime($event['start_time']));
                                                return $event_hour == $hour;
                                            });

                                            foreach ($hour_events as $event):
                                                $start_time = strtotime($event['start_time']);
                                                $end_time = strtotime($event['end_time']);
                                                $top = date('i', $start_time);
                                                $height = (($end_time - $start_time) / 60) - 1;
                                                ?>
                                                <div class="day-event event-meeting"
                                                    style="top: <?php echo $top; ?>px; height: <?php echo $height; ?>px;"
                                                    onclick="viewMeeting(<?php echo $event['id']; ?>)">
                                                    <div class="font-medium"><?php echo htmlspecialchars($event['title']); ?></div>
                                                    <div class="text-xs opacity-75 mt-1">
                                                        <?php echo date('g:i A', $start_time); ?> -
                                                        <?php echo date('g:i A', $end_time); ?>
                                                    </div>
                                                    <?php if (!empty($event['location'])): ?>
                                                        <div class="text-xs mt-1">
                                                            <i class="fas fa-map-marker-alt"></i>
                                                            <?php echo htmlspecialchars($event['location']); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Sidebar -->
                <div class="calendar-sidebar">
                    <!-- Quick Actions -->
                    <div class="sidebar-section">
                        <h4 class="sidebar-title">
                            <i class="fas fa-bolt text-yellow-500"></i>
                            Quick Actions
                        </h4>
                        <div class="quick-actions">
                            <div class="quick-action" onclick="openMeetingModal()">
                                <i class="fas fa-video"></i>
                                <span>New Meeting</span>
                            </div>
                            <div class="quick-action" onclick="openTaskModal()">
                                <i class="fas fa-tasks"></i>
                                <span>Add Task</span>
                            </div>
                            <div class="quick-action" onclick="shareAvailability()">
                                <i class="fas fa-share-alt"></i>
                                <span>Share Availability</span>
                            </div>
                            <div class="quick-action" onclick="exportCalendar()">
                                <i class="fas fa-download"></i>
                                <span>Export</span>
                            </div>
                        </div>
                    </div>

                    <!-- Today's Meetings -->
                    <div class="sidebar-section">
                        <h4 class="sidebar-title">
                            <i class="fas fa-calendar-day text-blue-500"></i>
                            Today's Meetings
                        </h4>
                        <div class="space-y-3">
                            <?php if (empty($today_meetings)): ?>
                                <p class="text-sm text-gray-500 text-center py-4">No meetings scheduled for today</p>
                            <?php else: ?>
                                <?php foreach ($today_meetings as $meeting): ?>
                                    <div class="meeting-item" onclick="viewMeeting(<?php echo $meeting['id']; ?>)">
                                        <div class="meeting-time">
                                            <i class="fas fa-clock"></i>
                                            <?php echo date('g:i A', strtotime($meeting['start_time'])); ?> -
                                            <?php echo date('g:i A', strtotime($meeting['end_time'])); ?>
                                        </div>
                                        <div class="meeting-title"><?php echo htmlspecialchars($meeting['title']); ?></div>
                                        <div class="meeting-participants">
                                            <i class="fas fa-users"></i>
                                            <?php echo $meeting['participant_count']; ?> participants
                                        </div>
                                        <?php if (empty($meeting['user_response'])): ?>
                                            <div class="rsvp-buttons">
                                                <button class="rsvp-btn rsvp-accept"
                                                    onclick="event.stopPropagation(); respondToMeeting(<?php echo $meeting['id']; ?>, 'accepted')">
                                                    Accept
                                                </button>
                                                <button class="rsvp-btn rsvp-tentative"
                                                    onclick="event.stopPropagation(); respondToMeeting(<?php echo $meeting['id']; ?>, 'tentative')">
                                                    Maybe
                                                </button>
                                                <button class="rsvp-btn rsvp-decline"
                                                    onclick="event.stopPropagation(); respondToMeeting(<?php echo $meeting['id']; ?>, 'declined')">
                                                    Decline
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-xs mt-2">
                                                <span class="px-2 py-1 rounded-full <?php
                                                echo $meeting['user_response'] === 'accepted' ? 'bg-green-100 text-green-800' :
                                                    ($meeting['user_response'] === 'tentative' ? 'bg-yellow-100 text-yellow-800' :
                                                        'bg-red-100 text-red-800');
                                                ?>">
                                                    <?php echo ucfirst($meeting['user_response']); ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Upcoming Deadlines -->
                    <div class="sidebar-section">
                        <h4 class="sidebar-title">
                            <i class="fas fa-flag text-red-500"></i>
                            Upcoming Deadlines
                        </h4>
                        <div class="space-y-3">
                            <?php
                            // Mock deadlines - in real system, these would come from other modules
                            $deadlines = [
                                ['title' => 'Q4 Report Submission', 'date' => date('Y-m-d', strtotime('+2 days')), 'type' => 'report'],
                                ['title' => 'Payroll Processing', 'date' => date('Y-m-d', strtotime('+5 days')), 'type' => 'payroll'],
                                ['title' => 'Tax Filing', 'date' => date('Y-m-d', strtotime('+10 days')), 'type' => 'tax'],
                            ];

                            foreach ($deadlines as $deadline):
                                $days_left = floor((strtotime($deadline['date']) - time()) / (60 * 60 * 24));
                                ?>
                                <div class="meeting-item event-deadline">
                                    <div class="meeting-time">
                                        <i class="fas fa-calendar"></i>
                                        <?php echo date('M j', strtotime($deadline['date'])); ?>
                                        <?php if ($days_left <= 2): ?>
                                            <span class="ml-2 px-2 py-0.5 bg-red-100 text-red-800 text-xs rounded-full">
                                                <?php echo $days_left == 0 ? 'Today' : ($days_left == 1 ? 'Tomorrow' : "$days_left days"); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="meeting-title"><?php echo htmlspecialchars($deadline['title']); ?></div>
                                    <div class="text-xs text-gray-500 mt-1">
                                        <i class="fas fa-folder"></i> <?php echo ucfirst($deadline['type']); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Team Availability -->
                    <div class="sidebar-section">
                        <h4 class="sidebar-title">
                            <i class="fas fa-users text-green-500"></i>
                            Team Availability
                        </h4>
                        <div class="space-y-3">
                            <?php
                            // Mock team availability
                            $team_members = [
                                ['name' => 'John Doe', 'status' => 'available', 'role' => 'Finance Manager'],
                                ['name' => 'Sarah Smith', 'status' => 'busy', 'role' => 'Marketing Director'],
                                ['name' => 'Michael Chen', 'status' => 'available', 'role' => 'HR Manager'],
                                ['name' => 'Lisa Wong', 'status' => 'tentative', 'role' => 'IT Support'],
                            ];

                            foreach ($team_members as $member):
                                ?>
                                <div class="flex items-center justify-between p-2 hover:bg-gray-50 rounded-lg">
                                    <div class="flex items-center gap-3">
                                        <div class="participant-avatar">
                                            <?php echo strtoupper(substr($member['name'], 0, 2)); ?>
                                        </div>
                                        <div>
                                            <div class="text-sm font-medium">
                                                <?php echo htmlspecialchars($member['name']); ?></div>
                                            <div class="text-xs text-gray-500">
                                                <?php echo htmlspecialchars($member['role']); ?></div>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="availability-indicator <?php echo "availability-{$member['status']}"; ?>"></span>
                                        <span
                                            class="text-xs text-gray-500 capitalize"><?php echo $member['status']; ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
    // Global variables
    let selectedParticipants = [];
    let currentView = '<?php echo $current_view; ?>';
    let currentDate = '<?php echo $current_date; ?>';

    // View navigation
    function changeView(view) {
        window.location.href = `?view=${view}&date=${currentDate}`;
    }

    function prevPeriod() {
        let newDate;
        if (currentView === 'month') {
            newDate = new Date(currentDate);
            newDate.setMonth(newDate.getMonth() - 1);
        } else if (currentView === 'week') {
            newDate = new Date(currentDate);
            newDate.setDate(newDate.getDate() - 7);
        } else {
            newDate = new Date(currentDate);
            newDate.setDate(newDate.getDate() - 1);
        }

        window.location.href = `?view=${currentView}&date=${newDate.toISOString().split('T')[0]}`;
    }

    function nextPeriod() {
        let newDate;
        if (currentView === 'month') {
            newDate = new Date(currentDate);
            newDate.setMonth(newDate.getMonth() + 1);
        } else if (currentView === 'week') {
            newDate = new Date(currentDate);
            newDate.setDate(newDate.getDate() + 7);
        } else {
            newDate = new Date(currentDate);
            newDate.setDate(newDate.getDate() + 1);
        }

        window.location.href = `?view=${currentView}&date=${newDate.toISOString().split('T')[0]}`;
    }

    function goToToday() {
        window.location.href = `?view=${currentView}&date=${new Date().toISOString().split('T')[0]}`;
    }

    function openDayView(date) {
        window.location.href = `?view=day&date=${date}`;
    }

    // Modal functions
    function openMeetingModal(meetingId = null) {
        const modal = document.getElementById('meetingModal');
        const title = document.getElementById('modalTitle');
        const form = document.getElementById('meetingForm');

        if (meetingId) {
            title.textContent = 'Edit Meeting';
            loadMeetingData(meetingId);
        } else {
            title.textContent = 'Schedule Meeting';
            form.reset();
            document.getElementById('meetingId').value = '';

            // Set default times
            const now = new Date();
            const today = now.toISOString().split('T')[0];
            const nextHour = new Date(now.getTime() + 60 * 60 * 1000);

            document.getElementById('startDate').value = today;
            document.getElementById('endDate').value = today;
            document.getElementById('startTime').value = now.toTimeString().substr(0, 5);
            document.getElementById('endTime').value = nextHour.toTimeString().substr(0, 5);

            // Clear participants
            selectedParticipants = [];
            updateParticipantList();
        }

        modal.classList.add('active');
    }

    function closeModal() {
        document.getElementById('meetingModal').classList.remove('active');
    }

    function closeViewModal() {
        document.getElementById('viewMeetingModal').classList.remove('active');
    }

    // Participant management
    function searchParticipants(event) {
        const searchTerm = event.target.value.toLowerCase();
        const resultsDiv = document.getElementById('participantResults');

        if (searchTerm.length < 2) {
            resultsDiv.classList.add('hidden');
            return;
        }

        // Mock search - in real system, this would be an AJAX call
        const mockUsers = [
            { id: 1, name: 'John Doe', email: 'john@example.com', avatar: 'JD' },
            { id: 2, name: 'Sarah Smith', email: 'sarah@example.com', avatar: 'SS' },
            { id: 3, name: 'Michael Chen', email: 'michael@example.com', avatar: 'MC' },
            { id: 4, name: 'Lisa Wong', email: 'lisa@example.com', avatar: 'LW' },
            { id: 5, name: 'Robert Johnson', email: 'robert@example.com', avatar: 'RJ' },
        ];

        const filteredUsers = mockUsers.filter(user =>
            user.name.toLowerCase().includes(searchTerm) ||
            user.email.toLowerCase().includes(searchTerm)
        );

        resultsDiv.innerHTML = '';
        filteredUsers.forEach(user => {
            if (selectedParticipants.some(p => p.id === user.id)) return;

            const div = document.createElement('div');
            div.className = 'flex items-center gap-3 p-3 hover:bg-gray-50 cursor-pointer';
            div.onclick = () => addParticipant(user);

            div.innerHTML = `
                <div class="participant-avatar">${user.avatar}</div>
                <div>
                    <div class="text-sm font-medium">${user.name}</div>
                    <div class="text-xs text-gray-500">${user.email}</div>
                </div>
            `;

            resultsDiv.appendChild(div);
        });

        resultsDiv.classList.remove('hidden');
    }

    function addParticipant(user) {
        if (!selectedParticipants.some(p => p.id === user.id)) {
            selectedParticipants.push(user);
            updateParticipantList();
        }
        document.getElementById('participantSearch').value = '';
        document.getElementById('participantResults').classList.add('hidden');
    }

    function removeParticipant(userId) {
        selectedParticipants = selectedParticipants.filter(p => p.id !== userId);
        updateParticipantList();
    }

    function updateParticipantList() {
        const listDiv = document.getElementById('participantList');
        listDiv.innerHTML = '';

        selectedParticipants.forEach(user => {
            const tag = document.createElement('div');
            tag.className = 'participant-tag';
            tag.innerHTML = `
                <div class="participant-avatar">${user.avatar}</div>
                <span>${user.name}</span>
                <button class="participant-remove" onclick="removeParticipant(${user.id})">
                    <i class="fas fa-times"></i>
                </button>
            `;
            listDiv.appendChild(tag);
        });
    }

    // Meeting functions
    async function saveMeeting(event) {
        event.preventDefault();

        const formData = new FormData(event.target);
        const data = Object.fromEntries(formData.entries());

        // Add participants
        data.participants = selectedParticipants.map(p => p.id);

        try {
            // In real system, this would be an AJAX call
            console.log('Saving meeting:', data);

            // Show success message
            alert('Meeting scheduled successfully!');
            closeModal();

            // Refresh page
            setTimeout(() => location.reload(), 1000);

        } catch (error) {
            console.error('Error saving meeting:', error);
            alert('Error saving meeting. Please try again.');
        }
    }

    async function viewMeeting(meetingId) {
        try {
            // In real system, this would be an AJAX call
            const mockMeeting = {
                id: meetingId,
                title: 'Team Weekly Sync',
                description: 'Weekly team meeting to discuss progress, blockers, and plans for the upcoming week.',
                start_time: '2024-01-15T10:00:00',
                end_time: '2024-01-15T11:00:00',
                location: 'Conference Room A / Zoom',
                meeting_type: 'team',
                organizer: { name: 'John Doe', avatar: 'JD' },
                participants: [
                    { name: 'Sarah Smith', avatar: 'SS', response: 'accepted' },
                    { name: 'Michael Chen', avatar: 'MC', response: 'tentative' },
                    { name: 'Lisa Wong', avatar: 'LW', response: 'pending' },
                ],
                agenda: [
                    'Project updates',
                    'Blockers discussion',
                    'Next week planning',
                    'Action items review'
                ]
            };

            document.getElementById('viewMeetingTitle').textContent = mockMeeting.title;

            const detailsDiv = document.getElementById('meetingDetails');
            detailsDiv.innerHTML = `
                <div class="space-y-4">
                    <div>
                        <div class="text-sm text-gray-500 mb-1">Description</div>
                        <div class="text-gray-800">${mockMeeting.description}</div>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <div class="text-sm text-gray-500 mb-1">Date & Time</div>
                            <div class="text-gray-800">
                                ${new Date(mockMeeting.start_time).toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })}<br>
                                ${new Date(mockMeeting.start_time).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })} - 
                                ${new Date(mockMeeting.end_time).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}
                            </div>
                        </div>
                        
                        <div>
                            <div class="text-sm text-gray-500 mb-1">Location</div>
                            <div class="text-gray-800">${mockMeeting.location}</div>
                        </div>
                    </div>
                    
                    <div>
                        <div class="text-sm text-gray-500 mb-1">Organizer</div>
                        <div class="flex items-center gap-2">
                            <div class="participant-avatar">${mockMeeting.organizer.avatar}</div>
                            <span>${mockMeeting.organizer.name}</span>
                        </div>
                    </div>
                    
                    <div>
                        <div class="text-sm text-gray-500 mb-1">Participants (${mockMeeting.participants.length})</div>
                        <div class="space-y-2">
                            ${mockMeeting.participants.map(p => `
                                <div class="flex items-center justify-between p-2 bg-gray-50 rounded">
                                    <div class="flex items-center gap-2">
                                        <div class="participant-avatar">${p.avatar}</div>
                                        <span>${p.name}</span>
                                    </div>
                                    <span class="text-xs px-2 py-1 rounded-full ${p.response === 'accepted' ? 'bg-green-100 text-green-800' :
                    p.response === 'tentative' ? 'bg-yellow-100 text-yellow-800' :
                        'bg-gray-100 text-gray-800'
                }">
                                        ${p.response === 'accepted' ? 'Accepted' :
                    p.response === 'tentative' ? 'Tentative' :
                        'Pending'}
                                    </span>
                                </div>
                            `).join('')}
                        </div>
                    </div>
                    
                    <div>
                        <div class="text-sm text-gray-500 mb-1">Agenda</div>
                        <ul class="list-disc list-inside space-y-1">
                            ${mockMeeting.agenda.map(item => `<li class="text-gray-800">${item}</li>`).join('')}
                        </ul>
                    </div>
                    
                    <div class="flex gap-3 pt-4 border-t">
                        <button class="btn-primary flex-1" onclick="joinMeeting(${meetingId})">
                            <i class="fas fa-video mr-2"></i> Join Meeting
                        </button>
                        <button class="btn-secondary" onclick="openMeetingModal(${meetingId})">
                            <i class="fas fa-edit mr-2"></i> Edit
                        </button>
                    </div>
                </div>
            `;

            document.getElementById('viewMeetingModal').classList.add('active');

        } catch (error) {
            console.error('Error loading meeting:', error);
            alert('Error loading meeting details.');
        }
    }

    async function respondToMeeting(meetingId, response) {
        try {
            // In real system, this would be an AJAX call
            console.log(`Responding to meeting ${meetingId}: ${response}`);

            // Show success message
            alert(`Response recorded: ${response}`);

            // Refresh page
            setTimeout(() => location.reload(), 1000);

        } catch (error) {
            console.error('Error responding to meeting:', error);
            alert('Error recording response. Please try again.');
        }
    }

    function joinMeeting(meetingId) {
        alert(`Joining meeting ${meetingId}...`);
        // In real system, this would open the meeting link
    }

    // Other functions
    function openTaskModal() {
        alert('Task modal would open here');
        // Implement task creation
    }

    function shareAvailability() {
        const availabilityLink = `${window.location.origin}/modules/collaboration/calendar/availability.php?user=<?php echo $user_id; ?>`;
        navigator.clipboard.writeText(availabilityLink)
            .then(() => alert('Availability link copied to clipboard!'))
            .catch(() => prompt('Copy this link to share your availability:', availabilityLink));
    }

    function exportCalendar() {
        // Generate and download ICS file
        const icsContent = `BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//Mwambo Accounts//Calendar
BEGIN:VEVENT
UID:${Date.now()}@mwambo.com
DTSTAMP:${new Date().toISOString().replace(/[-:]/g, '').split('.')[0]}Z
DTSTART:${new Date().toISOString().replace(/[-:]/g, '').split('.')[0]}Z
DTEND:${new Date(Date.now() + 3600000).toISOString().replace(/[-:]/g, '').split('.')[0]}Z
SUMMARY:Exported from Mwambo Calendar
DESCRIPTION:Calendar export
END:VEVENT
END:VCALENDAR`;

        const blob = new Blob([icsContent], { type: 'text/calendar' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `mwambo-calendar-${new Date().toISOString().split('T')[0]}.ics`;
        link.click();
    }

    // Layout adjustment functions
    function adjustCalendarLayout() {
        const calendarContainer = document.querySelector('.calendar-container');
        const calendarGrid = document.getElementById('calendarGrid');

        if (calendarContainer && calendarGrid) {
            // Get available width
            const containerWidth = calendarContainer.clientWidth;

            // Adjust calendar grid minimum width based on view
            if (currentView === 'month') {
                calendarGrid.style.minWidth = Math.max(800, containerWidth - 32) + 'px';
            } else if (currentView === 'week') {
                calendarGrid.style.minWidth = Math.max(900, containerWidth - 32) + 'px';
            } else {
                calendarGrid.style.minWidth = Math.max(500, containerWidth - 32) + 'px';
            }
        }
    }

    // Initialize layout
    window.addEventListener('load', () => {
        adjustCalendarLayout();
    });

    window.addEventListener('resize', adjustCalendarLayout);

    // Close modals on ESC key
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeModal();
            closeViewModal();
        }
    });

    // Close participant search when clicking outside
    document.addEventListener('click', (e) => {
        if (!e.target.closest('#participantSearch') && !e.target.closest('#participantResults')) {
            document.getElementById('participantResults').classList.add('hidden');
        }
    });

    // Profile menu
    function toggleProfileMenu() {
        const menu = document.getElementById('profileMenu');
        menu.classList.toggle('hidden');
    }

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