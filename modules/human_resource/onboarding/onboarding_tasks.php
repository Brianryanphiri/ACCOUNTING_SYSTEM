<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

// Get onboarding ID from URL
$onboarding_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$page_title = "Onboarding Tasks - HR Workflow";
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $page_title ?>
    </title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        /* Same styling as previous pages */
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
        }

        .dashboard-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .task-status {
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }

        .status-in-progress {
            background: #dbeafe;
            color: #1e40af;
        }

        .status-completed {
            background: #d1fae5;
            color: #065f46;
        }

        .status-overdue {
            background: #fee2e2;
            color: #991b1b;
        }

        .priority-high {
            color: #dc2626;
        }

        .priority-medium {
            color: #ea580c;
        }

        .priority-low {
            color: #059669;
        }
    </style>
</head>

<body class="py-8">

    <div class="container mx-auto px-4 max-w-6xl">

        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <nav class="flex items-center text-sm text-gray-600 mb-2">
                    <a href="../human_resource.php" class="hover:text-blue-600">HR</a>
                    <i class="fas fa-chevron-right mx-2"></i>
                    <a href="onboarding.php" class="hover:text-blue-600">Onboarding</a>
                    <i class="fas fa-chevron-right mx-2"></i>
                    <a href="onboarding_details.php?id=<?= $onboarding_id ?>" class="hover:text-blue-600">Details</a>
                    <i class="fas fa-chevron-right mx-2"></i>
                    <span class="text-gray-800 font-medium">Tasks</span>
                </nav>
                <h1 class="text-3xl font-bold text-gray-800">
                    <i class="fas fa-tasks text-blue-600 mr-3"></i>Onboarding Tasks
                </h1>
                <p class="text-gray-600">Manage tasks for John Doe's onboarding</p>
            </div>
            <div class="flex space-x-3">
                <a href="onboarding_details.php?id=<?= $onboarding_id ?>"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 flex items-center">
                    <i class="fas fa-arrow-left mr-2"></i> Back
                </a>
                <button onclick="addNewTask()"
                    class="px-5 py-2.5 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90 flex items-center">
                    <i class="fas fa-plus mr-2"></i> Add Task
                </button>
            </div>
        </div>

        <!-- Task Statistics -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <div class="dashboard-card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Total Tasks</p>
                        <h3 class="text-2xl font-bold text-gray-800 mt-2">10</h3>
                    </div>
                    <i class="fas fa-tasks text-2xl text-blue-500"></i>
                </div>
            </div>

            <div class="dashboard-card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Completed</p>
                        <h3 class="text-2xl font-bold text-gray-800 mt-2">6</h3>
                    </div>
                    <i class="fas fa-check-circle text-2xl text-green-500"></i>
                </div>
            </div>

            <div class="dashboard-card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">In Progress</p>
                        <h3 class="text-2xl font-bold text-gray-800 mt-2">3</h3>
                    </div>
                    <i class="fas fa-sync-alt text-2xl text-blue-500"></i>
                </div>
            </div>

            <div class="dashboard-card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Pending</p>
                        <h3 class="text-2xl font-bold text-gray-800 mt-2">1</h3>
                    </div>
                    <i class="fas fa-clock text-2xl text-orange-500"></i>
                </div>
            </div>
        </div>

        <!-- Task List -->
        <div class="dashboard-card p-6">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center space-x-4">
                    <h2 class="text-xl font-bold text-gray-800">All Tasks</h2>
                    <div class="flex space-x-2">
                        <button onclick="filterTasks('all')"
                            class="px-4 py-2 bg-blue-100 text-blue-700 rounded-lg">All</button>
                        <button onclick="filterTasks('pending')"
                            class="px-4 py-2 bg-orange-100 text-orange-700 rounded-lg">Pending</button>
                        <button onclick="filterTasks('completed')"
                            class="px-4 py-2 bg-green-100 text-green-700 rounded-lg">Completed</button>
                    </div>
                </div>
                <div class="flex items-center space-x-3">
                    <button onclick="exportTasks()"
                        class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                        <i class="fas fa-download mr-2"></i>Export
                    </button>
                    <button onclick="bulkUpdate()"
                        class="px-4 py-2 bg-purple-100 text-purple-700 rounded-lg hover:bg-purple-200">
                        <i class="fas fa-edit mr-2"></i>Bulk Update
                    </button>
                </div>
            </div>

            <div class="space-y-4">
                <!-- Task Item 1 -->
                <div class="border border-gray-200 rounded-xl p-4 hover:border-blue-300 transition task-item"
                    data-status="completed">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                <i class="fas fa-check text-green-600"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-800">Employment Contract Signed</h4>
                                <div class="flex items-center text-sm text-gray-600 mt-1">
                                    <i class="fas fa-user mr-2"></i>
                                    <span class="mr-4">Assigned to: HR Department</span>
                                    <i class="fas fa-calendar mr-2"></i>
                                    <span>Due: Jan 15, 2026</span>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center space-x-3">
                            <span class="task-status status-completed">Completed</span>
                            <span class="priority-medium">
                                <i class="fas fa-exclamation-circle"></i> Medium
                            </span>
                            <div class="flex space-x-2">
                                <button onclick="editTask(1)"
                                    class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button onclick="deleteTask(1)"
                                    class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-100">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Task Item 2 -->
                <div class="border border-gray-200 rounded-xl p-4 hover:border-blue-300 transition task-item"
                    data-status="completed">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mr-3">
                                <i class="fas fa-check text-green-600"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-800">Background Check Complete</h4>
                                <div class="flex items-center text-sm text-gray-600 mt-1">
                                    <i class="fas fa-user mr-2"></i>
                                    <span class="mr-4">Assigned to: Security</span>
                                    <i class="fas fa-calendar mr-2"></i>
                                    <span>Due: Jan 15, 2026</span>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center space-x-3">
                            <span class="task-status status-completed">Completed</span>
                            <span class="priority-high">
                                <i class="fas fa-exclamation-circle"></i> High
                            </span>
                            <div class="flex space-x-2">
                                <button onclick="editTask(2)"
                                    class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button onclick="deleteTask(2)"
                                    class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-100">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Task Item 3 -->
                <div class="border border-gray-200 rounded-xl p-4 hover:border-blue-300 transition task-item"
                    data-status="in-progress">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                                <i class="fas fa-sync-alt text-blue-600"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-800">IT Setup & Equipment</h4>
                                <div class="flex items-center text-sm text-gray-600 mt-1">
                                    <i class="fas fa-user mr-2"></i>
                                    <span class="mr-4">Assigned to: IT Department</span>
                                    <i class="fas fa-calendar mr-2"></i>
                                    <span>Due: Jan 17, 2026</span>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center space-x-3">
                            <span class="task-status status-in-progress">In Progress</span>
                            <span class="priority-medium">
                                <i class="fas fa-exclamation-circle"></i> Medium
                            </span>
                            <div class="flex space-x-2">
                                <button onclick="markComplete(3)"
                                    class="px-3 py-1 bg-green-50 text-green-700 rounded-lg hover:bg-green-100 text-sm">
                                    Mark Complete
                                </button>
                                <button onclick="editTask(3)"
                                    class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100">
                                    <i class="fas fa-edit"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 ml-13">
                        <div class="text-sm text-gray-600">
                            <i class="fas fa-info-circle mr-2"></i>
                            <span>Computer ordered, email setup in progress</span>
                        </div>
                    </div>
                </div>

                <!-- Task Item 4 -->
                <div class="border border-gray-200 rounded-xl p-4 hover:border-blue-300 transition task-item"
                    data-status="pending">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <div class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center mr-3">
                                <i class="fas fa-clock text-gray-600"></i>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-800">Benefits Enrollment</h4>
                                <div class="flex items-center text-sm text-gray-600 mt-1">
                                    <i class="fas fa-user mr-2"></i>
                                    <span class="mr-4">Assigned to: HR Department</span>
                                    <i class="fas fa-calendar mr-2"></i>
                                    <span>Due: Jan 18, 2026</span>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center space-x-3">
                            <span class="task-status status-pending">Pending</span>
                            <span class="priority-medium">
                                <i class="fas fa-exclamation-circle"></i> Medium
                            </span>
                            <div class="flex space-x-2">
                                <button onclick="startTask(4)"
                                    class="px-3 py-1 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100 text-sm">
                                    Start Task
                                </button>
                                <button onclick="editTask(4)"
                                    class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100">
                                    <i class="fas fa-edit"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Task Modal -->
    <div id="addTaskModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
            <div class="p-6 border-b">
                <h3 class="text-xl font-bold text-gray-800">Add New Task</h3>
            </div>

            <div class="p-6">
                <form id="taskForm">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Task Name</label>
                            <input type="text"
                                class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-blue-500"
                                placeholder="Enter task name" required>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Description</label>
                            <textarea rows="3"
                                class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-blue-500"
                                placeholder="Task description..."></textarea>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Due Date</label>
                                <input type="date"
                                    class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-blue-500"
                                    required>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Priority</label>
                                <select class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-blue-500">
                                    <option value="low">Low</option>
                                    <option value="medium" selected>Medium</option>
                                    <option value="high">High</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Assign To</label>
                            <select class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-blue-500">
                                <option value="">Select department/person</option>
                                <option value="hr">HR Department</option>
                                <option value="it">IT Department</option>
                                <option value="manager">Reporting Manager</option>
                                <option value="finance">Finance Department</option>
                            </select>
                        </div>
                    </div>
                </form>
            </div>

            <div class="p-6 border-t flex justify-end space-x-3">
                <button onclick="closeModal('addTaskModal')"
                    class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button onclick="saveTask()"
                    class="px-6 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:opacity-90">
                    Add Task
                </button>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        function addNewTask() {
            document.getElementById('addTaskModal').classList.remove('hidden');
            document.getElementById('addTaskModal').classList.add('flex');
            // Set default due date to tomorrow
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            document.querySelector('#addTaskModal input[type="date"]').value = tomorrow.toISOString().split('T')[0];
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
            document.getElementById(modalId).classList.remove('flex');
        }

        function saveTask() {
            const form = document.getElementById('taskForm');
            if (form.checkValidity()) {
                alert('Task added successfully!');
                closeModal('addTaskModal');
                form.reset();
            } else {
                form.reportValidity();
            }
        }

        // Task functions
        function editTask(taskId) {
            alert(`Editing task #${taskId}`);
        }

        function deleteTask(taskId) {
            if (confirm('Are you sure you want to delete this task?')) {
                alert(`Task #${taskId} deleted`);
            }
        }

        function markComplete(taskId) {
            if (confirm('Mark this task as complete?')) {
                alert(`Task #${taskId} marked as complete`);
            }
        }

        function startTask(taskId) {
            alert(`Starting task #${taskId}`);
        }

        // Filter functions
        function filterTasks(status) {
            const tasks = document.querySelectorAll('.task-item');
            tasks.forEach(task => {
                if (status === 'all' || task.dataset.status === status) {
                    task.style.display = 'block';
                } else {
                    task.style.display = 'none';
                }
            });
        }

        function exportTasks() {
            alert('Exporting tasks to CSV...');
        }

        function bulkUpdate() {
            alert('Opening bulk update form...');
        }
    </script>

</body>

</html>